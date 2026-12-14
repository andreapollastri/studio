<?php

use App\Actions\Studio\StartTurn;
use App\Enums\ConversationStatus;
use App\Enums\PermissionStatus;
use App\Events\ConversationUpdated;
use App\Livewire\Studio\Chat;
use App\Livewire\Studio\Shell;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\PermissionRequest;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function memberWithRunningWorkspace(): array
{
    $user = User::factory()->pm()->create();
    $project = Project::factory()->create(['name' => 'Shop']);
    $project->members()->attach($user);
    $workspace = Workspace::factory()->running()->create(['project_id' => $project->id, 'user_id' => $user->id]);

    return [$user, $project, $workspace];
}

test('a new conversation is created from the shell and uses the role permission mode', function () {
    [$user, $project] = memberWithRunningWorkspace();

    Livewire::actingAs($user)
        ->test(Shell::class, ['project' => $project])
        ->call('newConversation')
        ->assertRedirect();

    $conversation = Conversation::query()->firstOrFail();

    expect($conversation->user_id)->toBe($user->id)
        ->and($conversation->permission_mode)->toBe('default')
        ->and($conversation->status)->toBe(ConversationStatus::Idle);
});

test('sending a message stores it, marks the conversation running and hands it to the bridge with the callback', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();

    Http::fake(['http://bridge.test:4455/*' => Http::response(['accepted' => true], 202)]);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->set('draft', 'Il cliente vuole filtrare gli ordini per data')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('draft', '');

    $conversation->refresh();

    expect($conversation->status)->toBe(ConversationStatus::Running)
        ->and($conversation->title)->toBe('Il cliente vuole filtrare gli ordini per data')
        ->and($conversation->messages()->count())->toBe(1)
        ->and($conversation->messages()->first()->role)->toBe(Message::ROLE_USER);

    Http::assertSent(function (Request $request) use ($conversation, $workspace) {
        return $request->url() === "http://bridge.test:4455/conversations/{$conversation->id}/turns"
            && $request->hasHeader('Authorization', 'Bearer bridge-secret')
            && $request['text'] === 'Il cliente vuole filtrare gli ordini per data'
            && $request['permission_mode'] === 'default'
            && $request['callback']['token'] === $workspace->callback_token
            && str_ends_with($request['callback']['url'], '/api/bridge/events');
    });
});

test('a slash command title drops the command itself', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();

    Http::fake(['http://bridge.test:4455/*' => Http::response(['accepted' => true], 202)]);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->set('draft', '/larapilot-triage il filtro per data è lento')
        ->call('send');

    expect($conversation->fresh()->title)->toBe('il filtro per data è lento');
});

test('sending to a stopped workspace is refused with a readable error', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $workspace->forceFill(['status' => 'stopped'])->save();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();

    Http::fake();

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->set('draft', 'ciao')
        ->call('send')
        ->assertHasErrors(['draft']);

    Http::assertNothingSent();
    expect($conversation->messages()->count())->toBe(0);
});

test('a second message while the agent is still working is queued as a follow-up', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);

    Http::fake();

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->set('draft', 'and also this')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('draft', '');

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/turns'));
    expect($conversation->messages()->count())->toBe(0)
        ->and($conversation->fresh()->follow_up)->toBe('and also this');
});

test('when a turn ends the queued follow-up is sent automatically', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create([
        'status' => ConversationStatus::Running,
        'follow_up' => 'and then fix the tests',
    ]);

    Http::fake(['http://bridge.test:4455/*' => Http::response(['accepted' => true], 202)]);

    $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), [
        'conversation' => (string) $conversation->id,
        'events' => [['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'session_id' => 'sess-1']],
    ])->assertOk();

    app()->terminate();

    $conversation->refresh();

    expect($conversation->follow_up)->toBeNull()
        ->and($conversation->status)->toBe(ConversationStatus::Running)
        ->and($conversation->messages()->where('role', Message::ROLE_USER)->latest('id')->first()?->content)->toBe('and then fix the tests');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/turns')
        && $request['text'] === 'and then fix the tests');
});

test('clearFollowUp drops the waiting message without sending it', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create([
        'status' => ConversationStatus::Running,
        'follow_up' => 'never mind',
    ]);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->call('clearFollowUp');

    expect($conversation->fresh()->follow_up)->toBeNull();
});

