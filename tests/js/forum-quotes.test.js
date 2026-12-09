import test from 'node:test';
import assert from 'node:assert/strict';
import { quoteMarkdown } from '../../resources/assets/js/forumQuotes.js';

test('quotes Unicode and multiline Markdown including existing nested quotes', () => {
    assert.equal(quoteMarkdown('Jörg', 'Äöü\r\n\r\n> Old quote\r**bold**', ':author schrieb:'),
        '> **Jörg schrieb:**\n>\n> Äöü\n> \n> > Old quote\n> **bold**\n\n');
    assert.equal(quoteMarkdown('Álvaro', 'Texto', ':author escribió:'),
        '> **Álvaro escribió:**\n>\n> Texto\n\n');
});

test('author is escaped as literal text and replacement does not interpret dollar patterns', () => {
    const author = '**x** [a](https://example.invalid)\n> <img> & $&';
    const result = quoteMarkdown(author, 'body', ':author wrote:');
    assert.ok(result.includes('\\*\\*x\\*\\* \\[a\\]\\(https://example\\.invalid\\)'));
    assert.ok(result.includes('\\> \\<img\\> &amp; $&amp; wrote:'));
    assert.equal(result.split('\n')[0].startsWith('> **'), true);
    assert.equal(result.split('\n').filter(line => line && !line.startsWith('>')).length, 0);
});

test('every line is inside the quote, including HTML-looking content and blank lines', () => {
    const result = quoteMarkdown('User', 'Text\n\n<script>bad</script>\n# heading', ':author wrote:');
    assert.equal(result, '> **User wrote:**\n>\n> Text\n> \n> <script>bad</script>\n> # heading\n\n');
});
