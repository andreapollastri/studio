<?php

namespace App\Infrastructure\Cipi;

use App\Infrastructure\ApiClient;
use App\Infrastructure\ConnectorException;
use App\Infrastructure\Connectors\Cipi;
use App\Mcp\McpClient;
use App\Models\ConnectorAccount;
use App\Models\ProjectResource;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * One app on a Cipi server, through the two doors it has: the server's Cipi API (the app, its
 * deploys and rollbacks, logs, .env, disk, database backups, its cipi.yml, the server's own MCP
 * server at /mcp) and, inside the app, the Cipi agent (cipi/agent: its MCP server at /cipi/mcp
 * with the releases on disk, its anonymizer at /cipi/db). The agent's tokens are read from the
 * app's .env through the API; the administrators may type them in instead (the resource's settings).
 *
 * @see https://cipi.sh/docs/agent
 */
final class CipiApp
{
    /** The log a kind of app writes itself, by its name in the API; a custom app has none. */
    public const OWN_LOG = ['laravel' => 'laravel', 'symfony' => 'symfony', 'wordpress' => 'wordpress', 'node' => 'node', 'laravel-rust' => 'rust', 'laravel-go' => 'go'];

    /** @var array<string, string>|null */
    private ?array $env = null;

    /** @param  array<string, mixed>  $overrides  mcp_token, anonymizer_token, app_url */
    public function __construct(
        public readonly ApiClient $api,
        public readonly string $app,
        private readonly string $apiUrl,
        private readonly string $apiToken,
        private readonly array $overrides = [],
    ) {}

    public static function fromResource(ProjectResource $resource): self
    {
        if (! $resource->isCipiApp()) {
            throw new RuntimeException(__('Not a Cipi app.'));
        }

        return self::fromAccount($resource->account, $resource->resource_id, (array) ($resource->settings ?? []));
    }

    /** @param  array<string, mixed>  $overrides */
    public static function fromAccount(ConnectorAccount $account, string $app, array $overrides = []): self
    {
        /** @var Cipi $cipi */
        $cipi = $account->definition();

        return new self($cipi->client($account->credentials ?? []), $app, Cipi::address($account->credential('url')), (string) $account->credential('token', ''), $overrides);
    }

    private function path(string $path = ''): string
    {
        return '/apps/'.rawurlencode($this->app).$path;
    }

    // ------------------------------------------------------------------ the Cipi API

    /** @return array<string, mixed> */
    public function details(): array
    {
        return (array) ($this->api->get($this->path())['data'] ?? []);
    }

    /** @return array<string, mixed> the server: system, resources, services, php */
    public function server(): array
    {
        return (array) ($this->api->get('/status')['data'] ?? []);
    }

    /**
     * The server's disk and this app's share of it (files, database, its limit); null on a
     * Cipi older than 5.5.2, which has no /disk.
     *
     * @return array{disk: array<string, mixed>, app: array<string, mixed>|null}|null
     */
    public function disk(): ?array
    {
        try {
            $data = (array) ($this->api->get('/disk')['data'] ?? []);
        } catch (ConnectorException) {
            return null;
        }

        $app = collect((array) ($data['apps'] ?? []))->first(fn ($row) => is_array($row) && ($row['app'] ?? null) === $this->app);

        return ['disk' => (array) ($data['disk'] ?? []), 'app' => is_array($app) ? $app : null];
    }

    /** @return array<string, string> the app's .env */
    public function env(): array
    {
        if ($this->env === null) {
            $data = $this->api->get($this->path('/env'))['data'] ?? [];
            $vars = is_array($data) && is_array($data['vars'] ?? null) ? $data['vars'] : $data;
            $this->env = collect(is_array($vars) ? $vars : [])->filter(fn ($v, $k) => is_string($k) && is_scalar($v))->map(fn ($v) => (string) $v)->all();
        }

        return $this->env;
    }

