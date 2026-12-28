<?php

return [
    'path' => '/docs/cipi/',
    'title' => 'Cipi',
    'nav' => 'Cipi',
    'h1' => 'Cipi',
    'description' => 'Servers run with Cipi, driven from Studio through the Cipi API: apps, deploys, previews, metrics, .env, cipi.yml, logs, caches, databases, backups, firewall, security scans and the Cipi agent.',
    'lead' => 'Servers run with <a href="https://cipi.sh/">Cipi</a>: one Studio account per server, through the Cipi API, the same the Cipi GUI uses to manage a fleet.',
    'og' => ['title' => 'Cipi', 'kicker' => 'Docs · Infrastructure'],
    'body' => function () { ?>

<p>The lists are in five groups. An older server keeps all it has: what it lacks says which Cipi it needs, and the
  rest goes on.</p>
<div class="defs">
  <dl><dt>Server</dt><dd>Its status (Cipi and, from cipi/api 1.39.1, the API package), the metrics of the last minute and
    how long each app has answered its health check, services (restart), PHP and Node versions, packages Cipi can
    install, Docker services with their logs, and how Cipi updates itself: signed releases only, or some hours after
    a release.</dd></dl>
  <dl><dt>Apps</dt><dd>Create Laravel, WordPress, Symfony, Laravel Rust, Laravel Go, Node and custom apps, each sent only
    the fields its type takes; environment label; deploy, roll back, unlock, live deploy status, deploy history,
    previews, aliases, path and whole-app redirects, prefix proxies, SSL over HTTP or Cloudflare DNS-01 with
    wildcards, force HTTPS, www redirect, Artisan, whitelisted commands, logs, <code>.env</code> read and set, edit
    domain, environment, PHP, repository and branch, password protection, health check, limits, cipi.yml plan, apply
    and auto-apply, Node status and restart, fix permissions, suspend, delete. Then the page cache and the WordPress
    sites of the server at a glance.</dd></dl>
  <dl><dt>Data</dt><dd>Databases (create, link to an app, backup, restore from a file on the server, new password),
    backup profiles and their runs, the places backups go (S3, SFTP), Valkey.</dd></dl>
  <dl><dt>Security</dt><dd>Firewall rules and blocked addresses, the addresses banned by themselves, Shield and what its
    firewall stopped, security scans and their issues, the server's own audit log, the cipi user's SSH keys.</dd></dl>
  <dl><dt>Alerts</dt><dd>Where the server's notifications go, which events send one, and the checks it runs on itself.</dd></dl>
</div>
<p>PHP is offered from 8.3 to 8.6, the versions Cipi installs today, and among those the server has. An app on an older
  one shows it and keeps it until you pick another.</p>

<h3>The credentials</h3>
<ol>
  <li>Point a host of the server to it in DNS, for instance <code>api.server1.example.com</code>.</li>
  <li>On the server, as root: <code>cipi api api.server1.example.com</code>, then <code>cipi api ssl</code> for its
    certificate.</li>
  <li><code>cipi api token create</code>, choosing the abilities when asked (<code>php artisan cipi:token-abilities</code>
    lists them). From Cipi 5.9 / cipi/api 1.39, <code>cipi api token create --full-access</code> covers everything,
    including abilities later versions add. Otherwise pick at least: apps-view, apps-create, apps-edit, apps-delete,
    apps-suspend, apps-basicauth, apps-env, apps-artisan, apps-run, deploy-manage, aliases-view, aliases-create,
    aliases-delete, redirects-view, redirects-manage, proxies-view, proxies-manage, ssl-manage, www-manage, dbs-view,
    dbs-create, dbs-manage, backups-view, backups-manage, node-view, node-manage, node-runtimes-manage, services-view,
    services-manage, ssh-view, ssh-manage, php-view, php-manage, health-view, status-view, disk-view, yml-view,
    yml-manage. The newer parts add: metrics-view, health-manage, apps-deploy-config, nginx-view, nginx-manage,
    firewall-view, firewall-manage, notifications-view, notifications-manage, monitor-view, updates-view,
    updates-manage, audit-view, packages-view, packages-manage, docker-view, docker-manage, wordpress-view,
    shield-view, shield-manage, secscan-view, secscan-manage, optimizer-view, optimizer-manage. With fewer, the matching tabs and actions answer 403; without yml-view or yml-manage (tokens created
    before Cipi 5.6.4 lack them) the <em>cipi.yml</em> tab says so; without the 1.39 abilities, Backups and Node say which
    one the token lacks.</li>
  <li>If the API's IP allowlist is in use, add Studio's server: <code>cipi api ip-whitelist add &lt;Studio's IP&gt;</code>.</li>
  <li>In Studio: the <strong>API address</strong> (<code>https://api.server1.example.com</code>) and the
    <strong>API token</strong>. Name the account after the server. Revoke an old token with
    <code>cipi api token list</code> and <code>cipi api token revoke &lt;id&gt;</code>.</li>
</ol>

<h3>Typical tasks</h3>
<ul>
  <li><strong>A new Laravel app</strong>: <em>Apps → New app</em> with user, domain, its type, optional environment label
    (<code>production</code>, <code>staging</code>… — from Cipi 5.8 / cipi/api 1.36 the release may carry
    <code>cipi-{env}.yml</code>), repository (SSH address), branch, PHP and database. The result window holds the
    app's SSH and database passwords, the deploy key and the webhook: save them, add the deploy key to the
    repository, the webhook to the git host. Then <em>Deploy</em>, then <em>Install SSL</em>.</li>
  <li><strong>One more domain</strong>: the app's <em>Aliases → Add an alias</em>, then <em>Install SSL</em> again so
    the certificate covers it; <em>www redirect</em> chooses between www and the bare domain;
    <em>Redirects</em> and <em>Proxies</em> add path redirects and prefix reverse proxies.</li>
  <li><strong>Something broke after a deploy</strong>: <em>Logs</em> (Laravel, nginx, PHP-FPM, workers, deploy), then
    <em>Roll back</em>; <em>Deploy status</em> shows a deploy in flight (a Git push included); <em>Unlock the
    deploy</em> only when it is stuck (<code>interrupted</code>).</li>
  <li><strong>A port or an address</strong>: <em>Security → Firewall</em> opens a port, for everybody or one address, and
    blocks an address; <em>Bans</em> lets back in who was banned by mistake. The rules that keep SSH and the web open
    cannot be removed.</li>
  <li><strong>A setting</strong>: <em>Set .env keys</em> (<code>KEY=value</code> per line), then deploy or run
    <em>Artisan</em> <code>config:cache</code>.</li>
  <li><strong>Backups and Node</strong> (Cipi 5.9 / cipi/api 1.39): <em>Backups</em> lists profiles, runs and verifies
    them. From Cipi 5.18 a profile is created and deleted here too, and <em>Backup destinations</em> adds an S3 bucket or an
    SFTP server and tests it. <em>Node</em> lists majors, installs,
    upgrades, sets the default and removes one.</li>
</ul>
<p>Most changes run as jobs on the server: Studio waits a few seconds and shows the result; for longer ones (a first
  deploy, an SSL certificate) the window shows what the job has printed so far and offers <em>Check again</em>.</p>
<p>The server writes who did what in its own audit log. With each request Studio says which person made it, by their
  email and address, so that log names a person and not only Studio's token. It goes to your Cipi server and nowhere
  else.</p>

<h3 id="infra-cipi-project">A Cipi app in a project</h3>
<p>Attach the app to its project (<a href="/docs/attached-infrastructure/">Attached to projects</a>) and it opens there as one place,
  each part shown to the roles its actions are handed to:</p>
<?= shot('cipi-hub', 'A Cipi app in its project: releases on the server with the live one and Roll back here, the deploy history, the server load and the app’s disk', ['caption' => '<strong>Releases.</strong> What runs, what ran before, who deployed it, and the server it runs on.']) ?>
<div class="defs">
  <dl><dt>Releases</dt><dd>The releases on disk with their commits and which one is live (read from the Cipi agent),
    a live deploy card when one is running or queued whoever started it (Git push, CLI, panel, rollback — Cipi 5.8.4
    / cipi/api 1.37), the deploy history with duration when the server has it (Cipi 5.9 / cipi/api 1.39) or the audit
    ledger otherwise, the app's environment label, <em>Deploy</em> and <em>Roll back</em> (Cipi goes back one release
    at a time), the job's output as it runs, the server's CPU, memory and disk, the app's share of the disk and its
    limit, stopped services. Each deploy shows its commit and the subject of it. When pushes no longer deploy, because the
    last one failed, the page says which commit it was.</dd></dl>
  <dl><dt>Health</dt><dd>What is wrong right now, first: the scheduler, the workers, the database, Valkey. Then the
    address the server asks for to know the app answers, with <em>Check now</em>, and requests, time to answer, errors,
    CPU and memory over an hour, a day, a week or a month. Cipi 5.26 for the state, 5.11 for the figures.</dd></dl>
  <dl><dt>Logs and .env</dt><dd>Laravel, nginx, PHP-FPM, workers and deploy logs, page by page, filtered, refreshed
    every ten seconds if you like. The <code>.env</code> with secrets hidden until shown, and a form that sets and
    removes keys. From Cipi 5.19.2 <em>Edit the whole file</em> opens it as a text, comments and order kept.</dd></dl>
  <dl><dt>cipi.yml</dt><dd>The <code>cipi.yml</code> of the live release (aliases, PHP and its settings, limits,
    workers, scheduled commands, databases, backups, deploy steps) and its plan: no file, not valid with the
    parser's lines, blocked with what to solve first, or the changes one per line, with warnings and notes. From
    Cipi 5.8 / cipi/api 1.36 the plan shows the app's environment and may point at
    <code>cipi-{env}.yml</code> instead. <em>Apply cipi.yml</em> runs as a job and ends with what it did (applied,
    nothing to change, partly applied, blocked, not valid, no file). <em>Turn auto-apply on</em> applies the file
    after every successful deploy, CLI, panel and Git webhook alike, and asks first: anyone who can commit to the
    repository then changes the app's server configuration. Needs Cipi 5.6.4 and cipi/api 1.35, and a token with
    <code>yml-view</code> and <code>yml-manage</code>; an older server or token gets a note, not an error.</dd></dl>
  <dl><dt>Git and previews</dt><dd>The deploy key to give to the repository and a new one when it is lost, the webhook
    with its secret hidden until shown, and whether a push deploys. A preview is the app on another branch at an
    address of its own, with an empty database or a copy: it goes when the branch does, unless you keep it. <em>Copy the
    app</em> makes a staging that stays. <em>What a deploy does</em> turns each step on or off: migrations, caches,
    workers, the build, a snapshot of the database before. Previews need Cipi 5.24 and a domain of the server
    (<code>cipi server domain set</code>).</dd></dl>
  <dl><dt>Performance</dt><dd>The page cache of nginx (on, how long, what it never keeps, empty it or only some pages),
    the object cache of a WordPress, the PHP settings of this app alone, JIT, Octane's restart, the Optimizer with its
    versions, the app's own nginx directives: the server tests them first, and what nginx refuses stays in the form
    with the reason.</dd></dl>
  <dl><dt>Security</dt><dd>The last scan with its grade and issues, each with what to do and a mark for the ones you know;
    Shield's rules and the attacks it stopped or only noted; a certificate of your own instead of Let's Encrypt, its key
    sent to the server and kept nowhere in Studio; every package of the live release with its licence. Scans and Shield
    need Cipi 6.</dd></dl>
  <dl><dt>The database as it was</dt><dd>With point-in-time recovery on (Cipi 6, <code>cipi db pitr on</code>), in the
    Database tab: the database of two hours ago, or of a precise minute, in a new one beside the one in use.</dd></dl>
  <dl><dt>An anonymized database</dt><dd>With the <a href="https://cipi.sh/docs/agent#agent-anonymizer">Cipi
    agent's anonymizer</a> on, a developer asks for a copy of the production database with names, emails, phones
    and passwords replaced: the app dumps it, transforms it and mails a download link, valid a few minutes. Real
    data never leaves the server as it is.</dd></dl>
  <dl><dt>The anonymization file</dt><dd><code>~/.db/anonymization.json</code>, edited in a table: start from the
    file on the server, from a proposal read from the live schema, or from a Laravel start; pick each column's
    transformation (fakeEmail, mask:3,2, password…, unique, consistent), the tables to empty, the locale; write it
    back over SFTP as the app's user, or download it, or let Cipi write one from the schema; then the agent's
    audit says what is covered and what is not.</dd></dl>
  <dl><dt>MCP in the chats</dt><dd>The Cipi agent's MCP server (<code>/cipi/mcp</code>: health, deploys and releases,
    logs, Artisan, database queries and schema, the anonymizer) reaches the chats of the project as
    <code>cipi-&lt;app&gt;</code> with no setup, for those who act on the app; its token is read from the app's
    <code>.env</code>, or typed in. The server's own MCP server (<code>/mcp</code> on the API host, every app of
    the server) is off unless an administrator turns it on, and needs a token with the <code>mcp-access</code>
    ability. They show in <em>Settings → MCP servers</em> too.</dd></dl>
  <dl><dt>SSH</dt><dd>An administrator adds the app's user (<code>&lt;app&gt;@&lt;server&gt;</code>, with its password
    or a system key) as an SSH connection of the project: its developers open it from the workspace's terminal
    (<em>Remote</em>) and the SSH page, each with a credential of their own.</dd></dl>
</div>
<?= shot('cipi-anonymizer', 'The Database tab of a Cipi app: an anonymized copy requested by email, a backup on the server, and the anonymization file proposed from the schema in an editable table', ['caption' => '<strong>Database.</strong> An anonymized copy for developers, and the anonymization file from the live schema, edited and written back.']) ?>
<?= shot('cipi-agent', 'Agent and access of a Cipi app: the agent’s MCP server on, the server’s off, tokens for administrators, the app’s user as an SSH connection of the project', ['caption' => '<strong>Agent &amp; access.</strong> The MCP servers the chats get, and SSH as the app’s user.']) ?>
<p>In the app, the agent: <code>composer require cipi/agent</code>, then <code>php artisan cipi:service mcp --enable</code>
  and <code>cipi:generate-token mcp</code>, and the same with <code>anonymize</code>; the API token needs
  <code>apps-env</code> for Studio to read their tokens. <em>Check the MCP server</em> lists the tools the agent
  answers with.</p>
<?php },
];
