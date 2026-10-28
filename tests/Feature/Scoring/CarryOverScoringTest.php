<?php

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
use App\Services\Scoring\DerbyScoringService;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference'   => 'DBY-CO-01',
        'title'       => 'Carry Over Scoring Test Derby',
        'description' => 'Test event for Carry Over outcome and standings',
        'schedule'    => now()->addDays(2),
        'status'      => 'OPEN',
        'max_entry'   => 20,
        'created_by'  => $this->user->id,
    ]);

    DerbyScoringRule::create([
        'derby_id'          => $this->derby->id,
        'is_published'      => true,
        'win_points'        => 1.0,
        'draw_points'       => 0.5,
        'loss_points'       => 0.0,
        'no_contest_points' => 0.0,
        'tie_breaker_rule'  => 'CO_CHAMPIONS',
    ]);

    $this->entryLeft = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Thunderbird Farm',
        'owner'      => 'Sonny Lagon',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);
    $this->detailLeft = EntryDetail::create([
        'entry_id'  => $this->entryLeft->id,
        'weight'    => '2050',
        'wing_band' => 'TB-101',
        'category'  => 'COCK',
    ]);

    $this->entryRight = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Firebird Farm',
        'owner'      => 'Biboy Enriquez',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);
    $this->detailRight = EntryDetail::create([
        'entry_id'  => $this->entryRight->id,
        'weight'    => '2060',
        'wing_band' => 'FB-202',
        'category'  => 'COCK',
    ]);

    $this->match = MatchUp::create([
        'match_number' => 1,
        'derby_id'     => $this->derby->id,
        'status'       => 'MATCHED',
    ]);
    MatchDetail::create([
        'match_id'     => $this->match->id,
        'entry_dtl_id' => $this->detailLeft->id,
        'position'     => 'LEFT',
    ]);
    MatchDetail::create([
        'match_id'     => $this->match->id,
        'entry_dtl_id' => $this->detailRight->id,
        'position'     => 'RIGHT',
    ]);

    $this->schedule = Schedule::create([
        'reference'     => 'SCH-CO-01',
        'derby_id'      => $this->derby->id,
        'schedule_date' => now()->toDateString(),
        'schedule_time' => '10:00:00',
        'game_per_hour' => 10,
        'min_interval'  => 5,
        'status'        => 'OPEN',
    ]);

    ScheduleDetail::create([
        'fight_number' => 1,
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $this->match->id,
        'start_date'   => now()->toDateString(),
        'start_time'   => '10:00:00',
    ]);

    $this->scoringService = app(DerbyScoringService::class);
});

test('service records CARRY_OVER result with null winning entry', function () {
    $result = $this->scoringService->recordResult(
        $this->match->id,
        [
            'derby_id'         => $this->derby->id,
            'winning_position' => 'CARRY_OVER',
            'remarks'          => 'Postponed due to power outage',
        ],
        $this->user->id
    );

    expect($result->winning_position)->toBe('CARRY_OVER')
        ->and($result->winning_entry_id)->toBeNull()
        ->and($result->isCarryOver())->toBeTrue()
        ->and($result->status)->toBe('PENDING_CONFIRMATION');
});

test('standings engine handles CARRY_OVER: awards 0 points and does not increment wins or losses', function () {
    $result = $this->scoringService->recordResult(
        $this->match->id,
        [
            'derby_id'         => $this->derby->id,
            'winning_position' => 'CARRY_OVER',
        ],
        $this->user->id
    );

    $this->scoringService->confirmResult($result->id, $this->user->id);

    $standings = $this->scoringService->calculateStandings($this->derby->id);

    expect($standings)->toHaveCount(2);

    $leftStanding = collect($standings)->firstWhere('entry_id', $this->entryLeft->id);
    $rightStanding = collect($standings)->firstWhere('entry_id', $this->entryRight->id);

    // Left Entry
    expect($leftStanding['fights_count'])->toBe(1)
        ->and($leftStanding['wins'])->toBe(0)
        ->and($leftStanding['losses'])->toBe(0)
        ->and($leftStanding['draws'])->toBe(0)
        ->and($leftStanding['carry_over'])->toBe(1)
        ->and((float) $leftStanding['points'])->toBe(0.0);

    // Right Entry
    expect($rightStanding['fights_count'])->toBe(1)
        ->and($rightStanding['wins'])->toBe(0)
        ->and($rightStanding['losses'])->toBe(0)
        ->and($rightStanding['draws'])->toBe(0)
        ->and($rightStanding['carry_over'])->toBe(1)
        ->and((float) $rightStanding['points'])->toBe(0.0);
});

test('entry match history reports CARRY_OVER with 0 points earned', function () {
    $result = $this->scoringService->recordResult(
        $this->match->id,
        [
            'derby_id'         => $this->derby->id,
            'winning_position' => 'CARRY_OVER',
        ],
        $this->user->id
    );
    $this->scoringService->confirmResult($result->id, $this->user->id);

    $history = $this->scoringService->getEntryMatchHistory($this->entryLeft->id);

    expect($history)->toHaveCount(1)
        ->and($history[0]['outcome'])->toBe('CARRY_OVER')
        ->and((float) $history[0]['points_earned'])->toBe(0.0);
});

test('match results pdf data payload formats CARRY_OVER outcome properly', function () {
    $result = $this->scoringService->recordResult(
        $this->match->id,
        [
            'derby_id'         => $this->derby->id,
            'winning_position' => 'CARRY_OVER',
        ],
        $this->user->id
    );
    $this->scoringService->confirmResult($result->id, $this->user->id);

    $pdfData = $this->scoringService->getMatchResultsPdfData($this->derby->id);

    expect($pdfData['fights'])->toHaveCount(1)
        ->and($pdfData['fights'][0]['winning_position'])->toBe('CARRY_OVER')
        ->and($pdfData['fights'][0]['winner_name'])->toBe('CARRY OVER');
});

test('volt match result modal can select CARRY_OVER and submit result', function () {
    Livewire::test('scoring.⚡match-result-modal')
        ->dispatch('open-match-result-modal', matchId: $this->match->id)
        ->assertSet('showModal', true)
        ->call('selectPosition', 'CARRY_OVER')
        ->assertSet('selectedPosition', 'CARRY_OVER')
        ->call('submitResult')
        ->assertDispatched('match-result-updated');

    $savedResult = DerbyResult::where('match_id', $this->match->id)->first();
    expect($savedResult)->not->toBeNull()
        ->and($savedResult->winning_position)->toBe('CARRY_OVER')
        ->and($savedResult->winning_entry_id)->toBeNull();
});
