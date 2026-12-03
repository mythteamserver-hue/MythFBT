@include('community.art-styles')
<form data-decoration-editor data-new-decoration="{{ $decoration ? '0' : '1' }}" data-existing-image="{{ $decoration?->image_path && $decoration->is_active ? route('forum.member-card.asset',$decoration->id) : '' }}" method="post" enctype="multipart/form-data" action="{{ $decoration ? route('admin.member-cards.decorations.update', $decoration->id) : route('admin.member-cards.decorations.create') }}">@csrf
@if($decoration)@method('PATCH')<input type="hidden" name="revision" value="{{ $decoration->revision }}">@endif
<div class="card-form-grid">
<label>牌子名稱<input name="name" value="{{ $decoration?->name }}" required maxlength="80"></label>
@if($decoration)<input type="hidden" name="kind" value="{{ $decoration->kind }}"><p>類型：{{ $decoration->kind==='title' ? '稱號牌' : '勳章' }}（建立後固定）</p>@else<label>類型<select name="kind"><option value="title">稱號牌</option><option value="badge">勳章</option></select></label>@endif
<label>文字顏色<input type="color" name="color" value="{{ $decoration?->color ?? '#173b64' }}" required></label>
<label>背景顏色<input type="color" name="background" value="{{ $decoration?->background ?? '#e8f2fa' }}" required></label>
<label>圖片顯示寬度（px）<input type="number" name="display_width" min="12" max="256" required value="{{ $decoration?->display_width ?? 160 }}"></label>
<label>圖片顯示高度（px）<input type="number" name="display_height" min="12" max="128" required value="{{ $decoration?->display_height ?? 40 }}"></label>
<label>顯示順序<input type="number" name="sort_order" value="{{ $decoration?->sort_order ?? 0 }}" required min="-10000" max="10000"></label>
<label>狀態<select name="is_active"><option value="1" @selected(!$decoration || $decoration->is_active)>啟用</option><option value="0" @selected($decoration && !$decoration->is_active)>停用</option></select></label>
</div>
<label>內建勳章／橫牌素材<select name="builtin_asset"><option value="">不使用內建素材</option>
@foreach(\App\Services\Community\DecorationCatalog::all() as $assetId=>$asset)
<option value="{{ $assetId }}" @selected(($decoration?->builtin_asset ?? '')===$assetId) @disabled($decoration && $decoration->kind!==$asset['kind'])>{{ $asset['kind']==='badge'?'勳章':'橫牌' }} · {{ $asset['name'] }}</option>
@endforeach</select></label>
<label>自製牌子圖片（PNG／WebP／GIF，最多 1 MB、512 × 256）<input type="file" name="image" accept="image/png,image/webp,image/gif"></label>
<p class="label">自訂獎牌與稱號圖片依設定尺寸顯示，超出會員欄寬度時自動縮小。</p>
@if($decoration?->image_path)<label class="checkbox-label"><input type="checkbox" name="remove_image" value="1">移除圖片，改用文字牌子</label>@endif
<label>變更理由<input name="reason" required maxlength="1000"></label><button>{{ $decoration ? '儲存牌子' : '建立牌子' }}</button>
<div class="decoration-preview" aria-label="獎牌即時預覽"><span class="member-decoration" data-decoration-preview><img data-decoration-image hidden alt=""><span class="decoration-sprite" data-decoration-sprite role="img" hidden></span><span data-decoration-name></span></span></div>
<p class="label" data-decoration-status role="status">編輯預覽，儲存後才會套用。</p>
</form>
@once
@push('editor-scripts')
<script>
(() => {
    const builtinAssets={{ \Illuminate\Support\Js::from(collect(\App\Services\Community\DecorationCatalog::all())->mapWithKeys(fn($asset,$id)=>[$id=>\App\Services\Community\DecorationCatalog::art($id)])->all()) }};
    document.querySelectorAll('[data-decoration-editor]').forEach(form => {
        const preview=form.querySelector('[data-decoration-preview]'), image=form.querySelector('[data-decoration-image]'), name=form.querySelector('[data-decoration-name]'), status=form.querySelector('[data-decoration-status]');
        let lastFile=null, objectUrl=null;
        const sprite=form.querySelector('[data-decoration-sprite]');
        const field=key=>form.elements.namedItem(key);
        function render() {
            name.textContent=field('name').value || '自訂獎牌預覽';
            preview.style.setProperty('--decoration-ink',field('color').value); preview.style.setProperty('--decoration-bg',field('background').value);
            const file=field('image').files[0] ?? null;
            if(file!==lastFile) {
                if(objectUrl) URL.revokeObjectURL(objectUrl);
                objectUrl=null;lastFile=file;
                if(file && ['image/png','image/webp','image/gif'].includes(file.type) && file.size<=1048576) objectUrl=URL.createObjectURL(file);
            }
            if(file && !objectUrl) {preview.classList.remove('has-image');image.hidden=true;sprite.hidden=true;name.hidden=false;status.textContent='請選擇 1 MB 以內的 PNG／WebP／GIF 圖片。';return;}
            const art=!file && !field('remove_image')?.checked ? builtinAssets[field('builtin_asset').value] : null;
            const source=objectUrl || (!art && (!field('remove_image')?.checked ? form.dataset.existingImage : ''));
            image.hidden=!source;name.hidden=!!source || !!art;
            sprite.hidden=!art;
            if(art) {sprite.style.backgroundImage='url('+JSON.stringify(art.url)+')';sprite.style.backgroundSize=(art.columns*100)+'% '+(art.rows*100)+'%';sprite.style.backgroundPosition=art.x+'% '+art.y+'%';sprite.setAttribute('aria-label',field('name').value || art.name);}
            preview.classList.toggle('has-image',!!source || !!art);
            if(source) {if(image.getAttribute('src')!==source) image.src=source;image.alt=field('name').value || '自訂獎牌預覽';}
            image.style.width=Math.max(12,Math.min(256,Number(field('display_width').value)||48))+'px';
            image.style.height=Math.max(12,Math.min(128,Number(field('display_height').value)||48))+'px';
            sprite.style.setProperty('--art-width',image.style.width);sprite.style.setProperty('--art-ratio',(parseFloat(image.style.width)||64)+'/'+(parseFloat(image.style.height)||64));
            status.textContent='編輯預覽，儲存後才會套用。';
        }
        field('builtin_asset').addEventListener('change',()=>{
            const art=builtinAssets[field('builtin_asset').value];
            if(art) {
                field('image').value='';
                if(field('remove_image')) field('remove_image').checked=false;
                if(form.dataset.newDecoration==='1') field('kind').value=art.kind;
                field('name').value=art.name;field('display_width').value=art.width;field('display_height').value=art.height;
            }
            render();
        });
        field('image').addEventListener('change',()=>{if(field('image').files.length){field('builtin_asset').value='';render();}});
        if(form.dataset.newDecoration==='1') field('kind').addEventListener('change',() => {
            field('builtin_asset').value='';
            field('display_width').value=field('kind').value==='badge' ? '48' : '160';
            field('display_height').value=field('kind').value==='badge' ? '48' : '40';render();
        });
        form.addEventListener('input',render);form.addEventListener('change',render);render();
    });
})();
</script>
@endpush
@endonce
