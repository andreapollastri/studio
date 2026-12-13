/**
 * "Sign in to Codex" on Settings → Accounts: the official `codex login` of
 * OpenAI's unmodified CLI, running as the person in their own home on the
 * server, shown in a terminal. A server has no browser to come back to, so the
 * CLI signs in with a device code: it prints a page to open and a short code
 * to type there, and waits. The login stays in the folder of that plan
 * (~/.codex, ~/.codex-<slug>). Studio is the terminal and nothing more: the
 * code is typed on OpenAI's page, never into a field of Studio's, and nothing
 * of the exchange is kept.
 */
import { readDeviceSignIn } from './device-sign-in';
import { FONT, loadXterm, THEME } from './xterm';

function codexLogin() {
    let term = null;
    let fit = null;
    let ws = null;
    let screen = '';
    let watchdog = null;
    let runs = 0;

    return {
        state: 'idle',
        step: null,
        boxId: 'codex-login-terminal',
        error: null,
        link: null,
        code: null,
        copied: false,
        exitCode: null,
        account: null,

        async start(account = undefined) {
            if (account !== undefined) this.account = account;
            this.reset();
            this.state = 'connecting';
            this.step = 'ticket';
            const run = ++runs;
            watchdog = setTimeout(() => {
                if (run !== runs || this.state !== 'connecting') return;
                this.fail({
                    ticket: 'Studio did not answer: reload the page and try again.',
                    terminal: 'The terminal could not be loaded: reload the page and try again.',
                    socket: 'The sign-in service did not answer. Is the studio-ssh service running on the server?',
                    codex: 'Codex did not start on the server. Check that it is installed (Administration → System).',
                }[this.step] ?? 'The sign-in did not start.');
            }, 20000);

            try {
                const info = await this.$wire.codexLoginTicket(this.account);
                if (run !== runs) return;
                if (!info?.ticket) {
                    this.state = 'idle';
                    this.$flux?.modal('codex-login').close();
                    return;
                }

                this.step = 'terminal';
                const { Terminal, FitAddon, WebLinksAddon } = await loadXterm();
                const box = document.getElementById(this.boxId);
                if (!box) throw new Error('terminal box missing');
                box.replaceChildren();
                term = new Terminal({ cursorBlink: true, fontFamily: FONT, fontSize: 13, lineHeight: 1.15, scrollback: 2000, theme: THEME });
                fit = new FitAddon();
                term.loadAddon(fit);
                term.loadAddon(new WebLinksAddon((event, uri) => window.open(uri, '_blank', 'noopener')));
                term.open(box);
                await new Promise((resolve) => requestAnimationFrame(() => resolve()));
                try { fit.fit(); } catch {}
                term.onData((data) => this.send(data));

                this.step = 'socket';
                const url = `${info.url}?ticket=${encodeURIComponent(info.ticket)}&cols=${term.cols}&rows=${term.rows}`;
                ws = new WebSocket(url);
                ws.onopen = () => { if (run === runs) this.step = 'codex'; };
                ws.onmessage = (event) => {
                    let message;
                    try { message = JSON.parse(event.data); } catch { return; }

                    if (message.type === 'data') {
                        term.write(message.data);
                        this.spot(message.data);
                        if (this.state === 'connecting') this.state = 'running';
                    } else if (message.type === 'status') {
                        this.state = 'running';
                        clearTimeout(watchdog);
                        term.focus();
                    } else if (message.type === 'error') {
                        this.fail(message.message);
                    } else if (message.type === 'exit') {
                        this.exitCode = message.code;
                        if (message.code === 0) {
                            this.state = 'done';
                        } else {
                            this.fail(this.error || 'The sign-in did not complete. If OpenAI refused the code, turn on "device code login" in your ChatGPT security settings and try again.');
                        }
                        this.$wire.refreshCodex(this.account);
                    }
                };
                ws.onerror = () => {};
                ws.onclose = (event) => {
                    if (run !== runs) return;
                    if (this.state === 'connecting' || this.state === 'running') {
                        this.fail(this.error || (event.code === 1006
                            ? 'The sign-in service cannot be reached. Is the studio-ssh service running on the server?'
                            : (event.reason || 'The sign-in stopped.')));
                    }
                };
            } catch (error) {
                console.error('[codex-login]', error);
                if (run === runs) this.fail('The sign-in could not start: ' + (error?.message ?? error));
            }
        },

        fail(message) {
            clearTimeout(watchdog);
            this.state = 'error';
            this.error = message;
        },

        /** The page to open and the code to type there, as soon as the terminal has shown them. */
        spot(chunk) {
            screen = (screen + chunk).slice(-8000);
            if (this.link && this.code) return;
            const found = readDeviceSignIn(screen);
            this.link ??= found.link;
            this.code ??= found.code;
        },

        async copyCode() {
            if (!this.code) return;
            try {
                await navigator.clipboard.writeText(this.code);
                this.copied = true;
                setTimeout(() => { this.copied = false; }, 2000);
            } catch {
                // no clipboard here: the code is on the page, and in the terminal, to type by hand
            }
        },

        focusTerminal() {
            term?.focus();
        },

        send(data) {
            if (ws?.readyState === WebSocket.OPEN) ws.send(JSON.stringify({ type: 'data', data }));
        },

        reset() {
            clearTimeout(watchdog);
            try { ws?.close(1000); } catch {}
            try { term?.dispose(); } catch {}
            ws = null; term = null; fit = null; screen = '';
            this.error = null; this.link = null; this.code = null; this.copied = false; this.exitCode = null;
        },

        stop() {
            runs++;
            this.reset();
            if (this.state !== 'done') this.state = 'idle';
        },

        destroy() {
            this.stop();
        },
    };
}

const register = () => window.Alpine.data('codexLogin', codexLogin);

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
