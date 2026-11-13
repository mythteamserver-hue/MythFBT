<?php

namespace B2BMarket\ForumCore\Identity;

final readonly class ForumActor
{
    public function __construct(public int $id, public ForumRole $role, public bool $adultVerified = false) {}

    public function owns(?int $userId, ?int $adminId): bool
    {
        return $this->role === ForumRole::Member
            ? $this->id === $userId && $adminId === null
            : $this->id === $adminId && $userId === null;
    }
}
