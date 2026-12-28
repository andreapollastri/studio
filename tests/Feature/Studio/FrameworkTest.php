<?php

use App\Bridge\BridgeClient;
use App\Claude\AllowRules;
use App\Databases\ConnectionString;
use App\Databases\PaneDatabases;
use App\Enums\Framework;
use App\Enums\SiteStatus;
use App\Jobs\ConfigureProjectSite;
use App\Jobs\ProvisionProjectSite;
use App\Livewire\Admin\Projects;
use App\Livewire\Projects\Settings as ProjectSettings;
use App\Livewire\Studio\SidePane;
use App\Models\Conversation;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Server\ProjectSites;
use App\Workspaces\WorkspaceManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->log = tempnam(sys_get_temp_dir(), 'studio-admin-');
    $_ENV['FAKE_STUDIO_ADMIN_LOG'] = $_SERVER['FAKE_STUDIO_ADMIN_LOG'] = $this->log;
    config([
        'studio.driver' => 'native',
        'studio.domain' => 'dev.example.test',
        'studio.native.helper' => base_path('tests/fixtures/fake-studio-admin'),
        'studio.native.sudo' => false,
    ]);
    // what the helper was asked: [command and arguments, its input]
    $this->asked = fn (string $command): array => collect(file($this->log))->filter(fn (string $line) => str_starts_with($line, $command.' '))
        ->map(fn (string $line) => json_decode(substr($line, (int) strpos($line, '{')), true))->values()->all();
});

afterEach(function () {
    unset($_ENV['FAKE_STUDIO_ADMIN_LOG'], $_SERVER['FAKE_STUDIO_ADMIN_LOG'], $_ENV['FAKE_STACK'], $_SERVER['FAKE_STACK']);
    @unlink($this->log);
});

test('a site that went online with its migrations failed says so, until a deploy goes through', function () {
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    $project = Project::factory()->create(['slug' => 'shop', 'webhook_id' => '1', 'deploy_user_id' => $admin->id]);
    Http::fake(['https://api.github.com/user' => Http::response(['login' => 'andrea'])]);
    $_ENV['FAKE_STACK'] = $_SERVER['FAKE_STACK'] = '"framework":"laravel","warning":"migrations failed: SQLSTATE[42S01]: Table orders already exists"';

    app(ProjectSites::class)->provision($project);

    expect($project->refresh()->site_status)->toBe(SiteStatus::Ready)
        ->and($project->last_error)->toContain('The site is online, but migrations failed')->toContain('Table orders already exists');
    Livewire::actingAs($admin)->test(Projects::class)->assertSee('Table orders already exists');

    $_ENV['FAKE_STACK'] = $_SERVER['FAKE_STACK'] = '"framework":"laravel"';
    app(ProjectSites::class)->deploy($project);

    expect($project->refresh()->last_error)->toBeNull();
});

test('a project whose kind nobody said gets it from the repository, with the folder served and the administrator of WordPress', function () {
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    $project = Project::factory()->create(['slug' => 'blog', 'framework' => null, 'webhook_id' => '1', 'deploy_user_id' => $admin->id]);
    Http::fake(['https://api.github.com/user' => Http::response(['login' => 'andrea'])]);
    $_ENV['FAKE_STACK'] = $_SERVER['FAKE_STACK'] = '"framework":"wordpress","public_dir":"web","admin_user":"studio","admin_password":"s3cret-wp"';

    app(ProjectSites::class)->provision($project);
    $project->refresh();

    expect(($this->asked)('project-create')[0])->toMatchArray(['framework' => '', 'public_dir' => '', 'db_engine' => 'mariadb', 'admin_password' => ''])
        ->and($project->site_status)->toBe(SiteStatus::Ready)
        ->and($project->framework)->toBe(Framework::WordPress)
        ->and($project->public_dir)->toBeNull()
        ->and($project->webRoot())->toBe('web')
        ->and($project->admin_password)->toBe('s3cret-wp')
        ->and($project->getRawOriginal('admin_password'))->not->toContain('s3cret-wp')
        // Larapilot is a Laravel package: no dashboard to link to
        ->and($project->dashboardUrl())->toBeNull()
        ->and($project->siteUrl())->toBe('https://blog.dev.example.test');

    // the next deploy says what is known by now, and what a site with a committed .env needs again
    unset($_ENV['FAKE_STACK'], $_SERVER['FAKE_STACK']);
    app(ProjectSites::class)->deploy($project);
    expect(($this->asked)('project-deploy')[0])->toMatchArray(['framework' => 'wordpress', 'site_host' => 'blog.dev.example.test', 'db_engine' => 'mariadb', 'admin_password' => 's3cret-wp']);
});

