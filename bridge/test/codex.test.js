import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import {
  CodexEvents, codexArgs, codexEnv, codexProfile, codexSandbox, explainCodex, normalizeCodexKey, normalizeInference,
  projectMcpServers, unwrapCommand,
} from '../src/codex.js';
import { listModels, parseCodexModels } from '../src/models.js';
import { expandSkillCommand, listSkills } from '../src/skills.js';
import { suggestCommitMessage } from '../src/commit-message.js';
import { Session, modelState } from '../src/session.js';
import { here, spawnFake, startCollector, testConfig, waitFor } from './helpers.js';
import { execFileSync, spawn as nodeSpawn } from 'node:child_process';

const fakeCodex = join(here, 'fake-codex.js');
const inference = { url: 'http://127.0.0.1:11434', context_window: 65536 };

/** One table of a profile: from its header to the next one. */
const table = (toml, name) => toml.split(/\n(?=\[)/).find((part) => part.startsWith(`[${name}]`)) ?? '';

/** A home and a Laravel-like workspace in a temporary folder, with the project's MCP file and a skill. */
function place() {
  const root = mkdtempSync(join(tmpdir(), 'bridge-codex-'));
  const home = join(root, 'home');
  const workspace = join(root, 'workspace');
  mkdirSync(join(home, '.npm'), { recursive: true });
  mkdirSync(join(workspace, '.larapilot', 'skills', 'larapilot-plan'), { recursive: true });
  writeFileSync(join(workspace, '.larapilot', 'skills', 'larapilot-plan', 'SKILL.md'), '---\nname: larapilot-plan\ndescription: Plans a story\n---\nPlan it.\n');
  mkdirSync(join(workspace, '.claude', 'commands'), { recursive: true });
  writeFileSync(join(workspace, '.claude', 'commands', 'ship.md'), 'Ship $ARGUMENTS.\n');
  writeFileSync(join(workspace, '.mcp.json'), JSON.stringify({ mcpServers: {
    'laravel-boost': { command: 'php', args: ['artisan', 'boost:mcp'] },
    docs: { type: 'http', url: 'https://docs.test/mcp', headers: { Authorization: 'Bearer ${DOCS_TOKEN:-none}' } },
    browser: { command: 'someone-elses-browser' },
    'bad name!': { command: 'nope' },
  } }));

  return { root, home, workspace, cleanup: () => rmSync(root, { recursive: true, force: true }) };
}

test('a mode is a sandbox: plan and ask read, edits work in the workspace, autopilot has none', () => {
  assert.equal(codexSandbox('plan'), 'read-only');
  assert.equal(codexSandbox('default'), 'read-only');
  assert.equal(codexSandbox(undefined), 'read-only');
  assert.equal(codexSandbox('acceptEdits'), 'workspace-write');
  assert.equal(codexSandbox('auto'), 'danger-full-access');
});

test('a turn is codex exec with the prompt on stdin, and resume comes after the options', () => {
  assert.deepEqual(codexArgs({ permissionMode: 'plan' }), ['exec', '--json', '--color', 'never', '--skip-git-repo-check', '--sandbox', 'read-only', '-']);

  const local = codexArgs({ permissionMode: 'acceptEdits', profile: 'studio-7', local: true, model: 'qwen3-coder:30b', effort: 'max', sessionId: 'thread-9' });
  assert.deepEqual(local, [
    'exec', '--json', '--color', 'never', '--skip-git-repo-check', '--sandbox', 'workspace-write',
    '--profile', 'studio-7', '--disable', 'multi_agent', '--disable', 'goals', '--model', 'qwen3-coder:30b',
    '-c', 'model_reasoning_effort="high"', 'resume', 'thread-9', '-',
  ]);

  const cloud = codexArgs({ permissionMode: 'auto', model: 'gpt-6.2-sol', effort: 'xhigh' });
  assert.ok(!cloud.includes('--disable'));
  assert.ok(cloud.includes('model_reasoning_effort="xhigh"'));
  assert.ok(!codexArgs({ permissionMode: 'auto', effort: 'ludicrous' }).includes('-c'));
});

test('the codex environment is one folder of the home, the person\'s own key, and no other vendor\'s', () => {
  const base = { HOME: '/home/ada', PATH: '/bin', ANTHROPIC_API_KEY: 'sk-ant-secret', STUDIO_ANTHROPIC_API_KEY: 'sk-ant-secret', OPENAI_API_KEY: 'sk-left-over', CODEX_HOME: '/elsewhere' };

  const account = codexEnv(base, { codexDir: '.codex-work', apiKey: 'sk-proj-mine' });
  assert.equal(account.CODEX_HOME, '/home/ada/.codex-work');
  assert.equal(account.CODEX_API_KEY, 'sk-proj-mine');
  assert.equal(account.ANTHROPIC_API_KEY, undefined);
  assert.equal(account.STUDIO_ANTHROPIC_API_KEY, undefined);
  assert.equal(account.OPENAI_API_KEY, undefined);

  const subscription = codexEnv(base, { codexDir: null });
  assert.equal(subscription.CODEX_HOME, '/home/ada/.codex');
  assert.equal(subscription.CODEX_API_KEY, undefined);

  // the local agent has a folder of its own and never a key, whatever came with the turn
  const local = codexEnv(base, { codexDir: '.codex-work', apiKey: 'sk-proj-mine', local: true });
  assert.equal(local.CODEX_HOME, '/home/ada/.codex-local');
  assert.equal(local.CODEX_API_KEY, undefined);
  assert.equal(local.STUDIO_INFERENCE_TOKEN, undefined);

  // the token of a model server elsewhere reaches the local agent alone, and one left in the bridge's own environment reaches nobody
  assert.equal(codexEnv(base, { local: true, inferenceToken: 'sk-remote-secret' }).STUDIO_INFERENCE_TOKEN, 'sk-remote-secret');
  assert.equal(codexEnv(base, { codexDir: '.codex-work', inferenceToken: 'sk-remote-secret' }).STUDIO_INFERENCE_TOKEN, undefined);
  assert.equal(codexEnv({ ...base, STUDIO_INFERENCE_TOKEN: 'stale' }, { local: true }).STUDIO_INFERENCE_TOKEN, undefined);

  assert.equal(codexEnv(base, { codexDir: '../.ssh' }).CODEX_HOME, undefined);
});

test('a key and the inference address are checked before they are used', () => {
  assert.equal(normalizeCodexKey('sk-proj-abc'), 'sk-proj-abc');
  assert.equal(normalizeCodexKey(''), null);
  assert.throws(() => normalizeCodexKey('sk-ant-api03-claude'), /invalid api_key/);
  assert.throws(() => normalizeCodexKey('not a key'), /invalid api_key/);

  assert.deepEqual(normalizeInference({ url: 'http://127.0.0.1:11434/', context_window: 32768 }), { url: 'http://127.0.0.1:11434', token: null, contextWindow: 32768 });
  assert.equal(normalizeInference({ url: 'http://10.0.0.5:11434', context_window: 'lots' }).contextWindow, 65536);
  assert.throws(() => normalizeInference(null), /inference is required/);
  assert.throws(() => normalizeInference({ url: 'file:///etc/passwd' }), /http\(s\)/);
  assert.throws(() => normalizeInference({ url: 'http://user:pass@host' }), /http\(s\)/);

  // a model server elsewhere, with the token it asks for
  assert.equal(normalizeInference({ url: 'http://127.0.0.1:11434' }).token, null);
  assert.equal(normalizeInference({ url: 'http://127.0.0.1:11434', token: '' }).token, null);
  assert.deepEqual(normalizeInference({ url: 'https://gpu.agency.test:8443/ollama/', context_window: 65536, token: 'sk-remote_1.2' }),
    { url: 'https://gpu.agency.test:8443/ollama', token: 'sk-remote_1.2', contextWindow: 65536 });
  for (const bad of ['two words', 'line\nbreak', 'x'.repeat(4097), 42, 'caffè']) {
    assert.throws(() => normalizeInference({ url: 'https://gpu.agency.test', token: bad }), /inference\.token/);
  }
});

test('the profile of a local conversation names the server\'s inference and what it really gives the model', () => {
  const { home, workspace, cleanup } = place();
  const toml = codexProfile({ local: true, mode: 'acceptEdits', cwd: workspace, home, inference: { url: 'http://127.0.0.1:11434', contextWindow: 65536 } });

  assert.match(toml, /^approval_policy = "never"$/m);
  assert.match(toml, /^model_provider = "studio-local"$/m);
  assert.match(toml, /^model_context_window = 65536$/m);
  assert.match(toml, /^model_auto_compact_token_limit = 52428$/m);
  assert.match(toml, /^web_search = "disabled"$/m);
  assert.match(toml, /\[sandbox_workspace_write\]\nnetwork_access = true\nwritable_roots = \[".*\/home\/\.npm"\]/);
  assert.match(toml, /\[model_providers\.studio-local\][\s\S]*base_url = "http:\/\/127\.0\.0\.1:11434\/v1\/"\nwire_api = "responses"/);
  // every top-level key comes before the first table, or TOML would read it as part of that table
  assert.ok(toml.indexOf('web_search') < toml.indexOf('[sandbox_workspace_write]'));

  assert.throws(() => codexProfile({ local: true, cwd: workspace }), /inference is required/);
  // this server's own inference asks for no token: nothing about one in the profile
  assert.doesNotMatch(toml, /env_key|shell_environment_policy|STUDIO_INFERENCE_TOKEN/);

  // a model server elsewhere: the profile names the variable Codex reads the token from, never the token,
  // and keeps that variable out of the commands the agent runs
  const remote = codexProfile({ local: true, mode: 'acceptEdits', cwd: workspace, home, inference: { url: 'https://gpu.agency.test:8443', contextWindow: 65536, token: 'sk-remote-secret' } });
  assert.match(remote, /\[model_providers\.studio-local\][\s\S]*base_url = "https:\/\/gpu\.agency\.test:8443\/v1\/"\nwire_api = "responses"\nenv_key = "STUDIO_INFERENCE_TOKEN"/);
  assert.match(remote, /\[shell_environment_policy\]\nexclude = \["STUDIO_INFERENCE_TOKEN"\]/);
  assert.doesNotMatch(remote, /sk-remote-secret/);
  // a ChatGPT conversation keeps OpenAI's own provider and its search
  const cloud = codexProfile({ mode: 'auto', cwd: workspace, home });
  assert.ok(!cloud.includes('model_provider') && !cloud.includes('web_search'));
  cleanup();
});

test('the project\'s MCP servers, Studio\'s and the browser reach Codex, approved as the mode allows', () => {
  const { home, workspace, cleanup } = place();
  const studio = { linear: { type: 'http', url: 'https://mcp.linear.test/mcp', headers: { Authorization: 'Bearer "quoted" \\ token' } } };
  const browser = { command: 'playwright-mcp', args: ['--headless', '--storage-state', '/tmp/a b/state.json'], env: { PLAYWRIGHT_BROWSERS_PATH: '/usr/local/lib/studio/browsers' } };

  assert.deepEqual(Object.keys(projectMcpServers(workspace)).sort(), ['browser', 'docs', 'laravel-boost']);
  assert.deepEqual(projectMcpServers(join(workspace, 'nowhere')), {});

  const acting = codexProfile({ mode: 'auto', cwd: workspace, home, mcpServers: studio, browser });
  assert.match(acting, /\[mcp_servers\.laravel-boost\]\ncommand = "php"\nargs = \["artisan", "boost:mcp"\]\ncwd = ".*workspace"\ndefault_tools_approval_mode = "approve"/);
  assert.match(acting, /\[mcp_servers\.docs\]\nurl = "https:\/\/docs\.test\/mcp"\nhttp_headers = \{ "Authorization" = "Bearer none" \}/);
  assert.match(acting, /\[mcp_servers\.linear\]\nurl = "https:\/\/mcp\.linear\.test\/mcp"\nhttp_headers = \{ "Authorization" = "Bearer \\"quoted\\" \\\\ token" \}/);
  // the repository's own "browser" gives way to Studio's
  assert.ok(!acting.includes('someone-elses-browser'));
  assert.match(acting, /\[mcp_servers\.browser\]\ncommand = "playwright-mcp"\nargs = \["--headless", "--storage-state", "\/tmp\/a b\/state\.json"\]\nenv = \{ "PLAYWRIGHT_BROWSERS_PATH" = "\/usr\/local\/lib\/studio\/browsers" \}/);
  assert.match(table(acting, 'mcp_servers.browser'), /default_tools_approval_mode = "approve"/);
  assert.ok(!acting.includes('bad name'));

  const reading = codexProfile({ mode: 'plan', cwd: workspace, home, mcpServers: studio, browser });
  assert.match(table(reading, 'mcp_servers.laravel-boost'), /default_tools_approval_mode = "writes"/);
  assert.match(table(reading, 'mcp_servers.browser'), /default_tools_approval_mode = "prompt"/);
  assert.match(reading, /\[mcp_servers\.browser\.tools\.browser_take_screenshot\]\napproval_mode = "approve"/);
  assert.ok(!reading.includes('tools.browser_click'));
  cleanup();
});

test('codex lines become Studio\'s events: one call per item, its result when it completes, the answer last', () => {
  const events = new CodexEvents({ cwd: '/srv/app', local: true, contextWindow: 65536 });
  const all = (line) => events.normalize(line);

  assert.deepEqual(all({ type: 'thread.started', thread_id: 't1' })[0], { type: 'init', session_id: 't1', model: null, cwd: '/srv/app', permission_mode: null, tools: null, api_key_source: null });
  assert.deepEqual(all({ type: 'item.completed', item: { id: 'item_0', type: 'error', message: 'Model metadata for `x` not found. Defaulting to fallback metadata.' } }), []);
  assert.deepEqual(all({ type: 'turn.started' }), []);
  assert.deepEqual(all({ type: 'item.completed', item: { id: 'item_1', type: 'reasoning', text: 'Tests first.' } }), [{ type: 'thinking', text: 'Tests first.' }]);

  const started = all({ type: 'item.started', item: { id: 'item_2', type: 'command_execution', command: "/bin/bash -lc 'php artisan test'", status: 'in_progress' } });
  assert.equal(started.length, 1);
  assert.equal(started[0].type, 'tool_use');
  assert.equal(started[0].name, 'Bash');
  assert.deepEqual(started[0].input, { command: 'php artisan test' });

  const finished = all({ type: 'item.completed', item: { id: 'item_2', type: 'command_execution', command: "/bin/bash -lc 'php artisan test'", aggregated_output: 'FAILED\n', exit_code: 1, status: 'completed' } });
  assert.deepEqual(finished, [{ type: 'tool_result', tool_use_id: started[0].id, content: 'FAILED\n', is_error: true }]);

  const change = all({ type: 'item.completed', item: { id: 'item_3', type: 'file_change', changes: [{ path: '/srv/app/app/Models/Post.php', kind: 'add' }, { path: '/etc/hosts', kind: 'update' }], status: 'completed' } });
  assert.equal(change[0].name, 'Edit');
  assert.equal(change[0].input.file_path, 'app/Models/Post.php, /etc/hosts');
  assert.equal(change[1].content, 'A app/Models/Post.php\nM /etc/hosts');
  assert.equal(all({ type: 'item.completed', item: { id: 'item_9', type: 'file_change', changes: [{ path: '/srv/app/a.txt', kind: 'add' }], status: 'completed' } })[0].name, 'Write');

  const shot = all({ type: 'item.completed', item: { id: 'item_4', type: 'mcp_tool_call', server: 'browser', tool: 'browser_take_screenshot', arguments: { filename: 'a.png' }, result: { content: [{ type: 'text', text: 'ok' }, { type: 'image', data: 'AAAA', mimeType: 'image/png' }] }, error: null, status: 'completed' } });
  assert.equal(shot[0].name, 'mcp__browser__browser_take_screenshot');
  assert.equal(shot[1].content, 'ok\n[image]');
  assert.deepEqual(shot[1].images, [{ media_type: 'image/png', data: 'AAAA' }]);

  const refused = all({ type: 'item.completed', item: { id: 'item_5', type: 'mcp_tool_call', server: 'boost', tool: 'tinker', arguments: {}, result: null, error: { message: 'MCP tool call requires approval, but approval policy is never' }, status: 'failed' } });
  assert.equal(refused[1].is_error, true);
  assert.match(refused[1].content, /requires approval/);

  const todo = all({ type: 'item.started', item: { id: 'item_6', type: 'todo_list', items: [{ text: 'Model', completed: true }, { text: 'Test', completed: false }] } });
  assert.deepEqual(todo[0].input, { todos: [{ content: 'Model', status: 'completed' }, { content: 'Test', status: 'pending' }] });

  assert.deepEqual(all({ type: 'item.completed', item: { id: 'item_7', type: 'agent_message', text: 'Done.' } }), [{ type: 'text', text: 'Done.' }]);

  const result = all({ type: 'turn.completed', usage: { input_tokens: 2000, cached_input_tokens: 1500, output_tokens: 300 } })[0];
  assert.equal(result.type, 'result');
  assert.equal(result.is_error, false);
  assert.equal(result.result, 'Done.');
  assert.equal(result.context_window, 65536);
  assert.deepEqual(result.usage, { input_tokens: 2000, output_tokens: 300, cache_read_input_tokens: 1500, cache_creation_input_tokens: 0 });
});

test('a failed turn says why in words the person can act on', () => {
  const events = new CodexEvents({ cwd: '/srv/app', local: true });
  assert.deepEqual(events.normalize({ type: 'error', message: 'Reconnecting... 1/1 (connection refused)' }), [{ type: 'status', status: 'reconnecting', message: 'Reconnecting... 1/1 (connection refused)' }]);
  const failed = events.normalize({ type: 'turn.failed', error: { message: 'unexpected status 404 Not Found: model "nope" not found, try pulling it first' } })[0];
  assert.equal(failed.is_error, true);
  assert.match(failed.result, /not installed on the server/);

  assert.match(explainCodex('error sending request for url (http://127.0.0.1:11434/v1/responses)', { local: true }), /local inference server is not answering/);
  assert.match(explainCodex('unexpected status 401 Unauthorized: Incorrect API key provided'), /not signed in/);
  // the same refusal from a model server elsewhere is about its token, not about a sign-in of the person's
  assert.match(explainCodex('unexpected status 401 Unauthorized: {"error":"unauthorized"}', { local: true }), /model server refused the request[\s\S]*Administration → Local inference/);
  assert.match(explainCodex('exceeded retry limit, last status: 429 Too Many Requests', { local: true }), /model server says its limit/);
  assert.match(explainCodex('ERROR codex_core::session::session: failed to initialize thread persistence: thread-store conflict: thread 01a2 already has an active writer'), /still closing[\s\S]*Send the message again/);
  assert.match(explainCodex('You have hit your usage limit'), /usage limit/);
  assert.equal(explainCodex('something nobody expected'), 'something nobody expected');
  assert.equal(unwrapCommand(['bash', '-lc', 'ls -la']), 'bash -lc ls -la');
  assert.equal(unwrapCommand('/usr/bin/zsh -c "npm test"'), 'npm test');
});

test('a slash command of the project becomes the instruction to follow that skill', async () => {
  const { workspace, cleanup } = place();

  const skill = await expandSkillCommand('/larapilot-plan US-12 the checkout', workspace);
  assert.match(skill, /Use the skill `larapilot-plan`/);
  assert.match(skill, /`\.larapilot\/skills\/larapilot-plan\/SKILL\.md`/);
  assert.match(skill, /What the person wrote with it: US-12 the checkout/);

  const command = await expandSkillCommand('/ship now', workspace);
  assert.match(command, /`\.claude\/commands\/ship\.md`/);
  assert.match(command, /\$ARGUMENTS\): now/);

  assert.equal(await expandSkillCommand('/nothing-here please', workspace), '/nothing-here please');
  assert.equal(await expandSkillCommand('explain /larapilot-plan to me', workspace), 'explain /larapilot-plan to me');

  // the mirrors the other agents read are listed too
  mkdirSync(join(workspace, '.agents', 'skills', 'review'), { recursive: true });
  writeFileSync(join(workspace, '.agents', 'skills', 'review', 'SKILL.md'), '---\nname: review\ndescription: Reviews\n---\n');
  assert.deepEqual((await listSkills(workspace)).map((s) => s.name), ['larapilot-plan', 'review', 'ship']);
  cleanup();
});

