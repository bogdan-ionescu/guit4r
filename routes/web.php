<?php

use App\Http\Controllers\AvatarController;
use App\Http\Controllers\BackingTrackController;
use App\Http\Controllers\BattleAssetController;
use App\Http\Controllers\BattleBackingTrackController;
use App\Http\Controllers\BattleBallotController;
use App\Http\Controllers\BattleCommentController;
use App\Http\Controllers\BattleController;
use App\Http\Controllers\BattleSubmissionController;
use App\Http\Controllers\BattleSubmissionReplacementController;
use App\Http\Controllers\BrowserAuthController;
use App\Http\Controllers\CopyrightReportController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationPreferencesController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecordingController;
use App\Http\Controllers\SignupController;
use App\Http\Middleware\EnsureGuitarist;
use App\Models\Recording;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'show'])->name('home');
Route::view('/terms-of-service', 'legal.terms')->name('terms');
Route::get('/copyright-reports', [CopyrightReportController::class, 'create'])->name('copyright-reports.create');
Route::post('/copyright-reports', [CopyrightReportController::class, 'store'])->middleware('throttle:5,1')->name('copyright-reports.store');

Route::get('/sign-in', [BrowserAuthController::class, 'showLogin'])->name('login');
Route::post('/sign-in', [BrowserAuthController::class, 'login'])->middleware(['guest', 'throttle:10,1'])->name('login.store');
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'send'])->middleware('throttle:5,1')->name('password.email');
});
Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
Route::get('/sign-up', [BrowserAuthController::class, 'showSignup'])->name('signup');
Route::post('/sign-out', [BrowserAuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::middleware('auth')->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
    Route::post('/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('open');
});
Route::get('/onboarding/username', [BrowserAuthController::class, 'showOnboarding']);

Route::post('/register', [SignupController::class, 'register']);
Route::get('/auth/google/redirect', [SignupController::class, 'redirectToGoogle']);
Route::get('/auth/google/callback', [SignupController::class, 'googleCallback']);
Route::post('/onboarding/username', [SignupController::class, 'claimUsername']);
Route::get('/media/avatars/{guitarist:username}/{image}', [AvatarController::class, 'show'])->name('avatars.show');
Route::get('/media/recordings/{recording}', [RecordingController::class, 'show'])->name('recording-audio.show');
Route::post('/media/recordings/{recording}/plays', [RecordingController::class, 'recordPlay'])
    ->middleware('throttle:120,1')->name('recording-audio.plays');
Route::get('/media/recordings/{recording}/original', [RecordingController::class, 'downloadOriginal'])->name('recording-audio.original');
Route::get('/media/recordings/{recording}/download', [RecordingController::class, 'download'])->name('recording-audio.download');

Route::bind('recording', function (string $value): Recording {
    $field = (string) (int) $value === $value && (int) $value > 0 ? 'id' : 'public_id';

    return Recording::withTrashed()->where($field, $value)->firstOrFail();
});

Route::get('/battles', [BattleController::class, 'index'])->name('battles.index');
Route::get('/backing-tracks', [BackingTrackController::class, 'index'])->name('backing-tracks.index');
Route::middleware(['auth', EnsureGuitarist::class])->get('/battles/challenge', [BattleController::class, 'create'])->name('battles.create');
Route::middleware(['auth', EnsureGuitarist::class])->get('/battles/opponents', [BattleController::class, 'opponents'])->name('battles.opponents');
Route::get('/battles/{battle}', [BattleController::class, 'show'])->name('battles.show');
Route::get('/battles/{battle}/votes', [BattleBallotController::class, 'index'])->name('battles.votes');
Route::get('/battles/{battle}/comments', [BattleCommentController::class, 'index']);
Route::get('/media/battle-submissions/{submission}', [BattleSubmissionController::class, 'show'])->name('battle-audio.show');
Route::post('/media/battle-submissions/{submission}/plays', [BattleSubmissionController::class, 'recordPlay'])
    ->middleware('throttle:120,1')->name('battle-audio.plays');
Route::get('/media/battle-submissions/{submission}/original', [BattleSubmissionController::class, 'downloadOriginal'])->name('battle-audio.original');
Route::get('/media/battle-assets/{asset}', [BattleAssetController::class, 'play'])->name('battle-assets.play');
Route::get('/media/battle-assets/{asset}/download', [BattleAssetController::class, 'download'])->name('battle-assets.download');

Route::middleware(['auth', EnsureGuitarist::class])->group(function () {
    Route::post('/battles/{battle}/backing-tracks', [BattleBackingTrackController::class, 'store'])->name('battle-backing-tracks.store');
    Route::delete('/battles/{battle}/backing-tracks/{recording}', [BattleBackingTrackController::class, 'destroy'])->name('battle-backing-tracks.destroy');
    Route::post('/comments/{comment}/likes', [LikeController::class, 'storeComment'])->whereNumber('comment')->name('comments.likes.store');
    Route::delete('/comments/{comment}/likes', [LikeController::class, 'destroyComment'])->whereNumber('comment')->name('comments.likes.destroy');
    Route::post('/recordings/{recording}/likes', [LikeController::class, 'storeRecording'])->name('recordings.likes.store');
    Route::delete('/recordings/{recording}/likes', [LikeController::class, 'destroyRecording'])->name('recordings.likes.destroy');
    Route::post('/battles/{battle}/assets', [BattleAssetController::class, 'store'])->name('battle-assets.store');
    Route::delete('/media/battle-assets/{asset}', [BattleAssetController::class, 'destroy'])->name('battle-assets.destroy');
    Route::post('/invitations', [InvitationController::class, 'store'])->name('invitations.store');
    Route::post('/battles', [BattleController::class, 'store']);
    Route::post('/battles/{battle}/accept', [BattleController::class, 'accept']);
    Route::post('/battles/{battle}/decline', [BattleController::class, 'decline']);
    Route::post('/battles/{battle}/submissions', [BattleSubmissionController::class, 'store']);
    Route::post('/battles/{battle}/submissions/{submission}/replacement', [BattleSubmissionReplacementController::class, 'store'])->name('battle-submission-replacements.store');
    Route::post('/battles/{battle}/submission-replacements/{replacement}/approve', [BattleSubmissionReplacementController::class, 'approve'])->name('battle-submission-replacements.approve');
    Route::post('/battles/{battle}/submission-replacements/{replacement}/reject', [BattleSubmissionReplacementController::class, 'reject'])->name('battle-submission-replacements.reject');
    Route::post('/battles/{battle}/submission-replacements/{replacement}/cancel', [BattleSubmissionReplacementController::class, 'cancel'])->name('battle-submission-replacements.cancel');
    Route::get('/battles/{battle}/submission-replacements/{replacement}/audio', [BattleSubmissionReplacementController::class, 'play'])->name('battle-submission-replacements.audio');
    Route::post('/battles/{battle}/votes', [BattleBallotController::class, 'store']);
    Route::post('/battles/{battle}/comments', [BattleCommentController::class, 'store']);
});

Route::get('/members', [ProfileController::class, 'index'])->name('members.index');
Route::get('/{guitarist:username}/followers', [ProfileController::class, 'network'])->defaults('direction', 'followers')->name('guitarists.followers');
Route::get('/{guitarist:username}/following', [ProfileController::class, 'network'])->defaults('direction', 'following')->name('guitarists.following');
Route::get('/{guitarist:username}', [ProfileController::class, 'show'])->withTrashed()->name('guitarists.show');

Route::middleware(['auth', EnsureGuitarist::class])->group(function () {
    Route::post('/{guitarist:username}/follow', [FollowController::class, 'store'])->name('guitarists.follow');
    Route::delete('/{guitarist:username}/follow', [FollowController::class, 'destroy'])->name('guitarists.unfollow');
    Route::post('/{guitarist:username}/invite', [InvitationController::class, 'inviteProfile'])->name('guitarists.invite');
});

Route::middleware(['auth', 'can:manage,guitarist'])->prefix('/{guitarist:username}')->group(function () {
    Route::get('/manage', [ProfileController::class, 'manage'])->name('guitarists.manage');
    Route::patch('/notification-preferences', [NotificationPreferencesController::class, 'update'])->name('guitarists.notification-preferences.update');
    Route::patch('/password', [PasswordResetController::class, 'change'])->middleware('throttle:10,1')->name('guitarists.password.change');
    Route::post('/password/reset-link', [PasswordResetController::class, 'sendFromProfile'])->middleware('throttle:5,1')->name('guitarists.password.email');
    Route::patch('/', [ProfileController::class, 'update'])->name('guitarists.update');
    Route::delete('/', [ProfileController::class, 'destroy']);
    Route::post('/avatar', [AvatarController::class, 'store'])->name('guitarists.avatar.store');
    Route::delete('/avatar', [AvatarController::class, 'destroy'])->name('guitarists.avatar.destroy');
    Route::post('/recordings', [RecordingController::class, 'store'])->name('guitarists.recordings.store');
    Route::patch('/recordings/{recording}', [RecordingController::class, 'update'])->whereNumber('recording')->name('guitarists.recordings.update');
    Route::delete('/recordings/{recording}', [RecordingController::class, 'destroy'])->whereNumber('recording')->name('guitarists.recordings.destroy');
});
