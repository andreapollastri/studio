<?php

namespace App\Server;

use App\Enums\Framework;
use App\Enums\SiteStatus;
use App\Enums\WorkspaceStatus;
use App\Git\GitAccount;
use App\Models\Project;
use App\Models\Workspace;
use App\Workspaces\WorkspaceManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * `<slug>.<domain>`: the deploy branch of a project, served by this server.
 * Created once, deployed on every push to the deploy branch (the git provider's webhook)
 * or by hand from the admin page.
 */
final class ProjectSites
{
    public function __construct(private readonly StudioAdmin $admin, private readonly WorkspaceManager $workspaces) {}

    public function provision(Project $project): void
    {
        $project->forceFill(['site_status' => SiteStatus::Provisioning, 'last_error' => null])->save();

        try {
            $git = $this->deployAccount($project);
            $this->assertTokenWorks($git);

            if ($this->isLocal()) {
                // Development: no server to talk to, pretend the site exists.
                $project->forceFill(['site_status' => SiteStatus::Ready, 'larapilot_api_token' => $project->larapilot_api_token ?: Str::random(40)])->save();
            } else {
                if ($project->needsBootstrap()) {
                    // A repository Studio just created on the git provider: fill it with the latest
                    // Laravel, Laravel Boost and Larapilot, or Symfony, Symfony AI Mate and Partitura,
                    // push, then provision it like any other.
                    $this->admin->run('project-bootstrap', [$project->slug], [
                        'repo_url' => $project->repo_url,
                        'branch' => $project->default_branch,
                        'php_version' => $project->php_version,
                        'framework' => $project->framework->value,
                        ...$this->gitInput($git),
                        // the first commit carries the identity of the account the repository was created with
                        'git_name' => $git->name(),
                        'git_email' => $git->email(),
                    ]);

                    $project->forceFill(['settings' => array_merge($project->settings ?? [], ['bootstrap' => false])])->save();
                }

                $result = $this->admin->run('project-create', [$project->slug], [
                    'repo_url' => $project->repo_url,
                    'branch' => $project->default_branch,
                    'php_version' => $project->php_version,
                    'db_engine' => $project->db_engine,
                    'site_host' => $project->siteHost(),
                    'site_aliases' => implode(' ', $project->siteAliases()),
                    ...$this->gitInput($git),
                    ...$project->serviceInput(),
                ]);

                $project->forceFill([
                    'site_status' => SiteStatus::Ready,
                    'larapilot_api_token' => $result['larapilot_api_token'] ?? $project->larapilot_api_token,
                    'deployed_sha' => $result['sha'] ?? null,
                    'deployed_at' => now(),
                    ...$this->recognised($project, $result),
                ])->save();
            }

            $this->ensureWebhook($project, $git);
        } catch (ServerException|RuntimeException $e) {
            $project->forceFill(['site_status' => SiteStatus::Failed, 'last_error' => Str::limit($this->explain($e), 1000)])->save();
        }
    }

    public function deploy(Project $project): void
    {
        // Nothing to deploy onto yet: never provisioned, or the provisioning failed.
        // Deploy means "make the site exist", and the real reason shows if it fails again.
        if ($project->site_status === SiteStatus::New || $project->deployed_at === null) {
            $this->provision($project);

            return;
        }

        $project->forceFill(['site_status' => SiteStatus::Deploying, 'last_error' => null])->save();

        try {
            if ($this->isLocal()) {
                $project->forceFill(['site_status' => SiteStatus::Ready, 'deployed_sha' => 'local', 'deployed_at' => now()])->save();

                return;
            }

            $git = $this->deployAccount($project);
            $this->assertTokenWorks($git);

            $result = $this->admin->run('project-deploy', [$project->slug], [
                'branch' => $project->default_branch,
                'php_version' => $project->php_version,
                ...$this->gitInput($git),
                // the workers of a Symfony site are the transports and the schedules of the code just deployed
                ...$project->serviceInput(),
            ]);

            $project->forceFill([
                'site_status' => SiteStatus::Ready,
                'deployed_sha' => $result['sha'] ?? $project->deployed_sha,
                'deployed_at' => now(),
                ...$this->recognised($project, $result),
            ])->save();
        } catch (ServerException|RuntimeException $e) {
            $project->forceFill(['site_status' => SiteStatus::Failed, 'last_error' => Str::limit($this->explain($e), 1000)])->save();
        }
    }

    /**
     * What the helper found in the repository: its framework, and whether the site serves the
     * toolkit's dashboard.
     *
     * @param  array<string, mixed>  $result
     * @return array{framework: Framework, has_dashboard: bool}
     */
    private function recognised(Project $project, array $result): array
    {
        return [
            'framework' => Framework::tryFrom((string) ($result['framework'] ?? '')) ?? $project->framework,
            'has_dashboard' => (bool) ($result['dashboard'] ?? $project->has_dashboard),
        ];
    }

    /** Apply the project settings to the site and to every workspace of the project on the server. */
    public function configure(Project $project): void
    {
        if ($this->isLocal()) {
            return;
        }

        if ($project->site_status !== SiteStatus::New) {
            try {
                $this->admin->run('project-configure', [$project->slug], [
                    'php_version' => $project->php_version,
                    'site_host' => $project->siteHost(),
                    'site_aliases' => implode(' ', $project->siteAliases()),
                    ...$project->serviceInput(),
                ]);
                $project->forceFill(['last_error' => null])->save();
            } catch (ServerException $e) {
                $project->forceFill(['last_error' => Str::limit($e->getMessage(), 1000)])->save();
            }
        }

        $project->workspaces()
            ->whereNot('status', WorkspaceStatus::Deleted->value)
            ->whereNotNull('path')
            ->get()
            ->each(fn (Workspace $workspace) => $this->workspaces->driverFor($workspace)->configure($workspace));
    }

    /**
     * Take the project off the server, then out of the database: every workspace
     * first (each row's deletion queues its removal from the server), the site,
     * the push webhook on the forge, and last the row itself. The row stays, marked
     * "deleting", while this runs: a queued job needs it, and the page shows why.
     */
    public function destroy(Project $project): void
    {
        $project->forceFill(['site_status' => SiteStatus::Deleting, 'last_error' => null])->save();

        $project->workspaces()->get()->each->delete();

        // Also for a site whose creation failed halfway: the helper removes whatever is there.
        if (! $this->isLocal()) {
            try {
                $this->admin->run('project-delete', [$project->slug]);
            } catch (ServerException $e) {
                Log::error("The site of {$project->slug} could not be removed from the server: {$e->getMessage()}");
            }
        }

        if ($project->webhook_id && ($repo = $project->repositoryPath()) && ($git = $project->deployAccount())) {
            try {
                $git->provider()->deleteWebhook($git->token(), $repo, $project->webhook_id);
            } catch (RuntimeException $e) {
                Log::warning("The push webhook of {$project->slug} could not be removed: {$e->getMessage()}");
            }
        }

        $project->delete();
    }

    /**
     * The push webhook again, at Studio's address of now (the domain moved: the old webhook calls
     * a host that is gone). The old one is removed when the git host still has it.
     */
    public function renewWebhook(Project $project): void
    {
        $git = $this->deployAccount($project);

        if ($project->webhook_id && ($repo = $project->repositoryPath())) {
            try {
                $git->provider()->deleteWebhook($git->token(), $repo, $project->webhook_id);
            } catch (RuntimeException $e) {
                Log::info("The old push webhook of {$project->slug} could not be removed: {$e->getMessage()}");
            }
        }

        $project->forceFill(['webhook_id' => null])->save();
        $this->ensureWebhook($project, $git);
    }

    /** The push webhook that deploys the site; registered once, with the repository account, on its host. */
    private function ensureWebhook(Project $project, GitAccount $git): void
    {
        if ($project->webhook_id || ! ($repo = $project->repositoryPath())) {
            return;
        }

        $secret = $project->webhook_secret ?: Str::random(40);
        $project->forceFill(['webhook_secret' => $secret])->save();

        $id = $git->provider()->createPushWebhook($git->token(), $repo, route('api.git.webhook', $project), $secret, $project->default_branch);

        $project->forceFill(['webhook_id' => $id])->save();
    }

    private function deployAccount(Project $project): GitAccount
    {
        return $project->deployAccount() ?? throw new RuntimeException(__('No administrator\'s git account on :host is set to deploy this project: pick one in the project.', [
            'host' => (string) (parse_url($project->repo_url, PHP_URL_HOST) ?: $project->repo_url),
        ]));
    }

    /** Fail before the helper runs when the git host already refuses the token. */
    private function assertTokenWorks(GitAccount $git): void
    {
        $git->provider()->whoAmI($git->token());
    }

    private function explain(ServerException|RuntimeException $e): string
    {
        $message = $e->getMessage();

        if (str_contains($message, 'Invalid username or token') || str_contains($message, 'Password authentication is not supported')) {
            return __('The git host refused the deploying account\'s token. Replace it (Settings → Accounts, or a service account in Administration → Connectors), or choose another account in the project\'s settings, then deploy again.');
        }

        return $message;
    }

    /**
     * How the helper reaches the repository: the token, the user name git sends
     * with it, and the setting of Larapilot or Partitura that turns the forge integration on.
     *
     * @return array<string, string>
     */
    private function gitInput(GitAccount $git): array
    {
        return ['git_token' => $git->token(), 'git_username' => $git->username(), 'git_provider' => $git->provider()->key()];
    }

    private function isLocal(): bool
    {
        return config('studio.driver') === 'local';
    }
}
