<?php

return [
    'path' => '/docs/local-inference/',
    'title' => 'Local inference: open models on your own server',
    'nav' => 'Local inference',
    'h1' => 'Your own AI agent, on your own server',
    'description' => 'Studio installs Ollama and open coding models on the server itself: an AI agent with no account anywhere, code completion in the editor, and nothing that leaves the machine. Which model for which CPU, GPU and RAM.',
    'lead' => 'Studio can run <strong>open models on the server itself</strong>. No account, no key, no bill by the token, and nothing of a project leaves the machine: prompts, code and answers stay where your repositories already are. It is the agent for the day a provider is down or a limit is reached, for the client whose code may not go to a third party, and for the team that wants to depend on nobody.',
    'og' => ['title' => 'Local inference', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<h2 id="local-why">Why run the model yourself</h2>
<div class="defs">
  <dl><dt>The data stays yours</dt><dd>A model that runs on your server has no provider behind it. Nothing is sent, stored
    or logged elsewhere, so there is no further data processor to add to your GDPR records, no transfer to a model
    provider to justify and no retention policy of theirs to read: the code and the conversation never leave the machine you already answer for.</dd></dl>
  <dl><dt>Always there</dt><dd>When a provider does not answer (an outage, a limit reached, a sign-in that expired) the
    chat offers <em>Continue on the local model</em>, and the work goes on.</dd></dl>
  <dl><dt>Nothing to buy per seat</dt><dd>Everyone on the server finds the <em>Local model</em> among the agents, with
    nothing to connect. The cost is the server's.</dd></dl>
  <dl><dt>Studio stands on its own</dt><dd>With local inference a fresh installation has an agent before anyone has
    connected an account: Claude, Cursor and Codex become choices, not requirements.</dd></dl>
</div>

<h3 id="local-who">Who it is for</h3>
<div class="defs">
  <dl><dt>Developers</dt><dd>An agent that reads the repository, edits it and runs the tests when your plan is used up,
    and code completion in the editor that costs nothing.</dd></dl>
  <dl><dt>Agencies</dt><dd>Clients under NDA, public bodies, health and finance: the answer to “where does our code go?”
    is “nowhere”.</dd></dl>
  <dl><dt>Hosting providers</dt><dd>GPU servers with Studio and its models preinstalled: an AI workspace you can offer
    without reselling anyone's API. The installer takes <code>STUDIO_INFERENCE=yes</code>.</dd></dl>
  <dl><dt>Sysadmins</dt><dd>One systemd service on the loopback, no open port, settings in a drop-in, updates with the
    server's own, and an uninstall that takes it all away.</dd></dl>
</div>

<h2 id="local-install">Install it</h2>
<p>Two ways, the same result.</p>
<ul>
  <li><strong>With Studio.</strong> The installer's sixth question, <em>Local inference (optional)</em>, shows the
    server's processor, memory and GPU and installs it when answered yes. It is off by default.</li>
  <li><strong>Later.</strong> <em>Administration → Local inference → Install</em>, on any server already running.</li>
</ul>
<p>Either way Studio installs <a href="https://ollama.com">Ollama</a> as a service of its own, bound to
  <code>127.0.0.1</code>, and downloads the model that fits the server, plus a small one for the editor's code
  completion where there is room for both. A model is a download of gigabytes: it goes on in the background, and the
  page follows it.</p>
<?= code("sudo -u studio php /opt/studio/current/artisan studio:inference            # where things are\nsudo -u studio php /opt/studio/current/artisan studio:inference recommend  # the model that fits this server\nsudo -u studio php /opt/studio/current/artisan studio:inference install    # the runtime and that model", 'bash') ?>

<h3 id="local-page">The page</h3>
<div class="defs">
  <dl><dt>This server</dt><dd>Threads, memory, every GPU with its own memory, and the free disk for models.</dd></dl>
  <dl><dt>People can run conversations on the local models</dt><dd>The switch. Off, the models stay on the server and
    nobody is offered them.</dd></dl>
  <dl><dt>New conversations start on the local model</dt><dd>Off, a conversation starts on each person's own agent, and
    on the local model for who has none. On, it starts on the local model for everyone who has not chosen another
    in <em>Settings → Accounts</em>: see <a href="#local-direct">Use it directly</a>.</dd></dl>
  <dl><dt>Installed models</dt><dd>What the runtime has, with size and context; <em>Make default</em> chooses the one
    conversations start on; the bin removes one.</dd></dl>
  <dl><dt>Models for coding</dt><dd>The list below, each row marked with how it would run <em>here</em>: <em>Runs on the
    GPU</em>, <em>Runs on the CPU</em>, <em>GPU and CPU together: slower</em>, <em>Fits, but slow without a GPU</em>,
    <em>Not for this server</em>. One is <em>Suggested for this server</em>.</dd></dl>
  <dl><dt>Another model of the Ollama library</dt><dd>Any tag, by name. A conversation needs a model that can use tools;
    the page says when one cannot.</dd></dl>
  <dl><dt>Memory and speed</dt><dd>The context every model is loaded with (64k by default, the least Ollama recommends
    for a coding agent; memory grows with it), how long a model stays in memory, how many conversations it answers
    at once, and the compact context that halves its memory.</dd></dl>
</div>

<h2 id="local-models">Which model for which server</h2>
<p>Open-weight models from known labs that call tools reliably, which is what an agent is made of. <strong>GPU</strong>
  is the memory that keeps the model wholly on the GPU, the fast way; <strong>CPU only</strong> is the server memory
  without one, and how it goes there. Sizes are the default 4-bit builds of the Ollama library, as of December 2026.</p>
<h3 id="local-models-small">Small VPS</h3>
<p>4–8 vCPU · 8–16 GB RAM · no GPU</p>
<?= table(['Model', 'GPU', 'CPU only', 'Download', 'Good for'], [
    ['<code>qwen3.5:4b</code>', '6&nbsp;GB', '8&nbsp;GB · usable', '3.4&nbsp;GB', 'Explanations, small edits, commit messages. Not for long tasks'],
    ['<code>qwen3.5:9b</code>', '12&nbsp;GB', '16&nbsp;GB · usable', '6.6&nbsp;GB', 'The safe choice for a 16 GB server: everyday fixes and reviews'],
    ['<code>mimo-v2.6:9b</code>', '12&nbsp;GB', '16&nbsp;GB · usable', '6.6&nbsp;GB', 'Same size, trained for code and agent workflows'],
]) ?>
<h3 id="local-models-medium">Large VPS, or a 16 GB GPU</h3>
<p>8–16 vCPU · 24–32 GB RAM, or an RTX 4060 Ti 16 GB, RTX 5070 Ti, T4</p>
<?= table(['Model', 'GPU', 'CPU only', 'Download', 'Good for'], [
    ['<code>gpt-oss:20b</code>', '16&nbsp;GB', '24&nbsp;GB · usable', '14&nbsp;GB', 'Codex\'s own default open model: dependable tool calls, and a large VPS runs it without a GPU'],
    ['<code>devstral-small-2:24b</code>', '24&nbsp;GB', '32&nbsp;GB · slow', '15&nbsp;GB', 'Built for coding agents: explores a repository and edits several files. Wants a GPU'],
]) ?>
<h3 id="local-models-large">One 24 GB GPU</h3>
<p>RTX 3090 / 4090, L4, A5000, or 32–48 GB RAM for the mixtures of experts</p>
<?= table(['Model', 'GPU', 'CPU only', 'Download', 'Good for'], [
    ['<code>qwen3-coder:30b</code>', '24&nbsp;GB', '32&nbsp;GB · usable', '19&nbsp;GB', 'The coding specialist: fast on a 24 GB GPU, and the best choice for a 32 GB server without one'],
    ['<code>qwen3.8:27b</code>', '24&nbsp;GB', '32&nbsp;GB · slow', '18&nbsp;GB', 'The strongest all-rounder on one 24 GB GPU: long multi-step tasks'],
    ['<code>muse-glimmer:30b</code>', '24&nbsp;GB', '32&nbsp;GB · slow', '18&nbsp;GB', 'Tuned for tool use, long tasks and recovering from failures'],
]) ?>
<h3 id="local-models-xl">One 48 GB GPU</h3>
<p>A6000, L40S, 2 × 24 GB, or 64 GB RAM for the mixtures of experts</p>
<?= table(['Model', 'GPU', 'CPU only', 'Download', 'Good for'], [
    ['<code>qwen4:35b-a3b</code>', '48&nbsp;GB', '64&nbsp;GB · usable', '37&nbsp;GB', 'The newest open model for coding and agents, with a 1M context'],
]) ?>
<h3 id="local-models-xxl">GPU server</h3>
<p>80 GB and more: A100 / H100 80 GB, or several GPUs</p>
<?= table(['Model', 'GPU', 'CPU only', 'Download', 'Good for'], [
    ['<code>gpt-oss:120b</code>', '80&nbsp;GB', '96&nbsp;GB · slow', '65&nbsp;GB', 'Deeper reasoning on hard problems, on one 80 GB GPU'],
    ['<code>devstral-2:123b</code>', '96&nbsp;GB', 'not advised', '75&nbsp;GB', 'Mistral\'s full coding-agent model: two 48 GB GPUs or more'],
    ['<code>qwen3-coder:480b</code>', '320&nbsp;GB', 'not advised', '290&nbsp;GB', 'The flagship, for a multi-GPU server and a team that runs everything in house'],
]) ?>
<h3 id="local-models-editor">For the editor, on any of them</h3>
<p>next to the conversations' model</p>
<?= table(['Model', 'GPU', 'CPU only', 'Download', 'Good for'], [
    ['<code>qwen2.5-coder:1.5b</code>', '2&nbsp;GB', '2&nbsp;GB · quick', '1&nbsp;GB', 'Code completion on any server, without a GPU too'],
    ['<code>qwen2.5-coder:7b</code>', '6&nbsp;GB', '6&nbsp;GB', '4.7&nbsp;GB', 'Better completions, whole blocks at a time: for a server with a GPU'],
]) ?>
<?= callout('<strong>Without a GPU</strong> a model answers at the pace of the processor. The small ones and the mixtures of experts (<code>gpt-oss</code>, <code>qwen3-coder:30b</code>, <code>qwen4</code>), which compute only a few billion parameters per token, stay usable; a dense model of 24 billion parameters and more takes minutes a turn. The page marks which is which on your server.', 'tip') ?>

<h2 id="local-agent">The agent</h2>
<p>The <em>Local model</em> is one of the agents of <a href="/docs/chat/#work-settings">Model &amp; mode</a> and of
  <a href="/docs/accounts/">Settings → Accounts</a>. It is Codex's open-source harness pointed at the server's model,
  so it works like an agent, not like a chat:</p>
<ul>
  <li>reads, searches and edits the repository, and runs its commands and tests;</li>
  <li>resumes its session from one message to the next;</li>
  <li>follows <code>AGENTS.md</code> and the repository's skills, started with <code>/skill</code> in the chat like any other;</li>
  <li>uses the project's MCP servers, the repository's <code>.mcp.json</code> and Studio's <a href="/docs/agent/#work-browser">browser</a>;</li>
  <li>writes the commit messages of the <em>Changes</em> tab when it is the agent you work with.</li>
</ul>
<p>It cannot stop to ask, so each mode is a sandbox: <em>Plan only</em> and <em>Ask before actions</em> read and answer
  and change nothing; <em>Ask, edits allowed</em> edits and runs commands inside the workspace, with the rest of the
  server out of reach; <em>Autopilot</em> runs without a sandbox.</p>
<?= callout('<strong>What to expect.</strong> An open model on one server is not the best commercial agent. It is slower without a GPU, loses the thread sooner on long tasks, and writes its answer whole instead of letter by letter. On a 24 GB GPU the models above work through real tasks; on a small VPS they explain, review and make small edits. Keep your own account for the hard work and the local model for the rest, or for the day the other does not answer.', 'note') ?>

<h3 id="local-direct">Use it directly</h3>
<p>The local model is not only for emergencies. Work on it whenever you want, with or without an account anywhere.</p>
<div class="defs">
  <dl><dt>With nothing connected</dt><dd>It simply is your agent. No account to add, nothing to set up: the workspace
    opens and every conversation starts on the server's model.</dd></dl>
  <dl><dt>For one conversation</dt><dd><em>New → Conversation on the local model</em>, next to the usual one. A good
    place for the code that should not go to a provider.</dd></dl>
  <dl><dt>For the conversation that is open</dt><dd><em>Go local</em>, under the chat's title: one click, a
    confirmation, and it goes on with the server's model. It starts fresh there, as with any change of agent.</dd></dl>
  <dl><dt>For all of yours</dt><dd><em>Settings → Accounts → New conversations → Local model</em>. Your providers stay
    connected, a choice away in the <em>New</em> menu and in <em>Model &amp; mode</em>.</dd></dl>
  <dl><dt>For the whole installation</dt><dd><em>Administration → Local inference → New conversations start on the local
    model</em>. Studio works on its own model first: everyone who has not chosen another agent starts there, and
    reaching a provider is each person's own, deliberate click. The setting for an agency whose rule is “the code
    stays here unless someone decides otherwise”.</dd></dl>
</div>

<h3 id="local-fallback">When a provider does not get through</h3>
<p>A conversation whose turn failed on Claude, Cursor or Codex shows <em>Continue on the local model</em>. One click
  and it goes on there: it starts fresh, so say where you were, and <em>Model &amp; mode</em> switches it back whenever
  you want.</p>

<h2 id="local-completion">Code completion in the editor</h2>
<p>While you type in the <a href="/docs/right-pane/">Files tab</a>, a small model suggests the rest of the line, or the
  next few, in grey: <kbd>Tab</kbd> takes it, <kbd>Esc</kbd> leaves it. It reads the lines around the cursor, on the
  server, and nothing else. <em>Administration → Local inference → Code completion in the editor</em> chooses the model;
  <em>Completion</em> under the editor turns it off for you alone.</p>

<h2 id="local-security">Security and privacy</h2>
<div class="defs">
  <dl><dt>No port, no password to leak</dt><dd>Ollama listens on <code>127.0.0.1</code> alone; the installer opens nothing
    in the firewall. It has no password of its own: whoever can run commands on the server, the agents in the
    workspaces included, can ask it for text, and nothing more.</dd></dl>
  <dl><dt>No account, no key</dt><dd>The local agent runs with no credential at all, in a folder of its own in the
    person's home (<code>~/.codex-local</code>), apart from their Codex sign-ins.</dd></dl>
  <dl><dt>Nothing leaves</dt><dd>The only download is the model itself, from the Ollama library. Prompts and code go
    from the workspace to the loopback and back.</dd></dl>
  <dl><dt>Yours to remove</dt><dd><em>Uninstall</em> takes the service away, and the models too if you ask. Conversations
    that ran on it stay, to read or to switch to another agent.</dd></dl>
</div>
<p>Another machine can serve the models instead (a GPU box next to the server): <code>STUDIO_INFERENCE_URL</code> in
  Studio's <code>.env</code> names its Ollama, and Studio uses what answers there.</p>
<?php },
];
