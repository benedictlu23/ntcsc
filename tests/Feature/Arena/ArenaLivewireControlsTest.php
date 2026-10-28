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
use App\Models\Scoring\DerbyScoringRule;
use App\Models\User;
use App\Services\Arena\ArenaQueueService;
use App\Services\Scoring\DerbyScoringService;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference'   => 'DBY-LIVEWIRE-01',
        'title'       => 'Livewire Arena Controls Derby',
        'description' => 'Testing Livewire arena controls',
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
        'reference'     => 'SCH-LIVEWIRE-01',
        'derby_id'      => $this->derby->id,
        'schedule_date' => now()->toDateString(),
        'schedule_time' => '10:00:00',
        'game_per_hour' => 10,
        'min_interval'  => 5,
        'status'        => 'OPEN',
    ]);

    // Create 8 entries
    $this->entries = [];
    for ($i = 1; $i <= 8; $i++) {
        $entry = Entry::create([
            'derby_id'   => $this->derby->id,
            'entry_name' => "Livewire Farm {$i}",
            'owner'      => "Owner {$i}",
            'created_by' => $this->user->id,
            'status'     => 'ACTIVE',
        ]);

        $detail = EntryDetail::create([
            'entry_id'  => $entry->id,
            'weight'    => 2000 + ($i * 50),
            'wing_band' => "LW-WB-{$i}",
            'category'  => 'COCK',
        ]);

        $this->entries[] = ['entry' => $entry, 'detail' => $detail];
    }

    // Fight 1: Entry 1 vs Entry 2
    $this->match1 = MatchUp::create([
        'derby_id'     => $this->derby->id,
        'match_number' => 1,
        'status'       => 'MATCHED',
    ]);

    MatchDetail::create([
        'match_id'        => $this->match1->id,
        'entry_dtl_id' => $this->entries[0]['detail']->id,
        'position'        => 'LEFT',
    ]);

    MatchDetail::create([
        'match_id'        => $this->match1->id,
        'entry_dtl_id' => $this->entries[1]['detail']->id,
        'position'        => 'RIGHT',
    ]);

    $this->fight1 = ScheduleDetail::create([
        'fight_number' => 1,
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $this->match1->id,
        'start_date'   => now()->toDateString(),
        'start_time'   => '10:00:00',
    ]);

    // Fight 2: Entry 3 vs Entry 4
    $this->match2 = MatchUp::create([
        'derby_id'     => $this->derby->id,
        'match_number' => 2,
        'status'       => 'MATCHED',
    ]);

    MatchDetail::create([
        'match_id'        => $this->match2->id,
        'entry_dtl_id' => $this->entries[2]['detail']->id,
        'position'        => 'LEFT',
    ]);

    MatchDetail::create([
        'match_id'        => $this->match2->id,
        'entry_dtl_id' => $this->entries[3]['detail']->id,
        'position'        => 'RIGHT',
    ]);

    $this->fight2 = ScheduleDetail::create([
        'fight_number' => 2,
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $this->match2->id,
        'start_date'   => now()->toDateString(),
        'start_time'   => '10:15:00',
    ]);

    // Fight 3: Entry 5 vs Entry 6
    $this->match3 = MatchUp::create([
        'derby_id'     => $this->derby->id,
        'match_number' => 3,
        'status'       => 'MATCHED',
    ]);

    MatchDetail::create([
        'match_id'     => $this->match3->id,
        'entry_dtl_id' => $this->entries[4]['detail']->id,
        'position'     => 'LEFT',
    ]);

    MatchDetail::create([
        'match_id'     => $this->match3->id,
        'entry_dtl_id' => $this->entries[5]['detail']->id,
        'position'     => 'RIGHT',
    ]);

    $this->fight3 = ScheduleDetail::create([
        'fight_number' => 3,
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $this->match3->id,
        'start_date'   => now()->toDateString(),
        'start_time'   => '10:30:00',
    ]);

    // Fight 4: Entry 7 vs Entry 8
    $this->match4 = MatchUp::create([
        'derby_id'     => $this->derby->id,
        'match_number' => 4,
        'status'       => 'MATCHED',
    ]);

    MatchDetail::create([
        'match_id'     => $this->match4->id,
        'entry_dtl_id' => $this->entries[6]['detail']->id,
        'position'     => 'LEFT',
    ]);

    MatchDetail::create([
        'match_id'     => $this->match4->id,
        'entry_dtl_id' => $this->entries[7]['detail']->id,
        'position'     => 'RIGHT',
    ]);

    $this->fight4 = ScheduleDetail::create([
        'fight_number' => 4,
        'schedule_id'  => $this->schedule->id,
        'match_id'     => $this->match4->id,
        'start_date'   => now()->toDateString(),
        'start_time'   => '10:45:00',
    ]);
});