test('a local turn starts codex in the workspace with its profile, its context and no key', async () => {
  const { home, workspace, cleanup } = place();
  const studio = await startCollector();
  let launched;
  const spawn = (bin, args, options) => {
    launched = { bin, args, cwd: options.cwd, env: options.env };
    return spawnFake(fakeCodex, args, options);
  };

  const session = new Session('42', testConfig({ workspaceDir: workspace, home, codexBin: 'codex', browserCmd: null }), { spawn });
  const snapshot = session.sendTurn({
    text: '/larapilot-plan args please',
    agent: 'local',
    model: 'qwen3-coder:30b',
    effort: 'high',
    permission_mode: 'acceptEdits',
    inference,
    api_key: 'sk-proj-not-for-local',
    mcp_servers: { linear: { type: 'http', url: 'https://mcp.linear.test/mcp', headers: { Authorization: 'Bearer t' } } },
    callback: { url: studio.url, token: 'cb' },
  });
  assert.equal(snapshot.state, 'running');

  await waitFor(() => studio.events().some((event) => event.type === 'result'));

  assert.equal(launched.bin, 'codex');
  assert.equal(launched.cwd, workspace);
  assert.deepEqual(launched.args, [
    'exec', '--json', '--color', 'never', '--skip-git-repo-check', '--sandbox', 'workspace-write',
    '--profile', 'studio-42', '--disable', 'multi_agent', '--disable', 'goals', '--model', 'qwen3-coder:30b',
    '-c', 'model_reasoning_effort="high"', '-',
  ]);
  assert.equal(launched.env.CODEX_HOME, join(home, '.codex-local'));
  assert.equal(launched.env.CODEX_API_KEY, undefined);

  const events = studio.events();
  const init = events.find((event) => event.type === 'init');
  assert.equal(init.session_id, 'codex-thread-1');
  assert.equal(init.model, 'qwen3-coder:30b');
  assert.equal(init.api_key_source, null);

  const seen = JSON.parse(events.find((event) => event.type === 'text').text);
  assert.match(seen.prompt, /^<studio_context>\nYou are running inside Studio/);
  assert.match(seen.prompt, /Use the skill `larapilot-plan`[\s\S]*What the person wrote with it: args please$/);
  assert.match(seen.profile, /model_provider = "studio-local"/);
  assert.match(seen.profile, /\[mcp_servers\.linear\]/);
  assert.match(seen.profile, /\[mcp_servers\.laravel-boost\]/);
  assert.equal(seen.anthropic, null);

  // the profile holds a bearer token: the person's alone
  const profile = join(home, '.codex-local', 'studio-42.config.toml');
  assert.equal(statSync(profile).mode & 0o777, 0o600);

  const result = events.find((event) => event.type === 'result');
  assert.equal(result.is_error, false);
  assert.equal(result.session_id, 'codex-thread-1');
  assert.equal(result.context_window, 65536);
  // the catalogue warning of an open model is not the person's business
  assert.ok(!events.some((event) => event.type === 'status' && /Model metadata/.test(event.message ?? '')));
  await waitFor(() => session.snapshot().alive === false);
  assert.equal(session.snapshot().state, 'idle');

  // the next message resumes the thread, without the context again
  session.sendTurn({ text: 'args again', agent: 'local', model: 'qwen3-coder:30b', effort: 'high', permission_mode: 'acceptEdits', inference, session_id: 'codex-thread-1', callback: { url: studio.url, token: 'cb' } });
  await waitFor(() => studio.events().filter((event) => event.type === 'result').length === 2);
  assert.deepEqual(launched.args.slice(-3), ['resume', 'codex-thread-1', '-']);
  const second = JSON.parse(studio.events().filter((event) => event.type === 'text').at(-1).text);
  assert.equal(second.prompt, 'args again');

  await session.close();
  assert.ok(!existsSync(profile));
  await studio.close();
  cleanup();
});

