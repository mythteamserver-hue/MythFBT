        const bannerInput=document.getElementById('secondary-banner-upload');
        const bannerStatus=document.getElementById('secondary-banner-status');
        let uploading=false;
        bannerInput.addEventListener('change',async () => {
            const file=bannerInput.files[0];
            if(!file || uploading) return;
            uploading=true; bannerInput.disabled=true;
            bannerStatus.textContent='正在上傳橫幅圖片…';
            const upload=new FormData(); upload.append('_token',form.elements.namedItem('_token').value); upload.append('image',file);
            try {
                const response=await fetch({{ \Illuminate\Support\Js::from(route('forum.admin.appearance.banner.upload')) }},{method:'POST',body:upload,credentials:'same-origin',headers:{'Accept':'application/json'}});
                const result=await response.json();
                if(!response.ok) throw new Error(Object.values(result.errors ?? {}).flat().join(' ') || '上傳失敗，請重新登入或確認圖片格式。');
                form.elements.namedItem('secondary_banner_image').value=result.id;
                form.elements.namedItem('secondary_banner_enabled').value='1';
                bannerStatus.textContent='圖片已加入草稿預覽，尚未發布。';
                clearTimeout(timer); await preview();
            } catch(error) {bannerStatus.textContent=error.message || '無法上傳圖片。';}
            finally {uploading=false;bannerInput.disabled=false;bannerInput.value='';}
        });
        document.getElementById('secondary-banner-remove').addEventListener('click',() => {
            form.elements.namedItem('secondary_banner_image').value=''; form.elements.namedItem('secondary_banner_enabled').value='0';
            bannerStatus.textContent='草稿已移除圖片，發布後才會影響前台。'; clearTimeout(timer); preview();
        });
        form.addEventListener('submit',event => {if(uploading){event.preventDefault();bannerStatus.textContent='請等待圖片上傳完成後再儲存。';}});
