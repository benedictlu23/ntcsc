<?php

use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Database\Eloquent\Builder;
use TallStackUi\Traits\Interactions;
use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyEntry\AdjustmentLog;
use App\Services\Entry\EntryService;
use Carbon\Carbon;
use App\Models\Settings\SystemParameter;
use Livewire\Attributes\Computed;
use Illuminate\Pagination\LengthAwarePaginator;


new class extends Component
{
    use WithPagination;
    use Interactions;

    public ?string $search = null;
    public ?array $dates = null;
    public ?int $quantity = 10;
    public $entryDetailsRow = [];
    // public $registeredEntryRow = [];


    //validation rules
    protected array $rules = [
        'entryName' => 'required|string|max:255',
        'owner' => 'required|string|max:255',
        'place' => 'required|string|max:255',
        'derbyId' => 'required|exists:derbies,id',
        'entryDetailsRow.*.category' => 'nullable|string|max:255',
        'entryDetailsRow.*.weight' => 'nullable',
        'entryDetailsRow.*.wing_band' => 'nullable|string|max:255',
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

    // EDIT ENTRY STATE
    public bool $editEntryModal = false;
    public ?int $editingEntryId = null;
    public $editEntryName;
    public $editOwner;
    public $editPlace;
    public array $editEntryDetailsRow = [];

    // AUDIT LOGS STATE
    public bool $showLogsModal = false;
    public $selectedEntryLogs = [];
    public ?string $selectedEntryNameForLogs = null;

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
            // $this->refreshRegisteredEntries();
            while ($rows > 0) {
                $this->entryDetailsRow[] = [
                    'entry_no' => $this->maxEntryNumber - $rows + 1,
                    'weight' => '',
                    'wing_band' => '',
                    'category' => 'COCK',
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

    // public function refreshRegisteredEntries()
    // {
    //     if ($this->derbyId) {
    //         $this->registeredEntryRow = Derby::find($this->derbyId)->entries()
    //             ->with('entryDetails')
    //             ->when($this->search, function (Builder $query) {
    //                 return $query->where('entry_name', 'like', "%{$this->search}%")->orWhere('owner', 'like', "%{$this->search}%");
    //             })
    //             ->get();
    //         $this->totalRegisteredEntries = count($this->registeredEntryRow);
    //     } else {
    //         $this->registeredEntryRow = [];
    //         $this->totalRegisteredEntries = 0;
    //     }
    // } 

    #[Computed]
    public function registeredEntryRow() : LengthAwarePaginator
    {
        if($this->derbyId){
            return Derby::find($this->derbyId)->entries()
                ->with('entryDetails')
                ->when($this->search, function (Builder $query) {
                    return $query->where('entry_name', 'like', "%{$this->search}%")->orWhere('owner', 'like', "%{$this->search}%");
                })
                ->orderBy(...array_values($this->sort))
                ->paginate($this->quantity)
                ->withQueryString();
            $this->totalRegisteredEntries = count($this->registeredEntryRow);
        } else {
            $this->registeredEntryRow = [];
            $this->totalRegisteredEntries = 0;
            return new LengthAwarePaginator([], 0, $this->quantity ?? 25);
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
                    'category' => 'COCK',
                ];
                $rows--;
            }
            $this->derbyFormModal = false;
            $this->toast()
                ->success('Entry Created', 'The entry ' . $entry->entry_name . ' has been created successfully.')
                ->send();
            // $this->refreshRegisteredEntries();

        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while creating the entry: ' . $e->getMessage())
                ->send();
        }
    }

    public function openEditModal($entryId)
    {
        $entry = Entry::with('entryDetails')->find($entryId);
        if (!$entry) {
            $this->toast()->error('Error', 'Entry not found.')->send();
            return;
        }

        $this->editingEntryId = $entry->id;
        $this->editEntryName = $entry->entry_name;
        $this->editOwner = $entry->owner;
        $this->editPlace = $entry->place;

        $this->editEntryDetailsRow = $entry->entryDetails->map(function ($detail, $index) {
            return [
                'id' => $detail->id,
                'entry_no' => $index + 1,
                'weight' => (string)($detail->weight ?? ''),
                'wing_band' => (string)($detail->wing_band ?? ''),
                'category' => (string)($detail->category ?: 'COCK'),
            ];
        })->toArray();

        $this->editEntryModal = true;
    }

    public function updateEntry(EntryService $entryService)
    {
        $this->validate([
            'editEntryName' => 'required|string|max:255',
            'editOwner' => 'required|string|max:255',
            'editPlace' => 'required|string|max:255',
            'editEntryDetailsRow' => 'nullable|array',
            'editEntryDetailsRow.*.weight' => 'nullable',
            'editEntryDetailsRow.*.wing_band' => 'nullable|string|max:255',
            'editEntryDetailsRow.*.category' => 'nullable|string|max:255',
        ], [
            'editEntryName.required' => 'The entry name field is required.',
            'editOwner.required' => 'The owner field is required.',
            'editPlace.required' => 'The place field is required.',
        ]);

        try {
            if (!$this->editingEntryId) {
                $this->toast()->error('Error', 'No entry selected for editing.')->send();
                return;
            }

            $data = [
                'entry_name' => $this->editEntryName,
                'owner' => $this->editOwner,
                'place' => $this->editPlace,
                'entry_details' => $this->editEntryDetailsRow,
            ];

            $updatedEntry = $entryService->updateEntry(
                $this->editingEntryId,
                $data,
                auth()->id() ?? 1,
                request()->ip()
            );

            $this->editEntryModal = false;
            $entryName = $updatedEntry->entry_name;
            $this->reset(['editingEntryId', 'editEntryName', 'editOwner', 'editPlace', 'editEntryDetailsRow']);

            $this->toast()
                ->success('Entry Updated', 'The entry "' . $entryName . '" and its rooster details have been updated successfully.')
                ->send();

            // $this->refreshRegisteredEntries();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while updating the entry: ' . $e->getMessage())
                ->send();
        }
    }

    public function downloadEntriesPdf()
    {
        try {
            if (!$this->derbyId) {
                $this->toast()->warning('Select Derby', 'Please select a derby first to export entries.')->send();
                return;
            }

            $derby = Derby::with(['entries.entryDetails', 'type'])->find($this->derbyId);
            if (!$derby || $derby->entries->isEmpty()) {
                $this->toast()->warning('No Entries Found', 'There are no registered entries to export for this derby.')->send();
                return;
            }

            $data = [
                'derby' => [
                    'id' => $derby->id,
                    'title' => $derby->title,
                    'description' => $derby->description,
                    'type' => $derby->type?->value ?? 'N/A',
                    'max_entry' => $derby->max_entry ?? 0,
                    'schedule' => $derby->schedule ? Carbon::parse($derby->schedule)->format('F d, Y') : 'N/A',
                ],
                'entries' => $derby->entries->map(function ($entry, $idx) {
                    return [
                        'entry_no' => $idx + 1,
                        'id' => $entry->id,
                        'entry_name' => $entry->entry_name,
                        'owner' => $entry->owner,
                        'place' => $entry->place,
                        'category' => $entry->category ?? '-',
                        'created_at' => $entry->created_at ? Carbon::parse($entry->created_at)->format('M d, Y h:i A') : '-',
                        'cocks' => $entry->entryDetails->map(function ($d, $cockIdx) {
                            return [
                                'rooster_no' => $cockIdx + 1,
                                'weight' => $d->weight ?: '-',
                                'wing_band' => $d->wing_band ?: '-',
                                'category' => $d->category ?: '-',
                            ];
                        })->toArray(),
                    ];
                })->toArray(),
                'total_entries' => $derby->entries->count(),
                'generated_at' => Carbon::now()->format('F d, Y h:i A'),
            ];

            $derbySlug = \Illuminate\Support\Str::slug($derby->title ?: 'derby');
            $filename = "entries-list-{$derbySlug}.pdf";

            $pdfContent = \Spatie\LaravelPdf\Support\pdf()
                ->view('pdf.entries-list', $data)
                ->format('a4')
                ->generatePdfContent();

            return response()->streamDownload(function () use ($pdfContent) {
                echo $pdfContent;
            }, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Throwable $e) {
            $this->toast()->error('Export Failed', 'An error occurred while generating PDF: ' . $e->getMessage())->send();
        }
    }

    public function updateEntryAction(EntryService $entryService)
    {
        $this->updateEntry($entryService);
    }

    public function viewLogs($entryId)
    {
        $entry = Entry::with(['adjustmentLogs.user'])->find($entryId);
        if (!$entry) {
            $this->toast()->error('Error', 'Entry not found.')->send();
            return;
        }

        $this->selectedEntryNameForLogs = $entry->entry_name;
        $this->selectedEntryLogs = $entry->adjustmentLogs;
        $this->showLogsModal = true;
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
                ['index' => 'category', 'label' => 'category' ],
            ],
            'registeredEntriesHeader' => [
                ['index' => 'entry_name', 'label' => 'entry name'],
                ['index' => 'owner', 'label' => 'owner'],
                ['index' => 'place', 'label' => 'place' ],
                ['index' => 'action', 'label' => 'action' ],
            ],
            'rows' => Entry::query()
                ->when($this->search, function (Builder $query) {
                    return $query->where(function ($q) {
                        $q->where('entry_name', 'like', "%{$this->search}%")
                          ->orWhere('owner', 'like', "%{$this->search}%");
                    });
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
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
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

        <div class="space-y-4">
            <div class="w-full">
                <x-ts-card>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                        <div class="lg:col-span-2">
                            <x-ts-card header="Rooster Entry Details">
                                <div class="table-responsive-wrapper max-h-80 overflow-y-auto custom-scrollbar">
                                    <x-ts-table :headers="$entryDetailsHeader" :rows="$entryDetailsRow" striped loading compact>
                                        @interact('column_entry_no', $row)
                                            <span class="font-bold text-gray-500 text-xs sm:text-sm">#{{ $row['entry_no'] }}</span>
                                        @endinteract
                                        @interact('column_weight', $row)
                                            <x-ts-input wire:model="entryDetailsRow.{{ $loop->index }}.weight" placeholder="Enter weight" sm />
                                        @endinteract
                                        @interact('column_wing_band', $row)
                                            <x-ts-input wire:model="entryDetailsRow.{{ $loop->index }}.wing_band" placeholder="Enter wing band" sm />
                                        @endinteract
                                        @interact('column_category', $row)
                                            <x-ts-select.styled
                                                :request="route('api.cockfights.categories', ['screen_id' => 2])"
                                                wire:model="entryDetailsRow.{{ $loop->index }}.category"
                                                select="label:value|value:value"
                                                :placeholders="[
                                                    'default' => 'Select category',
                                                    'empty'   => 'No categories found',
                                                ]"  />
                                        @endinteract
                                    </x-ts-table>
                                </div>
                            </x-ts-card>
                        </div>
                            
                        
                        <x-ts-card header="Entry Information">
                            <div class="space-y-3">
                                <x-ts-input label="Entry Name *" wire:model="entryName" placeholder="Enter entry name" />
                                <x-ts-input label="Owner *" wire:model="owner" placeholder="Enter owner name" />
                                <x-ts-input label="Place *" wire:model="place" placeholder="Enter place / address" />
                                <div class="flex justify-end pt-2">
                                    <x-ts-button wire:click="createEntryAction" loading="createEntryAction" class="w-full sm:w-auto">
                                        @lang('Save Entry')
                                    </x-ts-button>
                                </div>
                            </div>
                        </x-ts-card>
                    </div>
                </x-ts-card>
            </div>

            <div class="w-full">
                <x-ts-card header="Registered Entries" loading>
                    <div class="table-responsive-wrapper">
                        <x-ts-table 
                            :headers="$registeredEntriesHeader" 
                            :rows="$this->registeredEntryRow" 
                            striped 
                            expandable 
                            filter
                            paginate
                        >
                            @interact('column_entry_name', $row)
                                <span class="font-semibold text-gray-900 dark:text-gray-100 text-xs sm:text-sm whitespace-nowrap">
                                    {{ $row->entry_name }}
                                </span>
                            @endinteract
                            @interact('column_owner', $row)
                                <span class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 whitespace-nowrap">
                                    {{ $row->owner }}
                                </span>
                            @endinteract
                            @interact('column_place', $row)
                                <span class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                    {{ $row->place }}
                                </span>
                            @endinteract
                            @interact('column_action', $row)
                                <x-ts-dropdown icon="ellipsis-vertical" static sm>
                                    <x-ts-dropdown.items text="Edit" icon="pencil-square" wire:click="openEditModal({{ $row->id }})" />
                                    <x-ts-dropdown.items text="Adjustment Logs" icon="clock" wire:click="viewLogs({{ $row->id }})" />
                                    <x-ts-dropdown.items text="Delete" icon="x-mark" color="rose" />
                                </x-ts-dropdown>
                            @endinteract
                            @interact('sub_table', $row)
                                <div class="p-3 sm:p-4 bg-blue-50/70 dark:bg-blue-950/30 rounded-xl border border-blue-100 dark:border-blue-900/50">
                                    <h4 class="text-xs font-bold mb-2 uppercase tracking-wider text-blue-800 dark:text-blue-300">Rooster Details</h4>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-xs sm:text-sm">
                                            <thead>
                                                <tr class="text-gray-500 dark:text-gray-400 border-b border-blue-200 dark:border-blue-800 text-[11px] uppercase">
                                                    <th class="p-2 text-left font-semibold">Rooster #</th>
                                                    <th class="p-2 text-left font-semibold">Weight</th>
                                                    <th class="p-2 text-left font-semibold">Wing Band</th>
                                                    <th class="p-2 text-left font-semibold">Category</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-blue-100 dark:divide-blue-900/40">
                                                @foreach($row->entryDetails as $detailIndex => $detail)
                                                    @php
                                                        $c = strtoupper($detail->category ?: 'COCK');
                                                        $badge = match($c) {
                                                            'COCK' => 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800',
                                                            'STAG' => 'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-950/60 dark:text-purple-300 dark:border-purple-800',
                                                            default => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
                                                        };
                                                    @endphp
                                                    <tr>
                                                        <td class="p-2 font-bold text-gray-500 text-xs">#{{ $detailIndex + 1 }}</td>
                                                        <td class="p-2 font-medium text-gray-800 dark:text-gray-200">{{ $detail->weight ?: '-' }}</td>
                                                        <td class="p-2 font-medium text-gray-800 dark:text-gray-200">{{ $detail->wing_band ?: '-' }}</td>
                                                        <td class="p-2">
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-bold border {{ $badge }}">
                                                                {{ $c }}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endinteract
                        </x-ts-table>
                    </div>
                </x-ts-card>
            </div>
        </div>
    </div>

    <!-- Edit Entry Modal -->
    <x-ts-modal wire="editEntryModal" title="Edit Entry & Rooster Details" size="4xl" center z-index="z-50">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-ts-card header="Rooster Details">
                <div class="overflow-x-auto max-h-72 overflow-y-auto custom-scrollbar">
                    <table class="w-full text-xs text-left border border-gray-200 dark:border-gray-700 rounded-lg">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 uppercase font-semibold sticky top-0 z-10">
                            <tr>
                                <th class="p-2 border-b border-gray-200 dark:border-gray-700 w-12">No.</th>
                                <th class="p-2 border-b border-gray-200 dark:border-gray-700">Weight</th>
                                <th class="p-2 border-b border-gray-200 dark:border-gray-700">Wing Band</th>
                                <th class="p-2 border-b border-gray-200 dark:border-gray-700 min-w-[130px]">Category</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach($editEntryDetailsRow as $index => $row)
                                <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-800/50">
                                    <td class="p-2 font-bold text-gray-500 text-xs sm:text-sm">
                                        #{{ $row['entry_no'] ?? ($index + 1) }}
                                    </td>
                                    <td class="p-1">
                                        <x-ts-input wire:model="editEntryDetailsRow.{{ $index }}.weight" placeholder="Weight" sm />
                                    </td>
                                    <td class="p-1">
                                        <x-ts-input wire:model="editEntryDetailsRow.{{ $index }}.wing_band" placeholder="Wing band" sm />
                                    </td>
                                    <td class="p-1">
                                        <x-ts-select.styled 
                                            wire:model="editEntryDetailsRow.{{ $index }}.category"
                                            :request="route('api.cockfights.categories', ['screen_id' => 2])"
                                            select="label:value|value:value"
                                            :placeholders="[
                                                'default' => 'Category',
                                                'empty'   => 'No categories',
                                            ]" sm />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ts-card>
            <x-ts-card header="Entry Information">
                <div class="space-y-3">
                    <x-ts-input label="Entry Name *" wire:model="editEntryName" placeholder="Enter entry name" />
                    <x-ts-input label="Owner *" wire:model="editOwner" placeholder="Enter owner name" />
                    <x-ts-input label="Place *" wire:model="editPlace" placeholder="Enter place / address" />
                </div>
            </x-ts-card>
        </div>
        <x-slot:footer>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 sm:gap-3 w-full sm:w-auto">
                <x-ts-button flat sm wire:click="$toggle('editEntryModal')" class="w-full sm:w-auto">CANCEL</x-ts-button>
                <x-ts-button sm wire:click="updateEntry" loading="updateEntry" class="w-full sm:w-auto">SAVE CHANGES</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    <!-- Adjustment Logs Modal -->
    <x-ts-modal wire="showLogsModal" :title="'Adjustment Logs: ' . ($selectedEntryNameForLogs ?? '')" size="3xl" center z-index="z-50">
        <div class="space-y-3 max-h-96 overflow-y-auto pr-1 custom-scrollbar">
            @forelse($selectedEntryLogs as $log)
                <div class="p-3 bg-gray-50 dark:bg-gray-800/60 rounded-xl border border-gray-200 dark:border-gray-700 text-xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-gray-200 dark:border-gray-700 pb-2 mb-2 gap-1">
                        <div class="font-semibold text-gray-700 dark:text-gray-200">
                            Adjusted by: <span class="text-blue-600 dark:text-blue-400 font-bold">{{ $log->user?->name ?? 'System' }}</span>
                        </div>
                        <div class="text-gray-500 dark:text-gray-400 text-[11px]">
                            {{ \Carbon\Carbon::parse($log->created_at)->format('M d, Y h:i A') }}
                        </div>
                    </div>
                    @if($log->description)
                        <div class="text-gray-800 dark:text-gray-200 whitespace-pre-line font-mono bg-white dark:bg-gray-900 p-2.5 rounded-lg border border-gray-100 dark:border-gray-800 mb-2 text-xs">
                            {{ $log->description }}
                        </div>
                    @endif
                    @if($log->field_name)
                        <div class="text-gray-500 dark:text-gray-400 text-[11px]">
                            Fields modified: <span class="font-medium text-gray-700 dark:text-gray-300">{{ $log->field_name }}</span>
                        </div>
                    @endif
                </div>
            @empty
                <div class="text-center py-6 text-gray-500 dark:text-gray-400 text-sm">
                    No adjustment logs found for this entry.
                </div>
            @endforelse
        </div>
        <x-slot:footer>
            <div class="flex justify-end w-full sm:w-auto">
                <x-ts-button flat sm wire:click="$toggle('showLogsModal')" class="w-full sm:w-auto">CLOSE</x-ts-button>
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

    <x-ts-dial lg>
            <x-ts-dial.items icon="printer" label="Print Entries" wire:click="downloadEntriesPdf" />
    </x-ts-dial>
    <x-ts-back-to-top lg/>
</div>
