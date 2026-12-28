<?php

return [
    'path' => '/docs/accounts/',
    'title' => 'Your accounts: Claude, Cursor, Codex, git and SSH keys',
    'nav' => 'Your accounts',
    'h1' => 'Your accounts',
    'description' => 'Each person brings their own Claude subscription or API key, Cursor subscription, ChatGPT plan or OpenAI key for Codex, git accounts and SSH keys, stored encrypted and handed only to their own workspaces.',
    'lead' => 'Each person brings their own accounts, as many as they work with, stored encrypted and handed only to their own workspaces. <em>Settings → Accounts</em> (<em>My accounts</em> in the user menu; the old address <code>settings/connections</code> redirects there) has a tab for each: <em>Claude</em>, <em>Cursor</em>, <em>Codex</em>, <em>Git</em> and <em>SSH keys</em>. Groups of projects say which accounts each project uses. Where the administrators installed <a href="/docs/local-inference/">local inference</a>, the <em>Local model</em> is one more agent, with nothing to connect.',
    'og' => ['title' => 'Your accounts', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<h3 id="setup-accounts-claude">Claude accounts</h3>
<?= shot('accounts', 'Settings → Accounts, Claude tab: subscriptions and an API key, one marked default, with their state', ['caption' => '<strong>Settings → Accounts → Claude.</strong> Every subscription and API key, which one is the default, and whether each is signed in.']) ?>
<p>Subscriptions and API keys, side by side; one is your <strong>default</strong>. For a Claude Pro, Max or Team plan,
  <em>Add a Claude account → Subscription</em> opens a terminal with Claude Code's own <code>claude auth login</code>,
  running as you in your home on the server, in a folder of its own for that account (<code>~/.claude</code> for the
  first, <code>~/.claude-&lt;name&gt;</code> for the others; they share your sessions, agents and skills). Open
  Anthropic's sign-in page, approve with the Claude account of that plan, and paste the code into the terminal, where
  Claude Code waits for it: Studio is the terminal and nothing more, it has no field of its own for the code and never
  sees or keeps the login. Anthropic does not let a platform collect, store or forward claude.ai credentials, which is
  why Studio takes no <code>setup-token</code>; signing in to the unmodified Claude Code where a platform hosts it is
  what its terms allow. With an Anthropic Console account, add the API key: Studio keeps it encrypted and sends it with
  each message of the projects that use it. The login folders and the kept keys are denied to the agent itself.</p>
<p>The account goes with every message: changing it needs no restart, and a conversation resumes where it was on the
  new account. The status bar of the chat says which account the next message runs on and why; a subscription shows
  its plan's usage, as Claude Code itself reports it, kept per account.</p>

<h3 id="setup-claude-terms">Anthropic's terms</h3>
<p>Studio runs the unmodified Claude Code that Anthropic publishes, and nothing stands between the person, that
  binary and Anthropic: the way Anthropic's <a href="https://code.claude.com/docs/en/legal-and-compliance"
 >Legal and compliance</a> page allows Claude Code on a hosted platform. What that asks
  of everyone involved:</p>
<ul>
  <li><strong>Whoever runs a Studio for a team accepts Anthropic's Commercial Terms of Service.</strong> Preinstalling
    or running Claude Code in a product or service of yours, hosted sandboxes included, is covered by them. The
    author of Studio is not a party to it: the operator of each installation is.</li>
  <li><strong>Each person authenticates with their own credentials, and their use is billed to them</strong>: a
    subscription signed in to Claude Code in their own home, or an API key of their own Console account (or one
    their organisation's Console hands them). Studio never pays for, resells or brokers Claude on anyone's behalf:
    it holds no subscription, accepts no <code>setup-token</code>, and keeps a key only to hand it to that person's
    own Claude Code.</li>
  <li><strong>A subscription is personal.</strong> One Pro or Max plan used by several people through Studio would be
    both brokering and a breach of Anthropic's consumer terms. For a team, a Claude Team or Enterprise plan (a seat
    per person) or API keys are the natural choice; the limits of Pro and Max assume ordinary individual use, and
    parallel sandboxes, subagents and autopilot spend them fast.</li>
  <li><strong>Nothing in Claude Code is modified or restricted.</strong> Both of its sign-in methods stay available,
    the server updates it from npm as Anthropic publishes it, and the login in every <code>~/.claude*</code> folder is
    read by the CLI alone: denied to the agent, never read, copied or logged by Studio, its bridge or its helper.
    Studio asks the CLI (<code>claude auth status</code>) whether someone is signed in, and that is all it knows.</li>
  <li><strong>Studio is an independent project</strong>, not affiliated with or endorsed by Anthropic. Claude and
    Claude Code are trademarks of Anthropic, PBC, named here to say what Studio runs.</li>
</ul>
<p>This is not legal advice: for an installation others will use, read the page above and, in doubt, ask Anthropic.</p>

<h3 id="setup-accounts-cursor">Cursor subscriptions</h3>
<p>A conversation can run on Cursor instead of Claude, chosen in <a href="/docs/chat/#work-settings">Model &amp; mode</a>.
  <em>Settings → Accounts → Cursor</em> keeps your Cursor subscriptions, as many as you have, each one yours alone.
  <em>Add a Cursor subscription</em> asks for a name and opens a terminal with Cursor's own <code>agent login</code>,
  running as you in your home on the server, in a folder of its own for that subscription (<code>~/.cursor</code> for
  the first, <code>~/.cursor-&lt;name&gt;</code> for the others). Open the sign-in page the terminal prints, approve with
  the Cursor account of that subscription, and come back: the terminal finishes on its own when Cursor has accepted
  the sign-in, and nothing is pasted into Studio. Studio shows the terminal and takes no part in the sign-in; it asks
  the CLI (<code>agent status</code>) whether you are signed in, and that is all it knows. An API key is not a
  subscription: it is billed apart, and Studio does not keep one.</p>

<h3 id="setup-cursor-terms">Cursor's terms</h3>
<p>Studio runs the unmodified Cursor CLI that Cursor publishes (<code>agent login</code>, <code>agent status</code>,
  <code>agent logout</code>), and nothing stands between the person, that binary and Cursor. What that asks of
  everyone involved:</p>
<ul>
  <li><strong>Each person authenticates with their own account, and their use is billed to them.</strong> The sign-in
    is their own <code>agent login</code> in their own home. Studio never pays for, resells or brokers Cursor on
    anyone's behalf: it holds no subscription and no API key.</li>
  <li><strong>A subscription is personal.</strong> One plan used by several people through Studio would be sharing the
    login. For a team, a seat per person.</li>
  <li><strong>Nothing in the CLI is modified.</strong> The server installs it from Cursor's own installer, and the login
    in every <code>~/.cursor*</code> folder is read by the CLI alone: denied to the agent, never read, copied or logged
    by Studio, its bridge or its helper.</li>
  <li><strong>Studio is an independent project</strong>, not affiliated with or endorsed by Anysphere. Cursor is a
    trademark of Anysphere, Inc., named here to say what Studio runs.</li>
</ul>
<p>Cursor has not published a page that says, as Anthropic does for Claude Code, that the CLI may run on a hosted
  platform. The CLI is documented for the machine it runs on, including a remote one, and its use draws on the
  subscription: that is the shape Studio follows. This is not legal advice: for an installation others will use, read
  <a href="https://cursor.com/terms-of-service">Cursor's terms</a> and, in doubt, ask Cursor.</p>

<h3 id="setup-accounts-codex">Codex accounts</h3>
<?= shot('accounts-codex', 'Settings → Accounts, Codex tab: the default agent of new conversations with Local model among the choices, and a ChatGPT plan signed in', ['caption' => '<strong>Settings → Accounts → Codex.</strong> Above the tabs, the agent your new conversations start on, the server\'s own model among them.']) ?>
<p>A conversation can run on OpenAI's Codex, chosen in <a href="/docs/chat/#work-settings">Model &amp; mode</a>.
  <em>Settings → Accounts → Codex</em> keeps your accounts, as many as you have, of two kinds:</p>
<div class="defs">
  <dl><dt>A ChatGPT plan</dt><dd><em>Add a Codex account → ChatGPT plan</em> asks for a name and opens a terminal with
    Codex's own <code>codex login</code>, running as you in your home on the server, in a folder of its own for that
    plan (<code>~/.codex</code> for the first, <code>~/.codex-&lt;name&gt;</code> for the others). A server has no
    browser to come back to, so the CLI signs in with a device code: open the page the terminal prints, sign in with
    the ChatGPT account of that plan, and type the one-time code there. The page shows the link as a button and the
    code ready to copy; nothing is pasted into Studio. Your ChatGPT account has to allow it
    (<em>Settings → Security → Enable device code login</em> there; in a workspace, its administrator).</dd></dl>
  <dl><dt>An OpenAI API key</dt><dd>From <em>platform.openai.com → API keys</em>. Studio keeps it encrypted and hands it
    to Codex for your turns alone; the use is billed by the token on that account.</dd></dl>
</div>
<p>Studio asks the CLI (<code>codex login status</code>) whether a plan is signed in, and that is all it knows. Codex
  cannot stop to ask: each mode of <em>Model &amp; mode</em> is a sandbox of its own (see
  <a href="/docs/chat/#work-settings">Model, effort, autopilot</a>).</p>

<h3 id="setup-codex-terms">OpenAI's terms</h3>
<p>Studio runs the unmodified Codex CLI that OpenAI publishes (<code>codex login</code>, <code>codex login status</code>,
  <code>codex logout</code>, <code>codex exec</code>), installed from npm, and nothing stands between the person, that
  binary and OpenAI. What that asks of everyone involved:</p>
<ul>
  <li><strong>Each person authenticates with their own account, and their use is billed to them.</strong> A plan is
    signed in with their own <code>codex login</code> in their own home; a key is their own. Studio never pays for,
    resells or brokers OpenAI's models on anyone's behalf.</li>
  <li><strong>A plan is personal.</strong> One plan used by several people through Studio would be sharing the login.
    For a team, a seat per person, or API keys.</li>
  <li><strong>Nothing in the CLI is modified.</strong> The login in every <code>~/.codex*</code> folder is never read,
    copied or logged by Studio, its bridge or its helper, and Claude Code is denied it by its policy. Codex's own
    sandbox limits what it writes, not what it reads: like Cursor's CLI, it can read the rest of the same person's
    home, their other sign-ins included.</li>
  <li><strong>Studio is an independent project</strong>, not affiliated with or endorsed by OpenAI. Codex and ChatGPT are
    trademarks of OpenAI, named here to say what Studio runs.</li>
</ul>
<p>This is not legal advice: for an installation others will use, read
  <a href="https://openai.com/policies/">OpenAI's terms</a> and, in doubt, ask OpenAI.</p>

<h3 id="setup-accounts-local">The local model</h3>
<p>Nothing to add here. Where the administrators installed <a href="/docs/local-inference/">local inference</a>, the
  <em>Local model</em> shows among the agents of <em>New conversations</em> and of <em>Model &amp; mode</em>: an open
  model on the server itself, with no account and nothing that leaves the machine. A person with no account of
  their own starts on it, so a workspace always has an agent; a person with accounts chooses it here to start every
  conversation there, or reaches it for one conversation from the <em>New</em> menu and with <em>Go local</em> under
  a chat. See <a href="/docs/local-inference/#local-direct">Use it directly</a>.</p>

<h3 id="setup-accounts-git">Git accounts</h3>
<?= shot('accounts-git', 'Settings → Accounts, Git tab: git accounts with their host, login and commit identity', ['caption' => '<strong>Settings → Accounts → Git.</strong> Each account with its host, its login, the name and email its commits carry, and the state of its token.']) ?>
<p><em>Add an account</em>: the host (GitHub, GitLab, Bitbucket Cloud, Azure DevOps or Hub), a name and the token, with
  the scopes in <a href="/docs/git-hosts/">The git hosts</a> (and the address of a self-managed GitLab, of the Azure
  DevOps organization or of your Hub). Checked, edited and removed there too; <em>Tools → Git</em> opens them all in one
  <a href="/docs/git/">dashboard</a>. Add as many as you work with: a personal GitHub, the company's Azure DevOps
  organization, a client's self-managed GitLab, another GitHub for work. Each one keeps its token and the
  <strong>identity its commits carry</strong>: the name and email the provider gives (or the address it accepts for
  commits), which you can change, so the company account commits as <code>you@company.com</code> and the personal one
  with your own address. Studio verifies the token and reads the login; the first account's login also gives your
  handle, once: your previews are <code>&lt;handle&gt;-&lt;key&gt;.&lt;domain&gt;</code> and your Linux user on the
  server is <code>ws-&lt;handle&gt;</code>, whatever accounts come and go.</p>
<p>A workspace works with <strong>your account on the host of the project's repository</strong>: the one chosen for the
  project, else the one of its group, else your account on that host. Git pushes and the host's CLI opens pull
  requests as that account, and the clone's <code>git config user.name / user.email</code> is its identity. The CLI of
  a host is installed on the server the first time a workspace needs it. The token never sits in a file git can read:
  an askpass helper hands it to git from the environment, with the user name the host expects.</p>

<h3 id="setup-ssh-keys">SSH keys</h3>
<?= shot('accounts-ssh', 'Settings → Accounts, SSH keys tab: keys with their type and public half', ['caption' => '<strong>Settings → Accounts → SSH keys.</strong> Your keys, with the public half to copy to a server.']) ?>
<p>The keys the <a href="/docs/ssh/">SSH terminal</a> opens your connections with, and those of the projects where
  you are a developer. <em>New key</em> generates an Ed25519 or RSA key, or imports one you already use; the public
  half is there to copy to the server. Removing a key asks first, and says how many connections use it. Keys are
  stored encrypted and reach only the SSH gateway.</p>

<h3 id="setup-groups">Groups of projects</h3>
<p>On <em>Projects</em>, <em>New group</em>: Personal, Open source, Work, Clients… Each person's groups are their own, in
  the order they give them; a project moves in with <em>Move to group</em> in its menu. A group picks the
  <strong>Claude account</strong> its projects run on and the <strong>git account</strong> they push with; a git account
  applies only to the projects whose repository lives on its host, the others keep the account on theirs. A project
  may pick its own accounts (<em>Accounts for this project</em>), only for you: the other members work on it with
  theirs. Every card shows what the project runs on, and why (chosen for the project, from the group, your default,
  your account on that host).</p>

<?= callout(<<<'HTML'
<p><strong>Changing a git account</strong> (its token, or which one a project or group uses) restarts the
          bridge of the workspaces it moves, and only those; a running conversation picks up where it was. Removing an account
          stops what depends on it: no account on a project's host, no workspace there; no Claude account, no chat.</p>
HTML) ?>
<?php },
];
