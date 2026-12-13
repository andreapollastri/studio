<?php

use App\Actions\Studio\StartConversation;
use App\Actions\Studio\StartTurn;
use App\Agents\Agent;
use App\Bridge\BridgeClient;
use App\Enums\ConversationStatus;
use App\Inference\Inference;
use App\Livewire\Settings\Connections;
use App\Livewire\Studio\Chat;
use App\Livewire\Studio\Shell;
use App\Models\ClaudeAccount;
use App\Models\CodexAccount;
use App\Models\Conversation;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Ssh\Gateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/** A developer with a running workspace and a conversation in it. */
function devWithConversation(array $user = []): array
{
    $user = User::factory()->create($user);
    $project = Project::factory()->create();
    $project->members()->attach($user);
    $workspace = Workspace::factory()->running()->create(['project_id' => $project->id, 'user_id' => $user->id]);
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();

    return [$user, $conversation];
}

/** The workspace's bridge accepts turns; the server's Ollama has a model an agent can use, switched on. */
function bridgeAndLocalModel(bool $enabled = true): void
{
    Http::fake([
        'http://bridge.test:4455/*' => Http::response(['accepted' => true], 202),
        '127.0.0.1:11434/api/version' => Http::response(['version' => '0.41.2']),
        '127.0.0.1:11434/api/tags' => Http::response(['models' => [
            ['name' => 'qwen3-coder:30b', 'size' => 19_000_000_000, 'details' => ['parameter_size' => '30.5B', 'quantization_level' => 'Q4_K_M']],
        ]]),
        '127.0.0.1:11434/api/show' => Http::response(['capabilities' => ['completion', 'tools'], 'model_info' => ['qwen3moe.context_length' => 262144]]),
    ]);
    Cache::flush();
    app(Inference::class)->enable($enabled);
}

beforeEach(function () {
    config([
        'studio.native.helper' => base_path('tests/fixtures/fake-studio-admin'),
        'studio.native.sudo' => false,
        'app.url' => 'https://studio.example.com',
    ]);
    $this->log = tempnam(sys_get_temp_dir(), 'studio-admin-');
    $_ENV['FAKE_STUDIO_ADMIN_LOG'] = $_SERVER['FAKE_STUDIO_ADMIN_LOG'] = $this->log;
});

afterEach(function () {
    foreach (['FAKE_STUDIO_ADMIN_LOG', 'FAKE_CODEX_METHOD', 'FAKE_SIGN_OUT_FAIL'] as $name) {
        unset($_ENV[$name], $_SERVER[$name]);
    }
    @unlink($this->log);
});

// ------------------------------------------------------------------ Codex accounts --

test('"Sign in to Codex" gives a ticket the gateway redeems for the folder of that plan in the person\'s home, nothing else', function () {
    config(['studio.driver' => 'native']);
    $user = User::factory()->create(['handle' => 'maria']);
    $work = CodexAccount::factory()->for($user)->unsigned('.codex-work')->create(['name' => 'Work']);
    $key = CodexAccount::factory()->for($user)->apiKey('.codex-key')->create();

    $info = Livewire::actingAs($user)->test(Connections::class)->call('codexLoginTicket', $work->uuid)->effects['returns'][0];
    expect($info['url'])->toBe('wss://studio.example.com/ssh/ws');

    $this->postJson(route('api.ssh.redeem'), ['ticket' => $info['ticket']], ['Authorization' => 'Bearer '.Gateway::token()])
        ->assertOk()
        ->assertExactJson(['kind' => 'codex-login', 'user_id' => $user->id, 'handle' => 'maria', 'dir' => '.codex-work']);
    // once
    $this->postJson(route('api.ssh.redeem'), ['ticket' => $info['ticket']], ['Authorization' => 'Bearer '.Gateway::token()])->assertNotFound();

    // an API key has nothing to sign in to; someone else's account is not there; a client does not chat
    expect(Livewire::actingAs($user)->test(Connections::class)->call('codexLoginTicket', $key->uuid)->effects['returns'][0])->toBeNull();
    $this->postJson(route('api.ssh.redeem'), ['ticket' => Gateway::issueCodexLogin($key)], ['Authorization' => 'Bearer '.Gateway::token()])->assertNotFound();
    Livewire::actingAs(User::factory()->create())->test(Connections::class)->call('codexLoginTicket', $work->uuid)->assertStatus(404);
    $client = User::factory()->client()->create(['handle' => 'carla']);
    $this->postJson(route('api.ssh.redeem'), ['ticket' => Gateway::issueCodexLogin(CodexAccount::factory()->for($client)->create())], ['Authorization' => 'Bearer '.Gateway::token()])->assertNotFound();

    // in development the terminal runs codex login on this computer, in that folder
    config(['studio.driver' => 'local']);
    $local = Livewire::actingAs($user)->test(Connections::class)->call('codexLoginTicket', $work->uuid)->effects['returns'][0];
    $this->postJson(route('api.ssh.redeem'), ['ticket' => $local['ticket']], ['Authorization' => 'Bearer '.Gateway::token()])
        ->assertOk()
        ->assertExactJson(['kind' => 'codex-login', 'user_id' => $user->id, 'dir' => '.codex-work', 'local' => true]);
});

