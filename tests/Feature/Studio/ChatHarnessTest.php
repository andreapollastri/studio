<?php

use App\Enums\ConversationStatus;
use App\Enums\PermissionStatus;
use App\Events\ConversationUpdated;
use App\Livewire\Studio\Chat;
use App\Livewire\Studio\SidePane;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\PermissionRequest;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

function atWork(array $conversation = [], string $role = 'pm'): array
{
    $user = User::factory()->{$role}()->create();
    $project = Project::factory()->create(['name' => 'Shop']);
    $project->members()->attach($user);
    $workspace = Workspace::factory()->running()->create(['project_id' => $project->id, 'user_id' => $user->id, 'path' => '/srv/shop']);

    return [$user, $workspace, Conversation::factory()->forWorkspace($workspace)->create($conversation)];
}

function bridgeSays(Workspace $workspace, Conversation $conversation, array $events, ?string $stream = null)
{
    return test()->withToken((string) $workspace->callback_token)
        ->postJson(route('api.bridge.events'), ['conversation' => $conversation->id, 'events' => $events, ...($stream ? ['stream' => $stream] : [])]);
}

// ------------------------------------------------------- what the bridge says --

test('a batch the bridge sends again is written once, and the rest of it still arrives', function () {
    [, $workspace, $conversation] = atWork(['status' => ConversationStatus::Running]);
    $one = ['type' => 'text', 'text' => 'One', 'seq' => 1];
    $two = ['type' => 'text', 'text' => 'Two', 'seq' => 2];

    bridgeSays($workspace, $conversation, [$one], 'run-a')->assertOk()->assertJson(['applied' => 1]);
    bridgeSays($workspace, $conversation, [$one, $two], 'run-a')->assertOk()->assertJson(['applied' => 1]);
    // the bridge started again: it counts from one
    bridgeSays($workspace, $conversation, [['type' => 'text', 'text' => 'Three', 'seq' => 1]], 'run-b')->assertJson(['applied' => 1]);

    expect($conversation->messages()->pluck('content')->all())->toBe(['One', 'Two', 'Three']);
});

test('text as it is typed is passed on and never stored', function () {
    Event::fake([ConversationUpdated::class]);
    [, $workspace, $conversation] = atWork(['status' => ConversationStatus::Running]);

    bridgeSays($workspace, $conversation, [
        ['type' => 'text_delta', 'text' => 'Hel'],
        ['type' => 'tool_input', 'id' => 't1', 'name' => 'Write', 'subject' => $conversation->root().'/app/Order.php', 'lines' => 12],
    ])->assertOk();

    expect($conversation->messages()->count())->toBe(0);
    Event::assertDispatched(fn (ConversationUpdated $event) => $event->kind === 'tool_input' && $event->data === ['id' => 't1', 'label' => 'Writing', 'subject' => 'app/Order.php', 'lines' => 12]);
    Event::assertNotDispatched(fn (ConversationUpdated $event) => $event->kind === 'messages');
});

test('an edit keeps its hunks, a summary marks where, and the mode the agent moved to is the conversation\'s', function () {
    [$user, $workspace, $conversation] = atWork(['status' => ConversationStatus::Running]);

    bridgeSays($workspace, $conversation, [
        ['type' => 'tool_use', 'id' => 'e1', 'name' => 'Edit', 'input' => ['file_path' => $conversation->root().'/a.php', 'old_string' => 'two', 'new_string' => 'TWO']],
        ['type' => 'tool_result', 'tool_use_id' => 'e1', 'content' => 'The file has been updated.', 'patch' => [['old' => 41, 'new' => 41, 'lines' => ['-two', '+TWO']]], 'lines' => ['added' => 1, 'removed' => 1]],
        ['type' => 'compact', 'trigger' => 'auto', 'pre_tokens' => 180000, 'post_tokens' => 20000],
        ['type' => 'mode', 'permission_mode' => 'acceptEdits'],
        ['type' => 'mode', 'permission_mode' => 'nonsense'],
    ])->assertOk();

    expect($conversation->refresh()->permission_mode)->toBe('acceptEdits');

    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->assertSee('a.php')
        ->assertSee('Conversation compacted to make room')
        // the body of a row is not sent until it is opened
        ->assertDontSee('TWO');

    $id = $conversation->messages()->where('kind', Message::KIND_TOOL_USE)->value('id');
    expect($chat->instance()->toolBody($id))->toContain('TWO', '41');
});

