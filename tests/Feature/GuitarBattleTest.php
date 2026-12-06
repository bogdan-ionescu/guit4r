<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GuitarBattleTest extends TestCase
{
    use RefreshDatabase;

    private User $challenger;

    private User $challenged;

    private User $voter;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));

        $this->challenger = User::factory()->create(['username' => 'challenger']);
        $this->challenged = User::factory()->create(['username' => 'challenged']);
        $this->voter = User::factory()->create(['username' => 'listener']);
    }

    public function test_a_guest_cannot_challenge_a_guitarist(): void
    {
        $this->postJson('/battles', ['opponent_username' => $this->challenged->username])
            ->assertUnauthorized();
    }

    public function test_a_challenge_requires_another_existing_guitarist(): void
    {
        $this->actingAs($this->challenger);

        foreach ([$this->challenger->username, 'unknown-guitarist'] as $username) {
            $this->postJson('/battles', ['opponent_username' => $username])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('opponent_username');
        }
    }

    public function test_a_new_challenge_immediately_has_its_own_comment_section(): void
    {
        $battle = $this->challenge();
        $otherBattle = $this->challenge($this->voter);

        $this->getJson("/battles/{$battle}/comments")
            ->assertOk()
            ->assertJsonPath('data', []);

        $this->actingAs($this->challenged)
            ->postJson("/battles/{$battle}/comments", ['body' => 'Looking forward to round one.'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Looking forward to round one.')
            ->assertJsonPath('data.author.username', $this->challenged->username);

        auth()->logout();

        $this->getJson("/battles/{$battle}/comments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Looking forward to round one.')
            ->assertJsonPath('data.0.author.username', $this->challenged->username);

        $this->getJson("/battles/{$otherBattle}/comments")
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_posting_a_battle_comment_requires_a_signed_in_guitarist_and_a_message(): void
    {
        $battle = $this->challenge();
        auth()->logout();

        $this->postJson("/battles/{$battle}/comments", ['body' => 'Good luck!'])
            ->assertUnauthorized();

        $this->actingAs($this->voter)
            ->postJson("/battles/{$battle}/comments", ['body' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        $this->postJson("/battles/{$battle}/comments", ['body' => 'Good luck!'])
            ->assertCreated();

        $this->getJson("/battles/{$battle}/comments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Good luck!');
    }

    public function test_a_battle_accepts_exactly_four_submissions_in_turn_order(): void
    {
        $battle = $this->challenge();

        $this->submit($battle, $this->voter, 1)->assertForbidden();
        $this->submit($battle, $this->challenged, 1)->assertConflict();
        $this->submit($battle, $this->challenger, 2)->assertConflict();

        $this->submit($battle, $this->challenger, 1)->assertCreated();
        $this->submit($battle, $this->challenger, 1)->assertConflict();
        $this->submit($battle, $this->challenger, 2)->assertConflict();
        $this->submit($battle, $this->challenged, 2)->assertConflict();

        $this->submit($battle, $this->challenged, 1)->assertCreated();
        $this->submit($battle, $this->challenged, 2)->assertConflict();
        $this->submit($battle, $this->challenger, 2)->assertCreated();
        $this->getJson("/battles/{$battle}")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->submit($battle, $this->challenged, 2)->assertCreated();
        $this->submit($battle, $this->challenged, 2)->assertConflict();

        $this->getJson("/battles/{$battle}")
            ->assertOk()
            ->assertJsonPath('data.status', 'voting')
            ->assertJsonCount(4, 'data.submissions')
            ->assertJsonPath('data.submissions.*.round', [1, 1, 2, 2])
            ->assertJsonPath('data.submissions.*.guitarist_id', [
                $this->challenger->id,
                $this->challenged->id,
                $this->challenger->id,
                $this->challenged->id,
            ]);
    }

    public function test_a_turn_requires_an_audio_file_and_rejected_uploads_do_not_consume_the_turn(): void
    {
        $battle = $this->challenge();

        $this->actingAs($this->challenger)
            ->post("/battles/{$battle}/submissions", ['round' => 1], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audio');

        $this->submit($battle, $this->challenger, 1, UploadedFile::fake()->createWithContent('notes.txt', 'Chords'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audio');

        $this->submit($battle, $this->challenger, 1)->assertCreated();
    }

    public function test_only_other_signed_in_guitarists_can_vote_during_the_voting_phase(): void
    {
        $battle = $this->challenge();

        $this->vote($battle, $this->voter)->assertConflict();
        $this->finishPerformances($battle);

        auth()->logout();
        $this->postJson("/battles/{$battle}/votes", ['skills' => $this->ballot()])
            ->assertUnauthorized();

        $this->vote($battle, $this->challenger)->assertForbidden();
        $this->vote($battle, $this->challenged)->assertForbidden();
        $this->vote($battle, $this->voter)->assertCreated();
        $this->vote($battle, $this->voter)->assertConflict();
    }

    public function test_a_ballot_requires_all_five_skills_and_each_pick_must_be_a_participant(): void
    {
        $battle = $this->challenge();
        $this->finishPerformances($battle);

        $ballot = $this->ballot();
        unset($ballot['response']);
        $ballot['rhythm'] = $this->voter->id;

        $this->actingAs($this->voter)
            ->postJson("/battles/{$battle}/votes", ['skills' => $ballot])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['skills.response', 'skills.rhythm']);

        $response = $this->vote($battle, $this->voter)->assertCreated();

        foreach ($this->ballot() as $skill => $guitaristId) {
            $response->assertJsonPath('data.skills.'.$skill, $guitaristId);
        }
    }

    public function test_voting_ends_exactly_seven_days_after_the_final_submission(): void
    {
        $start = Carbon::parse('2030-01-01 12:00:00', 'UTC');
        $this->travelTo($start);
        $battle = $this->challenge();

        $finalTurn = $start->copy()->addDays(3);
        $this->travelTo($finalTurn);
        $this->finishPerformances($battle);

        $deadline = $finalTurn->copy()->addDays(7);
        $this->travelTo($deadline->copy()->subSecond());
        $this->getJson("/battles/{$battle}")
            ->assertOk()
            ->assertJsonPath('data.status', 'voting');
        $this->vote($battle, $this->voter)->assertCreated();

        $this->travelTo($deadline);
        $lateVoter = User::factory()->create(['username' => 'late-listener']);

        // Check the deadline before any read of the battle can update its status.
        $this->vote($battle, $lateVoter)->assertConflict();
        $this->getJson("/battles/{$battle}")
            ->assertOk()
            ->assertJsonPath('data.status', 'concluded');
    }

    public function test_battle_filters_use_the_current_status_without_a_job_or_detail_page_visit(): void
    {
        $this->travelTo(Carbon::parse('2030-01-01 12:00:00', 'UTC'));
        $concluded = $this->challenge();
        $this->finishPerformances($concluded);

        $this->travel(7)->days();
        $inProgress = $this->challenge();
        // Use another opponent so an implementation may restrict repeat active challenges.
        $voting = $this->challenge($this->voter);
        $this->finishPerformances($voting, $this->voter);
        auth()->logout();

        foreach (['concluded' => $concluded, 'in_progress' => $inProgress, 'voting' => $voting] as $status => $battle) {
            $this->getJson('/battles?status='.$status)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $battle)
                ->assertJsonPath('data.0.status', $status);
        }
    }

    private function challenge(?User $opponent = null): int
    {
        return $this->actingAs($this->challenger)
            ->postJson('/battles', ['opponent_username' => ($opponent ?? $this->challenged)->username])
            ->assertCreated()
            ->assertJsonPath('data.status', 'in_progress')
            ->json('data.id');
    }

    private function finishPerformances(int $battle, ?User $opponent = null): void
    {
        $opponent ??= $this->challenged;

        $this->submit($battle, $this->challenger, 1)->assertCreated();
        $this->submit($battle, $opponent, 1)->assertCreated();
        $this->submit($battle, $this->challenger, 2)->assertCreated();
        $this->submit($battle, $opponent, 2)->assertCreated();
    }

    private function submit(
        int $battle,
        User $guitarist,
        int $round,
        ?UploadedFile $audio = null,
    ): TestResponse {
        // A short mono PCM WAV with a valid header and 800 samples.
        $samples = str_repeat("\0", 1600);
        $wav = pack('a4Va4a4VvvVVvva4V', 'RIFF', 36 + strlen($samples), 'WAVE',
            'fmt ', 16, 1, 1, 8000, 16000, 2, 16, 'data', strlen($samples)).$samples;

        return $this->actingAs($guitarist)->post("/battles/{$battle}/submissions", [
            'round' => $round,
            'audio' => $audio ?? UploadedFile::fake()->createWithContent('take.wav', $wav),
        ], ['Accept' => 'application/json']);
    }

    private function vote(int $battle, User $guitarist): TestResponse
    {
        return $this->actingAs($guitarist)
            ->postJson("/battles/{$battle}/votes", ['skills' => $this->ballot()]);
    }

    private function ballot(): array
    {
        return [
            'precision' => $this->challenger->id,
            'rhythm' => $this->challenged->id,
            'phrasing' => $this->challenged->id,
            'originality' => $this->challenger->id,
            'response' => $this->challenged->id,
        ];
    }
}
