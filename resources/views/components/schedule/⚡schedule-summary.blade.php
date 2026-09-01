<?php

use Livewire\Component;
use Livewire\WithPagination;
use TallStackUi\Traits\Interactions;
use App\Models\DerbySchedule\Schedule;
use App\Models\Derby\Derby;
use App\Services\Schedule\ScheduleService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;



new class extends Component
{
    use WithPagination;
    use Interactions;

    public ?string $search = null;
    public ?string $status = null;
    public ?array $dates = null;
    public ?int $quantity = 10;
    public $schedule_id = null;

    public 
        $scheduleFormModal = false,
        $derbyDescription,
        $derbyId;
    public $timeStart,$startDate,$gamesPerHr,$interval,$remarks;
    

    public array $sort = [
            'column' => 'schedule_date',
            'direction' => 'asc',
        ];
    public function createScheduleAction(ScheduleService $service)
    {
        try {
            $payload = [
                'derby_id' => $this->derbyId,
                'schedule_date' => $this->startDate,
                'schedule_time' => Carbon::parse($this->timeStart)->format('H:i:s'),
                'game_per_hour' => $this->gamesPerHr,
                'min_interval' => $this->interval,
                'remarks' => $this->remarks,
            ];
            $sched = $service->createSchedule($payload);
            $this->reset(['startDate', 'timeStart', 'gamesPerHr', 'interval', 'remarks']);
            $this->scheduleFormModal = false;
            $this->toast()
                ->success('Schedule Created', 'Schedule ' . $sched->reference . ' has been created successfully.')
                ->send();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while saving : ' . $e->getMessage())
                ->send();
        }
    }
    public function updatedDerbyId($value)
    {
         $derby = Derby::find($value);
         if ($derby) {
            $this->derbyDescription = $derby->description;
            $this->derbyId = $derby->id;
            $this->startDate = $derby->schedule;
         }
         else {
            $this->derbyId = null;
            $this->derbyDescription = null;
        }
    }

    public function cancelScheduleAction($schedule_id)
    {
        $this->schedule_id = $schedule_id;
        $this->dialog()
        ->question('Cancel Schedule?', 'Are you sure to cancel the selected schedule?')
        ->confirm(
            'Confirm',
            'cancelSchedule', //pass a function to call
            )
        ->cancel('Cancel')
        ->send();
    }
    public function cancelSchedule(ScheduleService $service)
    {
        try {
            $sched = $service->cancelSchedule($this->schedule_id);
            $this->reset(['schedule_id']);
            $this->toast()
                ->success('Schedule Cancelled', 'The schedule ' . $sched->reference . ' has been cancelled successfully.')
                ->send();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while applying action: ' . $e->getMessage())
                ->send();
        }
    }
    public function with(): array
    {

        return [
            'headers' => [
                ['index' => 'status', 'label' => 'Status'],
                ['index' => 'reference', 'label' => 'reference', 'sortable' => false],
                ['index' => 'derby_id', 'label' => 'derby', 'sortable' => false],
                ['index' => 'schedule_date', 'label' => 'schedule date' , 'sortable' => false],
                ['index' => 'schedule_time', 'label' => 'Start time' , 'sortable' => false],
                ['index' => 'game_per_hour', 'label' => 'geme pr. hr' , 'sortable' => false],
                ['index' => 'min_interval', 'label' => 'interval',  'sortable' => false],
                ['index' => 'action', 'label' => 'action'],

            ],
            'rows' => Schedule::query()
                ->when($this->derbyId, function (Builder $query) {
                    return $query->where('derby_id', 'like', "%{$this->derbyId}%");
                })
                ->orderBy(...array_values($this->sort))
                ->paginate($this->quantity)
                ->withQueryString()
        ];
    }
};
?>