// ------------------------------------------------------------------- steering --

test('a queued message can go into the turn that runs', function () {
    [$user, , $conversation] = atWork(['status' => ConversationStatus::Running, 'follow_up' => 'use a scope', 'follow_up_files' => [['name' => 'a.png', 'kept' => 'k-a.png', 'bytes' => 3, 'image' => true]]]);
    Http::fake(['*/steer' => Http::response(['accepted' => true])]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('steer')->assertSee('added to the turn');

    $message = $conversation->messages()->sole();
    expect($message->content)->toBe('use a scope')
        ->and($message->payload['steered'])->toBeTrue()
        ->and($conversation->refresh()->follow_up)->toBeNull()
        ->and($conversation->follow_up_files)->toBeNull();
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), "/conversations/{$conversation->id}/steer")
        && $request['text'] === 'use a scope' && $request['uuid'] === $message->agent_uuid && $request['attachments'] === ['k-a.png']);
});

test('a message steered too late is not lost', function (int $status, bool $queued) {
    [$user, , $conversation] = atWork(['status' => ConversationStatus::Running, 'follow_up' => 'use a scope']);
    Http::fake(['*/steer' => Http::response(['error' => 'no'], $status), '*' => Http::response(['ok' => true])]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('steer');

    expect($conversation->refresh()->follow_up)->toBe('use a scope')->and($conversation->messages()->count())->toBe(0);
})->with([[409, true], [500, true]]);

test('a queued message goes back in the input with its files, to be changed', function () {
    $file = ['name' => 'a.log', 'kept' => 'k-a.log', 'bytes' => 3, 'image' => false];
    [$user, , $conversation] = atWork(['status' => ConversationStatus::Running, 'follow_up' => 'use a scope', 'follow_up_files' => [$file]]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->call('editFollowUp')
        ->assertDispatched('chat-write', text: 'use a scope')
        ->assertSet('attached', [$file]);

    expect($conversation->refresh()->follow_up)->toBeNull();
});

test('the mode changes on the agent at work, within what the role may use', function () {
    [$user, , $conversation] = atWork(['status' => ConversationStatus::Running]);
    Http::fake(['*/mode' => Http::response(['applied' => true])]);
    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation]);

    $chat->call('changeMode', 'plan')->assertSet('mode', 'plan');
    expect($conversation->refresh()->permission_mode)->toBe('plan');
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/mode') && $request['permission_mode'] === 'plan');

    $chat->call('changeMode', 'bypassPermissions');
    expect($conversation->refresh()->permission_mode)->toBe('plan');
});

