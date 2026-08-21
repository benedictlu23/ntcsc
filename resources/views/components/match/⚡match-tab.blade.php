<?php

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Illuminate\Pagination\LengthAwarePaginator;
use TallStackUi\Traits\Interactions;
use App\Models\Derby\Derby;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyMatchUp\MatchUp;
use App\Services\Match\MatchService;
use Carbon\Carbon;

new class extends Component
{
    use WithPagination;
    use Interactions;

    public array $sort = [
        'column' => 'weight',
        'direction' => 'asc',
    ];
    public ?int $quantity = 25;
    public ?int $matchedQuantity = 5;

    public
        $derbyId,
        $description,
        $viewSlide = false,
        $schedule = 'N/A',
        $maxEntryNumber = 0,
        $derbyType = 'N/A',
        $totalRegisteredEntries = 0,
        $hasRight = true,
        $hasLeft = true,
        $selectedEntryDtlId,
        $selectedEntryName,
        $remarks,
        $selectedMatchId,
        $entryId;

    public function selectEntry(string $entryName, int $id): void
    {
        $this->selectedEntryDtlId = $id;
        $this->selectedEntryName = $entryName;
    }

    public function updatedEntryId(): void
    {
        $this->resetPage('availablePage');
    }

    public function updatedDerbyId($value): void
    {
        $this->entryId = null;
        $this->selectedEntryName = null;
        $this->selectedEntryDtlId = null;
        $this->resetPage('availablePage');
        $this->resetPage('matchedPage');

        $derby = Derby::find($value);
        if ($derby) {
            $this->derbyId = $derby->id;
            $this->description = $derby->description;
            $this->schedule = Carbon::parse($derby->schedule)->format('M. j, Y');
            $this->maxEntryNumber = $derby->max_entry;
            $this->derbyType = $derby->type ? $derby->type->value : 'N/A';
            $this->totalRegisteredEntries = $derby->entries()->count();
            $this->updateButtonStates();
        } else {
            $this->derbyId = null;
            $this->entryId = null;
            $this->description = null;
            $this->schedule = 'N/A';
            $this->maxEntryNumber = 0;
            $this->derbyType = 'N/A';
            $this->totalRegisteredEntries = 0;
            $this->hasRight = true;
            $this->hasLeft = true;
        }
    }

    public function updateButtonStates(): void
    {
        if (! $this->derbyId) {
            $this->hasLeft = true;
            $this->hasRight = true;
            return;
        }

        $activeUnmatch = MatchUp::with('matchDetails')
            ->where('derby_id', $this->derbyId)
            ->where('status', 'UNMATCHED')
            ->first();

        if (! $activeUnmatch) {
            // No open match exists yet: both buttons are enabled so the user can pick either side to start
            $this->hasLeft = false;
            $this->hasRight = false;
        } else {
            // If LEFT is already filled, disable LEFT button to force taking the RIGHT slot
            $this->hasLeft = $activeUnmatch->matchDetails->contains('position', 'LEFT');
            // If RIGHT is already filled, disable RIGHT button to force taking the LEFT slot
            $this->hasRight = $activeUnmatch->matchDetails->contains('position', 'RIGHT');
        }
    }

    public function rightAction(MatchService $service): void
    {
        try {
            if ($this->selectedEntryName && $this->derbyId) {
                $payload = [
                    'derby_id' => $this->derbyId,
                    'entry_dtl_id' => $this->selectedEntryDtlId,
                    'remarks' => $this->remarks,
                ];
                $service->addToRight($payload);
                $this->selectedEntryName = null;
                $this->selectedEntryDtlId = null;
                $this->updateButtonStates();
            }
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while matching: ' . $e->getMessage())
                ->send();
        }
    }

    public function leftAction(MatchService $service): void
    {
        try {
            if ($this->selectedEntryName && $this->derbyId) {
                $payload = [
                    'derby_id' => $this->derbyId,
                    'entry_dtl_id' => $this->selectedEntryDtlId,
                    'remarks' => $this->remarks,
                ];
                $service->addToLeft($payload);
                $this->selectedEntryName = null;
                $this->selectedEntryDtlId = null;
                $this->updateButtonStates();
            }
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while matching: ' . $e->getMessage())
                ->send();
        }
    }

    public function backToLineAction(int $id, int $matchNumber): void
    {
        $this->selectedMatchId = $id;
        $this->dialog()
            ->question('Back to line-up?', 'Set match number #' . $matchNumber . ' back to line-up?')
            ->confirm('Confirm', 'backToLineup')
            ->cancel('Cancel')
            ->send();
    }

    public function backToLineup(MatchService $service): void
    {
        try {
            $service->backToLineup($this->selectedMatchId);
            $this->toast()
                ->success('Match restored to line-up', 'Match restored to line-up successfully')
                ->send();
            $this->updateButtonStates();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while applying action: ' . $e->getMessage())
                ->send();
        }
    }

    public function swapPositonAction(int $id, int $matchNumber): void
    {
        $this->selectedMatchId = $id;
        $this->dialog()
            ->question('Swap position?', 'Match number #' . $matchNumber . ' swap position?')
            ->confirm('Confirm', 'swapPosition')
            ->cancel('Cancel')
            ->send();
    }

    public function swapPosition(MatchService $service): void
    {
        try {
            $service->swapPosition($this->selectedMatchId);
            $this->toast()
                ->success('Match swapped', 'Match was swapped successfully')
                ->send();
            $this->updateButtonStates();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while applying action: ' . $e->getMessage())
                ->send();
        }
    }

    public function with(): array
    {
        return [
            'poolEntriesHeader' => [
                ['index' => 'entry_name', 'label' => 'entry name', 'sortable' => false],
                ['index' => 'owner', 'label' => 'owner', 'sortable' => false],
                ['index' => 'place', 'label' => 'place', 'sortable' => false],
                ['index' => 'wing_band', 'label' => 'wing band'],
                ['index' => 'weight', 'label' => 'weight'],
                ['index' => 'action', 'label' => 'action'],
            ],
            'matchedEntriesHeader' => [
                ['index' => 'match_no', 'label' => 'match no.'],
                ['index' => 'entry_1', 'label' => 'entry'],
                ['index' => 'wing_band_1', 'label' => 'wing band'],
                ['index' => 'weight_1', 'label' => 'weight'],
                ['index' => 'weight_gap', 'label' => 'gap'],
                ['index' => 'weight_2', 'label' => 'weight'],
                ['index' => 'wing_band_2', 'label' => 'wing band'],
                ['index' => 'entry_2', 'label' => 'entry'],
                ['index' => 'action', 'label' => 'action'],
            ],
        ];
    }

    #[Computed]
    public function matchedEntries(): LengthAwarePaginator
    {
        if (! $this->derbyId) {
            return new LengthAwarePaginator([], 0, $this->matchedQuantity ?? 8, 1, [
                'pageName' => 'matchedPage',
            ]);
        }

        $paginator = MatchUp::query()
            ->where('derby_id', $this->derbyId)
            ->with(['matchDetails.entryDetail.entry'])
            ->orderBy('match_number', 'desc')
            ->paginate($this->matchedQuantity ?? 8, ['*'], 'matchedPage');

        return $paginator->through(function ($match) {
            $left  = $match->matchDetails->firstWhere('position', 'LEFT');
            $right = $match->matchDetails->firstWhere('position', 'RIGHT');

            $leftWeight  = $left?->entryDetail?->weight ?? 0;
            $rightWeight = $right?->entryDetail?->weight ?? 0;
            $gap = ($left && $right) ? abs($leftWeight - $rightWeight) : 0;

            return [
                'match_id'    => $match->id,
                'match_no'    => $match->match_number,
                'entry_1_id'  => $left?->entry_dtl_id,
                'entry_1'     => $left ? "{$left->entryDetail?->entry?->entry_name} ({$left->entryDetail?->entry?->owner})" : '',
                'weight_1'    => $leftWeight,
                'wing_band_1' => $left?->entryDetail?->wing_band ?? '-',
                'weight_gap'  => $gap,
                'entry_2_id'  => $right?->entry_dtl_id,
                'entry_2'     => $right ? "{$right->entryDetail?->entry?->entry_name} ({$right->entryDetail?->entry?->owner})" : '',
                'weight_2'    => $rightWeight,
                'wing_band_2' => $right?->entryDetail?->wing_band ?? '-',
                'status'      => $match->status,
                'highlight'   => $gap > 30 ? 'red' : null,
            ];
        });
    }

    #[Computed]
    public function availableEntries(): LengthAwarePaginator
    {
        if (! $this->derbyId) {
            return new LengthAwarePaginator([], 0, $this->quantity ?? 25, 1, [
                'pageName' => 'availablePage',
            ]);
        }

        return EntryDetail::query()
            ->with('entry')
            ->whereHas('entry', fn ($query) => $query->where('derby_id', $this->derbyId))
            ->when($this->entryId, fn ($query) => $query->where('entry_id', $this->entryId))
            ->where('weight', '!=', '')
            ->whereDoesntHave('matchDetails')
            ->orderBy(...array_values($this->sort))
            ->paginate($this->quantity ?? 25, ['*'], 'availablePage');
    }
};
?>

