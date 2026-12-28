<?php

return [

    /*
    |--------------------------------------------------------------------------
    | The server
    |--------------------------------------------------------------------------
    | One Ubuntu VPS hosts Studio, every project site and every preview:
    |   studio.<domain>            this app
    |   <project>.<domain>         the deploy branch of a project
    |   <user>-<project>.<domain>  one person's workspace on a project
    */
    'domain' => env('STUDIO_DOMAIN', 'localhost'),

    // Where the dashboard answers when it is not studio.<domain>: a host an administrator gave it
    // (studio-domain dashboard <host>, or Administration → System), which sets APP_URL with it.
    'dashboard_host' => env('STUDIO_DASHBOARD_HOST'),

    // The domain, the dashboard's address and a new certificate, asked from Administration →
    // System: root's studio-domain runs them as a unit and leaves these two files to read.
    'domain_task' => [
        'state' => env('STUDIO_DOMAIN_STATE', '/var/lib/studio-domain/state.json'),
        'log' => env('STUDIO_DOMAIN_LOG', '/var/lib/studio-domain/task.log'),
    ],

    // This server's public IPv4 addresses, which other domains must point at (Administration →
    // Domains); empty = what the dashboard's host resolves to, right for every usual installation.
    'server_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('STUDIO_SERVER_IPS', ''))))),

    // Any other <name>.<domain> shows Studio's welcome page. Its certificate is
    // issued on demand like the others, but only for so many new names a day:
    // Let's Encrypt allows 50 new certificates a week per registered domain.
    'welcome_certificates_per_day' => (int) env('STUDIO_WELCOME_CERTIFICATES_PER_DAY', 3),

    /*
    |--------------------------------------------------------------------------
    | The git provider
    |--------------------------------------------------------------------------
    | One per installation, chosen in the installer: github, gitlab, bitbucket,
    | azure (the remote forges Larapilot integrates with) or hub. Every project
    | is a repository there and every person connects a token for it.
    | STUDIO_GIT_URL: a self-managed GitLab (default https://gitlab.com), the
    | Azure DevOps organization (https://dev.azure.com/<organization>, required)
    | or the address of the Hub (required).
    */
    'git' => [
        'provider' => env('STUDIO_GIT_PROVIDER', 'github'),
        'url' => env('STUDIO_GIT_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Updates
    |--------------------------------------------------------------------------
    | The installed release and where the root updater leaves its state; the
    | updater only ever moves to the newest stable release tag, never to main.
    */
    'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: 'dev',

    'updates' => [
        'state' => env('STUDIO_UPDATE_STATE', '/var/lib/studio-update/state.json'),
        'repository' => env('STUDIO_UPDATE_REPOSITORY', 'https://github.com/andreapollastri/studio'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Registration
    |--------------------------------------------------------------------------
    | Invite-only: an administrator creates every account.
    */
    'registration' => false,

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    | Who may reach the endpoints meant for Caddy, the bridges and the SSH
    | gateway (127.0.0.1:8081); how many sign-in attempts an address gets; the
    | password rules; the remember-me cookie; the headers of every page. The
    | security log (storage/logs/security.log, App\Support\SecurityLog) is what
    | fail2ban reads on a server. Who must set two-factor up is a setting of
    | Administration → System (App\Server\SecurityPolicy).
    */
    'security' => [
        // off for a development setup whose bridge does not run on this machine (a container)
        'internal_loopback_only' => (bool) env('STUDIO_INTERNAL_LOOPBACK_ONLY', true),
        // sign-in attempts a minute: on one account from one address, and from one address whatever the accounts
        'login_per_minute' => (int) env('STUDIO_LOGIN_PER_MINUTE', 5),
        'login_per_ip_per_minute' => (int) env('STUDIO_LOGIN_PER_IP_PER_MINUTE', 20),
        // the shortest password (every password is also refused when it appears in leaked lists)
        'password_min' => (int) env('STUDIO_PASSWORD_MIN', 12),
        // Strict-Transport-Security, sent over https; empty for none
        'hsts' => env('STUDIO_HSTS', 'max-age=31536000; includeSubDomains'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Workspace driver
    |--------------------------------------------------------------------------
    | "native" runs workspaces on this server through the privileged helper
    | the installer puts in place. "local" points every workspace at one
    | bridge on this machine: the development mode, and what the tests use.
    */
    'driver' => env('STUDIO_WORKSPACE_DRIVER', 'local'),

    // PHP versions installed on the server, for the sites and workspaces; the
    // installer and the updater keep this list in step with what is installed.
    'php_versions' => array_values(array_filter(array_map('trim', explode(',', (string) env('STUDIO_PHP_VERSIONS', '8.6'))))),

    'native' => [
        'helper' => env('STUDIO_HELPER', '/usr/local/sbin/studio-admin'),
        'sudo' => (bool) env('STUDIO_HELPER_SUDO', true),
        'timeout' => (int) env('STUDIO_HELPER_TIMEOUT', 1200),
        // Each workspace's bridge listens on 127.0.0.1 at base + workspace id.
        'bridge_port_base' => (int) env('STUDIO_BRIDGE_PORT_BASE', 42000),
        // Reverb, when a project has it on: the site listens at 9000 + project id,
        // each workspace preview at this base + workspace id.
        'workspace_reverb_port_base' => (int) env('STUDIO_WORKSPACE_REVERB_PORT_BASE', 20000),
    ],

    'local' => [
        'bridge_url' => env('STUDIO_LOCAL_BRIDGE_URL', 'http://127.0.0.1:4455'),
        'bridge_token' => env('STUDIO_LOCAL_BRIDGE_TOKEN', 'local-bridge-token'),
        'app_url' => env('STUDIO_LOCAL_APP_URL', 'http://127.0.0.1:8000'),
    ],

    'bridge' => [
        'callback_url' => env('STUDIO_CALLBACK_URL'),
        'timeout' => (int) env('STUDIO_BRIDGE_TIMEOUT', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | SSH terminal
    |--------------------------------------------------------------------------
    | The SSH page talks to the gateway (ssh-gateway/, the studio-ssh service)
    | over a WebSocket; Caddy serves it at /ssh/ws on Studio's own host. The
    | gateway trades a one-time ticket for the connection at /api/ssh/redeem.
    | STUDIO_SSH_URL only for development, e.g. ws://127.0.0.1:8082/ssh/ws.
    */
    'ssh' => [
        'url' => env('STUDIO_SSH_URL'),
        'ticket_ttl' => (int) env('STUDIO_SSH_TICKET_TTL', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    | Tools → Backups and the projects' Backups tab: rclone moves the data (S3
    | and SFTP, any direction), ssh makes the archives on the source host. The
    | runs go to the backups queue, which the studio-backups worker serves.
    */
    'backups' => [
        'rclone' => env('STUDIO_RCLONE', 'rclone'),
        'ssh' => env('STUDIO_SSH_BINARY', 'ssh'),
        'ssh_keyscan' => env('STUDIO_SSH_KEYSCAN', 'ssh-keyscan'),
        'timeout' => (int) env('STUDIO_BACKUP_TIMEOUT', 21600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Databases
    |--------------------------------------------------------------------------
    | Tools → Databases: MySQL, MariaDB, PostgreSQL, SQLite, Redis and Valkey,
    | direct or through SSH tunnels (OpenSSH masters, forwards to Unix sockets
    | under runtime/). Imports and exports run on the databases queue, which the
    | studio-databases worker serves; the native tools are used when present.
    */
    'databases' => [
        'ssh' => env('STUDIO_SSH_BINARY', 'ssh'),
        'runtime' => env('STUDIO_DB_RUNTIME'),
        // how long a tunnel nobody uses stays open, in seconds
        'tunnel_idle' => (int) env('STUDIO_DB_TUNNEL_IDLE', 900),
        'connect_timeout' => (int) env('STUDIO_DB_CONNECT_TIMEOUT', 10),
        // a statement of the SQL editor, in seconds
        'timeout' => (int) env('STUDIO_DB_TIMEOUT', 120),
        'transfer_timeout' => (int) env('STUDIO_DB_TRANSFER_TIMEOUT', 21600),
        // rows a statement of the editor shows at most
        'row_limit' => (int) env('STUDIO_DB_ROW_LIMIT', 1000),
        // days an export stays to download
        'keep_exports_days' => (int) env('STUDIO_DB_KEEP_EXPORTS_DAYS', 7),
        'max_import_mb' => (int) env('STUDIO_DB_MAX_IMPORT_MB', 512),
        // empty: found on the PATH (mariadb-dump before mysqldump, mariadb before mysql)
        'binaries' => [
            'mysqldump' => env('STUDIO_MYSQLDUMP'),
            'mysql' => env('STUDIO_MYSQL'),
            'pg_dump' => env('STUDIO_PG_DUMP'),
            'psql' => env('STUDIO_PSQL'),
            'sqlite3' => env('STUDIO_SQLITE3'),
        ],
    ],

    // The drive (Tools → Drive): files on the local disk under storage/app/private/drive.
    'drive' => [
        'max_upload_mb' => (int) env('STUDIO_DRIVE_MAX_UPLOAD_MB', 512),
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachments
    |--------------------------------------------------------------------------
    |
    | What a person may put next to a message in the chat: each file goes to the
    | workspace, outside the repository, until the conversation is deleted. The
    | bridge refuses anything over 32 MB on its own.
    |
    */

    'attachments' => [
        'max_mb' => min(32, (int) env('STUDIO_ATTACHMENT_MAX_MB', 32)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo data
    |--------------------------------------------------------------------------
    */
    'demo' => [
        'staging_url' => env('DEMO_STAGING_URL'),
        'preview_url' => env('DEMO_PREVIEW_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission presets
    |--------------------------------------------------------------------------
    | The --permission-mode a new conversation starts with, per role, and the
    | modes each role may switch to from the chat. "auto" is Claude Code's
    | autopilot: a classifier reviews actions instead of asking; "plan" reads
    | and proposes without changing anything.
    */
    'permission_mode' => [
        'admin' => 'acceptEdits',
        'pm' => 'default',
        'dev' => 'acceptEdits',
        'client' => 'plan',
    ],

    'modes' => [
        'default' => ['label' => 'Ask before actions', 'hint' => 'Claude asks before edits and before commands it may not run on its own'],
        'acceptEdits' => ['label' => 'Ask, edits allowed', 'hint' => 'File edits in the workspace run, and so do mkdir, mv, cp and rm inside it; other commands ask'],
        'auto' => ['label' => 'Autopilot', 'hint' => 'A classifier reviews every action; nothing waits for you'],
        'plan' => ['label' => 'Plan only', 'hint' => 'Reads and proposes, changes nothing'],
    ],

    /*
    | The same modes as the agents on Codex's command line read them (Codex, and the Local
    | model): they cannot stop to ask, so each mode is a sandbox, not a question.
    */
    'codex_modes' => [
        'default' => ['hint' => 'Reads, searches and answers in a read-only sandbox: this agent cannot stop to ask, so nothing changes'],
        'acceptEdits' => ['hint' => 'Edits files and runs commands inside the workspace, in a sandbox that keeps the rest of the server out of reach'],
        'auto' => ['hint' => 'No sandbox: it acts on its own wherever the workspace may, the network included'],
        'plan' => ['hint' => 'Reads and proposes, changes nothing'],
    ],

    /*
    | What runs without asking in every mode but "plan", per role, beyond Claude Code's own
    | read-only commands (ls, cat, git status…): the everyday commands of a PHP project that
    | change nothing outside the workspace; those of Laravel, Symfony or WordPress are with
    | the rest of what depends on them, in "frameworks" below. Each person adds their own with
    | "Always allow" on a permission card; Claude Code's rule syntax, Bash(prefix:*) for a prefix.
    */
    'allowed_tools' => [
        'admin' => $everyday = [
            'Bash(vendor/bin/pest:*)', 'Bash(vendor/bin/phpunit:*)', 'Bash(vendor/bin/pint:*)', 'Bash(vendor/bin/phpstan:*)', 'Bash(vendor/bin/rector:*)',
            'Bash(vendor/bin/php-cs-fixer:*)', 'Bash(vendor/bin/phpcs:*)', 'Bash(vendor/bin/phpcbf:*)', 'Bash(vendor/bin/psalm:*)', 'Bash(php -l:*)',
            'Bash(composer install:*)', 'Bash(composer dump-autoload:*)', 'Bash(composer test:*)', 'Bash(composer validate:*)',
            'Bash(npm ci:*)', 'Bash(npm install:*)', 'Bash(npm run build:*)', 'Bash(npm run lint:*)', 'Bash(npm test:*)',
            'Bash(npm run test:*)', 'Bash(npx vitest:*)', 'Bash(npx playwright:*)', 'Bash(npx cypress:*)',
            'Bash(git add:*)', 'Bash(git commit:*)', 'Bash(git status:*)', 'Bash(git diff:*)', 'Bash(git log:*)',
        ],
        'dev' => $everyday,
        'pm' => $everyday,
        'client' => [],
    ],

    'modes_by_role' => [
        'admin' => ['default', 'acceptEdits', 'auto', 'plan'],
        'pm' => ['default', 'acceptEdits', 'auto', 'plan'],
        'dev' => ['default', 'acceptEdits', 'auto', 'plan'],
        'client' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Models and effort
    |--------------------------------------------------------------------------
    | Fallback / label hints when the workspace bridge cannot list models live.
    | The chat prefers Cursor's `agent models` and Claude's Models API (or
    | Claude Code aliases) for the conversation's agent. An empty id leaves
    | the CLI's own default.
    */
    'models' => [
        ['id' => '', 'label' => 'Default'],
        ['id' => 'claude-fable-5-2', 'label' => 'Fable 5.2', 'hint' => 'Hardest reasoning and long agentic work'],
        ['id' => 'claude-opus-5-6', 'label' => 'Opus 5.6', 'hint' => 'Long-running agentic coding'],
        ['id' => 'claude-sonnet-5-6', 'label' => 'Sonnet 5.6', 'hint' => 'Best balance of speed and intelligence'],
        ['id' => 'claude-haiku-5-5', 'label' => 'Haiku 5.5', 'hint' => 'Fastest, for light tasks'],
        ['id' => 'opus', 'label' => 'Opus (latest)', 'hint' => 'Always the newest Opus on your provider'],
        ['id' => 'sonnet', 'label' => 'Sonnet (latest)', 'hint' => 'Always the newest Sonnet on your provider'],
        ['id' => 'haiku', 'label' => 'Haiku (latest)', 'hint' => 'Always the newest Haiku on your provider'],
    ],

    /*
    | Fallback Cursor --model values when `agent models` is unavailable. An empty
    | id is Auto. Live availability still follows the person's Cursor plan.
    */
    'cursor_models' => [
        ['id' => '', 'label' => 'Auto'],
        ['id' => 'composer-2', 'label' => 'Composer 2'],
        ['id' => 'grok-4.7', 'label' => 'Grok 4.7'],
        ['id' => 'claude-fable-5-2', 'label' => 'Claude Fable 5.2'],
        ['id' => 'claude-opus-5-5', 'label' => 'Claude Opus 5.5'],
        ['id' => 'claude-sonnet-5-5', 'label' => 'Claude Sonnet 5.5'],
        ['id' => 'claude-haiku-5-5', 'label' => 'Claude Haiku 5.5'],
        ['id' => 'gpt-5.6-sol', 'label' => 'GPT-5.6 Sol'],
        ['id' => 'gemini-3.8-flash', 'label' => 'Gemini 3.8 Flash'],
    ],

    /*
    | Fallback Codex -m values when `codex debug models` is unavailable. An empty id
    | leaves the account's default. Live availability follows the person's plan or key.
    */
    'codex_models' => [
        ['id' => '', 'label' => 'Default'],
        ['id' => 'gpt-6.3-astra', 'label' => 'GPT-6.3 Astra', 'hint' => 'Most capable'],
        ['id' => 'gpt-6.2-sol', 'label' => 'GPT-6.2 Sol', 'hint' => 'Fast, for coding and everyday work'],
        ['id' => 'gpt-6-luna', 'label' => 'GPT-6 Luna', 'hint' => 'Fast and affordable, for easier tasks'],
    ],

    /*
    | The commands Claude Code has of its own that "/" offers in the chat, when the
    | session says it takes them; the others open screens of the terminal.
    */
    'claude_commands' => [
        'compact' => 'Summarise the conversation to make room',
        'context' => 'Show what fills the agent\'s memory',
        'init' => 'Write the CLAUDE.md of this repository',
        'code-review' => 'Review the changes for bugs',
        'review' => 'Review a pull request',
        'security-review' => 'Review the changes for security problems',
        'simplify' => 'Tidy up the code that changed',
        'verify' => 'Check that a change does what it should by running it',
        'debug' => 'Look into something that went wrong in this session',
        'usage' => 'Show how much of the plan is used',
    ],

    // the quick model that writes a commit message from the changes (the wand of the Changes tab)
    'commit_message_model' => env('STUDIO_COMMIT_MESSAGE_MODEL', 'claude-haiku-5-5'),

    /*
    | Adaptive reasoning for Claude Code (--effort). xhigh sits between high and
    | max on the current models; older models fall back.
    */
    'efforts' => [
        '' => 'Default',
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'xhigh' => 'Extra high',
        'max' => 'Max',
    ],

    /*
    |--------------------------------------------------------------------------
    | What a project is made with
    |--------------------------------------------------------------------------
    | Per App\Enums\Framework: the shortcuts of the Terminal tab (each types its command into
    | the workspace's shell and runs it, as if typed by hand) and what the agent runs without
    | asking there, beside allowed_tools above.
    */
    'frameworks' => [
        'laravel' => [
            'terminal' => [
                ['label' => 'Backlog', 'command' => 'php artisan larapilot:spec-list'],
                ['label' => 'Quality', 'command' => 'php artisan larapilot:quality'],
                ['label' => 'Tests', 'command' => 'php artisan test --compact'],
                ['label' => 'Migrate', 'command' => 'php artisan migrate --force'],
                ['label' => 'Fresh + seed', 'command' => 'php artisan migrate:fresh --seed'],
                ['label' => 'Optimize Clear', 'command' => 'php artisan optimize:clear'],
            ],
            'allowed_tools' => [
                'Bash(php artisan test:*)', 'Bash(php artisan dusk:*)', 'Bash(php artisan route:list:*)', 'Bash(php artisan about:*)', 'Bash(php artisan optimize:clear:*)',
            ],
        ],
        'symfony' => [
            'terminal' => [
                ['label' => 'Backlog', 'command' => 'php bin/console partitura:spec-list'],
                ['label' => 'Quality', 'command' => 'php bin/console partitura:quality'],
                ['label' => 'Tests', 'command' => 'php bin/phpunit'],
                ['label' => 'Migrate', 'command' => 'php bin/console doctrine:migrations:migrate --no-interaction'],
                ['label' => 'New migration', 'command' => 'php bin/console make:migration'],
                ['label' => 'Routes', 'command' => 'php bin/console debug:router'],
                ['label' => 'Lint', 'command' => 'php bin/console lint:container && php bin/console lint:twig templates && php bin/console lint:yaml config'],
                ['label' => 'Cache clear', 'command' => 'php bin/console cache:clear'],
            ],
            'allowed_tools' => [
                'Bash(php bin/phpunit:*)', 'Bash(bin/phpunit:*)', 'Bash(vendor/bin/twig-cs-fixer:*)',
                'Bash(php bin/console partitura:spec-list:*)', 'Bash(bin/console partitura:spec-list:*)',
                'Bash(php bin/console partitura:quality:*)', 'Bash(bin/console partitura:quality:*)',
                'Bash(php bin/console partitura:custom-skill-list:*)', 'Bash(bin/console partitura:custom-skill-list:*)',
                ...array_merge(...array_map(fn (string $command) => ["Bash(php bin/console {$command}:*)", "Bash(bin/console {$command}:*)"], [
                    'about', 'debug:router', 'debug:container', 'debug:config', 'debug:autowiring', 'debug:event-dispatcher', 'debug:twig',
                    'lint:container', 'lint:twig', 'lint:yaml', 'router:match', 'cache:clear', 'doctrine:schema:validate', 'doctrine:migrations:status',
                ])),
            ],
        ],
        'wordpress' => [
            'terminal' => [
                ['label' => 'Status', 'command' => 'wp core version --extra && wp plugin list && wp theme list'],
                ['label' => 'Updates', 'command' => 'wp core check-update; wp plugin list --update=available; wp theme list --update=available'],
                ['label' => 'Update DB', 'command' => 'wp core update-db'],
                ['label' => 'Cron', 'command' => 'wp cron event list'],
                ['label' => 'Flush permalinks', 'command' => 'wp rewrite flush'],
                ['label' => 'Flush cache', 'command' => 'wp cache flush'],
            ],
            'allowed_tools' => [
                'Bash(wp core version:*)', 'Bash(wp core is-installed:*)', 'Bash(wp core verify-checksums:*)', 'Bash(wp plugin list:*)', 'Bash(wp theme list:*)',
                'Bash(wp post list:*)', 'Bash(wp post-type list:*)', 'Bash(wp taxonomy list:*)', 'Bash(wp menu list:*)', 'Bash(wp cron event list:*)',
                'Bash(wp rewrite list:*)', 'Bash(wp rewrite flush:*)', 'Bash(wp cache flush:*)',
            ],
        ],
        'php' => [
            'terminal' => [
                ['label' => 'Tests', 'command' => 'composer test'],
                ['label' => 'Install', 'command' => 'composer install'],
                ['label' => 'Outdated', 'command' => 'composer outdated --direct'],
                ['label' => 'Audit', 'command' => 'composer audit'],
            ],
            'allowed_tools' => [],
        ],
    ],

];
