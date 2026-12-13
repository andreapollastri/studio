<?php

namespace App\Console\Commands;

use App\Console\Concerns\ReadsTextInput;
use App\Console\Concerns\RenewsWebhooks;
use App\Models\Domain;
use App\Server\ProjectSites;
use App\Server\SiteAccess;
use App\Server\StudioDomain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Studio's half of giving the dashboard an address of its own (or studio.<domain> back), while
 * every site, preview and sandbox stays where it is. With --check, before anything changes: is
 * the host free, or does a project already answer there? With --webhooks, once Studio runs at
 * the new address: every push webhook is registered again there. Root runs it through
 * `studio-domain dashboard`, which does the server's half (the .env, Caddy, the certificate).
 */
class MoveDashboard extends Command
{
    use ReadsTextInput;
    use RenewsWebhooks;

    protected $signature = 'studio:move-dashboard
        {host : where the dashboard is about to answer, or answers now}
        {--check : only say whether the host is free: not a project\'s site, a preview or a sandbox}
        {--webhooks : register every push webhook again, at the address Studio has now}';

    protected $description = 'The dashboard at another address: is it free, and the push webhooks once it moved';

    public function handle(SiteAccess $access, ProjectSites $sites): int
    {
        $host = strtolower($this->textArgument('host') ?? '');

        if (preg_match(Domain::PATTERN, $host) !== 1 || strlen($host) > 253) {
            $this->line('A host name, like panel.agency.com.');

            return self::FAILURE;
        }

        if ($this->option('check')) {
            $target = $access->resolveHost($host);

            if ($target !== null) {
                $what = $target['kind'] === 'site' ? 'the site' : 'a preview';
                $this->line("{$host} is the address of {$what} of {$target['project']->slug}: the dashboard cannot answer there too.");

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        if (! $this->option('webhooks')) {
            $this->line('Nothing to do: --check before the move, --webhooks after it.');

            return self::FAILURE;
        }

        if (StudioDomain::dashboardHost() !== $host) {
            $this->line('Studio still runs at '.StudioDomain::dashboardHost().": rebuild its configuration at {$host} first.");

            return self::FAILURE;
        }

        // this server is what the dashboard's host resolves to: ask again at the new one
        Cache::forget('studio:server-addresses');
        Log::notice("Studio's dashboard moved to {$host}");

        return $this->renewWebhooks($sites, 'the dashboard moved') === 0 ? self::SUCCESS : self::FAILURE;
    }
}
