<?php

use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Database\Eloquent\Builder;
use TallStackUi\Traits\Interactions;
use App\Models\Derby\Derby;
use App\Services\Derby\DerbyService;

use App\Models\Settings\SystemParameter;
use Carbon\Carbon;





new class extends Component
{
    use WithPagination;
    use Interactions;

    public ?string $search = null;
    public ?string $status = null;
    public ?array $dates = null;
    public ?int $quantity = 10;
    public $derbyId = null;

    //validation rules
    protected array $rules = [
        'derbyTitle' => 'required|string|max:255',
        'derbyTypeId' => 'required|exists:system_parameters,id',
        'schedule' => 'required|date',
        'maxEntries' => 'required|integer|min:1',
    ];

    // variable
    public $activeDerby,
        $viewSlide = false,
        $eventName,
        $derbyTitle,
        $schedule,
        $maxEntries,
        $derbyTypeId,
        $description,
        $createdBy;

        // derby form modal
        public $derbyFormModal = false;


    public array $sort = [
            'column' => 'schedule',
            'direction' => 'desc',
        ];

    public function mount(){
        $this->activeDerby = Derby::whereDate('schedule', '>=', now()->toDateString())
            ->orderBy('schedule', 'asc')
            ->whereNotIn('status',['CANCELLED','CLOSED'])
            ->get();
    }

    public function showDetails($eventId)
    {
        $derby = Derby::findOrFail($eventId);
        if($derby){
            $this->viewSlide    = true;
            $this->reference    = $derby->reference;
            $this->derbyTitle   = $derby->title;
            $this->description  = $derby->description;
            $this->schedule     = $derby->schedule;
            $this->maxEntries   = $derby->max_entry;
            $this->derbyTypeId  = $derby->type_id;
            $this->derbyTypeId  = $derby->type_id;
            $this->createdBy    = $derby->created_by;
            
        }
    }

    public function createDerbyAction()
    {
        $validated = $this->validate();
        $this->derbyFormModal = false;
        $this->dialog()
        ->question('Save Derby?', 'Are you sure to save this derby?')
        ->confirm(
            'Confirm',
            'createDerby', //pass a function to call
            )
        ->cancel('Cancel')
        ->send();
    }
    public function createDerby(DerbyService $derbyService)
    {
        try {
            $data = [
                'title' => $this->derbyTitle,
                'description' => $this->description ?? null,
                'schedule' => $this->schedule,
                'type_id' => $this->derbyTypeId,
                'max_entry' => (int) $this->maxEntries,
                'created_by' => auth()->id(),
            ];

            $derby = $derbyService->createDerby($data);
            $this->reset(['derbyTitle', 'description', 'schedule', 'maxEntries', 'derbyTypeId']);
            $this->derbyFormModal = false;
            $this->toast()
                ->success('Derby Created', 'The derby ' . $derby->reference . ' has been created successfully.')
                ->send();
                $this->reset(['derbyTitle','description','schedule','derbyTypeId','maxEntries']);
            $this->mount();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while creating the derby: ' . $e->getMessage())
                ->send();
        }
    }

    public function closeDerbyAction($derbyId)
    {
        $this->derbyId = $derbyId;
        $this->dialog()
        ->question('Close Derby?', 'Are you sure to close the selected derby?')
        ->confirm(
            'Confirm',
            'closeDerby', //pass a function to call
            )
        ->cancel('Cancel')
        ->send();
    }

    public function closeDerby(DerbyService $derbyService)
    {
        try {
            $derby = $derbyService->closeDerby($this->derbyId);
            $this->reset(['derbyId']);
            $this->toast()
                ->success('Derby Closed', 'The derby ' . $derby->reference . ' has been closed successfully.')
                ->send();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while closing the derby: ' . $e->getMessage())
                ->send();
        }
    }

    public function with(): array
    {

        return [
            'headers' => [
                ['index' => 'status', 'label' => 'Status'],
                ['index' => 'reference', 'label' => 'reference', 'sortable' => false],
                ['index' => 'title', 'label' => 'title', 'sortable' => false],
                ['index' => 'description', 'label' => 'description' , 'sortable' => false],
                ['index' => 'schedule', 'label' => 'Start Date' , 'sortable' => false],
                ['index' => 'type_id', 'label' => 'derby type' , 'sortable' => false],
                ['index' => 'max_entry', 'label' => 'max entries' , 'sortable' => false],
                ['index' => 'created_by', 'label' => 'Prepared By',  'sortable' => false],
                ['index' => 'action', 'label' => 'action'],

            ],
            'activeDerbyHeaders' => [
                ['index' => 'reference', 'label' => 'reference', 'sortable' => false],
                ['index' => 'title', 'label' => 'title', 'sortable' => false],
                ['index' => 'description', 'label' => 'description' , 'sortable' => false],
                ['index' => 'schedule', 'label' => 'Start Date' , 'sortable' => false],
                ['index' => 'remaining', 'label' => 'remaining days' , 'sortable' => false],
                ['index' => 'max_entry', 'label' => 'max entries' , 'sortable' => false],
                ['index' => 'type', 'label' => 'type',  'sortable' => false],
                ['index' => 'action', 'label' => 'action'],

            ],
            'rows' => Derby::query()
                ->when($this->search, function (Builder $query) {
                    return $query->where('reference', 'like', "%{$this->search}%");
                })
                ->when($this->dates, function (Builder $query) {
                    if (is_array($this->dates) && count($this->dates) === 2 && !empty($this->dates[0]) && !empty($this->dates[1])) {
                        return $query->whereBetween('schedule', $this->dates);
                    }
                })
                ->when($this->status, function (Builder $query) {
                    return $query->where('status', $this->status);
                })
                ->orderBy(...array_values($this->sort))
                ->paginate($this->quantity)
                ->withQueryString()
        ];
    }

      #[Computed]
    public function activeDerby()
    {
      return Derby::whereDate('schedule', '>=', now()->toDateString())
            ->orderBy('schedule', 'asc')
            ->whereNotIn('status',['CANCELLED','CLOSED'])
            ->get();
    } 

};
?>

