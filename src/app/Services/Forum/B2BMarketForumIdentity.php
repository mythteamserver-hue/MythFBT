<?php

namespace App\Services\Forum;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Identity\ForumRole;
use Illuminate\Contracts\Auth\Factory as Auth;

final readonly class B2BMarketForumIdentity implements ForumIdentity
{
    public function __construct(private Auth $auth) {}

    public function member(): ?ForumActor
    {
        $user = $this->auth->guard('web')->user();

        if (! $user instanceof User || $user->status !== 'active') {
            return null;
        }

        return new ForumActor($user->getKey(), ForumRole::Member);
    }

    public function administrator(): ?ForumActor
    {
        $admin = $this->auth->guard('admin')->user();

        if (! $admin instanceof Admin || $admin->status !== 'active') {
            return null;
        }

        $role = match ($admin->role) {
            'moderator' => ForumRole::Moderator,
            'admin' => ForumRole::Admin,
            'super_admin' => ForumRole::SuperAdmin,
            default => null,
        };

        return $role === null ? null : new ForumActor($admin->getKey(), $role);
    }
}