test('what an administrator chose stays, whatever the repository looks like', function () {
    $project = Project::factory()->make(['framework' => Framework::Php, 'public_dir' => 'www'])
        ->learn(['framework' => 'wordpress', 'public_dir' => 'www']);

    expect($project->framework)->toBe(Framework::Php)->and($project->webRoot())->toBe('www');
});

test('a workspace and its sandboxes are built as what the project is made with', function () {
    $user = User::factory()->withGit('github_pat_maria')->create(['handle' => 'maria']);
    $project = Project::factory()->online()->create(['slug' => 'api', 'framework' => Framework::Symfony, 'settings' => ['commands' => ['release' => "php bin/console app:warm\r\nphp bin/console app:index", 'schedule' => 'php bin/console app:tick', 'worker' => '']]]);
    $project->members()->attach($user, ['role' => 'dev']);
    Http::fake();

    $workspace = app(WorkspaceManager::class)->forUser($project, $user);
    app(WorkspaceManager::class)->driverFor($workspace)->provision($workspace);

    expect(($this->asked)('workspace-create')[0])->toMatchArray([
        'framework' => 'symfony', 'public_dir' => '', 'db_engine' => 'mariadb',
        'release' => "php bin/console app:warm\nphp bin/console app:index", 'schedule_command' => 'php bin/console app:tick', 'worker_command' => '',
    ]);
});

test('a new project starts from Symfony, WordPress or a plain PHP app as well as from Laravel', function (string $framework, string $says) {
    Queue::fake();
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    Http::fake([
        'https://api.github.com/user/orgs*' => Http::response([]),
        'https://api.github.com/user/repos' => Http::response(['full_name' => 'andrea/fresh', 'clone_url' => 'https://github.com/andrea/fresh.git', 'html_url' => 'https://github.com/andrea/fresh', 'default_branch' => 'main'], 201),
        'https://api.github.com/user' => Http::response(['login' => 'andrea']),
    ]);

    Livewire::actingAs($admin)->test(Projects::class)->call('create')
        ->set('source', 'new')
        ->assertSet('framework', 'laravel')
        ->set('framework', $framework)
        ->assertSee($says)
        ->set('name', 'Fresh')
        ->set('new_name', 'fresh')
        ->call('save')
        ->assertHasNoErrors();

    $project = Project::query()->where('name', 'Fresh')->sole();
    expect($project->framework)->toBe(Framework::from($framework))->and($project->needsBootstrap())->toBeTrue();
    Queue::assertPushed(ProvisionProjectSite::class);

    app(ProjectSites::class)->provision($project);
    expect(($this->asked)('project-bootstrap')[0]['framework'])->toBe($framework);
})->with([['symfony', 'its webapp pack'], ['wordpress', 'Bedrock'], ['php', 'no framework']]);

test('an existing repository speaks for itself, and WordPress takes MariaDB with it', function () {
    Queue::fake();
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    Http::fake();

    $form = Livewire::actingAs($admin)->test(Projects::class)->call('create')
        ->assertSet('framework', '')
        ->set('name', 'Blog')
        ->set('repo_url', 'https://github.com/agency/blog.git')
        ->set('db_engine', 'pgsql')
        ->set('framework', 'wordpress')
        ->assertSet('db_engine', 'mariadb')
        ->set('db_engine', 'pgsql')
        ->set('public_dir', '../etc')
        ->call('save')
        ->assertHasErrors(['db_engine', 'public_dir']);

    $form->set('db_engine', 'mariadb')->set('public_dir', '/web/')->call('save')->assertHasNoErrors();
    expect(Project::query()->where('name', 'Blog')->sole())->framework->toBe(Framework::WordPress)->public_dir->toBe('web');

    $form->call('create')->assertSet('framework', '')->assertSet('public_dir', '')
        ->set('name', 'Any')->set('repo_url', 'https://github.com/agency/any.git')->call('save')->assertHasNoErrors();
    expect(Project::query()->where('name', 'Any')->sole()->framework)->toBeNull();
});

