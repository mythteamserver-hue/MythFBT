<?php

return [
    'public_routes' => false,
    'public_middleware' => ['web'],
    'write_routes' => false,
    'member_middleware' => ['web', 'auth:web', 'account.active:web'],
    'admin_middleware' => ['web', 'auth:admin', 'account.active:admin'],
    'rate_limit_store' => 'redis',
    'plugins' => [],
    'adult_verification_plugin' => null,
    'tables' => [
        'members' => 'users',
        'administrators' => 'admins',
        'listings' => null,
    ],
];