    /**
     * @param  array<string, string>  $set
     * @param  list<string>  $unset
     */
    public function setEnv(array $set, array $unset = []): void
    {
        $this->api->put($this->path('/env'), array_filter(['set' => $set === [] ? null : $set, 'unset' => $unset === [] ? null : $unset]));
        $this->env = null;
    }

    /**
     * laravel, wordpress, symfony, node, laravel-rust, laravel-go or custom; what an older API says
     * in `framework` and `type`.
     *
     * @param  array<string, mixed>  $row
     */
    public static function kind(array $row): string
    {
        foreach (['kind', 'framework', 'type'] as $key) {
            if (is_string($row[$key] ?? null) && $row[$key] !== '') {
                return $row[$key];
            }
        }

        return 'laravel';
    }

    /** @param  array<string, mixed>  $row */
    public static function runsPhp(array $row): bool
    {
        return ! in_array(self::kind($row), ['node', 'laravel-rust', 'laravel-go'], true);
    }

    /** @return array<string, string> the logs the API reads, by name */
    public static function logLabels(): array
    {
        return [
            'laravel' => 'Laravel', 'symfony' => 'Symfony', 'wordpress' => 'WordPress', 'node' => 'Node', 'rust' => 'Laravel Rust', 'go' => 'Laravel Go',
            'nginx' => 'nginx', 'php' => 'PHP-FPM', 'worker' => __('Workers'), 'deploy' => __('Deploy'), 'all' => __('All'),
        ];
    }

    /**
     * One page of a log, newest first: the files it read, each with its lines.
     *
     * @return array{files: list<array{path: string, lines: list<string>, page: int, total_pages: int, total_lines: int}>, available_types: list<string>}
     */
    public function logs(string $type = 'laravel', int $page = 1, int $perPage = 200): array
    {
        $data = (array) ($this->api->get($this->path('/logs'), ['type' => $type, 'page' => max(1, $page), 'per_page' => max(1, min(1000, $perPage))])['data'] ?? []);
        $files = [];

        foreach ((array) ($data['files'] ?? []) as $file) {
            if (! is_array($file)) {
                continue;
            }

            $files[] = [
                'path' => (string) ($file['path'] ?? $file['file'] ?? ''),
                'lines' => array_values(array_map(fn ($line) => is_scalar($line) ? (string) $line : (string) json_encode($line), (array) ($file['lines'] ?? []))),
                'page' => (int) ($file['page'] ?? $page),
                'total_pages' => (int) ($file['total_pages'] ?? 1),
                'total_lines' => (int) ($file['total_lines'] ?? 0),
            ];
        }

        return ['files' => $files, 'available_types' => array_values(array_map('strval', (array) ($data['available_types'] ?? ['all', 'laravel', 'nginx', 'php', 'worker', 'deploy'])))];
    }

    /**
     * The deploy ledger, newest first: published, failed and rollback events with their release and commit.
     *
     * @return list<array<string, mixed>>
     */
    public function audit(int $days = 90): array
    {
        $records = (array) data_get($this->api->get($this->path('/deploy/audit'), ['days' => $days]), 'data.records', []);

        return array_values(array_reverse(array_filter($records, 'is_array')));
    }

