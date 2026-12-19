<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuitaristDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_battle_details_link_to_the_members_directory(): void
    {
        $this->withoutVite();
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $battle = Battle::issue($challenger->id, $opponent->id);

        $this->get("/battles/{$battle->id}")->assertOk()
            ->assertSee('href="/members"', false);
    }

    public function test_guests_can_browse_public_members_without_seeing_private_account_data(): void
    {
        $this->withoutVite();
        User::factory()->create(['username' => 'stringpilot', 'email' => 'private@example.test']);
        User::factory()->create(['username' => 'fretpilot']);
        User::factory()->create(['username' => 'departed'])->delete();
        User::factory()->create(['username' => null, 'email' => 'unfinished@example.test']);

        $this->get('/members')->assertOk()
            ->assertSeeTextInOrder(['Members', '@fretpilot', '@stringpilot'])
            ->assertSeeText('Challenge response')
            ->assertSeeText('Battle response')
            ->assertSeeText('Voting participation')
            ->assertSee('headers="member-sort-battle_responsiveness" class="member-sort-active"', false)
            ->assertSee('aria-sort="descending"', false)
            ->assertSee('href="/stringpilot"', false)
            ->assertDontSeeText('@departed')
            ->assertDontSee('private@example.test')
            ->assertDontSee('unfinished@example.test')
            ->assertDontSee('opponent=');
    }

    public function test_members_can_be_sorted_by_challenge_responsiveness_with_unrated_members_last(): void
    {
        $this->withoutVite();
        $low = User::factory()->create(['username' => 'bravoplayer']);
        $high = User::factory()->create(['username' => 'charlieplayer']);
        $unrated = User::factory()->create(['username' => 'alphaplayer']);
        $challenger = User::factory()->create(['username' => 'stringpilot']);

        foreach ([$high, $low] as $member) {
            $accepted = Battle::issue($challenger->id, $member->id);
            $accepted->update(['status' => Battle::IN_PROGRESS]);
        }
        Battle::issue($challenger->id, $low->id);

        $this->get('/members?sort=challenge_responsiveness')->assertOk()
            ->assertSeeTextInOrder(['@charlieplayer', '100%', '@bravoplayer', '50%', '@alphaplayer', 'No record'])
            ->assertSee('aria-sort="descending"', false)
            ->assertSee('headers="member-sort-challenge_responsiveness" class="member-sort-active"', false)
            ->assertSee('href="/members?sort=challenge_responsiveness&amp;direction=asc"', false)
            ->assertSeeText('Challenge response');

        $this->get('/members?sort=challenge_responsiveness&direction=asc')->assertOk()
            ->assertSeeTextInOrder(['@bravoplayer', '50%', '@charlieplayer', '100%', '@alphaplayer', 'No record'])
            ->assertSee('aria-sort="ascending"', false);

    }

    public function test_members_can_be_sorted_by_battle_responsiveness(): void
    {
        $this->withoutVite();
        $complete = User::factory()->create(['username' => 'topplayer']);
        $owing = User::factory()->create(['username' => 'nextplayer']);
        $other = User::factory()->create(['username' => 'stringpilot']);

        $completedBattle = Battle::issue($complete->id, $other->id);
        $completedBattle->update(['status' => Battle::VOTING, 'voting_ends_at' => now()->addDay()]);
        $completedBattle->submissions()->create([
            'guitarist_id' => $complete->id,
            'turn' => 1,
            'audio_path' => 'takes/top.mp3',
            'audio_type' => 'mp3',
        ]);

        Battle::issue($owing->id, $other->id)->update(['status' => Battle::IN_PROGRESS]);

        $this->get('/members?sort=battle_responsiveness')->assertOk()
            ->assertSeeTextInOrder(['@topplayer', '100%', '@nextplayer', '0%'])
            ->assertSeeText('Battle response');
    }

    public function test_members_can_be_sorted_by_voting_participation(): void
    {
        $this->withoutVite();
        $voted = User::factory()->create(['username' => 'topvoter', 'created_at' => now()->subDay()]);
        $unvoted = User::factory()->create(['username' => 'nextvoter', 'created_at' => now()->subDay()]);
        $challenger = User::factory()->create(['username' => 'challenger']);
        $opponent = User::factory()->create(['username' => 'opponent']);

        $battle = Battle::issue($challenger->id, $opponent->id);
        $battle->update(['status' => Battle::VOTING, 'voting_ends_at' => now()->addDay()]);
        $battle->ballots()->create([
            'voter_id' => $voted->id,
            'skills' => [],
            'challenger_points' => 20,
            'challenged_points' => 20,
        ]);

        $this->get('/members?sort=voting_participation')->assertOk()
            ->assertSeeTextInOrder(['@topvoter', '100%', '@nextvoter', '0%'])
            ->assertSeeText('Voting participation');
    }

    public function test_members_can_be_sorted_by_active_recruits_and_profiles_show_the_count(): void
    {
        $this->withoutVite();
        $topRecruiter = User::factory()->create(['username' => 'toprecruiter']);
        $nextRecruiter = User::factory()->create(['username' => 'nextrecruiter']);
        $unrecruited = User::factory()->create(['username' => 'unrecruited']);
        $activeRecruitA = User::factory()->create(['username' => 'recruita']);
        $activeRecruitB = User::factory()->create(['username' => 'recruitb']);
        $activeRecruitC = User::factory()->create(['username' => 'recruitc']);
        $pendingRecruit = User::factory()->create(['username' => 'pendingrecruit', 'membership_pending' => true]);
        $deletedRecruit = User::factory()->create(['username' => 'deletedrecruit']);
        $deletedRecruit->delete();

        foreach ([[$topRecruiter, $activeRecruitA], [$topRecruiter, $activeRecruitB], [$nextRecruiter, $activeRecruitC], [$topRecruiter, $pendingRecruit], [$topRecruiter, $deletedRecruit]] as $index => [$sender, $recipient]) {
            $invitation = $sender->sentInvitations()->create([
                'email' => $recipient->email,
                'token' => str_repeat((string) ($index + 1), 64),
                'token_hash' => hash('sha256', 'recruit-invite-'.$index),
            ]);
            $invitation->recipient()->associate($recipient);
            $invitation->redeemed_at = now();
            $invitation->save();
        }
        $topRecruiter->sentInvitations()->create([
            'email' => 'notjoined@example.test',
            'token' => str_repeat('9', 64),
            'token_hash' => hash('sha256', 'not-yet-recruited'),
        ]);

        $this->get('/members?sort=recruits')->assertOk()
            ->assertSeeText('Recruits')
            ->assertSeeTextInOrder(['@toprecruiter', '2', '@nextrecruiter', '1', '@unrecruited', '0'])
            ->assertSee('headers="member-sort-recruits" class="member-sort-active"', false);

        $this->get('/toprecruiter')->assertOk()
            ->assertSeeText('Recruits (2)')
            ->assertSeeTextInOrder(['@recruita', '@recruitb'])
            ->assertDontSeeText('@pendingrecruit')
            ->assertDontSeeText('@deletedrecruit');
    }

    public function test_invalid_member_sort_falls_back_to_battle_response(): void
    {
        $this->withoutVite();
        User::factory()->create(['username' => 'stringpilot']);
        User::factory()->create(['username' => 'fretpilot']);

        $this->get('/members?sort=private_data')->assertOk()
            ->assertSeeTextInOrder(['@fretpilot', '@stringpilot'])
            ->assertSee('headers="member-sort-battle_responsiveness" class="member-sort-active"', false)
            ->assertSee('aria-sort="descending"', false);
    }

    public function test_metric_sort_applies_before_pagination_and_keeps_the_sort_for_next_page(): void
    {
        $this->withoutVite();
        $challenger = User::factory()->create(['username' => 'challenger']);
        $topMember = User::factory()->create(['username' => 'zztopplayer']);
        foreach (range(1, 24) as $index) {
            User::factory()->create(['username' => 'player'.str_pad((string) $index, 2, '0', STR_PAD_LEFT)]);
        }
        Battle::issue($challenger->id, $topMember->id)->update(['status' => Battle::DECLINED]);

        $this->get('/members?sort=challenge_responsiveness')->assertOk()
            ->assertSeeTextInOrder(['@zztopplayer', '100%'])
            ->assertSee('sort=challenge_responsiveness&amp;direction=desc&amp;page=2', false);
    }

    public function test_explicit_application_routes_take_precedence_over_profile_urls(): void
    {
        $this->withoutVite();
        User::factory()->create(['username' => 'members']);
        User::factory()->create(['username' => 'battles']);

        $this->get('/members')->assertOk()->assertSeeText('Members');
        $this->get('/battles')->assertOk()->assertSeeText('Battles');
    }

    public function test_a_member_can_pick_an_opponent_and_open_the_existing_challenge_form(): void
    {
        $this->withoutVite();
        $member = User::factory()->create(['username' => 'riffmaker']);
        User::factory()->create(['username' => 'stringpilot']);

        $this->actingAs($member)->get('/battles')->assertOk()
            ->assertSee('href="/members"', false);
        $this->get('/members')->assertOk()
            ->assertSee('href="/battles/challenge?opponent=stringpilot"', false)
            ->assertDontSee('opponent=riffmaker');
        $this->get('/battles/challenge?opponent=stringpilot')->assertOk()
            ->assertSeeText('Selected @stringpilot')
            ->assertSee('value="stringpilot"', false);
        $this->assertDatabaseCount('battles', 0);
    }
}
