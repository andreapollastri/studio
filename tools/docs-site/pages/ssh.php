<?php

return [
    'path' => '/docs/ssh/',
    'title' => 'SSH terminal and files',
    'nav' => 'SSH terminal',
    'h1' => 'SSH terminal',
    'description' => 'Real terminals in the browser to any server, opened from Studio’s server, with a file manager over SFTP, groups and sessions that stay open.',
    'lead' => '<em>Tools → SSH terminal</em>, for administrators, developers by default and whoever is a developer on at least one project: real terminals in the browser to any server, opened from Studio\'s server.',
    'og' => ['title' => 'SSH terminal', 'kicker' => 'Docs · Tools'],
    'body' => function () { ?>

<div class="defs">
  <dl><dt>Connections</dt><dd>Host, port, user and a key or a password, saved per person; favourites stay on top. A
    click opens a terminal; open as many as you like, in tabs or all side by side.</dd></dl>
  <dl><dt>Sessions stay open</dt><dd>Another page of Studio, a reload, even a closed tab: the shell keeps running on
    the server and the SSH page (or the project's Terminal tab) takes it back when you return, with what it wrote
    meanwhile. A session waits half an hour for you (<code>SSH_GATEWAY_LINGER</code>, in seconds), only for you;
    <em>×</em> ends it for good.</dd></dl>
  <dl><dt>Groups, search</dt><dd>Put connections in groups of your own, with a colour (Clients, Agency…), as in
    <a href="/docs/databases/">Databases</a>: from <em>Move to group</em> in a connection's menu, or in its form; the
    connections shared with you go in your groups too, and nobody else sees how you sorted them. A chip per group
    shows that group alone, or the connections in none; the search finds a name, a host, a project or a group.</dd></dl>
  <dl><dt>Keys</dt><dd>Generate Ed25519 or RSA 4096, or import yours (OpenSSH, PEM, PuTTY, with its passphrase, which is
    not kept). The page shows the public key and the command that adds it to <code>authorized_keys</code>. The same keys
    are in <a href="/docs/accounts/#setup-ssh-keys">Settings → Accounts → SSH keys</a>.</dd></dl>
  <dl><dt>Host keys</dt><dd>The first connection shows the server's fingerprint and asks; from then on a different key
    is refused.</dd></dl>
  <dl><dt>On a phone</dt><dd>Under the terminal, the keys a phone keyboard lacks (Esc, Tab, Ctrl, the arrows) and
    <em>Paste</em>. Paste reads the clipboard when the phone allows it. When it does not, a field opens: long-press
    there and paste, then <em>Insert</em>. The text is typed into the terminal as a paste, so a shell or an editor
    that asked for bracketed paste receives it as one paste.</dd></dl>
  <dl><dt>Files</dt><dd><em>Terminal ⇄ Files</em>, above the terminals (or <em>Browse files</em> in a connection's
    menu), turns a session into the file manager of its host, the same as a project's
    <a href="/docs/right-pane/#work-files">Files</a> tab: tree, editor, uploads of files and folders, drag and drop, <em>Move to…</em>,
    zip and unzip, download. It starts in your home on the server; the path bar goes anywhere else.</dd></dl>
  <dl><dt>Shared with a project</dt><dd>Tie a connection to a project and the administrators and the project's
    developers find host, port and user ready, tagged with your name, here and in the project's
    <a href="/docs/home-and-projects/#work-access">Access</a> tab. Each connects with a key or password of their own: credentials are never
    shared.</dd></dl>
</div>
<?= shot('ssh-files', 'The SSH page: connections in the groups Clients and Agency and one in no group, a search and a chip per group; a session switched to Files, the server\'s home in a tree, README.md open in the editor', ['caption' => '<strong>SSH → Files.</strong> The connections in their groups, with the search and a chip per group; a session on a server turned into its file manager; <em>Terminal</em> brings the shell back, as it was.']) ?>
<p>The file manager speaks SFTP from Studio's server with your own key or password, only to a host whose key was
  accepted in the terminal; zip and unzip run on the server and need <code>zip</code> and <code>unzip</code> there.
  It can do what you could do in the shell, nothing more.</p>
<p>Private keys and passwords are encrypted with <code>APP_KEY</code> and never reach the browser. The page asks Studio
  for a one-time ticket (60 seconds) and opens a WebSocket to the gateway, <code>studio-ssh</code>
  (<code>ssh-gateway/</code>, behind Caddy at <code>/ssh/ws</code>), which redeems the ticket on the loopback and only
  then sees host and secret. The page asks for your password again, as <em>Settings → Security</em> does.</p>
<?php },
];
