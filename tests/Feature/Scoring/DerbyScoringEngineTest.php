<?php

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\User;
use App\Services\Scoring\DerbyScoringService;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference'   => 'DBY-ENG-01',
        'title'       => 'Scoring Engine Championship',
        'description' => 'Test event',
        'schedule'    => now()->addDays(2),
        'status'      => 'OPEN',
        'max_entry'   => 10,
        'created_by'  => $this->user->id,
    ]);

    // Create 3 participating entries
    $this->entryA = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Alpha Farm',
        'owner'      => 'Alice Anderson',
        'category'   => 'COCK',
        'status'     => 'ACTIVE',
        'created_by' => $this->user->id,
    ]);

    $this->entryB = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Bravo Farm',
        'owner'      => 'Bob Brown',
        'category'   => 'COCK',
        'status'     => 'ACTIVE',
        'created_by' => $this->user->id,
    ]);

    $this->entryC = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Charlie Farm',
        'owner'      => 'Charlie Clark',
        'category'   => 'COCK',
        'status'     => 'ACTIVE',
        'created_by' => $this->user->id,
    ]);

    $this->detailA1 = EntryDetail::create(['entry_id' => $this->entryA->id, 'weight' => '2000', 'wing_band' => 'A1']);
    $this->detailA2 = EntryDetail::create(['entry_id' => $this->entryA->id, 'weight' => '2000', 'wing_band' => 'A2']);
    $this->detailB1 = EntryDetail::create(['entry_id' => $this->entryB->id, 'weight' => '2010', 'wing_band' => 'B1']);
    $this->detailB2 = EntryDetail::create(['entry_id' => $this->entryB->id, 'weight' => '2010', 'wing_band' => 'B2']);
    $this->detailC1 = EntryDetail::create(['entry_id' => $this->entryC->id, 'weight' => '2020', 'wing_band' => 'C1']);
    $this->detailC2 = EntryDetail::create(['entry_id' => $this->entryC->id, 'weight' => '2020', 'wing_band' => 'C2']);

    $this->scoringService = app(DerbyScoringService::class);
});

function createHelperMatchPair($derbyId, $matchNo, $leftDetailId, $rightDetailId)
{
    $match = MatchUp::create([
        'match_number' => $matchNo,
        'derby_id'     => $derbyId,
        'status'       => 'MATCHED',
    ]);

    MatchDetail::create(['match_id' => $match->id, 'entry_dtl_id' => $leftDetailId, 'position' => 'LEFT']);
    MatchDetail::create(['match_id' => $match->id, 'entry_dtl_id' => $rightDetailId, 'position' => 'RIGHT']);

    return $match;
}

test('scoring engine calculates standard points for win, draw, and loss', function () {
    // Match 1: Entry A (LEFT) vs Entry B (RIGHT) -> Entry A wins
    $m1 = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailB1->id);
    $r1 = $this->scoringService->recordResult($m1->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 100], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    // Match 2: Entry A (LEFT) vs Entry C (RIGHT) -> DRAW (0.5 pts each)
    $m2 = createHelperMatchPair($this->derby->id, 2, $this->detailA2->id, $this->detailC1->id);
    $r2 = $this->scoringService->recordResult($m2->id, ['winning_position' => 'DRAW'], $this->user->id);
    $this->scoringService->confirmResult($r2->id, $this->user->id);

    // Match 3: Entry B (LEFT) vs Entry C (RIGHT) -> Entry B wins
    $m3 = createHelperMatchPair($this->derby->id, 3, $this->detailB2->id, $this->detailC2->id);
    $r3 = $this->scoringService->recordResult($m3->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 150], $this->user->id);
    $this->scoringService->confirmResult($r3->id, $this->user->id);

    $standings = $this->scoringService->calculateStandings($this->derby->id);

    expect(count($standings))->toBe(3);

    // Entry A: 1 Win, 1 Draw, 0 Loss = 1.5 points (Rank 1)
    $sA = collect($standings)->firstWhere('entry_id', $this->entryA->id);
    expect($sA['points'])->toBe(1.5)
        ->and($sA['wins'])->toBe(1)
        ->and($sA['draws'])->toBe(1)
        ->and($sA['losses'])->toBe(0)
        ->and($sA['rank'])->toBe(1);

    // Entry B: 1 Win, 0 Draw, 1 Loss = 1.0 point (Rank 2)
    $sB = collect($standings)->firstWhere('entry_id', $this->entryB->id);
    expect($sB['points'])->toBe(1.0)
        ->and($sB['wins'])->toBe(1)
        ->and($sB['draws'])->toBe(0)
        ->and($sB['losses'])->toBe(1)
        ->and($sB['rank'])->toBe(2);

    // Entry C: 0 Win, 1 Draw, 1 Loss = 0.5 points (Rank 3)
    $sC = collect($standings)->firstWhere('entry_id', $this->entryC->id);
    expect($sC['points'])->toBe(0.5)
        ->and($sC['wins'])->toBe(0)
        ->and($sC['draws'])->toBe(1)
        ->and($sC['losses'])->toBe(1)
        ->and($sC['rank'])->toBe(3);
});

