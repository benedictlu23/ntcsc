<?php

use App\Models\Arena\ArenaQueueOverride;
use App\Models\Arena\DerbyArenaState;
use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\Scoring\DerbyResult;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference'   => 'DBY-ARENA-01',
        'title'       => 'Arena Test 4-Cock Derby',
        'description' => 'Test event for Arena Jump-Off and State',
        'schedule'    => now()->addDays(2),
        'status'      => 'OPEN',
        'max_entry'   => 20,
        'created_by'  => $this->user->id,
    ]);

    $this->schedule = Schedule::create([
        'reference'     => 'SCH-ARENA-01',
        'derby_id'      => $this->derby->id,
        'schedule_date' => now()->toDateString(),
        'schedule_time' => '10:00:00',
        'game_per_hour' => 10,
        'min_interval'  => 5,
        'status'        => 'OPEN',
    ]);

    // Create Entry 1 & 2
    $entry1 = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Farm One',
        'owner'      => 'Owner One',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);
    $detail1 = EntryDetail::create([
        'entry_id'  => $entry1->id,
        'weight'    => '2000',
        'wing_band' => 'WB-1',
        'category'  => 'COCK',
    ]);

    $entry2 = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Farm Two',
        'owner'      => 'Owner Two',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);
    $detail2 = EntryDetail::create([
        'entry_id'  => $entry2->id,
        'weight'    => '2050',
        'wing_band' => 'WB-2',
        'category'  => 'COCK',
    ]);

    // Fight #1
    $this->match1 = MatchUp::create([
        'match_number' => 1,
        'derby_id'     => $this->derby->id,
        'status'       => 'MATCHED',
    ]);
    MatchDetail::create([
        'match_id'     => $this->match1->id,
        'entry_dtl_id' => $detail1->id,
        'position'     => 'LEFT',
    ]);
    MatchDetail::create([
        'match_id'     => $this->match1->id,
        'entry_dtl_id' => $detail2->id,
        'position'     => 'RIGHT',
    ]);

    $this->fight1 = ScheduleDetail::create([
        'fight_number' => 1,
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $this->match1->id,
        'start_date'   => now()->toDateString(),
        'start_time'   => '10:00:00',
    ]);

    // Fight #2 (Jump-Off candidate)
    $this->match2 = MatchUp::create([
        'match_number' => 2,
        'derby_id'     => $this->derby->id,
        'status'       => 'MATCHED',
    ]);
    MatchDetail::create([
        'match_id'     => $this->match2->id,
        'entry_dtl_id' => $detail1->id,
        'position'     => 'LEFT',
    ]);
    MatchDetail::create([
        'match_id'     => $this->match2->id,
        'entry_dtl_id' => $detail2->id,
        'position'     => 'RIGHT',
    ]);

    $this->fight2 = ScheduleDetail::create([
        'fight_number' => 2,
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $this->match2->id,
        'start_date'   => now()->toDateString(),
        'start_time'   => '10:15:00',
    ]);
});

test('arena queue override model tracks relationships and status lifecycle', function () {
    $override = ArenaQueueOverride::create([
        'derby_id'                    => $this->derby->id,
        'schedule_id'                 => $this->schedule->id,
        'paused_schedule_detail_id'   => $this->fight1->id,
        'jump_off_schedule_detail_id' => $this->fight2->id,
        'status'                      => 'ACTIVE',
        'pause_reason'                => 'Rooster bleeding in pen',
        'jump_off_reason'             => 'Fight 2 ready early',
        'created_by'                  => $this->user->id,
        'activated_at'                => now(),
    ]);

    expect($override->derby->id)->toBe($this->derby->id)
        ->and($override->schedule->id)->toBe($this->schedule->id)
        ->and($override->pausedFight->id)->toBe($this->fight1->id)
        ->and($override->jumpOffFight->id)->toBe($this->fight2->id)
        ->and($override->creator->id)->toBe($this->user->id)
        ->and($override->isActive())->toBeTrue()
        ->and($override->isCompleted())->toBeFalse()
        ->and($override->isCancelled())->toBeFalse();

    $override->update([
        'status'       => 'COMPLETED',
        'completed_at' => now(),
    ]);

    expect($override->fresh()->isCompleted())->toBeTrue()
        ->and($override->fresh()->isActive())->toBeFalse();
});

test('derby arena state model tracks authoritative ringside state and relationships', function () {
    $override = ArenaQueueOverride::create([
        'derby_id'                    => $this->derby->id,
        'schedule_id'                 => $this->schedule->id,
        'paused_schedule_detail_id'   => $this->fight1->id,
        'jump_off_schedule_detail_id' => $this->fight2->id,
        'status'                      => 'ACTIVE',
        'pause_reason'                => 'Temporary pit delay',
        'created_by'                  => $this->user->id,
        'activated_at'                => now(),
    ]);

    $arenaState = DerbyArenaState::create([
        'derby_id'                  => $this->derby->id,
        'active_schedule_detail_id' => $this->fight2->id,
        'paused_schedule_detail_id' => $this->fight1->id,
        'active_jump_off_id'        => $override->id,
        'operational_status'        => 'JUMP_OFF_ACTIVE',
        'pause_reason'              => 'Temporary pit delay',
        'updated_by'                => $this->user->id,
    ]);

    expect($arenaState->derby->id)->toBe($this->derby->id)
        ->and($arenaState->activeFight->id)->toBe($this->fight2->id)
        ->and($arenaState->pausedFight->id)->toBe($this->fight1->id)
        ->and($arenaState->activeJumpOff->id)->toBe($override->id)
        ->and($arenaState->updater->id)->toBe($this->user->id)
        ->and($arenaState->isJumpOffActive())->toBeTrue()
        ->and($arenaState->isPaused())->toBeFalse()
        ->and($arenaState->isReadyToResume())->toBeFalse()
        ->and($arenaState->isSequentialActive())->toBeFalse();

    // Check inverse relationship from Derby
    expect($this->derby->arenaState->id)->toBe($arenaState->id)
        ->and($this->derby->arenaOverrides)->toHaveCount(1);

    // Check inverse relationships from ScheduleDetail
    expect($this->fight1->pausedOverrides)->toHaveCount(1)
        ->and($this->fight2->jumpOffOverrides)->toHaveCount(1);
});

test('derby results table and model successfully store and retrieve CARRY_OVER outcome', function () {
    $result = DerbyResult::create([
        'derby_id'         => $this->derby->id,
        'match_id'         => $this->match1->id,
        'winning_position' => 'CARRY_OVER',
        'winning_entry_id' => null,
        'status'           => 'CONFIRMED',
        'remarks'          => 'Fight carried over due to curfew',
        'recorded_by'      => $this->user->id,
        'confirmed_by'     => $this->user->id,
        'confirmed_at'     => now(),
    ]);

    expect($result->winning_position)->toBe('CARRY_OVER')
        ->and($result->winning_entry_id)->toBeNull()
        ->and($result->isCarryOver())->toBeTrue()
        ->and($result->isConfirmed())->toBeTrue();
});
