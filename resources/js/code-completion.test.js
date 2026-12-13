import assert from 'node:assert/strict';
import { test } from 'node:test';
import { PREFIX_CHARS, SUFFIX_CHARS, around, fetchCompletion, suggestion, toBase64, withoutOverlap } from './code-completion.js';

test('the model reads what is around the cursor, not the whole file', () => {
    const file = 'a'.repeat(10000) + '|' + 'b'.repeat(5000);
    const { prefix, suffix } = around(file, 10000);
    assert.equal(prefix.length, PREFIX_CHARS);
    assert.equal(suffix.length, SUFFIX_CHARS);
    assert.ok(prefix.endsWith('a') && suffix.startsWith('|b'));
    assert.deepEqual(around('<?php\n', 6), { prefix: '<?php\n', suffix: '' });
    assert.deepEqual(around('abc', 99), { prefix: 'abc', suffix: '' });
});

test('what the model repeats of the text after the cursor is cut from the suggestion', () => {
    const suffix = '\n    }\n}\n';
    assert.equal(withoutOverlap('return $this->belongsTo(User::class);\n    }', suffix), 'return $this->belongsTo(User::class);');
    assert.equal(withoutOverlap('$user->name)', ');\n'), '$user->name');
    assert.equal(withoutOverlap('return 1;', suffix), 'return 1;');
    assert.equal(withoutOverlap('return 1;', ''), 'return 1;');
});

test('a suggestion that is only what already follows, or only space, is no suggestion', () => {
    assert.equal(suggestion('\n    }', '\n    }\n'), '');
    assert.equal(suggestion('   \n', 'x'), '');
    assert.equal(suggestion('', 'x'), '');
    assert.equal(suggestion('  return 1;', ''), '  return 1;');
});

test('the text reaches the server as base64 of its UTF-8, indentation and line breaks included', () => {
    const text = "    if ($città === 'è') {\n\t";
    assert.equal(Buffer.from(toBase64(text), 'base64').toString('utf8'), text);
    assert.equal(toBase64(''), '');
});

test('the editor asks with the session\'s token, and anything but an answer is no suggestion', async () => {
    const calls = [];
    const answer = (status, body) => async (url, options) => { calls.push({ url, options }); return { ok: status === 200, json: async () => body }; };

    assert.equal(await fetchCompletion({ url: '/editor/complete', token: 'tok' }, 'return ', ';\n', null, answer(200, { completion: '$total;' })), '$total');
    assert.equal(calls[0].url, '/editor/complete');
    assert.equal(calls[0].options.method, 'POST');
    assert.equal(calls[0].options.headers['X-CSRF-TOKEN'], 'tok');
    assert.deepEqual(JSON.parse(calls[0].options.body), { prefix: toBase64('return '), suffix: toBase64(';\n') });

    assert.equal(await fetchCompletion({ url: '/x', token: null }, 'a', '', null, answer(404, {})), '');
    assert.equal(await fetchCompletion({ url: '/x', token: null }, 'a', '', null, answer(200, { completion: null })), '');
});
