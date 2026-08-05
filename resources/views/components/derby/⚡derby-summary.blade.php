<?php

use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Database\Eloquent\Builder;
use TallStackUi\Traits\Interactions;
use App\Models\Derby\Derby;
use App\Services\Derby\DerbyService;

use App\Models\Settings\SystemParameter;






new class extends Component
{
    use WithPagination;
    use Interactions;

    public ?string $search = null;
    public ?string $status = null;
    public ?array $dates = null;
    public ?int $quantity = 10;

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
        $description;

        // derby form modal
        public $derbyFormModal = false;


    public array $sort = [
            'column' => 'schedule',
            'direction' => 'desc',
        ];

    public function mount(){
        $this->activeDerby = Derby::whereDate('schedule', '>=', now()->toDateString())
            ->orderBy('schedule', 'asc')
            ->whereNotIn('status',['CANCELLED'])
            ->get();
    }

    public function showDetails($eventId)
    {
        $event = Derby::findOrFail($eventId);
        if($event){
            $this->viewSlide = true;
            $this->eventName = $event->event_name;
            $this->reference = $event->reference;
            $this->customer = $event->customer->full_name;
            $this->startDate = $event->start_date;
            $this->endDate = $event->end_date;
            $this->notes = $event->notes;
            $this->reviewedBy = $event->reviewedBy->full_name;
            $this->approvedBy = $event->approvedBy->full_name;
            $this->status = $event->status;
            $this->grand_total = number_format($event->total_amount,2);
            $this->arrivalTime = date('g:i A', strtotime($event->arrival_time));
            $this->departureTime = date('g:i A', strtotime($event->departure_time));;
            $this->address = $event->event_address;
            $this->guestCount = $event->guest_count;
            $this->selectedEventId = $event->id;
            $this->menuTotal =  number_format($event->menus->sum('total_amount'), 2);
            $this->serviceTotal =  number_format($event->services->sum('total_amount'), 2);
            $this->venueTotal =  number_format($event->venues->sum('total_amount'), 2);
            $this->resetPage('foodPage');
            $this->resetPage('servicePage');
            $this->resetPage('venuePage');
            if($event->budgetAllocation?->status == 'APPROVED'){
                $this->step = 4;
            }elseif($event->budgetAllocation?->status == 'PREPARING'){
                $this->step = 3;
            }else{
                $this->step = match($this->status) {
                'PENDING' => 1,
                'CONFIRMED' => 2,
                'CLOSED' => 5,
                default => 1,
            };
            }
            
        }
    }

    public function createDerbyAction()
    {
        $validated = $this->validate();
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
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while creating the derby: ' . $e->getMessage())
                ->send();
        }
    }

    public function with(): array
    {

        return [
            'headers' => [
                ['index' => 'status', 'label' => 'Status'],
                ['index' => 'reference', 'label' => 'reference', 'sortable' => false],
                ['index' => 'event_name', 'label' => 'Department', 'sortable' => false],
                ['index' => 'total_amount', 'label' => 'Event Amount' , 'sortable' => false],
                ['index' => 'start_date', 'label' => 'Start Date' , 'sortable' => false],
                ['index' => 'end_date', 'label' => 'End Date' , 'sortable' => false],
                ['index' => 'arrival_time', 'label' => 'Arrival' , 'sortable' => false],
                ['index' => 'created_by', 'label' => 'Prepared By',  'sortable' => false],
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
};
?>

<div>
    <div class="lg:flex lg:justify-between grid mb-4">
        <x-ts-breadcrumbs separator="icon:chevron-right" :items="[
            ['label' => 'Derbies','link' => route('derby-create'), 'icon' => 'trophy' ],
            ['label' => 'Derby Summary', 'icon' => 'list-bullet'],
            ]"/>      
    </div>

    <x-ts-tab selected="Upcoming Derby">
        <x-ts-tab.items tab="All Derby">
            <x-slot:right>
                <x-icon-calendars class="w-5 h-5" />
            </x-slot:right>
            <div class="lg:flex gap-3 grid grid-cols-3 justify-end">
                    <x-ts-select.native wire:model.live="status"
                            placeholder="All Statuses"
                            :options="[
                            ['name' => 'All', 'id' => null],
                            ['name' => 'PENDING', 'id' => 'PENDING'],
                            ['name' => 'CONFIRMED', 'id' => 'CONFIRMED'],
                            ['name' => 'CLOSED', 'id' => 'CLOSED'],
                            ['name' => 'UNATTENDED', 'id' => 'UNATTENDED'],
                            ['name' => 'CANCELLED', 'id' => 'CANCELLED'],
                    ]" select="label:name|value:id" />
                    <x-ts-date wire:model.live="dates" range placeholder="Date range" />
                </div>
            <div>
                <x-ts-table :$headers :$rows :$sort paginate persistent filter loading striped >
                    @interact('column_status', $row)
                        <div class="flex items-center gap-2">
                            @if($row->status == 'PENDING')
                                <x-ts-badge text="DRAFT" color="secondary" />
                            @elseif($row->status == 'CONFIRMED')
                                <x-ts-badge :text="$row->status" color="cyan" />
                            @elseif($row->status == 'UNATTENDED')
                                <x-ts-badge :text="$row->status" color="rose" />
                            @elseif($row->status == 'CANCELLED')
                                <x-ts-badge :text="$row->status" color="rose" />
                            @elseif($row->status == 'CLOSED')
                                <x-ts-badge :text="$row->status" color="green" />
                            @endif
                        </div>
                    @endinteract
                    @interact('column_action', $row)
                    <x-ts-dropdown icon="ellipsis-vertical" static lg>
                        @if ($row->status == 'PENDING')
                            {{-- <a href="{{ route('event-booking-edit', ['id' => $row->id]) }}">
                                <x-ts-dropdown.items text="Edit" icon="pencil-square" />
                            </a>
                            <x-ts-dropdown.items text="Confirm" icon="check-badge" wire:click="confirmEventAction({{ $row->id }}, '{{ $row->reference }}')" /> --}}
                        @endif
                        {{-- <a href="{{ route('event-booking-view', ['id' => $row->id]) }}">
                            <x-ts-dropdown.items text="View" separator icon="eye" />
                        </a> --}}
                        <a>
                            <x-ts-dropdown.items text="Cancel" color="rose" separator icon="x-mark" />
                        </a>
                    </x-ts-dropdown>
                @endinteract
                </x-ts-table>
            </div>
        </x-ts-tab.items>
        <x-ts-tab.items tab="Upcoming Derby">
            <x-slot:right>
                <x-icon-calendar-clock class="w-5 h-5" />
            </x-slot:right>
            <div class="grid grid-cols-4 gap-5">
                @foreach ($activeDerby as $derby)
                    <x-ts-card color="primary" light icon="calendar" round="2xl" loading="showDetails({{$derby->id}})">
                        <x-slot:header>
                                {{$derby->title}} <x-icon-calendar class="w-5 h-5" />
                        </x-slot:header>
                        <p class="card-text flex">  <x-icon-map-pinned class="w-5 h-5" />{{ $derby->description }}</p>
                        <div>
                            <br>
                            <div class="flex">
                                <x-icon-customers class="w-5 h-5" />0 Entries
                            </div><br>
                            
                            <div class="flex gap-2">
                                @php
                                    $startDate = \Carbon\Carbon::parse($derby->schedule)->startOfDay();
                                    $now = \Carbon\Carbon::now()->startOfDay();
                                    $daysLeft = $now->diffInDays($startDate);
                                @endphp
                                @if($startDate->isPast())
                                 <x-ts-badge text="Current Date" light color="cyan"/>
                                @elseif($daysLeft >= 8)
                                 <x-ts-badge text="{{ $daysLeft }} Days left." light color="green"/>
                                @elseif($daysLeft >= 5)
                                 <x-ts-badge text="{{ $daysLeft }} Days left" light color="fuchsia"/>
                                 @elseif($daysLeft == 1)
                                 <x-ts-badge text="{{ $daysLeft }} Day left" light color="red"/>
                                @else
                                 <x-ts-badge text="{{ $daysLeft }} Days left" light color="pink"/>
                                @endif
                            </div>
                        </div>
                        <x-slot:footer>
                            <div class="flex justify-end">
                                <x-ts-button flat sm wire:click="showDetails({{$derby->id}})" class="underline">MORE DETAILS</x-ts-button>
                            </div>
                        </x-slot:footer>
                    </x-ts-card>
                @endforeach
            </div>
        </x-ts-tab.items>
        <x-ts-slide id="title-slide" wire="viewSlide" size="7xl">
            <x-slot:title>
                <span class="text-4xl">{{ $eventName }}</span>
            </x-slot:title>
             <x-ts-card>
                <div class="grid grid-cols-4 w-full h-full mb-4">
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
    <x-ts-dial lg>
            <x-ts-dial.items icon="plus" label="New Derby" wire:click="$toggle('derbyFormModal')" navigate />
            <x-ts-dial.items icon="printer" label="Print Preview" href="/posts/1" navigate-hover />
    </x-ts-dial>
    <x-ts-back-to-top lg/>
</div>