test('the settings change the kind, the folder and the commands, and the server follows', function () {
    Queue::fake();
    $admin = User::factory()->admin()->withGit('github_pat_admin', attributes: ['login' => 'andrea'])->create(['handle' => 'andrea']);
    $project = Project::factory()->online()->create(['repo_url' => 'https://github.com/agency/tool.git', 'framework' => Framework::Php, 'php_version' => '8.6', 'deploy_user_id' => $admin->id, 'git_account_id' => $admin->gitAccounts()->sole()->id]);

    $page = Livewire::actingAs($admin)->test(ProjectSettings::class, ['project' => $project])
        ->assertSet('framework', 'php')
        ->set('public_dir', ' ./htdocs/ ')
        ->call('saveGeneral')
        ->assertHasNoErrors()
        ->assertSet('public_dir', 'htdocs');
    expect($project->fresh()->public_dir)->toBe('htdocs');
    Queue::assertPushed(ConfigureProjectSite::class, 1);

    // a name alone is nothing the server needs to know
    $page->set('name', 'Another name')->call('saveGeneral')->assertHasNoErrors();
    Queue::assertPushed(ConfigureProjectSite::class, 1);

    $page->set('release_command', "composer build\n")->set('worker_command', 'php worker.php')->call('saveSettings')->assertHasNoErrors();
    expect($project->fresh()->serviceInput())->toMatchArray(['release' => 'composer build', 'schedule_command' => '', 'worker_command' => 'php worker.php', 'public_dir' => 'htdocs']);
    Queue::assertPushed(ConfigureProjectSite::class, 2);
});

test('the Server tab speaks of what the project has', function (Framework $framework, array $sees, array $not) {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->online()->create(['framework' => $framework]);

    $page = Livewire::actingAs($admin)->test(ProjectSettings::class, ['project' => $project])->set('tab', 'server')->assertSee('Commands of the project');
    foreach ($sees as $text) {
        $page->assertSee($text);
    }
    foreach ($not as $text) {
        $page->assertDontSee($text);
    }
})->with([
    'Laravel' => [Framework::Laravel, ['Horizon', 'schedule:run'], ['WP-Cron', 'Messenger']],
    'Symfony' => [Framework::Symfony, ['Messenger transports', 'scheduler_default'], ['Horizon', 'WP-Cron', '/larapilot']],
    'WordPress' => [Framework::WordPress, ['WP-Cron on time'], ['Horizon', 'Queues', '/larapilot']],
    'PHP' => [Framework::Php, ['Every minute', 'Always running'], ['Horizon', 'schedule:run', '/larapilot']],
]);

test('the administrator of a WordPress Studio installed is in the settings, for administrators alone', function () {
    $project = Project::factory()->online()->create(['framework' => Framework::WordPress, 'admin_password' => 's3cret-wp']);

    Livewire::actingAs(User::factory()->admin()->create())->test(ProjectSettings::class, ['project' => $project])
        ->assertSee('WordPress administrator')->assertSeeHtml('s3cret-wp');
    // and nowhere a project is written as JSON, nor in the audit log
    expect($project->toArray())->not->toHaveKeys(['admin_password', 'webhook_secret', 'larapilot_api_token']);
});

test('the terminal shortcuts and what runs without asking are those of the framework', function () {
    $user = User::factory()->create(['handle' => 'maria']);
    $project = Project::factory()->online()->create(['framework' => Framework::WordPress]);
    $project->members()->attach($user, ['role' => 'dev']);

    expect(AllowRules::forRole($user, $project))->toContain('Bash(wp plugin list:*)', 'Bash(vendor/bin/phpunit:*)')->not->toContain('Bash(php artisan test:*)')
        ->and(AllowRules::forRole($user, Project::factory()->make(['framework' => Framework::Symfony])))->toContain('Bash(php bin/console lint:twig:*)', 'Bash(bin/console lint:twig:*)');

    foreach (Framework::cases() as $framework) {
        expect(config('studio.frameworks.'.$framework->value.'.terminal'))->not->toBeEmpty();
    }

    $workspace = Workspace::factory()->running()->create(['project_id' => $project->id, 'user_id' => $user->id]);
    Http::fake();
    Livewire::actingAs($user)->test(SidePane::class, ['workspace' => $workspace])->set('tab', 'terminal')
        ->assertViewHas('shortcuts', fn (array $shortcuts) => in_array('wp core update-db', array_column($shortcuts, 'command'), true));
});

