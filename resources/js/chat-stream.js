/**
 * The chat's live side: what the agent thinks, writes and is about to do, as it
 * comes, and a refresh when something is stored. The conversation's channel is
 * read here, in the browser: a text delta only grows the text on screen (it used
 * to cost a Livewire round trip that rendered the whole conversation, five times
 * a second), and the stored events ask Livewire for one refresh, folding those
 * that arrive while it runs into the next. Nothing here dispatches an event of the
 * window's for a delta: Livewire components listening to it would each ask the
 * server. Without a websocket, the page asks
 * every few seconds while the agent works.
 *
 * It also calls the person back: the tab's title says when the agent asks or has
 * finished, and so does a desktop notification for whoever turned them on.
 */
import { dress } from './chat-prose';

/** Reverb's socket is up: the conversation's news comes through it. */
const live = () => window.Echo?.connector?.pusher?.connection?.state === 'connected';

/**
 * The socket Studio has was lost: the only time the chat says so. Without Echo there is nothing
 * to lose, and a socket still connecting (every page load) is not news.
 */
const dropped = () => ['unavailable', 'failed', 'disconnected'].includes(window.Echo?.connector?.pusher?.connection?.state);

/**
 * With the socket up, a turn that went quiet this long while Studio says it works gets one
 * refresh anyway: a result the socket never brought (a bridge restart) would otherwise keep
 * "working…" for good, since only a refresh lets the server see the bridge is idle.
 */
const QUIET_MS = 45000;

/** The text on screen is drawn again at most this often: Markdown of a long answer, at every word, would hold the page. */
const PAINT_MS = 80;

const NOTIFY = 'studio.notify';

