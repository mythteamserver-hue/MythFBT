@extends('forum-core::admin-layout')

@section('title', '插件管理')

@section('content')
    <h1>插件管理</h1>
    @if($plugins->unavailable() !== [])<p class="notice notice-error">{{ count($plugins->unavailable()) }} 個插件未能載入，請檢查部署或建構設定。</p>@endif
    @if (session('plugin_status'))<p role="status">{{ session('plugin_status') }}</p>@endif
    @forelse ($plugins->all() as $id => $plugin)
        @php
            $manifest = $plugin->manifest();
            $state = $installed->get($id);
            $parts = explode('/', $id);
            $actions = $state ? [
                'upgrade' => '升級', 'enable' => '啟用', 'disable' => '停用', 'uninstall' => '移除安裝紀錄',
            ] : ['install' => '安裝'];
        @endphp
        <article>
            <h2>{{ $id }}</h2>
            <p>可用版本 {{ $manifest->version }} · 已安裝 {{ $state->version ?? '無' }}</p>
            <p>{{ $plugins->active($id, $installed) ? '使用中' : '未啟用' }}</p>
            @if($state)
                <p>健康自檢：{{ ['pass'=>'通過','degraded'=>'降級','fail'=>'異常','unknown'=>'未驗證'][$health[$id]['status']] }} · {{ $health[$id]['detail'] }}</p>
                <p class="label">最近檢查：{{ $health[$id]['checked_at'] ?? '尚未執行' }}</p>
            @endif
            @if($state && $plugin instanceof \B2BMarket\ForumCore\Plugins\PermissionPlugin)<p><a href="{{ route('forum.admin.plugins.permissions', $parts) }}">設定插件權限</a></p>@endif
            @unless ($plugins->compatible($plugin))<p>此插件版本與核心不相容。</p>@endunless
            @if ($manifest->requires)
                <ul>@foreach ($manifest->requires as $dependency => $version)<li>{{ $dependency }} {{ $version }}</li>@endforeach</ul>
            @endif
            <form method="post" action="{{ route('forum.admin.plugins.update', $parts) }}">
                @csrf
                @foreach ($actions as $action => $label)
                    <button name="action" value="{{ $action }}">{{ $label }}</button>
                @endforeach
            </form>
            @if ($state && $plugin instanceof \B2BMarket\ForumCore\Plugins\ConfigurablePlugin)
                <form method="post" action="{{ route('forum.admin.plugins.update', $parts) }}">
                    @csrf
                    @foreach ($plugin->fields() as $field => $schema)
                        <label>{{ $schema['label'] }}
                            <input name="settings[{{ $field }}]" value="{{ old('settings.'.$field, $plugins->settings($state)[$field] ?? '') }}">
                        </label>
                    @endforeach
                    <button name="action" value="settings">儲存設定</button>
                </form>
            @endif
        </article>
    @empty
        <section class="panel"><h2 class="panel-title">插件列表</h2><div class="panel-body"><p>目前沒有可安裝的插件。</p></div></section>
    @endforelse
    @foreach($installed->except(array_keys($plugins->all())) as $orphan)
        @php($parts = explode('/', $orphan->id))
        <section class="panel"><h2 class="panel-title">{{ $orphan->id }} · 未部署程式</h2><div class="panel-body">
        <p>安裝紀錄仍存在；請重新部署插件，或停用後移除安裝紀錄。插件自有資料會保留。</p>
        <form method="post" action="{{ route('forum.admin.plugins.update', $parts) }}">@csrf
        <button name="action" value="{{ $orphan->enabled ? 'disable' : 'uninstall' }}">{{ $orphan->enabled ? '停用插件' : '移除安裝紀錄' }}</button>
        </form></div></section>
    @endforeach
@endsection