    /**
     * Whether a deploy is running right now, whoever started it (webhook, CLI, panel, rollback): state,
     * phase, current run, last finished run, optional log tail. Cipi 5.8.4 and cipi/api 1.37, ability
     * deploy-manage. Null when the server is older (see unsupported()); a token without
     * deploy-manage, or a failure of the command, is a ConnectorException that says so.
     *
     * paused_commit: automatic deploys wait because this commit's deploy failed, until another push
     * or a deploy by hand.
     *
     * @return array{app?: string, state: string, running: bool, phase: ?string, queued: bool, locked: bool, paused_commit: ?string, current: ?array<string, mixed>, last: ?array<string, mixed>, log?: string, tail?: list<string>}|null
     */
    public function deployStatus(int $tail = 50): ?array
    {
        $data = self::newer(fn () => (array) ($this->api->get($this->path('/deploy/status'), ['tail' => max(0, min(500, $tail))])['data'] ?? []), 'deploy-manage');

        if (! is_array($data) || ! isset($data['state'])) {
            return null;
        }

        $tailLines = [];

        foreach ((array) ($data['tail'] ?? []) as $line) {
            if (is_scalar($line)) {
                $tailLines[] = (string) $line;
            }
        }

        return [
            'app' => is_string($data['app'] ?? null) ? $data['app'] : $this->app,
            'state' => (string) $data['state'],
            'running' => (bool) ($data['running'] ?? in_array($data['state'], ['running', 'queued'], true)),
            'phase' => is_string($data['phase'] ?? null) ? $data['phase'] : null,
            'queued' => (bool) ($data['queued'] ?? $data['state'] === 'queued'),
            'locked' => (bool) ($data['locked'] ?? false),
            'paused_commit' => is_string($data['paused_commit'] ?? null) && $data['paused_commit'] !== '' ? $data['paused_commit'] : null,
            'current' => is_array($data['current'] ?? null) ? $data['current'] : null,
            'last' => is_array($data['last'] ?? null) ? $data['last'] : null,
            'log' => is_string($data['log'] ?? null) ? $data['log'] : null,
            'tail' => $tailLines,
        ];
    }

    /**
     * Past deploys and rollbacks from the deploy log (and its rotated files), newest first: result,
     * duration, trigger, branch and, from newer servers, the commit and its subject. Cipi 5.9.0 and
     * cipi/api 1.39: `data` is {app, count, runs, log}; a bare list of runs is read as well. Null when the server is older (see unsupported()).
     *
     * @return list<array<string, mixed>>|null
     */
    public function deployHistory(int $limit = 30): ?array
    {
        $data = self::newer(fn () => (array) ($this->api->get($this->path('/deploy/history'), ['limit' => max(1, min(500, $limit))])['data'] ?? []), 'apps-view or deploy-manage');

        if (! is_array($data)) {
            return null;
        }

        $runs = array_key_exists('runs', $data) ? (array) $data['runs'] : (array_is_list($data) ? $data : []);

        return array_values(array_filter($runs, 'is_array'));
    }

    /** Deploy, roll back to the previous release, unlock a stuck deploy, back up the database: a job id to poll. */
    public function deploy(): string
    {
        return $this->job('POST', $this->path('/deploy'));
    }

    public function rollback(): string
    {
        return $this->job('POST', $this->path('/deploy/rollback'));
    }

    public function unlock(): string
    {
        return $this->job('POST', $this->path('/deploy/unlock'));
    }

    public function backupDatabase(): string
    {
        return $this->job('POST', '/dbs/'.rawurlencode($this->app).'/backup');
    }

    public function artisan(string $command): string
    {
        return $this->job('POST', $this->path('/artisan'), ['command' => $command]);
    }

    // ------------------------------------------------------------------ what recent servers add

    /**
     * What a feature of a recent Cipi says about the app; null when this server is too old for it
     * (Feature::missing() is the note to show). A token without the ability is told which one.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    public function feature(Feature $feature, array $query = [], string $under = ''): ?array
    {
        return self::newer(fn () => (array) ($this->api->get($feature->path($this->app).$under, $query)['data'] ?? []), $feature->readsWith());
    }

    /**
     * A change the server answers at once: its whole answer, as some say more beside `data`
     * (a message, notes).
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function change(Feature $feature, string $method, string $under = '', array $body = []): array
    {
        return self::newer(fn () => $this->api->send($method, $feature->path($this->app).$under, $body === [] ? [] : ['json' => $body]), $feature->changesWith())
            ?? throw new ConnectorException($feature->missing(), 404);
    }

    /**
     * A change that runs as a job on the server: its id, to poll.
     *
     * @param  array<string, mixed>  $body
     */
    public function start(Feature $feature, string $method, string $under = '', array $body = []): string
    {
        return self::newer(fn () => $this->job($method, $feature->path($this->app).$under, $body), $feature->changesWith())
            ?? throw new ConnectorException($feature->missing(), 404);
    }

