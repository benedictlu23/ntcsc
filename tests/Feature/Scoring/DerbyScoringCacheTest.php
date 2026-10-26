<?php

namespace Tests\Feature\Scoring;

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\Scoring\DerbyScoringRule;
use App\Models\User;
use App\Services\Scoring\DerbyScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DerbyScoringCacheTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private DerbyScoringService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->user = User::factory()->create();
        $this->service = app(DerbyScoringService::class);
    }

    private function createPublishedDerby(string $title = 'Cache Concurrency Invitational'): Derby
    {
        $derby = Derby::create([
            'reference' => 'DRB-'.rand(1000, 9999),
            'title' => $title,
            'description' => 'Pasay City Cockpit',
            'schedule' => now()->addDays(1),
            'status' => 'OPEN',
            'max_entry' => 10,
            'created_by' => $this->user->id,
        ]);

        DerbyScoringRule::create([
            'derby_id' => $derby->id,
            'is_published' => true,
            'is_locked' => false,
            'win_points' => 1.0,
            'draw_points' => 0.5,
            'loss_points' => 0.0,
            'no_contest_points' => 0.0,
            'tie_breaker_rule' => 'CO_CHAMPIONS',
        ]);

        return $derby;
    }

    private function createEntry(Derby $derby, string $name, string $owner): Entry
    {
        return Entry::create([
            'derby_id' => $derby->id,
            'entry_name' => $name,
            'owner' => $owner,
            'status' => 'ACTIVE',
            'category' => 'COCK',
            'created_by' => $this->user->id,
        ]);
    }

    private function createFight(Derby $derby, Entry $entryLeft, Entry $entryRight, int $fightNumber = 1): ScheduleDetail
    {
        $match = MatchUp::create([
            'derby_id' => $derby->id,
            'match_number' => $fightNumber,
            'status' => 'MATCHED',
        ]);

        $detailLeft = EntryDetail::create([
            'entry_id' => $entryLeft->id,
            'leg_band' => 'L-'.rand(100, 999),
            'wing_band' => 'W-'.rand(100, 999),
            'weight' => '2050',
            'category' => 'COCK',
        ]);

        $detailRight = EntryDetail::create([
            'entry_id' => $entryRight->id,
            'leg_band' => 'L-'.rand(100, 999),
            'wing_band' => 'W-'.rand(100, 999),
            'weight' => '2050',
            'category' => 'COCK',
        ]);

        MatchDetail::create([
            'match_id' => $match->id,
            'entry_dtl_id' => $detailLeft->id,
            'position' => 'LEFT',
        ]);

        MatchDetail::create([
            'match_id' => $match->id,
            'entry_dtl_id' => $detailRight->id,
            'position' => 'RIGHT',
        ]);

        $schedule = Schedule::firstOrCreate(
            ['derby_id' => $derby->id],
            [
                'reference' => 'SCHED-'.$derby->id,
                'schedule_date' => now()->toDateString(),
                'schedule_time' => '10:00:00',
                'game_per_hour' => 10,
                'min_interval' => 5,
                'status' => 'OPEN',
            ]
        );

        return ScheduleDetail::create([
            'schedule_id' => $schedule->id,
            'match_id' => $match->id,
            'fight_number' => $fightNumber,
            'start_date' => now()->toDateString(),
            'start_time' => '10:00:00',
        ]);
    }

    public function test_get_public_arena_data_is_cached(): void
    {
        $derby = $this->createPublishedDerby();
        $cacheKey = "derby_arena_data_{$derby->id}";

        $this->assertFalse(Cache::has($cacheKey));

        $data1 = $this->service->getPublicArenaData($derby->id);
        $this->assertTrue(Cache::has($cacheKey));
        $this->assertEquals($derby->id, $data1['derby']['id']);

        // Subsequent call returns directly from cache
        $data2 = $this->service->getPublicArenaData($derby->id);
        $this->assertEquals($data1, $data2);
    }

    public function test_calculate_standings_and_dashboard_summary_are_cached(): void
    {
        $derby = $this->createPublishedDerby();
        $this->createEntry($derby, 'Red Warrior', 'Juan');
        $this->createEntry($derby, 'Blue Thunder', 'Pedro');

        $standingsKey = "derby_standings_{$derby->id}_all";
        $summaryKey = "derby_dashboard_summary_{$derby->id}";

        $this->assertFalse(Cache::has($standingsKey));
        $this->assertFalse(Cache::has($summaryKey));

        $this->service->calculateStandings($derby->id);
        $this->service->getScoringDashboardSummary($derby->id);

        $this->assertTrue(Cache::has($standingsKey));
        $this->assertTrue(Cache::has($summaryKey));
    }

    public function test_cache_is_invalidated_when_match_result_is_confirmed(): void
    {
        $derby = $this->createPublishedDerby();
        $entryA = $this->createEntry($derby, 'Entry A', 'Owner A');
        $entryB = $this->createEntry($derby, 'Entry B', 'Owner B');
        $schedDetail = $this->createFight($derby, $entryA, $entryB, 1);

        // Warm up the caches
        $this->service->getPublicArenaData($derby->id);
        $this->service->calculateStandings($derby->id);
        $this->service->getScoringDashboardSummary($derby->id);

        $this->assertTrue(Cache::has("derby_arena_data_{$derby->id}"));
        $this->assertTrue(Cache::has("derby_standings_{$derby->id}_all"));
        $this->assertTrue(Cache::has("derby_dashboard_summary_{$derby->id}"));

        // Record & confirm fight result
        $result = $this->service->recordResult($schedDetail->match_id, [
            'derby_id' => $derby->id,
            'winning_position' => 'LEFT',
            'fight_duration_seconds' => 120,
        ], $this->user->id);

        // Check invalidation on confirmation
        $this->service->confirmResult($result->id, $this->user->id);

        $this->assertFalse(Cache::has("derby_arena_data_{$derby->id}"));
        $this->assertFalse(Cache::has("derby_standings_{$derby->id}_all"));
        $this->assertFalse(Cache::has("derby_dashboard_summary_{$derby->id}"));
    }

    public function test_cache_is_invalidated_when_match_result_is_corrected_and_voided(): void
    {
        $derby = $this->createPublishedDerby();
        $entryA = $this->createEntry($derby, 'Entry A', 'Owner A');
        $entryB = $this->createEntry($derby, 'Entry B', 'Owner B');
        $schedDetail = $this->createFight($derby, $entryA, $entryB, 1);

        $result = $this->service->recordResult($schedDetail->match_id, [
            'derby_id' => $derby->id,
            'winning_position' => 'LEFT',
            'fight_duration_seconds' => 120,
        ], $this->user->id);
        $confirmed = $this->service->confirmResult($result->id, $this->user->id);

        // Warm up cache after confirmation
        $this->service->getPublicArenaData($derby->id);
        $this->service->calculateStandings($derby->id);
        $this->assertTrue(Cache::has("derby_arena_data_{$derby->id}"));
        $this->assertTrue(Cache::has("derby_standings_{$derby->id}_all"));

        // Correction invalidates cache
        $this->service->correctResult($confirmed->id, [
            'winning_position' => 'DRAW',
        ], $this->user->id, 'Judge correction');

        $this->assertFalse(Cache::has("derby_arena_data_{$derby->id}"));
        $this->assertFalse(Cache::has("derby_standings_{$derby->id}_all"));

        // Warm up again
        $this->service->getPublicArenaData($derby->id);
        $this->assertTrue(Cache::has("derby_arena_data_{$derby->id}"));

        // Voiding invalidates cache
        $this->service->voidResult($confirmed->id, $this->user->id, 'Double disqualification');
        $this->assertFalse(Cache::has("derby_arena_data_{$derby->id}"));
    }

    public function test_clear_derby_scoring_cache_purges_all_keys(): void
    {
        $derby = $this->createPublishedDerby();
        $this->createEntry($derby, 'Entry A', 'Owner A');

        Cache::put("derby_arena_data_{$derby->id}", ['test'], 300);
        Cache::put("derby_dashboard_summary_{$derby->id}", ['test'], 300);
        Cache::put('derby_published_list', ['test'], 300);
        Cache::put("derby_standings_{$derby->id}_all", ['test'], 300);
        Cache::put("derby_standings_{$derby->id}_COCK", ['test'], 300);

        $this->service->clearDerbyScoringCache($derby->id);

        $this->assertFalse(Cache::has("derby_arena_data_{$derby->id}"));
        $this->assertFalse(Cache::has("derby_dashboard_summary_{$derby->id}"));
        $this->assertFalse(Cache::has('derby_published_list'));
        $this->assertFalse(Cache::has("derby_standings_{$derby->id}_all"));
        $this->assertFalse(Cache::has("derby_standings_{$derby->id}_COCK"));
    }
}
