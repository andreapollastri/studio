<?php

namespace App\Infrastructure\Git\Forges;

use App\Infrastructure\Action;
use App\Infrastructure\Column;
use App\Infrastructure\ConnectorException;
use App\Infrastructure\Field;
use App\Infrastructure\Git\Forge;
use App\Infrastructure\Git\GitClient;
use App\Infrastructure\Git\Thread;
use App\Infrastructure\Outcome;
use App\Infrastructure\Section;
use Illuminate\Support\Str;

/**
 * Hub (https://hub.web.ap.it), the private git platform on a server of one's
 * own, with the person's access token: projects, repositories and, for each
 * one, pipelines with their logs, branches, commits, tags and, for who manages
 * it, the webhooks and the deploy tokens. Hub has no pull requests yet.
 */
final class Hub extends Forge
{
    /** The states of a pipeline, a job and a step: their mark in a text and their colour in a list. */
    private const STATES = [
        'queued' => ['…', 'zinc'], 'pending' => ['…', 'zinc'], 'running' => ['▶', 'blue'], 'passed' => ['✓', 'green'],
        'failed' => ['✗', 'red'], 'canceled' => ['–', 'zinc'], 'skipped' => ['–', 'zinc'],
    ];

    /** How much of what a step printed goes under a failed one, and in the window with every log. */
    private const LOG_TAIL = 40;

    private const LOG_LIMIT = 200_000;

    public function key(): string
    {
        return 'hub';
    }

    public function label(): string
    {
        return 'Hub';
    }

    public function description(): string
    {
        return __('Your projects on Hub and, for each repository, its pipelines with what every step printed, branches, commits, tags, webhooks and deploy tokens: create, run, read and revoke from Studio.');
    }

    public function icon(): string
    {
        return 'server-stack';
    }

    public function docs(): string
    {
        return 'https://hub.web.ap.it/docs/api/';
    }

    public function fields(): array
    {
        return [
            Field::text('url', __('Address'))->required()->placeholder('https://hub.example.com')->help(__('Where your Hub answers: there is no public one.')),
            Field::password('token', __('Access token'))->required()->placeholder('hub_pat_…')
                ->help(__('Of the level "Git and API": the same token clones, pushes and drives this page. See below.')),
        ];
    }

    public function client(array $credentials): GitClient
    {
        $url = self::instanceUrl($credentials['url'] ?? '');

        if ($url === '') {
            throw new ConnectorException(__('Say where your Hub is, like https://hub.example.com.'));
        }

        return new GitClient($url.'/api/v1', ['Authorization' => 'Bearer '.self::string($credentials, 'token')]);
    }

    public function verify(object $api): string
    {
        /** @var GitClient $api */
        return 'ok · '.(self::me($api)['name'] ?: '?');
    }

    public function host(array $credentials): string
    {
        $url = self::instanceUrl($credentials['url'] ?? '');

        return strtolower((string) parse_url($url, PHP_URL_HOST)).rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }

    public function gitUsername(string $login): string
    {
        // The token says who it is: Hub reads no user name.
        return 'studio';
    }

    public function identity(GitClient $api): array
    {
        $me = self::me($api);

        return ['login' => $me['email'], 'name' => $me['name'] ?: null, 'email' => $me['email'] ?: null];
    }

    public function sections(): array
    {
        return [
            $this->overview(),
            $this->repositories(),
            $this->projects(),
            $this->pipelines(),
            $this->branches(),
            $this->commits(),
            $this->tags(),
            $this->webhooks(),
            $this->deployTokens(),
        ];
    }

    /* ---------------------------------------------------------------- helpers */

    /** @return array{name: string, email: string} */
    private static function me(GitClient $api): array
    {
        try {
            $me = self::items($api->get('/user')['data'] ?? null);
        } catch (ConnectorException $e) {
            $me = $e->getCode() === 404 ? [] : throw $e;
        }

        // no such page, or a page of its own: something else answers there, or a Hub without the API
        if (! is_string($me['email'] ?? null)) {
            throw new ConnectorException(__('There is no Hub at :url, or it is older than its API.', ['url' => Str::beforeLast($api->baseUrl, '/api/v1')]));
        }

        return ['name' => (string) ($me['name'] ?? ''), 'email' => $me['email']];
    }