test('a plan is approved in the mode chosen for its work', function () {
    [$user, , $conversation] = atWork(['status' => ConversationStatus::WaitingPermission, 'permission_mode' => 'plan']);
    $plan = PermissionRequest::factory()->create(['conversation_id' => $conversation->id, 'tool_name' => 'ExitPlanMode', 'input' => ['plan' => "# Add shipping\n\n1. A scope"], 'description' => null]);
    Http::fake(['*' => Http::response(['ok' => true])]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->assertSee('Add shipping')
        ->call('approvePlan', $plan->uuid, 'plan')
        ->call('approvePlan', $plan->uuid, 'acceptEdits');

    expect($plan->refresh()->status)->toBe(PermissionStatus::Allowed)->and($conversation->refresh()->permission_mode)->toBe('acceptEdits');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/permissions/') && $request['mode'] === 'acceptEdits');
});

test('a refusal can say what to do instead, and the chat keeps it next to the call', function () {
    [$user, , $conversation] = atWork(['status' => ConversationStatus::WaitingPermission]);
    $conversation->messages()->create(['role' => 'assistant', 'kind' => Message::KIND_TOOL_USE, 'content' => 'Bash', 'tool_use_id' => 'b1', 'payload' => ['name' => 'Bash', 'input' => ['command' => 'rm -rf build']]]);
    $request = PermissionRequest::factory()->create(['conversation_id' => $conversation->id, 'tool_use_id' => 'b1', 'input' => ['command' => 'rm -rf build']]);
    Http::fake(['*' => Http::response(['ok' => true])]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->assertSee('rm -rf build')
        ->call('deny', $request->uuid, 'use git clean')
        ->assertSee('use git clean');

    expect($request->refresh()->status)->toBe(PermissionStatus::Denied);
    Http::assertSent(fn (Request $sent) => str_contains((string) ($sent['message'] ?? ''), 'use git clean'));
});

// ---------------------------------------------------------------------- files --

test('a file is kept in the workspace before the message, which then names it', function () {
    [$user, , $conversation] = atWork();
    Http::fake([
        '*/attachments*' => Http::sequence()
            ->push(['name' => '1-shot.png', 'path' => '/x/1-shot.png', 'bytes' => 70, 'image' => true])
            ->push(['name' => '2-errors.log', 'path' => '/x/2-errors.log', 'bytes' => 5, 'image' => false]),
        '*' => Http::response(['accepted' => true], 202),
    ]);

    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->set('uploads', [UploadedFile::fake()->image('shot.png', 4, 4), UploadedFile::fake()->createWithContent('errors.log', "boom\n")])
        ->assertHasNoErrors()
        ->assertSet('uploads', []);

    expect(array_column($chat->get('attached'), 'kept'))->toBe(['1-shot.png', '2-errors.log'])
        ->and($chat->get('attached')[0])->toHaveKey('file')
        ->and($chat->get('attached')[1])->not->toHaveKey('file');

    // no words: the files are the message
    $chat->set('draft', '')->call('send')->assertSet('attached', []);

    expect($conversation->messages()->sole()->attachments())->toHaveCount(2);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/turns') && $request['attachments'] === ['1-shot.png', '2-errors.log']);
});

test('a file too large or one too many is said, and what was attached stays', function () {
    config(['studio.attachments.max_mb' => 1]);
    [$user, , $conversation] = atWork();
    Http::fake(['*/attachments*' => Http::response(['name' => 'kept.log', 'path' => '/x', 'bytes' => 1, 'image' => false])]);
    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation]);

    $chat->set('uploads', [UploadedFile::fake()->create('dump.sql', 2048)])->assertHasErrors('attached')->assertSet('attached', []);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/attachments'));

    $chat->set('uploads', [UploadedFile::fake()->create('a.log', 1)])->assertHasNoErrors();
    $chat->set('uploads', array_map(fn (int $n) => UploadedFile::fake()->create("{$n}.log", 1), range(1, 10)))->assertHasErrors('attached');
    expect($chat->get('attached'))->toHaveCount(1);

    $chat->call('detach', 'kept.log')->assertSet('attached', []);
});

test('the files go back to before a message, once the person has seen which', function () {
    [$user, , $conversation] = atWork();
    $message = $conversation->messages()->create(['role' => 'user', 'kind' => Message::KIND_TEXT, 'content' => 'Edit it', 'agent_uuid' => 'uuid-1']);
    Http::fake(['*/rewind' => Http::response(['files' => ['a.php'], 'insertions' => 1, 'deletions' => 2, 'done' => true])]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
        ->call('rewind') // nothing asked yet: nothing done
        ->call('askRewind', $message->id)
        ->assertSet('rewinding.files', ['a.php'])
        ->call('rewind')
        ->assertSet('rewinding', null)
        ->assertSee('is back to how it was before');

    expect(Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/rewind')))->toHaveCount(2);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/rewind') && $request['message_uuid'] === 'uuid-1' && $request['dry_run'] === false);
});

test('files are not restored under an agent at work', function () {
    [$user, , $conversation] = atWork(['status' => ConversationStatus::Running]);
    $message = $conversation->messages()->create(['role' => 'user', 'kind' => Message::KIND_TEXT, 'content' => 'Edit it', 'agent_uuid' => 'uuid-1']);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('askRewind', $message->id)->assertSet('rewinding', null);

    Http::assertNothingSent();
});

test('"@" finds files, and the memory is broken down by what fills it', function () {
    [$user, , $conversation] = atWork();
    Http::fake([
        '*/files/search*' => Http::response(['files' => [['path' => 'app/Order.php', 'type' => 'file'], ['nonsense'], ['path' => 'app', 'type' => 'dir']]]),
        '*/context' => Http::response(['model' => 'm', 'total' => 30, 'max' => 200, 'memory' => [], 'categories' => [
            ['id' => 'a', 'name' => 'Skills', 'tokens' => 10, 'kind' => 'used'], ['id' => 'b', 'name' => 'Messages', 'tokens' => 20, 'kind' => 'used'], ['id' => 'c', 'name' => 'Free', 'tokens' => 170, 'kind' => 'free'],
        ]]),
    ]);
    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->instance();

    expect($chat->searchFiles('ord'))->toBe([['path' => 'app/Order.php', 'type' => 'file'], ['path' => 'app', 'type' => 'dir']])
        ->and(array_column($chat->contextUsage()['categories'], 'name'))->toBe(['Messages', 'Skills']);
});