test('scoring dashboard renders sequential active arena status bar by default', function () {
    Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->assertSee('Arena Operating: Normal Sequential Play')
        ->assertSee('Pause');
});

test('scoring dashboard can open pause modal and pause a fight', function () {
    Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->call('openPauseModal', $this->fight1->id)
        ->assertSet('showPauseModal', true)
        ->assertSet('pauseFightId', $this->fight1->id)
        ->set('pauseReason', 'Cock injured wing during inspection')
        ->call('executePauseFight')
        ->assertDispatched('arena-state-updated')
        ->assertSet('showPauseModal', false)
        ->assertSee('ARENA PAUSED')
        ->assertSee('Fight #1 on hold')
        ->assertSee('Cock injured wing during inspection')
        ->assertSee('Activate Jump-Off')
        ->assertSee('Resume Fight');

    $state = DerbyArenaState::where('derby_id', $this->derby->id)->first();
    expect($state)->not->toBeNull();
    expect($state->operational_status)->toBe('PAUSED');
    expect($state->paused_schedule_detail_id)->toBe($this->fight1->id);
});

test('scoring dashboard can activate jump-off fight from eligible list', function () {
    // First pause fight 1
    $service = app(ArenaQueueService::class);
    $service->pauseFight($this->derby->id, $this->fight1->id, 'Need quick prep', $this->user->id);

    Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->call('openJumpOffModal')
        ->assertSet('showJumpOffModal', true)
        ->set('jumpOffFightId', $this->fight2->id)
        ->set('jumpOffReason', 'Birds ready in holding coop')
        ->call('executeActivateJumpOff')
        ->assertDispatched('arena-state-updated')
        ->assertSet('showJumpOffModal', false)
        ->assertSee('JUMP-OFF ACTIVE')
        ->assertSee('Fight #2 Priority in Arena')
        ->assertSee('Cancel Jump-Off');

    $state = DerbyArenaState::where('derby_id', $this->derby->id)->first();
    expect($state->operational_status)->toBe('JUMP_OFF_ACTIVE');
    expect($state->active_schedule_detail_id)->toBe($this->fight2->id);
    expect($state->paused_schedule_detail_id)->toBe($this->fight1->id);
});

test('scoring dashboard can cancel jump-off and return to paused state', function () {
    $service = app(ArenaQueueService::class);
    $service->pauseFight($this->derby->id, $this->fight1->id, 'Initial pause', $this->user->id);
    $service->activateJumpOff($this->derby->id, $this->fight2->id, 'Jump-off reason', $this->user->id);

    Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->call('openCancelJumpOffModal')
        ->assertSet('showCancelJumpOffModal', true)
        ->set('cancelJumpOffReason', 'Handler withdrew from jump-off')
        ->call('executeCancelJumpOff')
        ->assertDispatched('arena-state-updated')
        ->assertSet('showCancelJumpOffModal', false)
        ->assertSee('ARENA PAUSED')
        ->assertSee('Fight #1 on hold');

    $state = DerbyArenaState::where('derby_id', $this->derby->id)->first();
    expect($state->operational_status)->toBe('PAUSED');
});

test('scoring dashboard can resume paused fight directly', function () {
    $service = app(ArenaQueueService::class);
    $service->pauseFight($this->derby->id, $this->fight1->id, 'Temporary pause', $this->user->id);

    Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->call('executeResumeFight')
        ->assertDispatched('arena-state-updated')
        ->assertSee('Arena Operating: Normal Sequential Play');

    $state = DerbyArenaState::where('derby_id', $this->derby->id)->first();
    expect($state->operational_status)->toBe('SEQUENTIAL_ACTIVE');
});

test('public arena display reflects jump-off state and banners', function () {
    $service = app(ArenaQueueService::class);
    $service->pauseFight($this->derby->id, $this->fight1->id, 'Injury check', $this->user->id);
    $service->activateJumpOff($this->derby->id, $this->fight2->id, 'Jump-off in arena', $this->user->id);

    Livewire::test('arena.arena-display', ['derbyId' => $this->derby->id])
        ->assertSee('JUMP-OFF BOUT IN PROGRESS')
        ->assertSee('Fight #1')
        ->assertSee('ON HOLD (PAUSED): FIGHT #1');
});

test('gallera monitor displays jump-off badges', function () {
    $service = app(ArenaQueueService::class);
    $service->pauseFight($this->derby->id, $this->fight1->id, 'Injury check', $this->user->id);
    $service->activateJumpOff($this->derby->id, $this->fight2->id, 'Jump-off in arena', $this->user->id);

    Livewire::test('arena.gallera-monitor', ['derbyId' => $this->derby->id, 'side' => 'dual'])
        ->assertSee('JUMP-OFF');
});

