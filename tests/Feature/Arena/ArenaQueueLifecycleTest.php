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
use App\Models\Scoring\DerbyScoringRule;
use App\Models\User;
use App\Services\Arena\ArenaQueueService;
use App\Services\Scoring\DerbyScoringService;
use InvalidArgumentException;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference'   => 'DBY-LIFECYCLE-01',
        'title'       => 'Arena Queue Lifecycle Derby',
        'description' => 'Testing Jump-off queue lifecycle',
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

    $this->schedule = Schedule::create([
        'reference'     => 'SCH-LIFECYCLE-01',
        'derby_id'      => $this->derby->id,
        'schedule_date' => now()->toDateString(),
        'schedule_time' => '10:00:00',
        'game_per_hour' => 10,
        'min_interval'  => 5,
        'status'        => 'OPEN',
    ]);

    // Create 4 entries
    $this->entries = [];
    for ($i = 1; $i <= 4; $i++) {
        $entry = Entry::create([
            'derby_id'   => $this->derby->id,
            'entry_name' => "Team Farm {$i}",
            'owner'      => "Owner {$i}",
            'created_by' => $this->user->id,
            'status'     => 'ACTIVE',
        ]);
        $detail = EntryDetail::create([
            'entry_id'  => $entry->id,
            'weight'    => (string) (2000 + ($i * 10)),
            'wing_band' => "WB-0{$i}",
            'category'  => 'COCK',
        ]);
        $this->entries[$i] = ['entry' => $entry, 'detail' => $detail];
    }

    // Helper to create scheduled fights
    $this->createFight = function (int $fightNumber, int $leftIdx, int $rightIdx) {
        $match = MatchUp::create([
            'match_number' => $fightNumber,
            'derby_id'     => $this->derby->id,
            'status'       => 'MATCHED',
        ]);
        MatchDetail::create([
            'match_id'     => $match->id,
            'entry_dtl_id' => $this->entries[$leftIdx]['detail']->id,
            'position'     => 'LEFT',
        ]);
        MatchDetail::create([
            'match_id'     => $match->id,
            'entry_dtl_id' => $this->entries[$rightIdx]['detail']->id,
            'position'     => 'RIGHT',
        ]);

        return ScheduleDetail::create([
            'fight_number' => $fightNumber,
            'schedule_id'  => $this->schedule->id,
            'match_id'     => $match->id,
            'start_date'   => now()->toDateString(),
            'start_time'   => '10:00:00',
        ]);
    };

    // Fight #1, Fight #2, Fight #15
    $this->fight1 = ($this->createFight)(1, 1, 2);
    $this->fight2 = ($this->createFight)(2, 3, 4);
    $this->fight15 = ($this->createFight)(15, 1, 3);

    $this->arenaService = app(ArenaQueueService::class);
    $this->scoringService = app(DerbyScoringService::class);
});

test('operator can pause current fight and record reason', function () {
    $state = $this->arenaService->pauseFight(
        $this->derby->id,
        $this->fight2->id,
        'Rooster #2 injured foot in transit box',
        $this->user->id
    );

    expect($state->isPaused())->toBeTrue()
        ->and($state->paused_schedule_detail_id)->toBe($this->fight2->id)
        ->and($state->active_schedule_detail_id)->toBe($this->fight2->id)
        ->and($state->pause_reason)->toBe('Rooster #2 injured foot in transit box')
        ->and($state->active_jump_off_id)->toBeNull();

    $arenaData = $this->scoringService->getPublicArenaData($this->derby->id);
    expect($arenaData['arena_state']['is_paused'])->toBeTrue()
        ->and($arenaData['arena_state']['pause_reason'])->toBe('Rooster #2 injured foot in transit box');
});

test('operator cannot pause a fight with empty reason or on finalized derby', function () {
    expect(fn () => $this->arenaService->pauseFight($this->derby->id, $this->fight2->id, '   '))
        ->toThrow(InvalidArgumentException::class, 'A documented reason is required');

    $this->derby->update(['status' => 'CLOSED']);
    expect(fn () => $this->arenaService->pauseFight($this->derby->id, $this->fight2->id, 'Reason'))
        ->toThrow(InvalidArgumentException::class, 'This derby has been finalized');
});

test('getEligibleJumpOffFights lists unconfirmed upcoming fights and excludes the paused fight', function () {
    $this->arenaService->pauseFight($this->derby->id, $this->fight2->id, 'Temporary pause');

    $eligible = $this->arenaService->getEligibleJumpOffFights($this->derby->id);

    $fightNumbers = $eligible->pluck('fight_number')->toArray();
    expect($fightNumbers)->toContain(1)
        ->and($fightNumbers)->toContain(15)
        ->and($fightNumbers)->not->toContain(2); // Paused fight must be excluded
});