test('scoring engine recalculates points when custom scoring rules are applied', function () {
    // Custom: Win = 3.0 pts, Draw = 1.0 pt, Loss = 0.0 pts
    $this->scoringService->updateRules($this->derby->id, [
        'win_points'  => 3.0,
        'draw_points' => 1.0,
        'loss_points' => 0.0,
    ], $this->user->id);

    $m1 = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailB1->id);
    $r1 = $this->scoringService->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    $m2 = createHelperMatchPair($this->derby->id, 2, $this->detailA2->id, $this->detailC1->id);
    $r2 = $this->scoringService->recordResult($m2->id, ['winning_position' => 'DRAW'], $this->user->id);
    $this->scoringService->confirmResult($r2->id, $this->user->id);

    $standings = $this->scoringService->calculateStandings($this->derby->id);
    $sA = collect($standings)->firstWhere('entry_id', $this->entryA->id);

    // 1 win (3.0) + 1 draw (1.0) = 4.0 pts
    expect($sA['points'])->toBe(4.0);
});

test('co-champions tie breaker flags shared rank for tied top scores', function () {
    // Both Entry A and Entry B win 1 match each against Entry C
    $m1 = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailC1->id);
    $r1 = $this->scoringService->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    $m2 = createHelperMatchPair($this->derby->id, 2, $this->detailB1->id, $this->detailC2->id);
    $r2 = $this->scoringService->recordResult($m2->id, ['winning_position' => 'LEFT'], $this->user->id);
    $this->scoringService->confirmResult($r2->id, $this->user->id);

    $standings = $this->scoringService->calculateStandings($this->derby->id);

    $sA = collect($standings)->firstWhere('entry_id', $this->entryA->id);
    $sB = collect($standings)->firstWhere('entry_id', $this->entryB->id);
    $sC = collect($standings)->firstWhere('entry_id', $this->entryC->id);

    expect($sA['rank'])->toBe(1)
        ->and($sB['rank'])->toBe(1)
        ->and($sA['is_tied'])->toBeTrue()
        ->and($sB['is_tied'])->toBeTrue()
        ->and($sC['rank'])->toBe(3);
});

test('fastest kill tie breaker orders tied entries by shortest cumulative win duration', function () {
    $this->scoringService->updateRules($this->derby->id, [
        'tie_breaker_rule' => 'FASTEST_KILL',
    ], $this->user->id);

    // Entry A wins in 140s
    $m1 = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailC1->id);
    $r1 = $this->scoringService->recordResult($m1->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 140], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    // Entry B wins in 65s (Faster kill time)
    $m2 = createHelperMatchPair($this->derby->id, 2, $this->detailB1->id, $this->detailC2->id);
    $r2 = $this->scoringService->recordResult($m2->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 65], $this->user->id);
    $this->scoringService->confirmResult($r2->id, $this->user->id);

    $standings = $this->scoringService->calculateStandings($this->derby->id);

    // Entry B must rank ahead of Entry A
    expect($standings[0]['entry_id'])->toBe($this->entryB->id)
        ->and($standings[0]['total_duration_seconds'])->toBe(65)
        ->and($standings[1]['entry_id'])->toBe($this->entryA->id)
        ->and($standings[1]['total_duration_seconds'])->toBe(140);
});

