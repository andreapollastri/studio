<?php

namespace App\Agents;

use App\Inference\Inference;
use App\Models\User;

/**
 * What a conversation runs on. Three are a person's own: Claude Code on their
 * Claude plan or key, Cursor's CLI on their subscription, Codex on their
 * ChatGPT plan or OpenAI key. The fourth is the installation's: Codex's
 * open-source harness on models this server runs itself, with no account
 * anywhere, for a team that wants to depend on nobody or for the day a
 * provider is down.
 */
enum Agent: string
{
    case Claude = 'claude';
    case Cursor = 'cursor';
    case Codex = 'codex';
    case Local = 'local';

    /** An agent by its stored name; anything unknown is Claude, as before there was a choice. */
    public static function of(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Claude;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** As the chat names it: in the list of agents, in status lines and placeholders. */
    public function label(): string
    {
        return match ($this) {
            self::Claude => 'Claude',
            self::Cursor => 'Cursor',
            self::Codex => 'Codex',
            self::Local => __('Local model'),
        };
    }

    /**
     * As a sentence names it ("Write to the local model…"; ":Agent is working…" capitalises
     * it at the start of one). The providers' agents are names; the server's is a thing.
     */
    public function inSentence(): string
    {
        return $this === self::Local ? __('the local model') : $this->label();
    }

    /** Claude Code alone stops to ask on a card; the others follow the conversation's mode. */
    public function asks(): bool
    {
        return $this === self::Claude;
    }

    /** Whether the reasoning effort is a setting of its own (Cursor puts it in the model's name). */
    public function hasEffort(): bool
    {
        return $this !== self::Cursor;
    }

    /** Codex's command line drives it: its own models, or this server's. */
    public function onCodex(): bool
    {
        return $this === self::Codex || $this === self::Local;
    }

    /** Whether this person can start a turn on it right now. */
    public function usableBy(User $user): bool
    {
        return match ($this) {
            self::Claude => $user->hasClaude(),
            self::Cursor => $user->hasCursor(),
            self::Codex => $user->hasCodex(),
            self::Local => app(Inference::class)->ready(),
        };
    }

    /**
     * The agent a person means for their new conversations: the one they chose in Settings →
     * Accounts; with no choice of their own, the installation's, which is the local model
     * where the administrators put it first, and Claude otherwise.
     */
    public static function preferredBy(User $user): self
    {
        if ($user->agent !== null) {
            return self::of($user->agent);
        }

        return app(Inference::class)->first() ? self::Local : self::Claude;
    }

    /**
     * The agent a person's new conversation starts on: the one they prefer when it can run,
     * otherwise the first that can, so a provider that is not connected (or the local
     * inference an administrator removed) never leaves a new conversation with nothing behind it.
     */
    public static function startingFor(User $user): self
    {
        $preferred = self::preferredBy($user);

        if ($preferred->usableBy($user)) {
            return $preferred;
        }

        foreach (self::cases() as $agent) {
            if ($agent !== $preferred && $agent->usableBy($user)) {
                return $agent;
            }
        }

        return $preferred;
    }

    /**
     * The agents this person may choose among: their own, always (connecting one is a click
     * away), and the local one where the installation has it.
     *
     * @return list<self>
     */
    public static function offeredTo(User $user): array
    {
        $offered = [self::Claude, self::Cursor, self::Codex];

        if (app(Inference::class)->ready() || $user->agent === self::Local->value) {
            $offered[] = self::Local;
        }

        return $offered;
    }

    /**
     * The other agents a person could start a conversation on right now, next to the one
     * a new conversation starts on anyway: what the "New" menu offers, so that going to the
     * local model (or to a provider) for one conversation takes one click.
     *
     * @return list<self>
     */
    public static function alternativesFor(User $user): array
    {
        $starting = self::startingFor($user);

        return array_values(array_filter(self::cases(), fn (self $agent) => $agent !== $starting && $agent->usableBy($user)));
    }
}
