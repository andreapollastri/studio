import { chmodSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { isAbsolute, join, relative } from 'node:path';
import { BridgeError } from './errors.js';
import { BROWSER_READ_TOOLS, BROWSER_SERVER } from './browser.js';
import { stackLines } from './stack.js';

/**
 * Codex, OpenAI's open-source command line, drives two of Studio's agents:
 *
 * - `codex`: the person's own ChatGPT plan (their `codex login`, in a folder of
 *   their home) or their own OpenAI API key;
 * - `local`: the same harness on the server's own inference (Ollama), with no
 *   account anywhere: the open models an administrator installed.
 *
 * Headless it is `codex exec --json`: one process per turn, the prompt on
 * stdin, JSON lines on stdout, the thread resumed with `exec resume <id>`. A
 * non-interactive run never stops to ask, so what the agent may do is its
 * sandbox (read only, the workspace, everything), chosen from the conversation's
 * mode. Everything else it needs for one conversation — the local model
 * provider, Studio's MCP servers, the project's, the browser — goes in a
 * profile file of the person's Codex folder, which only they can read.
 */

/** A login's folder in the person's home: the first is `.codex`. */
export const CODEX_DIR = /^\.codex(-[a-z0-9]{1,40})?$/;

/** Where the local agent keeps its sessions: no login is ever written there. */
export const LOCAL_DIR = '.codex-local';

/** The model provider the profile declares for the server's inference. */
export const LOCAL_PROVIDER = 'studio-local';

/** Where Codex reads the token of an inference server that asks for one: the process's environment, never a file. */
export const LOCAL_TOKEN_ENV = 'STUDIO_INFERENCE_TOKEN';

const EFFORTS = ['low', 'medium', 'high', 'xhigh', 'max'];

/**
 * Plan and "ask before actions" read and answer; "ask, edits allowed" works in the
 * workspace, inside Codex's sandbox; autopilot has no sandbox, as Studio already
 * keeps each workspace to its own Linux user.
 */
export function codexSandbox(mode) {
  if (mode === 'acceptEdits') return 'workspace-write';
  if (mode === 'auto' || mode === 'bypassPermissions') return 'danger-full-access';
  return 'read-only';
}

/**
 * The arguments of one turn. The prompt is not one of them: it goes on stdin
 * (`-`), so a message that starts with a dash is never read as an option.
 *
 * @param {{ sessionId?: string|null, permissionMode?: string, model?: string|null, effort?: string|null, profile?: string|null, local?: boolean }} turn
 * @returns {string[]}
 */
export function codexArgs(turn) {
  const args = ['exec', '--json', '--color', 'never', '--skip-git-repo-check', '--sandbox', codexSandbox(turn.permissionMode)];

  if (turn.profile) args.push('--profile', turn.profile);
  // a local model does better with the few tools it needs: no fleet of sub-agents to manage
  if (turn.local) args.push('--disable', 'multi_agent', '--disable', 'goals');
  if (turn.model) args.push('--model', turn.model);
  const effort = codexEffort(turn.effort, turn.local);
  if (effort) args.push('-c', `model_reasoning_effort="${effort}"`);
  // the pictures of the message; one flag each, with "=", or the flag would take what follows it too
  for (const image of turn.images ?? []) args.push(`--image=${image}`);
  // the options of `exec` come before `resume`, which takes the thread and the prompt
  if (turn.sessionId) args.push('resume', turn.sessionId);
  args.push('-');

  return args;
}

/** Studio's effort as Codex takes it; an open model knows low, medium and high. */
export function codexEffort(effort, local = false) {
  if (!effort || !EFFORTS.includes(effort)) return null;
  if (local && (effort === 'xhigh' || effort === 'max')) return 'high';
  return effort;
}

/**
 * The environment of one Codex process: the login (or the sessions) of one
 * folder of the person's home, their own OpenAI key when the account is one,
 * and never a key of another vendor. The local agent gets no key of a person's:
 * only the token of the inference server, when that server is elsewhere and asks
 * for one (LOCAL_TOKEN_ENV, which its profile names and nothing writes to disk).
 *
 * @param {NodeJS.ProcessEnv} base
 * @param {{ codexDir?: string|null, home?: string|null, apiKey?: string|null, local?: boolean, inferenceToken?: string|null }} account
 */
export function codexEnv(base, { codexDir = null, home = null, apiKey = null, local = false, inferenceToken = null } = {}) {
  const env = { ...base };
  for (const name of ['ANTHROPIC_API_KEY', 'STUDIO_ANTHROPIC_API_KEY', 'CLAUDE_CODE_OAUTH_TOKEN', 'OPENAI_API_KEY', 'CODEX_API_KEY', 'CODEX_ACCESS_TOKEN', 'CODEX_HOME', LOCAL_TOKEN_ENV]) {
    delete env[name];
  }

  const dir = codexHome({ codexDir, home: home || env.HOME, local });
  if (dir) env.CODEX_HOME = dir;
  if (!local && apiKey) env.CODEX_API_KEY = apiKey;
  if (local && inferenceToken) env[LOCAL_TOKEN_ENV] = inferenceToken;

  return env;
}

/** The folder Codex runs on: the account's, or the local agent's own. Null when it is not a place of ours. */
export function codexHome({ codexDir = null, home = null, local = false } = {}) {
  const folder = local ? LOCAL_DIR : (codexDir || '.codex');
  if (!home || !CODEX_DIR.test(folder)) return null;

  return join(home, folder);
}

/** An OpenAI API key as it travels with a turn: kept in memory only, never logged or sent back. */
export function normalizeCodexKey(value) {
  if (value === undefined || value === null || value === '') return null;
  if (typeof value !== 'string' || !value.startsWith('sk-') || value.startsWith('sk-ant-') || value.length > 512 || /\s/.test(value)) {
    throw new BridgeError(422, 'invalid api_key');
  }

  return value;
}

/**
 * Where the inference answers (this server, or a model server elsewhere), the token it
 * asks for when it asks for one, and how much context it gives a model, as Studio says
 * with each turn of the local agent.
 *
 * @returns {{ url: string, contextWindow: number, token: string|null }}
 */
export function normalizeInference(input) {
  if (!input || typeof input !== 'object' || Array.isArray(input)) throw new BridgeError(422, 'inference is required for the local agent');

  let url;
  try {
    url = new URL(String(input.url ?? ''));
  } catch {
    throw new BridgeError(422, 'inference.url must be an http(s) address');
  }
  if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password) throw new BridgeError(422, 'inference.url must be an http(s) address');

  const context = Math.trunc(Number(input.context_window));
  // a token is one line of visible characters: it goes into a header
  const token = input.token === undefined || input.token === null || input.token === '' ? null : input.token;
  if (token !== null && (typeof token !== 'string' || token.length > 4096 || !/^[\x21-\x7e]+$/.test(token))) throw new BridgeError(422, 'inference.token must be one line of visible characters');

  return {
    url: url.origin + url.pathname.replace(/\/+$/, ''),
    token,
    contextWindow: Number.isFinite(context) && context >= 4096 && context <= 2_000_000 ? context : 65536,
  };
}

