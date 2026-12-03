@extends('forum-core::admin-layout')
@section('title', '會員名牌與狀態條')
@section('content')
@include('community.art-styles')
<h1>會員名牌與狀態條</h1>
<nav aria-label="會員名牌管理區塊"><a href="#growth-rules">HP／MP／EXP</a> · <a href="#decoration-catalog">稱號與勳章</a> · <a href="#member-grants">會員發放與數值</a></nav>
@php($settings=$state['settings'])
<section class="panel" id="growth-rules"><h2 class="panel-title">HP／MP／EXP 與成長規則</h2><div class="panel-body">
<p>HP／MP 由管理員維護；EXP 僅在發文或回覆公開後累積，每篇只計一次，編輯不重複加分。刪文不自動扣除既得 EXP，可由管理員依理由調整。</p>
@if($actor->role->value==='super_admin')
<form method="post" action="{{ route('admin.member-cards.settings') }}">@csrf<input type="hidden" name="revision" value="{{ $state['revision'] }}">
<div class="card-form-grid">
@foreach(['enabled'=>'顯示會員名牌與狀態條','auto_exp'=>'啟用自動 EXP','show_hp'=>'顯示 HP','show_mp'=>'顯示 MP','show_exp'=>'顯示 EXP'] as $key=>$label)
<label>{{ $label }}<select name="{{ $key }}"><option value="1" @selected($settings[$key])>啟用</option><option value="0" @selected(!$settings[$key])>停用</option></select></label>@endforeach
@foreach(['hp_default'=>'新會員 HP 上限','mp_default'=>'新會員 MP 上限','exp_per_level'=>'每級所需 EXP','thread_exp'=>'主題 EXP','reply_exp'=>'回覆 EXP','daily_cap'=>'每日 EXP 上限（依網站時區）'] as $key=>$label)
<label>{{ $label }}<input type="number" name="{{ $key }}" value="{{ $settings[$key] }}" min="{{ in_array($key,['thread_exp','reply_exp','daily_cap']) ? 0 : 1 }}" max="1000000" required></label>@endforeach
@foreach(['hp_color'=>'HP 配色','mp_color'=>'MP 配色','exp_color'=>'EXP 配色'] as $key=>$label)<label>{{ $label }}<input type="color" name="{{ $key }}" value="{{ $settings[$key] }}" required></label>@endforeach
</div><p class="label">已建立的個別 HP／MP 上限保留；預設值供尚未建立數值的會員使用。</p>
<label>變更理由<input name="reason" required maxlength="1000"></label><button>儲存成長規則</button></form>
@else<p class="notice">成長規則與牌子樣式由超級管理員維護。</p>@endif
</div></section>
<section class="panel" id="decoration-catalog"><h2 class="panel-title">稱號與勳章</h2><div class="panel-body">
<p>自訂稱號與勳章只作展示，不會授予帳號管理或版面權限。每位會員顯示最多 8 個有效牌子，稱號同時保留一個。</p>
@if($actor->role->value==='super_admin')<details><summary>建立稱號／勳章</summary>@include('community.decoration-form', ['decoration'=>null])</details>@endif
@forelse($decorations as $decoration)<details><summary>{{ $decoration->name }} · {{ $decoration->kind==='title' ? '稱號牌' : '勳章' }} · {{ $decoration->is_active ? '啟用' : '停用' }}</summary>
@if($decoration->builtin_asset)@include('community.art', ['art'=>\App\Services\Community\DecorationCatalog::art($decoration->builtin_asset),'name'=>$decoration->name,'width'=>$decoration->display_width,'height'=>$decoration->display_height])@endif
@if($decoration->image_path && $decoration->is_active)<img alt="{{ $decoration->name }}" style="max-width:160px;max-height:80px" src="{{ route('forum.member-card.asset', $decoration->id) }}">@endif
@if($actor->role->value==='super_admin')@include('community.decoration-form', ['decoration'=>$decoration])@endif
</details>@empty<p>尚未建立稱號或勳章。</p>@endforelse
{{ $decorations->links('pagination::bootstrap-5') }}
</div></section>
<section class="panel" id="member-grants"><h2 class="panel-title">會員發放與數值</h2><div class="panel-body member-management">
<form method="get" action="{{ route('admin.member-cards') }}"><label>搜尋會員名稱或 Email<input name="q" value="{{ request('q') }}" maxlength="80"></label><button>搜尋會員</button></form>
@foreach($members as $member)
@php($stat=$stats->get($member->id))
<details id="member-card-{{ $member->id }}"><summary>#{{ $member->id }} {{ $member->name }} · {{ $member->email }} · {{ $member->status }}</summary>
<h3>HP／MP／EXP 數值</h3>
<form method="post" action="{{ route('admin.member-cards.stats', $member->id) }}">@csrf<input type="hidden" name="revision" value="{{ $stat?->revision ?? 0 }}">
<div class="card-form-grid">@foreach(['hp'=>'HP 目前值','hp_max'=>'HP 上限','mp'=>'MP 目前值','mp_max'=>'MP 上限','exp'=>'累積 EXP'] as $key=>$label)
@php($default=$key==='exp' ? 0 : $settings[(str_starts_with($key,'hp') ? 'hp' : 'mp').'_default'])
<label>{{ $label }}<input type="number" name="{{ $key }}" value="{{ $stat?->{$key} ?? $default }}" min="{{ str_ends_with($key,'_max') ? 1 : 0 }}" max="{{ $key==='exp' ? 1000000000 : 1000000 }}" required></label>@endforeach</div>
<label>調整理由<input name="reason" required maxlength="1000"></label><button>儲存會員數值</button></form>
<h3>發放稱號／勳章</h3>
@if($choices->isNotEmpty())<form method="post" action="{{ route('admin.member-cards.grant', $member->id) }}">@csrf<input type="hidden" name="action" value="grant">
<label>牌子<select name="decoration_id">@foreach($choices as $choice)<option value="{{ $choice->id }}">{{ $choice->name }}（{{ $choice->kind==='title' ? '稱號' : '勳章' }}）</option>@endforeach</select></label>
<label>到期時間（留空為永久）<input type="datetime-local" name="expires_at"></label>
<label>顯示順序<input type="number" name="sort_order" value="0" min="-10000" max="10000" required></label>
<label>發放理由<input name="reason" required maxlength="1000"></label><button>發放牌子</button></form>@else<p>請先由超級管理員建立牌子。</p>@endif
@foreach(($grants->get($member->id) ?? collect()) as $grant)<form method="post" action="{{ route('admin.member-cards.grant', $member->id) }}">@csrf
<input type="hidden" name="action" value="revoke"><input type="hidden" name="decoration_id" value="{{ $grant->decoration_id }}"><input type="hidden" name="sort_order" value="0">
<p>{{ $grant->name }} · {{ $grant->expires_at ? '到期：'.$grant->expires_at : '永久' }}</p><label>撤銷理由<input name="reason" required maxlength="1000"></label><button>撤銷 {{ $grant->name }}</button></form>@endforeach
</details>@endforeach
{{ $members->links('pagination::bootstrap-5') }}
</div></section>
@endsection
