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

    $this->derby = Derby::create([
        'reference'   => 'DBY-SEC-01',
        'title'       => 'Security Audit Derby',
        'description' => 'Testing authorization and security rules',
        'schedule'    => now()->addDays(3),
        'status'      => 'OPEN',
        'max_entry'   => 10,
        'created_by'  => $this->user->id,
    ]);

    $this->scoringRule = DerbyScoringRule::create([
        'derby_id'          => $this->derby->id,
        'is_published'      => true,
        'is_locked'         => false,
        'win_points'        => 1.0,
        'draw_points'       => 0.5,
        'loss_points'       => 0.0,
        'no_contest_points' => 0.0,
        'tie_breaker_rule'  => 'CO_CHAMPIONS',
    ]);

    $this->schedule = Schedule::create([
        'reference'     => 'SCH-SEC-01',
        'derby_id'      => $this->derby->id,
        'schedule_date' => now()->toDateString(),
        'schedule_time' => '09:00:00',
        'game_per_hour' => 8,
        'min_interval'  => 4,
        'status'        => 'OPEN',
    ]);

    $this->entries = [];
    for ($i = 1; $i <= 4; $i++) {
        $entry = Entry::create([
            'derby_id'   => $this->derby->id,
            'entry_name' => "Security Team {$i}",
            'owner'      => "Owner {$i}",
            'created_by' => $this->user->id,
            'status'     => 'ACTIVE',
        ]);

        $detail = EntryDetail::create([
            'entry_id'  => $entry->id,
            'weight'    => 2050 + $i,
            'wing_band' => "SEC-WB-{$i}",
            'category'  => 'COCK',
        ]);

        $this->entries[] = ['entry' => $entry, 'detail' => $detail];
    }

    $createFight = function ($fightNum, $leftIdx, $rightIdx) {
        $match = MatchUp::create([
            'derby_id'     => $this->derby->id,
            'match_number' => $fightNum,
            'status'       => 'MATCHED',
        ]);
        MatchDetail::create([
            'match_id'     => $match->id,
            'entry_dtl_id' => $this->entries[$leftIdx - 1]['detail']->id,
            'position'     => 'LEFT',
        ]);
        MatchDetail::create([
            'match_id'     => $match->id,
            'entry_dtl_id' => $this->entries[$rightIdx - 1]['detail']->id,
            'position'     => 'RIGHT',
        ]);

        return ScheduleDetail::create([
            'fight_number' => $fightNum,
            'schedule_id'  => $this->schedule->id,
            'match_id'     => $match->id,
            'start_date'   => now()->toDateString(),
            'start_time'   => '09:00:00',
        ]);
    };

    $this->fight1 = $createFight(1, 1, 2);
    $this->fight2 = $createFight(2, 3, 4);

    $this->arenaService = app(ArenaQueueService::class);
    $this->scoringService = app(DerbyScoringService::class);
});

test('unauthenticated guest cannot access scoring dashboard or standings', function () {
    $this->get(route('scoring-dashboard'))->assertRedirect(route('login'));
    $this->get(route('standings-tab'))->assertRedirect(route('login'));
});

test('arena queue operations track acting user ID in audit attributes', function () {
    $this->actingAs($this->user);

    // Pause fight
    $state = $this->arenaService->pauseFight($this->derby->id, $this->fight1->id, 'Testing user tracking', $this->user->id);
    expect($state->updated_by)->toBe($this->user->id);

    // Activate Jump-Off
    $state = $this->arenaService->activateJumpOff($this->derby->id, $this->fight2->id, 'Jump-off audit test', $this->user->id);
    expect($state->updated_by)->toBe($this->user->id);

    $override = ArenaQueueOverride::find($state->active_jump_off_id);
    expect($override->created_by)->toBe($this->user->id);

    // Cancel Jump-Off
    $state = $this->arenaService->cancelJumpOff($this->derby->id, 'Cancel audit test', $this->user->id);
    $override->refresh();
    expect($override->cancelled_by)->toBe($this->user->id);
    expect($override->status)->toBe('CANCELLED');

    // Resume fight
    $state = $this->arenaService->resumeFight($this->derby->id, $this->user->id);
    expect($state->updated_by)->toBe($this->user->id);
});

test('queue operations fail when derby is closed', function () {
    $this->actingAs($this->user);
    $this->derby->update(['status' => 'CLOSED']);

    expect(fn () => $this->arenaService->pauseFight($this->derby->id, $this->fight1->id, 'Reason', $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'finalized and locked');

    expect(fn () => $this->arenaService->activateJumpOff($this->derby->id, $this->fight2->id, 'Reason', $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'finalized and locked');

    expect(fn () => $this->arenaService->cancelJumpOff($this->derby->id, 'Reason', $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'finalized and locked');

    expect(fn () => $this->arenaService->resumeFight($this->derby->id, $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'finalized and locked');
});

test('queue operations fail when derby is locked', function () {
    $this->actingAs($this->user);
    $this->scoringRule->update(['is_locked' => true, 'locked_at' => now(), 'locked_by' => $this->user->id]);

    expect(fn () => $this->arenaService->pauseFight($this->derby->id, $this->fight1->id, 'Reason', $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'finalized and locked');

    expect(fn () => $this->arenaService->activateJumpOff($this->derby->id, $this->fight2->id, 'Reason', $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'finalized and locked');

    expect(fn () => $this->arenaService->cancelJumpOff($this->derby->id, 'Reason', $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'finalized and locked');

    expect(fn () => $this->arenaService->resumeFight($this->derby->id, $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'finalized and locked');
});

test('cannot pause a fight that is already confirmed', function () {
    $this->actingAs($this->user);

    $this->scoringService->recordResult(
        $this->fight1->match_id,
        [
            'derby_id' => $this->derby->id,
            'winning_position' => 'LEFT',
            'status' => 'CONFIRMED',
        ],
        $this->user->id
    );

    expect(fn () => $this->arenaService->pauseFight($this->derby->id, $this->fight1->id, 'Reason', $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'already has an officially confirmed result');
});

test('public arena views do not leak audit logs or user credentials', function () {
    $publicData = $this->scoringService->getPublicArenaData($this->derby->id);

    expect($publicData)->toHaveKey('arena_state');
    expect($publicData)->not->toHaveKey('result_logs');
    expect($publicData)->not->toHaveKey('adjustment_logs');

    if (isset($publicData['current_fight']['left'])) {
        expect($publicData['current_fight']['left'])->not->toHaveKey('email');
        expect($publicData['current_fight']['left'])->not->toHaveKey('password');
    }
});
