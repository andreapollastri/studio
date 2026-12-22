<?php

namespace App\Infrastructure\Cipi;

use App\Infrastructure\Action;
use App\Infrastructure\ApiClient;
use App\Infrastructure\Column;
use App\Infrastructure\Connectors\Cipi;
use App\Infrastructure\Field;
use App\Infrastructure\Outcome;
use App\Infrastructure\Section;
use Illuminate\Support\Carbon;

/**
 * The lists recent Cipi servers add to the connector: what each app uses, previews, caches,
 * WordPress updates, optional packages, Docker services, backup destinations, Valkey, the
 * firewall and its bans, Shield, the security scanner, the audit log, alerts and the update
 * policy. The day-to-day part of a much larger API: what is set up once stays on the server
 * or in its own panel.
 *
 * Every list goes through newer(), so an older server names the Cipi it needs instead of failing.
 *
 * @mixin Cipi
 */
trait ServerSections
{
    // ------------------------------------------------------------------ the server

    private function metrics(): Section
    {
        $figure = fn (string $name, string $unit) => fn (array $row) => is_numeric($row[$name] ?? null) ? round((float) $row[$name], 1).$unit : '';

        return Section::make('metrics', __('Metrics'))
            ->icon('chart-bar')
            ->id('app')
            ->description(__('The last minute the server recorded, and how long each app has answered its health check.'))
            ->list(function (ApiClient $api) {
                $data = (array) ($this->newer(fn () => $api->get('/metrics'), 'metrics-view', 'Cipi 5.11')['data'] ?? []);
                $host = (array) data_get($data, 'host.values', []);
                $rows = $host === [] ? [] : [['app' => __('the whole server'), 'cpu' => $host['cpu'] ?? null, 'mem_mb' => $host['mem_used_mb'] ?? null, 'server' => true]];

                foreach ((array) ($data['apps'] ?? []) as $app) {
                    if (is_array($app) && isset($app['app'])) {
                        $rows[] = [...(array) ($app['values'] ?? []), 'app' => $app['app'], 'day' => data_get($app, 'uptime.24h'), 'month' => data_get($app, 'uptime.30d')];
                    }
                }

                return $rows;
            })
            ->columns([
                Column::make('app', __('App'))->mono(),
                Column::make('cpu', __('CPU'))->using($figure('cpu', '%')),
                Column::make('mem_mb', __('Memory'))->using($figure('mem_mb', ' MB')),
                Column::make('req', __('Requests a minute'))->using($figure('req', '')),
                Column::make('http_5xx', __('5xx a minute'))->using($figure('http_5xx', '')),
                Column::make('http_ms', __('Answers in'))->using($figure('http_ms', ' ms')),
                Column::make('day', __('Up, 24 hours'))->using($figure('day', '%')),
                Column::make('month', __('Up, 30 days'))->using($figure('month', '%')),
            ])
            ->toolbar([
                Action::make('events', __('What happened'))->icon('clock')
                    ->run(fn (ApiClient $api) => Outcome::show(__('The last events on the server'), collect((array) data_get($this->newer(fn () => $api->get('/metrics/events', ['limit' => 50]), 'metrics-view', 'Cipi 5.11'), 'data.events', []))
                        ->filter(fn ($event) => is_array($event))
                        ->map(fn (array $event) => trim(self::moment($event['ts'] ?? null).' · '.($event['status'] ?? '').' · '.($event['subject'] ?? '').' · '.($event['summary'] ?? '')))
                        ->implode("\n") ?: __('Nothing here yet.'))),
            ]);
    }

    private function packages(): Section
    {
        return Section::make('packages', __('Packages'))
            ->icon('cube-transparent')
            ->description(__('Optional tools of the server that apps use: image optimizers, FFmpeg, Browsershot\'s libraries, LibreOffice…'))
            ->list(fn (ApiClient $api) => array_values(array_filter((array) ($this->newer(fn () => $api->get('/packages'), 'packages-view', 'Cipi 5.2.2')['data'] ?? []), 'is_array')))
            ->columns([
                Column::make('id', __('Package'))->mono(),
                Column::make('description', __('What for')),
                Column::make('installed', __('Installed'))->bool(),
                Column::make('installed_version', __('Version'))->mono(),
                Column::make('outdated', __('Outdated'))->using(fn (array $row) => ! empty($row['outdated']) ? __('yes') : ''),
            ])
            ->actions([
                Action::make('install', __('Install'))->icon('arrow-down-tray')->when(fn ($row) => empty($row['installed']) || ! empty($row['partial']) || ! empty($row['outdated']))->confirm(__('Install it on the server?'))
                    ->run(fn (ApiClient $api, array $row) => $this->newer(fn () => $this->job($api, 'POST', '/packages/'.rawurlencode((string) $row['id'])), 'packages-manage', 'Cipi 5.14')),
                Action::make('delete', __('Remove'))->icon('trash')->when(fn ($row) => ! empty($row['installed']) || ! empty($row['partial']))->danger(__('Remove it from the server? Apps that use it stop working.'))
                    ->run(fn (ApiClient $api, array $row) => $this->newer(fn () => $this->job($api, 'DELETE', '/packages/'.rawurlencode((string) $row['id'])), 'packages-manage', 'Cipi 5.14')),
            ]);
    }

