<?php

use App\Models\Derby\Derby;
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

    $this->match1 = MatchUp::create([
        'match_number' => 1,
        'derby_id' => $this->derby->id,
        'status' => 'MATCHED',
    ]);

    $this->match2 = MatchUp::create([
        'match_number' => 2,
        'derby_id' => $this->derby->id,
        'status' => 'MATCHED',
    ]);

    $this->detail1 = ScheduleDetail::create([
        'schedule_id' => $this->schedule->id,
        'fight_number' => 1,
        'match_id' => $this->match1->id,
        'start_date' => '2026-08-20',
        'start_time' => '10:00:00',
        'highlight' => 'red',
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

it('swaps matches and highlights between two scheduled fights via ScheduleService', function () {
    $service = app(ScheduleService::class);
    $service->swapFights($this->schedule->id, 1, 2);

    $updated1 = ScheduleDetail::find($this->detail1->id);
    $updated2 = ScheduleDetail::find($this->detail2->id);

    expect($updated1->match_id)->toBe($this->match2->id)
        ->and($updated1->highlight)->toBe('blue')
        ->and($updated1->fight_number)->toBe(1)
        ->and($updated1->start_time)->toBe('10:00:00');

    expect($updated2->match_id)->toBe($this->match1->id)
        ->and($updated2->highlight)->toBe('red')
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
        ->and($updated3->highlight)->toBe('red')
        ->and($updated3->fight_number)->toBe(3);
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