test('a codex turn runs on the person\'s folder and key, and its work shows as tools with the screenshot', async () => {
  const { home, workspace, cleanup } = place();
  const studio = await startCollector();
  let launched;
  const spawn = (bin, args, options) => {
    launched = { args, env: options.env };
    return spawnFake(fakeCodex, args, options);
  };

  const session = new Session('7', testConfig({ workspaceDir: workspace, home }), { spawn });
  session.sendTurn({ text: 'use a tool', agent: 'codex', codex_dir: '.codex-work', auth: 'api_key', account: 'acc-1', api_key: 'sk-proj-mine', permission_mode: 'auto', callback: { url: studio.url, token: 'cb' } });
  await waitFor(() => studio.events().some((event) => event.type === 'result'));

  assert.equal(launched.env.CODEX_HOME, join(home, '.codex-work'));
  assert.equal(launched.env.CODEX_API_KEY, 'sk-proj-mine');
  assert.ok(launched.args.includes('danger-full-access'));
  assert.ok(!launched.args.includes('--disable'));
  // no local provider for a ChatGPT conversation
  assert.ok(!readFileSync(join(home, '.codex-work', 'studio-7.config.toml'), 'utf8').includes('model_provider'));

  const events = studio.events();
  assert.equal(events.find((event) => event.type === 'init').api_key_source, 'CODEX_API_KEY');
  assert.deepEqual(events.filter((event) => event.type === 'tool_use').map((event) => event.name), ['Bash', 'Edit', 'mcp__browser__browser_take_screenshot']);
  assert.equal(events.find((event) => event.type === 'tool_use' && event.name === 'Edit').input.file_path, 'app/Models/Post.php, routes/web.php');
  const results = events.filter((event) => event.type === 'tool_result');
  assert.equal(results.length, 3);
  assert.deepEqual(results[2].images, [{ media_type: 'image/png', data: 'iVBORw0KGgo=' }]);
  assert.equal(events.find((event) => event.type === 'thinking').text, 'The tests come first.');
  assert.equal(events.find((event) => event.type === 'result').result, 'The model is there and the tests pass.');

  await session.close();
  await studio.close();
  cleanup();
});

