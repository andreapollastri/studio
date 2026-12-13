<?php

use App\Inference\Inference;
use App\Livewire\Admin\LocalInference;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Server\ServerException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/**
 * A model server elsewhere, as an Ollama behind a reverse proxy answers: nothing without its
 * token, then two models, one of them for the editor.
 */
function fakeRemoteOllama(string $host = 'gpu.agency.test:8443', ?string $token = 'sk-remote-secret'): void
{
    $models = [
        'qwen3-coder:30b' => ['size' => 19_000_000_000, 'capabilities' => ['completion', 'tools'], 'context' => 262144],
        'qwen2.5-coder:1.5b' => ['size' => 986_000_000, 'capabilities' => ['completion', 'tools', 'insert'], 'context' => 32768],
    ];
    $guarded = fn (callable $answer) => fn (Request $request) => $token !== null && ($request->header('Authorization')[0] ?? '') !== 'Bearer '.$token
        ? Http::response(['error' => 'unauthorized'], 401)
        : $answer($request);

    Http::fake([
        $host.'/api/version' => $guarded(fn () => Http::response(['version' => '0.41.2'])),
        $host.'/api/tags' => $guarded(fn () => Http::response(['models' => array_map(
            fn (string $name, array $m) => ['name' => $name, 'size' => $m['size'], 'details' => ['parameter_size' => '30B', 'quantization_level' => 'Q4_K_M']],
            array_keys($models), $models,
        )])),
        $host.'/api/show' => $guarded(fn (Request $request) => Http::response([
            'capabilities' => $models[$request['model']]['capabilities'],
            'model_info' => ['qwen.context_length' => $models[$request['model']]['context']],
        ])),
        $host.'/api/generate' => $guarded(fn () => Http::response(['response' => 'return $this->total;', 'done' => true])),
        // an address nothing listens at
        '10.9.9.9:11434/*' => fn (Request $request) => throw new ConnectionException('Connection refused for '.$request->url()),
    ]);
}

beforeEach(function () {
    config([
        'studio.driver' => 'native',
        'studio.native.helper' => base_path('tests/fixtures/fake-studio-admin'),
        'studio.native.sudo' => false,
        'inference.state' => sys_get_temp_dir().'/no-inference-state-'.uniqid(),
    ]);
    Cache::flush();
});

test('an address is read as it is typed or pasted, and nothing else gets through', function (string $typed, string $read) {
    expect(Inference::address($typed))->toBe($read);
})->with([
    'an IP and a port' => ['10.0.0.5:11434', 'http://10.0.0.5:11434'],
    'a name' => ['gpu.agency.test', 'http://gpu.agency.test'],
    'https with a port' => [' https://gpu.agency.test:8443/ ', 'https://gpu.agency.test:8443'],
    'the OpenAI path pasted with it' => ['https://gpu.agency.test/v1/', 'https://gpu.agency.test'],
    'a path of a reverse proxy' => ['https://agency.test/ollama/api', 'https://agency.test/ollama'],
    'IPv6' => ['http://[fd00::5]:11434', 'http://[fd00::5]:11434'],
]);

test('what is not an http address of a host is refused', function (string $typed) {
    expect(fn () => Inference::address($typed))->toThrow(ServerException::class);
})->with(['', 'ftp://gpu.agency.test', 'file:///etc/passwd', 'https://user:secret@gpu.agency.test', 'https://gpu.agency.test/?key=1', 'http://', 'http://not a host', 'javascript:alert(1)']);

test('a model server elsewhere is asked before it is kept, with its token, which is stored encrypted', function () {
    fakeRemoteOllama();
    $inference = app(Inference::class);

    expect($inference->managed())->toBeTrue()->and($inference->remote())->toBeNull();

    $found = $inference->connect('gpu.agency.test:8443', ' sk-remote-secret ');

    expect($found)->toBe(['api' => 'ollama', 'models' => 2])
        ->and($inference->remote())->toBe(['url' => 'http://gpu.agency.test:8443', 'token' => 'sk-remote-secret'])
        ->and($inference->url())->toBe('http://gpu.agency.test:8443')
        // the runtime and its models are that server's business now
        ->and($inference->managed())->toBeFalse()
        ->and($inference->api())->toBe('ollama')
        ->and($inference->reachable())->toBeTrue()
        ->and(array_column($inference->chatModels(), 'name'))->toBe(['qwen3-coder:30b'])
        ->and($inference->completionModels())->toBe(['qwen2.5-coder:1.5b']);

    $kept = Setting::get('inference.remote');
    expect($kept['url'])->toBe('http://gpu.agency.test:8443')
        ->and($kept['token'])->not->toContain('sk-remote-secret')
        ->and(Crypt::decryptString($kept['token']))->toBe('sk-remote-secret');

    Http::assertSent(fn (Request $request) => $request->url() === 'http://gpu.agency.test:8443/api/tags' && $request->hasHeader('Authorization', 'Bearer sk-remote-secret'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '127.0.0.1'));

    // a new request reads it back from the setting
    app()->forgetScopedInstances();
    expect(app(Inference::class)->token())->toBe('sk-remote-secret');
});

