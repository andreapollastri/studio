<?php

return [
    'path' => '/docs/backups/',
    'title' => 'Backups',
    'nav' => 'Backups',
    'h1' => 'Backups',
    'description' => 'Every backup in one place: from a folder over SSH or a bucket, to a bucket or another host, in any direction, on as many schedules as you like.',
    'lead' => '<em>Tools → Backups</em>, for administrators: every backup in one place, from a folder over SSH or a bucket, to a bucket or a folder on another host, in any direction, on as many schedules as you like. Each project has the same panel, filtered to its own, in its <em>Backups</em> tab.',
    'og' => ['title' => 'Backups', 'kicker' => 'Docs · Tools'],
    'body' => function () { ?>

<ol>
  <li><strong>Storage.</strong> <em>Add storage</em>: an <strong>S3 bucket</strong> (Amazon S3, a Johnny bucket,
    MinIO, Garage, any S3-compatible storage: endpoint, region, bucket, a key that reads, writes and deletes in it;
    the keys of an AWS account of <em>Administration → Connectors</em> fill the form), a <strong>folder over
    SSH</strong> (host, port, user and one of the system keys of <em>Administration → System</em>, the keys shared
    with projects: add its public half to the user's <code>authorized_keys</code>), or <strong>a new Johnny
    bucket</strong> made with a key of its own on a Johnny panel of the connectors. Studio checks it on saving; an
    SSH host's key is accepted then and required on every connection after (<em>Accept a new host key</em> when
    the server was reinstalled).</li>
  <li><strong>A backup.</strong> <em>New backup</em>: what (a source and a folder or prefix), where to (a destination
    and a folder or prefix under which each run goes), how, when, what to keep.</li>
  <li><strong>Run it</strong> with <em>Run now</em>, or let the schedules do it. <em>Runs</em> follows it live.</li>
</ol>
<?= shot('backups', 'Tools → Backups: three backups with their source and destination, schedules, retention and last run, one failed with its reason', ['caption' => '<strong>Every backup.</strong> From → to, when, what is kept and how much, the last run; <em>Run now</em> on each.']) ?>
<?= shot('backups-new', 'The New backup dialog: source and destination with their folders, archive, snapshot or mirror, a command before the copy, schedules with ready-made plans, retention', ['caption' => '<strong>A backup.</strong> What, where, how, as many schedules as you like, and how many daily, weekly and monthly snapshots to keep.']) ?>
<div class="table-wrap">
  <table>
    <thead><tr><th>How</th><th>From</th><th>Each run leaves</th></tr></thead>
    <tbody>
      <tr><td><strong>Archive</strong></td><td>a folder over SSH</td><td>one <code>.tar.gz</code>, made with tar on the
        host and streamed to the destination: nothing lands on Studio's disk. Downloadable from a bucket with a link
        valid one hour.</td></tr>
      <tr><td><strong>Snapshot</strong></td><td>SSH or a bucket</td><td>a dated folder with a copy of every file
        (<code>2026-10-13_030000/</code>)</td></tr>
      <tr><td><strong>Mirror</strong></td><td>SSH or a bucket</td><td>nothing of its own: the destination is kept
        identical to the source, no history</td></tr>
    </tbody>
  </table>
</div>
<div class="defs">
  <dl><dt>Schedules, as many as you like</dt><dd>Every hour at a minute, every day at a time, some weekdays, a day of
    the month, or any cron expression, in the backup's timezone. Ready-made: nightly, twice a day, hourly, daily +
    weekly + monthly. The <em>Schedule</em> tab shows every schedule with its cron and its next run, the coming
    seven days hour by hour, and what starts next.</dd></dl>
  <dl><dt>What is kept</dt><dd>The latest <em>n</em> runs, plus the newest of each of the last days, weeks, months
    and years that have one (a day without a backup does not use up a slot). After each run Studio deletes, at the
    destination, the snapshots no rule keeps; each kept one says which rules keep it. The newest always
    stays.</dd></dl>
  <dl><dt>Before the copy</dt><dd>A command run on the SSH source first, a database dump into the folder for
    instance (<code>mysqldump --single-transaction shop &gt; ~/current/storage/db.sql</code>): the copy starts only
    if it succeeds. Patterns to leave out (<code>storage/logs</code>, <code>node_modules</code>).</dd></dl>
  <dl><dt>Restore</dt><dd>From <em>Runs</em>, any snapshot still kept: an archive is unpacked into a folder of an
    SSH host, or copied as it is into a bucket; a snapshot's files are copied anywhere. A new folder is safest:
    compare, then swap.</dd></dl>
</div>
<?= shot('backups-schedule', 'The Schedule tab: the coming seven days hour by hour, every schedule with its cron, next run and switch, and what starts next', ['caption' => '<strong>Schedule.</strong> The week ahead at a glance, every schedule with its cron expression and next run, and what starts next.']) ?>
<?= shot('backups-runs', 'The Runs tab for one backup: each run with its size, the snapshot path and the retention rules that keep it, older ones pruned', ['caption' => '<strong>Runs.</strong> Each snapshot says which rules keep it; the ones no rule keeps were pruned. Log, download, restore, delete.']) ?>
<p>Studio runs the backups from its own server: <code>studio:backups</code> starts the schedules due every minute,
  and the runs go to a queue of their own served by the <code>studio-backups</code> worker, one run at a time per
  backup, hours allowed each, so a long copy never holds up workspaces or deploys. The copying is
  <a href="https://rclone.org/">rclone</a> (installed with Studio) and
  <code>ssh</code>; the bucket keys travel in the command's environment, the SSH key in a file only Studio reads, both
  gone when the command ends. A run whose worker stopped answering is marked failed after twenty minutes of
  silence. Every run keeps its log.</p>
<?php },
];
