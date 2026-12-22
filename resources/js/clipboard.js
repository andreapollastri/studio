/**
 * Text to the clipboard, also when it is still on its way (a promise): Safari
 * only allows the write started by the click itself. Without the clipboard API
 * (a Studio opened over plain http) a hidden field does it.
 */
export async function copy(text) {
    const later = typeof text?.then === 'function';
    if (later && window.ClipboardItem && navigator.clipboard?.write) {
        try {
            await navigator.clipboard.write([new ClipboardItem({ 'text/plain': text.then((value) => new Blob([value], { type: 'text/plain' })) })]);
            return true;
        } catch {
            /* a browser that takes no promise there: wait for it, then write it */
        }
    }

    const value = String((await text) ?? '');
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(value);
            return true;
        }
    } catch {
        /* refused: the field below may still do */
    }

    const field = document.createElement('textarea');
    field.value = value;
    field.style.cssText = 'position:fixed;opacity:0';
    document.body.append(field);
    field.select();
    const done = document.execCommand('copy');
    field.remove();

    return done;
}