test('after the sign-in Studio asks the Codex CLI in that folder, and keeps only whether a ChatGPT plan is signed in', function () {
    config(['studio.driver' => 'native']);
    $user = User::factory()->create(['handle' => 'maria']);
    $work = CodexAccount::factory()->for($user)->unsigned('.codex-work')->create(['name' => 'Work']);

    Livewire::actingAs($user)->test(Connections::class)->call('refreshCodex', $work->uuid);
    expect($work->fresh()->signed_in)->toBeFalse()->and($user->fresh()->hasCodex())->toBeFalse();

    // a key someone typed into that folder is not the plan this account stands for
    $_ENV['FAKE_CODEX_METHOD'] = $_SERVER['FAKE_CODEX_METHOD'] = 'api_key';
    Livewire::actingAs($user)->test(Connections::class)->call('refreshCodex', $work->uuid);
    expect($work->fresh()->signed_in)->toBeFalse();

    $_ENV['FAKE_CODEX_METHOD'] = $_SERVER['FAKE_CODEX_METHOD'] = 'chatgpt';
    Livewire::actingAs($user)->test(Connections::class)->set('tab', 'codex')->call('refreshCodex', $work->uuid)
        ->assertSee('Work')
        ->assertSee('signed in');

    expect($work->fresh()->signed_in)->toBeTrue()
        ->and($work->fresh()->checked_at)->not->toBeNull()
        ->and($user->fresh()->hasCodex())->toBeTrue()
        ->and(file_get_contents($this->log))->toContain('codex-status maria .codex-work');

    Livewire::actingAs($user)->test(Connections::class)->call('logoutCodex', $work->uuid);
    expect($work->fresh()->signed_in)->toBeFalse()->and(file_get_contents($this->log))->toContain('codex-logout maria .codex-work');
});

