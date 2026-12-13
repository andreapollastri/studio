<?php

use App\Enums\DomainStatus;
use App\Livewire\Admin\System;
use App\Livewire\Projects\Settings;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Server\DomainDns;
use App\Server\StudioDomain;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/** A DNS that answers from a table: a host, or `*.name` for any name under it. */
class TableDns extends DomainDns
{
    /** @param  array<string, list<string>>  $answers */
    public function __construct(public array $answers = []) {}

    public function resolve(string $host): array
    {
        if (isset($this->answers[$host])) {
            return $this->answers[$host];
        }

        return $this->answers['*.'.substr($host, strpos($host, '.') + 1)] ?? [];
    }
}

/** @param  array<string, list<string>>  $answers */
function tableDns(array $answers): void
{
    app()->instance(DomainDns::class, new TableDns($answers));
}

/** @return list<array{command: string, input: array<string, mixed>}> what the page asked of the helper */
function domainHelperCalls(string $log): array
{
    return array_map(function (string $line) {
        $at = strpos($line, '{');

        return ['command' => trim(strtok($line, ' ')), 'input' => $at === false ? [] : (array) json_decode(substr($line, $at), true)];
    }, file($log, FILE_IGNORE_NEW_LINES) ?: []);
}

function fakeHelperEnv(string $key, ?string $value): void
{
    if ($value === null) {
        unset($_ENV[$key], $_SERVER[$key]);

        return;
    }

    $_ENV[$key] = $_SERVER[$key] = $value;
}

beforeEach(function () {
    $this->state = tempnam(sys_get_temp_dir(), 'domain-state');
    $this->taskLog = tempnam(sys_get_temp_dir(), 'domain-log');
    $this->log = tempnam(sys_get_temp_dir(), 'helper');
    unlink($this->state);
    unlink($this->taskLog);
    fakeHelperEnv('FAKE_STUDIO_ADMIN_LOG', $this->log);

    config([
        'studio.domain' => 'dev.example.test',
        'studio.dashboard_host' => null,
        'studio.server_ips' => ['203.0.113.10'],
        'studio.driver' => 'native',
        'studio.native.helper' => base_path('tests/fixtures/fake-studio-admin'),
        'studio.native.sudo' => false,
        'studio.domain_task.state' => $this->state,
        'studio.domain_task.log' => $this->taskLog,
        'studio.updates.state' => $this->state.'.updates',
    ]);

    // the password was typed again a moment ago: these actions reach root
    session(['auth.password_confirmed_at' => time()]);
});

afterEach(function () {
    foreach (['FAKE_STUDIO_ADMIN_LOG', 'FAKE_DOMAIN_CERTIFICATES', 'FAKE_DOMAIN_CERTIFICATES_FAIL', 'FAKE_DOMAIN_START_FAIL'] as $key) {
        fakeHelperEnv($key, null);
    }

    @unlink($this->state);
    @unlink($this->taskLog);
    @unlink($this->log);
});

test('the dashboard answers at studio.<domain>, or at the address it was given', function () {
    expect(StudioDomain::dashboardHost())->toBe('studio.dev.example.test')
        ->and(StudioDomain::dashboardHostOn('agency.test'))->toBe('studio.agency.test');

    config(['studio.dashboard_host' => 'Panel.Dev.Example.Test']);
    expect(StudioDomain::dashboardHost())->toBe('panel.dev.example.test')
        ->and(StudioDomain::defaultDashboardHost())->toBe('studio.dev.example.test')
        // under the domain, it follows a move
        ->and(StudioDomain::dashboardHostOn('agency.test'))->toBe('panel.agency.test');

    config(['studio.dashboard_host' => 'panel.other.test']);
    // elsewhere, it stays
    expect(StudioDomain::dashboardHostOn('agency.test'))->toBe('panel.other.test');

    config(['studio.dashboard_host' => '']);
    expect(StudioDomain::dashboardHost())->toBe('studio.dev.example.test');
});

