<?php

return [
    'path' => '/docs/connectors/',
    'title' => 'Infrastructure connectors',
    'nav' => 'Connectors',
    'h1' => 'Connectors',
    'description' => 'AWS, DigitalOcean, Hetzner, Cloudflare, Cipi, Boogle, Hackly and Johnny, driven from Studio through their APIs: accounts, pages, actions and the log.',
    'lead' => 'The clouds and services your servers run on, driven from Studio through their APIs: AWS, DigitalOcean, Hetzner, Cloudflare, Cipi, Boogle, Hackly and Johnny. Servers, DNS, firewalls, volumes, databases, apps, deploys, exceptions and security findings, without opening seven consoles.',
    'og' => ['title' => 'Connectors', 'kicker' => 'Docs · Infrastructure'],
    'body' => function () { ?>

<?= clips(['infrastructure'], ['caption' => '<strong>In motion.</strong> The connectors an administrator turns on, and what a project gets of them: cards in its Infrastructure tab, and only the actions handed to each role.']) ?>

<div class="defs">
  <dl><dt>For administrators</dt><dd>Connector pages exist only for administrators. PMs, developers and clients never
    see the menu, the pages or the accounts; they see only what an administrator
    <a href="/docs/attached-infrastructure/">attached to their project</a>, in its <em>Infrastructure</em> tab.</dd></dl>
  <dl><dt>On or off</dt><dd>A connector is off until an administrator turns it on. Only the ones that are on appear in
    the menu, in the folding <em>Infrastructure</em> group after <em>Tools</em>.</dd></dl>
  <dl><dt>Many accounts</dt><dd>Each connector holds any number of accounts: several AWS accounts, a DigitalOcean team
    per client, a Hetzner project each, one Cipi server each, several Boogle, Hackly or Johnny instances.</dd></dl>
  <dl><dt>Credentials</dt><dd>Checked against the provider before they are saved, stored encrypted with
    <code>APP_KEY</code>, never shown again and never sent to the browser.</dd></dl>
</div>

<h3 id="infra-enable">Turn a connector on</h3>
<?= shot('admin-connectors', 'Administration → Connectors: a card per infrastructure connector with its switch, DigitalOcean on with a 1 attached badge, and Git hosting with the service accounts below', ['caption' => '<strong>Administration → Connectors.</strong> A card and a switch per connector; DigitalOcean is on, with one of its Droplets attached to a project. Below, <em>Git hosting</em> keeps the team\'s service accounts.']) ?>
<ol>
  <li><em>Administration → Connectors</em>. Each card says what the connector drives, how many accounts it has and how
    many of its things are attached to projects. Below the cards, <em>Git hosting</em> holds the team's git
    <a href="/docs/git-hosts/#setup-git-service">service accounts</a>.</li>
  <li>Flip the switch. The connector shows in the menu right away; <em>Open</em> (or <em>Add an account</em> when it has
    none) takes you to its page.</li>
  <li>Turning it off removes it from the menu and closes its pages at the next click. Its accounts, and what is attached
    to projects, stay, ready for when it is turned on again; delete them from the connector page if they should
    go.</li>
</ol>

<h3 id="infra-accounts">Accounts</h3>
<p>On a connector's page, <em>Accounts</em> (top right) lists the accounts with their state (<em>working</em> or
  <em>failing</em>, what the provider answered, when it was last checked) and opens the form.</p>
<ul>
  <li><strong>Add</strong>: <em>Add an account</em>, a name the team recognises (<em>Production</em>,
    <em>Client X</em>, <em>eu-server-2</em>), the credentials the provider's page below describes, then <em>Check and
    save</em>. Studio calls the provider with them first: a wrong or too weak token is refused with the provider's own
    words and nothing is saved.</li>
  <li><strong>Check</strong>: the signal button asks the provider again, for instance after changing the token's
    permissions there.</li>
  <li><strong>Rotate a token</strong>: create the new one at the provider, <em>Edit</em> the account, paste it, save;
    then revoke the old one at the provider. Secret fields are empty in the form: left empty, the stored value stays.</li>
  <li><strong>Remove</strong>: deletes the account from Studio. The token still works at the provider until you revoke
    it there.</li>
</ul>
<p>The links in the form lead to the page of this guide for that provider and to the provider's own documentation.</p>

<h3 id="infra-page">Working on a connector page</h3>
<?= shot('infra-console', 'The DigitalOcean page on the Droplets tab: the account picker, a list of Droplets with search and New Droplet, a Shop Acme badge on one row', ['caption' => '<strong>A connector page.</strong> DigitalOcean\'s Droplets for the account picked at the top. The <em>Shop Acme</em> badge says that row is attached to that project.']) ?>
<ol>
  <li><strong>Account</strong>: the menu at the top picks the account; the arrow next to it reads everything again from
    the provider.</li>
  <li><strong>Tabs</strong>: one per kind of thing (Droplets, Zones, Apps…). AWS has many, so they come in groups
    (<em>Account</em>, <em>EC2</em>, <em>Lightsail</em>, <em>Databases</em>, <em>Storage &amp; CDN</em>,
    <em>Route 53</em>): the first row picks the group, the second the tab.</li>
  <li><strong>Search and filters</strong>: the search box filters what is on screen; filters ask the provider again:
    the region for AWS, the Cloudflare account, the status of Boogle exceptions and Hackly findings.</li>
  <li><strong>Create</strong>: the dark button on the right (<em>New Droplet</em>, <em>Add a zone</em>, <em>New
    app</em>…) opens a form. Choices such as regions, sizes, images, SSH keys or servers come from the provider for
    the account and region picked.</li>
  <li><strong>Row actions</strong>: the <em>…</em> menu at the end of a row holds what can be done on it; only the
    actions that make sense in its state show (no <em>Start</em> on a running server). Buttons on the row itself open
    what lives inside it, such as the DNS records of a zone or the aliases of a Cipi app; the arrow at the top left
    goes back.</li>
  <li><strong>Attach to a project</strong>: the <em>…</em> menu of a row also has <em>Attach to a project…</em>, and
    a badge on the row names each project it is attached to. See <a href="/docs/attached-infrastructure/">Attached to
    projects</a>.</li>
  <li><strong>Confirmations</strong>: anything that stops, deletes or overwrites asks first, in words that say what
    will happen. Actions with a form ask when the form is sent.</li>
  <li><strong>Results</strong>: what an action hands back (a new root password, a generated private key, a database
    password, the nameservers to set, a TXT record to publish, logs, a zone file) opens in a window with
    <em>Copy</em>. Secrets are shown once: store them, for instance in the
    <a href="/docs/passwords-and-drive/">Password manager</a>. When the provider is still working in the background (a Cipi
    deploy, for instance), the window says so and <em>Check again</em> asks once more.</li>
</ol>
<p>Lists are cached for two minutes per account, so moving between tabs is quick and providers' rate limits are spared;
  every action from the page, and the refresh arrow, clear the cache of that account. A change made in the provider's
  own console shows here within two minutes, or at once with the arrow.</p>

<?= callout(<<<'HTML'
<p><strong>Safety.</strong> Every administrator can do, on every connector account, everything its
          credentials allow. The pages ask for your password again, as the SSH terminal does. Give each account the
          narrowest token that does its job (read only where nobody needs to act), and keep tokens with an expiry where the
          provider offers one. Every action is written to Studio's log, <code>/opt/studio/shared/storage/logs/laravel.log</code>
          on the server, as an <code>infrastructure</code> line with the person, the connector, the account, the tab, the
          action and the row, and the project resource when it ran from a project's tab:
          <code>grep '"infrastructure"' laravel.log</code>.</p>
HTML) ?>

<h3 id="infra-troubleshooting">When something does not work</h3>
<div class="table-wrap">
  <table>
    <thead><tr><th>Studio says</th><th>Why</th><th>What to do</th></tr></thead>
    <tbody>
      <tr><td><em>Refused (401): check the credentials</em></td><td>The token is wrong, expired or revoked</td><td>Create a new one and <em>Edit</em> the account</td></tr>
      <tr><td><em>Not allowed (403): the token lacks a permission</em></td><td>The token works but may not do this</td><td>Add the permission at the provider (see its page below), then <em>Check</em></td></tr>
      <tr><td><em>Not reachable</em></td><td>The address is wrong, the host is down, or a firewall or IP allowlist stops Studio's server</td><td>Check the address; allow Studio's IP (Cipi: <code>cipi api ip-whitelist add</code>)</td></tr>
      <tr><td>An AWS code such as <em>UnauthorizedOperation</em> or <em>AccessDenied</em></td><td>The IAM policy lacks that action</td><td>Add it to the policy below</td></tr>
      <tr><td><em>That is no longer in the list. Refreshed.</em></td><td>The row changed or went away at the provider since the page was drawn</td><td>Look at the refreshed list and try again</td></tr>
      <tr><td>An empty list where you expect things</td><td>Another account, region or filter</td><td>Check the account at the top and the filters; AWS lists one region at a time</td></tr>
    </tbody>
  </table>
</div>
<?php },
];
