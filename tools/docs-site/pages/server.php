<?php

return [
    'path' => '/docs/server/',
    'title' => 'On the server',
    'nav' => 'On the server',
    'h1' => 'On the server',
    'description' => 'Linux users, PHP-FPM pools, Caddy, systemd units and the privileged helper: what Studio does on the server, and how it is kept apart.',
    'og' => ['title' => 'On the server', 'kicker' => 'Docs · Deep dive'],
    'body' => function () { ?>

<p><code>studio-admin</code> is a bash script with root, allowed to the <code>studio</code> user through sudo for a
  fixed list of commands. Names travel as arguments and are validated against <code>[a-z0-9-]</code>; secrets travel
  as JSON on stdin; the answer is one JSON object. Studio calls it from queued jobs.</p>
<div class="table-wrap">
  <table>
    <thead><tr><th>Command</th><th>Does</th></tr></thead>
    <tbody>
      <tr><td><code>project-bootstrap &lt;key&gt;</code></td><td>For a repository Studio just created: a new app (Laravel with Laravel Boost and Larapilot, Symfony with Symfony AI Mate and Partitura, Bedrock, or a small PHP app), installed, committed and pushed.</td></tr>
      <tr><td><code>project-create &lt;key&gt;</code></td><td>Linux user, clone with the deploy token, what the app is made with when the project does not say, database, its settings (<code>.env</code>, <code>.env.local</code>), build, migrations or WordPress's install, PHP-FPM pool, Caddy host, the services of the project settings (cron, workers, Horizon, Reverb, Pulse, the project's own commands) and the access check when the project has rules. Returns the framework and the folder served, whether the site serves its toolkit's dashboard, the commit, the token of the Larapilot or Partitura API or WordPress's administrator.</td></tr>
      <tr><td><code>project-deploy &lt;key&gt;</code></td><td>Fetch, reset to the branch, build, migrate, run the project's own command, restart the services. Returns the commit and, again, what the repository is.</td></tr>
      <tr><td><code>project-configure</code>, <code>workspace-configure</code></td><td>Apply changed project settings to the site or to one preview: services, cron, PHP version and pool, Caddy host and access check.</td></tr>
      <tr><td><code>project-delete &lt;key&gt;</code></td><td>Removes services, host, pool, database, user and files.</td></tr>
      <tr><td><code>workspace-create &lt;user&gt; &lt;key&gt;</code></td><td>Linux user <code>ws-&lt;user&gt;</code> if new, the env file with the person's tokens, clone with their token, database copied from the site, <code>.env</code>, build, custom skills registered, pool, Caddy host, the bridge as a systemd service.</td></tr>
      <tr><td><code>workspace-env</code></td><td>Rewrites the tokens (the git token and user name, the provider's variables for the agent, the Claude credential) and restarts the bridge.</td></tr>
      <tr><td><code>workspace-start</code>, <code>-stop</code>, <code>-status</code>, <code>-delete</code></td><td>What they say. Stop also kills the person's processes in that directory; delete removes the workspace's sandboxes too.</td></tr>
      <tr><td><code>sandbox-create &lt;user&gt; &lt;key&gt; &lt;id&gt;</code>, <code>sandbox-delete</code></td><td>For the worktree the bridge made for a conversation: its <code>.env</code>, a copy of the workspace's database, the build and a preview host; and their removal.</td></tr>
      <tr><td><code>claude-login</code>, <code>claude-status</code>, <code>claude-logout</code>, <code>claude-forget</code></td><td>The official <code>claude auth</code> of the person, in the folder of one of their Claude accounts (<code>~/.claude</code> or <code>~/.claude-&lt;name&gt;</code>); forget removes a folder, never following its links.</td></tr>
      <tr><td><code>git-cli &lt;host&gt;</code></td><td>Installs the agents' CLI of a git host (<code>gh</code>, <code>glab</code>, the Azure CLI) the first time a workspace on it needs it.</td></tr>
      <tr><td><code>update-check</code>, <code>update-start [force]</code>, <code>update-channel</code>, <code>update-auto</code></td><td>For the System page: ask <code>studio-update</code> what the channel would install, start <code>studio-update.service</code> or <code>studio-update-force.service</code> (their own units, so they outlive the queue worker they restart), switch the channel and the nightly timer.</td></tr>
      <tr><td><code>system-update-start</code>, <code>system-update-auto</code></td><td>Start <code>studio-update system</code> as <code>studio-system-update.service</code>, switch the nightly server update. Neither starts while an update of Studio or of the server runs.</td></tr>
    </tbody>
  </table>
</div>
<p>Two drivers in Studio: <code>local</code> points every workspace at one bridge on the developer's machine, for
  working on Studio itself; <code>native</code> is the one the installer configures. A workspace keeps the driver it
  was created with.</p>

<h2 id="deep-dive-security">Security</h2>
<ul>
  <li><strong>Accounts</strong>: invite-only; email and password with two-factor and passkeys; roles, read on each
    project, enforced by policies on every page and action.</li>
  <li><strong>Previews and sites</strong>: served over HTTPS by Caddy. A preview runs with <code>APP_DEBUG=true</code>:
    every project host is behind the Studio login and the project assignment, narrowed by the
    <a href="/docs/project-settings/">access rules</a> (address lists, branch overrides), which Caddy checks before the app
    sees the request. Studio's own session cookie never reaches a
    project host.</li>
  <li><strong>Bridge</strong>: listens on the loopback only, one port per workspace, with a token per workspace. Its
    callbacks carry a second token per workspace that Studio stores hashed and matches on every request.</li>
  <li><strong>Root</strong>: only <code>studio-admin</code>, through sudo, for named commands with validated arguments.
    Studio never runs shell commands of its own.</li>
  <li><strong>Secrets</strong>: git and Claude tokens, bridge and callback tokens, webhook secrets, MCP server headers
    and the token of the Larapilot or Partitura API are encrypted at rest with the app key. On the server, each person's tokens sit in a root-owned file
    readable by their Linux user only, and git gets the token from the environment through an askpass helper, never
    from a file.</li>
  <li><strong>The agent</strong>: runs as <code>ws-&lt;user&gt;</code>; Unix permissions keep it out of other people's
    homes and out of the project sites; managed settings deny reading the login files (<code>~/.claude-*</code> too)
    and disable bypass mode. It is not a kernel boundary between two workspaces of the same person. Its browser
    carries only the pass of the preview host it works on, and Chromium keeps its own sandbox.</li>
  <li><strong>Infrastructure</strong>: connector accounts are the administrators', checked and stored encrypted; their
    pages ask for the password again. Members reach only the rows attached to their projects and the actions handed
    to their role, checked on the server for every call, and every action is logged with who did it.</li>
  <li><strong>Updates</strong>: <code>studio-update</code> runs as root and installs the release tags of the repository
    in <code>studio.env</code> (and, on a beta server, the head of main). Whoever can push such a tag, or push to main
    for beta servers, can run code as root on every server that updates from it: protect the tags and the branch, sign
    them, and list the allowed keys in <code>/etc/studio/update-signers</code> so an unsigned or foreign build is
    refused. Turn the nightly updates off to read each release before installing it.</li>
  <li><strong>Transport</strong>: HTTPS everywhere; Studio's loopback listener on 8081 serves only the TLS question,
    the access check of protected hosts and the bridges' callbacks.</li>
</ul>
<p>For zero public exposure put the server on a tailnet; then every person needs the client. Most agencies will keep
  Studio public with two-factor on.</p>
<?php },
];
