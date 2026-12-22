import { chmodSync, rmSync, writeFileSync } from 'node:fs';
import { homedir, tmpdir } from 'node:os';
import { join } from 'node:path';
import { spawn } from 'node:child_process';
import { EventEmitter } from 'node:events';
import { NdjsonParser } from './ndjson.js';
import { normalize, stripAnsi } from './normalize.js';
import { LiveTools } from './live.js';
import { attachmentBlocks, attachmentsDir, attachmentsText, normalizeAttachments, removeAttachments } from './attachments.js';
import { CallbackPoster } from './callback.js';
import { BridgeError } from './errors.js';
import { BROWSER_READ_TOOLS, BROWSER_SERVER, browserServer, normalizeBrowser, removeBrowserFiles } from './browser.js';
import { studioAgents, studioPrompt, writeAgentsFile } from './agents.js';
import { normalizeStack } from './stack.js';
import { CURSOR_DIR, cursorArgs, cursorEnv, normalizeCursor } from './cursor.js';
import { CODEX_DIR, CodexEvents, codexArgs, codexEnv, codexHome, codexPrompt, codexReason, normalizeCodexKey, normalizeInference, removeCodexProfile, writeCodexProfile } from './codex.js';
import { expandSkillCommand } from './skills.js';

/**
 * One agent process per conversation.
 *
 * Claude Code is started with `-p` and stream-json on both ends; stdin stays open
 * so the next turn is one more line. Between turns the process idles for a
 * while, then is killed: the next turn starts a new process with `--resume`
 * and the session id the result carried.
 *
 * Cursor is print mode (`agent -p`): one process per turn, the prompt as an
 * argument, no stdin protocol and no permission question. Switching agent
 * starts that CLI fresh, because the other one's session cannot be resumed.
 *
 * Codex (`codex exec --json`) is one process per turn too, the prompt on its
 * stdin, on the person's ChatGPT plan or OpenAI key (`codex`) or, with no account
 * at all, on the models this server runs itself (`local`): see codex.js. Its
 * sandbox follows the conversation's mode; it does not ask Studio either.
 *
 * `--permission-prompt-tool stdio` makes Claude Code ask before a tool it may
 * not run outright; the question is forwarded to Studio as
 * `permission_request` and the turn waits for `answerPermission`.
 * Cursor does not ask Studio: its mode comes from the conversation.
 *
 * After a turn the CLI is asked what `/usage` shows (`get_usage`): the plan's
 * windows as percentages, read by Claude Code itself with its own credentials.
 * They reach Studio as `plan_usage`; an API key, or a CLI that does not know
 * the question, answers nothing worth forwarding.
 *
 * Between those lines Studio can also talk to the process that is running
 * (`control`): stop the turn without losing the session, change the permission
 * mode while the agent works, hand it one more message to read at its next step
 * (`steer`), stop one subagent, ask what fills the context, put the files back as
 * they were before a message (`rewind`, from Claude Code's own checkpoints).
 *
 * Studio may also hand over, per turn, a preview to look at (`browser`: the
 * agent gets a headless browser signed in to it, see browser.js) and a sandbox
 * (`sandbox`: the conversation runs in that git worktree, see sandboxes.js).
 */
export class Session extends EventEmitter {
  key;
  state = 'idle'; // idle | running | waiting_permission
  sessionId = null;
  #config;
  #process = null;
  #leaving = null; // the process this session let go, until it has really exited
  #parser = null;
  #poster = null;
  #pending = new Map(); // request_id -> { tool_name, input }
  /** Background tasks (subagents, commands) started and not finished yet: task id -> the call that started it. */
  #background = new Map();
  #idleTimer = null;
  #spawn;
  #log;
  #sandboxes;
  #turn = null; // { agent, cursorDir, codexDir, inference, permission_mode, model, effort, auth, account, apiKey, claudeDir, mcp, browser, sandbox, cwd }
  #codex = null; // Codex's lines into Studio's events, for the turns of this conversation
  #codexHome = null; // where this conversation's Codex profile was last written
  /** Sessions Codex could not resume: Studio may still name one, and it must not be tried again. */
  #lost = new Set();
  #stderr = ''; // the tail of what the current process said outside stream-json
  #fetch;
  #heard = 0; // when the current process last said a line
  #modelWatch = null; // the timer that asks the local agent's model server about its model
  #usageAskedAt = 0;
  /** Questions to the running CLI still without an answer: request_id -> { resolve, reject, timer }. */
  #asked = new Map();
  #askedCount = 0;
  #live = new LiveTools(); // the tool call being written, for the chat
  #model = null; // the model the CLI said it runs
  #context = null; // tokens in the conversation's context, as of the last answer
  #stopping = null; // the timer of an interrupt the CLI has not acted on yet

  constructor(key, config, { spawn: spawnImpl = spawn, log = () => {}, sandboxes = null, fetch: fetchImpl = globalThis.fetch } = {}) {
    super();
    this.key = String(key);
    this.#config = config;
    this.#spawn = spawnImpl;
    this.#fetch = fetchImpl;
    this.#sandboxes = sandboxes;
    this.#log = (message) => log(`[${this.key}] ${message}`);
  }

  /** The directory this conversation's Claude Code runs in. */
  get cwd() {
    return this.#turn?.cwd ?? this.#config.workspaceDir;
  }

