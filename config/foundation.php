<?php

return [
    // The owner of the software. Built in at the owner's wish rather than read from .env, so the account is always there.
    // It can do everything, even without a role, and nobody else can change, deactivate or remove it.
    // Never put its password here. `php artisan owner:password` sets it.
    'owner_name' => 'Rashedul Raju',
    'owner_email' => 'rbraju3m@gmail.com',

    // Where phones open the application while it runs on a computer at home. Not needed once it has an https address.
    'phone_url' => env('PHONE_URL'),
];
