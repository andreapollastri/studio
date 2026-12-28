#!/usr/bin/env node
/**
 * A stand-in for the `claude` CLI that speaks the stream-json protocol the
 * bridge drives: init, deltas, assistant blocks, a permission question held
 * open on stdin, tool results, a result line. Deterministic and fast.
 *
 * Prompts it understands: anything (plain answer), "tool …" (asks to run a
 * tool first), "ask …" (asks the person questions with AskUserQuestion),
 * "exit …" (ends the process after the result), "crash [stderr]" (dies without
 * a result, saying what follows on stderr), "screenshot …" (a subagent opens
 * the preview with the browser and takes a screenshot), "slow" (works until it is
 * interrupted, or told something with priority "next"), "plan" (asks to have a plan
 * approved), "edit" (writes an edit piece by piece, with its diff), "compact",
 * "retry" (the API overloaded once).
 *
 * Interrupts, modes, the context, checkpoints and tasks are answered as Claude Code
 * 2.1 does. FAKE_DEAF=1 leaves control requests without an answer.
 *
 * With FAKE_CLAUDE_ARGS_DIR set, it writes its arguments and directory there.
 */
import { createInterface } from 'node:readline';
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';

const args = process.argv.slice(2);
const flag = (name) => {
  const i = args.indexOf(name);
  return i === -1 ? null : args[i + 1];
};
const permissionMode = flag('--permission-mode') || 'default';
const model = flag('--model') || 'claude-sonnet-5';
const sessionId = flag('--resume') || `sess-${Math.random().toString(36).slice(2, 10)}`;
const hasStdioPermissions = args.includes('--permission-prompt-tool');

if (process.env.FAKE_CLAUDE_ARGS_DIR) {
  writeFileSync(join(process.env.FAKE_CLAUDE_ARGS_DIR, `args-${process.pid}.json`), JSON.stringify({ args, cwd: process.cwd() }));
}

const out = (object) => process.stdout.write(JSON.stringify(object) + '\n');
let uuid = 0;
const next = () => `u${++uuid}`;

out({ type: 'system', subtype: 'init', session_id: sessionId, cwd: process.cwd(), model, permissionMode, tools: ['Bash', 'Read', 'Edit'], uuid: next() });

let pending = null;
let working = null; // the timer of a turn that goes on until it is interrupted
let mode = permissionMode;
const tasks = new Map();