test('sendNow interrupts a busy turn and starts the draft as soon as the bridge is free', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);

    Http::fake([
        'http://bridge.test:4455/*/interrupt' => Http::response(['key' => (string) $conversation->id, 'state' => 'idle', 'alive' => false, 'pending_permissions' => []]),
        'http://bridge.test:4455/*/turns' => Http::response(['accepted' => true], 202),
    ]);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->set('draft', 'send this immediately')
        ->call('sendNow')
        ->assertHasNoErrors()
        ->assertSet('draft', '');

    expect($conversation->fresh()->follow_up)->toBeNull()
        ->and($conversation->fresh()->status)->toBe(ConversationStatus::Running)
        ->and($conversation->messages()->where('role', Message::ROLE_USER)->latest('id')->first()?->content)->toBe('send this immediately');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/interrupt'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/turns') && $request['text'] === 'send this immediately');
});

test('a second queued message goes after the first instead of replacing it', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running, 'follow_up' => 'first']);
    Http::fake();

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->set('draft', 'second')->call('send')->assertHasNoErrors();

    expect($conversation->fresh()->follow_up)->toBe("first\n\nsecond");
});

test('a follow-up the ending turn already took is not written back with the next message', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running, 'follow_up' => 'first']);

    // meanwhile the turn ended and sent "first"; a new turn runs
    Conversation::query()->whereKey($conversation->id)->update(['follow_up' => null]);

    expect(app(StartTurn::class)->queue($conversation, 'second'))->toBeFalse()
        ->and($conversation->fresh()->follow_up)->toBeNull();
});

test('Send now with a draft and a queued message sends both, in order', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running, 'follow_up' => 'queued one']);
    Http::fake([
        'http://bridge.test:4455/*/interrupt' => Http::response(['state' => 'idle', 'interrupted' => false, 'pending_permissions' => []]),
        'http://bridge.test:4455/*/turns' => Http::response(['accepted' => true], 202),
    ]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->set('draft', 'half typed')->call('sendNow')->assertHasNoErrors();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/turns') && $request['text'] === "queued one\n\nhalf typed");
});

test('Send now on a running turn leaves the follow-up to its result, which sends it once', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);
    Http::fake([
        'http://bridge.test:4455/*/interrupt' => Http::response(['state' => 'idle', 'interrupted' => true, 'pending_permissions' => []]),
        'http://bridge.test:4455/*/turns' => Http::response(['accepted' => true], 202),
    ]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->set('draft', 'next please')->call('sendNow')->assertHasNoErrors();

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Running)
        ->and($conversation->fresh()->follow_up)->toBe('next please');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/turns'));

    // the bridge's interrupt posts error and result in one batch
    $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), [
        'conversation' => (string) $conversation->id,
        'events' => [
            ['type' => 'error', 'code' => 'interrupted', 'message' => 'Stopped on request.'],
            ['type' => 'result', 'subtype' => 'interrupted', 'is_error' => false, 'result' => '', 'session_id' => 'sess-1'],
        ],
    ])->assertOk(); // the test kernel terminates the request: the turn is handed to the bridge

    // the next turn runs, and the result of the stopped one did not mark it idle
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Running)
        ->and($conversation->fresh()->follow_up)->toBeNull()
        ->and($conversation->messages()->where('role', Message::ROLE_USER)->pluck('content')->all())->toBe(['next please'])
        ->and(Http::recorded(fn (Request $request) => str_contains($request->url(), '/turns'))->map(fn ($pair) => $pair[0]['text'])->values()->all())->toBe(['next please']);
});

test('a crashed turn\'s error does not start the follow-up before its result', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running, 'follow_up' => 'try again']);
    Http::fake(['http://bridge.test:4455/*' => Http::response(['accepted' => true], 202)]);

    $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), [
        'conversation' => (string) $conversation->id,
        'events' => [
            ['type' => 'error', 'code' => 'process_exit', 'message' => 'Claude Code exited (1).'],
            ['type' => 'result', 'subtype' => 'error_during_execution', 'is_error' => true, 'result' => 'Claude Code exited (1).', 'session_id' => 'sess-1'],
        ],
    ])->assertOk();

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Running)
        ->and($conversation->messages()->where('role', Message::ROLE_USER)->pluck('content')->all())->toBe(['try again'])
        ->and(Http::recorded(fn (Request $request) => str_contains($request->url(), '/turns')))->toHaveCount(1);
});

