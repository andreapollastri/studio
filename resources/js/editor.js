/**
 * The editor behind the Files tab: Monaco, the editor of VS Code, loaded on
 * first use so the rest of Studio stays light. Livewire owns the tree and the
 * disk; this Alpine component owns the open tabs and their unsaved text.
 *
 * Where the installation has a completion model (Administration → Local
 * inference), the editor suggests the rest of a line in grey while one types:
 * Tab takes it, Esc leaves it. The text around the cursor goes to that model on
 * the server itself, never to a provider.
 */
import { around, fetchCompletion, toBase64 } from './code-completion';
import './file-drop';

const LANGUAGES = {
    php: 'php', js: 'javascript', mjs: 'javascript', cjs: 'javascript', jsx: 'javascript', ts: 'typescript', tsx: 'typescript',
    json: 'json', lock: 'json', css: 'css', scss: 'scss', less: 'less', html: 'html', htm: 'html', vue: 'html', xml: 'xml', svg: 'xml',
    md: 'markdown', yml: 'yaml', yaml: 'yaml', sh: 'shell', bash: 'shell', sql: 'sql', env: 'ini', ini: 'ini', toml: 'ini', txt: 'plaintext',
    py: 'python', rb: 'ruby', go: 'go', rs: 'rust', java: 'java', kt: 'kotlin', swift: 'swift', c: 'c', h: 'c', cpp: 'cpp', cs: 'csharp', graphql: 'graphql',
};

export function languageFor(path) {
    const name = String(path).split('/').pop().toLowerCase();
    if (name === 'dockerfile') return 'dockerfile';
    if (name.startsWith('.env')) return 'ini';
    if (name.endsWith('.blade.php')) return 'php';
    const ext = name.includes('.') ? name.split('.').pop() : '';
    return LANGUAGES[ext] ?? 'plaintext';
}

let monacoPromise = null;

/** Monaco 0.57 finds its workers itself through import.meta.url, which Vite bundles. */
function loadMonaco() {
    if (!monacoPromise) monacoPromise = import('monaco-editor');
    return monacoPromise;
}

const isDark = () => document.documentElement.classList.contains('dark');

// ---------------------------------------------------------------- code completion

// One provider for every editor of the page (the SSH page has one per host): where to ask, and
// whether this person wants it, which their browser remembers.
const COMPLETION_KEY = 'studio.editor.completion';
const completion = { url: null, token: null, registered: false };

function completionWanted() {
    try {
        return window.localStorage.getItem(COMPLETION_KEY) !== 'off';
    } catch {
        return true;
    }
}

/** Resolves after a pause in the typing; false when another keystroke came first. */
function settled(token, ms) {
    return new Promise((resolve) => {
        const timer = setTimeout(() => { listener.dispose(); resolve(true); }, ms);
        const listener = token.onCancellationRequested(() => { clearTimeout(timer); listener.dispose(); resolve(false); });
    });
}

function registerCompletion(monaco) {
    if (completion.registered) return;
    completion.registered = true;
    const none = { items: [] };

    monaco.languages.registerInlineCompletionsProvider('*', {
        async provideInlineCompletions(model, position, context, token) {
            if (!completion.url || !completionWanted()) return none;
            // typed, not asked for: wait for the hands to stop (asked for with the shortcut, answer at once)
            const automatic = context.triggerKind === monaco.languages.InlineCompletionTriggerKind.Automatic;
            if (automatic && !(await settled(token, 350))) return none;

            const { prefix, suffix } = around(model.getValue(), model.getOffsetAt(position));
            if (prefix.trim() === '') return none;

            const controller = new AbortController();
            const cancelled = token.onCancellationRequested(() => controller.abort());
            try {
                const insertText = await fetchCompletion(completion, prefix, suffix, controller.signal, window.fetch.bind(window));
                if (!insertText || token.isCancellationRequested) return none;
                return { items: [{ insertText, range: new monaco.Range(position.lineNumber, position.column, position.lineNumber, position.column) }] };
            } catch {
                // no suggestion is never an error: the model was busy, or the keystroke moved on
                return none;
            } finally {
                cancelled.dispose();
            }
        },
        disposeInlineCompletions() {},
        freeInlineCompletions() {},
    });
}

// A phone (the md breakpoint of resources/css/app.css): the tree lays over the editor.
const isPhone = () => window.matchMedia('(width < 48rem)').matches;

/**
 * scope keeps the models of this editor apart from another's on the same page (the SSH page has one per host).
 * completing is { url, token } where the installation completes code, null where it does not.
 */
