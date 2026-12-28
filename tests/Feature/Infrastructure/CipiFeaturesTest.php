<?php

use App\Infrastructure\Cipi\CipiApp;
use App\Infrastructure\Cipi\Feature;
use App\Infrastructure\Cipi\Series;
use App\Infrastructure\ConnectorException;
use App\Infrastructure\Summary;
use App\Livewire\Infrastructure\Console;
use App\Livewire\Projects\Cipi\CacheCard;
use App\Livewire\Projects\Cipi\CertificateCard;
use App\Livewire\Projects\Cipi\ComponentsCard;
use App\Livewire\Projects\Cipi\DeployConfigCard;
use App\Livewire\Projects\Cipi\HealthCard;
use App\Livewire\Projects\Cipi\MetricsCard;
use App\Livewire\Projects\Cipi\NginxCard;
use App\Livewire\Projects\Cipi\OptimizerCard;
use App\Livewire\Projects\Cipi\PhpCard;
use App\Livewire\Projects\Cipi\PreviewsCard;
use App\Livewire\Projects\Cipi\RecoveryCard;
use App\Livewire\Projects\Cipi\RepositoryCard;
use App\Livewire\Projects\Cipi\ScannerCard;
use App\Livewire\Projects\Cipi\ShieldCard;
use App\Livewire\Projects\CipiAppHub;
use App\Models\AuditLog;
use App\Models\ConnectorAccount;
use App\Models\ConnectorSetting;
use App\Models\Project;
use App\Models\ProjectResource;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

/**
 * A Cipi 6 server with the app "shop", answering as cipi/api 1.63 does; a test may change any
 * answer ("GET /apps/shop/cache" => [status, body]). What it does not know is a 404.
 *
 * @param  array<string, array{0: int, 1: array<mixed>}>  $answers
 */