test('the follow-up is taken once: a second flush of the same ending finds nothing', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Idle, 'follow_up' => 'once']);
    Http::fake(['http://bridge.test:4455/*' => Http::response(['accepted' => true], 202)]);

    $first = app(StartTurn::class)->flushFollowUp($conversation);
    $conversation->forceFill(['status' => ConversationStatus::Idle])->save();
    $second = app(StartTurn::class)->flushFollowUp($conversation);

    expect($first)->not->toBeNull()->and($second)->toBeNull()
        ->and($conversation->messages()->where('role', Message::ROLE_USER)->count())->toBe(1);
});

test('an administrator reading someone\'s conversation does not heal it or start its follow-up', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create([
        'status' => ConversationStatus::Running, 'follow_up' => 'owner only', 'last_activity_at' => now()->subMinutes(2),
    ]);
    Http::fake(['http://bridge.test:4455/*' => Http::response(['state' => 'idle', 'pending_permissions' => []])]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Chat::class, ['conversation' => $conversation])->call('poll');

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Running)
        ->and($conversation->fresh()->follow_up)->toBe('owner only');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/sessions') || str_contains($request->url(), '/turns'));
});

test('poll heals a stuck running conversation when the bridge is idle', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create([
        'status' => ConversationStatus::Running,
        'last_activity_at' => now()->subMinutes(2),
    ]);

    Http::fake(['http://bridge.test:4455/*' => Http::response(['key' => (string) $conversation->id, 'state' => 'idle', 'alive' => false, 'pending_permissions' => []])]);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->call('poll');

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Idle);
});

test('interrupting when the bridge is gone marks the conversation failed so the person can write again', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);

    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->call('interrupt');

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Failed)
        ->and($conversation->fresh()->isBusy())->toBeFalse();
});

test('when the bridge is unreachable the conversation fails with a notice', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();

    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->set('draft', 'ciao')
        ->call('send');

    $conversation->refresh();

    expect($conversation->status)->toBe(ConversationStatus::Failed)
        ->and($conversation->messages()->where('kind', Message::KIND_NOTICE)->first()?->content)->toContain('not answering');
});

test('events posted by the bridge become messages, a pending permission, then an idle result', function () {
    Event::fake([ConversationUpdated::class]);

    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);

    $post = fn (array $events) => $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), [
        'conversation' => (string) $conversation->id,
        'events' => $events,
    ]);

    $post([
        ['type' => 'init', 'session_id' => 'sess-123', 'model' => 'claude-sonnet-5'],
        ['type' => 'text_delta', 'text' => 'Ho '],
        ['type' => 'text', 'text' => 'Ho letto la richiesta.', 'message_id' => 'msg_1'],
        ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'Bash', 'input' => ['command' => 'php artisan larapilot:spec-list']],
        ['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => "US-001 TODO\n", 'is_error' => false],
        ['type' => 'permission_request', 'request_id' => 'req_9', 'tool_name' => 'Bash', 'input' => ['command' => 'npm run build'], 'description' => 'Build the assets'],
    ])->assertOk()->assertJson(['ok' => true, 'applied' => 6]);

    $conversation->refresh();

    expect($conversation->agent_session_id)->toBe('sess-123')
        ->and($conversation->model)->toBeNull()
        ->and($conversation->runtime['model'])->toBe('claude-sonnet-5')
        ->and($conversation->status)->toBe(ConversationStatus::WaitingPermission)
        ->and($conversation->messages()->pluck('kind')->all())->toBe(['text', 'tool_use', 'tool_result'])
        ->and($conversation->pendingPermission()?->summary())->toBe('npm run build');

    Event::assertDispatched(ConversationUpdated::class, fn (ConversationUpdated $e) => $e->kind === 'text_delta' && $e->data['text'] === 'Ho ');
    Event::assertDispatched(ConversationUpdated::class, fn (ConversationUpdated $e) => $e->kind === 'messages');

    // The person allows it from the chat: the bridge is told, the conversation runs again.
    Http::fake(['http://bridge.test:4455/*' => Http::response(['ok' => true])]);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->call('allow', $conversation->pendingPermission()->uuid);

    Http::assertSent(fn (Request $request) => $request->url() === "http://bridge.test:4455/conversations/{$conversation->id}/permissions/req_9"
        && $request['behavior'] === 'allow');

    $conversation->refresh();
    expect($conversation->status)->toBe(ConversationStatus::Running)
        ->and($conversation->permissionRequests()->first()->status)->toBe(PermissionStatus::Allowed)
        ->and($conversation->permissionRequests()->first()->decided_by)->toBe($user->id);

    $post([
        ['type' => 'text', 'text' => 'Fatto: assets ricompilati.'],
        ['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'session_id' => 'sess-123', 'duration_ms' => 4200, 'num_turns' => 3, 'total_cost_usd' => 0.12],
    ])->assertOk();

    $conversation->refresh();
    expect($conversation->status)->toBe(ConversationStatus::Idle)
        ->and($conversation->last_result['total_cost_usd'])->toBe(0.12);
});

