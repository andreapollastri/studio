/**
 * What a device-code sign-in prints in a terminal, read off the screen so that
 * the page can offer it as a button and a code to copy: the page to open, and
 * the one-time code to type there. Codex prints both (`codex login
 * --device-auth`); the terminal still shows them as they came.
 */
const LINK = /https:\/\/(?:auth\.openai\.com|chatgpt\.com)\/[^\s"'<>\x1b\x07]+/;
// the one-time code as the CLI prints it, alone on its line: YKR0-RPC1F
const CODE = /^\s*([A-Z0-9]{4}-[A-Z0-9]{4,6})\s*$/m;
const ESCAPES = /\x1b\[[0-?]*[ -/]*[@-~]|\x1b\][^\x07\x1b]*(?:\x07|\x1b\\)|\x1b[@-Z\\-_]/g;

/** The page and the code in what the terminal showed so far; either may still be missing. */
export function readDeviceSignIn(screen) {
    const text = String(screen).replace(ESCAPES, '').replace(/\r/g, '');

    return { link: text.match(LINK)?.[0] ?? null, code: text.match(CODE)?.[1] ?? null };
}
