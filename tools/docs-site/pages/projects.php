<?php

return [
    'path' => '/docs/projects/',
    'title' => 'Projects and their site',
    'nav' => 'Projects',
    'h1' => 'A project',
    'description' => 'Create a project, in Laravel, Symfony, WordPress or any PHP, from an existing repository or a new one, the key that names it, and the project site that deploys its branch on every push.',
    'lead' => '<em>New project</em> in <em>Administration → Projects</em>. Saving it gives the project its key, clones the repository, creates its database, serves it at <code>&lt;key&gt;.&lt;domain&gt;</code> and registers the push webhook on the git host that redeploys it on every push. Everything else about it is on its own <a href="/docs/project-settings/">Settings</a> tab.',
    'og' => ['title' => 'A project', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<?= clips(['admin'], ['caption' => '<strong>In motion.</strong> Home, a new project with its repository, stack and people, and the System page that keeps it all up to date.']) ?>

<?= shot('admin-projects', 'Administration → Projects: each project with its name and key, repository and deploy account badge, site status and team; two projects named API with different keys', ['caption' => '<strong>Administration → Projects.</strong> Every project with its name and key (the two called "API" are told apart by theirs), its repository and stack, the account that deploys it (<em>service · Agency deploy bot</em> in green, a person\'s own token in amber), the site\'s state and last deployed commit, and how many members and attached resources it has. <em>Deploy</em> redeploys by hand; the webhook does it on push. <em>Settings</em> opens the project\'s <em>Settings</em> tab.']) ?>

<?= shot('admin-project-new', 'The New project form: name with the note on the generated key, git account select with the service account first, repository, deploy branch, PHP, database, members and their roles', ['caption' => '<strong>New project.</strong> A name, the git account that deploys it (the team\'s service accounts first, then yours), the repository, branch and stack, and each person\'s role on it. There is no key to type: the form says how Studio makes one.']) ?>

<div class="table-wrap">
  <table>
    <thead><tr><th>Field</th><th>Used for</th></tr></thead>
    <tbody>
      <tr><td><strong>Name</strong></td><td>What people read. Free text: two projects may share it, such as an "API" for two clients.</td></tr>
      <tr><td><strong>Key</strong></td><td>Not a field: Studio makes it from the name, cut short, a dash and six random characters without <code>0</code>, <code>o</code>, <code>1</code>, <code>l</code> or <code>i</code> (<code>api-9usaf9</code>). It names the site (<code>api-9usaf9.&lt;domain&gt;</code>), the previews (<code>maria-api-9usaf9.&lt;domain&gt;</code>), the Linux user, the databases and the folders, and never changes. Projects from before 2.0 keep the key they had.</td></tr>
      <tr><td><strong>Git account</strong></td><td>The account that creates or reads the repository, registers the push webhook and deploys the site, on any host: a <a href="/docs/git-hosts/#setup-git-service">service account</a> of the team, offered first, or one of yours.</td></tr>
      <tr><td><strong>Repository</strong></td><td>An existing one, or <em>Create it now</em> (below). The HTTPS address of a repository on the host of the chosen account: <code>https://github.com/owner/repo</code>, <code>https://gitlab.com/group/repo</code> (or your GitLab), <code>https://bitbucket.org/workspace/repo</code>, <code>https://dev.azure.com/org/project/_git/repo</code>. Cloned with that account for the site, with each member's own account on that host for their workspace.</td></tr>
      <tr><td><strong>Made with</strong>, <strong>Public folder</strong></td><td>Laravel, Symfony, WordPress or PHP (another framework, or none), and the folder the web server answers from. Left on <em>Automatic</em> and empty, the server reads both from the repository; see <a href="#setup-frameworks">What a project is made with</a>.</td></tr>
      <tr><td><strong>Deploy branch</strong></td><td>What the site runs and what workspaces start from. A push to it deploys the site.</td></tr>
      <tr><td><strong>PHP</strong>, <strong>Database</strong></td><td>A PHP version installed on the server: 8.6, which new projects start on, or 8.5, 8.4 and 8.3 where an administrator <a href="/docs/updates/#setup-php">added them</a>, and MariaDB or PostgreSQL (WordPress runs on MariaDB alone), for the site and for every workspace of the project.</td></tr>
      <tr><td><strong>Members &amp; roles</strong></td><td>For each person, <em>Not on the project</em> or their role on it: PM, developer or client. Administrators see every project without being members.</td></tr>
    </tbody>
  </table>
</div>
<p>The rest is on the project's own <em>Settings</em> tab, for administrators (<code>p/&lt;key&gt;/settings</code>;
  <em>Settings</em> in the list leads there). Name, repository, the account it is deployed with, branch and stack,
  members and roles, server, access, agent and MCP servers are changed there; see
  <a href="/docs/project-settings/">Project settings</a>.</p>

<h3 id="setup-frameworks">What a project is made with</h3>
<p>Laravel is where Studio comes from, and the framework it knows best. Symfony, WordPress and any other PHP
  application get the same things around them: a site deployed on every push, a workspace, a database and a preview per
  person, sandboxes, the agent, git, the terminal, the public address. What changes is how each one is built and run.</p>
<div class="defs">
  <dl><dt>Laravel</dt><dd>Recognised by <code>artisan</code>, served from <code>public</code>. Its settings are in <code>.env</code>, from
    the <code>.env.example</code>. Built with Composer and npm, migrated with <code>artisan</code>; the scheduler, queues,
    Horizon, Reverb and Pulse run beside it. The agent has Larapilot's and Boost's skills.</dd></dl>
  <dl><dt>Symfony</dt><dd>Recognised by <code>bin/console</code> with the framework bundle, served from <code>public</code>
    (<code>web</code> in an old app). This copy's settings (<code>DATABASE_URL</code>, <code>DEFAULT_URI</code>, <code>APP_ENV</code>) are in
    <code>.env.local</code>; the repository's <code>.env</code> is left alone. Built with Composer, npm or AssetMapper and
    Tailwind, migrated with Doctrine; a worker runs for each Messenger transport and for each schedule. Partitura
    brings its skills to the chat and its dashboard to the site: see <a href="#setup-symfony">Symfony with Partitura</a>.</dd></dl>
  <dl><dt>WordPress</dt><dd>Recognised by <code>wp-content</code>, WordPress itself or Bedrock, served from where WordPress is
    (<code>web</code> for Bedrock). Its settings are in <code>.env</code>, read by the <code>wp-config.php</code> Studio writes when the
    repository has none, or by Bedrock's. Installed when its database is empty, then kept current with
    <code>wp core update-db</code>; WP-Cron runs from the server's cron. The agent and the terminal have WP-CLI.</dd></dl>
  <dl><dt>PHP</dt><dd>Anything else, served from <code>public</code>, <code>public_html</code>, <code>htdocs</code>, <code>web</code>,
    <code>www</code> or the repository itself. Its settings are in <code>.env</code>, from the example the repository has, and
    its pages get them in the environment too (<code>getenv</code>). Built with Composer and npm where it has them.</dd></dl>
</div>
<p>What the kind does not already do, in any of the four, is a
  <a href="/docs/project-settings/#setup-settings-commands">command of the project</a>: after each build (a theme's assets, your own
  migrations), every minute, or always running.</p>
<p>Read wrong, or changed since? <em>Settings → General</em> corrects the framework and the folder, and the site and every
  preview follow at once.</p>
<h4 id="setup-wordpress">WordPress</h4>
<ul>
  <li><strong>What the repository holds</strong> is up to you: the whole of WordPress, <code>wp-content</code> alone (the
    server then downloads WordPress's current release beside it, out of git), or
    <a href="https://roots.io/bedrock/">Bedrock</a>, which is also what <em>Create it now</em> starts from.</li>
  <li><strong>A new database is installed at once</strong>, with the user <code>studio</code> and a password in <em>Settings →
    General</em>, for administrators: an empty WordPress would belong to the first person who opened it. Search engines are asked to stay
    away until you say otherwise.</li>
  <li><strong>A workspace is a copy</strong>: the site's database, with every address moved to the preview's (serialized
    data included), and its uploads, without any PHP found among them.</li>
  <li><strong>A <code>wp-config.php</code> you commit is yours</strong>: Studio does not touch it, so it has to read the
    database from the environment (<code>getenv('DB_NAME')</code>, <code>DB_USER</code>, <code>DB_PASSWORD</code>,
    <code>DB_HOST</code>, <code>WP_HOME</code>). With none in the repository Studio writes one, out of git.</li>
  <li><strong>Not covered</strong>: multisite in subfolders, whose rewrite rules Studio does not write.</li>
</ul>
<h4 id="setup-php-apps">Any other PHP app</h4>
<p>A front controller, a handful of pages, a CodeIgniter, a Slim, a CakePHP, a Drupal: PHP answers from the public folder, an
  address with no file goes to its <code>index.php</code>, and an <code>index.html</code> is served as it is. Two things to
  know. <code>.htaccess</code> is Apache's, and the web server here is Caddy: rules beyond &ldquo;send it to
  <code>index.php</code>&rdquo; do not apply. And when the public folder is the repository itself, dotfiles,
  <code>vendor</code>, <code>composer.json</code>, SQL dumps, logs and the like answer 404, but a folder of its own is safer.</p>

<h3 id="setup-project-new">Or let Studio create the repository</h3>
<?= shot('admin-project-new-repository', 'The New project form with Create it now selected: owner, repository name and private, under the git account', ['caption' => '<strong>Create it now.</strong> Pick where it goes, a name and whether it is private. Studio creates the empty repository on the git host with the account chosen; the server fills it with a new app, commits, pushes the deploy branch, then provisions the site as for any other project.']) ?>
<p>Where a new repository can go depends on the host: the account or one of its organizations on GitHub, its
  namespace or a group on GitLab, a workspace or one of its projects on Bitbucket, a project of the organization on
  Azure DevOps, a project of the Hub on Hub. The chosen account's token needs the right to create repositories there; the scopes are in
  <a href="/docs/git-hosts/">The git hosts</a>.</p>
<p><em>Starts from</em> says what lands in it, always as one commit on the deploy branch (plus <code>main</code> when the
  deploy branch is another name):</p>
<ul>
  <li><strong>Laravel</strong>, with Laravel Boost and Larapilot (below).</li>
  <li><strong>Symfony</strong>: the current skeleton with its <code>webapp</code> pack, Symfony AI Mate and Partitura:
    Twig, Doctrine, Messenger, AssetMapper, the tests, the skills for the agents, and the dashboard
    (<a href="#setup-symfony">below</a>).</li>
  <li><strong>WordPress</strong>: Bedrock, with WordPress, its plugins and its themes as Composer packages.</li>
  <li><strong>PHP</strong>: <code>public/index.php</code>, a class in <code>src/</code>, a PHPUnit test and
    <code>composer.json</code>. Something to start from, with no framework.</li>
</ul>
<p>In a new Laravel repository: <code>composer create-project
  laravel/laravel</code> at its current release; <code>laravel/boost</code> and <code>andreapollastri/larapilot</code>
  as dev dependencies, with <code>larapilot:install</code> and <code>boost:install</code> run (Boost is always there:
  if its install fails, the project stops with the reason instead of going on without it), Larapilot listed in
  <code>boost.json</code> and <code>boost:update</code> run so its <code>/larapilot-*</code> skills and guidelines are
  published in <code>.claude/skills</code> and <code>CLAUDE.md</code>; Larapilot's integration for
  the host turned on in <code>.larapilot/config.yaml</code>.</p>

<h3>What an existing repository should have</h3>
<p>Any PHP repository deploys as it is. For a Laravel one, two things make the difference (for Symfony, see
  <a href="#setup-symfony">Symfony with Partitura</a>):</p>
<ul>
  <li><a href="https://larapilot.web.ap.it/docs/getting-started/">Larapilot</a> installed and
    <code>larapilot:install</code> run, so the skills, the <code>.larapilot/</code> workspace, the dashboard and the API
    exist; Larapilot brings Laravel Boost with it, and <code>boost:install</code> gives the agent Boost's guidelines and
    MCP server. Boost publishes a package's skills only when <code>boost.json</code> lists it under
    <code>"packages"</code>: with <code>andreapollastri/larapilot</code> there and <code>boost:update</code> run, the
    <code>/larapilot-*</code> skills land in <code>.claude/skills</code>; commit them. Without Larapilot the site still
    deploys, but there is no dashboard and the chat has no skills to call.</li>
  <li>A <code>.env.example</code>. The server copies it and sets the application URL, the database, redis and the
    Larapilot API token; everything else you put there is kept.</li>
  <li>Optionally a <code>.mcp.json</code> at the root for MCP servers every workspace should have, with secrets as
    <code>${ENV}</code> references, and custom skills under <code>.larapilot/skills/</code>.</li>
</ul>

<h2 id="setup-symfony">Symfony with Partitura</h2>
<p><a href="https://partitura.web.ap.it/">Partitura</a> is to Symfony what Larapilot is to Laravel: the PRD, the stories and
  the plans as skills of the agent, and a dashboard on the site. Previews, sandboxes, the chat, git and backups work as
  for any other project; this is what a Symfony one has of its own.</p>
<div class="defs">
  <dl><dt>A new repository</dt><dd><em>Create it now</em> → <em>Symfony with Partitura</em> pushes the latest Symfony
    with its webapp pack, Symfony AI Mate and Partitura, the <code>/mate-partitura-*</code> skills in
    <code>.claude/skills</code> and <code>.agents/skills</code>, Partitura's MCP server for Claude Code and Cursor, its
    integration for the git host turned on, and a <code>staging</code> environment.</dd></dl>
  <dl><dt>An existing one</dt><dd>Needs a <code>composer.json</code>, a committed <code>.env</code> and, for the skills and
    the dashboard, Partitura installed (<code>partitura:install</code>) with its skills committed. Without it the site
    still deploys, and the chat has no skills to call.</dd></dl>
  <dl><dt>Settings of the machine</dt><dd>Symfony commits its <code>.env</code>, so Studio never touches it: the
    environment, the address, the database, Redis, <code>APP_SECRET</code> and the token of Partitura's API go in
    <code>.env.local</code>, out of git. Where the repository commits a <code>.env.staging</code>, <code>.env.dev</code> or
    <code>.env.prod</code> that would win over it, the same keys are repeated in <code>.env.&lt;env&gt;.local</code>.</dd></dl>
  <dl><dt>The environment of the site</dt><dd><code>APP_ENV=staging</code> when the repository has that environment (a
    <code>when@staging</code> block, <code>config/packages/staging</code>, <code>.env.staging</code> or a bundle enabled
    for it), otherwise <code>prod</code>. Previews and sandboxes run in <code>dev</code>, with the profiler.</dd></dl>
  <dl><dt>The dashboard</dt><dd><code>/partitura</code>, on the site and on every preview. Partitura does not serve it in
    <code>prod</code>: such a site has no link to it in Studio, which says why, until the repository has a
    <code>staging</code> environment with the bundle on. In <code>staging</code> it asks for a Partitura user of its own
    and answers <em>503</em> until there is one: open the <a href="/docs/right-pane/#work-terminal">Terminal</a>'s
    <em>Develop</em> shell and run <code>php bin/console partitura:dashboard-user add &lt;name&gt; --role=admin</code>.</dd></dl>
  <dl><dt>Migrations and assets</dt><dd>Doctrine migrations where the app has them, npm's build where there is a
    <code>package.json</code>, and AssetMapper compiled on the site (<code>asset-map:compile</code>, after
    <code>tailwind:build</code> or <code>sass:build</code> if the app has them).</dd></dl>
  <dl><dt>Workers</dt><dd>Messenger's, one per transport and one per schedule: see
    <a href="/docs/project-settings/#setup-settings-server">Settings → Server</a>.</dd></dl>
  <dl><dt>Tests</dt><dd>In a workspace <code>php bin/phpunit</code> runs on a database of its own
    (<code>.env.test.local</code>), never on the preview's.</dd></dl>
</div>

<h2 id="setup-site">The project site</h2>
<p><code>&lt;key&gt;.&lt;domain&gt;</code> is the deploy branch, running on the same server. It is the project's staging, its dashboard and the source of every workspace's data.</p>
<ol class="numbered">
  <li><strong>Creation.</strong> When the project is saved, the helper creates a Linux user, clones the deploy branch
    with the account that deploys it (a service account or an administrator's token), creates the database, writes the settings (on Laravel the <code>.env</code> with <code>APP_ENV=staging</code>
    and a fresh <code>LARAPILOT_API_TOKEN</code>), runs Composer (dev dependencies included: the site is a staging
    environment, and Larapilot and Boost are dev dependencies whose dashboard and API it serves; a Symfony site gets them too, for Partitura; any other site gets none), npm, migrations, a
    PHP-FPM pool, a Caddy host and a queue worker. Studio registers a push webhook on the repository. When something
    fails, the reason is under the project in <em>Administration → Projects</em>: correct it, push, and
    <em>Deploy</em> tries again on what the repository has now. Migrations alone do not stop it: the site is online,
    with their error under the project.</li>
  <li><strong>Every push to the deploy branch</strong> reaches <code>/api/git/webhook/&lt;key&gt;</code> with the
    project's secret: an HMAC signature from GitHub, Bitbucket and Hub, the secret token in a header from GitLab and Azure
    DevOps. Studio queues a deploy: fetch, reset to the branch, build, migrate, restart the worker.
    <em>Deploy</em> in <em>Administration → Projects</em> does the same by hand.</li>
  <li><strong>The dashboard</strong>, <code>/larapilot</code> on a Laravel project with Larapilot and <code>/partitura</code>
    on a Symfony one with Partitura, is on that host, behind the Studio login like
    every other address of the project. The PM's bookmark.</li>
  <li><strong>New workspaces</strong> copy the site's database (a dump and a restore, MariaDB or PostgreSQL), so a
    person starts from realistic data. Without a site database, migrations run instead.</li>
</ol>

<?= shot('client-view', 'A client\'s view of the project: no chat, the project site as preview', ['caption' => '<strong>A client\'s view.</strong> No workspace, no chat: the project site in the preview pane.']) ?>

<p class="aside">Deploys are a reset to the branch and a rebuild in place, not atomic releases: a failed migration
  leaves the site on the previous code, a failed build may leave it mid-way for a moment. It is a staging site, kept
  simple on purpose. For production use the pipeline your project already has.</p>
<?php },
];