function cipiSix(array $answers = []): ConnectorAccount
{
    ConnectorSetting::query()->updateOrCreate(['connector' => 'cipi'], ['enabled' => true]);

    $app = ['app' => 'shop', 'domain' => 'shop.example.com', 'kind' => 'laravel', 'type' => 'laravel', 'php' => '8.5', 'branch' => 'main', 'env' => 'production', 'suspended' => false, 'octane' => null];
    $ok = fn (array $data, array $beside = []) => [200, ['data' => $data, ...$beside]];
    $job = fn (string $id) => [202, ['job_id' => $id, 'status' => 'pending']];

    $answers += [
        'GET /apps' => $ok([$app, ['app' => 'crm', 'domain' => 'crm.example.com', 'kind' => 'node', 'php' => null]]),
        'GET /apps/shop' => $ok($app),
        'GET /apps/shop/status' => $ok(['app' => 'shop', 'kind' => 'laravel', 'env' => 'production', 'checked_at' => '2026-12-20T10:00:00Z',
            'scheduler' => ['enabled' => true, 'state' => 'late', 'last_run' => '2026-12-20T09:40:00Z', 'last_exit' => 0, 'age_seconds' => 1200],
            'processes' => [['name' => 'shop-worker-default', 'role' => 'worker', 'state' => 'RUNNING']],
            'databases' => [['name' => 'shop', 'engine' => 'mariadb', 'bytes' => 52428800, 'tables' => 31]],
            'valkey' => ['target' => 'own', 'port' => 6401, 'used_memory' => 2097152, 'maxmemory' => 0, 'keys' => 412, 'reachable' => true],
            'checks' => [['level' => 'warn', 'check' => 'scheduler', 'message' => 'The scheduler last ran 20 minutes ago']], 'summary' => ['crit' => 0, 'warn' => 1]]),
        'GET /apps/shop/health' => $ok(['enabled' => true, 'url' => 'https://shop.example.com/up', 'expect' => 200, 'state' => 'up', 'failcount' => 0]),
        'POST /apps/shop/health/check' => $ok(['app' => 'shop', 'url' => 'https://shop.example.com/up', 'expect' => 200, 'got' => '503', 'ok' => false]),
        'PUT /apps/shop/health' => $ok(['enabled' => true, 'url' => 'https://shop.example.com/health', 'expect' => 204, 'state' => null, 'failcount' => 0]),
        'GET /apps/shop/metrics' => $ok(['scope' => 'shop', 'metrics' => ['req', 'cpu'], 'from' => 1766000000, 'to' => 1766000180, 'step' => 60, 'source' => 'raw',
            'series' => ['req' => [[1766000000, 12, 20], [1766000060, 30, 44], [1766000120, 18, 25]], 'cpu' => [[1766000000, 1.5, 3]]]]),
        'GET /apps/shop/previews' => $ok(['server_domain' => 'web1.example.net', 'previews' => [
            ['name' => 'shoppr1', 'app' => 'shop', 'branch' => 'feature/cart', 'domain' => 'shoppr1.web1.example.net', 'url' => 'https://shoppr1.web1.example.net', 'php' => '8.5', 'created_at' => '2026-12-19T10:00:00Z', 'keep' => false, 'auto' => true, 'webhook' => true, 'database' => 'shoppr1'],
        ]]),
        'POST /apps/shop/previews' => $job('job-preview'),
        'PUT /previews/shoppr1/keep' => $ok(['name' => 'shoppr1', 'keep' => true]),
        'DELETE /previews/shoppr1' => $job('job-preview-gone'),
        'POST /apps/shop/clone' => $job('job-clone'),
        'GET /apps/shop/deploy-key' => $ok(['app' => 'shop', 'public_key' => 'ssh-ed25519 AAAAC3Nz shop@cipi', 'type' => 'ed25519', 'fingerprint' => 'SHA256:2h63', 'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'public_repository' => false, 'needed' => true, 'provider' => 'github', 'provider_label' => 'GitHub', 'token' => true, 'registered' => true]),
        'POST /apps/shop/deploy-key/regenerate' => [422, ['error' => 'GitHub answered 404: the token may not manage the keys of acme/shop', 'forge_refused' => true, 'hint' => 'manual']],
        'GET /apps/shop/webhook' => $ok(['app' => 'shop', 'available' => true, 'reason' => null, 'mode' => 'server', 'url' => 'https://webhooks.web1.example.net/shop', 'token' => 'hook-secret-1', 'branch' => 'main', 'auto' => true, 'agent' => true, 'ready' => true, 'needs' => null, 'server_domain' => 'web1.example.net', 'provider' => 'github', 'registered' => true, 'hook_id' => '7', 'registered_url' => 'https://webhooks.web1.example.net/shop', 'in_sync' => true, 'public' => false]),
        'PUT /apps/shop/webhook/auto' => $ok(['app' => 'shop', 'auto' => false]),
        'POST /apps/shop/webhook/rotate' => $ok(['app' => 'shop', 'token' => 'hook-secret-2'], ['registered' => true, 'message' => 'New secret, told to GitHub too.']),
        'GET /apps/shop/deploy-config' => $ok(['app' => 'shop', 'keep_releases' => 5, 'build_timeout' => 1800, 'step_timeout' => 300, 'migrate' => true, 'optimize' => true, 'storage_link' => true, 'queue_restart' => true, 'horizon_terminate' => false, 'predeploy_snapshot' => false, 'node_build' => 'npm ci && npm run build', 'extra_artisan' => ['app:warm']]),
        'PUT /apps/shop/deploy-config' => $ok(['app' => 'shop', 'keep_releases' => 3]),
        'GET /apps/shop/env/raw' => $ok(['app' => 'shop', 'text' => "# the shop\nAPP_NAME=Shop\nAPP_KEY=base64:abc\n"]),
        'PUT /apps/shop/env/raw' => $ok(['app' => 'shop']),
        'GET /apps/shop/env' => $ok(['app' => 'shop', 'vars' => ['APP_NAME' => 'Shop', 'APP_KEY' => 'base64:abc']]),
        'GET /apps/shop/cache' => $ok(['app' => 'shop', 'supported' => true, 'kind' => 'fastcgi', 'enabled' => true, 'active' => true, 'ttl' => '10m', 'ttl_seconds' => 600, 'size' => '256m', 'storage' => 'disk', 'in_memory' => false, 'clear_on_deploy' => true, 'exclude' => ['/cart'], 'exclude_max' => 50, 'cookies' => [], 'files' => 128, 'bytes' => 5242880, 'path' => '/var/cache/nginx/cipi/shop', 'suspended' => false]),
        'PUT /apps/shop/cache' => $ok(['app' => 'shop', 'enabled' => true]),
        'POST /apps/shop/cache/clear' => $ok(['app' => 'shop', 'cleared' => 128]),
        'POST /apps/shop/cache/purge' => $ok(['app' => 'shop', 'enabled' => true, 'purged' => 2, 'targets' => 2]),
        'GET /apps/shop/cache/object' => $ok(['app' => 'shop', 'supported' => false, 'wordpress' => false, 'enabled' => false]),
        'GET /apps/shop/ini' => $ok(['scope' => 'app', 'app' => 'shop', 'php' => '8.5', 'versions' => ['8.5', '8.4'], 'fpm' => true, 'settings' => [
            ['key' => 'upload_max_filesize', 'type' => 'size', 'description' => 'Largest accepted uploaded file', 'value' => '64M', 'source' => 'app', 'set' => true, 'server_value' => '256M'],
            ['key' => 'max_input_vars', 'type' => 'int', 'description' => 'Most fields of a form', 'value' => '1000', 'source' => 'default', 'set' => false, 'server_value' => '1000'],
        ]]),
        'PUT /apps/shop/ini' => $job('job-ini'),
        'DELETE /apps/shop/ini' => $job('job-ini'),
        'GET /apps/shop/jit' => $ok(['app' => 'shop', 'runtime' => 'fpm', 'php' => '8.5.13', 'enabled' => false, 'mode' => 'tracing', 'buffer' => '128M', 'supported' => true, 'note' => null]),
        'PUT /apps/shop/jit' => $job('job-jit'),
        'GET /apps/shop/octane' => [422, ['error' => "App 'shop' does not run on Octane"]],
        'GET /apps/shop/nginx' => $ok(['app' => 'shop', 'config' => "client_max_body_size 512M;\n", 'bytes' => 27, 'max_bytes' => 32768, 'active' => true, 'suspended' => false]),
        'PUT /apps/shop/nginx' => [422, ['error' => 'nginx refused it: unknown directive "clinet_max_body_size"', 'reasons' => ['unknown directive']]],
        'GET /apps/shop/optimizer' => $ok(['app' => 'shop', 'enabled' => true, 'engine' => true, 'applied_at' => '2026-12-18T10:00:00Z', 'version' => 4, 'summary' => ['rules' => 6, 'redirects' => 2, 'languages' => ['it'], 'performance' => ['lazy-images']], 'file' => '/home/shop/optimizer.json', 'has_file' => true, 'source' => 'file', 'languages' => ['it']]),
        'GET /apps/shop/optimizer/versions' => $ok(['current' => 4, 'versions' => [['version' => 4, 'applied_at' => '2026-12-18T10:00:00Z'], ['version' => 3, 'applied_at' => '2026-12-10T10:00:00Z']]]),
        'POST /apps/shop/optimizer/rollback' => $job('job-optimizer'),
        'GET /apps/shop/ssl/custom' => $ok(['app' => 'shop', 'installed' => true, 'active' => true, 'names' => ['shop.example.com'], 'subject' => 'CN=shop.example.com', 'issuer' => 'Acme CA', 'self_signed' => false, 'not_after' => 'Jan  4 23:59:59 2027 GMT', 'expires_at' => '2027-01-04T23:59:59Z', 'days_left' => 13, 'chain_length' => 2]),
        'PUT /apps/shop/ssl/custom' => $ok(['app' => 'shop', 'installed' => true], ['notes' => ['www.shop.example.com is not covered'], 'message' => 'Installed']),
        'GET /apps/shop/sbom' => $ok(['app' => 'shop', 'kind' => 'laravel', 'release' => '12', 'commit' => 'bbbbbbb', 'counts' => ['composer' => 1, 'npm' => 1], 'total' => 2, 'components' => [
            ['ecosystem' => 'composer', 'group' => 'laravel', 'name' => 'framework', 'version' => '13.2.0', 'licenses' => ['MIT'], 'dev' => false],
            ['ecosystem' => 'npm', 'group' => '', 'name' => 'alpinejs', 'version' => '3.15.0', 'licenses' => ['MIT'], 'dev' => false],
        ]]),
        'GET /apps/shop/shield' => $ok(['app' => 'shop', 'active' => true, 'rate' => [['path' => '/login', 'rate' => '10r/m', 'method' => 'POST', 'burst' => 5]], 'ip' => [], 'block' => ['/.git'], 'bots' => ['lists' => ['scanners'], 'custom' => []], 'waf' => ['mode' => 'detect', 'paranoia' => 1, 'threshold' => 5, 'installed' => true, 'running' => true, 'failure' => 'open', 'last_24h' => ['blocked' => 0, 'would_block' => 3, 'flagged' => 9]]]),
        'PUT /apps/shop/shield' => $job('job-shield'),
        'POST /apps/shop/shield/harden' => $job('job-shield'),
        'GET /apps/shop/waf/events' => $ok(['app' => 'shop', 'events' => [['time' => '2026-12-20T09:00:00Z', 'id' => 'e1', 'action' => 'would-block', 'ip' => '198.51.100.7', 'method' => 'GET', 'host' => 'shop.example.com', 'uri' => '/?q=union+select', 'agent' => 'sqlmap', 'score' => 15, 'rules' => [['id' => 942100, 'msg' => 'SQL Injection Attack Detected', 'severity' => 'CRITICAL', 'data' => '']]]]]),
        'GET /apps/shop/secscan' => $ok(['app' => 'shop', 'kind' => 'laravel', 'domain' => 'shop.example.com', 'enabled' => true, 'profile' => 'standard', 'schedule' => 'weekly', 'last' => ['id' => 's1', 'at' => '2026-12-15T02:00:00Z', 'score' => 82, 'grade' => 'B', 'profile' => 'standard'], 'counts' => ['critical' => 0, 'high' => 1, 'medium' => 0, 'low' => 0], 'open' => 1]),
        'GET /apps/shop/secscan/issues' => $ok(['app' => 'shop', 'counts' => ['high' => 1], 'issues' => [['code' => 'CSS-0001', 'status' => 'open', 'severity' => 'high', 'category' => 'headers', 'title' => 'APP_DEBUG is on', 'evidence' => 'APP_DEBUG=true', 'remedy' => 'Set APP_DEBUG=false', 'first_seen' => '2026-12-15', 'last_seen' => '2026-12-15', 'seen' => 1, 'note' => null]]]),
        'PUT /apps/shop/secscan/issues/CSS-0001' => $ok(['output' => 'Marked']),
        'POST /apps/shop/secscan/scan' => $job('job-scan'),
        'GET /dbs/pitr' => $ok(['enabled' => true, 'installed' => true, 'flavor' => 'mariadb', 'days' => 7, 'databases' => [
            ['name' => 'shop', 'app' => 'shop', 'exists' => true, 'bases' => 7, 'bytes' => 1000, 'last_base_at' => 1766000000, 'from' => 1765400000, 'to' => 1766000000],
            ['name' => 'crm', 'app' => 'crm', 'exists' => true, 'bases' => 7, 'bytes' => 1000, 'last_base_at' => 1766000000, 'from' => 1765400000, 'to' => 1766000000],
        ]]),
        'POST /dbs/shop/pitr/recover' => $job('job-recover'),
    ];

    foreach (['job-preview', 'job-clone', 'job-ini', 'job-scan'] as $id) {
        $answers += ["GET /jobs/{$id}" => $ok(['id' => $id, 'type' => 'app-job', 'status' => 'completed', 'output' => 'Done '.$id, 'result' => null])];
    }

    Http::fake(['https://api.six.test/*' => function (Request $request) use ($answers) {
        $key = $request->method().' '.substr((string) parse_url($request->url(), PHP_URL_PATH), strlen('/api'));
        [$status, $body] = $answers[$key] ?? [404, ['message' => 'The route could not be found.']];

        return Http::response($body, $status);
    }]);

    return ConnectorAccount::factory()->of('cipi', ['url' => 'https://api.six.test', 'token' => 'cipi-six-token'])->create(['name' => 'Web 6']);
}

/** @param  list<string>  $actions */
function shopOn(ConnectorAccount $account, array $actions = []): ProjectResource
{
    return ProjectResource::query()->create([
        'project_id' => Project::factory()->create()->id, 'connector_account_id' => $account->id, 'section' => 'apps', 'resource_id' => 'shop',
        'label' => 'Shop production', 'view_roles' => ['pm', 'dev'], 'act_roles' => ['dev'], 'actions' => $actions,
    ]);
}

/** The body Studio sent, by method and path. */
function cipiSent(string $method, string $path): ?array
{
    $sent = Http::recorded(fn (Request $request) => $request->method() === $method && parse_url($request->url(), PHP_URL_PATH) === '/api'.$path)->last();

    return $sent === null ? null : (array) $sent[0]->data();
}

dataset('cards', [
    'health' => [HealthCard::class, ['1 warning', 'The scheduler last ran 20 minutes ago', 'worker', '31 tables', 'https://shop.example.com/up']],
    'metrics' => [MetricsCard::class, ['Requests a minute', 'highest 44', 'Nothing recorded.']],
    'previews' => [PreviewsCard::class, ['feature/cart', 'https://shoppr1.web1.example.net', 'New preview', 'Copy the app']],
    'repository' => [RepositoryCard::class, ['ssh-ed25519 AAAAC3Nz shop@cipi', 'on GitHub', 'https://webhooks.web1.example.net/shop', 'a push deploys']],
    'deploy steps' => [DeployConfigCard::class, ['Migrations', 'npm ci && npm run build', 'app:warm']],
    'caches' => [CacheCard::class, ['Page cache', '128', '5 MB / 256m']],
    'php' => [PhpCard::class, ['upload_max_filesize', 'server: 256M', 'JIT', '8.5.13']],
    'nginx' => [NginxCard::class, ['client_max_body_size 512M;']],
    'optimizer' => [OptimizerCard::class, ['6 rules', '2 redirects', 'translated into IT', 'Back to this']],
    'certificate' => [CertificateCard::class, ['your own', 'Acme CA', 'It expires in 13 days']],
    'shield' => [ShieldCard::class, ['noted only', '3 would have been', 'SQL Injection Attack Detected']],
    'scanner' => [ScannerCard::class, ['grade B', 'APP_DEBUG is on', 'Cipi scans it every week.']],
    'components' => [ComponentsCard::class, ['laravel/framework', '13.2.0', '2 components']],
    'recovery' => [RecoveryCard::class, ['remembers 7 days', 'Bring it back']],
]);

test('each card shows what a Cipi 6 server says of the app', function (string $card, array $texts) {
    $resource = shopOn(cipiSix());

    $page = Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test($card, ['resource' => $resource->uuid]);

    foreach ($texts as $text) {
        $page->assertSee($text);
    }
})->with('cards');

test('each card says which Cipi an older server needs, and never fails', function (string $card, array $texts, int $status, array $body, string $says) {
    ConnectorSetting::query()->updateOrCreate(['connector' => 'cipi'], ['enabled' => true]);
    Http::fake(['https://api.old.test/*' => Http::response($body, $status)]);
    $account = ConnectorAccount::factory()->of('cipi', ['url' => 'https://api.old.test', 'token' => 'old-token'])->create();

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test($card, ['resource' => shopOn($account)->uuid])
        ->assertOk()
        ->assertSee($says);
})->with('cards')->with([
    'the core is too old' => [503, ['error' => 'This needs Cipi 6.0.0+ — this server runs Cipi 5.0.1.'], 'it needs Cipi'],
    'the API has no such route' => [404, ['message' => 'The route could not be found.'], 'it needs Cipi'],
    'not implemented' => [501, ['error' => 'Not supported by this server'], 'it needs Cipi'],
    'the token may not' => [403, ['message' => 'Invalid ability provided.'], 'lacks the'],
]);

test('each card copes with an empty answer', function (string $card) {
    ConnectorSetting::query()->updateOrCreate(['connector' => 'cipi'], ['enabled' => true]);
    Http::fake(['https://api.old.test/*' => Http::response(['data' => []])]);
    $account = ConnectorAccount::factory()->of('cipi', ['url' => 'https://api.old.test', 'token' => 'old-token'])->create();

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test($card, ['resource' => shopOn($account)->uuid])->assertOk();
})->with('cards');

test('the page of an app shows the tabs and cards a person may use on its kind of app', function () {
    $resource = shopOn(cipiSix(), ['cache-clear', 'components', 'previews.@create']);
    $pm = User::factory()->create();
    $dev = User::factory()->create();
    $resource->project->syncMembers([$pm->id => 'pm', $dev->id => 'dev']);

    $page = Livewire::actingAs($pm)->test(CipiAppHub::class, ['resource' => $resource->uuid]);
    expect($page->instance()->tabs())->toBe(['deploys', 'health', 'git', 'agent', 'actions'])
        ->and($page->instance()->cards('git'))->toBe(['previews-card']);

    $page = Livewire::actingAs($dev)->test(CipiAppHub::class, ['resource' => $resource->uuid]);
    expect($page->instance()->cards('performance'))->toBe(['cache-card'])
        ->and($page->instance()->cards('security'))->toBe(['components-card']);

    // the card itself refuses who may not use it, however it is asked for
    Livewire::withoutLazyLoading()->actingAs($pm)->test(CacheCard::class, ['resource' => $resource->uuid])->assertForbidden();
    Livewire::withoutLazyLoading()->actingAs($dev)->test(NginxCard::class, ['resource' => $resource->uuid])->assertForbidden();
    Livewire::withoutLazyLoading()->actingAs($dev)->test(CacheCard::class, ['resource' => $resource->uuid])->call('off')->assertForbidden();
    Livewire::withoutLazyLoading()->actingAs($pm)->test(PreviewsCard::class, ['resource' => $resource->uuid])->set('branch', 'x')->call('create')->assertForbidden();
    Livewire::withoutLazyLoading()->actingAs(User::factory()->create())->test(HealthCard::class, ['resource' => $resource->uuid])->assertForbidden();
});

test('a tab asks the server for its cards only when it is open', function () {
    $resource = shopOn(cipiSix());
    $page = Livewire::actingAs(User::factory()->admin()->create())->test(CipiAppHub::class, ['resource' => $resource->uuid]);

    expect(cipiSent('GET', '/apps/shop/cache'))->toBeNull();

    foreach (['health', 'git', 'performance', 'security', 'database'] as $tab) {
        // each card comes as a placeholder first: the page never waits for them
        $page->call('setTab', $tab)->assertSet('tab', $tab)->assertSee('animate-pulse');
    }

    expect(cipiSent('GET', '/apps/shop/cache'))->toBeNull();
});

test('a job of a card is followed by the page, one after the other, and only its own', function () {
    $resource = shopOn(cipiSix());
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $ticket = null;

    Livewire::withoutLazyLoading()->test(PreviewsCard::class, ['resource' => $resource->uuid])
        ->set('branch', 'feature/new-cart')->set('db', 'copy')->set('keep', true)
        ->call('create')
        ->assertHasNoErrors()
        ->assertSet('branch', '')
        ->assertDispatched('cipi-job', function (string $name, array $params) use (&$ticket) {
            $ticket = $params['ticket'];

            return ! str_contains($params['ticket'], 'job-preview');
        });

    expect(cipiSent('POST', '/apps/shop/previews'))->toBe(['branch' => 'feature/new-cart', 'db' => 'copy', 'keep' => true]);

    $page = Livewire::test(CipiAppHub::class, ['resource' => $resource->uuid])
        ->dispatch('cipi-job', ticket: $ticket)
        ->assertSet('job.id', 'job-preview')
        ->assertSee('Preview of feature/new-cart')
        // another one meanwhile waits its turn
        ->dispatch('cipi-job', ticket: encrypt(['resource' => $resource->uuid, 'id' => 'job-ini', 'label' => 'PHP']))
        ->assertSet('job.id', 'job-preview')
        ->assertSee('then: PHP')
        ->call('pollJob')
        ->assertDispatched('cipi-changed')
        ->assertSet('job.id', 'job-ini')
        ->call('pollJob')
        ->assertSet('job.status', 'completed')
        ->assertSee('Done job-ini')
        ->call('closeJob')
        ->assertSet('job', null);

    $page->dispatch('cipi-job', ticket: 'job-1')->assertForbidden();
    Livewire::test(CipiAppHub::class, ['resource' => $resource->uuid])->dispatch('cipi-job', ticket: encrypt(['resource' => 'another', 'id' => 'job-1', 'label' => 'x']))->assertForbidden();
});

test('previews are kept and deleted by name, never another app\'s', function () {
    $resource = shopOn(cipiSix());

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(PreviewsCard::class, ['resource' => $resource->uuid])
        ->call('keepPreview', 'shoppr1', true)
        ->call('deletePreview', 'shoppr1')
        ->assertDispatched('cipi-job')
        ->call('deletePreview', 'crmpr1')
        ->assertNotFound();

    expect(cipiSent('PUT', '/previews/shoppr1/keep'))->toBe(['keep' => true])
        ->and(cipiSent('DELETE', '/previews/shoppr1'))->not->toBeNull()
        ->and(cipiSent('DELETE', '/previews/crmpr1'))->toBeNull();
});

test('an app is copied with only what was written', function () {
    $resource = shopOn(cipiSix());

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(PreviewsCard::class, ['resource' => $resource->uuid])
        ->set('domain', 'not a domain')->call('copyApp')->assertHasErrors('domain')
        ->set('domain', 'staging.example.com')->set('withDb', false)->call('copyApp')->assertHasNoErrors()->assertDispatched('cipi-job');

    expect(cipiSent('POST', '/apps/shop/clone'))->toEqual(['domain' => 'staging.example.com', 'env' => 'staging', 'with_db' => false]);
});

test('the webhook\'s secret reaches the page only when asked for, and a refused key offers the way by hand', function () {
    $resource = shopOn(cipiSix());

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(RepositoryCard::class, ['resource' => $resource->uuid])
        ->assertDontSee('hook-secret-1')
        ->call('showSecret')
        ->assertSee('hook-secret-1')
        ->call('auto', false)
        ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains($params['slots']['text'], 'no longer deploys'))
        ->call('newKey')
        ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains($params['slots']['text'], 'GitHub answered 404'))
        ->assertSet('manual', true)
        ->assertSee('Make it, I add it myself')
        ->call('newKey', true);

    expect(cipiSent('PUT', '/apps/shop/webhook/auto'))->toBe(['auto' => false])
        ->and(cipiSent('POST', '/apps/shop/deploy-key/regenerate'))->toBe(['manual' => true])
        ->and((string) json_encode(AuditLog::query()->get()->toArray()))->toContain('infrastructure.git')->not->toContain('hook-secret');
});

