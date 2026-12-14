<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\BattleBallot;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class GuitarBattleTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    private User $challenger;

    private User $challenged;

    private User $voter;

    protected function setUp(): void
    {
        parent::setUp();

        config(['battles.voting_minutes' => 10_080]);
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

    public function test_only_the_challenged_guitarist_can_accept_or_decline(): void
    {
        $battle = $this->issueChallenge();
        auth()->logout();

        foreach (['accept', 'decline'] as $decision) {
            $this->postJson("/battles/{$battle}/{$decision}")->assertUnauthorized();

            foreach ([$this->challenger, $this->voter] as $guitarist) {
                $this->actingAs($guitarist)->postJson("/battles/{$battle}/{$decision}")
                    ->assertForbidden();
            }

            auth()->logout();
        }

        $this->publicBattle($battle)->assertJsonPath('data.status', 'pending');
    }

    public function test_pending_and_declined_challenges_cannot_receive_takes(): void
    {
        $battle = $this->issueChallenge();

        foreach ([$this->challenger, $this->challenged] as $guitarist) {
            $this->submit($battle, $guitarist, 1)->assertConflict();
        }

        $this->actingAs($this->challenged)->postJson("/battles/{$battle}/decline")
            ->assertOk()
            ->assertJsonPath('data.status', 'declined');

        $this->postJson("/battles/{$battle}/accept")->assertConflict();
        foreach ([$this->challenger, $this->challenged] as $guitarist) {
            $this->submit($battle, $guitarist, 1)->assertConflict();
        }

        $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'declined')
            ->assertJsonCount(0, 'data.submissions');
    }

    public function test_accepting_again_cannot_reset_an_existing_take_or_turn(): void
    {
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->submit($battle, $this->challenger, 1)->assertCreated();

        $this->actingAs($this->challenged)->postJson("/battles/{$battle}/accept")->assertConflict();

        $page = $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonCount(1, 'data.submissions')
            ->assertJsonPath('data.next_turn.guitarist_id', $this->challenged->id)
            ->assertJsonPath('data.next_turn.round', 1);

        $this->assertPlayableAudio($page->json('data.submissions.0.audio_url'), 1);
        $html = $this->withoutVite()->get($this->battlePath($battle))->assertOk();
        $this->assertCount(1, $this->battleHtml($html)->query(
            "//section[@aria-labelledby='challenged-role challenged-handle']//*[normalize-space(text())='Up next · Round 1']",
        ));
        $nextTake = $this->battleHtml($html)->query('//article[contains(@class, "take-next")]');
        $this->assertCount(1, $nextTake);
        $this->assertStringContainsString('Take 2', $nextTake->item(0)->textContent);
        $this->assertStringContainsString('Up next', $nextTake->item(0)->textContent);
        $this->submit($battle, $this->challenged, 1, 2)->assertCreated();
    }

    public function test_a_battle_from_challenge_to_public_result(): void
    {
        $this->travelTo(Carbon::parse('2030-01-01 12:00:00', 'UTC'));
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.next_turn.guitarist_id', $this->challenger->id)
            ->assertJsonPath('data.next_turn.round', 1);

        $turns = [
            [$this->challenger, 1],
            [$this->challenged, 1],
            [$this->challenger, 2],
            [$this->challenged, 2],
        ];

        foreach ($turns as $index => [$guitarist, $round]) {
            $this->submit($battle, $guitarist, $round, $index + 1)->assertCreated();
            $page = $this->publicBattle($battle)
                ->assertJsonCount($index + 1, 'data.submissions')
                ->assertJsonPath("data.submissions.{$index}.guitarist_id", $guitarist->id)
                ->assertJsonPath("data.submissions.{$index}.round", $round);

            $this->assertPlayableAudio($page->json("data.submissions.{$index}.audio_url"), $index + 1);

            $next = $turns[$index + 1] ?? null;
            if ($next) {
                $page->assertJsonPath('data.status', 'in_progress')
                    ->assertJsonPath('data.next_turn.guitarist_id', $next[0]->id)
                    ->assertJsonPath('data.next_turn.round', $next[1]);
            } else {
                $page->assertJsonPath('data.status', 'voting');
                $this->assertNull($page->json('data.result'));
            }

            if ($index === 0) {
                $this->actingAs($this->voter)
                    ->postJson("/battles/{$battle}/comments", ['body' => 'Loved that phrasing.'])
                    ->assertCreated();

                auth()->logout();
                $this->getJson("/battles/{$battle}/comments")
                    ->assertOk()
                    ->assertJsonPath('data.0.body', 'Loved that phrasing.')
                    ->assertJsonPath('data.0.author.username', $this->voter->username);
            }
        }

        $this->vote($battle, $this->voter)->assertCreated();
        $this->assertNull($this->publicBattle($battle)->json('data.result'));

        $this->travel(7)->days();
        $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'concluded')
            ->assertJsonPath('data.result.outcome', 'winner')
            ->assertJsonPath('data.result.winner_id', $this->challenged->id);

        $this->getJson("/battles/{$battle}/comments")
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Loved that phrasing.');
    }

    public function test_a_new_challenge_immediately_has_its_own_comment_section(): void
    {
        $battle = $this->issueChallenge();
        $otherBattle = $this->issueChallenge($this->voter);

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
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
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

    public function test_rejected_submissions_preserve_the_turn_and_the_original_takes(): void
    {
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);

        $this->submit($battle, $this->voter, 1, 99)->assertForbidden();
        $this->submit($battle, $this->challenged, 1, 99)->assertConflict();
        $this->submit($battle, $this->challenger, 2, 99)->assertConflict();
        $this->publicBattle($battle)
            ->assertJsonCount(0, 'data.submissions')
            ->assertJsonPath('data.next_turn.guitarist_id', $this->challenger->id)
            ->assertJsonPath('data.next_turn.round', 1);

        $this->submit($battle, $this->challenger, 1)->assertCreated();
        $original = $this->publicBattle($battle)->json('data.submissions.0.audio_url');

        $this->submit($battle, $this->challenger, 1, 99)->assertConflict();
        $this->submit($battle, $this->challenger, 2, 99)->assertConflict();
        $this->submit($battle, $this->challenged, 2, 99)->assertConflict();

        $page = $this->publicBattle($battle)
            ->assertJsonCount(1, 'data.submissions')
            ->assertJsonPath('data.next_turn.guitarist_id', $this->challenged->id)
            ->assertJsonPath('data.next_turn.round', 1);
        $this->assertPlayableAudio($original, 1);
        $this->assertPlayableAudio($page->json('data.submissions.0.audio_url'), 1);

        $this->submit($battle, $this->challenged, 1, 2)->assertCreated();
        $this->submit($battle, $this->challenged, 2, 99)->assertConflict();
        $this->submit($battle, $this->challenger, 2, 3)->assertCreated();
        $this->submit($battle, $this->challenged, 2, 4)->assertCreated();
        $this->submit($battle, $this->challenged, 2, 99)->assertConflict();

        $page = $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'voting')
            ->assertJsonCount(4, 'data.submissions')
            ->assertJsonPath('data.submissions.*.round', [1, 1, 2, 2])
            ->assertJsonPath('data.submissions.*.guitarist_id', [
                $this->challenger->id,
                $this->challenged->id,
                $this->challenger->id,
                $this->challenged->id,
            ]);

        for ($index = 0; $index < 4; $index++) {
            $this->assertPlayableAudio($page->json("data.submissions.{$index}.audio_url"), $index + 1);
        }
    }

    public function test_a_turn_requires_an_audio_file_and_rejected_uploads_do_not_consume_the_turn(): void
    {
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);

        $this->actingAs($this->challenger)
            ->post("/battles/{$battle}/submissions", ['round' => 1], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audio');

        $this->submit($battle, $this->challenger, 1, audio: UploadedFile::fake()->createWithContent('notes.txt', 'Chords'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audio');

        $this->publicBattle($battle)
            ->assertJsonCount(0, 'data.submissions')
            ->assertJsonPath('data.next_turn.guitarist_id', $this->challenger->id)
            ->assertJsonPath('data.next_turn.round', 1);

        $this->submit($battle, $this->challenger, 1)->assertCreated();
    }

    public function test_only_other_signed_in_guitarists_can_vote_during_the_voting_phase(): void
    {
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);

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

    public function test_battle_views_take_plays_and_profile_visits_are_counted_separately(): void
    {
        $this->withoutVite();
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);
        auth()->logout();

        $battlePath = $this->battlePath($battle);
        $profilePath = '/guitarists/'.$this->challenger->username;
        $html = ['Accept' => 'text/html'];
        $this->get($battlePath, $html)->assertOk()->assertSeeText('1 view');
        $this->get($battlePath, $html)->assertOk()->assertSeeText('2 views');
        $this->call('HEAD', $battlePath, server: ['HTTP_ACCEPT' => 'text/html'])->assertOk();
        $this->get($profilePath, $html)->assertOk()->assertSeeText('1 profile view');
        $this->getJson($profilePath)->assertJsonPath('data.visit_count', 1);
        $this->getJson($profilePath)->assertJsonPath('data.visit_count', 1);

        $audioUrl = $this->getJson($battlePath)->assertJsonPath('data.view_count', 2)
            ->assertJsonPath('data.submissions.0.play_count', 0)->json('data.submissions.0.audio_url');
        $this->get($audioUrl)->assertOk();
        $this->getJson($battlePath)->assertJsonPath('data.submissions.0.play_count', 0);

        $this->postJson($audioUrl.'/plays')->assertNoContent();
        $this->postJson($audioUrl.'/plays')->assertNoContent();
        $this->getJson($battlePath)->assertJsonPath('data.view_count', 2)
            ->assertJsonPath('data.submissions.0.play_count', 2)
            ->assertJsonPath('data.submissions.1.play_count', 0);
        $this->get($battlePath, $html)->assertOk()->assertSeeText('2 plays');
    }

    public function test_a_ballot_requires_two_integer_scores_from_one_to_five_for_each_skill(): void
    {
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);

        $missingSkill = $this->ballot();
        unset($missingSkill['feel']);
        $this->vote($battle, $this->voter, $missingSkill)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('skills.feel');

        $missingScore = $this->ballot();
        unset($missingScore['rhythm'][$this->challenged->id]);
        $this->vote($battle, $this->voter, $missingScore)
            ->assertUnprocessable()
            ->assertJsonValidationErrors("skills.rhythm.{$this->challenged->id}");

        foreach ([0, 6, 3.5, '3'] as $invalidScore) {
            $ballot = $this->ballot();
            $ballot['precision'][$this->challenger->id] = $invalidScore;
            $this->vote($battle, $this->voter, $ballot)
                ->assertUnprocessable()
                ->assertJsonValidationErrors("skills.precision.{$this->challenger->id}");
        }

        $extraGuitarist = $this->ballot();
        $extraGuitarist['phrasing'][$this->voter->id] = 3;
        $this->vote($battle, $this->voter, $extraGuitarist)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('skills.phrasing');

        $validBallot = $this->ballot();
        $validBallot['precision'] = [$this->challenger->id => 5, $this->challenged->id => 5];
        $response = $this->vote($battle, $this->voter, $validBallot)->assertCreated();

        foreach ($validBallot as $skill => $scores) {
            foreach ($scores as $guitaristId => $score) {
                $response->assertJsonPath("data.skills.{$skill}.{$guitaristId}", $score);
            }
        }
    }

    public function test_voting_ends_exactly_seven_days_after_the_final_submission(): void
    {
        $start = Carbon::parse('2030-01-01 12:00:00', 'UTC');
        $this->travelTo($start);
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);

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

    public function test_new_voting_windows_use_the_configured_duration_and_keep_their_saved_deadline(): void
    {
        config(['battles.voting_minutes' => 1]);
        $finalTurn = Carbon::parse('2030-01-01 12:00:00', 'UTC');
        $this->travelTo($finalTurn);
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);

        config(['battles.voting_minutes' => 10_080]);
        $this->travelTo($finalTurn->copy()->addSeconds(59));
        $this->publicBattle($battle)->assertJsonPath('data.status', 'voting');

        $this->travelTo($finalTurn->copy()->addMinute());
        $this->vote($battle, $this->voter)->assertConflict();
        $this->publicBattle($battle)->assertJsonPath('data.status', 'concluded');
    }

    public function test_battle_filters_use_the_current_status_without_a_job_or_detail_page_visit(): void
    {
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2030-01-01 12:00:00', 'UTC'));
        $concluded = $this->issueChallenge();
        $this->acceptChallenge($concluded);
        $this->finishPerformances($concluded);
        $this->vote($concluded, $this->voter)->assertCreated();

        $this->travel(7)->days();
        $inProgress = $this->issueChallenge();
        $this->acceptChallenge($inProgress);
        // Use another opponent so an implementation may restrict repeat active challenges.
        $voting = $this->issueChallenge($this->voter);
        $this->acceptChallenge($voting, $this->voter);
        $this->finishPerformances($voting, $this->voter);
        $this->postJson("/battles/{$voting}/comments", ['body' => 'Good playing.'])->assertCreated();
        $liveBallot = array_map(fn () => [$this->challenger->id => 4, $this->voter->id => 3], $this->ballot());
        $this->vote($voting, $this->challenged, $liveBallot)->assertCreated();
        auth()->logout();

        foreach (['concluded' => $concluded, 'in_progress' => $inProgress, 'voting' => $voting] as $status => $battle) {
            $this->getJson('/battles?status='.$status)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $battle)
                ->assertJsonPath('data.0.status', $status);
        }

        $longHandle = User::factory()->create(['username' => 'listenerwithaverylongvoterhandle']);
        $newest = $this->issueChallenge($longHandle);
        $this->acceptChallenge($newest, $longHandle);
        $this->finishPerformances($newest, $longHandle);
        auth()->logout();

        $homepage = $this->get('/battles', ['Accept' => 'text/html'])
            ->assertOk()
            ->assertSeeText('@'.$longHandle->username);
        $xpath = $this->battleHtml($homepage);
        $featured = $xpath->query("//*[@aria-labelledby='featured-battle-title']//a[@class='featured-matchup']");
        $this->assertCount(1, $featured);
        $this->assertStringEndsWith($this->battlePath($newest), $featured->item(0)->getAttribute('href'));
        $this->assertStringContainsString('@'.$longHandle->username, $featured->item(0)->textContent);
        $this->assertSame('4/4 takes · 0 comments · 1 vote', $xpath->evaluate("normalize-space(//*[@id='battle-{$concluded}-stats'])"));
        $this->assertSame('0/4 takes · 0 comments · — votes', $xpath->evaluate("normalize-space(//*[@id='battle-{$inProgress}-stats'])"));
        $this->assertSame('4/4 takes · 1 comment · — votes', $xpath->evaluate("normalize-space(//*[@id='battle-{$voting}-stats'])"));

        $homepage->assertSeeText('Create your profile')->assertSeeText('Listen to the battle');
        $this->get('/battles?status=in_progress', ['Accept' => 'text/html'])
            ->assertOk()->assertDontSeeText('Featured battle')->assertSee($this->battlePath($inProgress));
        $this->get('/battles?status=pending', ['Accept' => 'text/html'])
            ->assertOk()->assertSeeText('No pending battles right now.')->assertSeeText('View all battles')
            ->assertDontSeeText('Challenge a guitarist');

        $filtered = $this->get('/battles?status=concluded', ['Accept' => 'text/html'])
            ->assertOk()
            ->assertDontSeeText('Featured battle');
        $rows = $this->battleHtml($filtered)->query("//ul[@aria-label='Completed battles']/li//a");
        $this->assertCount(1, $rows);
        $this->assertStringEndsWith($this->battlePath($concluded), $rows->item(0)->getAttribute('href'));
        $this->assertStringContainsString('@'.$this->challenger->username, $rows->item(0)->textContent);
        $this->assertStringContainsString('@'.$this->challenged->username, $rows->item(0)->textContent);
    }

    public function test_results_sum_scores_and_ignore_duplicate_ballots(): void
    {
        $this->travelTo(Carbon::parse('2030-01-01 12:00:00', 'UTC'));
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);

        $secondVoter = User::factory()->create(['username' => 'second-listener']);

        // The challenger leads in three categories on both ballots and loses 28 to 32 on points.
        $this->vote($battle, $this->voter)->assertCreated();
        $this->vote($battle, $secondVoter)->assertCreated();

        $replacement = array_fill_keys(array_keys($this->ballot()), [
            $this->challenger->id => 5,
            $this->challenged->id => 1,
        ]);
        $this->vote($battle, $this->voter, $replacement)->assertConflict();

        $open = $this->publicBattle($battle)->assertJsonPath('data.status', 'voting');
        $this->assertNull($open->json('data.result'));

        $this->travel(7)->days();
        $closed = $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'concluded')
            ->assertJsonPath('data.result.outcome', 'winner')
            ->assertJsonPath('data.result.winner_id', $this->challenged->id)
            ->assertJsonPath("data.result.totals.{$this->challenger->id}", 28)
            ->assertJsonPath("data.result.totals.{$this->challenged->id}", 32);

        $this->travel(1)->days();
        $this->assertSame($closed->json('data.result'), $this->publicBattle($battle)->json('data.result'));
    }

    public function test_equal_point_totals_conclude_as_a_draw(): void
    {
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);
        $tiedBallot = array_fill_keys(array_keys($this->ballot()), [
            $this->challenger->id => 3,
            $this->challenged->id => 3,
        ]);
        $this->vote($battle, $this->voter, $tiedBallot)->assertCreated();

        $this->travel(7)->days();
        $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'concluded')
            ->assertJsonPath('data.result.outcome', 'draw')
            ->assertJsonPath('data.result.winner_id', null)
            ->assertJsonPath("data.result.totals.{$this->challenger->id}", 15)
            ->assertJsonPath("data.result.totals.{$this->challenged->id}", 15);
    }

    public function test_a_battle_without_ballots_concludes_with_no_votes(): void
    {
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);

        $this->travel(7)->days();

        $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'concluded')
            ->assertJsonPath('data.result.outcome', 'no_votes')
            ->assertJsonPath('data.result.winner_id', null)
            ->assertJsonPath("data.result.totals.{$this->challenger->id}", 0)
            ->assertJsonPath("data.result.totals.{$this->challenged->id}", 0);
    }

    public function test_scorecards_keep_legacy_categories_when_a_battle_has_both_ballot_formats(): void
    {
        $this->withoutVite();
        $battle = Battle::create([
            'challenger_id' => $this->challenger->id,
            'challenged_id' => $this->challenged->id,
            'status' => Battle::VOTING,
            'voting_ends_at' => now()->addHour(),
        ]);
        $legacy = array_fill_keys(['precision', 'rhythm', 'phrasing', 'originality', 'response'], [
            $this->challenger->id => 3,
            $this->challenged->id => 3,
        ]);
        $battle->ballots()->create([
            'voter_id' => $this->voter->id,
            'skills' => $legacy,
            'challenger_points' => 15,
            'challenged_points' => 15,
        ]);
        $newVoter = User::factory()->create(['username' => 'new-voter']);
        $this->actingAs($newVoter)->get(route('battles.show', $battle), ['Accept' => 'text/html'])
            ->assertOk()->assertSeeTextInOrder(array_values(BattleBallot::SKILL_DESCRIPTIONS));
        $this->vote($battle->id, $newVoter)->assertCreated();

        $this->travel(2)->hours();
        $this->get(route('battles.votes', $battle), ['Accept' => 'text/html'])->assertOk()
            ->assertSeeText('Originality')->assertSeeText('Response')
            ->assertSeeText('Feel')->assertSeeText('Creativity')->assertSeeText('—');
    }

    #[TestWith(['html'])]
    #[TestWith(['json'])]
    public function test_guest_scorecards_are_published_at_the_exact_voting_deadline(string $format): void
    {
        $this->withoutVite();
        $started = Carbon::parse('2030-01-01 12:00:00', 'UTC');
        $this->travelTo($started);
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);

        $firstVoter = User::factory()->create(['username' => 'scorecard-echo']);
        $secondVoter = User::factory()->create(['username' => 'scorecard-pick']);
        $challenger = $this->challenger->id;
        $opponent = $this->challenged->id;
        $ballots = [
            [$firstVoter, $this->ballot(), [$challenger => 14, $opponent => 16]],
            [$secondVoter, [
                'precision' => [$challenger => 1, $opponent => 5],
                'rhythm' => [$challenger => 2, $opponent => 4],
                'phrasing' => [$challenger => 3, $opponent => 3],
                'creativity' => [$challenger => 4, $opponent => 2],
                'feel' => [$challenger => 5, $opponent => 1],
            ], [$challenger => 15, $opponent => 15]],
        ];

        foreach ($ballots as [$voter, $scores]) {
            $this->vote($battle, $voter, $scores)->assertCreated();
        }

        auth()->logout();
        $this->assertGuest();
        $deadline = $started->copy()->addDays(7);
        $headers = ['Accept' => $format === 'html' ? 'text/html' : 'application/json'];
        $battleUrl = $this->battlePath($battle);
        $votesUrl = "{$battleUrl}/votes";
        $voters = [$firstVoter->username, $secondVoter->username];

        $this->travelTo($deadline->copy()->subSecond());
        $open = $this->get($battleUrl, $headers)->assertOk();
        if ($format === 'json') {
            $open->assertJsonPath('data.status', 'voting')->assertJsonMissingPath('data.vote_count');
        } else {
            $open->assertSeeText('Voting open')->assertDontSeeText('View individual votes');
        }
        $this->assertNoBallotDetails($open, $voters);
        $this->assertNoBallotDetails($this->get($votesUrl, $headers)->assertNotFound(), $voters);

        $this->travelTo($deadline);
        $closed = $this->get($votesUrl, $headers)->assertOk();
        if ($format === 'json') {
            $closed->assertJsonPath('data.status', 'concluded');
            $publicBallots = $closed->json('data.scorecards');
            $this->assertIsArray($publicBallots, 'The closed public JSON must include data.scorecards.');
            $this->assertCount(2, $publicBallots);
            $scorecards = collect($publicBallots)->keyBy('voter.username');

            foreach ($ballots as [$voter, $scores, $subtotals]) {
                $card = $scorecards->get($voter->username);
                $this->assertIsArray($card, "Missing scorecard for {$voter->username}");
                $this->assertEquals($scores, $card['skills']);
                $this->assertEquals($subtotals, $card['totals']);
            }
        } else {
            $closed->assertSeeText('@challenger vs @challenged')
                ->assertSeeText('Back to battle')
                ->assertSeeText('Voter scorecards');
            $xpath = $this->battleHtml($closed);
            $back = $xpath->query("//a[normalize-space(.)='Back to battle' and @href='{$battleUrl}']");
            $this->assertCount(1, $back);

            $tables = $xpath->query('//table');
            $this->assertCount(1, $tables, 'All public ballots share one table.');
            $table = $tables->item(0);
            $this->assertCount(2, $xpath->query('./thead/tr', $table));
            $groups = $xpath->query('./thead/tr[1]/th', $table);
            $this->assertCount(3, $groups);
            $this->assertSame('Voter', trim($groups->item(0)->textContent));
            $this->assertSame('2', $groups->item(0)->getAttribute('rowspan'));

            foreach ([$this->challenger, $this->challenged] as $index => $guitarist) {
                $header = $groups->item($index + 1);
                $this->assertSame('@'.$guitarist->username, trim($header->textContent));
                $this->assertSame('6', $header->getAttribute('colspan'));
            }

            $columns = $xpath->query('./thead/tr[2]/th', $table);
            $criteria = ['Precision', 'Rhythm', 'Feel', 'Phrasing', 'Creativity', 'Total'];
            $this->assertSame(
                [...$criteria, ...$criteria],
                array_map(fn ($column) => $column->getAttribute('aria-label') ?: trim($column->textContent), iterator_to_array($columns)),
            );

            $this->assertCount(2, $xpath->query('./tbody/tr', $table));
            foreach ($ballots as [$voter, $scores, $subtotals]) {
                $rows = $xpath->query("./tbody/tr[th[normalize-space(.)='@{$voter->username}']]", $table);
                $this->assertCount(1, $rows, "Expected one row for @{$voter->username}.");
                $cells = $xpath->query('./th | ./td', $rows->item(0));
                $this->assertCount(13, $cells);

                $expected = ['@'.$voter->username];
                foreach ([$challenger, $opponent] as $player) {
                    foreach (BattleBallot::SKILLS as $skill) {
                        $expected[] = (string) $scores[$skill][$player];
                    }
                    $expected[] = (string) $subtotals[$player];
                }
                $this->assertSame($expected, array_map(fn ($cell) => trim($cell->textContent), iterator_to_array($cells)));
            }
        }

        $summary = $this->get($battleUrl, $headers)->assertOk();
        if ($format === 'json') {
            $summary->assertJsonPath('data.status', 'concluded')
                ->assertJsonPath('data.result.winner_id', $opponent)
                ->assertJsonPath('data.vote_count', 2)
                ->assertJsonMissingPath('data.scorecards');
        } else {
            $summary->assertSeeText('Battle result')
                ->assertSeeText('Voting closed')
                ->assertDontSeeText('Voter scorecards');
            $link = $this->battleHtml($summary)->query("//a[normalize-space(.)='View individual votes (2)' and @href='{$votesUrl}']");
            $this->assertCount(1, $link);
        }
        $this->assertNoBallotDetails($summary, $voters);
    }

    public function test_a_completed_battle_without_ballots_hides_the_individual_votes_link(): void
    {
        $this->withoutVite();
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);
        $this->travel(7)->days();
        auth()->logout();

        $this->get("/battles/{$battle}", ['Accept' => 'text/html'])
            ->assertOk()
            ->assertSeeText('Voting closed')
            ->assertSeeText('No votes')
            ->assertDontSeeText('View individual votes')
            ->assertDontSeeText('Voter scorecards');

        $this->getJson("/battles/{$battle}")
            ->assertOk()
            ->assertJsonPath('data.vote_count', 0)
            ->assertJsonMissingPath('data.scorecards');

        $this->get("/battles/{$battle}/votes", ['Accept' => 'text/html'])
            ->assertOk()
            ->assertSeeText('No ballots were cast for this battle.');
        $this->getJson("/battles/{$battle}/votes")
            ->assertOk()
            ->assertJsonPath('data.scorecards', []);
    }

    public function test_completed_battle_appears_with_its_result_and_link_on_both_profiles(): void
    {
        $battle = $this->completeBattle();
        $result = $this->publicBattle($battle)->json('data.result');

        $this->assertBattleOnProfile($this->challenger->username, $battle, $result);
        $this->assertBattleOnProfile($this->challenged->username, $battle, $result);
    }

    public function test_public_profiles_list_only_accepted_battles_with_their_current_status(): void
    {
        $completed = $this->completeBattle();
        $voting = $this->issueChallenge();
        $this->acceptChallenge($voting);
        $this->finishPerformances($voting);
        $inProgress = $this->issueChallenge();
        $this->acceptChallenge($inProgress);
        $pending = $this->issueChallenge();
        $declined = $this->issueChallenge();
        $this->actingAs($this->challenged)->postJson("/battles/{$declined}/decline")->assertOk();
        auth()->logout();

        $this->withoutVite();
        foreach ([$this->challenger, $this->challenged] as $player) {
            $profile = "/guitarists/{$player->username}";

            $this->getJson($profile)
                ->assertOk()
                ->assertJsonCount(3, 'data.battles')
                ->assertJsonPath('data.battles.0.id', $voting)
                ->assertJsonPath('data.battles.0.status', 'voting')
                ->assertJsonPath('data.battles.0.result', null)
                ->assertJsonPath('data.battles.1.id', $inProgress)
                ->assertJsonPath('data.battles.1.status', 'in_progress')
                ->assertJsonPath('data.battles.2.id', $completed)
                ->assertJsonPath('data.battles.2.status', 'concluded');

            $this->get($profile)
                ->assertOk()
                ->assertSeeInOrder([
                    'href="'.$this->battlePath($voting).'"', 'Voting open',
                    'href="/guitarists/'.$this->challenger->username.'"', '>VS</span>',
                    'href="/guitarists/'.$this->challenged->username.'"',
                    'href="'.$this->battlePath($inProgress).'"', 'In progress',
                    'href="'.$this->battlePath($completed).'"', 'Completed',
                ], false)
                ->assertDontSee('href="'.$this->battlePath($pending).'"', false)
                ->assertDontSee('href="'.$this->battlePath($declined).'"', false);
        }
    }

    public function test_profile_deletion_removes_standalone_audio_but_preserves_the_completed_battle(): void
    {
        $battle = $this->completeBattle();
        $handle = $this->challenged->username;
        $profile = "/guitarists/{$handle}";

        $recording = $this->actingAs($this->challenged)
            ->post("{$profile}/recordings", [
                'title' => 'Solo outside the battle',
                'audio' => $this->wavUpload(20),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $standaloneUrl = $recording->json('data.audio_url');
        $photo = UploadedFile::fake()->createWithContent('avatar.png', file_get_contents(base_path('tests/Fixtures/avatar.png')));
        $this->post("{$profile}/avatar", ['avatar' => $photo], ['Accept' => 'application/json'])->assertNoContent();
        $avatarUrl = $this->getJson($profile)->json('data.avatar_url');
        $avatarPath = $this->challenged->fresh()->avatar_path;
        Storage::disk()->assertExists($avatarPath);
        $before = $this->publicBattle($battle)
            ->assertJsonPath('data.participants.challenged.username', $handle)
            ->assertJsonPath('data.participants.challenged.profile_url', $profile)
            ->assertJsonCount(4, 'data.submissions');
        $result = $before->json('data.result');
        $this->assertPlayableAudio($standaloneUrl, 20);

        $this->actingAs($this->challenger)->deleteJson($profile)->assertForbidden();
        $this->actingAs($this->challenged)->deleteJson($profile)->assertNoContent();

        $after = $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'concluded')
            ->assertJsonStructure(['data' => ['participants' => ['challenged' => ['username', 'profile_url']]]])
            ->assertJsonPath('data.participants.challenged.username', $handle)
            ->assertJsonPath('data.participants.challenged.profile_url', null)
            ->assertJsonCount(4, 'data.submissions');
        $this->assertSame($result, $after->json('data.result'));
        $this->withoutVite();
        $this->get($profile, ['Accept' => 'text/html'])->assertOk()->assertSeeText('Deleted');
        $this->getJson($profile)->assertOk()->assertJsonPath('data.deleted', true);
        $this->get($standaloneUrl)->assertNotFound();
        $this->get($avatarUrl)->assertNotFound();
        Storage::disk()->assertMissing($avatarPath);
        $this->assertSame([], Storage::disk('local')->allFiles('originals/avatars'));
        $this->assertSame([], Storage::disk('local')->allFiles('originals/recordings'));
        $this->assertCount(4, Storage::disk('local')->allFiles('originals/battle-submissions'));

        for ($index = 0; $index < 4; $index++) {
            $this->assertPlayableAudio($after->json("data.submissions.{$index}.audio_url"), $index + 1);
        }

        $this->assertBattleOnProfile($this->challenger->username, $battle, $result);
    }

    private function assertNoBallotDetails(TestResponse $response, array $voters): void
    {
        // Inspect the entire response, including any inline data handed to JavaScript.
        $source = str_replace(['\\u0022', '\\u0027'], ['"', "'"], html_entity_decode($response->getContent(), ENT_QUOTES));
        foreach ($voters as $voter) {
            $this->assertStringNotContainsString($voter, $source);
        }
        $this->assertDoesNotMatchRegularExpression('/["\']?precision["\']?\s*:\s*[\[{]/i', $source);
    }

    private function battleHtml(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function completeBattle(): int
    {
        $this->travelTo(Carbon::parse('2030-01-01 12:00:00', 'UTC'));
        $battle = $this->issueChallenge();
        $this->acceptChallenge($battle);
        $this->finishPerformances($battle);
        $this->vote($battle, $this->voter)->assertCreated();
        $this->travel(7)->days();

        $this->publicBattle($battle)
            ->assertJsonPath('data.status', 'concluded')
            ->assertJsonPath('data.result.outcome', 'winner')
            ->assertJsonPath('data.result.winner_id', $this->challenged->id);

        return $battle;
    }

    private function assertBattleOnProfile(string $handle, int $battle, array $result): void
    {
        $profile = $this->getJson("/guitarists/{$handle}")
            ->assertOk()
            ->assertJsonCount(1, 'data.completed_battles')
            ->assertJsonPath('data.completed_battles.0.id', $battle)
            ->assertJsonPath('data.completed_battles.0.url', $this->battlePath($battle));

        $this->assertSame($result, $profile->json('data.completed_battles.0.result'));
    }

    private function battlePath(int $id): string
    {
        return route('battles.show', Battle::findOrFail($id), absolute: false);
    }

    private function publicBattle(int $battle): TestResponse
    {
        auth()->logout();
        $this->assertGuest();

        return $this->getJson("/battles/{$battle}")->assertOk();
    }

    private function issueChallenge(?User $opponent = null): int
    {
        return $this->actingAs($this->challenger)
            ->postJson('/battles', ['opponent_username' => ($opponent ?? $this->challenged)->username])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');
    }

    private function acceptChallenge(int $battle, ?User $opponent = null): void
    {
        $opponent ??= $this->challenged;

        $this->actingAs($opponent)->postJson("/battles/{$battle}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');
    }

    private function finishPerformances(int $battle, ?User $opponent = null): void
    {
        $opponent ??= $this->challenged;

        $this->submit($battle, $this->challenger, 1)->assertCreated();
        $this->submit($battle, $opponent, 1, 2)->assertCreated();
        $this->submit($battle, $this->challenger, 2, 3)->assertCreated();
        $this->submit($battle, $opponent, 2, 4)->assertCreated();
    }

    private function submit(
        int $battle,
        User $guitarist,
        int $round,
        int $sample = 1,
        ?UploadedFile $audio = null,
    ): TestResponse {
        return $this->actingAs($guitarist)->post("/battles/{$battle}/submissions", [
            'round' => $round,
            'audio' => $audio ?? $this->wavUpload($sample),
        ], ['Accept' => 'application/json']);
    }

    private function vote(int $battle, User $guitarist, ?array $skills = null): TestResponse
    {
        return $this->actingAs($guitarist)
            ->postJson("/battles/{$battle}/votes", ['skills' => $skills ?? $this->ballot()]);
    }

    private function ballot(): array
    {
        return [
            'precision' => [$this->challenger->id => 4, $this->challenged->id => 3],
            'rhythm' => [$this->challenger->id => 4, $this->challenged->id => 3],
            'phrasing' => [$this->challenger->id => 4, $this->challenged->id => 3],
            'creativity' => [$this->challenger->id => 1, $this->challenged->id => 3],
            'feel' => [$this->challenger->id => 1, $this->challenged->id => 4],
        ];
    }
}
