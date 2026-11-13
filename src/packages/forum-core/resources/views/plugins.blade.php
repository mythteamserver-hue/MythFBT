@extends('forum-core::layout')

@section('title', '插件管理')

@section('content')
    <h1>插件管理</h1>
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
        <p>目前沒有可安裝的插件。</p>
    @endforelse
@endsection