test('the deploy steps send only what changed', function () {
    $resource = shopOn(cipiSix());

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(DeployConfigCard::class, ['resource' => $resource->uuid])
        ->call('edit')
        ->assertSet('steps.migrate', true)
        ->assertSet('extra_artisan', 'app:warm')
        ->set('keep_releases', 3)->set('steps.predeploy_snapshot', true)->set('extra_artisan', "app:warm\napp:sitemap")
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editing', false);

    expect(cipiSent('PUT', '/apps/shop/deploy-config'))->toEqual(['predeploy_snapshot' => true, 'keep_releases' => 3, 'extra_artisan' => ['app:warm', 'app:sitemap']]);
});

test('a Node app is asked only for the deploy steps it has', function () {
    $resource = shopOn(cipiSix(['GET /apps/shop/deploy-config' => [200, ['data' => ['app' => 'shop', 'runtime' => 'node', 'keep_releases' => 5, 'predeploy_snapshot' => false, 'build_timeout' => 1800, 'step_timeout' => 300]]]]));

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(DeployConfigCard::class, ['resource' => $resource->uuid])
        ->call('edit')->assertDontSee('Migrations')->set('step_timeout', 600)->call('save')->assertHasNoErrors();

    expect(cipiSent('PUT', '/apps/shop/deploy-config'))->toBe(['step_timeout' => 600]);
});

