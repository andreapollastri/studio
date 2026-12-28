<?php

return [
    'path' => '/docs/configuration/',
    'title' => 'Configuration and local development',
    'nav' => 'Configuration',
    'h1' => 'Configuration',
    'description' => 'The settings of config/studio.php and the .env, and how to run Studio on your own machine with the local driver and the demo data.',
    'og' => ['title' => 'Configuration', 'kicker' => 'Docs · Deep dive'],
    'body' => function () { ?>

<p>The installer writes <code>/opt/studio/shared/.env</code>, which every release links. The keys that are Studio's own:</p>
<div class="table-wrap">
  <table>
    <thead><tr><th>Variable</th><th>Meaning</th></tr></thead>
    <tbody>
      <tr><td><code>STUDIO_DOMAIN</code></td><td>The domain every host hangs under</td></tr>
      <tr><td><code>STUDIO_DASHBOARD_HOST</code></td><td>Where the dashboard answers when it is not <code>studio.&lt;domain&gt;</code>; written, with <code>APP_URL</code> and <code>REVERB_HOST</code>, by <code>studio-domain dashboard</code> and <em>Administration → System</em>: <a href="/docs/updates/#setup-domain">change it there</a>, not by hand (the Caddyfile and <code>/etc/studio/studio.env</code> go with it)</td></tr>
      <tr><td><code>STUDIO_WORKSPACE_DRIVER</code></td><td><code>native</code> on a server, <code>local</code> while developing Studio</td></tr>
      <tr><td><code>STUDIO_GIT_PROVIDER</code>, <code>STUDIO_GIT_URL</code></td><td>Only the installer's: the host of the first administrator's token (<code>github</code>, <code>gitlab</code>, <code>bitbucket</code>, <code>azure</code> or <code>hub</code>, with the address of a self-managed GitLab, <code>https://dev.azure.com/&lt;organization&gt;</code> or the address of a Hub) and the CLI it preinstalls. Every host works whatever they say</td></tr>
      <tr><td><code>STUDIO_PHP_VERSIONS</code></td><td>The PHP versions a project can pick, kept by the installer, the updater and <em>Administration → System → PHP</em> in step with what is installed (<code>8.6</code>, or <code>8.5,8.6</code> once 8.5 is added)</td></tr>
      <tr><td><code>STUDIO_UPDATE_STATE</code>, <code>STUDIO_UPDATE_REPOSITORY</code></td><td>Where the updater leaves its state (<code>/var/lib/studio-update/state.json</code>); the repository the release links point at</td></tr>
      <tr><td><code>STUDIO_HELPER</code>, <code>STUDIO_HELPER_SUDO</code>, <code>STUDIO_HELPER_TIMEOUT</code></td><td>Path of <code>studio-admin</code>, whether to go through sudo, seconds a command may take (1200)</td></tr>
      <tr><td><code>STUDIO_INFERENCE_URL</code>, <code>STUDIO_INFERENCE_TOKEN</code>, <code>STUDIO_INFERENCE_TIMEOUT</code>, <code>STUDIO_INFERENCE_COMPLETION_TIMEOUT</code></td><td>Where the <a href="/docs/local-inference/">local models</a> answer (<code>http://127.0.0.1:11434</code>, the Ollama the installer or <em>Administration → Local inference</em> puts on the server; another machine's works the same, with the token it asks for; <em>Administration → Local inference</em> sets both from the page, and that comes first); seconds Studio waits for its API (5) and for a code completion (12). The models Studio suggests are <code>config/inference.php</code></td></tr>
      <tr><td><code>STUDIO_BRIDGE_PORT_BASE</code></td><td>Bridges listen on 127.0.0.1 at base + workspace id (42000)</td></tr>
      <tr><td><code>STUDIO_CALLBACK_URL</code>, <code>STUDIO_BRIDGE_TIMEOUT</code></td><td>Where bridges post events: <code>http://127.0.0.1:8081/api/bridge/events</code> on a server; seconds Studio waits for a bridge (15)</td></tr>
      <tr><td><code>STUDIO_LOCAL_BRIDGE_URL</code>, <code>STUDIO_LOCAL_BRIDGE_TOKEN</code>, <code>STUDIO_LOCAL_APP_URL</code></td><td>The one bridge and preview of the local driver</td></tr>
      <tr><td><code>REVERB_*</code>, <code>VITE_REVERB_*</code></td><td>Websockets for the live chat; Caddy proxies <code>/app</code> and <code>/apps</code> on the Studio host to Reverb</td></tr>
      <tr><td><code>BRIDGE_FILE_MAX</code></td><td>Bridge: largest file the Files tab opens or saves, in bytes (512 KB)</td></tr>
      <tr><td><code>BRIDGE_RUN_TIMEOUT</code>, <code>BRIDGE_RUN_OUTPUT</code>, <code>BRIDGE_RUN_HISTORY</code></td><td>Bridge: seconds a terminal command may run (600), bytes of output kept (200 KB), runs remembered (20)</td></tr>
    </tbody>
  </table>
</div>
<p><code>config/studio.php</code> holds the permission preset and the allowed modes per role, the
  model and effort fallbacks (live lists come from the bridge for the chat agent), and the terminal shortcuts. What changes per project (services, access rules, MCP servers)
  lives in the project settings, not in files.
  <code>/etc/studio/studio.env</code> holds what the helper and the updater need: the domain, the paths, the PHP that
  runs Studio, the repository releases come from (<code>STUDIO_REPO</code>), <code>AUTO_UPDATE</code>,
  <code>UPDATE_CHANNEL</code> (<code>stable</code> or <code>beta</code>), <code>SYSTEM_UPDATE</code> (the nightly
  <a href="/docs/updates/#setup-server-updates">server update</a>, on by default) and <code>SYSTEM_REBOOT</code> (off by default).</p>

<h2 id="deep-dive-local">Local development</h2>
<?= code(<<<'TXT'
composer setup && php artisan studio:make-admin
composer run dev # server, queue, logs, vite · add: php artisan reverb:start
cd ~/code/some-laravel-or-symfony-app && BRIDGE_TOKEN=local-bridge-token WORKSPACE_DIR=$PWD node ~/code/studio/bridge/bin/bridge.js
TXT, 'bash', 'Terminal') ?>
<p>The bridge drives the <code>claude</code> on your machine with your login. Create a project in Administration, add
  yourself, open it: with the <code>local</code> driver the workspace is running at once and the chat talks to that
  bridge, no git or Claude account needed. <code>php artisan db:seed --class=DemoSeeder</code> gives the agency of
  the screenshots, password <code>password</code> for everyone.</p>
<?= code(<<<'TXT'
composer test # pint, phpstan, pest
cd bridge && npm test # node:test with a stand-in Claude CLI
bash tests/installer/studio-update.test.sh # the updater in a sandbox
TXT, 'bash', 'Checks') ?>
<?php },
];
