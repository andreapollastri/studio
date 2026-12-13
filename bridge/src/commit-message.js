import { spawn as spawnProcess } from 'node:child_process';
import { BridgeError } from './errors.js';
import { gitChangesForMessage } from './git.js';
import { claudeEnv, normalizeAccount } from './session.js';
import { CODEX_DIR, codexEnv, explainCodex, normalizeCodexKey, normalizeInference } from './codex.js';

const MODEL = /^claude-[a-z0-9.-]{1,60}$/;
/** A model as another runtime names it: an Ollama tag, a Codex slug. Nothing that reads as an option. */
const OTHER_MODEL = /^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,119}$/;

/**
 * A commit message for what is about to be committed, written by the agent the person works
 * with: a Claude Code of its own (not the conversation's), one quick turn on a small model,
 * plan mode and no tools, with the person's Claude account as for their turns; or one read-only
 * turn of Codex on their plan or key; or, with no account at all, one answer of a model this
 * server runs. The Changes tab puts it in the message field to edit.
 */
export async function suggestCommitMessage(workspaceDir, body, config, { spawn = spawnProcess, fetch: fetchImpl = globalThis.fetch } = {}) {
  const agent = ['codex', 'local'].includes(body.agent) ? body.agent : 'claude';
  const account = agent === 'claude' ? normalizeAccount(body) : null;
  if (agent === 'claude' && body.auth != null && !['subscription', 'api_key'].includes(body.auth)) throw new BridgeError(422, 'unknown auth');
  const model = agent === 'claude'
    ? (MODEL.test(String(body.model ?? '')) ? body.model : 'claude-haiku-5-5')
    : (OTHER_MODEL.test(String(body.model ?? '')) ? body.model : null);

  const changes = await gitChangesForMessage(workspaceDir, { all: body.all !== false });
  if (changes.diff.trim() === '' && changes.untracked.length === 0) {
    throw new BridgeError(409, body.all === false ? 'nothing is staged to describe' : 'there are no changes to describe');
  }

  const prompt = [
    "Write the git commit message for the changes below. Follow the style of this repository's recent commits when there are some.",
    'First line: what the change does, in the imperative, under 72 characters, no period at the end.',
    'Then, only when the change needs it, a blank line and a short body that says why, wrapped at 72 columns; a list when it holds several separate changes.',
    'Reply with the message alone: no quotes, no code fences, nothing before or after it. Do not use any tool: everything you need is here.',
    '',
    changes.recent ? `Recent commits:\n${changes.recent}\n` : '',
    `Changes (${body.all === false ? 'staged' : 'everything not committed'}):`,
    changes.stat,
    '',
    changes.diff,
  ].join('\n');

  const timeoutMs = config.commitMessageTimeout ?? 120_000;
  let output;

  if (agent === 'local') {
    if (!model) throw new BridgeError(422, 'the local agent needs a model');
    output = await askLocalModel(normalizeInference(body.inference), model, prompt, { fetch: fetchImpl, timeoutMs });
  } else if (agent === 'codex') {
    const codexDir = typeof body.codex_dir === 'string' && CODEX_DIR.test(body.codex_dir) ? body.codex_dir : null;
    const args = ['exec', '--json', '--color', 'never', '--skip-git-repo-check', '--sandbox', 'read-only', '--ephemeral', ...(model ? ['--model', model] : []), '-'];
    const env = codexEnv(process.env, { codexDir, home: config.home || process.env.HOME, apiKey: normalizeCodexKey(body.api_key) });
    output = codexAnswer(await runOnce(spawn, config.codexBin || 'codex', args, { cwd: workspaceDir, env, input: prompt, timeoutMs, name: 'Codex', lenient: true }));
  } else {
    const args = ['-p', '--output-format', 'text', '--model', model, '--permission-mode', 'plan', '--max-turns', '2'];
    const env = claudeEnv(process.env, body.auth ?? undefined, { apiKey: account.apiKey, claudeDir: account.claudeDir });
    output = await runOnce(spawn, config.claudeBin, args, { cwd: workspaceDir, env, input: prompt, timeoutMs });
  }

  const message = clean(output);
  if (message === '') throw new BridgeError(502, `${NAMES[agent]} gave no message: try again, or write it yourself.`);
  return { message, model: model ?? '' };
}

const NAMES = { claude: 'Claude', codex: 'Codex', local: 'The local model' };