    /**
     * Every item of a list: Hub answers with all of it, or with a link to the next page.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private static function every(GitClient $api, string $path, array $query = [], int $maxPages = 5): array
    {
        /** @var list<array<string, mixed>> */
        return $api->all(
            $path,
            array_filter($query, fn ($value) => $value !== null && $value !== ''),
            fn (array $answer) => array_values(array_filter(self::items($answer['data'] ?? null), 'is_array')),
            fn (array $answer) => is_string($next = data_get($answer, 'links.next')) ? $next : null,
            $maxPages,
        );
    }

    public function repositorySection(): string
    {
        return 'repositories';
    }

    public function repository(GitClient $api, string $path): array
    {
        /** @var array<string, mixed> */
        return self::items($api->get(self::at($path))['data'] ?? null);
    }

    /** "project/repository" as a path of the API. */
    private static function at(mixed $repository, string $rest = ''): string
    {
        return '/repositories/'.implode('/', array_map('rawurlencode', explode('/', (string) $repository, 2))).$rest;
    }

    /** @return array<string, string> the projects where the person may create a repository */
    private static function managedProjects(GitClient $api): array
    {
        return collect(self::every($api, '/projects'))->filter(fn ($p) => data_get($p, 'can.manage') === true)
            ->mapWithKeys(fn ($p) => [(string) $p['slug'] => (string) ($p['name'] ?? $p['slug'])])->all();
    }

    /** @return array<string, string> */
    private static function branchOptions(GitClient $api, mixed $repository): array
    {
        return collect(self::every($api, self::at($repository, '/branches')))
            ->sortByDesc(fn ($b) => $b['default'] ?? false)
            ->mapWithKeys(fn ($b) => [(string) $b['name'] => (string) $b['name']])->all();
    }

    private static function short(mixed $sha): string
    {
        return substr((string) $sha, 0, 8);
    }

    private static function mark(mixed $status): string
    {
        return self::STATES[(string) $status][0] ?? '…';
    }

    /** @return array<string, string> */
    private static function colors(): array
    {
        return [...array_map(fn (array $state) => $state[1], self::STATES), '*' => 'zinc'];
    }

    private static function duration(mixed $seconds): string
    {
        return is_numeric($seconds) ? ((int) $seconds >= 60 ? intdiv((int) $seconds, 60).'m ' : '').((int) $seconds % 60).'s' : '';
    }

    /* ---------------------------------------------------------------- overview */

    private function overview(): Section
    {
        return Section::info('overview', __('Overview'), function (GitClient $api) {
            $me = self::me($api);
            $repositories = collect(self::every($api, '/repositories'));
            $latest = $repositories->whereNotNull('pushed_at')->sortByDesc('pushed_at')->take(5);

            return [
                __('Pushed to last') => $latest->mapWithKeys(fn ($r) => [(string) $r['full_name'] => Thread::when($r['pushed_at'])])->all(),
                __('Their last pipelines') => $latest->mapWithKeys(function ($r) use ($api) {
                    $run = self::every($api, self::at($r['full_name'], '/pipelines'), ['per_page' => 1], 1)[0] ?? null;

                    return $run === null ? [] : [(string) $r['full_name'] => self::mark($run['status']).' '.$run['status'].' · #'.$run['number'].' · '.$run['ref']];
                })->all(),
                __('Account') => [
                    __('Signed in as') => $me['name'] ?: $me['email'],
                    __('E-mail') => $me['email'],
                    __('Projects') => $repositories->pluck('project')->unique()->count(),
                    __('Repositories') => $repositories->count(),
                ],
            ];
        })->icon('home')->description(__('What moved last in the repositories your token reaches.'));
    }

    /* ---------------------------------------------------------------- projects */

    private function projects(): Section
    {
        return Section::make('projects', __('Projects'))
            ->icon('folder')
            ->id('slug')
            ->list(fn (GitClient $api) => self::every($api, '/projects'))
            ->columns([
                Column::make('name', __('Project'))->link('html_url'),
                Column::make('description', __('Description')),
                Column::make('stack', __('Stack'))->badge(),
                Column::make('role', __('My role'))->badge(['owner' => 'green', 'maintainer' => 'green', 'developer' => 'blue', '*' => 'zinc']),
                Column::make('repositories_count', __('Repositories')),
                Column::make('members_count', __('Members')),
                Column::make('created_at', __('Created'))->date(),
            ])
            ->create(__('New project'), [
                Field::text('name', __('Name'))->required()->rules(['max:80']),
                Field::text('description', __('Description')),
                Field::select('stack', __('Stack'), ['laravel' => 'Laravel', 'symfony' => 'Symfony', 'wordpress' => 'WordPress', 'package' => __('Composer package'), 'other' => __('Other PHP')])->required()->default('laravel'),
            ], function (GitClient $api, array $row, array $data) {
                $project = self::items($api->post('/projects', array_filter($data, fn ($v) => $v !== null))['data'] ?? null);

                return Outcome::show(__('Project :name', ['name' => $project['name'] ?? $data['name']]), (string) ($project['html_url'] ?? ''), __('Project created. You are its owner: add its people on Hub.'));
            });
    }

    /* ---------------------------------------------------------------- repositories */

    private function repositories(): Section
    {
        $scope = fn (array $row) => ['repository' => $row['full_name'], 'repo_name' => $row['full_name'], 'default_branch' => $row['default_branch'] ?? ''];
        $manages = fn (array $row) => data_get($row, 'can.manage') === true;
        $clone = fn (array $row) => ['https' => $row['clone_url'] ?? null, 'ssh' => $row['ssh_url'] ?? null];

        return Section::make('repositories', __('Repositories'))
            ->icon('code-bracket-square')
            ->id('full_name')
            ->list(fn (GitClient $api) => collect(self::every($api, '/repositories'))->sortByDesc('pushed_at')->values()->all())
            ->columns([
                Column::make('full_name', __('Repository'))->link('html_url'),
                Column::make('role', __('My role'))->badge(['owner' => 'green', 'maintainer' => 'green', 'developer' => 'blue', '*' => 'zinc']),
                Column::make('pushed_at', __('Last push'))->date(),
            ])
            ->create(__('New repository'), [
                Field::select('project', __('Project'), fn (GitClient $api) => self::managedProjects($api))->required()->help(__('The ones you own or maintain.')),
                Field::text('name', __('Name'))->required()->rules(['max:60']),
                Field::text('description', __('Description')),
                Field::checkbox('readme', __('Start with a README'))->default(true),
            ], function (GitClient $api, array $row, array $data) use ($clone) {
                $repository = self::items($api->post('/projects/'.rawurlencode((string) $data['project']).'/repositories', array_filter([
                    'name' => $data['name'], 'description' => $data['description'], 'readme' => (bool) $data['readme'],
                ], fn ($v) => $v !== null))['data'] ?? null);

                return Outcome::show(__('Repository :name', ['name' => $repository['full_name'] ?? $data['name']]), ['web' => $repository['html_url'] ?? null, ...$clone($repository)], __('Repository created.'));
            })
            ->actions([
                Action::make('pipelines', __('Pipelines'))->icon('play-circle')->opens('pipelines', $scope),
                Action::make('branches', __('Branches'))->icon('git-branch')->opens('branches', $scope),
                Action::make('commits', __('Commits'))->icon('clock')->opens('commits', $scope),
                Action::make('tags', __('Tags'))->icon('tag')->opens('tags', $scope),
                Action::make('webhooks', __('Webhooks'))->icon('bolt')->when($manages)->opens('webhooks', $scope),
                Action::make('deploy-tokens', __('Deploy tokens'))->icon('key')->when($manages)->opens('deploy-tokens', $scope),
                Action::make('clone', __('Clone addresses'))->icon('clipboard')->run(fn (GitClient $api, array $row) => Outcome::show((string) $row['full_name'], $clone($row))),
            ]);
    }

    /* ---------------------------------------------------------------- pipelines */

    private function pipelines(): Section
    {
        $open = fn (array $row) => in_array($row['status'] ?? '', ['queued', 'running'], true) && ! ($row['canceling'] ?? false);
        $run = fn (GitClient $api, array $row, array $scope) => self::items($api->get(self::at($scope['repository'], '/pipelines/'.$row['number']))['data'] ?? null);

        return Section::make('pipelines', __('Pipelines'))
            ->icon('play-circle')
            ->id('number')
            ->childOf('repositories', 'repo_name')
            ->filters([Field::select('ref', __('Branch'), fn (GitClient $api, array $scope) => self::branchOptions($api, $scope['repository']))])
            ->list(fn (GitClient $api, array $scope) => self::every($api, self::at($scope['repository'], '/pipelines'), ['ref' => $scope['ref'] ?? null, 'per_page' => 50], 1))
            ->columns([
                Column::make('number', __('Run'))->mono()->using(fn ($row) => '#'.$row['number'])->link('html_url'),
                Column::make('subject', __('Commit'))->using(fn ($row) => trim(self::short($row['commit'] ?? '').' '.($row['subject'] ?? ''))),
                Column::make('ref', __('Branch'))->mono(),
                Column::make('trigger', __('Trigger'))->using(fn ($row) => trim(($row['trigger'] ?? '').' · '.($row['started_by'] ?? ''), ' ·')),
                Column::make('status', __('Status'))->badge(self::colors()),
                Column::make('duration', __('Duration'))->using(fn ($row) => self::duration($row['duration'] ?? null)),
                Column::make('created_at', __('When'))->date(),
            ])
            ->toolbar([
                Action::make('run', __('Run a pipeline'))->icon('play')->primary()->fields([
                    Field::select('branch', __('Branch'), fn (GitClient $api, array $scope) => self::branchOptions($api, $scope['repository']))->required(),
                ])->run(fn (GitClient $api, array $row, array $data, array $scope) => tap(__('Pipeline started.'), fn () => $api->post(self::at($scope['repository'], '/pipelines'), ['branch' => $data['branch']]))),
            ])
            ->actions([
                Action::make('jobs', __('Jobs'))->icon('eye')->run(function (GitClient $api, array $row, array $data, array $scope) use ($run) {
                    $detail = $run($api, $row, $scope);
                    $text = is_string($detail['error'] ?? null) && $detail['error'] !== '' ? $detail['error']."\n\n" : '';

                    foreach (self::items($detail['jobs'] ?? null) as $job) {
                        $text .= self::mark($job['status'] ?? null).' '.$job['stage'].(filled($job['php'] ?? null) ? ' · PHP '.$job['php'] : '')."\n";

                        foreach (self::items($job['steps'] ?? null) as $step) {
                            $text .= '   '.self::mark($step['status'] ?? null).' '.$step['name']."\n";

                            // why it failed, without another click
                            if (($step['status'] ?? null) === 'failed') {
                                $text .= collect(explode("\n", rtrim(self::log($api, $scope, $row, $step))))->take(-self::LOG_TAIL)->map(fn ($line) => '     │ '.$line)->implode("\n")."\n";
                            }
                        }

                        $text .= "\n";
                    }

                    return Outcome::show(__('Pipeline #:id', ['id' => $row['number']]), rtrim($text) !== '' ? rtrim($text) : __('No jobs.'));
                }),
                Action::make('logs', __('Logs'))->icon('document-text')->run(function (GitClient $api, array $row, array $data, array $scope) use ($run) {
                    $text = '';

                    foreach (self::items($run($api, $row, $scope)['jobs'] ?? null) as $job) {
                        foreach (self::items($job['steps'] ?? null) as $step) {
                            if (in_array($step['status'] ?? null, ['queued', 'pending', 'skipped'], true)) {
                                continue;
                            }

                            $text .= '━━━━ '.$job['stage'].' · '.$step['name'].' '.self::mark($step['status'] ?? null)."\n".(trim(self::log($api, $scope, $row, $step)) ?: __('(nothing printed)'))."\n\n";

                            if (strlen($text) > self::LOG_LIMIT) {
                                return Outcome::show(__('Logs of pipeline #:id', ['id' => $row['number']]), mb_strcut($text, 0, self::LOG_LIMIT)."\n…".__('cut here: open it on the provider to read the rest.'));
                            }
                        }
                    }

                    return Outcome::show(__('Logs of pipeline #:id', ['id' => $row['number']]), rtrim($text) !== '' ? rtrim($text) : __('Nothing has run yet.'));
                }),
                Action::make('rerun', __('Run again'))->icon('arrow-path')->when(fn (array $row) => ! $open($row))
                    ->run(fn (GitClient $api, array $row, array $data, array $scope) => tap(__('Pipeline started.'), fn () => $api->post(self::at($scope['repository'], '/pipelines/'.$row['number'].'/rerun')))),
                Action::make('cancel', __('Cancel'))->icon('stop')->when($open)->confirm(__('Cancel this pipeline?'))
                    ->run(fn (GitClient $api, array $row, array $data, array $scope) => tap(__('Cancelling.'), fn () => $api->post(self::at($scope['repository'], '/pipelines/'.$row['number'].'/cancel')))),
            ]);
    }

    /**
     * What a step printed.
     *
     * @param  array<string, mixed>  $scope
     * @param  array<string, mixed>  $run
     * @param  array<string, mixed>  $step
     */
    private static function log(GitClient $api, array $scope, array $run, array $step): string
    {
        return $api->text(self::at($scope['repository'], '/pipelines/'.$run['number'].'/steps/'.$step['id'].'/log'));
    }

    /* ---------------------------------------------------------------- branches, commits, tags */

    private function branches(): Section
    {
        return Section::make('branches', __('Branches'))
            ->icon('git-branch')
            ->id('name')
            ->childOf('repositories', 'repo_name')
            ->list(fn (GitClient $api, array $scope) => self::every($api, self::at($scope['repository'], '/branches')))
            ->columns([
                Column::make('name', __('Branch'))->mono(),
                Column::make('default', __('Default'))->bool(),
                ...$this->commitColumns(),
            ])
            ->actions([
                Action::make('run', __('Run a pipeline'))->icon('play')
                    ->run(fn (GitClient $api, array $row, array $data, array $scope) => tap(__('Pipeline started.'), fn () => $api->post(self::at($scope['repository'], '/pipelines'), ['branch' => $row['name']]))),
            ]);
    }

    private function tags(): Section
    {
        return Section::make('tags', __('Tags'))
            ->icon('tag')
            ->id('name')
            ->childOf('repositories', 'repo_name')
            ->list(fn (GitClient $api, array $scope) => self::every($api, self::at($scope['repository'], '/tags')))
            ->columns([Column::make('name', __('Tag'))->mono(), ...$this->commitColumns()]);
    }

    /** @return list<Column> the commit a branch or a tag is on */
    private function commitColumns(): array
    {
        return [
            Column::make('commit', __('Commit'))->mono()->using(fn ($row) => self::short($row['commit'] ?? '')),
            Column::make('subject', __('Message')),
            Column::make('author', __('Author')),
            Column::make('date', __('When'))->date(),
        ];
    }

    private function commits(): Section
    {
        return Section::make('commits', __('Commits'))
            ->icon('clock')
            ->id('sha')
            ->childOf('repositories', 'repo_name')
            ->filters([Field::select('ref', __('Branch'), fn (GitClient $api, array $scope) => self::branchOptions($api, $scope['repository']))->help(__('default'))])
            ->list(fn (GitClient $api, array $scope) => self::every($api, self::at($scope['repository'], '/commits'), ['ref' => $scope['ref'] ?? null, 'per_page' => 100], 1))
            ->columns([
                Column::make('sha', __('Commit'))->mono()->using(fn ($row) => self::short($row['sha'] ?? '')),
                Column::make('subject', __('Message')),
                Column::make('author.name', __('Author')),
                Column::make('date', __('When'))->date(),
            ]);
    }

    /* ---------------------------------------------------------------- webhooks, deploy tokens */

    private function webhooks(): Section
    {
        return Section::make('webhooks', __('Webhooks'))
            ->icon('bolt')
            ->description(__('Addresses Hub calls when a branch moves. The one of a project site is Studio\'s own: deleting it stops the deploys on push.'))
            ->childOf('repositories', 'repo_name')
            ->list(fn (GitClient $api, array $scope) => self::every($api, self::at($scope['repository'], '/webhooks')))
            ->columns([
                Column::make('url', __('Address'))->mono(),
                Column::make('branch', __('Branch'))->mono()->using(fn ($row) => $row['branch'] ?? __('every one')),
                Column::make('delivered', __('Last call'))->using(fn ($row) => match ($row['delivered'] ?? null) {
                    true => __('answered'), false => __('failed'), default => __('none yet'),
                })->badge([__('answered') => 'green', __('failed') => 'red', '*' => 'zinc']),
                Column::make('error', __('Why'))->using(fn ($row) => ($row['error'] ?? null) ?: (isset($row['status']) ? (string) $row['status'] : '')),
                Column::make('delivered_at', __('When'))->date(),
            ])
            ->create(__('New webhook'), [
                Field::text('url', __('Address'))->required()->placeholder('https://deploy.example.com/hooks/hub')->rules(['url:http,https']),
                Field::password('secret', __('Secret'))->required()->rules(['min:16'])->help(__('At least 16 characters. It signs every call and Hub never shows it again.')),
                Field::text('branch', __('Branch'))->placeholder('main')->help(__('Empty: every branch and tag.')),
            ], fn (GitClient $api, array $row, array $data, array $scope) => tap(__('Webhook added.'), fn () => $api->post(self::at($scope['repository'], '/webhooks'), array_filter($data, fn ($v) => $v !== null))))
            ->actions([
                Action::make('ping', __('Test'))->icon('signal')->run(function (GitClient $api, array $row, array $data, array $scope) {
                    $answer = self::items($api->post(self::at($scope['repository'], '/webhooks/'.$row['id'].'/ping'))['data'] ?? null);

                    return ($answer['delivered'] ?? false) === true
                        ? __('It answered :status.', ['status' => (string) ($answer['status'] ?? '')])
                        : throw new ConnectorException(__('It did not answer as it should: :reason', ['reason' => (string) (($answer['error'] ?? null) ?: ($answer['status'] ?? '?'))]));
                }),
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete this webhook? What it told about pushes will not hear of them any more.'))
                    ->run(fn (GitClient $api, array $row, array $data, array $scope) => tap(__('Webhook deleted.'), fn () => $api->delete(self::at($scope['repository'], '/webhooks/'.$row['id'])))),
            ]);
    }

    private function deployTokens(): Section
    {
        return Section::make('deploy-tokens', __('Deploy tokens'))
            ->icon('key')
            ->description(__('For a server: each one clones and fetches this repository, and nothing else.'))
            ->childOf('repositories', 'repo_name')
            ->list(fn (GitClient $api, array $scope) => self::every($api, self::at($scope['repository'], '/deploy-tokens')))
            ->columns([
                Column::make('name', __('Name')),
                Column::make('created_by', __('Created by')),
                Column::make('created_at', __('Created'))->date(),
                Column::make('last_used_at', __('Last used'))->date(),
            ])
            ->create(__('New deploy token'), [
                Field::text('name', __('Name'))->required()->placeholder('production server')->rules(['max:60']),
            ], function (GitClient $api, array $row, array $data, array $scope) {
                $token = self::items($api->post(self::at($scope['repository'], '/deploy-tokens'), $data)['data'] ?? null);

                return Outcome::show(__('Deploy token :name', ['name' => $data['name']]), (string) ($token['token'] ?? ''), __('Copy it now: Hub shows it this once. It is the password git asks for, with any user name.'));
            })
            ->actions([
                Action::make('delete', __('Delete'))->icon('trash')->danger(__('Delete this token? The server that uses it stops reading the repository at once.'))
                    ->run(fn (GitClient $api, array $row, array $data, array $scope) => tap(__('Token deleted.'), fn () => $api->delete(self::at($scope['repository'], '/deploy-tokens/'.$row['id'])))),
            ]);
    }
}
