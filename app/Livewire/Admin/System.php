<?php

namespace App\Livewire\Admin;

use App\Audit\Audit;
use App\Livewire\Concerns\CreatesSshKeys;
use App\Models\Domain;
use App\Models\Project;
use App\Models\SshKey;
use App\Server\DashboardVisibility;
use App\Server\PhpVersions;
use App\Server\SecurityPolicy;
use App\Server\ServerException;
use App\Server\StudioDomain;
use App\Server\Updates;
use App\Support\SecurityLog;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The installation itself: its release and updates, its domain, the dashboard's
 * address and the certificates, its SSH keys and the projects they are shared
 * with, and the git hosts.
 */
#[Layout('layouts::app')]
#[Title('System · Administration')]
class System extends Component
{
    use CreatesSshKeys;

    public ?string $error = null;

    /** Nightly updates to the newest build of the channel; the switch on the page. */
    public bool $automatic = true;

    /** stable: release tags; beta: the head of main, for beta testers. */
    public string $channel = 'stable';

    /** Every package on the server to its newest version, every night. */
    public bool $serverAutomatic = true;

    /** Whether the dashboard shows its sign-in page to anyone; the switch on the page. */
    public bool $visible = true;

    /** The domain Studio would move to: the field of its form. */
    public string $newDomain = '';

    /** The address the dashboard would answer at: the field of its form. */
    public string $newDashboard = '';

    /**
     * The certificates Caddy keeps, once the page asked root's helper for them; null until then.
     *
     * @var list<array{host: string, days: int, state: string, served: bool, expires_at: string|null, issuer: string|null}>|null
     */
    public ?array $certificateList = null;

    public ?string $certificateListError = null;

    /** Who must have two-factor authentication set up: off, admins or all (SecurityPolicy). */
    public string $twoFactor = SecurityPolicy::OFF;

    /** The uuid of the system key whose projects the modal edits. */
    public ?string $sharing = null;

    /** @var array<string, string> project uuid => off, admins or developers */
    public array $share = [];

    public function mount(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $updates = app(Updates::class);
        $this->automatic = (bool) ($updates->state()['auto'] ?? true);
        $this->channel = $updates->channel();
        $this->serverAutomatic = (bool) ($updates->systemState()['auto'] ?? true);
        $this->visible = ! app(DashboardVisibility::class)->hidden();
        $this->twoFactor = app(SecurityPolicy::class)->twoFactor();
    }

    public function updatedTwoFactor(string $policy): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $this->twoFactor = app(SecurityPolicy::class)->setTwoFactor($policy);
        SecurityLog::record('policy.two-factor', ['policy' => $this->twoFactor, 'by' => auth()->user()->email], 'notice');
        Audit::action('settings.two-factor-policy-changed', null, ['policy' => $this->twoFactor]);

