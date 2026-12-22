/**
 * What an agent writes, once on the page: each block of code gets its language,
 * a button that copies it and its colours; a wide table scrolls by itself.
 * `x-prose` goes on an element Livewire leaves alone (wire:ignore), so it is
 * done once per message.
 */
import { copy } from './clipboard';

let seen = null;

/** Colours come when the block does: a long conversation does not pay for the code nobody looks at. */
function whenSeen(el, run) {
    seen ??= new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                seen.unobserve(entry.target);
                entry.target._whenSeen?.();
            }
        },
        { rootMargin: '400px' },
    );
    el._whenSeen = run;
    seen.observe(el);
}

function code(pre) {
    const inner = pre.querySelector('code') ?? pre;
    const language = /language-([\w+#-]+)/.exec(inner.className)?.[1] ?? '';
    const box = document.createElement('div');
    box.className = 'chat-code';
    const head = document.createElement('div');
    head.className = 'chat-code-head';
    const name = document.createElement('span');
    name.textContent = language;
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = 'Copy';
    button.addEventListener('click', async () => {
        button.textContent = (await copy(inner.textContent)) ? 'Copied' : 'Not copied';
        setTimeout(() => (button.textContent = 'Copy'), 1500);
    });
    head.append(name, button);
    pre.replaceWith(box);
    box.append(head, pre);
    if (language) whenSeen(box, async () => (await import('./chat-highlight')).highlight(inner, language.toLowerCase()));
}

export function dress(root) {
    root.querySelectorAll('pre').forEach((pre) => {
        if (!pre.closest('.chat-code')) code(pre);
    });
    root.querySelectorAll('table').forEach((table) => {
        if (table.parentElement.classList.contains('chat-table')) return;
        const box = document.createElement('div');
        box.className = 'chat-table';
        table.replaceWith(box);
        box.append(table);
    });
}

/**
 * The row of a tool: closed it says what was done; opened, what went in and what
 * came out is asked of the server (Chat::toolBody), so a long conversation does
 * not carry every file its agent read. Which rows are open outlives the row: a
 * command opened while it runs stays open when it ends.
 */
const opened = new Map();

function toolRow(id, state, details) {
    return {
        open: opened.get(id) ?? details,
        body: '',
        failed: false,

        init() {
            // "Details" opens every row: each asks for its body when it comes on screen
            if (this.open) whenSeen(this.$el, () => this.load());
        },

        toggle() {
            this.open = !this.open;
            opened.set(id, this.open);
            if (this.open) this.load();
        },

        async load() {
            if (this.body !== '') return;
            this.failed = false;
            try {
                this.body = await this.$wire.toolBody(id);
                this.$nextTick(() => this.$refs.body && dress(this.$refs.body));
            } catch {
                this.failed = true;
            }
        },
    };
}

/** "Copy" on a message: its Markdown as it was written, asked when it is wanted. */
function copyMessage(id) {
    return {
        copied: false,
        async copy() {
            this.copied = await copy(this.$wire.source(id));
            setTimeout(() => (this.copied = false), 1500);
        },
    };
}

/** Seconds since something started, counted here: the server said how many had passed when it was drawn. */
function elapsed(seconds) {
    const from = Date.now() - seconds * 1000;
    let timer = null;

    return {
        shown: '',
        init() {
            const tick = () => {
                const s = Math.max(0, Math.round((Date.now() - from) / 1000));
                this.shown = s < 60 ? `${s}s` : `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s`;
            };
            tick();
            timer = setInterval(tick, 1000);
        },
        destroy() {
            clearInterval(timer);
        },
    };
}

const register = () => {
    window.Alpine.directive('prose', (el) => dress(el));
    window.Alpine.data('toolRow', toolRow);
    window.Alpine.data('copyMessage', copyMessage);
    window.Alpine.data('elapsed', elapsed);
};

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