// ----------------------------------------------------------------- profile --

/**
 * The profile of one conversation, `<codex home>/studio-<key>.config.toml`,
 * written again before every turn: Codex layers it on the person's own
 * configuration (`--profile`). A bearer token of an MCP server is in a file only
 * the person reads, not on a command line.
 *
 * @param {string} key
 * @param {{
 *   dir: string, local?: boolean, mode?: string, cwd: string, home?: string|null,
 *   inference?: {url: string, contextWindow: number}|null,
 *   mcpServers?: Record<string, {type: string, url: string, headers?: Record<string, string>}>|null,
 *   browser?: {command: string, args: string[], env?: Record<string, string>}|null,
 * }} options
 * @returns {string} the profile's name
 */
export function writeCodexProfile(key, options) {
  const name = profileName(key);
  mkdirSync(options.dir, { recursive: true, mode: 0o700 });
  const file = join(options.dir, `${name}.config.toml`);
  writeFileSync(file, codexProfile(options), { mode: 0o600 });
  chmodSync(file, 0o600);

  return name;
}

export function removeCodexProfile(key, dir) {
  if (dir) rmSync(join(dir, `${profileName(key)}.config.toml`), { force: true });
}

function profileName(key) {
  return `studio-${String(key).replace(/[^A-Za-z0-9_-]/g, '_')}`;
}

