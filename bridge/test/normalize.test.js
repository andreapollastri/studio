import test from 'node:test';
import assert from 'node:assert/strict';
import { normalize, stripAnsi } from '../src/normalize.js';

test('init carries the session id and the model', () => {
  const [event] = normalize({ type: 'system', subtype: 'init', session_id: 's1', model: 'claude-sonnet-5', cwd: '/w', permissionMode: 'default', tools: ['Bash'] });
  assert.equal(event.type, 'init');
  assert.equal(event.session_id, 's1');
  assert.equal(event.model, 'claude-sonnet-5');
  assert.equal(event.tools, 1);
  assert.equal(event.api_key_source, null);
  assert.equal(normalize({ type: 'system', subtype: 'init', apiKeySource: 'ANTHROPIC_API_KEY' })[0].api_key_source, 'ANTHROPIC_API_KEY');
});

test('a rate limit event keeps what the CLI says about the plan', () => {
  const info = { status: 'allowed_warning', utilization: 0.82, resetsAt: 1792000000 };
  assert.deepEqual(normalize({ type: 'rate_limit_event', rate_limit_info: info }), [{ type: 'status', status: 'rate_limit', info }]);
});

test('text and thinking stream as deltas; a subagent\'s do not, its card shows them whole', () => {
  assert.deepEqual(normalize({ type: 'stream_event', event: { type: 'content_block_delta', index: 1, delta: { type: 'thinking_delta', thinking: 'hm' } } }), [{ type: 'thinking_delta', text: 'hm', index: 1 }]);
  assert.deepEqual(normalize({ type: 'stream_event', parent_tool_use_id: 'toolu_1', event: { type: 'content_block_delta', index: 0, delta: { type: 'text_delta', text: 'x' } } }), []);
  assert.deepEqual(normalize({ type: 'stream_event', event: { type: 'content_block_delta', index: 0, delta: { type: 'text_delta', text: 'Ho ' } } }), [{ type: 'text_delta', text: 'Ho ', index: 0 }]);
  assert.deepEqual(normalize({ type: 'stream_event', event: { type: 'content_block_delta', index: 0, delta: { type: 'input_json_delta', partial_json: '{"a' } } }), []);
  assert.deepEqual(normalize({ type: 'stream_event', event: { type: 'message_stop' } }), []);
});

test('assistant blocks split into text, thinking and tool_use', () => {
  const events = normalize({ type: 'assistant', uuid: 'u', parent_tool_use_id: null, message: { id: 'm', content: [
    { type: 'thinking', thinking: 'hmm', signature: 'x' },
    { type: 'text', text: 'Ciao' },
    { type: 'tool_use', id: 't1', name: 'Bash', input: { command: 'ls' } },
  ] } });
  assert.deepEqual(events.map((e) => e.type), ['thinking', 'text', 'tool_use']);
  assert.equal(events[2].input.command, 'ls');
  assert.equal(events[1].message_id, 'm');
});

test('tool results flatten block arrays into text', () => {
  const [event] = normalize({ type: 'user', message: { role: 'user', content: [{ type: 'tool_result', tool_use_id: 't1', content: [{ type: 'text', text: 'a' }, { type: 'image' }], is_error: true }] } });
  assert.equal(event.type, 'tool_result');
  assert.equal(event.content, 'a\n[image]');
  assert.equal(event.is_error, true);
});

test('a result the CLI started on its own (woken by background tasks) is a result too, marked woken', () => {
  const [event] = normalize({ type: 'result', subtype: 'success', origin: { kind: 'task-notification' }, num_turns: 0 });
  assert.equal(event.type, 'result');
  assert.equal(event.woken, true);
  assert.equal(normalize({ type: 'result', subtype: 'success' })[0].woken, false);
});

test('a real result exposes cost, usage and the context window', () => {
  const [event] = normalize({ type: 'result', subtype: 'success', is_error: false, session_id: 's1', total_cost_usd: 0.5, usage: { input_tokens: 1 }, modelUsage: { 'claude-sonnet-5': { contextWindow: 200000 } }, result: 'ok' });
  assert.equal(event.type, 'result');
  assert.equal(event.context_window, 200000);
  assert.equal(event.total_cost_usd, 0.5);
});

test('hook payloads are dropped and unknown types are kept raw but bounded', () => {
  assert.deepEqual(normalize({ type: 'system', subtype: 'hook_response', output: 'x'.repeat(100000) }), []);
  const [event] = normalize({ type: 'something_new', payload: 'y'.repeat(10000) });
  assert.equal(event.type, 'raw');
  assert.ok(event.payload.length < 5000);
});

test('ansi escapes are stripped from reasons', () => {
  assert.equal(stripAnsi('Build the \u001b[1massets\u001b[0m'), 'Build the assets');
});

