<?php

use App\Databases\Driver;
use App\Enums\Framework;
use App\Enums\SiteStatus;
use App\Livewire\Admin\Projects;
use App\Livewire\Projects\Settings;
use App\Livewire\Studio\Shell;
use App\Livewire\Studio\SidePane;
use App\Models\DatabaseConnection;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Server\ProjectSites;
use App\Workspaces\NativeDriver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

/** Symfony Process inherits $_ENV / $_SERVER, not putenv(): set both. */
function helperEnv(array $values): void
{
    foreach ($values as $key => $value) {
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
}

/** What the helper was given for a command: its JSON input. */
function helperInput(string $log, string $command): array
{
    $line = collect(explode("\n", (string) file_get_contents($log)))->first(fn (string $line) => str_starts_with($line, $command.' '));

    return (array) json_decode(substr((string) $line, (int) strpos((string) $line, '{')), true);
}

beforeEach(function () {
    config([
        'studio.driver' => 'native',
        'studio.domain' => 'dev.example.test',
        'studio.native.helper' => base_path('tests/fixtures/fake-studio-admin'),
        'studio.native.sudo' => false,
    ]);
    $this->log = tempnam(sys_get_temp_dir(), 'studio-admin-');
    helperEnv(['FAKE_STUDIO_ADMIN_LOG' => $this->log]);
});

afterEach(function () {
    foreach (['FAKE_STUDIO_ADMIN_LOG', 'FAKE_FRAMEWORK', 'FAKE_DASHBOARD'] as $key) {
        unset($_ENV[$key], $_SERVER[$key]);
    }
    @unlink($this->log);
});

test('an existing repository is recognised by the server, and its dashboard is Partitura\'s', function () {
    helperEnv(['FAKE_FRAMEWORK' => 'symfony']);
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    $project = Project::factory()->create(['slug' => 'shop', 'repo_url' => 'https://github.com/agency/shop.git', 'framework' => null, 'deploy_user_id' => $admin->id]);
    Http::fake([
        'https://api.github.com/user' => Http::response(['login' => 'andrea']),
        'https://api.github.com/repos/agency/shop/hooks' => Http::response(['id' => 1], 201),
    ]);

    app(ProjectSites::class)->provision($project);

    expect($project->refresh()->site_status)->toBe(SiteStatus::Ready)
        ->and($project->framework)->toBe(Framework::Symfony)
        ->and($project->dashboardUrl())->toBe('https://shop.dev.example.test/partitura');

    // the staging environment leaves the repository: the site runs as prod, without the dashboard
    helperEnv(['FAKE_DASHBOARD' => 'false']);
    app(ProjectSites::class)->deploy($project);

    expect($project->refresh()->framework)->toBe(Framework::Symfony)
        ->and($project->isOnline())->toBeTrue()
        ->and($project->dashboardUrl())->toBeNull()
        // the workers follow the code deployed: the helper needs to know which ones the project wants
        ->and(helperInput($this->log, 'project-deploy'))->toMatchArray(['scheduler' => '1', 'queues' => 'default', 'timezone' => 'UTC']);
});

test('a new repository is filled with the framework the administrator chose', function () {
    Queue::fake();
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    Http::fake([
        'https://api.github.com/user/orgs*' => Http::response([]),
        'https://api.github.com/user/repos' => Http::response(['full_name' => 'andrea/score', 'clone_url' => 'https://github.com/andrea/score.git', 'html_url' => 'https://github.com/andrea/score', 'default_branch' => 'main'], 201),
        'https://api.github.com/user' => Http::response(['login' => 'andrea']),
        'https://api.github.com/repos/andrea/score/hooks' => Http::response(['id' => 1], 201),
    ]);

    $form = Livewire::actingAs($admin)
        ->test(Projects::class)
        ->call('create')
        ->set('source', 'new')
        ->assertSet('framework', 'laravel')
        ->assertSeeInOrder(['Laravel with Larapilot', 'Symfony with Partitura', 'WordPress'])
        ->assertSee('Larapilot\'s GitHub integration is turned on')
        ->set('framework', 'symfony')
        ->assertSee('Symfony AI Mate and Partitura')
        ->assertSee('Partitura\'s GitHub integration is turned on')
        ->set('name', 'Score');

    $form->set('framework', 'django')->call('save')->assertHasErrors('framework');
    expect(Project::query()->count())->toBe(0);

    $form->set('framework', 'symfony')->call('save')->assertHasNoErrors()->assertSet('framework', '');

    $project = Project::query()->where('name', 'Score')->sole();
    expect($project->framework)->toBe(Framework::Symfony)->and($project->needsBootstrap())->toBeTrue();

    helperEnv(['FAKE_FRAMEWORK' => 'symfony']);
    app(ProjectSites::class)->provision($project);

    expect(helperInput($this->log, 'project-bootstrap')['framework'])->toBe('symfony')
        ->and($project->refresh()->site_status)->toBe(SiteStatus::Ready);
});

test('the framework chosen for a new repository says nothing about an existing one', function () {
    Queue::fake();
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    Http::fake(['https://api.github.com/user/orgs*' => Http::response([])]);

    Livewire::actingAs($admin)
        ->test(Projects::class)
        ->call('create')
        ->assertSee('the server reads both from the repository')
        ->set('source', 'new')
        ->set('framework', 'symfony')
        ->set('source', 'existing')
        ->set('name', 'Shop')
        ->set('repo_url', 'https://github.com/agency/shop.git')
        ->call('save')
        ->assertHasNoErrors();

    // the server reads it from the repository, and Studio learns it
    expect(Project::query()->where('name', 'Shop')->sole()->framework)->toBeNull();
});

test('the studio opens Partitura, or says why there is none', function () {
    $user = User::factory()->create();
    $project = Project::factory()->online()->symfony()->create(['slug' => 'score']);
    $project->syncMembers([$user->id => 'dev']);

    Livewire::actingAs($user)->test(Shell::class, ['project' => $project])
        ->assertSee('https://score.dev.example.test/partitura', false)
        ->assertSee('Partitura dashboard on score.dev.example.test')
        ->assertDontSee('larapilot');

    $project->update(['has_dashboard' => false]);

    Livewire::actingAs($user)->test(Shell::class, ['project' => $project])
        ->assertDontSee('https://score.dev.example.test/partitura', false)
        ->assertSee('The site has no Partitura dashboard')
        ->assertSee('https://score.dev.example.test', false);
});

test('its settings are Messenger\'s: no Horizon, Reverb or Pulse, even stored', function () {
    Queue::fake();
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->online()->symfony()->create(['settings' => ['features' => ['horizon' => true, 'reverb' => true, 'pulse' => true]]]);

    expect($project->features())->toBe(['scheduler' => true, 'queues' => ['default'], 'reverb' => false, 'horizon' => false, 'pulse' => false])
        ->and($project->serviceInput())->toMatchArray(['horizon' => '0', 'reverb' => '0', 'pulse' => '0']);

    Livewire::actingAs($admin)
        ->test(Settings::class, ['project' => $project])
        ->call('setTab', 'server')
        ->assertSee('messenger:consume')
        ->assertDontSee('Horizon')
        ->assertDontSee('Reverb')
        ->assertDontSee('php artisan')
        ->set('queues', 'async, exports')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->call('setTab', 'access')
        ->assertSee('/partitura')
        ->assertDontSee('/larapilot');

    expect($project->fresh()->features()['queues'])->toBe(['async', 'exports']);
});

test('the Terminal types Symfony\'s commands', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->running()->create(['user_id' => $user->id, 'project_id' => Project::factory()->symfony()]);

    Livewire::actingAs($user)
        ->test(SidePane::class, ['workspace' => $workspace])
        ->call('setTab', 'terminal')
        // a slash is escaped inside the click's JavaScript
        ->assertSee("type('php bin\\/console partitura:spec-list')", false)
        ->assertSee("type('php bin\\/phpunit')", false)
        ->assertDontSee('artisan');
});

