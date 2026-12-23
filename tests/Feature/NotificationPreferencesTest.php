<?php

namespace Tests\Feature;

use App\Mail\BattleChallengeMail;
use App\Mail\BattleCommentMail;
use App\Mail\BattleUploadMail;
use App\Mail\PlayerActivityMail;
use App\Models\User;
use App\Notifications\PlayerActivity;
use App\Services\NotificationEmailDelivery;
use App\Services\NotificationPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private const HTML = ['Accept' => 'text/html'];

    public function test_account_settings_show_separate_in_app_and_email_controls_and_save_them(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['username' => 'guitarist']);
        $this->actingAs($user)->get('/guitarist/manage?section=notifications', self::HTML)
            ->assertOk()->assertSeeText('Notification preferences')
            ->assertSeeText('In-app')->assertSeeText('Email')
            ->assertSeeText('Backing tracks added to battles')
            ->assertSee('name="preferences[new_followers][in_app]"', false)
            ->assertSee('name="preferences[new_followers][email]"', false);

        $values = [];
        foreach (app(NotificationPreferences::class)->forUser($user) as $key => $preference) {
            $values[$key] = ['in_app' => $preference['in_app'], 'email' => $preference['email']];
        }
        $values['new_followers'] = ['in_app' => false, 'email' => true];
        $this->patchJson(route('guitarists.notification-preferences.update', $user, absolute: false), [
            'preferences' => $values,
        ])->assertOk()->assertJsonPath('data.preferences.new_followers.in_app', false)
            ->assertJsonPath('data.preferences.new_followers.email', true);

        $this->assertSame(false, $user->fresh()->notification_preferences['new_followers']['in_app']);
        $this->assertSame(true, $user->fresh()->notification_preferences['new_followers']['email']);
    }

    public function test_in_app_and_email_preferences_are_applied_independently(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['username' => 'guitarist']);
        $follower = User::factory()->create(['username' => 'fan']);
        $owner->notification_preferences = [
            'new_followers' => ['in_app' => false, 'email' => true],
        ];
        $owner->save();

        $this->actingAs($follower)->post('/guitarist/follow')->assertRedirect();

        $this->assertSame(0, $owner->notifications()->count());
        Mail::assertSent(PlayerActivityMail::class, fn ($mail) => $mail->hasTo($owner->email)
            && $mail->heading === 'New follower'
            && str_contains($mail->bodyCopy, '@fan started following you'));
        $mail = Mail::sent(PlayerActivityMail::class)->sole();
        $rendered = $mail->render();
        $settingsUrl = route('guitarists.manage', ['guitarist' => $owner->username, 'section' => 'notifications']);
        $this->assertStringContainsString('You’re receiving this because email notifications for this activity are enabled.', $rendered);
        $this->assertStringContainsString($settingsUrl, $rendered);
    }

    public function test_defaults_and_independent_channel_overrides_cover_every_notification_type(): void
    {
        $user = User::factory()->create(['username' => 'guitarist']);
        $preferences = app(NotificationPreferences::class);
        $resolved = $preferences->forUser($user);
        $emailEnabledByDefault = [
            'battle_challenges', 'battle_comments', 'battle_takes', 'battle_take_replacements', 'shared_audio', 'backing_tracks',
        ];

        $this->assertSame([
            'battle_challenges', 'battle_comments', 'battle_takes', 'battle_take_replacements', 'shared_audio', 'backing_tracks',
            'new_followers', 'profile_recordings', 'recording_likes', 'comment_likes', 'followed_activity', 'account_updates',
        ], array_keys($resolved));

        foreach ($resolved as $key => $value) {
            $this->assertTrue($value['in_app'], "{$key} should be enabled in-app by default.");
            $this->assertSame(in_array($key, $emailEnabledByDefault, true), $value['email'], "Unexpected email default for {$key}.");
        }

        Mail::fake();
        foreach (array_keys($resolved) as $key) {
            $user->notification_preferences = [$key => ['in_app' => false, 'email' => true]];
            $user->save();
            $freshUser = $user->fresh();
            $activity = new PlayerActivity('Test activity', 'Test message', '/', preferenceKey: $key);

            $this->assertSame([], $activity->via($freshUser), "{$key} should respect its in-app preference.");
            $this->assertTrue(app(NotificationEmailDelivery::class)->send($freshUser, $activity), "{$key} should respect its email preference.");
        }
        Mail::assertSent(PlayerActivityMail::class, count($resolved));

        Mail::fake();
        foreach (array_keys($resolved) as $key) {
            $user->notification_preferences = [$key => ['in_app' => true, 'email' => false]];
            $user->save();
            $freshUser = $user->fresh();
            $activity = new PlayerActivity('Test activity', 'Test message', '/', preferenceKey: $key);

            $this->assertSame(['database'], $activity->via($freshUser), "{$key} should keep in-app enabled independently.");
            $this->assertFalse(app(NotificationEmailDelivery::class)->send($freshUser, $activity), "{$key} should suppress email independently.");
        }
        Mail::assertNothingSent();
    }

    public function test_every_preference_controlled_email_template_includes_the_settings_link(): void
    {
        Mail::fake();
        $user = User::factory()->create(['username' => 'guitarist']);
        $settingsUrl = route('guitarists.manage', ['guitarist' => $user->username, 'section' => 'notifications']);
        $delivery = app(NotificationEmailDelivery::class);
        $messages = [
            ['battle_challenges', new BattleChallengeMail('fan', '/battles/1')],
            ['battle_comments', new BattleCommentMail('fan', '/battles/1#comment-1')],
            ['battle_takes', new BattleUploadMail('New battle take', '@fan posted a take.', '/battles/1')],
            ['new_followers', new PlayerActivityMail('New follower', '@fan followed you.', '/fan')],
        ];

        foreach ($messages as [$key, $mail]) {
            $user->notification_preferences = [$key => ['in_app' => true, 'email' => true]];
            $user->save();
            $activity = new PlayerActivity('Test activity', 'Test message', '/', preferenceKey: $key);
            $this->assertTrue($delivery->send($user, $activity, $mail));
            $sent = Mail::sent($mail::class)->last();
            $this->assertNotNull($sent);
            $this->assertStringContainsString('You’re receiving this because email notifications for this activity are enabled.', $sent->render());
            $this->assertStringContainsString($settingsUrl, $sent->render());
        }
    }
}
