@include('community.art-styles')
                <h3>論壇二級橫幅</h3>
                <p class="label">版塊圖牌示範：在「分類與階層版面」將圖示識別名稱設為 <code>official-announcement</code>，即可顯示官方公告圖牌；清空可恢復文字樣式。</p>
                <label>顯示橫幅<select name="secondary_banner_enabled"><option value="0" @selected(!old('secondary_banner_enabled',$state['draft']['secondary_banner_enabled']))>停用</option><option value="1" @selected(old('secondary_banner_enabled',$state['draft']['secondary_banner_enabled']))>啟用</option></select></label>
                <input type="hidden" name="secondary_banner_image" value="{{ old('secondary_banner_image',$state['draft']['secondary_banner_image']) }}">
                <label>橫幅圖片（PNG／JPG／WebP／GIF，最多 2 MB、2560 × 1024）<input type="file" id="secondary-banner-upload" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                <button type="button" id="secondary-banner-remove">從草稿移除圖片</button>
                <p class="label" id="secondary-banner-status" role="status">選取圖片後會加入預覽，發布後才會出現在公開前台。</p>
                <label>橫幅替代文字<input name="secondary_banner_alt" maxlength="160" value="{{ old('secondary_banner_alt',$state['draft']['secondary_banner_alt']) }}"></label>
                <label>點擊連結（完整 http／https 網址，留空不跳轉）<input type="url" name="secondary_banner_link" maxlength="2048" value="{{ old('secondary_banner_link',$state['draft']['secondary_banner_link']) }}"></label>
                <label>顯示範圍<select name="secondary_banner_scope">@foreach(['forum'=>'論壇首頁、版面與文章','index'=>'僅論壇首頁','all'=>'全部前台頁面'] as $scope=>$label)<option value="{{ $scope }}" @selected(old('secondary_banner_scope',$state['draft']['secondary_banner_scope'])===$scope)>{{ $label }}</option>@endforeach</select></label>
                <label>桌面橫幅高度（px）<input type="number" name="secondary_banner_height" min="60" max="400" required value="{{ old('secondary_banner_height',$state['draft']['secondary_banner_height']) }}"></label>
                <label>手機橫幅高度（px）<input type="number" name="secondary_banner_mobile_height" min="40" max="200" required value="{{ old('secondary_banner_mobile_height',$state['draft']['secondary_banner_mobile_height']) }}"></label>
                <label>圖片呈現<select name="secondary_banner_fit"><option value="contain" @selected(old('secondary_banner_fit',$state['draft']['secondary_banner_fit'])==='contain')>完整顯示</option><option value="cover" @selected(old('secondary_banner_fit',$state['draft']['secondary_banner_fit'])==='cover')>填滿裁切</option></select></label>
