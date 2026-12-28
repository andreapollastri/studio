<?php

return [
    'path' => '/docs/',
    'title' => 'Documentation',
    'nav' => 'Overview',
    'description' => 'The Studio documentation: install it on one server, learn the five concepts and the four roles, set up git hosts, projects and people, work in the chat, and connect your infrastructure.',
    'lead' => 'Studio is a self-hosted place for a team that builds Laravel, Symfony, WordPress and other PHP apps with AI: each person’s own Claude Code in a workspace of their own, and everything around it — previews, git, servers, passwords and backups — with a say, project by project, on who sees and approves what.',
    'og' => ['title' => 'The Studio documentation', 'kicker' => 'Docs'],
    'body' => function () { ?>

<?= cards([
    ['/docs/quickstart/', 'Quickstart', 'One script on a fresh Ubuntu server, one wildcard DNS record: what it asks, what it installs, where everything lands.', 'terminal'],
    ['/docs/how-it-works/', 'How it works', 'One afternoon of a PM, screen by screen: from a request in plain words to a pull request.', 'chat'],
    ['/docs/concepts/', 'Concepts', 'Project, workspace, conversation, bridge and project site — and where each one runs.', 'book'],
    ['/docs/roles/', 'Roles', 'Administrator, PM, developer, client: a role per project, and what each one may do.', 'users'],
    ['/docs/chat/', 'The chat', 'Permission cards, model and mode, autopilot and plan only, skills and Claude’s questions.', 'hand'],
    ['/docs/connectors/', 'Connectors', 'AWS, DigitalOcean, Hetzner, Cloudflare, Cipi, Boogle, Hackly and Johnny, attached to projects.', 'server'],
]) ?>

<h2>Studio in one minute</h2>
<?= clips(['ask', 'approve', 'review'], ['label' => 'A request in plain words becomes a story, a permission card and a diff']) ?>
<p>An AI agent writes code faster than anyone. A team needs more than that: a place where each person’s agent works on its own branch, where the risky commands wait for a human, where a PM, a developer and a client each see what is theirs, and where the servers the code runs on are one click away. Studio is that place, on a server of your own:</p>
<ul>
  <li><strong>A workspace per person and project</strong> — a clone of the repository on the server, a database of its own, a preview at its own address, and Claude Code signed in with that person’s own plan or key.</li>
  <li><strong>The chat</strong> — Claude Code (or Cursor) with a face: its commands folded into rows, its questions as cards, its subagents side by side, and a permission card before anything its mode does not allow.</li>
  <li><strong>Roles per project</strong> — administrators decide who is PM, developer or client on each project; the chat, the presets, the shared passwords and the attached servers follow.</li>
  <li><strong>Everything around it</strong> — git on five hosts, eight infrastructure connectors, a SQL client, SSH, a password manager, a drive and backups, behind one login.</li>
</ul>

<h2>Where to go next</h2>
<?= cards([
    ['/docs/git-hosts/', 'The git hosts', 'GitHub, GitLab, Bitbucket Cloud, Azure DevOps and Hub: personal tokens and the team’s service accounts.'],
    ['/docs/accounts/', 'Your accounts', 'Claude subscriptions and API keys, git accounts and SSH keys — and Anthropic’s terms.'],
    ['/docs/projects/', 'Projects', 'From an existing repository or a new one; the key, the site, the webhook.'],
    ['/docs/updates/', 'Updates & the server', 'Nightly updates, channels, PHP versions, the domain and recovery.'],
    ['/docs/architecture/', 'Architecture', 'Laravel 13, Reverb, a Node bridge per workspace and one helper with root.'],
    ['/docs/whats-new/', 'What’s new', 'Studio 2: roles per project, the project as a hub, the agent’s browser, sandboxes, connectors.'],
]) ?>

<?= callout('<p><strong>Prefer to read it all at once?</strong> The whole documentation is one plain-text file for you or your agent: <a href="/llms-full.txt">llms-full.txt</a>. Its index is <a href="/llms.txt">llms.txt</a>.</p>', 'tip') ?>
<?php },
];
