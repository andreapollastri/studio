<?php

namespace App\Actions\Studio;

use App\Agents\Agent;
use App\Bridge\BridgeClient;
use App\Bridge\BridgeException;
use App\Enums\ConversationStatus;
use App\Events\ConversationUpdated;
use App\Inference\Inference;
use App\Jobs\SendTurn;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Records what the person said, marks the conversation as working, and
 * hands it to the bridge right after the response has gone: no queue, so a
 * message never waits behind a workspace being built or a site deploying.
 * The chat shows the message at once.
 *
 * While a turn still runs, a further message is kept as the conversation's
 * follow-up and started automatically when the turn ends (one at a time on
 * the agent; Studio holds the next one). Claude Code can also be told something
 * without waiting (steer): it reads the message at its next step.
 *
 * @phpstan-type Attached array{name: string, kept: string, bytes: int, image: bool, file?: string}
 */
final class StartTurn
{
    /**
     * @param  list<Attached>  $files  what the person attached, already in the workspace (see AttachesFiles)
     * @return Message|null the user message when a turn started; null when the text was queued as a follow-up
     */
    public function handle(Conversation $conversation, string $text, array $files = []): ?Message
    {
        $text = $this->words($text, $files);

        if ($text === '') {
            throw new InvalidArgumentException(__('The message is empty.'));
        }

        if (! $conversation->workspace->isRunning()) {
            throw new InvalidArgumentException(__('The workspace is not running: start it before writing.'));
        }

        if (! $conversation->acceptsMessages()) {
            throw new InvalidArgumentException($conversation->sandboxStatus() === Conversation::SANDBOX_CREATING
                ? __('The sandbox is still being prepared: write once it is ready.')
                : __('This conversation\'s sandbox is gone: start a new conversation to go on.'));
        }

        // An agent that has nothing to run on says so here, in words, before a turn fails on it.
        $this->ensureAgent($conversation);

        // One turn at a time on the agent: keep the next message here and send it when free.
        if ($conversation->isBusy()) {
            if ($this->queue($conversation, $text, files: $files)) {
                return null;
            }

            // the turn ended (and took the queue) while this was written: start it now
            $conversation->refresh();

            if ($conversation->isBusy()) {
                $this->queue($conversation, $text, force: true, files: $files);

                return null;
            }
        }

        return $this->begin($conversation, $text, $files);
    }

    /**
     * One more message for the turn that runs: Claude Code reads it between two steps and takes it
     * into account, where a queued one waits for the end. False when nothing runs any more, or the
     * agent takes one message at a time: the caller queues it, or starts a turn with it.
     *
     * @param  list<Attached>  $files
     */
    public function steer(Conversation $conversation, string $text, array $files = []): bool
    {
        $text = $this->words($text, $files);

        if ($text === '' || $conversation->status !== ConversationStatus::Running || $conversation->runsOn() !== Agent::Claude) {
            return false;
        }

        $uuid = (string) Str::uuid();

        try {
            (new BridgeClient($conversation->workspace))->steer($conversation, $text, $uuid, array_column($files, 'kept'));
        } catch (BridgeException $e) {
            // 409: the turn ended meanwhile; 404: a bridge that does not know this yet, or the conversation
            if (in_array($e->getCode(), [404, 409, 422], true)) {
                return false;
            }

            throw $e;
        }

        $this->record($conversation, $text, $uuid, $files, ['steered' => true]);
        ConversationUpdated::dispatch($conversation->uuid, 'messages', ['kinds' => ['user'], 'status' => $conversation->status->value]);

        return true;
    }

    /**
     * Files with no words are a message too.
     *
     * @param  list<Attached>  $files
     */
    private function words(string $text, array $files): string
    {
        $text = trim($text);

        return $text === '' && $files !== [] ? __('See the attached files.') : $text;
    }

    /**
     * Codex needs an account of the person's; the local agent needs the installation's
     * inference switched on with a model. (Claude and Cursor say it themselves, in the turn.)
     */
    private function ensureAgent(Conversation $conversation): void
    {
        $agent = $conversation->runsOn();

        if ($agent === Agent::Local && ! app(Inference::class)->ready()) {
            throw new InvalidArgumentException(__('Local inference is not available on this server right now. Choose another agent in Model & mode, or ask an administrator: Administration → Local inference says what is missing.'));
        }

        if ($agent === Agent::Codex && ! $conversation->user->hasCodex()) {
            throw new InvalidArgumentException(__('Codex has no account to run on: connect your ChatGPT plan or an OpenAI API key in Settings → Accounts, or choose another agent in Model & mode.'));
        }
    }

