<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform admin
    |--------------------------------------------------------------------------
    |
    | The first platform admin created by `php artisan db:seed`. The seeder
    | skips the admin when either value is empty.
    |
    */

    'admin_email' => env('ADMIN_SEED_EMAIL'),
    'admin_password' => env('ADMIN_SEED_PASSWORD'),

    'boreno_password' => env('BORENO_SEED_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Sukau Greenview Lodge
    |--------------------------------------------------------------------------
    |
    | The passwords of Sukau's Owner and Manager logins, read by
    | SukauGreenviewSeeder when it creates the lodge. Never commit them.
    |
    */

    'sukau_owner_password' => env('SUKAU_OWNER_PASSWORD'),
    'sukau_manager_password' => env('SUKAU_MANAGER_PASSWORD'),

];
