<?php

return [
    'public_routes' => env('FORUM_ENABLED', true),
    'write_routes' => env('FORUM_ENABLED', true),
    'tables' => [
        'members' => 'users',
        'administrators' => 'admins',
        'listings' => 'listings',
    ],
];
