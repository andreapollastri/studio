<?php

namespace App\Models;

use App\Audit\Audited;
use App\Enums\Framework;
use App\Enums\SiteStatus;
use App\Enums\UserRole;
use App\Git\GitAccount;
use App\Git\Providers\GitProvider;
use App\Infrastructure\Git\Forge;
use App\Infrastructure\Git\Forges;
use App\Models\Concerns\HasPublicUuid;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * @property string $uuid
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $slug
 * @property string|null $site_host the site's own address on a domain of Administration → Domains; null = `<slug>.<domain>`
 * @property int|null $site_domain_id
 * @property string $repo_url
 * @property string $default_branch
 * @property Framework|null $framework what it is made with; null = the server reads it from the repository
 * @property string|null $public_dir the folder served; null = the one that kind of app has
 * @property bool $has_dashboard whether the project's toolkit dashboard is enabled on its site
 * @property string $php_version
 * @property string $db_engine
 * @property int|null $deploy_user_id
 * @property int|null $git_account_id the administrator's git account the repository was created or imported with
 * @property SiteStatus $site_status
 * @property string|null $larapilot_api_token
 * @property string|null $admin_password WordPress: the password of the "studio" administrator it was installed with
 * @property string|null $webhook_secret
 * @property string|null $webhook_id
 * @property string|null $deployed_sha
 * @property Carbon|null $deployed_at
 * @property string|null $last_error
 * @property array<string, mixed>|null $settings
 * @property-read User|null $deployUser
 * @property-read Domain|null $siteDomain
 * @property-read ConnectorAccount|null $repositoryAccount
 * @property-read Collection<int, ProjectMcpServer> $mcpServers
 * @property-read ProjectMember|null $membership the person's membership, when read through User::projects()
 */
#[Hidden(['larapilot_api_token', 'admin_password', 'webhook_secret'])]
#[Fillable([
    'name', 'slug', 'site_host', 'site_domain_id', 'repo_url', 'default_branch', 'framework', 'public_dir', 'has_dashboard', 'php_version', 'db_engine', 'deploy_user_id', 'git_account_id',
    'site_status', 'larapilot_api_token', 'admin_password', 'webhook_secret', 'webhook_id', 'deployed_sha', 'deployed_at', 'last_error', 'settings',
])]
class Project extends Model
{
    use Audited;

    /** @var array<string, mixed> */
    protected $attributes = ['has_dashboard' => true];