test('the page cache is set, emptied and purged of some pages', function () {
    $resource = shopOn(cipiSix());

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(CacheCard::class, ['resource' => $resource->uuid])
        ->assertDontSee('Object cache')
        ->call('edit')
        ->assertSet('exclude', '/cart')
        ->set('ttl', 'soon')->call('save')->assertHasErrors('ttl')
        ->set('ttl', '1h')->set('exclude', "/cart\naccount/*")->call('save')->assertHasNoErrors()
        ->call('clear')
        ->call('purgePaths')->assertHasErrors('purge')
        ->set('purge', "/\nblog/hello")->call('purgePaths')->assertHasNoErrors()->assertSet('purge', '')
        ->call('off');

    $puts = Http::recorded(fn (Request $request) => $request->method() === 'PUT')->map(fn (array $sent) => $sent[0]->data())->values()->all();

    expect($puts)->toBe([
        ['enabled' => true, 'ttl' => '1h', 'size' => '256m', 'storage' => 'disk', 'clear_on_deploy' => true, 'exclude' => ['/cart', '/account/*']],
        ['enabled' => false],
    ])->and(cipiSent('POST', '/apps/shop/cache/purge'))->toBe(['paths' => ['/', '/blog/hello']])
        ->and(cipiSent('POST', '/apps/shop/cache/clear'))->not->toBeNull();
});

