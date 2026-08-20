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
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\Settings\SystemParameter;
use App\Services\Schedule\ScheduleService;
use function Livewire\Volt\{state};
use function Spatie\LaravelPdf\Support\pdf;





new class extends Component
{
    use WithPagination;
    use Interactions;

    public ?string $search = null;
    public ?array $dates = null;
    public array $sort = [ 
        'column' => 'match_number',
        'direction' => 'asc',
    ];
    public ?int $quantity = 25;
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
        $remarks;

    // new variables form
    public 
        $derby_id,
        $showMatchModal,
        $derby_name,
        $derby_description,
        $schedule_time,
        $game_per_hour,
        $min_interval,
        $schedule_date,
        $sched_id;

    // assignments
    public $entryId;
    public ?int $fightNumber = null;
    public ?int $selectedMatchId = null;
    public array $insertedSchedules = [];

    // Swap modal state
    public bool $showSwapModal = false;
    public ?int $sourceFightNumber = null;
    public ?int $targetFightNumber = null;


    public function mount($id)
    {
        // Fix #1: Eager load derby relationship to prevent N+1 query
        $sched = Schedule::with('derby')->findOrFail($id);
        $this->sched_id = $id;
        $this->derby_id = $sched->derby_id;
        $this->derby_name = $sched->derby?->title;
        $this->derby_description = $sched->derby?->description;
        
        // Store original time format if generateTimetable needs standard time format, 
        // or keep string format
        $this->schedule_time = Carbon::parse($sched->schedule_time)->format('h:i A');
        $this->game_per_hour = $sched->game_per_hour;
        $this->min_interval = $sched->min_interval;
        $this->schedule_date = Carbon::parse($sched->schedule_date)->format('M. d, Y');
    }
  
    public function updatedEntryId()
    {
        $this->fightNumber = null;
        $this->selectedMatchId = null;
    }


    public function insertToSchedule(int $matchId, int $fightNumber)
    {
        try {
            $service = app(ScheduleService::class);
            $payload = [
                'schedule_id'   => $this->sched_id,
                'fight_number'  => $fightNumber,
                'match_id'      => $matchId,
            ];
            $service->addToSchedule($payload);
        $this->toast()
            ->success('Schedule added', 'Schedule has been added successfully.')
            ->send();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while saving : ' . $e->getMessage())
                ->send();
        }
        


    }

    public function removeScheduledEntry($fightNumber)
    {
        $this->insertedSchedules = collect($this->insertedSchedules)
            ->reject(function ($item) use ($fightNumber) {
                return $item['fight_number'] == $fightNumber;
            })
            ->values()
            ->toArray();
        
        session()->flash('success', "Fight {$fightNumber} removed from schedule");
    }

    public function saveAllSchedules()
    {
        if (empty($this->insertedSchedules)) {
            $this->toast()
                ->warning('Error', 'An error occurred while saving : ' . $e->getMessage())
                ->send();
            return;
        }

        try {
            // TODO: Save to database
            // Implement the actual database save logic here
            $this->dialog()->success('Schedule added', 'Schedule has been added successfully.')->send();
            
            $this->insertedSchedules = [];
            $this->showMatchModal = false;
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while saving : ' . $e->getMessage())
                ->send();
        }
    }

    public function setColor(int $fightNumber, string $color)
    {
        
        try {
            $service = app(ScheduleService::class);
            $payload = [
                'schedule_id'   => $this->sched_id,
                'fight_number'  => $fightNumber,
                'color'      => $color== 'none' ? null : $color,
            ];
            $service->setColor($payload);
             $this->toast()
            ->success('Schedule Highlighted', 'Fight#'.$fightNumber.' has been highlted as '.$color.'.')
            ->send();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while applying changes : ' . $e->getMessage())
                ->send();
        }
    }

    public function openSwapModal(int $fightNumber)
    {
        $this->sourceFightNumber = $fightNumber;
        $this->targetFightNumber = null;
        $this->showSwapModal = true;
    }

    public function swapFightsAction()
    {
        if (! $this->sourceFightNumber || ! $this->targetFightNumber) {
            $this->toast()
                ->warning('Target Required', 'Please select a target fight to swap with.')
                ->send();
            return;
        }

        if ($this->sourceFightNumber === $this->targetFightNumber) {
            $this->toast()
                ->warning('Invalid Target', 'Cannot swap a fight with itself.')
                ->send();
            return;
        }

        try {
            $service = app(ScheduleService::class);
            $service->swapFights((int) $this->sched_id, (int) $this->sourceFightNumber, (int) $this->targetFightNumber);

            $from = $this->sourceFightNumber;
            $to = $this->targetFightNumber;

            $this->showSwapModal = false;
            $this->sourceFightNumber = null;
            $this->targetFightNumber = null;

            $this->toast()
                ->success('Fights Swapped', "Fight #{$from} and Fight #{$to} have been swapped successfully.")
                ->send();
        } catch (\Exception $e) {
            $this->toast()
                ->error('Error', 'An error occurred while swapping fights: ' . $e->getMessage())
                ->send();
        }
    }

    public function autofillScheduleAction()
    {
        try {
            $service = app(ScheduleService::class);
            $result = $service->autofillSchedule((int) $this->sched_id);

            $total = $result['total_scheduled'];
            $violations = $result['violations'];
            $interval = $result['min_interval'];

            if ($violations > 0) {
                $this->dialog()
                    ->warning(
                        'Schedule Autofilled with Warnings',
                        "Autofilled {$total} fights with a minimum interval of {$interval}. Note: {$violations} fight(s) had to be forced due to interval constraints and are highlighted in red."
                    )
                    ->send();
            } else {
                $this->toast()
                    ->success(
                        'Schedule Autofilled',
                        "Successfully autofilled all {$total} fights with no interval violations (min interval: {$interval})."
                    )
                    ->send();
            }
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Autofill Failed', $e->getMessage())
                ->send();
        }
    }

    public function downloadPdf()
    {
        try {
            $service = app(ScheduleService::class);
            $data = $service->getIndividualScheduleData($this->sched_id, $this->entryId ? (int) $this->entryId : null);

            if (empty($data['entries'])) {
                $this->toast()
                    ->warning('No Entries Found', 'There are no scheduled entries or fights to export.')
                    ->send();
                return;
            }

            $reference = str_replace(['/', '\\', ' '], '-', $data['schedule']['reference'] ?? 'SCH');
            $derbyTitle = \Illuminate\Support\Str::slug($data['derby']['title'] ?? 'derby');

            if (! empty($this->entryId) && ! empty($data['entries'][0]['entry_name'])) {
                $entrySlug = \Illuminate\Support\Str::slug($data['entries'][0]['entry_name']);
                $filename = "individual-schedule-{$entrySlug}-{$reference}.pdf";
            } else {
                $filename = "individual-schedules-{$derbyTitle}-{$reference}.pdf";
            }

            $pdfContent = pdf()
                ->view('pdf.individual-schedule', $data)
                ->format('a4')
                ->generatePdfContent();

            return response()->streamDownload(function () use ($pdfContent) {
                echo $pdfContent;
            }, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Export Failed', 'An error occurred while generating the PDF: ' . $e->getMessage())
                ->send();
        }
    }

    public function downloadSchedulePdf()
    {
        try {
            $service = app(ScheduleService::class);
            $data = $service->getScheduleExportData($this->sched_id);

            if (empty($data['fights'])) {
                $this->toast()
                    ->warning('No Fights Found', 'There are no scheduled fights to export.')
                    ->send();
                return;
            }

            $reference = str_replace(['/', '\\', ' '], '-', $data['schedule']['reference'] ?? 'SCH');
            $derbyTitle = \Illuminate\Support\Str::slug($data['derby']['title'] ?? 'derby');
            $filename = "fight-schedule-{$derbyTitle}-{$reference}.pdf";

            $pdfContent = pdf()
                ->view('pdf.derby-schedule', $data)
                ->format('a4')
                ->generatePdfContent();

            return response()->streamDownload(function () use ($pdfContent) {
                echo $pdfContent;
            }, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Export Failed', 'An error occurred while generating the PDF: ' . $e->getMessage())
                ->send();
        }
    }


    public function with(): array
    {

        return [
            
            'matchedEntriesHeader' => [
                ['index' => 'time_start', 'label' => 'time'],
                ['index' => 'fight_number', 'label' => 'fight no.'],
                ['index' => 'entry_1', 'label' => 'entry'],
                ['index' => 'wing_band_1', 'label' => 'wing band' ],
                ['index' => 'weight_1', 'label' => 'weight'],
                ['index' => 'weight_gap', 'label' => 'gap'],
                ['index' => 'weight_2', 'label' => 'weight'],
                ['index' => 'wing_band_2', 'label' => 'wing band' ],
                ['index' => 'entry_2', 'label' => 'entry'],
                ['index' => 'action', 'label' => 'action'],
            ],
            'matchesHeader' => [

                ['index' => 'match_no', 'label' => 'match no.'],
                ['index' => 'entry_1', 'label' => 'entry'],
                ['index' => 'wing_band_1', 'label' => 'wing band' ],
                ['index' => 'weight_1', 'label' => 'weight'],
                ['index' => 'weight_gap', 'label' => 'gap'],
                ['index' => 'weight_2', 'label' => 'weight'],
                ['index' => 'wing_band_2', 'label' => 'wing band' ],
                ['index' => 'entry_2', 'label' => 'entry'],
                ['index' => 'time', 'label' => 'time'],
                ['index' => 'fight_number', 'label' => 'fight no.'],


            ],
            
        ];
    }

    #[Computed]
    public function matchesRow()
    {
        if (! $this->derby_id) {
            return [];
        }
        // Fix #3: Eager load nested relationships for matches, matchDetails, entryDetail, and entry
        $derby = Derby::with([
            'matches.matchDetails.entryDetail.entry',
            'matches.scheduleDetails',
        ])->find($this->derby_id);

        if (! $derby) {
            return [];
        }

        return $derby->matches->map(function ($match) {
            // Find LEFT and RIGHT details from memory (already eager-loaded)
            $left  = $match->matchDetails->firstWhere('position', 'LEFT');
            $right = $match->matchDetails->firstWhere('position', 'RIGHT');
            $matchSchedule = $match->scheduleDetails->firstWhere('schedule_id', $this->sched_id);

            $leftEntryDtl  = $left?->entryDetail;
            $rightEntryDtl = $right?->entryDetail;

            // Apply filtering logic if $this->entryId is set
            if ($this->entryId) {
                $leftEntryId  = $leftEntryDtl?->entry_id;
                $rightEntryId = $rightEntryDtl?->entry_id;

                // Skip match if $this->entryId doesn't match LEFT or RIGHT
                if ($leftEntryId != $this->entryId && $rightEntryId != $this->entryId) {
                    return null;
                }
            }

            $leftWeight  = $leftEntryDtl?->weight ?? 0;
            $rightWeight = $rightEntryDtl?->weight ?? 0;
            $gap         = ($left && $right) ? abs($leftWeight - $rightWeight) : 0;

            $leftEntry  = $leftEntryDtl?->entry;
            $rightEntry = $rightEntryDtl?->entry;

            return [
                'match_id'      => $match->id,
                'match_no'      => $match->match_number,
                'entry_1_id'    => $left?->entry_dtl_id,
                'entry_1'       => $leftEntry ? "{$leftEntry->entry_name} ({$leftEntry->owner})" : '',
                'weight_1'      => $leftWeight,
                'wing_band_1'   => $leftEntryDtl?->wing_band ?? '-',
                'weight_gap'    => $gap,
                'entry_2_id'    => $right?->entry_dtl_id,
                'entry_2'       => $rightEntry ? "{$rightEntry->entry_name} ({$rightEntry->owner})" : '',
                'weight_2'      => $rightWeight,
                'wing_band_2'   => $rightEntryDtl?->wing_band ?? '-',
                'time'          => $matchSchedule?->start_time,
                'fight_number'  => $matchSchedule?->fight_number,
                'highlight'     => $matchSchedule?->fight_number ? ($matchSchedule->highlight ?: 'green') : null,
            ];
        })
        ->filter() // Remove null entries from $this->entryId filter
        ->values()
        ->toArray();
    }

    #[Computed]
    public function matchedEntriesRow()
    {
      return ScheduleDetail::query()
        ->with([
            'match.matchLeft.entryDetail.entry',
            'match.matchRight.entryDetail.entry',
            ])
        ->where('schedule_id', $this->sched_id)
        ->orderBy('fight_number', 'asc')
        ->get();
    } 

    #[Computed]
    public function swapTargetOptions(): array
    {
        if (! $this->sched_id) {
            return [];
        }

        $details = ScheduleDetail::query()
            ->with([
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
            ])
            ->where('schedule_id', $this->sched_id)
            ->where('fight_number', '!=', $this->sourceFightNumber)
            ->orderBy('fight_number', 'asc')
            ->get();

        return $details->map(function ($item) {
            $left = $item->match?->matchLeft?->entryDetail?->entry?->entry_name;
            $right = $item->match?->matchRight?->entryDetail?->entry?->entry_name;
            $time = $item->start_time ? Carbon::parse($item->start_time)->format('h:i A') : '-';

            $matchDesc = ($left && $right)
                ? "{$left} vs {$right}"
                : ($item->match_id ? "Match #{$item->match?->match_number}" : "Empty slot");

            return [
                'label'       => "Fight #{$item->fight_number} ({$time}) - {$matchDesc}",
                'value'       => $item->fight_number,
                'description' => $matchDesc,
            ];
        })->toArray();
    }

    #[Computed]
    public function sourceFightDetail()
    {
        if (! $this->sourceFightNumber || ! $this->sched_id) {
            return null;
        }

        return ScheduleDetail::query()
            ->with([
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
            ])
            ->where('schedule_id', $this->sched_id)
            ->where('fight_number', $this->sourceFightNumber)
            ->first();
    }

    #[Computed]
    public function targetFightDetail()
    {
        if (! $this->targetFightNumber || ! $this->sched_id) {
            return null;
        }

        return ScheduleDetail::query()
            ->with([
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
            ])
            ->where('schedule_id', $this->sched_id)
            ->where('fight_number', $this->targetFightNumber)
            ->first();
    }

};
?>

<div>
    <div class="w-full mb-6">
        <div class="grid grid-cols-2 gap-3 mb-2" wire:key="derby-container">
            <x-ts-input wire:model="derby_name" readonly wire:model="derby_name" />
            <x-ts-input wire:model="description" readonly wire:model="derby_description">
                <x-slot:suffix button>
                    <x-ts-button text="More details" sm wire:click="$toggle('viewSlide')" :disabled="!$derbyId"/>
                </x-slot:suffix>
            </x-ts-input>
        </div>
        <div class="mb-3">
            <x-ts-card>
                <div class="grid grid-cols-4 gap-3">
                    <x-ts-input label="Start time" readonly wire:model="schedule_time"/>
                    <x-ts-input  readonly label="Game Per Hour" wire:model="game_per_hour" wire:model="game_per_hour"/>
                    <x-ts-input  label="Min. Interval"  readonly wire:model="min_interval"/>
                    <x-ts-input  label="Start Date"  readonly wire:model="schedule_date"  />
                </div>
            </x-ts-card>
        </div>
        <x-ts-card header="Matched entries">
            <x-ts-table :headers="$matchedEntriesHeader" :rows="$this->matchedEntriesRow"  striped highlight loading>
                @interact('column_time_start', $row)
                    {{ Carbon::parse($row->start_time)->format('h:i A') }}
                @endinteract
                @interact('column_fight_number', $row)
                    @php
                        $hl = strtolower($row->highlight ?? '');
                        $badgeClass = match($hl) {
                            'red' => 'bg-red-100 text-red-700 border-red-300 dark:bg-red-950/60 dark:text-red-300 dark:border-red-800',
                            'green' => 'bg-green-100 text-green-700 border-green-300 dark:bg-green-950/60 dark:text-green-300 dark:border-green-800',
                            'blue' => 'bg-blue-100 text-blue-700 border-blue-300 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800',
                            'teal' => 'bg-teal-100 text-teal-700 border-teal-300 dark:bg-teal-950/60 dark:text-teal-300 dark:border-teal-800',
                            'yellow' => 'bg-yellow-100 text-yellow-800 border-yellow-300 dark:bg-yellow-950/60 dark:text-yellow-300 dark:border-yellow-800',
                            'orange' => 'bg-orange-100 text-orange-700 border-orange-300 dark:bg-orange-950/60 dark:text-orange-300 dark:border-orange-800',
                            'gray' => 'bg-gray-100 text-gray-700 border-gray-300 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-600',
                            default => null,
                        };
                    @endphp
                    @if($badgeClass)
                        <div class="flex items-center">
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded text-xs font-bold border {{ $badgeClass }}" @if($hl === 'red') title="Interval forced / violation" @endif>
                                @if($hl === 'red')
                                    <x-ts-icon icon="exclamation-triangle" class="w-3.5 h-3.5 text-red-600 dark:text-red-400" />
                                @endif
                                {{ $row->fight_number }}
                            </span>
                        </div>
                    @else
                        <span class="font-bold text-gray-700 dark:text-gray-300">Fight #{{ $row->fight_number }}</span>
                    @endif
                @endinteract
                @interact('column_entry_1', $row)
                    @if($row->match?->matchLeft?->entryDetail?->entry?->entry_name)
                        {{ $row->match?->matchLeft?->entryDetail?->entry?->entry_name ?? '' }}
                        <span class="font-semibold text-blue-400">{{$row->match?->matchLeft?->entryDetail?->entry?->owner}}</span>
                    @endif
                @endinteract
                @interact('column_wing_band_1', $row)
                    {{ $row->match?->matchLeft?->entryDetail?->wing_band ?? '' }}
                @endinteract
                @interact('column_weight_1', $row)
                    <span class="font-semibold">{{ $row->match?->matchLeft?->entryDetail?->weight ?? '' }}</span>
                @endinteract
                @interact('column_entry_2', $row)
                    @if($row->match?->matchRight?->entryDetail?->entry?->entry_name)
                        {{ $row->match?->matchRight?->entryDetail?->entry?->entry_name ?? '' }}
                        <span class="font-semibold text-blue-400">{{$row->match?->matchRight?->entryDetail?->entry?->owner}}</span>
                    @endif
                @endinteract
                @interact('column_wing_band_2', $row)
                    {{ $row->match?->matchRight?->entryDetail?->wing_band ?? '' }}
                @endinteract
                @interact('column_weight_2', $row)
                    <span class="font-semibold">{{ $row->match?->matchRight?->entryDetail?->weight ?? '' }}</span>
                @endinteract
                @interact('column_weight_gap', $row)
                    @php
                        $gap= null;
                        if($row->match){
                            $weight1 = $row->match?->matchLeft?->entryDetail?->weight;
                            $weight2 = $row->match?->matchRight?->entryDetail?->weight;
                            $gap =  abs($weight1 - $weight2);
                        }
                    @endphp
                    <span class="font-bold {{ $gap > 30 ? 'text-red-600 dark:text-red-400' : ''}}">{{$gap}}</span>
                @endinteract
                @interact('column_action', $row)
                   <x-ts-dropdown icon="ellipsis-vertical" static sm width="xs">
                    <x-ts-dropdown.items text="Swap" color="rose" separator icon="arrows-up-down" wire:click="openSwapModal({{ $row->fight_number }})" />
                    <x-ts-dropdown.submenu text="Color Highlight" >
                        <x-ts-dropdown.items text="Green" wire:click="setColor({{$row->fight_number}},'green')" />
                        <x-ts-dropdown.items text="Red"  wire:click="setColor({{$row->fight_number}},'red')"/>
                        <x-ts-dropdown.items text="Blue"  wire:click="setColor({{$row->fight_number}},'blue')"/>
                        <x-ts-dropdown.items text="Teal"  wire:click="setColor({{$row->fight_number}},'teal')"/>
                        <x-ts-dropdown.items text="Yellow"  wire:click="setColor({{$row->fight_number}},'yellow')"/>
                        <x-ts-dropdown.items text="Orange"  wire:click="setColor({{$row->fight_number}},'orange')"/>
                        <x-ts-dropdown.items text="Gray"  wire:click="setColor({{$row->fight_number}},'gray')"/>
                        <x-ts-dropdown.items text="(none)"  wire:click="setColor({{$row->fight_number}}, 'none')"/>
                    </x-ts-dropdown.submenu>
            </x-ts-dropdown>
                @endinteract
            </x-ts-table>
        </x-ts-card>
    </div>

    <x-ts-modal wire="showMatchModal" title="Add Entries to Schedule" size="full" persistent>
        <div class="mb-6">
            {{-- Optional Entry Filter --}}
            <div class="mb-6 p-4">
                <p class="text-xs text-gray-600 dark:text-gray-400 mb-3">Leave empty to view all matches</p>
                <x-ts-select.styled
                    :request="route('api.derby.entries', ['derby_id'=> $derby_id])"
                    wire:model.live="entryId"
                    select="label:entry_name|value:id|description:owner"
                    :placeholders="[
                        'default' => 'Search entry name (optional)',
                        'empty'   => 'No data',
                    ]" />
            </div>

            
            <x-ts-table :headers="$matchesHeader" :rows="$this->matchesRow"  striped highlight loading>
                @interact('column_weight_gap', $row)
                    @if($row['weight_gap'] > 30)
                        <span class="text-red-600  dark:text-red-400 font-bold">{{$row['weight_gap']}}</span>
                    @else
                        <span>{{$row['weight_gap']}}</span>
                    @endif
                @endinteract
                @interact('column_time', $row)
                    @if($row['time'])
                        {{ Carbon::parse($row['time'])->format('h:i A')}}
                    @endif
                @endinteract
                @interact('column_fight_number', $row)
                    @if($row['fight_number'])
                        <div class="text-center">
                            <span class="font-bold text-center">{{$row['fight_number'] }}</span>
                        </div>
                    @else
                    <input type="number" 
                            class="px-3 py-1 rounded text-sm font-semibold  dark:bg-gray-700 w-25" 
                            wire:keydown.enter="insertToSchedule({{$row['match_id']}}, $event.target.value)"
                        />
                    @endif
                @endinteract
            </x-ts-table>

            @if(count($this->matchedEntriesRow) > 0)
                <p class="text-xs text-gray-600 dark:text-gray-400 mt-2">
                    Available fights:  {{ count($this->matchedEntriesRow) }}
                </p>
            @endif

            {{-- Scheduled Entries Preview --}}
            @if(!empty($insertedSchedules))
            <div class="mt-6 pt-6 border-t">
                <label class="block text-sm font-semibold mb-3">Scheduled Entries ({{ count($insertedSchedules) }})</label>
                <div class="space-y-2 max-h-72 overflow-y-auto">
                    @foreach($insertedSchedules as $schedule)
                    <div class="flex items-center justify-between p-3 bg-green-50 dark:bg-green-900/20 rounded border border-green-200 dark:border-green-800">
                        <div class="flex-1 min-w-0">
                            <p class="font-semibold text-sm">Fight #{{ $schedule['fight_number'] }} at {{ $schedule['time_start'] }}</p>
                            <p class="text-xs text-gray-600 dark:text-gray-400 truncate">
                                {{ $schedule['entry_1'] }} ({{ $schedule['weight_1'] }}kg) vs {{ $schedule['entry_2'] }} ({{ $schedule['weight_2'] }}kg)
                            </p>
                        </div>
                        <button 
                            type="button"
                            wire:click="removeScheduledEntry({{ $schedule['fight_number'] }})"
                            class="ml-2 px-2 py-1 text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300 hover:bg-red-100 dark:hover:bg-red-900/30 rounded transition"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        <x-slot:footer>
            <div class="flex justify-end gap-3">
                <x-ts-button 
                    wire:click="$toggle('showMatchModal')"
                    text="Done"
                />
            </div>
        </x-slot:footer>
    </x-ts-modal>

    {{-- Swap Fight Modal --}}
    <x-ts-modal wire="showSwapModal" title="Swap Fight Schedule" size="5xl" center>
        <div class="space-y-4">
            <p class="text-sm text-gray-600 dark:text-gray-400">
                Select a target fight to swap with <span class="font-bold text-blue-600 dark:text-blue-400">Fight #{{ $sourceFightNumber }}</span>. The fight matches, weight information, and highlights will exchange places.
            </p>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Source Fight Card --}}
                <div class="p-4 rounded-xl border border-blue-200 dark:border-blue-900 bg-blue-50/50 dark:bg-blue-950/20">
                    <div class="flex items-center justify-between mb-3">
                        <span class="px-2.5 py-1 text-xs font-bold uppercase tracking-wider rounded-full bg-blue-600 text-white">
                            Current Fight #{{ $sourceFightNumber }}
                        </span>
                        @if($this->sourceFightDetail?->start_time)
                            <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">
                                {{ Carbon::parse($this->sourceFightDetail->start_time)->format('h:i A') }}
                            </span>
                        @endif
                    </div>

                    @if($this->sourceFightDetail?->match)
                        @php
                            $srcLeft = $this->sourceFightDetail->match->matchLeft?->entryDetail;
                            $srcRight = $this->sourceFightDetail->match->matchRight?->entryDetail;
                            $srcGap = ($srcLeft && $srcRight) ? abs(($srcLeft->weight ?? 0) - ($srcRight->weight ?? 0)) : 0;
                        @endphp
                        <div class="space-y-2 text-xs">
                            <div class="p-2.5 rounded-lg bg-white dark:bg-gray-800 shadow-sm border border-gray-100 dark:border-gray-700">
                                <div class="font-bold text-gray-800 dark:text-gray-100 text-sm">
                                    {{ $srcLeft?->entry?->entry_name ?? 'TBD' }}
                                </div>
                                <div class="text-gray-500 dark:text-gray-400 flex justify-between mt-1">
                                    <span class="font-semibold text-blue-500">{{ $srcLeft?->entry?->owner ?? '-' }}</span>
                                    <span>Wt: <strong>{{ $srcLeft?->weight ?? '-' }}</strong> | Band: {{ $srcLeft?->wing_band ?? '-' }}</span>
                                </div>
                            </div>
                            <div class="text-center font-bold text-gray-400 text-xs py-0.5">VS</div>
                            <div class="p-2.5 rounded-lg bg-white dark:bg-gray-800 shadow-sm border border-gray-100 dark:border-gray-700">
                                <div class="font-bold text-gray-800 dark:text-gray-100 text-sm">
                                    {{ $srcRight?->entry?->entry_name ?? 'TBD' }}
                                </div>
                                <div class="text-gray-500 dark:text-gray-400 flex justify-between mt-1">
                                    <span class="font-semibold text-blue-500">{{ $srcRight?->entry?->owner ?? '-' }}</span>
                                    <span>Wt: <strong>{{ $srcRight?->weight ?? '-' }}</strong> | Band: {{ $srcRight?->wing_band ?? '-' }}</span>
                                </div>
                            </div>
                            <div class="flex justify-between items-center pt-2 text-xs text-gray-500">
                                <span>Weight Gap: <strong class="{{ $srcGap > 30 ? 'text-red-500 font-bold' : 'text-gray-700 dark:text-gray-300' }}">{{ $srcGap }}</strong></span>
                                @if($this->sourceFightDetail->highlight)
                                    <span class="capitalize font-semibold text-xs px-2 py-0.5 rounded bg-gray-200 dark:bg-gray-700">
                                        Highlight: {{ $this->sourceFightDetail->highlight }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="p-8 text-center text-sm text-gray-400 dark:text-gray-500 italic">
                            (Empty Slot / No Match Assigned)
                        </div>
                    @endif
                </div>

                {{-- Target Fight Card --}}
                <div class="p-4 rounded-xl border border-purple-200 dark:border-purple-900 bg-purple-50/50 dark:bg-purple-950/20">
                    <div class="flex items-center justify-between mb-3">
                        <span class="px-2.5 py-1 text-xs font-bold uppercase tracking-wider rounded-full bg-purple-600 text-white">
                            Target Fight {{ $targetFightNumber ? '#' . $targetFightNumber : '' }}
                        </span>
                        @if($this->targetFightDetail?->start_time)
                            <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">
                                {{ Carbon::parse($this->targetFightDetail->start_time)->format('h:i A') }}
                            </span>
                        @endif
                    </div>

                    <div class="mb-3">
                        <x-ts-select.styled
                            searchable 
                            wire:model.live="targetFightNumber"
                            :options="$this->swapTargetOptions"
                            select="label:label|value:value"
                            :placeholders="[
                                'default' => 'This is the default placeholder',
                                'search'  => 'This is the search placeholder',
                                'empty'   => 'This is the empty placeholder',
                            ]"
                        />
                    </div>

                    @if($this->targetFightDetail?->match)
                        @php
                            $tgtLeft = $this->targetFightDetail->match->matchLeft?->entryDetail;
                            $tgtRight = $this->targetFightDetail->match->matchRight?->entryDetail;
                            $tgtGap = ($tgtLeft && $tgtRight) ? abs(($tgtLeft->weight ?? 0) - ($tgtRight->weight ?? 0)) : 0;
                        @endphp
                        <div class="space-y-2 text-xs">
                            <div class="p-2.5 rounded-lg bg-white dark:bg-gray-800 shadow-sm border border-gray-100 dark:border-gray-700">
                                <div class="font-bold text-gray-800 dark:text-gray-100 text-sm">
                                    {{ $tgtLeft?->entry?->entry_name ?? 'TBD' }}
                                </div>
                                <div class="text-gray-500 dark:text-gray-400 flex justify-between mt-1">
                                    <span class="font-semibold text-purple-500">{{ $tgtLeft?->entry?->owner ?? '-' }}</span>
                                    <span>Wt: <strong>{{ $tgtLeft?->weight ?? '-' }}</strong> | Band: {{ $tgtLeft?->wing_band ?? '-' }}</span>
                                </div>
                            </div>
                            <div class="text-center font-bold text-gray-400 text-xs py-0.5">VS</div>
                            <div class="p-2.5 rounded-lg bg-white dark:bg-gray-800 shadow-sm border border-gray-100 dark:border-gray-700">
                                <div class="font-bold text-gray-800 dark:text-gray-100 text-sm">
                                    {{ $tgtRight?->entry?->entry_name ?? 'TBD' }}
                                </div>
                                <div class="text-gray-500 dark:text-gray-400 flex justify-between mt-1">
                                    <span class="font-semibold text-purple-500">{{ $tgtRight?->entry?->owner ?? '-' }}</span>
                                    <span>Wt: <strong>{{ $tgtRight?->weight ?? '-' }}</strong> | Band: {{ $tgtRight?->wing_band ?? '-' }}</span>
                                </div>
                            </div>
                            <div class="flex justify-between items-center pt-2 text-xs text-gray-500">
                                <span>Weight Gap: <strong class="{{ $tgtGap > 30 ? 'text-red-500 font-bold' : 'text-gray-700 dark:text-gray-300' }}">{{ $tgtGap }}</strong></span>
                                @if($this->targetFightDetail->highlight)
                                    <span class="capitalize font-semibold text-xs px-2 py-0.5 rounded bg-gray-200 dark:bg-gray-700">
                                        Highlight: {{ $this->targetFightDetail->highlight }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    @elseif($targetFightNumber)
                        <div class="p-8 text-center text-sm text-gray-400 dark:text-gray-500 italic">
                            (Empty Slot / No Match Assigned)
                        </div>
                    @else
                        <div class="p-8 text-center text-xs text-gray-400 dark:text-gray-500">
                            Choose a fight from the dropdown above to preview
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <x-slot:footer>
            <div class="flex justify-end gap-3">
                <x-ts-button flat sm wire:click="$set('showSwapModal', false)">
                    Cancel
                </x-ts-button>
                <x-ts-button 
                    sm 
                    color="rose" 
                    icon="arrows-up-down"
                    wire:click="swapFightsAction" 
                    loading="swapFightsAction"
                    :disabled="!$targetFightNumber"
                >
                    Confirm Swap
                </x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    {{-- <x-ts-slide wire="viewSlide">
       <div class="grid gap-3">
            <x-ts-stats title="Type" :number="$derbyType" />
            <x-ts-stats title="Max Entry Number" :number="$maxEntryNumber" animated/>
            <x-ts-stats title="Total Registered Entries" :number="$totalRegisteredEntries" />
            <x-ts-stats title="Schedule" :number="$schedule" />
       </div>
    </x-ts-slide> --}}

     <x-ts-dial lg>
            <x-ts-dial.items icon="arrow-down-on-square" label="Add shedule entry" wire:click="$toggle('showMatchModal')" navigate />
            <x-ts-dial.items icon="bolt" label="Autofill schedule" wire:click="autofillScheduleAction" />
            <x-ts-dial.items icon="document" label="Export individual"  wire:click="downloadPdf"/>
            <x-ts-dial.items icon="document" label="Export Schedule"  wire:click="downloadSchedulePdf"/>
    </x-ts-dial>
</div>