test('what Claude Code refused on its own reaches Studio: as it happens, and listed with the result', () => {
  assert.deepEqual(normalize({ type: 'system', subtype: 'permission_denied', tool_name: 'AskUserQuestion', tool_use_id: 'toolu_q', reason: 'no host' }), [
    { type: 'permission_denied', tool_name: 'AskUserQuestion', tool_use_id: 'toolu_q', reason: 'no host' },
  ]);
  const [result] = normalize({ type: 'result', subtype: 'success', result: 'ok', permission_denials: [{ tool_name: 'Bash', tool_use_id: 'toolu_b', tool_input: { command: 'rm -rf /' } }, { nope: 1 }] });
  assert.deepEqual(result.permission_denials, [{ tool_name: 'Bash', tool_use_id: 'toolu_b' }]);
  assert.deepEqual(normalize({ type: 'result', subtype: 'success', result: 'ok' })[0].permission_denials, []);
});

test('init says which MCP servers connected and which commands the session takes, less the terminal\'s own', () => {
  const [event] = normalize({ type: 'system', subtype: 'init', mcp_servers: [{ name: 'linear', status: 'connected' }, { name: 'db', status: 'failed' }, { nope: 1 }], slash_commands: ['compact', '__internal', 'color'], terminal_slash_commands: ['color'] });
  assert.deepEqual(event.mcp_servers, [{ name: 'linear', status: 'connected' }, { name: 'db', status: 'failed' }]);
  assert.deepEqual(event.commands, ['compact']);
});

test('an edit\'s result carries its diff with the real line numbers, cut where it is long', () => {
  const edit = (lines) => normalize({ type: 'user', message: { content: [{ type: 'tool_result', tool_use_id: 't', content: 'ok' }] }, tool_use_result: { structuredPatch: [{ oldStart: 10, newStart: 12, lines }] } })[0];
  const small = edit([' a', '-b', '+c', '+d']);
  assert.deepEqual(small.patch, [{ old: 10, new: 12, lines: [' a', '-b', '+c', '+d'] }]);
  assert.deepEqual(small.lines, { added: 2, removed: 1 });
  assert.equal(small.patch_cut, undefined);
  const long = edit(Array.from({ length: 900 }, () => '+x'));
  assert.equal(long.patch[0].lines.length, 400);
  assert.equal(long.lines.added, 900);
  assert.equal(long.patch_cut, true);
  assert.equal(normalize({ type: 'user', message: { content: [{ type: 'tool_result', tool_use_id: 't', content: 'ok' }] }, tool_use_result: { type: 'create', structuredPatch: [] } })[0].created, true);
});

test('compaction, a retry of the API, a mode the agent changed and a tool at work each say what they are', () => {
  const system = (line) => normalize({ type: 'system', ...line });
  assert.deepEqual(system({ subtype: 'compact_boundary', compact_metadata: { trigger: 'auto', pre_tokens: 9, post_tokens: 2 } }), [{ type: 'compact', trigger: 'auto', pre_tokens: 9, post_tokens: 2 }]);
  assert.equal(system({ subtype: 'api_retry', attempt: 2, max_retries: 10, retry_delay_ms: 1000, error_status: 529, error: 'overloaded' })[0].status, 'api_retry');
  assert.deepEqual(system({ subtype: 'status', status: null, permissionMode: 'plan' }), [{ type: 'mode', permission_mode: 'plan' }]);
  assert.deepEqual(system({ subtype: 'status', status: 'compacting' }), [{ type: 'status', status: 'compacting' }]);
  assert.deepEqual(normalize({ type: 'tool_progress', tool_use_id: 't', tool_name: 'Bash', elapsed_time_seconds: 31.4 }), [{ type: 'status', status: 'tool_progress', tool_use_id: 't', tool_name: 'Bash', elapsed_s: 31 }]);
  assert.deepEqual(normalize({ type: 'command_lifecycle', state: 'queued' }), []);
  assert.deepEqual(system({ subtype: 'background_tasks_changed', tasks: [] }), []);
});

test('what the CLI prints for the person is a notice; "Compacted" is said once', () => {
  const ran = (command, content) => normalize({ type: 'user', isReplay: true, local_command_run: { command, args: '' }, message: { role: 'user', content } });
  assert.deepEqual(ran('model', '<local-command-stdout>Set model to sonnet</local-command-stdout>'), [{ type: 'notice', level: 'info', message: 'Set model to sonnet' }]);
  assert.deepEqual(ran('compact', '<local-command-stdout>Compacted </local-command-stdout>'), []);
  assert.deepEqual(normalize({ type: 'system', subtype: 'informational', level: 'warning', content: 'Careful' }), [{ type: 'notice', level: 'warning', message: 'Careful' }]);
  assert.deepEqual(normalize({ type: 'system', subtype: 'informational', level: 'info', content: 'Quiet' }), []);
});

test('a subagent in the background: how far it is, and its whole report when it ends', () => {
  const [progress] = normalize({ type: 'system', subtype: 'task_progress', task_id: 'a', tool_use_id: 't', last_tool_name: 'Grep', usage: { total_tokens: 10, tool_uses: 1, duration_ms: 5 } });
  assert.deepEqual([progress.phase, progress.status, progress.last_tool, progress.usage], ['progress', 'running', 'Grep', { tokens: 10, tools: 1, duration_ms: 5 }]);
  const [finished] = normalize({ type: 'system', subtype: 'task_notification', task_id: 'a', status: 'completed', summary: 'r'.repeat(5000), summary_is_report: true });
  assert.equal(finished.report, true);
  assert.equal(finished.summary.length, 5000);
});
