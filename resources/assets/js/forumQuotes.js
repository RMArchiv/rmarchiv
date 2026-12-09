// Forum quoting uses the same Markdown format as the reply form.
export function quoteMarkdown(author, body, attribution) {
    // Usernames are literal text, never formatting or link destinations.
    const name = author.replace(/\s+/gu, ' ').trim()
        .replace(/[&]/g, '&amp;')
        .replace(/[\\`*_{}\[\]()#+.!|<>~\-]/g, '\\$&');
    const heading = attribution.replace(':author', () => name);
    const lines = body.replace(/\r\n?/g, '\n').split('\n').map(line => '> ' + line);
    return ['> **' + heading + '**', '>', ...lines].join('\n') + '\n\n';
}

function decodeQuote(encoded) {
    return new TextDecoder().decode(Uint8Array.from(atob(encoded), c => c.charCodeAt(0)));
}

function insertIntoEditor(editor, markdown) {
    // Parse with CKEditor's configured Markdown processor. Insert a model
    // fragment instead of replacing existing editor contents or HTML strings.
    const fragment = editor.data.parse(markdown);
    editor.model.change(writer => {
        const root = editor.model.document.getRoot();
        editor.model.insertContent(fragment, writer.createPositionAt(root, 'end'));
        const paragraph = writer.createElement('paragraph');
        writer.append(paragraph, root);
        writer.setSelection(paragraph, 0);
    });
    editor.updateSourceElement();
    editor.editing.view.focus();
}

export function initializeForumQuotes(root = document) {
    const textarea = root.querySelector('#thread-reply textarea[data-rmarchiv-editor]');
    const status = root.querySelector('[data-forum-quote-status]');
    const buttons = [...root.querySelectorAll('button.quote-post-button')];
    if (!textarea || !status || !buttons.length) return;
    const update = () => {
        for (const button of buttons) {
            button.hidden = false;
            button.disabled = textarea.dataset.editorInitialized === 'pending';
        }
    };
    new MutationObserver(update).observe(textarea, {
        attributes: true, attributeFilter: ['data-editor-initialized']
    });
    update();

    for (const button of buttons) {
        button.addEventListener('click', () => {
            if (textarea.dataset.editorInitialized === 'pending') return;
            try {
                const markdown = quoteMarkdown(button.dataset.quoteUser,
                    decodeQuote(button.dataset.quoteContent), button.dataset.quoteAttribution);
                const editor = window.rmarchivEditors?.[textarea.id];
                if (editor) {
                    insertIntoEditor(editor, markdown);
                } else {
                    textarea.value += (textarea.value.trim() ? '\n\n' : '') + markdown;
                    textarea.dispatchEvent(new Event('input', { bubbles: true }));
                    textarea.focus();
                    textarea.setSelectionRange(textarea.value.length, textarea.value.length);
                }
                status.textContent = status.dataset.quoteSuccess;
                textarea.closest('form').scrollIntoView({
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
                    block: 'start'
                });
            } catch {
                // A failed editor operation must never submit the reply or
                // overwrite the native input with a different representation.
                status.textContent = status.dataset.quoteFailure;
            }
        });
    }
}
if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initializeForumQuotes(), { once: true });
    } else {
        initializeForumQuotes();
    }
}
