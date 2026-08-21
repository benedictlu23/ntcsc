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
});

function createHelperEntryWithDetail($derbyId, $name, $weight = 2000) {
    $entry = Entry::create([
        'derby_id'   => $derbyId,
        'entry_name' => $name,
        'owner'      => $name . ' Owner',
        'created_by' => auth()->id() ?? 1,
    ]);

    $detail = EntryDetail::create([
        'entry_id'  => $entry->id,
        'weight'    => $weight,
        'wing_band' => 'WB-' . uniqid(),
    ]);

    return [$entry, $detail];
}

function createHelperMatch($derbyId, $matchNo, $leftDetailId, $rightDetailId) {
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

it('autofills schedule respecting minimum interval with zero violations', function () {
    // Create 6 distinct entries, each with 2 birds (total 6 matches)
    [$entryA, $dtlA1] = createHelperEntryWithDetail($this->derby->id, 'Entry A');
    [$entryB, $dtlB1] = createHelperEntryWithDetail($this->derby->id, 'Entry B');
    [$entryC, $dtlC1] = createHelperEntryWithDetail($this->derby->id, 'Entry C');
    [$entryD, $dtlD1] = createHelperEntryWithDetail($this->derby->id, 'Entry D');
    [$entryE, $dtlE1] = createHelperEntryWithDetail($this->derby->id, 'Entry E');
    [$entryF, $dtlF1] = createHelperEntryWithDetail($this->derby->id, 'Entry F');

    $dtlA2 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => 2000, 'wing_band' => 'A2']);
    $dtlB2 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => 2000, 'wing_band' => 'B2']);
    $dtlC2 = EntryDetail::create(['entry_id' => $entryC->id, 'weight' => 2000, 'wing_band' => 'C2']);
    $dtlD2 = EntryDetail::create(['entry_id' => $entryD->id, 'weight' => 2000, 'wing_band' => 'D2']);
    $dtlE2 = EntryDetail::create(['entry_id' => $entryE->id, 'weight' => 2000, 'wing_band' => 'E2']);
    $dtlF2 = EntryDetail::create(['entry_id' => $entryF->id, 'weight' => 2000, 'wing_band' => 'F2']);

    // Match 1: A vs B
    // Match 2: C vs D
    // Match 3: E vs F
    // Match 4: A vs C
    // Match 5: B vs E
    // Match 6: D vs F
    $m1 = createHelperMatch($this->derby->id, 1, $dtlA1->id, $dtlB1->id);
    $m2 = createHelperMatch($this->derby->id, 2, $dtlC1->id, $dtlD1->id);
    $m3 = createHelperMatch($this->derby->id, 3, $dtlE1->id, $dtlF1->id);
    $m4 = createHelperMatch($this->derby->id, 4, $dtlA2->id, $dtlC2->id);
    $m5 = createHelperMatch($this->derby->id, 5, $dtlB2->id, $dtlE2->id);
    $m6 = createHelperMatch($this->derby->id, 6, $dtlD2->id, $dtlF2->id);

    // Initial slots
    for ($i = 1; $i <= 6; $i++) {
        ScheduleDetail::create([
            'schedule_id'  => $this->schedule->id,
            'fight_number' => $i,
            'start_date'   => '2026-08-20',
            'start_time'   => '10:00:00',
        ]);
    }

    $service = app(ScheduleService::class);
    $result = $service->autofillSchedule($this->schedule->id);

    expect($result['total_scheduled'])->toBe(6)
        ->and($result['violations'])->toBe(0);

    $details = ScheduleDetail::where('schedule_id', $this->schedule->id)
        ->orderBy('fight_number', 'asc')
        ->get();

    // Verify all 6 fights have a match assigned and no red highlight
    foreach ($details as $detail) {
        expect($detail->match_id)->not->toBeNull()
            ->and($detail->highlight)->toBeNull();
    }

    // Verify interval condition for every entry: gap >= min_interval (2)
    $lastFightPerEntry = [];
    foreach ($details as $detail) {
        $match = MatchUp::with(['matchLeft.entryDetail', 'matchRight.entryDetail'])->find($detail->match_id);
        $leftEntry = $match->matchLeft->entryDetail->entry_id;
        $rightEntry = $match->matchRight->entryDetail->entry_id;

        if (isset($lastFightPerEntry[$leftEntry])) {
            expect($detail->fight_number - $lastFightPerEntry[$leftEntry])->toBeGreaterThanOrEqual(2);
        }
        if (isset($lastFightPerEntry[$rightEntry])) {
            expect($detail->fight_number - $lastFightPerEntry[$rightEntry])->toBeGreaterThanOrEqual(2);
        }

        $lastFightPerEntry[$leftEntry] = $detail->fight_number;
        $lastFightPerEntry[$rightEntry] = $detail->fight_number;
    }
});

