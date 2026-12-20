<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\BattleBallot;
use App\Models\User;
use App\Services\GuitaristRatings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuitaristRatingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_glicko_rank_uses_concluded_voted_battle_results_and_is_deterministic(): void
    {
        $winner = User::factory()->create(['username' => 'winner']);
        $loser = User::factory()->create(['username' => 'loser']);
        $voter = User::factory()->create(['username' => 'voter']);

        $scored = $this->concludedBattle($winner, $loser, now()->subDays(3));
        $this->castBallot($scored, $voter, $winner, $loser, 5, 2);

        $future = $this->concludedBattle($loser, $winner, now()->addDay());
        $this->castBallot($future, $voter, $loser, $winner, 5, 2);

        $noVotes = Battle::create([
            'challenger_id' => $loser->id,
            'challenged_id' => $voter->id,
            'status' => Battle::CONCLUDED,
        ]);

        $ratings = app(GuitaristRatings::class)->calculate();
        $again = app(GuitaristRatings::class)->calculate();

        $this->assertSame($ratings, $again);
        $this->assertSame(1, $ratings[$winner->id]['rank']);
        $this->assertSame(2, $ratings[$loser->id]['rank']);
        $this->assertGreaterThan($ratings[$loser->id]['glicko_rating'], $ratings[$winner->id]['glicko_rating']);
        $this->assertSame(1, $ratings[$winner->id]['scored_battles']);
        $this->assertSame(0, $ratings[$voter->id]['scored_battles'] ?? 0);
        $this->assertSame(0, $ratings[$noVotes->challenged_id]['scored_battles'] ?? 0);
    }

    public function test_skill_and_overall_ratings_are_means_of_marks_in_concluded_voted_battles(): void
    {
        $member = User::factory()->create(['username' => 'member']);
        $opponent = User::factory()->create(['username' => 'opponent']);
        $voter = User::factory()->create(['username' => 'voter']);
        $battle = $this->concludedBattle($member, $opponent, now()->subDay());
        $skills = [
            'precision' => [$member->id => 5, $opponent->id => 2],
            'rhythm' => [$member->id => 4, $opponent->id => 3],
            'feel' => [$member->id => 3, $opponent->id => 4],
            'phrasing' => [$member->id => 2, $opponent->id => 5],
            'creativity' => [$member->id => 4, $opponent->id => 1],
        ];
        $battle->ballots()->create([
            'voter_id' => $voter->id,
            'skills' => $skills,
            'challenger_points' => 18,
            'challenged_points' => 15,
        ]);
        $secondVoter = User::factory()->create(['username' => 'secondvoter']);
        $battle->ballots()->create([
            'voter_id' => $secondVoter->id,
            'skills' => [
                'precision' => [$member->id => 3, $opponent->id => 5],
                'rhythm' => [$member->id => 5, $opponent->id => 3],
                'feel' => [$member->id => 4, $opponent->id => 2],
                'phrasing' => [$member->id => 3, $opponent->id => 4],
                'creativity' => [$member->id => 2, $opponent->id => 5],
            ],
            'challenger_points' => 17,
            'challenged_points' => 19,
        ]);

        $ratings = app(GuitaristRatings::class)->calculate();

        $this->assertSame([
            'precision' => 4.0,
            'rhythm' => 4.5,
            'feel' => 3.5,
            'phrasing' => 2.5,
            'creativity' => 3.0,
        ], $ratings[$member->id]['skills']);
        $this->assertSame(3.5, $ratings[$member->id]['overall']);
        $this->assertSame(1, $ratings[$member->id]['rank']);
    }

    public function test_draws_are_ranked_and_members_without_scored_battles_have_no_rating(): void
    {
        $first = User::factory()->create(['username' => 'first']);
        $second = User::factory()->create(['username' => 'second']);
        $third = User::factory()->create(['username' => 'third']);
        $voter = User::factory()->create(['username' => 'voter']);

        $draw = $this->concludedBattle($first, $second, now()->subDay());
        $this->castBallot($draw, $voter, $first, $second, 3, 3);

        $ratings = app(GuitaristRatings::class)->calculate();

        $this->assertSame(1, $ratings[$first->id]['rank']);
        $this->assertSame(1, $ratings[$second->id]['rank']);
        $this->assertSame(1500.0, $ratings[$first->id]['glicko_rating']);
        $this->assertArrayNotHasKey($third->id, $ratings);
    }

    public function test_profile_displays_rank_and_two_decimal_performance_ratings(): void
    {
        $this->withoutVite();
        $member = User::factory()->create(['username' => 'member']);
        $opponent = User::factory()->create(['username' => 'opponent']);
        $voter = User::factory()->create(['username' => 'voter']);
        $battle = $this->concludedBattle($member, $opponent, now()->subHour());
        $this->castBallot($battle, $voter, $member, $opponent, 4, 3);

        $this->get('/member')->assertOk()
            ->assertSeeText('Rank')
            ->assertSeeText('#1')
            ->assertSeeText('Overall')
            ->assertSeeText('4.00/5')
            ->assertSeeText('Precision')
            ->assertSee('aria-label="4.00 out of 5 stars"', false)
            ->assertSee('class="profile-star-rating-fill"', false);
    }

    private function concludedBattle(User $challenger, User $challenged, $votingEndsAt): Battle
    {
        return Battle::create([
            'challenger_id' => $challenger->id,
            'challenged_id' => $challenged->id,
            'status' => Battle::VOTING,
            'voting_ends_at' => $votingEndsAt,
        ]);
    }

    private function castBallot(Battle $battle, User $voter, User $challenger, User $challenged, int $challengerMark, int $challengedMark): void
    {
        $battle->ballots()->create([
            'voter_id' => $voter->id,
            'skills' => array_fill_keys(BattleBallot::SKILLS, [
                $challenger->id => $challengerMark,
                $challenged->id => $challengedMark,
            ]),
            'challenger_points' => $challengerMark * count(BattleBallot::SKILLS),
            'challenged_points' => $challengedMark * count(BattleBallot::SKILLS),
        ]);
    }
}
