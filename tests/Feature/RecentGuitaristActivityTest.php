<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecentGuitaristActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_guitarist_activity_uses_the_configured_write_interval(): void
    {
        $this->withoutVite();
        config(['activity.last_seen_interval_seconds' => 10]);
        $guitarist = User::factory()->create(['username' => 'riffmaker']);

        $this->actingAs($guitarist)->get('/battles/challenge')->assertOk();
        $firstSeen = $guitarist->fresh()->last_seen_at;
        $this->assertNotNull($firstSeen);

        $this->travel(5)->seconds();
        $this->get('/members')->assertOk();
        $this->assertTrue($guitarist->fresh()->last_seen_at->equalTo($firstSeen));

        $this->travel(5)->seconds();
        $this->get('/members')->assertOk();
        $this->assertTrue($guitarist->fresh()->last_seen_at->greaterThan($firstSeen));
    }

    public function test_last_seen_write_interval_defaults_to_one_second(): void
    {
        $this->assertSame(1, config('activity.last_seen_interval_seconds'));
    }

    public function test_opponent_search_orders_recently_active_members_first_and_marks_weekly_activity(): void
    {
        $challenger = User::factory()->create(['username' => 'challenger']);
        $active = User::factory()->create(['username' => 'guitar-active']);
        $older = User::factory()->create(['username' => 'guitar-older']);
        $neverSeen = User::factory()->create(['username' => 'guitar-never']);

        DB::table('users')->where('id', $active->id)->update(['last_seen_at' => now()->subHour()]);
        DB::table('users')->where('id', $older->id)->update(['last_seen_at' => now()->subDays(8)]);

        $results = $this->actingAs($challenger)->getJson('/battles/opponents?q=guitar-')
            ->assertOk()->json('data');

        $this->assertSame(['guitar-active', 'guitar-older', 'guitar-never'], array_column($results, 'username'));
        $this->assertTrue($results[0]['active_recently']);
        $this->assertFalse($results[1]['active_recently']);
        $this->assertFalse($results[2]['active_recently']);
    }
}
