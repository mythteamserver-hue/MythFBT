<?php

namespace B2BMarket\ForumCore\Plugins;

use B2BMarket\ForumCore\Identity\ForumActor;

interface AdultVerificationProvider extends ForumPlugin
{
    public function adultVerification(ForumActor $member, array $settings): AdultVerificationResult;
}