test('the turn after an interrupt waits for the process before it to be gone', async () => {
  const { home, workspace, cleanup } = place();
  const studio = await startCollector();
  const launches = [];
  let left = null;
  const spawn = (bin, args, options) => {
    if (launches.push(Date.now()) === 1) {
      // a Codex that takes its time to leave, as one does while a model on a processor is still answering:
      // until it has, it holds its thread, and a second process is refused ("already has an active writer")
      const slow = nodeSpawn(process.execPath, ['-e', "process.on('SIGTERM', () => setTimeout(() => process.exit(0), 600)); process.stdin.resume(); setInterval(() => {}, 1000);"], options);
      slow.once('exit', () => { left = Date.now(); });
      return slow;
    }
    return spawnFake(fakeCodex, args, options);
  };
  const session = new Session('12', testConfig({ workspaceDir: workspace, home }), { spawn });
  const turn = (text) => session.sendTurn({ text, agent: 'local', model: 'qwen3-coder:30b', permission_mode: 'plan', inference, callback: { url: studio.url, token: 'cb' } });
  const answers = () => studio.events().filter((event) => event.type === 'result' && event.subtype !== 'interrupted');

  turn('first');
  await new Promise((resolve) => setTimeout(resolve, 150));
  assert.equal(session.interrupt().interrupted, true);
  // the person writes again at once
  turn('hello');
  assert.equal(launches.length, 1, 'the next process is not started while the first is still there');
  await waitFor(() => answers().length === 1);
  assert.equal(launches.length, 2);
  assert.ok(left !== null && launches[1] >= left, 'the second process starts once the first has exited');
  assert.equal(answers()[0].is_error, false);
  assert.match(answers()[0].result, /hello/);

  // interrupted while it waited: nothing is started for a turn that is no longer wanted
  await waitFor(() => session.snapshot().alive === false);
  await session.close();
  await studio.close();
  cleanup();
});

