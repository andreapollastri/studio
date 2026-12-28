import assert from 'node:assert/strict';
import test from 'node:test';
import { markdown, tidy } from './chat-markdown.js';

test('raw HTML never reaches the page, whatever the agent was talked into writing', () => {
    for (const text of ['<img src=x onerror=alert(1)>', 'a <script>alert(1)</script> b', '<div onclick="x()">c</div>', '[x](javascript:alert(1))', '![x](javascript:alert(1))']) {
        const html = markdown(text);
        assert.doesNotMatch(html, /<(img|script|div)|href="javascript|onerror=/i, text);
    }
    assert.match(markdown('`<b>`'), /&lt;b&gt;/);
});

test('a link opens beside Studio, an image stays a link, a path of the repository is only text', () => {
    assert.match(markdown('[docs](https://example.com/a?b=1&c=2)'), /<a href="https:\/\/example\.com\/a\?b=1&amp;c=2" target="_blank" rel="noopener noreferrer nofollow">docs<\/a>/);
    assert.match(markdown('![shot](https://example.com/p.png)'), /<a [^>]*>shot<\/a>/);
    assert.doesNotMatch(markdown('[User](app/Models/User.php)'), /<a /);
});

test('what is half written reads as what it is becoming', () => {
    assert.equal(tidy('see **bol'), 'see **bol**');
    assert.equal(tidy('see **'), 'see ');
    assert.equal(tidy('run `php art'), 'run `php art`');
    assert.equal(tidy('see [the docs](https://exa'), 'see the docs');
    assert.equal(tidy('```php\n$a ** 2; `x'), '```php\n$a ** 2; `x');
    assert.match(markdown('```php\n$a = 1;'), /<pre><code class="language-php">\$a = 1;/);
});
