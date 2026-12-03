<?php

return [
    'path' => '/docs/boogle-hackly-johnny/',
    'title' => 'Boogle, Hackly and Johnny',
    'nav' => 'Boogle, Hackly, Johnny',
    'h1' => 'Boogle, Hackly and Johnny',
    'description' => 'Exceptions and uptime with Boogle, security findings with Hackly, S3-compatible storage with Johnny: the credentials and the typical tasks.',
    'lead' => 'Exceptions and uptime with Boogle, security findings with Hackly, S3-compatible storage with Johnny. For each one: the credentials to create, and the tasks the team runs most.',
    'og' => ['title' => 'Boogle, Hackly and Johnny', 'kicker' => 'Docs · Infrastructure'],
    'body' => function () { ?>

<h2 id="infra-boogle">Boogle</h2>
<p><a href="https://boogle.web.ap.it/">Boogle</a>, the exception tracker and uptime monitor: one Studio account per instance.</p>
<p>Exceptions and outages of every project or of one (filters by status and project; details; mark as open, read,
  fixed or done, with an optional note), projects (create, edit, delete, the installation keys for the app), groups
  and their issue prefixes.</p>

<h3>The credentials</h3>
<ol>
  <li>On the Boogle panel, signed in as an <strong>administrator</strong>: <em>Profile → API tokens</em>, create a
    token named <code>studio</code>. Boogle's admin API answers only to administrators' tokens.</li>
  <li>In Studio: the <strong>Address</strong> of the instance (<code>https://boogle.example.com</code>) and the
    <strong>API token</strong>.</li>
</ol>

<h3>Typical tasks</h3>
<ul>
  <li><strong>Morning triage</strong>: <em>Exceptions</em> opens on the open ones; <em>Details</em> for the stack,
    then <em>Mark as Read</em>, or <em>Change status with a note</em> to say who takes it.</li>
  <li><strong>Watch a new app</strong>: <em>Projects → New project</em> with its address and uptime URL; the result
    window holds the key, the token and the endpoint the app's Boogle client needs.</li>
</ul>

<h2 id="infra-hackly">Hackly</h2>
<p><a href="https://hackly.web.ap.it/">Hackly</a>, the security scanner: one Studio account per instance.</p>
<p>Posture, compliance and scanners (weekly digest, re-probe), findings (filters by status and severity; details,
  Markdown, a fix prompt to hand to the agent, triage with a note, read-only share links), targets (add, DNS TXT
  verification, scan with a profile, linked repositories, pause, delete), repositories (add, scan, refresh, links),
  target and repository scans (report, cancel, run again), penetration tests (authorize, check the TXT, start),
  GitHub tokens.</p>

<h3>The credentials</h3>
<ol>
  <li>On Hackly: <em>Profile → API tokens</em>, a token with the <strong>write</strong> ability. <em>read</em> only
    looks; <code>*</code> also mints tokens, which Studio does not need. On the Hackly server instead:
    <code>php artisan hackly:token you@example.com --ability=write</code>.</li>
  <li>In Studio: the <strong>Address</strong> of the instance (<code>https://hackly.example.com</code>) and the
    <strong>API token</strong> (<code>hk_…</code>, shown once).</li>
</ol>

<h3>Typical tasks</h3>
<ul>
  <li><strong>Scan a new site</strong>: <em>Targets → Add a target</em>; publish the TXT record from the result window
    (in the Cloudflare, Route 53, Lightsail, DigitalOcean or Hetzner connector, in the same Studio); <em>Check the TXT
    record</em>; then <em>Scan</em> with a profile.</li>
  <li><strong>Fix a finding with the agent</strong>: <em>Fix prompt for the agent</em>, <em>Copy</em>, paste it into a
    conversation of the project; when it ships, <em>Triage</em> as fixed.</li>
</ul>
<?= callout(<<<'HTML'
<p><strong>Scan only what you may.</strong> Hackly scans targets whose DNS proves ownership; a
          penetration test needs its own fresh authorization. Studio starts them, it does not lift those checks.</p>
HTML) ?>

<h2 id="infra-johnny">Johnny</h2>
<p><a href="https://johnny.web.ap.it/">Johnny</a>, S3-compatible storage on your own server (Garage behind Caddy): one Studio account per panel, as many panels as you run.</p>
<p>For Johnny 2.0 panels. <strong>Storage</strong>: buckets (create, details, delete an empty one; the
  <code>default</code> bucket stays) and their <em>Settings</em>: usage, quotas (largest size, most objects), the
  CORS rule (the websites a browser may reach the bucket from) and expiry rules (delete objects after N days,
  optionally under one folder; clean up unfinished uploads). Every change starts from what the bucket has, so a form
  never clears a limit it did not show; expiry rules delete objects, so they count as destructive. The keys of a
  bucket each have one <strong>scope</strong>: <em>Read only</em>, <em>Read and write</em>, <em>Write only</em> or
  <em>Full control</em> (Garage enforces read, write and owner and nothing finer: a key that can write can also
  overwrite and delete). Give a key a scope, change it, take the key off, or make a key that works there alone.
  <em>Keys</em> makes keys for no bucket yet, for chosen buckets, or for every bucket including the ones created
  later (<em>One scope on every bucket</em>; <em>Stop following new buckets</em> keeps what the key reaches now).
  A secret shows once. <em>Bucket with its key</em> makes a bucket, a key of its own with the scope you choose (full
  control by default) and the <code>.env</code> lines of a Laravel <code>s3</code> disk, in one step.</p>
<p><strong>Moving data</strong>: <em>Connections</em> to other S3 providers (AWS, R2, Spaces, B2, Wasabi, Hetzner,
  Scaleway, MinIO, another Johnny, any S3 endpoint) or SFTP servers, checked when saved and on request;
  <em>Transfers</em>, one-off imports into Johnny and exports out of it (a bucket or one folder, copy or mirror, dry
  run), followed until they end, with their log, cancel and run again; <em>Scheduled syncs</em>, the same on an
  interval, with pause, resume, run now and their latest runs. A mirror also deletes at the destination what the
  source no longer has: every way to start one asks first. When the panel's scheduler does not run, the syncs say
  so instead of a next run.</p>
<p>A panel still on 1.x keeps buckets and keys; settings, connections, transfers and syncs say they need Johnny 2.0
  (<em>Updates</em> on the panel).</p>

<?= shot('infra-johnny-settings', 'The Settings of a Johnny bucket: usage, quotas, the CORS rule and the expiry rules, each with Change', ['caption' => '<strong>A bucket\'s settings.</strong> Usage, quotas, CORS and expiry rules, one row each; <em>Change</em> starts from what the bucket has.']) ?>
<?= shot('infra-johnny-transfers', 'Johnny transfers: an export to an SFTP server at 62%, an import and an export completed, with their progress', ['caption' => '<strong>Transfers.</strong> Imports and exports run by rclone on the panel\'s server, with their progress; <em>Progress and log</em>, <em>Cancel</em> and <em>Run again</em> in each row\'s menu.']) ?>
<?= shot('infra-johnny-syncs', 'Johnny scheduled syncs: a daily export to Cloudflare R2, a mirror to an SFTP server every six hours, a paused import', ['caption' => '<strong>Scheduled syncs.</strong> Every day to R2, every six hours to the office NAS as a mirror, an import paused after a failed run.']) ?>

<h3>The credentials</h3>
<ol>
  <li>On the Johnny panel: <em>Settings → Panel API tokens</em>, create a token named <code>studio</code>; or, on its
    server, <code>sudo -u www-data php /opt/johnny/panel/artisan johnny:api-token you@example.com --name=studio</code>.</li>
  <li>In Studio: the <strong>Panel address</strong> (<code>https://panel.example.com</code>) and the
    <strong>API token</strong>. Studio checks it by listing the buckets.</li>
</ol>

<h3>Typical tasks</h3>
<ul>
  <li><strong>Storage for a new app</strong>: <em>Buckets → Bucket with its key</em>, a name or none (Johnny makes a
    <code>b-…</code> one) and the scope; copy the <code>env</code> lines of the result into the app's
    <code>.env</code> or a password manager item: the secret does not show again.</li>
  <li><strong>One more app on a bucket</strong>: on the bucket, <em>Keys → New key for this bucket</em> with
    <em>Read and write</em>.</li>
  <li><strong>A reporting key on everything</strong>: <em>Keys → New key</em>, <em>Every bucket</em>, <em>Read
    only</em>.</li>
  <li><strong>Uploads from the browser</strong>: on the bucket, <em>Settings → CORS → Change</em>, the app's address
    and <code>GET</code>, <code>PUT</code>.</li>
  <li><strong>A copy somewhere else every night</strong>: <em>Connections → Add a connection</em>, then
    <em>Scheduled syncs → Schedule a sync</em>, export, copy, every 1440 minutes.</li>
  <li><strong>A project's bucket</strong>: <em>Attach to a project…</em> in the bucket's menu; its developers see its
    keys and settings in the project's <a href="/docs/home-and-projects/#work-project">Infrastructure</a> tab and, if you tick it, may give a
    key access.</li>
</ul>
<p>Studio's backups make their Johnny bucket with a <em>Read and write</em> key: it uploads, lists and prunes
  objects, and cannot delete the bucket or change its settings.</p>
<?php },
];