test('a turn of the local agent goes there with the token, and so does the editor\'s completion', function () {
    fakeRemoteOllama();
    $inference = app(Inference::class);
    $inference->connect('http://gpu.agency.test:8443', 'sk-remote-secret');
    $inference->enable(true);
    $inference->setCompletionModel('qwen2.5-coder:1.5b');

    expect($inference->forTurn('qwen3-coder:30b'))->toBe([
        'model' => 'qwen3-coder:30b',
        'inference' => ['url' => 'http://gpu.agency.test:8443', 'context_window' => 65536, 'token' => 'sk-remote-secret'],
    ]);

    expect($inference->complete('return ', ';'))->toBe('return $this->total;');
    Http::assertSent(fn (Request $request) => $request->url() === 'http://gpu.agency.test:8443/api/generate'
        && $request->hasHeader('Authorization', 'Bearer sk-remote-secret') && $request['suffix'] === ';');
});

test('this server\'s own runtime gets no token with a turn', function () {
    fakeOllamaAt('127.0.0.1:11434');
    $turn = app(Inference::class)->forTurn(null);

    expect($turn['inference'])->toBe(['url' => 'http://127.0.0.1:11434', 'context_window' => 65536]);
    Http::assertSent(fn (Request $request) => ! $request->hasHeader('Authorization'));
});

function fakeOllamaAt(string $host): void
{
    fakeRemoteOllama($host, null);
}

test('a token it refuses, a token it wants, an address that does not answer: nothing is kept', function () {
    fakeRemoteOllama();
    $inference = app(Inference::class);

    expect(fn () => $inference->connect('http://gpu.agency.test:8443', 'wrong'))->toThrow(ServerException::class, 'refused the token')
        ->and(fn () => $inference->connect('http://gpu.agency.test:8443'))->toThrow(ServerException::class, 'asks for a token')
        ->and(fn () => $inference->connect('http://10.9.9.9:11434', 'sk-remote-secret'))->toThrow(ServerException::class, 'Nothing answered at http://10.9.9.9:11434')
        ->and(fn () => $inference->connect('http://gpu.agency.test:8443', "two\nlines"))->toThrow(ServerException::class, 'one line')
        ->and(fn () => $inference->connect('not an address'))->toThrow(ServerException::class, 'not an address');

    expect($inference->remote())->toBeNull()
        ->and(Setting::get('inference.remote'))->toBeNull()
        ->and($inference->managed())->toBeTrue();
});

test('something that answers but is no model server is said to be one', function () {
    Http::fake(['www.agency.test/*' => Http::response('<html>hello</html>', 200), '*' => Http::response('', 404)]);

    expect(fn () => app(Inference::class)->connect('https://www.agency.test'))->toThrow(ServerException::class, 'not as a model server');
});

test('an OpenAI-compatible server runs conversations: its models by name, no completion in the editor', function () {
    Http::fake([
        'vllm.agency.test/v1/models' => fn (Request $request) => $request->hasHeader('Authorization', 'Bearer sk-vllm')
            ? Http::response(['object' => 'list', 'data' => [['id' => 'Qwen/Qwen3-Coder-30B-A3B-Instruct'], ['id' => 'gpt-oss-20b'], ['id' => 'not a model name!']]])
            : Http::response(['error' => 'unauthorized'], 401),
        'vllm.agency.test/*' => Http::response(['detail' => 'Not Found'], 404),
    ]);
    $inference = app(Inference::class);

    expect($inference->connect('https://vllm.agency.test/v1', 'sk-vllm'))->toBe(['api' => 'openai', 'models' => 3]);
    $inference->enable(true);

    expect($inference->api())->toBe('openai')
        ->and($inference->version())->toBeNull()
        ->and($inference->reachable())->toBeTrue()
        ->and($inference->installed())->toBeTrue()
        ->and(array_column($inference->chatModels(), 'name'))->toBe(['Qwen/Qwen3-Coder-30B-A3B-Instruct', 'gpt-oss-20b'])
        ->and($inference->completionModels())->toBe([])
        ->and($inference->ready())->toBeTrue()
        ->and($inference->forTurn('gpt-oss-20b'))->toBe([
            'model' => 'gpt-oss-20b',
            'inference' => ['url' => 'https://vllm.agency.test', 'context_window' => 65536, 'token' => 'sk-vllm'],
        ]);
});

