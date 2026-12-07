<?php

use App\Models\Battle;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

foreach (['riffmaker', 'stringpilot', 'listener'] as $username) {
    $guitarists[$username] = User::factory()->create([
        'username' => $username === 'listener' ? 'listenerwithaverylongvoterhandle' : $username,
        'email' => "{$username}@example.test",
        'password' => 'Browser-test-password!',
    ]);
}

foreach (['riffmaker' => Battle::DECLINED, 'stringpilot' => Battle::PENDING] as $opponent => $status) {
    Battle::create([
        'challenger_id' => $guitarists['listener']->id,
        'challenged_id' => $guitarists[$opponent]->id,
        'status' => $status,
    ]);
}
