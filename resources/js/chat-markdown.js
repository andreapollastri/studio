/**
 * The agent's text while it is typed, as Markdown: the same page the server
 * draws once the message is stored (App\Chat\Markdown), so nothing jumps when
 * one takes the place of the other. Raw HTML is dropped, a link opens beside
 * Studio, an image stays a link, a fence still open is already code.
 */
import { Marked } from 'marked';

const escape = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

function anchor(href, label) {
    if (!/^(https?:\/\/|mailto:)/i.test(href)) return `<span title="${escape(href)}">${label}</span>`;

    return `<a href="${escape(href)}" target="_blank" rel="noopener noreferrer nofollow">${label}</a>`;
}

const marked = new Marked({
    gfm: true,
    async: false,
    renderer: {
        html: () => '',
        link({ href, tokens }) {
            return anchor(href, this.parser.parseInline(tokens));
        },
        image({ href, text }) {
            return anchor(href, escape(text || href));
        },
    },
});

export function markdown(text) {
    try {
        return marked.parse(tidy(text));
    } catch {
        return `<p>${escape(text)}</p>`;
    }
}

/** What is only half written yet, and would flash as something else: the start of a table row, a lone marker of emphasis. */
export function tidy(text) {
    const cut = text.lastIndexOf('\n') + 1;
    const last = text.slice(cut);
    // inside a fence every character is code
    if ((text.match(/^ {0,3}(```|~~~)/gm) ?? []).length % 2 === 1) return text;
    // "[label](https://exam": a link still being written shows its label
    const open = /\[([^\]\n]*)\]\([^)\s]*$/.exec(last);
    if (open) return text.slice(0, cut + open.index) + open[1];
    // "**bol": bold from the first letter
    if ((last.match(/\*\*/g) ?? []).length % 2 === 1) return /\*\*\s*$/.test(last) ? text.replace(/\*\*\s*$/, '') : `${text}**`;
    if ((last.match(/`/g) ?? []).length % 2 === 1) return `${text}\``;

    return text;
}
