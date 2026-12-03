@extends('forum-core::admin-layout')
@section('title', '論壇檢舉')

@section('content')
    <a href="{{ route('forum.admin.index') }}">論壇審核</a>
    <h1>論壇檢舉</h1>
    @forelse ($reports as $report)
        <article>
            @php($threadId = $report->reportable_type === 'thread' ? $report->reportable_id : $report->thread_id)
            <h2>檢舉 #{{ $report->id }}</h2>
            @if ($threadId)
                <a href="{{ route('forum.admin.show', $threadId) }}">查看審核主題</a>
            @endif
            <p>{{ ['open' => '待處理', 'resolved' => '已處理', 'dismissed' => '已駁回'][$report->status] }}</p>
            <p>{{ $report->reason }}</p>
            @if ($report->status === 'open')
                <form method="post" action="{{ route('forum.admin.reports.update', $report->id) }}">
                    @csrf
                    @method('PATCH')
                    <label>處理理由<input name="reason" maxlength="1000" required></label>
                    <button name="status" value="resolved">標為已處理</button>
                    <button name="status" value="dismissed">駁回</button>
                </form>
            @endif
        </article>
    @empty
        <p>目前沒有檢舉。</p>
    @endforelse
    {{ $reports->links('pagination::simple-bootstrap-5') }}
@endsection
