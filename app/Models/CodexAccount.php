<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Database\Factories\CodexAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One of a person's Codex accounts. A subscription is a sign-in to the
 * unmodified Codex CLI with their ChatGPT plan, in a folder of their home on
 * the server (`dir`: .codex for the first, .codex-<slug> for the others),
 * through OpenAI's own `codex login`: Studio never sees it, it only asks the
 * CLI whether it is signed in. An API key is the person's own OpenAI key,
 * stored encrypted, which goes with every turn that uses it; its folder holds
 * only the sessions.
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string $name
 * @property string $kind subscription or api_key
 * @property string|null $token
 * @property string $dir
 * @property bool $signed_in
 * @property Carbon|null $checked_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'name', 'kind', 'token', 'dir', 'signed_in', 'checked_at'])]
#[Hidden(['token'])]
class CodexAccount extends Model
{
    /** @use HasFactory<CodexAccountFactory> */
    use HasFactory;

    use HasPublicUuid;

    public const SUBSCRIPTION = 'subscription';

    public const API_KEY = 'api_key';

    /** The folder of the first account, where Codex signs in by default. */
    public const DEFAULT_DIR = '.codex';

    /** The local agent's own folder: never an account's. */
    public const LOCAL_DIR = '.codex-local';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'signed_in' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSubscription(): bool
    {
        return $this->kind === self::SUBSCRIPTION;
    }

    /** Ready to run Codex: a key saved, or a subscription signed in as last checked. */
    public function isUsable(): bool
    {
        return $this->isSubscription() ? $this->signed_in : filled($this->token);
    }

    /** A free folder for a new account of this person: .codex while none uses it, then .codex-<slug>. */
    public static function freeDir(User $user): string
    {
        $taken = [...$user->codexAccounts()->pluck('dir')->all(), self::LOCAL_DIR];

        if (! in_array(self::DEFAULT_DIR, $taken, true)) {
            return self::DEFAULT_DIR;
        }

        do {
            $dir = self::DEFAULT_DIR.'-'.Str::lower(Str::random(10));
        } while (in_array($dir, $taken, true));

        return $dir;
    }

    /**
     * What the bridge needs to run a turn on this account: its folder, how it signs in,
     * which account it is, and the key when it is one.
     *
     * @return array{codex_dir: string, auth: string, account: string, api_key: string|null}
     */
    public function forTurn(): array
    {
        return [
            'codex_dir' => $this->dir,
            'auth' => $this->kind,
            'account' => $this->uuid,
            'api_key' => $this->isSubscription() ? null : $this->token,
        ];
    }

    /** The name with what it is, for pickers: "Work · subscription". */
    public function label(): string
    {
        return $this->name.' · '.($this->isSubscription() ? __('subscription') : __('API key'));
    }
}
