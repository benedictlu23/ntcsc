<?php

use App\Events\Scoring\DerbyScoringUpdated;
use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\Scoring\DerbyResultLog;
use App\Models\User;
use App\Services\Match\MatchService;
use App\Services\Scoring\DerbyScoringService;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference'   => 'DBY-SWP-01',
        'title'       => 'Swap Test Derby',
        'description' => 'Test event for swapping positions',
        'schedule'    => now()->addDay(),
        'status'      => 'OPEN',
        'max_entry'   => 15,
        'created_by'  => $this->user->id,
    ]);

    $this->entryLeft = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Meron Champion',
        'owner'      => 'Meron Owner',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);

    $this->detailLeft = EntryDetail::create([
        'entry_id'  => $this->entryLeft->id,
        'weight'    => '2100',
        'wing_band' => 'MERON-01',
        'category'  => 'COCK',
    ]);

    $this->entryRight = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Wala Challenger',
        'owner'      => 'Wala Owner',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);

    $this->detailRight = EntryDetail::create([
        'entry_id'  => $this->entryRight->id,
        'weight'    => '2110',
        'wing_band' => 'WALA-02',
        'category'  => 'COCK',
    ]);

    $this->match = MatchUp::create([
        'match_number' => 1,
        'derby_id'     => $this->derby->id,
        'status'       => 'MATCHED',
    ]);

    $this->matchDetailLeft = MatchDetail::create([
        'match_id'     => $this->match->id,
        'entry_dtl_id' => $this->detailLeft->id,
        'position'     => 'LEFT',
    ]);

    $this->matchDetailRight = MatchDetail::create([
        'match_id'     => $this->match->id,
        'entry_dtl_id' => $this->detailRight->id,
        'position'     => 'RIGHT',
    ]);

    $this->service = app(DerbyScoringService::class);
    $this->service->getOrCreateRules($this->derby->id, $this->user->id);
});

test('swapMatchPosition inverts match details positions and dispatches broadcast event', function () {
    Event::fake([DerbyScoringUpdated::class]);

    expect($this->matchDetailLeft->fresh()->position)->toBe('LEFT');
    expect($this->matchDetailRight->fresh()->position)->toBe('RIGHT');

    $swapped = $this->service->swapMatchPosition($this->match->id, $this->user->id);

    expect($this->matchDetailLeft->fresh()->position)->toBe('RIGHT');
    expect($this->matchDetailRight->fresh()->position)->toBe('LEFT');

    Event::assertDispatched(DerbyScoringUpdated::class, function ($event) {
        return $event->derbyId === $this->derby->id && $event->action === 'SWAPPED';
    });
});

test('swapMatchPosition updates public arena data for gallera monitor', function () {
    $this->service->updateRules($this->derby->id, ['is_published' => true]);

    $schedule = Schedule::create([
        'reference'     => 'SCH-SWP-01',
        'derby_id'      => $this->derby->id,
        'schedule_date' => now()->toDateString(),
        'schedule_time' => now()->toTimeString(),
        'game_per_hour' => 10,
        'min_interval'  => 3,
        'status'        => 'OPEN',
    ]);

    ScheduleDetail::create([
        'fight_number' => 1,
        'schedule_id'  => $schedule->id,
        'match_id'     => $this->match->id,
        'start_date'   => now()->toDateString(),
        'start_time'   => now()->toTimeString(),
    ]);

    // Initial Arena Data
    $initialArena = $this->service->getPublicArenaData($this->derby->id);
    expect($initialArena['current_fight']['left']['entry_name'])->toBe('Meron Champion');
    expect($initialArena['current_fight']['right']['entry_name'])->toBe('Wala Challenger');

    // Swap Positions
    $this->service->swapMatchPosition($this->match->id, $this->user->id);

    // Arena Data after swap
    $updatedArena = $this->service->getPublicArenaData($this->derby->id);
    expect($updatedArena['current_fight']['left']['entry_name'])->toBe('Wala Challenger');
    expect($updatedArena['current_fight']['right']['entry_name'])->toBe('Meron Champion');
});

