<?php

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\Scoring\DerbyResult;
use App\Models\Scoring\DerbyResultLog;
use App\Models\Scoring\DerbyScoringRule;
use App\Models\User;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference'   => 'DBY-TEST-01',
        'title'       => 'Test 4-Cock Derby',
        'description' => 'Test event description',
        'schedule'    => now()->addDays(2),
        'status'      => 'OPEN',
        'max_entry'   => 20,
        'created_by'  => $this->user->id,
    ]);

    $this->entryLeft = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Alpha Farm',
        'owner'      => 'Juan Dela Cruz',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);

    $this->detailLeft = EntryDetail::create([
        'entry_id'  => $this->entryLeft->id,
        'weight'    => '2100',
        'wing_band' => 'WB-001',
        'category'  => 'COCK',
    ]);

    $this->entryRight = Entry::create([
        'derby_id'   => $this->derby->id,
        'entry_name' => 'Bravo Gamefarm',
        'owner'      => 'Pedro Santos',
        'created_by' => $this->user->id,
        'status'     => 'ACTIVE',
    ]);

    $this->detailRight = EntryDetail::create([
        'entry_id'  => $this->entryRight->id,
        'weight'    => '2120',
        'wing_band' => 'WB-002',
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
});

test('derby scoring rule can be created with philippine default values', function () {
    $rule = DerbyScoringRule::create([
        'derby_id'   => $this->derby->id,
        'created_by' => $this->user->id,
    ]);

    expect((float) $rule->win_points)->toBe(1.0)
        ->and((float) $rule->draw_points)->toBe(0.5)
        ->and((float) $rule->loss_points)->toBe(0.0)
        ->and((float) $rule->no_contest_points)->toBe(0.0)
        ->and($rule->tie_breaker_rule)->toBe('CO_CHAMPIONS')
        ->and($rule->is_published)->toBeFalse()
        ->and($rule->derby->id)->toBe($this->derby->id)
        ->and($rule->creator->id)->toBe($this->user->id);

    // Test reverse relationship from Derby
    expect($this->derby->fresh()->scoringRule->id)->toBe($rule->id);
});

test('derby result can be created with relationships and status helpers', function () {
    $result = DerbyResult::create([
        'derby_id'               => $this->derby->id,
        'match_id'               => $this->match->id,
        'winning_position'       => 'LEFT',
        'winning_entry_id'       => $this->entryLeft->id,
        'status'                 => 'CONFIRMED',
        'fight_duration_seconds' => 145,
        'remarks'                => 'Solid gaff, quick finish',
        'recorded_by'            => $this->user->id,
        'confirmed_by'           => $this->user->id,
        'confirmed_at'           => now(),
    ]);

    expect($result->isConfirmed())->toBeTrue()
        ->and($result->isPending())->toBeFalse()
        ->and($result->isDraft())->toBeFalse()
        ->and($result->isDisputed())->toBeFalse()
        ->and($result->isVoided())->toBeFalse()
        ->and($result->fight_duration_seconds)->toBe(145)
        ->and($result->derby->id)->toBe($this->derby->id)
        ->and($result->match->id)->toBe($this->match->id)
        ->and($result->winningEntry->id)->toBe($this->entryLeft->id)
        ->and($result->recorder->id)->toBe($this->user->id)
        ->and($result->confirmer->id)->toBe($this->user->id);

    // Test reverse relationship from MatchUp
    expect($this->match->fresh()->result->id)->toBe($result->id);

    // Test reverse relationship from Entry
    expect($this->entryLeft->fresh()->wonResults->count())->toBe(1);
});

test('derby result log records action with json snapshots', function () {
    $result = DerbyResult::create([
        'derby_id'         => $this->derby->id,
        'match_id'         => $this->match->id,
        'winning_position' => 'LEFT',
        'winning_entry_id' => $this->entryLeft->id,
        'status'           => 'PENDING_CONFIRMATION',
        'recorded_by'      => $this->user->id,
    ]);

    $log = DerbyResultLog::create([
        'result_id'  => $result->id,
        'match_id'   => $this->match->id,
        'user_id'    => $this->user->id,
        'action'     => 'RECORDED',
        'new_values' => ['winning_position' => 'LEFT', 'status' => 'PENDING_CONFIRMATION'],
        'reason'     => 'Initial scorekeeper submission',
        'ip_address' => '127.0.0.1',
    ]);

    expect($log->result->id)->toBe($result->id)
        ->and($log->match->id)->toBe($this->match->id)
        ->and($log->user->id)->toBe($this->user->id)
        ->and($log->action)->toBe('RECORDED')
        ->and($log->new_values)->toBeArray()
        ->and($log->new_values['winning_position'])->toBe('LEFT')
        ->and($result->logs->first()->id)->toBe($log->id);
});

test('match_id is unique on derby_results table', function () {
    DerbyResult::create([
        'derby_id'         => $this->derby->id,
        'match_id'         => $this->match->id,
        'winning_position' => 'LEFT',
        'winning_entry_id' => $this->entryLeft->id,
        'status'           => 'CONFIRMED',
    ]);

    expect(fn () => DerbyResult::create([
        'derby_id'         => $this->derby->id,
        'match_id'         => $this->match->id,
        'winning_position' => 'RIGHT',
        'winning_entry_id' => $this->entryRight->id,
        'status'           => 'CONFIRMED',
    ]))->toThrow(QueryException::class);
});

test('cascade deletion removes scoring rules and results when derby is deleted', function () {
    $rule = DerbyScoringRule::create([
        'derby_id'   => $this->derby->id,
        'created_by' => $this->user->id,
    ]);

    $result = DerbyResult::create([
        'derby_id'         => $this->derby->id,
        'match_id'         => $this->match->id,
        'winning_position' => 'LEFT',
        'winning_entry_id' => $this->entryLeft->id,
        'status'           => 'CONFIRMED',
    ]);

    $this->derby->delete();

    expect(DerbyScoringRule::find($rule->id))->toBeNull()
        ->and(DerbyResult::find($result->id))->toBeNull();
});