  snapshot() {
    return {
      key: this.key,
      state: this.state,
      session_id: this.sessionId,
      alive: this.#process !== null,
      pending_permissions: [...this.#pending.keys()],
      // subagents and commands still at work: a session "idle" with some of these is not done
      background: this.#background.size,
    };
  }

  /**
   * The process of the next turn, started before it is written (the person opened the chat or
   * began typing), so Enter does not wait for the CLI to boot, resume and connect its MCP servers.
   * The same process serves the turn when nothing changed meanwhile; unused, it ends like any idle one.
   */
  warm(turn) {
    if (this.#process && this.state !== 'idle') return this.snapshot();
    const started = this.#prepare(turn);
    // no process to start yet for the local agent, but the server can put the model in memory meanwhile
    if (this.#turn?.agent === 'local') preloadModel(this.#turn.inference, this.#turn.model, this.#log);
    // ready and waiting: it ends after the idle time unless a turn comes
    this.#armIdleTimer();
    return { ...this.snapshot(), warmed: started };
  }

  /** Check a turn's settings and have a process for them: true when one had to be started. */
  #prepare(turn) {
    if (!turn || typeof turn !== 'object') throw new BridgeError(422, 'a turn is required');
    if (!turn.callback || !turn.callback.url || !turn.callback.token) {
      throw new BridgeError(422, 'callback.url and callback.token are required');
    }
    if (turn.permission_mode && !MODES.includes(turn.permission_mode)) {
      throw new BridgeError(422, 'unknown permission_mode');
    }
    if (turn.effort && !['low', 'medium', 'high', 'xhigh', 'max'].includes(turn.effort)) {
      throw new BridgeError(422, 'unknown effort');
    }
    if (turn.auth != null && !['subscription', 'api_key'].includes(turn.auth)) {
      throw new BridgeError(422, 'unknown auth');
    }
    const agent = turn.agent == null || turn.agent === 'claude' ? 'claude' : turn.agent;
    const mode = turn.permission_mode || 'default';
    if (!AGENTS.includes(agent)) throw new BridgeError(422, 'unknown agent');
    let cursorDir = null;
    if (agent === 'cursor' && turn.cursor_dir != null && turn.cursor_dir !== '') {
      if (typeof turn.cursor_dir !== 'string' || !CURSOR_DIR.test(turn.cursor_dir)) {
        throw new BridgeError(422, 'invalid cursor_dir');
      }
      cursorDir = turn.cursor_dir;
    }
    let codexDir = null;
    if (agent === 'codex' && turn.codex_dir != null && turn.codex_dir !== '') {
      if (typeof turn.codex_dir !== 'string' || !CODEX_DIR.test(turn.codex_dir)) {
        throw new BridgeError(422, 'invalid codex_dir');
      }
      codexDir = turn.codex_dir;
    }
    // the local agent runs on this server's own inference: where it answers comes with the turn
    const inference = agent === 'local' ? normalizeInference(turn.inference) : null;
    if (agent === 'local' && (typeof turn.model !== 'string' || turn.model === '')) throw new BridgeError(422, 'the local agent needs a model');
    // an OpenAI key is Codex's alone; Claude's own shape is checked below
    const account = agent === 'codex' || agent === 'local'
      ? { account: normalizeAccount({ account: turn.account }).account, apiKey: agent === 'codex' ? normalizeCodexKey(turn.api_key) : null, claudeDir: null }
      : normalizeAccount(turn);
    const allowed = normalizeAllowedTools(turn.allowed_tools);
    // One turn at a time: the CLI would queue a second message and Studio would lose
    // track of which answer belongs to what. Interrupt first.
    if (this.#process && this.state !== 'idle') {
      throw new BridgeError(409, 'a turn is still running in this conversation: interrupt it first');
    }
    const mcp = normalizeMcpServers(turn.mcp_servers);
    // no browser on this server: the turn goes on without one rather than failing
    const browser = this.#config.browserCmd ? normalizeBrowser(turn.browser) : null;
    const sandbox = this.#sandbox(turn.sandbox);
    // what the project is made with: a sentence of context, never a reason to start the agent again
    const stack = turn.stack ? normalizeStack(turn.stack) : null;

    this.#clearIdleTimer();

    // A new callback target or a changed mode/model means a fresh process.
    const sameTarget = this.#poster && this.#turn
      && (this.#turn.agent ?? 'claude') === agent
      && (this.#turn.cursorDir ?? null) === cursorDir
      && (this.#turn.codexDir ?? null) === codexDir
      && (this.#turn.inference?.url ?? null) === (inference?.url ?? null)
      && (this.#turn.inference?.contextWindow ?? null) === (inference?.contextWindow ?? null)
      && (this.#turn.inference?.token ?? null) === (inference?.token ?? null)
      && this.#turn.permission_mode === mode
      // a mode changed while it ran leaves the browser's rules as the process was started with
      && (!browser || browserFree(this.#turn.launched) === browserFree(mode))
      && this.#turn.model === (turn.model || null)
      && this.#turn.effort === (turn.effort || null)
      && this.#turn.auth === (turn.auth ?? undefined)
      && this.#turn.account === account.account
      && this.#turn.apiKey === account.apiKey
      && this.#turn.claudeDir === account.claudeDir
      && this.#turn.mcp === mcp.key
      && (this.#turn.browser?.url ?? null) === (browser?.url ?? null)
      && this.#turn.cwd === sandbox.cwd
      && this.#turn.allowed.join('\n') === allowed.join('\n');

    // a fresh pass for the browser on every turn: the process reads it when it next opens the browser
    if (browser) browserServer(this.key, browser, this.#config);

    if (!this.#process || !sameTarget) {
      this.#stopProcess();
      // The other CLI cannot resume this session. PHP clears the id when the person switches.
      const previous = this.#turn?.agent ?? 'claude';
      if (previous !== agent) this.sessionId = turn.session_id || null;
      else if (turn.session_id) this.sessionId = turn.session_id;
      // a session Codex has already said it cannot find is not asked for again
      if (this.sessionId && this.#lost.has(this.sessionId)) this.sessionId = null;
      this.#turn = { agent, cursorDir, codexDir, inference, permission_mode: mode, launched: mode, model: turn.model || null, effort: turn.effort || null, auth: turn.auth ?? undefined, ...account, mcp: mcp.key, mcpServers: mcp.servers, browser, sandbox: sandbox.info, cwd: sandbox.cwd, stack, allowed };
      this.#poster = new CallbackPoster({
        url: turn.callback.url,
        token: turn.callback.token,
        conversation: this.key,
        flushInterval: this.#config.flushInterval,
        log: this.#log,
      });
      // Cursor's and Codex's prompt is the turn's text, which warm does not have yet.
      if (agent !== 'claude') return false;
      this.#start();
      return true;
    }
    return false;
  }

  /**
   * `uuid` is Studio's name for the message: Claude Code files its checkpoints under it (see rewind).
   * `attachments` are files Studio put on this machine first (see attachments.js), by name: Claude is
   * shown the pictures, every agent is told where the files are.
   *
   * @param {{text: string, uuid?: string|null, attachments?: string[], session_id?: string|null, permission_mode?: string, model?: string|null, effort?: string|null, callback: {url: string, token: string}}} turn
   */
  sendTurn(turn) {
    const attachments = this.#message(turn);
    this.#prepare(turn);

    this.state = 'running';
    if (this.#turn.agent === 'cursor') this.#startCursor(attachmentsText(turn.text, attachments));
    else if (this.#turn.agent === 'codex' || this.#turn.agent === 'local') this.#startCodex(attachmentsText(turn.text, attachments), attachments);
    else this.#writeMessage(turn, attachments);
    this.emit('turn', turn.text);

    return this.snapshot();
  }

  /** The text and the files of a message, checked: the files as they are on disk. */
  #message(turn) {
    if (!turn || typeof turn.text !== 'string') throw new BridgeError(422, 'text is required');
    const attachments = normalizeAttachments(turn.attachments, attachmentsDir(this.#home(), this.key));
    if (turn.text.trim() === '' && attachments.length === 0) throw new BridgeError(422, 'text is required');
    if (turn.uuid != null && (typeof turn.uuid !== 'string' || !UUID.test(turn.uuid))) throw new BridgeError(422, 'invalid uuid');

    return attachments;
  }

  #writeMessage({ text, uuid = null }, attachments, extra = {}) {
    this.#write({
      type: 'user',
      ...(uuid ? { uuid } : {}),
      ...extra,
      message: { role: 'user', content: attachments.length > 0 ? attachmentBlocks(text, attachments) : [{ type: 'text', text }] },
    });
  }

  /**
   * One more message for the turn that runs: Claude Code reads it at its next step (between two
   * tools), without stopping. Only Claude takes one; for the others Studio keeps it for later.
   */
  steer(turn) {
    const attachments = this.#message(turn);
    if (!this.#process || this.state === 'idle' || this.#stopping) throw new BridgeError(409, 'no turn is running');
    if (this.#turn?.agent !== 'claude') throw new BridgeError(422, 'this agent takes one message at a time');
    this.#writeMessage(turn, attachments, { priority: 'next' });

    return this.snapshot();
  }

  /**
   * The permission mode, changed on the process that is running: the next tool already asks, or no
   * longer asks. `applied` false means the next turn takes it instead: another agent, no process, a
   * mode the CLI wants from its start, or plan mode on a process started with rules that let tools run.
   */
  async setMode(mode) {
    if (!MODES.includes(mode)) throw new BridgeError(422, 'unknown permission_mode');
    const turn = this.#turn;
    if (!this.#process || turn?.agent !== 'claude') return { ...this.snapshot(), applied: false };
    if (turn.permission_mode === mode) return { ...this.snapshot(), applied: true };
    if (turn.launched === 'plan' || mode === 'bypassPermissions' || (mode === 'plan' && turn.allowed.length > 0)) return { ...this.snapshot(), applied: false };
    try {
      await this.control({ subtype: 'set_permission_mode', mode });
      if (this.#turn === turn) turn.permission_mode = mode;

      return { ...this.snapshot(), applied: true };
    } catch (error) {
      this.#log(`mode ${mode} not applied: ${error.message}`);

      return { ...this.snapshot(), applied: false };
    }
  }

  /** What fills the conversation's context, by kind, as `/context` shows it. */
  async context() {
    if (!this.#process || this.#turn?.agent !== 'claude') throw new BridgeError(409, 'Claude Code is not running for this conversation: it says what fills the context once it has started.');
    const usage = await this.control({ subtype: 'get_context_usage', detail: 'summary' });

    return {
      model: usage.model ?? null,
      total: usage.totalTokens ?? null,
      max: usage.maxTokens ?? usage.rawMaxTokens ?? null,
      categories: (Array.isArray(usage.categories) ? usage.categories : [])
        .filter((row) => row && typeof row.name === 'string')
        .map((row) => ({ id: row.id ?? null, name: row.name, tokens: Number(row.tokens) || 0, kind: row.kind ?? (row.isDeferred ? 'deferred' : 'used') })),
      memory: (Array.isArray(usage.memoryFiles) ? usage.memoryFiles : []).map((file) => ({ path: String(file?.path ?? ''), tokens: Number(file?.tokens) || 0 })),
    };
  }

  /** Stop one subagent or background command; the turn, and the others, go on. */
  async stopTask(taskId) {
    if (!this.#process || this.#turn?.agent !== 'claude' || !this.#background.has(taskId)) throw new BridgeError(404, 'this task is not running');
    await this.control({ subtype: 'stop_task', task_id: taskId });

    return this.snapshot();
  }

  /**
   * The files as they were before one of the person's messages: what the agent's own edits changed
   * since goes back (not what its commands did). With `dry_run` it only says which files, and how
   * much. The process is started on the turn's settings when it is not there: the checkpoints are
   * kept with the session.
   */
  async rewind({ turn, message_uuid: uuid, dry_run: dryRun = false }) {
    if (typeof uuid !== 'string' || !UUID.test(uuid)) throw new BridgeError(422, 'message_uuid is required');
    if (this.state !== 'idle') throw new BridgeError(409, 'the agent is working: stop it first');
    this.#prepare(turn);
    this.#armIdleTimer();
    if (this.#turn.agent !== 'claude') throw new BridgeError(422, 'only Claude Code keeps checkpoints of the files');
    const answer = await this.control({ subtype: 'rewind_files', user_message_id: uuid, dry_run: dryRun === true }, { timeout: 60_000 });
    if (answer.canRewind === false) throw new BridgeError(409, answer.error || 'There is no checkpoint of the files for this message.');
    const cwd = this.cwd;

    return {
      files: (Array.isArray(answer.filesChanged) ? answer.filesChanged : []).map((file) => (String(file).startsWith(`${cwd}/`) ? String(file).slice(cwd.length + 1) : String(file))),
      insertions: Number(answer.insertions) || 0,
      deletions: Number(answer.deletions) || 0,
      done: dryRun !== true,
    };
  }

  /** A question to the CLI that is running, and its answer. */
  control(request, { timeout = 15_000 } = {}) {
    if (!this.#process) return Promise.reject(new BridgeError(409, 'no running process'));
    const id = `studio_${++this.#askedCount}`;

    return new Promise((resolve, reject) => {
      const timer = setTimeout(() => {
        this.#asked.delete(id);
        reject(new BridgeError(504, `Claude Code did not answer (${request.subtype})`));
      }, timeout);
      timer.unref?.();
      this.#asked.set(id, { resolve, reject, timer });
      this.#write({ type: 'control_request', request_id: id, request });
    });
  }

  #answered(response) {
    const asked = this.#asked.get(response?.request_id);
    if (!asked) return;
    this.#asked.delete(response.request_id);
    clearTimeout(asked.timer);
    if (response.subtype === 'success') asked.resolve(response.response ?? {});
    else asked.reject(new BridgeError(409, String(response.error ?? 'refused').slice(0, 500)));
  }

  /** The process is gone: nobody will answer what was asked. */
  #dropAsked() {
    for (const { reject, timer } of this.#asked.values()) {
      clearTimeout(timer);
      reject(new BridgeError(410, 'Claude Code stopped before it answered'));
    }
    this.#asked.clear();
  }

  #home() {
    return this.#config.home || process.env.HOME || homedir();
  }

  /**
   * @param {Record<string, string>|null} answers AskUserQuestion: question text → the chosen label(s), comma
   *   separated, or the person's own words. Without them the CLI tells the agent "the user did not answer".
   * @param {string|null} mode a plan approved (ExitPlanMode): the mode its work runs in, from this moment
   */
  answerPermission(requestId, behavior, message = null, answers = null, rules = null, mode = null) {
    const pending = this.#pending.get(requestId);
    if (!pending && !this.#process) {
      throw new BridgeError(410, 'Claude Code was restarted since it asked, so this answer has nowhere to go: write it as a message instead.');
    }
    if (!pending) throw new BridgeError(404, `no pending permission ${requestId}`);
    if (behavior !== 'allow' && behavior !== 'deny') throw new BridgeError(422, 'behavior must be allow or deny');
    if (answers !== null && (typeof answers !== 'object' || Array.isArray(answers) || Object.values(answers).some((a) => typeof a !== 'string'))) {
      throw new BridgeError(422, 'answers must map each question to a string');
    }

    // "Always allow": the rules apply to the rest of this process at once; Studio keeps them and
    // hands them over as --allowedTools to every later process
    const always = normalizeAllowedTools(rules).map(ruleValue);
    if (mode !== null && !MODES.includes(mode)) throw new BridgeError(422, 'unknown permission_mode');
    const updates = [];
    if (mode !== null && behavior === 'allow') {
      updates.push({ type: 'setMode', mode, destination: 'session' });
      // plan mode started without the rules that let tools run: the work after it has them again
      if (this.#turn?.launched === 'plan') always.push(...this.#turn.allowed.map(ruleValue));
      if (this.#turn) this.#turn.permission_mode = this.#turn.launched = mode;
    }
    if (always.length) updates.push({ type: 'addRules', rules: always, behavior: 'allow', destination: 'session' });
    const response = behavior === 'allow'
      ? {
        behavior: 'allow',
        updatedInput: answers ? { ...pending.input, answers } : pending.input,
        ...(updates.length ? { updatedPermissions: updates } : {}),
      }
      : { behavior: 'deny', message: message || 'The person declined this action.', interrupt: false };

    this.#write({ type: 'control_response', response: { request_id: requestId, subtype: 'success', response } });
    this.#pending.delete(requestId);

    if (this.#pending.size === 0) this.state = 'running';
    this.#emitEvents([{ type: 'permission_resolved', request_id: requestId, behavior }]);

    return this.snapshot();
  }

  /**
   * Stop the turn. `interrupted` says whether one was running: when true, its error and result
   * follow on the callback and Studio starts the next message from there; when false, no event
   * comes and Studio frees the conversation itself.
   *
   * Claude Code is asked to stop, as Esc does in a terminal: what it had written so far is kept, the
   * session goes on in the same process, and the next message does not wait for a new one to start.
   * One that does not stop within INTERRUPT_GRACE_MS, asked twice, or that is another agent, is killed.
   */
  interrupt() {
    if (!this.#process) {
      // a session left waiting by a process that is gone: free it, so the next turn is taken
      this.state = 'idle';
      this.#pending.clear();
      return { ...this.snapshot(), interrupted: false };
    }
    const wasBusy = this.state !== 'idle';
    if (this.#turn?.agent === 'claude' && !this.#stopping && (wasBusy || this.#background.size > 0)) {
      this.#askToStop(wasBusy);
      return { ...this.snapshot(), interrupted: wasBusy };
    }
    this.#kill(wasBusy);
    return { ...this.snapshot(), interrupted: wasBusy };
  }

  #askToStop(wasBusy) {
    const child = this.#process;
    this.#stopping = setTimeout(() => {
      this.#stopping = null;
      if (this.#process !== child) return;
      this.#log('the interrupt had no effect: ending the process');
      this.#kill(this.state !== 'idle');
    }, this.#config.interruptGrace ?? INTERRUPT_GRACE_MS);
    this.#stopping.unref?.();
    this.control({ subtype: 'interrupt' }).then(() => {
      // only background work was running: it is stopped, and no result will come
      if (!wasBusy) this.#stopped();
    }).catch((error) => {
      // a CLI that does not know the question: the old way
      if (this.#process === child && this.#stopping) {
        this.#log(`interrupt refused (${error.message}): ending the process`);
        this.#kill(this.state !== 'idle');
      }
    });
  }

  #stopped() {
    if (this.#stopping) clearTimeout(this.#stopping);
    this.#stopping = null;
  }

  #kill(wasBusy) {
    this.#stopProcess();
    if (wasBusy) {
      this.#emitEvents([
        { type: 'error', code: 'interrupted', message: 'Stopped on request.' },
        { type: 'result', subtype: 'interrupted', is_error: false, result: '', session_id: this.sessionId },
      ]);
    }
    this.state = 'idle';
    this.#pending.clear();
  }

  async close() {
    this.#clearIdleTimer();
    this.#stopProcess();
    removeBrowserFiles(this.key);
    removeCodexProfile(this.key, this.#codexHome);
    // a Studio that does not answer must not keep the bridge from stopping
    if (this.#poster) await this.#poster.drain({ within: 5000 });
  }

  /** The conversation was deleted: its files go with it. */
  async forget() {
    await this.close();
    removeAttachments(this.#home(), this.key);
  }

  /** Where this turn runs: the workspace, or the sandbox Studio named (it must exist). */
  #sandbox(name) {
    if (name === undefined || name === null || name === '') return { cwd: this.#config.workspaceDir, info: null };
    if (!this.#sandboxes) throw new BridgeError(422, 'this bridge has no sandboxes');
    let dir;
    try {
      dir = this.#sandboxes.resolve(name);
    } catch (error) {
      throw new BridgeError(error.status === 404 ? 409 : 422, error.message);
    }
    return { cwd: dir, info: { name: String(name), dir, branch: this.#sandboxes.branchOf(name) } };
  }

  // ---------------------------------------------------------------- process

  /**
   * Studio's MCP servers go to Claude Code in a file only this user can read:
   * a bearer token on the command line would show in the process list.
   */
  #writeMcpConfig() {
    const file = join(tmpdir(), `studio-mcp-${this.key.replace(/[^A-Za-z0-9_-]/g, '_')}.json`);
    const servers = { ...(this.#turn.mcpServers ?? {}) };
    // Studio's own browser: a project server of the same name gives way to it
    if (this.#turn.browser) servers[BROWSER_SERVER] = browserServer(this.key, this.#turn.browser, this.#config);
    if (Object.keys(servers).length === 0) {
      rmSync(file, { force: true });
      return null;
    }
    writeFileSync(file, JSON.stringify({ mcpServers: servers }), { mode: 0o600 });
    chmodSync(file, 0o600);
    return file;
  }

  #start() {
    const args = [
      '-p',
      '--output-format', 'stream-json',
      '--input-format', 'stream-json',
      '--include-partial-messages',
      '--verbose',
      '--permission-mode', this.#turn.permission_mode,
      '--permission-prompt-tool', 'stdio',
    ];
    if (this.#turn.model) args.push('--model', this.#turn.model);
    if (this.#turn.effort) args.push('--effort', this.#turn.effort);
    if (this.sessionId) args.push('--resume', this.sessionId);
    const mcpFile = this.#writeMcpConfig();
    if (mcpFile) args.push('--mcp-config', mcpFile);
    if (this.#config.studioAgents !== false) {
      const context = { browser: this.#turn.browser, sandbox: this.#turn.sandbox, stack: this.#turn.stack };
      args.push('--agents', writeAgentsFile(this.key, studioAgents(context)));
      args.push('--append-system-prompt', studioPrompt(context));
    }
    // Looking at the preview never asks, in any mode; acting in it (clicks, forms) is part of the work in
    // the modes that let edits run, and asks like any other tool in the others.
    const allowedTools = [...this.#turn.allowed];
    if (this.#turn.browser) {
      allowedTools.push(...(browserFree(this.#turn.permission_mode) ? [`mcp__${BROWSER_SERVER}`] : BROWSER_READ_TOOLS));
    }
    // what Studio lets run without asking (the role's list, the person's "Always allow"): one
    // argument per rule, since a rule may hold a comma; plan mode still changes nothing
    if (allowedTools.length && this.#turn.permission_mode !== 'plan') args.push('--allowedTools', ...allowedTools);
    // what the person attached is outside the repository: the agent may read it without asking
    args.push('--add-dir', attachmentsDir(this.#home(), this.key, { create: true }));

    this.#log(`spawn ${this.#config.claudeBin} ${args.filter((arg) => !arg.includes('\n')).join(' ')}`);

    const child = this.#spawn(this.#config.claudeBin, args, {
      cwd: this.#turn.cwd ?? this.#config.workspaceDir,
      env: claudeEnv(process.env, this.#turn.auth, { apiKey: this.#turn.apiKey, claudeDir: this.#turn.claudeDir }),
      stdio: ['pipe', 'pipe', 'pipe'],
    });

    this.#watch(child);
  }

  /** Cursor's print mode: the prompt is an argument, and the process ends with the turn. */
  #startCursor(text) {
    const bin = this.#config.cursorBin || 'agent';
    const args = cursorArgs({
      text,
      sessionId: this.sessionId,
      permissionMode: this.#turn.permission_mode,
      model: this.#turn.model,
    });
    this.#log(`spawn ${bin} ${args.slice(0, -1).join(' ')}`);

    const child = this.#spawn(bin, args, {
      cwd: this.#turn.cwd ?? this.#config.workspaceDir,
      env: cursorEnv(process.env, { cursorDir: this.#turn.cursorDir }),
      stdio: ['pipe', 'pipe', 'pipe'],
    });

    this.#watch(child);
    try { child.stdin.end(); } catch {}
  }

  /**
   * Codex's exec mode, for the person's ChatGPT plan or key and for the local agent: the
   * conversation's profile is written, then one process takes the prompt on stdin and ends
   * with the turn. A slash command of the project becomes the instruction to follow that skill.
   */
  #startCodex(text, attachments = []) {
    const leaving = this.#leaving;
    if (!leaving) return this.#spawnCodex(text, attachments);

    // the process of the turn before (interrupted, or replaced) has not exited yet: it still holds the session
    const turn = this.#turn;
    leaving.then(() => {
      // interrupted while it waited, or another turn took its place
      if (this.#turn !== turn || this.state !== 'running' || this.#process) return;
      try {
        this.#spawnCodex(text, attachments);
      } catch (error) {
        const message = error?.message ?? String(error);
        this.state = 'idle';
        this.#emitEvents([
          { type: 'error', code: 'process_exit', message },
          { type: 'result', subtype: 'error_during_execution', is_error: true, result: message, session_id: this.sessionId },
        ]);
      }
    });
  }

  #spawnCodex(text, attachments = []) {
    const turn = this.#turn;
    const local = turn.agent === 'local';
    const bin = this.#config.codexBin || 'codex';
    const cwd = turn.cwd ?? this.#config.workspaceDir;
    const home = this.#config.home || process.env.HOME || homedir();
    const dir = codexHome({ codexDir: turn.codexDir, home, local });
    if (!dir) throw new BridgeError(422, 'this account has no place in the workspace');

    const servers = { ...(turn.mcpServers ?? {}) };
    // no browser for the local agent: its thirty tools are thousands of words a model on this server reads
    // before the person's own, and a small one calls them when nothing asked for a browser
    const browser = turn.browser && !local ? browserServer(this.key, turn.browser, this.#config) : null;
    const profile = writeCodexProfile(this.key, { dir, local, mode: turn.permission_mode, cwd, home, inference: turn.inference, mcpServers: servers, browser });
    this.#codexHome = dir;

    const args = codexArgs({ sessionId: this.sessionId, permissionMode: turn.permission_mode, model: turn.model, effort: turn.effort, profile, local, images: attachments.filter((file) => file.image).map((file) => file.path) });
    this.#log(`spawn ${bin} ${args.join(' ')}`);

    this.#codex = new CodexEvents({ cwd, local, contextWindow: turn.inference?.contextWindow ?? null });

    const child = this.#spawn(bin, args, {
      cwd,
      env: codexEnv(process.env, { codexDir: turn.codexDir, home, apiKey: turn.apiKey, local, inferenceToken: turn.inference?.token ?? null }),
      stdio: ['pipe', 'pipe', 'pipe'],
    });
    this.#watch(child);
    if (local) this.#watchModelServer(child, turn);

    // what Studio adds goes with the first message of a session; a resumed one already has it
    const first = !this.sessionId;
    expandSkillCommand(text, cwd).catch(() => text).then((prompt) => {
      if (this.#process !== child) return;
      const context = first && this.#config.studioAgents !== false ? `${codexPrompt({ browser: turn.browser, sandbox: turn.sandbox, stack: turn.stack })}\n\n` : '';
      try { child.stdin.end(context + prompt); } catch {}
    });
  }

  /**
   * The local agent's model server, while its answer is awaited. Codex says nothing until the
   * model's first words and waits half an hour for them (a model on a processor can take
   * minutes), so a server that never got the model into memory looked like an agent at work.
   * While Codex is quiet the server is asked what it has in memory (modelState): a model still
   * on its way is said in the chat, and one that does not arrive within localLoadTimeout ends
   * the turn with the reason. A model in memory is left to work for as long as it takes, and so
   * is a server that does not speak Ollama's API, of which nothing can be known.
   */
  #watchModelServer(child, turn) {
    const every = this.#config.localProbeInterval ?? 15000;
    const limit = (this.#config.localLoadTimeout ?? 300) * 1000;
    if (!(every > 0) || typeof this.#fetch !== 'function' || !turn.inference) return;

    this.#heard = Date.now();
    let since = null; // when this wait began, once the model was seen missing
    let said = false; // the chat shows a notice
    let asking = false;
    const clear = () => {
      since = null;
      if (said) this.#emitEvents([{ type: 'status', status: 'model_server', message: '' }]);
      said = false;
    };

    const timer = setInterval(async () => {
      if (this.#process !== child) return clearInterval(timer);
      if (asking) return;
      // Codex is speaking: the model answers
      if (Date.now() - this.#heard < every) return clear();

      asking = true;
      const state = await modelState(turn.inference, turn.model, this.#fetch);
      asking = false;
      if (this.#process !== child) return;
      if (state === 'loaded' || state === 'unknown' || Date.now() - this.#heard < every) return clear();

      since ??= this.#heard;
      const waited = Date.now() - since;
      if (limit > 0 && waited >= limit) {
        this.#giveUp(state === 'silent'
          ? `The model server has not answered for ${duration(waited)}, so the turn was given up. An administrator can check it in Administration → Local inference.`
          : `The model server did not get ${turn.model} into memory in ${duration(waited)}, so the turn was given up: most likely it has no memory free for the model right now. Check the server, or pick a smaller model in Model & mode. If the server was only slow, send the message again.`);
        return;
      }
      said = true;
      this.#emitEvents([{
        type: 'status',
        status: 'model_server',
        message: state === 'silent'
          ? `The model server is not answering (${duration(waited)}).`
          : `The model server is still getting ${turn.model} into memory (${duration(waited)}).`,
      }]);
    }, every);
    // a watch never keeps the bridge from stopping
    timer.unref?.();
    this.#modelWatch = timer;
  }

  #unwatchModelServer() {
    if (this.#modelWatch) clearInterval(this.#modelWatch);
    this.#modelWatch = null;
  }

  /** End the turn from here, with the reason: what its process would have said never came. */
  #giveUp(message) {
    const wasBusy = this.state !== 'idle';
    this.#stopProcess();
    if (!wasBusy) return;
    this.#log(`gave the turn up: ${message}`);
    this.#emitEvents([
      { type: 'error', code: 'model_server', message },
      { type: 'result', subtype: 'error_during_execution', is_error: true, result: message, session_id: this.sessionId },
    ]);
  }

  #watch(child) {
    this.#process = child;
    this.#stderr = '';
    const parser = new NdjsonParser(
      (line) => this.#onLine(line),
      (text) => {
        this.#log(`malformed line skipped (${text.length} bytes)`);
        this.#keepStderr(text + '\n');
      },
    );
    this.#parser = parser;

    child.stdout.setEncoding('utf8');
    // a process this session let go (idle, interrupted, replaced) may still flush a last line, an
    // answer to the usage question for one: it belongs to no turn any more, not to the next process's
    child.stdout.on('data', (chunk) => {
      if (this.#process === child) parser.push(chunk);
    });
    child.stderr.setEncoding('utf8');
    child.stderr.on('data', (chunk) => {
      this.#log(`stderr: ${chunk.trim().slice(0, 500)}`);
      this.#keepStderr(chunk);
    });
    // a line written as the CLI exits (the usage question after a result) must not take the bridge down
    child.stdin.on('error', (error) => this.#log(`stdin: ${error.message}`));
    child.on('error', (error) => this.#onExit(null, null, error));
    child.on('close', (code, signal) => this.#onExit(code, signal, null));
  }

  #keepStderr(text) {
    this.#stderr = (this.#stderr + text).slice(-STDERR_TAIL);
  }

  #stopProcess() {
    this.#clearIdleTimer();
    this.#unwatchModelServer();
    this.#stopped();
    this.#dropAsked();
    // no process, no turn: nothing runs and nothing waits for an answer any more
    this.state = 'idle';
    this.#pending.clear();
    this.#endBackground();
    const child = this.#process;
    if (!child) return;
    this.#process = null;
    this.#parser = null;
    child.removeAllListeners('close');
    child.removeAllListeners('error');
    child.on('error', () => {});
    // Until it has exited it still holds its session: Codex lets one writer into a thread, and a
    // turn started meanwhile failed on "thread … already has an active writer". The next process
    // waits for this one (#startCodex); one that will not leave is killed.
    const gone = new Promise((resolve) => {
      if (child.exitCode !== null || child.signalCode !== null) return resolve();
      const kill = setTimeout(() => { try { child.kill('SIGKILL'); } catch {} }, LEAVE_GRACE_MS);
      // a process that never reports back must not hold the conversation for ever
      const giveUp = setTimeout(resolve, LEAVE_GRACE_MS * 2);
      const left = () => { clearTimeout(kill); clearTimeout(giveUp); resolve(); };
      child.once('exit', left);
      child.once('close', left);
    });
    this.#leaving = gone;
    gone.then(() => { if (this.#leaving === gone) this.#leaving = null; });
    try { child.stdin.end(); } catch {}
    try { child.kill('SIGTERM'); } catch {}
  }

  #write(object) {
    if (!this.#process) throw new BridgeError(409, 'no running process');
    this.#process.stdin.write(JSON.stringify(object) + '\n');
  }

  #onLine(line) {
    this.#heard = Date.now();
    // the CLI is at work on its own (a background task finished and it writes the rest): the idle time
    // counts from its last word, not from the end of the person's turn
    if (this.state === 'idle' && this.#idleTimer) this.#armIdleTimer();

    if (line.type === 'control_request') {
      this.#onControlRequest(line);
      return;
    }

    if (line.type === 'control_response') {
      this.#answered(line.response);
      return;
    }

    // the CLI takes a question back (the turn was interrupted, a hook decided): its card goes
    if (line.type === 'control_cancel_request') {
      if (!this.#pending.delete(line.request_id)) return;
      if (this.#pending.size === 0 && this.state === 'waiting_permission') this.state = 'running';
      this.#emitEvents([{ type: 'permission_resolved', request_id: line.request_id, behavior: 'deny', cancelled: true }]);
      return;
    }

    const agent = this.#turn?.agent ?? 'claude';
    const events = agent === 'cursor' ? normalizeCursor(line) : (agent === 'codex' || agent === 'local') ? this.#codex.normalize(line) : normalize(line);
    if (agent === 'claude') {
      events.push(...this.#live.read(line));
      this.#measure(line);
    }

    for (const event of events) {
      if (event.type === 'init' && event.session_id) this.sessionId = event.session_id;
      if (event.type === 'init') this.#model = event.model;
      // the agent entered plan mode by itself, or a plan was approved: what the next turn compares with
      if (event.type === 'mode') {
        if (!MODES.includes(event.permission_mode)) event.type = 'ignored';
        else if (this.#turn) this.#turn.permission_mode = event.permission_mode;
      }
      // Codex names neither the model nor the sign-in it runs on: Studio chose both
      if (event.type === 'init' && (agent === 'codex' || agent === 'local')) {
        event.model = this.#turn.model;
        event.permission_mode = this.#turn.permission_mode;
        event.api_key_source = agent === 'local' ? null : (this.#turn.apiKey ? 'CODEX_API_KEY' : 'none');
      }
      if (event.type === 'result' && (agent === 'codex' || agent === 'local')) event.session_id = this.sessionId;
      // what runs in the background keeps the process alive past the idle time (see #armIdleTimer)
      if (event.type === 'task' && event.task_id) {
        if (event.phase === 'started') this.#background.set(event.task_id, event.tool_use_id);
        else if (event.phase === 'finished') this.#background.delete(event.task_id);
      }
      if (event.type === 'result') {
        if (agent === 'claude') {
          event.context_window = windowOf(line.modelUsage, this.#model) ?? event.context_window;
          event.context_tokens = this.#context;
        }
        // stopped on request: the CLI calls it an error of the turn, the person asked for it
        if (this.#stopping) {
          this.#stopped();
          if (event.is_error || event.subtype !== 'success') {
            Object.assign(event, { subtype: 'interrupted', is_error: false, result: '' });
            events.splice(events.indexOf(event), 0, { type: 'error', code: 'interrupted', message: 'Stopped on request.' });
          }
        }
        if (event.session_id) this.sessionId = event.session_id;
        this.state = 'idle';
        this.#pending.clear();
        this.#armIdleTimer();
      }
    }

    const told = events.filter((event) => event.type !== 'ignored');
    if (told.length) this.#emitEvents(told);
    if (events.some((event) => event.type === 'result') && agent === 'claude') this.#askUsage();
  }

  /**
   * How full the context is: what the last answer of the conversation read and wrote (a subagent has
   * a context of its own), or what a compaction left. The result's own usage adds up every call of the
   * turn, which is what the turn cost, not what the model holds.
   */
  #measure(line) {
    if (line.parent_tool_use_id) return;
    const usage = line.type === 'assistant' && line.message?.model !== '<synthetic>' ? line.message?.usage : null;
    if (usage) {
      this.#context = (usage.input_tokens ?? 0) + (usage.cache_read_input_tokens ?? 0) + (usage.cache_creation_input_tokens ?? 0) + (usage.output_tokens ?? 0);
    } else if (line.type === 'stream_event' && line.event?.type === 'message_delta' && this.#context !== null) {
      // the answer's own length: the message started with a first token counted
      this.#context += Math.max(0, (line.event.usage?.output_tokens ?? 0) - 1);
    } else if (line.type === 'system' && line.subtype === 'compact_boundary') {
      this.#context = line.compact_metadata?.post_tokens ?? null;
    }
  }

  /** At most once a minute per conversation: the CLI asks claude.ai each time. */
  #askUsage() {
    if (!this.#process || this.#turn?.auth === 'api_key' || Date.now() - this.#usageAskedAt < 60_000) return;
    this.#usageAskedAt = Date.now();
    this.control({ subtype: 'get_usage', skip_behaviors: true }).then((usage) => {
      if (usage.rate_limits) this.#emitEvents([{ type: 'plan_usage', subscription_type: usage.subscription_type ?? null, rate_limits: usage.rate_limits }]);
    }).catch(() => { /* an older CLI, or one that ended meanwhile: nothing worth saying */ });
  }

  /** Background work that ends with its process: its card must not go on turning for ever. */
  #endBackground() {
    if (this.#background.size === 0) return;
    const ended = [...this.#background].map(([taskId, toolUseId]) => ({ type: 'task', phase: 'finished', task_id: taskId, tool_use_id: toolUseId, status: 'stopped' }));
    this.#background.clear();
    this.#emitEvents(ended);
  }

  #onControlRequest(line) {
    const request = line.request ?? {};
    const requestId = line.request_id;

    if (request.subtype !== 'can_use_tool' || !requestId) {
      // Other control questions are the CLI talking to a client we are not: keep them, and
      // say we do not handle them, so the CLI goes on instead of waiting for ever.
      this.#log(`control request not handled: ${request.subtype ?? 'unknown'}`);
      this.#emitEvents(normalize({ ...line, type: 'control_request_other' }));
      if (requestId) {
        this.#write({ type: 'control_response', response: { subtype: 'error', request_id: requestId, error: `Studio does not handle ${request.subtype ?? 'this request'}` } });
      }
      return;
    }

    this.#pending.set(requestId, { tool_name: request.tool_name, input: request.input ?? {} });
    this.state = 'waiting_permission';
    // a turn Claude started on its own may ask too: the person's answer can take its time
    this.#clearIdleTimer();

    this.#emitEvents([{
      type: 'permission_request',
      request_id: requestId,
      tool_name: request.tool_name ?? 'tool',
      input: request.input ?? {},
      description: stripAnsi(request.description ?? request.decision_reason ?? ''),
      tool_use_id: request.tool_use_id ?? null,
      suggestions: suggestedRules(request.permission_suggestions),
    }]);
  }

  #onExit(code, signal, error) {
    this.#unwatchModelServer();
    const asked = this.#stopping !== null; // it was told to stop, and ended instead
    this.#stopped();
    this.#dropAsked();
    this.#process = null;
    this.#parser?.end();
    this.#parser = null;

    const wasBusy = this.state !== 'idle';
    this.state = 'idle';
    this.#pending.clear();
    this.#endBackground();
    this.#clearIdleTimer();

    if (wasBusy && asked) {
      this.#emitEvents([
        { type: 'error', code: 'interrupted', message: 'Stopped on request.' },
        { type: 'result', subtype: 'interrupted', is_error: false, result: '', session_id: this.sessionId },
      ]);
    } else if (wasBusy) {
      const agent = this.#turn?.agent ?? 'claude';
      // Codex's own last words first (not signed in, a session it lost), then the common cases
      const said = !error && (agent === 'codex' || agent === 'local') ? codexReason(stripAnsi(this.#stderr), { local: agent === 'local' }) : null;
      const message = said ?? explainExit({ code, signal, error, stderr: this.#stderr, name: AGENT_NAMES[agent] ?? 'Claude Code' });
      // a session the CLI no longer has is not resumed again: the next message starts from here
      if (this.sessionId && /no rollout found|no (session|thread|conversation) found/i.test(this.#stderr)) {
        this.#lost.add(this.sessionId);
        this.sessionId = null;
      }
      this.#log(`claude ended the turn early (code ${code}, signal ${signal}${error ? `, ${error.message}` : ''}): ${message}`);
      this.#emitEvents([
        { type: 'error', code: 'process_exit', message },
        { type: 'result', subtype: 'error_during_execution', is_error: true, result: message, session_id: this.sessionId },
      ]);
    }
  }

  #armIdleTimer() {
    this.#clearIdleTimer();
    this.#idleTimer = setTimeout(() => {
      // subagents or commands still at work in the background, or a question waiting for the person:
      // releasing the process now would lose them
      if (this.#background.size > 0 || this.state !== 'idle') {
        this.#armIdleTimer();
        return;
      }
      this.#log('idle: releasing the process (next turn resumes the session)');
      this.#stopProcess();
    }, this.#config.idleTtl * 1000);
    this.#idleTimer.unref?.();
  }

  #clearIdleTimer() {
    if (this.#idleTimer) clearTimeout(this.#idleTimer);
    this.#idleTimer = null;
  }

  #emitEvents(events) {
    this.emit('events', events);
    this.#poster?.push(events);
  }
}

const STDERR_TAIL = 4000;

/** What a conversation can run on. */
const AGENTS = ['claude', 'cursor', 'codex', 'local'];

const MODES = ['default', 'acceptEdits', 'auto', 'plan', 'bypassPermissions'];
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/** How long Claude Code has to stop a turn by itself before its process is ended. */
const INTERRUPT_GRACE_MS = 6000;

/** The modes in which acting in the preview's browser is part of the work, and does not ask. */
const browserFree = (mode) => ['acceptEdits', 'auto', 'bypassPermissions'].includes(mode);

/** The context window of the model a conversation runs on, out of all the models that worked in it. */
function windowOf(usage, model) {
  if (!usage || typeof usage !== 'object' || !model) return null;
  const bare = (name) => String(name).replace(/\[.*\]$/, '');
  const found = Object.entries(usage).find(([name]) => name === model) ?? Object.entries(usage).find(([name]) => bare(name) === bare(model));

  return Number(found?.[1]?.contextWindow) || null;
}

/** How long a process that was told to stop has to leave before it is killed. */
const LEAVE_GRACE_MS = 4000;
const AGENT_NAMES = { claude: 'Claude Code', cursor: 'Cursor', codex: 'Codex', local: 'The local agent' };

/**
 * What a model server says of a model: 'loaded' (it is in memory), 'loading' (the server
 * answers and does not have it there: on its way, waiting for room, or failing to fit),
 * 'silent' (no answer), 'unknown' (the question is Ollama's, /api/ps: an OpenAI-compatible
 * server has no such answer). Ollama lists a model only once it is fully in memory.
 *
 * @param {{ url: string, token?: string|null }} inference
 * @returns {Promise<'loaded'|'loading'|'silent'|'unknown'>}
 */
export async function modelState(inference, model, fetchImpl = globalThis.fetch) {
  let response;
  try {
    response = await fetchImpl(`${inference.url}/api/ps`, {
      headers: inference.token ? { authorization: `Bearer ${inference.token}` } : {},
      signal: AbortSignal.timeout(5000),
    });
  } catch {
    return 'silent';
  }

  let payload = null;
  try {
    payload = await response.json();
  } catch {
    /* said below */
  }
  if (!response.ok || !Array.isArray(payload?.models)) return 'unknown';

  const wanted = tagged(model);

  return payload.models.some((entry) => tagged(entry?.name) === wanted || tagged(entry?.model) === wanted) ? 'loaded' : 'loading';
}

/** A model as Ollama names it in memory: with its tag, `latest` when none was given. */
function tagged(name) {
  const text = String(name ?? '');

  return text === '' || text.includes(':') ? text : `${text}:latest`;
}

/** A wait as a sentence says it: seconds up to a minute and a half, minutes after. */
function duration(ms) {
  const seconds = Math.round(ms / 1000);
  if (seconds < 90) return `${seconds} s`;
  const minutes = Math.round(seconds / 60);

  return `${minutes} minutes`;
}

/**
 * Ask the inference server to load a model before its first turn: an empty request does only
 * that. Nothing waits for it and nothing depends on it.
 */
function preloadModel(inference, model, log = () => {}) {
  if (typeof fetch !== 'function') return;
  fetch(`${inference.url}/api/generate`, {
    method: 'POST',
    headers: { 'content-type': 'application/json', ...(inference.token ? { authorization: `Bearer ${inference.token}` } : {}) },
    body: JSON.stringify({ model }),
    signal: AbortSignal.timeout(120_000),
  }).then((response) => response.arrayBuffer()).catch((error) => log(`preload of ${model}: ${error?.message ?? error}`));
}

/**
 * What the CLI says when it gives up is meant for a terminal: the known cases
 * become a sentence the person can act on, the rest keep the CLI's last words.
 */
const EXIT_REASONS = [
  [/not logged in|please run \/login|invalid api key|authentication_error|oauth token (has )?(expired|revoked)|invalid bearer token/i,
    'Claude is not signed in, or its credentials are no longer valid. Sign in again from Settings › Accounts, then resend the message.'],
  [/credit balance is too low/i,
    'The Anthropic account has run out of credit. Top it up or switch to your Claude plan in Settings › Accounts.'],
  [/usage limit|limit reached|rate[ _]limit/i,
    'The Claude usage limit has been reached. Try again once it resets.'],
  [/overloaded/i,
    'The Claude API is overloaded right now. Try again in a moment.'],
  [/no conversation found with session id/i,
    'The previous Claude session for this conversation no longer exists in the workspace, so it could not be resumed.'],
  [/cannot be used with root\/sudo/i,
    '"Bypass permissions" cannot be used while Claude runs as root. Pick another permission mode.'],
  [/no rollout found|no (session|thread) found/i,
    'The previous session of this conversation is no longer on the server, so it could not be resumed. Send the message again: it starts from here.'],
  [/model.*(not found|not available|invalid|does not exist)|(invalid|unknown) model/i,
    'The selected model is not available for this account. Pick another model and resend the message.'],
  [/ENOSPC|no space left on device/i,
    'The workspace disk is full, so Claude could not continue.'],
];

export function explainExit({ code = null, signal = null, error = null, stderr = '', name = 'Claude Code' } = {}) {
  if (error) {
    return error.code === 'ENOENT'
      ? `${name} is not installed in this workspace.`
      : `${name} could not start: ${error.message}`;
  }

  const said = stripAnsi(stderr).trim();
  for (const [pattern, sentence] of EXIT_REASONS) {
    if (pattern.test(said)) return sentence;
  }

  if (signal === 'SIGKILL') return `${name} was killed before finishing the turn, most likely because the workspace ran out of memory.`;
  if (signal) return `${name} was stopped (${signal}) before finishing the turn.`;

  const lastWords = said.split('\n').map((l) => l.trim()).filter(Boolean).slice(-3).join(' ').slice(-500);
  const base = `${name} stopped unexpectedly (exit code ${code}) before finishing the turn.`;
  return lastWords ? `${base} It said: ${lastWords}` : base;
}

export { BridgeError };

/**
 * Only remote (HTTP) MCP servers come from Studio: a stdio server would be a
 * command to run in the workspace, and that is not Studio's to decide.
 * Returns the servers and a key that changes when they do.
 */
export function normalizeMcpServers(input) {
  if (input === undefined || input === null) return { servers: null, key: '' };
  if (typeof input !== 'object' || Array.isArray(input)) throw new BridgeError(422, 'mcp_servers must be an object');
  const servers = {};
  for (const [name, server] of Object.entries(input)) {
    if (!/^[A-Za-z0-9_-]{1,40}$/.test(name)) throw new BridgeError(422, `invalid MCP server name ${name}`);
    if (!server || server.type !== 'http' || typeof server.url !== 'string' || !/^https?:\/\//.test(server.url)) {
      throw new BridgeError(422, `MCP server ${name} must be {type: "http", url}`);
    }
    const headers = {};
    for (const [header, value] of Object.entries(server.headers || {})) {
      if (typeof value !== 'string') throw new BridgeError(422, `MCP header ${header} must be a string`);
      headers[header] = value;
    }
    servers[name] = { type: 'http', url: server.url, headers };
  }
  const names = Object.keys(servers).sort();
  if (names.length === 0) return { servers: null, key: '' };
  return { servers, key: JSON.stringify(names.map((n) => [n, servers[n]])) };
}

/**
 * Which of the person's Claude accounts a turn runs on, besides `auth`:
 * `account` names it (a change means a new process, resumed), `api_key` is that
 * account's key (kept in memory only, never logged or sent back), `claude_dir`
 * the config directory in the home that holds that subscription's login.
 * Error messages never repeat what was sent.
 */
export function normalizeAccount(turn) {
  const given = (value) => (value === undefined || value === null || value === '' ? null : value);
  const account = given(turn.account);
  const apiKey = given(turn.api_key);
  const claudeDir = given(turn.claude_dir);
  if (account !== null && (typeof account !== 'string' || !/^[A-Za-z0-9-]{1,64}$/.test(account))) {
    throw new BridgeError(422, 'invalid account');
  }
  if (apiKey !== null && (typeof apiKey !== 'string' || !apiKey.startsWith('sk-ant-') || apiKey.length > 512 || /\s/.test(apiKey))) {
    throw new BridgeError(422, 'invalid api_key');
  }
  if (claudeDir !== null && (typeof claudeDir !== 'string' || !CLAUDE_DIR.test(claudeDir))) {
    throw new BridgeError(422, 'invalid claude_dir');
  }
  return { account, apiKey, claudeDir };
}

const CLAUDE_DIR = /^\.claude(-[a-z0-9]{1,40})?$/;

/**
 * The environment of one Claude Code process. With an account chosen by Studio,
 * no key or token is left over from the bridge's own environment: "subscription"
 * uses the person's login in their home (in `claudeDir` when Studio names one of
 * the person's several), "api_key" hands over the key Studio sent with the turn,
 * or else the one Studio keeps as STUDIO_ANTHROPIC_API_KEY.
 * The agent never sees STUDIO_ANTHROPIC_API_KEY itself. Without a choice (an older
 * Studio, local development) the environment stays as it is.
 */
export function claudeEnv(base, auth, { apiKey = null, claudeDir = null, home = null } = {}) {
  // with checkpoints, the files can go back to how they were before a message (see rewind)
  const env = { ...base, CLAUDE_CODE_ENTRYPOINT: 'studio-bridge', CLAUDE_CODE_ENABLE_SDK_FILE_CHECKPOINTING: '1' };
  const key = env.STUDIO_ANTHROPIC_API_KEY;
  delete env.STUDIO_ANTHROPIC_API_KEY;
  if (auth === undefined) return env;

  delete env.ANTHROPIC_API_KEY;
  delete env.CLAUDE_CODE_OAUTH_TOKEN;
  if (auth === 'api_key' && (apiKey || key)) env.ANTHROPIC_API_KEY = apiKey || key;
  if (auth === 'subscription' && claudeDir && CLAUDE_DIR.test(claudeDir)) {
    env.CLAUDE_CONFIG_DIR = join(home ?? base.HOME ?? homedir(), claudeDir);
  }
  return env;
}

/** Claude Code's rule syntax, Tool or Tool(specifier), one per argument of --allowedTools. */
const RULE = /^[A-Za-z][\w-]*(\([^()\n]+\))?$/;

export function normalizeAllowedTools(value) {
  if (value == null) return [];
  if (!Array.isArray(value) || value.some((rule) => typeof rule !== 'string' || rule.length > 500 || !RULE.test(rule))) {
    throw new BridgeError(422, 'allowed_tools must be a list of rules like Bash(npm run build:*)');
  }
  return [...new Set(value)];
}

/** Bash(npm run build:*) → { toolName: 'Bash', ruleContent: 'npm run build:*' }, as the CLI's permission updates have it. */
function ruleValue(rule) {
  const open = rule.indexOf('(');
  return open === -1 ? { toolName: rule } : { toolName: rule.slice(0, open), ruleContent: rule.slice(open + 1, -1) };
}

/** The allow rules the CLI suggests with a request ("don't ask again for …"), back in rule syntax. */
export function suggestedRules(updates) {
  if (!Array.isArray(updates)) return [];
  const rules = updates
    .filter((update) => update?.type === 'addRules' && update.behavior === 'allow' && Array.isArray(update.rules))
    .flatMap((update) => update.rules)
    .filter((rule) => typeof rule?.toolName === 'string')
    .map((rule) => (typeof rule.ruleContent === 'string' && rule.ruleContent !== '' ? `${rule.toolName}(${rule.ruleContent})` : rule.toolName))
    .filter((rule) => rule.length <= 500 && RULE.test(rule));
  return [...new Set(rules)];
}
