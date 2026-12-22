<?php

namespace App\Chat;

use App\Models\Message;
use Closure;

/**
 * The messages of a conversation as the rows the chat draws, in order. The
 * work of a subagent goes inside its card, and subagents started together sit
 * side by side; several looks in a row (files read, searches) fold into one
 * line; a turn that is over ends with what it took and what it changed, and
 * the way to copy its answer.
 *
 * @phpstan-type Lines array{added: int, removed: int}
 * @phpstan-type Turn array{seconds: int, tools: int, files: array<string, Lines>, answer: ?int}
 * @phpstan-type Row array{agents: bool, kind: 'agents'|'looked'|'message'|'turn', messages: non-empty-list<Message>, turn?: Turn}
 */
final class Timeline
{
    /** @var list<Row> */
    private array $rows = [];

    /** @var list<Message> rows that go together, until another kind comes */
    private array $group = [];

    private bool $ofAgents = false;

    /** The message that started the turn being read, and the last one of it so far. */
    private ?Message $opened = null;

    private ?Message $latest = null;

    private int $tools = 0;

    /** The agent's last words so far: what the turn answers. */
    private ?int $answer = null;

    /** @var array<string, Lines> */
    private array $files = [];

    /**
     * @param  Closure(Message): ToolCall  $call
     */
    private function __construct(private readonly Closure $call) {}

    /**
     * @param  iterable<Message>  $messages
     * @param  Closure(Message): ToolCall  $call  a call with its result
     * @param  bool  $busy  the last turn still runs: it has no end yet
     * @return list<Row>
     */
    public static function rows(iterable $messages, Closure $call, bool $busy): array
    {
        $timeline = new self($call);

        foreach ($messages as $message) {
            $timeline->read($message);
        }

        $timeline->closeGroup();

        if (! $busy) {
            $timeline->closeTurn();
        }

        return $timeline->rows;
    }

    /** A message of the person's that started a turn: one read by a turn already running did not. */
    public static function opensTurn(Message $message): bool
    {
        return $message->isFromUser() && ! ($message->payload['steered'] ?? false);
    }

    private function read(Message $message): void
    {
        if (self::opensTurn($message)) {
            $this->closeGroup();
            $this->closeTurn();
            $this->opened = $message;
        }

        // files put back after the turn: a mark of its own, not something the turn did
        if ($message->kind === Message::KIND_NOTICE && ($message->payload['level'] ?? null) === 'restored') {
            $this->closeGroup();
            $this->closeTurn();
        }

        $this->latest = $message;

        if ($message->kind === Message::KIND_TOOL_RESULT || filled($message->payload['parent_tool_use_id'] ?? null)) {
            return;
        }

        $call = $message->kind === Message::KIND_TOOL_USE ? ($this->call)($message) : null;

        if ($call !== null) {
            $this->tools++;
            $this->count($call);
        }

        if ($message->kind === Message::KIND_TEXT && ! $message->isFromUser()) {
            $this->answer = $message->id;
        }

        $agent = $message->isAgentCall();
        $looks = $call !== null && $call->looks();

        if (! $agent && ! $looks) {
            $this->closeGroup();
            $this->rows[] = ['agents' => false, 'kind' => 'message', 'messages' => [$message]];

            return;
        }

        if ($agent !== $this->ofAgents) {
            $this->closeGroup();
        }

        $this->ofAgents = $agent;
        $this->group[] = $message;
    }

    private function closeGroup(): void
    {
        if ($this->group !== []) {
            $this->rows[] = [
                'agents' => $this->ofAgents,
                // one look alone is a row like any other
                'kind' => $this->ofAgents ? 'agents' : (count($this->group) > 1 ? 'looked' : 'message'),
                'messages' => $this->group,
            ];
        }

        $this->group = [];
    }

    private function closeTurn(): void
    {
        if ($this->opened === null) {
            return;
        }

        if ($this->tools > 0 || $this->answer !== null) {
            $this->rows[] = [
                'agents' => false,
                'kind' => 'turn',
                'messages' => [$this->opened],
                'turn' => [
                    'seconds' => (int) $this->opened->created_at?->diffInSeconds($this->latest?->created_at),
                    'tools' => $this->tools,
                    'files' => $this->files,
                    'answer' => $this->answer,
                ],
            ];
        }

        $this->opened = null;
        $this->answer = null;
        $this->tools = 0;
        $this->files = [];
    }

    private function count(ToolCall $call): void
    {
        if ($call->state() !== ToolCall::DONE) {
            return;
        }

        $lines = $call->changedLines();

        foreach ($call->changedFiles() as $path) {
            $this->files[$path] = [
                'added' => ($this->files[$path]['added'] ?? 0) + $lines['added'],
                'removed' => ($this->files[$path]['removed'] ?? 0) + $lines['removed'],
            ];
        }
    }
}