test('Caddy gets a certificate for the dashboard where it is, and studio.<domain> becomes a name like any other', function () {
    $this->get('/api/tls/ask?domain=studio.dev.example.test')->assertOk();
    $this->get('/api/tls/ask?domain=panel.other.test')->assertNotFound();
    // Studio itself: it takes nothing from the day's budget of names nobody configured
    expect(Cache::has('tls-welcome:studio'))->toBeFalse();

    config(['studio.dashboard_host' => 'panel.other.test']);

    $this->get('/api/tls/ask?domain=panel.other.test')->assertOk();
    // no longer Studio itself: the welcome page of a name under the domain, counted like the others
    $this->get('/api/tls/ask?domain=studio.dev.example.test')->assertOk();
    expect(Cache::has('tls-welcome:studio'))->toBeTrue()->and(Cache::has('tls-welcome:panel'))->toBeFalse();
});

test('this server is what the dashboard\'s host resolves to, wherever the dashboard is', function () {
    config(['studio.server_ips' => [], 'studio.dashboard_host' => 'panel.other.test']);
    tableDns(['panel.other.test' => ['198.51.100.7'], 'studio.dev.example.test' => ['203.0.113.10'], 'client.test' => ['198.51.100.7']]);

    $dns = app(DomainDns::class);

    expect($dns->serverAddresses())->toBe(['198.51.100.7'])
        ->and($dns->pointsHere('client.test'))->toBeTrue()
        ->and($dns->pointsHere('studio.dev.example.test'))->toBeFalse()
        ->and($dns->pointsHere('nowhere.test'))->toBeFalse();
});

test('the realtime sockets are asked at the dashboard\'s host of now, not at the one the assets were built with', function () {
    config(['broadcasting.connections.reverb.options.host' => 'panel.other.test']);

    $this->get(route('login'))->assertOk()->assertSee('<meta name="reverb-host" content="panel.other.test" />', false);
});

test('before the dashboard moves, Studio says whether the host is free', function () {
    $project = Project::factory()->create(['slug' => 'shop', 'site_host' => 'staging.client.test']);
    Workspace::factory()->create(['project_id' => $project->id, 'app_url' => 'https://maria-shop.dev.example.test']);

    $this->artisan('studio:move-dashboard', ['host' => 'panel.agency.test', '--check' => true])->assertSuccessful();
    $this->artisan('studio:move-dashboard', ['host' => 'shop.dev.example.test', '--check' => true])
        ->expectsOutputToContain('shop.dev.example.test is the address of the site of shop')->assertFailed();
    $this->artisan('studio:move-dashboard', ['host' => 'staging.client.test', '--check' => true])->assertFailed();
    $this->artisan('studio:move-dashboard', ['host' => 'maria-shop.dev.example.test', '--check' => true])
        ->expectsOutputToContain('a preview of shop')->assertFailed();
    $this->artisan('studio:move-dashboard', ['host' => 'not a host', '--check' => true])->assertFailed();
    $this->artisan('studio:move-dashboard', ['host' => 'panel.agency.test'])->assertFailed();
});

test('once the dashboard moved, the push webhooks are registered again at its new address', function () {
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    Project::factory()->create(['slug' => 'shop', 'repo_url' => 'https://github.com/agency/shop.git', 'deploy_user_id' => $admin->id, 'webhook_id' => '111', 'webhook_secret' => 'secret']);

    // Studio's configuration still says the old address: nothing is asked of the git host
    Http::preventStrayRequests();
    $this->artisan('studio:move-dashboard', ['host' => 'panel.agency.test', '--webhooks' => true])
        ->expectsOutputToContain('Studio still runs at studio.dev.example.test')->assertFailed();

    config(['studio.dashboard_host' => 'panel.agency.test', 'app.url' => 'https://panel.agency.test']);
    url()->forceRootUrl('https://panel.agency.test');
    Http::fake([
        'https://api.github.com/repos/agency/shop/hooks/111' => Http::response('', 204),
        'https://api.github.com/repos/agency/shop/hooks' => Http::response(['id' => 222], 201),
    ]);

    $this->artisan('studio:move-dashboard', ['host' => 'panel.agency.test', '--webhooks' => true])->assertSuccessful();

    expect(Project::query()->where('slug', 'shop')->value('webhook_id'))->toBe('222');
    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request['config']['url'], '://panel.agency.test/api/git/webhook/shop'));
});

