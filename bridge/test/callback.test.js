import test from 'node:test';
import assert from 'node:assert/strict';
import { CallbackPoster } from '../src/callback.js';
import { startCollector } from './helpers.js';

test('deltas are coalesced and an urgent event flushes at once, in order', async () => {
  const studio = await startCollector();
  const poster = new CallbackPoster({ url: studio.url, token: 'cb-token', conversation: 7, flushInterval: 50 });

  poster.push([{ type: 'text_delta', text: 'Ho ', index: 0 }]);
  poster.push([{ type: 'text_delta', text: 'letto', index: 0 }]);
  poster.push([{ type: 'text', text: 'Ho letto' }]);
  await poster.drain();

  assert.equal(studio.posts.length, 1);
  assert.equal(studio.posts[0].headers.authorization, 'Bearer cb-token');
  assert.equal(studio.posts[0].body.conversation, '7');
  assert.deepEqual(studio.posts[0].body.events, [
    { type: 'text_delta', text: 'Ho letto', index: 0, seq: 1 },
    { type: 'text', text: 'Ho letto', seq: 2 },
  ]);
  assert.match(studio.posts[0].body.stream, /^[0-9a-f-]{36}$/);

  await studio.close();
});

test('a quiet delta goes out when the timer fires', async () => {
  const studio = await startCollector();
  const poster = new CallbackPoster({ url: studio.url, token: 't', conversation: 1, flushInterval: 10 });
  poster.push([{ type: 'text_delta', text: 'a', index: 0 }]);
  await new Promise((r) => setTimeout(r, 40));
  await poster.drain();
  assert.equal(studio.events().length, 1);
  await studio.close();
});

test('a Studio that restarts loses nothing: the batch is sent again, in order, without what only painted the screen', async () => {
  const studio = await startCollector({ refuse: (n) => (n <= 3 ? 503 : null) });
  const poster = new CallbackPoster({ url: studio.url, token: 't', conversation: 1, flushInterval: 5, retryDelay: 5 });
  poster.push([{ type: 'text_delta', text: 'typed', index: 0 }, { type: 'text', text: 'first' }]);
  await new Promise((r) => setTimeout(r, 30));
  poster.push([{ type: 'text_delta', text: 'typed meanwhile', index: 0 }]);
  poster.push([{ type: 'result', result: 'second' }]);
  await poster.drain();

  assert.deepEqual(studio.events().map((event) => event.text ?? event.result), ['first', 'second']);
  const seqs = studio.events().map((event) => event.seq);
  assert.deepEqual(seqs, [...seqs].sort((a, b) => a - b));
  assert.equal(new Set(studio.posts.map((post) => post.body.stream)).size, 1);
  await studio.close();
});

test('what Studio refuses for good is not asked for ever, and what follows still goes', async () => {
  const said = [];
  const studio = await startCollector({ refuse: (n) => (n <= 3 ? 404 : null) });
  const poster = new CallbackPoster({ url: studio.url, token: 't', conversation: 1, retryDelay: 1, log: (message) => said.push(message) });
  poster.push([{ type: 'text', text: 'refused' }]);
  await poster.drain();
  poster.push([{ type: 'text', text: 'taken' }]);
  await poster.drain();
  assert.deepEqual(studio.events().map((event) => event.text), ['taken']);
  assert.match(said.join('\n'), /failed after 3 attempts: Studio answered 404/);
  await studio.close();
});

test('the newest look at a call being written replaces the one still waiting; a subagent\'s start and end do not', async () => {
  const studio = await startCollector();
  const poster = new CallbackPoster({ url: studio.url, token: 't', conversation: 1, flushInterval: 15 });
  poster.push([{ type: 'tool_input', id: 'a', lines: 1 }]);
  poster.push([{ type: 'tool_input', id: 'a', lines: 9 }]);
  poster.push([{ type: 'task', phase: 'progress', task_id: 't1', last_tool: 'Read' }]);
  poster.push([{ type: 'task', phase: 'progress', task_id: 't1', last_tool: 'Bash' }]);
  await new Promise((r) => setTimeout(r, 40));
  poster.push([{ type: 'task', phase: 'finished', task_id: 't1' }]);
  await poster.drain();
  assert.deepEqual(studio.events().map(({ seq, ...event }) => event), [
    { type: 'tool_input', id: 'a', lines: 9 },
    { type: 'task', phase: 'progress', task_id: 't1', last_tool: 'Bash' },
    { type: 'task', phase: 'finished', task_id: 't1' },
  ]);
  await studio.close();
});

test('closing does not wait for a Studio that is gone', async () => {
  const poster = new CallbackPoster({ url: 'http://127.0.0.1:1/', token: 't', conversation: 1, retryDelay: 5 });
  poster.push([{ type: 'text', text: 'x' }]);
  const started = Date.now();
  await poster.drain({ within: 50 });
  assert.ok(Date.now() - started < 1000);
});
