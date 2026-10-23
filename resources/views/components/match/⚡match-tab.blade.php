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
        $categoryFilter = null,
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

    public function updatedCategoryFilter(): void
    {
        $this->resetPage('availablePage');
    }

    public function updatedDerbyId($value): void
    {
        $this->entryId = null;
        $this->categoryFilter = null;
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
                ['index' => 'category', 'label' => 'category'],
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
                'category_1'  => $left?->entryDetail?->category ?: ($left?->entryDetail?->entry?->category ?: ''),
                'weight_1'    => $leftWeight,
                'wing_band_1' => $left?->entryDetail?->wing_band ?? '-',
                'weight_gap'  => $gap,
                'entry_2_id'  => $right?->entry_dtl_id,
                'entry_2'     => $right ? "{$right->entryDetail?->entry?->entry_name} ({$right->entryDetail?->entry?->owner})" : '',
                'category_2'  => $right?->entryDetail?->category ?: ($right?->entryDetail?->entry?->category ?: ''),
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

        $sortColumn = $this->sort['column'] ?? 'weight';
        $sortDirection = $this->sort['direction'] ?? 'asc';

        $query = EntryDetail::query()
            ->with('entry')
            ->whereHas('entry', fn ($query) => $query->where('derby_id', $this->derbyId))
            ->when($this->entryId, fn ($query) => $query->where('entry_id', $this->entryId))
            ->when($this->categoryFilter, fn ($query) => $query->where('category', $this->categoryFilter))
            ->where('weight', '!=', '')
            ->whereDoesntHave('matchDetails');

        if ($sortColumn === 'category') {
            $query->orderBy('category', $sortDirection)
                  ->orderByRaw('CAST(weight AS UNSIGNED) ASC');
        } elseif ($sortColumn === 'weight') {
            $query->orderByRaw('CAST(weight AS UNSIGNED) ' . $sortDirection);
        } else {
            $query->orderBy($sortColumn, $sortDirection);
        }

        return $query->paginate($this->quantity ?? 25, ['*'], 'availablePage');
    }
};
?>

