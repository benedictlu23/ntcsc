<?php

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use TallStackUi\Traits\Interactions;
use App\Models\Derby\Derby;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Services\Schedule\ScheduleService;
use Carbon\Carbon;
use function Spatie\LaravelPdf\Support\pdf;

new class extends Component
{
    use Interactions;

    public ?int $sched_id = null;
    public ?int $derby_id = null;
    public ?string $derby_name = null;
    public ?string $derby_description = null;
    public ?string $schedule_time = null;
    public $game_per_hour = null;
    public $min_interval = null;
    public ?string $schedule_date = null;

    // Modal visibility
    public bool $showMatchModal = false;
    public bool $showSwapModal = false;
    public bool $showMoveModal = false;

    // Filters and selections
    public ?int $entryId = null;
    public ?string $categoryFilter = null;
    public ?int $match_id = null;

    // Swap state
    public ?int $sourceFightNumber = null;
    public ?int $targetFightNumber = null;

    // Move state
    public ?int $moveSourceFightNumber = null;
    public ?int $moveTargetFightNumber = null;
    public string $moveMode = 'shift';

    #[On('match-result-updated')]
    public function onResultUpdated(): void
    {
        // Triggers reactive refresh of computed properties
    }

    public function mount($id)
    {
        $sched = Schedule::with('derby')->findOrFail($id);
        $this->sched_id = (int) $id;
        $this->derby_id = (int) $sched->derby_id;
        $this->derby_name = $sched->derby?->title;
        $this->derby_description = $sched->derby?->description;
        $this->schedule_time = Carbon::parse($sched->schedule_time)->format('h:i A');
        $this->game_per_hour = $sched->game_per_hour;
        $this->min_interval = $sched->min_interval;
        $this->schedule_date = Carbon::parse($sched->schedule_date)->format('M. d, Y');
    }

    public function resetScheduleAction()
    {
        $this->dialog()
            ->question('Reset Schedule?', 'Are you sure you want to reset all applied schedule assignments?')
            ->confirm('Confirm', 'resetSchedule')
            ->cancel('Cancel')
            ->send();
    }

    public function resetSchedule(ScheduleService $service)
    {
        try {
            $service->resetSchedule((int) $this->sched_id);
            $this->toast()
                ->success('Schedule Reset', 'Schedule assignments have been reset successfully.')
                ->send();
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Error', 'An error occurred while resetting schedule: ' . $e->getMessage())
                ->send();
        }
    }

    public function insertToSchedule(int $matchId, int $fightNumber)
    {
        if ($fightNumber < 1) {
            $this->toast()
                ->warning('Invalid Fight Number', 'Fight number must be greater than zero.')
                ->send();
            return;
        }

        try {
            $service = app(ScheduleService::class);
            $payload = [
                'schedule_id'  => (int) $this->sched_id,
                'fight_number' => (int) $fightNumber,
                'match_id'     => (int) $matchId,
            ];
            $service->addToSchedule($payload);

            $this->toast()
                ->success('Schedule Added', "Match has been assigned to Fight #{$fightNumber}.")
                ->send();
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Error', 'An error occurred while assigning fight: ' . $e->getMessage())
                ->send();
        }
    }

    public function removeScheduledEntryAction(int $fight_number, int $match_id)
    {
        $this->match_id = $match_id;
        $this->dialog()
            ->question('Remove Schedule Entry?', "Are you sure you want to remove Fight #{$fight_number} from the schedule?")
            ->confirm('Confirm', 'removeScheduledEntry')
            ->cancel('Cancel')
            ->send();
    }

    public function removeScheduledEntry(ScheduleService $service)
    {
        try {
            $payload = [
                'match_id'    => (int) $this->match_id,
                'schedule_id' => (int) $this->sched_id,
            ];
            $service->removeFromScheduleEntry($payload);
            $this->toast()
                ->success('Entry Removed', 'Schedule entry removed successfully.')
                ->send();
            $this->reset(['match_id']);
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Error', 'An error occurred while removing entry: ' . $e->getMessage())
                ->send();
        }
    }

    public function setColor(int $fightNumber, string $color)
    {
        try {
            $service = app(ScheduleService::class);
            $payload = [
                'schedule_id'  => (int) $this->sched_id,
                'fight_number' => (int) $fightNumber,
                'color'        => $color === 'none' ? null : $color,
            ];
            $service->setColor($payload);

            $label = $color === 'none' ? 'cleared' : $color;
            $this->toast()
                ->success('Schedule Highlighted', "Fight #{$fightNumber} highlight set to {$label}.")
                ->send();
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Error', 'An error occurred while updating highlight: ' . $e->getMessage())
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
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Error', 'An error occurred while swapping fights: ' . $e->getMessage())
                ->send();
        }
    }

    public function openMoveModal(int $fightNumber)
    {
        $this->moveSourceFightNumber = $fightNumber;
        $this->moveTargetFightNumber = null;
        $this->moveMode = 'shift';
        $this->showMoveModal = true;
    }

    public function moveFightAction()
    {
        if (! $this->moveSourceFightNumber || ! $this->moveTargetFightNumber) {
            $this->toast()
                ->warning('Target Required', 'Please select a destination fight number to move to.')
                ->send();
            return;
        }

        if ($this->moveSourceFightNumber === $this->moveTargetFightNumber) {
            $this->toast()
                ->warning('Invalid Target', 'Cannot move a fight to its current position.')
                ->send();
            return;
        }

        try {
            $service = app(ScheduleService::class);
            $service->moveFight(
                (int) $this->sched_id,
                (int) $this->moveSourceFightNumber,
                (int) $this->moveTargetFightNumber,
                $this->moveMode ?? 'shift'
            );

            $from = $this->moveSourceFightNumber;
            $to = $this->moveTargetFightNumber;

            $this->showMoveModal = false;
            $this->moveSourceFightNumber = null;
            $this->moveTargetFightNumber = null;

            $this->toast()
                ->success('Fight Moved', "Fight #{$from} has been moved to Fight #{$to} successfully.")
                ->send();
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Error', 'An error occurred while moving fight: ' . $e->getMessage())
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
            $data = $service->getIndividualScheduleData((int) $this->sched_id, $this->entryId ? (int) $this->entryId : null);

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
            $data = $service->getScheduleExportData((int) $this->sched_id);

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

    public function downloadBlankSchedulePdf()
    {
        try {
            $service = app(ScheduleService::class);
            $data = $service->getBlankScheduleExportData((int) $this->sched_id);

            if (empty($data['fights'])) {
                $this->toast()
                    ->warning('No Fight Slots', 'There are no fight slots to export.')
                    ->send();
                return;
            }

            $reference = str_replace(['/', '\\', ' '], '-', $data['schedule']['reference'] ?? 'SCH');
            $derbyTitle = \Illuminate\Support\Str::slug($data['derby']['title'] ?? 'derby');
            $filename = "blank-match-schedule-{$derbyTitle}-{$reference}.pdf";

            $pdfContent = pdf()
                ->view('pdf.blank-derby-schedule', $data)
                ->format('a4')
                ->generatePdfContent();

            return response()->streamDownload(function () use ($pdfContent) {
                echo $pdfContent;
            }, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Throwable $e) {
            $this->toast()
                ->error('Export Failed', 'An error occurred while generating the blank PDF: ' . $e->getMessage())
                ->send();
        }
    }

    public function with(): array
    {
        return [
            'matchedEntriesHeader' => [
                ['index' => 'fight_number', 'label' => 'fight no.'],
                ['index' => 'time_start', 'label' => 'time'],
                ['index' => 'entry_1', 'label' => 'entry'],
                ['index' => 'wing_band_1', 'label' => 'wing band'],
                ['index' => 'weight_1', 'label' => 'weight'],
                ['index' => 'weight_gap', 'label' => 'gap'],
                ['index' => 'weight_2', 'label' => 'weight'],
                ['index' => 'wing_band_2', 'label' => 'wing band'],
                ['index' => 'entry_2', 'label' => 'entry'],
                ['index' => 'action', 'label' => 'action'],
            ],
            'matchesHeader' => [
                ['index' => 'match_no', 'label' => 'match no.'],
                ['index' => 'entry_1', 'label' => 'entry'],
                ['index' => 'wing_band_1', 'label' => 'wing band'],
                ['index' => 'weight_1', 'label' => 'weight'],
                ['index' => 'weight_gap', 'label' => 'gap'],
                ['index' => 'weight_2', 'label' => 'weight'],
                ['index' => 'wing_band_2', 'label' => 'wing band'],
                ['index' => 'entry_2', 'label' => 'entry'],
                ['index' => 'time', 'label' => 'time'],
                ['index' => 'fight_number', 'label' => 'fight no.'],
            ],
        ];
    }

    #[Computed]
    public function matchesRow()
    {
        if (! $this->showMatchModal || ! $this->derby_id) {
            return [];
        }

        $derby = Derby::with([
            'matches.matchDetails.entryDetail.entry',
            'matches.scheduleDetails',
        ])->find($this->derby_id);



        return $derby->matches->map(function ($match) {
            $left  = $match->matchDetails->firstWhere('position', 'LEFT');
            $right = $match->matchDetails->firstWhere('position', 'RIGHT');
            $matchSchedule = $match->scheduleDetails->firstWhere('schedule_id', $this->sched_id);

            $leftEntryDtl  = $left?->entryDetail;
            $rightEntryDtl = $right?->entryDetail;

            if ($this->entryId) {
                $leftEntryId  = $leftEntryDtl?->entry_id;
                $rightEntryId = $rightEntryDtl?->entry_id;

                if ($leftEntryId != $this->entryId && $rightEntryId != $this->entryId) {
                    return null;
                }
            }

            $leftWeight  = $leftEntryDtl?->weight ?? 0;
            $rightWeight = $rightEntryDtl?->weight ?? 0;
            $gap         = ($left && $right) ? abs($leftWeight - $rightWeight) : 0;

            $leftEntry  = $leftEntryDtl?->entry;
            $rightEntry = $rightEntryDtl?->entry;

            if ($this->categoryFilter) {
                $filter = strtoupper(trim($this->categoryFilter));
                $leftCat = strtoupper(trim($leftEntryDtl?->category ?: ($leftEntry?->category ?: '')));
                $rightCat = strtoupper(trim($rightEntryDtl?->category ?: ($rightEntry?->category ?: '')));
                if ($filter === 'STAG') {
                    if (!str_contains($leftCat, 'STAG') && !str_contains($rightCat, 'STAG')) {
                        return null;
                    }
                } else {
                    if ($leftCat !== $filter && $rightCat !== $filter) {
                        return null;
                    }
                }
            }

            return [
                'match_id'      => $match->id,
                'match_no'      => $match->match_number,
                'entry_1_id'    => $left?->entry_dtl_id,
                'entry_1'       => $leftEntry ? "{$leftEntry->entry_name} ({$leftEntry->owner})" : '',
                'category_1'    => $leftEntryDtl?->category ?: ($leftEntry?->category ?: ''),
                'weight_1'      => $leftWeight,
                'wing_band_1'   => $leftEntryDtl?->wing_band ?? '-',
                'weight_gap'    => $gap,
                'entry_2_id'    => $right?->entry_dtl_id,
                'entry_2'       => $rightEntry ? "{$rightEntry->entry_name} ({$rightEntry->owner})" : '',
                'category_2'    => $rightEntryDtl?->category ?: ($rightEntry?->category ?: ''),
                'weight_2'      => $rightWeight,
                'wing_band_2'   => $rightEntryDtl?->wing_band ?? '-',
                'time'          => $matchSchedule?->start_time,
                'fight_number'  => $matchSchedule?->fight_number,
                'highlight'     => $matchSchedule?->fight_number ? 'green' : null,
            ];
        })
        ->filter()
        ->sortBy(function ($item) {
            $cat = strtoupper(trim($item['category_1'] ?: ($item['category_2'] ?: 'COCK')));
            $p = match($cat) {
                'STAG 1' => 1,
                'STAG 2' => 2,
                'STAG' => 3,
                'BULLSTAG' => 4,
                'COCK' => 5,
                default => 6,
            };
            return sprintf('%02d_%06d', $p, (int)($item['weight_1'] ?? 0));
        })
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
                'match.result',
            ])
            ->where('schedule_id', $this->sched_id)
            ->orderBy('fight_number', 'asc')
            ->get();
    }

    #[Computed]
    public function swapTargetOptions(): array
    {
        if (! $this->showSwapModal || ! $this->sched_id) {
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
                'label'       => "#{$item->fight_number} ({$time})",
                'value'       => $item->fight_number,
                'description' => $matchDesc,
            ];
        })->toArray();
    }

    #[Computed]
    public function sourceFightDetail()
    {
        if (! $this->showSwapModal || ! $this->sourceFightNumber || ! $this->sched_id) {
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
        if (!$this->showSwapModal || ! $this->targetFightNumber || ! $this->sched_id) {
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

    #[Computed]
    public function moveTargetOptions(): array
    {
        if (! $this->showMoveModal || ! $this->sched_id) {
            return [];
        }

        $details = ScheduleDetail::query()
            ->with([
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
            ])
            ->where('schedule_id', $this->sched_id)
            ->where('fight_number', '!=', $this->moveSourceFightNumber)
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
                'label'       => "#{$item->fight_number} ({$time})",
                'value'       => $item->fight_number,
                'description' => $matchDesc,
            ];
        })->toArray();
    }

    #[Computed]
    public function moveSourceFightDetail()
    {
        if (! $this->showMoveModal || ! $this->moveSourceFightNumber || ! $this->sched_id) {
            return null;
        }

        return ScheduleDetail::query()
            ->with([
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
            ])
            ->where('schedule_id', $this->sched_id)
            ->where('fight_number', $this->moveSourceFightNumber)
            ->first();
    }

    #[Computed]
    public function moveTargetFightDetail()
    {
        if (! $this->showMoveModal || ! $this->moveTargetFightNumber || ! $this->sched_id) {
            return null;
        }

        return ScheduleDetail::query()
            ->with([
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
            ])
            ->where('schedule_id', $this->sched_id)
            ->where('fight_number', $this->moveTargetFightNumber)
            ->first();
    }
};
?>

