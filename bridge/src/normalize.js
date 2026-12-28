/**
 * Turns one raw stream-json line from Claude Code into zero or more Studio
 * events. Studio's vocabulary is small on purpose: init, text_delta,
 * thinking_delta, tool_input, text, thinking, tool_use, tool_result, task,
 * permission_request, permission_resolved, permission_denied, mode, compact,
 * notice, result, status, error, raw. Anything new the CLI ships lands in `raw`.
 *
 * `control_request` is NOT handled here: it is a question the session must
 * answer, see Session.
 */
const RAW_LIMIT = 4000;
// A diff travels with the result of an edit, up to so many lines: past that the chat shows its beginning.
const PATCH_LINES = 400;
const PATCH_LINE_LENGTH = 500;
// Images in tool results (a browser screenshot, a picture the agent read) travel to Studio, up to so many
// per result and so big each (base64 characters): the rest is left out, and said.
const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
export const IMAGES_PER_RESULT = 4;
export const IMAGE_MAX_BASE64 = 4 * 1024 * 1024;

export function normalize(line) {
  if (!line || typeof line !== 'object') return [];

  switch (line.type) {
    case 'system':
      return normalizeSystem(line);
    case 'stream_event':
      return normalizeStreamEvent(line);
    case 'assistant':
      return normalizeAssistant(line);
    case 'user':
      return normalizeUser(line);
    case 'result':
      return normalizeResult(line);
    case 'rate_limit_event':
      return [{ type: 'status', status: 'rate_limit', info: line.rate_limit_info ?? null }];
    // a tool still at work: the chat says for how long
    case 'tool_progress':
      return [{ type: 'status', status: 'tool_progress', tool_use_id: line.tool_use_id ?? null, tool_name: line.tool_name ?? null, elapsed_s: Math.round(Number(line.elapsed_time_seconds) || 0) }];
    case 'control_request':
    case 'control_response':
    case 'control_cancel_request':
    // where a message Studio sent is in the CLI's own queue: the session reads it (see Session), the chat does not
    case 'command_lifecycle':
      return [];
    default:
      return [raw(line)];
  }
}

function normalizeSystem(line) {
  switch (line.subtype) {
    case 'init':
      return [{
        type: 'init',
        session_id: line.session_id ?? null,
        model: line.model ?? null,
        cwd: line.cwd ?? null,
        permission_mode: line.permissionMode ?? null,
        tools: Array.isArray(line.tools) ? line.tools.length : null,
        version: line.claude_code_version ?? null,
        // which MCP servers really connected: Studio says so where one did not
        mcp_servers: mcpServers(line.mcp_servers),
        // the slash commands this session takes, less the ones that only mean something in a terminal
        commands: commands(line.slash_commands, line.terminal_slash_commands),
        // which credential the CLI really runs on: ANTHROPIC_API_KEY, apiKeyHelper, "/login managed key", or none (a claude.ai login)
        api_key_source: line.apiKeySource ?? null,
      }];
    // "requesting" comes before every call of the API; a null status ends "compacting", and carries the
    // permission mode when that is what changed (the agent entered plan mode, or a plan was approved)
    case 'status': {
      const events = [];
      if (line.permissionMode) events.push({ type: 'mode', permission_mode: line.permissionMode });
      if (line.compact_result === 'failed') events.push({ type: 'notice', level: 'warning', message: line.compact_error ? `The conversation could not be compacted: ${line.compact_error}` : 'The conversation could not be compacted.' });
      if (line.status || events.length === 0) events.push({ type: 'status', status: line.status ?? 'ready' });
      return events;
    }
    // the conversation was summarised to make room: what the agent remembers changed, so the chat marks where
    case 'compact_boundary':
      return [{
        type: 'compact',
        trigger: line.compact_metadata?.trigger ?? 'auto',
        pre_tokens: line.compact_metadata?.pre_tokens ?? null,
        post_tokens: line.compact_metadata?.post_tokens ?? null,
      }];
    // the API is overloaded or unreachable and the CLI tries again by itself: the wait has a reason
    case 'api_retry':
      return [{
        type: 'status',
        status: 'api_retry',
        attempt: line.attempt ?? null,
        max_retries: line.max_retries ?? null,
        delay_ms: line.retry_delay_ms ?? null,
        error_status: line.error_status ?? null,
        error: line.error ?? null,
      }];
    case 'local_command_output':
      return notice(line.content, 'info');
    case 'informational':
      // "info" is for a transcript nobody reads; the rest is meant for the person
      return line.level === 'info' ? [] : notice(line.content, line.level === 'warning' ? 'warning' : 'info');
    case 'model_refusal_fallback':
      return notice(line.content ?? line.message ?? 'Another model answered in place of the one chosen.', 'info');
    case 'thinking_tokens':
    case 'hook_started':
    case 'hook_response':
    case 'hook_progress':
    case 'task_updated':
    case 'background_tasks_changed':
    case 'commands_changed':
    case 'session_state_changed':
    case 'files_persisted':
      return []; // noise for the chat, and hook payloads can be enormous
    // A subagent or a background command starting and ending: Studio ties it to the tool call that started it.
    case 'task_started':
      return [task(line, 'started')];
    case 'task_progress':
      return [task(line, 'progress')];
    case 'task_notification':
      return [task(line, 'finished'), { type: 'status', status: 'task_notification', summary: line.summary ?? null }];
    // Claude Code refused a tool on its own (a mode, a rule, no person to ask): Studio says so in the chat
    case 'permission_denied':
      return [{ type: 'permission_denied', tool_name: line.tool_name ?? line.toolName ?? null, tool_use_id: line.tool_use_id ?? null, reason: line.decision_reason ?? line.reason ?? line.message ?? null }];
    default:
      return [raw(line)];
  }
}