test('a WordPress shows its object cache and empties it', function () {
    $resource = shopOn(cipiSix([
        'GET /apps/shop/cache/object' => [200, ['data' => ['app' => 'shop', 'supported' => true, 'wordpress' => true, 'enabled' => true, 'memory' => '64mb', 'ready' => true, 'dropin' => 'redis-cache', 'instance' => 'running', 'used_memory' => '3.21M', 'keys' => 1204, 'hit_ratio' => 94.7]]],
        'POST /apps/shop/cache/object/flush' => [200, ['data' => ['app' => 'shop', 'flushed' => 1204]]],
    ]));

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(CacheCard::class, ['resource' => $resource->uuid])
        ->assertSee('Object cache')->assertSee('94.7%')->assertSee('1,204')
        ->call('flushObjects');

    expect(cipiSent('POST', '/apps/shop/cache/object/flush'))->not->toBeNull();
});

test('PHP settings are written one at a time, taken back, and JIT turned on, as jobs', function () {
    $resource = shopOn(cipiSix());

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(PhpCard::class, ['resource' => $resource->uuid])
        // not an Octane app: no card about it, and no error
        ->assertDontSee('Octane')
        ->call('pick', 'max_input_vars')
        ->assertSet('value', '1000')
        ->assertSee('Most fields of a form')
        ->set('value', '5000')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('cipi-job')
        ->call('follow', 'upload_max_filesize')
        ->call('jit', true)
        ->call('follow', 'made_up')->assertNotFound();

    expect(cipiSent('PUT', '/apps/shop/ini'))->toBe(['settings' => ['max_input_vars' => '5000']])
        ->and(cipiSent('DELETE', '/apps/shop/ini'))->toBe(['keys' => ['upload_max_filesize']])
        ->and(cipiSent('PUT', '/apps/shop/jit'))->toBe(['enabled' => true, 'mode' => 'tracing', 'buffer' => '128M']);
});

test('what nginx refuses stays beside the text', function () {
    $resource = shopOn(cipiSix());

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(NginxCard::class, ['resource' => $resource->uuid])
        ->call('edit')
        ->assertSet('config', "client_max_body_size 512M;\n")
        ->set('config', 'clinet_max_body_size 1G;')
        ->call('save')
        ->assertHasErrors('config')
        ->assertSee('unknown directive')
        ->assertSet('editing', true)
        ->assertSet('config', 'clinet_max_body_size 1G;');
});

test('a certificate of one\'s own is installed and its key kept nowhere', function () {
    $resource = shopOn(cipiSix());
    $key = "-----BEGIN PRIVATE KEY-----\nc2VjcmV0\n-----END PRIVATE KEY-----";

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(CertificateCard::class, ['resource' => $resource->uuid])
        ->set('editing', true)
        ->set('certificate', 'nonsense')->set('privateKey', $key)->call('install')->assertHasErrors('certificate')
        ->set('certificate', "-----BEGIN CERTIFICATE-----\nYQ==\n-----END CERTIFICATE-----")->call('install')
        ->assertHasNoErrors()
        ->assertSet('privateKey', '')
        ->assertSet('editing', false)
        ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains($params['slots']['text'], 'www.shop.example.com is not covered'));

    expect(cipiSent('PUT', '/apps/shop/ssl/custom')['private_key'])->toBe($key)
        ->and((string) json_encode(AuditLog::query()->get()->toArray()))->toContain('infrastructure.certificate')->not->toContain('c2VjcmV0');
});

test('Shield, the scanner, the Optimizer and the recovery send what their route takes', function () {
    $resource = shopOn(cipiSix());
    $this->actingAs(User::factory()->admin()->create());
    Livewire::withoutLazyLoading();

    Livewire::test(ShieldCard::class, ['resource' => $resource->uuid])->call('waf', 'block')->assertDispatched('cipi-job')->set('only', 'blocked');
    expect(cipiSent('PUT', '/apps/shop/shield'))->toBe(['rules' => ['waf' => ['mode' => 'block']]])
        ->and(cipiSent('GET', '/apps/shop/waf/events'))->toEqual(['limit' => '50', 'action' => 'blocked']);

    Livewire::test(ScannerCard::class, ['resource' => $resource->uuid])->call('scan', 'deep')->assertDispatched('cipi-job')->call('mark', 'CSS-0001', 'false-positive');
    expect(cipiSent('POST', '/apps/shop/secscan/scan'))->toBe(['profile' => 'deep'])
        ->and(cipiSent('PUT', '/apps/shop/secscan/issues/CSS-0001'))->toBe(['status' => 'false-positive']);

    Livewire::test(OptimizerCard::class, ['resource' => $resource->uuid])->call('back', 3)->assertDispatched('cipi-job');
    expect(cipiSent('POST', '/apps/shop/optimizer/rollback'))->toBe(['version' => 3]);

    Livewire::test(RecoveryCard::class, ['resource' => $resource->uuid])
        ->assertDontSee('crm')
        ->call('recover')->assertHasErrors('ago')
        ->set('ago', '2h')->call('recover')->assertHasNoErrors()->assertDispatched('cipi-job')
        ->set('moment', '2026-12-20T10:30')->call('recover')->assertHasNoErrors();
    expect(cipiSent('POST', '/dbs/shop/pitr/recover'))->toBe(['to' => '2026-12-20 10:30']);

    Livewire::test(RecoveryCard::class, ['resource' => $resource->uuid])->set('database', 'crm')->set('ago', '2h')->call('recover')->assertNotFound();
});

test('the health check is asked for now and its address changed', function () {
    $resource = shopOn(cipiSix());

    Livewire::withoutLazyLoading()->actingAs(User::factory()->admin()->create())->test(HealthCard::class, ['resource' => $resource->uuid])
        ->call('check')
        ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains($params['slots']['text'], 'HTTP 503 instead of 200'))
        ->call('edit')
        ->assertSet('url', 'https://shop.example.com/up')
        ->set('url', 'https://shop.example.com/health')->set('expect', 204)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editing', false);

    expect(cipiSent('PUT', '/apps/shop/health'))->toBe(['url' => 'https://shop.example.com/health', 'expect' => 204]);
});

test('the whole .env is edited as a text', function () {
    $resource = shopOn(cipiSix());

    Livewire::actingAs(User::factory()->admin()->create())->test(CipiAppHub::class, ['resource' => $resource->uuid])
        ->call('setTab', 'env')
        ->assertSee('Edit the whole file')
        ->call('openEnvText')
        ->assertSet('envText', "# the shop\nAPP_NAME=Shop\nAPP_KEY=base64:abc\n")
        ->set('envText', "# the shop\nAPP_NAME=Boutique\n")
        ->call('saveEnvText')
        ->assertHasNoErrors()
        ->assertSet('envText', null);

    expect(cipiSent('PUT', '/apps/shop/env/raw'))->toBe(['text' => "# the shop\nAPP_NAME=Boutique\n"])
        ->and((string) json_encode(AuditLog::query()->get()->toArray()))->toContain('infrastructure.env-set')->not->toContain('Boutique');
});

