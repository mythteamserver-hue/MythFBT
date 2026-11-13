<?php

use B2BMarket\ForumBoardRules\BoardRulesPlugin;
use B2BMarket\ForumCore\Workbench\MockAdultVerification;

return [
    'public_routes' => true,
    'write_routes' => true,
    'member_middleware' => ['web'],
    'admin_middleware' => ['web'],
    'rate_limit_store' => 'file',
    'plugins' => [
        BoardRulesPlugin::class,
        MockAdultVerification::class,
    ],
    'adult_verification_plugin' => 'workbench/adult-verification',
];
