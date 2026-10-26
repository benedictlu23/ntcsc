<?php

namespace Tests\Feature\Scoring;

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\Scoring\DerbyResult;
use App\Models\Scoring\DerbyScoringRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PublicArenaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function createPublishedDerby(string $title = 'National 5-Cock Invitational', bool $isPublished = true): Derby
    {
        $derby = Derby::create([
            'reference' => 'DRB-' . rand(1000, 9999),
            'title' => $title,
            'description' => 'Smart Araneta Coliseum',
            'schedule' => now()->addDays(2),
            'status' => 'OPEN',
            'max_entry' => 20,
            'created_by' => $this->user->id,
        ]);

        DerbyScoringRule::create([
            'derby_id' => $derby->id,
            'is_published' => $isPublished,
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
            'category' => 'COCK',
            'status' => 'ACTIVE',
            'created_by' => $this->user->id,
        ]);
    }

    private function createRooster(Entry $entry, string $band, int $weight = 2000): EntryDetail
    {
        return EntryDetail::create([
            'entry_id' => $entry->id,
            'wing_band' => $band,
            'weight' => (string) $weight,
            'category' => 'COCK',
        ]);
    }

    private function createFight(Derby $derby, int $fightNumber, EntryDetail $left, EntryDetail $right): MatchUp
    {
        $match = MatchUp::create([
            'derby_id' => $derby->id,
            'match_number' => $fightNumber,
            'status' => 'MATCHED',
        ]);

        MatchDetail::create([
            'match_id' => $match->id,
            'entry_dtl_id' => $left->id,
            'position' => 'LEFT',
        ]);

        MatchDetail::create([
            'match_id' => $match->id,
            'entry_dtl_id' => $right->id,
            'position' => 'RIGHT',
        ]);

        $schedule = Schedule::firstOrCreate(
            ['derby_id' => $derby->id],
            [
                'reference' => 'SCHED-' . $derby->id,
                'schedule_date' => now()->toDateString(),
                'schedule_time' => '10:00:00',
                'game_per_hour' => 10,
                'min_interval' => 5,
                'status' => 'OPEN',
            ]
        );

        ScheduleDetail::create([
            'schedule_id' => $schedule->id,
            'match_id' => $match->id,
            'fight_number' => $fightNumber,
            'start_date' => now()->toDateString(),
            'start_time' => '10:00:00',
        ]);

        return $match;
    }

    public function test_landing_page_renders_offline_state_when_no_derby_is_published(): void
    {
        $response = $this->get(route('welcome'));

        $response->assertStatus(200);
        $response->assertSee('No Active Derby Broadcast In Progress');
    }

    public function test_landing_page_renders_active_derby_details_when_published(): void
    {
        $derby = $this->createPublishedDerby('World Slasher Cup Invitational');

        $entryA = $this->createEntry($derby, 'THUNDERBIRD ROOSTER', 'Nene Abello');
        $entryB = $this->createEntry($derby, 'FIREBIRD FARM', 'Biboy Enriquez');

        $rA = $this->createRooster($entryA, 'WB-101', 2050);
        $rB = $this->createRooster($entryB, 'WB-202', 2060);

        $this->createFight($derby, 1, $rA, $rB);

        $response = $this->get(route('welcome'));

        $response->assertStatus(200);
        $response->assertSee('World Slasher Cup Invitational');
        $response->assertSee('Smart Araneta Coliseum');
        $response->assertSee('THUNDERBIRD ROOSTER');
        $response->assertSee('FIREBIRD FARM');
        $response->assertSee('WB-101');
        $response->assertSee('WB-202');
    }

    public function test_anonymous_user_can_access_public_arena_display(): void
    {
        $derby = $this->createPublishedDerby('Bakbakan 12-Stag Derby');

        $entryA = $this->createEntry($derby, 'RED WARRIOR', 'Gov. Eddiebong');
        $entryB = $this->createEntry($derby, 'BLUE WARRIOR', 'Patrick Antonio');

        $rA = $this->createRooster($entryA, 'STAG-1', 1900);
        $rB = $this->createRooster($entryB, 'STAG-2', 1910);

        $this->createFight($derby, 1, $rA, $rB);

        $component = Volt::test('arena.arena-display', ['derbyId' => $derby->id]);

        $component->assertStatus(200)
            ->assertSee('Bakbakan 12-Stag Derby')
            ->assertSee('RED WARRIOR')
            ->assertSee('BLUE WARRIOR')
            ->assertSee('FIGHT #1');
    }

    public function test_public_arena_auto_picks_first_published_derby_if_id_omitted(): void
    {
        $derby = $this->createPublishedDerby('National Derby Championship');

        $component = Volt::test('arena.arena-display');

        $component->assertStatus(200)
            ->assertSee('National Derby Championship');
    }

    public function test_anonymous_user_can_access_public_standings_for_published_derby(): void
    {
        $derby = $this->createPublishedDerby('Araw ng Davao Derby');

        $entryA = $this->createEntry($derby, 'KING ROOSTER', 'Rey Briones');
        $entryB = $this->createEntry($derby, 'QUEEN ROOSTER', 'Sonny Lagon');

        $rA = $this->createRooster($entryA, 'K-01', 2000);
        $rB = $this->createRooster($entryB, 'Q-01', 2000);

        $fight = $this->createFight($derby, 1, $rA, $rB);

        DerbyResult::create([
            'match_id' => $fight->id,
            'derby_id' => $derby->id,
            'winning_position' => 'LEFT',
            'winning_entry_id' => $entryA->id,
            'fight_duration_seconds' => 75,
            'recorded_by' => $this->user->id,
            'confirmed_by' => $this->user->id,
            'confirmed_at' => now(),
            'status' => 'CONFIRMED',
        ]);

        $component = Volt::test('arena.public-standings', ['derbyId' => $derby->id]);

        $component->assertStatus(200)
            ->assertSee('Araw ng Davao Derby')
            ->assertSee('KING ROOSTER')
            ->assertSee('QUEEN ROOSTER')
            ->assertSee('1.0'); // 1 point for KING ROOSTER
    }

    public function test_public_standings_hides_content_when_derby_is_not_published(): void
    {
        $derby = $this->createPublishedDerby('Secret Derby', false);

        $this->createEntry($derby, 'HIDDEN ENTRY', 'Secret Owner');

        $component = Volt::test('arena.public-standings', ['derbyId' => $derby->id]);

        $component->assertStatus(200)
            ->assertSee('Results Not Available')
            ->assertDontSee('HIDDEN ENTRY');
    }

    public function test_public_standings_supports_realtime_search_filtering(): void
    {
        $derby = $this->createPublishedDerby('Searchable Derby');

        $this->createEntry($derby, 'ALPHA EAGLE', 'Owner Alpha');
        $this->createEntry($derby, 'BETA FALCON', 'Owner Beta');

        $component = Volt::test('arena.public-standings', ['derbyId' => $derby->id]);

        $component->assertSee('ALPHA EAGLE')
            ->assertSee('BETA FALCON');

        $component->set('search', 'ALPHA')
            ->assertSee('ALPHA EAGLE')
            ->assertDontSee('BETA FALCON');
    }

    public function test_public_views_do_not_expose_sensitive_user_or_draft_data(): void
    {
        $derby = $this->createPublishedDerby('Secure Championship');

        $secretUser = User::factory()->create([
            'email' => 'arena_superadmin_secret@ntcsc.gov.ph',
            'password' => bcrypt('SuperSecretPassword123!'),
        ]);

        $entryA = $this->createEntry($derby, 'ENTRY A', 'Owner A');
        $entryB = $this->createEntry($derby, 'ENTRY B', 'Owner B');

        $rA = $this->createRooster($entryA, 'A-1', 2000);
        $rB = $this->createRooster($entryB, 'B-1', 2000);

        $fight = $this->createFight($derby, 1, $rA, $rB);

        // Draft result should not be exposed to the public
        DerbyResult::create([
            'match_id' => $fight->id,
            'derby_id' => $derby->id,
            'winning_position' => 'LEFT',
            'winning_entry_id' => $entryA->id,
            'recorded_by' => $secretUser->id,
            'status' => 'DRAFT',
            'remarks' => 'INTERNAL SENSITIVE NOTE: Re-check gaffing tape',
        ]);

        // Landing page check
        $resWelcome = $this->get(route('welcome'));
        $resWelcome->assertDontSee('arena_superadmin_secret@ntcsc.gov.ph');
        $resWelcome->assertDontSee('SuperSecretPassword123!');
        $resWelcome->assertDontSee('INTERNAL SENSITIVE NOTE');

        // Public Arena component check
        $compArena = Volt::test('arena.arena-display', ['derbyId' => $derby->id]);
        $compArena->assertDontSee('arena_superadmin_secret@ntcsc.gov.ph');
        $compArena->assertDontSee('INTERNAL SENSITIVE NOTE');

        // Public Standings component check
        $compStandings = Volt::test('arena.public-standings', ['derbyId' => $derby->id]);
        $compStandings->assertDontSee('arena_superadmin_secret@ntcsc.gov.ph');
        $compStandings->assertDontSee('INTERNAL SENSITIVE NOTE');
    }

    public function test_anonymous_user_can_access_gallera_monitor(): void
    {
        $derby = $this->createPublishedDerby('Gallera Monitor Championship');
        $entryLeft = $this->createEntry($derby, 'RED DRAGON', 'Don Emilio');
        $entryRight = $this->createEntry($derby, 'BLUE VIPER', 'Gov Singson');
        $rLeft = $this->createRooster($entryLeft, 'RD-01', 2100);
        $rRight = $this->createRooster($entryRight, 'BV-02', 2110);
        $this->createFight($derby, 1, $rLeft, $rRight);

        $response = $this->get(route('gallera-monitor', ['derbyId' => $derby->id]));
        $response->assertStatus(200);
        $response->assertSee('WALA');
        $response->assertSee('RED DRAGON');
        $response->assertSee('Don Emilio');
    }

    public function test_gallera_monitor_toggles_between_wala_meron_and_dual(): void
    {
        $derby = $this->createPublishedDerby('Gallera Monitor Toggle Derby');
        $entryLeft = $this->createEntry($derby, 'LIGHTNING STRIKE', 'Manny Pacquiao');
        $entryRight = $this->createEntry($derby, 'THUNDER BOLT', 'Atong Ang');
        $rLeft = $this->createRooster($entryLeft, 'LS-77', 2200);
        $rRight = $this->createRooster($entryRight, 'TB-88', 2200);
        $this->createFight($derby, 1, $rLeft, $rRight);

        $component = Volt::test('arena.gallera-monitor', ['derbyId' => $derby->id])
            ->assertSet('side', 'wala')
            ->assertSee('WALA')
            ->assertSee('LIGHTNING STRIKE')
            ->assertSee('Manny Pacquiao');

        // Toggle to MERON
        $component->call('setSide', 'meron')
            ->assertSet('side', 'meron')
            ->assertSee('MERON')
            ->assertSee('THUNDER BOLT')
            ->assertSee('Atong Ang');

        // Toggle to DUAL
        $component->call('setSide', 'dual')
            ->assertSet('side', 'dual')
            ->assertSee('WALA')
            ->assertSee('MERON')
            ->assertSee('LIGHTNING STRIKE')
            ->assertSee('THUNDER BOLT')
            ->assertSee('VS');
    }
}