test('a failed result leaves a notice and marks the conversation failed', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);

    $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), [
        'conversation' => (string) $conversation->id,
        'events' => [['type' => 'result', 'subtype' => 'error_during_execution', 'is_error' => true, 'result' => 'Qualcosa è andato storto']],
    ])->assertOk();

    $conversation->refresh();
    expect($conversation->status)->toBe(ConversationStatus::Failed)
        ->and($conversation->messages()->where('kind', 'notice')->first()->content)->toBe('Qualcosa è andato storto');
});

test('a process that dies shows its reason once, not as error and result both', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);
    $reason = 'Claude is not signed in, or its credentials are no longer valid.';

    $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), [
        'conversation' => (string) $conversation->id,
        'events' => [
            ['type' => 'error', 'code' => 'process_exit', 'message' => $reason],
            ['type' => 'result', 'subtype' => 'error_during_execution', 'is_error' => true, 'result' => $reason],
        ],
    ])->assertOk();

    expect($conversation->messages()->where('kind', 'notice')->pluck('content')->all())->toBe([$reason])
        ->and($conversation->refresh()->status)->toBe(ConversationStatus::Failed);
});

test('what the model server keeps a local turn waiting for shows under the working line, and leaves with the wait or the turn', function () {
    Event::fake([ConversationUpdated::class]);

    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create([
        'status' => ConversationStatus::Running,
        'runtime' => ['model' => 'gpt-oss:120b', 'auth' => null, 'started_at' => now()->toIso8601String()],
    ]);
    $post = fn (array $events) => $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), [
        'conversation' => (string) $conversation->id,
        'events' => $events,
    ])->assertOk();
    Http::fake(['http://bridge.test:4455/*' => Http::response(['key' => (string) $conversation->id, 'state' => 'running', 'alive' => true, 'pending_permissions' => []])]);
    $chat = fn () => Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation->fresh()]);
    $waiting = 'The model server is still getting gpt-oss:120b into memory (45 s).';

    $post([['type' => 'status', 'status' => 'model_server', 'message' => $waiting]]);

    // kept with the turn, not as a message: the chat is only asked to draw itself again
    expect($conversation->refresh()->runtime)->toMatchArray(['model' => 'gpt-oss:120b', 'notice' => $waiting])
        ->and($conversation->messages()->count())->toBe(0)
        ->and($conversation->status)->toBe(ConversationStatus::Running);
    Event::assertDispatched(ConversationUpdated::class, fn (ConversationUpdated $e) => $e->kind === 'notice');
    $chat()->assertSee($waiting);

    // the model arrived: the bridge takes the notice back
    $post([['type' => 'status', 'status' => 'model_server', 'message' => '']]);

    expect($conversation->refresh()->runtime)->toHaveKey('model')->not->toHaveKey('notice');
    $chat()->assertDontSee($waiting);

    // said again, then the turn is given up: the notice goes with the turn and the reason stays
    $reason = 'The model server did not get gpt-oss:120b into memory in 5 minutes, so the turn was given up.';
    $post([['type' => 'status', 'status' => 'model_server', 'message' => $waiting]]);
    $post([
        ['type' => 'error', 'code' => 'model_server', 'message' => $reason],
        ['type' => 'result', 'subtype' => 'error_during_execution', 'is_error' => true, 'result' => $reason],
    ]);

    expect($conversation->refresh()->status)->toBe(ConversationStatus::Failed)
        ->and($conversation->runtime)->not->toHaveKey('notice')
        ->and($conversation->messages()->where('kind', 'notice')->pluck('content')->all())->toBe([$reason]);
});

