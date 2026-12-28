<?php

return [
    'path' => '/docs/quickstart/',
    'title' => 'Quickstart: install Studio on one server',
    'nav' => 'Quickstart',
    'h1' => 'One server, one script',
    'description' => 'Install Studio on a fresh Ubuntu 24.04 or 26.04 VPS with one script and one wildcard DNS record: what it asks, what it installs, and where everything lands.',
    'lead' => 'A fresh Ubuntu 24.04 or 26.04 VPS, a domain, an account on GitHub, GitLab, Bitbucket, Azure DevOps or a Hub of your own. The installer asks six questions (the last one optional: open models on the server itself) and does the rest.',
    'og' => ['title' => 'One server, one script', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<?= code(<<<'TXT'
wget -qO- https://raw.githubusercontent.com/andreapollastri/studio/refs/heads/main/installer/install.sh | sudo bash
TXT, 'bash', 'On the VPS, as root') ?>

<ol class="numbered">
  <li><strong>The domain.</strong> You type it, for example <code>dev.example.com</code>. The script shows the one DNS
    record to create: <code>*.dev.example.com → A → your server's IP</code>.</li>
  <li><strong>The check.</strong> It resolves a random name under the wildcard and <code>studio.&lt;domain&gt;</code>
    through a public resolver and waits until both point at the server. You can skip and fix DNS later; certificates
    are issued on demand when hosts resolve.</li>
  <li><strong>The first administrator.</strong> Name and email. The password is generated: the summary shows it, with
    the dashboard's address and the email, in a yellow box before anything is installed, and again at the end. Save
    it then; nothing shows it later. Studio has no public sign-up and no social login: accounts are created here and
    in the dashboard, and people sign in with a password.</li>
  <li><strong>Your git host.</strong> GitHub, GitLab (gitlab.com or your own), Bitbucket Cloud, Azure DevOps (with
    its organization) or <a href="https://hub.web.ap.it">Hub</a> (with its address): the host of your first token. It
    does not tie Studio to it: all five are there for everyone, and a project may live on any of them. See
    <a href="/docs/git-hosts/">The git hosts</a>.</li>
  <li><strong>Your token there.</strong> With the instructions on screen you create it; the script verifies it with the
    host and stores it as your first git account. It can create repositories and deploy project sites. Every other
    person adds their own later; the team's <a href="/docs/git-hosts/#setup-git-service">service accounts</a> are added in the
    dashboard.</li>
</ol>

<p>Then it installs the newest release of Studio, the latest published <code>vX.Y.Z</code> tag (the head of the main
  branch only while no release is published; the first release then replaces it), with what it needs:
  Caddy, PHP 8.6 (8.5, 8.4 and 8.3 on request), Composer, Node, Claude Code, the CLI of your git
  host (<code>gh</code>, <code>glab</code> or the Azure CLI), MariaDB, PostgreSQL and redis. Ten minutes later:</p>

<?= code(<<<'TXT'
https://studio.<domain>
TXT, 'text', 'Open the dashboard') ?>
<p>Sign in, turn on two-factor authentication, add your Claude account in <em>Settings → Accounts</em>. Add the
  team's <a href="/docs/git-hosts/#setup-git-service">service account</a> in <em>Administration → Connectors → Git hosting</em> if you
  have one, create the first project in <em>Administration → Projects</em>, invite the team in <em>Administration →
  People</em> and give each person a role on it. From then on Studio updates itself every night to the newest
  release; see <a href="/docs/updates/">Updates</a>.</p>

<p class="requirements"><strong>Requires:</strong> Ubuntu 24.04 or 26.04 LTS (with <code>sudo</code> or Ubuntu
  26.04's <code>sudo-rs</code>), amd64 or arm64, 4 GB of
  memory or more · a domain with a wildcard record · a git account per person on the host of their projects · a Claude subscription or an
  Anthropic API key per person who chats, each person's own · Laravel projects with Larapilot or Symfony projects with
  Partitura (Studio installs them in the repositories it creates). Running Claude Code for a team on your server is covered by Anthropic's Commercial
  Terms, which the operator of the installation accepts: see <a href="/docs/accounts/#setup-claude-terms">Anthropic's terms</a>.</p>

<h3 id="watch-it-run">Watch it run</h3>
<p>The six questions and the installation, as the installer prints them. Pick a step, or let them follow one another.</p>
<?= install_player(false) ?>

<h3 id="quickstart-installs">What it installs</h3>
<p><code>installer/install.sh</code> turns a bare Ubuntu into the whole thing, and the same steps (in
  <code>installer/lib/system.sh</code>) run again at every update, so a release can bring what it needs. What apt prints
  goes to <code>/var/log/studio-install.log</code>; when a package fails, the installer shows the end of it. Run on a
  server where Studio is installed, the script starts the updater instead of asking questions; after an installation that
  stopped halfway it starts again from the questions. Beta testers install the head of the main branch instead of the
  newest release, and keep following it (see <a href="/docs/updates/">Updates</a>):</p>
<?= code(<<<'TXT'
wget -qO- https://raw.githubusercontent.com/andreapollastri/studio/refs/heads/main/installer/install.sh | sudo STUDIO_CHANNEL=beta bash
TXT, 'bash', 'Beta testers only') ?>

<div class="table-wrap">
  <table>
    <thead><tr><th>Piece</th><th>Role</th></tr></thead>
    <tbody>
      <tr><td>Caddy</td><td>HTTPS for every host under the domain, with certificates issued <em>on demand</em>: before issuing one, Caddy asks Studio whether the host is known. No DNS API token, no per-host certbot runs.</td></tr>
      <tr><td>PHP 8.6</td><td>From <code>packages.sury.org</code>, on Ubuntu 24.04 and 26.04 alike, with the usual extensions and PHP-FPM. It runs Studio, and new projects start on it; 8.5, 8.4 and 8.3 are added from <em>Administration → System</em> (see <a href="/docs/updates/#setup-php">PHP versions</a>). Each project picks among those installed; a pool per site and per workspace runs as its own user. The versions come from the release's <code>installer/requirements.env</code> (<code>PHP_VERSIONS</code> for every server, <code>PHP_OPTIONAL</code> on request), so a later release can add one. sury.org is Ondřej Surý's repository, the same maintainer and packages as <code>ppa:ondrej/php</code>, but it publishes first: on the security release of 21 October 2026 it had the fixed builds while the PPA was still building them, and it served Ubuntu 26.04 before the PPA did. A server that had the PPA or Ubuntu's own PHP moves to sury.org on its next update, and its PHP packages with it. Only where neither sury.org nor the PPA serves the Ubuntu release does PHP come from Ubuntu's archive, which carries one PHP alone. The same file names the first patch of each branch with the security fixes Studio asks for (<code>PHP_FIXED</code>): an update brings an older PHP to its newest package and restarts what runs on it.</td></tr>
      <tr><td>Composer, Node 22, Claude Code</td><td>What a Laravel or Symfony project and the agent need. Claude Code is installed once, system-wide; each workspace runs it with its own login, and every update of Studio brings the newest one.</td></tr>
      <tr><td>The git hosts' CLIs</td><td><code>gh</code> for GitHub, <code>glab</code> for GitLab, the Azure CLI with the <code>azure-devops</code> extension for Azure DevOps; nothing for Bitbucket, whose REST API Larapilot and Partitura call directly, nor for Hub, whose API answers <code>curl</code> with the token of the workspace. The installer puts in the one of the first token's host; another is installed the first time a workspace on its host needs it. The agents open pull requests with it.</td></tr>
      <tr><td>Playwright MCP, Chromium</td><td>The <a href="/docs/agent/#work-browser">agent's browser</a>: Playwright MCP at the version pinned in <code>installer/requirements.env</code>, its headless Chromium in <code>/usr/local/lib/studio/browsers</code>, and an AppArmor profile so Chromium keeps its own sandbox on Ubuntu 24.04 and later.</td></tr>
      <tr><td>MariaDB, PostgreSQL, redis</td><td>Each project picks an engine; every site and every workspace gets a database and a user of its own. Redis is shared with a prefix per site.</td></tr>
      <tr><td>Studio</td><td>The newest release tag (or, for beta testers, the head of main) in <code>/opt/studio/releases/&lt;build&gt;</code>, with <code>/opt/studio/current</code> pointing at it and the <code>.env</code> and <code>storage</code> shared in <code>/opt/studio/shared</code>; built, migrated, served at <code>studio.&lt;domain&gt;</code>; a queue worker, a scheduler and Reverb as systemd services.</td></tr>
      <tr><td><code>studio-admin</code></td><td>The privileged helper in <code>/usr/local/sbin</code>: the only thing the <code>studio</code> user may run as root, through sudo, for a fixed list of commands. Everything on the server is done through it.</td></tr>
      <tr><td><code>studio-update</code></td><td>The updater in <code>/usr/local/sbin</code>, run by root: nightly by a systemd timer, on demand from <em>Administration → System</em>. See <a href="/docs/updates/">Updates</a>.</td></tr>
      <tr><td><code>studio-recover</code></td><td>Root's tool in <code>/usr/local/sbin</code>, mode 0700: resets the main administrator from an SSH session when every account is locked out, and edits and reloads Studio's <code>.env</code> (outgoing <a href="/docs/email/">email</a>). Nothing in Studio calls it. See <a href="/docs/updates/#setup-recovery">Locked out</a>.</td></tr>
      <tr><td><code>studio-domain</code></td><td>Root's tool in <code>/usr/local/sbin</code>, mode 0700: the domain's DNS, its move to another domain, the dashboard's address, and the certificates; <em>Administration → System</em> reaches it through <code>studio-admin</code>. See <a href="/docs/updates/#setup-domain">Domain &amp; visibility</a>.</td></tr>
      <tr><td>ufw, fail2ban</td><td>Ports 22, 80 and 443 open; brute force on SSH banned.</td></tr>
    </tbody>
  </table>
</div>

<h3 id="quickstart-layout">Where things land</h3>
<?= tree(<<<'TREE'
/opt/studio/
  current → releases/&lt;build&gt;           <span class="c">the live build of Studio</span>
  releases/&lt;build&gt;/                    <span class="c">the last three: v2.0.0, or main-1a2b3c4 on the beta channel; owned by the studio user</span>
  shared/.env, shared/storage/         <span class="c">what every release shares</span>
/etc/studio/
  studio.env                           <span class="c">the domain, paths, Studio's PHP, the repository, AUTO_UPDATE, UPDATE_CHANNEL, SYSTEM_UPDATE, SYSTEM_REBOOT; root only</span>
  update-signers                       <span class="c">optional: SSH keys allowed to sign release tags</span>
  projects/&lt;key&gt;.env                   <span class="c">the deploy token and database password of a site</span>
  workspaces/&lt;user&gt;--&lt;key&gt;.env         <span class="c">one person's tokens for one workspace, readable by their Linux user only</span>
  templates/                           <span class="c">Caddy, PHP-FPM and systemd templates the helper renders</span>
/srv/studio/projects/&lt;key&gt;/app         <span class="c">a project site: user prj-&lt;key&gt;</span>
/srv/studio/workspaces/&lt;user&gt;/&lt;key&gt;    <span class="c">a workspace: user ws-&lt;user&gt;, home /home/ws-&lt;user&gt;</span>
/srv/studio/workspaces/&lt;user&gt;/.sandboxes/&lt;key&gt;/c&lt;id&gt;   <span class="c">a conversation's sandbox: a worktree of that workspace</span>
/usr/local/lib/studio/browsers         <span class="c">the Chromium of the agent's browser</span>
/etc/caddy/sites/*.caddy               <span class="c">one host matcher per site and per workspace</span>
/etc/php/&lt;ver&gt;/fpm/pool.d/studio-*.conf
/etc/systemd/system/studio-*.service   <span class="c">Studio's queue, Reverb and scheduler; a bridge per workspace; queue workers per site and preview (Horizon, Reverb, Pulse when on)</span>
/etc/cron.d/studio-*                   <span class="c">schedule:run every minute, per site and per preview</span>
/var/lib/studio-update/state.json      <span class="c">the updater's state and last log, read by the System page</span>
/var/lib/studio-update/repo.git        <span class="c">a blob-less mirror of the repository: tags, main and which commit contains which</span>
/var/backups/studio/                   <span class="c">the database dump taken before each update (the last five)</span>
/var/log/studio-install.log            <span class="c">what apt printed during the installation and the updates</span>
/var/log/studio-update.log             <span class="c">every update, in full</span>
TREE) ?>

<h3 id="quickstart-dns">DNS and certificates</h3>
<p>One wildcard record is enough: <code>*.&lt;domain&gt;</code> → the server. When a browser asks for
  <code>maria-shop.&lt;domain&gt;</code> for the first time, Caddy calls
  <code>http://127.0.0.1:8081/api/tls/ask?domain=…</code>; Studio answers 200 for its own host, a project key or a
  workspace preview it knows, and Caddy issues the certificate. Any other name under the domain shows Studio's
  welcome page; it gets a certificate too, but only for a few new names a day
  (<code>STUDIO_WELCOME_CERTIFICATES_PER_DAY</code>, default 3), so that strangers typing random names cannot use up
  the Let's Encrypt limits the real hosts need. Past that, an unknown name gets no certificate at all.</p>

<details class="more-box">
  <summary>Trying it on your Mac first?</summary>
  <p>Studio runs without the server pieces: the <code>local</code> driver points every workspace at one bridge on
    your machine, driving the <code>claude</code> you already use. <code>composer setup</code>, an admin,
    <code>composer run dev</code>, then the bridge inside any Laravel project with Larapilot, or Symfony project with Partitura. The demo seeder gives
    you an agency with five projects (two of them called "API"), four people with a role on each, and a live
    conversation. See <a href="/docs/configuration/#deep-dive-local">Local development</a>.</p>
</details>
<?php },
];