function normalizeStreamEvent(line) {
  const event = line.event;
  // a subagent's words belong to its card, which shows them once they are whole
  if (!event || event.type !== 'content_block_delta' || line.parent_tool_use_id) return [];
  const delta = event.delta;
  if (!delta) return [];
  if (delta.type === 'text_delta' && typeof delta.text === 'string' && delta.text !== '') {
    return [{ type: 'text_delta', text: delta.text, index: event.index ?? 0 }];
  }
  if (delta.type === 'thinking_delta' && typeof delta.thinking === 'string' && delta.thinking !== '') {
    return [{ type: 'thinking_delta', text: delta.thinking, index: event.index ?? 0 }];
  }
  return [];
}

function normalizeAssistant(line) {
  const message = line.message ?? {};
  const blocks = Array.isArray(message.content) ? message.content : [];
  const events = [];

  for (const block of blocks) {
    const base = {
      message_id: message.id ?? null,
      uuid: line.uuid ?? null,
      parent_tool_use_id: line.parent_tool_use_id ?? null,
    };
    if (block.type === 'text') {
      events.push({ type: 'text', text: block.text ?? '', ...base });
    } else if (block.type === 'thinking') {
      events.push({ type: 'thinking', text: block.thinking ?? '', ...(Number.isFinite(line.thinking_duration_ms) ? { duration_ms: line.thinking_duration_ms } : {}), ...base });
    } else if (block.type === 'tool_use') {
      events.push({ type: 'tool_use', id: block.id ?? null, name: block.name ?? 'tool', input: block.input ?? {}, ...base });
    }
  }

  return events;
}

function normalizeUser(line) {
  const message = line.message ?? {};
  // what a command of the CLI itself printed (/model, /usage): "Compacted" is said by its own event
  if (line.local_command_run && typeof message.content === 'string') {
    return line.local_command_run.command === 'compact' ? [] : notice(message.content.replace(/<\/?local-command-std(out|err)>/g, ''), 'info');
  }
  const blocks = Array.isArray(message.content) ? message.content : [];
  const events = [];

  for (const block of blocks) {
    if (block.type !== 'tool_result') continue;
    const event = {
      type: 'tool_result',
      tool_use_id: block.tool_use_id ?? null,
      content: flattenContent(block.content),
      is_error: block.is_error === true,
      parent_tool_use_id: line.parent_tool_use_id ?? null,
    };
    const images = imagesOf(block.content);
    if (images.length > 0) event.images = images;
    // one result per line is what the CLI writes: its structured output speaks of that one
    if (blocks.length === 1) Object.assign(event, details(line.tool_use_result));
    events.push(event);
  }

  return events;
}

/**
 * What the chat needs of a tool's structured output, which the text for the model does not say:
 * the diff an edit made (with its real line numbers), whether a file is new, an exit interrupted.
 */
function details(output) {
  if (!output || typeof output !== 'object') return {};
  const extra = {};
  if (Array.isArray(output.structuredPatch) && output.structuredPatch.length > 0) {
    let left = PATCH_LINES;
    const patch = [];
    for (const hunk of output.structuredPatch) {
      if (left <= 0) break;
      const lines = (Array.isArray(hunk?.lines) ? hunk.lines : []).filter((l) => typeof l === 'string');
      patch.push({ old: Number(hunk?.oldStart) || 1, new: Number(hunk?.newStart) || 1, lines: lines.slice(0, left).map((l) => (l.length > PATCH_LINE_LENGTH ? `${l.slice(0, PATCH_LINE_LENGTH)}…` : l)) });
      left -= lines.length;
    }
    extra.patch = patch;
    const all = output.structuredPatch.flatMap((hunk) => (Array.isArray(hunk?.lines) ? hunk.lines : []));
    extra.lines = { added: all.filter((l) => String(l).startsWith('+')).length, removed: all.filter((l) => String(l).startsWith('-')).length };
    if (left < 0) extra.patch_cut = true;
  }
  if (output.type === 'create') extra.created = true;
  if (output.interrupted === true) extra.interrupted = true;
  // the task list: the number the list gave a new task, which later updates call it by
  if (output.task && typeof output.task === 'object' && output.task.id != null) extra.task_ref = String(output.task.id);

  return extra;
}