<div>
    <div class="w-full mb-6">
        <div class="grid grid-cols-2 gap-3 mb-3" wire:key="derby-container">
            <x-ts-select.styled
                :request="route('api.active.derby')"
                wire:model.live="derbyId"
                select="label:title|value:id|description:description"
                :placeholders="[
                    'default' => 'Select Derby',
                    'empty'   => 'No derby found',
                ]" />
            <x-ts-input wire:model="description" readonly>
                <x-slot:suffix button>
                    <x-ts-button text="More details" sm wire:click="$toggle('viewSlide')" :disabled="!$derbyId" />
                </x-slot:suffix>
            </x-ts-input>
        </div>

        <x-ts-card loading="derbyId" header="Matched entries">
            <x-ts-table :headers="$matchedEntriesHeader" :rows="$this->matchedEntries" highlight striped compact paginate paginator="compact">
                @interact('column_action', $row)
                    <x-ts-dropdown icon="ellipsis-vertical">
                        <x-ts-dropdown.items icon="arrow-uturn-down" text="Back to line-up" wire:click="backToLineAction({{ $row['match_id'] }}, {{ $row['match_no'] }})" />
                        <x-ts-dropdown.items icon="arrows-right-left" text="Swap position" wire:click="swapPositonAction({{ $row['match_id'] }}, {{ $row['match_no'] }})" />
                    </x-ts-dropdown>
                @endinteract

                {{-- Highlight the specific weight gap column --}}
                @interact('column_weight_gap', $row)
                    @if(is_numeric($row['weight_gap']) && $row['weight_gap'] > 30)
                        <span class="inline-block w-full font-semibold text-red-700 dark:text-red-300">
                            {{ $row['weight_gap'] }}
                        </span>
                    @else
                        {{ $row['weight_gap'] }}
                    @endif
                @endinteract
            </x-ts-table>
        </x-ts-card>

        <div class="mt-4">
            <x-ts-card>
                <div class="grid grid-cols-3 gap-3">
                    <x-ts-button icon="arrow-left"
                        :disabled="$hasLeft"
                        wire:click="leftAction"
                        :color="$hasLeft ? 'gray' : 'primary'"
                        loading="leftAction">LEFT</x-ts-button>
                    <x-ts-input readonly label="Selected Entry" wire:model="selectedEntryName" />
                    <x-ts-button icon="arrow-right" position="right"
                        wire:click="rightAction"
                        :disabled="$hasRight"
                        :color="$hasRight ? 'gray' : 'primary'"
                        loading="rightAction">RIGHT</x-ts-button>
                </div>
            </x-ts-card>
        </div>

        <div class="mt-4">
            <x-ts-card loading="derbyId">
                <x-slot:header>
                    <div class="grid grid-cols-2 w-full">
                        <h3>Available entries</h3>
                        <x-ts-select.styled
                            wire:key="select-entries-{{ $derbyId }}"
                            :request="[
                                'url' => route('api.derby.entries'),
                                'params' => ['derby_id' => $derbyId],
                            ]"
                            wire:model.live="entryId"
                            select="label:entry_name|value:id|description:owner"
                            :placeholders="[
                                'default' => 'Search entry name (optional)',
                                'empty'   => 'No data',
                            ]" />
                    </div>
                </x-slot:header>
                <x-ts-table :headers="$poolEntriesHeader" :rows="$this->availableEntries" striped :$sort paginate compact>
                    @interact('column_place', $row)
                        <div class="flex items-center gap-2">
                            {{ $row->entry?->place }}
                        </div>
                    @endinteract
                    @interact('column_entry_name', $row)
                        <div class="flex items-center gap-2">
                            {{ $row->entry?->entry_name }}
                        </div>
                    @endinteract
                    @interact('column_owner', $row)
                        <div class="flex items-center gap-2">
                            {{ $row->entry?->owner }}
                        </div>
                    @endinteract
                    @interact('column_action', $row)
                        <x-ts-button wire:click="selectEntry('{{ addslashes($row->entry?->entry_name ?? '') }}', {{ $row->id }})"
                            loading="selectEntry('{{ addslashes($row->entry?->entry_name ?? '') }}', {{ $row->id }})">SELECT</x-ts-button>
                    @endinteract
                </x-ts-table>
            </x-ts-card>
        </div>
    </div>

    <x-ts-slide wire="viewSlide">
        <div class="grid gap-3">
            <x-ts-stats title="Type" :number="$derbyType" />
            <x-ts-stats title="Max Entry Number" :number="$maxEntryNumber" animated />
            <x-ts-stats title="Total Registered Entries" :number="$totalRegisteredEntries" />
            <x-ts-stats title="Schedule" :number="$schedule" />
        </div>
    </x-ts-slide>
    <x-ts-back-to-top lg />
</div>
