import test from 'node:test';
import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { Readable } from 'node:stream';
import { Session, claudeEnv } from '../src/session.js';
import { attachmentsDir, saveAttachment } from '../src/attachments.js';
import { spawnFake, startCollector, testConfig, testHome, waitFor } from './helpers.js';

/** A session on the stand-in, with a Studio that listens; `on(type)` finds the events so far. */
async function open(t, { env = {}, config = {}, key = randomUUID() } = {}) {
  const studio = await startCollector();
  const spawned = [];
  const session = new Session(key, testConfig(config), { spawn: (bin, args, options) => { spawned.push(args); return spawnFake(bin, args, { ...options, env: { ...options.env, ...env } }); } });
  t.after(async () => {
    await session.close();
    await studio.close();
  });
  const turn = (text, extra = {}) => ({ text, permission_mode: 'default', callback: { url: studio.url, token: 't' }, ...extra });
  const on = (type) => studio.events().filter((event) => event.type === type);

  return { studio, session, turn, on, spawned, result: (n = 1) => waitFor(() => on('result').length >= n) };
}

test('an interrupted turn keeps what was written and its process; the next message goes on in it', async (t) => {
  const { session, turn, on, spawned, result } = await open(t);
  session.sendTurn(turn('slow'));
  await waitFor(() => on('text_delta').length > 0);
  assert.equal(session.interrupt().interrupted, true);
  await result();
  assert.equal(on('result')[0].subtype, 'interrupted');
  assert.equal(on('result')[0].is_error, false);
  assert.deepEqual(on('error').map((event) => event.code), ['interrupted']);
  assert.equal(on('text').at(-1).text, 'Written so far');
  session.sendTurn(turn('ciao'));
  await result(2);
  assert.equal(on('result')[1].subtype, 'success');
  assert.equal(spawned.length, 1);
});

test('a CLI that does not hear the interrupt is ended, and so is one asked twice', async (t) => {
  for (const twice of [false, true]) {
    const { session, turn, on, result } = await open(t, { env: { FAKE_DEAF: '1' }, config: { interruptGrace: twice ? 60_000 : 60 } });
    session.sendTurn(turn('slow'));
    await waitFor(() => on('text_delta').length > 0);
    session.interrupt();
    if (twice) session.interrupt();
    await result();
    assert.equal(on('result')[0].subtype, 'interrupted');
    assert.equal(session.snapshot().alive, false);
  }
});

test('a message for the running turn is read at its next step; with none running it is refused', async (t) => {
  const { session, turn, on, result } = await open(t);
  assert.throws(() => session.steer({ text: 'hey' }), /no turn is running/);
  session.sendTurn(turn('slow'));
  await waitFor(() => on('text_delta').length > 0);
  session.steer({ text: 'use Pest', uuid: randomUUID() });
  await result();
  assert.equal(on('result')[0].result, 'Noted: use Pest');
  assert.equal(on('raw').length, 0);
});

test('the mode changes on the process that runs, and the next turn does not start another for it', async (t) => {
  const { session, turn, on, spawned, result } = await open(t);
  assert.equal((await session.setMode('acceptEdits')).applied, false);
  session.sendTurn(turn('ciao'));
  await result();
  assert.equal((await session.setMode('acceptEdits')).applied, true);
  await waitFor(() => on('mode').length > 0);
  assert.equal(on('mode')[0].permission_mode, 'acceptEdits');
  session.sendTurn(turn('ancora', { permission_mode: 'acceptEdits' }));
  await result(2);
  assert.equal(spawned.length, 1);
  // a mode the CLI wants from its start waits for the next turn
  assert.equal((await session.setMode('bypassPermissions')).applied, false);
  await assert.rejects(session.setMode('yolo'), /unknown permission_mode/);
});

test('a plan approved goes on in the mode chosen, with the rules plan mode was started without', async (t) => {
  const { session, turn, on, spawned, result } = await open(t);
  session.sendTurn(turn('plan', { permission_mode: 'plan', allowed_tools: ['Bash(npm run build:*)'] }));
  await waitFor(() => on('permission_request').length > 0);
  assert.equal(on('permission_request')[0].tool_name, 'ExitPlanMode');
  session.answerPermission('req_plan', 'allow', null, null, null, 'acceptEdits');
  await result();
  assert.equal(on('text').at(-1).text, 'Approved: acceptEdits [Bash]');
  session.sendTurn(turn('avanti', { permission_mode: 'acceptEdits', allowed_tools: ['Bash(npm run build:*)'] }));
  await result(2);
  assert.equal(spawned.length, 1);
});

