<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyBattlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_my_battles_highlights_incoming_challenges_and_the_viewers_upload_turns(): void
    {
        $player = User::factory()->create(['username' => 'my-player']);
        $other = User::factory()->create(['username' => 'other-player']);

        Battle::issue($other->id, $player->id);
        Battle::issue($player->id, User::factory()->create(['username' => 'outgoing-opponent'])->id);

        $firstTurn = Battle::issue($player->id, $other->id);
        $firstTurn->update(['status' => Battle::IN_PROGRESS]);

        $secondTurn = Battle::issue($other->id, $player->id);
        $secondTurn->update(['status' => Battle::IN_PROGRESS]);
        $secondTurn->submissions()->create([
            'guitarist_id' => $other->id,
            'turn' => 1,
            'audio_path' => 'battle-submissions/other.wav',
            'audio_type' => 'audio/wav',
        ]);

        $roundTwo = Battle::issue($player->id, $other->id);
        $roundTwo->update(['status' => Battle::IN_PROGRESS]);
        foreach ([[$player, 1], [$other, 2]] as [$guitarist, $turn]) {
            $roundTwo->submissions()->create([
                'guitarist_id' => $guitarist->id,
                'turn' => $turn,
                'audio_path' => "battle-submissions/round-two-{$turn}.wav",
                'audio_type' => 'audio/wav',
            ]);
        }

        $waitingOnOpponent = Battle::issue($player->id, User::factory()->create(['username' => 'waiting-opponent'])->id);
        $waitingOnOpponent->update(['status' => Battle::IN_PROGRESS]);
        $waitingOnOpponent->submissions()->create([
            'guitarist_id' => $player->id,
            'turn' => 1,
            'audio_path' => 'battle-submissions/player.wav',
            'audio_type' => 'audio/wav',
        ]);

        $response = $this->actingAs($player)->get('/battles', ['Accept' => 'text/html'])->assertOk()
            ->assertSeeText('My Battles')
            ->assertSee('aria-label="4 actions pending"', false);

        $dom = new DOMDocument;
        @$dom->loadHTML($response->getContent());
        $section = (new DOMXPath($dom))->query('//*[@aria-labelledby="my-battles-title"]')->item(0);
        $this->assertNotNull($section);
        $this->assertStringContainsString('Accept or decline challenge', $section->textContent);
        $this->assertStringContainsString('Upload Round 1 take', $section->textContent);
        $this->assertStringContainsString('Upload Round 2 take', $section->textContent);
        $this->assertStringNotContainsString('waiting-opponent', $section->textContent);
    }

    public function test_my_battles_shows_zero_when_the_player_has_no_action_items(): void
    {
        $player = User::factory()->create(['username' => 'idle-player']);

        $this->actingAs($player)->get('/battles', ['Accept' => 'text/html'])->assertOk()
            ->assertSeeText('My Battles')
            ->assertSeeText('The crowd is waiting.')
            ->assertSeeText('The stage is clear. Pick a guitarist and give the community a performance they’ll remember forever.')
            ->assertSeeText('Browse guitarists')
            ->assertSee('href="'.route('guitarists.index').'"', false);
    }

    public function test_empty_action_state_acknowledges_other_battles_that_are_still_active(): void
    {
        $player = User::factory()->create(['username' => 'busy-player']);
        $firstOpponent = User::factory()->create(['username' => 'first-opponent']);
        $secondOpponent = User::factory()->create(['username' => 'second-opponent']);
        $thirdOpponent = User::factory()->create(['username' => 'third-opponent']);

        Battle::issue($player->id, $firstOpponent->id);

        $inProgress = Battle::issue($player->id, $secondOpponent->id);
        $inProgress->update(['status' => Battle::IN_PROGRESS]);
        $inProgress->submissions()->create([
            'guitarist_id' => $player->id,
            'turn' => 1,
            'audio_path' => 'battle-submissions/busy-player.wav',
            'audio_type' => 'audio/wav',
        ]);

        $voting = Battle::issue($thirdOpponent->id, $player->id);
        $voting->update(['status' => Battle::VOTING, 'voting_ends_at' => now()->addDay()]);

        $this->actingAs($player)->get('/battles', ['Accept' => 'text/html'])->assertOk()
            ->assertSeeText('The crowd is waiting.')
            ->assertSeeText('You have 3 battles in play or awaiting a reply. There’s always room to make history again. Pick a guitarist and give the community a performance they’ll remember forever.')
            ->assertSeeText('Browse guitarists');
    }
}