test('the Db tab reads the workspace\'s database from .env.local', function () {
    $user = User::factory()->create();
    $project = Project::factory()->symfony()->create(['name' => 'Score', 'db_engine' => 'mariadb']);
    $project->syncMembers([$user->id => 'dev']);
    $workspace = Workspace::factory()->running()->create(['user_id' => $user->id, 'project_id' => $project->id]);
    Http::fake(fn (Request $request) => $request->url() === 'http://bridge.test:4455/files/read?path=.env.local'
        ? Http::response(['path' => '.env.local', 'binary' => false, 'hash' => 'e', 'content' => "APP_ENV=dev\nDATABASE_URL=\"mysql://ws_maria_score:s3cret@127.0.0.1:3306/ws_maria_score?serverVersion=10.11.14-MariaDB&charset=utf8mb4\"\nREDIS_URL=redis://127.0.0.1:6379\n"])
        : Http::response(['error' => 'unexpected '.$request->url()], 500));

    Livewire::actingAs($user)->test(SidePane::class, ['workspace' => $workspace])->call('setTab', 'db')->assertSet('dbError', null);

    $connection = DatabaseConnection::query()->where('managed', 'workspace:'.$workspace->id)->sole();
    expect($connection->driver)->toBe(Driver::Mariadb)
        ->and($connection->only(['host', 'port', 'username', 'password', 'database']))->toBe(['host' => '127.0.0.1', 'port' => 3306, 'username' => 'ws_maria_score', 'password' => 's3cret', 'database' => 'ws_maria_score']);
});

test('starting a workspace tells the helper the PHP of its workers', function () {
    $user = User::factory()->create(['handle' => 'maria']);
    $project = Project::factory()->symfony()->create(['slug' => 'score', 'php_version' => '8.6']);
    $workspace = Workspace::factory()->create(['project_id' => $project->id, 'user_id' => $user->id, 'driver' => 'native', 'path' => '/srv/studio/workspaces/maria/score']);

    app(NativeDriver::class)->start($workspace);

    expect(helperInput($this->log, 'workspace-start maria score'))->toMatchArray(['php_version' => '8.6', 'queues' => 'default', 'scheduler' => '1'])
        ->and(Str::contains((string) file_get_contents($this->log), 'workspace-create'))->toBeFalse();
});