    /** Its previews are apps of their own, named apart from it. */
    public function keepPreview(string $preview, bool $keep): void
    {
        self::newer(fn () => $this->api->put('/previews/'.rawurlencode($preview).'/keep', ['keep' => $keep]), 'apps-edit')
            ?? throw new ConnectorException(Feature::Previews->missing(), 404);
    }

    public function deletePreview(string $preview): string
    {
        return self::newer(fn () => $this->job('DELETE', '/previews/'.rawurlencode($preview)), 'apps-delete')
            ?? throw new ConnectorException(Feature::Previews->missing(), 404);
    }

    /**
     * A copy of the app on another domain, with a copy of its database or an empty one.
     *
     * @param  array{domain: string, name?: string, branch?: string, env?: string, with_db?: bool}  $clone
     */
    public function clone(array $clone): string
    {
        return $this->job('POST', $this->path('/clone'), $clone);
    }

    /**
     * One of its databases as it was at a moment, in a new database beside it: the one in use is never touched.
     *
     * @param  array{to?: string, ago?: string}  $when
     */
    public function recoverDatabase(string $database, array $when): string
    {
        return self::newer(fn () => $this->job('POST', '/dbs/'.rawurlencode($database).'/pitr/recover', $when), 'dbs-manage')
            ?? throw new ConnectorException(Feature::Recovery->missing(), 404);
    }

    // ------------------------------------------------------------------ cipi.yml

    /**
     * The cipi.yml of the live release and what applying it would change (cipi yml plan): no file
     * (file null), invalid (errors), blocked (blockers: apply refuses until they are resolved), or
     * the changes; in sync when nothing would change. From cipi/api 1.36 the plan's `env` is the
     * app's environment label (`cipi-<env>.yml` when the release carries one). Cipi 5.6.4 and
     * cipi/api 1.35, ability yml-view.
     *
     * @return array{file: string|null, auto: bool, env: string, valid: bool|null, in_sync: bool|null, errors: list<string>, warnings: list<string>, changes: list<array{kind: string, summary: string}>, blockers: list<string>, notes: list<string>}
     */
    public function yml(): array
    {
        $data = (array) ($this->api->get($this->path('/yml'))['data'] ?? []);
        $changes = [];

        foreach ((array) ($data['changes'] ?? []) as $change) {
            if (is_array($change)) {
                $changes[] = ['kind' => (string) ($change['kind'] ?? ''), 'summary' => (string) ($change['summary'] ?? $change['kind'] ?? '')];
            } elseif (is_scalar($change)) {
                $changes[] = ['kind' => '', 'summary' => (string) $change];
            }
        }

        $env = is_string($data['env'] ?? null) && $data['env'] !== '' ? $data['env'] : 'production';

        return [
            'file' => is_string($data['file'] ?? null) && $data['file'] !== '' ? $data['file'] : null,
            'auto' => (bool) ($data['auto'] ?? false),
            'env' => $env,
            'valid' => isset($data['valid']) ? (bool) $data['valid'] : null,
            'in_sync' => isset($data['in_sync']) ? (bool) $data['in_sync'] : null,
            'errors' => self::texts($data['errors'] ?? []),
            'warnings' => self::texts($data['warnings'] ?? []),
            'changes' => $changes,
            'blockers' => self::texts($data['blockers'] ?? []),
            'notes' => self::texts($data['notes'] ?? []),
        ];
    }

    /** Apply the cipi.yml of the live release now (cipi yml apply --yes): a job id, ability yml-manage. */
    public function applyYml(): string
    {
        return $this->job('POST', $this->path('/yml/apply'));
    }