test('a turn that fails ends with the reason, and a session codex lost is not asked for again', async () => {
  const { home, workspace, cleanup } = place();
  const studio = await startCollector();
  let launched;
  const spawn = (bin, args, options) => {
    launched = { args };
    return spawnFake(fakeCodex, args, options);
  };
  const session = new Session('9', testConfig({ workspaceDir: workspace, home }), { spawn });
  const turn = (text, extra = {}) => session.sendTurn({ text, agent: 'local', model: 'nope', permission_mode: 'plan', inference, callback: { url: studio.url, token: 'cb' }, ...extra });
  const results = () => studio.events().filter((event) => event.type === 'result');

  turn('please fail');
  await waitFor(() => results().length === 1);
  assert.equal(results()[0].is_error, true);
  assert.match(results()[0].result, /not installed on the server/);
  assert.ok(studio.events().some((event) => event.type === 'status' && event.status === 'reconnecting'));
  await waitFor(() => session.snapshot().alive === false);

  // Studio still names the old thread: codex says it is gone, once
  turn('lost it', { session_id: 'gone-thread' });
  await waitFor(() => results().length === 2);
  assert.deepEqual(launched.args.slice(-3), ['resume', 'gone-thread', '-']);
  assert.match(results()[1].result, /no longer on the server/);
  assert.equal(results()[1].session_id, null);
  await waitFor(() => session.snapshot().alive === false);

  turn('hello again', { session_id: 'gone-thread' });
  await waitFor(() => results().length === 3);
  assert.ok(!launched.args.includes('resume'));
  assert.equal(results()[2].is_error, false);

  await session.close();
  await studio.close();
  cleanup();
});

