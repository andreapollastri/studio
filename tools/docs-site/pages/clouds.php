<?php

return [
    'path' => '/docs/clouds/',
    'title' => 'AWS, DigitalOcean, Hetzner and Cloudflare',
    'nav' => 'AWS, DigitalOcean, Hetzner, Cloudflare',
    'h1' => 'AWS, DigitalOcean, Hetzner and Cloudflare',
    'description' => 'The cloud connectors of Studio: the credentials to create for AWS, DigitalOcean, Hetzner Cloud and Cloudflare, and the typical tasks on each.',
    'lead' => 'The clouds and the DNS your servers run on, each with any number of accounts. For each one: the credentials to create, and the tasks the team runs most.',
    'og' => ['title' => 'AWS, DigitalOcean, Hetzner and Cloudflare', 'kicker' => 'Docs · Infrastructure'],
    'body' => function () { ?>

<h2 id="infra-aws">AWS</h2>
<p>One Studio account per AWS account, signed with the access key of an IAM user made for Studio. Studio signs its requests itself (Signature Version 4), no SDK and no CLI on the server.</p>
<div class="defs">
  <dl><dt>EC2</dt><dd>Instances: launch (newest Ubuntu LTS or any AMI, type, key pair, security group, subnet, disk,
    cloud-init), start, stop, reboot, terminate, change type, create an image, console output, termination
    protection. Key pairs (generate, import), security groups (open and close ports), Elastic IPs, EBS volumes
    (attach, detach, snapshot, resize), AMIs.</dd></dl>
  <dl><dt>Lightsail, all of it</dt><dd>Instances (create, power, snapshots, firewall ports, SSH access details),
    instance and disk snapshots (restore to a new instance or disk), static IPs, disks, key pairs, managed databases
    (power, snapshot, master password, public access), load balancers, container services, buckets (public or
    private, plan, access keys), DNS zones and records, distributions (CDN), certificates, alarms, the operations
    log.</dd></dl>
  <dl><dt>The rest</dt><dd>RDS (start, stop, reboot, snapshot, class), S3 buckets (create, delete, region), Route 53
    zones and records, CloudFront (invalidate), and on <em>Overview</em> the identity and the cost of the month by
    service (Cost Explorer charges $0.01 a request, so it is a button).</dd></dl>
</div>

<h3>The credentials</h3>
<ol>
  <li>AWS console → <em>IAM → Users → Create user</em>, for instance <code>studio</code>, without access to the
    console.</li>
  <li><em>Permissions → Add permissions → Create inline policy → JSON</em>: paste the policy below, name it
    <code>studio</code>. For an account the team only looks at, attach AWS's <code>ReadOnlyAccess</code> instead.</li>
  <li>The user's <em>Security credentials → Create access key</em>, use case <em>Application running outside AWS</em>.
    Copy the <strong>Access key ID</strong> (<code>AKIA…</code>) and the <strong>Secret access key</strong>: AWS
    shows the secret once.</li>
  <li>In Studio: both keys and the <strong>Default region</strong>, the one most of your servers are in (each tab's
    region filter switches to another). The <strong>Session token</strong> is only for temporary credentials (STS,
    IAM Identity Center), which expire within hours: prefer the IAM user.</li>
</ol>
<?= code(<<<'TXT'
{
  "Version": "2012-10-17",
  "Statement": [{
    "Effect": "Allow",
    "Action": [
      "ec2:*", "lightsail:*",
      "rds:Describe*", "rds:StartDBInstance", "rds:StopDBInstance", "rds:RebootDBInstance",
      "rds:CreateDBSnapshot", "rds:ModifyDBInstance",
      "s3:ListAllMyBuckets", "s3:GetBucketLocation", "s3:CreateBucket", "s3:DeleteBucket",
      "route53:*",
      "cloudfront:ListDistributions", "cloudfront:GetDistribution", "cloudfront:CreateInvalidation",
      "ce:GetCostAndUsage"
    ],
    "Resource": "*"
  }]
}
TXT, 'json', 'JSON') ?>
<p>Keep only what the team uses: without the <code>rds:</code> lines the RDS tab shows AWS's refusal and everything
  else works. The first Lightsail database or container service needs a service-linked role; if AWS refuses it, add
  <code>"iam:CreateServiceLinkedRole"</code>. To rotate, create a second access key on the same user (AWS allows
  two), edit the account in Studio, then deactivate and delete the old key.</p>

<h3>Typical tasks</h3>
<ul>
  <li><strong>A new EC2 server with a fixed IP</strong>: <em>EC2 → Key pairs → Import a public key</em> (once);
    <em>Security groups → New security group</em>, then <em>Open a port</em> for 22, 80 and 443; <em>EC2 instances →
    Launch an instance</em> with that key and group; <em>Elastic IPs → Allocate an IP</em>, then
    <em>Associate</em> with the instance.</li>
  <li><strong>A Lightsail server with its domain</strong>: <em>Lightsail → Instances → New instance</em>; <em>Static
    IPs → Allocate a static IP → Attach</em>; <em>DNS zones → New DNS zone</em>, set the nameservers it shows at the
    registrar, then <em>Records → New record</em> (A, the static IP).</li>
  <li><strong>Before a risky change</strong>: <em>Snapshot</em> in the instance's menu (Lightsail), or <em>Create an
    image (AMI)</em> (EC2); restore from <em>Instance snapshots → New instance from it</em>.</li>
  <li><strong>After a deploy</strong>: <em>Storage &amp; CDN → CloudFront → Invalidate</em> with <code>/*</code>, or
    <em>Lightsail → Distributions → Reset the cache</em>.</li>
</ul>

<h2 id="infra-digitalocean">DigitalOcean</h2>
<p>One Studio account per team, with a personal access token of that team.</p>
<p>Droplets (create with region, size, image, SSH keys, backups, IPv6, monitoring, tags, cloud-init; power on, shut
  down, reboot, power cycle, power off, snapshot, resize, rename, rebuild, backups, root password reset, destroy),
  domains and DNS records, SSH keys, firewalls (create, apply to Droplets), volumes (attach, detach, resize),
  snapshots, reserved IPs, load balancers, managed databases (connection details, backups, databases inside), App
  Platform (deploy, deployments, spec), Kubernetes (kubeconfig, node pools), the usage and balance of the month.</p>

<h3>The credentials</h3>
<ol>
  <li><a href="https://cloud.digitalocean.com/account/api/tokens">cloud.digitalocean.com → API → Tokens</a>:
    switch to the team to drive first (top left), then <em>Generate New Token</em>.</li>
  <li>A name (<code>studio</code>), an expiration, and <strong>Full Access</strong>; or <em>Custom Scopes</em> with
    read and write on droplet, domain, ssh_key, firewall, block_storage, snapshot, reserved_ip, load_balancer,
    database, app and kubernetes, plus read on account, billing, regions, sizes and image.</li>
  <li>Copy the token (<code>dop_v1_…</code>, shown once) into <strong>Personal access token</strong>. One account per
    team; when the token expires, generate a new one and edit the account.</li>
</ol>

<h3>Typical tasks</h3>
<ul>
  <li><strong>A new server</strong>: <em>SSH keys → Add a key</em> (once); <em>Droplets → New Droplet</em> with
    region, size, image and the key; <em>Firewalls → New firewall</em> with <code>22, 80, 443</code> and the
    Droplet.</li>
  <li><strong>Its domain</strong>: <em>Domains → Add a domain</em> (with the Droplet's IP for the apex), set the
    nameservers <code>ns1–ns3.digitalocean.com</code> at the registrar, then <em>DNS records → New record</em> for
    <code>www</code>.</li>
  <li><strong>Bigger</strong>: <em>Shut down</em>, <em>Resize</em> (tick the disk only if you will never go back),
    <em>Power on</em>.</li>
</ul>

<h2 id="infra-hetzner">Hetzner</h2>
<p>Hetzner Cloud. A token belongs to one project, so each project is a Studio account of its own.</p>
<p>Servers (create with type, location, image, SSH keys, firewalls, IPv4/IPv6, backups, cloud-init; power on, shut
  down, reboot, reset, power off, snapshot, change type, rename, rescue mode, root password reset, rebuild, backups,
  protection, delete), SSH keys, firewalls (inbound ports and the servers they apply to), volumes, floating and
  primary IPs, networks, load balancers, snapshots and backups, managed certificates, DNS zones and record sets.</p>

<h3>The credentials</h3>
<ol>
  <li><a href="https://console.hetzner.com/">console.hetzner.com</a> → the project →
    <em>Security → API tokens → Generate API token</em>.</li>
  <li>A description (<code>studio</code>) and <strong>Read &amp; Write</strong>; <em>Read</em> lists but cannot act.</li>
  <li>Copy the token (shown once) into <strong>API token</strong>. Name the Studio account after the project.</li>
</ol>
<p>DNS zones are the project's zones in Hetzner Console (DNS inside the Cloud API). Zones still on the old
  dns.hetzner.com do not show until they are moved to the Console.</p>

<h3>Typical tasks</h3>
<ul>
  <li><strong>A new server</strong>: <em>SSH keys → Add a key</em>; <em>Firewalls → New firewall</em> with
    <code>22, 80, 443</code>; <em>Servers → New server</em> with type, location, image, the key and the firewall.
    Without a key Hetzner sets a root password, which Studio shows once.</li>
  <li><strong>Locked out of a server</strong>: <em>Rescue mode</em> (Studio shows the rescue root password), then
    <em>Reboot</em>; fix it over SSH; <em>Leave rescue mode</em> and reboot again.</li>
  <li><strong>Open one more port</strong>: <em>Firewalls → Inbound ports</em> and edit the list; it replaces the rules
    of that firewall.</li>
</ul>

<h2 id="infra-cloudflare">Cloudflare</h2>
<p>One Studio account per API token. A token can reach several Cloudflare accounts: the account tabs have a filter to pick one.</p>
<p>Zones (add, with the nameservers to set; purge everything or some URLs; SSL/TLS mode, Always use HTTPS, minimum TLS,
  security level and <em>I'm under attack</em>, development mode, Brotli; current settings; pause, activation check,
  delete), DNS records (create, edit, proxy on and off, delete, export as BIND), Workers, Pages (deploy, recent
  deployments), R2 buckets and tunnels (create, the command that runs them, public hostnames).</p>

<h3>The credentials</h3>
<ol>
  <li><a href="https://dash.cloudflare.com/profile/api-tokens">dash.cloudflare.com → My Profile → API Tokens</a>
    → <em>Create Token → Create Custom Token</em>. Not the Global API Key, which Studio does not accept.</li>
  <li>Permissions, keeping only the rows you need:
    <div class="table-wrap">
      <table>
        <thead><tr><th>Scope</th><th>Permission</th><th>For</th></tr></thead>
        <tbody>
          <tr><td>Zone</td><td>Zone: Edit · Zone Settings: Edit · DNS: Edit · Cache Purge: Purge</td><td>Zones, settings, records, purge</td></tr>
          <tr><td>Account</td><td>Account Settings: Read</td><td>Listing the accounts (needed)</td></tr>
          <tr><td>Account</td><td>Workers Scripts: Edit · Cloudflare Pages: Edit · Workers R2 Storage: Edit · Cloudflare Tunnel: Edit</td><td>The Workers, Pages, R2 and Tunnels tabs</td></tr>
        </tbody>
      </table>
    </div>
  </li>
  <li><em>Account Resources</em>: the account(s) to drive; <em>Zone Resources</em>: <em>All zones from an account</em>,
    or only some zones. An expiry (<em>TTL</em>) is a good idea.</li>
  <li>Copy the token (shown once) into <strong>API token</strong>.</li>
</ol>

<h3>Typical tasks</h3>
<ul>
  <li><strong>Move a domain to Cloudflare</strong>: <em>Zones → Add a zone</em> (the existing records are imported);
    set the two nameservers Studio shows at the registrar; <em>Check activation</em> until the zone is active; then
    <em>Settings</em> → SSL/TLS <em>Full (strict)</em> and <em>Always use HTTPS</em>.</li>
  <li><strong>Under attack</strong>: the zone's <em>Settings</em> → Security level <em>I'm under attack</em>; back to
    <em>Medium</em> when it is over.</li>
  <li><strong>After a deploy</strong>: <em>Purge everything</em>, or <em>Purge URLs</em> for a few files.</li>
</ul>
<p><em>Deploy</em> on Pages builds the production branch again, for projects connected to git; projects uploaded by
  hand deploy from where they are built.</p>
<?php },
];