test('an edit streams its file, brings its diff, and the result says how full the context is', async (t) => {
  const { session, turn, on, result } = await open(t);
  session.sendTurn(turn('edit'));
  await result();
  assert.ok(on('tool_input').at(-1).subject.endsWith('a.txt'));
  assert.equal(on('thinking_delta').map((event) => event.text).join(''), 'Let me see.');
  assert.deepEqual(on('tool_result')[0].lines, { added: 2, removed: 1 });
  assert.equal(on('result')[0].context_tokens, 100 + 5000 + 20 + 1 + 40);
  assert.equal(on('result')[0].context_window, 200000);
  session.sendTurn(turn('/compact'));
  await result(2);
  assert.equal(on('compact')[0].post_tokens, 2887);
  assert.equal(on('result')[1].context_tokens, 2887);
  assert.equal(on('notice').length, 0);
});

test('what fills the context is asked of the CLI that runs', async (t) => {
  const { session, turn, result } = await open(t);
  await assert.rejects(session.context(), /is not running/);
  session.sendTurn(turn('ciao'));
  await result();
  const context = await session.context();
  assert.deepEqual([context.total, context.max, context.categories.length], [15500, 200000, 3]);
  assert.deepEqual(context.memory, [{ path: 'CLAUDE.md', tokens: 300 }]);
});

test('files go back to a message: first which ones, then for real, on a process started for it', async (t) => {
  const { session, turn, on, result } = await open(t);
  const uuid = randomUUID().replace(/^./, 'a');
  const { text, ...settings } = turn('');
  const look = await session.rewind({ turn: settings, message_uuid: uuid, dry_run: true });
  assert.deepEqual(look, { files: ['app/User.php', '/elsewhere/notes.md'], insertions: 3, deletions: 1, done: false });
  assert.equal((await session.rewind({ turn: settings, message_uuid: uuid })).done, true);
  await assert.rejects(session.rewind({ turn: settings, message_uuid: `0000${uuid.slice(4)}` }), /No file checkpoint/);
  await assert.rejects(session.rewind({ turn: settings, message_uuid: 'x' }), /message_uuid/);
  session.sendTurn(turn('slow'));
  await waitFor(() => on('text_delta').length > 0);
  await assert.rejects(session.rewind({ turn: settings, message_uuid: uuid }), /stop it first/);
  assert.equal(claudeEnv({}, undefined).CLAUDE_CODE_ENABLE_SDK_FILE_CHECKPOINTING, '1');
  session.interrupt();
  await result();
});

test('one subagent is stopped and the rest goes on; a process that ends says its subagents did', async (t) => {
  const { session, turn, on, result } = await open(t);
  session.sendTurn(turn('long task'));
  await result();
  await waitFor(() => on('task').some((event) => event.phase === 'progress'));
  assert.equal(session.snapshot().background, 1);
  await session.stopTask('task_long');
  await waitFor(() => on('task').some((event) => event.phase === 'finished' && event.status === 'stopped'));
  assert.equal(session.snapshot().background, 0);
  await assert.rejects(session.stopTask('task_long'), /not running/);

  session.sendTurn(turn('long task'));
  await result(2);
  // nothing of the turn runs, only the subagent: it stops, and no result is announced
  assert.equal(session.interrupt().interrupted, false);
  await waitFor(() => on('task').filter((event) => event.phase === 'finished').length === 2);
  assert.equal(session.snapshot().alive, true);
  session.sendTurn(turn('long task'));
  await result(3);
  await session.close();
  assert.equal(on('task').filter((event) => event.phase === 'finished' && event.status === 'stopped').length, 3);
});

test('pictures go in the message, every file is named, and the agent may read their folder', async (t) => {
  const key = `att-${randomUUID()}`;
  const { session, turn, on, spawned, result } = await open(t, { key });
  const dir = attachmentsDir(testHome, key);
  const shot = await saveAttachment(dir, 'home.png', Readable.from([Buffer.from('fake png')]), { maxBytes: 1000 });
  session.sendTurn(turn('picture', { attachments: [shot.name] }));
  await result();
  assert.equal(on('text')[0].text, 'Seen: image/png 12, text');
  assert.ok(on('text')[1].text.includes(shot.path));
  assert.equal(spawned[0][spawned[0].indexOf('--add-dir') + 1], dir);
  assert.throws(() => session.sendTurn(turn('', { attachments: [] })), /text is required/);
});

test('the API overloaded is said while the CLI tries again', async (t) => {
  const { session, turn, on, result } = await open(t);
  session.sendTurn(turn('retry'));
  await result();
  const retry = on('status').find((event) => event.status === 'api_retry');
  assert.deepEqual([retry.attempt, retry.error_status], [1, 529]);
});
