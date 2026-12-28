<?php

return [
    'path' => '/docs/chat/',
    'title' => 'The chat, permissions and skills',
    'nav' => 'The chat',
    'h1' => 'The chat',
    'description' => 'The chat is Claude Code or Cursor with a face: permission cards, model, effort and mode, autopilot, plan only, skills as slash commands and Claude’s questions.',
    'lead' => 'Three panes: your conversations, the chat, and the right pane with the preview, the changes, the terminal and the files. The chat is Claude Code or Cursor, with a face.',
    'og' => ['title' => 'The chat', 'kicker' => 'Docs · Work'],
    'body' => function () { ?>

<?= shot('chat-tools-open', 'The chat with Details on: every command and its result expanded', ['caption' => '<strong>Details.</strong> Each tool call is a row with the command or the file; <em>Details</em> expands them all with their results, and shows the agent\'s reasoning when the model emits it.']) ?>

<div class="defs">
  <dl><dt>Messages</dt><dd>Yours on the right. The agent's as prose, with Markdown rendered and code inline. System
    notices, in red when something failed, say what to do.</dd></dl>
  <dl><dt>Streaming</dt><dd>Text arrives as it is typed over Reverb and grows in the browser without asking the server.
    Without a websocket the chat polls every few seconds while the agent works; when Reverb's socket drops, a short
    banner says so. Nothing is lost either way.</dd></dl>
  <dl><dt>Tools, as what they are</dt><dd>An edit is a diff, a command a terminal with its output, a search its matches, a
    plan a page to approve, the agent's to-do list a board that ticks itself. Files read and folders searched one after
    the other fold into one line. A call shows while it is being written, and one that waits for you says so.</dd></dl>
  <dl><dt>Follow-ups</dt><dd>While a turn still runs, <kbd>⏎</kbd> keeps your next message on the conversation and sends
    it when the turn ends; a further message joins the one waiting. <kbd>⌘/Ctrl</kbd>+<kbd>⏎</kbd> (or <em>Send now</em> on
    the chip) does not wait: Claude Code reads it at its next step without stopping, the other agents are interrupted
    and start again on it. × drops what waits.</dd></dl>
  <dl><dt>Scroll</dt><dd>The transcript sticks to the bottom only when you were already near it. Reading earlier
    messages while tools stream is left alone; <em>Jump to latest</em> brings you back.</dd></dl>
  <dl><dt>Speed</dt><dd>A message reaches the bridge as soon as it is sent, never through the queue where workspaces
    are built and sites deploy. Focusing the input starts Claude Code for the next turn already, with the model,
    mode and account it will run on, so the first message after a pause does not wait for it to boot; the process
    stays ten minutes after the last turn (<code>BRIDGE_IDLE_TTL</code>). The model and the effort of <em>Model &amp;
    mode</em> weigh most on the rest: Sonnet or Haiku with a low effort answer quickest.</dd></dl>
  <dl><dt>Sessions</dt><dd>A conversation keeps its agent session id. Close the laptop, come back tomorrow: the next
    message resumes with the same memory (Claude keeps it across model or mode changes; switching between Claude and
    Cursor starts the other CLI fresh). The title is the first message, trimmed.</dd></dl>
  <dl><dt>Stop</dt><dd><kbd>Esc</kbd>, or the square in place of <em>Send</em>. Claude Code is asked to stop and keeps its
    session, so the next message starts at once and nothing it learned is lost. If
    Studio still said “working…” while the bridge had nothing running, the chat frees the conversation on its own
    within a minute, with or without a websocket, and sends any queued follow-up.</dd></dl>
  <dl><dt>Status bar</dt><dd>Chips for the state, the Claude or Cursor account the next message runs on, the model, the
    effort (Claude) and the mode; a click opens <a href="#work-settings">Model &amp; mode</a>. A Claude subscription
    shows its plan's usage (the five-hour window and the week); an API key, the estimated cost of the last turn.</dd></dl>
  <dl><dt>Undo</dt><dd><em>Restore the files to before this message</em>, on a message of yours: what the agent edited since
    goes back to how it was, after a list of the files. What commands changed (a migration, a build) and the
    conversation stay. Claude Code only, on turns from 2.7 on.</dd></dl>
  <dl><dt>Memory</dt><dd>A ring by <em>Send</em> says how full the model's context is; it opens on what takes the room, with
    <em>Summarise to make room</em>, which Claude Code also does by itself when it is nearly full (the chat says so).</dd></dl>
  <dl><dt>Told when it needs you</dt><dd><em>Notify me when it asks or finishes</em>, in the conversation's menu: a notification
    of the browser when the tab is in the background. The same menu downloads the conversation as Markdown.</dd></dl>
  <dl><dt>Several at once</dt><dd>Open a new conversation for a separate topic. Conversations in your workspace share
    its branch, so keep one piece of work per conversation, or start it in a <a href="/docs/agent/#work-sandboxes">sandbox</a>
    of its own.</dd></dl>
  <dl><dt>Screenshots</dt><dd>Images in a tool's result, such as a <a href="/docs/agent/#work-browser">browser</a> screenshot or
    a picture the agent read, show as thumbnails under the call; a click opens one full size.</dd></dl>
  <dl><dt>The list</dt><dd>A dot per conversation: amber while the agent works, blue when it asks you something, red
    when it failed, green when it finished since you last opened it. The bin deletes one, after a confirmation; only
    its owner can.</dd></dl>
</div>
<?= shot('chat-dark', 'The same conversation in dark mode', ['caption' => '<strong>Light or dark.</strong> Studio follows the system appearance, or the choice in <em>Settings → Appearance</em>; the editor in the Files tab follows it too.']) ?>

<h2 id="work-input">The input</h2>
<p>It takes what a terminal agent's prompt takes, and what only a browser can. What the keys do now is written under it.</p>
<div class="table-wrap">
  <table>
    <thead><tr><th>Key</th><th>Does</th></tr></thead>
    <tbody>
      <tr><td><kbd>⏎</kbd>, <kbd>⇧</kbd>+<kbd>⏎</kbd></td><td>Send; a new line. On a touch keyboard <kbd>⏎</kbd> is a new line and the arrow sends</td></tr>
      <tr><td><kbd>/</kbd></td><td>The <a href="#work-skills">skills and commands</a> this conversation can start</td></tr>
      <tr><td><kbd>@</kbd></td><td>A file or a folder of the workspace, found by name as you type, put in the message as its path</td></tr>
      <tr><td><kbd>⇧</kbd>+<kbd>Tab</kbd></td><td>The next mode, also while the agent works: from <em>Plan only</em> to <em>Autopilot</em> without opening a dialog. An agent that cannot change on the way applies it from the next message</td></tr>
      <tr><td><kbd>↑</kbd>, <kbd>↓</kbd></td><td>In an empty input, your earlier messages of the conversation</td></tr>
      <tr><td><kbd>⌘/Ctrl</kbd>+<kbd>⏎</kbd></td><td>Allow what a permission card asks; with a message written while the agent works, send it now</td></tr>
      <tr><td><kbd>Esc</kbd></td><td>Close a menu, then stop the agent</td></tr>
    </tbody>
  </table>
</div>
<p><strong>Attachments.</strong> <em>+</em>, a paste or a drop: pictures the agent looks at, PDFs, logs, spreadsheets, up to 32 MB each
  (<code>STUDIO_ATTACHMENT_MAX_MB</code>). They go to your folder on the server, outside the repository, so nothing you attach is ever
  committed, and leave with the conversation. A draft stays in the input of its conversation when you look elsewhere.</p>

<h2 id="work-permissions">Permissions</h2>
<?= clips(['approve'], ['caption' => '<strong>In motion.</strong> A permission card before <code>migrate:fresh --seed</code>, and the modes of <em>Model &amp; mode</em> that decide what asks first.']) ?>
<p>Claude Code asks before running a tool its mode does not allow outright. In Studio the question is a card.</p>
<p>The card names the tool, shows the command, or the change as a diff before it is made, and the reason when Claude gives one. It stays
  over the input until you answer, wherever you have scrolled. <strong>Allow</strong>
  runs it with the input shown; <strong>Deny</strong> tells Claude the person declined, and the turn continues from
  there. While a question is open the conversation is marked <em>waiting for permission</em> in the sidebar, so a
  teammate glancing at the list sees who is blocked on whom.</p>

<div class="table-wrap">
  <table>
    <thead><tr><th>Preset</th><th>Claude Code mode</th><th>What runs without asking</th></tr></thead>
    <tbody>
      <tr><td>PM</td><td><code>default</code></td><td>Reads and the tools Claude Code auto-approves; edits and commands ask</td></tr>
      <tr><td>Developer, Administrator</td><td><code>acceptEdits</code></td><td>File edits in the workspace, <code>mv</code>, <code>cp</code>, <code>rm</code> and the like inside it included; other commands ask</td></tr>
      <tr><td>Client</td><td><code>plan</code></td><td>Nothing: a client cannot chat, the preset only applies if the role changes</td></tr>
    </tbody>
  </table>
</div>
<p>Bypass mode is disabled in every workspace by the managed settings. A question left unanswered when a turn ends is
  closed as denied. The decision, who took it and when, is stored with the conversation. The
  <a href="/docs/agent/#work-browser">agent's browser</a> never asks to look (open a page, take a screenshot, read the console);
  clicking and typing in it ask unless the mode allows edits.</p>

<h2 id="work-settings">Model, effort, autopilot</h2>
<p>Each conversation chooses the agent (Claude, Cursor, Codex, or the <a href="/docs/local-inference/">Local model</a> where the server has one) and how it runs. <em>Model &amp; mode</em> in the chat header opens the dialog; the choice applies from the next message. An agent keeps the conversation’s memory when you change model or mode; switching agent starts the other CLI fresh.</p>
<?= shot('chat-settings', 'The Model & mode dialog: model select, effort select, four modes', ['caption' => '<strong>Model &amp; mode.</strong> Agent, models from that agent, effort (Claude) and the permission mode of this conversation; below, the MCP servers and Studio tools this chat gets.']) ?>

<div class="table-wrap">
  <table>
    <thead><tr><th>Setting</th><th>Choices</th><th>Becomes</th></tr></thead>
    <tbody>
      <tr><td><strong>Agent</strong></td><td>Claude Code; Cursor’s CLI on your Cursor subscription; OpenAI’s Codex on your ChatGPT plan or API key; the Local model, an open model on the server itself, with no account</td><td>the bridge’s agent for the turn</td></tr>
      <tr><td><strong>Model (Claude)</strong></td><td>Loaded live from the workspace bridge: Anthropic’s Models API when the conversation uses an API key, else a Claude Code gateway cache if present, else Default plus the <code>fable</code> / <code>opus</code> / <code>sonnet</code> / <code>haiku</code> aliases. <code>config/studio.php</code> is the fallback and label hints when the bridge cannot list</td><td><code>--model</code></td></tr>
      <tr><td><strong>Effort</strong></td><td>Default, low, medium, high, extra high (<code>xhigh</code>), max: how much Claude thinks before it answers. Cursor has no separate effort here</td><td><code>--effort</code> (Claude only)</td></tr>
      <tr><td><strong>Model (Cursor)</strong></td><td>Loaded live with <code>agent models</code> for the signed-in Cursor account (Auto first). Your plan still decides what the CLI will accept; <code>cursor_models</code> in <code>config/studio.php</code> is only the fallback</td><td><code>--model</code>, with <code>--approve-mcps</code> and <code>--sandbox disabled</code></td></tr>
      <tr><td><strong>Model (Codex)</strong></td><td>Loaded live from Codex’s own catalogue for the account (Default first); <code>codex_models</code> in <code>config/studio.php</code> is the fallback. Effort applies</td><td><code>-m</code>, <code>model_reasoning_effort</code></td></tr>
      <tr><td><strong>Model (Local)</strong></td><td>The models installed on the server (<em>Administration → Local inference</em>); <em>Server default</em> follows the administrators’ choice</td><td>the model Ollama loads</td></tr>
      <tr><td><strong>Ask before actions</strong></td><td>Claude asks before edits and before commands it may not run on its own (below); on Cursor, ask mode</td><td><code>--permission-mode default</code> / Cursor <code>--mode ask</code></td></tr>
      <tr><td><strong>Ask, edits allowed</strong></td><td>File edits in the workspace run, and Claude Code counts <code>mkdir</code>, <code>touch</code>, <code>mv</code>, <code>cp</code>, <code>rm</code> and <code>sed</code> on its files among them; other commands ask. On Cursor, the CLI acts with <code>--force</code></td><td><code>acceptEdits</code></td></tr>
      <tr><td><strong>Autopilot</strong></td><td>No questions: Claude Code's classifier reviews each action before it runs; the turn goes to the end on its own</td><td><code>auto</code></td></tr>
      <tr><td><strong>Plan only</strong></td><td>Reads, reasons and proposes; changes nothing</td><td><code>plan</code></td></tr>
    </tbody>
  </table>
</div>
<p><strong>Codex and the Local model cannot stop to ask</strong>, so for them each mode is a sandbox of the CLI's own
  instead of a question: <em>Plan only</em> and <em>Ask before actions</em> read, search and answer, and change nothing;
  <em>Ask, edits allowed</em> edits files and runs commands inside the workspace, with the rest of the server out of
  reach; <em>Autopilot</em> runs without a sandbox. They write their answer whole when it is ready, not letter by
  letter.</p>
<p><strong>When a provider does not get through</strong> (an outage, a limit reached, a sign-in that expired) and the
  server has <a href="/docs/local-inference/">local inference</a>, the chat offers <em>Continue on the local model</em>:
  the conversation goes on there, starting fresh. Without waiting for a failure, <em>Go local</em> under the chat's
  title does the same at any time, and <em>New → Conversation on the local model</em> starts one there: see
  <a href="/docs/local-inference/#local-direct">Use it directly</a>.</p>
<p>Which modes a person may pick follows their role on the project: <code>modes_by_role</code> in
  <code>config/studio.php</code>; the role's starting mode is <code>permission_mode</code>. Bypass mode, the one with no review at all, is not offered and is disabled in
  every workspace by the managed settings: autopilot is as far as it goes.</p>

<h3>Studio tools</h3>
<p>Claude Code gets Studio’s own subagents on every turn: <code>code-reviewer</code> on the diff,
  <code>test-runner</code> on Pest / PHPUnit / npm / Vitest / Playwright when present, and
  <code>browser-qa</code> when the project’s <a href="/docs/project-settings/#setup-settings-agent">browser</a> is on. The repository’s
  <code>.claude/agents</code> still apply and win on a shared name. Browser and sandboxes are project settings under
  <em>Agent</em>, on by default.</p>

<h3>What runs without asking</h3>
<p>In every mode but <em>Plan only</em>, three things run without a card: Claude Code's own read-only commands
  (<code>ls</code>, <code>cat</code>, <code>grep</code>, <code>git status</code>, <code>git diff</code>…); the everyday
  commands of the person's role, <code>allowed_tools</code> in <code>config/studio.php</code> (Pest, PHPUnit,
  Pint, PHPStan, Vitest, Playwright, Cypress, <code>composer install</code>, <code>npm ci</code>,
  <code>npm run build</code>, <code>git add</code> / <code>commit</code> / <code>status</code> / <code>diff</code> /
  <code>log</code>, nothing that leaves the workspace), with those of the project's framework from
  <code>frameworks</code> there (<code>php artisan test</code>, <code>bin/console debug:*</code> and <code>lint:*</code>,
  <code>wp plugin list</code>); and what the person allowed for good.</p>
<p><strong>Always allow</strong> on a permission card runs the command and stops asking for it on that project, for
  that person: the rule Claude Code suggests (<code>composer require …</code>, any package), or, for a plain command,
  its runner and name with any arguments. A line with shell syntax (<code>&amp;&amp;</code>, pipes, redirections) gets no
  such button: it asks each time. The running conversation stops asking at once, and every later one gets the rule
  as <code>--allowedTools</code>. The rules are listed under <em>Runs without asking</em> in <em>Model &amp; mode</em>,
  where <strong>×</strong> takes one back.</p>

<h2 id="work-skills">Skills &amp; Claude's questions</h2>
<p>The chat is Claude Code: a skill is a slash command typed in the input, and Claude's questions come back as a card to answer.</p>
<h3>Skills</h3>
<p>Type <code>/larapilot-inception</code>, <code>/larapilot-triage</code>, <code>/larapilot-plan</code>,
  <code>/larapilot-implement</code>, <code>/larapilot-review</code> or any other skill, with the request after it, as
  you would in the terminal. On a Symfony project they are Partitura's: <code>/mate-partitura-inception</code>,
  <code>/mate-partitura-plan</code>, <code>/mate-partitura-implement</code> and the others. A project keeps its own
  skills in <code>.larapilot/skills/&lt;name&gt;/SKILL.md</code> (<code>.partitura/skills</code> on Symfony), committed
  with the code, and skills in Claude Code's own <code>.claude/skills/</code> count too:
  <code>/acme-predeploy-gate</code> works the same way. Add one from the chat with
  <code>/larapilot-custom-skill</code> or <code>/mate-partitura-custom-skill</code>; commit, and every workspace has it
  at the next start.</p>
<?= shot('chat-skills', 'The chat input with /lara typed and the menu of the Larapilot skills above it, each with its description', ['caption' => '<strong>"/" lists them.</strong> Typed at the start of the input, a slash opens what this conversation can start, filtered as you type: <kbd>⏎</kbd> or a click starts the highlighted one, <kbd>Tab</kbd> writes it so a request can follow, <kbd>Esc</kbd> closes the list.']) ?>
<p>The list holds the repository's skills (<code>.larapilot/skills</code>, <code>.partitura/skills</code>, <code>.claude/skills</code>) and commands
  (<code>.claude/commands/*.md</code>, a folder giving <code>folder:name</code>), then your own in your Claude folder
  (<code>~/.claude/skills</code>, <code>~/.claude/commands</code>) on the server, those Claude Code syncs from your
  account included (<code>~/.claude/skills/synced</code>); in a sandbox, the sandbox's. When none can be read, the
  menu says why. Studio
  reads it through the bridge the first time you type a slash, and again after a minute. Everywhere else in the input,
  <kbd>⏎</kbd> sends and <kbd>⇧</kbd>+<kbd>⏎</kbd> starts a new line.</p>

<h3>Claude's questions</h3>
<p>When a skill needs a decision (the effort of a Larapilot or Partitura setup, how fine the backlog is, the Git mode), Claude asks
  with its question tool and the chat shows a card: each question with its options and what they mean, one choice or
  several where the question allows it, and a field for an answer of your own. <em>Answer</em> sends the choices back to
  the same turn and Claude goes on; <em>Skip</em> lets it go on with its own judgement and say what it chose. The
  conversation waits for the card like it waits for a permission.</p>
<p>Questions reach you in <em>Ask before actions</em>, <em>Ask, edits allowed</em> and <em>Plan only</em>. Two cases
  keep them from you, both Claude Code's own: in <em>Autopilot</em> nothing waits for a person, so a question is
  refused and Claude goes on with its own choice; and a subagent cannot ask at all, so a skill that hands its
  interview to a subagent never shows the card. When Claude Code refuses a question, the chat says so in a notice,
  with what to do, instead of going on in silence; in Autopilot it also says which tools the classifier stopped.</p>
<?php },
];
