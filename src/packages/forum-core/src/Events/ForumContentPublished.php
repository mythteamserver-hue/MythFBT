<?php

namespace B2BMarket\ForumCore\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class ForumContentPublished implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $threadId,
        public int $postId,
        public bool $isOpeningPost,
    ) {}
}
