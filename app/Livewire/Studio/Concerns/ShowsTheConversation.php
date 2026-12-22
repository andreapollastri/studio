<?php

namespace App\Livewire\Studio\Concerns;

use App\Agents\Agent;
use App\Bridge\BridgeClient;
use App\Chat\Markdown;
use App\Chat\TaskBoard;
use App\Chat\Timeline;
use App\Chat\ToolCall;
use App\Chat\Transcript;
use App\Enums\PermissionStatus;
use App\Models\Message;
use App\Models\PermissionRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Json;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The conversation as the chat draws it. A long one is drawn from its end, a
 * window at a time, and what a tool read or printed is only sent when its row
 * is opened: the page is drawn again at every step of the agent, and should
 * cost the same on the first message and on the five hundredth.
 *
 * @phpstan-import-type Row from Timeline
 */
trait ShowsTheConversation
{
    /** How many of the last messages are drawn; "earlier messages" adds as many. */
    public const WINDOW = 300;

    #[Locked]
    public int $shown = self::WINDOW;

    /**
     * What the chat draws, in order: see Timeline.
     *
     * @return list<Row>
     */
    #[Computed]
    public function rows(): array
    {
        return Timeline::rows($this->messages(), fn (Message $message) => $this->call($message), $this->conversation->isBusy());
    }

    /**
     * The messages of each subagent, by the id of the call that started it.
     *
     * @return Collection<array-key, Collection<int, Message>>
     */
    #[Computed]
    public function children(): Collection
    {
        return $this->messages()
            ->filter(fn (Message $message) => filled($message->payload['parent_tool_use_id'] ?? null) && $message->kind !== Message::KIND_TOOL_RESULT)
            ->groupBy(fn (Message $message) => (string) $message->payload['parent_tool_use_id']);
    }

    /** @return Collection<int, Message> the last of them, in order */
    #[Computed]
    public function messages(): Collection
    {
        $messages = $this->conversation->messages()
            ->where('kind', '!=', 'raw')
            ->orderByDesc('id')
            ->limit($this->shown)
            ->get()
            ->reverse()
            ->values();

        // the long texts are asked of the cache together, not one query each
        Markdown::prepare($messages->where('kind', Message::KIND_TEXT)->reject(fn (Message $message) => $message->isFromUser())->map(fn (Message $message) => (string) $message->content));

        return $messages;
    }

    #[Computed]
    public function hasEarlier(): bool
    {
        $first = $this->messages()->first();

        return $first !== null && $this->messages()->count() >= $this->shown
            && $this->conversation->messages()->where('kind', '!=', 'raw')->where('id', '<', $first->id)->exists();
    }

    public function showEarlier(): void
    {
        $this->authorize('view', $this->conversation);
        $this->shown += self::WINDOW;
        $this->forgetDrawn();
    }

    /**
     * Tool results by the id of the call that produced them, to fold under the call.
     *
     * @return Collection<array-key, Message>
     */
    #[Computed]
    public function toolResults(): Collection
    {
        return $this->messages()->where('kind', Message::KIND_TOOL_RESULT)->keyBy('tool_use_id');
    }

    /**
     * What the person decided that a call has to show: the ones refused, and the questions answered.
     *
     * @return Collection<array-key, PermissionRequest>
     */
    #[Computed]
    public function decisions(): Collection
    {
        return $this->conversation->permissionRequests()
            ->whereNotNull('tool_use_id')
            ->where(fn ($query) => $query->where('status', PermissionStatus::Denied->value)->orWhere('tool_name', 'AskUserQuestion'))
            ->where('status', '!=', PermissionStatus::Pending->value)
            ->get()
            ->keyBy('tool_use_id');
    }

    /** The id of the message that started the turn that runs; everything after it is the turn's. */
    #[Computed]
    public function turnStart(): int
    {
        return (int) $this->messages()->last(fn (Message $message) => Timeline::opensTurn($message))?->id;
    }

    /** A tool call as the chat shows it. */
    public function call(Message $message): ToolCall
    {
        return ToolCall::of(
            $message,
            $this->toolResults()->get((string) $message->tool_use_id),
            $this->conversation->root(),
            $this->conversation->isBusy() && $message->id > $this->turnStart(),
            $this->decisions()->get((string) $message->tool_use_id),
        );
    }

    /** What the agent has on its list, while it works through it. */
    #[Computed]
    public function board(): ?TaskBoard
    {
        if (! $this->conversation->isBusy()) {
            return null;
        }

        $list = $this->messages()->filter(fn (Message $message) => $message->kind === Message::KIND_TOOL_USE
            && in_array(ToolCall::about((string) $message->content, [])->tool, ['TodoWrite', 'TaskCreate', 'TaskUpdate'], true));

        // a list this turn has not touched is an old one
        if ((int) $list->last()?->id < $this->turnStart()) {
            return null;
        }

        $board = TaskBoard::from($list, $this->toolResults());

        return $board->isEmpty() ? null : $board;
    }

    /** What a tool was given and what it answered, drawn when its row is opened. */
    #[Json]
    public function toolBody(int $messageId): string
    {
        $this->authorize('view', $this->conversation);

        $message = $this->conversation->messages()->where('kind', Message::KIND_TOOL_USE)->findOrFail($messageId);
        $result = $this->conversation->messages()->where('kind', Message::KIND_TOOL_RESULT)->where('tool_use_id', $message->tool_use_id)->first();
        $decision = $this->conversation->permissionRequests()->where('tool_use_id', $message->tool_use_id)->latest('id')->first();

        return view('livewire.studio.partials.chat.tool-body', [
            'call' => ToolCall::of($message, $result, $this->conversation->root(), $this->conversation->isBusy(), $decision),
        ])->render();
    }

    /** The Markdown a message was written in, to copy it. */
    #[Json]
    public function source(int $messageId): string
    {
        $this->authorize('view', $this->conversation);

        return (string) $this->conversation->messages()->findOrFail($messageId)->content;
    }

    /**
     * "@" in the input: files and folders of the workspace (or the sandbox) by name.
     *
     * @return list<array{path: string, type: string}>
     */
    #[Json]
    public function searchFiles(string $query): array
    {
        $this->authorize('update', $this->conversation);

        if (! $this->conversation->workspace->isRunning()) {
            return [];
        }

        try {
            return BridgeClient::for($this->conversation)->searchFiles(Str::limit($query, 200, ''));
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** The whole conversation as a Markdown file. */
    public function download(): StreamedResponse
    {
        $this->authorize('view', $this->conversation);

        $conversation = $this->conversation;

        return response()->streamDownload(
            fn () => Transcript::write($conversation),
            (Str::slug($conversation->displayTitle()) ?: 'conversation').'.md',
            ['Content-Type' => 'text/markdown; charset=UTF-8'],
        );
    }

    /**
     * The MCP servers the agent could not reach the last time it started: its tools are missing them.
     *
     * @return list<array{name: string, status: string}>
     */
    public function troubledServers(): array
    {
        if ($this->conversation->runsOn() !== Agent::Claude) {
            return [];
        }

        return array_values(array_filter($this->conversation->runtime['mcp_servers'] ?? [], fn (array $server) => in_array($server['status'], ['failed', 'needs-auth'], true)));
    }

    private function forgetDrawn(): void
    {
        unset($this->messages, $this->hasEarlier, $this->toolResults, $this->decisions, $this->turnStart, $this->pending, $this->rows, $this->children, $this->board);
    }
}
