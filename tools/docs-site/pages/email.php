<?php

return [
    'path' => '/docs/email/',
    'title' => 'Email',
    'nav' => 'Email',
    'h1' => 'Email',
    'description' => 'What Studio sends by email, what works without it, and how to turn on SMTP with Resend, Postmark, Mailgun, SES or any provider.',
    'lead' => 'Studio sends little email: the <em>Forgot your password?</em> link, and that is about it. The installer does not ask for a mail account, so a fresh server writes its messages to a log file instead of sending them, and the pages say so. Ten minutes with any provider\'s SMTP credentials turn it on.',
    'og' => ['title' => 'Email', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<h3>What works without it</h3>
<p>Accounts are created by an administrator, who hands over the first password in person; a person who forgets
  theirs asks an administrator, who gives them a new one from <em>Administration → People</em> (the key icon: the
  old sessions close, 2FA is removed, the new password shows once). Until email is set up, the <em>Forgot your
  password?</em> page explains exactly that instead of promising a link. Whoever holds root has
  <a href="/docs/updates/#setup-recovery"><code>studio-recover admin</code></a> for the administrators themselves.</p>

<h3>Turning it on</h3>
<p>Studio's settings live in one file, <code>/opt/studio/shared/.env</code>, shared by every release so an update
  never touches it. It is owned by the <code>studio</code> user and readable by nobody else; root edits it over
  SSH. Studio does not read the file on each request but a cache built from it, so a change is live only after a
  reload, and <code>studio-recover</code> does both in one go:</p>
<?= code(<<<'TXT'
studio-recover env # opens the .env in $EDITOR (nano), reloads on save
studio-recover reload # after editing the file with anything else
TXT, 'bash', 'On the server, as root') ?>
<p>The file already carries the block to fill in. Set <code>MAIL_MAILER</code> to <code>smtp</code>, uncomment the
  host, port, scheme and credentials, and keep a sender address at your domain (most providers want the domain
  verified on their side first):</p>
<?= code(<<<'TXT'
MAIL_MAILER=smtp
MAIL_FROM_ADDRESS=studio@agency.test
MAIL_FROM_NAME="Studio"
MAIL_HOST=smtp.resend.com
MAIL_PORT=587
MAIL_SCHEME=smtp
MAIL_USERNAME=resend
MAIL_PASSWORD=re_xxxxxxxxxxxxxxxxxxxxxxxx
TXT, 'dotenv', '.env') ?>
<p><code>MAIL_SCHEME</code> is <code>smtp</code> for a STARTTLS port (587, 2525) and <code>smtps</code> for an
  implicit-TLS port (465). Where to find the values with the usual providers:</p>
<div class="table-wrap">
  <table>
    <thead><tr><th>Provider</th><th>Host · port</th><th>Username</th><th>Password</th></tr></thead>
    <tbody>
      <tr><td>Resend</td><td><code>smtp.resend.com</code> · 587 or 465</td><td><code>resend</code></td><td>an API key</td></tr>
      <tr><td>Postmark</td><td><code>smtp.postmarkapp.com</code> · 587</td><td>the server token</td><td>the same server token</td></tr>
      <tr><td>SendGrid</td><td><code>smtp.sendgrid.net</code> · 587</td><td><code>apikey</code></td><td>an API key</td></tr>
      <tr><td>Mailgun</td><td><code>smtp.mailgun.org</code> · 587 (<code>smtp.eu.mailgun.org</code> in the EU)</td><td><code>postmaster@&lt;your domain&gt;</code></td><td>the SMTP password of that domain</td></tr>
      <tr><td>Amazon SES</td><td><code>email-smtp.&lt;region&gt;.amazonaws.com</code> · 587</td><td colspan="2">SMTP credentials made in the SES console (not the IAM access key itself)</td></tr>
      <tr><td>Brevo</td><td><code>smtp-relay.brevo.com</code> · 587</td><td>the account login</td><td>an SMTP key</td></tr>
      <tr><td>Google Workspace</td><td><code>smtp.gmail.com</code> · 587</td><td>the mailbox</td><td>an app password (2-step verification on)</td></tr>
      <tr><td>Your own server</td><td>its host · 587 or 465</td><td colspan="2">a mailbox allowed to relay</td></tr>
    </tbody>
  </table>
</div>
<p>Studio ships with the SMTP transport alone: a provider's HTTP API (Resend's, Postmark's, SES's) needs a package
  the release does not carry, and every one of them offers SMTP, so there is nothing to install. Any other line of
  the file is Studio's own business; the ones you may want are the <code>MAIL_*</code> block and, for a different
  interface language, <code>APP_LOCALE</code> (<code>en</code> or <code>it</code>).</p>

<h3>Checking it</h3>
<p>Log out, open <em>Forgot your password?</em>: once email is configured the form is there. Send yourself a link;
  it should arrive within a minute. If it does not, the reason is in <code>/opt/studio/shared/storage/logs/</code>
  (the newest <code>laravel-*.log</code>): a refused login, a blocked port, a sender the provider does not know.
  Fix the line, <code>studio-recover reload</code>, try again. To go back to not sending, <code>MAIL_MAILER=log</code>
  and a reload.</p>
<?php },
];