<div>
    <x-ts-tab selected="Upcoming Derby">
        <x-ts-tab.items tab="Upcoming Derby">
            <x-slot:right>
                <x-icon-calendar-clock class="w-5 h-5" />
            </x-slot:right>
            <div class="table-responsive-wrapper">
                <x-ts-table :headers="$activeDerbyHeaders" :rows="$this->activeDerby" striped highlight loading>
                    @interact('column_schedule',$row)
                        <span class="whitespace-nowrap font-medium text-xs sm:text-sm">
                            {{ Carbon::parse($row->schedule)->format('M. d, Y') }}
                        </span>
                    @endinteract
                    @interact('column_remaining',$row)
                        @php
                            $startDate = Carbon::parse($row->schedule)->startOfDay();
                            $now = Carbon::now()->startOfDay();
                            $daysLeft = $now->diffInDays($startDate);
                        @endphp
                        <span class="whitespace-nowrap inline-block">
                            <x-ts-badge text="{{$daysLeft}} Days left" outline />
                        </span>
                    @endinteract
                    @interact('column_type',$row)
                        <span class="whitespace-nowrap">
                            {{ $row->type->value }}
                        </span>
                    @endinteract
                    @interact('column_action',$row)
                        <x-ts-dropdown icon="ellipsis-vertical" static sm>
                            <x-ts-dropdown.items text="View" separator icon="eye" />
                            <x-ts-dropdown.items text="Close Derby" separator icon="check" wire:click="closeDerbyAction({{$row->id}})"/>
                            <x-ts-dropdown.items text="Cancel" color="rose" separator icon="x-mark" />
                        </x-ts-dropdown>
                    @endinteract
                </x-ts-table>
            </div>
        </x-ts-tab.items>
        <x-ts-tab.items tab="All Derby">
            <x-slot:right>
                <x-icon-calendars class="w-5 h-5" />
            </x-slot:right>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-end gap-3 mb-4 w-full">
                <div class="w-full sm:w-48">
                    <x-ts-select.native wire:model.live="status"
                            placeholder="All Statuses"
                            :options="[
                            ['name' => 'All', 'id' => null],
                            ['name' => 'OPEN', 'id' => 'OPEN'],
                            ['name' => 'CLOSED', 'id' => 'CLOSED'],
                            ['name' => 'CANCELLED', 'id' => 'CANCELLED'],
                    ]" select="label:name|value:id" />
                </div>
                <div class="w-full sm:w-64">
                    <x-ts-date wire:model.live="dates" range placeholder="Date range" />
                </div>
            </div>
            <div class="table-responsive-wrapper">
                <x-ts-table :$headers :$rows :$sort paginate persistent filter loading striped>
                    @interact('column_status', $row)
                        <div class="flex items-center gap-2 whitespace-nowrap">
                            @if($row->status == 'OPEN')
                                <x-ts-badge text="OPEN" color="cyan" />
                            @elseif($row->status == 'CLOSED')
                                <x-ts-badge :text="$row->status" color="green" />
                            @elseif($row->status == 'CANCELLED')
                                <x-ts-badge :text="$row->status" color="rose" />
                            @endif
                        </div>
                    @endinteract
                    @interact('column_schedule', $row)
                        <div class="flex items-center gap-2 whitespace-nowrap font-medium text-xs sm:text-sm">
                            {{ \Carbon\Carbon::parse($row->schedule)->format('F j, Y') }}
                        </div>
                    @endinteract
                    @interact('column_type_id', $row)
                        <div class="flex items-center gap-2 whitespace-nowrap">
                            {{ $row->type ? $row->type->value : 'N/A' }}
                        </div>
                    @endinteract
                    @interact('column_created_by', $row)
                        <div class="flex items-center gap-2 whitespace-nowrap text-xs sm:text-sm">
                            {{ $row->preparedBy ? $row->preparedBy->name : 'N/A' }}
                        </div>
                    @endinteract
                    @interact('column_action', $row)
                        <x-ts-dropdown icon="ellipsis-vertical" static sm>
                            <x-ts-dropdown.items text="Close Derby" separator icon="check" wire:click="closeDerbyAction({{$row->id}})"/>
                            <x-ts-dropdown.items text="Cancel" color="rose" separator icon="x-mark" />
                        </x-ts-dropdown>
                    @endinteract
                </x-ts-table>
            </div>
        </x-ts-tab.items>
        
        <x-ts-slide id="title-slide" wire="viewSlide" size="7xl">
            <x-slot:title>
                <span class="text-2xl sm:text-4xl font-bold">{{ $eventName }}</span>
            </x-slot:title>
            <x-ts-card>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 w-full mb-4">
                    <div class="grid gap-3 p-2">
                        <x-ts-input wire:model="reference" label="REFERENCE" readonly/>
                        <x-ts-input wire:model="customer" label="CUSTOMER" readonly/>
                    </div>
                    <div class="grid gap-3 p-2">
                        <x-ts-input wire:model="startDate" label="START DATE" readonly/>
                        <x-ts-input wire:model="arrivalTime" label="ARRIVAL TIME" readonly/>
                    </div>
                    <div class="grid gap-3 p-2">
                        <x-ts-input wire:model="endDate" label="END DATE" readonly/>
                        <x-ts-input wire:model="departureTime" label="CUSTOMER" readonly/>
                    </div>
                    <div class="grid gap-3 p-2">
                        <x-ts-input wire:model="address" label="ADDRESS" readonly/>
                        <x-ts-input wire:model="guestCount" label="GUEST COUNT / PAX. COUNT" readonly/>
                    </div>
                </div>
            </x-ts-card>
        </x-ts-slide>
    </x-ts-tab>

    <x-ts-modal wire="derbyFormModal" title="Create Derby" lg center z-index="z-50">
        <div class="grid grid-cols-1 gap-3 sm:gap-4">
            <x-ts-input label="Derby Title *" wire:model="derbyTitle"/>
            <x-ts-date label="Schedule *" format="DD [of] MMMM [of] YYYY" wire:model="schedule"/>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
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
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 sm:gap-3 w-full sm:w-auto">
                <x-ts-button flat sm wire:click="$toggle('derbyFormModal')" class="w-full sm:w-auto">CANCEL</x-ts-button>
                <x-ts-button sm wire:click="createDerbyAction" loading="createDerbyAction" class="w-full sm:w-auto">CREATE</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>
    <x-ts-dial lg>
            <x-ts-dial.items icon="plus" label="New Derby" wire:click="$toggle('derbyFormModal')" navigate />
            <x-ts-dial.items icon="printer" label="Print Preview" href="/posts/1" navigate-hover />
    </x-ts-dial>
    <x-ts-back-to-top lg/>
</div>
