<?php

namespace B2BMarket\ForumCore\Plugins;

enum AdultVerificationResult
{
    case Verified;
    case Failed;
    case Revoked;
}