    /**
     * Apply the cipi.yml after every successful deploy (CLI, panel and Git webhook), or stop: what Cipi
     * says now, with whether the sudo rule webhook deploys need is in place. Ability yml-manage.
     *
     * @return array{auto: bool, sudoers: bool, file: string|null}
     */
    public function ymlAuto(bool $on): array
    {
        $data = (array) ($this->api->post($this->path('/yml/auto/'.($on ? 'enable' : 'disable')))['data'] ?? []);

        return [
            'auto' => (bool) ($data['auto'] ?? $on),
            'sudoers' => (bool) ($data['sudoers'] ?? $data['auto'] ?? $on),
            'file' => is_string($data['file'] ?? null) && $data['file'] !== '' ? $data['file'] : null,
        ];
    }

    /**
     * The result of an app-yml-apply job: applied and unchanged complete the job; partial, blocked,
     * invalid and no-file fail it and still say why. Null for any other result.
     *
     * @return array{outcome: string, applied: int, failed: int, failures: list<string>, blockers: list<string>, errors: list<string>}|null
     */
    public static function ymlResult(mixed $result): ?array
    {
        if (! is_array($result) || ! is_string($result['outcome'] ?? null)) {
            return null;
        }

        return [
            'outcome' => $result['outcome'],
            'applied' => (int) ($result['applied'] ?? 0),
            'failed' => (int) ($result['failed'] ?? 0),
            'failures' => self::texts($result['failures'] ?? []),
            'blockers' => self::texts($result['blockers'] ?? []),
            'errors' => self::texts($result['errors'] ?? []),
        ];
    }

    /**
     * A feature this server may be too old for: what $read returns, or null when the server says it
     * does not have it yet. A token without $ability (403) becomes a ConnectorException that names
     * the ability; any other failure, a 503 of a command that failed included, goes through as it is.
     *
     * @template T
     *
     * @param  callable(): T  $read
     * @return T|null
     */
    public static function newer(callable $read, string $ability): mixed
    {
        try {
            return $read();
        } catch (ConnectorException $e) {
            if (self::unsupported($e)) {
                return null;
            }

            if ($e->getCode() === 403) {
                throw new ConnectorException(self::missingAbility($e, $ability), 403, $e);
            }

            throw $e;
        }
    }

    /**
     * Whether a failure means the server does not have the feature yet: a 404 of a route its
     * cipi/api does not know (not the 404 of an app, a preview… it cannot find), or the 503 cipi/api answers when the
     * core is too old ("Deploy status needs Cipi 5.8.4+ — this server runs Cipi 5.8.3…",
     * CipiVersionService::require), or its 501. Any other 503 is a command that failed, and an error.
     */
    public static function unsupported(ConnectorException $e): bool
    {
        if ($e->getCode() === 404) {
            return preg_match("/ '[^']*' not found/i", $e->getMessage()) !== 1;
        }

        // the 501 is the raw .env's (cipi app env --raw, Cipi 5.19.2)
        return $e->getCode() === 501 || ($e->getCode() === 503 && preg_match('/needs Cipi \d[\d.]*\+/i', $e->getMessage()) === 1);
    }

    /** The note for a 403: the token lacks $ability. */
    public static function missingAbility(ConnectorException $e, string $ability): string
    {
        return __('The Cipi API token lacks the :ability ability: create one with it (cipi api token create, or --full-access from Cipi 5.9). Cipi said: :reason', ['ability' => $ability, 'reason' => $e->getMessage()]);
    }