test('an older server keeps the .env of one key at a time', function () {
    $resource = shopOn(cipiSix(['GET /apps/shop/env/raw' => [501, ['error' => 'cipi app env --raw is not on this server']]]));

    Livewire::actingAs(User::factory()->admin()->create())->test(CipiAppHub::class, ['resource' => $resource->uuid])
        ->call('setTab', 'env')
        ->call('openEnvText')
        ->assertSet('envText', null)
        ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains($params['slots']['text'], 'Cipi 5.19.2'));
});

test('the page opens the log of the app\'s own kind and says why pushes wait', function () {
    $resource = shopOn(cipiSix([
        'GET /apps/shop' => [200, ['data' => ['app' => 'shop', 'domain' => 'shop.example.com', 'kind' => 'wordpress', 'type' => 'custom', 'php' => '8.5', 'branch' => 'main']]],
        'GET /apps/shop/logs' => [200, ['data' => ['app' => 'shop', 'type' => 'wordpress', 'available_types' => ['all', 'wordpress', 'nginx', 'php', 'deploy'], 'files' => []]]],
        'GET /apps/shop/deploy/status' => [200, ['data' => ['app' => 'shop', 'state' => 'idle', 'running' => false, 'phase' => null, 'queued' => false, 'locked' => false, 'paused_commit' => 'abcdef1234567890', 'current' => null, 'last' => null, 'tail' => []]]],
        'GET /apps/shop/deploy/history' => [200, ['data' => ['app' => 'shop', 'count' => 1, 'runs' => [['result' => 'failed', 'kind' => 'deploy', 'release' => 12, 'duration' => 41, 'trigger' => 'webhook', 'branch' => 'main', 'commit' => 'abcdef1234567890', 'subject' => 'Break the checkout', 'finished_at' => '2026-12-20T10:00:41Z']]]]],
    ]));

    Livewire::actingAs(User::factory()->admin()->create())->test(CipiAppHub::class, ['resource' => $resource->uuid])
        ->assertSet('logType', 'wordpress')
        ->assertSee('Pushes do not deploy for now: the deploy of abcdef1234 failed.')
        ->assertSee('Break the checkout')
        // without the agent an administrator is told what is missing, not that their role is
        ->assertSee('The Cipi agent lists the releases on disk')
        ->assertDontSee('Your role does not see the releases')
        ->call('setTab', 'logs')
        ->assertSee('WordPress')
        ->assertDontSee('Laravel Rust');
});

// ------------------------------------------------------------------ the server's own page

test('changes made from Studio say who made them to the server\'s audit log', function () {
    $resource = shopOn(cipiSix());
    $admin = User::factory()->admin()->create(['email' => 'ada@example.com']);

    Livewire::withoutLazyLoading()->actingAs($admin)->test(CacheCard::class, ['resource' => $resource->uuid])->call('clear');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/cache/clear') && $request->hasHeader('X-Cipi-Actor', 'ada@example.com') && $request->hasHeader('X-Cipi-Actor-Ip', '127.0.0.1'));
});

test('a Cipi 6 app is created with what its type takes, and nothing else', function (array $form, array $sent) {
    Sleep::fake();
    cipiSix([
        'POST /apps' => [202, ['job_id' => 'job-ini', 'status' => 'pending']],
        'GET /php' => [200, ['data' => ['default' => '8.5', 'installable' => ['8.6', '8.5', '8.4', '8.3'], 'versions' => [['version' => '8.5', 'status' => 'running', 'default' => true], ['version' => '8.4', 'status' => 'running', 'default' => false]]]]],
    ]);

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(Console::class, ['connector' => 'cipi', 'tab' => 'apps'])->call('start', 'create');

    foreach ($form as $field => $value) {
        $page->set('form.'.$field, $value);
    }

    $page->call('submit')->assertHasNoErrors();

    expect(cipiSent('POST', '/apps'))->toEqual($sent);
})->with([
    'a Laravel app' => [
        ['user' => 'myapp', 'domain' => 'my.example.com', 'repository' => 'git@github.com:acme/my.git', 'php' => '8.5', 'output' => 'dist'],
        ['user' => 'myapp', 'domain' => 'my.example.com', 'repository' => 'git@github.com:acme/my.git', 'branch' => 'main', 'php' => '8.5'],
    ],
    'a Laravel app on the PHP of the server' => [
        ['user' => 'myapp', 'domain' => 'my.example.com', 'repository' => 'git@github.com:acme/my.git', 'engine' => 'none'],
        ['user' => 'myapp', 'domain' => 'my.example.com', 'repository' => 'git@github.com:acme/my.git', 'branch' => 'main'],
    ],
    'a Node app with a server' => [
        ['user' => 'myapp', 'domain' => 'my.example.com', 'kind' => 'ssr', 'repository' => 'git@github.com:acme/my.git', 'php' => '8.5', 'build' => 'npm run build', 'start' => 'npm start', 'output' => 'dist', 'db' => 'mydb', 'engine' => 'pgsql', 'switch' => 'recreate'],
        ['user' => 'myapp', 'domain' => 'my.example.com', 'node' => 'ssr', 'repository' => 'git@github.com:acme/my.git', 'branch' => 'main', 'build' => 'npm run build', 'start' => 'npm start', 'db' => 'mydb', 'engine' => 'pgsql', 'switch' => 'recreate'],
    ],
    'a WordPress' => [
        ['user' => 'myblog', 'domain' => 'blog.example.com', 'kind' => 'wordpress', 'php' => '8.4', 'worker' => 'high'],
        ['user' => 'myblog', 'domain' => 'blog.example.com', 'framework' => 'wordpress', 'php' => '8.4'],
    ],
    'a Symfony app' => [
        ['user' => 'mysym', 'domain' => 'sym.example.com', 'kind' => 'symfony', 'repository' => 'git@github.com:acme/sym.git', 'worker' => 'high,async', 'scheduler' => true, 'engine' => 'none'],
        ['user' => 'mysym', 'domain' => 'sym.example.com', 'framework' => 'symfony', 'repository' => 'git@github.com:acme/sym.git', 'branch' => 'main', 'worker' => 'high,async', 'scheduler' => true, 'no_db' => true],
    ],
    'a Laravel Go app' => [
        ['user' => 'mygo', 'domain' => 'go.example.com', 'kind' => 'laravel-go', 'repository' => 'git@github.com:acme/go.git', 'php' => '8.5', 'octane' => true, 'build' => 'npm run build'],
        ['user' => 'mygo', 'domain' => 'go.example.com', 'framework' => 'laravel-go', 'repository' => 'git@github.com:acme/go.git', 'branch' => 'main', 'build' => 'npm run build'],
    ],
]);

