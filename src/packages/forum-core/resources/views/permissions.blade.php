@extends('forum-core::admin-layout')
@section('title', '群組與版面權限')
@section('content')
<h1>群組與版面權限</h1>
<p><a href="{{ route('forum.admin.boards') }}">管理分類與子版面階層</a></p>
<p class="notice">子版面預設繼承上層權限；本版覆寫不能突破上層閱讀拒絕。需與上層採不同群組閱讀權限時，請在版面管理明確啟用獨立群組權限。上層停用、會員門檻及年齡限制仍適用。</p>
<p class="label">每位會員使用一個論壇群組；未指派時使用一般會員群組。版面覆寫優先於群組預設，閱讀為其他操作的前提；停用群組會停止其全部論壇權限。年齡限制、唯讀版面及內容所有權仍須符合。此處設定由超級管理員維護。</p>
<section class="panel"><h2 class="panel-title">會員群組</h2><div class="panel-body">
@foreach ($groups as $item)
<details id="group-{{ $item->id }}"><summary>{{ $item->name }} · {{ $item->slug }} · {{ $item->is_active ? '啟用' : '停用' }} @if($item->is_system) · 系統群組 @endif</summary>
<form method="post" action="{{ route('forum.admin.permissions.group.update', $item->id) }}">
    @csrf @method('PATCH')
    <input type="hidden" name="form_key" value="group-{{ $item->id }}">
    <input type="hidden" name="revision" value="{{ old('form_key') === 'group-'.$item->id ? old('revision', $item->revision) : $item->revision }}">
    <label>名稱<input name="name" maxlength="80" value="{{ $item->name }}" required></label>
    <label>識別名稱<input name="slug" maxlength="80" value="{{ $item->slug }}" @readonly($item->is_system) required></label>
    <label>狀態<select name="is_active"><option value="1" @selected($item->is_active)>啟用</option><option value="0" @selected(!$item->is_active)>停用</option></select></label>
    @include('forum-core::permission-flags', ['flags' => $item->permissions, 'guest' => $item->slug === 'guest'])
    <label>變更理由<input name="reason" maxlength="1000" required></label><button>儲存群組</button>
</form></details>
@endforeach
<details><summary>新增群組</summary><form method="post" action="{{ route('forum.admin.permissions.group.store') }}">
    @csrf <input type="hidden" name="revision" value="0">
    <label>名稱<input name="name" maxlength="80" required></label>
    <label>識別名稱<input name="slug" maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" required placeholder="例如 trusted-members"></label>
    <input type="hidden" name="is_active" value="1">
    @include('forum-core::permission-flags', ['flags' => array_fill_keys(array_keys(\B2BMarket\ForumCore\ForumPermissions::ABILITIES), true), 'guest' => false])
    <label>新增理由<input name="reason" maxlength="1000" required></label><button>建立群組</button>
</form></details>
</div></section>
<section class="panel" id="board-permissions"><h2 class="panel-title">版面權限覆寫</h2><div class="panel-body">
<form method="get" action="{{ route('forum.admin.permissions') }}">
    <label>版面<select name="board_id">@foreach($boards as $option)<option value="{{ $option->id }}" @selected($board?->id === $option->id)>{{ $option->name }}</option>@endforeach</select></label>
    <label>群組<select name="group_id">@foreach($groups as $option)<option value="{{ $option->id }}" @selected($group?->id === $option->id)>{{ $option->name }}</option>@endforeach</select></label>
    <button>載入設定</button>
</form>
@if($board && $group)
<form method="post" action="{{ route('forum.admin.permissions.board', $board->id) }}">
    @csrf <input type="hidden" name="form_key" value="board"><input type="hidden" name="group_id" value="{{ $group->id }}">
    <input type="hidden" name="revision" value="{{ old('form_key') === 'board' ? old('revision', $board->permissions_revision) : $board->permissions_revision }}">
    <h3>{{ $board->name }} ／ {{ $group->name }}</h3>
    <label>套用方式<select name="mode"><option value="inherit" @selected(!$override)>繼承上層；獨立或根版面使用群組預設</option><option value="override" @selected($override)>使用下方版面覆寫</option></select></label>
    @include('forum-core::permission-flags', ['flags' => $flags, 'guest' => $group->slug === 'guest'])
    <label>變更理由<input name="reason" maxlength="1000" required></label><button>儲存版面權限</button>
</form>
@endif
</div></section>
<section class="panel"><h2 class="panel-title">會員群組指派</h2><div class="panel-body">
<form method="post" action="{{ route('forum.admin.permissions.member') }}">@csrf
    <label>會員 ID<input type="number" name="user_id" min="1" required></label>
    <label>群組<select name="group_id"><option value="">還原一般會員預設</option>@foreach($groups->where('slug', '!=', 'guest') as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select></label>
    <label>變更理由<input name="reason" maxlength="1000" required></label><button>更新會員群組</button>
</form>
<table class="forum-table"><thead><tr><th>會員 ID</th><th>指定群組</th></tr></thead><tbody>@forelse($assignments as $assignment)<tr><td>{{ $assignment->user_id }}</td><td>{{ $assignment->name }}</td></tr>@empty<tr><td colspan="2">尚無自訂指派。</td></tr>@endforelse</tbody></table>
{{ $assignments->withQueryString()->links('pagination::bootstrap-5') }}
</div></section>
<section class="panel"><h2 class="panel-title">版主管理範圍</h2><div class="panel-body">
<p class="label">此設定只限制版主角色；管理員及超級管理員維持完整管理權限。未設定的版主保留既有全論壇權限。選擇指定版面但未勾選任何版面時，無版面管理權限。</p>
<form method="get" action="{{ route('forum.admin.permissions') }}"><label>管理員 ID<input type="number" name="admin_id" min="1" value="{{ $adminId }}" required></label><button>載入版主範圍</button></form>
@if($adminId)
<form method="post" action="{{ route('forum.admin.permissions.moderator') }}">@csrf <input type="hidden" name="admin_id" value="{{ $adminId }}">
    <label>管理範圍<select name="all_boards"><option value="1" @selected($scope === null || $scope->all_boards)>全論壇</option><option value="0" @selected($scope !== null && !$scope->all_boards)>指定版面</option></select></label>
    <label>包含下層子版面<select name="include_descendants"><option value="0" @selected(!($scope?->include_descendants ?? false))>僅所選版面</option><option value="1" @selected($scope?->include_descendants ?? false)>包含目前與未來新增的下層子版面</option></select></label><fieldset><legend>可管理的版面</legend>@foreach($boards as $option)<label><span><input type="checkbox" name="board_ids[]" value="{{ $option->id }}" @checked(in_array($option->id, $moderated, true))> {{ $option->name }}</span></label>@endforeach</fieldset>
    <label>變更理由<input name="reason" maxlength="1000" required></label><button>儲存管理範圍</button>
</form>
@endif
</div></section>
@endsection