const rl = createInterface({ input: process.stdin });
rl.on('line', (line) => {
  let message;
  try {
    message = JSON.parse(line);
  } catch {
    return;
  }

  if (message.type === 'control_request' && message.request?.subtype !== 'get_usage') {
    if (process.env.FAKE_DEAF === '1') return;
    const request = message.request ?? {};
    const answer = (response) => out({ type: 'control_response', response: { subtype: 'success', request_id: message.request_id, response } });
    const refuse = (error) => out({ type: 'control_response', response: { subtype: 'error', request_id: message.request_id, error } });

    if (request.subtype === 'interrupt') {
      for (const [id, task] of tasks) {
        clearTimeout(task.timer);
        tasks.delete(id);
        out({ type: 'system', subtype: 'task_notification', session_id: sessionId, task_id: id, tool_use_id: task.toolUseId, status: 'stopped', summary: 'stopped', uuid: next() });
      }
      if (pending) out({ type: 'control_cancel_request', request_id: pending.requestId });
      answer({ still_queued: [] });
      if (pending || working) {
        if (working) {
          clearInterval(working);
          out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: null, aborted: true, message: { id: 'msg_slow', role: 'assistant', model, content: [{ type: 'text', text: 'Written so far' }] } });
        }
        pending = null;
        working = null;
        out({ type: 'user', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { role: 'user', content: [{ type: 'text', text: '[Request interrupted by user]' }] } });
        out({ type: 'result', subtype: 'error_during_execution', is_error: true, terminal_reason: 'aborted_streaming', duration_ms: 5, num_turns: 1, session_id: sessionId, errors: ['aborted'], uuid: next() });
      }
      return;
    }
    if (request.subtype === 'set_permission_mode') {
      if (request.mode === 'bypassPermissions') return refuse('the session was not launched with --dangerously-skip-permissions');
      mode = request.mode;
      answer({ mode });
      out({ type: 'system', subtype: 'status', status: null, permissionMode: mode, session_id: sessionId, uuid: next() });
      return;
    }
    if (request.subtype === 'get_context_usage') {
      return answer({ model, totalTokens: 15500, maxTokens: 200000, categories: [{ id: 'system_prompt', name: 'System prompt', tokens: 2500, kind: 'used' }, { id: 'messages', name: 'Messages', tokens: 13000, kind: 'used' }, { id: 'free_space', name: 'Free space', tokens: 184500, kind: 'free' }], memoryFiles: [{ path: 'CLAUDE.md', type: 'Project', tokens: 300 }] });
    }
    if (request.subtype === 'rewind_files') {
      if (request.user_message_id.startsWith('0000')) return answer({ canRewind: false, error: 'No file checkpoint found for this message.' });
      return answer(request.dry_run ? { canRewind: true, filesChanged: [join(process.cwd(), 'app/User.php'), '/elsewhere/notes.md'], insertions: 3, deletions: 1 } : { canRewind: true, skippedLinks: 0 });
    }
    if (request.subtype === 'stop_task') {
      const task = tasks.get(request.task_id);
      if (!task) return refuse('no such task');
      clearTimeout(task.timer);
      tasks.delete(request.task_id);
      answer({});
      out({ type: 'system', subtype: 'task_notification', session_id: sessionId, task_id: request.task_id, tool_use_id: task.toolUseId, status: 'stopped', summary: 'stopped', uuid: next() });
      return;
    }
    return refuse(`Unsupported control request subtype: ${request.subtype}`);
  }

  // what /usage shows: plan windows on a subscription, nothing on an API key
  if (message.type === 'control_request' && message.request?.subtype === 'get_usage') {
    const plan = !process.env.ANTHROPIC_API_KEY;
    out({ type: 'control_response', response: { subtype: 'success', request_id: message.request_id, response: {
      subscription_type: plan ? 'max' : null,
      rate_limits_available: plan,
      rate_limits: plan ? { five_hour: { utilization: 23, resets_at: '2026-10-13T16:00:00Z' }, seven_day: { utilization: 41.5, resets_at: '2026-10-17T09:00:00Z' } } : null,
    } } });
    return;
  }

  if (message.type === 'control_response' && message.response?.request_id === 'req_unknown') {
    // the bridge answered a request it does not handle: the turn goes on with what it said
    const said = `${message.response.subtype}: ${message.response.error ?? ''}`;
    out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { id: 'msg_unknown', role: 'assistant', model, content: [{ type: 'text', text: said }] } });
    out({ type: 'result', subtype: 'success', is_error: false, duration_ms: 1, num_turns: 1, session_id: sessionId, result: said, uuid: next() });
    return;
  }

  if (message.type === 'control_response') {
    const response = message.response ?? {};
    if (pending && response.request_id === pending.requestId) {
      const behavior = response.response?.behavior;
      const finish = pending.finish;
      pending = null;
      finish(behavior === 'allow', response.response ?? {});
    }
    return;
  }

  if (message.type !== 'user') return;
  const blocks = message.message?.content ?? [];
  const text = blocks.find((block) => block.type === 'text')?.text ?? '';
  if (message.uuid) out({ type: 'command_lifecycle', command_uuid: message.uuid, state: 'queued', session_id: sessionId, uuid: next() });

  if (text === 'unknown request') {
    out({ type: 'control_request', request_id: 'req_unknown', request: { subtype: 'elicitation', message: 'Pick one' } });
    return;
  }

  if (text.startsWith('crash')) {
    const said = text.slice('crash'.length).trim();
    if (!said) process.exit(1);
    process.stderr.write(said + '\n', () => process.exit(1));
    return;
  }

  const say = (sentence, id) => {
    const words = sentence.split(' ');
    for (let i = 0; i < words.length; i++) {
      out({ type: 'stream_event', session_id: sessionId, uuid: next(), event: { type: 'content_block_delta', index: 0, delta: { type: 'text_delta', text: words[i] + (i < words.length - 1 ? ' ' : '') } } });
    }
    out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { id, role: 'assistant', model, content: [{ type: 'text', text: sentence }] } });
  };

  const result = (text) => {
    out({
      type: 'result', subtype: 'success', is_error: false, duration_ms: 42, duration_api_ms: 40, num_turns: 1,
      stop_reason: 'end_turn', session_id: sessionId, total_cost_usd: 0.01, result: text,
      usage: { input_tokens: 10, output_tokens: 20 }, modelUsage: { [model]: { contextWindow: 200000, costUSD: 0.01 } }, uuid: next(),
    });
    if (text.startsWith('exit') || process.env.FAKE_EXIT_AFTER_RESULT === '1') process.exit(0);
  };

  // told something while it works: it takes it in and ends the turn
  if (message.priority === 'next' && working) {
    clearInterval(working);
    working = null;
    say(`Noted: ${text}`, 'msg_steered');
    result(`Noted: ${text}`);
    return;
  }

  if (text === 'slow') {
    working = setInterval(() => out({ type: 'stream_event', session_id: sessionId, uuid: next(), event: { type: 'content_block_delta', index: 0, delta: { type: 'text_delta', text: 'word ' } } }), 20);
    return;
  }

  if (text.startsWith('picture')) {
    say(`Seen: ${blocks.map((block) => (block.type === 'image' ? `${block.source.media_type} ${block.source.data.length}` : 'text')).join(', ')}`, 'msg_picture');
    say(text, 'msg_text');
    result('Seen.');
    return;
  }

  if (text === 'plan') {
    out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { id: 'msg_plan', role: 'assistant', model, content: [{ type: 'tool_use', id: 'toolu_plan', name: 'ExitPlanMode', input: { plan: '# Plan\n\n1. Do it' } }] } });
    pending = { requestId: 'req_plan', finish: (allowed, response) => {
      const updates = response.updatedPermissions ?? [];
      const set = updates.find((update) => update.type === 'setMode');
      if (set) out({ type: 'system', subtype: 'status', status: null, permissionMode: set.mode, session_id: sessionId, uuid: next() });
      const rules = updates.filter((update) => update.type === 'addRules').flatMap((update) => update.rules.map((rule) => rule.toolName));
      say(allowed ? `Approved: ${set?.mode ?? 'as before'} [${rules.join(',')}]` : `Not yet: ${response.message}`, 'msg_planned');
      result('planned');
    } };
    out({ type: 'control_request', request_id: 'req_plan', request: { subtype: 'can_use_tool', tool_name: 'ExitPlanMode', input: { plan: '# Plan\n\n1. Do it' }, tool_use_id: 'toolu_plan' } });
    return;
  }

  if (text === 'edit') {
    const input = { file_path: join(process.cwd(), 'a.txt'), old_string: 'two', new_string: 'TWO\nand more' };
    const json = JSON.stringify(input);
    out({ type: 'stream_event', session_id: sessionId, uuid: next(), event: { type: 'content_block_delta', index: 0, delta: { type: 'thinking_delta', thinking: 'Let me ' } } });
    out({ type: 'stream_event', session_id: sessionId, uuid: next(), event: { type: 'content_block_delta', index: 0, delta: { type: 'thinking_delta', thinking: 'see.' } } });
    out({ type: 'stream_event', session_id: sessionId, uuid: next(), event: { type: 'content_block_start', index: 1, content_block: { type: 'tool_use', id: 'toolu_edit', name: 'Edit', input: {} } } });
    for (let i = 0; i < json.length; i += 25) out({ type: 'stream_event', session_id: sessionId, uuid: next(), event: { type: 'content_block_delta', index: 1, delta: { type: 'input_json_delta', partial_json: json.slice(i, i + 25) } } });
    out({ type: 'stream_event', session_id: sessionId, uuid: next(), event: { type: 'content_block_stop', index: 1 } });
    out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { id: 'msg_edit', role: 'assistant', model, usage: { input_tokens: 100, cache_read_input_tokens: 5000, cache_creation_input_tokens: 20, output_tokens: 1 }, content: [{ type: 'tool_use', id: 'toolu_edit', name: 'Edit', input }] } });
    out({ type: 'stream_event', session_id: sessionId, uuid: next(), event: { type: 'message_delta', usage: { output_tokens: 41 } } });
    out({ type: 'user', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { role: 'user', content: [{ type: 'tool_result', tool_use_id: 'toolu_edit', content: 'The file has been updated.' }] }, tool_use_result: { filePath: input.file_path, originalFile: 'one\ntwo\nthree\n', structuredPatch: [{ oldStart: 1, oldLines: 3, newStart: 1, newLines: 4, lines: [' one', '-two', '+TWO', '+and more', ' three'] }] } });
    result('Edited.');
    return;
  }

  if (text === '/compact') {
    out({ type: 'system', subtype: 'status', status: 'compacting', session_id: sessionId, uuid: next() });
    out({ type: 'system', subtype: 'status', status: null, compact_result: 'success', session_id: sessionId, uuid: next() });
    out({ type: 'system', subtype: 'compact_boundary', compact_metadata: { trigger: 'manual', pre_tokens: 6742, post_tokens: 2887 }, session_id: sessionId, uuid: next() });
    out({ type: 'user', message: { role: 'user', content: '<local-command-stdout>Compacted </local-command-stdout>' }, parent_tool_use_id: null, isReplay: true, local_command_run: { command: 'compact', args: '' }, session_id: sessionId, uuid: next() });
    result('');
    return;
  }

  if (text === 'retry') {
    out({ type: 'system', subtype: 'api_retry', attempt: 1, max_retries: 10, retry_delay_ms: 550, error_status: 529, error: 'overloaded', session_id: sessionId, uuid: next() });
    say('Finally.', 'msg_retry');
    result('Finally.');
    return;
  }

  // a subagent in the background that nobody waits for
  if (text === 'long task') {
    const timer = setTimeout(() => {}, 60_000);
    tasks.set('task_long', { timer, toolUseId: 'toolu_long' });
    out({ type: 'system', subtype: 'task_started', session_id: sessionId, task_id: 'task_long', tool_use_id: 'toolu_long', description: 'Look around', is_backgrounded: true, task_type: 'local_agent', uuid: next() });
    out({ type: 'system', subtype: 'task_progress', session_id: sessionId, task_id: 'task_long', tool_use_id: 'toolu_long', description: 'Reading', last_tool_name: 'Read', usage: { total_tokens: 1200, tool_uses: 2, duration_ms: 90 }, uuid: next() });
    result('started');
    return;
  }

  // woken by a background task, Claude asks the person before going on (as an inception does)
  if (text === 'background ask') {
    out({ type: 'system', subtype: 'task_started', session_id: sessionId, task_id: 'task_ask', tool_use_id: 'toolu_bg', description: 'Inventory', task_type: 'local_agent', uuid: next() });
    out({ type: 'result', subtype: 'success', is_error: false, duration_ms: 1, num_turns: 1, session_id: sessionId, result: 'started', uuid: next() });
    setTimeout(() => {
      out({ type: 'system', subtype: 'task_notification', session_id: sessionId, task_id: 'task_ask', tool_use_id: 'toolu_bg', status: 'completed', summary: 'done', uuid: next() });
      pending = {
        requestId: 'req_woken',
        finish: (allowed) => {
          say(allowed ? 'Greenfield, allora.' : 'Va bene.', 'msg_after');
          out({ type: 'result', subtype: 'success', is_error: false, duration_ms: 1, num_turns: 1, session_id: sessionId, result: 'answered', origin: { kind: 'task-notification' }, uuid: next() });
        },
      };
      out({ type: 'control_request', request_id: 'req_woken', request: { subtype: 'can_use_tool', tool_name: 'Bash', input: { command: 'php artisan larapilot:prd-write' }, tool_use_id: 'toolu_w' } });
    }, 200);
    return;
  }

  // a subagent left running in the background: the turn ends, the task finishes later and wakes the session
  if (text === 'background') {
    out({ type: 'system', subtype: 'task_started', session_id: sessionId, task_id: 'task_bg', tool_use_id: 'toolu_bg', description: 'Inventory of the legacy', task_type: 'local_agent', uuid: next() });
    out({ type: 'result', subtype: 'success', is_error: false, duration_ms: 1, num_turns: 1, session_id: sessionId, result: 'started', uuid: next() });
    setTimeout(() => {
      out({ type: 'system', subtype: 'task_notification', session_id: sessionId, task_id: 'task_bg', tool_use_id: 'toolu_bg', status: 'completed', summary: 'Inventory done', uuid: next() });
      say('Riprendo dal punto in cui ero.', 'msg_woken');
      out({ type: 'result', subtype: 'success', is_error: false, duration_ms: 1, num_turns: 1, session_id: sessionId, result: 'woken', origin: { kind: 'task-notification' }, uuid: next() });
    }, Number(process.env.FAKE_BACKGROUND_MS || 600));
    return;
  }


  if (text.startsWith('ask')) {
    // AskUserQuestion goes through can_use_tool like any tool; the answers come back in updatedInput.
    const questions = [{ question: 'How deep should Larapilot work?', header: 'Effort', multiSelect: false, options: [{ label: 'STANDARD', description: 'normal depth' }, { label: 'MAX', description: 'deep on every flow' }] }];
    out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { id: 'msg_ask', role: 'assistant', model, content: [{ type: 'tool_use', id: 'toolu_q', name: 'AskUserQuestion', input: { questions } }] } });

    const finish = (allowed, response) => {
      const answers = Object.entries(response.updatedInput?.answers ?? {}).map(([q, a]) => `"${q}"="${a}"`).join(', ');
      const content = !allowed ? (response.message ?? 'denied') : (answers ? `User has answered your questions: ${answers}.` : 'The user did not answer the questions.');
      out({ type: 'user', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { role: 'user', content: [{ type: 'tool_result', tool_use_id: 'toolu_q', content, is_error: !allowed }] } });
      result(content);
    };

    pending = { requestId: 'req_q', finish };
    out({ type: 'control_request', request_id: 'req_q', request: { subtype: 'can_use_tool', tool_name: 'AskUserQuestion', input: { questions }, tool_use_id: 'toolu_q' } });
    return;
  }

  if (text.startsWith('screenshot')) {
    // a 1×1 PNG, as the browser's screenshot tool answers it
    const png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    out({ type: 'system', subtype: 'task_started', session_id: sessionId, task_id: 'task_1', tool_use_id: 'toolu_agent', description: 'Check the home page', task_type: 'local_agent', uuid: next() });
    out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { id: 'msg_agent', role: 'assistant', model, content: [{ type: 'tool_use', id: 'toolu_agent', name: 'Task', input: { description: 'Check the home page', subagent_type: 'browser-qa', prompt: 'Open / and take a screenshot' } }] } });
    out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: 'toolu_agent', message: { id: 'msg_sub', role: 'assistant', model, content: [{ type: 'tool_use', id: 'toolu_shot', name: 'mcp__browser__browser_take_screenshot', input: {} }] } });
    out({ type: 'user', session_id: sessionId, uuid: next(), parent_tool_use_id: 'toolu_agent', message: { role: 'user', content: [{ type: 'tool_result', tool_use_id: 'toolu_shot', content: [{ type: 'text', text: 'Took the screenshot of the viewport' }, { type: 'image', source: { type: 'base64', media_type: 'image/png', data: png } }] }] } });
    out({ type: 'user', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { role: 'user', content: [{ type: 'tool_result', tool_use_id: 'toolu_agent', content: [{ type: 'text', text: 'The home page renders, no console errors.' }] }] } });
    out({ type: 'system', subtype: 'task_notification', session_id: sessionId, task_id: 'task_1', tool_use_id: 'toolu_agent', status: 'completed', summary: 'Home page checked', uuid: next() });
    say('La home funziona.', 'msg_end');
    result('La home funziona.');
    return;
  }

  if (text.startsWith('tool')) {
    say('Prima lancio la build.', 'msg_tool');
    out({ type: 'assistant', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { id: 'msg_tool', role: 'assistant', model, content: [{ type: 'tool_use', id: 'toolu_1', name: 'Bash', input: { command: 'npm run build' } }] } });

    const finish = (allowed, response = {}) => {
      if (allowed) {
        // rules that came back with the answer ("Always allow") show in the result, for the tests
        const always = (response.updatedPermissions ?? []).flatMap((update) => update.rules.map((rule) => `${update.destination}:${rule.toolName}(${rule.ruleContent})`));
        const content = `built in 1.2s${always.length ? ` · always ${always.join(', ')}` : ''}`;
        out({ type: 'user', session_id: sessionId, uuid: next(), parent_tool_use_id: null, message: { role: 'user', content: [{ type: 'tool_result', tool_use_id: 'toolu_1', content, is_error: false }] } });
        say('Fatto, assets ricompilati.', 'msg_done');
        result('Fatto, assets ricompilati.');
      } else {
        say('Va bene, non lo faccio.', 'msg_denied');
        result('Va bene, non lo faccio.');
      }
    };

    if (hasStdioPermissions && permissionMode !== 'bypassPermissions') {
      pending = { requestId: 'req_1', finish };
      out({ type: 'control_request', request_id: 'req_1', request: { subtype: 'can_use_tool', tool_name: 'Bash', input: { command: 'npm run build' }, tool_use_id: 'toolu_1', description: 'Build the \u001b[1massets\u001b[0m', permission_suggestions: [{ type: 'addRules', rules: [{ toolName: 'Bash', ruleContent: 'npm run build:*' }], behavior: 'allow', destination: 'localSettings' }] } });
    } else {
      finish(true);
    }
    return;
  }

  say(`Ho letto: ${text}`, 'msg_1');
  result(text.startsWith('exit') ? text : `Ho letto: ${text}`);
});
