<?php

return [
    'default' => 'sqlite',
    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => database_path('forum.sqlite'),
            'foreign_key_constraints' => true,
        ],
    ],
];