test('a Codex account is a ChatGPT plan in a folder of its own, or an OpenAI key kept encrypted', function () {
    config(['studio.driver' => 'native']);
    $user = User::factory()->create(['handle' => 'maria']);

    $page = Livewire::actingAs($user)->test(Connections::class)->set('tab', 'codex')
        ->assertSee('Add a Codex account')
        ->set('new_codex_name', 'Personal')
        ->call('addCodex');

    $first = $user->codexAccounts()->sole();
    expect($page->effects['returns'][0])->toBe($first->uuid)
        ->and($first->kind)->toBe(CodexAccount::SUBSCRIPTION)
        ->and($first->dir)->toBe('.codex')
        ->and($first->isUsable())->toBeFalse();

    // an Anthropic key is not an OpenAI one, and a name is used once
    $page->set('new_codex_kind', 'api_key')->set('new_codex_name', 'Company')->set('new_codex_token', 'sk-ant-api03-'.str_repeat('a', 40))->call('addCodex')
        ->assertHasErrors('new_codex_token')
        ->assertSee('That is an Anthropic key');
    $page->set('new_codex_token', 'not-a-key-at-all-but-long-enough')->call('addCodex')->assertHasErrors('new_codex_token');
    $page->set('new_codex_name', 'Personal')->set('new_codex_token', 'sk-proj-'.str_repeat('b', 40))->call('addCodex')->assertHasErrors('new_codex_name');
    $page->set('new_codex_name', 'Company')->call('addCodex')->assertHasNoErrors();

    $key = $user->codexAccounts()->where('name', 'Company')->sole();
    expect($key->kind)->toBe(CodexAccount::API_KEY)
        ->and($key->dir)->toStartWith('.codex-')
        ->and($key->dir)->not->toBe(CodexAccount::LOCAL_DIR)
        ->and($key->isUsable())->toBeTrue()
        ->and($key->token)->toBe('sk-proj-'.str_repeat('b', 40))
        ->and($key->getRawOriginal('token'))->not->toContain('sk-proj-')
        ->and($user->fresh()->hasCodex())->toBeTrue()
        ->and($key->forTurn())->toBe(['codex_dir' => $key->dir, 'auth' => 'api_key', 'account' => $key->uuid, 'api_key' => 'sk-proj-'.str_repeat('b', 40)]);

    $page->call('editCodex', $key->uuid)->set('edit_codex_name', 'Company key')->call('saveCodex')->assertHasNoErrors();
    expect($key->fresh()->name)->toBe('Company key')->and($key->fresh()->token)->toBe('sk-proj-'.str_repeat('b', 40));

    // removing: the folder of a further account goes; the first one is only signed out
    $page->call('removeCodex', $key->uuid);
    $page->call('removeCodex', $first->uuid);
    expect($user->codexAccounts()->count())->toBe(0)
        ->and(file_get_contents($this->log))->toContain('codex-forget maria '.$key->dir)->toContain('codex-logout maria ');

    // an account the server could not sign out stays, to try again
    $stuck = CodexAccount::factory()->for($user)->create(['dir' => '.codex-stuck']);
    $_ENV['FAKE_SIGN_OUT_FAIL'] = $_SERVER['FAKE_SIGN_OUT_FAIL'] = '1';
    Livewire::actingAs($user)->test(Connections::class)->call('removeCodex', $stuck->uuid);
    expect($stuck->fresh())->not->toBeNull();
});

// ------------------------------------------------------------------ the agents of a conversation --

test('a conversation on Codex hands the bridge the person\'s account: the folder of a plan, or the key', function () {
    [$user, $conversation] = devWithConversation();
    $plan = CodexAccount::factory()->for($user)->create(['name' => 'Plus', 'dir' => '.codex']);
    bridgeAndLocalModel(enabled: false);
    $conversation->forceFill(['agent_session_id' => 'sess-claude'])->save();

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->assertSee('Codex')
        ->assertDontSee('An open model on this server')
        ->set('agent', 'codex')
        ->assertSee('this agent cannot stop to ask')
        ->set('model', 'gpt-6.2-sol')
        ->set('effort', 'high')
        ->set('mode', 'acceptEdits')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->set('draft', 'go')
        ->call('send');

    expect($conversation->fresh()->agent)->toBe('codex')
        ->and($conversation->fresh()->runsOn())->toBe(Agent::Codex)
        ->and($conversation->fresh()->agentLabel())->toBe('Codex')
        // another agent's session is not one Codex can resume
        ->and($conversation->fresh()->agent_session_id)->toBeNull();

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/turns')
        && $request['agent'] === 'codex'
        && $request['codex_dir'] === '.codex'
        && $request['auth'] === 'subscription'
        && $request['account'] === $plan->uuid
        && $request['api_key'] === null
        && $request['model'] === 'gpt-6.2-sol'
        && $request['effort'] === 'high'
        && $request['permission_mode'] === 'acceptEdits'
        && ! array_key_exists('inference', $request->data()));
});

