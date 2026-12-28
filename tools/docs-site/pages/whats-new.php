<?php

return [
    'path' => '/docs/whats-new/',
    'title' => 'What’s new in Studio 2',
    'nav' => 'What’s new',
    'h1' => 'What\'s new in 2.0',
    'description' => 'What Studio 2 brought: roles per project, the project as a hub, several Claude and git accounts, the agent’s browser, sandboxes, connectors, and the 2.4 releases.',
    'lead' => 'Studio becomes a place for the whole team. Administrators decide who sees what, project by project; each person works on a project with the role they have there; a project is a hub with its repository, its servers and its passwords next to the chat. The agent gets a browser and sandboxes, and Studio drives the clouds the servers run on. The full list is in <code>CHANGELOG.md</code>.',
    'og' => ['title' => 'What\'s new in 2.0', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<h3>New in 2.7</h3>
<div class="defs">
  <dl><dt>Symfony, WordPress and any PHP app</dt><dd>A project is no longer only Laravel. Studio reads what a repository is
    made with and builds, serves and runs it that way, on the site and in every workspace; a new one starts from Laravel,
    Symfony, Bedrock or a small PHP app; and any project has commands of its own. See
    <a href="/docs/projects/#setup-frameworks">What a project is made with</a>.</dd></dl>
  <dl><dt>A chat that shows the work</dt><dd>Edits as diffs, commands as terminals, plans to approve, the to-do list as a
    board, the looking around folded in a line. See <a href="/docs/chat/">The chat</a>.</dd></dl>
  <dl><dt>An input like a terminal agent's</dt><dd><kbd>@</kbd> for files, attachments by paste or drop, <kbd>⇧</kbd>+<kbd>Tab</kbd>
    for the mode, <kbd>↑</kbd> for what you wrote, <kbd>Esc</kbd> to stop, a message that reaches the turn already
    running. See <a href="/docs/chat/#work-input">The input</a>.</dd></dl>
  <dl><dt>Stop without losing the thread, and undo</dt><dd>Stopping keeps the agent's session; the files go back to before a
    message in one click; a ring says how full the model's memory is.</dd></dl>
  <dl><dt>Cipi, up to its current API</dt><dd>Health, previews and copies, deploy steps, caches, PHP and nginx per app, security,
    point-in-time recovery; metrics, packages, firewall, bans and scans of the server. See <a href="/docs/cipi/">Cipi</a>.</dd></dl>
</div>

<h3>New in 2.6</h3>
<div class="defs">
  <dl><dt>Symfony, with Partitura</dt><dd>A project may be a Symfony app: Studio creates it or takes an existing one, recognises it from its files, and gives it what a Laravel project has, with <a href="https://partitura.web.ap.it/">Partitura</a>'s skills in the chat and its dashboard on the site. See <a href="/docs/projects/#setup-symfony">Symfony projects</a>.</dd></dl>
  <dl><dt>Hub</dt><dd>A fifth git host, on a server of yours: <a href="https://hub.web.ap.it">Hub</a>. Projects live on it, deploy at every push and commit as you; <em>Tools → Git</em> and a project's <em>Repository</em> tab show its pipelines with what every step printed, branches, commits, webhooks and deploy tokens. See <a href="/docs/git/#git-hub">Hub in Tools → Git</a>.</dd></dl>
  <dl><dt>Local inference</dt><dd>Open models on the server itself, installed with Studio or from <em>Administration → Local inference</em>: an agent with no account anywhere, and nothing that leaves the machine. A list of coding models from a small VPS to a GPU server, each with the CPU, GPU and RAM it takes and how it would run on yours. See <a href="/docs/local-inference/">Local inference</a>.</dd></dl>
  <dl><dt>Local, directly</dt><dd>Not only for emergencies: with nothing connected the local model is simply your agent; with a provider connected it is one click away (<em>New → Conversation on the local model</em>, <em>Go local</em> under a chat), your default in <em>Settings → Accounts</em>, or the whole installation's with one switch.</dd></dl>
  <dl><dt>A model server elsewhere</dt><dd>The models on another machine: an address and a token in <em>Administration → Local inference</em>. A Studio on an ordinary VPS gets a GPU that way: the machine in the office, a rented server, a GPU by the hour. See <a href="/docs/local-inference/#local-remote">A model server elsewhere</a>.</dd></dl>
  <dl><dt>A model that does not arrive</dt><dd>While a turn of the local model waits for the model to get into memory, the chat says so under <em>working…</em>; one that is not there after five minutes ends the turn with the reason, where it used to look like an agent at work for half an hour. See <a href="/docs/local-inference/#local-waiting">When the model is slow to arrive</a>.</dd></dl>
  <dl><dt>Which machine</dt><dd>What a GPU server costs to rent in Italy, Europe and worldwide and what to buy for the office, with the prices of December 2026 and their sources: <a href="/docs/hardware/">Hardware: rent or buy</a>.</dd></dl>
  <dl><dt>Continue on the local model</dt><dd>When Claude, Cursor or Codex does not get through, the conversation goes on with the server's own model, one click away.</dd></dl>
  <dl><dt>Code completion in the editor</dt><dd>The <em>Files</em> tab suggests the rest of the line in grey while you type, from a small model on the server: Tab takes it.</dd></dl>
  <dl><dt>Codex</dt><dd>A third agent: OpenAI's Codex on your own ChatGPT plan (its official sign-in, in your home on the server) or OpenAI API key. See <a href="/docs/accounts/#setup-accounts-codex">Codex accounts</a>.</dd></dl>
  <dl><dt>Any agent will do</dt><dd>A workspace needs something to run on, not Claude in particular: an account of yours with any agent, or the server's local model.</dd></dl>
  <dl><dt>The domain and the dashboard's address, from the page</dt><dd><em>Administration → System → Domain &amp; visibility</em> moves Studio to another domain, gives the dashboard an address of its own instead of <code>studio.&lt;domain&gt;</code> (<code>studio-domain dashboard &lt;host&gt;</code> on the server), and lists every certificate with a <em>New certificate</em> for a host that needs one. See <a href="/docs/updates/#setup-domain">Domain &amp; visibility</a>.</dd></dl>
</div>

<h3>New in 2.5</h3>
<div class="defs">
  <dl><dt>Single sign-on</dt><dd><em>Administration → Single sign-on</em>: any OpenID Connect provider, with roles from a claim onto administrator, PM, developer and client. See <a href="/docs/single-sign-on/">Single sign-on</a>.</dd></dl>
  <dl><dt>Second factors, the same everywhere</dt><dd>The authenticator app, a passkey or security key, or a code by email: any of them meets the two-factor requirement.</dd></dl>
  <dl><dt>Audit log</dt><dd><em>Administration → Audit log</em>: sign-ins, second factors and the changes to accounts, projects and resources, with GDPR rules. See <a href="/docs/audit-log/">Audit log</a>.</dd></dl>
  <dl><dt>The sign-in page of the family</dt><dd>The form on one side and, from 1024px, a dark panel in Studio's lime with the motto <em>Your whole studio on one server.</em> It fits the window at any size, a 13&Prime; laptop included.</dd></dl>
</div>

<h3>New in 2.4.6 to 2.4.17</h3>
<div class="defs">
  <dl><dt>Files on the SSH page</dt><dd>A session switches between <em>Terminal</em> and <em>Files</em>: the file
    manager of a project, on the server, over SFTP with your own key or password. See <a href="/docs/ssh/">SSH terminal</a>.</dd></dl>
  <dl><dt>Doc and Db in the right pane</dt><dd>The README as a page, and the database client on your workspace's
    database, the project site's or the project's connections. The tabs read <em>Doc, Preview, Git, Terminal,
    Files, Db</em>. See <a href="/docs/right-pane/">The right pane</a>.</dd></dl>
  <dl><dt>Fewer switches, more room (2.4.7)</dt><dd>The terminal's <em>Remote</em> shows only on a project with SSH
    connections, as Db's does with database connections; in a short pane the Db client scrolls to the last row.</dd></dl>
  <dl><dt>The Terminal after an update (2.4.8)</dt><dd>A workspace's shell no longer depends on the release its
    bridge started in: it opens even after an update removed that release.</dd></dl>
  <dl><dt>Public addresses (2.4.9)</dt><dd>A project's own addresses, the team's, are always behind the login; its
    site can get a public address on a client's domain, public or behind the browser's sign-in, per project. See
    <a href="/docs/project-settings/#setup-settings-server">Settings → Server</a>.</dd></dl>
  <dl><dt>PHP with the October 2026 fixes (2.4.10)</dt><dd>PHP 8.3.36, 8.4.27 and 8.5.12 fix CVE-2026-109618 and
    CVE-2026-109619, remote code execution without authentication. The update brings every older PHP on the server to
    its newest package and restarts what runs on it, without waiting for the nightly server update. See
    <a href="/docs/updates/#setup-server-updates">The server itself</a>.</dd></dl>
  <dl><dt>PHP 8.5 by default, from sury.org (2.4.11)</dt><dd>Every server gets PHP 8.5, which runs Studio and which
    new projects start on; 8.4 and 8.3 are added from <em>Administration → System</em> when a project needs them. Every
    PHP comes from <code>packages.sury.org</code>, on Ubuntu 24.04 and 26.04 alike, and the fixes arrive as soon as
    they are published. See <a href="/docs/updates/#setup-php">PHP versions</a>.</dd></dl>
  <dl><dt>PHP 8.6 by default (2.4.17)</dt><dd>Every server gets PHP 8.6, which runs Studio and which new
    projects start on; 8.5, 8.4 and 8.3 are added from <em>Administration → System</em> when a project needs them.
    See <a href="/docs/updates/#setup-php">PHP versions</a>.</dd></dl>
  <dl><dt>Chat follow-ups and scroll (2.4.17)</dt><dd>While the agent works, Enter queues the next message and
    sends it when the turn ends; ⌘/Ctrl+Enter (or <em>Send now</em>) interrupts and sends as soon as the bridge is
    free. The transcript no longer jumps to the bottom while you read above; a stuck “working…” state heals within
    a minute. See <a href="/docs/chat/">The chat</a>.</dd></dl>
  <dl><dt>Models from the chat agent (2.4.17)</dt><dd><em>Model &amp; mode</em> loads models from the provider in
    use: Cursor via <code>agent models</code> for the signed-in account; Claude via the Anthropic Models API (API key),
    a Claude Code gateway cache, or the <code>fable</code> / <code>opus</code> / <code>sonnet</code> / <code>haiku</code>
    aliases. Effort gains <em>Extra high</em>. Cursor runs with MCP servers approved and the CLI sandbox off.
    Studio adds a <code>test-runner</code> subagent. See <a href="/docs/chat/#work-settings">Model, effort, autopilot</a>.</dd></dl>
  <dl><dt>Cipi API 1.36–1.39 (2.4.17)</dt><dd>Environment label per app, live deploy status (a Git push included),
    deploy history with duration, redirects and proxies, databases linked to an app, backup profiles, Node runtimes,
    and the API version on the server page. Needs Cipi 5.8+ / 5.9+ for each feature; on an older server each one says what it needs.
    See <a href="/docs/cipi/">Cipi</a>.</dd></dl>
  <dl><dt>Vite+ 1.3.0 (2.4.12)</dt><dd>The asset build moves to Vite+ 1.3.0, with Vitest 5.0.5, the release with
    the fix for Vitest 5's dev servers serving <code>.env</code> and keys. No server was exposed: earlier releases built
    with Vitest 4, and Studio runs no Vitest server.</dd></dl>
  <dl><dt>Subscriptions on sury.org's PHP (2.4.13)</dt><dd>Adding or removing a Claude or Cursor subscription works
    again: PHP-FPM's own sandbox kept Studio's root helper from writing in <code>/etc</code>. A subscription the
    server cannot sign out now stays, with the reason, instead of an error page.</dd></dl>
  <dl><dt>Uploads up to 512 MB (2.4.14)</dt><dd>The drive, the file managers and the imports of
    <em>Databases</em> take files up to 512 MB: an SQL dump of that size imports from your computer or your
    drive. See <a href="/docs/databases/">Databases</a>.</dd></dl>
  <dl><dt>SSH sessions that stay open (2.4.15)</dt><dd>Leave the SSH page for another one, or reload it: the
    terminals come back as they were, with what they wrote meanwhile, for half an hour. A database opens again on
    the table, filters and order you left. See <a href="/docs/ssh/">SSH terminal</a>.</dd></dl>
  <dl><dt>A Cipi app's cipi.yml (2.4.16)</dt><dd>The app's <em>cipi.yml</em> tab shows what applying the file of
    the live release would change, applies it as a job with what it did, and turns auto-apply after every deploy on
    or off. Needs Cipi 5.6.4 and a token with <code>yml-view</code> and <code>yml-manage</code>. See
    <a href="/docs/cipi/#infra-cipi-project">A Cipi app in a project</a>.</dd></dl>
  <dl><dt>SSH groups (2.4.14)</dt><dd>The SSH page's connections go in groups of your own with a colour, as the
    databases', with a chip per group to show it alone and a search by name, host, project or group. See
    <a href="/docs/ssh/">SSH terminal</a>.</dd></dl>
</div>

<h3>The team works in projects</h3>
<div class="defs">
  <dl><dt>A role per project</dt><dd>A person is an administrator, who sees and runs everything, or a member with a
    role on each project: a developer here may be the PM there and a client elsewhere. The chat, the presets, the MCP
    servers, the shared passwords, folders and SSH connections and the attached infrastructure all read it. See
    <a href="/docs/roles/#roles-per-project">A role per project</a>.</dd></dl>
  <dl><dt>The project is a hub</dt><dd>Tabs on a row of their own under its header: <em>Workspace</em>, <em>Repository</em> (pull requests,
    issues, branches, pipelines and releases, with your own account), <em>Infrastructure</em>, <em>Access</em> and,
    for administrators, <em>Settings</em>, now a page of its own. See <a href="/docs/home-and-projects/#work-project">The project's
    tabs</a>.</dd></dl>
  <dl><dt>A key for every project</dt><dd>Studio makes it from the name and six random characters
    (<code>api-9usaf9</code>). It names the site, the previews, the Linux user and the databases, and never changes;
    the name is free, so two clients may both have an "API". See <a href="/docs/projects/">A project</a>.</dd></dl>
  <dl><dt>Home</dt><dd>An inbox across every project: conversations that ask something, failed or finished since
    you last looked; failed workspaces and sites; what waits on each git account. New people get the three steps
    that make Studio work for them. See <a href="/docs/home-and-projects/">Home &amp; the menu</a>.</dd></dl>
  <dl><dt>Infrastructure attached to projects</dt><dd>A Droplet, a server, a zone, a Cipi app or a Boogle project
    goes into a project's <em>Infrastructure</em> tab, with the roles that see it, the roles that act on it and the
    actions they may run. Members never see the account behind it. See <a href="/docs/attached-infrastructure/">Attached to
    projects</a>.</dd></dl>
  <dl><dt>Navigation</dt><dd>The menu keeps its groups: <em>Studio</em> (Home, Projects), <em>Infrastructure</em>,
    <em>Tools</em> (Git, SSH terminal, Password manager, Drive) and <em>Administration</em>. See <a href="/docs/home-and-projects/">The
    menu</a>.</dd></dl>
</div>

<h3>Accounts and git</h3>
<div class="defs">
  <dl><dt>Settings → Accounts</dt><dd>Your Claude, Git and SSH keys in one page, three tabs. Add, check and remove
    your git accounts there, as many as you work with. See <a href="/docs/accounts/">Your accounts</a>.</dd></dl>
  <dl><dt>Every git host, always</dt><dd>GitHub, GitLab, Bitbucket Cloud, Azure DevOps and, from 2.6, Hub are all there for everyone,
    and a project may live on any of them. A workspace commits with your account on the host of its repository, with
    that account's name and email. See <a href="/docs/git-hosts/">The git hosts</a>.</dd></dl>
  <dl><dt>Service accounts</dt><dd>The team's own tokens, in <em>Administration → Connectors → Git hosting</em>,
    create repositories, register webhooks and deploy the sites, and keep doing it when an administrator leaves. See
    <a href="/docs/git-hosts/#setup-git-service">Service accounts</a>.</dd></dl>
  <dl><dt>Tools → Git</dt><dd>One dashboard across all your git accounts: pull requests waiting for your review,
    issues, notifications, repositories with their branches, pipelines and releases. Review, merge, create. See
    <a href="/docs/git/">Git</a>.</dd></dl>
  <dl><dt>Several Claude accounts</dt><dd>Subscriptions, each signed in with Claude Code's own
    <code>claude auth login</code> in your home on the server, and API keys, side by side; one is your default. The
    account goes with every message, so a change needs no restart. See <a href="/docs/accounts/#setup-accounts-claude">Claude
    accounts</a>.</dd></dl>
  <dl><dt>Groups of projects</dt><dd>Your own groups (Personal, Work, Clients…), each with the Claude account and
    the git account its projects use; a project may pick others. See <a href="/docs/accounts/#setup-groups">Groups of
    projects</a>.</dd></dl>
</div>

<h3>The agent sees, delegates and works apart</h3>
<div class="defs">
  <dl><dt>A browser for the agent</dt><dd>A headless Chromium on the server, signed in to the preview as you: Claude
    opens pages, takes screenshots, reads the console and the failed requests. See <a href="/docs/agent/#work-browser">The
    agent's browser</a>.</dd></dl>
  <dl><dt>Screenshots in the chat</dt><dd>Images in tool results show as thumbnails under their call, full size on
    a click, served only to who may read the conversation.</dd></dl>
  <dl><dt>Subagents as cards</dt><dd>Each subagent is a card with its status, steps, time, screenshots and report;
    those started together sit side by side. Studio adds <code>code-reviewer</code> and <code>browser-qa</code>. See
    <a href="/docs/agent/">Subagents</a>.</dd></dl>
  <dl><dt>Conversations in a sandbox</dt><dd>A git worktree of your workspace on its own branch, with a copy of the
    database and a preview of its own. Several run at once; merge the one you keep, or push its branch. See
    <a href="/docs/agent/#work-sandboxes">Sandboxes</a>.</dd></dl>
  <dl><dt>A more readable Changes tab</dt><dd>Each file with an icon for its kind, its name in the colour of what
    happened to it, and the lines it adds and removes. See <a href="/docs/right-pane/#work-history">Changes, history &amp;
    branches</a>.</dd></dl>
</div>

<h3>Infrastructure</h3>
<div class="defs">
  <dl><dt>Connectors</dt><dd>AWS, DigitalOcean, Hetzner Cloud, Cloudflare, Cipi, Boogle, Hackly and Johnny, driven through
    their APIs, each with any number of accounts: servers, DNS, firewalls, volumes, databases, apps, deploys,
    exceptions and security findings. For administrators. See <a href="/docs/connectors/">Connectors</a>.</dd></dl>
  <dl><dt>Safe by default</dt><dd>Credentials are checked against the provider and stored encrypted; the pages ask
    for the password again; every action is logged with who did it. Every connector starts off.</dd></dl>
</div>

<p>Upgrading from 1.1 needs nothing by hand. The update migrates: every membership keeps the role its person had,
  existing projects keep their keys and their hosts, and the Claude account and git token each person had become
  their first accounts in <em>Settings → Accounts</em>. It installs Playwright MCP and its Chromium, and gives every
  bridge its new variables (<code>installer/upgrades/2.0.0.sh</code>). Worth doing once it is live: add a
  <a href="/docs/git-hosts/#setup-git-service">service account</a> and choose it in each project's <em>Settings → General</em>, then
  attach each project's servers and zones from the connectors' pages.</p>
<?php },
];
