<?php

return [
    'path' => '/docs/workspaces/',
    'title' => 'Workspaces and clients',
    'nav' => 'Workspaces & clients',
    'h1' => 'Workspaces',
    'description' => 'How a workspace is created, started, stopped and checked; and what a client of a project sees.',
    'lead' => 'A workspace is created the first time you open a project, started and stopped from the header, checked against the server every minute.',
    'og' => ['title' => 'Workspaces', 'kicker' => 'Docs · Work'],
    'body' => function () { ?>

<?= shot('studio-empty', 'A project opened for the first time: no conversation yet, the workspace pill in the header', ['caption' => '<strong>First open.</strong> The header pill follows the workspace live: to create, creating, running, stopping, stopped, failed; the chat and the preview follow it. A failed one shows the server\'s reason on hover.']) ?>
<ul>
  <li><strong>Start / Stop</strong> start or stop the bridge and release the preview. Conversations and their sessions
    stay; a stopped workspace cannot receive a message, and the input says so.</li>
  <li><strong>What persists</strong>: everything, it is a directory and a database on the server: the clone, the
    dependencies, the Claude login in the person's home.</li>
  <li><strong>What does not</strong>: work that is not pushed, if the workspace is deleted. Keep branches short and pull
    requests small; the loop of Larapilot and Partitura wants that anyway.</li>
  <li><strong>Memory</strong>: PHP-FPM pools are on demand and a stopped workspace costs nothing; the Claude Code
    process is released after ten idle minutes and resumed on the next message.</li>
  <li><strong>Sandboxes</strong> live next to the workspace, one per conversation that asked for one (see
    <a href="/docs/agent/#work-sandboxes">Sandboxes</a>), and go when it is deleted.</li>
</ul>

<h2 id="work-clients">Clients</h2>
<p>A client on a project sees it and its staging site as preview, with its Larapilot or Partitura dashboard behind the same login, and what is shared with the project's clients in its <em>Access</em> and <em>Infrastructure</em> tabs: passwords, folders, servers. No chat, no workspace, no repository, terminal or files, no cost.</p>
<p>It is the role for the person who pays: they follow what is in review and what shipped without opening another
  tool, and without an email thread. If a client should also talk to the project, give them the PM role on it in
  <a href="/docs/project-settings/#setup-members">Settings → Members &amp; roles</a>; from then on they have a workspace there and need a
  Claude plan of their own. On their other projects they stay what they were.</p>
<?php },
];