it('force-fills and highlights fights in red when interval cannot be satisfied', function () {
    // Only 2 entries playing against each other in 3 consecutive matches
    // Min interval = 3. Collision is guaranteed for fights 2 and 3.
    $this->schedule->update(['min_interval' => 3]);

    [$entryA, $dtlA1] = createHelperEntryWithDetail($this->derby->id, 'Entry A');
    [$entryB, $dtlB1] = createHelperEntryWithDetail($this->derby->id, 'Entry B');

    $dtlA2 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => 2000, 'wing_band' => 'A2']);
    $dtlB2 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => 2000, 'wing_band' => 'B2']);
    $dtlA3 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => 2000, 'wing_band' => 'A3']);
    $dtlB3 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => 2000, 'wing_band' => 'B3']);

    createHelperMatch($this->derby->id, 1, $dtlA1->id, $dtlB1->id);
    createHelperMatch($this->derby->id, 2, $dtlA2->id, $dtlB2->id);
    createHelperMatch($this->derby->id, 3, $dtlA3->id, $dtlB3->id);

    $service = app(ScheduleService::class);
    $result = $service->autofillSchedule($this->schedule->id);

    expect($result['total_scheduled'])->toBe(3)
        ->and($result['violations'])->toBe(2);

    $details = ScheduleDetail::where('schedule_id', $this->schedule->id)
        ->orderBy('fight_number', 'asc')
        ->get();

    // Fight 1 is valid (no prior fight for entries)
    expect($details[0]->highlight)->toBeNull();

    // Fight 2 and 3 must be force-filled and highlighted in red
    expect($details[1]->highlight)->toBe('red')
        ->and($details[2]->highlight)->toBe('red');
});

it('prioritizes valid matches over violating matches whenever available', function () {
    // Entries A, B, C, D
    // min_interval = 2
    // Fight 1: A vs B
    // At Fight 2:
    // Candidate 1: A vs B (violates: gap 1 < 2)
    // Candidate 2: C vs D (valid: no prior fights)
    // Algorithm MUST pick C vs D for Fight 2 without violation
    [$entryA, $dtlA1] = createHelperEntryWithDetail($this->derby->id, 'Entry A');
    [$entryB, $dtlB1] = createHelperEntryWithDetail($this->derby->id, 'Entry B');
    [$entryC, $dtlC1] = createHelperEntryWithDetail($this->derby->id, 'Entry C');
    [$entryD, $dtlD1] = createHelperEntryWithDetail($this->derby->id, 'Entry D');

    $dtlA2 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => 2000, 'wing_band' => 'A2']);
    $dtlB2 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => 2000, 'wing_band' => 'B2']);

    $m1 = createHelperMatch($this->derby->id, 1, $dtlA1->id, $dtlB1->id);
    $m2 = createHelperMatch($this->derby->id, 2, $dtlA2->id, $dtlB2->id);
    $m3 = createHelperMatch($this->derby->id, 3, $dtlC1->id, $dtlD1->id);

    $service = app(ScheduleService::class);
    $result = $service->autofillSchedule($this->schedule->id);

    $details = ScheduleDetail::where('schedule_id', $this->schedule->id)
        ->orderBy('fight_number', 'asc')
        ->get();

    // Fight 2 should be C vs D (m3) with no violation
    expect($details[1]->match_id)->toBe($m3->id)
        ->and($details[1]->highlight)->toBeNull();
});

it('executes autofill via Livewire schedule-entries component', function () {
    [$entryA, $dtlA1] = createHelperEntryWithDetail($this->derby->id, 'Entry A');
    [$entryB, $dtlB1] = createHelperEntryWithDetail($this->derby->id, 'Entry B');

    createHelperMatch($this->derby->id, 1, $dtlA1->id, $dtlB1->id);

    Livewire::test('schedule.schedule-entries', ['id' => $this->schedule->id])
        ->call('autofillScheduleAction')
        ->assertHasNoErrors();

    $detail = ScheduleDetail::where('schedule_id', $this->schedule->id)
        ->where('fight_number', 1)
        ->first();

    expect($detail)->not->toBeNull()
        ->and($detail->match_id)->not->toBeNull();
});

it('throws exception when no matched fights exist for the derby', function () {
    $service = app(ScheduleService::class);
    $service->autofillSchedule($this->schedule->id);
})->throws(\Exception::class, 'No matched fights found for this derby. Please pair entries in Match Lineup first.');
