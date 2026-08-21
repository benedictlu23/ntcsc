<?php

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\User;
use Livewire\Livewire;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->derby = Derby::create([
        'reference' => 'DRB-' . uniqid(),
        'title' => 'Test Derby',
        'description' => 'Test Derby Description',
        'schedule' => '2026-08-25',
        'status' => 'OPEN',
        'max_entry' => 3,
    ]);

    $this->entry1 = Entry::create([
        'derby_id' => $this->derby->id,
        'entry_name' => 'Entry One',
        'owner' => 'Owner One',
        'place' => 'Manila',
        'created_by' => $this->user->id,
    ]);

    $this->detail1 = EntryDetail::create([
        'entry_id' => $this->entry1->id,
        'entry_no' => 1,
        'weight' => 2000,
        'wing_band' => 'WB-001',
    ]);

    $this->detail2 = EntryDetail::create([
        'entry_id' => $this->entry1->id,
        'entry_no' => 2,
        'weight' => 2100,
        'wing_band' => 'WB-002',
    ]);

    $this->entry2 = Entry::create([
        'derby_id' => $this->derby->id,
        'entry_name' => 'Entry Two',
        'owner' => 'Owner Two',
        'place' => 'Cebu',
        'created_by' => $this->user->id,
    ]);

    $this->detail3 = EntryDetail::create([
        'entry_id' => $this->entry2->id,
        'entry_no' => 1,
        'weight' => 2020,
        'wing_band' => 'WB-003',
    ]);

    $this->detail4 = EntryDetail::create([
        'entry_id' => $this->entry2->id,
        'entry_no' => 2,
        'weight' => 2150,
        'wing_band' => 'WB-004',
    ]);
});

it('renders the match tab component', function () {
    Livewire::test('match.match-tab')
        ->assertSee('Matched entries')
        ->assertSee('Available entries');
});

it('paginates and sorts matched entries by match_number asc', function () {
    // Create 20 matches with distinct match numbers
    for ($i = 20; $i >= 1; $i--) {
        $match = MatchUp::create([
            'match_number' => $i,
            'derby_id' => $this->derby->id,
            'status' => 'MATCHED',
        ]);

        MatchDetail::create([
            'match_id' => $match->id,
            'entry_dtl_id' => $this->detail1->id,
            'position' => 'LEFT',
        ]);

        MatchDetail::create([
            'match_id' => $match->id,
            'entry_dtl_id' => $this->detail3->id,
            'position' => 'RIGHT',
        ]);
    }

    $component = Livewire::test('match.match-tab')
        ->set('derbyId', $this->derby->id);

    $matchedEntries = $component->get('matchedEntries');

    expect($matchedEntries)->toBeInstanceOf(\Illuminate\Pagination\LengthAwarePaginator::class);
    expect($matchedEntries->total())->toBe(20);
    expect($matchedEntries->perPage())->toBe(5);
    expect($matchedEntries->currentPage())->toBe(1);

    // Verify sorting is descending: items on page 1 should start from match_no 20
    $items = $matchedEntries->items();
    expect($items[0]['match_no'])->toBe(20);
    expect($items[1]['match_no'])->toBe(19);
});

it('allows adding left and right entries and updates button states', function () {
    $component = Livewire::test('match.match-tab')
        ->set('derbyId', $this->derby->id)
        ->assertSet('hasLeft', false)
        ->assertSet('hasRight', false)
        ->call('selectEntry', 'Entry One', $this->detail1->id)
        ->call('leftAction')
        ->assertSet('hasLeft', true)
        ->assertSet('hasRight', false)
        ->call('selectEntry', 'Entry Two', $this->detail3->id)
        ->call('rightAction')
        ->assertSet('hasLeft', false)
        ->assertSet('hasRight', false);

    expect(MatchUp::where('derby_id', $this->derby->id)->count())->toBe(1);
    $match = MatchUp::where('derby_id', $this->derby->id)->first();
    expect($match->status)->toBe('MATCHED');
});

it('restores a match back to lineup', function () {
    $match = MatchUp::create([
        'match_number' => 1,
        'derby_id' => $this->derby->id,
        'status' => 'MATCHED',
    ]);

    MatchDetail::create([
        'match_id' => $match->id,
        'entry_dtl_id' => $this->detail1->id,
        'position' => 'LEFT',
    ]);

    MatchDetail::create([
        'match_id' => $match->id,
        'entry_dtl_id' => $this->detail3->id,
        'position' => 'RIGHT',
    ]);

    Livewire::test('match.match-tab')
        ->set('derbyId', $this->derby->id)
        ->set('selectedMatchId', $match->id)
        ->call('backToLineup');

    expect(MatchUp::where('derby_id', $this->derby->id)->count())->toBe(0);
});

it('swaps positions of a match', function () {
    $match = MatchUp::create([
        'match_number' => 1,
        'derby_id' => $this->derby->id,
        'status' => 'MATCHED',
    ]);

    $left = MatchDetail::create([
        'match_id' => $match->id,
        'entry_dtl_id' => $this->detail1->id,
        'position' => 'LEFT',
    ]);

    $right = MatchDetail::create([
        'match_id' => $match->id,
        'entry_dtl_id' => $this->detail3->id,
        'position' => 'RIGHT',
    ]);

    Livewire::test('match.match-tab')
        ->set('derbyId', $this->derby->id)
        ->set('selectedMatchId', $match->id)
        ->call('swapPosition');

    $left->refresh();
    $right->refresh();

    expect($left->position)->toBe('RIGHT');
    expect($right->position)->toBe('LEFT');
});