test('a project cannot take the dashboard\'s own address as its public address', function () {
    Queue::fake();
    config(['studio.dashboard_host' => 'panel.client.test']);
    $domain = Domain::query()->create([
        'name' => 'client.test', 'wildcard' => true, 'status' => DomainStatus::Verified, 'verified_at' => now(),
        'records' => ['expected' => ['203.0.113.10'], 'name' => ['203.0.113.10'], 'wildcard' => ['203.0.113.10']],
    ]);
    $project = Project::factory()->create(['slug' => 'shop']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Settings::class, ['project' => $project, 'tab' => 'server'])
        ->set('site_domain', $domain->uuid)->set('site_label', 'panel')->call('saveSettings')
        ->assertHasErrors('site_label')
        ->set('site_label', 'staging')->call('saveSettings')
        ->assertHasNoErrors();

    expect($project->fresh()->site_host)->toBe('staging.client.test');
});

test('the System page shows the domain, the dashboard\'s address and what can be done with them', function () {
    Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
        ->assertSee('dev.example.test')
        ->assertSee('studio.dev.example.test')
        ->assertSee('Move to another domain…')
        ->assertSee('Change its address…')
        ->assertDontSee('Back to studio.dev.example.test')
        ->assertSee('sudo studio-domain status');

    config(['studio.dashboard_host' => 'panel.other.test']);

    Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
        ->assertSee('panel.other.test')
        ->assertSee('Back to studio.dev.example.test')
        ->assertSee('Public: https://panel.other.test shows its sign-in page');
});

test('moving the domain, the dashboard or a certificate asks for the password again', function () {
    session()->forget('auth.password_confirmed_at');
    tableDns(['*.agency.test' => ['203.0.113.10']]);

    Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
        ->call('askDomain')->assertRedirect(route('password.confirm'))
        ->call('askDashboard')->assertRedirect(route('password.confirm'))
        ->set('newDomain', 'agency.test')->call('changeDomain')->assertRedirect(route('password.confirm'))
        ->set('newDashboard', 'panel.agency.test')->call('moveDashboard')->assertRedirect(route('password.confirm'))
        ->call('renewCertificate', 'shop.dev.example.test')->assertRedirect(route('password.confirm'));

    expect(domainHelperCalls($this->log))->toBe([])
        ->and(session('url.intended'))->toBe(route('admin.system').'#domain');
});

test('only an administrator reaches them', function () {
    Livewire::actingAs(User::factory()->create())->test(System::class)->assertForbidden();
});

test('Studio moves to a domain whose wildcard points here, through the helper', function () {
    tableDns(['*.agency.test' => ['203.0.113.10'], '*.elsewhere.test' => ['198.51.100.7']]);
    Domain::query()->create(['name' => 'client.test', 'wildcard' => true, 'status' => DomainStatus::Pending]);
    $admin = User::factory()->admin()->create();

    $page = Livewire::actingAs($admin)->test(System::class);

    $page->set('newDomain', 'https://agency.test')->call('changeDomain')->assertHasErrors('newDomain');
    $page->set('newDomain', 'dev.example.test')->call('changeDomain')->assertHasErrors('newDomain')->assertSee('Studio is on dev.example.test already.');
    $page->set('newDomain', 'client.test')->call('changeDomain')->assertHasErrors('newDomain')->assertSee('one of the clients\' domains');
    $page->set('newDomain', 'elsewhere.test')->call('changeDomain')->assertHasErrors('newDomain')->assertSee('*.elsewhere.test does not point at this server yet (203.0.113.10)');
    $page->set('newDomain', 'nowhere.test')->call('changeDomain')->assertHasErrors('newDomain');
    expect(domainHelperCalls($this->log))->toBe([]);

    $page->set('newDomain', ' Agency.Test ')->call('changeDomain')
        ->assertHasNoErrors()
        ->assertSet('newDomain', 'agency.test')
        ->assertDispatched('domain-task-started');

    expect(domainHelperCalls($this->log))->toBe([['command' => 'domain-start', 'input' => ['action' => 'change', 'target' => 'agency.test']]])
        ->and(AuditLog::query()->where('event', 'settings.domain-change-requested')->value('properties'))->toMatchArray(['from' => 'dev.example.test', 'to' => 'agency.test']);
});

