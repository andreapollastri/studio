<?php

use App\Chat\Diff;
use App\Chat\Markdown;
use App\Chat\TaskBoard;
use App\Chat\Timeline;
use App\Chat\ToolCall;
use App\Models\Message;

/** A call and, when it has one, its result: not stored, as the presenters only read them. */
function toolCall(string $name, array $input = [], ?string $output = null, array $answered = [], ?string $root = '/srv/shop', bool $working = false): ToolCall
{
    static $n = 0;
    $id = 'toolu_'.++$n;
    $call = new Message(['role' => 'assistant', 'kind' => Message::KIND_TOOL_USE, 'content' => $name, 'tool_use_id' => $id, 'payload' => ['name' => $name, 'input' => $input]]);
    $result = $output === null ? null : new Message(['role' => 'tool', 'kind' => Message::KIND_TOOL_RESULT, 'content' => $output, 'tool_use_id' => $id, 'payload' => $answered]);

    return ToolCall::of($call, $result, $root, $working);
}

function said(string $role, string $kind, string $content, array $more = []): Message
{
    static $id = 0;
    $message = new Message(['role' => $role, 'kind' => $kind, 'content' => $content, ...$more]);
    $message->id = ++$id;
    $message->created_at = now();

    return $message;
}

test('a call says the file as the repository knows it, and opens only what is in it', function () {
    expect(toolCall('Read', ['file_path' => '/srv/shop/app/Models/Order.php'])->subject())->toBe('app/Models/Order.php')
        ->and(toolCall('Read', ['file_path' => '/srv/shop/app/Models/Order.php'])->file())->toBe('app/Models/Order.php')
        ->and(toolCall('Read', ['file_path' => '/etc/hosts'])->file())->toBeNull()
        ->and(toolCall('Edit', ['file_path' => '/etc/hosts'])->changedFiles())->toBe([])
        // a folder whose name only starts the same is not the repository
        ->and(toolCall('Read', ['file_path' => '/srv/shop-old/a.php'])->file())->toBeNull();
});

test('a call without an answer runs while the agent works, and was stopped once it does not', function () {
    expect(toolCall('Bash', ['command' => 'ls'], working: true)->state())->toBe(ToolCall::RUNNING)
        ->and(toolCall('Bash', ['command' => 'ls'])->state())->toBe(ToolCall::STOPPED)
        ->and(toolCall('Bash', ['command' => 'ls'], 'a')->state())->toBe(ToolCall::DONE)
        ->and(toolCall('Bash', ['command' => 'ls'], 'no', ['is_error' => true])->state())->toBe(ToolCall::FAILED)
        ->and(toolCall('Bash', ['command' => 'ls'], '', ['interrupted' => true])->state())->toBe(ToolCall::STOPPED);
});

test('a command that only reads is looking around; one that could write is not', function (string $command, bool $looks) {
    expect(toolCall('Bash', ['command' => $command])->looks())->toBe($looks);
})->with([
    ['ls -la app', true],
    ['cd app && grep -rn "shipped" . | head -20', true],
    ['git log --oneline -5 2>/dev/null', true],
    ['git branch -a', true],
    ['git branch new-one', false],
    ['find . -name "*.php"', true],
    ['find . -name "*.log" -delete', false],
    ['cat a.txt > b.txt', false],
    ['ls $(rm x)', false],
    ['ls && rm -rf build', false],
    ['php artisan test', false],
    ['', false],
]);

test('an edit that ran has the numbers of the file; one still to be allowed is compared here', function () {
    $ran = toolCall('Edit', ['file_path' => '/srv/shop/a.php'], 'ok', ['patch' => [['old' => 10, 'new' => 10, 'lines' => [' a', '-b', '+B', '+c', '\\ No newline at end of file']]], 'lines' => ['added' => 2, 'removed' => 1]])->diff();

    expect($ran?->added)->toBe(2)
        ->and($ran?->removed)->toBe(1)
        ->and(array_map(fn (array $row) => [$row['type'], $row['old'], $row['new'], $row['text']], $ran->rows ?? []))
        ->toBe([['same', 10, 10, 'a'], ['del', 11, null, 'b'], ['add', null, 11, 'B'], ['add', null, 12, 'c']]);

    $asked = toolCall('Edit', ['old_string' => "one\ntwo\nthree", 'new_string' => "one\nTWO\nthree"])->diff();

    expect(array_column($asked->rows ?? [], 'type'))->toBe(['same', 'del', 'add', 'same'])
        ->and(toolCall('Write', ['content' => "a\nb\n"])->diff()?->added)->toBe(2);
});

