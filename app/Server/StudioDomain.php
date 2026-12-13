<?php

namespace App\Server;

use App\Models\Domain;
use Illuminate\Support\Str;

/**
 * Studio's domain, the dashboard's own address and the certificates, as Administration →
 * System handles them. The work itself is root's (`studio-domain` on the server): the helper
 * starts it as a unit of its own, because it restarts Caddy and Studio's services, and that
 * unit leaves its state and what it printed in two files Studio reads. Before asking, Studio
 * checks what it can check itself: the name, that nothing else answers there, that the DNS
 * points here. From the page there is no going on without the DNS: that is `--skip-dns`, for
 * whoever sits on the server.
 */
final class StudioDomain
{
    public const CHANGE = 'change';

    public const DASHBOARD = 'dashboard';

    public const RENEW = 'renew';

    public function __construct(
        private readonly StudioAdmin $admin,
        private readonly DomainDns $dns,
        private readonly SiteAccess $sites,
    ) {}

    /** Where the dashboard answers: studio.<domain>, unless an administrator gave it an address of its own. */
    public static function dashboardHost(): string
    {
        $own = strtolower(trim((string) config('studio.dashboard_host')));

        return $own !== '' ? $own : self::defaultDashboardHost();
    }

    public static function defaultDashboardHost(): string
    {
        return 'studio.'.strtolower((string) config('studio.domain'));
    }

    /** The dashboard's host once the domain is $to: it follows when it is under the domain of now, and stays otherwise. */
    public static function dashboardHostOn(string $to): string
    {
        $host = self::dashboardHost();
        $from = strtolower((string) config('studio.domain'));

        if ($host === $from) {
            return $to;
        }

        return str_ends_with($host, '.'.$from) ? substr($host, 0, -strlen($from)).$to : $host;
    }

    /** Only a server installation has a root to do this; a local one is a checkout. */
    public function managed(): bool
    {
        return config('studio.driver') === 'native';
    }

    /**
     * The last task asked from the page: action (change, dashboard, renew), target, status
     * (running, ok, failed), message, started_at, finished_at, and the last lines it printed.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $path = (string) config('studio.domain_task.state');

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $state = json_decode((string) file_get_contents($path), true);

        return is_array($state) ? [...$state, 'log' => $this->log()] : [];
    }

    public function running(): bool
    {
        return ($this->state()['status'] ?? null) === 'running';
    }

    /**
     * What the task printed, without a terminal's colours; the end of it, for a page.
     *
     * @return list<string>
     */
    private function log(int $lines = 40): array
    {
        $path = (string) config('studio.domain_task.log');

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $text = (string) preg_replace('/\e\[[0-9;]*m/', '', (string) file_get_contents($path, false, null, max(0, (int) filesize($path) - 16384)));
        $kept = array_values(array_filter(array_map('rtrim', preg_split('/\R/', $text) ?: []), fn (string $line) => trim($line) !== ''));

        return array_slice($kept, -$lines);
    }

    /**
     * Every certificate Caddy keeps: the host, the days it has left, its state (ok, due, late,
     * expired), who issued it, and whether Studio still serves that host.
     *
     * @return list<array{host: string, days: int, state: string, served: bool, expires_at: string|null, issuer: string|null}>
     */
    public function certificates(): array
    {
        $rows = $this->admin->run('domain-certificates')['certificates'] ?? [];

        return array_values(array_map(fn (array $row) => [
            'host' => (string) ($row['host'] ?? ''),
            'days' => (int) ($row['days'] ?? 0),
            'state' => (string) ($row['state'] ?? ''),
            'served' => (bool) ($row['served'] ?? false),
            'expires_at' => isset($row['expires_at']) ? (string) $row['expires_at'] : null,
            'issuer' => isset($row['issuer']) ? (string) $row['issuer'] : null,
        ], array_filter(is_array($rows) ? $rows : [], 'is_array')));
    }

    /** Why Studio cannot move to that domain, in a sentence; null when it can be asked of the server. */
    public function whyNotDomain(string $domain): ?string
    {
        $current = strtolower((string) config('studio.domain'));

        if (preg_match(Domain::PATTERN, $domain) !== 1 || strlen($domain) > 253) {
            return __('A domain name, like dev.agency.com, without https://.');
        }

        if ($domain === $current) {
            return __('Studio is on :domain already.', ['domain' => $domain]);
        }

        if (Domain::query()->where('name', $domain)->exists()) {
            return __(':domain is one of the clients\' domains of Administration → Domains: remove it there first.', ['domain' => $domain]);
        }

        $dashboard = self::dashboardHostOn($domain);
        // any name under the wildcard: a random one, so that a record of its own does not answer for it
        $probe = 'studio-probe-'.Str::lower(Str::random(6)).'.'.$domain;

        if (! $this->dns->pointsHere($probe) || ! $this->dns->pointsHere($dashboard)) {
            return __('*.:domain does not point at this server yet (:expected): create the record *.:domain  A  <this server>, wait for it, then try again. :dashboard must answer here too.', [
                'domain' => $domain, 'dashboard' => $dashboard, 'expected' => implode(', ', $this->dns->serverAddresses()) ?: '?',
            ]);
        }

        return null;
    }

    /** Why the dashboard cannot answer at that host, in a sentence; null when it can be asked of the server. */
    public function whyNotDashboard(string $host): ?string
    {
        if (preg_match(Domain::PATTERN, $host) !== 1 || strlen($host) > 253) {
            return __('A host name, like panel.agency.com, without https://.');
        }

        if ($host === self::dashboardHost()) {
            return __('The dashboard is at :host already.', ['host' => $host]);
        }

        if ($this->sites->resolveHost($host) !== null) {
            return __(':host is the address of a project\'s site or of a preview.', ['host' => $host]);
        }

        if (! $this->dns->pointsHere($host)) {
            return __(':host does not point at this server yet (:expected): create the record :host  A  <this server>, wait for it, then try again.', [
                'host' => $host, 'expected' => implode(', ', $this->dns->serverAddresses()) ?: '?',
            ]);
        }

        return null;
    }

    /** Studio, every site, preview and sandbox to another domain. */
    public function change(string $domain): void
    {
        $this->start(self::CHANGE, $domain);
    }

    /** The dashboard alone at a host of its own, or back at studio.<domain>. */
    public function moveDashboard(string $host): void
    {
        $this->start(self::DASHBOARD, $host === self::defaultDashboardHost() ? 'default' : $host);
    }

    /** A new certificate for a host Studio serves: the one Caddy keeps is thrown away first. */
    public function renew(string $host): void
    {
        $this->start(self::RENEW, $host);
    }

    private function start(string $action, string $target): void
    {
        // on stdin, not as arguments: a host name may be longer than the helper lets an argument be
        $this->admin->run('domain-start', [], ['action' => $action, 'target' => $target]);
    }
}