test('complete jump-off lifecycle: pause Fight 2, activate Jump-Off Fight 15, confirm Fight 15, auto-restore Fight 2, resume Fight 2', function () {
    // Confirm Fight 1 first as normal sequential play prior to pausing Fight 2
    $r1 = $this->scoringService->recordResult($this->fight1->match_id, ['winning_position' => 'LEFT'], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    // 1. Pause Fight #2
    $this->arenaService->pauseFight(
        $this->derby->id,
        $this->fight2->id,
        'Gaffing delay on Fight 2',
        $this->user->id
    );

    // 2. Activate Jump-Off with Fight #15
    $stateAfterJumpOff = $this->arenaService->activateJumpOff(
        $this->derby->id,
        $this->fight15->id,
        'Fight 15 ready on pit deck',
        $this->user->id
    );

    expect($stateAfterJumpOff->isJumpOffActive())->toBeTrue()
        ->and($stateAfterJumpOff->active_schedule_detail_id)->toBe($this->fight15->id)
        ->and($stateAfterJumpOff->paused_schedule_detail_id)->toBe($this->fight2->id)
        ->and($stateAfterJumpOff->active_jump_off_id)->not->toBeNull();

    // 3. Verify public arena data shows Fight 15 as current, with jump-off metadata, and Fight 2 as paused waiting
    $arenaData = $this->scoringService->getPublicArenaData($this->derby->id);
    expect($arenaData['current_fight']['fight_number'])->toBe(15)
        ->and($arenaData['next_fight']['fight_number'])->toBe(2) // Paused fight shown on-deck
        ->and($arenaData['arena_state']['is_jump_off'])->toBeTrue()
        ->and($arenaData['arena_state']['paused_fight']['fight_number'])->toBe(2)
        ->and($arenaData['arena_state']['jump_off_reason'])->toBe('Fight 15 ready on pit deck');

    // 4. Record and Confirm Result of Fight #15
    $this->scoringService->recordResult(
        $this->fight15->match_id,
        [
            'derby_id'         => $this->derby->id,
            'winning_position' => 'LEFT',
        ],
        $this->user->id
    );

    $res15 = $this->fight15->match->fresh()->result;
    $this->scoringService->confirmResult($res15->id, $this->user->id);

    // 5. Verify Jump-Off override was marked COMPLETED and Fight #2 was AUTOMATICALLY restored!
    $override = ArenaQueueOverride::find($stateAfterJumpOff->active_jump_off_id);
    expect($override->isCompleted())->toBeTrue()
        ->and($override->completed_at)->not->toBeNull();

    $stateAfterConfirm = $this->arenaService->getArenaState($this->derby->id);
    expect($stateAfterConfirm->operational_status)->toBe('READY_TO_RESUME')
        ->and($stateAfterConfirm->active_schedule_detail_id)->toBe($this->fight2->id)
        ->and($stateAfterConfirm->active_jump_off_id)->toBeNull();

    // 6. Verify public arena data now presents Fight #2 ready to resume
    $restoredArenaData = $this->scoringService->getPublicArenaData($this->derby->id);
    expect($restoredArenaData['current_fight']['fight_number'])->toBe(2)
        ->and($restoredArenaData['arena_state']['is_ready_to_resume'])->toBeTrue();

    // 7. Operator explicitly resumes physical fight in the pit
    $stateResumed = $this->arenaService->resumeFight($this->derby->id, $this->user->id);
    expect($stateResumed->isSequentialActive())->toBeTrue()
        ->and($stateResumed->active_schedule_detail_id)->toBe($this->fight2->id)
        ->and($stateResumed->paused_schedule_detail_id)->toBeNull();

    $finalArenaData = $this->scoringService->getPublicArenaData($this->derby->id);
    expect($finalArenaData['current_fight']['fight_number'])->toBe(2)
        ->and($finalArenaData['arena_state']['operational_status'])->toBe('SEQUENTIAL_ACTIVE');
});

test('operator can cancel an unstarted jump-off operation and return to paused fight', function () {
    $this->arenaService->pauseFight($this->derby->id, $this->fight2->id, 'Temporary pause');
    $this->arenaService->activateJumpOff($this->derby->id, $this->fight15->id, 'Promote fight 15');

    $state = $this->arenaService->cancelJumpOff(
        $this->derby->id,
        'Fight 15 rooster also not ready',
        $this->user->id
    );

    expect($state->isPaused())->toBeTrue()
        ->and($state->active_schedule_detail_id)->toBe($this->fight2->id)
        ->and($state->active_jump_off_id)->toBeNull();

    $override = ArenaQueueOverride::where('jump_off_schedule_detail_id', $this->fight15->id)->first();
    expect($override->isCancelled())->toBeTrue()
        ->and($override->cancellation_reason)->toBe('Fight 15 rooster also not ready');
});

test('cannot activate a jump-off if another jump-off is already active', function () {
    $this->arenaService->pauseFight($this->derby->id, $this->fight2->id, 'Temporary pause');
    $this->arenaService->activateJumpOff($this->derby->id, $this->fight15->id, 'Promote fight 15');

    expect(fn () => $this->arenaService->activateJumpOff($this->derby->id, $this->fight1->id, 'Promote fight 1'))
        ->toThrow(InvalidArgumentException::class, 'A Jump-Off fight is already active');
});

test('cannot cancel a jump-off if fight has already been officially confirmed', function () {
    // Confirm Fight 1 first as normal sequential play prior to pausing Fight 2
    $r1 = $this->scoringService->recordResult($this->fight1->match_id, ['winning_position' => 'LEFT'], $this->user->id);
    $this->scoringService->confirmResult($r1->id, $this->user->id);

    $this->arenaService->pauseFight($this->derby->id, $this->fight2->id, 'Temporary pause');
    $this->arenaService->activateJumpOff($this->derby->id, $this->fight15->id, 'Promote fight 15');

    $this->scoringService->recordResult(
        $this->fight15->match_id,
        ['derby_id' => $this->derby->id, 'winning_position' => 'LEFT'],
        $this->user->id
    );
    $res = $this->fight15->match->fresh()->result;
    $this->scoringService->confirmResult($res->id, $this->user->id);

    expect(fn () => $this->arenaService->cancelJumpOff($this->derby->id, 'Attempt cancel after confirm', $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'No active Jump-Off is in progress');
});