test('Codex with no account says so in words before a turn starts', function () {
    [$user, $conversation] = devWithConversation();
    $conversation->forceFill(['agent' => 'codex'])->save();
    bridgeAndLocalModel(enabled: false);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->set('draft', 'go')
        ->call('send')
        ->assertHasErrors('draft')
        ->assertSee('Codex has no account to run on');

    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/turns'));
    expect($conversation->fresh()->status)->not->toBe(ConversationStatus::Running);
});

test('a conversation on the local model needs no account: the bridge gets the model and where the server answers', function () {
    [$user, $conversation] = devWithConversation();
    bridgeAndLocalModel();

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->assertSee('An open model on this server')
        ->set('agent', 'local')
        ->assertSee('Server default (qwen3-coder:30b)')
        ->assertSee('The same harness as Codex')
        ->set('mode', 'acceptEdits')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->set('draft', 'go')
        ->call('send');

    expect($conversation->fresh()->agent)->toBe('local')->and($conversation->fresh()->agentLabel())->toBe('the local model');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/turns')
        && $request['agent'] === 'local'
        && $request['model'] === 'qwen3-coder:30b'
        && $request['inference'] === ['url' => 'http://127.0.0.1:11434', 'context_window' => 65536]
        && $request['permission_mode'] === 'acceptEdits'
        && ! array_key_exists('api_key', $request->data())
        && ! array_key_exists('codex_dir', $request->data()));
});

test('with local inference off, the local agent is not offered and a conversation left on it says what to do', function () {
    [$user, $conversation] = devWithConversation();
    bridgeAndLocalModel(enabled: false);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->set('agent', 'local')
        ->call('saveSettings')
        ->assertHasErrors('agent');

    // it ran on the local model, then the administrators turned it off
    $conversation->forceFill(['agent' => 'local'])->save();

    expect(fn () => app(StartTurn::class)->handle($conversation->fresh(), 'go'))
        ->toThrow(InvalidArgumentException::class, 'Local inference is not available on this server right now');

    // the conversation can still be switched to another agent
    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation->fresh()])
        ->assertSee('Local inference is off')
        ->set('agent', 'claude')
        ->call('saveSettings')
        ->assertHasNoErrors();
    expect($conversation->fresh()->agent)->toBe('claude');
});

test('when a provider does not get through, the conversation can go on with the server\'s own model', function () {
    [$user, $conversation] = devWithConversation();
    $conversation->forceFill(['status' => ConversationStatus::Failed, 'agent_session_id' => 'sess-claude', 'model' => 'claude-opus-5-5', 'effort' => 'max'])->save();
    bridgeAndLocalModel();

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->assertSee('Claude did not get through')
        ->call('continueOnLocal')
        ->assertSet('agent', 'local')
        ->assertSet('model', '')
        ->assertDontSee('did not get through');

    $conversation->refresh();
    expect($conversation->agent)->toBe('local')
        ->and($conversation->model)->toBeNull()
        ->and($conversation->effort)->toBeNull()
        ->and($conversation->agent_session_id)->toBeNull()
        ->and($conversation->status)->toBe(ConversationStatus::Idle);

    // nothing to fall back on where there is no local inference
    $other = Conversation::factory()->forWorkspace($conversation->workspace)->create(['status' => ConversationStatus::Failed]);
    app(Inference::class)->enable(false);
    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $other])
        ->assertDontSee('did not get through')
        ->call('continueOnLocal');
    expect($other->fresh()->agent)->not->toBe('local');
});

