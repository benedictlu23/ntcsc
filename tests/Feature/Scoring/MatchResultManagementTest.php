<?php

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\Scoring\DerbyResult;
use App\Models\Scoring\DerbyResultLog;
use App\Models\User;
use App\Services\Scoring\DerbyScoringService;
use InvalidArgumentException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference'   => 'DBY-PH2-01',
        'title'       => 'Phase 2 Test Derby',
        'description' => 'Test event',
        'schedule'    => now()->addDay(),
        'status'      => 'OPEN',
        'max_entry'   => 15,
        'created_by'  => $this->user->id,
    ]);

    $this->entryLeft = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Thunderbird Gamefarm',
        'owner'      => 'Sonny Lagon',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);

    $this->detailLeft = EntryDetail::create([
        'entry_id'  => $this->entryLeft->id,
        'weight'    => '2050',
        'wing_band' => 'TB-101',
        'category'  => 'COCK',
    ]);

    $this->entryRight = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Firebird Farm',
        'owner'      => 'Biboy Enriquez',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);

    $this->detailRight = EntryDetail::create([
        'entry_id'  => $this->entryRight->id,
        'weight'    => '2060',
        'wing_band' => 'FB-202',
        'category'  => 'COCK',
    ]);

    $this->match = MatchUp::create([
        'match_number' => 1,
        'derby_id'     => $this->derby->id,
        'status'       => 'MATCHED',
    ]);

    MatchDetail::create([
        'match_id'     => $this->match->id,
        'entry_dtl_id' => $this->detailLeft->id,
        'position'     => 'LEFT',
    ]);

    MatchDetail::create([
        'match_id'     => $this->match->id,
        'entry_dtl_id' => $this->detailRight->id,
        'position'     => 'RIGHT',
    ]);

    $this->scoringService = app(DerbyScoringService::class);
});

test('service initializes scoring rules and updates them with publication toggle', function () {
    $rules = $this->scoringService->getOrCreateRules($this->derby->id, $this->user->id);

    expect((float) $rules->win_points)->toBe(1.0)
        ->and((float) $rules->draw_points)->toBe(0.5)
        ->and($rules->tie_breaker_rule)->toBe('CO_CHAMPIONS')
        ->and($rules->is_published)->toBeFalse();

    $updated = $this->scoringService->updateRules($this->derby->id, [
        'win_points'        => 3.0,
        'draw_points'       => 1.0,
        'loss_points'       => 0.0,
        'tie_breaker_rule'  => 'FASTEST_KILL',
        'is_published'      => true,
    ], $this->user->id);

    expect((float) $updated->win_points)->toBe(3.0)
        ->and((float) $updated->draw_points)->toBe(1.0)
        ->and($updated->tie_breaker_rule)->toBe('FASTEST_KILL')
        ->and($updated->is_published)->toBeTrue()
        ->and($updated->published_at)->not->toBeNull();
});

test('service records left and right match results and resolves winning entry', function () {
    $result = $this->scoringService->recordResult($this->match->id, [
        'derby_id'               => $this->derby->id,
        'winning_position'       => 'LEFT',
        'fight_duration_seconds' => 125,
        'remarks'                => 'Left dominant gaffing',
    ], $this->user->id);

    expect($result->winning_position)->toBe('LEFT')
        ->and($result->winning_entry_id)->toBe($this->entryLeft->id)
        ->and($result->fight_duration_seconds)->toBe(125)
        ->and($result->status)->toBe('PENDING_CONFIRMATION')
        ->and($result->recorded_by)->toBe($this->user->id);

    // Verify audit log
    $log = DerbyResultLog::where('result_id', $result->id)->first();
    expect($log)->not->toBeNull()
        ->and($log->action)->toBe('RECORDED')
        ->and($log->user_id)->toBe($this->user->id);
});

test('service records draw outcome with null winning entry', function () {
    $result = $this->scoringService->recordResult($this->match->id, [
        'derby_id'         => $this->derby->id,
        'winning_position' => 'DRAW',
    ], $this->user->id);

    expect($result->winning_position)->toBe('DRAW')
        ->and($result->winning_entry_id)->toBeNull()
        ->and($result->status)->toBe('PENDING_CONFIRMATION');
});

