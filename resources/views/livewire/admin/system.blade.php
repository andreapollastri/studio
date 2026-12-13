{{-- Followed by systemWatch (resources/js/system-watch.js), not wire:poll: it keeps going through the
     maintenance of an update's switch and reloads onto the new release when the update is done. --}}
<div class="flex h-full w-full flex-1 flex-col gap-8" x-data="systemWatch({ url: @js(route('admin.system.status')), running: @js($running || $serverRunning), finishedAt: @js($state['finished_at'] ?? null), serverFinishedAt: @js($server['finished_at'] ?? null) })">
    <div>
        <flux:heading size="xl">{{ __('System') }}</flux:heading>
        <flux:text class="mt-1">{{ __('This installation of Studio: the release it runs, its updates, the server\'s own, its SSH keys and the git hosts its projects live on.') }}</flux:text>
    </div>

    @if ($error)
        <flux:callout variant="danger" icon="exclamation-triangle">
            <flux:callout.text>{{ $error }}</flux:callout.text>
        </flux:callout>
    @endif

    {{-- Updates --}}
    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg">{{ __('Updates') }}</flux:heading>
            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" icon="arrow-path" wire:click="check" :disabled="! $managed || $running">{{ __('Check now') }}</flux:button>
                <flux:button size="sm" icon="bolt" wire:click="forceUpdate" :disabled="! $managed || $running"
                    wire:confirm="{{ __('Force an update now? Studio builds the newest build of its channel and installs it, even when it is the one already installed, with the same database backup and rollback as every update. It never goes back to an older build.') }}">
                    {{ __('Force update') }}
                </flux:button>
                @if ($available)
                    <flux:button size="sm" variant="primary" icon="arrow-up-circle" wire:click="update" :disabled="! $managed || $running"
                        wire:confirm="{{ __('Update Studio to :version now? It builds the new release next to the running one, backs up the database, migrates, switches, and puts everything back if a step fails. Studio is in maintenance for a moment.', ['version' => $available]) }}">
                        {{ __('Update to :version', ['version' => $available]) }}
                    </flux:button>
                @endif
            </div>
        </div>

        @unless ($managed)
            <flux:callout icon="information-circle" variant="secondary">
                <flux:callout.text>{{ __('Updates run on the server, where studio-update installs every new release. This Studio is a local installation: update it with git.') }}</flux:callout.text>
            </flux:callout>
        @endunless

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('Installed') }}</flux:text>
                <div class="mt-1 font-mono text-lg">{{ $state['current'] ?? 'v'.$version }}</div>
                @if (! empty($state['previous']))
                    <flux:text class="text-xs">{{ __('before: :version', ['version' => $state['previous']]) }}</flux:text>
                @endif
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ $channel === 'beta' ? __('Newest on main') : __('Newest release') }}</flux:text>
                @php($newest = $channel === 'beta' ? ($state['main'] ?? null) : ($state['latest'] ?? null))
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    @if (! empty($newest))
                        <a href="{{ $releaseUrl($newest) }}" target="_blank" rel="noopener" class="font-mono text-lg underline decoration-zinc-400 underline-offset-4">{{ $newest }}</a>
                    @else
                        <span class="font-mono text-lg text-zinc-400">—</span>
                    @endif
                    @if ($running)
                        <flux:badge size="sm" color="blue">{{ __('updating…') }}</flux:badge>
                    @elseif ($available)
                        <flux:badge size="sm" color="yellow">{{ __('update available') }}</flux:badge>
                    @elseif (! empty($newest) && ! $waiting)
                        <flux:badge size="sm" color="green">{{ __('up to date') }}</flux:badge>
                    @endif
                </div>
                @if (! empty($state['checked_at']))
                    <flux:text class="text-xs">{{ __('checked :when', ['when' => \Illuminate\Support\Carbon::parse($state['checked_at'])->diffForHumans()]) }}</flux:text>
                @endif
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('Automatic updates') }}</flux:text>
                <div class="mt-2">
                    <flux:switch wire:model.live="automatic" :disabled="! $managed" :label="__('Every night, to the newest build')" />
                </div>
            </div>
        </div>

        @if ($waiting && ! $running)
            <flux:callout icon="clock" variant="secondary">
                <flux:callout.text>{{ $waiting }}</flux:callout.text>
            </flux:callout>
        @endif

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 max-w-2xl">
                    <flux:heading>{{ __('Channel') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        @if ($channel === 'beta')
                            {{ __('Beta tester mode: Studio follows the main branch and installs every new commit on it, before it becomes a release. For a server you test on, not for the team\'s daily work.') }}
                        @else
                            {{ __('Stable: Studio installs the release tags (vMAJOR.MINOR.PATCH) and nothing in between.') }}
                        @endif
                    </flux:text>
                </div>
                <flux:radio.group wire:model.live="channel" variant="segmented" size="sm">
                    <flux:radio value="stable" :label="__('Stable releases')" :disabled="! $managed || $running" />
                    <flux:radio value="beta" :label="__('Beta (main branch)')" :disabled="! $managed || $running" />
                </flux:radio.group>
            </div>
            <flux:text class="mt-3 text-xs">{{ __('Neither channel goes backwards: back on stable after beta, Studio keeps its main build until a release contains it.') }}</flux:text>
        </div>

        {{-- An update under way, followed live (also through the maintenance of the switch). --}}
        <div x-show="live" x-transition class="rounded-xl border border-sky-300 dark:border-sky-800" style="display: none">
            <div class="flex flex-wrap items-center gap-2 border-b border-sky-200 px-4 py-2 dark:border-sky-900">
                <flux:icon.loading class="size-4 text-sky-500" />
                <span class="text-sm font-medium" x-text="maintenance ? @js(__('Studio is switching to the new release…')) : (message || @js(__('The update is starting…')))"></span>
            </div>
            <pre x-show="log.length" class="max-h-72 overflow-auto px-4 py-3 font-mono text-xs leading-5 text-zinc-600 dark:text-zinc-300" x-text="log.join('\n')" x-effect="log; $nextTick(() => $el.scrollTop = $el.scrollHeight)"></pre>
            <flux:text class="border-t border-sky-200 px-4 py-2 text-xs dark:border-sky-900">{{ __('This page follows the update and reloads itself when it is done.') }}</flux:text>
        </div>

        @if (! empty($state['status']) && ! in_array($state['status'], ['installed'], true))
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700">
                <div class="flex flex-wrap items-center gap-2 border-b border-zinc-200 px-4 py-2 dark:border-zinc-700">
                    <flux:badge size="sm" :color="match ($state['status']) { 'ok', 'up-to-date' => 'green', 'failed' => 'red', 'running' => 'blue', default => 'zinc' }">{{ match ($state['status']) { 'ok' => __('updated'), 'up-to-date' => __('up to date'), 'failed' => __('failed'), 'running' => __('running'), default => $state['status'] } }}</flux:badge>
                    <span class="text-sm">{{ $state['message'] ?? '' }}</span>
                    @if (! empty($state['finished_at']))
                        <flux:text class="ms-auto text-xs">{{ \Illuminate\Support\Carbon::parse($state['finished_at'])->diffForHumans() }}</flux:text>
                    @endif
                </div>
                @if (! empty($state['log']))
                    <pre class="max-h-72 overflow-auto px-4 py-3 font-mono text-xs leading-5 text-zinc-600 dark:text-zinc-300">{{ implode("\n", (array) $state['log']) }}</pre>
                @endif
                @if (($state['status'] ?? '') === 'failed')
                    <flux:text class="border-t border-zinc-200 px-4 py-2 text-xs dark:border-zinc-700">{{ __('The previous release and its database are back in place. The full log is in /var/log/studio-update.log on the server.') }}</flux:text>
                @endif
            </div>
        @endif

        <flux:text class="text-xs">
            {{ __('Each update builds the new release next to the running one, installs what it needs on the server (a new PHP, Node, packages, the git hosts\' CLIs) as root, backs up the database, migrates, switches, and checks that Studio answers; if any step fails, the previous release and the database come back.') }}
        </flux:text>
    </section>

    <flux:separator />

    {{-- The server itself --}}
    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg">{{ __('Server') }}</flux:heading>
            <flux:button size="sm" icon="arrow-path" wire:click="updateServer" :disabled="! $managed || $running || $serverRunning"
                wire:confirm="{{ __('Update every package on the server to its newest version now? Ubuntu, PHP, Caddy, MariaDB, PostgreSQL, redis, Node, Composer, Claude Code and the git hosts\' CLIs; Studio\'s services restart for a moment at the end.') }}">
                {{ __('Update the server now') }}
            </flux:button>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('Last server update') }}</flux:text>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    @if ($serverRunning)
                        <flux:badge size="sm" color="blue">{{ __('updating…') }}</flux:badge>
                    @elseif (! empty($server['finished_at']))
                        <span class="text-lg">{{ \Illuminate\Support\Carbon::parse($server['finished_at'])->diffForHumans() }}</span>
                        <flux:badge size="sm" :color="match ($server['status'] ?? '') { 'ok', 'up-to-date' => 'green', 'failed' => 'red', default => 'zinc' }">{{ match ($server['status'] ?? '') { 'ok' => __('updated'), 'up-to-date' => __('up to date'), 'failed' => __('failed'), default => (string) ($server['status'] ?? '') } }}</flux:badge>
                    @else
                        <span class="text-lg text-zinc-400">{{ __('not yet') }}</span>
                    @endif
                </div>
                @if (! empty($server['message']) && ! $serverRunning)
                    <flux:text class="text-xs">{{ $server['message'] }}</flux:text>
                @endif
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('Reboot') }}</flux:text>
                <div class="mt-1">
                    @if (($server['reboot_required'] ?? false) === true)
                        <flux:badge size="sm" color="yellow">{{ __('reboot required') }}</flux:badge>
                        <flux:text class="mt-1 text-xs">{{ __('A new kernel or system library is installed: it runs from the next reboot of the server.') }}</flux:text>
                    @else
                        <span class="text-lg">{{ __('not needed') }}</span>
                    @endif
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('Nightly server updates') }}</flux:text>
                <div class="mt-2">
                    <flux:switch wire:model.live="serverAutomatic" :disabled="! $managed" :label="__('Every night, every package to its newest version')" />
                </div>
            </div>
        </div>

        {{-- PHP: the release's own on every server, its optional versions on request --}}
        @php($phpInstalled = $php->installed())
        @php($phpInstalling = $php->installing())
        @php($phpState = $php->state())
        <div id="php" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" @if ($phpInstalling) wire:poll.5s @endif>
            <flux:text class="text-xs uppercase tracking-wide">{{ __('PHP') }}</flux:text>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach (collect([...$phpInstalled, ...$php->optional()])->unique()->sort(fn ($a, $b) => version_compare($b, $a)) as $phpVersion)
                    <div class="flex items-center gap-2 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                        <span class="font-mono text-sm">PHP {{ $phpVersion }}</span>
                        @if ($phpVersion === $php->default())
                            <flux:badge size="sm" color="green">{{ __('default') }}</flux:badge>
                        @endif
                        @if (in_array($phpVersion, $phpInstalled, true))
                            <flux:badge size="sm" color="zinc">{{ __('installed') }}</flux:badge>
                        @elseif ($phpInstalling === $phpVersion)
                            <flux:badge size="sm" color="blue">{{ __('installing…') }}</flux:badge>
                        @else
                            <flux:button size="xs" icon="plus" wire:click="installPhp('{{ $phpVersion }}')" :disabled="! $managed || $running || $serverRunning || $phpInstalling !== null"
                                wire:confirm="{{ __('Install PHP :version on the server? Its packages, extensions and PHP-FPM, from packages.sury.org: a few minutes. Every update then keeps it on its newest version.', ['version' => $phpVersion]) }}">
                                {{ __('Install') }}
                            </flux:button>
                        @endif
                    </div>
                @endforeach
            </div>
            @if (($phpState['status'] ?? null) === 'failed')
                <flux:callout class="mt-3" variant="danger" icon="exclamation-triangle">
                    <flux:callout.text>{{ __('PHP :version could not be installed: :error', ['version' => $phpState['version'], 'error' => $phpState['error'] ?? '']) }}</flux:callout.text>
                </flux:callout>
            @endif
            <flux:text class="mt-2 text-xs">{{ __('Every server runs PHP :default, which runs Studio and which new projects start on. Projects that need an older PHP get it here; once installed, a version stays, and the updates keep it patched.', ['default' => $php->default()]) }}</flux:text>
        </div>

        {{-- TLS certificates: Caddy renews them; the nightly check renews the late ones and reports the rest --}}
        @php($certificates = is_array($server['certificates'] ?? null) ? $server['certificates'] : null)
        @if ($certificates && ! empty($certificates['problems']))
            <flux:callout variant="danger" icon="lock-open">
                <flux:callout.heading>{{ __('Caddy could not renew these certificates') }}</flux:callout.heading>
                <flux:callout.text>
                    <ul class="mt-1 space-y-0.5 font-mono text-xs">
                        @foreach ((array) $certificates['problems'] as $problem)
                            <li>{{ $problem['host'] ?? '' }} · {{ ($problem['state'] ?? '') === 'expired' ? __('expired') : __(':days days left', ['days' => $problem['days'] ?? 0]) }}</li>
                        @endforeach
                    </ul>
                    <span class="mt-2 block">{{ __('Check that the DNS record still points at this server and read journalctl -u caddy there. Once a certificate expires, visitors of that host see a security error.') }}</span>
                </flux:callout.text>
            </flux:callout>
        @elseif ($certificates)
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl border border-zinc-200 px-4 py-3 text-sm dark:border-zinc-700">
                <flux:icon.lock-closed class="size-4 shrink-0 text-green-600 dark:text-green-400" />
                @if ((int) ($certificates['total'] ?? 0) === 0)
                    <span>{{ __('No TLS certificates yet: Caddy issues each one on the first visit of its host.') }}</span>
                @else
                    <span>{{ __(':count TLS certificates, all valid', ['count' => (int) $certificates['total']]) }}</span>
                    @if (! empty($certificates['next']['host']))
                        <flux:text class="text-xs">· {{ __('the next to expire: :host in :days days', ['host' => $certificates['next']['host'], 'days' => $certificates['next']['days'] ?? 0]) }}</flux:text>
                    @endif
                    @if (! empty($certificates['renewed']))
                        <flux:text class="text-xs">· {{ __('renewed by the last check: :hosts', ['hosts' => implode(', ', (array) $certificates['renewed'])]) }}</flux:text>
                    @endif
                @endif
                @if (! empty($certificates['checked_at']))
                    <flux:text class="ms-auto text-xs">{{ __('certificates checked :when', ['when' => \Illuminate\Support\Carbon::parse($certificates['checked_at'])->diffForHumans()]) }}</flux:text>
                @endif
            </div>
        @endif

        @if (! empty($server['changes']) || ! empty($server['log']))
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700">
                @if (! empty($server['changes']))
                    <div class="border-b border-zinc-200 px-4 py-2 dark:border-zinc-700">
                        <flux:text class="text-xs uppercase tracking-wide">{{ __(':count changed', ['count' => count((array) $server['changes'])]) }}</flux:text>
                    </div>
                    <pre class="max-h-56 overflow-auto px-4 py-3 font-mono text-xs leading-5 text-zinc-600 dark:text-zinc-300">{{ implode("\n", (array) $server['changes']) }}</pre>
                @endif
                @if (! empty($server['log']))
                    <details class="border-t border-zinc-200 dark:border-zinc-700">
                        <summary class="cursor-pointer px-4 py-2 text-xs">{{ __('Log') }}</summary>
                        <pre class="max-h-72 overflow-auto px-4 py-3 font-mono text-xs leading-5 text-zinc-600 dark:text-zinc-300">{{ implode("\n", (array) $server['log']) }}</pre>
                    </details>
                @endif
            </div>
        @endif

        <flux:text class="text-xs">
            {{ __('Every night, an hour before Studio\'s own update, the server upgrades every package to its newest version: Ubuntu and its security fixes, every installed PHP and its extensions, Caddy, MariaDB, PostgreSQL, redis, Node, Composer, Claude Code and the git hosts\' CLIs. Then it checks every TLS certificate: Caddy renews them by itself, and one it did not renew in time gets renewed now or shows up here. It stays on what is installed: another PHP version is added above or comes with a release of Studio; a new Ubuntu release or a new major version of a database is a decision for a person.') }}
        </flux:text>
    </section>

    <flux:separator />

    {{-- The domain, the dashboard's address, the certificates, and who sees the dashboard. A move or a
         new certificate is root's studio-domain, as a unit of its own: domainWatch follows it through
         the restart of Caddy and of Studio, like systemWatch an update. --}}
    <section id="domain" class="space-y-4" x-data="domainWatch({ url: @js(route('admin.system.status')), running: @js($domainRunning), finishedAt: @js($domainTask['finished_at'] ?? null), log: @js($domainTask['log'] ?? []) })">
        <flux:heading size="lg">{{ __('Domain & visibility') }}</flux:heading>

        @if ($domainRunning)
            <div class="rounded-xl border border-sky-300 dark:border-sky-800">
                <div class="flex flex-wrap items-center gap-2 border-b border-sky-200 px-4 py-2 dark:border-sky-900">
                    <flux:icon.loading class="size-4 text-sky-500" />
                    <span class="text-sm font-medium">
                        {{ match ($domainTask['action'] ?? null) {
                            'change' => __('Studio is moving to :target…', ['target' => $domainTask['target'] ?? '']),
                            'dashboard' => __('The dashboard is moving to :target…', ['target' => ($domainTask['target'] ?? '') === 'default' ? 'studio.'.$domain : ($domainTask['target'] ?? '')]),
                            default => __('A new certificate for :target…', ['target' => $domainTask['target'] ?? '']),
                        } }}
                    </span>
                </div>
                <pre x-show="domainLog.length" class="max-h-72 overflow-auto px-4 py-3 font-mono text-xs leading-5 text-zinc-600 dark:text-zinc-300" x-text="domainLog.join('\n')" x-effect="domainLog; $nextTick(() => $el.scrollTop = $el.scrollHeight)" style="display: none"></pre>
                <div class="border-t border-sky-200 px-4 py-2 text-xs dark:border-sky-900">
                    @if ($domainDestination)
                        <flux:text class="text-xs">
                            {{ __('This address stops answering as Studio once the move is done. Open the new one and sign in again:') }}
                            <flux:link :href="$domainDestination" class="font-mono">{{ parse_url($domainDestination, PHP_URL_HOST) }}</flux:link>.
                            {{ __('If a step fails everything is put back, and this page says why.') }}
                        </flux:text>
                        <flux:text x-show="away > 3" class="mt-1 text-xs font-medium text-amber-600 dark:text-amber-400" style="display: none">{{ __('This address no longer answers as Studio: the move is done, or at its switch.') }}</flux:text>
                    @else
                        <flux:text class="text-xs">{{ __('Caddy restarts for it: open terminals and live previews reconnect, and this page may not answer for a few seconds.') }}</flux:text>
                    @endif
                </div>
            </div>
        @elseif ($domainFailed)
            <flux:callout variant="danger" icon="exclamation-triangle">
                <flux:callout.heading>
                    {{ match ($domainTask['action'] ?? null) {
                        'change' => __('The move to :target did not happen', ['target' => $domainTask['target'] ?? '']),
                        'dashboard' => __('The dashboard did not move to :target', ['target' => ($domainTask['target'] ?? '') === 'default' ? 'studio.'.$domain : ($domainTask['target'] ?? '')]),
                        default => __('No new certificate for :target', ['target' => $domainTask['target'] ?? '']),
                    } }}
                </flux:callout.heading>
                <flux:callout.text>
                    {{ $domainTask['message'] ?? '' }}
                    @if (! empty($domainTask['finished_at']))
                        <span class="text-xs">· {{ \Illuminate\Support\Carbon::parse($domainTask['finished_at'])->diffForHumans() }}</span>
                    @endif
                    @if (! empty($domainTask['log']))
                        {{-- its last lines are the ones that say what happened --}}
                        <pre x-init="$el.scrollTop = $el.scrollHeight" class="mt-2 max-h-56 overflow-auto rounded-md bg-white/60 px-3 py-2 font-mono text-xs leading-5 dark:bg-black/20">{{ implode("\n", (array) $domainTask['log']) }}</pre>
                    @endif
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('Domain') }}</flux:text>
                <div class="mt-1 break-all font-mono text-lg">{{ $domain }}</div>
                <flux:text class="text-xs">{{ __('<project>.:domain, <person>-<project>.:domain', ['domain' => $domain]) }}</flux:text>
                <flux:link :href="route('admin.domains')" wire:navigate class="mt-1 block text-xs">{{ __('Clients\' domains for the projects') }}</flux:link>
                <div class="mt-3">
                    <flux:button size="sm" icon="arrows-right-left" wire:click="askDomain" :disabled="! $managed || $domainRunning">{{ __('Move to another domain…') }}</flux:button>
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-xs uppercase tracking-wide">{{ __('Dashboard') }}</flux:text>
                <div class="mt-1 break-all font-mono text-lg">{{ $dashboardHost }}</div>
                <flux:text class="text-xs">
                    {{ $dashboardDefault
                        ? __('Studio itself, at studio.<domain>: it follows the domain.')
                        : __('Studio itself, at an address of its own instead of studio.:domain.', ['domain' => $domain]) }}
                </flux:text>
                <div class="mt-3 flex flex-wrap gap-2">
                    <flux:button size="sm" icon="link" wire:click="askDashboard" :disabled="! $managed || $domainRunning">{{ __('Change its address…') }}</flux:button>
                    @unless ($dashboardDefault)
                        <flux:button size="sm" variant="ghost" wire:click="resetDashboard" :disabled="! $managed || $domainRunning"
                            wire:confirm="{{ __('Move the dashboard back to studio.:domain? Everyone signs in again there, passkeys are added again, the push webhooks are registered again. Studio is in maintenance for a moment.', ['domain' => $domain]) }}">
                            {{ __('Back to studio.:domain', ['domain' => $domain]) }}
                        </flux:button>
                    @endunless
                </div>
                <flux:error name="dashboardReset" />
            </div>
        </div>

        {{-- Every certificate Caddy keeps, read by root's helper once the page is drawn --}}
        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700" @if ($managed) wire:init="loadCertificates" @endif>
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                <div class="min-w-0 max-w-2xl">
                    <flux:heading>{{ __('Certificates') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">{{ __('Caddy issues one per host at its first visit and renews it by itself. A new one by hand is for a certificate that is stuck: Let\'s Encrypt gives 5 a week for the same host, 50 for the whole registered domain.') }}</flux:text>
                </div>
                <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="loadCertificates" :disabled="! $managed">{{ __('Read again') }}</flux:button>
            </div>

            @error('certificates')
                <flux:text class="border-t border-zinc-200 px-4 py-2 text-sm text-red-600 dark:border-zinc-700 dark:text-red-400">{{ $message }}</flux:text>
            @enderror

            @if (! $managed)
                <flux:text class="border-t border-zinc-200 px-4 py-3 text-sm dark:border-zinc-700">{{ __('The certificates are the server\'s. This Studio is a local installation.') }}</flux:text>
            @elseif ($certificateListError)
                <flux:text class="border-t border-zinc-200 px-4 py-3 text-sm text-red-600 dark:border-zinc-700 dark:text-red-400">{{ $certificateListError }}</flux:text>
            @elseif ($certificateList === null)
                <flux:text class="flex items-center gap-2 border-t border-zinc-200 px-4 py-3 text-sm dark:border-zinc-700"><flux:icon.loading class="size-4" /> {{ __('Reading the certificates…') }}</flux:text>
            @elseif ($certificateList === [])
                <flux:text class="border-t border-zinc-200 px-4 py-3 text-sm dark:border-zinc-700">{{ __('None yet: Caddy issues each one at the first visit of its host.') }}</flux:text>
            @else
                <div class="overflow-x-auto border-t border-zinc-200 dark:border-zinc-700">
                    <table class="table-cards w-full text-sm">
                        <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                            <tr>
                                <th class="px-4 py-2 text-start">{{ __('Host') }}</th>
                                <th class="px-4 py-2 text-start">{{ __('Expires') }}</th>
                                <th class="px-4 py-2 text-start">{{ __('Issued by') }}</th>
                                <th class="px-4 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($certificateList as $certificate)
                                <tr wire:key="certificate-{{ $certificate['host'] }}">
                                    <td class="px-4 py-2" data-cell="main">
                                        <span class="break-all font-mono">{{ $certificate['host'] }}</span>
                                        @if ($certificate['host'] === $dashboardHost)
                                            <flux:badge size="sm" class="ms-1">{{ __('dashboard') }}</flux:badge>
                                        @endif
                                        @unless ($certificate['served'])
                                            <flux:badge size="sm" color="zinc" class="ms-1">{{ __('no longer served') }}</flux:badge>
                                        @endunless
                                    </td>
                                    <td class="px-4 py-2 whitespace-nowrap" data-cell="wide" data-label="{{ __('Expires') }}">
                                        <flux:badge size="sm" :color="match ($certificate['state']) { 'ok' => 'green', 'due' => 'yellow', default => 'red' }">
                                            {{ match ($certificate['state']) { 'ok' => __('valid'), 'due' => __('renewing'), 'late' => __('late'), 'expired' => __('expired'), default => $certificate['state'] } }}
                                        </flux:badge>
                                        <span class="ms-1 text-xs">{{ $certificate['days'] < 0 ? __('expired :days days ago', ['days' => -$certificate['days']]) : __(':days days left', ['days' => $certificate['days']]) }}</span>
                                    </td>
                                    <td class="px-4 py-2 text-xs" data-cell="wide" data-label="{{ __('Issued by') }}">{{ $certificate['issuer'] ?? '—' }}</td>
                                    <td class="px-4 py-2 text-end whitespace-nowrap" data-cell="actions">
                                        @if ($certificate['served'])
                                            <flux:button size="xs" variant="ghost" icon="arrow-path" wire:click="renewCertificate('{{ $certificate['host'] }}')" :disabled="$domainRunning"
                                                wire:confirm="{{ __('A new certificate for :host now? The one Caddy keeps is thrown away and Caddy restarts: open terminals and live previews reconnect. Let\'s Encrypt gives 5 a week for the same host.', ['host' => $certificate['host']]) }}">
                                                {{ __('New certificate') }}
                                            </flux:button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <flux:text class="text-xs">
            {{ __('On the server, as root, the same and the rest (the DNS check, the certificates of hosts no longer served):') }}
            <code class="font-mono">sudo studio-domain status · check · change &lt;domain&gt; · dashboard &lt;host&gt; · renew · prune</code>
        </flux:text>

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 max-w-2xl">
                    <flux:heading>{{ __('Show Studio to anyone') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        @if ($hidden)
                            {{ __('Hidden: whoever is not signed in gets the page of an address nobody configured, here and on unknown names, and nothing links to Studio. People come in through the link below, once per browser; a password reset link from an email works too.') }}
                        @else
                            {{ __('Public: https://:host shows its sign-in page to anyone, as any app does.', ['host' => $dashboardHost]) }}
                        @endif
                    </flux:text>
                </div>
                <flux:switch wire:model.live="visible" :label="$visible ? __('Public') : __('Hidden')" />
            </div>

            @if ($hidden)
                <div class="mt-4 space-y-2">
                    <flux:input :value="$doorUrl" readonly copyable :label="__('The way in')" />
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:text class="text-xs">{{ __('Give it with a new person\'s first password. Root reads it on the server with sudo studio-recover door.') }}</flux:text>
                        <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="rotateDoor"
                            wire:confirm="{{ __('Make a new link? The current one stops working, and so does every browser that came in through it but is not signed in.') }}">
                            {{ __('New link') }}
                        </flux:button>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <flux:separator />

    {{-- Who must set two-factor up, and the latest of the security log --}}
    <section id="security" class="space-y-4">
        <flux:heading size="lg">{{ __('Security') }}</flux:heading>

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 max-w-2xl">
                    <flux:heading>{{ __('Two-factor authentication') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        {{ __('Whoever it is required of sets it up at their next page, before anything else, and cannot turn it off. Administrators hold every token, key and password of this Studio: ask it of them at least. A lost device is reset from Administration → People, as a lost password.') }}
                    </flux:text>
                </div>
                <flux:radio.group wire:model.live="twoFactor" variant="segmented" size="sm">
                    @foreach ($twoFactorOptions as $value => $label)
                        <flux:radio value="{{ $value }}" :label="$label" />
                    @endforeach
                </flux:radio.group>
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700">
            <div class="flex flex-wrap items-start justify-between gap-4 p-4">
                <div class="min-w-0 max-w-2xl">
                    <flux:heading>{{ __('Sign-ins and changes') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        {{ __('Every sign-in, failed attempt, second factor, passkey, password and door, with the address it came from: the latest here, all of it in storage/logs/security.log. On a server fail2ban reads it and bans an address after ten refusals in a quarter of an hour; the firewall admits only SSH and the web.') }}
                    </flux:text>
                </div>
            </div>
            @if ($securityEvents === [])
                <flux:text class="border-t border-zinc-200 px-4 py-3 text-xs dark:border-zinc-700">{{ __('Nothing recorded yet.') }}</flux:text>
            @else
                <div class="max-h-80 overflow-auto border-t border-zinc-200 dark:border-zinc-700">
                    <table class="w-full text-xs">
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($securityEvents as $event)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-1.5 font-mono text-zinc-500">{{ $event['at'] }}</td>
                                    <td class="px-2 py-1.5">
                                        <flux:badge size="sm" :color="match ($event['level']) { 'WARNING', 'ERROR' => 'red', 'NOTICE' => 'amber', default => 'zinc' }">{{ strtolower($event['level']) }}</flux:badge>
                                    </td>
                                    <td class="break-all px-4 py-1.5 font-mono">{{ $event['message'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    <flux:separator />

    {{-- SSH keys of the installation, shared with projects --}}
    <section id="keys" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg">{{ __('Keys') }}</flux:heading>
            <flux:button size="sm" icon="plus" wire:click="newKey">{{ __('New key') }}</flux:button>
        </div>

        @if ($this->keys->isEmpty())
            <flux:text>{{ __('Generate a key here (Ed25519 or RSA) and copy its public half to the server, or import one you already use.') }}</flux:text>
        @else
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->keys as $key)
                    <div wire:key="system-key-{{ $key->uuid }}" class="flex flex-wrap items-center gap-3 px-4 py-3">
                        <flux:icon.key variant="micro" class="size-4 shrink-0 text-zinc-400" />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="truncate text-sm font-medium">{{ $key->name }}</span>
                                <flux:badge size="sm">{{ $key->label() }}</flux:badge>
                            </div>
                            <div class="truncate font-mono text-[11px] text-zinc-500" title="{{ $key->fingerprint }}">{{ $key->fingerprint }}</div>
                            <div class="mt-1 flex flex-wrap gap-1">
                                @forelse ($key->projects as $project)
                                    <flux:badge size="sm" :color="$project->pivot->developers ? 'green' : 'zinc'" :icon="$project->pivot->developers ? 'users' : 'shield-check'">{{ $project->name }}</flux:badge>
                                @empty
                                    <flux:text class="text-xs">{{ __('Not shared with any project: only administrators use it.') }}</flux:text>
                                @endforelse
                            </div>
                        </div>
                        <flux:button size="xs" variant="ghost" icon="share" wire:click="editSharing('{{ $key->uuid }}')">{{ __('Projects') }}</flux:button>
                        <flux:button size="xs" variant="ghost" icon="clipboard-document" :tooltip="__('Public key')" wire:click="showKey('{{ $key->uuid }}')" />
                        <flux:button size="xs" variant="ghost" icon="trash" wire:click="deleteKey('{{ $key->uuid }}')" wire:confirm="{{ $key->connections_count ? __('Remove the key :name? :count connection(s) use it and will need another one.', ['name' => $key->name, 'count' => $key->connections_count]) : __('Remove the key :name?', ['name' => $key->name]) }}" />
                    </div>
                @endforeach
            </div>
        @endif

        <flux:text class="text-xs">
            {{ __('Keys of this Studio, not of a person: administrators use them on any SSH connection. Shared with a project, they show up there; with its developers too, they may connect with them to that project\'s hosts, without ever seeing the private half. Personal keys stay on the SSH page.') }}
        </flux:text>
    </section>

    <flux:separator />

    {{-- Git hosts --}}
    <section class="space-y-3">
        <flux:heading size="lg">{{ __('Git hosts') }}</flux:heading>
        <div class="flex flex-wrap gap-2">
            @foreach (\App\Infrastructure\Git\Forges::all() as $forge)
                <flux:badge size="lg" :icon="$forge->icon()">{{ $forge->label() }}</flux:badge>
            @endforeach
        </div>
        <flux:text>
            {{ __('A project\'s repository may live on any of them, and a person may have accounts on all of them. The command-line tool the agents open pull requests with (gh, glab, az) is put in place on the server the first time a workspace of that host needs it. Service accounts for deploying the sites are in Administration → Connectors.') }}
        </flux:text>
    </section>

    @include('livewire.ssh.partials.key-modals')

    {{-- Studio to another domain --}}
    <flux:modal name="change-domain" class="md:w-[36rem]">
        <form wire:submit="changeDomain" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Move Studio to another domain') }}</flux:heading>
                <flux:text class="mt-1">{{ __('From :domain: every site, preview and sandbox follows (<name>.:domain becomes <name>.<new>), with their .env files, Caddy and the certificates.', ['domain' => $domain]) }}</flux:text>
            </div>

            <flux:input wire:model="newDomain" :label="__('New domain')" placeholder="dev.agency.com" autocomplete="off" autocapitalize="none" spellcheck="false" />

            <div class="space-y-2 rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800/60">
                <flux:text class="text-xs">{{ __('First, at the DNS provider of the new domain: *.<new>  A  <this server>. Studio checks it before starting and does not start without it.') }}</flux:text>
                <flux:text class="text-xs">
                    {{ $dashboardDefault || str_ends_with($dashboardHost, '.'.$domain)
                        ? __('The dashboard moves with it: everyone signs in again, passkeys belong to the old address and are added again in Settings → Security (passwords and 2FA codes keep working), the push webhooks are registered again, and single sign-on providers want the new redirect address.')
                        : __('The dashboard stays at :host: its address is not under :domain.', ['host' => $dashboardHost, 'domain' => $domain]) }}
                </flux:text>
                <flux:text class="text-xs">{{ __('Studio is in maintenance for a minute. Every file it changes is backed up on the server first; a step that fails, or a dashboard Caddy gets no certificate for, puts everything back. Links to the old names break; the clients\' domains stay as they are.') }}</flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Move Studio') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- The dashboard alone at an address of its own --}}
    <flux:modal name="move-dashboard" class="md:w-[36rem]">
        <form wire:submit="moveDashboard" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Change the dashboard\'s address') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Studio itself at another host instead of :host. Sites, previews and sandboxes stay where they are, under :domain.', ['host' => $dashboardHost, 'domain' => $domain]) }}</flux:text>
            </div>

            <flux:input wire:model="newDashboard" :label="__('New address')" placeholder="panel.agency.com" autocomplete="off" autocapitalize="none" spellcheck="false" />

            <div class="space-y-2 rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800/60">
                <flux:text class="text-xs">{{ __('First, its DNS record: <host>  A  <this server> (a name under :domain has it already, with the wildcard). Studio checks it before starting.', ['domain' => $domain]) }}</flux:text>
                <flux:text class="text-xs">{{ __('Caddy gets the certificate of the new address at once: without one the dashboard would not open, and everything is put back. Then everyone signs in again there. Passkeys belong to the old address and are added again in Settings → Security; passwords and 2FA codes keep working. The push webhooks are registered again, and single sign-on providers want the new redirect address.') }}</flux:text>
                <flux:text class="text-xs">{{ __('Keep it on the same registrable domain as :domain (panel.example.com for dev.example.com): on another one, browsers treat the previews in the right pane as frames of another site and keep their cookies from them, so a preview behind the Studio login only opens in a tab of its own.', ['domain' => $domain]) }}</flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Move the dashboard') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- The projects a key is shared with --}}
    <flux:modal name="ssh-key-sharing" class="md:w-[36rem]">
        @if ($sharingKey)
            <form wire:submit="saveSharing" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Share :name', ['name' => $sharingKey->name]) }}</flux:heading>
                    <flux:text class="mt-1">{{ __('For each project: not shared, its administrators only, or its developers too.') }}</flux:text>
                </div>

                <div class="max-h-[50vh] overflow-y-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                    @forelse ($projects as $project)
                        <div wire:key="share-{{ $project->uuid }}" class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 px-3 py-2 last:border-b-0 dark:border-zinc-700">
                            <span class="truncate text-sm">{{ $project->name }}</span>
                            <flux:radio.group wire:model="share.{{ $project->uuid }}" variant="segmented" size="sm">
                                <flux:radio value="off" :label="__('No')" />
                                <flux:radio value="admins" :label="__('Admins')" />
                                <flux:radio value="developers" :label="__('Admins and devs')" />
                            </flux:radio.group>
                        </div>
                    @empty
                        <flux:text class="px-3 py-2 text-sm">{{ __('There are no projects yet.') }}</flux:text>
                    @endforelse
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