    /**
     * What changes by itself (checks, runs, deploys) stays out of the audit log.
     *
     * @return list<string>
     */
    public function auditExcept(): array
    {
        return ['deployed_sha', 'deployed_at', 'last_error', 'site_status', 'webhook_id', 'uuid', 'has_dashboard'];
    }

    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    use HasPublicUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'framework' => Framework::class,
            'has_dashboard' => 'boolean',
            'admin_password' => 'encrypted',
            'site_status' => SiteStatus::class,
            'larapilot_api_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'deployed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsToMany<User, $this, ProjectMember, 'membership'> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')->using(ProjectMember::class)->as('membership')->withPivot('role')->withTimestamps();
    }

    /** @return BelongsToMany<SshKey, $this> the system keys shared with the project */
    public function sshKeys(): BelongsToMany
    {
        return $this->belongsToMany(SshKey::class)->withPivot('developers')->withTimestamps();
    }

    /** @return HasMany<Workspace, $this> */
    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }

    /** Remote MCP servers the chats of this project get. */
    /** @return HasMany<ProjectMcpServer, $this> */
    public function mcpServers(): HasMany
    {
        return $this->hasMany(ProjectMcpServer::class);
    }

    /** @return HasMany<ProjectResource, $this> what an administrator attached from the connectors */
    public function resources(): HasMany
    {
        return $this->hasMany(ProjectResource::class);
    }

    /**
     * Put people on the project with their roles, by user id; those left out leave it.
     *
     * @param  array<int, UserRole|string|null>  $roles  user id => role (null: their default)
     */
    public function syncMembers(array $roles): void
    {
        $users = User::query()->whereKey(array_keys($roles))->get()->keyBy('id');

        $this->members()->sync(collect($roles)->filter(fn ($role, $id) => $users->has($id))->mapWithKeys(function ($role, $id) use ($users) {
            $role = $role instanceof UserRole ? $role : UserRole::tryFrom((string) $role);

            return [$id => ['role' => ($role !== null && $role !== UserRole::Admin ? $role : $users[$id]->defaultRole())->value]];
        })->all());
    }

    /**
     * A key for a new project: its name as a host label, cut short, and six random
     * characters (no 0/o, 1/l/i), so "api" at one client and "api" at another live
     * side by side as api-9usaf9 and api-k2mx7p. It never changes: it names the
     * site's host, the Linux user, the databases and the folders on the server.
     */
    public static function newKey(string $name): string
    {
        $base = rtrim(substr(Str::slug($name), 0, self::SLUG_MAX - 7), '-') ?: 'project';

        if (in_array($base, ['studio', 'www', 'mail'], true)) {
            $base = 'project';
        }

        do {
            $key = $base.'-'.substr(str_shuffle(str_repeat('abcdefghjkmnpqrstuvwxyz23456789', 6)), 0, 6);
        } while (static::query()->where('slug', $key)->exists() || static::previewHostShadowedBy($key) !== null || User::query()->where('handle', $key)->exists());

        return $key;
    }

    /** The administrator whose git provider token clones and deploys the project site. */
    /** @return BelongsTo<User, $this> */
    public function deployUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deploy_user_id');
    }

    /**
     * The administrator's git account the repository was created or imported with: it registers
     * the push webhook and deploys the site, on whichever host the repository lives.
     *
     * @return BelongsTo<ConnectorAccount, $this>
     */
    public function repositoryAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectorAccount::class, 'git_account_id');
    }

    /**
     * The account that deploys the site: the repository account, else the deploying
     * administrator's account on the repository's host.
     */
    public function deployAccount(): ?GitAccount
    {
        $account = $this->repositoryAccount;

        if ($account === null || ! $account->matchesRemote($this->repo_url)) {
            $account = $this->deployUser?->gitAccounts()->orderBy('id')->get()->first(fn (ConnectorAccount $a) => $a->matchesRemote($this->repo_url));
        }

        return $account ? new GitAccount($account) : null;
    }

    /**
     * The git host of the repository: the provider of the account that deploys it, else of
     * any account on its host (a self-managed GitLab, an Azure DevOps organization are known
     * by their accounts), else the public host its address is on.
     */
    public function gitProvider(): ?GitProvider
    {
        if ($this->repositoryAccount?->matchesRemote($this->repo_url)) {
            return (new GitAccount($this->repositoryAccount))->provider();
        }

        $known = ConnectorAccount::query()->whereIn('connector', array_keys(Forges::ALL))->whereNotNull('host')->orderBy('id')->get()
            ->first(fn (ConnectorAccount $account) => $account->matchesRemote($this->repo_url));

        if ($known !== null) {
            return (new GitAccount($known))->provider();
        }

        // the public hosts: github.com, gitlab.com, bitbucket.org
        foreach (Forges::all() as $forge) {
            try {
                $host = $forge->host([]);
            } catch (Throwable) {
                continue;
            }

            if (Forge::remoteOn($host, $this->repo_url)) {
                return GitProvider::make($forge->key(), 'https://'.$host);
            }
        }

        return null;
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }

    public function workspaceFor(User $user): ?Workspace
    {
        return $this->workspaces()->where('user_id', $user->id)->first();
    }

    /** @return BelongsTo<Domain, $this> */
    public function siteDomain(): BelongsTo
    {
        return $this->belongsTo(Domain::class, 'site_domain_id');
    }

    /** `<slug>.<domain>`: the address every site has on Studio's own domain. */
    public function defaultSiteHost(): string
    {
        return $this->slug.'.'.config('studio.domain');
    }

    /** Where the deploy branch runs on this server: its own address when it has one, `<slug>.<domain>` otherwise. */
    public function siteHost(): string
    {
        return $this->site_host ?: $this->defaultSiteHost();
    }

    /**
     * The site's other addresses: `<slug>.<domain>`, the team's, stays when the site gets a public
     * address of its own, so that the team's links keep working.
     *
     * @return list<string>
     */
    public function siteAliases(): array
    {
        return $this->site_host ? [$this->defaultSiteHost()] : [];
    }

    /** The domain the previews and sandboxes live under: always Studio's, the team's, behind the login. */
    public function previewDomainName(): string
    {
        return (string) config('studio.domain');
    }

    public function siteUrl(): string
    {
        return (string) ($this->settings['site_url'] ?? 'https://'.$this->siteHost());
    }

    /** `<handle>-<slug>.<domain>`: one person's workspace on this project, under its preview domain. */
    public function previewHostFor(User $user): string
    {
        return ($user->handle ?: 'user').'-'.$this->slug.'.'.$this->previewDomainName();
    }

    /** A repository Studio created on the git provider that still has to receive its first commit. */
    public function needsBootstrap(): bool
    {
        return (bool) ($this->settings['bootstrap'] ?? false);
    }

    public function isOnline(): bool
    {
        return $this->site_status === SiteStatus::Ready || $this->site_status === SiteStatus::Deploying;
    }

    /** What the project is made with; a plain PHP application until the server has read the repository. */
    public function stack(): Framework
    {
        return $this->framework ?? Framework::Php;
    }

    /** The folder the site is served from: the one chosen, the one the server found, or that framework's. */
    public function webRoot(): string
    {
        return $this->public_dir ?: ((string) ($this->settings['web_root'] ?? '') ?: $this->stack()->publicDir());
    }

    /**
     * What the server found out by itself of the project, from the answer to a command that
     * read its repository: what it is made with, the folder served, whether its site has the
     * toolkit's dashboard, and the administrator a new WordPress was installed with.
     *
     * @param  array<string, mixed>  $result
     */
    public function learn(array $result): static
    {
        $found = Framework::tryFrom((string) ($result['framework'] ?? ''));
        $root = (string) ($result['public_dir'] ?? '');

        if ($found !== null && $this->framework === null) {
            $this->framework = $found;
        }

        if ($root !== '' && $root !== ($this->settings['web_root'] ?? null)) {
            $this->settings = array_merge($this->settings ?? [], ['web_root' => $root]);
        }

        if (filled($result['admin_password'] ?? null)) {
            $this->admin_password = (string) $result['admin_password'];
        }

        if (array_key_exists('has_dashboard', $result)) {
            $this->has_dashboard = (bool) $result['has_dashboard'];
        }

        return $this;
    }

    /**
     * The dashboard of the project's toolkit, Larapilot's or Partitura's, on its site; null when
     * it has none (a Symfony site with no staging environment runs as prod, without it), or is
     * not online.
     */
    public function dashboardUrl(): ?string
    {
        $path = $this->stack()->dashboardPath();

        return $this->isOnline() && $this->has_dashboard && $path !== null ? rtrim($this->siteUrl(), '/').$path : null;
    }

    /** `<handle>-<slug>--c<id>`: the preview of one sandboxed conversation, cut to fit a host label (63). */
    public function sandboxHostFor(User $user, int $conversationId): string
    {
        $suffix = '--c'.$conversationId;
        $base = rtrim(substr(($user->handle ?: 'user').'-'.$this->slug, 0, 63 - strlen($suffix)), '-');

        return $base.$suffix.'.'.$this->previewDomainName();
    }

    /** @var array{browser: bool, sandboxes: bool, sandbox_limit: int} */
    public const AGENT_DEFAULTS = ['browser' => true, 'sandboxes' => true, 'sandbox_limit' => 3];

    /**
     * What the agent gets in this project's chats: a browser signed in to the preview it
     * works on (screenshots, console), and conversations in a sandbox of their own, so many
     * per person at once.
     *
     * @return array{browser: bool, sandboxes: bool, sandbox_limit: int}
     */
    public function agentSettings(): array
    {
        $stored = (array) ($this->settings['agent'] ?? []);

        return [
            'browser' => (bool) ($stored['browser'] ?? self::AGENT_DEFAULTS['browser']),
            'sandboxes' => (bool) ($stored['sandboxes'] ?? self::AGENT_DEFAULTS['sandboxes']),
            'sandbox_limit' => max(1, min(10, (int) ($stored['sandbox_limit'] ?? self::AGENT_DEFAULTS['sandbox_limit']))),
        ];
    }

    /** @var array{scheduler: bool, queues: list<string>, reverb: bool, horizon: bool, pulse: bool} */
    public const FEATURE_DEFAULTS = ['scheduler' => true, 'queues' => ['default'], 'reverb' => false, 'horizon' => false, 'pulse' => false];

    /** Longest slug: `prj-<slug>` is a Linux user name (32 at most), `<handle>-<slug>` a host label (63). */
    public const SLUG_MAX = 28;

    /**
     * Server features of this project's hosts: the scheduler (cron every
     * minute), one queue worker per queue (or Horizon in their place), Reverb,
     * Pulse. Each is applied to the project site and to every workspace preview.
     * A Symfony project has the first two, as Messenger workers: its schedules, and
     * its transports by name ("default" is `async`); the other three are Laravel's.
     *
     * @return array{scheduler: bool, queues: list<string>, reverb: bool, horizon: bool, pulse: bool}
     */
    public function features(): array
    {
        $stored = (array) ($this->settings['features'] ?? []);
        $queues = array_values(array_unique(array_filter(array_map(fn ($q) => trim((string) $q), (array) ($stored['queues'] ?? self::FEATURE_DEFAULTS['queues'])), fn (string $q) => $q !== '')));
        $laravel = $this->stack() === Framework::Laravel;

        return [
            'scheduler' => (bool) ($stored['scheduler'] ?? self::FEATURE_DEFAULTS['scheduler']),
            'queues' => $queues === [] ? ['default'] : $queues,
            'reverb' => $laravel && ($stored['reverb'] ?? self::FEATURE_DEFAULTS['reverb']),
            'horizon' => $laravel && ($stored['horizon'] ?? self::FEATURE_DEFAULTS['horizon']),
            'pulse' => $laravel && ($stored['pulse'] ?? self::FEATURE_DEFAULTS['pulse']),
        ];
    }

    /**
     * The project's timezone (an IANA name, UTC by default): APP_TIMEZONE of the site and of
     * every workspace preview, and TZ of the workspaces, where Claude and the terminal run.
     */
    public function timezone(): string
    {
        $timezone = (string) ($this->settings['timezone'] ?? '');

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'UTC';
    }

    /**
     * The project's own commands, whatever it is made with: after every build (a theme's
     * assets, a cache to warm), every minute, and always running. One shell script each.
     *
     * @return array{release: string, schedule: string, worker: string}
     */
    public function commands(): array
    {
        $stored = (array) ($this->settings['commands'] ?? []);
        $text = fn (string $key): string => trim(str_replace("\r\n", "\n", (string) ($stored[$key] ?? '')));

        return ['release' => $text('release'), 'schedule' => $text('schedule'), 'worker' => $text('worker')];
    }

    /**
     * What the server helper needs to know to build and serve any copy of the project: the
     * site, a workspace or a sandbox. An empty framework or folder is for it to find.
     *
     * @return array{framework: string, public_dir: string, db_engine: string, release: string, admin_password: string}
     */
    public function stackInput(): array
    {
        return [
            'framework' => $this->framework->value ?? '',
            'public_dir' => (string) $this->public_dir,
            'db_engine' => $this->db_engine,
            'release' => $this->commands()['release'],
            // the administrator of a WordPress installed on an empty database is the same everywhere
            'admin_password' => (string) $this->admin_password,
        ];
    }

    /**
     * What the project is made with, its feature switches, its commands and the timezone, as
     * the server helper reads them.
     *
     * @return array{framework: string, public_dir: string, db_engine: string, release: string, admin_password: string, schedule_command: string, worker_command: string, scheduler: string, queues: string, reverb: string, reverb_port: int, horizon: string, pulse: string, timezone: string, public: string}
     */
    public function serviceInput(): array
    {
        $features = $this->features();
        $commands = $this->commands();

        return [
            ...$this->stackInput(),
            'schedule_command' => $commands['schedule'],
            'worker_command' => $commands['worker'],
            'scheduler' => $features['scheduler'] ? '1' : '0',
            'queues' => implode(',', $features['queues']),
            'reverb' => $features['reverb'] ? '1' : '0',
            'reverb_port' => $this->reverbPort(),
            'horizon' => $features['horizon'] ? '1' : '0',
            'pulse' => $features['pulse'] ? '1' : '0',
            'timezone' => $this->timezone(),
            // a site anybody may open (public at its public address) never shows a debug page
            'public' => $this->isPublished() ? '1' : '0',
        ];
    }

    /** The loopback port Reverb listens on for this project, proxied by Caddy under /app. */
    public function reverbPort(): int
    {
        return 9000 + (int) $this->id;
    }

    /**
     * Where the project hosts may be opened from. Every host (the deploy site, each workspace
     * preview) wants a person logged in to Studio with access to the project, except the site at
     * its public address: none when it is public (public.site, see isPublished), the browser's sign-in when not; an address
     * list narrows either to people coming from those addresses, for the site, the previews, or
     * a single branch. Previews are never public. An old "public" mode is ignored.
     *
     * @return array{site: array{ips: list<string>}, previews: array{ips: list<string>}, branches: list<array{branch: string, ips: list<string>}>, public: array{site: bool, previews: bool}}
     */
    public function access(): array
    {
        $stored = (array) ($this->settings['access'] ?? []);
        $ips = fn (mixed $raw): array => array_values(array_filter(array_map(fn ($ip) => trim((string) $ip), (array) (((array) $raw)['ips'] ?? [])), fn (string $ip) => $ip !== ''));
        $branches = [];
        $public = ['site' => (((array) ($stored['public'] ?? []))['site'] ?? false) === true];

        foreach ((array) ($stored['branches'] ?? []) as $override) {
            $branch = trim((string) (((array) $override)['branch'] ?? ''));

            if ($branch !== '' && $ips($override) !== []) {
                $branches[] = ['branch' => $branch, 'ips' => $ips($override)];
            }
        }

        return [
            'site' => ['ips' => $ips($stored['site'] ?? [])],
            'previews' => ['ips' => $ips($stored['previews'] ?? [])],
            'branches' => $branches,
            // public at the public address; the team's previews are never public
            'public' => ['site' => $public['site'], 'previews' => false],
        ];
    }

    /**
     * `<handle>-<slug>` is a preview host, `<slug>` a site host, on the same wildcard:
     * a slug equal to somebody's handle, a dash and another project's slug would hide that
     * preview. The host the slug would shadow, or null when it is free.
     */
    public static function previewHostShadowedBy(string $slug): ?string
    {
        $handles = User::query()->whereNotNull('handle')->pluck('handle');

        foreach ($handles as $handle) {
            if (! str_starts_with($slug, $handle.'-')) {
                continue;
            }

            $rest = substr($slug, strlen($handle) + 1);

            if ($rest !== '' && static::query()->where('slug', $rest)->exists()) {
                return $handle.'-'.$rest;
            }
        }

        return null;
    }

    /**
     * The reverse: a handle whose previews (`<handle>-<slug>`) would land on an existing
     * project's host. That host, or null when the handle is free.
     */
    public static function siteHostShadowedByHandle(string $handle): ?string
    {
        $slugs = static::query()->pluck('slug')->all();

        foreach ($slugs as $slug) {
            if (in_array($handle.'-'.$slug, $slugs, true)) {
                return $handle.'-'.$slug;
            }
        }

        return null;
    }

    /**
     * The address list for one host: a branch override wins over the host kind's list.
     *
     * @param  'site'|'preview'  $kind
     * @return array{ips: list<string>}
     */
    public function accessRuleFor(string $kind, ?string $branch): array
    {
        $access = $this->access();

        foreach ($access['branches'] as $override) {
            if ($branch !== null && $override['branch'] === $branch) {
                return ['ips' => $override['ips']];
            }
        }

        return $kind === 'site' ? $access['site'] : $access['previews'];
    }

    /**
     * Public: the site opens to anybody at its public address (a domain of Administration →
     * Domains), with no sign-in. Not public, the browser asks there for a Studio email and
     * password (SiteBasicAuth). Studio's own addresses, the team's (the site's `<slug>.<domain>`,
     * the previews, the sandboxes), always want the Studio login.
     */
    public function isPublished(): bool
    {
        return $this->site_host !== null && $this->access()['public']['site'];
    }

    /** The repository path on its git host (`owner/repo`…), or null when no enabled host knows the address. */
    public function repositoryPath(): ?string
    {
        return $this->gitProvider()?->repositoryPath($this->repo_url);
    }
}
