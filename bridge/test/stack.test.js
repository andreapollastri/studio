import test from 'node:test';
import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { chmod, mkdir, mkdtemp, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { studioAgents, studioPrompt } from '../src/agents.js';
import { codexPrompt } from '../src/codex.js';
import { CommandError, parseCommand } from '../src/commands.js';
import { Sandboxes } from '../src/sandboxes.js';
import { normalizeStack } from '../src/stack.js';

const run = promisify(execFile);

test('the agent is told what the project is made with, where it is served from and which file is this copy\'s own', () => {
  const symfony = normalizeStack({ framework: 'symfony', public_dir: 'public', env_file: '.env.local' });
  assert.deepEqual(symfony, { framework: 'symfony', publicDir: 'public', envFile: '.env.local' });
  assert.match(studioPrompt({ stack: symfony }), /a Symfony application, served from `public\/`.*`\.env\.local`/);
  assert.match(codexPrompt({ stack: symfony }), /a Symfony application/);

  const wordpress = normalizeStack({ framework: 'wordpress', public_dir: '.', env_file: '.env' });
  assert.match(studioPrompt({ stack: wordpress }), /a WordPress application, served from the top of the repository/);
  assert.match(studioAgents({ stack: wordpress })['code-reviewer'].prompt, /in a WordPress project[\s\S]*nonces/);

  const laravel = normalizeStack({ framework: 'laravel', public_dir: 'public', env_file: '.env' });
  assert.match(studioAgents({ stack: laravel })['code-reviewer'].prompt, /in a Laravel project\. Read `git status` and `git diff HEAD`/);
  assert.match(studioAgents({ stack: laravel })['test-runner'].prompt, /`php artisan test`/);
});

test('a kind nobody knows is a PHP app; a folder that is not one is left out; an older Studio says nothing', () => {
  assert.deepEqual(normalizeStack({ framework: 'constructor', public_dir: '../etc', env_file: '`rm`' }), { framework: 'php', publicDir: null, envFile: '.env' });
  assert.doesNotMatch(studioPrompt({}), /The project is/);
  assert.match(studioAgents({})['code-reviewer'].prompt, /in a PHP project/);
});

test('the console of Symfony and WP-CLI run from the dashboard, without what drops data or never ends', () => {
  assert.deepEqual(parseCommand('php bin/console cache:clear').args, ['bin/console', '--ansi', 'cache:clear']);
  assert.deepEqual(parseCommand('php bin/phpunit --filter=Shop').args, ['bin/phpunit', '--colors=always', '--filter=Shop']);
  assert.equal(parseCommand('wp plugin list').bin, 'wp');
  assert.equal(parseCommand('vendor/bin/php-cs-fixer fix').bin, 'php');

  for (const bad of [
    'php bin/console', 'php bin/console doctrine:database:drop --force', 'php bin/console doctrine:schema:drop', 'php bin/console messenger:consume async',
    'wp', 'wp eval 1', 'wp db reset --yes', 'wp shell', 'wp plugin list --exec=x', 'wp option get home --ssh=host', 'wp user create x x@y.z', 'wp site empty --yes',
  ]) {
    assert.throws(() => parseCommand(bad), CommandError, bad);
  }
});

test('a sandbox starts with Symfony\'s own settings too', async () => {
  const parent = await mkdtemp(join(tmpdir(), 'studio-stack-'));
  const dir = join(parent, 'shop');
  await mkdir(join(dir, 'bin'), { recursive: true });
  await writeFile(join(dir, '.gitignore'), '.env.local\n');
  await writeFile(join(dir, '.env'), 'APP_ENV=dev\n');
  await writeFile(join(dir, '.env.local'), 'DATABASE_URL=x\n');
  await writeFile(join(dir, 'bin/console'), '#!/usr/bin/env php\n');
  await chmod(join(dir, 'bin/console'), 0o755);
  const git = (...args) => run('git', ['-c', 'user.name=M', '-c', 'user.email=m@agency.test', ...args], { cwd: dir });
  await git('init', '-q', '-b', 'main');
  await git('add', '-A');
  await git('commit', '-q', '-m', 'first');

  const state = await new Sandboxes(dir, join(parent, '.sandboxes')).create('c1', { branch: 'studio/c1' });
  assert.ok(existsSync(join(state.path, '.env.local')));
});