    /**
     * Why the cipi.yml cannot be read or changed through this server's API, when the answer means
     * the feature is not there for Studio rather than an error: the token lacks the ability (403),
     * or the server's Cipi is older than 5.6.4 (404 of a missing route, 503 of a missing command).
     * Null for any other failure.
     *
     * @param  'yml-view'|'yml-manage'  $ability
     */
    public static function ymlUnavailable(ConnectorException $e, string $ability): ?string
    {
        if ($e->getCode() === 404 && preg_match("/App '[^']*' not found/i", $e->getMessage())) {
            return null;
        }

        if ($e->getCode() === 403) {
            return __('The Cipi API token lacks the :ability ability: create one with it (cipi api token create).', ['ability' => $ability]);
        }

        if (in_array($e->getCode(), [404, 503], true)) {
            return __('This server cannot handle cipi.yml through its API: it needs Cipi 5.6.4 and cipi/api 1.35 or later (cipi self-update). Cipi said: :reason', ['reason' => $e->getMessage()]);
        }

        return null;
    }

    /** @param  array<string, mixed>  $body */
    private function job(string $method, string $path, array $body = []): string
    {
        $answer = $this->api->send($method, $path, $body === [] ? [] : ['json' => $body]);
        $id = $answer['job_id'] ?? null;

        return is_string($id) ? $id : throw new ConnectorException(__('Cipi did not start a job.'));
    }

    /**
     * A job of the server: pending, running, completed or failed, with its result and output.
     *
     * @return array{status: string, type: string, result: mixed, output: string}
     */
    public function jobStatus(string $id): array
    {
        $job = (array) ($this->api->get('/jobs/'.rawurlencode($id))['data'] ?? []);

        return [
            'status' => (string) ($job['status'] ?? 'pending'),
            'type' => (string) ($job['type'] ?? ''),
            'result' => $job['result'] ?? null,
            'output' => Str::limit((string) ($job['output'] ?? ''), 20000),
        ];
    }

    // ------------------------------------------------------------------ the agent in the app

    /** Where the app answers: its APP_URL, else https:// and its domain. */
    public function appUrl(): string
    {
        $override = trim((string) ($this->overrides['app_url'] ?? ''));

        if ($override !== '') {
            return rtrim($override, '/');
        }

        $url = trim((string) ($this->envValue('APP_URL') ?? ''));

        if ($url !== '' && preg_match('#^https?://#', $url) && ! str_contains($url, 'localhost')) {
            return rtrim($url, '/');
        }

        return 'https://'.($this->details()['domain'] ?? $this->app);
    }

    private function agentBase(): string
    {
        return $this->appUrl().'/'.trim($this->envValue('CIPI_ROUTE_PREFIX') ?: 'cipi', '/');
    }

    /**
     * The agent's MCP server: on when CIPI_MCP is, with CIPI_MCP_TOKEN (or the token typed in).
     *
     * @return array{installed: bool, enabled: bool, url: string, token: string|null, reason: string|null}
     */
    public function agent(): array
    {
        $env = $this->safeEnv();
        $installed = $env !== null && (array_key_exists('CIPI_WEBHOOK_TOKEN', $env) || array_key_exists('CIPI_MCP', $env) || array_key_exists('CIPI_APP_USER', $env));
        $enabled = self::truthy($env['CIPI_MCP'] ?? null);
        $token = $this->secret('mcp_token', 'CIPI_MCP_TOKEN');
        $url = $this->agentBase().'/mcp';

        return [
            'installed' => $installed,
            'enabled' => $enabled || filled($this->overrides['mcp_token'] ?? null),
            'url' => $url,
            'token' => $token,
            'reason' => self::agentReason($env !== null, $installed, $enabled || filled($this->overrides['mcp_token'] ?? null), $token !== null),
        ];
    }

    /** Why the agent's MCP server cannot be used, or null when it can. */
    private static function agentReason(bool $readable, bool $installed, bool $enabled, bool $token): ?string
    {
        if (! $readable) {
            return __('The app\'s .env could not be read: the API token needs the apps-env ability.');
        }

        if (! $installed) {
            return __('The Cipi agent is not in the app: composer require cipi/agent.');
        }

        if (! $enabled) {
            return __('Its MCP server is off: php artisan cipi:service mcp --enable, then cipi:generate-token mcp.');
        }

        if (! $token) {
            return __('No MCP token: php artisan cipi:generate-token mcp, or type it in.');
        }

        return null;
    }