function normalizeResult(line) {
  // A result the CLI started on its own (background subagents finishing wake the session, it writes
  // and ends) closes that turn like any other: Studio marked the conversation working when its text
  // came, and only a result sets it free again. `woken` says where it came from.
  // Several models may have worked (subagents on a smaller one): the widest window is the conversation's
  // own until the session, which knows the model it runs, says better.
  const windows = Object.values(line.modelUsage && typeof line.modelUsage === 'object' ? line.modelUsage : {}).map((usage) => Number(usage?.contextWindow) || 0);
  const contextWindow = Math.max(0, ...windows);

  return [{
    type: 'result',
    subtype: line.subtype ?? 'success',
    is_error: line.is_error === true,
    result: typeof line.result === 'string' ? line.result : '',
    session_id: line.session_id ?? null,
    duration_ms: line.duration_ms ?? null,
    num_turns: line.num_turns ?? null,
    total_cost_usd: line.total_cost_usd ?? null,
    usage: line.usage ?? null,
    context_window: contextWindow > 0 ? contextWindow : null,
    stop_reason: line.stop_reason ?? null,
    woken: Boolean(line.origin),
    // the tools Claude Code refused during the turn, a person's Deny included
    permission_denials: Array.isArray(line.permission_denials)
      ? line.permission_denials.map((denial) => ({ tool_name: denial?.tool_name ?? null, tool_use_id: denial?.tool_use_id ?? null })).filter((denial) => denial.tool_name)
      : [],
  }];
}

function flattenContent(content) {
  if (typeof content === 'string') return content;
  if (Array.isArray(content)) {
    return content
      .map((part) => (part && part.type === 'text' ? part.text : part && part.type === 'image' ? '[image]' : ''))
      .join('\n');
  }
  if (content == null) return '';
  return JSON.stringify(content);
}

function task(line, phase) {
  return {
    type: 'task',
    phase,
    task_id: line.task_id ?? null,
    tool_use_id: line.tool_use_id ?? null,
    description: typeof line.description === 'string' ? line.description.slice(0, 500) : null,
    task_type: line.task_type ?? null,
    status: line.status ?? (phase === 'finished' ? null : 'running'),
    // a subagent that ran in the background leaves its whole report here: its tool result only said it started
    summary: typeof line.summary === 'string' ? line.summary.slice(0, line.summary_is_report ? 20000 : 2000) : null,
    ...(line.summary_is_report ? { report: true } : {}),
    ...(typeof line.is_backgrounded === 'boolean' ? { background: line.is_backgrounded } : {}),
    ...(line.last_tool_name ? { last_tool: line.last_tool_name } : {}),
    ...(line.usage && typeof line.usage === 'object' ? { usage: { tokens: line.usage.total_tokens ?? null, tools: line.usage.tool_uses ?? null, duration_ms: line.usage.duration_ms ?? null } } : {}),
  };
}

function notice(message, level) {
  const text = stripAnsi(typeof message === 'string' ? message : '').trim();

  return text === '' ? [] : [{ type: 'notice', level, message: text.slice(0, 8000) }];
}

function mcpServers(list) {
  return (Array.isArray(list) ? list : [])
    .filter((server) => server && typeof server.name === 'string')
    .map((server) => ({ name: server.name, status: typeof server.status === 'string' ? server.status : 'unknown' }))
    .slice(0, 50);
}

function commands(all, terminal) {
  const hidden = new Set(Array.isArray(terminal) ? terminal : []);

  return (Array.isArray(all) ? all : []).filter((name) => typeof name === 'string' && !name.startsWith('__') && !hidden.has(name)).slice(0, 300);
}

/** The base64 images of a tool result, as {media_type, data}; one too big is kept as a note of its size. */
function imagesOf(content) {
  if (!Array.isArray(content)) return [];
  const images = [];
  for (const part of content) {
    if (!part || part.type !== 'image' || part.source?.type !== 'base64') continue;
    const mediaType = String(part.source.media_type ?? '');
    const data = typeof part.source.data === 'string' ? part.source.data : '';
    if (!IMAGE_TYPES.includes(mediaType) || data === '') continue;
    if (images.length >= IMAGES_PER_RESULT) break;
    images.push(data.length > IMAGE_MAX_BASE64 ? { media_type: mediaType, data: null, omitted_bytes: Math.floor(data.length * 0.75) } : { media_type: mediaType, data });
  }
  return images;
}

function raw(line) {
  let payload = JSON.stringify(line);
  if (payload.length > RAW_LIMIT) payload = payload.slice(0, RAW_LIMIT) + '…';
  return { type: 'raw', raw_type: line.type ?? null, subtype: line.subtype ?? null, payload };
}

/** Strip ANSI escapes the CLI may put in decision reasons. */
export function stripAnsi(text) {
  return String(text ?? '').replace(/\u001b\[[0-9;]*[A-Za-z]/g, '');
}
