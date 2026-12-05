<?php

/**
 * The clips of the site: short scenes played over the real screenshots of docs/img/shots/ (assets/site.js).
 *
 * A shot: img (the screenshot), cam [scale, focus x, focus y] (the camera: 1 shows the whole width, the focus is
 * a fraction of the picture that the stage centres on), cur [x, y] (where the cursor goes, fractions of the
 * picture, or null), click (the cursor clicks), cap (the caption), ms (how long it lasts).
 *
 * Coordinates come from the screenshots of tools/screenshots: when one is taken again and its layout moves,
 * check the clips that use it (php build.php lists them by image).
 */

return [
    'ask' => [
        'title' => 'Ask in plain words',
        'sub' => 'A request becomes a story with a plan',
        'shots' => [
            ['img' => 'projects', 'cam' => [1, .5, 0], 'cur' => [.56, .3], 'cap' => 'Maria is the PM of Shop Acme. Her projects, her role on each, the state of her workspace there.', 'ms' => 2600],
            ['img' => 'projects', 'cam' => [1.8, .58, .2], 'cur' => [.515, .222], 'click' => true, 'cap' => 'She opens Shop Acme: her own workspace, a clone of the repository on the server.', 'ms' => 2200],
            ['img' => 'chat-top', 'cam' => [1.7, .42, .2], 'cur' => [.6, .245], 'cap' => '“The client wants to filter orders by date range. Can we have it by Friday?”', 'ms' => 3000],
            ['img' => 'chat-top', 'cam' => [1.7, .42, .4], 'cur' => [.3, .355], 'cap' => 'Claude reads the PRD and the backlog with the Larapilot skills, writes story US-014 and plans it.', 'ms' => 3200],
            ['img' => 'chat-top', 'cam' => [1.7, .42, .57], 'cur' => [.235, .54], 'cap' => 'Every command it ran is one row; Details opens it.', 'ms' => 2400],
            ['img' => 'chat-top', 'cam' => [1.45, .83, .33], 'cur' => [.71, .32], 'cap' => 'On the right, the preview of her own branch: the new filter, already there.', 'ms' => 2800],
        ],
    ],
    'approve' => [
        'title' => 'Approve what matters',
        'sub' => 'A permission card before anything risky',
        'shots' => [
            ['img' => 'chat-permission', 'cam' => [1, .5, 0], 'cur' => [.5, .62], 'cap' => 'Implementation starts on a branch. Tests, linters and the asset build run on their own.', 'ms' => 2600],
            ['img' => 'chat-permission', 'cam' => [1.7, .42, .8], 'cur' => [.4, .785], 'cap' => 'Before wiping the workspace database, Claude asks: migrate:fresh --seed.', 'ms' => 2800],
            ['img' => 'chat-permission', 'cam' => [1.8, .4, .82], 'cur' => [.252, .854], 'click' => true, 'cap' => 'Allow runs it once. Always allow, for good on this project. Deny says no.', 'ms' => 2800],
            ['img' => 'chat-settings', 'cam' => [1.3, .5, .4], 'cur' => [.6, .49], 'cap' => 'Model & mode: the agent, the model and the effort, per conversation.', 'ms' => 2800],
            ['img' => 'chat-settings', 'cam' => [1.6, .5, .82], 'cur' => [.367, .873], 'click' => true, 'cap' => 'And how much it may do before asking: ask first, edits allowed, autopilot, or plan only.', 'ms' => 3000],
        ],
    ],
    'review' => [
        'title' => 'See the change',
        'sub' => 'Git, history, files and a shell beside the chat',
        'shots' => [
            ['img' => 'chat-permission', 'cam' => [1.6, .78, .12], 'cur' => [.771, .116], 'click' => true, 'cap' => 'The Git tab reads the working tree of the workspace.', 'ms' => 2200],
            ['img' => 'chat-changes', 'cam' => [1.7, .82, .45], 'cur' => [.76, .465], 'cap' => 'Three files changed, each with the lines it adds and removes.', 'ms' => 2600],
            ['img' => 'chat-changes', 'cam' => [1.6, .84, .76], 'cur' => [.8, .76], 'cap' => 'The diff, before anything ships.', 'ms' => 2600],
            ['img' => 'chat-changes', 'cam' => [1.7, .82, .3], 'cur' => [.723, .352], 'click' => true, 'cap' => 'Commit, push and publish — or let Claude open the pull request.', 'ms' => 2600],
            ['img' => 'history', 'cam' => [1.7, .82, .3], 'cur' => [.774, .156], 'click' => true, 'cap' => 'History: every branch in one graph, with its merges and tags.', 'ms' => 2600],
            ['img' => 'files', 'cam' => [1.5, .84, .32], 'cur' => [.718, .292], 'click' => true, 'cap' => 'Files: the same workspace in an editor.', 'ms' => 2400],
            ['img' => 'terminal', 'cam' => [1.5, .84, .3], 'cur' => [.82, .164], 'click' => true, 'cap' => 'Terminal: a shell in the workspace, as you, with shortcuts for the project’s commands.', 'ms' => 2800],
        ],
    ],
    'plan' => [
        'title' => 'Plan with subagents',
        'sub' => 'Skills, plan mode, work in parallel',
        'shots' => [
            ['img' => 'chat-skills', 'cam' => [1.6, .4, .86], 'cur' => [.215, .943], 'cap' => '“/” lists the skills of the project: Larapilot’s and the repository’s own.', 'ms' => 2800],
            ['img' => 'chat-skills', 'cam' => [1.7, .4, .78], 'cur' => [.24, .8], 'click' => true, 'cap' => '/larapilot-plan, /larapilot-implement, /larapilot-review: a click starts one.', 'ms' => 2600],
            ['img' => 'chat-plan', 'cam' => [1.6, .42, .16], 'cur' => [.46, .136], 'cap' => 'Plan only: Claude reads and proposes, and changes nothing.', 'ms' => 2600],
            ['img' => 'chat-plan', 'cam' => [1.6, .42, .34], 'cur' => [.3, .32], 'cap' => 'Two subagents in parallel, each a card with its steps, its time and its report.', 'ms' => 3000],
            ['img' => 'chat-plan', 'cam' => [1.5, .42, .6], 'cur' => [.5, .6], 'cap' => 'What is still missing for release 1.4, story by story.', 'ms' => 2800],
        ],
    ],
    'roles' => [
        'title' => 'A role per project',
        'sub' => 'PM here, developer there, client elsewhere',
        'shots' => [
            ['img' => 'projects-roles', 'cam' => [1, .5, 0], 'cur' => [.4, .27], 'cap' => 'Luca develops four projects and is the PM of a fifth.', 'ms' => 2600],
            ['img' => 'projects-roles', 'cam' => [1.8, .78, .26], 'cur' => [.752, .272], 'cap' => 'Each card says his role there: the chat, the presets and the tabs follow it.', 'ms' => 2800],
            ['img' => 'project-settings-members', 'cam' => [1.4, .55, .32], 'cur' => [.6, .3], 'cap' => 'An administrator gives each person a role on the project, in Settings → Members & roles.', 'ms' => 3000],
            ['img' => 'project-settings-members', 'cam' => [1.6, .62, .38], 'cur' => [.65, .37], 'click' => true, 'cap' => 'Client, developer or PM: the role is the project’s, not the person’s.', 'ms' => 2600],
            ['img' => 'client-view', 'cam' => [1, .5, 0], 'cur' => [.8, .3], 'cap' => 'A client follows the site, not the code: no chat, no workspace, the preview of the deploy branch.', 'ms' => 3200],
        ],
    ],
    'infrastructure' => [
        'title' => 'Servers, zones and buckets',
        'sub' => 'Eight connectors, attached to projects',
        'shots' => [
            ['img' => 'admin-connectors', 'cam' => [1, .5, 0], 'cur' => [.6, .28], 'cap' => 'Connectors: AWS, DigitalOcean, Hetzner, Cloudflare, Cipi, Boogle, Hackly and Johnny.', 'ms' => 3000],
            ['img' => 'admin-connectors', 'cam' => [1.7, .76, .2], 'cur' => [.955, .162], 'click' => true, 'cap' => 'Turn on the ones the team uses, each with as many accounts as you need.', 'ms' => 2600],
            ['img' => 'project-overview', 'cam' => [1, .5, 0], 'cur' => [.62, .2], 'cap' => 'A project’s Infrastructure tab: everything it runs on, read live with the team’s accounts.', 'ms' => 3000],
            ['img' => 'project-overview', 'cam' => [1.6, .42, .28], 'cur' => [.317, .39], 'click' => true, 'cap' => 'The Cipi app, the Boogle project, the bucket, the Droplet and the zone, as cards.', 'ms' => 2800],
            ['img' => 'cipi-hub', 'cam' => [1.5, .62, .2], 'cur' => [.818, .161], 'click' => true, 'cap' => 'Deploy, roll back, logs, .env, cipi.yml: only the actions handed to each role.', 'ms' => 3000],
            ['img' => 'cipi-hub', 'cam' => [1.7, .45, .12], 'cur' => [.47, .115], 'cap' => 'Who sees it, who acts on it, and which actions they may run.', 'ms' => 2600],
        ],
    ],
    'tools' => [
        'title' => 'The tools a studio lives in',
        'sub' => 'Databases, SSH, passwords, backups',
        'shots' => [
            ['img' => 'databases', 'cam' => [1, .5, 0], 'cur' => [.5, .3], 'cap' => 'Databases: MySQL, MariaDB, PostgreSQL, SQLite, Redis and Valkey, directly or through an SSH tunnel.', 'ms' => 3000],
            ['img' => 'databases', 'cam' => [1.7, .36, .22], 'cur' => [.32, .217], 'click' => true, 'cap' => 'Open one.', 'ms' => 1800],
            ['img' => 'database-data', 'cam' => [1.35, .6, .3], 'cur' => [.415, .161], 'cap' => 'Rows with filters, pages and export; a double click changes a cell.', 'ms' => 2800],
            ['img' => 'database-sql', 'cam' => [1.4, .55, .32], 'cur' => [.405, .336], 'click' => true, 'cap' => 'The SQL editor: one result per statement, saved queries and history.', 'ms' => 2800],
            ['img' => 'ssh-files', 'cam' => [1.35, .58, .28], 'cur' => [.901, .043], 'click' => true, 'cap' => 'SSH in the browser, with the server’s files over SFTP beside the terminal.', 'ms' => 2800],
            ['img' => 'vault', 'cam' => [1.5, .55, .16], 'cur' => [.26, .278], 'cap' => 'A password manager, shared on purpose: by project, by role, or with one person.', 'ms' => 2800],
            ['img' => 'backups', 'cam' => [1.35, .62, .4], 'cur' => [.947, .365], 'click' => true, 'cap' => 'Backups in any direction, SSH or S3, on as many schedules as you like.', 'ms' => 2800],
        ],
    ],
    'admin' => [
        'title' => 'Run the place',
        'sub' => 'Home, projects, updates',
        'shots' => [
            ['img' => 'home', 'cam' => [1, .5, 0], 'cur' => [.42, .175], 'cap' => 'Home: what waits for you across every project and every git account.', 'ms' => 2800],
            ['img' => 'admin-project-new', 'cam' => [1.25, .5, .2], 'cur' => [.5, .223], 'cap' => 'A new project: a repository on any of four git hosts, or a new one Studio creates.', 'ms' => 3000],
            ['img' => 'admin-project-new', 'cam' => [1.4, .5, .62], 'cur' => [.6, .573], 'cap' => 'Its deploy branch, its PHP, its database, and the people with their role on it.', 'ms' => 2800],
            ['img' => 'admin-project-new', 'cam' => [1.5, .58, .86], 'cur' => [.63, .894], 'click' => true, 'cap' => 'Save it: the site deploys now and on every push.', 'ms' => 2400],
            ['img' => 'admin-system', 'cam' => [1.4, .6, .16], 'cur' => [.925, .142], 'click' => true, 'cap' => 'System: Studio updates itself every night, on the channel you chose.', 'ms' => 2800],
            ['img' => 'admin-system', 'cam' => [1.5, .58, .78], 'cur' => [.675, .811], 'click' => true, 'cap' => 'PHP 8.6 by default; 8.5, 8.4 and 8.3 when a project needs them.', 'ms' => 2800],
        ],
    ],
    'access' => [
        'title' => 'One account, every door',
        'sub' => 'Single sign-on with roles, second factors, an audit log',
        'shots' => [
            ['img' => 'login', 'cam' => [1.6, .25, .31], 'cur' => [.244, .308], 'click' => true, 'cap' => 'Continue with Checkin — or Entra ID, Google, Okta, Keycloak, any OpenID Connect provider.', 'ms' => 2800],
            ['img' => 'sso-provider', 'cam' => [1.5, .5, .6], 'cur' => [.42, .59], 'cap' => 'The roles claim of the provider chooses the role: admin → Administrator, pm → PM, member → Developer.', 'ms' => 3200],
            ['img' => 'two-factor-challenge', 'cam' => [1.7, .25, .47], 'cur' => [.243, .468], 'click' => true, 'cap' => 'After the password: a passkey of the account, the authenticator app or a code by email.', 'ms' => 2800],
            ['img' => 'audit', 'cam' => [1.2, .55, .55], 'cur' => [.4, .85], 'cap' => 'The audit log: who signed in, who tried, who changed what — kept the way the GDPR asks.', 'ms' => 3000],
        ],
    ],
];
