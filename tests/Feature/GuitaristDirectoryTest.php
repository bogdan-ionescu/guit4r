<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\BattleBallot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            ->assertSeeTextInOrder(['Rank', 'Username', 'Last seen', 'Battle response', 'Voting participation', 'Recruits', 'Backing tracks', 'Overall', 'Precision', 'Rhythm', 'Feel', 'Phrasing', 'Creativity'])
            ->assertSeeText('Battle response')
            ->assertDontSeeText('Challenge response')
            ->assertSeeText('Voting participation')
            ->assertSee('headers="member-sort-rank" class="member-sort-active"', false)
            ->assertSee('aria-sort="ascending"', false)
            ->assertSee('href="/stringpilot"', false)
            ->assertDontSeeText('@departed')
            ->assertDontSee('private@example.test')
            ->assertDontSee('unfinished@example.test')
            ->assertSee('href="/sign-in?next=%2Fbattles%2Fchallenge%3Fopponent%3Dfretpilot"', false);
    }

    public function test_battle_response_sort_combines_challenge_decisions_and_required_takes(): void
    {
        $this->withoutVite();
        $low = User::factory()->create(['username' => 'bravoplayer']);
        $high = User::factory()->create(['username' => 'charlieplayer']);
        $unrated = User::factory()->create(['username' => 'alphaplayer']);
        $challenger = User::factory()->create(['username' => 'stringpilot']);
        Battle::issue($challenger->id, $high->id)->update(['status' => Battle::DECLINED]);
        Battle::issue($challenger->id, $low->id)->update(['status' => Battle::DECLINED]);
        Battle::issue($low->id, $challenger->id)->update(['status' => Battle::IN_PROGRESS]);

        $this->get('/members?sort=battle_responsiveness')->assertOk()
            ->assertSeeTextInOrder(['@charlieplayer', '100%', '@bravoplayer', '50%', '@alphaplayer', 'No record'])
            ->assertSee('aria-sort="descending"', false)
            ->assertSee('headers="member-sort-battle_responsiveness" class="member-sort-active"', false)
            ->assertDontSeeText('Challenge response');

    }

    public function test_members_can_sort_by_last_seen_with_unrecorded_activity_kept_last(): void
    {
        $this->withoutVite();
        $active = User::factory()->create(['username' => 'activeplayer']);
        $older = User::factory()->create(['username' => 'olderplayer']);
        User::factory()->create(['username' => 'unseenplayer']);
        DB::table('users')->where('id', $active->id)->update(['last_seen_at' => now()->subMinutes(10)]);
        DB::table('users')->where('id', $older->id)->update(['last_seen_at' => now()->subDays(3)]);

        $this->get('/members?sort=last_seen')->assertOk()
            ->assertSeeTextInOrder(['@activeplayer', '@olderplayer', '@unseenplayer', 'Not recorded'])
            ->assertSeeText('10m ago')->assertSeeText('3d ago')
            ->assertSee('headers="member-sort-last_seen" class="member-sort-active"', false)
            ->assertSee('aria-sort="descending"', false);

        $this->get('/members?sort=last_seen&direction=asc')->assertOk()
            ->assertSeeTextInOrder(['@olderplayer', '@activeplayer', '@unseenplayer', 'Not recorded'])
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

    public function test_members_can_sort_by_guit4r_rank_and_overall_rating(): void
    {
        $this->withoutVite();
        $winner = User::factory()->create(['username' => 'winner']);
        $loser = User::factory()->create(['username' => 'loser']);
        $voter = User::factory()->create(['username' => 'voter']);
        $battle = Battle::create([
            'challenger_id' => $winner->id,
            'challenged_id' => $loser->id,
            'status' => Battle::VOTING,
            'voting_ends_at' => now()->subHour(),
        ]);
        $battle->ballots()->create([
            'voter_id' => $voter->id,
            'skills' => array_fill_keys(BattleBallot::SKILLS, [$winner->id => 5, $loser->id => 2]),
            'challenger_points' => 25,
            'challenged_points' => 10,
        ]);

        $this->get('/members?sort=rank')->assertOk()
            ->assertSeeTextInOrder(['#1', '@winner', '#2', '@loser'])
            ->assertSee('headers="member-sort-rank" class="member-sort-active"', false)
            ->assertSee('aria-sort="ascending"', false);

        $this->get('/members?sort=overall_rating')->assertOk()
            ->assertSeeTextInOrder(['@winner', '5.00', '@loser', '2.00'])
            ->assertSee('headers="member-sort-overall_rating" class="member-sort-active"', false);

        foreach (['precision_rating', 'rhythm_rating', 'feel_rating', 'phrasing_rating', 'creativity_rating'] as $skillSort) {
            $this->get('/members?sort='.$skillSort)->assertOk()
                ->assertSee('headers="member-sort-'.$skillSort.'" class="member-sort-active"', false);
        }
    }

    public function test_challenge_action_has_its_own_members_table_column(): void
    {
        $this->withoutVite();
        $challenger = User::factory()->create(['username' => 'challenger']);
        User::factory()->create(['username' => 'opponent']);

        $this->actingAs($challenger)->get('/members')->assertOk()
            ->assertSee('<th scope="col" aria-label="Challenge actions"></th>', false)
            ->assertSee('<td class="members-table-challenge-cell">', false)
            ->assertSee('aria-label="Challenge @opponent"', false)
            ->assertSee('href="/battles/challenge?opponent=opponent"', false);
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

    public function test_members_can_be_sorted_by_their_available_backing_track_contributions(): void
    {
        $this->withoutVite();
        $topContributor = User::factory()->create(['username' => 'trackmaker']);
        $nextContributor = User::factory()->create(['username' => 'loopmaker']);
        User::factory()->create(['username' => 'nogrooves']);

        foreach (['One', 'Two'] as $title) {
            $topContributor->recordings()->create([
                'title' => $title,
                'audio_path' => 'recordings/'.strtolower($title).'.mp3',
                'audio_type' => 'audio/mpeg',
                'backing_track_available' => true,
            ]);
        }
        $nextContributor->recordings()->create([
            'title' => 'Three',
            'audio_path' => 'recordings/three.mp3',
            'audio_type' => 'audio/mpeg',
            'backing_track_available' => true,
        ]);
        $topContributor->recordings()->create([
            'title' => 'Not shared',
            'audio_path' => 'recordings/private.mp3',
            'audio_type' => 'audio/mpeg',
        ]);

        $this->get('/members?sort=backing_tracks')->assertOk()
            ->assertSeeText('Backing tracks')
            ->assertSeeTextInOrder(['@trackmaker', '2', '@loopmaker', '1', '@nogrooves', '0'])
            ->assertSee('headers="member-sort-backing_tracks" class="member-sort-active"', false);
    }

    public function test_invalid_member_sort_falls_back_to_rank_ascending(): void
    {
        $this->withoutVite();
        User::factory()->create(['username' => 'stringpilot']);
        User::factory()->create(['username' => 'fretpilot']);

        $this->get('/members?sort=private_data')->assertOk()
            ->assertSeeTextInOrder(['@fretpilot', '@stringpilot'])
            ->assertSee('headers="member-sort-rank" class="member-sort-active"', false)
            ->assertSee('aria-sort="ascending"', false);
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

        $this->get('/members?sort=battle_responsiveness')->assertOk()
            ->assertSeeTextInOrder(['@zztopplayer', '100%'])
            ->assertSee('sort=battle_responsiveness&amp;direction=desc&amp;page=2', false);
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