test('a turn needs what its agent runs on', async () => {
  const session = new Session('1', testConfig());
  const callback = { url: 'http://127.0.0.1:9/x', token: 'cb' };

  assert.throws(() => session.sendTurn({ text: 'hi', agent: 'local', model: 'qwen3-coder:30b', callback }), /inference is required/);
  assert.throws(() => session.sendTurn({ text: 'hi', agent: 'local', inference, callback }), /needs a model/);
  assert.throws(() => session.sendTurn({ text: 'hi', agent: 'codex', codex_dir: '../.ssh', callback }), /invalid codex_dir/);
  assert.throws(() => session.sendTurn({ text: 'hi', agent: 'codex', api_key: 'sk-ant-api03-claude', callback }), /invalid api_key/);
  assert.throws(() => session.sendTurn({ text: 'hi', agent: 'gemini', callback }), /unknown agent/);
  await session.close();
});

test('codex lists the models its own picker shows', async () => {
  assert.deepEqual(parseCodexModels('not json'), []);
  assert.deepEqual(parseCodexModels(JSON.stringify({ models: [{ slug: 'a', display_name: 'A', visibility: 'hide' }, { slug: 'b b' }, { slug: 'gpt-x', description: 'Line one\nline two' }] })), [
    { id: 'gpt-x', label: 'Gpt x', hint: 'Line one' },
  ]);

  let env;
  const spawn = (bin, args, options) => {
    env = options.env;
    return spawnFake(fakeCodex, args, options);
  };
  const models = await listModels({ agent: 'codex', codexDir: '.codex-work', apiKey: 'sk-ant-never' }, { codexBin: 'codex', home: '/home/ada', spawn });
  assert.deepEqual(models, [
    { id: '', label: 'Default' },
    { id: 'gpt-6.2-sol', label: 'GPT-6.2-Sol', hint: 'Fast, go-to model for coding and everyday work.' },
    { id: 'gpt-6-luna', label: 'GPT-6-Luna', hint: 'Fast and affordable model for easier tasks.' },
  ]);
  assert.equal(env.CODEX_HOME, '/home/ada/.codex-work');
  assert.equal(env.CODEX_API_KEY, undefined);
});

