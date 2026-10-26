<?php

namespace Tests\Feature\Scoring;

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\User;
use App\Services\Scoring\DerbyScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DerbyFinalizationAndPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private DerbyScoringService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->service = app(DerbyScoringService::class);
    }

    private function createDerbyWithFights(int $fightCount = 2): array
    {
        $derby = Derby::create([
            'reference' => 'DRB-FIN-' . rand(100, 999),
            'title' => 'Championship Derby Grand Finals',
            'description' => 'Araneta Coliseum Main Pit',
            'schedule' => now()->addDay(),
            'status' => 'OPEN',
            'max_entry' => 10,
            'created_by' => $this->user->id,
        ]);

        $this->service->getOrCreateRules($derby->id, $this->user->id);

        $entryA = Entry::create([
            'derby_id' => $derby->id,
            'entry_name' => 'SUPER ROOSTER A',
            'owner' => 'Owner A',
            'category' => 'COCK',
            'status' => 'ACTIVE',
            'created_by' => $this->user->id,
        ]);

        $entryB = Entry::create([
            'derby_id' => $derby->id,
            'entry_name' => 'SUPER ROOSTER B',
            'owner' => 'Owner B',
            'category' => 'COCK',
            'status' => 'ACTIVE',
            'created_by' => $this->user->id,
        ]);

        $roosterA1 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => '2100', 'wing_band' => 'A-101', 'category' => 'COCK']);
        $roosterA2 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => '2105', 'wing_band' => 'A-102', 'category' => 'COCK']);

        $roosterB1 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => '2110', 'wing_band' => 'B-201', 'category' => 'COCK']);
        $roosterB2 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => '2115', 'wing_band' => 'B-202', 'category' => 'COCK']);

        $schedule = Schedule::create([
            'reference' => 'SCHED-' . $derby->id,
            'derby_id' => $derby->id,
            'schedule_date' => now()->toDateString(),
            'schedule_time' => '10:00:00',
            'game_per_hour' => 10,
            'min_interval' => 5,
            'status' => 'OPEN',
        ]);

        $fights = [];
        $roosterPairs = [
            [$roosterA1, $roosterB1],
            [$roosterA2, $roosterB2],
        ];

        for ($i = 0; $i < $fightCount; $i++) {
            $fightNo = $i + 1;
            [$left, $right] = $roosterPairs[$i % 2];

            $match = MatchUp::create([
                'derby_id' => $derby->id,
                'match_number' => $fightNo,
                'status' => 'MATCHED',
            ]);

            MatchDetail::create(['match_id' => $match->id, 'entry_dtl_id' => $left->id, 'position' => 'LEFT']);
            MatchDetail::create(['match_id' => $match->id, 'entry_dtl_id' => $right->id, 'position' => 'RIGHT']);

            $sd = ScheduleDetail::create([
                'schedule_id' => $schedule->id,
                'match_id' => $match->id,
                'fight_number' => $fightNo,
                'start_date' => now()->toDateString(),
                'start_time' => '10:00:00',
            ]);

            $fights[] = ['match' => $match, 'schedule_detail' => $sd, 'left_entry' => $entryA, 'right_entry' => $entryB];
        }

        return ['derby' => $derby, 'entryA' => $entryA, 'entryB' => $entryB, 'fights' => $fights];
    }

    public function test_standings_pdf_data_structure(): void
    {
        $setup = $this->createDerbyWithFights(2);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];

        // Record a confirmed result for fight 1
        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 90], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $pdfData = $this->service->getStandingsPdfData($derby->id);

        $this->assertArrayHasKey('derby', $pdfData);
        $this->assertArrayHasKey('rules', $pdfData);
        $this->assertArrayHasKey('standings', $pdfData);
        $this->assertArrayHasKey('champions', $pdfData);
        $this->assertSame('Championship Derby Grand Finals', $pdfData['derby']['title']);
        $this->assertCount(2, $pdfData['standings']);
        $this->assertSame(1, $pdfData['confirmed_fights']);
    }

    public function test_match_results_pdf_data_structure(): void
    {
        $setup = $this->createDerbyWithFights(2);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];

        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 75], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $pdfData = $this->service->getMatchResultsPdfData($derby->id);

        $this->assertArrayHasKey('derby', $pdfData);
        $this->assertArrayHasKey('fights', $pdfData);
        $this->assertCount(2, $pdfData['fights']);
        $this->assertSame(1, $pdfData['confirmed_fights']);
        $this->assertSame('LEFT', $pdfData['fights'][0]['winning_position']);
        $this->assertStringContainsString('75s', $pdfData['fights'][0]['duration']);
    }

    public function test_pdf_blade_views_render_without_errors(): void
    {
        $setup = $this->createDerbyWithFights(2);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];
        $m2 = $setup['fights'][1]['match'];

        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 88], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $r2 = $this->service->recordResult($m2->id, ['winning_position' => 'DRAW'], $this->user->id);
        $this->service->confirmResult($r2->id, $this->user->id);

        $standingsData = $this->service->getStandingsPdfData($derby->id);
        $standingsHtml = view('pdf.derby-standings', $standingsData)->render();

        $this->assertStringContainsString('Official Standings Report', $standingsHtml);
        $this->assertStringContainsString('Championship Derby Grand Finals', $standingsHtml);
        $this->assertStringContainsString('SUPER ROOSTER A', $standingsHtml);
        $this->assertStringContainsString('Chief Scorer', $standingsHtml);

        $resultsData = $this->service->getMatchResultsPdfData($derby->id);
        $resultsHtml = view('pdf.derby-match-results', $resultsData)->render();

        $this->assertStringContainsString('Official Match Results Log', $resultsHtml);
        $this->assertStringContainsString('MERON WIN', $resultsHtml);
        $this->assertStringContainsString('DRAW (TABLA)', $resultsHtml);
        $this->assertStringContainsString('Ringside Referee', $resultsHtml);
    }

    public function test_export_pdf_routes_return_successful_response(): void
    {
        $setup = $this->createDerbyWithFights(1);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];

        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 120], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $resStandings = $this->get(route('scoring.export-standings-pdf', ['derbyId' => $derby->id, 'html' => 1]));
        $resStandings->assertStatus(200);
        $resStandings->assertSee('Official Standings Report');

        $resResults = $this->get(route('scoring.export-results-pdf', ['derbyId' => $derby->id, 'html' => 1]));
        $resResults->assertStatus(200);
        $resResults->assertSee('Official Match Results Log');
    }

    public function test_unauthenticated_user_cannot_access_export_routes(): void
    {
        auth()->logout();
        $derby = Derby::create([
            'reference' => 'DRB-SEC-01',
            'title' => 'Secret Event',
            'status' => 'OPEN',
        ]);

        $resStandings = $this->get(route('scoring.export-standings-pdf', ['derbyId' => $derby->id]));
        $resStandings->assertRedirect(route('login'));

        $resResults = $this->get(route('scoring.export-results-pdf', ['derbyId' => $derby->id]));
        $resResults->assertRedirect(route('login'));
    }

    public function test_finalize_derby_fails_if_unconfirmed_or_disputed_fights_exist(): void
    {
        $setup = $this->createDerbyWithFights(2);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];
        $m2 = $setup['fights'][1]['match'];

        // Record only 1 confirmed fight out of 2
        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('matches do not have confirmed results');
        $this->service->finalizeDerby($derby->id, $this->user->id);
    }

    public function test_finalize_derby_fails_if_disputed_fights_exist(): void
    {
        $setup = $this->createDerbyWithFights(2);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];
        $m2 = $setup['fights'][1]['match'];

        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $r2 = $this->service->recordResult($m2->id, ['winning_position' => 'RIGHT'], $this->user->id);
        $this->service->confirmResult($r2->id, $this->user->id);
        $this->service->disputeResult($r2->id, $this->user->id, 'Gaffing dispute');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('disputed results that must be resolved');
        $this->service->finalizeDerby($derby->id, $this->user->id);
    }

    public function test_finalize_derby_successfully_locks_derby_when_all_fights_are_confirmed(): void
    {
        $setup = $this->createDerbyWithFights(2);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];
        $m2 = $setup['fights'][1]['match'];

        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $r2 = $this->service->recordResult($m2->id, ['winning_position' => 'RIGHT'], $this->user->id);
        $this->service->confirmResult($r2->id, $this->user->id);

        $finalized = $this->service->finalizeDerby($derby->id, $this->user->id);

        $this->assertSame('CLOSED', $finalized->status);
        $this->assertTrue((bool) $finalized->scoringRule->is_locked);

        // Verify audit log
        $this->assertDatabaseHas('derby_result_logs', [
            'action' => 'DERBY_FINALIZED',
            'user_id' => $this->user->id,
        ]);
    }

    public function test_locked_derby_blocks_new_results_and_modifications(): void
    {
        $setup = $this->createDerbyWithFights(1);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];

        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $this->service->finalizeDerby($derby->id, $this->user->id);

        // Attempting to record a result on a finalized derby must fail
        try {
            $this->service->recordResult($m1->id, ['winning_position' => 'RIGHT'], $this->user->id);
            $this->fail('Expected InvalidArgumentException for recording on locked derby');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('officially finalized and locked', $e->getMessage());
        }

        // Attempting to correct result must fail
        try {
            $this->service->correctResult($r1->id, ['winning_position' => 'RIGHT'], $this->user->id, 'Late video review');
            $this->fail('Expected InvalidArgumentException for correcting on locked derby');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('officially finalized and locked', $e->getMessage());
        }

        // Attempting to dispute must fail
        try {
            $this->service->disputeResult($r1->id, $this->user->id, 'Post-tournament dispute');
            $this->fail('Expected InvalidArgumentException for disputing locked derby');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('officially finalized and locked', $e->getMessage());
        }

        // Attempting to void must fail
        try {
            $this->service->voidResult($r1->id, $this->user->id, 'Post-tournament void');
            $this->fail('Expected InvalidArgumentException for voiding locked derby');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('officially finalized and locked', $e->getMessage());
        }

        // Attempting to modify scoring points must fail
        try {
            $this->service->updateRules($derby->id, ['win_points' => 2.0], $this->user->id);
            $this->fail('Expected InvalidArgumentException for modifying scoring points on locked derby');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('locked derby', $e->getMessage());
        }
    }

    public function test_livewire_finalize_derby_action_in_scoring_dashboard(): void
    {
        $setup = $this->createDerbyWithFights(1);
        $derby = $setup['derby'];
        $m1 = $setup['fights'][0]['match'];

        $r1 = $this->service->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
        $this->service->confirmResult($r1->id, $this->user->id);

        $component = Volt::test('scoring.scoring-dashboard');
        $component->set('selectedDerbyId', $derby->id);

        $component->call('finalizeDerbyAction')
            ->assertHasNoErrors();

        $this->assertSame('CLOSED', $derby->fresh()->status);
        $this->assertTrue((bool) $derby->fresh()->scoringRule->is_locked);
    }
}
