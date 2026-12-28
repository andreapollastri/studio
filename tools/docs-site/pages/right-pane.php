<?php

return [
    'path' => '/docs/right-pane/',
    'title' => 'The right pane: preview, Git, terminal, files',
    'nav' => 'The right pane',
    'h1' => 'The right pane',
    'description' => 'Doc, Preview, Git, Terminal, Files and Db beside the chat: where a conversation’s effect shows up, with a git client, an editor and a shell in the workspace.',
    'lead' => 'Where the conversation\'s effect shows up: <em>Doc</em>, <em>Preview</em>, <em>Git</em>, <em>Terminal</em>, <em>Files</em> and <em>Db</em>. Clients see the Preview only. In a conversation that runs in a <a href="/docs/agent/#work-sandboxes">sandbox</a>, they all follow it: its README, its preview, its changes, its files, its database. The arrows after the tabs open the pane full screen, and bring the conversations and the chat back as they were. The preview shows apps that refuse to be framed (<code>X-Frame-Options: DENY</code>): on project and preview hosts Caddy lets Studio, and only Studio, frame them.',
    'og' => ['title' => 'The right pane', 'kicker' => 'Docs · Work'],
    'body' => function () { ?>

<?= clips(['review'], ['caption' => '<strong>In motion.</strong> From the chat to the Git tab, the diff, the history, the files and the terminal of the same workspace.']) ?>

<div class="defs">
  <dl><dt>Doc</dt><dd>The README of the repository as a page (GitHub's Markdown: tables, code, task lists), with
    its pictures from the workspace; the other Markdown files at the top (CHANGELOG, CLAUDE.md…) are a click away.
    Raw HTML and <code>javascript:</code> links are left out, as in the chat.</dd></dl>
  <dl><dt>Preview</dt><dd>The app of your workspace on your branch, served by the server at
    <code>&lt;you&gt;-&lt;key&gt;.&lt;domain&gt;</code>. <em>Open</em> puts it in a tab, which always works; inside
    the pane the app must not forbid framing (<code>X-Frame-Options</code>). While the workspace is stopped, and for
    clients, the pane shows the project site.</dd></dl>
  <dl><dt>Git</dt><dd>A git client for the workspace: the working tree, the history, the branches, the stashes
    and the tags, read and run through the bridge; see <a href="#work-history">Git: changes, history &amp; branches</a>.
    It refreshes after every stored chat event while the tab is open.</dd></dl>
  <dl><dt>Terminal</dt><dd>A shell in your workspace, as you, without the agent in between; see
    <a href="#work-terminal">Terminal</a>.</dd></dl>
  <dl><dt>Files</dt><dd>The workspace's files in the browser, with the editor of VS Code; see <a href="#work-files">Files</a>.</dd></dl>
  <dl><dt>Db</dt><dd>The database client of <a href="/docs/databases/">Databases</a>, inside the pane. <em>Local</em>
    is your workspace's database (or the sandbox's), as its settings say (<code>.env</code>, <code>.env.local</code> on Symfony); <em>Develop</em> is the database of
    the project's own site, for who may open its shell; <em>Remote</em> lists the Databases connections tied to the
    project that your role may use. Develop and Remote ask for your password first, as Databases does; what each
    role may do (read or write, the production lock) is the same as there.</dd></dl>
  <dl><dt>Over SSH</dt><dd>The workspace is a directory on the server. A developer with SSH access can open it in
    an editor over SSH; the same Claude session resumes there with <code>claude --resume</code>.</dd></dl>
</div>
<?= shot('chat-doc', 'The right pane on Doc: the project\'s README with its picture, a code block and a table', ['caption' => '<strong>Doc.</strong> The README of the repository, as GitHub would show it.']) ?>
<?= shot('chat-db', 'The right pane on Db, Remote: a project\'s SQLite copy, read only, with its tables and the orders rows', ['caption' => '<strong>Db.</strong> Local, Develop or Remote: here a copy of the shop\'s database the project shares with its project managers, read only.']) ?>

<h2 id="work-files">Files</h2>
<p>A file manager and an editor for the workspace, in the right pane.</p>
<?= shot('files', 'The Files tab: the workspace tree on the left, Order.php open in the editor with PHP highlighting', ['caption' => '<strong>Files.</strong> The tree reads one folder at a time; the editor is Monaco, the component VS Code is built on.']) ?>
<div class="defs">
  <dl><dt>Browse</dt><dd>Folders open on click and load through the bridge; <code>.git</code> is never shown; the
    button next to the open tabs hides the tree when the editor needs the room.
    New file, new folder, rename, move and delete sit in the row menu; a folder is deleted with everything in it,
    after a confirmation.</dd></dl>
  <dl><dt>Upload</dt><dd>The arrow at the top of the tree uploads files or a whole folder, which keeps its tree;
    so does dropping them from the computer onto the tree or onto a folder. Up to
    <code>STUDIO_DRIVE_MAX_UPLOAD_MB</code> (512 MB) a file and a thousand files at a time: for more, upload a zip and
    extract it. A file that is already there is not replaced until you say so.</dd></dl>
  <dl><dt>Move</dt><dd>Drag a row onto a folder, or onto the empty part of the tree for the top; or <em>Move
    to…</em> in its menu, and pick the folder. Open editor tabs follow the file.</dd></dl>
  <dl><dt>Zip</dt><dd><em>Compress to zip</em> makes <code>&lt;name&gt;.zip</code> next to a file or folder;
    <em>Extract here</em> unpacks a zip next to it, into the one folder at its top or into a folder named after it,
    never over anything that exists. Nothing in an archive lands outside the workspace, and one that unpacks to
    more than <code>BRIDGE_UNZIP_MAX</code> (2 GB) is refused. <em>Download</em> saves a file; a folder downloads
    as its zip.</dd></dl>
  <dl><dt>Edit</dt><dd>Files open in tabs. Syntax highlighting follows the extension (PHP and Blade, JavaScript,
    TypeScript, CSS, JSON, Markdown, YAML, shell, SQL…), with VS Code's find, replace, multi-cursor and
    keyboard shortcuts. The theme follows Studio's light or dark mode.</dd></dl>
  <dl><dt>Save</dt><dd><kbd>⌘S</kbd> / <kbd>Ctrl+S</kbd> or the Save button. Every file carries the hash of
    its bytes from when it was opened; if Claude or a terminal command changed it meanwhile, the save is
    refused and the tab says so instead of overwriting.</dd></dl>
  <dl><dt>Limits</dt><dd>Binary files and files above <code>BRIDGE_FILE_MAX</code> (512 KB) are described,
    not opened. The editor is loaded on first use, so the rest of Studio stays light. Everything runs as the
    workspace's own Linux user, so what a person can edit here is exactly what they could edit over SSH.</dd></dl>
</div>
<?= shot('files-menu', 'The row menu of a folder in the Files tree: new file, new folder, upload files or a folder here, rename, move, compress, delete', ['caption' => '<strong>The row menu.</strong> New file, new folder and uploads inside a folder; rename, move, compress and delete for any row; download and extract for a file. A new name is typed in place.']) ?>
<?= shot('files-move', 'The Move dialog of the Files tab: the folders of the workspace, opened one by one, and the button that moves the file there', ['caption' => '<strong>Move to….</strong> Open the folder it goes into, then move it there.']) ?>

<h2 id="work-history">Changes, history &amp; branches</h2>
<p>The Git tab (once called Changes) is a git client for your workspace, or for the sandbox of the open conversation. Five views: the working tree, the history, the branches, the stashes and the tags. <em>Pull</em>, <em>Push</em> (or <em>Publish</em> for a branch the remote does not have yet) and <em>Fetch</em> sit on top.</p>
<?= shot('history', 'The History view: a commit graph with lanes and merge lines, each commit with its refs, author and age', ['caption' => '<strong>History.</strong> Every branch in one graph, with lanes and merges, refs as badges.']) ?>
<?= shot('history-commit', 'A commit opened from the History: message, author, date, the files it touched and the patch', ['caption' => '<strong>A commit.</strong> Click one for its message, author and date, the files it touched and the patch.']) ?>
<?= shot('branches', 'The Branches view: local branches with the current one marked, a Switch button, and the remote branches with Fetch', ['caption' => '<strong>Branches.</strong> Switch a branch and the preview and its access rule follow.']) ?>
<div class="defs">
  <dl><dt>Working tree</dt><dd>What is not committed yet: each file with an icon in the colour of its kind (PHP, Blade,
    JS/TS, CSS, config, docs, images, data, scripts…), its name in the colour of what happened to it (modified, new,
    deleted and struck through, renamed, in conflict), and the lines it adds and removes with a five-block bar, as on
    GitHub. Stage and unstage, discard, commit (or <em>Commit &amp; push</em>), amend the last commit. The wand in the
    message field has your agent write the message from the staged changes, or from every change: a quick model
    (<code>STUDIO_COMMIT_MESSAGE_MODEL</code>, Haiku) on your Claude account, your Codex account, or the server's own
    <a href="/docs/local-inference/">local model</a> when that is what you work with, apart from the conversation, in
    the style of the latest commits; edit it before committing. During a merge,
    pick a side for each conflicting file or edit it and mark it resolved, then commit to conclude or abort.</dd></dl>
  <dl><dt>History</dt><dd>The commits of all branches in date order, drawn as lanes the way editors do: a branch opens
    a lane, a merge closes it. Refs show as badges (branches, <code>origin/…</code>, tags); search by message, author
    or id. A commit opens with its message, author, date, files and patch, and its menu reverts it, cherry-picks it,
    resets to it, starts a branch or a tag from it.</dd></dl>
  <dl><dt>Branches</dt><dd>Local branches with their upstream and ahead/behind, remote branches. <em>Switch</em>
    checks one out in the workspace; the preview follows, and so does the access rule of that branch. Create, rename,
    merge into the current one (merge commit, squash or fast-forward), delete here or on the remote.</dd></dl>
  <dl><dt>Stashes and tags</dt><dd>Put changes aside to switch branch, bring them back with <em>Pop</em> or
    <em>Apply and keep</em>. Tag a commit, with a message for an annotated tag, and push one tag or all of them.</dd></dl>
</div>
<p>Everything acts on your own workspace, as your Linux user, with your git account on the repository's host. What
  cannot be undone asks first and says so; a force push says what it replaces.</p>

<h2 id="work-terminal">Terminal</h2>
<p>A tab in the right pane: a shell in your workspace, as you, without the agent in between.</p>
<?= shot('terminal', 'The Terminal tab: shortcut buttons over a shell, where an artisan command asked for a password twice and added the user', ['caption' => '<strong>Terminal.</strong> A real terminal: a command that asks for a password gets it, as over SSH. The shortcuts type their command into the shell.']) ?>

<p>It is your login shell on a real terminal, in the workspace directory (or the sandbox's worktree of the open
  conversation), as the workspace's Linux user. The workspace opens as <code>~/&lt;workspace&gt;</code>, a link
  the bridge makes in your home, so the prompt stays short and the same path works over SSH. It is the same user Claude Code runs as and SSH reaches. Prompts and
  passwords, colours, <kbd>Ctrl</kbd>+<kbd>C</kbd>, <code>tinker</code>, <code>vim</code>, <code>htop</code> and pipes
  work. The workspace's bridge runs it (on a terminal of Python's standard library, so nothing native is installed)
  and the SSH gateway carries it to the browser over its WebSocket, with a ticket Studio gives for one session and
  checks again when the gateway redeems it. git answers with your own token, as for the agent; the bridge's token and
  the API key it hands to conversations are not in the shell's environment.</p>
<p>The session stays open while you look at the preview, the changes or the files; when the shell ends (<code>exit</code>,
  <kbd>Ctrl</kbd>+<kbd>D</kbd>), <em>New shell</em> starts another. A phone gets the keys its keyboard lacks, and
  <em>Paste</em>, above the keyboard, as on the SSH page. At most <code>BRIDGE_MAX_SHELLS</code> (8) shells are open
  in a workspace at a time.
  The shortcuts are those of the project's framework (<code>frameworks</code> in <code>config/studio.php</code>): the
  backlog and <code>artisan</code>, Doctrine and <code>bin/console</code>, or <code>wp</code>. Clients have no terminal.</p>
<p><strong>Develop.</strong> For the project's administrators and developers, the switch at the top opens a shell
  on the project's own site, the deploy branch's at <code>&lt;key&gt;.&lt;domain&gt;</code>, not your workspace:
  as the site's user (<code>prj-&lt;key&gt;</code>), in its app, with the site's PHP version first in the path, so
  <code>php artisan</code>, <code>bin/console</code>, <code>wp</code> and Composer run as they do for the site. What changes there is live for whoever opens
  the site. As for the SSH hosts, your password is asked again first; every shell opened is in the security log.</p>
<p><strong>Remote.</strong> The switch at the top turns the tab into a shell on the project's SSH hosts: each
  SSH connection tied to the project (the app's user on its Cipi server, a staging box) is a button, and opens a
  terminal through the SSH gateway, as on the <a href="/docs/ssh/">SSH page</a>, with your own key or password and
  its host key checked. As there, your password is asked again first. The sessions stay open while you look at
  the preview or the changes. <em>Remote</em> shows only on a project with SSH connections tied to it, and only to
  those who may use SSH.</p>
<?php },
];
