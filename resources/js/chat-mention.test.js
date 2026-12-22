import assert from 'node:assert/strict';
import test from 'node:test';
import { commandAt, fitted, mentionAt, putMention, rankSkills } from './chat-mention.js';

test('"@" asks for a file at the start of a word, not inside an address', () => {
    assert.deepEqual(mentionAt('look at @app/Us', 15), { query: 'app/Us', start: 8 });
    assert.deepEqual(mentionAt('@', 1), { query: '', start: 0 });
    assert.deepEqual(mentionAt('(@User', 6), { query: 'User', start: 1 });
    assert.equal(mentionAt('write to me@host', 16), null);
    assert.equal(mentionAt('@User is done', 13), null);
    // the caret counts, not the end of the text
    assert.deepEqual(mentionAt('fix @Us please', 7), { query: 'Us', start: 4 });
});

test('a file takes the place of what was typed; a folder goes on', () => {
    assert.deepEqual(putMention('fix @Us please', 7, 4, 'app/User.php', 'file'), { text: 'fix @app/User.php please', caret: 18 });
    assert.deepEqual(putMention('@ap', 3, 0, 'app', 'dir'), { text: '@app/', caret: 5 });
});

test('"/" opens the skills only at the start, while the name is typed', () => {
    assert.equal(commandAt('/Rev'), 'rev');
    assert.equal(commandAt('/review this'), null);
    assert.equal(commandAt('see /etc'), null);
    const skills = [{ name: 'deploy', description: 'Review then ship' }, { name: 'code-review' }, { name: 'review' }, { name: 'other' }];
    assert.deepEqual(rankSkills(skills, 'review').map((skill) => skill.name), ['review', 'code-review', 'deploy']);
});

test('a huge picture is brought down in proportion, a small one left alone', () => {
    assert.deepEqual(fitted(4800, 2400), { width: 2400, height: 1200, scaled: true });
    assert.deepEqual(fitted(800, 600), { width: 800, height: 600, scaled: false });
});