/** The profile's text. Exported for the tests. */
export function codexProfile({ local = false, mode = 'default', cwd, home = null, inference = null, mcpServers = null, browser = null }) {
  const acts = codexSandbox(mode) !== 'read-only';
  const lines = [
    '# Written by Studio for one conversation, again before every turn: changes here are lost.',
    // a run without a terminal cannot be asked: the sandbox of the mode is the limit
    'approval_policy = "never"',
  ];

  if (local) {
    if (!inference) throw new BridgeError(422, 'inference is required for the local agent');
    lines.push(
      `model_provider = ${str(LOCAL_PROVIDER)}`,
      // what the server really gives the model: past it the runtime would cut the start of the conversation
      `model_context_window = ${inference.contextWindow}`,
      `model_auto_compact_token_limit = ${Math.floor(inference.contextWindow * 0.8)}`,
      // the hosted search is a service of OpenAI's: a local model has none to call
      'web_search = "disabled"',
    );
  }

  const roots = cacheRoots(home);
  lines.push(
    '',
    '[sandbox_workspace_write]',
    // the project's database, composer and npm are on the network
    'network_access = true',
    ...(roots.length ? [`writable_roots = [${roots.map(str).join(', ')}]`] : []),
  );

  if (local) {
    lines.push(
      '',
      `[model_providers.${LOCAL_PROVIDER}]`,
      'name = "Studio local inference"',
      `base_url = ${str(`${inference.url}/v1/`)}`,
      'wire_api = "responses"',
      // a server elsewhere that asks for a token: Codex reads it from the environment of its own process
      ...(inference.token ? [`env_key = ${str(LOCAL_TOKEN_ENV)}`] : []),
      // the server is this one: when it does not answer, trying five times only delays the reason
      'request_max_retries = 1',
      'stream_max_retries = 1',
      // on a CPU the first word can take minutes
      'stream_idle_timeout_ms = 1800000',
    );
    // the token is the installation's, for Codex's own requests: the commands the agent runs never see it
    if (inference.token) lines.push('', '[shell_environment_policy]', `exclude = [${str(LOCAL_TOKEN_ENV)}]`);
  }

  const servers = { ...projectMcpServers(cwd) };
  for (const [server, definition] of Object.entries(mcpServers ?? {})) {
    servers[server] = { url: definition.url, headers: definition.headers ?? {} };
  }
  // Studio's own browser: a project server of the same name gives way to it
  delete servers[BROWSER_SERVER];

  for (const [server, definition] of Object.entries(servers)) {
    lines.push('', `[mcp_servers.${server}]`, ...serverLines(definition, cwd));
    // what only reads runs in every mode; the rest is part of the work where the mode lets it act
    lines.push(`default_tools_approval_mode = ${str(acts ? 'approve' : 'writes')}`);
  }

  if (browser) {
    lines.push('', `[mcp_servers.${BROWSER_SERVER}]`, ...serverLines(browser, cwd), 'startup_timeout_sec = 60');
    if (acts) {
      lines.push('default_tools_approval_mode = "approve"');
    } else {
      // looking at the preview never needs a yes; acting in it is refused where the mode only reads
      lines.push('default_tools_approval_mode = "prompt"');
      for (const tool of BROWSER_READ_TOOLS) {
        lines.push('', `[mcp_servers.${BROWSER_SERVER}.tools.${tool.replace(`mcp__${BROWSER_SERVER}__`, '')}]`, 'approval_mode = "approve"');
      }
    }
  }

  return lines.join('\n') + '\n';
}

/** A stdio server (command, args, env) or a remote one (url, headers), as Codex's config takes them. */
function serverLines(definition, cwd) {
  if (typeof definition.url === 'string') {
    const headers = Object.entries(definition.headers ?? {});
    return [
      `url = ${str(definition.url)}`,
      ...(headers.length ? [`http_headers = { ${headers.map(([k, v]) => `${str(k)} = ${str(v)}`).join(', ')} }`] : []),
    ];
  }

  const env = Object.entries(definition.env ?? {});
  return [
    `command = ${str(definition.command)}`,
    `args = [${(definition.args ?? []).map(str).join(', ')}]`,
    ...(env.length ? [`env = { ${env.map(([k, v]) => `${str(k)} = ${str(v)}`).join(', ')} }`] : []),
    `cwd = ${str(cwd)}`,
  ];
}

