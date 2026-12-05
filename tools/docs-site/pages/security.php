<?php

return [
    'path' => '/docs/security/',
    'title' => 'Security',
    'nav' => 'Security',
    'h1' => 'Security',
    'description' => 'What protects the git tokens, cloud credentials, SSH keys and passwords a Studio holds: accounts, two-factor, the server, and what stays with you.',
    'lead' => 'A Studio holds the team\'s git tokens, cloud credentials, SSH keys and passwords, on a server open to the internet. This is what stands between them and a stranger, what an administrator decides, and what is left to good habits.',
    'og' => ['title' => 'Security', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<?= shot('admin-system-security', 'Administration → System → Security: the two-factor requirement (optional, administrators, everyone) and the latest lines of the security log, each with its level, address and browser', ['caption' => '<strong>Administration → System → Security.</strong> Who must have two-factor set up, and the latest of the security log: a confirmed second factor, two refused sign-ins from the same address (fail2ban counts them), an administrator\'s sign-in.']) ?>

<h3>Accounts</h3>
<div class="defs">
  <dl><dt>Invite-only</dt><dd>Nobody signs up: an administrator creates each account and hands the first password
    over once. Passwords have twelve characters at least and are refused when they appear in the leaked lists
    (<em>Have I Been Pwned</em>'s range API: five characters of the hash leave the server, never the password).</dd></dl>
  <dl><dt>Second factor, required or not</dt><dd>After the password: an authenticator app, a passkey or security
    key of the same account, or a code by email — whichever each person set up in <em>Settings → Security</em>.
    <em>Administration → System → Security</em> makes one optional, required of the administrators, or of everyone.
    Whoever must and has none is sent to <em>Settings → Security</em> and nowhere else, and cannot remove the last
    one; <em>Administration → People</em> flags who still has to. A session opened through
    <a href="/docs/single-sign-on/">single sign-on</a> counts on the provider's second factor. Ask it at least of
    the administrators: they hold everything.</dd></dl>
  <dl><dt>Sessions</dt><dd>Twelve hours idle, then the sign-in page again. Changing your password closes your other
    sessions and kills every other remember-me cookie; a session ends by itself when the password changes
    elsewhere (an administrator's reset). "Remember me" lasts thirty days. The SSH terminal, the password manager,
    the databases and the infrastructure pages ask the password again after an hour
    (<code>AUTH_PASSWORD_TIMEOUT</code>).</dd></dl>
  <dl><dt>Attempts</dt><dd>Five a minute per account and address, twenty a minute per address whatever the accounts
    tried; then on a server fail2ban bans the address for an hour after ten refusals in a quarter of an hour.
    <em>Forgot your password?</em> answers the same whether the address is an account or not.</dd></dl>
  <dl><dt>The security log</dt><dd><code>storage/logs/security.log</code>: every sign-in, failed attempt, second
    factor, passkey, password change, door and policy, with the address and browser it came from, one line each,
    for fail2ban. The latest of it in <em>Administration → System → Security</em>; logrotate keeps half a year on a
    server.</dd></dl>
  <dl><dt>The audit log</dt><dd><em>Administration → <a href="/docs/audit-log/">Audit log</a></em>: the same events and
    every change made to accounts, projects, members, resources, domains, backups and settings, with who and from
    where, filters and a CSV export — kept the way the GDPR asks.</dd></dl>
  <dl><dt>Hidden dashboard</dt><dd>Nothing says a Studio lives at <code>studio.&lt;domain&gt;</code> until a browser
    came in through the door link (<a href="/docs/updates/#setup-domain">Domain &amp; visibility</a>). A wrong key counts as a
    refusal for fail2ban too.</dd></dl>
</div>

<?= shots(shot('security', 'Settings → Security: the authenticator app, passkeys and codes by email'), shot('two-factor-challenge', 'After the password: a passkey of this account, or a code by email')) ?>

<h3>The server</h3>
<div class="defs">
  <dl><dt>Firewall</dt><dd>ufw admits SSH, 80 and 443, nothing else. Caddy's plain-http listener for the processes of
    the server (the <em>ask</em> of the certificates, the login in front of the project hosts, the bridges'
    events, the SSH gateway's tickets) is on <code>127.0.0.1:8081</code>; those endpoints answer 404 on
    <code>https://studio.&lt;domain&gt;</code>, from Caddy and from the app itself.</dd></dl>
  <dl><dt>Caddy's admin API</dt><dd>On a socket in <code>/run/caddy</code> that only root and caddy enter, not on
    <code>127.0.0.1:2019</code>: a project's PHP or a workspace's agent, which run as users of their own on the
    same server, cannot reconfigure what serves every host.</dd></dl>
  <dl><dt>Headers</dt><dd>HSTS, <code>X-Frame-Options: SAMEORIGIN</code> and a <code>Content-Security-Policy</code> on
    every page of Studio: nobody frames it, scripts and styles come from Studio, previews from any https host.
    The project hosts get <code>frame-ancestors</code> that let Studio frame them, and nobody else. No
    <code>Server</code> or <code>X-Powered-By</code> header anywhere.</dd></dl>
  <dl><dt>Secrets at rest</dt><dd>Tokens, keys, passwords and credentials are encrypted in the database with
    <code>APP_KEY</code>; the database alone, or its dump, says nothing. <code>/opt/studio/shared/.env</code> holds
    that key, readable by root and the <code>studio</code> user only; each project and workspace runs as a user of
    its own with its own <code>.env</code>, mode 600. The only way to root is <code>studio-admin</code>, a fixed list
    of commands with their arguments checked.</dd></dl>
  <dl><dt>Updates</dt><dd>Every night: Ubuntu's packages (<code>unattended-upgrades</code> and
    <code>studio-update system</code>) and Studio's own release (<a href="/docs/updates/">Updates</a>). A release
    can be signed; see <em>Releasing</em>.</dd></dl>
</div>

<h3>What stays with you</h3>
<p>Root's SSH: keys only, no password login, the port of your choice (the firewall follows it). Backups of
  <code>/opt/studio/shared</code> and the database, somewhere else (<a href="/docs/backups/">Tools → Backups</a>
  does that too). An administrator who leaves: delete the account the same day, rotate the tokens it knew
  (<em>Administration → Connectors</em>, the git host, the clouds), and the door link if the dashboard is hidden.
  Redis on the server has no password and is shared by the projects: an app's cache and queue are readable by the
  others; a project that needs isolation gets a Redis of its own. The preview pane shows a project's own code
  inside Studio, in a sandboxed frame that cannot navigate Studio's page: a preview on a client's domain does
  not get the sign-in cookie there and opens in a tab instead.</p>
<?php },
];