test('a dashboard at an address of its own elsewhere must still answer when the domain moves', function () {
    config(['studio.dashboard_host' => 'panel.other.test']);
    tableDns(['*.agency.test' => ['203.0.113.10']]);

    // the wildcard points here, the dashboard's own record no longer does: Studio would be unreachable
    Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
        ->set('newDomain', 'agency.test')->call('changeDomain')
        ->assertHasErrors('newDomain')->assertSee('panel.other.test must answer here too.');

    tableDns(['*.agency.test' => ['203.0.113.10'], 'panel.other.test' => ['203.0.113.10']]);

    Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
        ->set('newDomain', 'agency.test')->call('changeDomain')->assertHasNoErrors();
});

test('the dashboard alone moves to a free host that points here, and back to studio.<domain>', function () {
    tableDns(['panel.agency.test' => ['203.0.113.10'], 'away.agency.test' => ['198.51.100.7'], '*.dev.example.test' => ['203.0.113.10']]);
    Project::factory()->create(['slug' => 'shop']);
    $admin = User::factory()->admin()->create();

    $page = Livewire::actingAs($admin)->test(System::class);

    $page->set('newDashboard', 'panel')->call('moveDashboard')->assertHasErrors('newDashboard');
    $page->set('newDashboard', 'studio.dev.example.test')->call('moveDashboard')->assertHasErrors('newDashboard')->assertSee('The dashboard is at studio.dev.example.test already.');
    $page->set('newDashboard', 'shop.dev.example.test')->call('moveDashboard')->assertHasErrors('newDashboard')->assertSee('is the address of a project\'s site or of a preview');
    $page->set('newDashboard', 'away.agency.test')->call('moveDashboard')->assertHasErrors('newDashboard')->assertSee('away.agency.test does not point at this server yet');
    expect(domainHelperCalls($this->log))->toBe([]);

    $page->set('newDashboard', 'Panel.Agency.test')->call('moveDashboard')->assertHasNoErrors()->assertDispatched('domain-task-started');

    config(['studio.dashboard_host' => 'panel.agency.test']);
    Livewire::actingAs($admin)->test(System::class)->call('resetDashboard')->assertHasNoErrors();

    expect(domainHelperCalls($this->log))->toBe([
        ['command' => 'domain-start', 'input' => ['action' => 'dashboard', 'target' => 'panel.agency.test']],
        ['command' => 'domain-start', 'input' => ['action' => 'dashboard', 'target' => 'default']],
    ])->and(AuditLog::query()->where('event', 'settings.dashboard-move-requested')->count())->toBe(2);
});

test('the certificates Caddy keeps are listed, and a host Studio serves gets a new one on request', function () {
    fakeHelperEnv('FAKE_DOMAIN_CERTIFICATES', json_encode([
        ['host' => 'studio.dev.example.test', 'days' => 61, 'state' => 'ok', 'served' => true, 'expires_at' => '2027-02-12T10:00:00Z', 'issuer' => "Let's Encrypt"],
        ['host' => 'shop.dev.example.test', 'days' => 4, 'state' => 'late', 'served' => true, 'expires_at' => '2026-12-17T10:00:00Z', 'issuer' => "Let's Encrypt"],
        ['host' => 'old.dev.example.test', 'days' => -3, 'state' => 'expired', 'served' => false, 'expires_at' => '2026-12-10T10:00:00Z', 'issuer' => null],
    ]));

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
        ->assertSee('Reading the certificates…')
        ->call('loadCertificates')
        ->assertDontSee('Reading the certificates…')
        ->assertSeeInOrder(['studio.dev.example.test', 'dashboard', 'valid', '61 days left', 'shop.dev.example.test', 'late', '4 days left', 'old.dev.example.test', 'no longer served', 'expired 3 days ago'])
        ->assertSeeHtml("renewCertificate('shop.dev.example.test')")
        ->assertDontSeeHtml("renewCertificate('old.dev.example.test')");

    $page->call('renewCertificate', 'not a host')->assertHasErrors('certificates');
    $page->call('renewCertificate', 'Shop.dev.example.test')->assertHasNoErrors()->assertDispatched('domain-task-started');

    expect(array_slice(domainHelperCalls($this->log), -1))->toBe([['command' => 'domain-start', 'input' => ['action' => 'renew', 'target' => 'shop.dev.example.test']]])
        ->and(AuditLog::query()->where('event', 'settings.certificate-renewal-requested')->value('properties'))->toMatchArray(['host' => 'shop.dev.example.test']);
});

