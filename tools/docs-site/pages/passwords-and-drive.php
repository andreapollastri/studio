<?php

return [
    'path' => '/docs/passwords-and-drive/',
    'title' => 'Password manager and drive',
    'nav' => 'Passwords & drive',
    'h1' => 'Password manager',
    'description' => 'The team’s credentials encrypted on the server and shared on purpose, by project, role or person; and a drive with the same access rules.',
    'lead' => '<em>Tools → Password manager</em>: the team\'s credentials, encrypted on the server, shared on purpose.',
    'og' => ['title' => 'Password manager', 'kicker' => 'Docs · Tools'],
    'body' => function () { ?>

<ul>
  <li><strong>Items</strong>: title, URL, username, password, notes and a two-factor secret (base32 or
    <code>otpauth://</code>), for which Studio shows the current code. A generator makes passwords of any length.</li>
  <li><strong>Folders</strong>: yours, nested, to put your own items in order, and to share many at once (below).</li>
  <li><strong>Projects</strong>: tie an item to a project and tick which roles on that project see it: clients, PMs,
    developers. It shows in the project's <a href="/docs/home-and-projects/#work-access">Access</a> tab too. Administrators see every project
    item.</li>
  <li><strong>People</strong>: share an item with a single person, to view or to edit. The sharing dialog shows who
    sees it and why.</li>
  <li><strong>Shared folders</strong>: <em>Sharing</em> in a folder's menu shares it as an item is shared, with a
    project for the roles ticked and with single people, to view or to edit. Everything inside it goes with it: its
    items, the folders inside it and what is added later. Who receives it finds it under <em>Shared folders</em>,
    with the folders inside it; who may edit changes the items and adds new ones, which stay the owner's. The
    folder itself, its sharing and removing items stay the owner's. A folder tied to a project shows under the
    project and in its <a href="/docs/home-and-projects/#work-access">Access</a> tab; an item's sharing table says which folder brings it
    to whom.</li>
</ul>
<?= shot('vault', 'The password manager of Maria: the folder Agency tools, shared with her by Andrea to view and edit, with its two items; Shop Acme and Production under Shared folders', ['caption' => '<strong>A shared folder.</strong> <em>Shared folders</em> lists what others share with you, with the folders inside; the pencil means you may edit.']) ?>
<?= shot('vault-folder-sharing', 'Sharing the folder Shop Acme: tied to the project Shop Acme for its PMs and developers, and the table of who sees it and why', ['caption' => '<strong>Sharing a folder.</strong> A project with its roles, single people to view or to edit, and who reaches it and through what.']) ?>
<p>Everything but title and URL is encrypted with <code>APP_KEY</code>. Secrets do not sit in the page: they come
  from the server when you press show or copy. Personal items stay personal, also for administrators; clients see
  what is shared with them and create nothing.</p>

<h2 id="tools-drive">Drive</h2>
<p><em>Tools → Drive</em>: folders and files on Studio's own disk, with access by project and role.</p>
<ul>
  <li><strong>Files</strong>: upload with the button or by dropping them on the page, up to
    <code>STUDIO_DRIVE_MAX_UPLOAD_MB</code> (512 MB) each; rename, move, remove, download; images and PDFs open in the
    browser.</li>
  <li><strong>Access</strong>: tie a folder to a project and choose, for its clients, PMs and developers (their role on
    that project), no access, view, or view and edit. It applies to everything inside, down to a folder tied to another project, and the folder shows in the project's <a href="/docs/home-and-projects/#work-access">Access</a> tab. The owner of a top
    folder and the administrators always read and write; everyone but clients creates folders.</li>
  <li><strong>Into the workspace</strong>: from a folder tied to a project, <em>Copy</em> or <em>Move into the
    workspace</em> sends a file, a selection or the whole folder into your workspace of that project, where you
    choose; a move removes from the drive only what arrived.</li>
</ul>
<?php },
];