test('"Always allow" keeps the command, not the program', function (string $command, string $rule) {
    expect(AllowRules::forCommand($command))->toBe($rule);
})->with([
    ['php bin/console make:entity Order', 'Bash(php bin/console make:entity:*)'],
    ['bin/console cache:warmup', 'Bash(bin/console cache:warmup:*)'],
    ['wp plugin activate woocommerce', 'Bash(wp plugin activate:*)'],
    // an option in the way would allow any command after it: only what was asked
    ['wp --path=web plugin delete akismet', 'Bash(wp --path=web plugin delete akismet:*)'],
]);

test('the agent is told what the project is made with', function () {
    $project = Project::factory()->online()->create(['framework' => Framework::Symfony]);
    $workspace = Workspace::factory()->running()->create(['project_id' => $project->id, 'bridge_url' => 'http://bridge.test:4455']);
    $conversation = Conversation::factory()->forWorkspace($workspace)->create();
    Http::fake(['http://bridge.test:4455/*' => Http::response(['ok' => true, 'state' => 'running'])]);

    (new BridgeClient($workspace))->sendTurn($conversation, 'Hello');

    Http::assertSent(fn (Request $request) => ($request['stack'] ?? null) === ['framework' => 'symfony', 'public_dir' => 'public', 'env_file' => '.env.local']);
});

test('the Db tab reads the database from the settings each framework keeps', function (Framework $framework, string $file, string $content, string $driver) {
    $user = User::factory()->create(['handle' => 'maria']);
    $project = Project::factory()->online()->create(['framework' => $framework]);
    $project->members()->attach($user, ['role' => 'dev']);
    $workspace = Workspace::factory()->running()->create(['project_id' => $project->id, 'user_id' => $user->id, 'bridge_url' => 'http://bridge.test:4455']);
    Http::fake(['http://bridge.test:4455/files/read?path='.$file => Http::response(['path' => $file, 'binary' => false, 'content' => $content, 'hash' => 'x'])]);

    $connection = app(PaneDatabases::class)->workspace($workspace, $user);

    expect($connection->driver->value ?? $connection->driver)->toBe($driver)
        ->and($connection->database)->toBe('ws_maria_shop')
        ->and($connection->username)->toBe('ws_maria_shop')
        ->and($connection->password)->toBe('0123abcd');
})->with([
    'Symfony on MariaDB' => [Framework::Symfony, '.env.local', "APP_ENV=dev\nDATABASE_URL=\"mysql://ws_maria_shop:0123abcd@127.0.0.1:3306/ws_maria_shop?serverVersion=10.11.2-MariaDB&charset=utf8mb4\"\n", 'mariadb'],
    'Symfony on PostgreSQL' => [Framework::Symfony, '.env.local', "DATABASE_URL=\"postgresql://ws_maria_shop:0123abcd@127.0.0.1:5432/ws_maria_shop?serverVersion=16&charset=utf8\"\n", 'pgsql'],
    'WordPress' => [Framework::WordPress, '.env', "WP_ENV=development\nDB_NAME=ws_maria_shop\nDB_USER=ws_maria_shop\nDB_PASSWORD=0123abcd\nDB_HOST=127.0.0.1\n", 'mariadb'],
    'PHP' => [Framework::Php, '.env', "DB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=ws_maria_shop\nDB_USERNAME=ws_maria_shop\nDB_PASSWORD=0123abcd\n", 'mariadb'],
]);

test('a wp-config.php pasted as a connection is read', function () {
    $parsed = ConnectionString::parse(<<<'PHP'
        <?php
        // ** Database settings ** //
        define( 'DB_NAME', 'shop' );
        define('DB_USER', "shop_user");
        define( 'DB_PASSWORD', 'p@ss#1' );
        define( 'DB_HOST', 'db.acme.test:3307' );
        PHP);

    expect($parsed)->toMatchArray(['driver' => 'mysql', 'host' => 'db.acme.test', 'port' => 3307, 'username' => 'shop_user', 'password' => 'p@ss#1', 'database' => 'shop']);
});
