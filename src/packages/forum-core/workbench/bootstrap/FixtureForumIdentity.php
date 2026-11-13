<?php

use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Identity\ForumRole;

final class FixtureForumIdentity implements ForumIdentity
{
    public function member(): ?ForumActor
    {
        return $this->isLocal() ? new ForumActor(1, ForumRole::Member) : null;
    }

    public function administrator(): ?ForumActor
    {
        return $this->isLocal() ? new ForumActor(1, ForumRole::SuperAdmin) : null;
    }

    private function isLocal(): bool
    {
        return in_array(request()->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true);
    }
}
