<?php

return [

    'accounts' => [
        [
            'username' => env('ADMIN_USERNAME', 'admin'),
            'email' => env('ADMIN_EMAIL'),
            'password' => env('ADMIN_PASSWORD'),
        ],
        [
            'username' => env('ADMIN_2_USERNAME', 'admin'),
            'email' => env('ADMIN_2_EMAIL'),
            'password' => env('ADMIN_2_PASSWORD'),
        ],
    ],
];
