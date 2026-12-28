import test from 'node:test';
import assert from 'node:assert/strict';
import { LiveTools, partial } from '../src/live.js';

const event = (event, extra = {}) => ({ type: 'stream_event', event, ...extra });

test('a call being written says its file as soon as it is known, and counts the lines', () => {
  const live = new LiveTools();
  const told = [...live.read(event({ type: 'content_block_start', index: 1, content_block: { type: 'tool_use', id: 't', name: 'Write' } }))];
  const json = JSON.stringify({ file_path: 'app/User.php', content: Array.from({ length: 60 }, (_, i) => `line "${i}" è`).join('\n') });
  for (let i = 0; i < json.length; i += 7) told.push(...live.read(event({ type: 'content_block_delta', index: 1, delta: { type: 'input_json_delta', partial_json: json.slice(i, i + 7) } })));

  assert.deepEqual(told[0], { type: 'tool_input', id: 't', name: 'Write', subject: '' });
  assert.equal(told.at(-1).subject, 'app/User.php');
  assert.ok(told.at(-1).lines > 40 && told.at(-1).lines <= 60, String(told.at(-1).lines));
  assert.ok(told.length < json.length / 7, 'not one event per piece');
});

test('a subagent\'s calls and whole blocks are left alone', () => {
  const live = new LiveTools();
  assert.deepEqual(live.read(event({ type: 'content_block_start', index: 0, content_block: { type: 'tool_use', id: 't', name: 'Bash' } }, { parent_tool_use_id: 'x' })), []);
  assert.deepEqual(live.read(event({ type: 'content_block_delta', index: 0, delta: { type: 'input_json_delta', partial_json: '{}' } })), []);
  assert.deepEqual(live.read({ type: 'assistant' }), []);
});

test('a value cut in the middle of an escape is read as far as it goes', () => {
  assert.equal(partial('{"command":"echo \\"hi\\" \\u00', 'command'), 'echo "hi" ');
  assert.equal(partial('{"command":"a\\\\b\\', 'command'), 'a\\b');
  assert.equal(partial('{"comm', 'command'), null);
});