test('service blocks recording on unmatched fight', function () {
    $unmatched = MatchUp::create([
        'match_number' => 2,
        'derby_id'     => $this->derby->id,
        'status'       => 'UNMATCHED',
    ]);

    expect(fn () => $this->scoringService->recordResult($unmatched->id, [
        'derby_id'         => $this->derby->id,
        'winning_position' => 'LEFT',
    ], $this->user->id))->toThrow(InvalidArgumentException::class);
});

test('service confirms a pending result and records confirmation audit', function () {
    $result = $this->scoringService->recordResult($this->match->id, [
        'derby_id'         => $this->derby->id,
        'winning_position' => 'LEFT',
    ], $this->user->id);

    $confirmed = $this->scoringService->confirmResult($result->id, $this->user->id);

    expect($confirmed->isConfirmed())->toBeTrue()
        ->and($confirmed->confirmed_by)->toBe($this->user->id)
        ->and($confirmed->confirmed_at)->not->toBeNull();

    $confirmLog = DerbyResultLog::where('result_id', $result->id)
        ->where('action', 'CONFIRMED')
        ->first();

    expect($confirmLog)->not->toBeNull();
});

test('service blocks direct overwrite of confirmed result via recordResult', function () {
    $result = $this->scoringService->recordResult($this->match->id, [
        'derby_id'         => $this->derby->id,
        'winning_position' => 'LEFT',
    ], $this->user->id);

    $this->scoringService->confirmResult($result->id, $this->user->id);

    expect(fn () => $this->scoringService->recordResult($this->match->id, [
        'derby_id'         => $this->derby->id,
        'winning_position' => 'RIGHT',
    ], $this->user->id))->toThrow(InvalidArgumentException::class);
});

test('service corrects a confirmed result with mandatory reason and logs old/new snapshot', function () {
    $result = $this->scoringService->recordResult($this->match->id, [
        'derby_id'         => $this->derby->id,
        'winning_position' => 'LEFT',
    ], $this->user->id);

    $this->scoringService->confirmResult($result->id, $this->user->id);

    // Fails without reason
    expect(fn () => $this->scoringService->correctResult($result->id, [
        'winning_position' => 'RIGHT',
    ], $this->user->id, '   '))->toThrow(InvalidArgumentException::class);

    // Succeeds with reason
    $corrected = $this->scoringService->correctResult($result->id, [
        'winning_position' => 'RIGHT',
        'remarks'          => 'Referee correction after review',
    ], $this->user->id, 'Erroneous card handed to operator');

    expect($corrected->winning_position)->toBe('RIGHT')
        ->and($corrected->winning_entry_id)->toBe($this->entryRight->id)
        ->and($corrected->isConfirmed())->toBeTrue();

    $correctionLog = DerbyResultLog::where('result_id', $result->id)
        ->where('action', 'CORRECTED')
        ->first();

    expect($correctionLog)->not->toBeNull()
        ->and($correctionLog->reason)->toBe('Erroneous card handed to operator')
        ->and($correctionLog->old_values['winning_position'])->toBe('LEFT')
        ->and($correctionLog->new_values['winning_position'])->toBe('RIGHT');
});

test('service disputes and voids results with mandatory reason', function () {
    $result = $this->scoringService->recordResult($this->match->id, [
        'derby_id'         => $this->derby->id,
        'winning_position' => 'LEFT',
    ], $this->user->id);

    $this->scoringService->confirmResult($result->id, $this->user->id);

    // Dispute
    $disputed = $this->scoringService->disputeResult($result->id, $this->user->id, 'Protest filed by owner Pedro Santos');
    expect($disputed->isDisputed())->toBeTrue();

    // Void
    $voided = $this->scoringService->voidResult($result->id, $this->user->id, 'Declared null and void by cockpit committee');
    expect($voided->isVoided())->toBeTrue();

    expect(DerbyResultLog::where('result_id', $result->id)->where('action', 'DISPUTED')->exists())->toBeTrue()
        ->and(DerbyResultLog::where('result_id', $result->id)->where('action', 'VOIDED')->exists())->toBeTrue();
});

