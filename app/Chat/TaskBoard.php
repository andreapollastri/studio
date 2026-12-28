<?php

namespace App\Chat;

use App\Models\Message;

/**
 * The agent's own list of what it has to do, as it stands now: written whole
 * each time (TodoWrite, Codex's plan) or one task at a time (TaskCreate and
 * TaskUpdate). The chat keeps it in sight above the input while it works.
 *
 * @phpstan-type Task array{content: string, status: string}
 */
final class TaskBoard
{
    /**
     * @param  list<Task>  $tasks
     */
    private function __construct(public readonly array $tasks) {}

    /**
     * @param  iterable<Message>  $messages  the conversation's, in order
     * @param  iterable<array-key, Message>  $results  by the id of their call
     */
    public static function from(iterable $messages, iterable $results = []): self
    {
        $tasks = [];
        $results = is_array($results) ? $results : iterator_to_array($results);

        foreach ($messages as $message) {
            // a subagent's list is its own
            if ($message->kind !== Message::KIND_TOOL_USE || filled($message->payload['parent_tool_use_id'] ?? null)) {
                continue;
            }

            $call = ToolCall::of($message);

            if ($call->tool === 'TodoWrite') {
                $tasks = $call->todos();

                continue;
            }

            if ($call->tool === 'TaskCreate') {
                // "Task #3 created successfully: …": the number the updates speak of
                $id = preg_match('/#(\w+)/', (string) ($results[$message->tool_use_id] ?? null)?->content, $m) ? $m[1] : (string) (count($tasks) + 1);
                $tasks['#'.$id] = ['content' => (string) ($call->input['subject'] ?? ''), 'status' => 'pending'];

                continue;
            }

            if ($call->tool === 'TaskUpdate' && isset($tasks['#'.($call->input['taskId'] ?? '')])) {
                $key = '#'.$call->input['taskId'];

                if (($call->input['status'] ?? null) === 'deleted') {
                    unset($tasks[$key]);

                    continue;
                }

                $tasks[$key] = [
                    'content' => (string) ($call->input['subject'] ?? $tasks[$key]['content']),
                    'status' => (string) ($call->input['status'] ?? $tasks[$key]['status']),
                ];
            }
        }

        return new self(array_values($tasks));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<Task>
     */
    public static function items(array $input): array
    {
        $items = [];

        foreach ((array) ($input['todos'] ?? $input['items'] ?? []) as $todo) {
            if (is_array($todo) && is_string($todo['content'] ?? null) && $todo['content'] !== '') {
                $status = strtolower((string) ($todo['status'] ?? 'pending'));
                $items[] = [
                    'content' => $todo['content'],
                    'status' => match (true) {
                        str_contains($status, 'complet') => 'completed',
                        str_contains($status, 'progress') => 'in_progress',
                        default => 'pending',
                    },
                ];
            }
        }

        return $items;
    }

    public function isEmpty(): bool
    {
        return $this->tasks === [];
    }

    public function done(): int
    {
        return count(array_filter($this->tasks, fn (array $task) => $task['status'] === 'completed'));
    }

    public function isComplete(): bool
    {
        return ! $this->isEmpty() && $this->done() === count($this->tasks);
    }

    /** What it is on now, or what comes next. */
    public function current(): ?string
    {
        foreach (['in_progress', 'pending'] as $status) {
            foreach ($this->tasks as $task) {
                if ($task['status'] === $status) {
                    return $task['content'];
                }
            }
        }

        return null;
    }
}