    private function docker(): Section
    {
        $service = fn (array $row) => '/docker/services/'.rawurlencode((string) $row['name']);

        return Section::make('docker', __('Docker'))
            ->icon('square-3-stack-3d')
            ->id('name')
            ->description(__('Services in containers beside the apps, answering on the server itself alone.'))
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/docker'), 'docker-view', 'Cipi 6.0'), 'data.services', []), 'is_array')))
            ->columns([
                Column::make('name', __('Service'))->mono(),
                Column::make('status', __('Status'))->badge(['running' => 'green', 'stopped' => 'zinc', 'exited' => 'red', '*' => 'yellow']),
                Column::make('image', __('Image'))->using(fn (array $row) => ($row['image'] ?? null) ?: ($row['preset'] ?? $row['kind'] ?? ''))->mono(),
                Column::make('ports', __('Answers on'))->using(fn (array $row) => array_map(fn ($port) => is_array($port) ? ($port['address'] ?? $port['host'] ?? '') : $port, (array) ($row['ports'] ?? [])))->mono(),
                Column::make('app', __('App'))->mono(),
                Column::make('memory', __('Memory limit'))->mono(),
            ])
            ->create(__('Add a service'), [
                Field::text('name', __('Name'))->required()->placeholder('mailpit')->rules(['regex:/^[a-z][a-z0-9-]{1,30}[a-z0-9]$/']),
                Field::select('preset', __('Service'), ['mailpit' => __('Mailpit: catches the mail apps send'), 'gotenberg' => __('Gotenberg: PDFs from HTML and Office files'), 'rabbitmq' => 'RabbitMQ', 'mongodb' => 'MongoDB'])->required()->default('mailpit')
                    ->help(__('Another image or a Compose project: from Cipi\'s own panel.')),
                Field::text('app', __('For the app'))->placeholder('shop')->help(__('Its .env gets the address and the password.')),
                Field::text('memory', __('Memory limit'))->placeholder('512m')->rules(['regex:/^[1-9]\d{0,4}[mg]$/']),
            ], fn (ApiClient $api, array $row, array $data) => $this->newer(fn () => $this->job($api, 'POST', '/docker/services', array_filter($data)), 'docker-manage', 'Cipi 6.0'))
            ->toolbar([
                Action::make('install', __('Install Docker'))->icon('arrow-down-tray')->confirm(__('Install Docker on the server, from Ubuntu\'s own packages?'))
                    ->run(fn (ApiClient $api) => $this->newer(fn () => $this->job($api, 'POST', '/docker/install'), 'docker-manage', 'Cipi 6.0')),
            ])
            ->actions([
                Action::make('logs', __('Logs'))->icon('document-text')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show(__('Logs of :app', ['app' => $row['name']]), data_get($api->get($service($row).'/logs', ['lines' => 300]), 'data.output') ?: __('No log lines.'))),
                Action::make('start', __('Start'))->icon('play')->when(fn ($row) => ($row['status'] ?? '') !== 'running')->run(fn (ApiClient $api, array $row) => $this->job($api, 'POST', $service($row).'/start')),
                Action::make('restart', __('Restart'))->icon('arrow-path')->confirm(__('Restart the service?'))->run(fn (ApiClient $api, array $row) => $this->job($api, 'POST', $service($row).'/restart')),
                Action::make('pull', __('Update the image'))->icon('cloud-arrow-down')->confirm(__('Pull its image again and restart on it?'))->run(fn (ApiClient $api, array $row) => $this->job($api, 'POST', $service($row).'/pull')),
                Action::make('stop', __('Stop'))->icon('stop')->when(fn ($row) => ($row['status'] ?? '') === 'running')->danger(__('Stop the service? What uses it fails until it is started again.'))->run(fn (ApiClient $api, array $row) => $this->job($api, 'POST', $service($row).'/stop')),
                Action::make('delete', __('Remove'))->icon('trash')->danger(__('Remove the service? Its data stays on the server.'))->run(fn (ApiClient $api, array $row) => $this->job($api, 'DELETE', $service($row))),
            ]);
    }

    private function updates(): Section
    {
        return Section::info('updates', __('Cipi updates'), function (ApiClient $api) {
            $policy = (array) ($this->newer(fn () => $api->get('/self-update/policy'), 'updates-view', 'Cipi 5.18')['data'] ?? []);
            $pending = (array) ($policy['pending'] ?? []);
            $held = (array) ($policy['held'] ?? []);

            return [
                __('The nightly update') => [
                    __('Installs') => ! empty($policy['verify']) ? __('only releases signed by a key this server trusts') : __('what is released'),
                    __('Waits') => ($hours = (int) ($policy['delay_hours'] ?? 0)) > 0 ? trans_choice(':count hour after a release|:count hours after a release', $hours) : __('not at all'),
                    __('Commit installed') => is_string($policy['installed_sha'] ?? null) ? substr($policy['installed_sha'], 0, 12) : null,
                ],
                __('Next') => array_filter([
                    __('Waiting to be installed') => $pending === [] ? __('nothing') : trim(($pending['version'] ?? '').' '.substr((string) ($pending['sha'] ?? ''), 0, 12)),
                    __('Seen first') => self::moment($pending['first_seen'] ?? null),
                    __('Last one held back') => $held['reason'] ?? null,
                    __('Held on') => self::moment($held['at'] ?? null),
                ]),
            ];
        })
            ->icon('arrow-path-rounded-square')
            ->description(__('Cipi updates itself at night. An update by hand is `cipi self-update` on the server.'))
            ->toolbar([
                Action::make('policy', __('Change how it updates'))->icon('pencil')->fields([
                    Field::select('verify', __('Releases'), ['' => __('Leave it as it is'), 'on' => __('Only the signed ones'), 'off' => __('Any')])->default('')
                        ->help(__('Signed only, the first time: say below which key you checked.')),
                    Field::text('fingerprint', __('Fingerprint of the signing key'))->placeholder('SHA256:…')->rules(['regex:#^SHA256:[A-Za-z0-9+/]{43}$#'])
                        ->help(__('Only to trust the key the first time: compare it with the one published at https://cipi.sh/docs/self-update#signers.')),
                    Field::number('delay_hours', __('Hours to wait after a release'))->placeholder('12')->rules(['min:0', 'max:168'])->help(__('Empty: leave it as it is.')),
                ])->run(function (ApiClient $api, array $row, array $data) {
                    $change = array_filter([
                        'verify' => filled($data['verify']) ? $data['verify'] === 'on' : null,
                        'delay_hours' => $data['delay_hours'],
                        'fingerprint' => $data['verify'] === 'on' && filled($data['fingerprint']) ? $data['fingerprint'] : null,
                    ], fn ($value) => $value !== null);

                    if ($change === []) {
                        return __('Nothing to change.');
                    }

                    $this->newer(fn () => $api->put('/self-update/policy', $change), 'updates-manage', 'Cipi 5.18');

                    return __('Saved.');
                }),
            ]);
    }

    // ------------------------------------------------------------------ apps

    /** The previews of one app: apps of their own on a branch, removed with it. */
    private function previews(): Section
    {
        return Section::make('previews', __('Previews'))
            ->icon('eye')
            ->childOf('apps', 'app')
            ->id('name')
            ->description(__('A copy of the app on another branch, at an address of its own, removed when the branch is.'))
            ->list(fn (ApiClient $api, array $scope) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/apps/'.$scope['app'].'/previews'), 'apps-view', 'Cipi 5.24'), 'data.previews', []), 'is_array')))
            ->columns([
                Column::make('branch', __('Branch'))->mono(),
                Column::make('url', __('Address'))->link(fn (array $row) => $row['url'] ?? null),
                Column::make('keep', __('Kept'))->bool(),
                Column::make('database', __('Database'))->mono(),
                Column::make('created_at', __('Created'))->date(),
            ])
            ->create(__('New preview'), [
                Field::text('branch', __('Branch'))->required()->placeholder('feature/new-cart')->rules(['max:191']),
                Field::select('db', __('Its database'), ['empty' => __('New and empty'), 'copy' => __('A copy of the app\'s'), 'none' => __('None (not for Laravel)')])->default('empty'),
                Field::checkbox('keep', __('Keep it when the branch is deleted')),
            ], fn (ApiClient $api, array $row, array $data, array $scope) => $this->newer(fn () => $this->job($api, 'POST', '/apps/'.$scope['app'].'/previews', array_filter($data)), 'apps-create', 'Cipi 5.24'))
            ->actions([
                Action::make('keep', __('Keep it'))->icon('bookmark')->when(fn ($row) => empty($row['keep']))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Kept, even when its branch is deleted.'), fn () => $api->put('/previews/'.rawurlencode((string) $row['name']).'/keep', ['keep' => true]))),
                Action::make('let-go', __('Remove it with its branch'))->icon('bookmark-slash')->when(fn ($row) => ! empty($row['keep']))
                    ->run(fn (ApiClient $api, array $row) => tap(__('It goes when its branch is deleted.'), fn () => $api->put('/previews/'.rawurlencode((string) $row['name']).'/keep', ['keep' => false]))),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete the preview, its files and its database?'))
                    ->run(fn (ApiClient $api, array $row) => $this->job($api, 'DELETE', '/previews/'.rawurlencode((string) $row['name']))),
            ]);
    }

    private function pageCache(): Section
    {
        return Section::make('page-cache', __('Page cache'))
            ->icon('bolt')
            ->id('app')
            ->description(__('nginx answers with the page PHP made, without running PHP again, until it is too old or the app is deployed.'))
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/cache'), 'nginx-view', 'Cipi 5.17'), 'data.apps', []), 'is_array')))
            ->columns([
                Column::make('app', __('App'))->mono(),
                Column::make('enabled', __('On'))->bool(),
                Column::make('ttl', __('Keeps a page'))->mono(),
                Column::make('files', __('Pages')),
                Column::make('bytes', __('Size'))->using(fn (array $row) => self::bytes($row['bytes'] ?? null)),
                Column::make('storage', __('Kept on'))->using(fn (array $row) => ['disk' => __('disk'), 'memory' => __('memory')][$row['storage'] ?? ''] ?? ''),
            ])
            ->actions([
                Action::make('enable', __('Turn on'))->icon('play')->when(fn ($row) => empty($row['enabled']) && ($row['supported'] ?? true))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Page cache on.'), fn () => $api->put('/apps/'.$row['app'].'/cache', ['enabled' => true]))),
                Action::make('clear', __('Clear'))->icon('sparkles')->when(fn ($row) => ! empty($row['enabled']))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Emptied: the next visits make the pages again.'), fn () => $api->post('/apps/'.$row['app'].'/cache/clear'))),
                Action::make('disable', __('Turn off'))->icon('pause')->when(fn ($row) => ! empty($row['enabled']))->confirm(__('Turn the page cache off and delete its pages? PHP then runs at every request.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Page cache off.'), fn () => $api->put('/apps/'.$row['app'].'/cache', ['enabled' => false]))),
            ]);
    }

    private function wordpress(): Section
    {
        $path = fn (array $row) => '/apps/'.$row['app'].'/wordpress';

        return Section::make('wordpress', 'WordPress')
            ->icon('newspaper')
            ->id('app')
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/wordpress'), 'wordpress-view', 'Cipi 6.0'), 'data.apps', []), 'is_array')))
            ->columns([
                Column::make('app', __('App'))->mono(),
                Column::make('domain', __('Domain')),
                Column::make('version', __('Version'))->mono(),
                Column::make('updates', __('Updates waiting'))->using(fn (array $row) => is_numeric($row['updates'] ?? null) ? (int) $row['updates'] : ''),
                Column::make('managed', __('Its code comes from'))->using(fn (array $row) => ['git' => 'Git', 'files' => __('files on the server')][$row['managed'] ?? ''] ?? ''),
                Column::make('snapshots', __('Snapshots'))->using(fn (array $row) => is_countable($row['snapshots'] ?? null) ? count($row['snapshots']) : ($row['snapshots'] ?? '')),
            ])
            ->actions([
                Action::make('details', __('Plugins and themes'))->icon('puzzle-piece')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show(__('WordPress of :app', ['app' => $row['app']]), $api->get($path($row))['data'] ?? [])),
                Action::make('update', __('Update'))->icon('arrow-up-circle')->when(fn ($row) => (bool) ($row['can_update'] ?? true))->fields([
                    Field::select('what', __('Update'), ['all' => __('Everything'), 'core' => 'WordPress', 'plugins' => __('Plugins'), 'themes' => __('Themes')])->required()->default('all')
                        ->help(__('Cipi takes a snapshot first, checks the site still answers, and goes back by itself when it does not.')),
                ])->run(fn (ApiClient $api, array $row, array $data) => $this->job($api, 'POST', $path($row).'/update', ['what' => $data['what']])),
                Action::make('login', __('Sign in to wp-admin'))->icon('arrow-right-end-on-rectangle')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show(__('wp-admin of :app', ['app' => $row['app']]), data_get($api->post($path($row).'/login'), 'data.url') ?? __('No link came back.'), __('This link signs you in once, within a minute.'))),
                Action::make('rollback', __('Undo the last update'))->icon('arrow-uturn-left')->danger(__('Put the last snapshot back? The database and the files return to how they were: what was written since is lost.'))
                    ->run(fn (ApiClient $api, array $row) => $this->job($api, 'POST', $path($row).'/rollback')),
            ]);
    }

    // ------------------------------------------------------------------ data

    private function destinations(): Section
    {
        return Section::make('destinations', __('Backup destinations'))
            ->icon('cloud-arrow-up')
            ->id('name')
            ->description(__('Where the backup profiles send their archives. Keys stay on the server.'))
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/backups'), 'backups-view', 'Cipi 5.9'), 'data.destinations', []), 'is_array')))
            ->columns([
                Column::make('name', __('Name'))->mono(),
                Column::make('type', __('Type'))->badge(['local' => 'zinc', 's3' => 'blue', 'sftp' => 'green']),
                Column::make('where', __('Where'))->using(fn (array $row) => ($row['bucket'] ?? null) ?: trim(($row['host'] ?? '').' '.($row['path'] ?? '')))->mono(),
                Column::make('profiles', __('Used by')),
            ])
            ->toolbar([
                Action::make('s3', __('Add a bucket'))->icon('plus')->primary()->fields([
                    self::backupName(),
                    Field::text('bucket', __('Bucket'))->required()->placeholder('acme-backups'),
                    Field::text('endpoint', __('Endpoint'))->placeholder('https://fsn1.your-objectstorage.com')->help(__('Empty for Amazon S3')),
                    Field::text('region', __('Region'))->placeholder('eu-central-1'),
                    Field::text('key', __('Access key'))->required(),
                    Field::password('secret', __('Secret key'))->required(),
                ])->run(fn (ApiClient $api, array $row, array $data) => tap(__('Added: Cipi reached the bucket with these keys.'), fn () => $this->newer(fn () => $api->post('/backups/destinations', array_filter(['type' => 's3', ...$data])), 'backups-manage', 'Cipi 5.19'))),
                Action::make('sftp', __('Add a server (SFTP)'))->icon('plus')->fields([
                    self::backupName(),
                    Field::text('host', __('Host'))->required()->placeholder('u1234.your-storagebox.de'),
                    Field::number('port', __('Port'))->default(22),
                    Field::text('user', __('User'))->required(),
                    Field::text('path', __('Folder'))->placeholder('cipi')->help(__('Empty: the home of the user')),
                ])->run(fn (ApiClient $api, array $row, array $data) => Outcome::show(
                    __('Install this key on :host', ['host' => $data['host']]),
                    data_get($this->newer(fn () => $api->post('/backups/destinations', array_filter(['type' => 'sftp', ...$data])), 'backups-manage', 'Cipi 5.18'), 'data.public_key') ?? '',
                    __('Added. Put the key in the authorized_keys of the user, then test the destination.'),
                )),
            ])
            ->actions([
                Action::make('test', __('Test'))->icon('signal')
                    ->run(function (ApiClient $api, array $row) {
                        $test = (array) ($api->post('/backups/destinations/test', ['name' => $row['name']])['data'] ?? []);

                        return Outcome::show(__('Test of :name', ['name' => $row['name']]), $test['output'] ?? '', ! empty($test['ok']) ? __('It answers.') : __('It cannot be reached.'));
                    }),
                Action::make('key', __('Its SSH key'))->icon('key')->when(fn ($row) => ($row['type'] ?? '') === 'sftp')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show(__('The key Cipi signs in to :name with', ['name' => $row['name']]), data_get($api->get('/backups/destinations/'.rawurlencode((string) $row['name']).'/key'), 'data.public_key') ?? '')),
                Action::make('delete', __('Remove'))->icon('trash')->when(fn ($row) => ($row['type'] ?? '') !== 'local')->danger(__('Forget this destination? Its archives stay there; no backup goes to it any more.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Destination removed.'), fn () => $api->delete('/backups/destinations/'.rawurlencode((string) $row['name'])))),
            ]);
    }

    private static function backupName(): Field
    {
        return Field::text('name', __('Name'))->required()->placeholder('offsite')->rules(['regex:/^[a-z][a-z0-9-]{1,31}$/']);
    }

    /**
     * The form of a new backup profile: what, where to, how often and for how long.
     *
     * @return list<Field>
     */
    private function profileFields(): array
    {
        return [
            self::backupName(),
            Field::select('scope', __('What it takes'), ['all' => __('Files and databases'), 'db' => __('Databases'), 'files' => __('Files')])->required()->default('all'),
            Field::multiselect('destinations', __('Where to'), fn (ApiClient $api) => collect((array) data_get($api->get('/backups'), 'data.destinations', []))
                ->filter(fn ($row) => is_array($row) && isset($row['name']))->mapWithKeys(fn (array $row) => [$row['name'] => $row['name'].' ('.($row['type'] ?? '?').')'])->all())->required(),
            Field::text('apps', __('Apps'))->placeholder('*')->help(__('Names or patterns, separated by commas; empty: all of them')),
            Field::text('every', __('How often'))->placeholder('1d')->rules(['regex:/^\d+[mhd]$/'])->help(__('30m, 6h, 1d; empty: every night at 2')),
            Field::number('keep_days', __('Days to keep them'))->placeholder('28')->rules(['min:1']),
            Field::checkbox('encrypt', __('Encrypted on the server before they leave'))->help(__('The key is on the server: `cipi backup key` to keep a copy elsewhere.')),
        ];
    }

    private function valkey(): Section
    {
        return Section::make('valkey', 'Valkey')
            ->icon('server-stack')
            ->id('app')
            ->description(__('Cache, sessions and queues in memory. Apps on the shared instance can read each other\'s; one of its own keeps them apart.'))
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/valkey'), 'services-view', 'Cipi 5.17'), 'data.apps', []), 'is_array')))
            ->columns([
                Column::make('app', __('App'))->mono(),
                Column::make('uses', __('Uses'))->using(fn (array $row) => ['own' => __('its own'), 'shared' => __('the shared one'), 'external' => __('one elsewhere'), 'none' => __('none')][$row['uses'] ?? ''] ?? '')
                    ->badge([__('its own') => 'green', __('the shared one') => 'amber', '*' => 'zinc']),
                Column::make('instance', __('Its instance'))->badge(['running' => 'green', 'stopped' => 'red', '*' => 'zinc']),
                Column::make('memory', __('Memory')),
                Column::make('keys', __('Keys')),
            ])
            ->actions([
                Action::make('isolate', __('Give it one of its own'))->icon('arrows-pointing-out')->when(fn ($row) => ($row['uses'] ?? '') === 'shared')->confirm(__('Start a Valkey for this app alone, copy its keys there and point its .env at it?'))
                    ->run(fn (ApiClient $api, array $row) => $this->job($api, 'POST', '/valkey/isolate', ['app' => $row['app']])),
                Action::make('restart', __('Restart'))->icon('arrow-path')->when(fn ($row) => ($row['uses'] ?? '') === 'own')->confirm(__('Restart the Valkey of this app?'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Restarted.'), fn () => $api->post('/valkey/'.rawurlencode((string) $row['app']).'/restart'))),
                Action::make('share', __('Back to the shared one'))->icon('arrows-pointing-in')->when(fn ($row) => ($row['uses'] ?? '') === 'own')->danger(__('Put this app back on the shared Valkey? The other apps on it can then read its cache and sessions.'))
                    ->run(fn (ApiClient $api, array $row) => $this->job($api, 'POST', '/valkey/share', ['app' => $row['app']])),
            ]);
    }

    // ------------------------------------------------------------------ security

    /** @return array<mixed> */
    private function firewallStatus(ApiClient $api): array
    {
        return (array) ($this->newer(fn () => $api->get('/firewall'), 'firewall-view', 'Cipi 5.14')['data'] ?? []);
    }

    private function firewall(): Section
    {
        return Section::make('firewall', __('Firewall'))
            ->icon('shield-check')
            ->description(__('The ports open on the server and the addresses kept out. The rules SSH and the sites need cannot be removed from here.'))
            ->list(fn (ApiClient $api) => collect((array) data_get($this->firewallStatus($api), 'ufw.rules', []))
                ->filter(fn ($rule) => is_array($rule))
                ->map(fn (array $rule) => [...$rule, 'id' => implode('|', array_map(fn ($key) => (string) ($rule[$key] ?? ''), ['action', 'port', 'proto', 'from', 'direction', 'interface']))])
                ->values()->all())
            ->columns([
                Column::make('action', __('Rule'))->badge(['allow' => 'green', 'limit' => 'amber', 'deny' => 'red', 'reject' => 'red']),
                Column::make('port', __('Port'))->mono(),
                Column::make('proto', __('Protocol'))->mono(),
                Column::make('from', __('From'))->mono(),
                Column::make('comment', __('Comment')),
                Column::make('managed_by', __('Kept by')),
            ])
            ->create(__('Open a port'), [
                Field::text('port', __('Port'))->required()->placeholder('8080')->rules(['regex:/^\d{1,5}(:\d{1,5})?$/'])->help(__('Or a range: 8000:8100')),
                Field::select('proto', __('Protocol'), ['tcp' => 'TCP', 'udp' => 'UDP'])->default('tcp'),
                Field::text('from', __('Only from'))->placeholder('203.0.113.7')->help(__('An address or a network; empty: from everywhere')),
            ], fn (ApiClient $api, array $row, array $data) => tap(__('Port open.'), fn () => $this->newer(fn () => $api->post('/firewall/rules', array_filter($data)), 'firewall-manage', 'Cipi 5.14')))
            ->toolbar([
                Action::make('block', __('Block an address'))->icon('no-symbol')->fields([
                    Field::text('address', __('Address'))->required()->placeholder('198.51.100.20')->help(__('Or a network: 198.51.100.0/24')),
                ])->run(fn (ApiClient $api, array $row, array $data) => tap(__('Blocked: nothing on this server answers it.'), fn () => $this->newer(fn () => $api->post('/firewall/blocks', ['address' => $data['address']]), 'firewall-manage', 'Cipi 5.14'))),
            ])
            ->actions([
                Action::make('delete', __('Remove'))->icon('trash')->when(fn ($row) => ! empty($row['removable']) && in_array($row['kind'] ?? '', ['port', 'block'], true))->danger(__('Remove this rule? What it opened closes; what it blocked gets in.'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Rule removed.'), fn () => $row['kind'] === 'block'
                        ? $api->delete('/firewall/blocks', ['address' => $row['from']])
                        : $api->delete('/firewall/rules', ['port' => $row['port'], 'from' => $row['from'], 'proto' => $row['proto'], 'action' => $row['action'] === 'deny' ? 'deny' : 'allow']))),
            ]);
    }

    /** Who is kept out for a while: fail2ban's jails and CrowdSec's decisions, as one list. */
    private function bans(): Section
    {
        return Section::make('bans', __('Bans'))
            ->icon('no-symbol')
            ->description(__('Addresses banned after too many failed sign-ins or by CrowdSec. Yours among them is why the site stopped answering you.'))
            ->list(function (ApiClient $api) {
                $status = $this->firewallStatus($api);
                $rows = [];

                foreach ((array) data_get($status, 'fail2ban.jails', []) as $jail) {
                    foreach ((array) data_get($jail, 'bans', []) as $ban) {
                        $rows[] = ['ip' => data_get($ban, 'ip'), 'source' => data_get($jail, 'jail'), 'why' => __('too many failed attempts'), 'until' => data_get($ban, 'permanent') ? __('for good') : (data_get($ban, 'until') ?? '')];
                    }
                }

                foreach ((array) data_get($status, 'crowdsec.decisions', []) as $decision) {
                    $rows[] = ['ip' => data_get($decision, 'ip'), 'source' => 'crowdsec', 'why' => data_get($decision, 'reason'), 'until' => __('in :time', ['time' => data_get($decision, 'duration', '?')])];
                }

                return array_map(fn (array $row) => [...$row, 'id' => $row['source'].'|'.$row['ip']], $rows);
            })
            ->columns([
                Column::make('ip', __('Address'))->mono(),
                Column::make('source', __('Banned by'))->mono(),
                Column::make('why', __('Why')),
                Column::make('until', __('Until')),
            ])
            ->actions([
                // without the source: every ban of the address, which any Cipi with a firewall can do
                Action::make('unban', __('Let it in'))->icon('lock-open')->confirm(__('Lift every ban of this address?'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('No longer banned.'), fn () => $api->delete('/firewall/bans', ['ip' => $row['ip']]))),
            ]);
    }

    private function shield(): Section
    {
        $path = fn (array $row) => '/apps/'.$row['app'].'/shield';

        return Section::make('shield', 'Shield')
            ->icon('shield-exclamation')
            ->id('app')
            ->description(__('What nginx refuses before an app sees it: too many requests, addresses, private paths, bots, attacks (the web application firewall).'))
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/shield'), 'shield-view', 'Cipi 6.0'), 'data.apps', []), 'is_array')))
            ->columns([
                Column::make('app', __('App'))->mono(),
                Column::make('active', __('On'))->bool(),
                Column::make('waf', __('Attacks'))->using(fn (array $row) => ['block' => __('refused'), 'detect' => __('noted only'), 'off' => __('not checked')][is_array($row['waf'] ?? null) ? ($row['waf']['mode'] ?? '') : ($row['waf'] ?? '')] ?? '')
                    ->badge([__('refused') => 'green', __('noted only') => 'amber', '*' => 'zinc']),
                Column::make('last_24h.blocked', __('Refused, 24 hours')),
                Column::make('last_24h.would_block', __('Would be refused')),
            ])
            ->actions([
                Action::make('events', __('What it refused'))->icon('clock')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show(__('Shield of :app', ['app' => $row['app']]), collect((array) data_get($api->get('/apps/'.$row['app'].'/waf/events', ['limit' => 100]), 'data.events', []))
                        ->filter(fn ($event) => is_array($event))
                        ->map(fn (array $event) => implode(' · ', array_filter([$event['time'] ?? '', $event['action'] ?? '', $event['ip'] ?? '', trim(($event['method'] ?? '').' '.($event['uri'] ?? '')), data_get($event, 'rules.0.msg')])))
                        ->implode("\n") ?: __('Nothing here yet.'))),
                Action::make('details', __('Its rules'))->icon('list-bullet')
                    ->run(fn (ApiClient $api, array $row) => Outcome::show(__('Shield of :app', ['app' => $row['app']]), $api->get($path($row))['data'] ?? [])),
                Action::make('harden', __('Harden'))->icon('shield-check')->danger(__('Add Shield\'s rules for this kind of app: rate limits on the sign-in, private paths closed, scanners refused?'))
                    ->run(fn (ApiClient $api, array $row) => $this->job($api, 'POST', $path($row).'/harden')),
                Action::make('waf', __('Attacks: refuse, note or ignore'))->icon('fire')->fields([
                    Field::select('mode', __('When a request looks like an attack'), ['detect' => __('Note it, and let it through'), 'block' => __('Refuse it'), 'off' => __('Do not check')])->required()
                        ->default(fn ($row) => is_array($row['waf'] ?? null) ? ($row['waf']['mode'] ?? 'detect') : ($row['waf'] ?? 'detect'))
                        ->help(__('Start by noting: refuse once the list shows no real visitor in it.')),
                ])->danger(__('Change what happens to requests that look like attacks?'))
                    ->run(fn (ApiClient $api, array $row, array $data) => $this->job($api, 'PUT', $path($row), ['rules' => ['waf' => ['mode' => $data['mode']]]])),
                Action::make('off', __('Turn off'))->icon('pause')->when(fn ($row) => ! empty($row['active']))->danger(__('Turn Shield off for this app? Every rule it has stops.'))
                    ->run(fn (ApiClient $api, array $row) => $this->job($api, 'DELETE', $path($row))),
            ]);
    }

    private function scanner(): Section
    {
        $path = fn (array $row) => '/apps/'.$row['app'].'/secscan';

        return Section::make('scanner', __('Security scans'))
            ->icon('bug-ant')
            ->id('app')
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/secscan'), 'secscan-view', 'Cipi 6.0'), 'data.apps', []), 'is_array')))
            ->columns([
                Column::make('app', __('App'))->mono(),
                Column::make('enabled', __('On'))->bool(),
                Column::make('schedule', __('Scans'))->using(fn (array $row) => ! empty($row['enabled']) ? (['daily' => __('every day'), 'weekly' => __('every week'), 'monthly' => __('every month'), 'off' => __('by hand')][$row['schedule'] ?? ''] ?? '') : ''),
                Column::make('last.grade', __('Grade')),
                Column::make('counts', __('Open'))->using(fn (array $row) => collect((array) ($row['counts'] ?? []))->filter()->map(fn ($count, $severity) => $count.' '.__((string) $severity))->implode(', ')),
                Column::make('last.at', __('Last scan'))->date(),
            ])
            ->actions([
                Action::make('issues', __('Issues'))->icon('exclamation-triangle')->opens('scanner-issues', fn ($row) => ['app' => $row['app']]),
                Action::make('scan', __('Scan now'))->icon('play')->fields([
                    Field::select('profile', __('Scan'), ['quick' => __('Quick: Cipi\'s own checks'), 'standard' => __('Standard: with the scanning engines'), 'deep' => __('Deep: slower, looks further')])->required()->default('quick'),
                ])->run(fn (ApiClient $api, array $row, array $data) => $this->job($api, 'POST', $path($row).'/scan', ['profile' => $data['profile']])),
                Action::make('on', __('Scan it regularly'))->icon('calendar')->fields([
                    Field::select('schedule', __('How often'), ['daily' => __('Every day'), 'weekly' => __('Every week'), 'monthly' => __('Every month'), 'off' => __('By hand')])->required()->default('weekly'),
                    Field::select('profile', __('Scan'), ['quick' => __('Quick: Cipi\'s own checks'), 'standard' => __('Standard: with the scanning engines'), 'deep' => __('Deep: slower, looks further')])->required()->default('standard'),
                    Field::select('min_severity', __('Tell about'), ['low' => __('everything'), 'medium' => __('medium and worse'), 'high' => __('high and worse'), 'critical' => __('critical alone')])->default('medium'),
                ])->when(fn ($row) => empty($row['enabled']))
                    ->run(fn (ApiClient $api, array $row, array $data) => $this->job($api, 'POST', $path($row), array_filter($data))),
                Action::make('off', __('Stop scanning'))->icon('pause')->when(fn ($row) => ! empty($row['enabled']))->danger(__('Stop scanning this app? Its reports and issues stay.'))
                    ->run(fn (ApiClient $api, array $row) => $this->job($api, 'DELETE', $path($row))),
            ]);
    }

    private function scannerIssues(): Section
    {
        return Section::make('scanner-issues', __('Issues'))
            ->childOf('scanner', 'app')
            ->id('code')
            ->filters([
                Field::select('status', __('Status'), ['' => __('open and known'), 'open' => __('open'), 'ack' => __('known'), 'fixed' => __('fixed'), 'false_positive' => __('not a problem'), 'all' => __('all')]),
            ])
            ->list(fn (ApiClient $api, array $scope) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/apps/'.$scope['app'].'/secscan/issues', array_filter(['status' => $scope['status'] ?? null])), 'secscan-view', 'Cipi 6.0'), 'data.issues', []), 'is_array')))
            ->columns([
                Column::make('code', __('Issue'))->mono(),
                Column::make('severity', __('Severity'))->badge(['critical' => 'red', 'high' => 'red', 'medium' => 'amber', 'low' => 'zinc', '*' => 'zinc']),
                Column::make('title', __('What')),
                Column::make('status', __('Status'))->badge(['open' => 'amber', 'fixed' => 'green', '*' => 'zinc']),
                Column::make('last_seen', __('Last seen'))->date(),
            ])
            ->actions([
                Action::make('details', __('Details'))->icon('eye')->run(fn (ApiClient $api, array $row) => Outcome::show(trim($row['code'].' · '.($row['title'] ?? ''), ' ·'), array_filter([
                    __('Evidence') => $row['evidence'] ?? null, __('What to do') => $row['remedy'] ?? null, __('Reference') => $row['ref'] ?? null, __('First seen') => $row['first_seen'] ?? null, __('Note') => $row['note'] ?? null,
                ]))),
                Action::make('mark', __('Mark as'))->icon('check')->fields([
                    Field::select('status', __('Mark as'), ['fixed' => __('Fixed'), 'ack' => __('Known, for now'), 'false-positive' => __('Not a problem'), 'reopen' => __('Open again')])->required()->default('fixed'),
                    Field::text('note', __('Note'))->rules(['max:300']),
                ])->run(fn (ApiClient $api, array $row, array $data, array $scope) => tap(__('Marked.'), fn () => $api->put('/apps/'.$scope['app'].'/secscan/issues/'.rawurlencode((string) $row['code']), array_filter($data)))),
            ]);
    }

    /** Who changed what on the server, through the API and over SSH. */
    private function auditLog(): Section
    {
        return Section::make('audit-log', __('Audit log'))
            ->icon('clipboard-document-list')
            ->filters([
                Field::select('days', __('Period'), ['1' => __('one day'), '7' => __('7 days'), '30' => __('30 days'), '90' => __('90 days')])->help(__('7 days')),
                Field::select('source', __('Made'), ['all' => __('anywhere'), 'api' => __('through the API'), 'server' => __('on the server')])->help(__('anywhere')),
            ])
            ->list(function (ApiClient $api, array $scope) {
                $records = (array) ($this->newer(fn () => $api->get('/audit-log', ['days' => ($scope['days'] ?? null) ?: 7, 'source' => ($scope['source'] ?? null) ?: 'all', 'per_page' => 200, 'include_audit_reads' => 0]), 'audit-view', 'cipi/api 1.57')['data'] ?? []);
                $rows = [];

                foreach (array_filter($records, 'is_array') as $index => $record) {
                    $server = ($record['source'] ?? '') === 'server';
                    $rows[] = [
                        'id' => ($record['source'] ?? 'api').'-'.($record['seq'] ?? $index),
                        'ts' => $record['ts'] ?? null,
                        'who' => $server ? (($record['operator'] ?? null) ?: ($record['origin'] ?? '')) : (($record['actor'] ?? null) ?: data_get($record, 'token.name', '')),
                        'what' => $server ? (($record['command'] ?? null) ?: ($record['action'] ?? '')) : (($record['tool'] ?? null) ?: trim(($record['method'] ?? '').' '.($record['path'] ?? ''))),
                        'app' => $record['app'] ?? null,
                        'ip' => ($record['actor_ip'] ?? null) ?: ($record['ip'] ?? null),
                        'status' => $record['status'] ?? null,
                        'record' => $record,
                    ];
                }

                return $rows;
            })
            ->columns([
                Column::make('ts', __('When'))->date(),
                Column::make('who', __('Who')),
                Column::make('what', __('What'))->mono(),
                Column::make('app', __('App'))->mono(),
                Column::make('ip', __('From'))->mono(),
                Column::make('status', __('Answer'))->mono(),
            ])
            ->toolbar([
                Action::make('verify', __('Check nothing was altered'))->icon('shield-check')
                    ->run(fn (ApiClient $api) => Outcome::show(__('Audit log'), $this->newer(fn () => $api->get('/audit-log/verify'), 'audit-view', 'cipi/api 1.57')['data'] ?? [], __('Each record carries the fingerprint of the one before it.'))),
            ])
            ->actions([
                Action::make('details', __('Details'))->icon('eye')->run(fn (ApiClient $api, array $row) => Outcome::show(__('Record of :time', ['time' => $row['ts']]), $row['record'])),
            ]);
    }

    // ------------------------------------------------------------------ alerts

    private function notifications(): Section
    {
        $path = fn (array $row) => '/notifications/channels/'.rawurlencode((string) $row['id']);

        return Section::make('notifications', __('Notifications'))
            ->icon('bell')
            ->description(__('Where the server writes when something is wrong. A new channel is added on the server: `cipi notification add`.'))
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/notifications'), 'notifications-view', 'Cipi 5.12'), 'data.channels', []), 'is_array')))
            ->columns([
                Column::make('id', __('Channel'))->mono(),
                Column::make('type', __('Type'))->badge(),
                Column::make('enabled', __('On'))->bool(),
                Column::make('to', __('Writes to'))->using(fn (array $row) => ($row['to'] ?? null) ?: ($row['url'] ?? $row['chat_id'] ?? null)),
            ])
            ->toolbar([
                Action::make('triggers', __('What it writes about'))->icon('list-bullet')
                    ->run(fn (ApiClient $api) => Outcome::show(__('What the server writes about'), collect((array) data_get($this->newer(fn () => $api->get('/notifications/triggers'), 'notifications-view', 'Cipi 5.12'), 'data.triggers', []))
                        ->filter(fn ($trigger) => is_array($trigger))
                        ->map(fn (array $trigger) => (! empty($trigger['enabled']) ? '✓ ' : '– ').($trigger['label'] ?? $trigger['id'] ?? ''))->implode("\n"))),
            ])
            ->actions([
                Action::make('test', __('Send a test'))->icon('paper-airplane')
                    ->run(fn (ApiClient $api, array $row) => (string) (data_get($api->post($path($row).'/test'), 'data.message') ?: __('Sent.'))),
                Action::make('enable', __('Turn on'))->icon('play')->when(fn ($row) => empty($row['enabled']))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Channel on.'), fn () => $api->post($path($row).'/enable'))),
                Action::make('disable', __('Turn off'))->icon('pause')->when(fn ($row) => ! empty($row['enabled']))->danger(__('Stop writing to this channel?'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Channel off.'), fn () => $api->post($path($row).'/disable'))),
                Action::make('delete', __('Remove'))->icon('trash')->danger(__('Remove this channel from the server?'))
                    ->run(fn (ApiClient $api, array $row) => tap(__('Channel removed.'), fn () => $api->delete($path($row)))),
            ]);
    }

    private function monitor(): Section
    {
        return Section::make('monitor', __('Checks'))
            ->icon('heart')
            ->id('check')
            ->description(__('What the server checks every five minutes. The limits are changed on the server: `cipi monitor`.'))
            ->list(fn (ApiClient $api) => array_values(array_filter((array) data_get($this->newer(fn () => $api->get('/monitor'), 'monitor-view', 'Cipi 5.3'), 'data.checks', []), 'is_array')))
            ->columns([
                Column::make('check', __('Check'))->using(fn (array $row) => ['disk' => __('Disk space'), 'ssl' => __('Certificates'), 'services' => __('Services'), 'workers' => __('Queue workers'), 'http_5xx' => __('5xx answers'), 'fs' => __('File systems'), 'load' => __('Load')][$row['check'] ?? ''] ?? ($row['check'] ?? '')),
                Column::make('state', __('State'))->badge(['ok' => 'green', 'warn' => 'amber', '*' => 'red']),
                Column::make('last_alert', __('Last alert'))->using(fn (array $row) => is_numeric($row['last_alert'] ?? null) && $row['last_alert'] > 0 ? Carbon::createFromTimestamp((int) $row['last_alert'])->toIso8601String() : null)->date(),
                Column::make('config', __('Limits'))->using(fn (array $row) => self::limits($row['config'] ?? null)),
            ]);
    }

    // ------------------------------------------------------------------ helpers

    /** A Unix time of the server, as a person reads it. */
    private static function moment(mixed $timestamp): ?string
    {
        return is_numeric($timestamp) && $timestamp > 0 ? Carbon::createFromTimestamp((int) $timestamp)->isoFormat('lll') : null;
    }

    /** The settings of a check on one line: "enabled: yes, warn: 80". */
    private static function limits(mixed $config): string
    {
        $parts = [];

        foreach (is_array($config) ? $config : [] as $key => $value) {
            if (is_scalar($value)) {
                $parts[] = $key.': '.(is_bool($value) ? ($value ? __('yes') : __('no')) : (string) $value);
            }
        }

        return implode(', ', $parts);
    }

    private static function bytes(mixed $bytes): string
    {
        return CipiApp::size($bytes) ?? '';
    }
}