    /** The agent's MCP server, ready to call; null while it is off. */
    public function mcp(): ?McpClient
    {
        $agent = $this->agent();

        return $agent['enabled'] && $agent['token'] !== null ? new McpClient($agent['url'], ['Authorization' => 'Bearer '.$agent['token']], 120) : null;
    }

    /**
     * The server's own MCP server (every app of the server, 176 tools in cipi/api 1.63): the API token, with the mcp-access ability.
     *
     * @return array{type: string, url: string, headers: array<string, string>}
     */
    public function serverMcp(): array
    {
        return ['type' => 'http', 'url' => $this->apiUrl.'/mcp', 'headers' => ['Authorization' => 'Bearer '.$this->apiToken]];
    }

    /**
     * The releases on disk, newest first, from the agent's deploy_status; null without the agent.
     *
     * @return array{current: string|null, commit: string|null, branch: string|null, pending: bool, in_progress: bool, releases: list<array{name: string, commit: string|null, current: bool, created_at: string|null}>, log: string|null}|null
     */
    public function releases(int $count = 20, int $logLines = 0): ?array
    {
        $mcp = $this->mcp();

        if ($mcp === null) {
            return null;
        }

        $status = (array) $mcp->call('deploy_status', ['releases' => max(1, min(50, $count)), 'log_lines' => max(0, min(300, $logLines))]);
        $releases = [];

        foreach ((array) ($status['releases'] ?? []) as $release) {
            if (is_array($release)) {
                $releases[] = [
                    'name' => (string) ($release['name'] ?? ''),
                    'commit' => isset($release['commit']) ? (string) $release['commit'] : null,
                    'current' => (bool) ($release['current'] ?? false),
                    'created_at' => isset($release['created_at']) ? (string) $release['created_at'] : null,
                ];
            }
        }

        $log = $status['last_deploy']['log'] ?? $status['log'] ?? null;

        return [
            'current' => isset($status['release']) ? (string) (is_array($status['release']) ? ($status['release']['name'] ?? '') : $status['release']) : null,
            'commit' => isset($status['commit']) ? (string) (is_array($status['commit']) ? ($status['commit']['sha'] ?? json_encode($status['commit'])) : $status['commit']) : null,
            'branch' => isset($status['deploy_branch']) ? (string) $status['deploy_branch'] : null,
            'pending' => (bool) ($status['pending'] ?? false),
            'in_progress' => (bool) ($status['in_progress'] ?? false),
            'releases' => $releases,
            'log' => is_array($log) ? implode("\n", array_map('strval', $log)) : (is_string($log) ? $log : null),
        ];
    }

    // ------------------------------------------------------------------ the anonymizer

    /**
     * The agent's anonymizer: an anonymized dump of the database, mailed as a link.
     *
     * @return array{enabled: bool, token: string|null, url: string, users_table: string, ttl: int, reason: string|null}
     */
    public function anonymizer(): array
    {
        $env = $this->safeEnv() ?? [];
        $enabled = self::truthy($env['CIPI_ANONYMIZER'] ?? null) || filled($this->overrides['anonymizer_token'] ?? null);
        $token = $this->secret('anonymizer_token', 'CIPI_ANONYMIZER_TOKEN');

        return [
            'enabled' => $enabled,
            'token' => $token,
            'url' => $this->agentBase().'/db',
            'users_table' => (string) ($env['CIPI_ANONYMIZER_USERS_TABLE'] ?? 'users'),
            'ttl' => (int) ($env['CIPI_ANONYMIZER_TTL'] ?? 15),
            'reason' => self::anonymizerReason($enabled, $token !== null),
        ];
    }