/** The last message of a `codex exec --json` run; what made the turn fail, when it did. */
function codexAnswer(stdout) {
  let answer = '';
  for (const raw of String(stdout).split('\n')) {
    let line;
    try {
      line = JSON.parse(raw);
    } catch {
      continue;
    }
    if (line?.type === 'item.completed' && line.item?.type === 'agent_message' && typeof line.item.text === 'string') answer = line.item.text;
    if (line?.type === 'turn.failed') throw new BridgeError(502, `Codex could not write the message: ${explainCodex(line.error?.message)}`);
  }

  return answer;
}

/**
 * One answer of a model the inference server runs, straight from its API: no agent is needed to
 * read a diff. Ollama's own API first; a server that does not have it (an OpenAI-compatible one,
 * elsewhere) is asked the way those are.
 */
async function askLocalModel(inference, model, prompt, { fetch: fetchImpl, timeoutMs }) {
  if (typeof fetchImpl !== 'function') throw new BridgeError(502, 'The local model cannot be reached from this workspace.');

  const headers = { 'content-type': 'application/json', ...(inference.token ? { authorization: `Bearer ${inference.token}` } : {}) };
  const messages = [{ role: 'user', content: prompt }];
  const ask = (path, body) => fetchImpl(`${inference.url}${path}`, { method: 'POST', headers, body: JSON.stringify(body), signal: AbortSignal.timeout(timeoutMs) });
  let response;
  let compatible = false;
  try {
    response = await ask('/api/chat', { model, stream: false, think: false, messages, options: { temperature: 0.2 } });
    if (response.status === 404 || response.status === 405) {
      compatible = true;
      response = await ask('/v1/chat/completions', { model, stream: false, messages, temperature: 0.2 });
    }
  } catch (error) {
    throw new BridgeError(error?.name === 'TimeoutError' ? 504 : 502, error?.name === 'TimeoutError'
      ? 'The local model took too long to write the message: try again, or write it yourself.'
      : 'The local inference server is not answering: write the message yourself, or ask an administrator.');
  }

  let payload = null;
  try {
    payload = await response.json();
  } catch {
    /* said below */
  }
  if (!response.ok) throw new BridgeError(502, `The local model could not write the message: ${explainCodex(payload?.error ?? `status ${response.status}`, { local: true })}`);

  const content = compatible ? payload?.choices?.[0]?.message?.content : payload?.message?.content;

  return typeof content === 'string' ? content.replace(/<think>[\s\S]*?<\/think>/g, '') : '';
}

/** The text alone: no fences, no quotes around it, no "Commit message:" in front. */
export function clean(text) {
  let message = String(text ?? '').trim();
  message = message.replace(/^```[a-z]*\n([\s\S]*?)\n```$/i, '$1').trim();
  message = message.replace(/^(commit message|message)\s*:\s*/i, '').trim();
  if (/^["'`].*["'`]$/s.test(message)) message = message.slice(1, -1).trim();
  return message;
}

function runOnce(spawn, bin, args, { cwd, env, input, timeoutMs, name = 'Claude', lenient = false }) {
  return new Promise((resolve, reject) => {
    const child = spawn(bin, args, { cwd, env, stdio: ['pipe', 'pipe', 'pipe'] });
    let stdout = '';
    let stderr = '';
    const timer = setTimeout(() => {
      child.kill('SIGTERM');
      reject(new BridgeError(504, `${name} took too long to write the message: try again, or write it yourself.`));
    }, timeoutMs);
    child.stdout.setEncoding('utf8');
    child.stderr.setEncoding('utf8');
    child.stdout.on('data', (chunk) => { stdout += chunk; });
    child.stderr.on('data', (chunk) => { stderr += chunk; });
    child.on('error', (error) => {
      clearTimeout(timer);
      reject(new BridgeError(502, error.code === 'ENOENT' ? `${name === 'Claude' ? 'Claude Code' : name} is not installed in the workspace.` : error.message));
    });
    child.on('close', (code) => {
      clearTimeout(timer);
      // Codex says why a turn failed on stdout, as an event: the caller reads it there
      if (code === 0 || (lenient && stdout.includes('"turn.failed"'))) return resolve(stdout);
      const said = (stderr || stdout).trim().split('\n').slice(-3).join(' ');
      reject(new BridgeError(502, `${name} could not write the message${said ? `: ${name === 'Codex' ? explainCodex(said) : said}` : ''}.`));
    });
    child.stdin.on('error', () => {});
    child.stdin.end(input);
  });
}
