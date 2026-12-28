/** The "@" and "/" of the chat's input, as text and a caret: what is being asked for, and what takes its place. */

/** The name being typed after "@" at the caret, or null: an address (me@host) is not one. */
export function mentionAt(text, caret) {
    const match = /(^|[\s([{"'])@([^\s@"'`]*)$/.exec(text.slice(0, caret));

    return match ? { query: match[2], start: caret - match[2].length - 1 } : null;
}

/** The text with the file in place of what was typed, and where the caret goes. */
export function putMention(text, caret, start, path, type) {
    // a folder goes on being typed; a file is done
    const written = `@${path}${type === 'dir' ? '/' : ' '}`;
    const rest = text.slice(caret);
    const next = type !== 'dir' && rest.startsWith(' ') ? rest.slice(1) : rest;

    return { text: text.slice(0, start) + written + next, caret: start + written.length };
}

/** "/" at the very start, while its name is still being typed. */
export function commandAt(text) {
    const match = /^\/(\S*)$/.exec(text);

    return match ? match[1].toLowerCase() : null;
}

/** Skills by name first, then by what they say they do. */
export function rankSkills(skills, query) {
    const rank = (skill) => {
        const name = skill.name.toLowerCase();
        if (name.startsWith(query)) return 0;
        if (name.includes(query)) return 1;
        return (skill.description ?? '').toLowerCase().includes(query) ? 2 : 3;
    };

    return skills
        .map((skill) => [rank(skill), skill])
        .filter(([r]) => r < 3)
        .sort((a, b) => a[0] - b[0])
        .map(([, skill]) => skill);
}

/** The size a picture is brought to before it goes: the model sees no more than this, and the message stays light. */
export const EDGE = 2400;
export function fitted(width, height, edge = EDGE) {
    const scale = Math.min(1, edge / Math.max(width, height, 1));

    return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)), scaled: scale < 1 };
}
