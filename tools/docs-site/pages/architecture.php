<?php

return [
    'path' => '/docs/architecture/',
    'title' => 'Architecture and the bridge',
    'nav' => 'Architecture',
    'h1' => 'Architecture',
    'description' => 'Laravel 13, Livewire 4, Reverb, a Node bridge per workspace and one bash helper with root: how a message travels and what the bridge sends back.',
    'lead' => 'Laravel 13, Livewire 4 with Flux, Fortify, Reverb. A Node bridge per workspace. One bash helper with root.',
    'og' => ['title' => 'Architecture', 'kicker' => 'Docs · Deep dive'],
    'body' => function () { ?>

<?= tree(<<<'TREE'
browser ──WebSocket / HTTP──▶ Studio (Laravel) ──HTTP──▶ bridge (in the workspace) ──stdin/stdout──▶ claude -p
   ▲                              ▲                              │
   └──── Reverb broadcasts ───────┴──── POST /api/bridge/events ──┘      <span class="c">per-workspace callback token</span>

Studio ──sudo──▶ studio-admin     <span class="c">create sites and workspaces, deploy, start, stop (JSON in, JSON out)</span>
Studio ──HTTPS──▶ &lt;key&gt;.&lt;domain&gt;   <span class="c">GET /larapilot/api/specs, /metrics</span>
Git host ──webhook──▶ Studio      <span class="c">push on the deploy branch → deploy the site</span>
studio-update (root) ──▶ /opt/studio <span class="c">the channel's newest build: system step, build, migrate, switch, or roll back</span>
Caddy  ──ask──▶ Studio            <span class="c">may I issue a certificate for this host?</span>
Caddy  ──forward_auth──▶ Studio   <span class="c">may this visitor open this site or preview? (projects with access rules)</span>
Studio ──HTTPS──▶ MCP servers     <span class="c">the Test button; the chats reach them from the workspace</span>
Studio ──HTTPS──▶ git hosts, clouds <span class="c">Tools → Git, the Repository tab, Home's git cards; the connectors' pages</span>
bridge ──stdio──▶ Playwright MCP  <span class="c">the agent's browser, signed in to the preview with the person's pass</span>
TREE, 'How the pieces talk') ?>

<div class="layers">
  <div class="layer"><strong>App\Bridge\BridgeClient</strong><p>Sends turns, permission answers and interrupts to
    the bridge, warms the process of the next turn, and tells it with every turn where to call back and with which
    token.</p></div>
  <div class="layer"><strong>App\Bridge\IngestBridgeEvents</strong><p>Turns the bridge's events into messages,
    permission requests, status changes and <code>ConversationUpdated</code> broadcasts. <code>text_delta</code> is
    broadcast only, never stored.</p></div>
  <div class="layer"><strong>App\Workspaces\WorkspaceManager</strong><p>Picks the driver: <code>LocalDriver</code>
    for development, <code>NativeDriver</code> for workspaces on this server through the helper.</p></div>
  <div class="layer"><strong>App\Server\StudioAdmin</strong>, <strong>ProjectSites</strong><p>The client of the
    helper, and the lifecycle of a project site: create, deploy, destroy, the push webhook.</p></div>
  <div class="layer"><strong>App\Git\Providers</strong><p><code>GitHub</code>, <code>GitLab</code>,
    <code>Bitbucket</code>, <code>AzureDevOps</code>, <code>Hub</code> behind one <code>GitProvider</code>: who a token belongs to, where it
    may create repositories, the repository itself, the push webhook and how its deliveries are verified, the git user
    name and the variables the agent's CLI, Larapilot and Partitura read.</p></div>
  <div class="layer"><strong>App\Models\ProjectMember</strong>, <strong>ProjectResource</strong><p>A person's
    role on a project (<code>User::roleIn</code> reads it, and says administrator for an administrator everywhere);
    a connector's row attached to a project, with the roles that see it, the roles that act on it and the actions
    handed over.</p></div>
  <div class="layer"><strong>App\Infrastructure\Connectors</strong>, <strong>App\Infrastructure\Git\Forges</strong><p>The
    infrastructure connectors and the git hosts behind one model: accounts, sections with their columns, filters and
    actions, and the API client that runs them; the same console draws a connector page, Tools → Git and a
    project's Repository tab.</p></div>
  <div class="layer"><strong>App\Workspaces\Sandboxes</strong><p>A conversation's sandbox: the worktree the
    bridge makes, the helper's database, build and preview host, merge, push and removal.</p></div>
  <div class="layer"><strong>App\Server\Updates</strong><p>Reads the updater's state for
    <em>Administration → System</em> and asks the helper to check, to start an update (forced or not), to switch the
    channel or the nightly timer.</p></div>
  <div class="layer"><strong>App\Server\SiteAccess</strong>, <strong>SitePass</strong><p>The access rules of a
    host (always the Studio login, narrowed by address lists and branch overrides) and the one-time token and per-host pass that let a Studio member in.</p></div>
  <div class="layer"><strong>App\Models\ProjectMcpServer</strong>, <strong>App\Mcp\McpProbe</strong><p>The MCP
    servers of a project, with their encrypted header and roles, and the <code>initialize</code> call behind
    <em>Test</em>.</p></div>
  <div class="layer"><strong>Jobs</strong><p><code>ProvisionWorkspace</code>, <code>StartWorkspace</code>,
    <code>StopWorkspace</code>, <code>SendTurn</code>, <code>AnswerPermission</code>, <code>RefreshWorkspaces</code>,
    <code>ProvisionProjectSite</code>, <code>DeployProjectSite</code>, <code>ConfigureProjectSite</code>,
    <code>DestroyProjectSite</code>, <code>DestroyWorkspace</code>, <code>ProvisionSandbox</code>,
    <code>RemoveSandbox</code>, <code>SyncWorkspaceCredentials</code> on the database queue, so a clone or a build
    never blocks a page.</p></div>
</div>

<h3>Events the bridge sends</h3>
<div class="table-wrap">
  <table>
    <thead><tr><th>Event</th><th>Studio does</th></tr></thead>
    <tbody>
      <tr><td><code>init</code></td><td>Keeps the session id and the model; the conversation is working</td></tr>
      <tr><td><code>text_delta</code></td><td>Broadcasts the slice to the open chat; nothing stored</td></tr>
      <tr><td><code>text</code>, <code>thinking</code></td><td>Stores an assistant message (reasoning hidden unless Details is on)</td></tr>
      <tr><td><code>tool_use</code>, <code>tool_result</code></td><td>Stores the call and folds the result under it; images in a result are kept on Studio's disk for the chat</td></tr>
      <tr><td><code>task</code></td><td>A subagent started or finished: the status and times of its card</td></tr>
      <tr><td><code>permission_request</code></td><td>Creates the pending request; the conversation waits</td></tr>
      <tr><td><code>permission_resolved</code></td><td>Marks the request if it was still open; working again</td></tr>
      <tr><td><code>result</code></td><td>Idle (or failed), keeps cost and usage, closes dangling questions as denied</td></tr>
      <tr><td><code>error</code></td><td>A red notice; the conversation is failed until the next message</td></tr>
      <tr><td><code>status</code></td><td>Broadcast only (rate limits, background task notes)</td></tr>
      <tr><td><code>plan_usage</code></td><td>Keeps the plan's usage (five-hour window, week) on the Claude account</td></tr>
      <tr><td>anything else</td><td>Stored raw and hidden, so a renderer added later can show it</td></tr>
    </tbody>
  </table>
</div>

<h2 id="deep-dive-bridge">The bridge</h2>
<p>A zero-dependency Node service in <code>bridge/</code>. It starts, per conversation,
  <code>claude -p --output-format stream-json --input-format stream-json --include-partial-messages --verbose
  --permission-mode &lt;mode&gt; --permission-prompt-tool stdio</code>, keeps stdin open so the next turn is one more
  line, and resumes with <code>--resume &lt;session&gt;</code> after the idle release. A <code>control_request</code>
  of kind <code>can_use_tool</code> is held until Studio answers; the answer is written back as a
  <code>control_response</code>.</p>
<div class="table-wrap">
  <table>
    <thead><tr><th>Method</th><th>Path</th><th>Body</th></tr></thead>
    <tbody>
      <tr><td>GET</td><td><code>/health</code></td><td>open: version and uptime only</td></tr>
      <tr><td>GET</td><td><code>/info</code></td><td>version, workspace directory, sessions</td></tr>
      <tr><td>POST</td><td><code>/conversations/{key}/turns</code></td><td><code>{text, session_id?, permission_mode?, model?, effort?, auth?, account?, claude_dir? | api_key?, mcp_servers?, browser?, sandbox?, stack?, attachments?, callback: {url, token}}</code> → 202, or 409 while a turn is still running; <code>mcp_servers</code> is <code>{name: {type: "http", url, headers}}</code>, <code>browser</code> is <code>{url, cookies}</code> (the preview and the person's pass), <code>sandbox</code> the name of a sandbox to run in, <code>stack</code> what the project is made with (<code>{framework, public_dir, env_file}</code>), for the agent's context; a change of any of the others starts a new process</td></tr>
      <tr><td>DELETE</td><td><code>/conversations/{key}</code></td><td>stops its Claude Code and forgets it (a deleted conversation)</td></tr>
      <tr><td>POST</td><td><code>/conversations/{key}/permissions/{request_id}</code></td><td><code>{behavior: allow|deny, message?}</code></td></tr>
      <tr><td>POST</td><td><code>/conversations/{key}/interrupt</code></td><td>asks Claude Code to stop its turn, session kept; ends the process of the other agents, or of a Claude Code that does not answer</td></tr>
      <tr><td>POST</td><td><code>/conversations/{key}/steer</code></td><td><code>{text, uuid, attachments?}</code>: one more message for the turn that is running, read at its next step (Claude Code)</td></tr>
      <tr><td>POST</td><td><code>/conversations/{key}/mode</code></td><td><code>{permission_mode}</code>: another mode from now on, without a new process</td></tr>
      <tr><td>PUT</td><td><code>/conversations/{key}/attachments?name=</code></td><td>the request body as a file for the next message, kept beside the workspace</td></tr>
      <tr><td>GET</td><td><code>/conversations/{key}/context</code></td><td>what fills the model's context, by kind</td></tr>
      <tr><td>POST</td><td><code>/conversations/{key}/rewind</code></td><td><code>{uuid, dry_run?}</code>: the files as they were before that message</td></tr>
      <tr><td>POST</td><td><code>/conversations/{key}/tasks/{id}/stop</code></td><td>stops one background task or subagent</td></tr>
      <tr><td>GET</td><td><code>/files/search?q=</code></td><td>the files whose name matches, for the <code>@</code> of the chat</td></tr>
      <tr><td>GET</td><td><code>/skills</code></td><td>custom skills from <code>.larapilot/skills</code>, <code>.partitura/skills</code> and <code>.claude/skills</code></td></tr>
      <tr><td>POST</td><td><code>/models</code></td><td><code>{agent: claude|cursor, cursor_dir?, api_key?, claude_dir?}</code> → models for the chat picker (Cursor: <code>agent models</code>; Claude: Models API, gateway cache, or aliases)</td></tr>
      <tr><td>POST</td><td><code>/sandboxes</code></td><td><code>{name, branch, base?}</code> → 201: a git worktree of the workspace on a new branch</td></tr>
      <tr><td>GET, DELETE</td><td><code>/sandboxes/{name}</code></td><td>its branch and state; remove it (its Claude Code stopped first, <code>?branch=1</code> deletes the branch too)</td></tr>
      <tr><td>POST</td><td><code>/sandboxes/{name}/commit</code></td><td><code>{message}</code> commits what the sandbox holds, before a merge</td></tr>
      <tr><td>POST</td><td><code>/run</code></td><td><code>{command}</code> → 202 with the run; refused with 422 when not on the allowlist (one-shot commands without a terminal, for scripts)</td></tr>
      <tr><td>GET</td><td><code>/run</code>, <code>/run/{id}</code></td><td>recent runs, one run with its output so far</td></tr>
      <tr><td>POST</td><td><code>/run/{id}/kill</code></td><td>stop a run</td></tr>
      <tr><td>GET</td><td><code>/git</code></td><td>branch, status, stat, diff of the working tree</td></tr>
      <tr><td>GET</td><td><code>/git/log?limit=</code>, <code>/git/branches</code>, <code>/git/commit/{sha}</code></td><td>history with parents and refs; local and remote branches; one commit with stat and patch</td></tr>
      <tr><td>POST</td><td><code>/git/checkout</code>, <code>/git/fetch</code></td><td><code>{branch}</code> switches the working tree; fetch with prune</td></tr>
      <tr><td>POST</td><td><code>/git/commit</code>, <code>/git/discard</code>, <code>/git/stash</code></td><td><code>{message}</code> stages everything and commits (concluding an open merge); <code>{path}</code> or nothing throws changes away; <code>{pop}</code> stashes or brings the newest stash back</td></tr>
      <tr><td>POST</td><td><code>/git/pull</code>, <code>/git/push</code></td><td>pull with a merge; push, setting the upstream on <code>origin</code> the first time</td></tr>
      <tr><td>POST</td><td><code>/git/merge</code>, <code>/git/merge/abort</code>, <code>/git/revert</code></td><td><code>{branch}</code> merges into the current branch (a conflict leaves it open); abort it; <code>{sha}</code> adds a commit that undoes one</td></tr>
      <tr><td>POST, DELETE</td><td><code>/git/branches</code></td><td><code>{branch, from}</code> creates a branch and switches to it; <code>?branch=</code> deletes a merged local branch</td></tr>
      <tr><td>GET</td><td><code>/files?path=</code>, <code>/files/read?path=</code></td><td>one folder (folders first, <code>.git</code> hidden); a file's text with the hash of its bytes, or <code>binary</code> / <code>too_large</code></td></tr>
      <tr><td>PUT</td><td><code>/files</code></td><td><code>{path, content, hash}</code> writes atomically; 409 when the file no longer matches <code>hash</code></td></tr>
      <tr><td>PUT</td><td><code>/files/upload?path=</code></td><td>the request body as a new file (the drive's <em>Copy / Move into the workspace</em>), <code>&amp;overwrite=1</code> to replace</td></tr>
      <tr><td>POST</td><td><code>/files</code>, <code>/files/rename</code></td><td><code>{path, type}</code> creates a file or folder; <code>{from, to}</code> renames or moves</td></tr>
      <tr><td>GET</td><td><code>/files/download?path=</code></td><td>a file's bytes, streamed</td></tr>
      <tr><td>POST</td><td><code>/files/zip</code>, <code>/files/unzip</code></td><td><code>{paths}</code> zips items of one folder next to them; <code>{path}</code> extracts a zip next to it, over nothing that exists, within <code>BRIDGE_UNZIP_MAX</code></td></tr>
      <tr><td>GET</td><td><code>/shell?cols=&amp;rows=</code></td><td><code>Upgrade: studio-shell</code> → 101 and one socket of newline-delimited JSON (<code>data</code>, <code>resize</code> in; <code>data</code>, <code>exit</code> out): the login shell on a terminal, for the Terminal tab through the SSH gateway</td></tr>
      <tr><td>DELETE</td><td><code>/files?path=</code></td><td>a file, or a folder with its contents; never the workspace itself</td></tr>
    </tbody>
  </table>
</div>
<p>Every route but <code>/health</code> wants <code>Authorization: Bearer $BRIDGE_TOKEN</code>. With an
  <code>X-Studio-Sandbox: &lt;name&gt;</code> header, the <code>/git</code>, <code>/files</code> and <code>/run</code>
  routes work in that sandbox instead of the workspace. Environment: <code>BRIDGE_TOKEN</code>,
  <code>BRIDGE_PORT</code> (4455), <code>BRIDGE_HOST</code> (127.0.0.1), <code>WORKSPACE_DIR</code>,
  <code>CLAUDE_BIN</code>, <code>BRIDGE_IDLE_TTL</code> (600 s), <code>BRIDGE_FLUSH_MS</code> (100),
  <code>BRIDGE_LOCAL_LOAD_TIMEOUT</code> (300 s) and <code>BRIDGE_LOCAL_PROBE_MS</code> (15000) for
  <a href="/docs/local-inference/#local-waiting">a local model that is slow to arrive</a>,
  <code>BRIDGE_SANDBOX_ROOT</code> (where sandboxes go), <code>BRIDGE_BROWSER_MCP</code> (the Playwright MCP command;
  unset, no browser), <code>BRIDGE_STUDIO_AGENTS</code> (Studio's subagents and context, on by default), and the
  terminal and file limits in <a href="/docs/configuration/">Configuration</a>.</p>
<p class="aside">The protocol follows Claude Code's <code>stream-json</code> as documented by Spatie's Bloom.
  <code>--permission-prompt-tool stdio</code> is not in Anthropic's documentation: workspaces run Claude Code with
  auto-update off, so it changes only when you update it, and the bridge's tests, part of CI, run against a stand-in
  that speaks the protocol.</p>
<?php },
];