test('a new conversation starts on the person\'s agent when it can run, else on one that can', function () {
    [$user, $conversation] = devWithConversation();
    $user->claudeAccounts()->delete();
    $user->forceFill(['claude_account_id' => null])->save();
    bridgeAndLocalModel(enabled: false);
    $start = fn () => app(StartConversation::class)->handle($conversation->workspace, $user->fresh())->agent;

    // nothing is connected: the person's choice stays, and the chat says what is missing
    expect($start())->toBe('claude')->and($user->fresh()->hasAgent())->toBeFalse();

    // the server has a model of its own: nobody is left without an agent
    app(Inference::class)->enable(true);
    expect($start())->toBe('local')->and($user->fresh()->hasAgent())->toBeTrue();

    // their own account comes before the server's model
    CodexAccount::factory()->for($user)->apiKey()->create();
    expect($start())->toBe('codex');

    $user->forceFill(['agent' => 'local'])->save();
    expect($start())->toBe('local');

    ClaudeAccount::factory()->for($user)->create();
    $user->forceFill(['agent' => 'claude'])->save();
    expect($start())->toBe('claude');
});

test('a workspace needs something the chat can run on: an account of the person\'s, or the server\'s model', function () {
    config(['studio.driver' => 'native']);
    [$user, $conversation] = devWithConversation(['handle' => 'maria']);
    $user->claudeAccounts()->delete();
    $user->forceFill(['claude_account_id' => null])->save();
    bridgeAndLocalModel(enabled: false);
    $project = $conversation->workspace->project;
    $missing = fn () => Livewire::actingAs($user->fresh())->test(Shell::class, ['project' => $project])->instance()->missingConnections();

    expect($missing())->toContain('agent');

    CodexAccount::factory()->for($user)->apiKey()->create();
    expect($missing())->not->toContain('agent');

    $user->codexAccounts()->delete();
    app(Inference::class)->enable(true);
    expect($missing())->not->toContain('agent');
});

test('the person chooses which agent new conversations start on, the local one only where the server has it', function () {
    $user = User::factory()->create();
    bridgeAndLocalModel(enabled: false);

    Livewire::actingAs($user)->test(Connections::class)
        ->assertSee('Codex')
        ->assertDontSee('Local model')
        ->set('agent', 'codex');
    expect($user->fresh()->agent)->toBe('codex');

    Livewire::actingAs($user)->test(Connections::class)->set('agent', 'local')->assertSet('agent', 'codex');
    expect($user->fresh()->agent)->toBe('codex');

    app(Inference::class)->enable(true);
    Livewire::actingAs($user)->test(Connections::class)->assertSee('Local model')->set('agent', 'local');
    expect($user->fresh()->agent)->toBe('local');
});

test('the commit message is written by the agent the person works with: the server\'s model, their Codex, or Claude', function () {
    [$user, $conversation] = devWithConversation();
    $workspace = $conversation->workspace;
    $claude = ClaudeAccount::factory()->for($user)->create();
    $user->forceFill(['claude_account_id' => $claude->id])->save();
    bridgeAndLocalModel();
    $ask = fn () => (new BridgeClient($workspace))->gitCommitMessage($user->fresh(), all: false);

    $ask();
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/git/commit-message') && $request['agent'] === 'claude' && $request['model'] === config('studio.commit_message_model'));

    $user->forceFill(['agent' => 'local'])->save();
    $ask();
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/git/commit-message')
        && $request['agent'] === 'local' && $request['model'] === 'qwen3-coder:30b' && $request['inference']['url'] === 'http://127.0.0.1:11434');

    $key = CodexAccount::factory()->for($user)->apiKey('.codex-key')->create();
    $user->forceFill(['agent' => 'codex'])->save();
    $ask();
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/git/commit-message')
        && $request['agent'] === 'codex' && $request['codex_dir'] === '.codex-key' && $request['api_key'] === $key->token);
});

// ------------------------------------------------------------------ the local model, directly --