test('the bridge endpoint refuses unknown tokens and foreign conversations', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();
    $foreign = Conversation::factory()->create();

    $this->postJson(route('api.bridge.events'), ['conversation' => $conversation->id, 'events' => [['type' => 'init']]])->assertUnauthorized();
    $this->withToken('nope')->postJson(route('api.bridge.events'), ['conversation' => $conversation->id, 'events' => [['type' => 'init']]])->assertUnauthorized();
    $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), ['conversation' => $foreign->id, 'events' => [['type' => 'init']]])->assertNotFound();
});

test('unknown event types are kept raw and hidden from the chat', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();

    $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), [
        'conversation' => (string) $conversation->id,
        'events' => [['type' => 'rate_limit', 'window' => 'five_hour']],
    ])->assertOk();

    expect($conversation->messages()->where('kind', 'raw')->count())->toBe(1);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->assertDontSee('five_hour');
});

test('the chat has no shortcut buttons above the input: skills are typed as slash commands', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();

    Http::fake();

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->assertDontSee('New idea')
        ->assertDontSee('larapilot-triage');

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/skills'));
});

test('"/" lists the conversation\'s skills and commands, read from the bridge once a minute; Enter sends', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();

    Http::fake(['http://bridge.test:4455/skills*' => Http::response(['skills' => [
        ['name' => 'larapilot-triage', 'description' => 'Turn a request into a story', 'source' => '.claude/skills'],
        ['name' => 'deploy-check', 'description' => 'Check a deploy', 'source' => '.claude/commands', 'argument_hint' => '[environment]'],
        ['description' => 'no name: dropped'],
    ]])]);

    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->assertSee('x-data="chatComposer"', false)
        ->assertSee('⏎ to send, ⇧⏎ new line, / for skills');

    $chat->call('skills')->assertReturned(['skills' => [
        ['name' => 'larapilot-triage', 'description' => 'Turn a request into a story', 'source' => '.claude/skills'],
        ['name' => 'deploy-check', 'description' => 'Check a deploy', 'source' => '.claude/commands', 'argument_hint' => '[environment]'],
    ], 'error' => null]);
    $chat->call('skills');

    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), '/skills')))->toHaveCount(1);

    // a stopped workspace has none, without asking the bridge
    $workspace->forceFill(['status' => 'stopped'])->save();
    cache()->forget('studio.skills.'.$conversation->id);
    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation->fresh()])->call('skills')->assertReturned(['skills' => [], 'error' => 'The workspace is not running.']);
    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), '/skills')))->toHaveCount(1);
});

test('when the bridge cannot list the skills, "/" says why, and nothing is kept to ask again', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();
    Http::fake(['http://bridge.test:4455/skills*' => Http::sequence()
        ->push(['error' => 'boom'], 500)
        ->push(['skills' => [['name' => 'larapilot-inception', 'description' => 'PRD', 'source' => '.claude/skills']]])]);

    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation]);
    $chat->call('skills')->assertReturned(fn (array $answer) => $answer['skills'] === [] && str_contains((string) $answer['error'], 'could not be read') && str_contains((string) $answer['error'], 'boom'));
    $chat->call('skills')->assertReturned(fn (array $answer) => $answer['error'] === null && $answer['skills'][0]['name'] === 'larapilot-inception');
});

function askedQuestions(Conversation $conversation): PermissionRequest
{
    $conversation->forceFill(['status' => ConversationStatus::WaitingPermission])->save();

    return PermissionRequest::factory()->create([
        'conversation_id' => $conversation->id,
        'request_id' => 'req_q',
        'tool_name' => 'AskUserQuestion',
        'description' => null,
        'input' => ['questions' => [
            ['question' => 'Effort (current: STANDARD) — how deep should Larapilot work?', 'header' => 'Effort', 'multiSelect' => false, 'options' => [
                ['label' => 'STANDARD', 'description' => 'normal depth (default)'],
                ['label' => 'ECO', 'description' => 'save tokens'],
                ['label' => 'MAX', 'description' => 'deep on every flow'],
            ]],
            ['question' => 'Which seams should the plan cover?', 'header' => 'Seams', 'multiSelect' => true, 'options' => [
                ['label' => 'API', 'description' => 'the JSON API'],
                ['label' => 'Admin', 'description' => 'the back office'],
            ]],
        ]],
    ]);
}

test('Claude\'s questions show as a card with their options, not as a permission to allow', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();
    askedQuestions($conversation);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->assertSee('Claude has 2 questions for you')
        ->assertSee('how deep should Larapilot work?')
        ->assertSee('deep on every flow')
        ->assertSee('Which seams should the plan cover?')
        ->assertDontSee('Claude wants to run AskUserQuestion')
        ->assertDontSee('wants to run AskUserQuestion');
});

