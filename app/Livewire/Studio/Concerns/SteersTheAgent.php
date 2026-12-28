<?php

namespace App\Livewire\Studio\Concerns;

use App\Actions\Studio\DecidePermission;
use App\Actions\Studio\StartTurn;
use App\Agents\Agent;
use App\Bridge\BridgeClient;
use App\Bridge\BridgeException;
use App\Enums\ConversationStatus;
use App\Events\ConversationUpdated;
use App\Models\Message;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Json;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * What the person can do to the agent besides writing to it: tell it something
 * while it works, change how far it may go, approve its plan, stop one
 * subagent, see and free its memory, put the files back as they were.
 */
trait SteersTheAgent
{
    /** @var array{message: int, files: list<string>, insertions: int, deletions: int}|null the restore being asked */
    #[Locked]
    public ?array $rewinding = null;

    /** The queued message goes into the turn that runs, instead of waiting for its end. */
    public function steer(StartTurn $start): void
    {
        $this->authorize('update', $this->conversation);

        $this->conversation->refresh();
        $text = (string) $this->conversation->follow_up;
        $files = $this->conversation->follow_up_files ?? [];

        if (! $start->take($this->conversation, $this->conversation->getRawOriginal('follow_up'))) {
            $this->reload();

            return;
        }

        try {
            if (! $start->steer($this->conversation, $text, $files)) {
                // the turn ended while the button was pressed, or this agent takes one message at a time
                $start->handle($this->conversation->refresh(), $text, $files);
            }
        } catch (BridgeException|InvalidArgumentException $e) {
            $start->queue($this->conversation->refresh(), $text, force: true, files: $files);
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }

        $this->reload();
    }

    /** The queued message back in the input, to change it. */
    public function editFollowUp(StartTurn $start): void
    {
        $this->authorize('update', $this->conversation);

        $this->conversation->refresh();
        $text = (string) $this->conversation->follow_up;
        $files = $this->conversation->follow_up_files ?? [];

        if ($start->take($this->conversation, $this->conversation->getRawOriginal('follow_up'))) {
            $this->attached = array_slice([...$files, ...$this->attached], 0, self::MAX_ATTACHED);
            $this->dispatch('chat-write', text: $text);
        }

        $this->reload();
    }

    /**
     * Another mode, from now: the agent at work takes it at its next action when it can, otherwise the
     * next message does.
     */
    public function changeMode(string $mode): void
    {
        $this->authorize('update', $this->conversation);

        if (! in_array($mode, $this->allowedModes(), true)) {
            Flux::toast(variant: 'warning', text: __('Your role cannot use this mode.'));

            return;
        }

        $this->conversation->forceFill(['permission_mode' => $mode])->save();
        $this->mode = $mode;

        if ($this->applyMode() === false) {
            Flux::toast(text: __('This turn goes on as it started: ":mode" applies from the next message.', ['mode' => $this->conversation->modeLabel()]));
        }

        $this->reload();
    }

    /**
     * The saved mode, given to the process that is there. True or false when a turn runs (the person
     * waits to know); null when nothing does: it is told after the response, and the next turn has it
     * either way.
     */
    private function applyMode(): ?bool
    {
        $conversation = $this->conversation;

        if ($conversation->runsOn() !== Agent::Claude || ! $conversation->workspace->isRunning()) {
            return $conversation->isBusy() ? false : null;
        }

        $tell = fn (): bool => (bool) ((new BridgeClient($conversation->workspace))->setMode($conversation, $conversation->permission_mode)['applied'] ?? false);

        if ($conversation->isBusy()) {
            return (bool) rescue($tell, false, report: false);
        }

        app()->terminating(fn () => rescue($tell, report: false));

        return null;
    }

    /** The plan is good: the agent goes on with it, in the mode chosen. */
    public function approvePlan(string $permissionId, string $mode): void
    {
        $this->authorize('update', $this->conversation);

        if ($mode === 'plan' || ! in_array($mode, $this->allowedModes(), true)) {
            Flux::toast(variant: 'warning', text: __('Your role cannot use this mode.'));

            return;
        }

        $request = $this->conversation->permissionRequests()->where('uuid', $permissionId)->firstOrFail();

        try {
            app(DecidePermission::class)->handle($request, auth()->user(), true, mode: $mode);
            $this->mode = $mode;
        } catch (InvalidArgumentException $e) {
            Flux::toast(variant: 'warning', text: $e->getMessage());
        }

        $this->reload();
    }

    /**
     * What fills the agent's memory, as `/context` breaks it down.
     *
     * @return array{total: ?int, max: ?int, categories: list<array{name: string, tokens: int, kind: string}>, error: ?string}
     */
    #[Json]
    public function contextUsage(): array
    {
        $this->authorize('view', $this->conversation);

        try {
            $usage = Cache::remember('studio.context.'.$this->conversation->id, 5, fn () => (new BridgeClient($this->conversation->workspace))->context($this->conversation));
        } catch (Throwable $e) {
            $asleep = $e instanceof BridgeException && in_array($e->getCode(), [404, 409], true);

            return ['total' => null, 'max' => null, 'categories' => [], 'error' => $asleep ? __('The breakdown comes with the next message: the agent is asleep now.') : $e->getMessage()];
        }

        $categories = array_values(array_filter($usage['categories'], fn (array $row) => $row['kind'] === 'used' && $row['tokens'] > 0));
        usort($categories, fn (array $a, array $b) => $b['tokens'] <=> $a['tokens']);

        return [
            'total' => $usage['total'],
            'max' => $usage['max'],
            'categories' => array_map(fn (array $row) => ['name' => $row['name'], 'tokens' => $row['tokens'], 'kind' => $row['kind']], $categories),
            'error' => null,
        ];
    }

