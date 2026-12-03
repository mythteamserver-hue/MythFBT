@once
    @push('editor-head')
        <link rel="stylesheet" href="{{ \B2BMarket\ForumCore\ForumEditorAssets::url('editor.css') }}">
    @endpush
    @push('editor-scripts')
        <script type="module" src="{{ \B2BMarket\ForumCore\ForumEditorAssets::url('editor.js') }}"></script>
    @endpush
@endonce
<div class="forum-editor" data-forum-editor data-label="{{ $editorLabel }}" data-preview-url="{{ $editorPreview }}" data-thread="{{ $editorThread ?? '' }}" data-post="{{ $editorPost ?? '' }}" data-official="{{ !empty($editorOfficial) ? '1' : '0' }}">
    <label for="{{ $editorId }}">{{ $editorLabel }}</label>
    <input type="hidden" name="editor_id" value="{{ $editorId }}">
    <div data-editor-ui hidden>
        <div class="editor-controls" role="group" aria-label="編輯模式">
            <button type="button" data-editor-mode="visual" aria-pressed="true">視覺編輯</button>
            <button type="button" data-editor-mode="source" aria-pressed="false">Markdown 原始碼</button>
            <button type="button" data-editor-preview>發布預覽</button>
        </div>
        <div class="editor-toolbar" data-editor-toolbar role="toolbar" aria-label="內容格式">
            @foreach (['bold' => '粗體', 'italic' => '斜體', 'heading' => '標題', 'bullet' => '項目清單', 'ordered' => '編號清單', 'quote' => '引用', 'inline' => '行內程式碼', 'code' => '程式碼區塊', 'undo' => '復原', 'redo' => '重做'] as $command => $label)
                <button type="button" data-editor-command="{{ $command }}">{{ $label }}</button>
            @endforeach
            <button type="button" data-editor-link>連結</button>
        </div>
        <div data-editor-link-panel hidden>
            <label>連結網址<input type="url" placeholder="https://example.com" aria-label="連結網址"></label>
            <button type="button" data-editor-link-apply>套用連結</button>
        </div>
    </div>
    <textarea id="{{ $editorId }}" name="content" maxlength="20000" required>{{ old('editor_id') === $editorId ? old('content', $editorValue) : $editorValue }}</textarea>
    <div data-editor-host hidden></div>
    <p data-editor-count aria-live="off"></p>
    <p data-editor-status role="status" aria-live="polite">可使用 Markdown 原始碼編輯。</p>
    <iframe data-editor-preview-frame title="發布預覽" sandbox referrerpolicy="no-referrer" hidden></iframe>
</div>
