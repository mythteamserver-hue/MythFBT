<?php

namespace App\Http\Controllers;

use App\Notifications\ForumReplyNotification;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumPost;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ForumNotificationsController
{
    public function index(Request $request, ForumAccess $access): View
    {
        $notifications = $request->user('web')->notifications()->where('type', ForumReplyNotification::TYPE)->simplePaginate(20);
        $threads = ForumThread::query()->readableBy($access)->with('board')
            ->whereKey($notifications->getCollection()->pluck('data.thread_id')->all())->get()->keyBy('id');
        $posts = ForumPost::query()->publiclyVisible()
            ->whereKey($notifications->getCollection()->pluck('data.post_id')->all())->pluck('thread_id', 'id');

        $notifications->setCollection($notifications->getCollection()->filter(fn ($notice) => $threads->has($notice->data['thread_id']) && (int) $posts->get($notice->data['post_id']) === (int) $notice->data['thread_id']
        ));

        return view('member.forum-notifications', compact('notifications', 'threads'));
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $request->user('web')->notifications()->where('type', ForumReplyNotification::TYPE)->findOrFail($notification)->markAsRead();

        return redirect()->route('member.notifications');
    }
}
