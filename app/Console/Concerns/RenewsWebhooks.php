<?php

namespace App\Console\Concerns;

use App\Models\Project;
use App\Server\ProjectSites;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Every push webhook again, at the address Studio has now: after its domain moved, or the
 * dashboard alone. The old ones would call a host that no longer answers for Studio.
 */
trait RenewsWebhooks
{
    /** @return int how many could not be registered again */
    protected function renewWebhooks(ProjectSites $sites, string $after): int
    {
        $failed = 0;

        foreach (Project::query()->whereNotNull('webhook_id')->orderBy('slug')->get() as $project) {
            try {
                $sites->renewWebhook($project);
                $this->line("webhook of {$project->slug}: registered at ".route('api.git.webhook', $project));
            } catch (Throwable $e) {
                $failed++;
                $this->line("webhook of {$project->slug}: FAILED, {$e->getMessage()} (Deploy the site from its settings to try again)");
                Log::warning("The push webhook of {$project->slug} could not be registered again after {$after}: {$e->getMessage()}");
            }
        }

        return $failed;
    }
}
