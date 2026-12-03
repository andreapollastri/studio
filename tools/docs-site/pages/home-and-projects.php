<?php

return [
    'path' => '/docs/home-and-projects/',
    'title' => 'Home, the menu and the project’s tabs',
    'nav' => 'Home & the project',
    'h1' => 'Home &amp; the menu',
    'description' => 'Home is an inbox across every project; a project opens on its workspace, with tabs for its repository, infrastructure, access, backups and settings.',
    'lead' => 'Studio opens on <em>Home</em>: what waits for you now, across every project and every git account.',
    'og' => ['title' => 'Home & the menu', 'kicker' => 'Docs · Work'],
    'body' => function () { ?>

<?= shot('home', 'Maria\'s Home: a conversation waiting for her answer, two finished ones, her projects with her role on each, and her GitHub card with pull requests', ['caption' => '<strong>Home.</strong> Maria\'s inbox: a conversation on Shop Acme waits for her answer, two finished since she last looked, her projects with her role on each, and what waits for her on GitHub.']) ?>
<div class="defs">
  <dl><dt>Waiting for you</dt><dd>Your conversations that ask a question or a permission, or failed. Below them, those
    finished since you last opened them, and those working now. A click opens the conversation.</dd></dl>
  <dl><dt>Needs attention</dt><dd>Your workspaces that failed, and the sites of your projects that failed.</dd></dl>
  <dl><dt>Projects</dt><dd>Yours, the ones you worked on last first, each with its group and your role there.</dd></dl>
  <dl><dt>On your git hosts</dt><dd>A card per git account, read after the page is drawn so a slow host never holds it:
    pull requests asking for your review, your open ones, issues assigned to you. <em>Open Git</em> goes to
    <a href="/docs/git/">Tools → Git</a>.</dd></dl>
</div>
<p>A new person sees <em>Get started</em> instead: add a git account, connect Claude, get on a project. An
  administrator creates the first project; everyone else is put on theirs.</p>
<h3>The menu</h3>
<div class="table-wrap">
  <table>
    <thead><tr><th>Group</th><th>Entries</th><th>Who</th></tr></thead>
    <tbody>
      <tr><td><strong>Studio</strong></td><td><em>Home</em>, <em>Projects</em></td><td>Everyone</td></tr>
      <tr><td><strong>Infrastructure</strong></td><td>The connectors that are on</td><td>Administrators</td></tr>
      <tr><td><strong>Tools</strong></td><td><em>Git</em>, <em>SSH terminal</em>, <em>Password manager</em>, <em>Drive</em></td><td>Everyone; the SSH terminal as <a href="/docs/ssh/">its section</a> says</td></tr>
      <tr><td><strong>Administration</strong></td><td><em>Projects</em>, <em>People</em>, <em>Connectors</em>, <em>System</em></td><td>Administrators</td></tr>
    </tbody>
  </table>
</div>
<p>The user menu has <em>My accounts</em> (<a href="/docs/accounts/">Settings → Accounts</a>), <em>Settings</em>
  (profile, appearance, security) and <em>Log out</em>.</p>

<h2 id="work-project">The project's tabs</h2>
<p>A project opens on its workspace; the tabs on the row under its header lead to the rest of it. A tab shows only to who has something there.</p>
<div class="table-wrap">
  <table>
    <thead><tr><th>Tab</th><th>What is there</th><th>Who</th></tr></thead>
    <tbody>
      <tr><td><strong>Workspace</strong></td><td>The conversations, the chat and the right pane: preview, changes, terminal, files. The sections below.</td><td>Everyone on the project; clients get the preview</td></tr>
      <tr><td><strong>Repository</strong></td><td>The pull requests, issues, branches, pipelines and releases of the project's repository, with your own git account on its host.</td><td>The roles that chat: PMs, developers, administrators</td></tr>
      <tr><td><strong>Infrastructure</strong></td><td>An overview of everything attached to the project, then each one: a Cipi app with its releases, logs, .env, database and agent, anything else as its row; see <a href="/docs/attached-infrastructure/">Attached to projects</a>.</td><td>Who has something there for their role; administrators</td></tr>
      <tr><td><strong>Access</strong></td><td>The passwords, SSH connections and drive folders tied to the project that your role opens.</td><td>Everyone on the project</td></tr>
      <tr><td><strong>Backups</strong></td><td>The project's backups, schedules, runs and storage; see <a href="/docs/backups/">Backups</a>.</td><td>Administrators</td></tr>
      <tr><td><strong>Settings</strong></td><td>General, members and roles, server, who opens the hosts, agent, MCP servers; see <a href="/docs/project-settings/">Project settings</a>.</td><td>Administrators</td></tr>
    </tbody>
  </table>
</div>

<h3 id="work-repository">Repository</h3>
<?= shot('project-repository', 'The Repository tab of Shop Acme: the open pull requests of agency/shop-acme on GitHub, read with Maria\'s account', ['caption' => '<strong>Repository.</strong> The pull requests of <code>agency/shop-acme</code>, read with Maria\'s own GitHub account, the one her workspace commits with.']) ?>
<p>The project's repository as <a href="/docs/git/">Tools → Git</a> shows it, without picking it: pull requests (with their
  conversation and diff), issues, branches, pipelines (Actions on GitHub) and releases. It reads and acts with your
  own account on the repository's host, the one your workspace commits with, so you may do here what the host lets
  that account do. Without an account on that host, the tab says so and leads to <em>Settings → Accounts →
  Git</em>.</p>

<h3 id="work-access">Access</h3>
<?= shot('project-access', 'The Access tab of Shop Acme: passwords, SSH connections and drive folders tied to the project', ['caption' => '<strong>Access.</strong> What is tied to the project for your role, in three groups; each opens in its own tool.']) ?>
<p>The passwords, SSH connections and folders tied to the project, by whoever owns them or by an administrator, in the
  <a href="/docs/passwords-and-drive/">Password manager</a>, the <a href="/docs/ssh/">SSH terminal</a> and the
  <a href="/docs/passwords-and-drive/#tools-drive">Drive</a>. You see those your role opens. An SSH connection says whether your own key or
  password for it is set; the SSH group shows only to who may use the SSH terminal. A folder says whether you may
  view it or view and edit it.</p>
<?= shot('phone-project', 'The Access tab on a phone: the project\'s tabs on their own row, scrolling sideways', ['caption' => '<strong>On a phone.</strong> The tabs keep their row and scroll sideways; the edge fades where there are more.', 'class' => 'phone', 'url' => false]) ?>
<?php },
];