<div>
    <div class="w-full sm:max-w-md mb-4">
        <x-ts-select.styled
            :request="route('api.active.derby')"
            wire:model.live="derbyId"
            select="label:title|value:id|description:description"
            :placeholders="[
                'default' => 'Select Derby',
                'empty'   => 'No derby  found',
            ]"  />
    </div>
    <x-ts-card>
        <div class="table-responsive-wrapper">
            <x-ts-table :$headers :$rows :$sort paginate loading striped paginate compact :filter="['quantity' => 'quantity']">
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
                @interact('column_reference', $row)
                    <span class="font-bold text-gray-700 dark:text-gray-300 text-xs sm:text-sm whitespace-nowrap">{{ $row->reference }}</span>
                @endinteract
                @interact('column_derby_id', $row)
                    <span class="font-medium text-xs sm:text-sm whitespace-nowrap">{{ $row->derby?->title ?? 'N/A' }}</span>
                @endinteract
                @interact('column_schedule_date', $row)
                    <div class="flex items-center gap-2 whitespace-nowrap text-xs sm:text-sm font-medium">
                        {{ \Carbon\Carbon::parse($row->schedule_date)->format('M. d, Y') }}
                    </div>
                @endinteract
                @interact('column_schedule_time', $row)
                    <div class="flex items-center gap-2 whitespace-nowrap text-xs sm:text-sm">
                        {{ \Carbon\Carbon::parse($row->schedule_time)->format('h:i A') }}
                    </div>
                @endinteract
                @interact('column_game_per_hour', $row)
                    <span class="whitespace-nowrap text-xs sm:text-sm font-semibold">{{ $row->game_per_hour }}</span>
                @endinteract
                @interact('column_min_interval', $row)
                    <span class="whitespace-nowrap text-xs sm:text-sm font-semibold">{{ $row->min_interval }}</span>
                @endinteract
                @interact('column_action', $row)
                    @if($row->status == 'OPEN')
                        <x-ts-dropdown icon="ellipsis-vertical" static sm>
                            <a href="{{ route('schedule-entries', ['id' => $row->id]) }}">
                                <x-ts-dropdown.items text="View schedule entries" separator icon="eye"/>
                            </a>
                            <x-ts-dropdown.items x-on:click="show = !show" text="Cancel" color="rose" separator icon="x-mark" wire:click="cancelScheduleAction({{$row->id}})"/>
                        </x-ts-dropdown>
                    @endif
                @endinteract
            </x-ts-table>
        </div>
    </x-ts-card>

    <x-ts-modal wire="scheduleFormModal" title="Create Schedule" lg center z-index="z-50">
        <div class="grid grid-cols-1 gap-3 sm:gap-4">
            <x-ts-select.styled
                :request="route('api.active.derby')"
                wire:model.live="derbyId"
                select="label:title|value:id|description:description"
                :placeholders="[
                    'default' => 'Select Derby',
                    'empty'   => 'No derby  found',
                ]"  />
            <x-ts-input wire:model="derbyDescription" readonly/>
        
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-ts-date label="Start Date *" format="MMMM, DD , YYYY" wire:model="startDate"/>
                <x-ts-time label="Time Start *" wire:model="timeStart"/>
            </div>
        
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-ts-number label="Games Per Hour *" wire:model="gamesPerHr"/>
                <x-ts-number label="Min Interval *" wire:model="interval"/>
            </div>
            <x-ts-textarea label="Remarks" wire:model="remarks" count resize maxlength="100"/>
        </div>
        <x-slot:footer>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 sm:gap-3 w-full sm:w-auto">
                <x-ts-button flat sm wire:click="$toggle('scheduleFormModal')" class="w-full sm:w-auto">CANCEL</x-ts-button>
                <x-ts-button sm wire:click="createScheduleAction" loading="createScheduleAction" class="w-full sm:w-auto">CREATE</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    <x-ts-dial lg>
            <x-ts-dial.items icon="plus" label="New Schedule" wire:click="$toggle('scheduleFormModal')" navigate />
    </x-ts-dial>
</div>