test('a person\'s agent is their own choice, and with none the installation\'s: the local model where it comes first', function () {
    $user = User::factory()->create();
    bridgeAndLocalModel();

    // nobody chose anything: Claude, as before there was a choice
    expect($user->fresh()->agent)->toBeNull()
        ->and(Agent::preferredBy($user))->toBe(Agent::Claude)
        ->and(app(Inference::class)->first())->toBeFalse();

    // the administrators put the server's model first
    app(Inference::class)->putFirst(true);
    expect(Agent::preferredBy($user))->toBe(Agent::Local)->and($user->preferredAgent())->toBe('local');

    // a choice of the person's own wins over the installation's
    $user->forceFill(['agent' => 'cursor'])->save();
    expect(Agent::preferredBy($user->fresh()))->toBe(Agent::Cursor);
    $user->forceFill(['agent' => 'claude'])->save();
    expect(Agent::preferredBy($user->fresh()))->toBe(Agent::Claude);

    // first means nothing while local inference is off
    $user->forceFill(['agent' => null])->save();
    app(Inference::class)->enable(false);
    expect(app(Inference::class)->first())->toBeFalse()->and(Agent::preferredBy($user->fresh()))->toBe(Agent::Claude);
});

test('on an installation that works on its own model first, conversations start there also for who has a provider connected', function () {
    [$user, $conversation] = devWithConversation();
    $claude = ClaudeAccount::factory()->for($user)->create();
    $user->forceFill(['claude_account_id' => $claude->id])->save();
    bridgeAndLocalModel();
    $start = fn () => app(StartConversation::class)->handle($conversation->workspace, $user->fresh())->agent;

    expect($start())->toBe('claude');

    app(Inference::class)->putFirst(true);
    expect($start())->toBe('local');

    // the commit messages follow: the server's model writes them
    (new BridgeClient($conversation->workspace))->gitCommitMessage($user->fresh(), all: false);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/git/commit-message') && $request['agent'] === 'local');

    // who chose Claude themselves stays on Claude
    $user->forceFill(['agent' => 'claude'])->save();
    expect($start())->toBe('claude');

    // and with the model gone, nobody is left without an agent
    $user->forceFill(['agent' => null])->save();
    app(Inference::class)->enable(false);
    expect($start())->toBe('claude');
});

test('the New menu starts one conversation on the local model, whatever else the person has connected', function () {
    [$user, $conversation] = devWithConversation();
    $claude = ClaudeAccount::factory()->for($user)->create();
    $user->forceFill(['claude_account_id' => $claude->id])->save();
    $project = $conversation->workspace->project;
    bridgeAndLocalModel(enabled: false);

    // no local inference: the plain button, as before
    Livewire::actingAs($user->fresh())->test(Shell::class, ['project' => $project])
        ->assertDontSee('Conversation on the local model')
        ->assertDontSee('New on the local model');

    app(Inference::class)->enable(true);
    expect(Agent::alternativesFor($user->fresh()))->toBe([Agent::Local]);

    Livewire::actingAs($user->fresh())->test(Shell::class, ['project' => $project])
        ->assertSee('Conversation on the local model')
        ->call('newConversation', 'local')
        ->assertRedirect();

    $new = $conversation->workspace->conversations()->latest('id')->first();
    expect($new->agent)->toBe('local')->and($new->id)->not->toBe($conversation->id);

    // the usual button still starts on the person's own agent
    Livewire::actingAs($user->fresh())->test(Shell::class, ['project' => $project])->call('newConversation');
    expect($conversation->workspace->conversations()->latest('id')->first()->agent)->toBe('claude');

    // an agent the person cannot run, or a name that is none, starts where the others do
    Livewire::actingAs($user->fresh())->test(Shell::class, ['project' => $project])->call('newConversation', 'codex');
    expect($conversation->workspace->conversations()->latest('id')->first()->agent)->toBe('claude');
    Livewire::actingAs($user->fresh())->test(Shell::class, ['project' => $project])->call('newConversation', 'nothing');
    expect($conversation->workspace->conversations()->latest('id')->first()->agent)->toBe('claude');

    // where conversations start on the local model already, the menu offers the provider instead
    $user->forceFill(['agent' => 'local'])->save();
    expect(Agent::alternativesFor($user->fresh()))->toBe([Agent::Claude]);
    Livewire::actingAs($user->fresh())->test(Shell::class, ['project' => $project])
        ->assertDontSee('Conversation on the local model')
        ->assertSee('Conversation on Claude')
        ->call('newConversation', 'claude');
    expect($conversation->workspace->conversations()->latest('id')->first()->agent)->toBe('claude');
});

