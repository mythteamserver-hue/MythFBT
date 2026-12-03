<form method="post" enctype="multipart/form-data" action="{{ route($isAdmin ? 'admin.profile.update' : 'member.profile.update') }}">
@csrf @method('PATCH')
<label>帳號名稱<input name="name" value="{{ old('name', $account->name) }}" maxlength="80" autocomplete="nickname" required></label>
<label>電子郵件<input type="email" name="email" value="{{ old('email', $account->email) }}" maxlength="255" autocomplete="email" required></label>
@if(!$isAdmin)
<label>公開顯示名稱<input name="display_name" value="{{ old('display_name', $account->profile?->display_name) }}" maxlength="80"></label>
<label>個人介紹<textarea name="bio" maxlength="1000" rows="4">{{ old('bio', $account->profile?->bio) }}</textarea></label>
<input type="hidden" name="is_public" value="0"><label class="checkbox-label"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $account->profile?->is_public))>公開個人頁面（顯示名稱、頭像、介紹及公開主題）</label>
<label>頭像（JPG／PNG，2 MB 以下，最長邊 2048 像素）<input type="file" name="avatar" accept="image/jpeg,image/png"></label>
@if($account->profile?->avatar_path)<img class="profile-avatar" src="{{ route('member.avatar', $account->uuid) }}" alt="我的頭像"><label class="checkbox-label"><input type="checkbox" name="remove_avatar" value="1">移除頭像</label>@endif
@endif
<fieldset><legend>帳號安全</legend>
<p>變更電子郵件或密碼時，請輸入目前密碼。新密碼至少 12 字元，最多 72 bytes。</p>
<label>目前密碼<input type="password" name="current_password" autocomplete="current-password"></label>
<label>新密碼<input type="password" name="password" autocomplete="new-password"></label>
<label>再次輸入新密碼<input type="password" name="password_confirmation" autocomplete="new-password"></label>
</fieldset><button>儲存個人資料</button>
</form>
