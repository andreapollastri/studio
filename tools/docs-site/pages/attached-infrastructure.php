<?php

return [
    'path' => '/docs/attached-infrastructure/',
    'title' => 'Infrastructure attached to projects',
    'nav' => 'Attached to projects',
    'h1' => 'Attached to projects',
    'description' => 'Hand a project the Droplet it runs on, its zone, its Cipi app or its Boogle project, with the roles that see it and the actions each role may run.',
    'lead' => 'The members of a project never see a connector\'s page. An administrator hands them what belongs to their project instead: the Droplet it runs on, its Cloudflare zone, its Cipi app, its Boogle project, with the actions their role may run.',
    'og' => ['title' => 'Attached to projects', 'kicker' => 'Docs · Infrastructure'],
    'body' => function () { ?>

<ol>
  <li><strong>Attach.</strong> From the project: <em>Infrastructure → Attach → Pick from an account…</em>, then the
    account, the kind (apps, zones, buckets, projects…) and the row, searched. Or on the connector's page, find the
    row and choose <em>Attach to a project…</em> in its <em>…</em> menu. The filters and the region the list was
    read with are kept, so the project reads it the same way.</li>
  <li><strong>The dialog.</strong> The project; the name shown in the project; <em>Who sees it</em> (PM, Developer,
    Client); <em>Who acts on it</em>; and <em>What they may do</em>: the row's own actions, plus the row and list
    actions of the lists it opens (the DNS records of a zone, the exceptions of a project), each with its list and
    marked when it is destructive. PMs and developers see it and developers act on it at first; no action is ticked
    until you tick it.</li>
  <li><strong>The badge.</strong> The row then shows a badge for each project it is attached to. A click on the badge
    opens the dialog again: change it, or <em>Detach</em>. Nothing changes at the provider either way.</li>
</ol>
<?= shot('project-overview', 'The Infrastructure tab of Shop Acme on its overview: a card for the Cipi app, the Boogle project, the Johnny bucket, the Droplet and the Cloudflare zone, then the MCP servers, the remote terminal and the backups', ['caption' => '<strong>Overview.</strong> Everything the project runs on at a glance, with what needs attention.']) ?>
<?= shot('project-attach', 'Attach to Shop Acme: the Cipi account Web 1, its apps, the portal app picked, the roles and the actions with everything but destructive ticked', ['caption' => '<strong>Attach from the project.</strong> An account, a kind, a row; the roles and the actions.']) ?>
<?= shot('infra-attach', 'The Attach to a project dialog: project, name in the project, who sees it, who acts on it, and the actions they may run with destructive ones marked', ['caption' => '<strong>Attach to a project.</strong> The Droplet goes to Shop Acme as "Shop Acme · production": PMs, developers and the client see it, developers act on it, and may reboot it and take a snapshot.']) ?>
<?= shot('project-infrastructure', 'Luca, a developer, on the Infrastructure tab of Shop Acme: only the attached Droplet Shop Acme · production, with the actions handed to his role', ['caption' => '<strong>What a member sees.</strong> Luca, a developer on Shop Acme, sees in the project\'s <em>Infrastructure</em> tab what is attached for developers (here the Droplet, with the actions handed to developers), and nothing else of the accounts.']) ?>
<div class="defs">
  <dl><dt>What members see</dt><dd>The project's <em>Infrastructure</em> tab lists what is attached for their role.
    Each opens as that row alone, read with the administrators' account, and the lists it opens. They never see the
    account, its token or any other row.</dd></dl>
  <dl><dt>What they may do</dt><dd>Only the actions handed to their role, and only when their role acts on it (a role
    that acts on it also sees it). List actions of the resource's own list, such as creating another Droplet, are
    never handed over.</dd></dl>
  <dl><dt>From the project</dt><dd>Administrators see everything attached in the tab, with a bar that says who
    <em>Sees it</em>, who <em>Acts on it</em> and how many actions are handed over; <em>Who sees and does what</em>
    changes it, or detaches it. <em>Attach</em> picks a row of any account from there.</dd></dl>
  <dl><dt>The overview</dt><dd>The tab opens on a card for each thing attached, read after the page: a Cipi app's
    release, last commit, load, disk and agent, a zone's records and nameservers, a Boogle project's open exceptions, a Hackly
    target's findings, a bucket's size, any other row's columns, with what needs attention. Under them, the MCP
    servers your chats get from them, the project's SSH hosts and its backups.</dd></dl>
  <dl><dt>Logged</dt><dd>Every action is written to Studio's log, as on a connector's page, with who did it and the
    project resource. <em>Administration → Connectors</em> shows how many things each connector has
    attached.</dd></dl>
</div>
<?= shot('project-infrastructure-admin', 'The same Infrastructure tab for an administrator: the Sees it and Acts on it bar with the roles and the number of actions, and the Who sees and does what button', ['caption' => '<strong>The same tab, for an administrator.</strong> The bar above the Droplet says who sees it, who acts on it and how many actions are handed over; <em>Who sees and does what</em> changes it.']) ?>
<?php },
];
