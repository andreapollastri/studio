<?php

use App\Agents\Agent;
use App\Inference\Hardware;
use App\Inference\Inference;
use App\Inference\ModelCatalog;
use App\Livewire\Admin\LocalInference;
use App\Models\Setting;
use App\Models\User;
use App\Server\ServerException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/**
 * The runtime's API as Ollama answers it: two models an agent can use, one that completes
 * code, one that can do neither. Called again in a test, it changes what is installed.
 */
function fakeOllama(array $tags = ['qwen3-coder:30b', 'gpt-oss:20b', 'qwen2.5-coder:1.5b', 'nomic-embed-text:latest']): void
{
    $first = ! app()->bound('ollama.tags');
    app()->instance('ollama.tags', $tags);

    if (! $first) {
        return;
    }

    $known = [
        'qwen3-coder:30b' => ['size' => 19_000_000_000, 'parameters' => '30.5B', 'capabilities' => ['completion', 'tools'], 'context' => 262144],
        'gpt-oss:20b' => ['size' => 14_000_000_000, 'parameters' => '20.9B', 'capabilities' => ['completion', 'tools', 'thinking'], 'context' => 131072],
        'qwen2.5-coder:1.5b' => ['size' => 986_000_000, 'parameters' => '1.5B', 'capabilities' => ['completion', 'tools', 'insert'], 'context' => 32768],
        'nomic-embed-text:latest' => ['size' => 274_000_000, 'parameters' => '137M', 'capabilities' => ['embedding'], 'context' => 2048],
    ];

    Http::fake([
        '127.0.0.1:11434/api/version' => Http::response(['version' => '0.41.2']),
        '127.0.0.1:11434/api/tags' => fn () => Http::response(['models' => array_map(fn (string $tag) => [
            'name' => $tag, 'size' => $known[$tag]['size'], 'details' => ['parameter_size' => $known[$tag]['parameters'], 'quantization_level' => 'Q4_K_M'],
        ], app('ollama.tags'))]),
        '127.0.0.1:11434/api/show' => fn (Request $request) => Http::response([
            'capabilities' => $known[$request['model']]['capabilities'],
            'model_info' => ['general.architecture' => 'qwen', 'qwen.context_length' => $known[$request['model']]['context']],
        ]),
        '127.0.0.1:11434/api/delete' => Http::response('', 200),
        '127.0.0.1:11434/api/generate' => Http::response(['response' => "return \$this->belongsTo(User::class);\n", 'done' => true]),
    ]);
}

function hardware(int $ramGb, array $gpus = [], int $threads = 8, int $diskGb = 500): Hardware
{
    return Hardware::from([
        'cpu' => 'AMD EPYC 7763', 'threads' => $threads, 'ram_mb' => $ramGb * 1024 - 300,
        'gpus' => array_map(fn (int $gb) => ['name' => 'NVIDIA RTX', 'vram_mb' => $gb * 1024 - 12], $gpus),
        'disk_free_mb' => $diskGb * 1024,
    ]);
}

beforeEach(function () {
    config([
        'studio.driver' => 'native',
        'studio.native.helper' => base_path('tests/fixtures/fake-studio-admin'),
        'studio.native.sudo' => false,
        'inference.state' => $this->state = tempnam(sys_get_temp_dir(), 'inference-state-'),
    ]);
    unlink($this->state);
    $this->log = tempnam(sys_get_temp_dir(), 'studio-admin-');
    $_ENV['FAKE_STUDIO_ADMIN_LOG'] = $_SERVER['FAKE_STUDIO_ADMIN_LOG'] = $this->log;
    Cache::flush();
});

afterEach(function () {
    foreach (['FAKE_STUDIO_ADMIN_LOG', 'FAKE_INFERENCE_INSTALLED', 'FAKE_INFERENCE_GPUS', 'FAKE_INFERENCE_RAM_MB', 'FAKE_INFERENCE_FAIL'] as $name) {
        unset($_ENV[$name], $_SERVER[$name]);
    }
    @unlink($this->log);
    @unlink($this->state);
});