test('the commit message can come from codex or from a model of the server', async () => {
  const { home, workspace, cleanup } = place();
  execFileSync('git', ['init', '-q', '-b', 'main', workspace]);
  writeFileSync(join(workspace, 'new.txt'), 'hello\n');

  let asked;
  const fetch = async (url, options) => {
    asked = { url, body: JSON.parse(options.body), headers: options.headers };
    return { ok: true, status: 200, json: async () => ({ message: { content: '<think>hm</think>Add the greeting file' } }) };
  };
  const local = await suggestCommitMessage(workspace, { agent: 'local', model: 'qwen3-coder:30b', inference }, testConfig({ home }), { fetch });
  assert.deepEqual(local, { message: 'Add the greeting file', model: 'qwen3-coder:30b' });
  assert.equal(asked.url, 'http://127.0.0.1:11434/api/chat');
  assert.equal(asked.headers.authorization, undefined);

  // a model server elsewhere: its token goes with the request; one that has no Ollama API is asked as OpenAI-compatible servers are
  const calls = [];
  const compatible = async (url, options) => {
    calls.push({ url, authorization: options.headers.authorization, body: JSON.parse(options.body) });
    return url.endsWith('/api/chat')
      ? { ok: false, status: 404, json: async () => ({ detail: 'Not Found' }) }
      : { ok: true, status: 200, json: async () => ({ choices: [{ message: { content: 'Add the greeting file' } }] }) };
  };
  const elsewhere = { url: 'https://gpu.agency.test:8443', context_window: 65536, token: 'sk-remote-secret' };
  const remote = await suggestCommitMessage(workspace, { agent: 'local', model: 'qwen3-coder:30b', inference: elsewhere }, testConfig({ home }), { fetch: compatible });
  assert.deepEqual(remote, { message: 'Add the greeting file', model: 'qwen3-coder:30b' });
  assert.deepEqual(calls.map((c) => c.url), ['https://gpu.agency.test:8443/api/chat', 'https://gpu.agency.test:8443/v1/chat/completions']);
  assert.deepEqual(calls.map((c) => c.authorization), ['Bearer sk-remote-secret', 'Bearer sk-remote-secret']);
  assert.equal(calls[1].body.model, 'qwen3-coder:30b');
  assert.equal(asked.body.model, 'qwen3-coder:30b');
  assert.equal(asked.body.stream, false);
  assert.match(asked.body.messages[0].content, /new\.txt/);

  await assert.rejects(
    suggestCommitMessage(workspace, { agent: 'local', model: 'qwen3-coder:30b', inference }, testConfig({ home }), { fetch: async () => { throw new Error('connect ECONNREFUSED'); } }),
    /local inference server is not answering/,
  );
  await assert.rejects(suggestCommitMessage(workspace, { agent: 'local', inference }, testConfig({ home })), /needs a model/);

  let launched;
  const spawn = (bin, args, options) => {
    launched = { bin, args, env: options.env };
    return spawnFake(fakeCodex, args, options);
  };
  const codex = await suggestCommitMessage(workspace, { agent: 'codex', codex_dir: '.codex', api_key: 'sk-proj-mine' }, testConfig({ home, codexBin: 'codex' }), { spawn });
  assert.match(codex.message, /^Codex says: Write the git commit message/);
  assert.deepEqual(launched.args, ['exec', '--json', '--color', 'never', '--skip-git-repo-check', '--sandbox', 'read-only', '--ephemeral', '-']);
  assert.equal(launched.env.CODEX_API_KEY, 'sk-proj-mine');
  cleanup();
});

// ---------------------------------------------- a model server that does not answer --

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** A Codex that opens its thread and then waits for a model that says nothing, as the real one does. */
const quietCodex = (options) => nodeSpawn(process.execPath, ['-e', "console.log(JSON.stringify({ type: 'thread.started', thread_id: 'quiet-1' })); process.stdin.resume(); setInterval(() => {}, 1000);"], options);

/** A model server's /api/ps, answering what each call is given in turn (the last one from then on). */
function modelServer(...answers) {
  const asked = [];
  const fetch = async (url, options = {}) => {
    asked.push({ url: String(url), authorization: options.headers?.authorization ?? null });
    const answer = answers[Math.min(asked.length, answers.length) - 1];
    if (answer instanceof Error) throw answer;
    return { ok: answer.status === 200, status: answer.status, json: async () => answer.body };
  };

  return { fetch, asked };
}

const inMemory = (...names) => ({ status: 200, body: { models: names.map((name) => ({ name, model: name })) } });

test('what a model server says of a model: in memory, on its way, silent, or not asked that way', async () => {
  const server = { url: 'http://gpu.test:8080', token: 'server-token' };

  const loaded = modelServer(inMemory('qwen2.5-coder:7b', 'gpt-oss:120b'));
  assert.equal(await modelState(server, 'gpt-oss:120b', loaded.fetch), 'loaded');
  assert.deepEqual(loaded.asked, [{ url: 'http://gpu.test:8080/api/ps', authorization: 'Bearer server-token' }]);

  // Ollama lists a model only once it is fully in memory: the editor's model alone is not the conversation's
  assert.equal(await modelState(server, 'gpt-oss:120b', modelServer(inMemory('qwen2.5-coder:7b')).fetch), 'loading');
  assert.equal(await modelState(server, 'gpt-oss:120b', modelServer(inMemory()).fetch), 'loading');
  // a model named without a tag is its `latest`
  assert.equal(await modelState(server, 'devstral-2', modelServer(inMemory('devstral-2:latest')).fetch), 'loaded');

  assert.equal(await modelState(server, 'gpt-oss:120b', modelServer(new Error('fetch failed')).fetch), 'silent');
  // an OpenAI-compatible server has no /api/ps; nor is one that refuses the token asked again here
  assert.equal(await modelState(server, 'gpt-oss:120b', modelServer({ status: 404, body: { error: 'not found' } }).fetch), 'unknown');
  assert.equal(await modelState(server, 'gpt-oss:120b', modelServer({ status: 401, body: null }).fetch), 'unknown');
  assert.equal(await modelState(server, 'gpt-oss:120b', modelServer({ status: 200, body: { object: 'list' } }).fetch), 'unknown');

  // no token, no header
  const open = modelServer(inMemory('gpt-oss:120b'));
  await modelState({ url: 'http://127.0.0.1:11434', token: null }, 'gpt-oss:120b', open.fetch);
  assert.equal(open.asked[0].authorization, null);
});