test('draft, pending, disputed, and voided results do not count towards official standings', function () {
    $m1 = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailB1->id);

    // Recorded as PENDING_CONFIRMATION (not confirmed yet)
    $this->scoringService->recordResult($m1->id, ['winning_position' => 'LEFT', 'status' => 'PENDING_CONFIRMATION'], $this->user->id);

    $standings = $this->scoringService->calculateStandings($this->derby->id);
    $sA = collect($standings)->firstWhere('entry_id', $this->entryA->id);

    expect($sA['points'])->toBe(0.0)
        ->and($sA['fights_count'])->toBe(0);
});

test('standings immediately update after result correction and voiding', function () {
    $m1 = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailB1->id);
    $r1 = $this->scoringService->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    $sA_initial = collect($this->scoringService->calculateStandings($this->derby->id))->firstWhere('entry_id', $this->entryA->id);
    expect($sA_initial['points'])->toBe(1.0);

    // Correct to RIGHT win
    $this->scoringService->correctResult($r1->id, ['winning_position' => 'RIGHT'], $this->user->id, 'Referee overturned call');

    $standings_after = $this->scoringService->calculateStandings($this->derby->id);
    $sA_corrected = collect($standings_after)->firstWhere('entry_id', $this->entryA->id);
    $sB_corrected = collect($standings_after)->firstWhere('entry_id', $this->entryB->id);

    expect($sA_corrected['points'])->toBe(0.0)
        ->and($sB_corrected['points'])->toBe(1.0);

    // Void the result
    $this->scoringService->voidResult($r1->id, $this->user->id, 'Disqualified post-fight');

    $standings_voided = $this->scoringService->calculateStandings($this->derby->id);
    $sB_voided = collect($standings_voided)->firstWhere('entry_id', $this->entryB->id);
    expect($sB_voided['points'])->toBe(0.0);
});

test('dashboard summary returns accurate count metrics and completion percentage', function () {
    $m1 = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailB1->id);
    $r1 = $this->scoringService->recordResult($m1->id, ['winning_position' => 'LEFT'], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    $m2 = createHelperMatchPair($this->derby->id, 2, $this->detailA2->id, $this->detailC1->id);
    $this->scoringService->recordResult($m2->id, ['winning_position' => 'LEFT'], $this->user->id); // pending

    $summary = $this->scoringService->getScoringDashboardSummary($this->derby->id);

    expect($summary['total_matches'])->toBe(2)
        ->and($summary['confirmed_results'])->toBe(1)
        ->and($summary['pending_results'])->toBe(1)
        ->and($summary['completion_percentage'])->toBe(50.0)
        ->and($summary['total_entries'])->toBe(3);
});

test('entry match history provides fight-by-fight breakdown', function () {
    $m1 = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailB1->id);
    $r1 = $this->scoringService->recordResult($m1->id, ['winning_position' => 'LEFT', 'fight_duration_seconds' => 90], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    $history = $this->scoringService->getEntryMatchHistory($this->entryA->id);

    expect(count($history))->toBe(1)
        ->and($history[0]['outcome'])->toBe('WIN')
        ->and($history[0]['points_earned'])->toBe(1.0)
        ->and($history[0]['opponent']['entry_name'])->toBe('Bravo Farm');
});

test('volt scoring dashboard renders and displays summary metrics and bouts table', function () {
    $m = createHelperMatchPair($this->derby->id, 1, $this->detailA1->id, $this->detailB1->id);

    Livewire::test('scoring.scoring-dashboard')
        ->set('selectedDerbyId', $this->derby->id)
        ->assertSee('Derby Scoring', false)
        ->assertSee('Scoring Engine Championship', false)
        ->assertSee('Derby Bouts & Results Certification', false)
        ->assertSee('Record Result', false)
        ->assertSee('Alpha Farm', false)
        ->assertSee('Bravo Farm', false);
});

test('volt standings tab renders and displays leaderboard table and history modal', function () {
    Livewire::test('scoring.standings-tab', ['derbyId' => $this->derby->id])
        ->assertSee('Tournament Leaderboard', false)
        ->assertSee('Alpha Farm')
        ->assertSee('Bravo Farm')
        ->assertSee('Charlie Farm')
        ->call('openHistoryModal', $this->entryA->id)
        ->assertSet('showHistoryModal', true)
        ->assertSet('historyEntryName', 'Alpha Farm');
});
