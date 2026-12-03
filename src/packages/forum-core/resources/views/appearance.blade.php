@extends('forum-core::admin-layout')
@section('title', '前台風格編輯')
@section('frame-class', 'admin-frame appearance-frame')
@section('content')
    <h1>前台風格編輯</h1>
    <p class="label">調整左側選項，右側即時顯示實際論壇模板。儲存草稿不會影響公開前台。</p>
    <div class="appearance-editor" id="appearance-editor" data-preview-url="{{ route('forum.admin.appearance.preview') }}">
        <form class="panel appearance-controls" id="appearance-form" method="post" action="{{ route('forum.admin.appearance.update') }}">
            @csrf
            <input type="hidden" name="revision" value="{{ old('revision', $state['revision']) }}">
            <h2 class="panel-title">風格設定</h2>
            <div class="panel-body">
                <label>網站名稱<input name="site_name" value="{{ old('site_name', $state['draft']['site_name']) }}" maxlength="80" required></label>
                <label>副標題<input name="tagline" value="{{ old('tagline', $state['draft']['tagline']) }}" maxlength="100"></label>
                <label>首頁歡迎文字<input name="welcome_text" value="{{ old('welcome_text', $state['draft']['welcome_text']) }}" maxlength="300"></label>
                <label>主色（按鈕／連結）<input type="color" name="primary_color" value="{{ old('primary_color', $state['draft']['primary_color']) }}"></label>
                <label>導覽列底色<input type="color" name="nav_color" value="{{ old('nav_color', $state['draft']['nav_color']) }}"></label>
                <label>頁面背景<input type="color" name="page_color" value="{{ old('page_color', $state['draft']['page_color']) }}"></label>
                <label>桌面內容寬度<select name="content_width">
                    @foreach ([960,1120,1280] as $width)<option value="{{ $width }}" @selected((int) old('content_width', $state['draft']['content_width']) === $width)>{{ $width }} px</option>@endforeach
                </select></label>
                <label>版面每列格數<select name="board_columns">
                    @foreach ([2,3,4,5] as $columns)<option value="{{ $columns }}" @selected((int) old('board_columns', $state['draft']['board_columns']) === $columns)>每列 {{ $columns }} 格</option>@endforeach
                </select></label>
                <p class="label">預設每列 3 格；平板最多 2 格，手機單格顯示。圖片在左，名稱與標籤在右。</p>
                <label>列表密度<select name="density">
                    <option value="comfortable" @selected(old('density', $state['draft']['density']) === 'comfortable')>舒適</option>
                    <option value="compact" @selected(old('density', $state['draft']['density']) === 'compact')>緊湊</option>
                </select></label>
                <p class="label">目前修訂 #{{ $state['revision'] }}。發布前會檢查文字與配色是否清楚可讀。</p>
                {!! app(\B2BMarket\ForumCore\Plugins\PluginViews::class)->render(\B2BMarket\ForumCore\Plugins\ForumHook::AppearanceFields, get_defined_vars()) !!}
                <div class="editor-actions">
                    <button name="action" value="draft">儲存草稿</button>
                    <button name="action" value="publish">發布到前台</button>
                    <button type="button" id="load-published">載入已發布</button>
                    <button type="button" id="load-defaults">還原預設預覽</button>
                </div>
                <noscript><p>即時預覽需要啟用 JavaScript；仍可儲存及發布表單。</p></noscript>
            </div>
        </form>
        <section class="appearance-preview" id="style-preview" aria-label="前台即時預覽">
            <div class="editor-actions">
                <button type="button" id="preview-desktop" aria-pressed="true">桌面預覽</button>
                <button type="button" id="preview-mobile" aria-pressed="false">手機預覽</button>
                <a href="{{ route('forum.index') }}" target="_blank" rel="noopener">查看已發布前台</a>
            </div>
            <p class="label preview-status" id="preview-status" role="status" aria-live="polite">正在準備預覽…</p>
            <div class="preview-stage" id="preview-stage"><iframe id="appearance-frame" title="論壇風格即時預覽" sandbox referrerpolicy="no-referrer"></iframe></div>
        </section>
    </div>
    <script>
    (() => {
        const form = document.getElementById('appearance-form');
        const frame = document.getElementById('appearance-frame');
        const status = document.getElementById('preview-status');
        const defaults = {{ \Illuminate\Support\Js::from($defaults) }};
        const published = {{ \Illuminate\Support\Js::from($state['published']) }};
        let timer, controller, requestId = 0, mobileViewport = false;
        async function preview() {
            const current = ++requestId;
            controller?.abort();
            controller = new AbortController();
            status.textContent = '正在更新預覽…';
            try {
                const response = await fetch(document.getElementById('appearance-editor').dataset.previewUrl, {
                    method: 'POST', body: new FormData(form), credentials: 'same-origin', signal: controller.signal,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (current !== requestId) return;
                if (!response.ok) {
                    let message = '預覽失敗，請檢查設定或重新登入。';
                    if (response.headers.get('content-type')?.includes('application/json')) {
                        const result = await response.json();
                        message = Object.values(result.errors ?? {}).flat().join(' ') || message;
                    }
                    status.textContent = message;
                    return;
                }
                const html = await response.text();
                if (current !== requestId) return;
                frame.srcdoc = html;
                status.textContent = '即時預覽已更新。公開前台以最後發布的設定為準。';
            } catch (error) {
                if (error.name !== 'AbortError' && current === requestId) status.textContent = '無法連線，請稍後重新調整設定以重試。';
            }
        }
        form.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(preview, 300); });
        form.addEventListener('change', () => { clearTimeout(timer); timer = setTimeout(preview, 100); });
        function load(values) {
            for (const [key, value] of Object.entries(values)) if (form.elements.namedItem(key)) form.elements.namedItem(key).value = typeof value === 'boolean' ? String(Number(value)) : value;
            clearTimeout(timer); preview();
        }
        document.getElementById('load-defaults').addEventListener('click', () => load(defaults));
        document.getElementById('load-published').addEventListener('click', () => load(published));
        {!! app(\B2BMarket\ForumCore\Plugins\PluginViews::class)->render(\B2BMarket\ForumCore\Plugins\ForumHook::AppearanceScript, get_defined_vars()) !!}
        function viewport(mobile) {
            mobileViewport = mobile;
            document.getElementById('preview-stage').classList.toggle('is-mobile', mobile);
            document.getElementById('preview-mobile').setAttribute('aria-pressed', String(mobile));
            document.getElementById('preview-desktop').setAttribute('aria-pressed', String(!mobile));
            fitPreview();
        }
        function fitPreview() {
            const stage = document.getElementById('preview-stage');
            const width = mobileViewport ? 390 : 1440;
            const scale = Math.min(1, Math.max(1, stage.clientWidth - 16) / width);
            frame.style.width = width + 'px';
            frame.style.transform = 'scale(' + scale + ')';
            stage.style.height = (900 * scale + 16) + 'px';
        }
        new ResizeObserver(fitPreview).observe(document.getElementById('preview-stage'));
        document.getElementById('preview-mobile').addEventListener('click', () => viewport(true));
        document.getElementById('preview-desktop').addEventListener('click', () => viewport(false));
        preview();
    })();
    </script>
@endsection
