import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readDeviceSignIn } from './device-sign-in.js';

// what `codex login --device-auth` prints (Codex 0.177), colours and carriage returns included
const SCREEN = [
    '\x1b[1mWelcome to Codex\x1b[0m [v0.177.4]\r\n',
    "OpenAI's command-line coding agent\r\n\r\n",
    'Follow these steps to sign in with ChatGPT using device code authorization:\r\n\r\n',
    '1. Open this link in your browser and sign in to your account\r\n',
    '   \x1b[94mhttps://auth.openai.com/codex/device\x1b[0m\r\n\r\n',
    '2. Enter this one-time code \x1b[90m(expires in 15 minutes)\x1b[0m\r\n',
    '   \x1b[94mYKR0-RPC1F\x1b[0m\r\n\r\n',
    'Continue only if you started this login in Codex. If a website or another person gave you this code, cancel.\r\n',
].join('');

test('the page to open and the one-time code are read off what the terminal showed', () => {
    assert.deepEqual(readDeviceSignIn(SCREEN), { link: 'https://auth.openai.com/codex/device', code: 'YKR0-RPC1F' });
});

test('the link comes first, the code a moment later: each is found as soon as it is there', () => {
    const upToLink = SCREEN.slice(0, SCREEN.indexOf('2. Enter'));
    assert.deepEqual(readDeviceSignIn(upToLink), { link: 'https://auth.openai.com/codex/device', code: null });
    assert.deepEqual(readDeviceSignIn('Welcome to Codex [v0.177.4]\r\n'), { link: null, code: null });
});

test('nothing but a code alone on its line is taken for one, and no page that is not OpenAI\'s', () => {
    assert.equal(readDeviceSignIn('error: request ABCD-EFGH failed\r\n').code, null);
    assert.equal(readDeviceSignIn('see https://evil.example/auth.openai.com/codex/device\r\n').link, null);
    assert.equal(readDeviceSignIn('   ABCD-12345   \r\n').code, 'ABCD-12345');
});