        Flux::toast(variant: 'success', text: match ($this->twoFactor) {
            SecurityPolicy::ALL => __('Everyone sets two-factor up at their next page, before anything else.'),
            SecurityPolicy::ADMINS => __('Administrators set two-factor up at their next page, before anything else.'),
            default => __('Two-factor authentication is optional again.'),
        });
    }

    public function updatedVisible(bool $on): void
    {
        app(DashboardVisibility::class)->setHidden(! $on);
        Log::notice('Studio\'s dashboard is now '.($on ? 'public' : 'hidden').', by '.auth()->user()->email);
        Audit::action($on ? 'settings.dashboard-shown' : 'settings.dashboard-hidden');

        Flux::toast(variant: 'success', text: $on
            ? __('Studio shows its sign-in page to anyone again.')
            : __('Studio is hidden. Keep the link to get in: you are signed in, this browser already has it.'));
    }

    public function rotateDoor(): void
    {
        app(DashboardVisibility::class)->rotateDoor();
        Log::notice('A new door link for Studio\'s dashboard, by '.auth()->user()->email);
        Audit::action('settings.door-rotated');

        Flux::toast(variant: 'success', text: __('New link made: the previous one no longer opens Studio.'));
    }

    /** The certificates, asked after the page is drawn: the helper asks Studio about every host Caddy keeps one for. */
    public function loadCertificates(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $domain = app(StudioDomain::class);

        if (! $domain->managed()) {
            $this->certificateList = [];

            return;
        }

        try {
            $this->certificateList = $domain->certificates();
            $this->certificateListError = null;
        } catch (ServerException $e) {
            $this->certificateList = [];
            $this->certificateListError = $e->getMessage();
        }
    }

    /** The form that moves Studio to another domain, for whoever typed their password again. */
    public function askDomain(): void
    {
        if ($this->passwordAgain()) {
            return;
        }

        $this->newDomain = '';
        $this->resetValidation('newDomain');
        Flux::modal('change-domain')->show();
    }

    /** Studio, every site, preview and sandbox to another domain: root's studio-domain does it, as its own unit. */
    public function changeDomain(): void
    {
        $domain = app(StudioDomain::class);
        $from = (string) config('studio.domain');
        $to = $this->newDomain = strtolower(trim($this->newDomain));

        $this->domainTask($domain, 'newDomain', fn () => $domain->whyNotDomain($to), function () use ($domain, $from, $to) {
            $domain->change($to);
            SecurityLog::record('domain.change-requested', ['from' => $from, 'to' => $to, 'by' => auth()->user()->email], 'notice');
            Audit::action('settings.domain-change-requested', null, ['from' => $from, 'to' => $to]);
            Flux::modal('change-domain')->close();
            Flux::toast(variant: 'success', text: __('Studio is moving to :domain. This address stops answering: open the new one and sign in again.', ['domain' => $to]));
        });
    }

    /** The form that gives the dashboard an address of its own. */
    public function askDashboard(): void
    {
        if ($this->passwordAgain()) {
            return;
        }

        $this->newDashboard = '';
        $this->resetValidation('newDashboard');
        Flux::modal('move-dashboard')->show();
    }

    /** The dashboard alone at another host; the sites, previews and sandboxes stay where they are. */
    public function moveDashboard(): void
    {
        $this->dashboardTo($this->newDashboard = strtolower(trim($this->newDashboard)), 'newDashboard');
    }

    /** The dashboard back at studio.<domain>. */
    public function resetDashboard(): void
    {
        $this->dashboardTo(StudioDomain::defaultDashboardHost(), 'dashboardReset');
    }

    /** @param  string  $field  where what is wrong is said: the form's field, or under the button that asked */
    private function dashboardTo(string $to, string $field): void
    {
        $domain = app(StudioDomain::class);
        $from = StudioDomain::dashboardHost();

        $this->domainTask($domain, $field, fn () => $domain->whyNotDashboard($to), function () use ($domain, $from, $to) {
            $domain->moveDashboard($to);
            SecurityLog::record('dashboard.move-requested', ['from' => $from, 'to' => $to, 'by' => auth()->user()->email], 'notice');
            Audit::action('settings.dashboard-move-requested', null, ['from' => $from, 'to' => $to]);
            Flux::modal('move-dashboard')->close();
            Flux::toast(variant: 'success', text: __('The dashboard is moving to :host. This address stops answering: open the new one and sign in again.', ['host' => $to]));
        });
    }

    /** A new certificate for a host Studio serves: Caddy forgets the one it keeps and asks for another. */
    public function renewCertificate(string $host): void
    {
        $domain = app(StudioDomain::class);
        $host = strtolower(trim($host));

        $this->domainTask($domain, 'certificates', fn (): ?string => preg_match(Domain::PATTERN, $host) === 1 ? null : (string) __('That is not a host name.'), function () use ($domain, $host) {
            $domain->renew($host);
            Audit::action('settings.certificate-renewal-requested', null, ['host' => $host]);
            Flux::toast(variant: 'success', text: __('A new certificate for :host is on its way. Caddy restarts for it: open terminals and live previews reconnect.', ['host' => $host]));
        });
    }

    /**
     * One of the three things that reach root's studio-domain: for an administrator who typed
     * their password again, on a server installation, once Studio's own checks pass ($why says
     * what is wrong, on $field). What the helper refuses is said on the field too.
     *
     * @param  callable(): (string|null)  $why
     */
    private function domainTask(StudioDomain $domain, string $field, callable $why, callable $start): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        if ($this->passwordAgain()) {
            return;
        }

        $this->resetValidation($field);

        if (! $domain->managed()) {
            $this->addError($field, __('The domain and the certificates are the server\'s. This Studio is a local installation.'));

            return;
        }

        if (($reason = $why()) !== null) {
            $this->addError($field, $reason);

            return;
        }

        try {
            $start();
            $this->dispatch('domain-task-started');
        } catch (ServerException $e) {
            $this->addError($field, $e->getMessage());
        }
    }

    /**
     * These reach root: the password again, as for the SSH terminal, for as long as that page
     * would take it. True when the person was sent to type it; they come back to this section.
     */
    private function passwordAgain(): bool
    {
        if (time() - (int) session('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800)) {
            return false;
        }

        session()->put('url.intended', route('admin.system').'#domain');
        $this->redirect(route('password.confirm'));

        return true;
    }

    public function updatedAutomatic(bool $on): void
    {
        $this->setAutomatic($on);
    }

    public function updatedServerAutomatic(bool $on): void
    {
        $updates = app(Updates::class);

        $this->guard($updates, function () use ($updates, $on) {
            $updates->setSystemAutomatic($on);
            Audit::action('updates.server-automatic-changed', null, ['automatic' => $on]);
            Flux::toast(text: $on ? __('The server updates its packages every night.') : __('Nightly server updates are off.'));
        });
    }

    /** Every package and tool on the server to its newest version, now. */
    public function updateServer(): void
    {
        $updates = app(Updates::class);

        $this->guard($updates, function () use ($updates) {
            $updates->startSystem();
            Audit::action('updates.server-requested');
            $this->dispatch('system-update-started');
            Flux::toast(variant: 'success', text: __('The server update started. Studio\'s services restart for a moment when it ends.'));
        });
    }

    /** One of the release's optional PHP versions (8.3, 8.4, 8.5) onto the server, on the queue. */
    public function installPhp(string $version): void
    {
        $updates = app(Updates::class);

        $this->guard($updates, function () use ($version) {
            app(PhpVersions::class)->install($version);
            Audit::action('updates.php-install-requested', null, ['version' => $version]);
            Flux::toast(variant: 'success', text: __('Installing PHP :version: a few minutes. The project forms offer it once it is done.', ['version' => $version]));
        });
    }

    public function updatedChannel(string $channel): void
    {
        $this->channel = $channel === 'beta' ? 'beta' : 'stable';
        $updates = app(Updates::class);

        $this->guard($updates, function () use ($updates) {
            $updates->setChannel($this->channel);
            Audit::action('updates.channel-changed', null, ['channel' => $this->channel]);
            Flux::toast(text: $this->channel === 'beta'
                ? __('Beta tester mode: Studio follows the main branch.')
                : __('Studio follows the release tags again.'));
        });
    }

    /** Build and install the newest build of the channel now, even when it is the installed one. */
    public function forceUpdate(): void
    {
        $updates = app(Updates::class);

        $this->guard($updates, function () use ($updates) {
            $updates->start(force: true);
            Audit::action('updates.requested', null, ['force' => true]);
            $this->dispatch('system-update-started');
            Flux::toast(variant: 'success', text: __('Forced update started: the newest build of the channel is built and installed again.'));
        });
    }

    public function check(): void
    {
        $updates = app(Updates::class);

        $this->guard($updates, function () use ($updates) {
            $result = $updates->check();

            Flux::toast(text: ($result['update_available'] ?? false) === true
                ? __('Studio :version is available.', ['version' => (string) ($result['target'] ?? '')])
                : ($updates->waiting() ?? __('Studio is up to date.')));
        });
    }

    public function update(): void
    {
        $updates = app(Updates::class);

        $this->guard($updates, function () use ($updates) {
            $updates->start();
            Audit::action('updates.requested');
            $this->dispatch('system-update-started');
            Flux::toast(variant: 'success', text: __('The update started. Studio goes into maintenance for a moment while it switches.'));
        });
    }

    /**
     * The installation's SSH keys: for the connections of the SSH terminal
     * and, later, for the servers Studio creates.
     *
     * @return Collection<int, SshKey>
     */
    #[Computed]
    public function keys(): Collection
    {
        return SshKey::query()->system()->withCount('connections')->with(['projects' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get();
    }

    public function saveKey(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $key = $this->createKey(null);

        if ($key) {
            unset($this->keys);
            $this->showKey($key->uuid);
        }
    }

    public function showKey(string $id): void
    {
        $this->shownKey = $this->systemKey($id)->uuid;

        Flux::modal('ssh-public-key')->show();
    }

    public function deleteKey(string $id): void
    {
        $this->systemKey($id)->delete();
        unset($this->keys);

        Flux::toast(text: __('Key removed. The connections that used it need another one.'));
    }

    /** Which projects a key is shared with, and with whom on each: administrators only, or their developers too. */
    public function editSharing(string $id): void
    {
        $key = $this->systemKey($id);
        $shared = $key->projects()->pluck('project_ssh_key.developers', 'projects.uuid');

        $this->sharing = $key->uuid;
        $this->share = Project::query()->orderBy('name')->pluck('uuid')
            ->mapWithKeys(fn (string $uuid) => [$uuid => match (true) {
                ! $shared->has($uuid) => 'off',
                (bool) $shared[$uuid] => 'developers',
                default => 'admins',
            }])
            ->all();

        Flux::modal('ssh-key-sharing')->show();
    }

    public function saveSharing(): void
    {
        $key = $this->systemKey((string) $this->sharing);

        $ids = Project::query()->whereIn('uuid', array_keys($this->share))->pluck('id', 'uuid');
        $key->projects()->sync(collect($this->share)
            ->filter(fn (mixed $who, string $uuid) => in_array($who, ['admins', 'developers'], true) && $ids->has($uuid))
            ->mapWithKeys(fn (string $who, string $uuid) => [$ids[$uuid] => ['developers' => $who === 'developers']])
            ->all());

        unset($this->keys);
        Flux::modal('ssh-key-sharing')->close();
        Flux::toast(variant: 'success', text: __('Sharing of :name saved.', ['name' => $key->name]));
    }

    private function systemKey(string $id): SshKey
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        return SshKey::query()->system()->where('uuid', $id)->firstOrFail();
    }

    private function setAutomatic(bool $on): void
    {
        $updates = app(Updates::class);

        $this->guard($updates, function () use ($updates, $on) {
            $updates->setAutomatic($on);
            Audit::action('updates.automatic-changed', null, ['automatic' => $on]);
            Flux::toast(text: $on ? __('Studio updates itself every night.') : __('Automatic updates are off.'));
        });
    }

    /**
     * Where the dashboard is, or is about to be, after the task: the address to open once this one
     * stops answering. Null for a certificate, which moves nothing.
     *
     * @param  array<string, mixed>  $task
     */
    private function destination(array $task): ?string
    {
        $target = (string) ($task['target'] ?? '');

        $host = match ($task['action'] ?? null) {
            // before the switch the dashboard still has to follow the domain; after it, it has
            StudioDomain::CHANGE => $target === strtolower((string) config('studio.domain')) ? StudioDomain::dashboardHost() : StudioDomain::dashboardHostOn($target),
            StudioDomain::DASHBOARD => $target === 'default' ? StudioDomain::defaultDashboardHost() : $target,
            default => null,
        };

        return $host === null || $host === '' ? null : 'https://'.$host.route('admin.system', absolute: false).'#domain';
    }

    /**
     * A task that failed is said for a week: everything was put back, so it is news, not a state.
     *
     * @param  array<string, mixed>  $task
     */
    private function failedLately(array $task): bool
    {
        if (($task['status'] ?? null) !== 'failed') {
            return false;
        }

        $finished = strtotime((string) ($task['finished_at'] ?? ''));

        return $finished === false || $finished > now()->subWeek()->getTimestamp();
    }

    private function guard(Updates $updates, callable $action): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        if (! $updates->managed()) {
            $this->error = __('Updates run on the server. This Studio is a local installation.');

            return;
        }

        try {
            $action();
            $this->error = null;
        } catch (ServerException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render(): View
    {
        $updates = app(Updates::class);
        $state = $updates->state();
        $visibility = app(DashboardVisibility::class);
        $studioDomain = app(StudioDomain::class);
        $domainTask = $studioDomain->state();

        return view('livewire.admin.system', [
            'managed' => $updates->managed(),
            'version' => $updates->version(),
            'state' => $state,
            'running' => ($state['status'] ?? null) === 'running',
            'server' => $updates->systemState(),
            'serverRunning' => $updates->systemRunning(),
            'available' => $updates->available(),
            'waiting' => $updates->waiting(),
            'releaseUrl' => fn (string $tag) => $updates->releaseUrl($tag),
            'projectCount' => Project::query()->count(),
            'php' => app(PhpVersions::class),
            'domain' => (string) config('studio.domain'),
            'dashboardHost' => StudioDomain::dashboardHost(),
            'dashboardDefault' => StudioDomain::dashboardHost() === StudioDomain::defaultDashboardHost(),
            'domainTask' => $domainTask,
            'domainRunning' => ($domainTask['status'] ?? null) === 'running',
            'domainFailed' => $this->failedLately($domainTask),
            'domainDestination' => $this->destination($domainTask),
            'hidden' => $visibility->hidden(),
            'doorUrl' => $visibility->hidden() ? $visibility->doorUrl() : null,
            'twoFactorOptions' => SecurityPolicy::options(),
            'securityEvents' => SecurityLog::recent(30),
            'shown' => $this->shownKey ? $this->keys()->firstWhere('uuid', $this->shownKey) : null,
            'sharingKey' => $this->sharing ? $this->keys()->firstWhere('uuid', $this->sharing) : null,
            'projects' => $this->sharing ? Project::query()->orderBy('name')->get(['id', 'uuid', 'name']) : collect(),
        ]);
    }
}
