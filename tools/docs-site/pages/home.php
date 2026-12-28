<?php

$faq = [
    ['Is Studio free?', 'Yes. Studio is open source under the MIT license: install it on as many servers as you like. You pay for the server, and each person who chats brings their own Claude subscription or API key.'],
    ['Does the team share one Claude account?', 'No, and it must not. Every conversation drives the Claude Code signed in with that person’s own plan or key, inside that person’s workspace, billed to that person; a subscription is never shared between people. Running Claude Code for a team on your server is covered by Anthropic’s Commercial Terms, which the operator of the installation accepts. See <a href="/docs/accounts/#setup-claude-terms">Anthropic’s terms</a>. The same holds for Cursor: each person signs in with their own subscription, never shared (<a href="/docs/accounts/#setup-cursor-terms">Cursor’s terms</a>).'],
    ['What do I need to install it?', 'A fresh Ubuntu 24.04 or 26.04 server (amd64 or arm64, 4 GB of memory or more), a domain with one wildcard record pointing at it, and an account on GitHub, GitLab, Bitbucket Cloud, Azure DevOps or a Hub of your own. One script asks six questions and installs the rest in about ten minutes.'],
    ['Which git hosts does it work with?', 'All five, for everyone: GitHub, GitLab (gitlab.com or self-managed), Bitbucket Cloud, Azure DevOps and <a href="https://hub.web.ap.it">Hub</a>, the git platform on a server of yours. A project may live on any of them, and a workspace commits with your own account on the host of its repository.'],
    ['Can someone use Cursor instead of Claude?', 'Yes. Each conversation chooses its agent in <em>Model &amp; mode</em>: Claude Code, with its permission cards, or Cursor’s CLI on the person’s own subscription, signed in with Cursor’s own <code>agent login</code>. The conversation keeps its messages when you switch. See <a href="/docs/accounts/#setup-cursor-terms">Cursor’s terms</a>.'],
    ['Does a client see the code?', 'No. A client follows the project site, the deploy branch as it runs today, with its Larapilot or Partitura dashboard behind the same login, and only what the team shares with the project’s clients: no chat, no workspace, no repository.'],
    ['Do my projects need Larapilot or Partitura?', 'No. Any PHP repository works. Studio gives the most to Laravel projects with <a href="https://larapilot.web.ap.it/">Larapilot</a> and to Symfony projects with <a href="https://partitura.web.ap.it/">Partitura</a>: the agents read the PRD and the backlog through its skills, and the PM watches its dashboard on the project site. Studio installs them in the repositories it creates, Larapilot with Laravel Boost and Partitura with Symfony AI Mate.'],
    ['Only Laravel?', 'No. Laravel, Symfony, WordPress (whole, <code>wp-content</code> alone, or Bedrock) and any other PHP application, each built, served and run the way it wants: its migrations, its workers, its cron, its settings’ file. Studio reads which one it is from the repository. See <a href="/docs/projects/#setup-frameworks">What a project is made with</a>.'],
    ['How does it stay up to date?', 'Every night Studio installs the newest release of its channel, stable or beta, with whatever the server needs for it, and the server’s own packages an hour before. Each update backs up the database first and goes back to the previous release if a step fails.'],
    ['Can I try it on my Mac first?', 'Yes. The local driver points every workspace at one bridge on your machine, driving the <code>claude</code> you already use. The demo seeder gives you an agency with five projects, four people with a role on each, and a live conversation. See <a href="/docs/configuration/#deep-dive-local">Local development</a>.'],
];