/** What the root helper was given on stdin, for each time it was asked this command. */
function helperInputs(string $log, string $command): array
{
    preg_match_all('/^'.preg_quote($command, '/').' .*?(\{.*\})$/m', (string) file_get_contents($log), $found);

    return array_map(fn (string $json) => json_decode($json, true), $found[1]);
}

function installedServer(string $ramMb = '32000', string $gpus = '[]'): void
{
    foreach (['FAKE_INFERENCE_INSTALLED' => 'true', 'FAKE_INFERENCE_RAM_MB' => $ramMb, 'FAKE_INFERENCE_GPUS' => $gpus] as $name => $value) {
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
}

// ------------------------------------------------------------------ the catalogue --

test('the catalogue goes from a small VPS to a GPU server, and every model says what it takes', function () {
    $models = ModelCatalog::all();
    $tiers = array_keys(config('inference.tiers'));

    expect(count($models))->toBeGreaterThanOrEqual(10)
        ->and(array_values(array_unique(array_column($models, 'tier'))))->toBe($tiers);

    foreach ($models as $model) {
        expect($model['id'])->toMatch(Inference::MODEL)
            ->and($model['ram_gb'])->toBeGreaterThan(0)
            ->and($model['vram_gb'])->toBeGreaterThan(0)
            ->and($model['download_gb'])->toBeGreaterThan(0)
            ->and($model['context'])->toBeGreaterThanOrEqual(65536, $model['id'].' gives an agent too little context')
            ->and($model['cpu'])->toBeIn(['good', 'slow', 'no'])
            ->and($model['for'])->not->toBeEmpty();
    }

    // the order of the list is the order of the page: never a smaller server after a larger one
    $order = array_map(fn (array $model) => array_search($model['tier'], $tiers, true), $models);
    $sorted = $order;
    sort($sorted);
    expect($order)->toBe($sorted);

    foreach (ModelCatalog::completions() as $model) {
        expect($model['id'])->toMatch(Inference::MODEL)->and($model['license'])->toBe('Apache 2.0');
    }
});

test('the editor\'s model comes with the first install wherever it has room next to a conversation\'s', function () {
    expect(ModelCatalog::recommendedCompletion(hardware(8)))->toBeNull()
        ->and(ModelCatalog::recommendedCompletion(hardware(16))['id'])->toBe('qwen2.5-coder:1.5b')
        ->and(ModelCatalog::recommendedCompletion(hardware(8, [12]))['id'])->toBe('qwen2.5-coder:1.5b')
        ->and(ModelCatalog::recommendedCompletion(new Hardware))->toBeNull();
});

test('a model is read against the server: on the GPU, on the processor, shared, slow, or not for it', function () {
    $small = ModelCatalog::find('qwen3.5:4b');
    $coder = ModelCatalog::find('qwen3-coder:30b');
    $devstral = ModelCatalog::find('devstral-small-2:24b');
    $flagship = ModelCatalog::find('qwen3-coder:480b');

    expect(ModelCatalog::fit($small, hardware(8)))->toBe(ModelCatalog::CPU)
        ->and(ModelCatalog::fit($coder, hardware(8)))->toBe(ModelCatalog::NO)
        // a mixture of experts computes a few billion parameters a token: it works on a processor with the memory for it
        ->and(ModelCatalog::fit($coder, hardware(32)))->toBe(ModelCatalog::CPU)
        // a dense model of the same size fits, and is slow there
        ->and(ModelCatalog::fit($devstral, hardware(32)))->toBe(ModelCatalog::SLOW)
        ->and(ModelCatalog::fit($devstral, hardware(32, [24])))->toBe(ModelCatalog::GPU)
        // "24 GB" cards report a little less: still wholly on the GPU
        ->and(ModelCatalog::fit($coder, hardware(16, [24])))->toBe(ModelCatalog::GPU)
        ->and(ModelCatalog::fit($coder, hardware(32, [8])))->toBe(ModelCatalog::SPLIT)
        ->and(ModelCatalog::fit($flagship, hardware(64, [24, 24])))->toBe(ModelCatalog::NO)
        ->and(ModelCatalog::fit($small, new Hardware))->toBe(ModelCatalog::UNKNOWN);
});

test('the model Studio suggests is the most capable the server runs well', function (int $ram, array $gpus, ?string $expected) {
    expect(ModelCatalog::recommended(hardware($ram, $gpus))['id'] ?? null)->toBe($expected);
})->with([
    'a 4 GB VPS: nothing' => [4, [], null],
    'an 8 GB VPS' => [8, [], 'qwen3.5:4b'],
    'a 16 GB VPS' => [16, [], 'qwen3.5:9b'],
    'a 32 GB VPS' => [32, [], 'qwen3-coder:30b'],
    'a 16 GB GPU' => [16, [16], 'gpt-oss:20b'],
    // on a GPU the general model of that size; on a processor alone (above) the mixture of experts, which stays quick there
    'a 24 GB GPU' => [32, [24], 'qwen3.8:27b'],
    'a 48 GB GPU' => [64, [48], 'qwen4:35b-a3b'],
    'two 48 GB GPUs' => [128, [48, 48], 'devstral-2:123b'],
]);

// ------------------------------------------------------------------ the runtime --

test('what is installed is asked of the runtime: a conversation needs tools, the editor a model that fills in', function () {
    fakeOllama();
    $inference = app(Inference::class);

    expect($inference->version())->toBe('0.41.2')
        ->and(array_column($inference->models(), 'name'))->toBe(['gpt-oss:20b', 'nomic-embed-text:latest', 'qwen2.5-coder:1.5b', 'qwen3-coder:30b'])
        // the editor's small model says it uses tools and is no agent: conversations are not offered it
        ->and(array_column($inference->chatModels(), 'name'))->toBe(['gpt-oss:20b', 'qwen3-coder:30b'])
        ->and($inference->completionModels())->toBe(['qwen2.5-coder:1.5b'])
        // nobody chose: the largest, not the small one that is there for the editor
        ->and($inference->defaultModel())->toBe('qwen3-coder:30b')
        // off until an administrator turns it on
        ->and($inference->ready())->toBeFalse()
        ->and(Agent::Local->usableBy(User::factory()->create()))->toBeFalse();

    $inference->enable(true);
    $inference->setDefault('gpt-oss:20b');

    expect(app(Inference::class)->ready())->toBeTrue()
        ->and($inference->defaultModel())->toBe('gpt-oss:20b')
        ->and(fn () => $inference->setDefault('nomic-embed-text:latest'))->toThrow(ServerException::class);
});

test('the editor\'s small models are no agents: conversations are not offered them, whatever they say of tools', function () {
    expect(Inference::editorOnly(['name' => 'qwen2.5-coder:1.5b', 'parameters' => '1.5B']))->toBeTrue()
        // the catalogue lists it for the editor
        ->and(Inference::editorOnly(['name' => 'qwen2.5-coder:7b', 'parameters' => '7.6B']))->toBeTrue()
        ->and(Inference::editorOnly(['name' => 'smollm2:360m', 'parameters' => '362M']))->toBeTrue()
        ->and(Inference::editorOnly(['name' => 'qwen3.5:4b', 'parameters' => '4.0B']))->toBeFalse()
        ->and(Inference::editorOnly(['name' => 'Qwen/Qwen3-Coder-30B', 'parameters' => null]))->toBeFalse();

    // only the editor's model is on the server (the other download failed, or was removed): a conversation
    // on it would be a tool's call written as text, so there is nothing to run on, and the agent is not offered
    fakeOllama(['qwen2.5-coder:1.5b']);
    $inference = app(Inference::class);
    $inference->enable(true);

    expect($inference->chatModels())->toBe([])
        ->and($inference->defaultModel())->toBeNull()
        ->and($inference->ready())->toBeFalse()
        ->and($inference->forTurn('qwen2.5-coder:1.5b'))->toBeNull()
        ->and($inference->completionModels())->toBe(['qwen2.5-coder:1.5b'])
        ->and(fn () => $inference->setDefault('qwen2.5-coder:1.5b'))->toThrow(ServerException::class);

    $_ENV['FAKE_INFERENCE_INSTALLED'] = $_SERVER['FAKE_INFERENCE_INSTALLED'] = 'true';
    Cache::flush();

    Livewire::actingAs(User::factory()->admin()->create())->test(LocalInference::class)
        ->assertSee('for the editor: too small for conversations')
        ->assertDontSeeHtml("makeDefault('qwen2.5-coder:1.5b')");
});

test('a turn gets the model, the address and a context no larger than the model was built for', function () {
    fakeOllama();
    $inference = app(Inference::class);
    $inference->enable(true);
    $inference->configure(['context_length' => 262144]);

    expect($inference->forTurn(null))->toBe(['model' => 'qwen3-coder:30b', 'inference' => ['url' => 'http://127.0.0.1:11434', 'context_window' => 262144]])
        ->and($inference->forTurn('gpt-oss:20b')['inference']['context_window'])->toBe(131072)
        // a model that was removed since: the conversation goes on with the default
        ->and($inference->forTurn('devstral-2:123b')['model'])->toBe('qwen3-coder:30b');

    fakeOllama([]);
    $inference->forget();
    expect(app(Inference::class)->forTurn(null))->toBeNull()->and(app(Inference::class)->ready())->toBeFalse();
});

test('a runtime that does not answer is no model and no error', function () {
    Http::fake(['127.0.0.1:11434/*' => fn () => throw new ConnectionException('Connection refused')]);
    $inference = app(Inference::class);
    $inference->enable(true);

    expect($inference->version())->toBeNull()
        ->and($inference->models())->toBe([])
        ->and($inference->ready())->toBeFalse()
        ->and($inference->complete('<?php ', ''))->toBe('');
});

// ------------------------------------------------------------------ the page --

test('Administration → Local inference is the administrators\'', function () {
    Http::fake(['127.0.0.1:11434/*' => Http::response('', 500)]);

    $this->actingAs(User::factory()->create())->get(route('admin.inference'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.inference'))->assertOk()
        ->assertSee('Local inference')
        ->assertSee('not installed')
        ->assertSee('Small VPS')
        ->assertSee('GPU server')
        ->assertSee('qwen3-coder:30b')
        ->assertSee('Where the data goes');
});

test('installing asks the root helper for the runtime and the model that fits the server, and turns it on', function () {
    Http::fake(['127.0.0.1:11434/*' => Http::response('', 500)]);
    $_ENV['FAKE_INFERENCE_RAM_MB'] = $_SERVER['FAKE_INFERENCE_RAM_MB'] = '32000';

    Livewire::actingAs(User::factory()->admin()->create())->test(LocalInference::class)
        ->assertSee('Install with Qwen3 Coder 30B')
        ->assertSee('Suggested for this server')
        ->call('install')
        ->assertSet('enabled', true)
        ->assertSet('error', null);

    expect(helperInputs($this->log, 'inference-install'))
        // the model for conversations, and with it the small one the editor completes code with
        ->toBe([['context_length' => 65536, 'keep_alive' => '30m', 'parallel' => 1, 'compact_cache' => true, 'model' => 'qwen3-coder:30b', 'also' => 'qwen2.5-coder:1.5b']])
        ->and(Setting::get('inference')['enabled'])->toBeTrue()
        ->and(Setting::get('inference')['model'])->toBe('qwen3-coder:30b')
        ->and(Setting::get('inference')['completion_model'])->toBe('qwen2.5-coder:1.5b');
});

test('a download is followed from the state the helper writes, and only a real tag is asked for', function () {
    fakeOllama(['gpt-oss:20b']);
    installedServer();
    file_put_contents($this->state, json_encode(['kind' => 'pull', 'model' => 'qwen3-coder:30b', 'status' => 'running', 'percent' => 42, 'detail' => 'pulling 1a2b3c', 'error' => null, 'started_at' => now()->toIso8601String(), 'finished_at' => null]));

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(LocalInference::class)
        ->assertSee('Downloading qwen3-coder:30b')
        ->assertSee('42%')
        ->assertSeeHtml('wire:poll.3s');

    $page->set('custom_model', 'x; rm -rf /')->call('download')
        ->assertSet('error', 'That does not look like a model of the Ollama library (for example qwen3-coder:30b).');
    expect(file_get_contents($this->log))->not->toContain('inference-pull');

    $page->set('custom_model', ' devstral-small-2:24b ')->call('download')->assertSet('error', null)->assertSet('custom_model', '');
    expect(file_get_contents($this->log))->toContain('inference-pull  {"model":"devstral-small-2:24b"}');

    $page->call('cancel');
    expect(file_get_contents($this->log))->toContain('inference-cancel');

    file_put_contents($this->state, json_encode(['kind' => 'pull', 'model' => 'qwen3-coder:480b', 'status' => 'failed', 'percent' => null, 'detail' => null, 'error' => 'no space left on device', 'started_at' => null, 'finished_at' => now()->toIso8601String()]));
    Livewire::actingAs(User::factory()->admin()->create())->test(LocalInference::class)
        ->assertSee('qwen3-coder:480b could not be downloaded: no space left on device')
        ->assertDontSeeHtml('wire:poll.3s');
});

test('the switch, the default, the settings and the removal of a model', function () {
    fakeOllama();
    installedServer();
    $admin = User::factory()->admin()->create();

    $page = Livewire::actingAs($admin)->test(LocalInference::class)
        ->assertSee('0.41.2')
        ->assertSee('no tools: not for conversations')
        ->set('enabled', true);
    expect(app(Inference::class)->ready())->toBeTrue();

    $page->call('makeDefault', 'gpt-oss:20b');
    expect(Setting::get('inference')['model'])->toBe('gpt-oss:20b');

    $page->set('context_length', 131072)->set('keep_alive', '2h')->set('parallel', 2)->set('compact_cache', false)->call('saveSettings')->assertHasNoErrors();
    expect(file_get_contents($this->log))->toContain('inference-configure  {"context_length":131072,"keep_alive":"2h","parallel":2,"compact_cache":false}');

    $page->set('context_length', 5000)->call('saveSettings')->assertHasErrors('context_length');

    $page->set('completion_model', 'qwen2.5-coder:1.5b');
    expect(app(Inference::class)->completionModel())->toBe('qwen2.5-coder:1.5b');
    $page->set('completion_model', 'gpt-oss:20b')->assertSet('error', 'gpt-oss:20b cannot complete code: it was not trained to fill in the middle of a file.');

    $page->call('remove', 'gpt-oss:20b');
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/delete') && $request['model'] === 'gpt-oss:20b');
    expect(Setting::get('inference')['model'])->toBeNull();

    $page->call('uninstall', true)->assertSet('enabled', false);
    expect(file_get_contents($this->log))->toContain('inference-uninstall  {"purge":true}')
        ->and(app(Inference::class)->enabled())->toBeFalse();

    Livewire::actingAs(User::factory()->create())->test(LocalInference::class)->assertForbidden();
});

test('the administrators can put the server\'s model first: new conversations start there for who has not chosen', function () {
    fakeOllama();
    installedServer();
    $admin = User::factory()->admin()->create();

    // only once people may use it
    $page = Livewire::actingAs($admin)->test(LocalInference::class)->assertDontSee('New conversations start on the local model');

    $page->set('enabled', true)
        ->assertSee('New conversations start on the local model')
        ->assertSet('first', false)
        ->set('first', true)
        ->assertSee('Studio works on its own model first');

    expect(Setting::get('inference')['first'])->toBeTrue()
        ->and(app(Inference::class)->first())->toBeTrue()
        ->and(Agent::preferredBy(User::factory()->create()))->toBe(Agent::Local)
        ->and(Agent::preferredBy(User::factory()->create(['agent' => 'cursor'])))->toBe(Agent::Cursor);

    $page->set('first', false);
    expect(app(Inference::class)->first())->toBeFalse()->and(Agent::preferredBy(User::factory()->create()))->toBe(Agent::Claude);

    // turned off for people, it is first for nobody, and comes back as it was left
    $page->set('first', true)->set('enabled', false);
    expect(app(Inference::class)->first())->toBeFalse();
    Livewire::actingAs($admin)->test(LocalInference::class)->assertSet('first', true)->assertDontSee('New conversations start on the local model');
});

test('a local installation uses the Ollama that answers, and installs nothing itself', function () {
    config(['studio.driver' => 'local']);
    fakeOllama(['gpt-oss:20b']);

    Livewire::actingAs(User::factory()->admin()->create())->test(LocalInference::class)
        ->assertSee('This Studio is a local installation')
        ->assertSee('gpt-oss:20b')
        ->call('install')
        ->assertSet('error', 'This Studio is a local installation: install Ollama on this computer yourself, and Studio uses what answers at http://127.0.0.1:11434.');

    expect(file_get_contents($this->log))->toBe('');
});

// ------------------------------------------------------------------ the command line --

test('studio:inference installs the runtime with the model that fits, as the installer asks', function () {
    Http::fake(['127.0.0.1:11434/*' => Http::response('', 500)]);
    $_ENV['FAKE_INFERENCE_RAM_MB'] = $_SERVER['FAKE_INFERENCE_RAM_MB'] = '16000';

    $this->artisan('studio:inference recommend')->expectsOutput('qwen3.5:9b')->assertSuccessful();
    $this->artisan('studio:inference install')->expectsOutputToContain('Installing Ollama, then qwen3.5:9b')->assertSuccessful();

    expect(helperInputs($this->log, 'inference-install')[0])->toMatchArray(['model' => 'qwen3.5:9b', 'also' => 'qwen2.5-coder:1.5b'])
        ->and(app(Inference::class)->enabled())->toBeTrue();

    $this->artisan('studio:inference install --model=none')->expectsOutputToContain('Installing Ollama')->assertSuccessful();
    $this->artisan('studio:inference install --model="bad model"')->assertFailed();
    $this->artisan('studio:inference')->expectsOutputToContain('Server:')->assertSuccessful();

    $_ENV['FAKE_INFERENCE_RAM_MB'] = $_SERVER['FAKE_INFERENCE_RAM_MB'] = '3900';
    app(Inference::class)->forget();
    $this->artisan('studio:inference recommend')->assertFailed();
});

// ------------------------------------------------------------------ code completion --

test('the editor asks the server\'s own model for what comes at the cursor, with the text around it untouched', function () {
    fakeOllama();
    $inference = app(Inference::class);
    $user = User::factory()->create();
    $prefix = "<?php\n\nclass Post extends Model\n{\n    public function author(): BelongsTo\n    {\n        ";
    $suffix = "\n    }\n}\n";
    $body = ['prefix' => base64_encode($prefix), 'suffix' => base64_encode($suffix)];

    $this->postJson(route('editor.complete'), $body)->assertUnauthorized();

    // no completion model chosen: the editor is told there is none
    $this->actingAs($user)->postJson(route('editor.complete'), $body)->assertNotFound();

    $inference->enable(true);
    $inference->setCompletionModel('qwen2.5-coder:1.5b');

    $this->actingAs($user)->postJson(route('editor.complete'), $body)
        ->assertOk()
        ->assertExactJson(['completion' => 'return $this->belongsTo(User::class);']);

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/generate')
        && $request['model'] === 'qwen2.5-coder:1.5b'
        // the indentation before the cursor and the line break after it are what the model completes between
        && $request['prompt'] === $prefix
        && $request['suffix'] === $suffix
        && $request['stream'] === false
        && $request['options']['num_ctx'] === 4096);

    $this->actingAs($user)->postJson(route('editor.complete'), ['prefix' => 'not base64 !!', 'suffix' => ''])->assertStatus(422);

    // off for everyone when the administrators turn local inference off
    $inference->enable(false);
    $this->actingAs($user)->postJson(route('editor.complete'), $body)->assertNotFound();
});

test('only what is around the cursor goes to the model, however long the file', function () {
    fakeOllama();
    $inference = app(Inference::class);
    $inference->enable(true);
    $inference->setCompletionModel('qwen2.5-coder:1.5b');

    $this->actingAs(User::factory()->create())->postJson(route('editor.complete'), [
        'prefix' => base64_encode(str_repeat("// line\n", 2000).'$total = '),
        'suffix' => base64_encode(";\n".str_repeat("// after\n", 1000)),
    ])->assertOk();

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/generate')
        && strlen($request['prompt']) <= 6000 && str_ends_with($request['prompt'], '$total = ')
        && strlen($request['suffix']) <= 2000 && str_starts_with($request['suffix'], ";\n"));
});
