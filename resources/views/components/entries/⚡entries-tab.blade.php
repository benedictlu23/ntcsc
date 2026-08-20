<?php

use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Database\Eloquent\Builder;
use TallStackUi\Traits\Interactions;
use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Services\Entry\EntryService;
//add carbon for date formatting
use Carbon\Carbon;

use App\Models\Settings\SystemParameter;






new class extends Component
{
    use WithPagination;
    use Interactions;

    public ?string $search = null;
    public ?array $dates = null;
    public ?int $quantity = 10;
    public $entryDetailsRow = [];
    public $registeredEntryRow = [];


    //validation rules
    protected array $rules = [
        'entryName' => 'required|string|max:255',
        'owner' => 'required|string|max:255',
        'place' => 'required|string|max:255',
        'derbyId' => 'required|exists:derbies,id',
    ];

    // variable
    public 
        $viewSlide = false,
        $schedule = 'N/A',
        $maxEntryNumber = 0,
        $derbyType = 'N/A',
        $description,
        $derbyId,
        $totalRegisteredEntries = 0;

        // derby form modal
        public $derbyFormModal = false;
    // ENTRY DETAILS
    public 
        $entryName,
        $owner,
        $place;


    public array $sort = [
            'column' => 'created_at',
            'direction' => 'desc',
        ];

    public function updatedDerbyId($value)
    {
        $this->entryDetailsRow = [];
        $derby = Derby::find($value);
        if ($derby) {
            $this->derbyId = $derby->id;
            $this->description = $derby->description;
            $this->schedule = Carbon::parse($derby->schedule)->format('M. j, Y');
            $this->maxEntryNumber = $derby->max_entry;
            $this->derbyType = $derby->type ? $derby->type->value : 'N/A';
            $rows = $this->maxEntryNumber;
            $this->refreshRegisteredEntries();
            while ($rows > 0) {
                $this->entryDetailsRow[] = [
                    'entry_no' => $this->maxEntryNumber - $rows + 1,
                    'weight' => '',
                    'wing_band' => '',
                ];
                $rows--;
            }
        } else {
            $this->derbyId = null;
            $this->description = null;
            $this->schedule = 'N/A';
            $this->maxEntryNumber = 0;
            $this->derbyType = 'N/A';
            $this->entryDetailsRow = [];
        }
    }

    public function refreshRegisteredEntries()
    {
        if ($this->derbyId) {
            $this->registeredEntryRow = Derby::find($this->derbyId)->entries()->get();
            $this->totalRegisteredEntries = count($this->registeredEntryRow);
        } else {
            $this->registeredEntryRow = [];
            $this->totalRegisteredEntries = 0;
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

    public function with(): array
    {
        set_time_limit(300); 

        return [
            'headers' => [
                ['index' => 'derby_id', 'label' => 'derby title' ,  'sortable' => false],
                ['index' => 'entry_name', 'label' => 'entry name'],
                ['index' => 'owner', 'label' => 'owner'],
                ['index' => 'place', 'label' => 'place' ],
                ['index' => 'created_by', 'label' => 'Created By' ,  'sortable' => false],
                ['index' => 'created_at', 'label' => 'date created' ],
                ['index' => 'action', 'label' => 'action' ],


            ],
            'entryDetailsHeader' => [
                ['index' => 'entry_no', 'label' => 'entry no.'],
                ['index' => 'weight', 'label' => 'weight'],
                ['index' => 'wing_band', 'label' => 'wing band' ],
            ],
             'registeredEntriesHeader' => [
                ['index' => 'entry_name', 'label' => 'entry name'],
                ['index' => 'owner', 'label' => 'owner'],
                ['index' => 'place', 'label' => 'place' ],
                ['index' => 'action', 'label' => 'action' ],
            ],
            'rows' => Entry::query()
                ->when($this->search, function (Builder $query) {
                    return $query->where('entry_name', 'like', "%{$this->search}%");
                })
                ->when($this->dates, function (Builder $query) {
                    if (is_array($this->dates) && count($this->dates) === 2 && !empty($this->dates[0]) && !empty($this->dates[1])) {
                        return $query->whereBetween('created_at', $this->dates);
                    }
                })
                ->orderBy(...array_values($this->sort))
                ->paginate($this->quantity)
                ->withQueryString()
        ];
    }
};
?>

<div>
    <div class="w-full mb-6">
        <div class="grid grid-cols-2 gap-3 mb-3">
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
        <div class="grid grid-cols-2 gap-3">
                <div class="col-span-2 w-full">
                    <x-ts-card>
                        <div class="grid grid-cols-2 gap-3">
                            <x-ts-card>
                                <x-ts-table :headers="$entryDetailsHeader" :rows="$entryDetailsRow" striped loading>
                                    @interact('column_weight', $row)
                                        <x-ts-input wire:model="entryDetailsRow.{{ $loop->index }}.weight" placeholder="Enter weight" />
                                    @endinteract
                                    @interact('column_wing_band', $row)
                                        <x-ts-input wire:model="entryDetailsRow.{{ $loop->index }}.wing_band" placeholder="Enter wing band" />
                                    @endinteract
                                </x-ts-table>
                            </x-ts-card>
                            <x-ts-card>
                                <x-ts-input label="Entry Name" wire:model="entryName" />
                                <x-ts-input label="Owner" wire:model="owner" />
                                <x-ts-input label="Place" wire:model="place" />
                                <div class="flex justify-end mt-3">
                                    <x-ts-button wire:click="createEntryAction" loading="createEntryAction">
                                        @lang('Save Entry')
                                    </x-ts-button>
                                </div>
                            </x-ts-card>
                        </div>
                    </x-ts-card>
                </div>
                <div class="col-span-2">
                        <x-ts-card header="Registered Entries">
                        <x-ts-table :headers="$registeredEntriesHeader" :rows="$registeredEntryRow" striped loading expandable>
                            @interact('column_action', $row)
                                <x-ts-dropdown icon="ellipsis-vertical" static lg>
                                        <x-ts-dropdown.items text="Edit" icon="pencil-square" />
                                        <x-ts-dropdown.items text="Delete" icon="x-mark" />
                                </x-ts-dropdown>
                            @endinteract
                            @interact('sub_table', $row)
                                    <div class="p-4 bg-blue-50/50 rounded-lg border border-blue-100">
                                    <h4 class="text-xs font-bold mb-3 uppercase text-blue-800">Entry Details</h4>
                                    <table class="w-full text-xs">
                                        <thead>
                                            <tr class="text-gray-600 border-b border-blue-200">
                                                <th class="p-2 text-left">WEIGHT</th>
                                                <th class="p-2 text-left">WING BAND</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($row->entryDetails as $detail)
                                                <tr class="border-b border-blue-100 last:border-0">
                                                    <td class="p-2 text-lg">{{ $detail->weight }}</td>
                                                    <td class="p-2 text-lg">{{ $detail->wing_band }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endinteract
                        </x-ts-table>
                        </x-ts-card>
                </div>
        </div>
    </div>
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
