<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileParticipationMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_battle_responsiveness_combines_recent_challenge_decisions_with_outstanding_challenges(): void
    {
        $member = User::factory()->create(['username' => 'riffmaker']);
        $other = User::factory()->create(['username' => 'stringpilot']);

        foreach (range(1, 11) as $index) {
            $battle = Battle::issue($other->id, $member->id);
            $battle->update(['status' => $index % 2 ? Battle::DECLINED : Battle::IN_PROGRESS]);
        }
        Battle::issue($other->id, $member->id);
        Battle::issue($member->id, $other->id); // Outgoing challenges are not responses owed to this member.

        $metric = $this->getJson('/riffmaker')->assertOk()->json('data.participation.battle_responsiveness');

        $this->assertSame(['percentage' => 91, 'completed' => 10, 'total' => 11, 'outstanding' => 1], $metric);

        $pending = Battle::query()->where('challenged_id', $member->id)->where('status', Battle::PENDING)->firstOrFail();
        $pending->update(['status' => Battle::DECLINED]);
        $restored = $this->getJson('/riffmaker')->assertOk()->json('data.participation.battle_responsiveness');
        $this->assertSame(['percentage' => 100, 'completed' => 10, 'total' => 10, 'outstanding' => 0], $restored);
    }

    public function test_battle_responsiveness_counts_only_submitted_takes_and_turns_currently_owed(): void
    {
        $member = User::factory()->create(['username' => 'riffmaker']);
        $other = User::factory()->create(['username' => 'stringpilot']);

        foreach (range(1, 5) as $index) {
            $battle = Battle::issue($member->id, $other->id);
            $battle->update(['status' => Battle::VOTING, 'voting_ends_at' => now()->addDay()]);
            foreach (range(1, 4) as $turn) {
                $this->submitTake($battle, $turn, $turn % 2 ? $member : $other);
            }
        }

        $owed = Battle::issue($other->id, $member->id);
        $owed->update(['status' => Battle::IN_PROGRESS]);
        $this->submitTake($owed, 1, $other);

        $waiting = Battle::issue($member->id, $other->id);
        $waiting->update(['status' => Battle::IN_PROGRESS]);
        $this->submitTake($waiting, 1, $member);

        $metric = $this->getJson('/riffmaker')->assertOk()->json('data.participation.battle_responsiveness');

        $this->assertSame(['percentage' => 91, 'completed' => 10, 'total' => 11, 'outstanding' => 1], $metric);

        $this->submitTake($owed, 2, $member);
        $restored = $this->getJson('/riffmaker')->assertOk()->json('data.participation.battle_responsiveness');
        $this->assertSame(['percentage' => 100, 'completed' => 10, 'total' => 10, 'outstanding' => 0], $restored);
    }

    public function test_declining_a_challenge_counts_as_one_response_but_does_not_cancel_an_outstanding_take(): void
    {
        $member = User::factory()->create(['username' => 'riffmaker']);
        $other = User::factory()->create(['username' => 'stringpilot']);

        Battle::issue($other->id, $member->id)->update(['status' => Battle::DECLINED]);
        $takeOwed = Battle::issue($member->id, $other->id);
        $takeOwed->update(['status' => Battle::IN_PROGRESS]);

        $metric = $this->getJson('/riffmaker')->assertOk()->json('data.participation.battle_responsiveness');

        $this->assertSame(['percentage' => 50, 'completed' => 1, 'total' => 2, 'outstanding' => 1], $metric);
    }

    public function test_voting_participation_counts_eligible_open_and_closed_battles_only(): void
    {
        $member = User::factory()->create(['username' => 'riffmaker', 'created_at' => now()->subDays(10)]);
        $other = User::factory()->create(['username' => 'stringpilot']);
        $third = User::factory()->create(['username' => 'fretpilot']);

        $openUnvoted = $this->votingBattle($other, $third, now()->addDay());
        $openVoted = $this->votingBattle($other, $third, now()->addDay());
        $this->castVote($openVoted, $member);
        $this->votingBattle($other, $third, now()->subDay()); // Closed without a vote.
        $this->votingBattle($member, $other, now()->addDay()); // Participants cannot vote in their own battle.
        $this->votingBattle($other, $third, null); // A voting status without a voting window is not a valid opportunity.
        Battle::issue($other->id, $third->id)->update(['status' => Battle::IN_PROGRESS]);
        Battle::issue($other->id, $third->id)->update(['status' => Battle::PENDING]);

        $metric = $this->getJson('/riffmaker')->assertOk()->json('data.participation.voting_participation');

        $this->assertSame(['percentage' => 33, 'completed' => 1, 'total' => 3, 'outstanding' => 1], $metric);

        $this->castVote($openUnvoted, $member);
        $restored = $this->getJson('/riffmaker')->assertOk()->json('data.participation.voting_participation');
        $this->assertSame(['percentage' => 67, 'completed' => 2, 'total' => 3, 'outstanding' => 0], $restored);
    }

    public function test_metrics_without_any_actions_are_unrated_instead_of_implying_a_perfect_score(): void
    {
        User::factory()->create(['username' => 'riffmaker']);

        $metrics = $this->getJson('/riffmaker')->assertOk()->json('data.participation');

        foreach ($metrics as $metric) {
            $this->assertSame(['percentage' => null, 'completed' => 0, 'total' => 0, 'outstanding' => 0], $metric);
        }
    }

    public function test_pending_members_have_no_voting_opportunities_while_they_are_not_eligible_to_vote(): void
    {
        $member = User::factory()->create(['username' => 'riffmaker', 'membership_pending' => true]);
        $other = User::factory()->create(['username' => 'stringpilot']);
        $third = User::factory()->create(['username' => 'fretpilot']);
        $this->votingBattle($other, $third, now()->addDay());

        $metric = $this->getJson('/riffmaker')->assertOk()->json('data.participation.voting_participation');

        $this->assertSame(['percentage' => null, 'completed' => 0, 'total' => 0, 'outstanding' => 0], $metric);
    }

    public function test_voting_battles_closed_before_membership_activation_are_not_eligible(): void
    {
        $member = User::factory()->create(['username' => 'riffmaker']);
        $sender = User::factory()->create(['username' => 'inviter']);
        $other = User::factory()->create(['username' => 'stringpilot']);
        $third = User::factory()->create(['username' => 'fretpilot']);

        $invitation = $sender->sentInvitations()->create([
            'email' => $member->email,
            'token' => str_repeat('a', 64),
            'token_hash' => hash('sha256', str_repeat('a', 64)),
            'challenge' => false,
        ]);
        $invitation->recipient()->associate($member);
        $invitation->redeemed_at = now()->subDay();
        $invitation->save();

        $this->votingBattle($other, $third, now()->subDays(2));
        $eligible = $this->votingBattle($other, $third, now()->subHours(12));
        $this->castVote($eligible, $member);

        $metric = $this->getJson('/riffmaker')->assertOk()->json('data.participation.voting_participation');

        $this->assertSame(['percentage' => 100, 'completed' => 1, 'total' => 1, 'outstanding' => 0], $metric);
    }

    public function test_profile_html_displays_the_metrics_separately(): void
    {
        User::factory()->create(['username' => 'riffmaker']);

        $this->get('/riffmaker', ['Accept' => 'text/html'])->assertOk()
            ->assertSeeText('Battle response')
            ->assertDontSeeText('Challenge response')
            ->assertSeeText('Voting participation')
            ->assertSeeText('No record');
    }

    private function submitTake(Battle $battle, int $turn, User $player): void
    {
        $battle->submissions()->create([
            'guitarist_id' => $player->id,
            'turn' => $turn,
            'audio_path' => "battle-submissions/{$battle->id}-{$turn}.wav",
            'audio_type' => 'audio/wav',
        ]);
    }

    private function votingBattle(User $challenger, User $challenged, $endsAt): Battle
    {
        $battle = Battle::issue($challenger->id, $challenged->id);
        $battle->update(['status' => Battle::VOTING, 'voting_ends_at' => $endsAt]);

        return $battle;
    }

    private function castVote(Battle $battle, User $voter): void
    {
        $battle->ballots()->create([
            'voter_id' => $voter->id,
            'skills' => [],
            'challenger_points' => 20,
            'challenged_points' => 20,
        ]);
    }
}