function chatStream(uuid) {
    let channel = null;
    let timer = null;
    let painting = null;
    let refreshing = false;
    let again = false;
    let heard = Date.now();
    let render = null;
    let signal = '';
    let title = '';

    const handler = function (event) {
        heard = Date.now();
        const kind = event?.kind ?? '';
        const data = event?.data ?? {};
        if (kind === 'text_delta') {
            this.text += data.text ?? '';
            this.note = '';
            this.writing = null;
            this.paint();
            return;
        }
        if (kind === 'thinking_delta') {
            this.thought += data.text ?? '';
            this.note = '';
            return;
        }
        if (kind === 'tool_input') {
            this.writing = data;
            return;
        }
        if (kind === 'status') {
            if (data.status === 'tool_progress') this.progress = { ...this.progress, [data.tool_use_id]: data.elapsed };
            else this.note = data.message ?? '';
            return;
        }
        const kinds = data.kinds ?? [];
        // what was typed so far is now a stored message: it leaves once the refresh shows that
        if (kinds.some((k) => ['text', 'result', 'error'].includes(k))) this.cut = this.text.length;
        if (kinds.some((k) => ['thinking', 'text', 'tool_use', 'result', 'error'].includes(k))) this.thoughtCut = this.thought.length;
        if (kinds.some((k) => ['tool_use', 'result', 'error', 'permission_request'].includes(k))) this.written = this.writing;
        this.note = '';
        this.refresh();
    };

    return {
        shot: null,
        text: '',
        html: '',
        cut: 0,
        /** What the agent thinks, while it does. */
        thought: '',
        thoughtCut: 0,
        /** The call the agent is writing: { label, subject, lines }. */
        writing: null,
        written: undefined,
        /** Why nothing moves: the provider is overloaded, the conversation is being summarised. */
        note: '',
        /** Seconds a tool has been running, by the id of its call, when the agent says it. */
        progress: {},
        /** The message just sent, until the page has it. */
        outgoing: '',
        /** Websocket up: false means the chat falls back to polling. */
        live: live(),
        /** The websocket went down: the banner says the chat polls meanwhile. */
        paused: false,
        notifying: false,

        init() {
            signal = this.$root.dataset.signal ?? '';
            this.notifying = window.localStorage?.getItem(NOTIFY) === '1' && window.Notification?.permission === 'granted';
            this._seen = () => {
                if (!document.hidden && title) {
                    document.title = title;
                    title = '';
                }
            };
            document.addEventListener('visibilitychange', this._seen);

            // no websocket (or it dropped): ask every few seconds while something is under way;
            // with it, ask once in a while when the turn has gone quiet
            timer = setInterval(() => {
                this.live = live();
                this.paused = dropped();
                if (this.$root.dataset.polling !== '1') {
                    heard = Date.now();
                    return;
                }
                if (!this.live || Date.now() - heard > QUIET_MS) {
                    heard = Date.now();
                    this.refresh();
                }
            }, 4000);
            if (!window.Echo) return;
            this.listener = handler.bind(this);
            channel = window.Echo.private(`conversations.${uuid}`);
            channel.listen('.ConversationUpdated', this.listener);

            const pusher = window.Echo.connector?.pusher?.connection;
            if (pusher?.bind) {
                const sync = () => {
                    // what was said while the socket was down is only in the database
                    if (!this.live && live() && this.paused) this.refresh();
                    this.live = live();
                    this.paused = dropped();
                };
                pusher.bind('state_change', sync);
                this._unsubLive = () => pusher.unbind('state_change', sync);
                sync();
            }
        },

        destroy() {
            clearInterval(timer);
            clearTimeout(painting);
            document.removeEventListener('visibilitychange', this._seen);
            this._seen();
            this._unsubLive?.();
            channel?.stopListening('.ConversationUpdated', this.listener);
        },

        /** The text as Markdown, a few times a second at most. */
        paint() {
            if (painting !== null) return;
            painting = setTimeout(async () => {
                painting = null;
                render ??= await Promise.all([import('./chat-markdown'), import('dompurify')])
                    .then(([{ markdown }, { default: purify }]) => (text) => purify.sanitize(markdown(text), { ADD_ATTR: ['target'] }))
                    .catch(() => null);
                this.html = this.text === '' ? '' : (render?.(this.text) ?? '');
                this.$nextTick(() => {
                    if (this.$refs.live) dress(this.$refs.live);
                });
            }, PAINT_MS);
        },

        async refresh() {
            if (refreshing) {
                again = true;
                return;
            }
            refreshing = true;
            try {
                do {
                    again = false;
                    const { cut, thoughtCut, written } = this;
                    await this.$wire.poll();
                    this.text = this.text.slice(cut);
                    this.cut = Math.max(0, this.cut - cut);
                    this.thought = this.thought.slice(thoughtCut);
                    this.thoughtCut = Math.max(0, this.thoughtCut - thoughtCut);
                    if (written !== undefined && this.writing?.id === written?.id) this.writing = null;
                    // one stored while this refresh was on its way leaves with the next
                    if (this.written === written) this.written = undefined;
                    if (this.text === '') this.html = '';
                    else this.paint();
                    this.call();
                } while (again);
            } finally {
                refreshing = false;
            }
        },

        /** The agent asks, or is done, and the person is elsewhere: say it. */
        call() {
            const now = this.$root.dataset.signal ?? '';
            const before = signal;
            signal = now;
            if (now === 'quiet' || now === 'done' || now === 'failed') this.settle();
            if (now === before || before === '' || !document.hidden) return;
            const { said = '', name = '' } = this.$root.dataset;
            if (now !== 'asking' && !['working', 'asking'].includes(before)) return;
            title ||= document.title;
            document.title = `${now === 'asking' ? '❓' : now === 'failed' ? '⚠️' : '✅'} ${title}`;
            if (!this.notifying) return;
            const notification = new window.Notification(name, { body: said, tag: `studio-${uuid}` });
            notification.onclick = () => {
                window.focus();
                notification.close();
            };
        },

        /** Nothing runs any more: nothing is being written either. */
        settle() {
            this.writing = null;
            this.note = '';
            this.progress = {};
        },

        async toggleNotify() {
            if (this.notifying) {
                this.notifying = false;
                window.localStorage?.removeItem(NOTIFY);
                return;
            }
            if (!window.Notification) return;
            const answer = window.Notification.permission === 'granted' ? 'granted' : await window.Notification.requestPermission();
            this.notifying = answer === 'granted';
            if (this.notifying) window.localStorage?.setItem(NOTIFY, '1');
        },
    };
}

const register = () => window.Alpine.data('chatStream', chatStream);

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
