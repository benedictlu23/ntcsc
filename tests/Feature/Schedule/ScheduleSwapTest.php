<?php

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\User;
use App\Services\Schedule\ScheduleService;
use Livewire\Livewire;

function createSwapHelperEntry($derbyId, $name) {
    $entry = Entry::create([
        'derby_id'   => $derbyId,
        'entry_name' => $name,
        'owner'      => $name . ' Owner',
        'created_by' => auth()->id() ?? 1,
    ]);

    $detail1 = EntryDetail::create([
        'entry_id'  => $entry->id,
        'weight'    => 2000,
        'wing_band' => 'WB-' . uniqid(),
    ]);

    $detail2 = EntryDetail::create([
        'entry_id'  => $entry->id,
        'weight'    => 2000,
        'wing_band' => 'WB-' . uniqid(),
    ]);

    return [$entry, $detail1, $detail2];
}

function createSwapHelperMatch($derbyId, $matchNo, $leftDetailId, $rightDetailId) {
    $match = MatchUp::create([
        'match_number' => $matchNo,
        'derby_id'     => $derbyId,
        'status'       => 'MATCHED',
    ]);

    MatchDetail::create([
        'match_id'     => $match->id,
        'entry_dtl_id' => $leftDetailId,
        'position'     => 'LEFT',
    ]);

    MatchDetail::create([
        'match_id'     => $match->id,
        'entry_dtl_id' => $rightDetailId,
        'position'     => 'RIGHT',
    ]);

    return $match;
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference' => 'DRB-' . uniqid(),
        'title' => 'Test Championship Derby',
        'status' => 'OPEN',
        'max_entry' => 5,
    ]);

    $this->schedule = Schedule::create([
        'reference' => 'SCH-' . uniqid(),
        'derby_id' => $this->derby->id,
        'schedule_date' => '2026-08-20',
        'schedule_time' => '10:00:00',
        'game_per_hour' => 4,
        'min_interval' => 2,
        'status' => 'OPEN',
    ]);

    [$this->entryA, $this->dtlA1, $this->dtlA2] = createSwapHelperEntry($this->derby->id, 'Entry A');
    [$this->entryB, $this->dtlB1, $this->dtlB2] = createSwapHelperEntry($this->derby->id, 'Entry B');
    [$this->entryC, $this->dtlC1, $this->dtlC2] = createSwapHelperEntry($this->derby->id, 'Entry C');
    [$this->entryD, $this->dtlD1, $this->dtlD2] = createSwapHelperEntry($this->derby->id, 'Entry D');

    $this->match1 = createSwapHelperMatch($this->derby->id, 1, $this->dtlA1->id, $this->dtlB1->id); // A vs B
    $this->match2 = createSwapHelperMatch($this->derby->id, 2, $this->dtlC1->id, $this->dtlD1->id); // C vs D
    $this->match3 = createSwapHelperMatch($this->derby->id, 3, $this->dtlA2->id, $this->dtlC2->id); // A vs C

    $this->detail1 = ScheduleDetail::create([
        'schedule_id' => $this->schedule->id,
        'fight_number' => 1,
        'match_id' => $this->match1->id,
        'start_date' => '2026-08-20',
        'start_time' => '10:00:00',
        'highlight' => null,
    ]);

    $this->detail2 = ScheduleDetail::create([
        'schedule_id' => $this->schedule->id,
        'fight_number' => 2,
        'match_id' => $this->match2->id,
        'start_date' => '2026-08-20',
        'start_time' => '10:15:00',
        'highlight' => 'blue',
    ]);

    $this->detail3 = ScheduleDetail::create([
        'schedule_id' => $this->schedule->id,
        'fight_number' => 3,
        'match_id' => null,
        'start_date' => '2026-08-20',
        'start_time' => '10:30:00',
        'highlight' => null,
    ]);
});

it('swaps matches between two scheduled fights and preserves custom highlight if valid', function () {
    $service = app(ScheduleService::class);
    $service->swapFights($this->schedule->id, 1, 2);

    $updated1 = ScheduleDetail::find($this->detail1->id);
    $updated2 = ScheduleDetail::find($this->detail2->id);

    expect($updated1->match_id)->toBe($this->match2->id)
        ->and($updated1->highlight)->toBe('blue')
        ->and($updated1->fight_number)->toBe(1)
        ->and($updated1->start_time)->toBe('10:00:00');

    expect($updated2->match_id)->toBe($this->match1->id)
        ->and($updated2->highlight)->toBeNull()
        ->and($updated2->fight_number)->toBe(2)
        ->and($updated2->start_time)->toBe('10:15:00');
});

it('swaps a scheduled fight with an empty fight slot', function () {
    $service = app(ScheduleService::class);
    $service->swapFights($this->schedule->id, 1, 3);

    $updated1 = ScheduleDetail::find($this->detail1->id);
    $updated3 = ScheduleDetail::find($this->detail3->id);

    expect($updated1->match_id)->toBeNull()
        ->and($updated1->highlight)->toBeNull()
        ->and($updated1->fight_number)->toBe(1);

    expect($updated3->match_id)->toBe($this->match1->id)
        ->and($updated3->fight_number)->toBe(3);
});

