@extends('forum-core::layout')
@section('title', '追蹤主題')

@section('content')
    <h1>追蹤主題</h1>
    @include('forum-core::thread-links', ['allowUnsubscribe' => true])
@endsection