test('scoring dashboard supports continuous bypass pipeline and auto-advances remaining fights', function () {
    $queueService   = app(ArenaQueueService::class);
    $scoringService = app(DerbyScoringService::class);

    // 1. Pause Fight 1
    $queueService->pauseFight($this->derby->id, $this->fight1->id, 'First paused fight', $this->user->id);

    // 2. Activate Jump-Off with Fight 3 (jumping over Fight 2)
    $queueService->activateJumpOff($this->derby->id, $this->fight3->id, 'Prioritize Fight 3 first', $this->user->id);

    // 3. Complete Fight 3 by recording and confirming result
    $res3 = $scoringService->recordResult($this->match3->id, ['winning_position' => 'LEFT'], $this->user->id);
    $scoringService->confirmResult($res3->id, $this->user->id);

    // 4. Verify Arena AUTOMATICALLY advances to Fight 2 (lowest uncompleted fight) while Fight 1 remains held
    $state = DerbyArenaState::where('derby_id', $this->derby->id)->first();
    expect($state->operational_status)->toBe('JUMP_OFF_ACTIVE');
    expect($state->active_schedule_detail_id)->toBe($this->fight2->id);
    expect($state->paused_schedule_detail_id)->toBe($this->fight1->id);

    // Verify Fight 3 override is COMPLETED and Fight 2 override is ACTIVE
    $override3 = ArenaQueueOverride::where('jump_off_schedule_detail_id', $this->fight3->id)->first();
    expect($override3->status)->toBe('COMPLETED');
    $override2 = ArenaQueueOverride::where('jump_off_schedule_detail_id', $this->fight2->id)->first();
    expect($override2->status)->toBe('ACTIVE');

    // Verify component displays Fight 2 in arena with option to resume Fight 1
    $component = Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->assertSee('JUMP-OFF ACTIVE')
        ->assertSee('Fight #2 Priority in Arena')
        ->assertSee('Resume Fight #1');

    // 5. Complete Fight 2 by recording and confirming result
    $res2 = $scoringService->recordResult($this->match2->id, ['winning_position' => 'RIGHT'], $this->user->id);
    $scoringService->confirmResult($res2->id, $this->user->id);

    // 6. Verify Arena AUTOMATICALLY continues and rolls to Fight 4!
    $state->refresh();
    expect($state->operational_status)->toBe('JUMP_OFF_ACTIVE');
    expect($state->active_schedule_detail_id)->toBe($this->fight4->id);
    expect($state->paused_schedule_detail_id)->toBe($this->fight1->id);

    $override4 = ArenaQueueOverride::where('jump_off_schedule_detail_id', $this->fight4->id)->first();
    expect($override4->status)->toBe('ACTIVE');

    $component = Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->assertSee('JUMP-OFF ACTIVE')
        ->assertSee('Fight #4 Priority in Arena')
        ->assertSee('Resume Fight #1');

    // 7. Handler announces Fight 1 is now ready: Operator resumes Fight 1
    $component
        ->call('executeResumeFight')
        ->assertDispatched('arena-state-updated')
        ->assertSee('Arena Operating: Normal Sequential Play');

    $state->refresh();
    expect($state->operational_status)->toBe('SEQUENTIAL_ACTIVE');
    expect($state->active_schedule_detail_id)->toBe($this->fight1->id);
    expect($state->paused_schedule_detail_id)->toBeNull();

    // Verify unstarted Fight 4 override was cancelled to restore Fight 1
    $override4->refresh();
    expect($override4->status)->toBe('CANCELLED');
});

test('scoring dashboard displays active ring bout dual split console and allows 1-click result certification', function () {
    // Render dashboard and verify active bout slot 1 is rendered in dual-split Gallera monitor style
    $component = Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id])
        ->assertSee('Active Ring Bout')
        ->assertSee('FIGHT #1')
        ->assertSee('RED / WALA (LEFT)')
        ->assertSee('BLUE / MERON (RIGHT)')
        ->assertSee('WALA Won')
        ->assertSee('MERON Won')
        ->assertSee('Tabla (Draw)')
        ->assertSee('Carry Over');

    // 1-Click quick record result for Fight 1: WALA (LEFT) wins
    $component->call('quickRecordResult', $this->fight1->match_id, 'LEFT')
        ->assertDispatched('match-result-updated')
        ->assertDispatched('arena-state-updated');

    // Verify result is confirmed
    $res = DerbyResult::where('match_id', $this->fight1->match_id)->first();
    expect($res)->not->toBeNull();
    expect($res->winning_position)->toBe('LEFT');
    expect($res->isConfirmed())->toBeTrue();

    // Verify arena queue advanced automatically to Fight 2
    $state = DerbyArenaState::where('derby_id', $this->derby->id)->first();
    expect($state->active_schedule_detail_id)->toBe($this->fight2->id);

    // Verify dual split console now seamlessly reflects Fight 2
    $component->assertSee('FIGHT #2');
});