<div>
    <div class="w-full mb-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-2" wire:key="derby-container">
            <x-ts-input label="Derby Name" wire:model="derby_name" readonly />
            <x-ts-input label="Derby Description" wire:model="derby_description" readonly />
        </div>
        <div class="mb-3">
            <x-ts-card>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
                    <x-ts-input label="Start time" readonly wire:model="schedule_time" />
                    <x-ts-input label="Game Per Hour" readonly wire:model="game_per_hour" />
                    <x-ts-input label="Min. Interval" readonly wire:model="min_interval" />
                    <x-ts-input label="Start Date" readonly wire:model="schedule_date" />
                </div>
            </x-ts-card>
        </div>
        <x-ts-card header="Matched entries" loading>
            <div class="table-responsive-wrapper">
                <x-ts-table :headers="$matchedEntriesHeader" :rows="$this->matchedEntriesRow" striped highlight compact>
                    @interact('column_time_start', $row)
                        <span class="whitespace-nowrap text-xs sm:text-sm font-medium">
                            {{ Carbon::parse($row->start_time)->format('h:i A') }}
                        </span>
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
                            <div class="flex items-center gap-1.5 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded text-xs font-bold border {{ $badgeClass }}" @if($hl === 'red') title="Interval forced / violation" @endif>
                                    @if($hl === 'red')
                                        <x-ts-icon icon="exclamation-triangle" class="w-3.5 h-3.5 text-red-600 dark:text-red-400" />
                                    @endif
                                    #{{ $row->fight_number }}
                                </span>
                                @if($row->match?->result)
                                    @php
                                        $res = $row->match->result;
                                        $resBadge = match($res->winning_position) {
                                            'LEFT' => 'bg-emerald-600 text-white',
                                            'RIGHT' => 'bg-sky-600 text-white',
                                            'DRAW' => 'bg-amber-500 text-white',
                                            'NO_CONTEST' => 'bg-gray-600 text-white',
                                            'CANCELLED' => 'bg-red-600 text-white',
                                            default => 'bg-gray-500 text-white',
                                        };
                                        $posLabel = match($res->winning_position) {
                                            'LEFT' => 'L',
                                            'RIGHT' => 'R',
                                            'DRAW' => 'DRAW',
                                            'NO_CONTEST' => 'NC',
                                            'CANCELLED' => 'CAN',
                                            default => '?',
                                        };
                                    @endphp
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-black {{ $resBadge }}" title="{{ $res->status }}: {{ $res->winning_position }}">
                                        {{ $posLabel }}
                                    </span>
                                @endif
                            </div>
                        @else
                            <div class="flex items-center gap-1.5 whitespace-nowrap">
                                <span class="font-bold text-gray-700 dark:text-gray-300 text-xs sm:text-sm">#{{ $row->fight_number }}</span>
                                @if($row->match?->result)
                                    @php
                                        $res = $row->match->result;
                                        $resBadge = match($res->winning_position) {
                                            'LEFT' => 'bg-emerald-600 text-white',
                                            'RIGHT' => 'bg-sky-600 text-white',
                                            'DRAW' => 'bg-amber-500 text-white',
                                            'NO_CONTEST' => 'bg-gray-600 text-white',
                                            'CANCELLED' => 'bg-red-600 text-white',
                                            default => 'bg-gray-500 text-white',
                                        };
                                        $posLabel = match($res->winning_position) {
                                            'LEFT' => 'L',
                                            'RIGHT' => 'R',
                                            'DRAW' => 'DRAW',
                                            'NO_CONTEST' => 'NC',
                                            'CANCELLED' => 'CAN',
                                            default => '?',
                                        };
                                    @endphp
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-black {{ $resBadge }}" title="{{ $res->status }}: {{ $res->winning_position }}">
                                        {{ $posLabel }}
                                    </span>
                                @endif
                            </div>
                        @endif
                    @endinteract
                    @interact('column_entry_1', $row)
                        @if($row->match?->matchLeft?->entryDetail?->entry?->entry_name)
                            <div class="whitespace-nowrap">
                                <span class="font-semibold text-xs sm:text-sm text-gray-900 dark:text-gray-100">{{ $row->match?->matchLeft?->entryDetail?->entry?->entry_name }}</span>
                                <span class="text-xs text-blue-600 dark:text-blue-400 font-medium">({{ $row->match?->matchLeft?->entryDetail?->entry?->owner }})</span>
                            </div>
                        @endif
                    @endinteract
                    @interact('column_wing_band_1', $row)
                        <span class="whitespace-nowrap text-xs sm:text-sm">{{ $row->match?->matchLeft?->entryDetail?->wing_band ?? '-' }}</span>
                    @endinteract
                    @interact('column_weight_1', $row)
                        <span class="font-semibold whitespace-nowrap text-xs sm:text-sm">{{ $row->match?->matchLeft?->entryDetail?->weight ?? '-' }}</span>
                    @endinteract
                    @interact('column_entry_2', $row)
                        @if($row->match?->matchRight?->entryDetail?->entry?->entry_name)
                            <div class="whitespace-nowrap">
                                <span class="font-semibold text-xs sm:text-sm text-gray-900 dark:text-gray-100">{{ $row->match?->matchRight?->entryDetail?->entry?->entry_name }}</span>
                                <span class="text-xs text-blue-600 dark:text-blue-400 font-medium">({{ $row->match?->matchRight?->entryDetail?->entry?->owner }})</span>
                            </div>
                        @endif
                    @endinteract
                    @interact('column_wing_band_2', $row)
                        <span class="whitespace-nowrap text-xs sm:text-sm">{{ $row->match?->matchRight?->entryDetail?->wing_band ?? '-' }}</span>
                    @endinteract
                    @interact('column_weight_2', $row)
                        <span class="font-semibold whitespace-nowrap text-xs sm:text-sm">{{ $row->match?->matchRight?->entryDetail?->weight ?? '-' }}</span>
                    @endinteract
                    @interact('column_weight_gap', $row)
                        @php
                            $gap = null;
                            if($row->match){
                                $weight1 = $row->match?->matchLeft?->entryDetail?->weight;
                                $weight2 = $row->match?->matchRight?->entryDetail?->weight;
                                $gap = abs($weight1 - $weight2);
                            }
                        @endphp
                        <span class="font-bold whitespace-nowrap text-xs sm:text-sm {{ $gap > 30 ? 'text-red-600 dark:text-red-400' : '' }}">{{ $gap }}</span>
                    @endinteract
                    @interact('column_action', $row)
                        <x-ts-dropdown icon="ellipsis-vertical" static sm width="xs">
                            @if($row->match_id)
                                <x-ts-dropdown.items text="Score / Result" icon="trophy" wire:click="$dispatch('open-match-result-modal', { matchId: {{ $row->match_id }} })" />
                            @endif
                            <x-ts-dropdown.items text="Swap" separator icon="arrow-path-rounded-square" wire:click="openSwapModal({{ $row->fight_number }})" />
                            <x-ts-dropdown.items text="Move" separator icon="arrows-up-down" wire:click="openMoveModal({{ $row->fight_number }})" />
                            <x-ts-dropdown.items text="Remove from schedule" separator icon="trash" wire:click="removeScheduledEntryAction({{ $row->fight_number }}, {{ $row->match_id }})" />
                            <x-ts-dropdown.submenu text="Color Highlight">
                                <x-ts-dropdown.items text="Green" wire:click="setColor({{ $row->fight_number }}, 'green')" />
                                <x-ts-dropdown.items text="Blue" wire:click="setColor({{ $row->fight_number }}, 'blue')" />
                                <x-ts-dropdown.items text="Fuchsia" wire:click="setColor({{ $row->fight_number }}, 'fuchsia')" />
                                <x-ts-dropdown.items text="Teal" wire:click="setColor({{ $row->fight_number }}, 'teal')" />
                                <x-ts-dropdown.items text="Yellow" wire:click="setColor({{ $row->fight_number }}, 'yellow')" />
                                <x-ts-dropdown.items text="Orange" wire:click="setColor({{ $row->fight_number }}, 'orange')" />
                                <x-ts-dropdown.items text="Gray" wire:click="setColor({{ $row->fight_number }}, 'gray')" />
                                <x-ts-dropdown.items text="(none)" wire:click="setColor({{ $row->fight_number }}, 'none')" />
                            </x-ts-dropdown.submenu>
                        </x-ts-dropdown>
                    @endinteract
                </x-ts-table>
            </div>
        </x-ts-card>
    </div>

    {{-- Add Entries to Schedule Modal --}}
    <x-ts-modal wire="showMatchModal" title="Add Entries to Schedule" size="full" persistent>
        <x-ts-card shadowless>
            <div class="mb-4 sm:mb-6">
                {{-- Optional Category & Entry Filter --}}
                <div class="mb-4 p-2 sm:p-4">
                    <p class="text-xs text-gray-600 dark:text-gray-400 mb-2">Filter matches by category or entry (optional)</p>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full sm:max-w-2xl">
                        <div class="w-full sm:w-48">
                            <x-ts-select.styled
                                wire:key="select-sched-cat-{{ $derby_id }}"
                                wire:model.live="categoryFilter"
                                :options="[
                                    ['label' => 'All Categories', 'value' => ''],
                                    ['label' => 'COCK', 'value' => 'COCK'],
                                    ['label' => 'STAG 1', 'value' => 'STAG 1'],
                                    ['label' => 'STAG 2', 'value' => 'STAG 2'],
                                    ['label' => 'BULLSTAG', 'value' => 'BULLSTAG'],
                                ]"
                                select="label:label|value:value"
                                :placeholders="['default' => 'All Categories']"
                            />
                        </div>
                        <div class="w-full sm:w-80">
                            <x-ts-select.styled
                                wire:key="select-sched-entries-{{ $derby_id }}"
                                :request="[
                                    'url' => route('api.derby.entries'),
                                    'params' => ['derby_id' => $derby_id],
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
            
                <x-ts-card loading shadowless>
                    <div class="table-responsive-wrapper">
                        <x-ts-table :headers="$matchesHeader" :rows="$this->matchesRow" striped highlight compact>
                            @interact('column_match_no', $row)
                                <span class="font-bold text-gray-700 dark:text-gray-300 text-xs sm:text-sm whitespace-nowrap">#{{ $row['match_no'] }}</span>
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
                                        <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold border {{ $b1 }}">
                                            {{ $c1 }}
                                        </span>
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
                                        <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold border {{ $b2 }}">
                                            {{ $c2 }}
                                        </span>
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
                            @interact('column_weight_gap', $row)
                                @if($row['weight_gap'] > 30)
                                    <span class="text-red-600 dark:text-red-400 font-bold text-xs sm:text-sm whitespace-nowrap">{{ $row['weight_gap'] }}</span>
                                @else
                                    <span class="text-xs sm:text-sm whitespace-nowrap">{{ $row['weight_gap'] }}</span>
                                @endif
                            @endinteract
                            @interact('column_time', $row)
                                @if($row['time'])
                                    <span class="whitespace-nowrap text-xs sm:text-sm">{{ Carbon::parse($row['time'])->format('h:i A') }}</span>
                                @endif
                            @endinteract
                            @interact('column_fight_number', $row)
                                @if($row['fight_number'])
                                    @php
                                        $hl = strtolower($row['highlight'] ?? '');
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
                                        <div class="flex items-center justify-center whitespace-nowrap">
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded text-xs font-bold border {{ $badgeClass }}" @if($hl === 'red') title="Interval forced / violation" @endif>
                                                @if($hl === 'red')
                                                    <x-ts-icon icon="exclamation-triangle" class="w-3.5 h-3.5 text-red-600 dark:text-red-400" />
                                                @endif
                                                #{{ $row['fight_number'] }}
                                            </span>
                                        </div>
                                    @else
                                        <div class="text-center whitespace-nowrap">
                                            <span class="font-bold text-gray-700 dark:text-gray-300 text-xs sm:text-sm">#{{ $row['fight_number'] }}</span>
                                        </div>
                                    @endif
                                @else
                                    <div class="flex items-center justify-center">
                                        <input
                                            type="number"
                                            min="1"
                                            placeholder="Fight #"
                                            class="px-2 py-1 rounded text-xs sm:text-sm font-semibold border border-gray-300 dark:border-gray-600 dark:bg-gray-700 w-20 sm:w-24 text-center focus:ring-1 focus:ring-primary-500 focus:outline-none" 
                                            wire:keydown.enter="insertToSchedule({{ $row['match_id'] }}, $event.target.value)"
                                        />
                                    </div>
                                @endif
                            @endinteract
                        </x-ts-table>
                    </div>
                </x-ts-card>
            
                @if(count($this->matchedEntriesRow) > 0)
                    <p class="text-xs text-gray-600 dark:text-gray-400 mt-2">
                        Total scheduled fights: {{ count($this->matchedEntriesRow->whereNotNull('match_id')) }} / {{ count($this->matchedEntriesRow) }}
                    </p>
                @endif
            </div>
        </x-ts-card>

        <x-slot:footer>
            <div class="flex justify-end gap-3 w-full sm:w-auto">
                <x-ts-button 
                    wire:click="$toggle('showMatchModal')"
                    text="Done"
                    class="w-full sm:w-auto"
                />
            </div>
        </x-slot:footer>
    </x-ts-modal>

    {{-- Swap Fight Modal --}}
    <x-ts-modal wire="showSwapModal" title="Swap Fight Schedule" size="5xl" center>
        <x-ts-card loading shadowless>
            <div class="space-y-4">
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-400">
                    Select a target fight to swap with <span class="font-bold text-blue-600 dark:text-blue-400">Fight #{{ $sourceFightNumber }}</span>. The fight matches, weight information, and interval validations will automatically update.
                </p>
            
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {{-- Source Fight Card --}}
                    <div class="p-3 sm:p-4 rounded-xl border border-blue-200 dark:border-blue-900 bg-blue-50/50 dark:bg-blue-950/20">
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
                                        <span class="capitalize font-semibold text-xs px-2 py-0.5 rounded {{ $this->sourceFightDetail->highlight === 'red' ? 'bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300' : 'bg-gray-200 dark:bg-gray-700' }}">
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
                    <div class="p-3 sm:p-4 rounded-xl border border-purple-200 dark:border-purple-900 bg-purple-50/50 dark:bg-purple-950/20">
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
                                    'default' => 'Select target fight',
                                    'search'  => 'Search fight number...',
                                    'empty'   => 'No target fights available',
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
                                        <span class="capitalize font-semibold text-xs px-2 py-0.5 rounded {{ $this->targetFightDetail->highlight === 'red' ? 'bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300' : 'bg-gray-200 dark:bg-gray-700' }}">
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
        </x-ts-card>

        <x-slot:footer>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 sm:gap-3 w-full sm:w-auto">
                <x-ts-button flat sm wire:click="$set('showSwapModal', false)" class="w-full sm:w-auto">
                    Cancel
                </x-ts-button>
                <x-ts-button 
                    sm 
                    color="rose" 
                    icon="arrows-up-down"
                    wire:click="swapFightsAction" 
                    loading="swapFightsAction"
                    :disabled="!$targetFightNumber"
                    class="w-full sm:w-auto"
                >
                    Confirm Swap
                </x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    {{-- Move Fight Modal --}}
    <x-ts-modal wire="showMoveModal" title="Move Fight Schedule" size="5xl" center>
        <x-ts-card loading shadowless>
            <div class="space-y-4">
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-400">
                    Select a destination fight number to move <span class="font-bold text-blue-600 dark:text-blue-400">Fight #{{ $moveSourceFightNumber }}</span> to. Fights in between will shift order smoothly, and interval validations will automatically update.
                </p>
            
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {{-- Source Fight Card --}}
                    <div class="p-3 sm:p-4 rounded-xl border border-blue-200 dark:border-blue-900 bg-blue-50/50 dark:bg-blue-950/20">
                        <div class="flex items-center justify-between mb-3">
                            <span class="px-2.5 py-1 text-xs font-bold uppercase tracking-wider rounded-full bg-blue-600 text-white">
                                Current Fight #{{ $moveSourceFightNumber }}
                            </span>
                            @if($this->moveSourceFightDetail?->start_time)
                                <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">
                                    {{ Carbon::parse($this->moveSourceFightDetail->start_time)->format('h:i A') }}
                                </span>
                            @endif
                        </div>
            
                        @if($this->moveSourceFightDetail?->match)
                            @php
                                $srcLeft = $this->moveSourceFightDetail->match->matchLeft?->entryDetail;
                                $srcRight = $this->moveSourceFightDetail->match->matchRight?->entryDetail;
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
                                    @if($this->moveSourceFightDetail->highlight)
                                        <span class="capitalize font-semibold text-xs px-2 py-0.5 rounded {{ $this->moveSourceFightDetail->highlight === 'red' ? 'bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300' : 'bg-gray-200 dark:bg-gray-700' }}">
                                            Highlight: {{ $this->moveSourceFightDetail->highlight }}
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
                    <div class="p-3 sm:p-4 rounded-xl border border-indigo-200 dark:border-indigo-900 bg-indigo-50/50 dark:bg-indigo-950/20">
                        <div class="flex items-center justify-between mb-3">
                            <span class="px-2.5 py-1 text-xs font-bold uppercase tracking-wider rounded-full bg-indigo-600 text-white">
                                Destination Fight {{ $moveTargetFightNumber ? '#' . $moveTargetFightNumber : '' }}
                            </span>
                            @if($this->moveTargetFightDetail?->start_time)
                                <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">
                                    {{ Carbon::parse($this->moveTargetFightDetail->start_time)->format('h:i A') }}
                                </span>
                            @endif
                        </div>
            
                        <div class="mb-3">
                            <x-ts-select.styled
                                searchable 
                                wire:model.live="moveTargetFightNumber"
                                :options="$this->moveTargetOptions"
                                select="label:label|value:value"
                                :placeholders="[
                                    'default' => 'Select destination fight',
                                    'search'  => 'Search fight number...',
                                    'empty'   => 'No destination fights available',
                                ]"
                            />
                        </div>
            
                        @if($this->moveTargetFightDetail?->match)
                            @php
                                $tgtLeft = $this->moveTargetFightDetail->match->matchLeft?->entryDetail;
                                $tgtRight = $this->moveTargetFightDetail->match->matchRight?->entryDetail;
                                $tgtGap = ($tgtLeft && $tgtRight) ? abs(($tgtLeft->weight ?? 0) - ($tgtRight->weight ?? 0)) : 0;
                            @endphp
                            <div class="space-y-2 text-xs">
                                <div class="p-2.5 rounded-lg bg-white dark:bg-gray-800 shadow-sm border border-gray-100 dark:border-gray-700">
                                    <div class="font-bold text-gray-800 dark:text-gray-100 text-sm">
                                        {{ $tgtLeft?->entry?->entry_name ?? 'TBD' }}
                                    </div>
                                    <div class="text-gray-500 dark:text-gray-400 flex justify-between mt-1">
                                        <span class="font-semibold text-indigo-500">{{ $tgtLeft?->entry?->owner ?? '-' }}</span>
                                        <span>Wt: <strong>{{ $tgtLeft?->weight ?? '-' }}</strong> | Band: {{ $tgtLeft?->wing_band ?? '-' }}</span>
                                    </div>
                                </div>
                                <div class="text-center font-bold text-gray-400 text-xs py-0.5">VS</div>
                                <div class="p-2.5 rounded-lg bg-white dark:bg-gray-800 shadow-sm border border-gray-100 dark:border-gray-700">
                                    <div class="font-bold text-gray-800 dark:text-gray-100 text-sm">
                                        {{ $tgtRight?->entry?->entry_name ?? 'TBD' }}
                                    </div>
                                    <div class="text-gray-500 dark:text-gray-400 flex justify-between mt-1">
                                        <span class="font-semibold text-indigo-500">{{ $tgtRight?->entry?->owner ?? '-' }}</span>
                                        <span>Wt: <strong>{{ $tgtRight?->weight ?? '-' }}</strong> | Band: {{ $tgtRight?->wing_band ?? '-' }}</span>
                                    </div>
                                </div>
                                <div class="flex justify-between items-center pt-2 text-xs text-gray-500">
                                    <span>Weight Gap: <strong class="{{ $tgtGap > 30 ? 'text-red-500 font-bold' : 'text-gray-700 dark:text-gray-300' }}">{{ $tgtGap }}</strong></span>
                                    @if($this->moveTargetFightDetail->highlight)
                                        <span class="capitalize font-semibold text-xs px-2 py-0.5 rounded {{ $this->moveTargetFightDetail->highlight === 'red' ? 'bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300' : 'bg-gray-200 dark:bg-gray-700' }}">
                                            Highlight: {{ $this->moveTargetFightDetail->highlight }}
                                        </span>
                                    @endif
                                </div>
                                <div class="p-2 rounded-lg bg-indigo-100/70 dark:bg-indigo-950/50 border border-indigo-200 dark:border-indigo-800 text-indigo-900 dark:text-indigo-200 text-xs">
                                    <p class="font-medium">
                                        Fight #{{ $moveSourceFightNumber }} will move to position #{{ $moveTargetFightNumber }}. Intermediate fights (#{{ min($moveSourceFightNumber, $moveTargetFightNumber) }} &ndash; #{{ max($moveSourceFightNumber, $moveTargetFightNumber) }}) will shift accordingly.
                                    </p>
                                </div>
                            </div>
                        @elseif($moveTargetFightNumber)
                            <div class="p-4 text-center space-y-3">
                                <div class="text-xs text-gray-500 dark:text-gray-400 italic">
                                    (Slot #{{ $moveTargetFightNumber }} is currently vacant)
                                </div>
                                <div class="p-3 rounded-lg bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-left space-y-2">
                                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300">Move Behavior:</label>
                                    <div class="space-y-1.5">
                                        <label class="flex items-center gap-2 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                                            <input type="radio" value="shift" wire:model.live="moveMode" class="text-indigo-600 focus:ring-indigo-500" />
                                            <span>Shift intermediate fights</span>
                                        </label>
                                        <label class="flex items-center gap-2 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                                            <input type="radio" value="direct" wire:model.live="moveMode" class="text-indigo-600 focus:ring-indigo-500" />
                                            <span>Place directly into vacant slot (leave Fight #{{ $moveSourceFightNumber }} empty)</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="p-8 text-center text-xs text-gray-400 dark:text-gray-500">
                                Choose a destination fight from the dropdown above to preview
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </x-ts-card>

        <x-slot:footer>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 sm:gap-3 w-full sm:w-auto">
                <x-ts-button flat sm wire:click="$set('showMoveModal', false)" class="w-full sm:w-auto">
                    Cancel
                </x-ts-button>
                <x-ts-button 
                    sm 
                    color="indigo" 
                    icon="arrows-up-down"
                    wire:click="moveFightAction" 
                    loading="moveFightAction"
                    :disabled="!$moveTargetFightNumber"
                    class="w-full sm:w-auto"
                >
                    Confirm Move
                </x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    <x-ts-dial lg>
        <x-ts-dial.items icon="cog-6-tooth" label="Scoring Rules" wire:click="$dispatch('open-scoring-rules-modal', { derbyId: {{ $derby_id }} })" />
        <x-ts-dial.items icon="arrow-down-on-square" label="Add schedule entry" wire:click="$toggle('showMatchModal')" />
        <x-ts-dial.items icon="bolt" label="Autofill schedule" wire:click="autofillScheduleAction" />
        <x-ts-dial.items icon="document" label="Export individual" wire:click="downloadPdf" />
        <x-ts-dial.items icon="document" label="Export Schedule" wire:click="downloadSchedulePdf" />
        <x-ts-dial.items icon="printer" label="Print Empty Match Schedule" wire:click="downloadBlankSchedulePdf" />
        <x-ts-dial.items icon="arrow-path" label="Reset" wire:click="resetScheduleAction" />
    </x-ts-dial>

    {{-- Scoring Modals --}}
    <livewire:scoring.match-result-modal />
    <livewire:scoring.scoring-rules-modal />
</div>
