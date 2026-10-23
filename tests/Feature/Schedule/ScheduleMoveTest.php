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

function createMoveHelperEntry($derbyId, $name)
{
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

function createMoveHelperMatch($derbyId, $matchNo, $leftDetailId, $rightDetailId)
{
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

    [$this->entryA, $this->dtlA1, $this->dtlA2] = createMoveHelperEntry($this->derby->id, 'Entry A');
    [$this->entryB, $this->dtlB1, $this->dtlB2] = createMoveHelperEntry($this->derby->id, 'Entry B');
    [$this->entryC, $this->dtlC1, $this->dtlC2] = createMoveHelperEntry($this->derby->id, 'Entry C');
    [$this->entryD, $this->dtlD1, $this->dtlD2] = createMoveHelperEntry($this->derby->id, 'Entry D');

    $this->match1 = createMoveHelperMatch($this->derby->id, 1, $this->dtlA1->id, $this->dtlB1->id); // A vs B
    $this->match2 = createMoveHelperMatch($this->derby->id, 2, $this->dtlC1->id, $this->dtlD1->id); // C vs D
    $this->match3 = createMoveHelperMatch($this->derby->id, 3, $this->dtlA2->id, $this->dtlC2->id); // A vs C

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
        'match_id' => $this->match3->id,
        'start_date' => '2026-08-20',
        'start_time' => '10:30:00',
        'highlight' => null,
    ]);
});

it('moves a fight downward with shift and preserves times', function () {
    $service = app(ScheduleService::class);
    // Move Fight #1 to Fight #3
    // Original: 1 => match1, 2 => match2, 3 => match3
    // Expected: 1 => match2, 2 => match3, 3 => match1
    $service->moveFight($this->schedule->id, 1, 3);

    $updated1 = ScheduleDetail::find($this->detail1->id);
    $updated2 = ScheduleDetail::find($this->detail2->id);
    $updated3 = ScheduleDetail::find($this->detail3->id);

    expect($updated1->match_id)->toBe($this->match2->id)
        ->and($updated1->highlight)->toBe('blue')
        ->and($updated1->fight_number)->toBe(1)
        ->and($updated1->start_time)->toBe('10:00:00');

    expect($updated2->match_id)->toBe($this->match3->id)
        ->and($updated2->fight_number)->toBe(2)
        ->and($updated2->start_time)->toBe('10:15:00');

    expect($updated3->match_id)->toBe($this->match1->id)
        ->and($updated3->fight_number)->toBe(3)
        ->and($updated3->start_time)->toBe('10:30:00');
});

it('moves a fight upward with shift', function () {
    $service = app(ScheduleService::class);
    // Move Fight #3 to Fight #1
    // Original: 1 => match1, 2 => match2, 3 => match3
    // Expected: 1 => match3, 2 => match1, 3 => match2
    $service->moveFight($this->schedule->id, 3, 1);

    $updated1 = ScheduleDetail::find($this->detail1->id);
    $updated2 = ScheduleDetail::find($this->detail2->id);
    $updated3 = ScheduleDetail::find($this->detail3->id);

    expect($updated1->match_id)->toBe($this->match3->id)
        ->and($updated1->fight_number)->toBe(1);

    expect($updated2->match_id)->toBe($this->match1->id)
        ->and($updated2->fight_number)->toBe(2);

    expect($updated3->match_id)->toBe($this->match2->id)
        ->and($updated3->highlight)->toBe('blue')
        ->and($updated3->fight_number)->toBe(3);
});

it('moves a fight directly to vacant slot without shifting when mode is direct', function () {
    // Make detail3 vacant
    $this->detail3->update(['match_id' => null, 'highlight' => null]);

    $service = app(ScheduleService::class);
    // Move Fight #1 to vacant Fight #3 with direct mode
    $service->moveFight($this->schedule->id, 1, 3, 'direct');

    $updated1 = ScheduleDetail::find($this->detail1->id);
    $updated2 = ScheduleDetail::find($this->detail2->id);
    $updated3 = ScheduleDetail::find($this->detail3->id);

    // Detail 1 is now vacant
    expect($updated1->match_id)->toBeNull();
    // Detail 2 remains untouched (match2)
    expect($updated2->match_id)->toBe($this->match2->id);
    // Detail 3 has match1
    expect($updated3->match_id)->toBe($this->match1->id);
});

it('recalculates interval violations after moving fights', function () {
    // Current:
    // Slot 1: match1 (A vs B)
    // Slot 2: match2 (C vs D)
    // Slot 3: match3 (A vs C)
    // Gap for Entry A between slot 1 and slot 3 is (3 - 1) = 2.
    // min_interval is 2, so gap 2 >= 2 => no violation.

    // If we move fight #3 to fight #2:
    // Slot 1: match1 (A vs B)
    // Slot 2: match3 (A vs C)  <-- Entry A fights in 1 and 2! Gap is (2 - 1) = 1 < 2 => violation!
    // Slot 3: match2 (C vs D)
    $service = app(ScheduleService::class);
    $service->moveFight($this->schedule->id, 3, 2);

    $updated2 = ScheduleDetail::find($this->detail2->id);
    expect($updated2->match_id)->toBe($this->match3->id)
        ->and($updated2->highlight)->toBe('red');
});

it('throws an exception when moving a fight to its current position', function () {
    $service = app(ScheduleService::class);
    $service->moveFight($this->schedule->id, 1, 1);
})->throws(\Exception::class, 'Cannot move a fight to its current position.');

it('throws an exception when fight number does not exist', function () {
    $service = app(ScheduleService::class);
    $service->moveFight($this->schedule->id, 1, 999);
})->throws(\Exception::class, 'One or both fight schedule entries were not found.');

it('opens move modal and executes move via Livewire component', function () {
    Livewire::test('schedule.schedule-entries', ['id' => $this->schedule->id])
        ->assertSet('showMoveModal', false)
        ->call('openMoveModal', 1)
        ->assertSet('showMoveModal', true)
        ->assertSet('moveSourceFightNumber', 1)
        ->assertSet('moveTargetFightNumber', null)
        ->set('moveTargetFightNumber', 3)
        ->call('moveFightAction')
        ->assertSet('showMoveModal', false)
        ->assertSet('moveSourceFightNumber', null)
        ->assertSet('moveTargetFightNumber', null);

    $updated1 = ScheduleDetail::find($this->detail1->id);
    $updated2 = ScheduleDetail::find($this->detail2->id);
    $updated3 = ScheduleDetail::find($this->detail3->id);

    expect($updated1->match_id)->toBe($this->match2->id)
        ->and($updated2->match_id)->toBe($this->match3->id)
        ->and($updated3->match_id)->toBe($this->match1->id);
});
