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
            ->assertSee('href="/guitarists"', false);
    }

    public function test_guests_can_browse_public_members_without_seeing_private_account_data(): void
    {
        $this->withoutVite();
        User::factory()->create(['username' => 'stringpilot', 'email' => 'private@example.test']);
        User::factory()->create(['username' => 'fretpilot']);
        User::factory()->create(['username' => 'departed'])->delete();
        User::factory()->create(['username' => null, 'email' => 'unfinished@example.test']);

        $this->get('/guitarists')->assertOk()
            ->assertSeeTextInOrder(['Members', '@fretpilot', '@stringpilot'])
            ->assertSee('href="/guitarists/stringpilot"', false)
            ->assertDontSeeText('@departed')
            ->assertDontSee('private@example.test')
            ->assertDontSee('unfinished@example.test')
            ->assertDontSee('opponent=');
    }

    public function test_a_member_can_pick_an_opponent_and_open_the_existing_challenge_form(): void
    {
        $this->withoutVite();
        $member = User::factory()->create(['username' => 'riffmaker']);
        User::factory()->create(['username' => 'stringpilot']);

        $this->actingAs($member)->get('/battles')->assertOk()
            ->assertSee('href="/guitarists"', false);
        $this->get('/guitarists')->assertOk()
            ->assertSee('href="/battles?opponent=stringpilot"', false)
            ->assertDontSee('opponent=riffmaker');
        $this->get('/battles?opponent=stringpilot')->assertOk()
            ->assertSee('aria-expanded="true"', false)
            ->assertSee('value="stringpilot"', false);
        $this->assertDatabaseCount('battles', 0);
    }
}