function studioEditor(scope = '', completing = null) {
    // Monaco objects stay out of Alpine's reactive proxy: only tabs, active, saving and message are reactive.
    let monaco = null;
    let editor = null;
    const models = new Map();
    const uriOf = (path) => monaco.Uri.file(scope ? `/${scope}/${path}` : `/${path}`);

    return {
        tabs: [],
        active: null,
        tree: true,
        saving: false,
        message: '',
        // code completion: whether the installation has it, and whether this person wants it
        canComplete: Boolean(completing && completing.url),
        completes: completionWanted(),

        async init() {
            monaco = await loadMonaco();
            if (this.canComplete) {
                completion.url = completing.url;
                completion.token = completing.token;
                registerCompletion(monaco);
            }
            editor = monaco.editor.create(this.$refs.editor, {
                automaticLayout: true,
                theme: isDark() ? 'vs-dark' : 'vs',
                fontSize: 13,
                minimap: { enabled: false },
                scrollBeyondLastLine: false,
                tabSize: 4,
                renderWhitespace: 'selection',
                inlineSuggest: { enabled: true },
                // a narrow screen: wrap the lines and keep the gutter thin
                ...(isPhone() ? { wordWrap: 'on', lineNumbersMinChars: 3, folding: false, glyphMargin: false, lineDecorationsWidth: 4 } : {}),
            });
            editor.addCommand(monaco.KeyMod.CtrlCmd | monaco.KeyCode.KeyS, () => this.save());
            editor.onDidChangeModelContent(() => {
                const tab = this.current();
                if (tab && !tab.dirty) tab.dirty = true;
            });
            new MutationObserver(() => monaco.editor.setTheme(isDark() ? 'vs-dark' : 'vs')).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
            window.addEventListener('beforeunload', (event) => {
                if (this.tabs.some((tab) => tab.dirty)) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
            if (this.active && models.has(this.active)) this.show(this.active);
        },

        current() {
            return this.tabs.find((tab) => tab.path === this.active) ?? null;
        },

        /** The person's own switch for the grey suggestions, kept in this browser. */
        toggleCompletion() {
            this.completes = !this.completes;
            try {
                window.localStorage.setItem(COMPLETION_KEY, this.completes ? 'on' : 'off');
            } catch {
                // a browser that keeps nothing: the switch holds until the page goes
            }
        },

        async openFile({ path, content, hash }) {
            await loadMonaco();
            let tab = this.tabs.find((candidate) => candidate.path === path);
            if (!tab) {
                models.set(path, monaco.editor.createModel(content, languageFor(path), uriOf(path)));
                tab = { path, hash, dirty: false };
                this.tabs.push(tab);
            } else if (!tab.dirty && tab.hash !== hash) {
                models.get(path).setValue(content);
                tab.hash = hash;
            }
            this.show(path);
            if (isPhone()) this.tree = false;
        },

        show(path) {
            this.active = path;
            this.message = '';
            if (editor && models.has(path)) {
                editor.setModel(models.get(path));
                editor.focus();
            }
        },

        async close(path) {
            const tab = this.tabs.find((candidate) => candidate.path === path);
            if (!tab) return;
            if (tab.dirty && !(await window.studioDialog.confirm({
                title: `Discard the changes to ${path.split('/').pop()}?`,
                body: `${path} has changes that are not saved; closing the tab loses them.`,
                confirm: 'Discard',
                danger: true,
            }))) return;
            this.drop(path);
        },

        drop(path) {
            models.get(path)?.dispose();
            models.delete(path);
            this.tabs = this.tabs.filter((tab) => tab.path !== path);
            if (this.active !== path) return;
            const next = this.tabs[this.tabs.length - 1];
            if (next) {
                this.show(next.path);
            } else {
                this.active = null;
                editor?.setModel(null);
            }
        },

        async save() {
            const tab = this.current();
            if (!tab || this.saving || !models.has(tab.path)) return;
            this.saving = true;
            this.message = '';
            try {
                const result = await this.$wire.save(tab.path, toBase64(models.get(tab.path).getValue()), tab.hash);
                if (result && result.ok) {
                    tab.hash = result.hash;
                    tab.dirty = false;
                    this.message = 'Saved';
                    setTimeout(() => { if (this.message === 'Saved') this.message = ''; }, 2000);
                } else {
                    this.message = (result && result.error) || 'Could not save.';
                }
            } catch (error) {
                this.message = (error && error.message) || 'Could not save.';
            } finally {
                this.saving = false;
            }
        },

        renamed({ oldPath: from, newPath: to }) {
            for (const tab of [...this.tabs]) {
                if (tab.path !== from && !tab.path.startsWith(from + '/')) continue;
                const path = to + tab.path.slice(from.length);
                const old = models.get(tab.path);
                const fresh = monaco.editor.createModel(old.getValue(), languageFor(path), uriOf(path));
                models.delete(tab.path);
                models.set(path, fresh);
                const wasActive = this.active === tab.path;
                tab.path = path;
                if (wasActive) {
                    this.active = path;
                    editor.setModel(fresh);
                }
                old.dispose();
            }
        },

        /** Before the tree moves to another folder (the SSH page's path bar): the tabs close, unsaved ones after asking. */
        async leaveFolder() {
            const dirty = this.tabs.filter((tab) => tab.dirty);
            if (dirty.length && !(await window.studioDialog.confirm({
                title: dirty.length === 1 ? `Discard the changes to ${dirty[0].path.split('/').pop()}?` : `Discard the changes to ${dirty.length} files?`,
                body: 'Going to another folder closes the open files; what is not saved is lost.',
                confirm: 'Discard',
                danger: true,
            }))) return false;
            this.reset();
            return true;
        },

        reset() {
            for (const tab of [...this.tabs]) this.drop(tab.path);
        },

        removed({ path }) {
            for (const tab of [...this.tabs]) {
                if (tab.path === path || tab.path.startsWith(path + '/')) this.drop(tab.path);
            }
        },
    };
}

const register = () => window.Alpine.data('studioEditor', studioEditor);

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