test('a model the server never gets into memory is said in the chat, then ends the turn with the reason', async () => {
  const { home, workspace, cleanup } = place();
  const studio = await startCollector();
  const server = modelServer(inMemory('qwen2.5-coder:7b'));
  const session = new Session('21', testConfig({ workspaceDir: workspace, home, localProbeInterval: 40, localLoadTimeout: 0.3 }), { spawn: (bin, args, options) => quietCodex(options), fetch: server.fetch });
  const notices = () => studio.events().filter((event) => event.type === 'status' && event.status === 'model_server');
  const results = () => studio.events().filter((event) => event.type === 'result');

  session.sendTurn({ text: 'hello', agent: 'local', model: 'gpt-oss:120b', permission_mode: 'plan', inference: { ...inference, url: 'http://gpu.test:8080', token: 'server-token' }, callback: { url: studio.url, token: 'cb' } });
  await waitFor(() => results().length === 1);

  assert.ok(notices().length >= 1, 'the wait is said before the turn is given up');
  assert.match(notices()[0].message, /^The model server is still getting gpt-oss:120b into memory \(\d+ s\)\.$/);
  assert.equal(results()[0].is_error, true);
  assert.match(results()[0].result, /did not get gpt-oss:120b into memory/);
  assert.ok(studio.events().some((event) => event.type === 'error' && event.code === 'model_server'));
  assert.deepEqual(server.asked[0], { url: 'http://gpu.test:8080/api/ps', authorization: 'Bearer server-token' });
  assert.equal(session.snapshot().state, 'idle');
  assert.equal(session.snapshot().alive, false);

  // the turn is over: the server is not asked again, and nothing more is said
  const asked = server.asked.length;
  const said = studio.events().length;
  await sleep(200);
  assert.equal(server.asked.length, asked);
  assert.equal(studio.events().length, said);

  await session.close();
  await studio.close();
  cleanup();
});

test('a server that stops answering is said so, and ends the turn too', async () => {
  const { home, workspace, cleanup } = place();
  const studio = await startCollector();
  const server = modelServer(new Error('fetch failed'));
  const session = new Session('22', testConfig({ workspaceDir: workspace, home, localProbeInterval: 40, localLoadTimeout: 0.3 }), { spawn: (bin, args, options) => quietCodex(options), fetch: server.fetch });
  const results = () => studio.events().filter((event) => event.type === 'result');

  session.sendTurn({ text: 'hello', agent: 'local', model: 'gpt-oss:120b', permission_mode: 'plan', inference, callback: { url: studio.url, token: 'cb' } });
  await waitFor(() => results().length === 1);

  assert.ok(studio.events().some((event) => event.type === 'status' && event.status === 'model_server' && /^The model server is not answering \(\d+ s\)\.$/.test(event.message)));
  assert.match(results()[0].result, /^The model server has not answered for /);

  await session.close();
  await studio.close();
  cleanup();
});

test('a model in memory is left to work, and so is a server that is not Ollama\'s', async () => {
  for (const answer of [inMemory('gpt-oss:120b'), { status: 404, body: { error: 'not found' } }]) {
    const { home, workspace, cleanup } = place();
    const studio = await startCollector();
    const server = modelServer(answer);
    const session = new Session('23', testConfig({ workspaceDir: workspace, home, localProbeInterval: 30, localLoadTimeout: 0.1 }), { spawn: (bin, args, options) => quietCodex(options), fetch: server.fetch });

    session.sendTurn({ text: 'hello', agent: 'local', model: 'gpt-oss:120b', permission_mode: 'plan', inference, callback: { url: studio.url, token: 'cb' } });
    // well past the time a missing model is given: this one thinks, or nothing can be known of it
    await waitFor(() => server.asked.length >= 6);

    assert.equal(session.snapshot().state, 'running');
    assert.ok(!studio.events().some((event) => event.type === 'status' && event.status === 'model_server'));
    assert.ok(!studio.events().some((event) => event.type === 'result'));

    assert.equal(session.interrupt().interrupted, true);
    await session.close();
    await studio.close();
    cleanup();
  }
});

test('the notice leaves the chat when the model arrives', async () => {
  const { home, workspace, cleanup } = place();
  const studio = await startCollector();
  let arrived = false;
  let asked = 0;
  const fetch = async () => {
    asked += 1;
    return { ok: true, status: 200, json: async () => ({ models: arrived ? [{ name: 'gpt-oss:120b', model: 'gpt-oss:120b' }] : [] }) };
  };
  const session = new Session('24', testConfig({ workspaceDir: workspace, home, localProbeInterval: 30, localLoadTimeout: 30 }), { spawn: (bin, args, options) => quietCodex(options), fetch });
  const notices = () => studio.events().filter((event) => event.type === 'status' && event.status === 'model_server');

  session.sendTurn({ text: 'hello', agent: 'local', model: 'gpt-oss:120b', permission_mode: 'plan', inference, callback: { url: studio.url, token: 'cb' } });
  // said while the model is on its way
  await waitFor(() => notices().some((event) => /still getting gpt-oss:120b into memory/.test(event.message)));

  // taken back once it is there, and not said again while it works
  arrived = true;
  await waitFor(() => notices().at(-1).message === '');
  const said = notices().length;
  const then = asked;
  await waitFor(() => asked >= then + 4);
  assert.equal(notices().length, said);
  assert.equal(session.snapshot().state, 'running');
  assert.ok(!studio.events().some((event) => event.type === 'result'));

  session.interrupt();
  await session.close();
  await studio.close();
  cleanup();
});

test('an agent that is not the local one is never watched', async () => {
  const { home, workspace, cleanup } = place();
  const studio = await startCollector();
  const server = modelServer(inMemory());
  const session = new Session('25', testConfig({ workspaceDir: workspace, home, localProbeInterval: 30, localLoadTimeout: 0.1 }), { spawn: (bin, args, options) => quietCodex(options), fetch: server.fetch });

  session.sendTurn({ text: 'hello', agent: 'codex', permission_mode: 'plan', callback: { url: studio.url, token: 'cb' } });
  await sleep(250);

  assert.equal(server.asked.length, 0);
  assert.equal(session.snapshot().state, 'running');

  session.interrupt();
  await session.close();
  await studio.close();
  cleanup();
});
