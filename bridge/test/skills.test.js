import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { expandSkillCommand, listSkills, parseFrontMatter } from '../src/skills.js';

test('skills are read from .larapilot/skills and the .claude mirror without duplicates', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'studio-skills-'));
  await mkdir(join(dir, '.larapilot/skills/acme-gate'), { recursive: true });
  await writeFile(join(dir, '.larapilot/skills/acme-gate/SKILL.md'), '---\nname: acme-gate\ndescription: "GO or NO-GO before a release"\n---\n# body');
  await mkdir(join(dir, '.claude/skills/acme-gate'), { recursive: true });
  await writeFile(join(dir, '.claude/skills/acme-gate/SKILL.md'), '---\nname: acme-gate\ndescription: mirror\n---');
  await mkdir(join(dir, '.claude/skills/only-here'), { recursive: true });
  await writeFile(join(dir, '.claude/skills/only-here/SKILL.md'), '---\ndescription: no name line\n---');

  const skills = await listSkills(dir);
  assert.deepEqual(skills, [
    { name: 'acme-gate', description: 'GO or NO-GO before a release', source: '.larapilot/skills' },
    { name: 'only-here', description: 'no name line', source: '.claude/skills' },
  ]);
});

test('a Symfony project keeps its own in .partitura/skills, beside those AI Mate publishes', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'studio-skills-'));
  await mkdir(join(dir, '.partitura/skills/acme-gate'), { recursive: true });
  await writeFile(join(dir, '.partitura/skills/acme-gate/SKILL.md'), '---\nname: acme-gate\ndescription: GO or NO-GO\n---');
  for (const mirror of ['.claude', '.agents']) {
    await mkdir(join(dir, mirror, 'skills/mate-partitura-inception'), { recursive: true });
    await writeFile(join(dir, mirror, 'skills/mate-partitura-inception/SKILL.md'), '---\nname: mate-partitura-inception\ndescription: Runs product inception\n---');
  }

  assert.deepEqual(await listSkills(dir), [
    { name: 'acme-gate', description: 'GO or NO-GO', source: '.partitura/skills' },
    { name: 'mate-partitura-inception', description: 'Runs product inception', source: '.claude/skills' },
  ]);
  assert.match(await expandSkillCommand('/acme-gate 2.1', dir), /read `\.partitura\/skills\/acme-gate\/SKILL\.md` now/);
});

test('a workspace without skills yields an empty list', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'studio-noskills-'));
  assert.deepEqual(await listSkills(dir), []);
});

test('front matter without fences is empty', () => {
  assert.deepEqual(parseFrontMatter('# just markdown'), {});
});

test('commands of the repository and the person\'s own skills and commands are listed too; the repository wins', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'studio-skills-'));
  const home = await mkdtemp(join(tmpdir(), 'studio-claude-'));
  await mkdir(join(dir, '.claude/commands/release'), { recursive: true });
  await writeFile(join(dir, '.claude/commands/deploy-check.md'), '---\nargument-hint: "[environment]"\n---\n# Deploy check\n\nCheck that a deploy can go out.\n');
  await writeFile(join(dir, '.claude/commands/release/notes.md'), 'Write the release notes from the merged PRs.');
  await mkdir(join(home, 'skills/my-review'), { recursive: true });
  await writeFile(join(home, 'skills/my-review/SKILL.md'), '---\nname: my-review\ndescription: My own review checklist\n---');
  await mkdir(join(home, 'commands'), { recursive: true });
  await writeFile(join(home, 'commands/deploy-check.md'), 'Mine, hidden by the repository\'s');

  assert.deepEqual(await listSkills(dir, { claudeDir: home }), [
    { name: 'deploy-check', description: 'Check that a deploy can go out.', source: '.claude/commands', argument_hint: '[environment]' },
    { name: 'my-review', description: 'My own review checklist', source: '~/.claude/skills' },
    { name: 'release:notes', description: 'Write the release notes from the merged PRs.', source: '.claude/commands' },
  ]);
});

test('skills a folder or two down are found (~/.claude/skills/synced/<name>), hidden folders are not', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'studio-skills-'));
  const home = await mkdtemp(join(tmpdir(), 'studio-claude-'));
  await mkdir(join(dir, '.claude/skills/laravel-best-practices'), { recursive: true });
  await writeFile(join(dir, '.claude/skills/laravel-best-practices/SKILL.md'), '---\nname: laravel-best-practices\ndescription: Boost\n---');
  await mkdir(join(home, 'skills/synced/larapilot-inception/references'), { recursive: true });
  await writeFile(join(home, 'skills/synced/larapilot-inception/SKILL.md'), '---\nname: larapilot-inception\ndescription: Runs product inception\n---');
  // a skill's own files are not skills
  await writeFile(join(home, 'skills/synced/larapilot-inception/references/SKILL.md'), '---\nname: not-a-skill\n---');
  await mkdir(join(home, 'skills/.cache/x'), { recursive: true });
  await writeFile(join(home, 'skills/.cache/x/SKILL.md'), '---\nname: hidden\n---');

  assert.deepEqual((await listSkills(dir, { claudeDir: home })).map((s) => `${s.name} ${s.source}`), [
    'larapilot-inception ~/.claude/skills',
    'laravel-best-practices .claude/skills',
  ]);
});