    /**
     * Add the text to the waiting follow-up: a second message while the turn runs goes after the
     * first, it does not replace it. Compare-and-set on what was read, so a follow-up the ending
     * turn takes meanwhile is not written back (and sent twice). False when the queue moved.
     *
     * @param  list<Attached>  $files
     */
    public function queue(Conversation $conversation, string $text, bool $force = false, array $files = []): bool
    {
        $text = $this->words($text, $files);
        $before = $conversation->getRawOriginal('follow_up');
        $waiting = trim((string) $before);
        $next = $waiting === '' ? $text : $waiting."\n\n".$text;

        $query = Conversation::query()->whereKey($conversation->getKey());

        if (! $force) {
            $before === null ? $query->whereNull('follow_up') : $query->where('follow_up', $before);
        }

        $files = [...($waiting === '' ? [] : ($conversation->follow_up_files ?? [])), ...$files];

        if ($query->update(['follow_up' => $next, 'follow_up_files' => $files === [] ? null : json_encode($files)]) !== 1) {
            return false;
        }

        $conversation->forceFill(['follow_up' => $next, 'follow_up_files' => $files === [] ? null : $files]);
        $conversation->syncOriginalAttributes(['follow_up', 'follow_up_files']);

        return true;
    }

    /**
     * After a turn ends (or a stuck conversation is healed), start the waiting follow-up if any.
     * The follow-up is taken with a conditional update: of two requests that end the same turn
     * (the bridge's result and the browser's interrupt) only one sends it.
     */
    public function flushFollowUp(Conversation $conversation): ?Message
    {
        $conversation->refresh();

        $waiting = $conversation->getRawOriginal('follow_up');
        $text = trim((string) $waiting);

        if ($text === '' || $conversation->isBusy() || ! $conversation->acceptsMessages() || ! $conversation->workspace->isRunning()) {
            return null;
        }

        $files = $conversation->follow_up_files ?? [];

        if (! $this->take($conversation, $waiting)) {
            return null;
        }

        return $this->begin($conversation, $text, $files);
    }

    /** The waiting message leaves the queue, once: false when another request took it first. */
    public function take(Conversation $conversation, ?string $waiting): bool
    {
        if ($waiting === null || Conversation::query()->whereKey($conversation->getKey())->where('follow_up', $waiting)->update(['follow_up' => null, 'follow_up_files' => null]) !== 1) {
            return false;
        }

        $conversation->forceFill(['follow_up' => null, 'follow_up_files' => null]);
        $conversation->syncOriginalAttributes(['follow_up', 'follow_up_files']);

        return true;
    }

    /**
     * @param  list<Attached>  $files
     * @param  array<string, mixed>  $more
     */
    private function record(Conversation $conversation, string $text, string $uuid, array $files, array $more = []): Message
    {
        $payload = [...($files === [] ? [] : ['attachments' => $files]), ...$more];

        return $conversation->messages()->create([
            'role' => Message::ROLE_USER,
            'kind' => Message::KIND_TEXT,
            'content' => $text,
            // Claude Code files its checkpoints of the working tree under this name (see SteersTheAgent::rewind)
            'agent_uuid' => $uuid,
            'payload' => $payload === [] ? null : $payload,
        ]);
    }

    /**
     * @param  list<Attached>  $files
     */
    private function begin(Conversation $conversation, string $text, array $files = []): Message
    {
        $message = $this->record($conversation, $text, (string) Str::uuid(), $files);

        if (blank($conversation->title)) {
            $conversation->title = Str::limit(Str::of($text)->replaceMatches('/^\/[a-z0-9-]+\s*/i', '')->trim()->toString() ?: $text, 60, '…');
        }

        $conversation->setStatus(ConversationStatus::Running);

        SendTurn::dispatchAfterResponse($conversation, $text, $message->agent_uuid, array_column($files, 'kept'));

        ConversationUpdated::dispatch($conversation->uuid, 'messages', ['kinds' => ['user'], 'status' => ConversationStatus::Running->value]);

        return $message;
    }
}