test('answering sends each question with the chosen labels, or the person\'s own words, to the bridge', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();
    $request = askedQuestions($conversation);

    Http::fake(['http://bridge.test:4455/*' => Http::response(['state' => 'running'])]);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->call('answer', $request->uuid)
        ->assertHasErrors(['choices.0', 'choices.1'])
        ->assertDispatched('question-step', step: 0)
        ->set('choices.0', 'MAX')
        ->call('answer', $request->uuid)
        ->assertHasErrors(['choices.1'])
        ->assertDispatched('question-step', step: 1)
        ->set('choices.1', ['Admin', 'API', 'Not an option'])
        ->set('others.1', 'the webhooks')
        ->call('answer', $request->uuid)
        ->assertHasNoErrors();

    Http::assertSent(fn (Request $sent) => $sent->url() === "http://bridge.test:4455/conversations/{$conversation->id}/permissions/req_q"
        && $sent['behavior'] === 'allow'
        && $sent['answers'] === [
            'Effort (current: STANDARD) — how deep should Larapilot work?' => 'MAX',
            'Which seams should the plan cover?' => 'API, Admin, the webhooks',
        ]);

    expect($request->refresh()->status)->toBe(PermissionStatus::Allowed)
        ->and($request->input['answers']['Which seams should the plan cover?'])->toBe('API, Admin, the webhooks')
        ->and($conversation->refresh()->status)->toBe(ConversationStatus::Running);
});

test('skipping Claude\'s questions lets it go on with its own judgement', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();
    $request = askedQuestions($conversation);

    Http::fake(['http://bridge.test:4455/*' => Http::response(['state' => 'running'])]);

    Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation])
        ->call('skip', $request->uuid);

    Http::assertSent(fn (Request $sent) => str_ends_with($sent->url(), '/permissions/req_q')
        && $sent['behavior'] === 'deny'
        && str_contains((string) $sent['message'], 'own judgement')
        && ! isset($sent['answers']));

    expect($request->refresh()->status)->toBe(PermissionStatus::Denied);
});

test('about to write, the bridge starts the CLI of the next turn with the turn\'s settings', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['model' => 'claude-opus-5-5']);
    Http::fake(['http://bridge.test:4455/*' => Http::response(['warmed' => true])]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('warm');
    app()->terminate();

    Http::assertSent(fn (Request $sent) => $sent->url() === "http://bridge.test:4455/conversations/{$conversation->id}/warm"
        && $sent['model'] === 'claude-opus-5-5' && ! isset($sent['text']) && isset($sent['callback']['token']) && is_array($sent['allowed_tools']));
});

test('no warming while Claude works', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);
    Http::fake();

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('warm');
    app()->terminate();

    Http::assertNotSent(fn (Request $sent) => str_ends_with($sent->url(), '/warm'));
});

test('a turn Claude starts on its own (background subagents finishing) ends like any other: the person can write again', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Idle]);
    $post = fn (array $events) => $this->withToken((string) $workspace->callback_token)->postJson(route('api.bridge.events'), ['conversation' => (string) $conversation->id, 'events' => $events])->assertOk();

    // woken: it writes, which marks the conversation working…
    $post([['type' => 'text', 'text' => 'Riprendo dal punto in cui ero: i due inventari del legacy sono arrivati.', 'message_id' => 'msg_w']]);
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Running);

    // …and its result, marked woken, sets it free
    $post([['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'session_id' => 'sess-1', 'woken' => true, 'result' => 'Domande per te']]);
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Idle);
});

test('Interrupt frees a conversation the bridge has nothing running for', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $conversation = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);
    Http::fake(['http://bridge.test:4455/*' => Http::response(['key' => (string) $conversation->id, 'state' => 'idle', 'alive' => true, 'pending_permissions' => []])]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('interrupt');

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Idle);
});

test('while the bridge still works on a turn, Interrupt leaves the state to the events that will come', function () {
    [$user, $project, $workspace] = memberWithRunningWorkspace();
    $busy = Conversation::factory()->forWorkspace($workspace)->create(['status' => ConversationStatus::Running]);
    Http::fake(['http://bridge.test:4455/*' => Http::response(['state' => 'running'])]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $busy])->call('interrupt');

    expect($busy->fresh()->status)->toBe(ConversationStatus::Running);
});
