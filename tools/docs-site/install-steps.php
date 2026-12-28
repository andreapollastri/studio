<?php

/**
 * The installation, step by step, as installer/install.sh prints it: the terminals of the home page and of the
 * Quickstart. When the installer changes what it asks or prints, change it here too.
 */

$banner = static function (array $lines): array {
    $w = max(array_map('mb_strlen', $lines));

    return array_map(static fn (string $l): array => ['o' => [['    ', ''], ['  '.$l.str_repeat(' ', $w - mb_strlen($l)).'  ', 'banner']], 'd' => 40], ['', ...$lines, '']);
};
$say = static fn (string $t, int $d = 260): array => ['o' => [['==> '.$t, 'cyan']], 'd' => $d];
$note = static fn (string $t, int $d = 60): array => ['o' => '    '.$t, 'd' => $d];

return [
    [
        'title' => 'Step 1 — Run the installer',
        'label' => 'Run the installer',
        'text' => 'One line on a fresh Ubuntu 24.04 or 26.04 VPS, as root. It asks five questions, then does the rest.',
        'where' => 'server',
        'script' => [
            ['c' => INSTALL],
            ['o' => '', 'd' => 500],
            ['o' => [['  Studio', 'hl'], [' — one server for a team of Laravel and Symfony workspaces', '']]],
            ['o' => [['  Ubuntu 26.04 · amd64', 'dim']]],
            $say('1/6 · The domain', 500),
            $note('Every host of Studio hangs under one domain:'),
            $note('  studio.<domain>             the dashboard'),
            $note('  <project>.<domain>          the deploy branch of a project'),
            $note('  <user>-<project>.<domain>   one person’s workspace preview'),
            ['ask' => 'Domain (for example dev.example.com):', 'a' => 'dev.agency.com'],
        ],
    ],
    [
        'title' => 'Step 2 — One DNS record',
        'label' => 'Point one DNS record',
        'text' => 'A wildcard, <code>*.your-domain</code> → the server. The installer checks it; certificates are issued on demand.',
        'where' => 'DNS',
        'script' => [
            $say('2/6 · DNS', 200),
            $note('Create this record at your DNS provider, then come back here:'),
            ['o' => ''],
            ['o' => [['      *.dev.agency.com    A    203.0.113.10', 'hl']]],
            ['o' => ''],
            $note('(a wildcard covers every project and preview; nothing else is needed)'),
            ['ask' => 'Press Enter to check the DNS, or type  s  to skip the check:', 'a' => ''],
            ['o' => [['    ✓ ', 'ok'], ['probe-3fa9c1.dev.agency.com and studio.dev.agency.com resolve to 203.0.113.10', '']], 'd' => 900],
        ],
    ],
    [
        'title' => 'Step 3 — The first administrator',
        'label' => 'Create the first administrator',
        'text' => 'A name and an email. The password is generated, and shown before anything is installed.',
        'where' => '',
        'script' => [
            $say('3/6 · The first administrator', 200),
            ['ask' => 'Name:', 'a' => 'Andrea Pollastri'],
            ['ask' => 'Email:', 'a' => 'andrea@agency.com'],
            $note('The password of this account is generated: the summary below shows it, save it.', 300),
        ],
    ],
    [
        'title' => 'Step 4 — Your git host',
        'label' => 'Connect your git host',
        'text' => 'GitHub, GitLab, Bitbucket Cloud, Azure DevOps or a Hub of your own: the host of your first token, checked with it. The other four stay available to everyone.',
        'where' => '',
        'script' => [
            $say('4/6 · The git provider', 200),
            $note('  1) GitHub      2) GitLab (gitlab.com or self-managed)      3) Bitbucket Cloud      4) Azure DevOps'),
            $note('  5) Hub, your own git platform (https://hub.web.ap.it)'),
            ['ask' => 'Provider [1]:', 'a' => '1'],
            $say('5/6 · Your GitHub token', 400),
            $note('Create a fine-grained personal access token:'),
            $note('  GitHub → Settings → Developer settings → Personal access tokens → Fine-grained → Generate'),
            $note('  Permissions: Contents, Pull requests, Administration, Webhooks (read & write) · Metadata (read)'),
            ['ask' => 'GitHub token (empty = add it later from the dashboard):', 'a' => ''],
            ['o' => [['    ✓ ', 'ok'], ['the token belongs to andreapollastri', '']], 'd' => 800],
            $say('6/6 · Local inference (optional)', 400),
            $note('Studio can run open models on this server itself: an AI agent with no account anywhere,'),
            $note('for when a provider is down, or for code that must not leave the server.'),
            $note('This server: 8 threads · 32 GB RAM · no NVIDIA GPU found'),
            ['ask' => 'Install it now, with the model that fits this server? [y/N]:', 'a' => 'y'],
        ],
    ],
    [
        'title' => 'Step 5 — Install, then sign in',
        'label' => 'Install, then sign in',
        'text' => 'About ten minutes later, <code>https://studio.&lt;domain&gt;</code>. Studio updates itself every night from then on.',
        'where' => 'browser',
        'script' => [
            $note('Domain:        dev.agency.com  (server 203.0.113.10)', 200),
            $note('Dashboard:     https://studio.dev.agency.com'),
            $note('Administrator: Andrea Pollastri <andrea@agency.com>'),
            $note('Studio:        v'.VERSION.', the newest release; updated every night to each new release'),
            $note('Local models:  Ollama on this server, with the model that fits it: no account, nothing leaves the server.'),
            ...$banner([
                'SAVE THESE DETAILS NOW. The password is generated for you and shown only here',
                '',
                'Dashboard:  https://studio.dev.agency.com',
                'Email:      andrea@agency.com',
                'Password:   kQ7vXw2LmR9tZp4HcN8s',
            ]),
            ['ask' => 'Saved them? Install now? [Y/n]:', 'a' => 'y'],
            $say('Packages'),
            ['bar' => 'Updating Ubuntu            ', 'ms' => 1500],
            ['bar' => 'Caddy, PHP 8.6, MariaDB,   ', 'ms' => 1300],
            ['bar' => 'PostgreSQL, redis, Node    ', 'ms' => 1100],
            ['bar' => 'Claude Code, gh, Chromium  ', 'ms' => 1200],
            $say('Studio v'.VERSION),
            ['bar' => 'Build, migrate, admin      ', 'ms' => 1300],
            $say('Services'),
            ['o' => ''],
            ['o' => [['  Studio v'.VERSION.' is installed.', 'green']], 'd' => 400],
            $note('Next: sign in at https://studio.dev.agency.com, turn on two-factor, add your Claude account', 300),
            $note('in Settings → Accounts, then create the first project from Administration → Projects.'),
        ],
    ],
];