test('a turn that failed can be tried again with the same words and files', function () {
    $file = ['name' => 'a.log', 'kept' => 'k-a.log', 'bytes' => 3, 'image' => false];
    [$user, , $conversation] = atWork(['status' => ConversationStatus::Failed]);
    $conversation->messages()->create(['role' => 'user', 'kind' => Message::KIND_TEXT, 'content' => 'Try', 'payload' => ['attachments' => [$file]]]);
    Http::fake(['*' => Http::response(['accepted' => true], 202)]);

    Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('retry');

    expect($conversation->refresh()->status)->toBe(ConversationStatus::Running);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/turns') && $request['text'] === 'Try' && $request['attachments'] === ['k-a.log']);
});

test('one subagent stops; one the bridge does not know any more is marked as ended', function () {
    [$user, , $conversation] = atWork(['status' => ConversationStatus::Running]);
    $call = $conversation->messages()->create(['role' => 'assistant', 'kind' => Message::KIND_TOOL_USE, 'content' => 'Agent', 'tool_use_id' => 'a1', 'payload' => ['name' => 'Agent', 'input' => ['description' => 'Look'], 'task' => ['id' => 'k1', 'status' => 'running']]]);
    Http::fake(['*/tasks/k1/stop' => Http::sequence()->push(['ok' => true])->push(['error' => 'unknown'], 404)]);
    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation]);

    $chat->call('stopTask', 'a1');
    expect($call->refresh()->payload['task']['status'])->toBe('running');

    $chat->call('stopTask', 'a1');
    expect($call->refresh()->payload['task']['status'])->toBe('stopped');
});

test('the conversation is handed over as a Markdown file', function () {
    [$user, , $conversation] = atWork(['title' => 'Shipping']);
    $conversation->messages()->create(['role' => 'user', 'kind' => Message::KIND_TEXT, 'content' => 'Add a scope']);
    $conversation->messages()->create(['role' => 'assistant', 'kind' => Message::KIND_TOOL_USE, 'content' => 'Edit', 'tool_use_id' => 'e1', 'payload' => ['name' => 'Edit', 'input' => ['file_path' => $conversation->root().'/app/Order.php']]]);
    $conversation->messages()->create(['role' => 'assistant', 'kind' => Message::KIND_TEXT, 'content' => 'Done.']);

    $download = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('download')->assertFileDownloaded('shipping.md');

    expect(base64_decode((string) data_get($download->effects, 'download.content')))->toContain('# Shipping', "## {$user->name}", 'Add a scope', '- **Edit** `app/Order.php`', 'Done.');
});

test('a file named in the chat opens in the pane', function () {
    [$user, $workspace] = atWork();
    Http::fake(['*' => Http::response(['path' => '', 'entries' => []])]);

    Livewire::actingAs($user)->test(SidePane::class, ['workspace' => $workspace])
        ->dispatch('studio-open-file', path: 'app/Order.php')
        ->assertSet('tab', 'files')
        ->assertSet('openPath', 'app/Order.php')
        ->assertDispatched('studio-view', view: 'pane');
});

test('nobody reads or steers a conversation that is not theirs', function (string $method, array $arguments) {
    [$owner, , $conversation] = atWork(['status' => ConversationStatus::Running, 'follow_up' => 'x']);
    $chat = Livewire::actingAs($owner)->test(Chat::class, ['conversation' => $conversation]);

    test()->actingAs(User::factory()->pm()->create());
    $chat->call($method, ...$arguments);

    // what the browser asks as JSON (a file, a body) is refused in the answer rather than with the page's status
    in_array($method, ['contextUsage', 'searchFiles', 'source', 'toolBody'], true)
        ? expect($chat->effects['returnsMeta'][0]['status'] ?? null)->toBeGreaterThanOrEqual(400)->and($chat->effects['returns'][0] ?? null)->toBeNull()
        : $chat->assertForbidden();

    Http::assertNothingSent();
})->with([
    ['steer', []], ['editFollowUp', []], ['changeMode', ['plan']], ['compact', []], ['askRewind', [1]], ['retry', []],
    ['stopTask', ['a1']], ['contextUsage', []], ['searchFiles', ['a']], ['source', [1]], ['toolBody', [1]], ['download', []],
]);