it('dynamically marks interval violation in red when swap causes a conflict', function () {
    // Fight 1: Match 1 (A vs B)
    // Fight 2: Match 2 (C vs D)
    // Put Match 3 (A vs C) into Fight 3 (min_interval = 2).
    // Fight 1 (A) to Fight 3 (A) -> gap = 2 (valid).
    // Fight 2 (C) to Fight 3 (C) -> gap = 1 < 2 (VIOLATION on Fight 3!).
    $service = app(ScheduleService::class);
    $this->detail3->update(['match_id' => $this->match3->id]);
    $service->recalculateIntervalViolations($this->schedule->id);

    $detail3 = ScheduleDetail::find($this->detail3->id);
    expect($detail3->highlight)->toBe('red');

    // Now swap Fight 1 (Match 1: A vs B) and Fight 2 (Match 2: C vs D).
    // Now:
    // Fight 1: C vs D (C is at Fight 1)
    // Fight 2: A vs B (A is at Fight 2)
    // Fight 3: A vs C (A is at Fight 3 -> gap 3 - 2 = 1 < 2 -> VIOLATION on Fight 3 due to Entry A!)
    // Fight 3 remains red.
    $service->swapFights($this->schedule->id, 1, 2);
    $detail3AfterSwap = ScheduleDetail::find($this->detail3->id);
    expect($detail3AfterSwap->highlight)->toBe('red');
});

it('clears red highlight when swap resolves an interval violation', function () {
    // Put Match 3 (A vs C) into Fight 2 -> collision with Fight 1 (A vs B): gap 2 - 1 = 1 < 2 -> Fight 2 turns RED!
    // Put Match 2 (C vs D) into Fight 3 -> collision with Fight 2 (A vs C): gap 3 - 2 = 1 < 2 -> Fight 3 turns RED!
    $this->detail2->update(['match_id' => $this->match3->id, 'highlight' => null]);
    $this->detail3->update(['match_id' => $this->match2->id, 'highlight' => null]);
    $service = app(ScheduleService::class);
    $service->recalculateIntervalViolations($this->schedule->id);

    expect(ScheduleDetail::find($this->detail2->id)->highlight)->toBe('red');

    // Now swap Fight 2 (A vs C) with Fight 3 (C vs D)
    // Now Fight 2: C vs D (C first fight -> no violation)
    // Fight 3: A vs C (A gap from 1 is 3 - 1 = 2 >= 2; C gap from 2 is 3 - 2 = 1 < 2 -> Fight 3 is red, but Fight 2 is cleared!)
    $service->swapFights($this->schedule->id, 2, 3);

    $updated2 = ScheduleDetail::find($this->detail2->id);
    expect($updated2->highlight)->toBeNull();
});

it('marks red highlight on manual fight number entry when interval is violated', function () {
    // Fight 1 has Match 1 (A vs B).
    // If we manually insert Match 3 (A vs C) into Fight 2:
    // Gap for Entry A is 2 - 1 = 1 < 2 -> must be highlighted red!
    $service = app(ScheduleService::class);
    $service->addToSchedule([
        'schedule_id'  => $this->schedule->id,
        'fight_number' => 2,
        'match_id'     => $this->match3->id,
    ]);

    $updated2 = ScheduleDetail::find($this->detail2->id);
    expect($updated2->match_id)->toBe($this->match3->id)
        ->and($updated2->highlight)->toBe('red');
});

it('throws an exception when swapping a fight with itself', function () {
    $service = app(ScheduleService::class);
    $service->swapFights($this->schedule->id, 1, 1);
})->throws(\Exception::class, 'Cannot swap a fight with itself.');

it('throws an exception when fight number does not exist', function () {
    $service = app(ScheduleService::class);
    $service->swapFights($this->schedule->id, 1, 999);
})->throws(\Exception::class, 'One or both fight schedule entries were not found.');

it('opens swap modal and executes swap via Livewire component', function () {
    Livewire::test('schedule.schedule-entries', ['id' => $this->schedule->id])
        ->assertSet('showSwapModal', false)
        ->call('openSwapModal', 1)
        ->assertSet('showSwapModal', true)
        ->assertSet('sourceFightNumber', 1)
        ->assertSet('targetFightNumber', null)
        ->set('targetFightNumber', 2)
        ->call('swapFightsAction')
        ->assertSet('showSwapModal', false)
        ->assertSet('sourceFightNumber', null)
        ->assertSet('targetFightNumber', null);

    $updated1 = ScheduleDetail::find($this->detail1->id);
    $updated2 = ScheduleDetail::find($this->detail2->id);

    expect($updated1->match_id)->toBe($this->match2->id)
        ->and($updated2->match_id)->toBe($this->match1->id);
});
