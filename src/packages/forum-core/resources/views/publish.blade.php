@extends('forum-core::admin-layout')

@section('title', '發布官方文章')

@section('content')
    <a href="{{ route('forum.admin.index') }}">論壇審核</a>
    <h1>發布官方文章</h1>
    <section class="panel"><h2 class="panel-title">文章內容</h2><div class="panel-body">
    <form method="post" action="{{ route('forum.admin.publish.store') }}">
        @csrf
        <label>類型<select name="type">
            <option value="ANNOUNCEMENT" @selected(old('type') === 'ANNOUNCEMENT')>官方公告</option>
            <option value="UPDATE" @selected(old('type') === 'UPDATE')>系統更新</option>
        </select></label>
        <label>標題<input name="title" maxlength="180" value="{{ old('title') }}" required></label>
        @include('forum-core::editor', ['editorId' => 'official-content', 'editorLabel' => '正文', 'editorValue' => old('content', ''), 'editorPreview' => route('forum.admin.editor.preview'), 'editorOfficial' => true])
        <label><span><input type="checkbox" name="maintenance" value="1" @checked(old('maintenance'))> 標示為維護公告</span></label>
        <label>更新版本（選填）<input name="version" maxlength="40" value="{{ old('version') }}"></label>
        <label>更新分類（選填）<select name="release_type">
            <option value="">未指定</option>
            @foreach (['FEATURE' => '新功能', 'FIX' => '修正', 'SECURITY' => '安全', 'MAINTENANCE' => '維護'] as $value => $label)
                <option value="{{ $value }}" @selected(old('release_type') === $value)>{{ $label }}</option>
            @endforeach
        </select></label>
        <button>立即發布</button>
    </form>
    </div></section>
@endsection