    /** The conversation summarised to make room, now rather than when it is full. */
    public function compact(StartTurn $start): void
    {
        $this->authorize('update', $this->conversation);

        if ($this->conversation->runsOn() !== Agent::Claude || $this->conversation->isBusy()) {
            return;
        }

        $this->begin(fn () => $start->handle($this->conversation, '/compact'));
    }

    /** One subagent stops; the rest goes on. */
    public function stopTask(string $toolUseId): void
    {
        $this->authorize('update', $this->conversation);

        $call = $this->conversation->messages()->where('kind', Message::KIND_TOOL_USE)->where('tool_use_id', $toolUseId)->firstOrFail();
        $task = (string) ($call->payload['task']['id'] ?? '');

        try {
            (new BridgeClient($this->conversation->workspace))->stopTask($this->conversation, $task);
        } catch (BridgeException $e) {
            if ($e->getCode() !== 404) {
                Flux::toast(variant: 'danger', text: $e->getMessage());
            } else {
                // the bridge has no such task: it ended, and its end never got here
                $call->forceFill(['payload' => [...(array) $call->payload, 'task' => [...(array) ($call->payload['task'] ?? []), 'status' => 'stopped', 'finished_at' => now()->toIso8601String()]]])->save();
            }
        }

        $this->reload();
    }

    /** What going back to before this message would change, for the person to confirm. */
    public function askRewind(int $messageId): void
    {
        $this->authorize('update', $this->conversation);

        $message = $this->rewindable($messageId);

        if ($message === null) {
            return;
        }

        try {
            $look = (new BridgeClient($this->conversation->workspace))->rewind($this->conversation, (string) $message->agent_uuid, true);
        } catch (BridgeException $e) {
            Flux::toast(variant: 'warning', text: $e->getCode() === 409 ? __('Claude Code has no checkpoint of the files for this message: they can still go back from the Git tab.') : $e->getMessage());

            return;
        }

        if ($look['files'] === []) {
            Flux::toast(text: __('Nothing to restore: no file was edited since this message.'));

            return;
        }

        $this->rewinding = ['message' => $message->id, 'files' => $look['files'], 'insertions' => $look['insertions'], 'deletions' => $look['deletions']];
        Flux::modal('rewind')->show();
    }

    /** The files the agent edited since this message, as they were before it. */
    public function rewind(): void
    {
        $this->authorize('update', $this->conversation);

        $message = $this->rewinding === null ? null : $this->rewindable($this->rewinding['message']);

        if ($message === null) {
            return;
        }

        $files = $this->rewinding['files'];

        try {
            (new BridgeClient($this->conversation->workspace))->rewind($this->conversation, (string) $message->agent_uuid, false);
        } catch (BridgeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        } finally {
            $this->rewinding = null;
            Flux::modal('rewind')->close();
        }

        $this->conversation->messages()->create([
            'role' => Message::ROLE_SYSTEM,
            'kind' => Message::KIND_NOTICE,
            'content' => trans_choice(':count file is back to how it was before “:message”|:count files are back to how they were before “:message”', count($files), ['message' => Str::limit(Str::squish((string) $message->content), 60)]),
            'payload' => ['level' => 'restored', 'files' => $files],
        ]);

        ConversationUpdated::dispatch($this->conversation->uuid, 'messages', ['kinds' => ['notice'], 'status' => $this->conversation->status->value]);
        $this->reload();
    }

    private function rewindable(int $messageId): ?Message
    {
        if ($this->conversation->isBusy()) {
            Flux::toast(variant: 'warning', text: __(':Agent is working: stop it before you restore the files.', ['agent' => $this->conversation->agentLabel()]));

            return null;
        }

        return $this->conversation->messages()->where('role', Message::ROLE_USER)->whereNotNull('agent_uuid')->find($messageId);
    }

    /** The last message again, after a turn that failed. */
    public function retry(StartTurn $start): void
    {
        $this->authorize('update', $this->conversation);

        $message = $this->conversation->messages()->where('role', Message::ROLE_USER)->latest('id')->first();

        if ($message === null || $this->conversation->status !== ConversationStatus::Failed) {
            return;
        }

        $this->begin(fn () => $start->handle($this->conversation, (string) $message->content, $message->attachments()));
    }

    private function begin(callable $start): void
    {
        try {
            $start();
        } catch (InvalidArgumentException $e) {
            Flux::toast(variant: 'warning', text: $e->getMessage());
        }

        $this->reload();
    }
}
