<?php

namespace App\Notifications;

use B2BMarket\ForumCore\Events\ForumContentPublished;
use Illuminate\Notifications\Notification;

class ForumReplyNotification extends Notification
{
    public const TYPE = 'forum.reply';

    public function __construct(private readonly ForumContentPublished $reply) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return self::TYPE;
    }

    public function toDatabase(object $notifiable): array
    {
        return ['thread_id' => $this->reply->threadId, 'post_id' => $this->reply->postId];
    }
}
