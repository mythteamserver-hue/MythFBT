@extends('forum-core::admin-layout')
@section('title', '插件權限')
@section('content')
<h1>插件權限</h1>
<p><a href="{{ route('forum.admin.plugins.index') }}">返回插件管理</a> ／ {{ $id }}</p>
<p class="notice">會員群組與管理員角色分開授權，預設拒絕。超級管理員可使用已啟用插件的管理權限；停用插件會關閉全部入口。停用會員群組同時停止該群組的插件權限。</p>
<section class="panel"><h2 class="panel-title">選擇授權對象</h2><div class="panel-body">
<form method="get" action="{{ route('forum.admin.plugins.permissions', explode('/', $id)) }}">
<label>權限類型<select name="audience"><option value="member" @selected($audience==='member')>會員群組</option><option value="admin" @selected($audience==='admin')>管理員角色</option></select></label>
<label>會員群組<select name="group_id">@foreach($groups as $option)<option value="{{ $option->id }}" @selected($group?->id===$option->id)>{{ $option->name }}{{ $option->is_active ? '' : '（已停用）' }}</option>@endforeach</select></label>
<label>管理員角色<select name="admin_role"><option value="moderator" @selected($adminRole==='moderator')>版主</option><option value="admin" @selected($adminRole==='admin')>管理員</option></select></label><button>載入權限</button>
</form></div></section>
<section class="panel"><h2 class="panel-title">{{ $audience==='member' ? $group?->name : ($adminRole==='admin' ? '管理員' : '版主') }} ／ {{ $id }}</h2><div class="panel-body">
@if($definitions !== [] && ($audience==='admin' || $group))
<form method="post" action="{{ route('forum.admin.plugins.permissions.update', explode('/', $id)) }}">@csrf
<input type="hidden" name="audience" value="{{ $audience }}"><input type="hidden" name="group_id" value="{{ $group?->id }}"><input type="hidden" name="admin_role" value="{{ $adminRole }}"><input type="hidden" name="revision" value="{{ $state->permissions_revision }}">
@foreach($definitions as $key=>$definition)<label>{{ $definition['label'] }}<select name="permissions[{{ $key }}]"><option value="0" @selected(!($grants[$key] ?? false))>拒絕</option><option value="1" @selected($grants[$key] ?? false)>允許</option></select></label>@endforeach
<label>變更理由<input name="reason" required maxlength="1000"></label><button>儲存插件權限</button>
</form>
@else<p>此插件未宣告此類型權限。</p>@endif
</div></section>
@endsection