/**
 * The MCP servers of the repository, read from the `.mcp.json` every Studio
 * project has (Laravel Boost writes it), so the agent has the project's own
 * tools without a second file to keep. A server Codex cannot run is left out.
 */
export function projectMcpServers(cwd) {
  let declared;
  try {
    declared = JSON.parse(readFileSync(join(cwd, '.mcp.json'), 'utf8'))?.mcpServers;
  } catch {
    return {};
  }
  if (!declared || typeof declared !== 'object' || Array.isArray(declared)) return {};

  const servers = {};
  for (const [name, server] of Object.entries(declared)) {
    if (!/^[A-Za-z0-9_-]{1,40}$/.test(name) || !server || typeof server !== 'object') continue;

    if (typeof server.command === 'string' && server.command !== '') {
      const args = Array.isArray(server.args) ? server.args.filter((arg) => typeof arg === 'string').map(expand) : [];
      const env = {};
      for (const [variable, value] of Object.entries(server.env && typeof server.env === 'object' ? server.env : {})) {
        if (/^[A-Za-z_][A-Za-z0-9_]*$/.test(variable) && typeof value === 'string') env[variable] = expand(value);
      }
      servers[name] = { command: expand(server.command), args, env };
    } else if (typeof server.url === 'string' && /^https?:\/\//.test(server.url) && (server.type ?? 'http') === 'http') {
      const headers = {};
      for (const [header, value] of Object.entries(server.headers && typeof server.headers === 'object' ? server.headers : {})) {
        if (typeof value === 'string') headers[header] = expand(value);
      }
      servers[name] = { url: expand(server.url), headers };
    }
  }

  return servers;
}

/** `${VAR}` and `${VAR:-default}`, as Claude Code expands them in .mcp.json. */
function expand(value) {
  return value.replace(/\$\{([A-Za-z_][A-Za-z0-9_]*)(?::-([^}]*))?\}/g, (_, name, fallback) => process.env[name] ?? fallback ?? '');
}

/** The caches composer and npm write to, outside the workspace: without them an install fails in the sandbox. */
function cacheRoots(home) {
  if (!home) return [];

  return ['.cache', '.npm', '.composer', '.config/composer', '.local/share/composer']
    .map((folder) => join(home, folder))
    .filter((folder) => existsSync(folder));
}

/** A TOML basic string: JSON's escapes are TOML's, but for the one control character JSON leaves alone. */
function str(value) {
  return JSON.stringify(String(value)).replace(/\u007f/g, '\\u007f');
}

// ------------------------------------------------------------------ events --

/**
 * Codex's JSON lines into Studio's events, for the turns of one conversation.
 * A message, a command, a change of files, an MCP call each come as an item at
 * one of its moments (started, updated, completed); the tool call is said once,
 * its result when the item completes. The answer is the last message of the turn.
 */
export class CodexEvents {
  #cwd;
  #local;
  #contextWindow;
  #shown = new Set();
  #todos = null; // the list as it was last said, and how many times it was
  #lists = 0;
  #answer = '';
  #error = null;
  #startedAt = Date.now();

  constructor({ cwd, local = false, contextWindow = null } = {}) {
    this.#cwd = cwd;
    this.#local = local;
    this.#contextWindow = contextWindow;
  }