test('volt scoring rules modal updates rules via Livewire component', function () {
    Livewire::test('scoring.scoring-rules-modal')
        ->dispatch('open-scoring-rules-modal', derbyId: $this->derby->id)
        ->assertSet('derbyId', $this->derby->id)
        ->assertSet('win_points', 1.0)
        ->set('win_points', 2.0)
        ->set('tie_breaker_rule', 'FASTEST_KILL')
        ->set('is_published', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('scoring-rules-updated');

    $rules = $this->derby->fresh()->scoringRule;
    expect((float) $rules->win_points)->toBe(2.0)
        ->and($rules->tie_breaker_rule)->toBe('FASTEST_KILL')
        ->and($rules->is_published)->toBeTrue();
});

test('volt match result modal records and confirms result via Livewire component', function () {
    Livewire::test('scoring.match-result-modal')
        ->dispatch('open-match-result-modal', matchId: $this->match->id)
        ->assertSet('matchId', $this->match->id)
        ->assertSet('leftEntryName', 'Thunderbird Gamefarm')
        ->assertSet('rightEntryName', 'Firebird Farm')
        ->call('selectPosition', 'LEFT')
        ->set('fightDuration', 180)
        ->call('submitResult')
        ->assertHasNoErrors()
        ->assertDispatched('match-result-updated');

    $result = DerbyResult::where('match_id', $this->match->id)->first();
    expect($result)->not->toBeNull()
        ->and($result->winning_position)->toBe('LEFT')
        ->and($result->fight_duration_seconds)->toBe(180)
        ->and($result->status)->toBe('PENDING_CONFIRMATION');

    // Confirm via component
    Livewire::test('scoring.match-result-modal')
        ->dispatch('open-match-result-modal', matchId: $this->match->id)
        ->call('confirmResult')
        ->assertHasNoErrors()
        ->assertDispatched('match-result-updated');

    expect($result->fresh()->isConfirmed())->toBeTrue();
});

test('recording and confirming results dispatches DerbyScoringUpdated broadcast event for Reverb', function () {
    \Illuminate\Support\Facades\Event::fake([
        \App\Events\Scoring\DerbyScoringUpdated::class,
    ]);

    $result = $this->scoringService->recordResult($this->match->id, [
        'derby_id' => $this->derby->id,
        'winning_position' => 'LEFT',
    ], $this->user->id);

    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\Scoring\DerbyScoringUpdated::class, function ($event) {
        return $event->derbyId === $this->derby->id
            && $event->action === 'RECORDED'
            && $event->broadcastOn()[0]->name === 'derby.'.$this->derby->id;
    });

    $this->scoringService->confirmResult($result->id, $this->user->id);

    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\Scoring\DerbyScoringUpdated::class, function ($event) {
        return $event->derbyId === $this->derby->id
            && $event->action === 'CONFIRMED';
    });
});

test('volt scoring dashboard prompts tallstackui confirmation dialog and executes result certification', function () {
    $component = Livewire::test('scoring.scoring-dashboard', ['derbyId' => $this->derby->id]);

    // Calling confirmResult initiates the action and sets pending state
    $component->call('confirmResult', $this->match->id, 'LEFT')
        ->assertSet('selectedMatchId', $this->match->id)
        ->assertSet('selectedWinningPosition', 'LEFT');

    // Executing the confirmation certifies the result and dispatches events
    $component->call('executeConfirmResult')
        ->assertDispatched('match-result-updated')
        ->assertDispatched('arena-state-updated')
        ->assertSet('selectedMatchId', null)
        ->assertSet('selectedWinningPosition', null);

    $res = DerbyResult::where('match_id', $this->match->id)->first();
    expect($res)->not->toBeNull()
        ->and($res->winning_position)->toBe('LEFT')
        ->and($res->isConfirmed())->toBeTrue();
});


