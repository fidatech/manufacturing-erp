<?php

// The public demo (karkhana.fida.af). Never set DEMO_MODE on a client's site:
// the reset drops every table and loads invented data.
return [
    'enabled' => (bool) env('DEMO_MODE', false),

    // the shared login, filled in on the sign-in page (the seeded administrator)
    'email' => env('DEMO_EMAIL', \Database\Seeders\UserSeeder::EMAIL),
    'password' => env('DEMO_PASSWORD', \Database\Seeders\UserSeeder::PASSWORD),

    // the data goes back to the demo data every day at this time
    'reset_at' => env('DEMO_RESET_AT', '00:00'),
    'timezone' => env('DEMO_TIMEZONE', 'Asia/Kabul'),
];
