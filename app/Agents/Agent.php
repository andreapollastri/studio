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
     * The agent a person's new conversation starts on: the one they chose when it can run,
     * otherwise the first that can, so a provider that is not connected (or the local
     * inference an administrator removed) never leaves a new conversation with nothing behind it.
     */
    public static function startingFor(User $user): self
    {
        $preferred = self::of($user->agent);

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
}
