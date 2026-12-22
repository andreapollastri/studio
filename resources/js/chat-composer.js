/**
 * The chat's input, as Claude Code's own: Enter sends (Shift+Enter is a new
 * line; on a touch screen Enter is, and the button sends), focusing it starts the CLI for the next turn ahead of time. "/" at the
 * start opens the skills and commands this conversation can start, read once
 * from the bridge through Livewire (Chat::skills): in the list, Enter or a click
 * starts the highlighted one at once, Tab writes it out so a request can follow,
 * Esc closes it. "@" finds a file of the workspace by name.
 *
 * While a turn runs, Enter queues the next message; ⌘/Ctrl+Enter interrupts
 * and sends it as soon as the agent is free (Chat::sendNow), or allows what the
 * agent asks when nothing is written; Esc stops it.
 * Shift+Tab goes to the next mode, ↑ in an empty input brings back what was
 * said before. Files come pasted, dropped or picked, and wait above the text;
 * what was typed and not sent is kept in this browser.
 */
import { commandAt, fitted, mentionAt, putMention, rankSkills } from './chat-mention';

/** Fingers only: no mouse, no keyboard of its own. */
const TOUCH = window.matchMedia?.('(hover: none) and (pointer: coarse)');

/** Over this a picture is made smaller before it goes: past 3.75 MB the model does not take it at all. */
const HEAVY = 3 * 1024 * 1024;

async function lighter(file) {
    if (!/^image\/(png|jpeg|webp)$/.test(file.type)) return file;
    try {
        const bitmap = await createImageBitmap(file);
        const { width, height, scaled } = fitted(bitmap.width, bitmap.height);
        if (!scaled && file.size <= HEAVY) return file;
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').drawImage(bitmap, 0, 0, width, height);
        // text in a screenshot stays sharp as a png; one still too heavy goes as a jpeg
        let blob = file.type === 'image/png' ? await new Promise((done) => canvas.toBlob(done, 'image/png')) : null;
        if (!blob || blob.size > HEAVY) blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.88));
        if (!blob || blob.size >= file.size) return file;

        return new File([blob], blob.type === file.type ? file.name : file.name.replace(/\.\w+$/, '') + '.jpg', { type: blob.type });
    } catch {
        return file;
    }
}

