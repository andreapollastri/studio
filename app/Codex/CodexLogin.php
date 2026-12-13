<?php

namespace App\Codex;

use App\Models\CodexAccount;
use App\Server\StudioAdmin;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * A person's ChatGPT plans on Codex, the way OpenAI's CLI is made to be used:
 * the person signs in to the unmodified `codex` binary with `codex login`, in
 * their own home on this server (ws-<handle>), and the CLI keeps the login in
 * the folder of that account (~/.codex for the first, ~/.codex-<slug> for the
 * others). On a server there is no browser to come back to, so the sign-in is
 * OpenAI's device code: a page to open and a short code to type there. Studio
 * never sees, stores or forwards the login; it only asks the CLI whether
 * someone is signed in.
 *
 * An API key is the other kind of account: Studio keeps it encrypted, like an
 * Anthropic one, and there is nothing to sign in to.
 *
 * In local development (the "local" driver) the sign-in terminal runs
 * `codex login` on this computer, in that account's folder, and status asks
 * the CLI there.
 */
final class CodexLogin
{
    public function __construct(private readonly StudioAdmin $admin) {}

    public static function onServer(): bool
    {
        return config('studio.driver') === 'native';
    }

    /**
     * What `codex login status` says for the account's folder: signed in at all, and how
     * (chatgpt is a plan, api_key a key someone gave the CLI by hand).
     *
     * @return array{logged_in: bool, method: string|null, error: string|null}
     */
    public function status(CodexAccount $account): array
    {
        try {
            if (! self::onServer()) {
                $home = getenv('HOME') ?: '';
                $result = Process::timeout(20)->env(array_filter(['CODEX_HOME' => $home !== '' ? $home.DIRECTORY_SEPARATOR.$account->dir : null]))
                    ->run(['codex', 'login', 'status']);

                return [...self::interpret($result->output().$result->errorOutput(), $result->successful()), 'error' => null];
            }

            if (! $handle = $account->user->ensureHandle()) {
                return ['logged_in' => false, 'method' => null, 'error' => __('No free name could be found for your home on the server: ask an administrator.')];
            }

            $answer = $this->admin->run('codex-status', $this->arguments($handle, $account));
            $method = in_array($answer['method'] ?? null, ['chatgpt', 'api_key'], true) ? $answer['method'] : null;

            return ['logged_in' => (bool) ($answer['logged_in'] ?? false), 'method' => $method, 'error' => null];
        } catch (Throwable $e) {
            return ['logged_in' => false, 'method' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Ask the CLI and keep the answer on the account: a subscription counts as signed in
     * with a ChatGPT sign-in, not with a key someone typed into that folder.
     *
     * @return array{logged_in: bool, method: string|null, error: string|null}
     */
    public function refresh(CodexAccount $account): array
    {
        $status = $this->status($account);

        if ($status['error'] === null) {
            $account->forceFill([
                'signed_in' => $status['logged_in'] && $status['method'] !== 'api_key',
                'checked_at' => now(),
            ])->save();
        }

        return $status;
    }

    public function logout(CodexAccount $account): void
    {
        if (self::onServer() && filled($account->user->handle)) {
            $this->admin->run('codex-logout', $this->arguments((string) $account->user->handle, $account));
        }

        $account->forceFill(['signed_in' => false, 'checked_at' => now()])->save();
    }

    /** Sign out and remove the account's folder from the person's home: the first one (~/.codex) stays, signed out. */
    public function forget(CodexAccount $account): void
    {
        if (! self::onServer() || ! filled($account->user->handle)) {
            return;
        }

        $account->dir === CodexAccount::DEFAULT_DIR
            ? $this->admin->run('codex-logout', [(string) $account->user->handle])
            : $this->admin->run('codex-forget', [(string) $account->user->handle, $account->dir]);
    }

    /**
     * Whether `codex login status` says someone is signed in, and how, from its exit and
     * its one line ("Logged in using ChatGPT", "Logged in using an API key - sk-…"),
     * keeping nothing else it printed.
     *
     * @return array{logged_in: bool, method: string|null}
     */
    public static function interpret(string $output, bool $ok): array
    {
        if (! $ok || preg_match('/not logged in/i', $output)) {
            return ['logged_in' => false, 'method' => null];
        }

        return [
            'logged_in' => true,
            'method' => match (true) {
                (bool) preg_match('/logged in using chatgpt/i', $output) => 'chatgpt',
                (bool) preg_match('/logged in using an? api key/i', $output) => 'api_key',
                default => null,
            },
        ];
    }

    /**
     * The helper's arguments for an account: the handle, and the folder unless it is the default one.
     *
     * @return list<string>
     */
    private function arguments(string $handle, CodexAccount $account): array
    {
        return $account->dir === CodexAccount::DEFAULT_DIR ? [$handle] : [$handle, $account->dir];
    }
}