test('what the helper refuses is said where it was asked', function () {
    tableDns(['*.agency.test' => ['203.0.113.10'], 'panel.agency.test' => ['203.0.113.10']]);
    fakeHelperEnv('FAKE_DOMAIN_START_FAIL', '1');
    fakeHelperEnv('FAKE_DOMAIN_CERTIFICATES_FAIL', '1');

    Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
        ->set('newDomain', 'agency.test')->call('changeDomain')->assertHasErrors('newDomain')->assertSee('an update is running')
        ->set('newDashboard', 'panel.agency.test')->call('moveDashboard')->assertHasErrors('newDashboard')
        ->call('renewCertificate', 'shop.dev.example.test')->assertHasErrors('certificates')
        ->assertNotDispatched('domain-task-started')
        ->call('loadCertificates')->assertSee('the certificates could not be read');
});

test('a local installation has no server to ask', function () {
    config(['studio.driver' => 'local']);
    tableDns(['*.agency.test' => ['203.0.113.10']]);

    Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
        ->assertSee('The certificates are the server\'s.')
        ->set('newDomain', 'agency.test')->call('changeDomain')->assertHasErrors('newDomain')
        ->call('loadCertificates')->assertSet('certificateList', []);

    expect(domainHelperCalls($this->log))->toBe([]);
});

test('a move under way says where Studio goes, and one that failed says why', function () {
    file_put_contents($this->state, json_encode(['action' => 'change', 'target' => 'agency.test', 'status' => 'running', 'message' => null, 'started_at' => now()->toIso8601String(), 'finished_at' => null]));
    file_put_contents($this->taskLog, "\e[1;36m==> DNS of agency.test\e[0m\n    ✓ *.agency.test and studio.agency.test point at 203.0.113.10\n\n\e[1;36m==> Maintenance\e[0m\n");
    $admin = User::factory()->admin()->create();

    expect(app(StudioDomain::class)->running())->toBeTrue()
        ->and(app(StudioDomain::class)->state()['log'])->toBe(['==> DNS of agency.test', '    ✓ *.agency.test and studio.agency.test point at 203.0.113.10', '==> Maintenance']);

    Livewire::actingAs($admin)->test(System::class)
        ->assertSee('Studio is moving to agency.test…')
        ->assertSeeHtml('href="https://studio.agency.test/admin/system#domain"')
        ->assertSee('If a step fails everything is put back');

    $this->actingAs($admin)->getJson(route('admin.system.status'))->assertOk()
        ->assertJsonPath('domain.status', 'running')
        ->assertJsonPath('domain.log.2', '==> Maintenance');

    file_put_contents($this->state, json_encode(['action' => 'dashboard', 'target' => 'panel.agency.test', 'status' => 'failed', 'message' => 'the new Caddyfile did not validate', 'started_at' => now()->toIso8601String(), 'finished_at' => now()->toIso8601String()]));
    file_put_contents($this->taskLog, "ERROR: the new Caddyfile did not validate\n    ! Studio is on studio.dev.example.test again\n");

    Livewire::actingAs($admin)->test(System::class)
        ->assertSee('The dashboard did not move to panel.agency.test')
        ->assertSee('the new Caddyfile did not validate')
        ->assertSee('Studio is on studio.dev.example.test again')
        ->assertDontSee('is moving to');

    // everything was put back: after a week it is no longer said
    file_put_contents($this->state, json_encode(['action' => 'dashboard', 'target' => 'panel.agency.test', 'status' => 'failed', 'message' => 'the new Caddyfile did not validate', 'finished_at' => now()->subDays(8)->toIso8601String()]));

    Livewire::actingAs($admin)->test(System::class)->assertDontSee('The dashboard did not move to panel.agency.test');

    // a certificate moves nothing: no address to open
    file_put_contents($this->state, json_encode(['action' => 'renew', 'target' => 'shop.dev.example.test', 'status' => 'running', 'started_at' => now()->toIso8601String(), 'finished_at' => null]));

    Livewire::actingAs($admin)->test(System::class)
        ->assertSee('A new certificate for shop.dev.example.test…')
        ->assertDontSee('This address stops answering as Studio');
});
