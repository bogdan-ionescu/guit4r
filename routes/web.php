<?php

use App\Http\Controllers\BattleBallotController;
use App\Http\Controllers\BattleCommentController;
use App\Http\Controllers\BattleController;
use App\Http\Controllers\BattleSubmissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecordingController;
use App\Http\Controllers\SignupController;
use App\Http\Middleware\EnsureGuitarist;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/register', [SignupController::class, 'register']);
Route::get('/auth/google/redirect', [SignupController::class, 'redirectToGoogle']);
Route::get('/auth/google/callback', [SignupController::class, 'googleCallback']);
Route::post('/onboarding/username', [SignupController::class, 'claimUsername']);
Route::get('/guitarists/{guitarist:username}', [ProfileController::class, 'show'])->name('guitarists.show');
Route::get('/media/recordings/{recording}', [RecordingController::class, 'show'])->name('recording-audio.show');

Route::middleware(['auth', 'can:manage,guitarist'])->prefix('/guitarists/{guitarist:username}')->group(function () {
    Route::delete('/', [ProfileController::class, 'destroy']);
    Route::post('/recordings', [RecordingController::class, 'store']);
    Route::patch('/recordings/{recording}', [RecordingController::class, 'update'])->whereNumber('recording');
    Route::delete('/recordings/{recording}', [RecordingController::class, 'destroy'])->whereNumber('recording');
});

Route::get('/battles', [BattleController::class, 'index']);
Route::get('/battles/{battle}', [BattleController::class, 'show'])->name('battles.show');
Route::get('/battles/{battle}/comments', [BattleCommentController::class, 'index']);
Route::get('/media/battle-submissions/{submission}', [BattleSubmissionController::class, 'show'])->name('battle-audio.show');

Route::middleware(['auth', EnsureGuitarist::class])->group(function () {
    Route::post('/battles', [BattleController::class, 'store']);
    Route::post('/battles/{battle}/accept', [BattleController::class, 'accept']);
    Route::post('/battles/{battle}/decline', [BattleController::class, 'decline']);
    Route::post('/battles/{battle}/submissions', [BattleSubmissionController::class, 'store']);
    Route::post('/battles/{battle}/votes', [BattleBallotController::class, 'store']);
    Route::post('/battles/{battle}/comments', [BattleCommentController::class, 'store']);
});
