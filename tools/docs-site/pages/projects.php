<?php

return [
    'path' => '/docs/projects/',
    'title' => 'Projects and their site',
    'nav' => 'Projects',
    'h1' => 'A project',
    'description' => 'Create a project from an existing repository or a new one, the key that names it, and the project site that deploys its branch on every push.',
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
      <tr><td><strong>Deploy branch</strong></td><td>What the site runs and what workspaces start from. A push to it deploys the site.</td></tr>
      <tr><td><strong>PHP</strong>, <strong>Database</strong></td><td>A PHP version installed on the server: 8.6, which new projects start on, or 8.5, 8.4 and 8.3 where an administrator <a href="/docs/updates/#setup-php">added them</a>, and MariaDB or PostgreSQL, for the site and for every workspace of the project.</td></tr>
      <tr><td><strong>Members &amp; roles</strong></td><td>For each person, <em>Not on the project</em> or their role on it: PM, developer or client. Administrators see every project without being members.</td></tr>
    </tbody>
  </table>
</div>
<p>The rest is on the project's own <em>Settings</em> tab, for administrators (<code>p/&lt;key&gt;/settings</code>;
  <em>Settings</em> in the list leads there). Name, repository, the account it is deployed with, branch and stack,
  members and roles, server, access, agent and MCP servers are changed there; see
  <a href="/docs/project-settings/">Project settings</a>.</p>

<h3 id="setup-project-new">Or let Studio create the repository</h3>
<?= shot('admin-project-new-repository', 'The New project form with Create it now selected: owner, repository name and private, under the git account', ['caption' => '<strong>Create it now.</strong> Pick where it goes, a name and whether it is private. Studio creates the empty repository on the git host with the account chosen; the server installs the latest Laravel, Laravel Boost and Larapilot, commits, pushes the deploy branch, then provisions the site as for any other project.']) ?>
<p>Where a new repository can go depends on the host: the account or one of its organizations on GitHub, its
  namespace or a group on GitLab, a workspace or one of its projects on Bitbucket, a project of the organization on
  Azure DevOps, a project of the Hub on Hub. The chosen account's token needs the right to create repositories there; the scopes are in
  <a href="/docs/git-hosts/">The git hosts</a>. What lands in the new repository: <code>composer create-project
  laravel/laravel</code> at its current release; <code>laravel/boost</code> and <code>andreapollastri/larapilot</code>
  as dev dependencies, with <code>larapilot:install</code> and <code>boost:install</code> run (Boost is always there:
  if its install fails, the project stops with the reason instead of going on without it), Larapilot listed in
  <code>boost.json</code> and <code>boost:update</code> run so its <code>/larapilot-*</code> skills and guidelines are
  published in <code>.claude/skills</code> and <code>CLAUDE.md</code>; Larapilot's integration for
  the host turned on in <code>.larapilot/config.yaml</code>; and one commit on the deploy branch (plus
  <code>main</code> when the deploy branch is another name).</p>
<p><strong>Framework</strong>, under <em>Create it now</em>, chooses between <em>Laravel with Larapilot</em> and
  <em>Symfony with Partitura</em>; see <a href="#setup-symfony">Symfony projects</a> for what the second one brings.</p>

<h3>What an existing repository must have</h3>
<p>A Laravel one (for Symfony, see <a href="#setup-symfony">below</a>):</p>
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

<h2 id="setup-symfony">Symfony projects</h2>
<p>A project may be a Symfony app with <a href="https://partitura.web.ap.it/">Partitura</a>, which is to Symfony what
  Larapilot is to Laravel. Nobody declares it for an existing repository: the server recognises it from its files
  (<code>bin/console</code> and no <code>artisan</code>) at every deploy. Sites, previews, sandboxes, the chat, the
  terminal, git and backups work the same; this is what changes.</p>
<div class="defs">
  <dl><dt>A new repository</dt><dd><em>Create it now</em> → <em>Symfony with Partitura</em> pushes the latest Symfony
    with its web app pack, Symfony AI Mate and Partitura, the <code>/mate-partitura-*</code> skills in
    <code>.claude/skills</code> and <code>.agents/skills</code>, Partitura's MCP server for Claude Code and Cursor, its
    integration for the git host turned on, and a <code>staging</code> environment.</dd></dl>
  <dl><dt>An existing one</dt><dd>Needs a <code>composer.json</code>, a committed <code>.env</code> and, for the skills and
    the dashboard, <a href="https://partitura.web.ap.it/">Partitura</a> installed (<code>partitura:install</code>) with
    its skills committed. Without it the site still deploys, and the chat has no skills to call.</dd></dl>
  <dl><dt>Settings of the machine</dt><dd>Symfony commits its <code>.env</code>, so Studio never touches it: the
    environment, the address, the database, Redis, <code>APP_SECRET</code> and the API token go in
    <code>.env.local</code>, out of git. Where the repository
    commits a <code>.env.staging</code>, <code>.env.dev</code> or <code>.env.prod</code> that would win over it, the same keys
    are repeated in <code>.env.&lt;env&gt;.local</code>.</dd></dl>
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
    with the account that deploys it (a service account or an administrator's token), creates the database, writes the <code>.env</code> with <code>APP_ENV=staging</code>
    and a fresh <code>LARAPILOT_API_TOKEN</code>, runs Composer (dev dependencies included: the site is a staging
    environment, and Larapilot and Boost are dev dependencies whose dashboard and API it serves), npm, migrations, a
    PHP-FPM pool, a Caddy host and a queue worker. Studio registers a push webhook on the repository.</li>
  <li><strong>Every push to the deploy branch</strong> reaches <code>/api/git/webhook/&lt;key&gt;</code> with the
    project's secret: an HMAC signature from GitHub and Bitbucket, the secret token in a header from GitLab and Azure
    DevOps. Studio queues a deploy: fetch, reset to the branch, build, migrate, restart the worker.
    <em>Deploy</em> in <em>Administration → Projects</em> does the same by hand.</li>
  <li><strong>The Larapilot dashboard</strong> is <code>/larapilot</code> on that host (Partitura's is
    <code>/partitura</code>), behind the Studio login like every other address of the project. The PM's bookmark.</li>
  <li><strong>New workspaces</strong> copy the site's database (a dump and a restore, MariaDB or PostgreSQL), so a
    person starts from realistic data. Without a site database, migrations run instead.</li>
</ol>

<?= shot('client-view', 'A client\'s view of the project: no chat, the project site as preview', ['caption' => '<strong>A client\'s view.</strong> No workspace, no chat: the project site in the preview pane.']) ?>

<p class="aside">Deploys are a reset to the branch and a rebuild in place, not atomic releases: a failed migration
  leaves the site on the previous code, a failed build may leave it mid-way for a moment. It is a staging site, kept
  simple on purpose. For production use the pipeline your project already has.</p>
<?php },
];
