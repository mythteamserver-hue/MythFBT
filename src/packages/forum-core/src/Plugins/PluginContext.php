<?php

namespace B2BMarket\ForumCore\Plugins;

use B2BMarket\ForumCore\Identity\ForumActor;

final readonly class PluginContext
{
    public function __construct(public ForumHook $hook, public ?ForumActor $member, public ?ForumActor $administrator, public ?int $profileUserId = null) {}
}
