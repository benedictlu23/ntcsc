<?php

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use TallStackUi\Traits\Interactions;
use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\EntryDetail;
use App\Services\Match\MatchService;
//add carbon for date formatting
use Carbon\Carbon;
use App\Models\DerbyMatchUp\MatchUp;

use App\Models\Settings\SystemParameter;






new class extends Component
{
    use WithPagination;
    use Interactions;

    public ?string $search = null;
    public ?array $dates = null;
    public array $sort = [ 
        'column' => 'weight',
        'direction' => 'asc',
    ];
    public ?int $quantity = 25;
    public $matchedEntriesRow = [];
    public $availableEntriesRow = [];

    public 
        $derbyId,$description,
        $viewSlide=false,
        $schedule = 'N/A',
        $maxEntryNumber = 0,
        $derbyType = 'N/A',
        $totalRegisteredEntries = 0,
        $hasRight= true,
        $hasLeft = true,
        $selectedEntryDtlId,
        $selectedEntryName,
        $remarks,
        $selectedMatchId;


    //validation rules
    protected array $rules = [
        'entryName' => 'required|string|max:255',
        'owner' => 'required|string|max:255',
        'place' => 'required|string|max:255',
        'derbyId' => 'required|exists:derbies,id',
    ];

  
    public function selectEntry($entryName,$id)
    {
        $this->selectedEntryDtlId = $id;
        $this->selectedEntryName = $entryName;

    }

    public function updatedDerbyId($value)
    {
        $derby = Derby::find($value);
        if ($derby) {
            $this->availableEntriesRow = [];
            $this->matchedEntriesRow = [];
            $this->derbyId = $derby->id;
            $this->description = $derby->description;
            $this->schedule = Carbon::parse($derby->schedule)->format('M. j, Y');
            $this->maxEntryNumber = $derby->max_entry;
            $this->derbyType = $derby->type ? $derby->type->value : 'N/A';
            $this->totalRegisteredEntries = $derby->entries()->get()->count();
            $endtryIds = $derby->entries()->get()->pluck('id');

            $this->matchedEntriesRow = $derby->matches->map(function ($match) {
            // Key details by position ('LEFT' vs 'RIGHT')
            $left  = $match->matchDetails->firstWhere('position', 'LEFT');
            $right = $match->matchDetails->firstWhere('position', 'RIGHT');

            $leftWeight  = $left?->entryDetail?->weight ?? 0;
            $rightWeight = $right?->entryDetail?->weight ?? 0;
            $gap = ($left && $right) ? abs($leftWeight - $rightWeight) : 0;
            return [
                'match_id'    => $match->id,
                'match_no'    => $match->match_number,
                'entry_1_id'  => $left?->entry_dtl_id,
                'entry_1'     => $left ? "{$left->entryDetail->entry->entry_name} ({$left->entryDetail->entry->owner})" : '',
                'weight_1'    => $leftWeight,
                'wing_band_1' => $left?->entryDetail?->wing_band ?? '-',
                'weight_gap'  => $gap,
                'entry_2_id'  => $right?->entry_dtl_id,
                'entry_2'     => $right ? "{$right->entryDetail->entry->entry_name} ({$right->entryDetail->entry->owner})" : '',
                'weight_2'    => $rightWeight,
                'wing_band_2' => $right?->entryDetail?->wing_band ?? '-',
                'status'      => $match->status,
                'highlight'     => $gap > 30 ? 'red' : null,
            ];
            })->toArray();

            $activeUnmatch = $derby->matches->firstWhere('status', 'UNMATCHED');
            if (! $activeUnmatch) {
            // No open match exists yet: both buttons are enabled so the user can pick either side to start
            $this->hasLeft  = false;
            $this->hasRight = false;
            } else {
                $hasLeft  = $activeUnmatch->matchDetails->contains('position', 'LEFT');
                $hasRight = $activeUnmatch->matchDetails->contains('position', 'RIGHT');

                // If LEFT is already filled, disable LEFT button ($left = true) to force taking the RIGHT slot
                $this->hasLeft  = $hasLeft;
                
                // If RIGHT is already filled, disable RIGHT button ($right = true) to force taking the LEFT slot
                $this->hasRight = $hasRight;
            }
            
        } else {
            $this->derbyId = null;
            $this->description = null;
            $this->schedule = 'N/A';
            $this->maxEntryNumber = 0;
            $this->derbyType = 'N/A';
            $this->availableEntriesRow = [];
            $this->matchedEntriesRow= [];
            $this->hasRight = true;
            $this->hasLeft = true;
        }
    }


    public function createEntryAction()
    {
        $validated = $this->validate();
        $this->dialog()
        ->question('Save Entry?', 'Are you sure to save this entry?')
        ->confirm(
            'Confirm',
            'createEntry', //pass a function to call
            )
        ->cancel('Cancel')
        ->send();
    }
    public function createEntry(EntryService $entryService)
    {
        try {
            $data = [
                'derby_id' => $this->derbyId,
                'entry_name' => $this->entryName,
                'owner' => $this->owner,
                'place' => $this->place,
                'entry_details' => $this->entryDetailsRow,
                'created_by' => auth()->user()->id,
            ];

            $entry = $entryService->createEntry($data);
            $this->reset(['entryName', 'owner', 'place']);
            // Reset entry details row
            $this->entryDetailsRow = [];
            $rows = $this->maxEntryNumber;
            while ($rows > 0) {
                $this->entryDetailsRow[] = [
                    'entry_no' => $this->maxEntryNumber - $rows + 1,
                    'weight' => '',
                    'wing_band' => '',
                ];
                $rows--;
            }
            $this->derbyFormModal = false;
            $this->toast()
                ->success('Entry Created', 'The entry ' . $entry->entry_name . ' has been created successfully.')
                ->send();
            $this->refreshRegisteredEntries();

        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while creating the entry: ' . $e->getMessage())
                ->send();
        }
    }

    public function rightAction()
    {
        try{
        if($this->selectedEntryName)
        {    
            $service = app(MatchService::class);
                $payload = [
                    'derby_id' => $this->derbyId,
                    'entry_dtl_id'  => $this->selectedEntryDtlId,
                    'remarks'   => $this->remarks,
                ];
                $service->addToRight($payload);
            if($this->hasRight)
            {
                $this->hasRight = true;
                $this->hasLeft = false;
            }else{
                $this->hasRight = false;
                $this->hasLeft = true;
            }
            $this->selectedEntryName = null;
            $this->selectedEntryDtlId = null;
            
             
            $this->refreshData();
            }

        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while creating the derby: ' . $e->getMessage())
                ->send();
        }
    }
    public function leftAction()
    {
         if($this->selectedEntryName)
        { 
            $service = app(MatchService::class);
            $payload = [
                'derby_id' => $this->derbyId,
                'entry_dtl_id'  => $this->selectedEntryDtlId,
                'remarks'   => $this->remarks,
            ];
            $service->addToLeft($payload);
            if($this->hasLeft)
            {
                $this->hasRight = false;
                $this->hasLeft = true;
            }else{
                $this->hasRight = true;
                $this->hasLeft = false;
            }
            $this->selectedEntryName = null;
            $this->selectedEntryDtlId = null;

            
            $this->refreshData();
            
        }
    }

    public function refreshData()
    {
        $derby = Derby::find($this->derbyId);
            $this->matchedEntriesRow = $derby->matches->map(function ($match) {
            // Key details by position ('LEFT' vs 'RIGHT')
            $left  = $match->matchDetails->firstWhere('position', 'LEFT');
            $right = $match->matchDetails->firstWhere('position', 'RIGHT');

            $leftWeight  = $left?->entryDetail?->weight ?? 0;
            $rightWeight = $right?->entryDetail?->weight ?? 0;
            $gap = ($left && $right) ? abs($leftWeight - $rightWeight) : 0;

            return [
                'match_id'    => $match->id,
                'match_no'    => $match->match_number,
                'entry_1_id'  => $left?->entry_dtl_id,
                'entry_1'     => $left ? "{$left->entryDetail->entry->entry_name} ({$left->entryDetail->entry->owner})" : '',
                'weight_1'    => $leftWeight,
                'wing_band_1' => $left?->entryDetail?->wing_band ?? '-',
                'weight_gap'  => $gap,
                'entry_2_id'  => $right?->entry_dtl_id,
                'entry_2'     => $right ? "{$right->entryDetail->entry->entry_name} ({$right->entryDetail->entry->owner})" : '',
                'weight_2'    => $rightWeight,
                'wing_band_2' => $right?->entryDetail?->wing_band ?? '-',
                'status'      => $match->status,
                'highlight'     => $gap > 30 ? 'red' : null,

            ];
            })->toArray();

            $activeUnmatch = $derby->matches->firstWhere('status', 'UNMATCHED');
            if (! $activeUnmatch) {
            // No open match exists yet: both buttons are enabled so the user can pick either side to start
            $this->hasLeft  = false;
            $this->hasRight = false;
            } else {
                $hasLeft  = $activeUnmatch->matchDetails->contains('position', 'LEFT');
                $hasRight = $activeUnmatch->matchDetails->contains('position', 'RIGHT');

                // If LEFT is already filled, disable LEFT button ($left = true) to force taking the RIGHT slot
                $this->hasLeft  = $hasLeft;
                
                // If RIGHT is already filled, disable RIGHT button ($right = true) to force taking the LEFT slot
                $this->hasRight = $hasRight;
            }
    }

    public function backToLineAction(int $id, int $matchNumber)
    {
        $this->selectedMatchId = $id;
        $this->dialog()
        ->question('Back to line-up?', 'Set match number #'.$matchNumber.' back to line-up?')
        ->confirm(
            'Confirm',
            'backToLineup', //pass a function to call
            )
        ->cancel('Cancel')
        ->send();
    }
    public function backToLineup(MatchService $service)
    {
        try{
        $backToLineup = $service->backToLineup($this->selectedMatchId);
        $this->toast()
                ->success('Matched restored to line-up', 'Match restored to line-up successfully')
                ->send();
        $this->refreshData();
        }catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while applying action : ' . $e->getMessage())
                ->send();
        }
    }

    public function swapPositonAction(int $id, int $matchNumber)
    {
        $this->selectedMatchId = $id;
        $this->dialog()
        ->question('Swap position?', 'Match number #'.$matchNumber.' swap position?')
        ->confirm(
            'Confirm',
            'swapPosition', //pass a function to call
            )
        ->cancel('Cancel')
        ->send();
    }
    public function swapPosition(MatchService $service)
    {
        try{
            $swap = $service->swapPosition($this->selectedMatchId);
            $this->toast()
                    ->success('Matched swapped', 'Match was swapped successfully')
                    ->send();
            $this->refreshData();
        }catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while applying action : ' . $e->getMessage())
                ->send();
        }
    }

    public function with(): array
    {

        return [
            'poolEntriesHeader' => [
                ['index' => 'entry_name', 'label' => 'entry name' ,  'sortable' => false],
                ['index' => 'owner', 'label' => 'owner','sortable' => false],
                ['index' => 'place', 'label' => 'place','sortable' => false],
                ['index' => 'wing_band', 'label' => 'wing band'],
                ['index' => 'weight', 'label' => 'weight'],
                ['index' => 'action', 'label' => 'action' ],


            ],
            'matchedEntriesHeader' => [
                ['index' => 'match_no', 'label' => 'match no.'],
                ['index' => 'entry_1', 'label' => 'entry'],
                ['index' => 'wing_band_1', 'label' => 'wing band' ],
                ['index' => 'weight_1', 'label' => 'weight'],
                ['index' => 'weight_gap', 'label' => 'gap'],
                ['index' => 'weight_2', 'label' => 'weight'],
                ['index' => 'wing_band_2', 'label' => 'wing band' ],
                ['index' => 'entry_2', 'label' => 'entry'],
                ['index' => 'action', 'label' => 'action'],
            ],
        ];
    }

    #[Computed]
    public function availableEntries(): LengthAwarePaginator
    {
        if (! $this->derbyId) {
            return new LengthAwarePaginator([], 0, $this->quantity ?? 25);
        }

        $endtryIds = Derby::find($this->derbyId)->entries()->get()->pluck('id');

        return EntryDetail::query()
            ->whereIn('entry_id', $endtryIds)
            ->where('weight', '!=', '')
            ->whereDoesntHave('matchDetails')
            ->orderBy(...array_values($this->sort))
            ->paginate($this->quantity)
            ->withQueryString();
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
                        'empty'   => 'No derby  found',
                    ]"  />
                    <x-ts-input wire:model="description" readonly>
                        <x-slot:suffix button>
                            <x-ts-button text="More details" sm wire:click="$toggle('viewSlide')" :disabled="!$derbyId"/>
                        </x-slot:suffix>
                    </x-ts-input>
                </div>
                <x-ts-card header="Matched entries" loading>
                    <x-ts-table :headers="$matchedEntriesHeader" :rows="$matchedEntriesRow" highlight striped>

                        @interact('column_action', $row)
                        <x-ts-dropdown icon="ellipsis-vertical">
                            <x-ts-dropdown.items icon="arrow-uturn-down" text="Back to line-up" wire:click="backToLineAction({{$row['match_id']}} , {{$row['match_no']}})"/>
                            <x-ts-dropdown.items icon="arrows-right-left" text="Swap position" wire:click="swapPositonAction({{$row['match_id']}} , {{$row['match_no']}})"/>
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
                            loading="left">LEFT</x-ts-button>
                            <x-ts-input readonly label="Selected Entry" wire:model="selectedEntryName"/>
                            <x-ts-button icon="arrow-right" position="right" 
                            wire:click="rightAction"
                            :disabled="$hasRight"
                            :color="$hasRight ? 'gray' : 'primary'" 
                            loading="right">RIGHT</x-ts-button>
                        </div>
                    </x-ts-card>
                </div>
                <div class="mt-4">
                    <x-ts-card header="Available entries" loading="derbyId">
                                <x-ts-table :headers="$poolEntriesHeader" :rows="$this->availableEntries" striped :$sort paginate   >
                            @interact('column_place', $row)
                                <div class="flex items-center gap-2">
                                    {{ $row->entry->place }}
                                </div>
                            @endinteract
                            @interact('column_entry_name', $row)
                                <div class="flex items-center gap-2">
                                    {{ $row->entry->entry_name }}
                                </div>
                            @endinteract
                            @interact('column_owner', $row)
                                <div class="flex items-center gap-2">
                                    {{ $row->entry->owner }}
                                </div>
                            @endinteract
                            @interact('column_action', $row)
                                <x-ts-button wire:click="selectEntry('{{$row->entry->entry_name}}', {{$row->id}})" 
                                    loading="selectEntry('{{$row->entry->entry_name}}', {{$row->id}})">SELECT</x-ts-button>
                            @endinteract
                            
                        </x-ts-table>
                    </x-ts-card>  
                </div>
            
    </div>

    <x-ts-modal wire="derbyFormModal" title="Create Derby" lg center z-index="z-5">
        <div class="grid gap-3">
            <x-ts-input label="Derby Title *" wire:model="derbyTitle"/>
            <x-ts-date label="Schedule *" format="DD [of] MMMM [of] YYYY" wire:model="schedule"/>
            <div class="grid gap-3">
                <x-ts-number label="Max Entries *" wire:model="maxEntries"/>
                <x-ts-select.styled
                    :request="route('api.active.derby-types', ['screen_id' => 1])"
                    wire:model="derbyTypeId"
                    select="label:value|value:id"
                    label="Derby Type *"
                    :placeholders="[
                        'default' => 'Select type',
                        'empty'   => 'No derby types found',
                    ]"  />
            </div>
            <x-ts-textarea label="Description" wire:model="description" count resize maxlength="100"/>
        </div>
        <x-slot:footer>
            <div class="flex justify-end gap-3">
                <x-ts-button flat sm wire:click="$toggle('derbyFormModal')">CANCEL</x-ts-button>
                <x-ts-button sm wire:click="createDerbyAction" loading="createDerbyAction">CREATE</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    <x-ts-slide wire="viewSlide">
       <div class="grid gap-3">
            <x-ts-stats title="Type" :number="$derbyType" />
            <x-ts-stats title="Max Entry Number" :number="$maxEntryNumber" animated/>
            <x-ts-stats title="Total Registered Entries" :number="$totalRegisteredEntries" />
            <x-ts-stats title="Schedule" :number="$schedule" />
       </div>
    </x-ts-slide>
    <x-ts-back-to-top lg/>
</div>
