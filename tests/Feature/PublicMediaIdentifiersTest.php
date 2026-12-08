<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class PublicMediaIdentifiersTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    public function test_battle_links_use_distinct_stable_public_hashes(): void
    {
        $this->withoutVite();
        Mail::fake();
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);

        $links = [];
        for ($challenge = 0; $challenge < 2; $challenge++) {
            $response = $this->actingAs($challenger)->postJson('/battles', [
                'opponent_username' => $opponent->username,
            ])->assertCreated();
            $links[] = parse_url($response->json('data.battle_url'), PHP_URL_PATH);
        }

        foreach ($links as $link) {
            $this->assertMatchesRegularExpression('~^/battles/[a-f0-9]{32}$~', $link);
        }
        $this->assertNotSame($links[0], $links[1]);

        $link = $links[0];
        $this->actingAs($opponent)->postJson("{$link}/accept")->assertOk()
            ->assertJsonPath('data.status', 'in_progress');
        Auth::logout();

        $this->getJson($link)->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->get('/battles')->assertOk()->assertSee('href="'.url($link).'"', false);
        foreach ([$challenger, $opponent] as $player) {
            $this->get("/guitarists/{$player->username}")->assertOk()->assertSee('href="'.$link.'"', false);
        }

        $this->post('/sign-in', [
            'email' => $opponent->email,
            'password' => 'password',
            'next' => $link,
        ])->assertRedirect($link);
    }

    public function test_profile_recordings_use_distinct_stable_public_hashes(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $profile = "/guitarists/{$owner->username}";

        $links = [];
        foreach ([11, 12] as $sample) {
            $links[] = $this->actingAs($owner)->post("{$profile}/recordings", [
                'title' => 'Solo '.$sample,
                'audio' => $this->wavUpload($sample),
            ], ['Accept' => 'application/json'])->assertCreated()->json('data.audio_url');
        }

        foreach ($links as $link) {
            $this->assertMatchesRegularExpression('~^/media/recordings/[a-f0-9]{32}$~', $link);
        }
        $this->assertNotSame($links[0], $links[1]);
        Auth::logout();

        $recordings = $this->getJson($profile)->assertOk()->json('data.recordings');
        $this->assertEqualsCanonicalizing($links, array_column($recordings, 'audio_url'));
        $this->assertPlayableAudio($links[0], 11);
        $this->assertPlayableAudio($links[1], 12);
    }

    public function test_battle_takes_use_distinct_stable_public_hashes(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.default'));
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $response = $this->actingAs($challenger)->postJson('/battles', [
            'opponent_username' => $opponent->username,
        ])->assertCreated();
        $battle = parse_url($response->json('data.battle_url'), PHP_URL_PATH);
        $this->actingAs($opponent)->postJson("{$battle}/accept")->assertOk();

        $links = [];
        foreach ([$challenger, $opponent] as $index => $player) {
            $links[] = $this->actingAs($player)->post("{$battle}/submissions", [
                'round' => 1,
                'audio' => $this->wavUpload(21 + $index),
            ], ['Accept' => 'application/json'])->assertCreated()->json('data.audio_url');
        }

        foreach ($links as $link) {
            $this->assertMatchesRegularExpression('~^/media/battle-submissions/[a-f0-9]{32}$~', $link);
        }
        $this->assertNotSame($links[0], $links[1]);
        Auth::logout();

        $submissions = $this->getJson($battle)->assertOk()->json('data.submissions');
        $this->assertSame($links, array_column($submissions, 'audio_url'));
        $this->assertPlayableAudio($links[0], 21);
        $this->assertPlayableAudio($links[1], 22);
    }
}
