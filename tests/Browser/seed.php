<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

foreach (['riffmaker', 'stringpilot', 'listener'] as $username) {
    User::factory()->create([
        'username' => $username,
        'email' => "{$username}@example.test",
        'password' => 'Browser-test-password!',
    ]);
}
