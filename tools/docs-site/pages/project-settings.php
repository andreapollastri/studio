<?php

return [
    'path' => '/docs/project-settings/',
    'title' => 'Project settings and MCP servers',
    'nav' => 'Project settings',
    'h1' => 'Project settings',
    'description' => 'What a project is, who works on it and as what, what the server runs for it, who may open its hosts, what the agent gets, and its MCP servers.',
    'lead' => 'What the project is, who works on it and as what, what the server runs for it, who may open its hosts, what the agent gets and which MCP servers its chats get. The <em>Settings</em> tab of a project, for administrators (<code>p/&lt;key&gt;/settings</code>; <em>Settings</em> in <em>Administration → Projects</em> leads there), has six sections: <em>General</em>, <em>Members &amp; roles</em>, <em>Server</em>, <em>Who opens the hosts</em>, <em>Agent</em> and <em>MCP servers</em>. Each saves on its own. <em>Server</em>, <em>Who opens the hosts</em> and <em>Agent</em> are applied to the site and to every workspace preview; MCP servers are saved one by one (see <a href="#setup-mcp">MCP servers</a>).',
    'og' => ['title' => 'Project settings', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<h3 id="setup-settings-general">General</h3>
<?= shot('project-settings', 'The General section of a project\'s Settings tab: the key, name, repository, the Deployed with account, branch, PHP and database', ['caption' => '<strong>Settings → General.</strong> The six sections on the left, under the project\'s key; <em>Deployed with</em> picks the account that deploys the site.']) ?>
<p>The name, the repository's address, the account it is <em>Deployed with</em> (a
  <a href="/docs/git-hosts/#setup-git-service">service account</a>, or an administrator's own token on the repository's host), the
  deploy branch, PHP and the database, what the project is <a href="/docs/projects/#setup-frameworks">made with</a> and its
  public folder. The address must be on the host of the deploying account. The key is shown, not edited: it never
  changes. Another PHP, framework or folder is applied to the site and to every preview as soon as it is saved. On a
  WordPress that Studio installed, the administrator's user and password are here too.</p>
<h3 id="setup-members">Members &amp; roles</h3>
<?= shot('project-settings-members', 'The Members & roles section: each person with a role select, Not on the project, PM, Developer or Client', ['caption' => '<strong>Settings → Members &amp; roles.</strong> One select per person: not on the project, or their role on it.']) ?>
<p>Every person who is not an administrator, with <em>Not on the project</em> or their role on it: PM, developer or
  client. Administrators are listed as on every project. A role counts from the person's next click; what it opens is
  in <a href="/docs/roles/">Roles</a>. <em>Administration → People</em> lists each person's projects with their role, and
  a click there opens this section.</p>
<h3 id="setup-settings-server">Server</h3>
<?= shot('project-settings-server', 'The Server section: the addresses of the site and the previews, scheduler, queues, Horizon, Reverb, Pulse and the timezone', ['caption' => '<strong>Settings → Server.</strong> What runs next to the app, on the site and on every preview.']) ?>
<div class="defs">
  <dl><dt>Addresses</dt><dd>The team's, always under Studio's domain and behind the login: the site at
    <code>&lt;key&gt;.&lt;domain&gt;</code>, the previews and sandboxes at <code>&lt;person&gt;-&lt;key&gt;.&lt;domain&gt;</code>.
    Besides them, optionally, a <strong>public address</strong> for the site on a <a href="/docs/updates/#setup-domains">client's
    domain</a> that points here (<code>project-a.client.com</code>), <strong>public</strong> or <strong>not
    public</strong> for this project alone. Public, anybody opens it with no sign-in, from the addresses listed in
    <a href="#setup-settings-access">Who opens the hosts</a>; it never shows a
    debug page; a Laravel app runs with <code>APP_ENV=staging</code>, so <code>/larapilot</code> asks for a Larapilot user of its own, and so does a
    Symfony one that has a <code>staging</code> environment, where <code>/partitura</code> asks for a Partitura user. Not public, the
    browser asks for the email and password of a Studio account on the project (basic authentication): no Studio page
    on the client's domain.</dd></dl>
  <dl><dt>What runs beside the pages</dt><dd>The section offers what the project is
    <a href="/docs/projects/#setup-frameworks">made with</a>: the scheduler, queues, Horizon, Reverb and Pulse below are
    Laravel's; Symfony has its Messenger transports and its scheduler, WordPress its WP-Cron on time, and every project
    <a href="#setup-settings-commands">commands of its own</a>.</dd></dl>
  <dl><dt>Scheduler</dt><dd>A cron line runs <code>php artisan schedule:run</code> every minute as the host's own
    Linux user. On by default, for the site and for every preview. On Symfony there is no cron: each schedule of the app
    (<code>#[AsSchedule]</code>) gets a <code>messenger:consume scheduler_&lt;name&gt;</code> worker.</dd></dl>
  <dl><dt>Queues</dt><dd>One <code>queue:work</code> worker per queue name, as a systemd unit that restarts on
    failure and on every deploy. <code>default</code> is on from the start; add <code>mail, exports</code> and
    two more workers appear. On Symfony each name is a Messenger transport of
    <code>config/packages/messenger.yaml</code>, with a <code>messenger:consume</code> worker, and <code>default</code>
    stands for <code>async</code>, the one of Symfony's recipe; a transport the app does not have gets no worker.</dd></dl>
  <dl><dt>Horizon</dt><dd><code>php artisan horizon</code> in place of the plain workers: Horizon reads the
    queues from <code>config/horizon.php</code> and supervises them itself. The app must have
    <code>laravel/horizon</code>.</dd></dl>
  <dl><dt>Reverb</dt><dd>Runs <code>php artisan reverb:start</code> on a loopback port of its own and proxies
    <code>/app</code> and <code>/apps</code> of the host to it. The helper writes the <code>REVERB_*</code>
    keys into the app's <code>.env</code> once; the app itself must have <code>laravel/reverb</code>
    installed.</dd></dl>
  <dl><dt>Pulse</dt><dd><code>php artisan pulse:check</code>, so the Pulse dashboard of the app shows the
    server's CPU, memory and disk. The app must have <code>laravel/pulse</code>.</dd></dl>
  <dl><dt>Timezone</dt><dd>One per project, UTC by default: <code>APP_TIMEZONE</code> in the <code>.env</code> of
    the site and of every preview (the cached configuration is rebuilt), and <code>TZ</code> in the workspaces, so
    Claude and the terminal see the same clock from the next start of each workspace. Laravel reads it when
    <code>config/app.php</code> has <code>'timezone' =&gt; env('APP_TIMEZONE', 'UTC')</code>: projects Studio
    creates have it, an existing repository needs that line. For a Symfony app it is PHP's own
    <code>date.timezone</code> on the site, the previews and their workers, with nothing to add to the app, and
    <code>APP_TIMEZONE</code> in its <code>.env.local</code> for the code that reads it. Any other PHP app also answers in that timezone, and
    WordPress keeps its own, in <em>Settings → General</em>.</dd></dl>
  <dl><dt>HTTPS</dt><dd>Nothing to switch on: Caddy issues a certificate for every host the first time it is
    opened, the deploy site and each workspace preview alike (see <a href="/docs/server/">The server</a>).</dd></dl>
</div>
<h4 id="setup-settings-commands">Commands of the project</h4>
<p>Three shell scripts, one or more lines each, for what a framework does not already say. They run at the top of the
  repository, as the Linux user of that copy, with the project's PHP first in the path; the first line that fails
  stops the script.</p>
<div class="table-wrap">
  <table>
    <thead><tr><th>Field</th><th>Runs</th><th>For example</th></tr></thead>
    <tbody>
      <tr><td><strong>After each build</strong></td><td>On every deploy of the site, after Composer, npm and the migrations, and when a workspace or a sandbox is created. On the site a failure stops the deploy; in a workspace it is written in its build log</td><td><code>cd wp-content/themes/shop &amp;&amp; npm ci &amp;&amp; npm run build</code></td></tr>
      <tr><td><strong>Every minute</strong></td><td>From cron, on the site and on every workspace preview</td><td><code>php bin/cron.php</code></td></tr>
      <tr><td><strong>Always running</strong></td><td>As a systemd unit, on the site and on every workspace preview: started again when it stops and at each deploy</td><td><code>php bin/worker.php</code></td></tr>
    </tbody>
  </table>
</div>
<h3 id="setup-settings-access">Who opens the hosts</h3>
<?= shot('project-settings-access', 'The Who opens the hosts section: address lists for the site and for the previews, and branch overrides', ['caption' => '<strong>Settings → Who opens the hosts.</strong> The Studio login and the project, except the public address, open when public and behind the browser\'s sign-in when not; address lists narrow every one, per site, previews and branch.']) ?>
<p>Every address of a project is behind the Studio login: the site, its <code>/larapilot</code> or <code>/partitura</code> dashboard and API if it has them,
  each workspace preview, any path. The visitor must be logged in to Studio and assigned to the project, in any
  role (developer, PM, client), or be an administrator; anyone else is sent to the Studio login page and comes back
  after it, and a logged-in person who is not on the project gets a 403. That is the default, and the right one: a
  preview runs with <code>APP_DEBUG</code> on, a site with work not yet released.</p>
<p>For the client and the open internet, a project gets a <strong>public address</strong> on a
  <a href="/docs/updates/#setup-domains">client's domain</a> (<a href="#setup-settings-server">Settings → Server → Addresses</a>),
  <em>public</em> or <em>not public</em>:</p>
<ul>
  <li><strong>Public</strong>: the site opens there to anyone, with no sign-in, as a real public website, and never
    shows a debug page (<code>APP_ENV=staging</code>, <code>APP_DEBUG=false</code>, or the same in the words of its
    framework). In staging Larapilot's
    <code>/larapilot</code> asks for a Larapilot user of its own, and Partitura's <code>/partitura</code> for one of
    Partitura's, so Studio adds nothing there.</li>
  <li><strong>Not public</strong>: the browser's own sign-in box (basic authentication) asks for the email and password
    of a Studio account that is on the project, or of an administrator: no Studio page ever shows on the client's
    domain. Five wrong tries a minute lock an account from an address, and every refusal goes to the security log,
    where fail2ban bans the address, as for the login form. Caddy drops the credentials before the app, which never
    sees a Studio password; a checked pair is remembered for ten minutes, so the pictures of a page do not each
    check the password again. Two-factor authentication is not asked there: the browser's box has no room for it.</li>
</ul>
<p>Studio's own addresses of the project, the team's (the site's <code>&lt;key&gt;.&lt;domain&gt;</code>, every
  preview and sandbox), keep the Studio login whatever happens. On one client's domain each project is public or not
  on its own: <code>project-a.client.com</code> public, <code>project-b.client.com</code> not public,
  <code>progetto-bello-c.client.com</code> public.</p>
<div class="defs">
  <dl><dt>Only from</dt><dd>An address list for the site, one for the previews: one IP or CIDR per line. It narrows the
    sign-in, it never replaces it: from a listed address the visitor still signs in (or walks in, at a public address
    that is public), from any other nobody gets in, at the team's address and at the public address alike. Empty
    means from anywhere.</dd></dl>
  <dl><dt>Branch overrides</dt><dd>A list for <code>feature/secret</code> replaces the site's list while that is the
    deploy branch, and the previews' list for every workspace that is on that branch. Studio remembers each
    workspace's branch from its Git tab.</dd></dl>
</div>
<p>How it works: the Caddyfile puts a <code>forward_auth</code> to Studio's <code>/api/site-auth</code> in front of
  every host that is not Studio's own, so no project host is ever served without it, whatever its own file says.
  Studio answers 204 (go on), a redirect to its login, or 403. Machines are no exception: a webhook or an
  end-to-end test aimed at a project host gets the login page too.</p>
<p>Studio's own session cookie never reaches a project host: the apps there run code the team writes, and
  must not see a cookie that opens Studio. A visitor without a pass is sent to <code>studio.&lt;domain&gt;</code>,
  logs in there if needed, and comes back with a one-time token valid for two minutes. The gatekeeper swaps it
  for a pass cookie bound to that host alone, good for twelve hours; it is useless on any other host and in
  Studio.</p>
<h3 id="setup-settings-agent">Agent</h3>
<p>What the agent gets in this project. Both switches are on by default.</p>
<div class="defs">
  <dl><dt>Browser for the agent</dt><dd>Every Claude chat gets a headless Chromium signed in to the preview as the
    person, through the same access rules, plus the <code>browser-qa</code> subagent. See
    <a href="/docs/agent/#work-browser">The agent's browser</a>.</dd></dl>
  <dl><dt>Conversations in a sandbox</dt><dd>A conversation may work in a git worktree of the person's workspace, with
    its own branch, database and preview. <em>Sandboxes per person</em> caps how many each person keeps at once (3 by
    default, up to 10): each is a database, a build and a few hundred MB on disk. See
    <a href="/docs/agent/#work-sandboxes">Sandboxes</a>.</dd></dl>
  <dl><dt>Subagents</dt><dd>Studio always adds <code>code-reviewer</code> and <code>test-runner</code>; with the
    browser on, <code>browser-qa</code> too. They run in parallel through Claude’s Task tool; the repository’s
    <code>.claude/agents</code> still apply.</dd></dl>
</div>

<h2 id="setup-mcp">MCP servers</h2>
<p>Give the chats of a project more tools: the project's documentation, error tracking, a CRM, an internal API. Any remote MCP server works; Studio does not care whose it is.</p>
<?= shot('project-settings-mcp', 'The MCP servers section of a project\'s Settings tab: two servers with their URL, roles and last test, and the form to edit one', ['caption' => '<strong>MCP servers.</strong> Each with its URL, who gets it, its header and the answer of the last test.']) ?>
<div class="defs">
  <dl><dt>Add one</dt><dd><em>Settings &rarr; MCP servers</em> on the project: a name (it becomes part of the tool names,
    <code>mcp__docs__search</code>), the URL of the server, and usually one header such as
    <code>Authorization: Bearer …</code>. The value is stored encrypted and never shown again; editing without
    typing a new value keeps it.</dd></dl>
  <dl><dt>Who gets it</dt><dd>Tick the roles, as people have them on this project. A PM can have the documentation server while only administrators and
    developers get the one that reads production errors. Clients get nothing unless you tick them.</dd></dl>
  <dl><dt>Test</dt><dd>Studio makes the <code>initialize</code> call Claude Code would make, with the header, and keeps
    the answer: <code>ok</code> with the server's name and version, a refused header, a wrong URL.</dd></dl>
  <dl><dt>In the chat</dt><dd>Each person's chat gets the enabled servers their role on the project may use, from the next message
    on; <em>Model &amp; mode</em> lists them. Their tools ask for permission like any other tool, unless the mode
    lets them through. <em>Turn off</em> takes a server out of every chat without forgetting it.</dd></dl>
</div>
<h3>Remote here, commands in the repository</h3>
<p>Studio only adds remote servers (the streamable HTTP transport). A server that runs as a command belongs in
  the repository's <code>.mcp.json</code>: Claude Code loads it in every workspace, as the person's own Linux
  user, with secrets as <code>${ENV}</code> references. Both kinds end up in the same chat.</p>
<p>The bridge hands Studio's servers to Claude Code through a file only the workspace user can read, never on the
  command line, so a token does not show in the server's process list. It accepts nothing but
  <code>{"type": "http", "url"}</code> entries from Studio.</p>
<?php },
];
