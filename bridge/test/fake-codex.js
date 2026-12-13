#!/usr/bin/env node
/**
 * A stand-in for `codex`, for the tests of the Codex and local agents. It speaks what the
 * real command line (0.177) was seen to say: `codex exec --json` takes the prompt on stdin
 * (`-`) and prints JSON lines; `exec … resume <id> -` continues a thread; `debug models`
 * prints the catalogue. What a turn does is chosen by a word of the prompt:
 *
 *   tool      runs a command, changes two files, calls an MCP tool that returns a picture
 *   args      answers with the arguments, the environment and the profile it was started with
 *   fail      fails the turn the way a provider error does
 *   lost      exits like a session that cannot be resumed
 *   (else)    says "Codex says: <prompt>"
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

const args = process.argv.slice(2);
const say = (line) => process.stdout.write(JSON.stringify(line) + '\n');

if (args[0] === 'debug' && args[1] === 'models') {
  say({ models: [
    { slug: 'gpt-6.2-sol', display_name: 'GPT-6.2-Sol', description: 'Fast, go-to model for coding and everyday work.', visibility: 'list' },
    { slug: 'gpt-6-luna', display_name: 'GPT-6-Luna', description: 'Fast and affordable model for easier tasks.', visibility: 'list' },
    { slug: 'codex-auto-review', display_name: 'Codex Auto Review', description: 'Internal.', visibility: 'hide' },
  ] });
  process.exit(0);
}

if (args[0] !== 'exec') {
  process.stderr.write(`fake-codex: unexpected arguments ${args.join(' ')}\n`);
  process.exit(2);
}

let prompt = '';
process.stdin.setEncoding('utf8');
process.stdin.on('data', (chunk) => { prompt += chunk; });
process.stdin.on('end', () => {
  const resume = args.indexOf('resume');
  const thread = resume !== -1 ? args[resume + 1] : 'codex-thread-1';
  const whole = prompt.replace(/^<studio_context>[\s\S]*?<\/studio_context>\n\n/, '');
  // the word that picks what the turn does is looked for in the last line: a long prompt (a diff to describe) is just answered
  const asked = whole.trim().split('\n').at(-1);

  if (/\blost\b/.test(asked)) {
    process.stderr.write(`Error: thread/resume: thread/resume failed: no rollout found for thread id ${thread} (code -32600)\n`);
    process.exit(1);
  }

  say({ type: 'thread.started', thread_id: thread });
  say({ type: 'item.completed', item: { id: 'item_0', type: 'error', message: 'Model metadata for `qwen3-coder:30b` not found. Defaulting to fallback metadata; this can degrade performance and cause issues.' } });
  say({ type: 'turn.started' });

  if (/\bfail\b/.test(asked)) {
    say({ type: 'error', message: 'Reconnecting... 1/1 (unexpected status 404 Not Found: model "nope" not found, try pulling it first)' });
    say({ type: 'error', message: 'unexpected status 404 Not Found: model "nope" not found, try pulling it first' });
    say({ type: 'turn.failed', error: { message: 'unexpected status 404 Not Found: model "nope" not found, try pulling it first' } });
    process.exit(1);
  }

  if (/\btool\b/.test(asked)) {
    const cwd = process.cwd();
    say({ type: 'item.completed', item: { id: 'item_1', type: 'reasoning', text: 'The tests come first.' } });
    say({ type: 'item.started', item: { id: 'item_2', type: 'command_execution', command: "/bin/bash -lc 'php artisan test'", aggregated_output: '', exit_code: null, status: 'in_progress' } });
    say({ type: 'item.completed', item: { id: 'item_2', type: 'command_execution', command: "/bin/bash -lc 'php artisan test'", aggregated_output: 'Tests: 3 passed\n', exit_code: 0, status: 'completed' } });
    say({ type: 'item.started', item: { id: 'item_3', type: 'file_change', changes: [{ path: join(cwd, 'app/Models/Post.php'), kind: 'add' }, { path: join(cwd, 'routes/web.php'), kind: 'update' }], status: 'in_progress' } });
    say({ type: 'item.completed', item: { id: 'item_3', type: 'file_change', changes: [{ path: join(cwd, 'app/Models/Post.php'), kind: 'add' }, { path: join(cwd, 'routes/web.php'), kind: 'update' }], status: 'completed' } });
    say({ type: 'item.started', item: { id: 'item_4', type: 'mcp_tool_call', server: 'browser', tool: 'browser_take_screenshot', arguments: { filename: 'home.png' }, result: null, error: null, status: 'in_progress' } });
    say({ type: 'item.completed', item: { id: 'item_4', type: 'mcp_tool_call', server: 'browser', tool: 'browser_take_screenshot', arguments: { filename: 'home.png' }, result: { content: [{ type: 'text', text: 'shot taken' }, { type: 'image', data: 'iVBORw0KGgo=', mimeType: 'image/png' }], structured_content: null }, error: null, status: 'completed' } });
    say({ type: 'item.completed', item: { id: 'item_5', type: 'agent_message', text: 'The model is there and the tests pass.' } });
    say({ type: 'turn.completed', usage: { input_tokens: 2000, cached_input_tokens: 1500, cache_write_input_tokens: 0, output_tokens: 300, reasoning_output_tokens: 0 } });
    process.exit(0);
  }

  let reply = `Codex says: ${whole}`;
  if (/\bargs\b/.test(asked)) {
    const profile = args.includes('--profile') ? args[args.indexOf('--profile') + 1] : null;
    let toml = null;
    try {
      toml = profile ? readFileSync(join(process.env.CODEX_HOME ?? '', `${profile}.config.toml`), 'utf8') : null;
    } catch {
      /* none */
    }
    reply = JSON.stringify({
      args,
      prompt,
      cwd: process.cwd(),
      home: process.env.CODEX_HOME ?? null,
      key: process.env.CODEX_API_KEY ?? null,
      anthropic: process.env.ANTHROPIC_API_KEY ?? null,
      profile: toml,
    });
  }

  say({ type: 'item.completed', item: { id: 'item_1', type: 'agent_message', text: reply } });
  say({ type: 'turn.completed', usage: { input_tokens: 120, cached_input_tokens: 0, cache_write_input_tokens: 0, output_tokens: 30, reasoning_output_tokens: 0 } });
});
