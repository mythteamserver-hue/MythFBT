@extends('forum-core::admin-layout')
@section('title', '分類與階層版面')
@section('content')
<h1>分類與階層版面</h1>
<p class="notice">支援主版面、子版面、二級、三級子版面，最多 {{ \B2BMarket\ForumCore\ForumBoardTree::MAX_DEPTH }} 層子版面。移動版面會一併移動其子版面；停用分類或上層版面會停止整個分支的存取。</p>
<nav class="account-links"><a href="{{ route('forum.admin.boards') }}#board-editor">新增版面</a><a href="{{ route('forum.admin.boards') }}#category-editor">新增分類</a><a href="{{ route('forum.admin.permissions') }}">群組獨立權限與版主範圍</a></nav>
@foreach($categories as $item)
<section class="panel"><h2 class="panel-title">{{ $item->name }} · {{ $item->is_active ? '啟用' : '停用' }} <a href="{{ route('forum.admin.boards', ['category_id'=>$item->id]) }}#category-editor">編輯分類</a></h2>
<table class="forum-table"><thead><tr><th>版面階層</th><th>排序</th><th>狀態／權限</th><th>管理</th></tr></thead><tbody>
@forelse($ordered[$item->id] as $row)
@php($itemBoard = $row['board'])
<tr><td><span class="board-tree-name" style="--board-level:{{ $row['level'] }}">{{ $row['level'] ? '└ ' : '' }}{{ $itemBoard->name }}</span><small class="label"> #{{ $itemBoard->id }} · {{ $itemBoard->slug }}</small></td>
<td>{{ $itemBoard->sort_order }}</td><td>{{ $itemBoard->is_active ? '啟用' : '停用' }} · {{ $itemBoard->show_on_index ? '首頁顯示' : '首頁隱藏' }}<br>{{ $itemBoard->independent_permissions ? '獨立群組權限' : '繼承群組權限' }}</td>
<td><a href="{{ route('forum.admin.boards', ['board_id'=>$itemBoard->id]) }}#board-editor">編輯</a> · <a href="{{ route('forum.admin.permissions', ['board_id'=>$itemBoard->id]) }}#board-permissions">權限</a></td></tr>
@empty<tr><td colspan="4">此分類尚無版面。</td></tr>@endforelse
</tbody></table></section>
@endforeach
<section class="panel" id="board-editor"><h2 class="panel-title">{{ $board ? '編輯版面：'.$board->name : '新增版面' }}</h2><div class="panel-body">
@php($boardValue = fn($key, $default = '') => old('form_key') === 'board' ? old($key, $default) : $default)
<form method="post" action="{{ $board ? route('forum.admin.boards.update', $board->id) : route('forum.admin.boards.store') }}">@csrf @if($board) @method('PATCH') @endif
<input type="hidden" name="form_key" value="board"><input type="hidden" name="revision" value="{{ $boardValue('revision', $revision) }}">
<label>版面名稱<input name="name" maxlength="120" value="{{ $boardValue('name', $board?->name) }}" required></label>
<label>網址識別名稱<input name="slug" pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="140" value="{{ $boardValue('slug', $board?->slug) }}" @readonly($board) required></label>
<p class="label">既有版面識別名稱固定，以保留現有主題網址。</p>
<label>分類<select name="forum_category_id" required>@foreach($categories as $option)<option value="{{ $option->id }}" @selected((int)$boardValue('forum_category_id', $board?->forum_category_id ?? $categories->first()?->id)===$option->id)>{{ $option->name }}</option>@endforeach</select></label>
<label>上層版面<select name="parent_id"><option value="">無（主版面）</option>@foreach($categories as $cat)@foreach($ordered[$cat->id] as $row)@if(!in_array($row['board']->id, $excludedParents, true))<option value="{{ $row['board']->id }}" @selected((int)$boardValue('parent_id', $board?->parent_id)===$row['board']->id)>{{ $cat->name }} ／ {{ str_repeat('—', $row['level']) }} {{ $row['board']->name }}</option>@endif
@endforeach
@endforeach</select></label>
<p class="label">上層版面須與所選分類相同。變更分類時，整個子版面分支會同步移入新分類。</p>
<label>說明<textarea name="description" rows="3" maxlength="2000">{{ $boardValue('description', $board?->description) }}</textarea></label>
<label>版面圖牌<input name="icon" list="board-icon-presets" maxlength="40" value="{{ $boardValue('icon', $board?->icon) }}" placeholder="留空：依版面自動選擇"></label>
<datalist id="board-icon-presets">@foreach(config('forum.board_icon_presets', []) as $iconKey=>$iconLabel)<option value="{{ $iconKey }}">{{ $iconLabel }}</option>@endforeach</datalist>
<p class="label">可從內建圖牌選擇，或保留既有圖示識別名稱。內建圖片需啟用「論壇二級橫幅」插件；新自訂版面預設使用交流圖牌。</p>
<label>排序<input type="number" name="sort_order" min="0" max="1000000" value="{{ $boardValue('sort_order', $board?->sort_order ?? 0) }}" required></label>
<div class="board-setting-grid">
@foreach(['is_active'=>['版面狀態','啟用','停用',true], 'is_read_only'=>['唯讀','是','否',false], 'requires_review'=>['會員內容先送審','是','否',false], 'show_on_index'=>['首頁顯示此分支','顯示','隱藏',true], 'independent_permissions'=>['群組權限來源','獨立：以群組預設及本版覆寫為準','繼承上層版面',false]] as $field=>$options)
<label>{{ $options[0] }}<select name="{{ $field }}"><option value="0" @selected(!(bool)$boardValue($field, $board?->$field ?? $options[3]))>{{ $options[2] }}</option><option value="1" @selected((bool)$boardValue($field, $board?->$field ?? $options[3]))>{{ $options[1] }}</option></select></label>
@endforeach
<label>基本閱讀門檻<select name="minimum_role">@foreach(['guest'=>'訪客可讀','member'=>'會員可讀','moderator'=>'僅後台管理（版主）','admin'=>'僅後台管理（管理員）','super_admin'=>'僅後台管理（超級管理員）'] as $value=>$label)<option value="{{ $value }}" @selected($boardValue('minimum_role', $board?->minimum_role ?? 'guest')===$value)>{{ $label }}</option>@endforeach</select></label>
<label>年齡門檻<select name="age_requirement">@foreach(['none'=>'無年齡限制','declared'=>'聲明年滿 18 歲','verified'=>'驗證年滿 18 歲'] as $value=>$label)<option value="{{ $value }}" @selected($boardValue('age_requirement', $board?->age_requirement ?? 'none')===$value)>{{ $label }}</option>@endforeach</select></label>
<label>首頁向下展開層數<input type="number" name="index_depth" min="0" max="8" value="{{ $boardValue('index_depth', $board?->index_depth ?? 3) }}" required></label>
<label>版面頁子版面排列<select name="children_layout"><option value="list" @selected($boardValue('children_layout', $board?->children_layout)==='list')>列表</option><option value="grid" @selected($boardValue('children_layout', $board?->children_layout)==='grid')>格狀</option></select></label>
</div>
<p class="notice">獨立群組權限可與上層不同，但不能繞過上層停用、分類停用、會員與年齡門檻。繼承模式的子版面覆寫不能突破上層閱讀拒絕。唯讀與送審設定各版面分別生效。</p>
<label>變更理由<input name="reason" maxlength="1000" required></label><button>{{ $board ? '儲存版面及分支設定' : '建立版面' }}</button>
</form></div></section>
<section class="panel" id="category-editor"><h2 class="panel-title">{{ $category ? '編輯分類：'.$category->name : '新增分類' }}</h2><div class="panel-body">
@php($categoryValue = fn($key, $default = '') => old('form_key') === 'category' ? old($key, $default) : $default)
<form method="post" action="{{ $category ? route('forum.admin.categories.update', $category->id) : route('forum.admin.categories.store') }}">@csrf @if($category) @method('PATCH') @endif
<input type="hidden" name="form_key" value="category"><input type="hidden" name="revision" value="{{ $categoryValue('revision', $revision) }}">
<label>分類名稱<input name="name" value="{{ $categoryValue('name', $category?->name) }}" maxlength="120" required></label>
<label>分類識別名稱<input name="slug" value="{{ $categoryValue('slug', $category?->slug) }}" maxlength="140" pattern="[a-z0-9]+(-[a-z0-9]+)*" required></label>
<label>說明<textarea name="description" maxlength="2000" rows="3">{{ $categoryValue('description', $category?->description) }}</textarea></label>
<label>排序<input type="number" name="sort_order" min="0" max="1000000" value="{{ $categoryValue('sort_order', $category?->sort_order ?? 0) }}" required></label>
<label>分類狀態<select name="is_active"><option value="1" @selected((bool)$categoryValue('is_active', $category?->is_active ?? true))>啟用</option><option value="0" @selected(!(bool)$categoryValue('is_active', $category?->is_active ?? true))>停用</option></select></label>
<label>變更理由<input name="reason" maxlength="1000" required></label><button>儲存分類</button>
</form></div></section>
@endsection