test('swapMatchPosition on confirmed fight updates winning_entry_id and tournament standings', function () {
    // Record and confirm LEFT won
    $result = $this->service->recordResult($this->match->id, [
        'winning_position' => 'LEFT',
        'status'           => 'PENDING_CONFIRMATION',
    ], $this->user->id);

    $this->service->confirmResult($result->id, $this->user->id);

    // Initial standings: Meron Champion has 1 win (1.00 pt), Wala Challenger has 1 loss (0 pt)
    $standingsBefore = $this->service->calculateStandings($this->derby->id);
    $meronBefore = collect($standingsBefore)->firstWhere('entry_id', $this->entryLeft->id);
    $walaBefore = collect($standingsBefore)->firstWhere('entry_id', $this->entryRight->id);

    expect($meronBefore['wins'])->toBe(1);
    expect($meronBefore['points'])->toBe(1.0);
    expect($walaBefore['wins'])->toBe(0);
    expect($walaBefore['points'])->toBe(0.0);

    // Swap positions
    $this->service->swapMatchPosition($this->match->id, $this->user->id, 'Operator corrected inverted bird corners');

    // Result record winning_entry_id should now be Wala Challenger (who is now on LEFT!)
    $freshResult = $result->fresh();
    expect($freshResult->winning_position)->toBe('LEFT');
    expect($freshResult->winning_entry_id)->toBe($this->entryRight->id);

    // Audit log should be recorded
    $log = DerbyResultLog::where('result_id', $result->id)->latest('id')->first();
    expect($log)->not->toBeNull();
    expect($log->action)->toBe('CORRECTED');
    expect($log->reason)->toContain('Operator corrected inverted bird corners');

    // Standings should now show Wala Challenger with 1 win and Meron Champion with 0 wins
    $standingsAfter = $this->service->calculateStandings($this->derby->id);
    $meronAfter = collect($standingsAfter)->firstWhere('entry_id', $this->entryLeft->id);
    $walaAfter = collect($standingsAfter)->firstWhere('entry_id', $this->entryRight->id);

    expect($walaAfter['wins'])->toBe(1);
    expect($walaAfter['points'])->toBe(1.0);
    expect($meronAfter['wins'])->toBe(0);
    expect($meronAfter['points'])->toBe(0.0);
});

test('swapMatchPosition fails when derby is locked', function () {
    $rules = $this->service->getOrCreateRules($this->derby->id);
    $rules->update(['is_locked' => true]);

    expect(fn () => $this->service->swapMatchPosition($this->match->id))
        ->toThrow(InvalidArgumentException::class, 'This derby has been officially finalized and locked.');
});

test('MatchService swapPosition delegates and swaps positions', function () {
    $matchService = app(MatchService::class);
    $matchService->swapPosition($this->match->id);

    expect($this->matchDetailLeft->fresh()->position)->toBe('RIGHT');
    expect($this->matchDetailRight->fresh()->position)->toBe('LEFT');
});

test('volt scoring dashboard executes swap position action', function () {
    Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->set('selectedMatchId', $this->match->id)
        ->call('executeSwapPosition')
        ->assertDispatched('match-result-updated');

    expect($this->matchDetailLeft->fresh()->position)->toBe('RIGHT');
    expect($this->matchDetailRight->fresh()->position)->toBe('LEFT');
});

test('volt match result modal executes swap position', function () {
    Livewire::test('scoring.match-result-modal')
        ->call('openModal', $this->match->id)
        ->assertSet('leftEntryName', 'Meron Champion')
        ->assertSet('rightEntryName', 'Wala Challenger')
        ->call('swapPositionModal')
        ->assertDispatched('match-result-updated')
        ->assertSet('leftEntryName', 'Wala Challenger')
        ->assertSet('rightEntryName', 'Meron Champion');

    expect($this->matchDetailLeft->fresh()->position)->toBe('RIGHT');
    expect($this->matchDetailRight->fresh()->position)->toBe('LEFT');
});
