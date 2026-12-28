/**
 * The tool call the agent is writing right now. Claude streams a call's input
 * as pieces of JSON, and a long file takes a while to write: until the call is
 * whole the chat had nothing to show but "working". This follows the pieces and
 * says, now and then, what is being prepared: the tool, the file or the command,
 * how many lines so far. Nothing here is stored; the whole call follows as `tool_use`.
 */
const SUBJECTS = ['file_path', 'notebook_path', 'command', 'pattern', 'url', 'query', 'description', 'path', 'skill', 'prompt'];
const BODIES = ['content', 'new_string', 'new_source'];
/** Characters of input between two looks: parsing on every piece of a long file would be work for nothing. */
const STEP = 160;
const SUBJECT_MAX = 400;

export class LiveTools {
  #calls = new Map(); // block index -> { id, name, json, told }

  /** @returns {Record<string, unknown>[]} */
  read(line) {
    const event = line?.type === 'stream_event' && !line.parent_tool_use_id ? line.event : null;
    if (!event) return [];

    if (event.type === 'message_start') this.#calls.clear();

    if (event.type === 'content_block_start' && event.content_block?.type === 'tool_use') {
      const call = { id: event.content_block.id ?? null, name: event.content_block.name ?? 'tool', json: '', told: 0 };
      this.#calls.set(event.index ?? 0, call);
      return [this.#event(call)];
    }

    if (event.type === 'content_block_delta' && event.delta?.type === 'input_json_delta') {
      const call = this.#calls.get(event.index ?? 0);
      if (!call || typeof event.delta.partial_json !== 'string') return [];
      call.json += event.delta.partial_json;
      // the subject comes in the first characters; after it, every so many are enough to count lines
      if (call.json.length - call.told < (call.json.length < 1000 ? 20 : STEP)) return [];
      call.told = call.json.length;
      return [this.#event(call)];
    }

    if (event.type === 'content_block_stop') this.#calls.delete(event.index ?? 0);

    return [];
  }

  #event(call) {
    const body = BODIES.map((key) => partial(call.json, key)).find((value) => value !== null) ?? null;

    return {
      type: 'tool_input',
      id: call.id,
      name: call.name,
      subject: (SUBJECTS.map((key) => partial(call.json, key)).find((value) => value) ?? '').slice(0, SUBJECT_MAX),
      ...(body !== null ? { lines: body === '' ? 0 : body.split('\n').length } : {}),
    };
  }
}

/** The value of a string key in JSON not finished yet, as far as it goes; null when the key is not there. */
export function partial(json, key) {
  const found = new RegExp(`"${key}"\\s*:\\s*"((?:[^"\\\\]|\\\\.)*)`, 's').exec(json);
  if (!found) return null;
  // an escape cut in half (\u00, or a lone backslash) would not parse
  const text = found[1].replace(/\\(u[0-9a-fA-F]{0,3})?$/, '');
  try {
    return JSON.parse(`"${text}"`);
  } catch {
    return '';
  }
}