return [
    'path' => '/',
    'title' => 'Studio — Your whole studio on one server',
    'seo_title' => 'Studio — Your whole studio on one server, with your AI agent',
    'description' => 'One server, one script, one DNS record. Each person’s own AI agent writes, plans and ships the code of your Laravel, Symfony, WordPress and PHP projects; administrators decide, project by project, who sees and approves what.',
    'layout' => 'home',
    'og' => ['title' => 'Your AI agent does the work. {Your team decides.}', 'kicker' => 'Your whole studio on one server'],
    'faq' => $faq,
    'body' => function () use ($faq) { ?>

<section class="hero">
  <div class="wrap hero-in">
    <a class="pill" href="/docs/whats-new/"><b>v<?= e(VERSION) ?></b><span>Symfony, WordPress and any PHP app; a chat that keeps up</span><?= icon('arrow') ?></a>
    <h1>Your whole studio<span class="line2"><span class="mark draw">on one server.</span></span></h1>
    <p class="lede">One server, one script, one DNS record. Studio puts your team’s Laravel, Symfony, WordPress and PHP projects in one place: <strong>each person’s own AI agent</strong> writes, plans and ships the code, and administrators decide, <strong>project by project</strong>, who sees and approves what. Previews, repositories, infrastructure, passwords and backups are there too — all you need is a browser.</p>
    <div class="hero-cta">
      <a class="btn btn-primary" href="#quickstart">Install Studio <?= icon('arrow') ?></a>
      <a class="btn btn-ghost" href="#tour" data-play-clips="tour"><?= icon('play') ?> Watch it work</a>
    </div>
    <div class="install-wrap">
      <?= install(INSTALL, 'install-hero') ?>
      <div class="install-note hand" aria-hidden="true">one script, ten minutes<?= scribble(3) ?></div>
    </div>
    <p class="tagline">Your AI agent does the work. <strong>Your team decides.</strong> Human in the loop, always.</p>
  </div>

  <div class="wrap">
    <div class="showcase reveal">
      <?= str_replace('<div class="clips" data-clips>', '<div class="clips" data-clips id="tour">', clips()) ?>
      <div class="annot annot-l" aria-hidden="true">real screens, in motion<?= scribble(2) ?></div>
    </div>
    <div class="agents">
      Each person with their own agent, on the git host of each project
      <ul><li>Claude Code</li><li>Cursor</li><li>GitHub</li><li>GitLab</li><li>Bitbucket</li><li>Azure DevOps</li><li>Hub</li><li>Larapilot</li><li>Partitura</li></ul>
    </div>
  </div>
</section>


<section class="section section-alt">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Why</span>
      <h2>Agents are fast.<br>A team needs a place to work with them.</h2>
      <p>One person and their Claude Code on a laptop is easy. A studio is people, roles, branches, clients and servers. Studio gives the agent a workspace of its own, and the team everything around it.</p>
    </div>
    <div class="trio">
      <div class="card reveal">
        <div class="was">“who ran that migration?”</div>
        <h3>Humans approve what matters</h3>
        <p>Tests and builds run on their own; migrations, pushes and deploys ask first, as a card in the chat. Every change is a diff you can read before it ships.</p>
      </div>
      <div class="card reveal">
        <div class="was">“whose Claude is this?”</div>
        <h3>One Claude per person</h3>
        <p>Each person signs in to Claude Code with their own plan or key, in a workspace of their own. Nothing is shared, so usage and cost stay with whoever chats.</p>
      </div>
      <div class="card reveal">
        <div class="was">“send me the staging link”</div>
        <h3>A preview for every branch</h3>
        <p>Every workspace and sandbox serves its branch at its own address; the deploy branch redeploys on every push. Clients see the site, never the code.</p>
      </div>
    </div>
  </div>
</section>

<?= mk_videos(['Watch', 'Studio, <span class="mark">in a minute</span>', 'A hand-drawn explainer, then the real app at work. Pick one, sound on.'], ['what-is-studio', 'demo-panel']) ?>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">How it works</span>
      <h2>A request, from words to a pull request</h2>
      <p>Maria is the PM of <em>Shop Acme</em>. She asks; Claude writes the story, plans it, builds it on a branch, and asks before anything risky. Studio carries every word in between.</p>
    </div>
    <div class="feature">
      <div class="feature-text reveal">
        <div class="chat-replay" data-replay>
          <p class="msg user"><span class="who">Maria</span>The client wants to filter orders by date range in the back office. Can we have it by Friday?</p>
          <p class="msg agent"><span class="who">Claude</span>Yes. There is no story for this yet, so I’m adding it as a product request and planning it. <em>US-014 · Date range filter on the orders list.</em> Two tasks, half a day.</p>
          <p class="msg user"><span class="who">Maria</span>Perfect, go ahead.</p>
          <p class="msg agent"><span class="who">Claude</span>Working on <code>feature/US-014-date-filter</code>. Before resetting the workspace database I’m asking you: <code>php artisan migrate:fresh --seed</code><span class="choices"><span>Allow</span><span>Always allow</span><span>Deny</span></span></p>
        </div>
      </div>
      <div class="feature-media reveal">
        <div class="flow" aria-label="What happens underneath one message">
          <div class="flow-label">One message</div>
          <div class="flow-row"><code>browser</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>Studio</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">bridge</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>claude -p</code></span></div>
          <p class="flow-note">Studio records the message and hands it to the bridge of that person’s workspace, which writes one line on the stdin of Claude Code, running in <code>stream-json</code> mode.</p>
          <div class="flow-label">Every event</div>
          <div class="flow-row"><code>claude</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">bridge</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>POST /api/bridge/events</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>Reverb</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>browser</code></span></div>
          <p class="flow-note">Text, tool calls, results and permission questions come back in small batches: the chat grows as Claude types, and a question waits for a person.</p>
        </div>
        <p style="margin-top:22px"><a class="more" href="/docs/how-it-works/">The whole afternoon, screen by screen <?= icon('arrow') ?></a></p>
      </div>
    </div>
    <div class="steps">
      <div class="step reveal"><h3>Install</h3><p>One <code>wget … | sudo bash</code> on a fresh Ubuntu server: Caddy, PHP, the databases, Claude Code, Studio and its updater.</p></div>
      <div class="step reveal"><h3>Create a project</h3><p>From a repository on any of five git hosts, or a new one. Its site deploys on every push to the deploy branch.</p></div>
      <div class="step reveal"><h3>Put people on it</h3><p>Each with the role they have there. Attach the servers, zones and buckets it runs on.</p></div>
      <div class="step reveal"><h3>Ask in plain words</h3><p>Each person signs in to Claude Code with their own account. The agent works, the preview follows, the team approves.</p></div>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">01 — Roles</span>
        <h2>A role per project, not per person</h2>
        <p>Luca develops four projects and is the PM of a fifth. An administrator sees and runs everything; everyone else has the role of each project they are on.</p>
        <ul class="ticks">
          <li><strong>PM</strong> — chats, approves, follows the backlog; Claude asks before edits</li>
          <li><strong>Developer</strong> — implements, tests, opens pull requests; edits run, commands ask</li>
          <li><strong>Client</strong> — sees the site and what is shared with them; no chat, no code</li>
          <li>The chat, the presets, the MCP servers, shared passwords and attached servers all follow the role</li>
        </ul>
        <a class="more" href="/docs/roles/">Four roles, one interface <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('projects-roles', 'Luca’s Projects page: a card per project with his role there, developer on four and PM on Loyalty', ['bare' => true, 'url' => 'studio.dev.agency.test/projects']) ?>
          <?= shot('project-settings-members', 'Settings, Members and roles: a role select per person on Shop Acme', ['bare' => true, 'url' => false]) ?>
        </div>
        <div class="media-note" style="left:-30px;bottom:-78px" aria-hidden="true">PM here, developer there<?= scribble(1) ?></div>
      </div>
    </div>

    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">02 — Previews</span>
        <h2>Every branch, live, on its own address</h2>
        <p>The deploy branch runs at <code>&lt;key&gt;.&lt;domain&gt;</code> and redeploys on every push. Each workspace serves its own branch, and a conversation in a sandbox gets a branch, a database and a preview of its own.</p>
        <ul class="ticks">
          <li>HTTPS for every host under one wildcard, certificates issued on demand</li>
          <li>Behind the Studio login, narrowed by address lists — or public on a client’s domain</li>
          <li>The agent opens the preview in its own browser, signed in as you</li>
        </ul>
        <a class="more" href="/docs/projects/#setup-site">The project site <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('client-view', 'A client’s view of Shop Acme: no chat, the project site in the preview pane', ['bare' => true, 'url' => 'studio.dev.agency.test/p/shop-acme']) ?>
          <div class="frame phone-frame"><img src="<?= media('/img/shots/phone-project.webp') ?>" width="780" height="1688" alt="A project on a phone: the chat and the tabs" loading="lazy" decoding="async"></div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section" id="right-pane">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">03 — Beside the chat</span>
      <h2>Where the conversation’s effect shows up</h2>
      <p>Three panes: your conversations, the chat, and on the right everything the agent touched — readable, editable, runnable, without leaving the page.</p>
    </div>
    <?php
    $tour = [
        ['chat-top', 'Preview', 'The site of your branch, as it is now: the new filter appears while Claude builds it.'],
        ['chat-changes', 'Git', 'A git client for the workspace: the working tree with its diff, history as a graph, branches, stashes and tags. Commit, pull, push, publish.'],
        ['terminal', 'Terminal', 'A shell in your workspace, as you, without the agent in between: prompts, passwords and Ctrl-C work as over SSH.'],
        ['files', 'Files', 'A file manager and an editor for the workspace: upload, move, compress, edit with highlighting, save.'],
        ['chat-db', 'Db', 'The database client on your workspace’s database, the project site’s, or the project’s own connections.'],
        ['chat-doc', 'Doc', 'The project’s README as a page, with its pictures, code and tables.'],
        ['chat-dark', 'Dark', 'Studio follows the system appearance, or the choice in your settings.'],
    ];
    ?>
    <div class="tour-tabs" role="tablist" aria-label="The right pane" data-tabs>
      <?php foreach ($tour as $i => [$n, $label]): ?><button type="button" role="tab" id="tab-<?= $n ?>" aria-controls="panel-<?= $n ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"><?= e($label) ?></button><?php endforeach ?>
    </div>
    <?php foreach ($tour as $i => [$n, $label, $text]): ?>
      <div class="tour-panel" role="tabpanel" id="panel-<?= $n ?>" aria-labelledby="tab-<?= $n ?>"<?= $i === 0 ? '' : ' hidden' ?>>
        <?= shot($n, 'The '.$label.' tab of the right pane, beside the chat on Shop Acme', ['bare' => true, 'url' => 'studio.dev.agency.test/p/shop-acme', 'sizes' => '(max-width: 1200px) 100vw, 1150px']) ?>
        <p><?= e($text) ?></p>
      </div>
    <?php endforeach ?>
    <p style="text-align:center;margin-top:28px"><a class="more" href="/docs/right-pane/">The right pane <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">04 — Infrastructure</span>
        <h2>Servers, zones and buckets, attached to the project</h2>
        <p>Administrators connect the clouds and services the team runs on. Any row — a Droplet, a zone, a Cipi app, a Boogle project — becomes a card of a project, with the roles that see it and the actions each role may run. Members never see the account behind it.</p>
        <a class="more" href="/docs/attached-infrastructure/">Attached to projects <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= shot('project-overview', 'The Infrastructure tab of Shop Acme: cards for the Cipi app, the Boogle project, the Johnny bucket, the Droplet and the Cloudflare zone', ['bare' => true, 'url' => 'studio.dev.agency.test/p/shop-acme/infrastructure']) ?>
      </div>
    </div>
    <div class="connectors">
      <?php foreach ([
          ['cloud', 'AWS', 'EC2, Lightsail, RDS, S3, Route 53, CloudFront', '/docs/clouds/#infra-aws'],
          ['globe', 'DigitalOcean', 'Droplets, DNS, firewalls, databases, apps', '/docs/clouds/#infra-digitalocean'],
          ['server', 'Hetzner', 'Cloud servers, firewalls, volumes, DNS', '/docs/clouds/#infra-hetzner'],
          ['shield', 'Cloudflare', 'Zones, DNS, cache, SSL, Workers, R2', '/docs/clouds/#infra-cloudflare'],
          ['rocket', 'Cipi', 'Apps, deploys and rollbacks, .env, cipi.yml', '/docs/cipi/'],
          ['bug', 'Boogle', 'Exceptions and uptime of the apps', '/docs/boogle-hackly-johnny/#infra-boogle'],
          ['fingerprint', 'Hackly', 'Security findings, scans, compliance', '/docs/boogle-hackly-johnny/#infra-hackly'],
          ['archive', 'Johnny', 'S3 buckets, keys, imports and syncs', '/docs/boogle-hackly-johnny/#infra-johnny'],
      ] as [$i, $n, $t, $href]): ?>
        <a class="connector reveal" href="<?= $href ?>"><?= icon($i) ?><span><b><?= e($n) ?></b><span><?= e($t) ?></span></span></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">05 — The tools</span>
      <h2>The tools a studio lives in</h2>
      <p>Behind one login with two-factor and passkeys, and the same rules as the projects: what is shared with a project opens for the roles it is shared with.</p>
    </div>
    <div class="grid-shots">
      <?php foreach ([
          ['git', 'Git', 'Pull requests waiting for your review, issues, pipelines and releases, on all five hosts.', '/docs/git/'],
          ['database-data', 'Databases', 'MySQL, MariaDB, PostgreSQL, SQLite, Redis and Valkey: rows, structure, SQL, import and export.', '/docs/databases/'],
          ['ssh-files', 'SSH terminal', 'Real terminals in the browser, with the server’s files over SFTP and sessions that stay open.', '/docs/ssh/'],
          ['vault', 'Password manager', 'Encrypted on the server, shared on purpose: by project, by role, or with one person.', '/docs/passwords-and-drive/'],
          ['backups', 'Backups', 'Any direction, SSH or S3, on as many schedules as you like, with retention.', '/docs/backups/'],
          ['admin-system', 'Updates', 'Every night to the newest release, with the PHP, packages and services it needs.', '/docs/updates/'],
      ] as [$n, $h, $p, $href]): ?>
        <a class="reveal" href="<?= $href ?>"><?= shot($n, 'The '.$h.' page of Studio', ['bare' => true, 'url' => false, 'link' => false, 'sizes' => '(max-width: 980px) 100vw, 380px']) ?><h3><?= e($h) ?></h3><p><?= e($p) ?></p></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section-tight section-alt">
  <div class="wrap">
    <div class="stats reveal">
      <div><b>1</b><span>script to install</span></div>
      <div><b>4</b><span>roles, set per project</span></div>
      <div><b>4</b><span>git hosts, for everyone</span></div>
      <div><b>8</b><span>infrastructure connectors</span></div>
      <div><b>0</b><span>shared Claude accounts</span></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Who it is for</span>
      <h2>Four roles, one interface</h2>
      <p>The same page, cut to what each person does on each project.</p>
    </div>
    <div class="cases">
      <?php foreach ([
          ['everywhere', 'Administrator', 'Creates projects and people, keeps the service accounts and the connectors, and runs everything — without being a member.', 'acceptEdits', '/docs/roles/'],
          ['per project', 'PM', 'Asks in plain words, approves, watches the backlog on the Larapilot or Partitura dashboard. Claude asks before every edit.', 'default', '/docs/roles/'],
          ['per project', 'Developer', 'Implements, tests and opens pull requests from a workspace of their own, with the project’s SSH connections.', 'acceptEdits', '/docs/roles/'],
          ['per project', 'Client', 'Follows the site as it runs today, and what the team shares with clients. No chat, no workspace, no code.', 'look', '/docs/workspaces/#work-clients'],
      ] as [$who, $h, $p, $preset, $href]): ?>
        <a class="card case reveal" href="<?= $href ?>"><span class="who"><?= e($who) ?></span><h3><?= e($h) ?></h3><p><?= e($p) ?></p><span class="role-chip"><?= e($preset) ?></span></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<?= mk_trust(['Security · GDPR · ownership', 'Your code, your clients,<br>your keys. On your server.', 'An agency holds its clients’ code, databases and passwords. Studio keeps all of it on one server you own, and every person works with their own agent account — nothing brokered, nothing shared by accident.'], [
    ['server', 'You own the studio', 'Repositories, workspaces, previews, passwords, files and backups live on your server.', ['One Ubuntu server, one script', 'Self-hosted, MIT licence', 'Backups you schedule']],
    ['scale', 'Client data, contained', 'Each project shows each person only what their role there allows — clients see the site, not the code.', ['A role per project, not per person', 'Clients get previews, never the workspace', 'An audit log of sign-ins and changes']],
    ['shield', 'Secure by design', 'The agent works for the person, inside their workspace, and asks before what matters.', ['Each person’s own agent account, never brokered', 'Approvals before migrations, pushes and deploys', 'Passkeys, two factors, single sign-on']],
], 'your-data') ?>

<?= mk_audiences(['Built for', 'One server,<br>the whole team', 'Whoever writes the code, whoever asks for it, whoever pays for it.'], [
    ['code', 'Developers', 'A workspace of your own with your agent, a terminal, the database and SSH — in the browser.', ['Your own branch and live preview', 'Git on five hosts, a SQL client, SSH with files', 'Sandboxes for parallel work']],
    ['building', 'Agencies', 'Every client project in one place, with the right role for each person on each project.', ['PMs ask in plain words and approve', 'Clients follow the preview, not the code', 'Passwords and drive shared per project']],
    ['users', 'Product teams', 'From a request to a pull request, with the backlog of Larapilot or Partitura behind every story.', ['Stories, plans and pull requests', 'Four modes, from ask-first to plan only', 'Previews on every branch']],
    ['server', 'Sysadmins & IT', 'The servers, zones and buckets of each project attached, with only the actions each role is given.', ['AWS, DigitalOcean, Hetzner, Cloudflare', 'Cipi, Boogle, Hackly and Johnny', 'Audit log, SSO, self-updates']],
]) ?>

<?= mk_family(['Works with', 'The hub of a family<br>of tools you host yourself', 'Studio connects to the rest of the family through their APIs, and to Larapilot and Partitura through their skills.'], [
    ['Cipi', '/docs/cipi/', 'Servers run with Cipi become cards of a project: apps, deploys, logs and the agent, through the same API the Cipi panel uses.', 'The Cipi connector'],
    ['Boogle & Hackly', '/docs/boogle-hackly-johnny/', 'The exceptions of Boogle and the findings of Hackly, beside the code that causes them, with only the actions each role is given.', 'Boogle, Hackly and Johnny'],
    ['Larapilot', 'https://larapilot.web.ap.it/', 'On a Laravel project the agent in each workspace works with the Larapilot skills: PRD, stories, plans, proof and release.', 'Larapilot'],
    ['Partitura', 'https://partitura.web.ap.it/', 'The same way of working on a Symfony project: its skills in the chat, its dashboard on the project site.', 'Partitura'],
]) ?>

<section class="section section-alt" id="quickstart">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Quickstart</span>
      <h2>From a fresh VPS to your first project</h2>
      <p>A fresh Ubuntu 24.04 or 26.04 server, a domain, a git account. Pick a step to watch it run.</p>
    </div>
    <?= install_player() ?>
    <p style="text-align:center;margin-top:44px"><a class="btn btn-primary" href="/docs/quickstart/">Read the full guide <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal"><span class="eyebrow">Questions</span><h2>Asked before installing</h2></div>
    <div class="faq">
      <?php foreach ($faq as [$q, $a]): ?><details><summary><?= e($q) ?></summary><p><?= $a ?></p></details><?php endforeach ?>
    </div>
  </div>
</section>

<section class="cta-band">
  <svg class="sketch-ring" viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4C76 3 97 22 96 50S74 97 48 96 3 76 4 49 26 5 52 6" fill="none" stroke="currentColor" stroke-width=".9" stroke-linecap="round"/></svg>
  <?= logo() ?>
  <h2>Claude does the work.<br>Your team decides.</h2>
  <p>One server, one script, one DNS record. Your first project can be running this afternoon.</p>
  <div style="margin-top:32px"><?= install(INSTALL, 'install-cta') ?></div>
  <div class="hero-cta"><a class="btn btn-primary" href="/docs/quickstart/">Get started <?= icon('arrow') ?></a><a class="btn btn-ghost" href="<?= REPO ?>"><?= icon('github') ?> Star on GitHub</a></div>
</section>
<?php },
];
