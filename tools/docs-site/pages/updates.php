<?php

return [
    'path' => '/docs/updates/',
    'title' => 'Updates, PHP versions and the domain',
    'nav' => 'Updates & the server',
    'h1' => 'Updates',
    'description' => 'How Studio updates itself every night with what the server needs, channels, PHP versions, server updates, the domain, clients’ domains and recovery.',
    'lead' => 'Studio keeps itself up to date. <code>studio-update</code>, run by root, installs every new build of its channel together with what it needs on the server: a new PHP, a newer Node, a package, a git host\'s CLI, a changed service. The stable channel follows the release tags; beta testers follow the main branch.',
    'og' => ['title' => 'Updates', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<?= shot('admin-system', 'Administration → System: installed and newest release, Check now, Force update and Update buttons, the nightly switch, the channel, the last update with its log, the server\'s update and its PHP versions: 8.5 the default, 8.4 installed, 8.3 with Install', ['caption' => '<strong>Administration → System.</strong> The installed build and the newest one, <em>Check now</em>, <em>Force update</em> and <em>Update to</em>, the nightly switch, the channel, the last run with its log, the server\'s own update and its PHP versions. While an update runs the page follows it live, through the maintenance of the switch, and reloads onto the new release when it is done.']) ?>

<h3 id="setup-php">PHP versions</h3>
<p>Every server gets <strong>PHP 8.6</strong>: it runs Studio, and new projects start on it. <strong>8.5</strong>,
  <strong>8.4</strong> and <strong>8.3</strong> are there for projects that need them: <em>Install</em> next to one,
  under <em>Server → PHP</em>, puts it on the server in a few minutes, from <code>packages.sury.org</code> with the usual
  extensions and its own PHP-FPM, and the project forms offer it as soon as it is done. One install at a time, never
  during an update. Once installed, a version stays, and every update keeps it on its newest patch, as it does 8.6.
  Servers already on 8.5 keep their projects there until you change them; older optional versions stay where they were
  installed.</p>

<h3>Channels</h3>
<div class="table-wrap">
  <table>
    <thead><tr><th>Channel</th><th>Installs</th><th>For</th></tr></thead>
    <tbody>
      <tr><td><strong>Stable</strong> (default)</td><td>The newest release tag, <code>vMAJOR.MINOR.PATCH</code>; pre-releases and everything between two releases are skipped</td><td>Every team</td></tr>
      <tr><td><strong>Beta</strong> (beta tester mode)</td><td>The head of the <code>main</code> branch, every new commit, before it becomes a release</td><td>A server you test Studio on, not the team's daily work</td></tr>
    </tbody>
  </table>
</div>
<p>The channel is a switch in <em>Administration → System</em>; the installer can start on beta
  (<code>STUDIO_CHANNEL=beta</code>, see <a href="/docs/quickstart/#quickstart-installs">What it installs</a>). Neither channel goes
  backwards: a build is installed only when it contains the installed commit, which the updater checks on a blob-less
  mirror of the repository. Back on stable after beta, Studio keeps its main build, newer than the last release, until a
  release contains it; when a release is tagged on that very commit, it moves to the release's name.</p>

<?= shot('admin-system-beta', 'Administration → System in beta tester mode: the newest commit on main, the beta channel selected and its warning', ['caption' => '<strong>Beta tester mode.</strong> The newest commit on <code>main</code> instead of the newest release, each one installed as <code>main-&lt;commit&gt;</code> with the same backups and rollback as a release.']) ?>

<h3>When</h3>
<ul>
  <li><strong>Every night</strong>, between 04:00 and 05:00, from a systemd timer, while automatic updates are on (the
    default).</li>
  <li><strong>From Administration → System</strong>: <em>Check now</em>, then <em>Update to …</em>.</li>
  <li><strong>Force update</strong>, in the same place: builds the newest build of the channel and installs it now,
    even when it is the one already installed (a broken build, a failed system step, a server changed by hand). The new
    build goes next to the live one as <code>&lt;build&gt;@&lt;time&gt;</code>, with the same dump and rollback. It never
    goes back to an older build: that is what <code>studio-update rollback</code> is for.</li>
  <li><strong>On the server</strong>: <code>sudo studio-update apply</code> (<code>--force</code> for the same as the
    button). Running the installer again does the same as <code>apply</code>.</li>
</ul>

<h3>What an update does</h3>
<ol class="numbered">
  <li><strong>Clone</strong> the build into <code>/opt/studio/releases/&lt;build&gt;</code>. A tag's <code>VERSION</code>
    file must say the same as the tag. With <code>/etc/studio/update-signers</code> in place, the tag (or, on beta, the
    commit) must carry a valid SSH signature by one of those keys.</li>
  <li><strong>System step, as root</strong>, from the new build: its <code>installer/requirements.env</code> names the
    PHP versions, the PHP that runs Studio and the Node major; <code>installer/lib/system.sh</code> installs what is
    missing, refreshes Composer and Claude Code, installs Playwright MCP at the pinned version with its Chromium, and
    the CLI of the first administrator's git host. Nothing is removed.</li>
  <li><strong>Upgrade scripts</strong>, phase <em>before</em>: <code>installer/upgrades/&lt;version&gt;.sh</code> of every
    version after the installed one up to the new one, in order, as root, for what a release needs beyond packages. On
    beta, where several builds share a version, a script that changed since it ran runs again.</li>
  <li><strong>Build</strong> next to the running release, on the shared <code>.env</code> and <code>storage</code>:
    Composer without dev dependencies, the assets.</li>
  <li><strong>Database</strong>: a dump to <code>/var/backups/studio/</code>, maintenance mode, migrations with the new
    code. Caddy's certificate question, the access check of protected hosts and the bridges' callbacks keep answering
    meanwhile.</li>
  <li><strong>Switch</strong>: the new build's helper, templates, services, PHP-FPM pool and Caddyfile, then
    <code>/opt/studio/current</code> points at it; upgrade scripts, phase <em>after</em>; caches, restarts, maintenance
    off.</li>
  <li><strong>Health check</strong>: Studio must answer <code>/up</code>. If it does not, or any step from the dump on
    fails, the previous release, its root files and the database dump come back, and the System page shows the
    log.</li>
</ol>
<p>Project sites and workspaces are not touched: they are your projects. Bridges move to the new code when they restart
  (a workspace stopped and started, a changed token); a release that changes the bridge protocol restarts them in its
  upgrade script. Three releases and five database dumps stay on disk.</p>

<h3 id="setup-server-updates">The server itself</h3>
<p>Studio's update installs what a release needs and adds what is missing; it does not upgrade what is already there,
  except a PHP older than the security fixes the release names (<code>PHP_FIXED</code> in <code>requirements.env</code>),
  which goes to its newest package with its PHP-FPM restarted. The rest is the job of the <strong>server update</strong>, <code>studio-update system</code>: every night between 03:00
  and 03:30 (an hour before Studio's own update, which waits for it), from <em>Administration → System</em> with
  <em>Update the server now</em>, or by hand. It brings every package and tool on the server to its newest version:</p>
<ul>
  <li><strong>apt</strong>: <code>update</code>, <code>full-upgrade</code>, <code>autoremove</code>. That is Ubuntu and
    its security fixes, every installed PHP and its extensions (<code>packages.sury.org</code>), Caddy, MariaDB, PostgreSQL,
    redis, Node within its major (NodeSource), <code>gh</code> or <code>az</code>. Configuration files changed by hand
    are kept.</li>
  <li><strong>Outside apt</strong>: Composer (<code>self-update</code>), Claude Code (<code>npm</code>, <code>@latest</code>),
    <code>glab</code> (its newest release), the <code>azure-devops</code> extension, through the system step of the
    installed release, which also installs what that release names and is missing.</li>
  <li><strong>Services</strong>: <code>needrestart</code> restarts every service still on an old library (never a
    workspace bridge, where a conversation may be running: it picks the new Node up at its next start); when anything
    changed, Studio's services restart; then Studio must answer <code>/up</code>.</li>
  <li><strong>TLS certificates</strong>: Caddy issues each one on demand and renews it by itself when a third of its
    lifetime is left. The check goes through every certificate Caddy keeps for a host Studio still serves: one past
    that point gets a TLS handshake on the server, which makes Caddy renew it now; one still not renewed (a DNS
    record moved, the CA unreachable) is listed on the System page with its days left, until it is. The
    certificates of deleted projects and workspaces are left to expire. <code>studio-update certificates</code>
    runs the check alone.</li>
  <li><strong>Reboot</strong>: a new kernel shows <em>reboot required</em> on the System page. With
    <code>SYSTEM_REBOOT=1</code> in <code>/etc/studio/studio.env</code> the nightly run reboots the server five minutes
    after it ends; a run by hand never does.</li>
</ul>
<p>It stays on what is installed: another PHP version is added on the System page (<a href="#setup-php">PHP
  versions</a>) or comes with a release of Studio (<code>requirements.env</code>); a new Ubuntu release, a new Node major or a new major version of MariaDB or PostgreSQL is a decision for a person. The
  System page lists what the last run changed (<code>php8.4-fpm 8.4.12-1 → 8.4.13-1</code>) with its log; apt's own
  output is in <code>/var/log/studio-install.log</code>. The switch <em>Nightly server updates</em> (or
  <code>studio-update system-auto off</code>) turns the timer off.</p>

<?= code(<<<'TXT'
studio-update check # what the channel would install, and why not
studio-update apply # --force · --to v2.0.0
studio-update channel beta # or stable · auto on|off
studio-update rollback # the previous release and its database
studio-update ensure # the system step again · status
studio-update system # every package to its newest version, the certificates · system-auto on|off · certificates
TXT, 'bash', 'On the server, as root') ?>

<h3 id="setup-domain">Domain &amp; visibility</h3>
<p>Every host hangs under the one domain chosen at install: <code>studio.&lt;domain&gt;</code>,
  <code>&lt;project&gt;.&lt;domain&gt;</code>, <code>&lt;person&gt;-&lt;project&gt;.&lt;domain&gt;</code>, with a wildcard
  DNS record and certificates Caddy issues on demand and renews by itself. Three things can be changed afterwards, from
  <em>Administration → System → Domain &amp; visibility</em> or on the server as root with <code>studio-domain</code>:
  the domain itself, the dashboard's address alone, and a certificate that needs a hand.</p>
<?= code(<<<'TXT'
studio-domain status # domain, dashboard, DNS, visibility, every certificate
studio-domain check agency.test # does *.domain point here?
studio-domain change agency.test # move everything there
studio-domain dashboard panel.agency.test # the dashboard alone, at an address of its own
studio-domain dashboard --default # the dashboard back at studio.<domain>
studio-domain certificates # every certificate Caddy keeps (--json for a script)
studio-domain renew [host|all] # the late ones · a new one for a host · for all
studio-domain prune # certificates of hosts no longer served
TXT, 'bash', 'On the server, as root') ?>
<p><strong>From the page.</strong> <em>Move to another domain…</em>, <em>Change its address…</em> and <em>New
  certificate</em> on a row of the certificates do what <code>change</code>, <code>dashboard</code> and
  <code>renew &lt;host&gt;</code> do, for an administrator who types their password again (as for the SSH terminal).
  Studio first checks what it can check itself: the name, that no project answers at that host, and that the DNS
  points at this server; from the page there is no going on without the DNS (<code>--skip-dns</code> is for whoever
  sits on the server). Then root's helper runs <code>studio-domain</code> as a unit of its own
  (<code>studio-domain-task</code>), since the move restarts Caddy and Studio under the page that asked for it. The
  page follows what it prints. After a move this address no longer answers as Studio: the page gives the new one,
  where everyone signs in again. If a step fails, everything is put back and the page says why. Each request is in
  the audit log and in the security log.</p>
<p><strong>Changing the domain</strong>: create <code>*.&lt;new&gt;  A  &lt;this server&gt;</code> first; <code>change</code>
  checks it and refuses to go on until it resolves here (<code>--skip-dns</code> goes on anyway). It backs up every
  file it touches in <code>/var/backups/studio-domain</code>, puts Studio in maintenance for a minute, moves every
  site, preview and sandbox (<code>&lt;name&gt;.&lt;old&gt;</code> becomes <code>&lt;name&gt;.&lt;new&gt;</code> in its Caddy
  host and in the <code>APP_URL</code>, <code>ASSET_URL</code>, <code>REVERB_HOST</code> and session lines of its
  <code>.env</code>), Studio's own <code>.env</code> and Caddyfile, the hosts kept in the database, and registers every
  push webhook again at the new address. If a step fails, or Caddy gets no certificate for the dashboard's new
  address (no browser would open it), everything is put back on the old domain; <code>--skip-dns</code> goes on
  without the certificate too. Afterwards
  everyone signs in again, and passkeys, which belong to the old host, are added again in <em>Settings → Security</em>
  (passwords and 2FA codes keep working). An app with Reverb on keeps the old host in its built assets until its
  next build; the command lists them. Once nobody uses the old names, <code>prune</code> removes their certificates.</p>
<p><strong>The dashboard's address</strong>: Studio itself answers at <code>studio.&lt;domain&gt;</code> unless it is given
  an address of its own, <code>panel.agency.test</code> say. <code>dashboard &lt;host&gt;</code> moves the dashboard alone:
  Studio's <code>APP_URL</code>, the sockets' host, the Caddyfile, the push webhooks, and a new certificate at once:
  if Caddy does not get one (the CA's weekly limit, say), the dashboard goes back where it was.
  Sites, previews and sandboxes stay where they are. The host needs its own record,
  <code>&lt;host&gt;  A  &lt;this server&gt;</code>, unless it is under the domain, where the wildcard covers it; a host a
  project's site or a preview answers at is refused. As with the domain, everyone signs in again, passkeys are added
  again, and a single sign-on provider wants the new redirect address (<em>Administration → Single sign-on</em> shows
  it). The old address becomes a name like any other: under the domain it shows the welcome page.
  <code>dashboard --default</code> (<em>Back to studio.&lt;domain&gt;</em> on the page) undoes it. When the domain
  changes later, a dashboard under it follows (<code>panel.&lt;old&gt;</code> becomes <code>panel.&lt;new&gt;</code>); one
  on another domain stays where it is.</p>
<?= callout('<strong>Keep the dashboard on the same registrable domain as the previews</strong> (<code>panel.example.com</code>
  for <code>dev.example.com</code>). The previews in the right pane are frames of <code>&lt;person&gt;-&lt;project&gt;.&lt;domain&gt;</code>
  inside the dashboard: with the dashboard on another registrable domain, browsers treat them as frames of another site
  and keep their cookies from them, so a preview behind the Studio login then only opens in a tab of its own.', 'warn') ?>
<p><strong>Certificates</strong>: the page lists every certificate Caddy keeps, with the days it has left, who issued
  it, and whether Studio still serves its host. <code>renew</code> alone does what the nightly check does (renews the
  late ones); <code>renew &lt;host&gt;</code>, or <em>New certificate</em> on its row, throws that host's certificate away
  and gets a new one; <code>renew all</code> every host's. Caddy restarts for it, so open terminals reconnect. Let's
  Encrypt allows 50 new certificates a week per registered domain and 5 for the same host: a new one by hand is for
  when something is really wrong.</p>
<h3 id="setup-domains">Clients' domains</h3>
<p><em>Administration → Domains</em> takes a domain other than Studio's (<code>client.com</code>), with its subdomains
  or not, and shows the records to create at its DNS provider: <code>client.com  A  &lt;this server&gt;</code> and, for the
  subdomains, <code>*.client.com</code> (a CNAME to <code>studio.&lt;domain&gt;</code> works too). Studio accepts it once it
  points here, which is also the proof that it is yours: Caddy gets a certificate only for a name that sends the CA to
  this server. It asks the DNS again every day; a domain that stops pointing here is marked <em>DNS lost</em> and gets no
  new certificate, one still waiting is accepted the day its records arrive. A domain a project uses cannot be removed.</p>
<?= shot('admin-domains', 'Administration → Domains: a verified domain with a project\'s public address, public, one waiting for its DNS', ['caption' => '<strong>Administration → Domains.</strong> The records to create, what the DNS answered, the projects at each domain, public or not.']) ?>
<p>Then, in a project's <a href="/docs/project-settings/#setup-settings-server">Settings → Server → Addresses</a>: the site's <strong>public
  address</strong> at the domain itself or at a subdomain of it (<code>project-a.client.com</code>), public or not
  public for that project alone, with <code>&lt;key&gt;.&lt;domain&gt;</code> kept for the team behind the login. Previews and
  sandboxes always live under Studio's domain, the team's. Saving applies it to the site on the server, its
  <code>APP_URL</code> included. The access rules and the agent's browser work the same on any domain. A name on a client's domain that no
  project uses gets no certificate and no welcome page. When Studio's own domain changes (<code>studio-domain change</code>),
  the clients' domains stay as they are.</p>

<p><strong>Hiding the dashboard</strong>: <em>Administration → System → Domain &amp; visibility</em> switches
  <code>studio.&lt;domain&gt;</code> from public (its sign-in page to anyone, as any app) to hidden. Hidden, whoever is not
  signed in gets the page of an address nobody configured, on every path, and the welcome page of unknown names no
  longer links to Studio. People get in through the door: a secret link shown on that page and next to a new
  account's password, opened once per browser (it leaves a cookie for a year). A signed-in session is enough, and so
  is a good password reset link from an email. <em>New link</em> closes every door handed out until then. From the
  server, <code>studio-recover door</code> prints the link (<code>--rotate</code> makes a new one) and
  <code>studio-recover public</code> / <code>hidden</code> switch it. Project sites and previews keep their own rules
  (<a href="/docs/project-settings/#setup-settings-access">Who opens the hosts</a>); a hidden dashboard only hides Studio itself.</p>

<h3 id="setup-recovery">Locked out</h3>
<p>A forgotten password or a lost 2FA device is an administrator's job: the key icon in <em>Administration →
  People</em> gives the person a new password, shown once, and removes their 2FA (with <a href="/docs/email/">email
  set up</a>, people also get the usual <em>Forgot your password?</em> link). Administrators do the same for each
  other. What is left is the last administrator: nobody above them in Studio, and the server itself fine. The one
  key that is never in Studio is root on the server. From an SSH session:</p>
<?= code(<<<'TXT'
studio-recover admin # the main administrator: the oldest admin account
studio-recover admin you@agency.test # that account instead; unknown = created
TXT, 'bash', 'On the server, as root') ?>
<p>The account gets a new password, printed once in the terminal; its 2FA is removed, every session it had is closed,
  it is an administrator again with a verified email. Its git and Claude credentials stay, and nothing else on the
  server is touched. Log in with that password, change it in <em>Settings</em>, set 2FA up again. Each run is written
  to syslog (<code>auth</code>) and to Studio's log.</p>
<p><code>studio-recover</code> lives in <code>/usr/local/sbin</code>, mode 0700: only root can read or run it, there is
  no sudo rule for it and nothing in Studio calls it. It runs <code>php artisan studio:reset-admin</code> as the
  <code>studio</code> user, which is the same thing if you prefer artisan. Whoever can reset the administrator can
  already read <code>/opt/studio/shared/.env</code>: the script adds no power root does not have, it only makes the
  way back short and recorded.</p>

<h3>Releasing</h3>
<p>For whoever maintains Studio: set <code>VERSION</code> (2.1.0 today), add the release to <code>CHANGELOG.md</code>
  with what an upgrade from the previous one needs, commit, and push the matching tag (<code>v2.0.0</code>) on a
  commit that passed the tests. Every stable server installs it at its next run; beta servers already run that commit.
  The release workflow refuses a tag whose <code>VERSION</code> says otherwise, and so does the updater. To sign
  releases, tag with <code>git tag -s</code> and an SSH key (<code>gpg.format=ssh</code>), sign the commits of main
  too if beta servers check signatures, and put the allowed signers, in <code>ssh-keygen</code>'s allowed-signers
  format, in <code>/etc/studio/update-signers</code> on each server. What a release needs on the server goes in
  <code>installer/requirements.env</code>, or in an upgrade script (<code>installer/upgrades/README.md</code>).</p>
<?php },
];