function chatComposer() {
    let all = null;
    let warmed = false;
    let asked = 0;
    let typing = null;
    let said = [];
    let back = -1;
    let key = '';
    let handing = false;
    let during = null;

    return {
        /** The list over the input: 'skills' or 'files', or none. */
        menu: null,
        loading: false,
        problem: '',
        found: [],
        query: '',
        shown: [],
        index: 0,
        /** Something is written: the button sends; without, while the agent works, it stops it. */
        filled: false,
        /** Files on their way: { name, progress }. */
        sending: null,
        dragging: false,
        /** Why a file did not get here. */
        trouble: '',

        get open() {
            return this.menu !== null;
        },

        init() {
            key = `studio.draft.${this.$root.dataset.conversation}`;
            const kept = window.localStorage?.getItem(key) ?? '';
            const input = this.$refs.input;
            if (kept && input && input.value === '') this.put(kept, { focus: false });
            this.filled = (input?.value ?? '').trim() !== '';
            this.size();
        },

        busy() {
            return this.$root.dataset.busy === '1';
        },

        /** About to write: Claude Code starts for the next turn now (Chat::warm), once per visit. */
        warm() {
            if (warmed) return;
            warmed = true;
            this.$wire.warm();
        },

        /** As tall as the text, for the browsers that do not do it by themselves (field-sizing). */
        size() {
            const input = this.$refs.input;
            if (!input || window.CSS?.supports?.('field-sizing', 'content')) return;
            input.style.height = 'auto';
            input.style.height = `${input.scrollHeight}px`;
        },

        keep(text) {
            clearTimeout(typing);
            typing = setTimeout(() => {
                try {
                    if (text.trim() === '') window.localStorage?.removeItem(key);
                    else window.localStorage?.setItem(key, text);
                } catch {
                    /* no room, or no storage: the draft lives in the page alone */
                }
            }, 300);
        },

        async typed(event) {
            const { value, selectionStart } = event.target;
            this.warm();
            if (handing) during = value;
            this.filled = value.trim() !== '';
            this.keep(value);
            this.size();
            back = -1;

            const command = commandAt(value);
            if (command !== null) {
                await this.skills(command);
                return;
            }
            const mention = mentionAt(value, selectionStart);
            if (mention !== null) {
                await this.files(mention.query);
                return;
            }
            this.menu = null;
        },

        async skills(query) {
            if (this.menu !== 'skills') this.shown = [];
            this.menu = 'skills';
            this.query = query;
            if (all === null && !this.loading) {
                this.loading = true;
                this.problem = '';
                try {
                    const answer = await this.$wire.skills();
                    this.problem = answer?.error ?? '';
                    // kept for this page only when there is something: a failure or an empty list asks again next time
                    const found = answer?.skills ?? [];
                    all = found.length > 0 ? found : null;
                    this.found = found;
                } catch (error) {
                    this.problem = error?.message || 'The skills could not be read.';
                    this.found = [];
                }
                this.loading = false;
            }
            if (this.menu !== 'skills') return;
            this.shown = rankSkills(all ?? this.found ?? [], this.query);
            this.index = 0;
        },

        async files(query) {
            if (this.menu !== 'files') this.shown = [];
            this.menu = 'files';
            this.query = query;
            this.problem = '';
            const turn = ++asked;
            this.loading = this.shown.length === 0;
            await new Promise((wait) => setTimeout(wait, 90));
            // another letter came meanwhile: its own search answers
            if (turn !== asked) return;
            try {
                const files = await this.$wire.searchFiles(query);
                if (turn !== asked || this.menu !== 'files') return;
                this.shown = files ?? [];
            } catch {
                if (turn !== asked) return;
                this.shown = [];
            }
            this.loading = false;
            this.index = 0;
        },

        key(event) {
            if (event.isComposing) return;
            if (this.open && this.shown.length > 0) {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    const step = event.key === 'ArrowDown' ? 1 : -1;
                    this.index = (this.index + step + this.shown.length) % this.shown.length;
                    this.$nextTick(() => this.$refs.menu?.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }));
                    return;
                }
                if ((event.key === 'Enter' && !event.shiftKey) || (event.key === 'Tab' && !event.shiftKey)) {
                    event.preventDefault();
                    this.choose(this.shown[this.index], event.key === 'Tab');
                    return;
                }
            }
            if (event.key === 'Escape') {
                if (this.open) {
                    event.preventDefault();
                    this.menu = null;
                } else if (this.busy()) {
                    event.preventDefault();
                    this.stop();
                }
                return;
            }
            if (event.key === 'Tab' && event.shiftKey) {
                event.preventDefault();
                this.nextMode();
                return;
            }
            if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                this.recall(event);
                return;
            }
            // a phone's keyboard has no Shift+Enter: there Enter is a new line, and the button sends
            if (event.key === 'Enter' && !event.shiftKey && !event.altKey && !(TOUCH?.matches && !event.metaKey && !event.ctrlKey)) {
                event.preventDefault();
                // ⌘/Ctrl+Enter on an empty input: what the agent asks to do is allowed
                const { permission } = this.$root.dataset;
                if ((event.metaKey || event.ctrlKey) && permission && !this.filled) {
                    this.$wire.allow(permission);
                    return;
                }
                // ⌘/Ctrl+Enter while busy: interrupt and send now
                if ((event.metaKey || event.ctrlKey) && this.busy()) {
                    this.sendNow();
                    return;
                }
                this.send();
            }
        },

        /** One of the list: a file goes in the text, a skill starts (or is written out, for a request after it). */
        choose(item, write = false) {
            if (this.menu === 'files') {
                const input = this.$refs.input;
                const mention = mentionAt(input.value, input.selectionStart);
                if (mention === null) return;
                const next = putMention(input.value, input.selectionStart, mention.start, item.path, item.type);
                this.put(next.text, { caret: next.caret });
                if (item.type === 'dir') this.files(`${item.path}/`);
                return;
            }
            if (write) {
                this.put(`/${item.name} `);
                return;
            }
            this.put(`/${item.name}`);
            this.send();
        },

        /** What the person said before, newest first: ↑ in an empty input, ↓ to come back. */
        recall(event) {
            const input = this.$refs.input;
            if (back === -1) {
                if (event.key === 'ArrowDown' || input.value !== '') return;
                said = [...document.querySelectorAll('#chat-messages [data-said]')].map((el) => el.textContent.trim()).filter(Boolean).reverse();
            }
            const next = back + (event.key === 'ArrowUp' ? 1 : -1);
            if (next >= said.length || said.length === 0) return;
            event.preventDefault();
            back = next;
            const at = back;
            this.put(back === -1 ? '' : said[back]);
            back = at;
        },

        put(text, { caret = text.length, focus = true } = {}) {
            const input = this.$refs.input;
            if (!input) return;
            input.value = text;
            this.$wire.draft = text;
            this.menu = null;
            this.filled = text.trim() !== '';
            this.keep(text);
            this.size();
            if (!focus) return;
            input.focus();
            input.setSelectionRange(caret, caret);
        },

        nextMode() {
            const modes = JSON.parse(this.$root.dataset.modes || '[]');
            if (modes.length < 2) return;
            this.$wire.changeMode(modes[(modes.indexOf(this.$root.dataset.mode) + 1) % modes.length]);
        },

        stop() {
            this.$wire.interrupt();
        },

        /** The round button: sends what is written, or stops the agent when there is nothing. */
        press() {
            if (!this.filled && this.busy() && this.$root.dataset.attached !== '1') this.stop();
            else this.send();
        },

        async send() {
            await this.hand((wire) => wire.send());
        },

        async sendNow() {
            await this.hand((wire) => wire.sendNow());
        },

        async hand(deliver) {
            const input = this.$refs.input;
            const text = input?.value ?? '';
            if (text.trim() === '' && this.$root.dataset.attached !== '1') return;
            // workspace stopped, conversation closed, or a file still on its way
            if (input.disabled || this.sending) return;

            this.$wire.draft = text;
            this.menu = null;
            warmed = false;
            back = -1;

            // clear at once so a poll cannot restore the old draft over what was just sent
            input.value = '';
            this.filled = false;
            this.keep('');
            this.size();
            // on the page before the server answers: a queued one shows over the input instead
            if (!this.busy()) this.outgoing = text;
            this.$dispatch('chat-sent');
            handing = true;
            during = null;
            try {
                await deliver(this.$wire);
            } catch {
                this.put(text);
            } finally {
                this.outgoing = '';
                handing = false;
            }
            // the answer empties the input: what was typed while it came is put back
            if (during !== null && input.value === '') {
                this.put(during);
                return;
            }
            // refused (too long, the workspace stopped): the server kept it, the input shows it again
            if ((this.$wire.draft ?? '') !== '' && input.value === '') this.put(text);
        },

        pasted(event) {
            const files = [...(event.clipboardData?.files ?? [])];
            if (files.length === 0) return;
            event.preventDefault();
            this.attach(files);
        },

        dropped(event) {
            this.dragging = false;
            this.attach([...(event.dataTransfer?.files ?? [])]);
        },

        async attach(list) {
            if (list.length === 0 || this.sending || this.$refs.input?.disabled) return;
            this.trouble = '';
            this.sending = { name: list.length === 1 ? list[0].name : `${list.length} files`, progress: 0 };
            try {
                const files = await Promise.all(list.map(lighter));
                await new Promise((resolve, reject) =>
                    this.$wire.uploadMultiple('uploads', files, resolve, reject, (event) => {
                        this.sending = { ...this.sending, progress: event.detail.progress };
                    }),
                );
            } catch {
                this.trouble = 'The upload failed.';
            } finally {
                this.sending = null;
                this.$refs.input?.focus();
            }
        },
    };
}

const register = () => window.Alpine.data('chatComposer', chatComposer);

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
