<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PlayerNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_is_private_and_opening_an_item_marks_it_as_read(): void
    {
        $this->withoutVite();
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $recipient = User::factory()->create(['username' => 'stringpilot']);
        Mail::fake();

        $this->get('/notifications', ['Accept' => 'text/html'])->assertUnauthorized();
        $challenge = $this->actingAs($challenger)->postJson('/battles', [
            'opponent_username' => $recipient->username,
        ])->assertCreated();
        $battlePath = parse_url($challenge->json('data.battle_url'), PHP_URL_PATH);
        $comment = $this->postJson($battlePath.'/comments', ['body' => 'Here is my idea for the battle.'])
            ->assertCreated()->json('data');
        $this->assertSame(0, $challenger->notifications()->count());
        $notification = $recipient->unreadNotifications()->where('data->title', 'Battle challenge')->sole();
        $commentNotification = $recipient->unreadNotifications()->where('data->title', 'New battle comment')->sole();
        $this->assertSame($battlePath.'#comment-'.$comment['id'], $commentNotification->data['url']);
        $open = route('notifications.open', $notification->id);
        $this->post($open)->assertNotFound();

        $this->actingAs($recipient)->get('/notifications')->assertOk()
            ->assertSeeText('Battle challenge')
            ->assertSeeText('New battle comment')
            ->assertSeeText('ago')
            ->assertSee('notification-avatar', false)
            ->assertSeeText('@riffmaker')
            ->assertSee('aria-label="Notifications, 2 unread"', false);
        $this->post($open)->assertRedirect($battlePath);
        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame(1, $recipient->unreadNotifications()->count());
        $this->post('/notifications/read-all')->assertRedirect(route('notifications.index'));
        $this->assertSame(0, $recipient->unreadNotifications()->count());
    }

    public function test_approval_is_in_the_inbox_even_if_email_fails(): void
    {
        $member = User::factory()->create(['username' => 'riffmaker']);
        $pending = User::factory()->create(['username' => 'new-player']);
        $pending->membership_pending = true;
        $pending->save();
        Mail::shouldReceive('to')->with($pending->email)->once()
            ->andThrow(new \RuntimeException('Mail transport unavailable'));

        $this->actingAs($member)->postJson('/guitarists/new-player/invite')->assertCreated()
            ->assertJsonPath('data.mail_sent', false);

        $data = $pending->unreadNotifications()->sole()->data;
        $this->assertSame('Your membership is active', $data['title']);
        $this->assertSame('/guitarists/new-player', $data['url']);
    }
}
