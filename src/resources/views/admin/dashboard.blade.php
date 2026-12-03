@extends('forum-core::admin-layout')
@section('title', '管理 Dashboard')
@section('head')<meta name="robots" content="noindex, nofollow">@endsection
@section('content')
<div class="dashboard-heading"><div><p class="label">管理中心 / OVERVIEW</p><h1>論壇 Dashboard</h1></div><a class="button-link" href="{{ route('admin.profile') }}">我的管理員資料</a></div>
<p>{{ auth('admin')->user()->name }}，你好。管理員 #{{ $actor->id }} · {{ ['moderator'=>'版主','admin'=>'管理員','super_admin'=>'超級管理員'][$actor->role->value] }}</p>
@include('forum-core::plugin-surfaces', ['surfaceHook' => \B2BMarket\ForumCore\Plugins\ForumHook::AdminDashboard])
@if($scope !== null)<p class="notice">下列論壇數據僅包含獲授權管理的版面。</p>@endif
<div class="dashboard-metrics">
@foreach(['threads'=>'主題總數','posts'=>'貼文總數（含首篇）','today_threads'=>'今日新主題','today_posts'=>'今日新貼文','pending'=>'待審核文章','reports'=>'待處理檢舉','active_members'=>'24 小時發文會員'] as $key=>$label)
<section class="panel metric-card"><p>{{ $label }}</p><strong>{{ number_format($stats[$key]) }}</strong></section>
@endforeach
<section class="panel metric-card"><p>申請人數／申請件數</p><strong class="metric-text">未啟用</strong><small>Shop 等申請流程啟用後接入</small></section>
</div>
<p class="label">論壇統計每 30 秒更新 · {{ $stats['checked_at'] }}</p>
<nav class="account-links dashboard-actions"><a class="button-link" href="{{ route('forum.admin.reviews') }}">處理文章送審</a><a href="{{ route('forum.admin.reports') }}">處理檢舉</a><a href="{{ route('forum.admin.index') }}">主題與版面管理</a></nav>
@if($system)
<div class="dashboard-columns">
<section class="panel"><h2 class="panel-title">論壇運行狀況</h2><div class="panel-body">
<dl><dt>閱讀入口</dt><dd>{{ $system['forum_enabled'] ? '啟用' : '停用' }}</dd><dt>會員寫入入口</dt><dd>{{ $system['writes_enabled'] ? '啟用' : '停用' }}</dd>
<dt>維護公告</dt><dd>{{ $system['maintenance'] ?? '沒有公開中的維護公告' }}</dd><dt>本次資料庫探測</dt><dd>{{ $system['health']['latency_ms'] }} ms</dd></dl>
<p class="label">探測耗時僅代表本次資料庫連線檢查。</p>
</div></section>
<section class="panel"><h2 class="panel-title">系統健康值</h2><div class="panel-body">
<strong class="health-score">{{ $system['health']['score'] ?? '—' }}<small>/100</small></strong>
<p>{{ $system['health']['state'] === 'degraded' ? '部分服務異常' : '已驗證項目正常；仍有未驗證項目' }}</p>
<p class="label">分數＝通過項目 ÷ 已驗證項目（{{ $system['health']['verified'] }} 項）。未驗證與不適用項目不計分。</p>
<ul class="health-checks">@foreach($system['health']['checks'] as $key=>$check)<li><strong>{{ ['database'=>'PostgreSQL／資料庫','redis'=>'Redis','storage'=>'儲存','queue'=>'Queue','scheduler'=>'Scheduler'][$key] }}</strong><span class="status-tag status-{{ $check['state'] }}">{{ ['pass'=>'通過','fail'=>'異常','unknown'=>'未驗證','na'=>'不適用'][$check['state']] }}</span><small>{{ $check['detail'] }}</small></li>@endforeach</ul>
<p class="label">45 秒快取 · {{ $system['health']['checked_at'] }}</p>
</div></section>
</div>
<section class="panel"><h2 class="panel-title">插件狀態</h2><div class="panel-body">
<p>已安裝 {{ $system['plugins']['installed'] }} · 啟用 {{ $system['plugins']['enabled'] }} · 停用 {{ $system['plugins']['disabled'] }} · 載入異常 {{ $system['plugins']['abnormal'] }}</p>
@if(isset($system['plugins']['error']))<p class="notice notice-error">{{ $system['plugins']['error'] }}</p>@endif
<table class="forum-table"><thead><tr><th>插件</th><th>版本</th><th>狀態</th><th>健康自檢</th></tr></thead><tbody>@forelse($system['plugins']['items'] as $plugin)<tr><td>{{ $plugin['id'] }}</td><td>{{ $plugin['version'] }}</td><td>{{ $plugin['state'] }}</td><td>{{ ['pass'=>'通過','degraded'=>'降級','fail'=>'異常','unknown'=>'未驗證'][$plugin['health']['status']] }}<br><small>{{ $plugin['health']['detail'] }}<br>{{ $plugin['health']['checked_at'] ?? '尚未執行' }}</small></td></tr>@empty<tr><td colspan="4">尚未安裝插件。</td></tr>@endforelse</tbody></table>
<p class="label">插件健康由背景自檢更新。設定變更或結果超過兩小時後顯示未驗證。</p>
</div></section>
<section class="panel"><h2 class="panel-title">版本與更新</h2><div class="panel-body">
<dl><dt>目前安裝版本</dt><dd>{{ $system['build']['version'] ?? '開發版本（尚未封裝）' }}</dd><dt>來源 Commit</dt><dd class="break-word">{{ $system['build']['commit'] ?? '未記錄' }} @if($system['build']['dirty'])（包含未提交變更）@endif</dd><dt>封裝時間</dt><dd>{{ $system['build']['built_at'] ?? '未封裝' }}</dd><dt>插件 API</dt><dd>{{ $system['build']['plugin_api'] }}</dd>
<dt>最新正式版</dt><dd>{{ $system['release']['latest'] ?? '尚無資料' }}</dd><dt>檢查結果</dt><dd>{{ ['disabled'=>'尚未設定來源','unchecked'=>'尚未檢查','ok'=>'檢查成功','error'=>'檢查失敗，保留上次成功資料'][$system['release']['status']] }}</dd>
<dt>最近嘗試</dt><dd>{{ $system['release']['checked_at'] ?? '未執行' }}</dd><dt>最近成功</dt><dd>{{ $system['release']['success_at'] ?? '未執行' }}</dd></dl>
@if($system['release']['latest'] && $system['build']['version'])<p class="notice">{{ version_compare($system['release']['latest'], $system['build']['version'], '>') ? '有較新的正式版本可供檢視。' : '未發現較新的正式版本。' }}</p>@endif
@if($system['release']['url'])<p><a href="{{ $system['release']['url'] }}" target="_blank" rel="noopener noreferrer">查看上次成功取得的發布說明</a></p>@endif
<form method="post" action="{{ route('admin.dashboard.version') }}">@csrf<input type="hidden" name="action" value="check"><button>立即檢查正式版</button></form>
<p class="label">只讀取 GitHub Releases，不會自動下載或更新。啟用 Laravel Scheduler 後每六小時檢查。</p>
@if($actor->role === \B2BMarket\ForumCore\Identity\ForumRole::SuperAdmin)
<details><summary>設定版本來源</summary><form method="post" action="{{ route('admin.dashboard.version') }}">@csrf<input type="hidden" name="action" value="configure">
<label>GitHub 擁有者<input name="owner" maxlength="39" value="{{ $system['source']['owner'] }}"></label><label>Repository 名稱<input name="repository" maxlength="100" value="{{ $system['source']['repository'] }}"></label><p>兩欄皆留空可停用。私有專案的唯讀 Token 由伺服器環境變數設定。</p><button>儲存版本來源</button></form></details>
@endif
</div></section>
@endif
@endsection
