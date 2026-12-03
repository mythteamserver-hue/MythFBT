@extends('forum-core::layout')
@section('title', '搜尋論壇')
@section('search-strip', '')

@section('content')
    <h1>搜尋論壇</h1>
    <form method="get" action="{{ route('forum.search') }}">
        <label>關鍵字<input type="search" name="q" value="{{ $keyword }}" maxlength="120" required></label>
        <button>搜尋</button>
    </form>
    @if ($threads !== null)
        @include('forum-core::thread-links')
    @endif
@endsection