test('the overview of a project says what the last deploy brought and why pushes wait', function () {
    $resource = shopOn(cipiSix([
        'GET /apps/shop/deploy/status' => [200, ['data' => ['app' => 'shop', 'state' => 'idle', 'running' => false, 'queued' => false, 'locked' => false, 'paused_commit' => 'abcdef1234567890']]],
        'GET /apps/shop/deploy/history' => [200, ['data' => ['app' => 'shop', 'count' => 1, 'runs' => [['result' => 'failed', 'kind' => 'deploy', 'release' => 12, 'commit' => 'abcdef1234567890', 'subject' => 'Break the checkout', 'finished_at' => '2026-12-20T10:00:41Z']]]]],
    ]));

    $card = Summary::of($resource);

    expect($card['facts'])->toContain('Break the checkout')
        ->and(implode(' ', $card['alerts']))->toContain('the deploy of abcdef1234 failed');
});

test('editing a Cipi app sends only what changed, and an app on an old PHP keeps it', function () {
    Sleep::fake();
    $legacy = ['app' => 'shop', 'domain' => 'shop.example.com', 'kind' => 'laravel', 'type' => 'laravel', 'php' => '8.1', 'branch' => 'main', 'env' => '', 'repository' => 'git@github.com:acme/shop.git', 'suspended' => false];
    cipiSix(['GET /apps' => [200, ['data' => [$legacy]]], 'PUT /apps/shop' => [202, ['job_id' => 'job-ini', 'status' => 'pending']]]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Console::class, ['connector' => 'cipi', 'tab' => 'apps'])
        ->assertSee('8.1')
        ->call('start', 'edit', 'shop')
        ->assertSet('form.php', '')
        ->call('submit')->assertHasNoErrors();

    expect(cipiSent('PUT', '/apps/shop'))->toBeNull();

    Livewire::test(Console::class, ['connector' => 'cipi', 'tab' => 'apps'])
        ->call('start', 'edit', 'shop')
        ->set('form.branch', 'develop')->set('form.php', '8.6')
        ->call('submit')->assertHasNoErrors();

    expect(cipiSent('PUT', '/apps/shop'))->toEqual(['php' => '8.6', 'branch' => 'develop']);
});

test('a job still running shows what it has printed so far', function () {
    Sleep::fake();
    cipiSix([
        'POST /apps/shop/deploy' => [202, ['job_id' => 'job-long', 'status' => 'pending']],
        'GET /jobs/job-long' => [200, ['data' => ['id' => 'job-long', 'type' => 'app-deploy', 'status' => 'running', 'output' => "\e[32m✔\e[0m Cloning the repository"]]],
    ]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Console::class, ['connector' => 'cipi', 'tab' => 'apps'])
        ->call('start', 'deploy', 'shop')
        ->assertSet('resultPoll', 'job-long')
        ->assertSee('✔ Cloning the repository');
});

test('the lists recent servers add read their payloads', function (string $section, string $route, array $data, array $texts) {
    cipiSix(['GET '.$route => [200, ['data' => $data]]]);

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(Console::class, ['connector' => 'cipi', 'tab' => $section])->assertOk();

    foreach ($texts as $text) {
        $page->assertSee($text);
    }
})->with([
    'metrics' => ['metrics', '/metrics', ['ts' => 1766000000, 'collector' => ['enabled' => true], 'host' => ['at' => 1766000000, 'values' => ['cpu' => 12.5, 'mem_used_mb' => 3021]], 'apps' => [['app' => 'shop', 'domain' => 'shop.example.com', 'health' => 'up', 'at' => 1766000000, 'values' => ['cpu' => 3.2, 'mem_mb' => 410, 'req' => 88, 'http_5xx' => 0, 'http_ms' => 120], 'uptime' => ['24h' => 100, '7d' => 99.98, '30d' => 99.9]]]], ['the whole server', '3021 MB', '120 ms', '99.9%']],
    'packages' => ['packages', '/packages', [['id' => 'ffmpeg', 'packages' => ['ffmpeg'], 'description' => 'Video and audio', 'installed' => false, 'partial' => false, 'installed_version' => null, 'outdated' => false]], ['ffmpeg', 'Video and audio']],
    'docker' => ['docker', '/docker', ['installed' => true, 'version' => '28', 'services' => [['name' => 'mailpit', 'kind' => 'preset', 'status' => 'running', 'image' => 'axllent/mailpit', 'preset' => 'mailpit', 'app' => 'shop', 'ports' => [['container' => 1025, 'host' => 1025, 'address' => '127.0.0.1:1025']], 'memory' => '256m']], 'registries' => []], ['mailpit', '127.0.0.1:1025']],
    'updates' => ['updates', '/self-update/policy', ['verify' => true, 'delay_hours' => 12, 'delay_default_hours' => 12, 'signers_ready' => true, 'signers' => [], 'shipped_signers' => [], 'pending' => ['sha' => 'abcdef1234567890', 'version' => '6.0.1', 'first_seen' => 1766000000], 'held' => null, 'installed_sha' => '1234567890abcdef'], ['12 hours after a release', '6.0.1']],
    'page cache' => ['page-cache', '/cache', ['apps' => [['app' => 'shop', 'supported' => true, 'enabled' => true, 'ttl' => '10m', 'files' => 128, 'bytes' => 5242880, 'storage' => 'disk']]], ['5 MB']],
    'WordPress' => ['wordpress', '/wordpress', ['wp_cli' => true, 'apps' => [['app' => 'blog', 'domain' => 'blog.example.com', 'version' => '6.9', 'managed' => 'files', 'updates' => 3, 'core_update' => null, 'can_update' => true, 'snapshots' => []]]], ['blog.example.com', 'files on the server']],
    'destinations' => ['destinations', '/backups', ['configured' => true, 'destinations' => [['name' => 'offsite', 'type' => 's3', 'path' => null, 'bucket' => 'acme-backups', 'region' => 'eu-central-1', 'default' => true, 'profiles' => ['nightly']]], 'profiles' => []], ['offsite', 'acme-backups', 'nightly']],
    'Valkey' => ['valkey', '/valkey', ['shared_port' => 6379, 'apps' => [['app' => 'shop', 'uses' => 'shared', 'port' => 6379, 'instance' => null, 'memory' => null, 'keys' => 12]], 'shared' => ['shop'], 'isolated' => 0], ['the shared one']],
    'Shield' => ['shield', '/shield', ['waf' => ['installed' => true, 'running' => true, 'failure' => 'open'], 'apps' => [['app' => 'shop', 'domain' => 'shop.example.com', 'active' => true, 'waf' => 'detect', 'last_24h' => ['blocked' => 4, 'would_block' => 2, 'flagged' => 9]]]], ['noted only']],
    'scans' => ['scanner', '/secscan', ['apps' => [['app' => 'shop', 'enabled' => true, 'schedule' => 'weekly', 'last' => ['at' => '2026-12-15T02:00:00Z', 'grade' => 'B'], 'counts' => ['critical' => 0, 'high' => 2]]], 'tools' => []], ['every week', '2 high']],
    'audit log' => ['audit-log', '/audit-log', [
        ['source' => 'api', 'ts' => '2026-12-20T10:00:00Z', 'event' => 'api.request', 'method' => 'POST', 'path' => '/api/apps/shop/deploy', 'status' => 202, 'token' => ['id' => 1, 'name' => 'studio'], 'ip' => '203.0.113.5', 'actor' => 'ada@example.com', 'actor_ip' => '198.51.100.1', 'app' => 'shop', 'seq' => 9],
        ['source' => 'server', 'ts' => '2026-12-20T09:00:00Z', 'event' => 'cli.action', 'origin' => 'ssh', 'operator' => 'root', 'command' => 'cipi php install 8.6', 'action' => 'php-install', 'app' => null, 'ip' => '198.51.100.2'],
    ], ['ada@example.com', 'cipi php install 8.6', 'root']],
    'notifications' => ['notifications', '/notifications', ['channels' => [['id' => 'ops-slack', 'type' => 'slack', 'enabled' => true, 'url' => 'https://hooks.slack.com/…']], 'triggers' => ['enabled' => 20, 'total' => 40], 'types' => []], ['ops-slack']],
    'checks' => ['monitor', '/monitor', ['reminder_minutes' => 240, 'checks' => [['check' => 'disk', 'config' => ['enabled' => true, 'warn' => 80], 'state' => 'ok', 'last_alert' => null]]], ['Disk space', 'warn: 80']],
]);

