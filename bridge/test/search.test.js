import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { rank, searchFiles } from '../src/search.js';

function project({ git = true } = {}) {
  const root = mkdtempSync(join(tmpdir(), 'studio-search-'));
  const files = ['.gitignore', 'README.md', 'app/Models/User.php', 'app/Http/Controllers/UserController.php', 'tests/UserTest.php', 'vendor/x/User.php', 'node_modules/user/index.js'];
  for (const file of files) {
    mkdirSync(join(root, file, '..'), { recursive: true });
    writeFileSync(join(root, file), file === '.gitignore' ? 'vendor\nnode_modules\n' : 'x');
  }
  if (git) execFileSync('git', ['init', '-q'], { cwd: root });
  return root;
}

test('files by name: the nearest name first, what git ignores never, folders too', async (t) => {
  const root = project();
  t.after(() => rmSync(root, { recursive: true, force: true }));
  const found = await searchFiles(root, 'user');
  assert.equal(found[0].path, 'app/Models/User.php');
  assert.deepEqual(found.map((file) => file.path).sort(), ['app/Http/Controllers/UserController.php', 'app/Models/User.php', 'tests/UserTest.php']);
  assert.equal((await searchFiles(root, 'usrctrl'))[0].path, 'app/Http/Controllers/UserController.php');
  assert.deepEqual((await searchFiles(root, 'models'))[0], { path: 'app/Models', type: 'dir' });
  assert.deepEqual((await searchFiles(root, '')).map((file) => file.path), ['.gitignore', 'app', 'README.md', 'tests']);
  assert.equal((await searchFiles(root, 'user', { limit: 1 })).length, 1);
});

test('a folder with no repository is walked, without its dependencies', async (t) => {
  const root = project({ git: false });
  t.after(() => rmSync(root, { recursive: true, force: true }));
  assert.ok(!(await searchFiles(root, 'user')).some((file) => /vendor|node_modules/.test(file.path)));
});

test('letters far apart are not a match', () => {
  assert.equal(rank('app/http/kernel.php', 'zzz'), null);
  assert.ok(rank('app/models/user.php', 'user') < rank('app/user/thing.php', 'user'));
});