  /**
   * @param {Record<string, unknown>} line
   * @returns {Record<string, unknown>[]}
   */
  normalize(line) {
    if (!line || typeof line !== 'object') return [];

    switch (line.type) {
      case 'thread.started':
        return [{ type: 'init', session_id: typeof line.thread_id === 'string' ? line.thread_id : null, model: null, cwd: this.#cwd ?? null, permission_mode: null, tools: null, api_key_source: null }];

      case 'item.started':
      case 'item.updated':
      case 'item.completed':
        return line.item && typeof line.item === 'object' ? this.#item(line.item, line.type.slice(5)) : [];

      case 'turn.completed':
        return [this.#result({ usage: line.usage })];

      case 'turn.failed': {
        const said = typeof line.error?.message === 'string' ? line.error.message : (this.#error ?? '');
        return [this.#result({ error: explainCodex(said, { local: this.#local }) })];
      }

      case 'error': {
        const message = typeof line.message === 'string' ? line.message.trim() : '';
        if (message === '') return [];
        // what ends the turn follows as turn.failed; until then it is Codex trying again
        if (!/^Reconnecting\b/i.test(message)) this.#error = message;
        return [{ type: 'status', status: /^Reconnecting\b/i.test(message) ? 'reconnecting' : 'warning', message: message.slice(0, 500) }];
      }

      default:
        return [];
    }
  }

  #item(item, moment) {
    const id = typeof item.id === 'string' ? `codex_${this.#startedAt}_${item.id}` : `codex_${this.#startedAt}_${this.#shown.size}`;
    const done = moment === 'completed';
    const failed = item.status === 'failed' || item.status === 'declined';

    switch (item.type ?? item.item_type) {
      case 'agent_message':
      case 'assistant_message': {
        const text = typeof item.text === 'string' ? item.text.trim() : '';
        if (!done || text === '') return [];
        this.#answer = text;
        return [{ type: 'text', text }];
      }

      case 'reasoning': {
        const text = typeof item.text === 'string' ? item.text.trim() : '';
        return done && text !== '' ? [{ type: 'thinking', text: text.slice(0, 20000) }] : [];
      }

      case 'command_execution': {
        const events = this.#once(id, 'Bash', { command: unwrapCommand(item.command) });
        if (done) {
          const exit = Number.isFinite(item.exit_code) ? item.exit_code : null;
          events.push(toolResult(id, item.aggregated_output ?? item.output ?? '', failed || (exit !== null && exit !== 0)));
        }
        return events;
      }

      case 'file_change': {
        const changes = (Array.isArray(item.changes) ? item.changes : [])
          .filter((change) => change && typeof change.path === 'string')
          .map((change) => ({ path: this.#relative(change.path), kind: typeof change.kind === 'string' ? change.kind : 'update' }));
        const paths = changes.map((change) => change.path);
        const events = this.#once(id, changes.length === 1 && changes[0].kind === 'add' ? 'Write' : 'Edit', {
          file_path: paths.length > 3 ? `${paths.slice(0, 3).join(', ')} +${paths.length - 3}` : paths.join(', '),
          changes,
        });
        if (done) events.push(toolResult(id, changes.map((change) => `${KINDS[change.kind] ?? 'M'} ${change.path}`).join('\n'), failed));
        return events;
      }

      case 'mcp_tool_call': {
        const server = typeof item.server === 'string' ? item.server : 'server';
        const tool = typeof item.tool === 'string' ? item.tool : 'tool';
        const events = this.#once(id, `mcp__${server}__${tool}`, item.arguments && typeof item.arguments === 'object' ? item.arguments : {});
        if (done) {
          const error = item.error ? (typeof item.error === 'string' ? item.error : item.error.message) : null;
          const event = toolResult(id, error ?? mcpText(item.result), failed || Boolean(error));
          const images = mcpImages(item.result);
          if (images.length > 0) event.images = images;
          events.push(event);
        }
        return events;
      }

      case 'web_search': {
        const events = this.#once(id, 'WebSearch', { query: typeof item.query === 'string' ? item.query : '' });
        if (done) events.push(toolResult(id, '', failed));
        return events;
      }

      case 'todo_list': {
        const todos = (Array.isArray(item.items) ? item.items : [])
          .filter((todo) => todo && typeof todo.text === 'string')
          .map((todo) => ({ content: todo.text, status: todo.completed === true ? 'completed' : 'pending' }));
        // the list moves while the turn runs: each new state is a call of its own, as Claude Code's are
        const state = JSON.stringify(todos);
        if (todos.length === 0 || this.#todos === state) return [];
        this.#todos = state;
        const call = `${id}_${++this.#lists}`;
        return [
          { type: 'tool_use', id: call, name: 'TodoWrite', input: { todos } },
          toolResult(call, todos.map((todo) => `${todo.status === 'completed' ? '[x]' : '[ ]'} ${todo.content}`).join('\n'), false),
        ];
      }

      case 'error': {
        const message = typeof item.message === 'string' ? item.message.trim() : '';
        // an open model is not in Codex's own catalogue: it says so on every turn, and the profile already sets what matters
        if (message === '' || /^Model metadata for .* not found/i.test(message)) return [];
        return [{ type: 'status', status: 'warning', message: message.slice(0, 500) }];
      }

      default:
        return [];
    }
  }

  /** The call of a tool, the first time its item is seen. */
  #once(id, name, input) {
    if (this.#shown.has(id)) return [];
    this.#shown.add(id);

    return [{ type: 'tool_use', id, name, input }];
  }

  #relative(path) {
    if (!this.#cwd || !isAbsolute(path)) return path;
    const inside = relative(this.#cwd, path);

    return inside !== '' && !inside.startsWith('..') ? inside : path;
  }

  #result({ usage = null, error = null }) {
    const tokens = usage && typeof usage === 'object' ? {
      input_tokens: num(usage.input_tokens),
      output_tokens: num(usage.output_tokens),
      cache_read_input_tokens: num(usage.cached_input_tokens),
      cache_creation_input_tokens: num(usage.cache_write_input_tokens),
    } : null;

    return {
      type: 'result',
      subtype: error === null ? 'success' : 'error_during_execution',
      is_error: error !== null,
      result: error ?? this.#answer,
      session_id: null, // the session fills it in
      duration_ms: Date.now() - this.#startedAt,
      num_turns: null,
      total_cost_usd: null,
      usage: tokens,
      context_window: this.#contextWindow,
      stop_reason: null,
      woken: false,
      permission_denials: [],
    };
  }
}

const KINDS = { add: 'A', delete: 'D', update: 'M' };

function toolResult(id, content, isError) {
  return { type: 'tool_result', tool_use_id: id, content: String(content ?? '').slice(0, 20000), is_error: Boolean(isError) };
}

function num(value) {
  return Number.isFinite(value) ? value : 0;
}

/** A command as it was typed: Codex wraps it in the shell it runs it with. */
export function unwrapCommand(command) {
  const text = (Array.isArray(command) ? command.filter((part) => typeof part === 'string').join(' ') : String(command ?? '')).trim();
  const wrapped = /^(?:\/\S+\/)?(?:ba|z)?sh\s+-l?c\s+(["'])([\s\S]*)\1$/.exec(text);

  return wrapped ? wrapped[2] : text;
}

function mcpText(result) {
  if (result == null) return '';
  if (typeof result === 'string') return result;
  const content = Array.isArray(result.content) ? result.content : null;
  if (content) {
    return content.map((part) => (part?.type === 'text' ? part.text : part?.type === 'image' ? '[image]' : '')).filter((part) => part !== '').join('\n');
  }

  try {
    return JSON.stringify(result.structured_content ?? result);
  } catch {
    return '';
  }
}

const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

/** The pictures of an MCP result (a screenshot of the preview), as Studio keeps them. */
function mcpImages(result) {
  const images = [];
  for (const part of Array.isArray(result?.content) ? result.content : []) {
    const mediaType = String(part?.mimeType ?? part?.mime_type ?? '');
    if (part?.type !== 'image' || typeof part.data !== 'string' || part.data === '' || !IMAGE_TYPES.includes(mediaType)) continue;
    if (images.length >= 4) break;
    images.push(part.data.length > 4 * 1024 * 1024 ? { media_type: mediaType, data: null, omitted_bytes: Math.floor(part.data.length * 0.75) } : { media_type: mediaType, data: part.data });
  }

  return images;
}

// ------------------------------------------------------------------ errors --

/**
 * What Codex says when a turn fails, as a sentence the person can act on. The
 * rest keeps Codex's own words.
 */
const REASONS = [
  [/not logged in|not signed in|401 unauthorized|token (has )?(expired|been revoked)|could not be refreshed|invalid api key|incorrect api key/i,
    (local) => local
      ? 'The model server refused the request: it asks for a token, or the one Studio has is no longer valid. An administrator can check it in Administration → Local inference.'
      : 'Codex is not signed in, or its sign-in is no longer valid. Sign in again from Settings › Accounts, then resend the message.'],
  [/usage limit|rate limit|quota|too many requests|\b429\b/i,
    (local) => local
      ? 'The model server says its limit has been reached. Try again in a while, or switch the conversation to another agent in Model & mode.'
      : 'The usage limit of this ChatGPT plan or API key has been reached. Try again once it resets, or switch the conversation to another agent in Model & mode.'],
  [/already has an active writer/i,
    () => 'The turn before this one was still closing. Send the message again.'],
  [/no rollout found|no (session|thread|conversation) found/i,
    () => 'The previous session of this conversation is no longer on the server, so it could not be resumed. Send the message again: it starts from here.'],
  [/model .* not found|try pulling it first/i,
    (local) => local
      ? 'The model of this conversation is not installed on the server. Pick another in Model & mode, or ask an administrator to add it in Administration → Local inference.'
      : 'The selected model is not available for this account. Pick another model and resend the message.'],
  [/connection refused|error sending request|failed to connect|tcp connect error|dns error/i,
    (local) => local
      ? 'The local inference server is not answering. An administrator can check it in Administration → Local inference.'
      : 'Codex could not reach OpenAI. Try again in a moment.'],
  [/unexpected status 5\d\d|runner has unexpectedly stopped|out of memory|high demand/i,
    (local) => local
      ? 'The local model stopped while answering, most likely because the server ran out of memory for it. Pick a smaller model in Model & mode, or ask an administrator.'
      : 'OpenAI is having trouble answering right now. Try again in a moment.'],
  [/bubblewrap|user namespace|sandbox .*(failed|error|denied)/i,
    () => 'Codex could not start its sandbox on this server. An administrator can run the server update (Administration → System); until then, Autopilot works without it.'],
];

export function explainCodex(message, { local = false } = {}) {
  const said = String(message ?? '').trim();

  return codexReason(said, { local }) ?? (said !== '' ? said.slice(0, 1000) : 'The turn failed.');
}

/** The sentence for a failure Studio knows, or null: the caller then says it its own way. */
export function codexReason(message, { local = false } = {}) {
  const said = String(message ?? '');
  for (const [pattern, sentence] of REASONS) {
    if (pattern.test(said)) return sentence(local);
  }

  return null;
}

// ------------------------------------------------------------------ prompt --

/**
 * What Studio tells Codex at the start of a session: where it runs, what it can
 * look at, where the project keeps its skills. Codex reads AGENTS.md by itself.
 *
 * @param {{browser?: {url: string}|null, sandbox?: {branch: string|null, dir: string}|null}} context
 */
export function codexPrompt({ browser = null, sandbox = null, stack = null } = {}) {
  const lines = [
    'You are running inside Studio, a web app where the person follows this conversation, the preview of the app and its git changes.',
    'You cannot ask a question in the middle of a turn: when something is unclear, take the most reasonable reading, say what you assumed, and ask at the end of your answer if it matters.',
    ...stackLines(stack),
    'The skills of this project are folders with a SKILL.md (`.larapilot/skills` on Laravel, `.partitura/skills` on Symfony, `.claude/skills`, `.agents/skills`). When the person names one, read its SKILL.md first and follow it.',
  ];

  if (sandbox) {
    lines.push(
      `This conversation works in its own sandbox: a git worktree at ${sandbox.dir}${sandbox.branch ? ` on branch \`${sandbox.branch}\`` : ''}, with its own database and its own preview, apart from the person's main workspace.`,
      'Stay on this branch. Do not check out other branches here and do not touch the main workspace directory.',
    );
  }

  if (browser) {
    lines.push(
      `The app in your working directory is served at ${browser.url}. You have a browser for it: the \`${BROWSER_SERVER}\` MCP tools, already signed in.`,
      'After a change that shows in the UI, look at it before saying it is done: navigate to the page, take a screenshot (browser_take_screenshot) and check the console for errors. The person sees your screenshots in the chat.',
    );
  }

  return `<studio_context>\n${lines.join('\n')}\n</studio_context>`;
}