test('disconnecting forgets the address and the token, and the server is its own again', function () {
    fakeRemoteOllama();
    $inference = app(Inference::class);
    $inference->connect('http://gpu.agency.test:8443', 'sk-remote-secret');
    $inference->disconnect();

    expect($inference->remote())->toBeNull()
        ->and($inference->token())->toBeNull()
        ->and($inference->url())->toBe('http://127.0.0.1:11434')
        ->and($inference->managed())->toBeTrue()
        ->and(Setting::query()->where('key', 'inference.remote')->exists())->toBeFalse();
});

test('a token kept under another APP_KEY is no token: the server refuses, and the page says so', function () {
    fakeRemoteOllama();
    Setting::put('inference.remote', ['url' => 'http://gpu.agency.test:8443', 'token' => 'not-something-this-key-encrypted']);
    $inference = app(Inference::class);

    expect($inference->remote())->toBe(['url' => 'http://gpu.agency.test:8443', 'token' => null])
        ->and($inference->reachable())->toBeFalse()
        ->and($inference->forTurn(null))->toBeNull();
});

test('STUDIO_INFERENCE_TOKEN goes with STUDIO_INFERENCE_URL, and what the page connects comes first', function () {
    fakeRemoteOllama('10.0.0.9:11434', 'env-token');
    config(['inference.url' => 'http://10.0.0.9:11434', 'inference.token' => 'env-token']);
    $inference = app(Inference::class);

    expect($inference->token())->toBe('env-token')
        ->and($inference->forTurn(null)['inference'])->toBe(['url' => 'http://10.0.0.9:11434', 'context_window' => 65536, 'token' => 'env-token']);

    Setting::put('inference.remote', ['url' => 'https://other.agency.test', 'token' => null]);
    app()->forgetScopedInstances();

    expect(app(Inference::class)->url())->toBe('https://other.agency.test')
        ->and(app(Inference::class)->token())->toBeNull();
});

test('an administrator connects and disconnects it from the page, which never shows the token', function () {
    fakeRemoteOllama();
    $admin = User::factory()->admin()->create();

    $page = Livewire::actingAs($admin)->test(LocalInference::class)
        ->assertSee('Or use a model server elsewhere')
        ->set('remote_url', 'gpu.agency.test:8443')
        ->set('remote_token', 'wrong')
        ->call('connectRemote')
        ->assertSee('refused the token')
        ->assertDontSee('Model server elsewhere');

    expect(app(Inference::class)->remote())->toBeNull();

    $page->set('remote_token', 'sk-remote-secret')
        ->call('connectRemote')
        ->assertSet('remote_token', '')
        ->assertSet('remote_url', '')
        ->assertSet('enabled', true)
        ->assertSee('Model server elsewhere')
        ->assertSee('http://gpu.agency.test:8443')
        ->assertSee('with a token')
        ->assertSee('Ollama 0.41.2')
        ->assertSee('Models on that server')
        ->assertSee('qwen3-coder:30b')
        // the token and the code travel in the clear over plain http: said on the page
        ->assertSee('plain http')
        // no install, no catalogue of what this server could run, nothing to remove there
        ->assertDontSee('Models for coding')
        ->assertDontSee('Or use a model server elsewhere')
        ->assertDontSeeHtml('sk-remote-secret')
        ->assertDontSeeHtml("remove('qwen3-coder:30b')");

    expect(app(Inference::class)->enabled())->toBeTrue();
    $entry = AuditLog::query()->where('event', 'inference.remote-connected')->sole();
    expect(json_encode($entry->getAttributes()))->toContain('gpu.agency.test')->not->toContain('sk-remote-secret');

    $page->call('remove', 'qwen3-coder:30b')->assertSee('added and removed there');
    $page->call('install')->assertSee('managed there');

    $page->call('disconnectRemote')
        ->assertDontSee('Model server elsewhere')
        ->assertSee('Or use a model server elsewhere');

    expect(app(Inference::class)->remote())->toBeNull()
        ->and(AuditLog::query()->where('event', 'inference.remote-disconnected')->exists())->toBeTrue();
});

test('connecting a model server is the administrators\'', function () {
    fakeRemoteOllama();

    Livewire::actingAs(User::factory()->create())->test(LocalInference::class)->assertForbidden();
    expect(app(Inference::class)->remote())->toBeNull();
});