    private static function anonymizerReason(bool $enabled, bool $token): ?string
    {
        if (! $enabled) {
            return __('The anonymizer is off: php artisan cipi:service anonymize --enable, then cipi:generate-token anonymize.');
        }

        if (! $token) {
            return __('No anonymizer token: php artisan cipi:generate-token anonymize, or type it in.');
        }

        return null;
    }

    /**
     * Ask the agent for an anonymized dump: it queues the job and mails a download link, valid
     * for CIPI_ANONYMIZER_TTL minutes, to that address. Nothing comes back but "queued".
     *
     * @return array<string, mixed>
     */
    public function requestAnonymizedDump(string $email, bool $gzip = true): array
    {
        $anonymizer = $this->anonymizer();

        if ($anonymizer['reason'] !== null) {
            throw new ConnectorException($anonymizer['reason']);
        }

        try {
            $response = Http::withToken((string) $anonymizer['token'])->acceptJson()->connectTimeout(10)->timeout(60)
                ->post($anonymizer['url'], ['email' => $email, 'gzip' => $gzip]);
        } catch (ConnectionException $e) {
            throw new ConnectorException(__('The app is not reachable: :reason', ['reason' => Str::limit($e->getMessage(), 200)]), previous: $e);
        }

        if (! $response->successful()) {
            $error = $response->json('message') ?? $response->json('error') ?? Str::limit($response->body(), 300);
            $details = $response->json('details');

            throw new ConnectorException(trim(__('The anonymizer answered :status: :error', ['status' => $response->status(), 'error' => is_string($error) ? $error : json_encode($error)]).(is_array($details) ? ' '.Str::limit((string) json_encode($details, JSON_UNESCAPED_SLASHES), 400) : '')));
        }

        return (array) $response->json();
    }

    /**
     * The anonymizer tool of the agent: audit (what the config covers and misses), config (the
     * file in use), scan (a config proposed from the live schema), transformations (the rules).
     *
     * @param  array<string, mixed>  $arguments
     */
    public function anonymizerTool(string $action, array $arguments = []): mixed
    {
        $mcp = $this->mcp() ?? throw new ConnectorException($this->agent()['reason'] ?? __('The agent\'s MCP server is off.'));

        return $mcp->call('anonymizer', ['action' => $action, ...$arguments]);
    }

    /** Write anonymization.json on the server from the live schema (cipi:init-anonymize --scan): a job id. */
    public function generateAnonymizerConfig(bool $force = false): string
    {
        return $this->artisan('cipi:init-anonymize --scan'.($force ? ' --force' : ''));
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, string>|null */
    private function safeEnv(): ?array
    {
        try {
            return $this->env();
        } catch (ConnectorException) {
            return null;
        }
    }

    private function envValue(string $key): ?string
    {
        $value = ($this->safeEnv() ?? [])[$key] ?? null;

        return $value === null || self::redacted($value) ? null : $value;
    }

    /** A token typed in by the administrators wins over the .env's, which the API may hide. */
    private function secret(string $override, string $env): ?string
    {
        $typed = trim((string) ($this->overrides[$override] ?? ''));

        return $typed !== '' ? $typed : $this->envValue($env);
    }

    /** @return list<string> the lines of a list the API sends, as text */
    private static function texts(mixed $list): array
    {
        return array_values(array_map(fn ($line) => is_scalar($line) ? (string) $line : (string) json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), is_array($list) ? $list : []));
    }

    public static function truthy(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value, " \"'")), ['1', 'true', 'on', 'yes'], true);
    }

    /** Bytes as a person reads them; null for anything that is not a number. */
    public static function size(mixed $bytes): ?string
    {
        return is_numeric($bytes) ? Number::fileSize((int) $bytes, maxPrecision: 1) : null;
    }

    /** What the API shows instead of a secret: ****, [hidden], ••• */
    public static function redacted(string $value): bool
    {
        $value = trim($value, " \"'");

        return $value === '' || preg_match('/^(\*+|•+|\[(hidden|redacted)\]|<redacted>|redacted|hidden)$/i', $value) === 1;
    }
}
