import { Editor, rootCtx, defaultValueCtx, editorViewCtx, editorViewOptionsCtx, commandsCtx } from '@milkdown/kit/core';
import { commonmark, toggleStrongCommand, toggleEmphasisCommand, wrapInHeadingCommand, wrapInBulletListCommand, wrapInOrderedListCommand, wrapInBlockquoteCommand, createCodeBlockCommand, toggleInlineCodeCommand } from '@milkdown/kit/preset/commonmark';
import { gfm } from '@milkdown/kit/preset/gfm';
import { history, undoCommand, redoCommand } from '@milkdown/kit/plugin/history';
import { listener, listenerCtx } from '@milkdown/kit/plugin/listener';
import { getMarkdown, replaceAll } from '@milkdown/kit/utils';
import '@milkdown/kit/prose/view/style/prosemirror.css';
import './editor.css';

const commands = {
    bold: toggleStrongCommand, italic: toggleEmphasisCommand, heading: wrapInHeadingCommand,
    bullet: wrapInBulletListCommand, ordered: wrapInOrderedListCommand, quote: wrapInBlockquoteCommand,
    code: createCodeBlockCommand, inline: toggleInlineCodeCommand, undo: undoCommand, redo: redoCommand,
};
async function initialize(field) {
    if (field.dataset.initialized) return;
    field.dataset.initialized = 'loading';
    const source = field.querySelector('textarea');
    const host = field.querySelector('[data-editor-host]');
    const form = source.form;
    const status = field.querySelector('[data-editor-status]');
    const counter = field.querySelector('[data-editor-count]');
    const toolbar = field.querySelector('[data-editor-toolbar]');
    let editor, mode = 'visual', ready = false, suppress = false, previewController, baseline, sourceSnapshot = source.value;
    const count = () => { counter.textContent = `${Array.from(source.value).length.toLocaleString()} / 20,000`; };
    const sync = () => { const previous = source.value; if (editor && baseline && mode === 'visual') source.value = editor.action(ctx => ctx.get(editorViewCtx).state.doc.eq(baseline)) ? sourceSnapshot : editor.action(getMarkdown()); if (previous !== source.value) field.querySelector('[data-editor-preview-frame]').hidden = true; count(); };
    const focus = () => editor.action(ctx => ctx.get(editorViewCtx).focus());
    try {
        editor = await Editor.make().config(ctx => {
            ctx.set(rootCtx, host);
            ctx.set(defaultValueCtx, source.value);
            ctx.update(editorViewOptionsCtx, previous => ({
                ...previous,
                attributes: { ...previous.attributes, role: 'textbox', 'aria-multiline': 'true', 'aria-label': field.dataset.label },
                nodeViews: { ...previous.nodeViews, image: node => {
                    const dom = document.createElement('span');
                    dom.className = 'editor-image-placeholder';
                    dom.textContent = `[圖片：${node.attrs.alt || '未命名'}]`;
                    return { dom };
                } },
                handleClickOn: (_view, _pos, node, _nodePos, event) => {
                    if (event.target.closest('a')) { event.preventDefault(); return true; }
                    return false;
                },
            }));
            ctx.get(listenerCtx).updated((_ctx, doc, previous) => {
                if (ready && !suppress && previous && !doc.eq(previous)) sync();
            }).markdownUpdated(() => { if (ready && !suppress) sync(); });
        }).use(commonmark).use(gfm).use(history).use(listener).create();
        baseline = editor.action(ctx => ctx.get(editorViewCtx).state.doc);
        ready = true;
        source.required = false;
        source.hidden = true;
        host.hidden = false;
        field.querySelector('[data-editor-ui]').hidden = false;
        field.dataset.initialized = 'ready';
        status.textContent = '視覺編輯已就緒。';
        count();
        async function switchMode(next) {
            sync();
            if (next === 'visual' && mode !== 'visual') {
                if (Array.from(source.value).length > 20000) { status.textContent = '內容超過 20,000 字，請先縮短內容。'; return; }
                suppress = true;
                try { editor.action(replaceAll(source.value, true)); sourceSnapshot = source.value; baseline = editor.action(ctx => ctx.get(editorViewCtx).state.doc); }
                finally { suppress = false; }
            }
            mode = next;
            if (next !== 'visual') field.querySelector('[data-editor-link-panel]').hidden = true;
            source.hidden = next !== 'source'; host.hidden = next !== 'visual'; toolbar.hidden = next !== 'visual';
            field.querySelectorAll('[data-editor-mode]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.editorMode === next)));
            if (next === 'source') source.focus(); else focus();
            status.textContent = next === 'source' ? '正在編輯 Markdown 原始碼。' : '視覺編輯已就緒。';
            count();
        }
        field.querySelectorAll('[data-editor-mode]').forEach(button => button.addEventListener('click', () => switchMode(button.dataset.editorMode).catch(() => { status.textContent = '無法轉換此內容，請保留原始碼編輯。'; })));
        source.addEventListener('input', () => { field.querySelector('[data-editor-preview-frame]').hidden = true; count(); });
        toolbar.addEventListener('mousedown', event => { if (event.target.closest('button')) event.preventDefault(); });
        toolbar.addEventListener('click', event => {
            const action = event.target.closest('[data-editor-command]')?.dataset.editorCommand;
            if (!commands[action]) return;
            focus();
            editor.action(ctx => ctx.get(commandsCtx).call(commands[action].key, action === 'heading' ? 2 : undefined));
            sync();
        });
        const linkPanel = field.querySelector('[data-editor-link-panel]');
        field.querySelector('[data-editor-link]').addEventListener('click', () => { linkPanel.hidden = !linkPanel.hidden; if (!linkPanel.hidden) linkPanel.querySelector('input').focus(); });
        linkPanel.querySelector('input').addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); field.querySelector('[data-editor-link-apply]').click(); } });
        field.querySelector('[data-editor-link-apply]').addEventListener('click', () => {
            const input = linkPanel.querySelector('input'); const href = input.value.trim();
            if (!/^(https?:\/\/|mailto:)/i.test(href) || !input.checkValidity()) { status.textContent = '連結請使用有效的 https、http 或 mailto 網址。'; return; }
            focus(); editor.action(ctx => { const view = ctx.get(editorViewCtx); const { from, to } = view.state.selection; const tr = view.state.tr; if (from === to) tr.insertText(href, from); tr.addMark(from, from === to ? from + href.length : to, view.state.schema.marks.link.create({ href })); view.dispatch(tr); }); sync(); linkPanel.hidden = true;
        });
        form.addEventListener('submit', event => {
            sync();
            if (!source.value.trim() || Array.from(source.value).length > 20000) {
                event.preventDefault(); status.textContent = source.value.trim() ? '內容超過 20,000 字，請先縮短內容。' : '請輸入內容後再送出。';
                if (mode === 'visual') focus(); else source.focus();
            }
        });
        field.querySelector('[data-editor-preview]').addEventListener('click', async () => {
            sync(); previewController?.abort(); previewController = new AbortController();
            const payload = { content: source.value };
            if (field.dataset.thread) payload.thread_id = Number(field.dataset.thread);
            if (field.dataset.post) payload.post_id = Number(field.dataset.post);
            if (field.dataset.official === '1') payload.type = form.elements.namedItem('type').value;
            status.textContent = '正在取得發布預覽…';
            const preview = field.querySelector('[data-editor-preview-frame]');
            try {
                const response = await fetch(field.dataset.previewUrl, {
                    method: 'POST', credentials: 'same-origin', signal: previewController.signal,
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.elements.namedItem('_token').value },
                    body: JSON.stringify(payload),
                });
                if (!response.headers.get('content-type')?.includes('application/json')) { status.textContent = '登入狀態已變更，請重新登入後再預覽。'; return; }
                const result = await response.json();
                if (!response.ok) { status.textContent = Object.values(result.errors ?? {}).flat().join(' ') || result.message || '預覽失敗，請重新登入或稍後再試。'; return; }
                preview.srcdoc = '<!doctype html><html lang="zh-Hant"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:15px/1.6 system-ui;color:#182e46;padding:12px;overflow-wrap:anywhere}img{max-width:100%}pre{overflow:auto;background:#edf4fa;padding:12px}table{border-collapse:collapse}td,th{border:1px solid #cbd8e4;padding:6px}</style><body>' + result.html + '</body></html>';
                preview.hidden = false; status.textContent = '已顯示後端發布預覽，尚未儲存或發文。';
            } catch (error) { if (error.name !== 'AbortError') status.textContent = '預覽連線失敗，內容仍保留在編輯器中。'; }
        });
        field.dispatchEvent(new CustomEvent('forum:editor-ready', { bubbles: true }));
    } catch (_error) {
        await editor?.destroy().catch(() => {});
        host.hidden = true; source.hidden = false; source.required = true;
        status.textContent = '視覺編輯器未能載入，請使用 Markdown 原始碼繼續編輯。';
        field.dataset.initialized = 'fallback';
    }
}
for (const field of document.querySelectorAll('[data-forum-editor]')) {
    const details = field.closest('details');
    if (details && !details.open) details.addEventListener('toggle', () => { if (details.open) initialize(field); });
    else initialize(field);
}
