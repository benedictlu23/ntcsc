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

it('formats individual schedule data grouped by entry name and sorted by fight number', function () {
    // Create Entry B
    $entryB = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'BON-BON 357 GF',
        'owner'      => 'Owner B',
        'created_by' => $this->user->id,
    ]);
    $dtlB1 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => '2100', 'wing_band' => '1332396']);
    $dtlB2 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => '1965', 'wing_band' => '1332433']);
    $dtlB3 = EntryDetail::create(['entry_id' => $entryB->id, 'weight' => '2150', 'wing_band' => '1337955']);

    // Create Entry A (alphabetically before B)
    $entryA = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'ALAIA & SKYLER',
        'owner'      => 'Owner A',
        'created_by' => $this->user->id,
    ]);
    $dtlA1 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => '1740', 'wing_band' => '177554']);
    $dtlA2 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => '1865', 'wing_band' => '177206']);
    $dtlA3 = EntryDetail::create(['entry_id' => $entryA->id, 'weight' => '1925', 'wing_band' => '177440']);

    // Create Matches and schedule details
    // Match 1: Fight 42 with dtlA3
    $match1 = MatchUp::create(['match_number' => 1, 'derby_id' => $this->derby->id, 'status' => 'MATCHED']);
    MatchDetail::create(['match_id' => $match1->id, 'entry_dtl_id' => $dtlA3->id, 'position' => 'LEFT']);
    ScheduleDetail::create([
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $match1->id,
        'fight_number' => 42,
        'start_date'   => '2026-08-20',
        'start_time'   => '10:00:00',
    ]);

    // Match 2: Fight 21 with dtlA1 and dtlB1
    $match2 = MatchUp::create(['match_number' => 2, 'derby_id' => $this->derby->id, 'status' => 'MATCHED']);
    MatchDetail::create(['match_id' => $match2->id, 'entry_dtl_id' => $dtlA1->id, 'position' => 'LEFT']);
    MatchDetail::create(['match_id' => $match2->id, 'entry_dtl_id' => $dtlB1->id, 'position' => 'RIGHT']);
    ScheduleDetail::create([
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $match2->id,
        'fight_number' => 21,
        'start_date'   => '2026-08-20',
        'start_time'   => '10:30:00',
    ]);

    // Match 3: Fight 31 with dtlA2
    $match3 = MatchUp::create(['match_number' => 3, 'derby_id' => $this->derby->id, 'status' => 'MATCHED']);
    MatchDetail::create(['match_id' => $match3->id, 'entry_dtl_id' => $dtlA2->id, 'position' => 'LEFT']);
    ScheduleDetail::create([
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $match3->id,
        'fight_number' => 31,
        'start_date'   => '2026-08-20',
        'start_time'   => '11:00:00',
    ]);

    $service = app(ScheduleService::class);
    $data = $service->getIndividualScheduleData($this->schedule->id);

    expect($data['entries'])->toHaveCount(2);

    // Entry A should be first (alphabetical)
    $firstEntry = $data['entries'][0];
    expect($firstEntry['entry_name'])->toBe('ALAIA & SKYLER');
    expect($firstEntry['cocks'])->toHaveCount(3);
    // Cocks should be sorted by fight number: 21, 31, 42
    expect($firstEntry['cocks'][0]['fight_number'])->toBe(21);
    expect($firstEntry['cocks'][0]['weight'])->toBe('1740');
    expect($firstEntry['cocks'][0]['wing_band'])->toBe('177554');

    expect($firstEntry['cocks'][1]['fight_number'])->toBe(31);
    expect($firstEntry['cocks'][1]['weight'])->toBe('1865');
    expect($firstEntry['cocks'][1]['wing_band'])->toBe('177206');

    expect($firstEntry['cocks'][2]['fight_number'])->toBe(42);
    expect($firstEntry['cocks'][2]['weight'])->toBe('1925');
    expect($firstEntry['cocks'][2]['wing_band'])->toBe('177440');

    // Entry B should be second
    $secondEntry = $data['entries'][1];
    expect($secondEntry['entry_name'])->toBe('BON-BON 357 GF');
    expect($secondEntry['cocks'])->toHaveCount(3);
    expect($secondEntry['cocks'][0]['fight_number'])->toBe(21);
    expect($secondEntry['cocks'][0]['weight'])->toBe('2100');
    expect($secondEntry['cocks'][0]['wing_band'])->toBe('1332396');

    // Render the view with $data
    $renderedView = view('pdf.individual-schedule', $data)->render();
    expect($renderedView)->toContain('ALAIA &amp; SKYLER');
    expect($renderedView)->toContain('BON-BON 357 GF');
    expect($renderedView)->toContain('ENTRY NAME');
    expect($renderedView)->toContain('FN');
    expect($renderedView)->toContain('WT.');
    expect($renderedView)->toContain('WB');
    expect($renderedView)->toContain('LB');
    expect($renderedView)->toContain('177554');
    expect($renderedView)->toContain('1332396');
});

it('filters by single entry when entryId is provided', function () {
    $entryA = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'ENTRY ONE',
        'owner'      => 'Owner ONE',
        'created_by' => $this->user->id,
    ]);
    EntryDetail::create(['entry_id' => $entryA->id, 'weight' => '1800', 'wing_band' => 'WB1']);

    $entryB = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'ENTRY TWO',
        'owner'      => 'Owner TWO',
        'created_by' => $this->user->id,
    ]);
    EntryDetail::create(['entry_id' => $entryB->id, 'weight' => '1900', 'wing_band' => 'WB2']);

    $service = app(ScheduleService::class);
    $data = $service->getIndividualScheduleData($this->schedule->id, $entryA->id);

    expect($data['entries'])->toHaveCount(1);
    expect($data['entries'][0]['entry_name'])->toBe('ENTRY ONE');
});
