<?php

return [
    'path' => '/docs/agent/',
    'title' => 'Subagents, the agent’s browser and sandboxes',
    'nav' => 'Subagents, browser, sandboxes',
    'h1' => 'Subagents, plan mode, skills',
    'description' => 'The full Claude Code CLI in the workspace: subagents as cards, plan mode, a headless browser signed in to the preview, and conversations in a sandbox.',
    'lead' => 'The chat is the full Claude Code CLI running in the workspace. What works in the terminal works here.',
    'og' => ['title' => 'Subagents, plan mode, skills', 'kicker' => 'Docs · Work'],
    'body' => function () { ?>

<?= clips(['plan'], ['caption' => '<strong>In motion.</strong> A slash lists the skills; a conversation in <em>Plan only</em> starts two subagents side by side and changes nothing.']) ?>

<?= shot('chat-plan', 'A Plan only conversation: two subagent cards side by side, one on the backlog and one on the open branches, then Claude\'s answer as a table', ['caption' => '<strong>Plan only, with subagents.</strong> "What is still missing for release 1.4?" Claude starts two subagents at once, one on the backlog and one on the open branches and pull requests: two cards side by side, each with its status, steps, time and report. The answer is a plan; nothing was changed.']) ?>
<div class="defs">
  <dl><dt>Subagents</dt><dd>Each subagent Claude starts is a card: what it was asked, its type, whether it is
    running, done, failed or stopped, its steps and time, the screenshots it took and its report. Those started
    together sit side by side. <em>Details</em> opens each step. The personas and the autopilot worker of Larapilot
    and Partitura use them.</dd></dl>
  <dl><dt>Studio's own</dt><dd>Every chat also gets <code>code-reviewer</code>, which reviews the diff, and, with the
    <a href="#work-browser">browser</a>, <code>browser-qa</code>, which checks a flow in the running app like a tester
    would (one per flow, in parallel). A short paragraph tells Claude about the preview and the sandbox it works in.
    The repository's own <code>.claude/agents</code> still apply.</dd></dl>
  <dl><dt>Plan mode</dt><dd><em>Plan only</em> in <a href="/docs/chat/#work-settings">Model &amp; mode</a>: Claude reads and
    proposes, touches nothing. The plan comes as a card: <em>approve</em> it and the
    work starts in the mode you pick there, or say what to change and Claude plans again.</dd></dl>
  <dl><dt>Skills and slash commands</dt><dd>Every <code>/larapilot-*</code> skill (<code>/mate-partitura-*</code> on
    Symfony), the project's custom skills and any other skill in the repository: type the command.</dd></dl>
  <dl><dt>MCP servers</dt><dd>Those in the repository's <code>.mcp.json</code> are loaded, with secrets from the
    workspace environment, Laravel Boost and Larapilot's own server included, or Symfony AI Mate and Partitura's; plus the remote servers added in the
    project's settings (see <a href="/docs/project-settings/#setup-mcp">MCP servers</a>) and Studio's <code>browser</code>.</dd></dl>
  <dl><dt>Hooks</dt><dd>The workflow hooks of Larapilot and Partitura and Claude Code hooks run as they would in an editor; their output
    is kept out of the chat.</dd></dl>
  <dl><dt>What the project is</dt><dd>Claude and Codex are told the framework, the folder served and which file holds this copy's
    settings, and the reviewers look for what goes wrong there: an N+1 in Laravel, a missing voter in Symfony, a nonce in
    WordPress. Your <code>CLAUDE.md</code> and <code>AGENTS.md</code> still say the rest.</dd></dl>
  <dl><dt>Not available</dt><dd>What needs a terminal's screen: the interactive command palette (<code>/config</code>,
    <code>/login</code>), voice.</dd></dl>
</div>

<h2 id="work-browser">The agent's browser</h2>
<p>Claude can look at what it builds. Every chat gets a headless Chromium on the server, signed in to the preview it works on as you.</p>
<div class="defs">
  <dl><dt>What it is</dt><dd><a href="https://github.com/microsoft/playwright-mcp">Playwright
    MCP</a>, the MCP server <code>browser</code> of the conversation. Studio installs it with its Chromium on the
    server; nothing runs in your own browser.</dd></dl>
  <dl><dt>What it sees</dt><dd>The preview of your workspace, or of the conversation's sandbox, with your own pass for
    that host: the same gatekeeper and access rules as you. A fresh pass comes with every message. It never gets
    Studio's own cookie.</dd></dl>
  <dl><dt>What it does</dt><dd>Opens pages, takes screenshots, reads the console and the failed requests: that never
    asks. Clicking, typing and filling forms ask for permission unless the mode allows edits.</dd></dl>
  <dl><dt>Screenshots</dt><dd>Kept on Studio's disk with the conversation, shown as thumbnails under the call that took
    them (and on the subagent's card), full size on a click. They are served only to who may read the conversation,
    and removed with it.</dd></dl>
</div>
<p>On by default; an administrator turns it off for a project in <a href="/docs/project-settings/#setup-settings-agent">Settings → Agent</a>.
  Ask for it in plain words ("open the orders page and check the filter on a phone") or let <code>browser-qa</code>
  do it after a change, in parallel with <code>code-reviewer</code> and <code>test-runner</code>. Looking never asks;
  clicking asks unless the mode allows edits. Cursor chats do not get this Playwright server: they use the project’s
  <code>.cursor</code> MCP and Studio’s <code>--approve-mcps</code> instead.</p>

<h2 id="work-sandboxes">Conversations in a sandbox</h2>
<p>Try two ideas at once, or let Claude work on something long while you go on in your workspace. <em>New → Conversation in a sandbox</em> starts a conversation in a copy of your workspace of its own.</p>
<ol class="numbered">
  <li><strong>The copy.</strong> A git worktree of your workspace on its own branch
    (<code>sandbox/&lt;handle&gt;-&lt;id&gt;</code>), with a copy of the workspace's database, its own build and its own
    preview at <code>&lt;handle&gt;-&lt;key&gt;--c&lt;id&gt;.&lt;domain&gt;</code>. It takes a moment to prepare; the
    chat says so.</li>
  <li><strong>The work.</strong> The conversation runs there, and the <em>Preview</em>, <em>Git</em>,
    <em>Terminal</em> and <em>Files</em> tabs follow it: open another conversation and they follow that one. Several
    sandboxes run at once without touching the workspace or each other. Queues run inline there; the scheduler and
    Reverb are off.</li>
  <li><strong>Keep it.</strong> <em>Merge into my workspace</em>, on the bar above the chat, commits what the sandbox
    holds and merges its branch into the branch of your workspace, all or nothing: a conflict leaves both as they
    are. Or <em>Push the branch</em>, in the same bar's menu, to open a pull request from it.</li>
  <li><strong>Drop it.</strong> <em>Remove the sandbox</em> deletes the worktree, its database and its preview, and
    asks whether to keep its branch or discard it too. Work not committed is lost. The conversation stays, to
    read.</li>
</ol>
<p>Up to 3 sandboxes per person by default; an administrator changes the number, or turns sandboxes off for a project,
  in <a href="/docs/project-settings/#setup-settings-agent">Settings → Agent</a>. Deleting a workspace deletes its sandboxes.</p>
<?php },
];