test('the firewall opens and closes ports, blocks an address and lets a banned one in', function () {
    $status = ['ufw' => ['installed' => true, 'active' => true, 'rules' => [
        ['action' => 'allow', 'port' => '22', 'proto' => 'tcp', 'from' => 'any', 'direction' => 'in', 'kind' => 'port', 'managed_by' => 'cipi', 'protected' => true, 'removable' => false],
        ['action' => 'allow', 'port' => '8080', 'proto' => 'tcp', 'from' => '10.0.0.0/8', 'direction' => 'in', 'kind' => 'port', 'protected' => false, 'removable' => true],
        ['action' => 'deny', 'port' => null, 'proto' => null, 'from' => '198.51.100.20', 'direction' => 'in', 'kind' => 'block', 'protected' => false, 'removable' => true],
    ]], 'fail2ban' => ['installed' => true, 'running' => true, 'jails' => [['jail' => 'sshd', 'banned' => ['203.0.113.7'], 'bans' => [['ip' => '203.0.113.7', 'since' => '2026-12-20 10:00:00', 'until' => '2026-12-21 10:00:00', 'permanent' => false]]]]], 'crowdsec' => ['installed' => false]];
    $done = [200, ['data' => $status, 'message' => 'Done']];
    cipiSix(['GET /firewall' => [200, ['data' => $status]], 'POST /firewall/rules' => $done, 'DELETE /firewall/rules' => $done, 'POST /firewall/blocks' => $done, 'DELETE /firewall/blocks' => $done, 'DELETE /firewall/bans' => $done]);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test(Console::class, ['connector' => 'cipi', 'tab' => 'firewall'])
        ->assertSee('8080')
        ->call('start', 'create')->set('form.port', '3000')->call('submit')->assertHasNoErrors()
        ->call('start', 'block')->set('form.address', '198.51.100.9')->call('submit')->assertHasNoErrors()
        ->call('start', 'delete', 'allow|8080|tcp|10.0.0.0/8|in|')
        ->call('start', 'delete', 'deny|||198.51.100.20|in|');

    expect(cipiSent('POST', '/firewall/rules'))->toEqual(['port' => '3000', 'proto' => 'tcp'])
        ->and(cipiSent('POST', '/firewall/blocks'))->toBe(['address' => '198.51.100.9'])
        ->and(cipiSent('DELETE', '/firewall/rules'))->toBe(['port' => '8080', 'from' => '10.0.0.0/8', 'proto' => 'tcp', 'action' => 'allow'])
        ->and(cipiSent('DELETE', '/firewall/blocks'))->toBe(['address' => '198.51.100.20']);

    Livewire::test(Console::class, ['connector' => 'cipi', 'tab' => 'bans'])->assertSee('too many failed attempts')->call('start', 'unban', 'sshd|203.0.113.7');
    expect(cipiSent('DELETE', '/firewall/bans'))->toBe(['ip' => '203.0.113.7']);
});

test('how the server updates itself is changed only in what was filled in', function () {
    $key = 'SHA256:'.str_repeat('a', 43);
    cipiSix(['GET /self-update/policy' => [200, ['data' => ['verify' => false, 'delay_hours' => 0]]], 'PUT /self-update/policy' => [200, ['data' => ['verify' => true, 'delay_hours' => 0]]]]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Console::class, ['connector' => 'cipi', 'tab' => 'updates'])
        ->assertSee('what is released')
        ->call('start', 'policy')->call('submit')->assertHasNoErrors()
        ->call('start', 'policy')->set('form.verify', 'on')->set('form.fingerprint', $key)->call('submit')->assertHasNoErrors();

    expect(Http::recorded(fn (Request $request) => $request->method() === 'PUT'))->toHaveCount(1)
        ->and(cipiSent('PUT', '/self-update/policy'))->toBe(['verify' => true, 'fingerprint' => $key]);
});

test('every list a recent server adds names the Cipi an older one needs', function (string $section) {
    ConnectorSetting::query()->updateOrCreate(['connector' => 'cipi'], ['enabled' => true]);
    Http::fake(['https://api.old.test/*' => Http::response(['message' => 'The route could not be found.'], 404)]);
    ConnectorAccount::factory()->of('cipi', ['url' => 'https://api.old.test', 'token' => 'old-token'])->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Console::class, ['connector' => 'cipi', 'tab' => $section])->assertOk()->assertSee('or later');
})->with(['metrics', 'packages', 'docker', 'updates', 'page-cache', 'wordpress', 'destinations', 'valkey', 'firewall', 'bans', 'shield', 'scanner', 'audit-log', 'notifications', 'monitor']);

// ------------------------------------------------------------------ pieces

test('a figure over time is thinned, broken where nothing was recorded, and keeps its peak', function () {
    $series = Series::from([[0, 0, 0], [60, 5, 9], [120, null, null], [180, 10, 40], [240, 4, 4]]);

    expect($series->last())->toBe(4.0)
        ->and($series->peak())->toBe(40.0)
        ->and($series->average())->toBe(4.75)
        ->and($series->line())->toBe('M0 100 L25 50 M75 0 L100 60')
        ->and($series->area())->toBe('M0 100 L0 100 L25 50 L25 100 Z M75 100 L75 0 L100 60 L100 100 Z');

    $long = Series::from(array_map(fn (int $minute) => [$minute * 60, $minute % 7, $minute === 700 ? 99 : $minute % 7], range(0, 1439)));

    expect(count($long->plot()))->toBeLessThanOrEqual(96)->and($long->peak())->toBe(99.0)
        ->and(Series::from('nonsense')->isEmpty())->toBeTrue()
        ->and(Series::from([])->area())->toBe('')
        ->and(Series::from([[5, 3, 3]])->line())->toBe('M0 0');
});

test('an answer about an app that is not there is an error, not an old server', function () {
    expect(CipiApp::unsupported(new ConnectorException("App 'shop' not found", 404)))->toBeFalse()
        ->and(CipiApp::unsupported(new ConnectorException("Cipi said: Preview 'x' not found", 404)))->toBeFalse()
        ->and(CipiApp::unsupported(new ConnectorException('The route could not be found.', 404)))->toBeTrue()
        ->and(CipiApp::unsupported(new ConnectorException('Not here', 501)))->toBeTrue()
        ->and(CipiApp::unsupported(new ConnectorException('mysql is down', 503)))->toBeFalse()
        ->and(collect(Feature::cases())->every(fn (Feature $feature) => version_compare($feature->needs(), '5.0.0', '>=')))->toBeTrue();
});