test('with nothing connected the server\'s model is simply the agent: no menu, nothing to set up', function () {
    config(['studio.driver' => 'native']);
    [$user, $conversation] = devWithConversation(['handle' => 'maria']);
    $project = $conversation->workspace->project;
    bridgeAndLocalModel();

    expect(Agent::startingFor($user))->toBe(Agent::Local)->and(Agent::alternativesFor($user))->toBe([]);

    $shell = Livewire::actingAs($user)->test(Shell::class, ['project' => $project]);
    expect($shell->instance()->missingConnections())->not->toContain('agent');
    $shell->assertDontSee('Conversation on the local model')->call('newConversation')->assertRedirect();
    expect($conversation->workspace->conversations()->latest('id')->first()->agent)->toBe('local');

    // Settings → Accounts shows what happens, and says nothing has to be connected
    Livewire::actingAs($user)->test(Connections::class)
        ->assertSet('agent', 'local')
        ->assertSee('This server has a model of its own');
    expect($user->fresh()->agent)->toBeNull();
});

test('Go local takes a conversation to the server\'s model in one click, when the agent is not working', function () {
    [$user, $conversation] = devWithConversation();
    $claude = ClaudeAccount::factory()->for($user)->create();
    $user->forceFill(['claude_account_id' => $claude->id])->save();
    $conversation->forceFill(['agent_session_id' => 'sess-claude'])->save();
    bridgeAndLocalModel(enabled: false);

    Livewire::actingAs($user->fresh())->test(Chat::class, ['conversation' => $conversation])->assertDontSee('Go local');

    app(Inference::class)->enable(true);

    // a turn is running: not now
    $conversation->forceFill(['status' => ConversationStatus::Running])->save();
    Livewire::actingAs($user->fresh())->test(Chat::class, ['conversation' => $conversation->fresh()])
        ->assertDontSee('Go local')
        ->call('continueOnLocal');
    expect($conversation->fresh()->agent)->toBe('claude')
        ->and($conversation->fresh()->agent_session_id)->toBe('sess-claude')
        ->and($conversation->fresh()->status)->toBe(ConversationStatus::Running);

    // idle, on Claude, nothing failed: the chip is there, and one click moves the conversation
    $conversation->forceFill(['status' => ConversationStatus::Idle])->save();
    Livewire::actingAs($user->fresh())->test(Chat::class, ['conversation' => $conversation->fresh()])
        ->assertSee('Go local')
        ->assertDontSee('did not get through')
        ->call('continueOnLocal')
        ->assertSet('agent', 'local')
        ->assertDontSee('Go local')
        ->assertSee('On this server')
        // named as a sentence names it
        ->assertSee('Write to the local model');

    $conversation->forceFill(['status' => ConversationStatus::Running])->save();
    Livewire::actingAs($user->fresh())->test(Chat::class, ['conversation' => $conversation->fresh()])->assertSee('The local model is working');
    $conversation->forceFill(['status' => ConversationStatus::Idle])->save();

    expect($conversation->fresh()->agent)->toBe('local')->and($conversation->fresh()->agent_session_id)->toBeNull();
});

test('Settings → Accounts says when the installation works on its own model first, and a person can still choose theirs', function () {
    $user = User::factory()->create();
    ClaudeAccount::factory()->for($user)->create();
    bridgeAndLocalModel();
    app(Inference::class)->putFirst(true);

    Livewire::actingAs($user->fresh())->test(Connections::class)
        ->assertSet('agent', 'local')
        ->assertSee('This Studio works on its own model first')
        ->set('agent', 'claude')
        ->assertDontSee('This Studio works on its own model first')
        ->assertSee('This server has a model of its own');

    expect($user->fresh()->agent)->toBe('claude')->and(Agent::preferredBy($user->fresh()))->toBe(Agent::Claude);
});