test('a comparison keeps what both sides have, and an enormous one is cut', function () {
    $diff = Diff::between([["a\nb\nc\nd", "a\nc\nx\nd"]]);
    expect(array_map(fn (array $row) => $row['type'].' '.$row['text'], $diff->rows))->toBe(['same a', 'del b', 'same c', 'add x', 'same d']);

    $long = Diff::between([['', implode("\n", range(1, 1000))]]);
    expect($long->cut)->toBeTrue()->and($long->rows)->toHaveCount(400)->and($long->added)->toBe(1000);
});

test('Markdown is drawn without what could act on the reader', function () {
    $html = Markdown::html("**ok** <script>alert(1)</script> [bad](javascript:alert(1)) [site](https://example.test) ![pixel](https://evil.test/?q=secret) [file](app/User.php)\n\n| a | b |\n|---|---|\n| 1 | 2 |");

    expect($html)->toContain('<strong>ok</strong>', '<table>', 'href="https://example.test"', 'rel="noopener noreferrer nofollow"')
        ->not->toContain('<script', 'javascript:', '<img', 'href="app/User.php"');
});

test('the to-dos are followed whichever way the agent writes them', function () {
    $written = said('assistant', Message::KIND_TOOL_USE, 'TodoWrite', ['tool_use_id' => 't1', 'payload' => ['name' => 'TodoWrite', 'input' => ['todos' => [
        ['content' => 'Read', 'status' => 'completed'], ['content' => 'Write', 'status' => 'in_progress'], ['content' => 'Test', 'status' => 'pending'],
    ]]]]);
    $board = TaskBoard::from([$written]);

    expect($board->done())->toBe(1)->and($board->current())->toBe('Write')->and($board->isComplete())->toBeFalse();

    $one = fn (string $id, string $name, array $input) => said('assistant', Message::KIND_TOOL_USE, $name, ['tool_use_id' => $id, 'payload' => ['name' => $name, 'input' => $input]]);
    $results = ['c1' => said('tool', Message::KIND_TOOL_RESULT, 'Task #7 created successfully: Read', ['tool_use_id' => 'c1'])];
    $board = TaskBoard::from([
        $one('c1', 'TaskCreate', ['subject' => 'Read']), $one('c2', 'TaskCreate', ['subject' => 'Write']),
        $one('u1', 'TaskUpdate', ['taskId' => '7', 'status' => 'completed']), $one('u2', 'TaskUpdate', ['taskId' => '2', 'status' => 'deleted']),
    ], $results);

    expect($board->tasks)->toBe([['content' => 'Read', 'status' => 'completed']])->and($board->isComplete())->toBeTrue();
});

test('reads in a row are one line, and a turn ends with what it did', function () {
    $use = fn (string $name, array $input, string $id) => said('assistant', Message::KIND_TOOL_USE, $name, ['tool_use_id' => $id, 'payload' => ['name' => $name, 'input' => $input]]);
    $messages = [
        said('user', Message::KIND_TEXT, 'Go'),
        $use('Read', ['file_path' => '/srv/shop/a.php'], 'r1'), $use('Bash', ['command' => 'ls'], 'r2'), $use('Grep', ['pattern' => 'x'], 'r3'),
        $use('Edit', ['file_path' => '/srv/shop/a.php', 'old_string' => 'a', 'new_string' => 'b'], 'e1'),
        $answer = said('assistant', Message::KIND_TEXT, 'Done'),
        said('user', Message::KIND_TEXT, 'Again'),
    ];
    $results = ['e1' => said('tool', Message::KIND_TOOL_RESULT, 'ok', ['tool_use_id' => 'e1', 'payload' => ['lines' => ['added' => 1, 'removed' => 1]]])];
    $rows = Timeline::rows($messages, fn (Message $message) => ToolCall::of($message, $results[$message->tool_use_id] ?? null, '/srv/shop'), true);

    expect(array_column($rows, 'kind'))->toBe(['message', 'looked', 'message', 'message', 'turn', 'message'])
        ->and($rows[1]['messages'])->toHaveCount(3)
        ->and($rows[4]['turn'])->toMatchArray(['tools' => 4, 'answer' => $answer->id])
        ->and(array_keys($rows[4]['turn']['files']))->toBe(['a.php']);
});