<div>
    <div class="w-full mb-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3" wire:key="derby-container">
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
            <div class="table-responsive-wrapper">
                <x-ts-table :headers="$matchedEntriesHeader" :rows="$this->matchedEntries" highlight striped compact paginate paginator="compact">
                    @interact('column_match_no', $row)
                        <span class="font-bold text-gray-700 dark:text-gray-300 whitespace-nowrap text-xs sm:text-sm">#{{ $row['match_no'] }}</span>
                    @endinteract
                    @interact('column_entry_1', $row)
                        <div class="flex items-center gap-1.5 whitespace-nowrap">
                            @if(!empty($row['category_1']))
                                @php
                                    $c1 = strtoupper($row['category_1']);
                                    $b1 = match($c1) {
                                        'COCK' => 'bg-blue-100 text-blue-700 border-blue-200',
                                        'STAG 1' => 'bg-purple-100 text-purple-700 border-purple-200',
                                        'STAG 2' => 'bg-fuchsia-100 text-fuchsia-700 border-fuchsia-200',
                                        'STAG' => 'bg-purple-100 text-purple-700 border-purple-200',
                                        'BULLSTAG' => 'bg-amber-100 text-amber-700 border-amber-200',
                                        default => 'bg-gray-100 text-gray-700 border-gray-200',
                                    };
                                @endphp
                                <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold border {{ $b1 }}">{{ $c1 }}</span>
                            @endif
                            <span class="font-medium text-xs sm:text-sm">{{ $row['entry_1'] }}</span>
                        </div>
                    @endinteract
                    @interact('column_wing_band_1', $row)
                        <span class="text-xs sm:text-sm whitespace-nowrap">{{ $row['wing_band_1'] }}</span>
                    @endinteract
                    @interact('column_weight_1', $row)
                        <span class="font-semibold text-xs sm:text-sm whitespace-nowrap">{{ $row['weight_1'] }}</span>
                    @endinteract
                    @interact('column_entry_2', $row)
                        <div class="flex items-center gap-1.5 whitespace-nowrap">
                            @if(!empty($row['category_2']))
                                @php
                                    $c2 = strtoupper($row['category_2']);
                                    $b2 = match($c2) {
                                        'COCK' => 'bg-blue-100 text-blue-700 border-blue-200',
                                        'STAG 1' => 'bg-purple-100 text-purple-700 border-purple-200',
                                        'STAG 2' => 'bg-fuchsia-100 text-fuchsia-700 border-fuchsia-200',
                                        'STAG' => 'bg-purple-100 text-purple-700 border-purple-200',
                                        'BULLSTAG' => 'bg-amber-100 text-amber-700 border-amber-200',
                                        default => 'bg-gray-100 text-gray-700 border-gray-200',
                                    };
                                @endphp
                                <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold border {{ $b2 }}">{{ $c2 }}</span>
                            @endif
                            <span class="font-medium text-xs sm:text-sm">{{ $row['entry_2'] }}</span>
                        </div>
                    @endinteract
                    @interact('column_wing_band_2', $row)
                        <span class="text-xs sm:text-sm whitespace-nowrap">{{ $row['wing_band_2'] }}</span>
                    @endinteract
                    @interact('column_weight_2', $row)
                        <span class="font-semibold text-xs sm:text-sm whitespace-nowrap">{{ $row['weight_2'] }}</span>
                    @endinteract
                    @interact('column_action', $row)
                        <x-ts-dropdown icon="ellipsis-vertical" static sm>
                            <x-ts-dropdown.items icon="arrow-uturn-down" text="Back to line-up" wire:click="backToLineAction({{ $row['match_id'] }}, {{ $row['match_no'] }})" />
                            <x-ts-dropdown.items icon="arrows-right-left" text="Swap position" wire:click="swapPositonAction({{ $row['match_id'] }}, {{ $row['match_no'] }})" />
                        </x-ts-dropdown>
                    @endinteract

                    {{-- Highlight the specific weight gap column --}}
                    @interact('column_weight_gap', $row)
                        @if(is_numeric($row['weight_gap']) && $row['weight_gap'] > 30)
                            <span class="inline-flex items-center justify-center px-2 py-0.5 rounded text-xs font-bold bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300 border border-red-300 dark:border-red-800 whitespace-nowrap">
                                {{ $row['weight_gap'] }}
                            </span>
                        @else
                            <span class="font-medium text-xs sm:text-sm whitespace-nowrap">{{ $row['weight_gap'] }}</span>
                        @endif
                    @endinteract
                </x-ts-table>
            </div>
        </x-ts-card>

        <div class="mt-4">
            <x-ts-card>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center">
                    <x-ts-button icon="arrow-left"
                        :disabled="$hasLeft"
                        wire:click="leftAction"
                        :color="$hasLeft ? 'gray' : 'primary'"
                        loading="leftAction"
                        class="w-full justify-center">LEFT</x-ts-button>
                    <div class="w-full">
                        <x-ts-input readonly label="Selected Entry" wire:model="selectedEntryName" placeholder="No entry selected" />
                    </div>
                    <x-ts-button icon="arrow-right" position="right"
                        wire:click="rightAction"
                        :disabled="$hasRight"
                        :color="$hasRight ? 'gray' : 'primary'"
                        loading="rightAction"
                        class="w-full justify-center">RIGHT</x-ts-button>
                </div>
            </x-ts-card>
        </div>

        <div class="mt-4">
            <x-ts-card loading="derbyId">
                <x-slot:header>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 w-full">
                        <h3 class="font-semibold text-gray-800 dark:text-gray-200">Available entries</h3>
                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
                            <div class="w-full sm:w-40">
                                <x-ts-select.styled
                                    wire:key="select-cat-filter-{{ $derbyId }}"
                                    wire:model.live="categoryFilter"
                                    :options="[
                                        ['label' => 'All Categories', 'value' => ''],
                                        ['label' => 'COCK', 'value' => 'COCK'],
                                        ['label' => 'STAG 1', 'value' => 'STAG 1'],
                                        ['label' => 'STAG 2', 'value' => 'STAG 2'],
                                        ['label' => 'BULLSTAG', 'value' => 'BULLSTAG'],
                                    ]"
                                    select="label:label|value:value"
                                    :placeholders="['default' => 'Filter Category']" 
                                />
                            </div>
                            <div class="w-full sm:w-72">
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
                        </div>
                    </div>
                </x-slot:header>
                <div class="table-responsive-wrapper">
                    <x-ts-table :headers="$poolEntriesHeader" :rows="$this->availableEntries" striped :$sort paginate compact>
                        @interact('column_entry_name', $row)
                            <div class="flex items-center gap-2 whitespace-nowrap font-semibold text-xs sm:text-sm">
                                {{ $row->entry?->entry_name }}
                            </div>
                        @endinteract
                        @interact('column_category', $row)
                            @php
                                $cat = strtoupper($row->category ?? $row->entry?->category ?? '');
                                $badgeClass = match($cat) {
                                    'COCK' => 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800',
                                    'STAG 1' => 'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-950/60 dark:text-purple-300 dark:border-purple-800',
                                    'STAG 2' => 'bg-fuchsia-100 text-fuchsia-800 border-fuchsia-200 dark:bg-fuchsia-950/60 dark:text-fuchsia-300 dark:border-fuchsia-800',
                                    'STAG' => 'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-950/60 dark:text-purple-300 dark:border-purple-800',
                                    'BULLSTAG' => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
                                    default => 'bg-gray-100 text-gray-700 border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700',
                                };
                            @endphp
                            @if($cat)
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-bold border {{ $badgeClass }}">
                                    {{ $cat }}
                                </span>
                            @else
                                <span class="text-xs text-gray-400 italic">-</span>
                            @endif
                        @endinteract
                        @interact('column_place', $row)
                            <div class="flex items-center gap-2 whitespace-nowrap text-xs sm:text-sm text-gray-600 dark:text-gray-400">
                                {{ $row->entry?->place }}
                            </div>
                        @endinteract
                        @interact('column_owner', $row)
                            <div class="flex items-center gap-2 whitespace-nowrap text-xs sm:text-sm text-gray-600 dark:text-gray-300">
                                {{ $row->entry?->owner }}
                            </div>
                        @endinteract
                        @interact('column_wing_band', $row)
                            <span class="whitespace-nowrap text-xs sm:text-sm">{{ $row->wing_band }}</span>
                        @endinteract
                        @interact('column_weight', $row)
                            <span class="font-semibold whitespace-nowrap text-xs sm:text-sm">{{ $row->weight }}</span>
                        @endinteract
                        @interact('column_action', $row)
                            <x-ts-button sm wire:click="selectEntry('{{ addslashes($row->entry?->entry_name ?? '') }}', {{ $row->id }})"
                                loading="selectEntry('{{ addslashes($row->entry?->entry_name ?? '') }}', {{ $row->id }})">SELECT</x-ts-button>
                        @endinteract
                    </x-ts-table>
                </div>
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
