import { randomUUID } from 'node:crypto';

/** What only paints the screen while it happens: worth nothing a moment later, and never worth a retry. */
const FLEETING = new Set(['text_delta', 'thinking_delta', 'tool_input']);
/** What can wait for the timer; anything else (a question, a result, a stored message) leaves at once. */
const PATIENT = new Set([...FLEETING, 'status', 'task_progress']);
/** One post: so many bytes of screenshots, and so many events (Studio takes 500). */
const BATCH_BYTES = 6 * 1024 * 1024;
const BATCH_EVENTS = 200;

/**
 * Posts events to Studio in small batches, in order, and does not lose them.
 *
 * Consecutive deltas are merged into one; anything else flushes at once so a
 * permission request or a result never waits behind a timer. One post runs at a
 * time. While Studio does not answer (an update restarts it, a deploy, a busy
 * moment) the batch is tried again, further and further apart, for `giveUpAfter`;
 * what happens meanwhile queues behind it, without the deltas nobody will see.
 *
 * Every event carries `seq`, counted from one for this poster (`stream`): a post
 * whose answer was lost is sent again, and Studio skips what it already applied.
 */
export class CallbackPoster {
  #url;
  #token;
  #conversation;
  #stream = randomUUID();
  #seq = 0;
  #queue = [];
  #timer = null;
  #flushInterval;
  #running = null;
  #log;
  #timeout;
  #giveUpAfter;
  #retryDelay;
  #wake = null; // ends the pause between two attempts
  #failing = false;
  #closed = false;

  constructor({ url, token, conversation, flushInterval = 200, timeout = 30_000, giveUpAfter = 15 * 60_000, retryDelay = 250, log = () => {} }) {
    this.#url = url;
    this.#token = token;
    this.#conversation = String(conversation);
    this.#flushInterval = flushInterval;
    this.#timeout = timeout;
    this.#giveUpAfter = giveUpAfter;
    this.#retryDelay = retryDelay;
    this.#log = log;
  }

  push(events) {
    for (const event of events) {
      if (this.#failing && FLEETING.has(event.type)) continue;
      if (this.#merge(event)) continue;
      this.#queue.push(event);
    }

    if (events.some((event) => !PATIENT.has(kind(event)))) {
      this.flush();
    } else if (!this.#timer) {
      this.#timer = setTimeout(() => this.flush(), this.#flushInterval);
    }
  }

  /** A delta grows the one before it; the newest look at a call or a subagent replaces the one still waiting. */
  #merge(event) {
    const last = this.#queue[this.#queue.length - 1];
    if ((event.type === 'text_delta' || event.type === 'thinking_delta') && last?.type === event.type && last.index === event.index) {
      last.text += event.text;
      return true;
    }
    if (event.type === 'tool_input' || kind(event) === 'task_progress') {
      const same = this.#queue.findIndex((waiting) => kind(waiting) === kind(event) && (waiting.id ?? waiting.task_id) === (event.id ?? event.task_id));
      if (same !== -1) {
        this.#queue[same] = event;
        return true;
      }
    }
    return false;
  }

  flush() {
    if (this.#timer) {
      clearTimeout(this.#timer);
      this.#timer = null;
    }
    this.#running ??= this.#pump().finally(() => { this.#running = null; });

    return this.#running;
  }

  /**
   * Resolve once everything queued so far has been delivered (or given up on). With `within`, wait
   * so many milliseconds at most: the bridge is stopping, and what is left is let go.
   */
  async drain({ within = null } = {}) {
    this.#wake?.();
    const done = this.flush();
    if (within === null) return done;
    let timer;
    await Promise.race([done, new Promise((resolve) => { timer = setTimeout(resolve, within); timer.unref?.(); })]);
    clearTimeout(timer);
    this.#closed = true;
    this.#wake?.();
  }

  async #pump() {
    while (this.#queue.length > 0 && !this.#closed) {
      await this.#deliver(this.#take());
    }
  }

  /** The next batch: screenshots travel inside, so a pile of them is cut into posts Studio can take. */
  #take() {
    const batch = [];
    let bytes = 0;
    while (this.#queue.length > 0) {
      const size = (this.#queue[0].images ?? []).reduce((sum, image) => sum + (image.data?.length ?? 0), 0);
      if (batch.length > 0 && (bytes + size > BATCH_BYTES || batch.length >= BATCH_EVENTS)) break;
      bytes += size;
      batch.push({ ...this.#queue.shift(), seq: ++this.#seq });
    }
    return batch;
  }

  async #deliver(events) {
    const startedAt = Date.now();

    for (let attempt = 1; ; attempt++) {
      const problem = await this.#post(events);
      if (problem === null) {
        if (this.#failing) this.#log(`callback: Studio answers again after ${attempt - 1} failed attempts`);
        this.#failing = false;
        return;
      }

      // refused as it is (a token no longer good, a conversation deleted, a batch it cannot read): asking again changes nothing
      const enough = problem.final ? attempt >= 3 : Date.now() - startedAt >= this.#giveUpAfter;
      if (enough) {
        this.#log(`callback failed after ${attempt} attempts: ${problem.message}`);
        this.#failing = false;
        return;
      }

      if (attempt === 3) this.#log(`callback: ${problem.message}; trying again for a while`);
      if (attempt >= 2) {
        this.#failing = true;
        events = events.filter((event) => !FLEETING.has(event.type));
        this.#queue = this.#queue.filter((event) => !FLEETING.has(event.type));
        if (events.length === 0) return;
      }
      await this.#pause(Math.min(15_000, this.#retryDelay * 2 ** Math.min(attempt - 1, 10)));
      if (this.#closed) return;
    }
  }

  #pause(ms) {
    return new Promise((resolve) => {
      const timer = setTimeout(resolve, ms);
      this.#wake = () => { clearTimeout(timer); resolve(); };
    }).finally(() => { this.#wake = null; });
  }

  /** @returns {Promise<{message: string, final: boolean}|null>} null when Studio took it */
  async #post(events) {
    try {
      const response = await fetch(this.#url, {
        method: 'POST',
        headers: {
          'content-type': 'application/json',
          accept: 'application/json',
          authorization: `Bearer ${this.#token}`,
        },
        body: JSON.stringify({ conversation: this.#conversation, stream: this.#stream, events }),
        signal: AbortSignal.timeout(this.#timeout),
      });
      const body = await response.text().catch(() => '');
      if (response.ok) return null;

      return {
        message: `Studio answered ${response.status}: ${body.slice(0, 200)}`,
        final: response.status >= 400 && response.status < 500 && ![408, 425, 429].includes(response.status),
      };
    } catch (error) {
      return { message: error.cause?.message ?? error.message, final: false };
    }
  }
}

/** A subagent's progress is told apart from its start and its end, which are news. */
function kind(event) {
  return event.type === 'task' && event.phase === 'progress' ? 'task_progress' : event.type;
}
