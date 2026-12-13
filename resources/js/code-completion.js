/**
 * The pure half of the editor's code completion (resources/js/editor.js): what
 * of a file goes to the installation's completion model, and what of its answer
 * is worth showing in grey at the cursor.
 */

/** How much of the file around the cursor the model reads: the server takes no more than this either. */
export const PREFIX_CHARS = 6000;
export const SUFFIX_CHARS = 2000;

/** The text before the cursor and the text after it, cut to what the model reads. */
export function around(text, offset) {
    const source = String(text ?? '');
    const at = Math.max(0, Math.min(source.length, offset));

    return { prefix: source.slice(Math.max(0, at - PREFIX_CHARS), at), suffix: source.slice(at, at + SUFFIX_CHARS) };
}

/**
 * A model that fills in the middle often runs on into what already follows the
 * cursor (the closing brace, the rest of the line): what it repeats of the text
 * after the cursor is cut, so that taking the suggestion never doubles it.
 */
export function withoutOverlap(completion, suffix) {
    const text = String(completion ?? '');
    const after = String(suffix ?? '');
    const most = Math.min(text.length, after.length, 400);

    for (let size = most; size > 0; size--) {
        if (text.endsWith(after.slice(0, size))) return text.slice(0, text.length - size);
    }

    return text;
}

/** What is shown at the cursor: the answer without what it repeats, or nothing when nothing is left. */
export function suggestion(completion, suffix) {
    const text = withoutOverlap(completion, suffix);

    return text.trim() === '' ? '' : text;
}

/** UTF-8 text as base64, so the content reaches the server untouched by any input trimming. */
export function toBase64(text) {
    const bytes = new TextEncoder().encode(text);
    let binary = '';
    for (let i = 0; i < bytes.length; i += 0x8000) binary += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
    return btoa(binary);
}

/**
 * Ask the server for what comes at the cursor. Empty when it has nothing to say: a
 * model that is busy, a keystroke that moved on, a session that ended.
 */
export async function fetchCompletion({ url, token }, prefix, suffix, signal, fetcher = globalThis.fetch) {
    const response = await fetcher(url, {
        method: 'POST',
        signal,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token ?? '' },
        body: JSON.stringify({ prefix: toBase64(prefix), suffix: toBase64(suffix) }),
    });
    if (!response.ok) return '';
    const data = await response.json();

    return suggestion(typeof data.completion === 'string' ? data.completion : '', suffix);
}
