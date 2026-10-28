<?php

use App\Models\Derby\Derby;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Services\Arena\ArenaQueueService;
use App\Services\Scoring\DerbyScoringService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use TallStackUi\Traits\Interactions;

new class extends Component
{
    use Interactions;
    use WithPagination;

    public ?int $selectedDerbyId = null;

    public ?int $selectedMatchId = null;

    public ?string $selectedWinningPosition = null;

    public string $boutFilter = 'ALL'; // ALL, UNRECORDED, PENDING, CONFIRMED

    public string $boutSearch = '';

    public int $perPage = 15;

    // Arena Queue Control Properties
    public bool $showPauseModal = false;
    public ?int $pauseFightId = null;
    public string $pauseReason = '';

    public bool $showJumpOffModal = false;
    public ?int $jumpOffFightId = null;
    public string $jumpOffReason = '';

    public bool $showCancelJumpOffModal = false;
    public string $cancelJumpOffReason = '';

    public function mount(?int $derbyId = null): void
    {
        if ($derbyId) {
            $this->selectedDerbyId = $derbyId;
            return;
        }

        $activeDerby = Derby::where('status', 'OPEN')
            ->orderBy('schedule', 'desc')
            ->first()
            ?? Derby::whereNotIn('status', ['CANCELLED'])
                ->orderBy('schedule', 'desc')
                ->first()
            ?? Derby::latest('schedule')->first();

        $this->selectedDerbyId = $activeDerby?->id;
    }

    public function updatedSelectedDerbyId(): void
    {
        $this->resetPage();
    }

    public function updatedBoutFilter(): void
    {
        $this->resetPage();
    }

    public function updatedBoutSearch(): void
    {
        $this->resetPage();
    }

    #[On('match-result-updated')]
    #[On('scoring-rules-updated')]
    #[On('arena-state-updated')]
    public function refreshData(): void
    {
        unset($this->arenaState);
        unset($this->eligibleJumpOffFights);
        unset($this->activeBoutSlot);
        unset($this->bouts);
        unset($this->summary);
        unset($this->topStandings);
    }

    #[Computed]
    public function activeBoutSlot(): ?ScheduleDetail
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        // Don't show any active bout until the derby has been published
        $isPublished = $this->selectedDerby?->scoringRule?->is_published ?? false;
        if (! $isPublished) {
            return null;
        }

        $latestScheduleId = $this->latestScheduleId;

        $arena = $this->arenaState;
        if ($arena && $arena->active_schedule_detail_id) {
            // Scope to the latest schedule so stale references from old/regenerated
            // schedules don't show the wrong fight (matching gallera monitor behavior).
            $slot = ScheduleDetail::with([
                'schedule',
                'match.result',
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
                'match.matchDetails.entryDetail.entry',
            ])
            ->where('id', $arena->active_schedule_detail_id)
            ->when($latestScheduleId, fn ($q) => $q->where('schedule_id', $latestScheduleId))
            ->first();

            if ($slot) {
                return $slot;
            }

            // Arena state points to a stale schedule detail — auto-correct it
            // to the first unconfirmed fight on the current schedule.
            if ($latestScheduleId) {
                $correct = ScheduleDetail::where('schedule_id', $latestScheduleId)
                    ->whereNotNull('match_id')
                    ->whereDoesntHave('match.result', fn ($q) => $q->where('status', 'CONFIRMED'))
                    ->orderBy('fight_number')
                    ->first();

                $arena->update(['active_schedule_detail_id' => $correct?->id]);
            }
        }

        if ($latestScheduleId) {
            return ScheduleDetail::with([
                'schedule',
                'match.result',
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
                'match.matchDetails.entryDetail.entry',
            ])
            ->where('schedule_id', $latestScheduleId)
            ->whereNotNull('match_id')
            ->whereDoesntHave('match.result', fn ($q) => $q->where('status', 'CONFIRMED'))
            ->orderBy('fight_number')
            ->first();
        }

        return null;
    }

    public function confirmResultAction(int $matchId, string $winningPosition): void
    {
        $this->selectedMatchId = $matchId;
        $this->selectedWinningPosition = $winningPosition;

        $slot = $this->activeBoutSlot;
        $fightNumber = $slot?->fight_number ?? '';
        $match = $slot?->match;
        $leftMatchDetail = $match?->matchLeft ?? $match?->matchDetails?->firstWhere('position', 'LEFT');
        $rightMatchDetail = $match?->matchRight ?? $match?->matchDetails?->firstWhere('position', 'RIGHT');
        $leftName = $leftMatchDetail?->entryDetail?->entry?->entry_name ?? 'WALA';
        $rightName = $rightMatchDetail?->entryDetail?->entry?->entry_name ?? 'MERON';

        $title = match ($winningPosition) {
            'LEFT' => 'Confirm WALA Won?',
            'RIGHT' => 'Confirm MERON Won?',
            'DRAW' => 'Confirm Tabla (Draw)?',
            'CARRY_OVER' => 'Confirm Carry Over?',
            default => 'Confirm Match Result?',
        };

        $description = match ($winningPosition) {
            'LEFT' => "Certify official WIN for WALA ({$leftName}) for Fight #{$fightNumber}? This will immediately update standings and advance the arena queue.",
            'RIGHT' => "Certify official WIN for MERON ({$rightName}) for Fight #{$fightNumber}? This will immediately update standings and advance the arena queue.",
            'DRAW' => "Certify official DRAW (Tabla) for Fight #{$fightNumber}? Both entries will be awarded draw points.",
            'CARRY_OVER' => "Certify CARRY OVER for Fight #{$fightNumber}? Both entries will be awarded 0 points and the fight will be marked as Carry Over.",
            default => "Are you sure you want to certify this result for Fight #{$fightNumber}?",
        };

        $this->dialog()
            ->question($title, $description)
            ->confirm('Confirm Result', 'executeConfirmResult')
            ->cancel('Cancel')
            ->send();
    }

    public function confirmResult($matchId = null, $winningPosition = null, ?DerbyScoringService $service = null): void
    {
        if ($matchId !== null && $winningPosition !== null) {
            $this->confirmResultAction((int) $matchId, (string) $winningPosition);
            return;
        }

        $this->executeConfirmResult($service);
    }

    public function executeConfirmResult(?DerbyScoringService $service = null): void
    {
        if (! $this->selectedMatchId || ! $this->selectedWinningPosition) {
            return;
        }

        $service = $service ?? app(DerbyScoringService::class);

        try {
            $matchId = $this->selectedMatchId;
            $winningPosition = $this->selectedWinningPosition;

            $res = $service->recordResult($matchId, [
                'winning_position' => $winningPosition,
            ], auth()->id());

            $service->confirmResult($res->id, auth()->id());

            $this->toast()->success('Result Certified', "Fight result confirmed as {$winningPosition}. Arena queue advanced.")->send();
            $this->refreshData();
            $this->dispatch('match-result-updated');
            $this->dispatch('arena-state-updated');
        } catch (\Throwable $e) {
            $this->toast()->error('Recording Failed', $e->getMessage())->send();
        } finally {
            $this->selectedMatchId = null;
            $this->selectedWinningPosition = null;
        }
    }

    public function quickRecordResult(int $matchId, string $winningPosition, ?DerbyScoringService $service = null): void
    {
        $this->selectedMatchId = $matchId;
        $this->selectedWinningPosition = $winningPosition;
        $this->executeConfirmResult($service);
    }

    // --- Arena Queue Operator Controls ---

    #[Computed]
    public function arenaState()
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        // Don't auto-create arena state for unpublished derbies —
        // getArenaState() uses firstOrCreate which would create a record
        // with a stale active_schedule_detail_id before the derby is ready.
        $derby = $this->selectedDerby;
        if (! ($derby?->scoringRule?->is_published ?? false)) {
            return null;
        }

        $service = app(ArenaQueueService::class);
        return $service->getArenaState($this->selectedDerbyId);
    }

    #[Computed]
    public function eligibleJumpOffFights()
    {
        if (! $this->selectedDerbyId) {
            return collect();
        }

        $service = app(ArenaQueueService::class);
        return $service->getEligibleJumpOffFights($this->selectedDerbyId);
    }

    public function openPauseModal(int $scheduleDetailId): void
    {
        $this->pauseFightId = $scheduleDetailId;
        $this->pauseReason = '';
        $this->showPauseModal = true;
    }

    public function executePauseFight(ArenaQueueService $service): void
    {
        if (! $this->selectedDerbyId || ! $this->pauseFightId) {
            return;
        }

        try {
            $service->pauseFight($this->selectedDerbyId, $this->pauseFightId, $this->pauseReason, auth()->id());
            $this->toast()->success('Fight Paused', 'The fight has been paused. You can now activate a jump-off fight or resume when ready.')->send();
            unset($this->arenaState);
            unset($this->eligibleJumpOffFights);
            unset($this->activeBoutSlot);
            $this->dispatch('arena-state-updated');
        } catch (\Throwable $e) {
            $this->toast()->error('Pause Failed', $e->getMessage())->send();
        } finally {
            $this->showPauseModal = false;
            $this->pauseFightId = null;
            $this->pauseReason = '';
        }
    }

    public function openJumpOffModal(): void
    {
        $this->jumpOffFightId = null;
        $this->jumpOffReason = '';
        $this->showJumpOffModal = true;
    }

    public function executeActivateJumpOff(ArenaQueueService $service): void
    {
        if (! $this->selectedDerbyId || ! $this->jumpOffFightId) {
            $this->toast()->error('Selection Required', 'Please select a fight to activate as jump-off.')->send();
            return;
        }

        try {
            $state = $this->arenaState;
            if ($state && $state->isJumpOffActive()) {
                $service->cancelJumpOff($this->selectedDerbyId, 'Switching priority to Jump-Off Fight #' . $this->jumpOffFightId, auth()->id());
            }

            $service->activateJumpOff($this->selectedDerbyId, (int) $this->jumpOffFightId, $this->jumpOffReason ?: null, auth()->id());
            $this->toast()->success('Jump-Off Activated', 'The selected fight is now active in the arena as a temporary jump-off.')->send();
            unset($this->arenaState);
            unset($this->eligibleJumpOffFights);
            unset($this->activeBoutSlot);
            $this->dispatch('arena-state-updated');
        } catch (\Throwable $e) {
            $this->toast()->error('Jump-Off Failed', $e->getMessage())->send();
        } finally {
            $this->showJumpOffModal = false;
            $this->jumpOffFightId = null;
            $this->jumpOffReason = '';
        }
    }

    public function openCancelJumpOffModal(): void
    {
        $this->cancelJumpOffReason = '';
        $this->showCancelJumpOffModal = true;
    }

    public function executeCancelJumpOff(ArenaQueueService $service): void
    {
        if (! $this->selectedDerbyId) {
            return;
        }

        try {
            $service->cancelJumpOff($this->selectedDerbyId, $this->cancelJumpOffReason, auth()->id());
            $this->toast()->success('Jump-Off Cancelled', 'The jump-off has been cancelled and the arena has returned to the paused fight.')->send();
            unset($this->arenaState);
            unset($this->eligibleJumpOffFights);
            unset($this->activeBoutSlot);
            $this->dispatch('arena-state-updated');
        } catch (\Throwable $e) {
            $this->toast()->error('Cancel Failed', $e->getMessage())->send();
        } finally {
            $this->showCancelJumpOffModal = false;
            $this->cancelJumpOffReason = '';
        }
    }

    public function executeResumeFight(ArenaQueueService $service): void
    {
        if (! $this->selectedDerbyId) {
            return;
        }

        try {
            $service->resumeFight($this->selectedDerbyId, auth()->id());
            $this->toast()->success('Fight Resumed', 'The paused fight has been restored to active sequential play.')->send();
            unset($this->arenaState);
            unset($this->eligibleJumpOffFights);
            unset($this->activeBoutSlot);
            $this->dispatch('arena-state-updated');
        } catch (\Throwable $e) {
            $this->toast()->error('Resume Failed', $e->getMessage())->send();
        }
    }

    public function swapPositionAction(int $matchId, int $fightNumber): void
    {
        $this->selectedMatchId = $matchId;
        $this->dialog()
            ->question('Swap Position?', "Swap Meron (Left) and Wala (Right) positions for Fight #{$fightNumber}? This will immediately update the Gallera monitor, public arena display, and standings.")
            ->confirm('Confirm Swap', 'executeSwapPosition')
            ->cancel('Cancel')
            ->send();
    }

    public function executeSwapPosition(DerbyScoringService $service): void
    {
        if (! $this->selectedMatchId) {
            return;
        }

        try {
            $service->swapMatchPosition($this->selectedMatchId, auth()->id(), 'Positions swapped via scoring dashboard', request()->ip());
            $this->toast()->success('Positions Swapped', 'Meron and Wala positions swapped successfully. Arena displays and standings updated.')->send();
            $this->dispatch('match-result-updated', matchId: $this->selectedMatchId);
        } catch (\Throwable $e) {
            $this->toast()->error('Swap Failed', $e->getMessage())->send();
        } finally {
            $this->selectedMatchId = null;
        }
    }

    public function swapMatch(int $matchId, DerbyScoringService $service): void
    {
        try {
            $service->swapMatchPosition($matchId, auth()->id(), 'Positions swapped via scoring dashboard', request()->ip());
            $this->toast()->success('Positions Swapped', 'Meron and Wala positions swapped successfully. Arena displays and standings updated.')->send();
            $this->dispatch('match-result-updated', matchId: $matchId);
        } catch (\Throwable $e) {
            $this->toast()->error('Swap Failed', $e->getMessage())->send();
        }
    }

    public function finalizeDerbyAction(DerbyScoringService $service): void
    {
        if (! $this->selectedDerbyId) {
            return;
        }

        try {
            $service->finalizeDerby($this->selectedDerbyId, auth()->id());
            $this->toast()->success('Derby Finalized & Locked', 'All results and championship standings are now officially locked and certified.')->send();
        } catch (\Throwable $e) {
            $this->toast()->error('Finalization Blocked', $e->getMessage())->send();
        }
    }

    #[Computed]
    public function selectedDerby()
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        return Derby::find($this->selectedDerbyId);
    }

    #[Computed]
    public function derbies()
    {
        return Derby::where('status', 'OPEN')->orderBy('created_at', 'desc')->get();
    }

    #[Computed]
    public function summary()
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        $service = app(DerbyScoringService::class);

        return $service->getScoringDashboardSummary($this->selectedDerbyId);
    }

    #[Computed]
    public function topStandings()
    {
        if (! $this->selectedDerbyId) {
            return [];
        }

        $service = app(DerbyScoringService::class);
        $standings = $service->calculateStandings($this->selectedDerbyId);

        return array_slice($standings, 0, 5);
    }

    #[Computed]
    public function latestScheduleId()
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        return Schedule::where('derby_id', $this->selectedDerbyId)
            ->orderByDesc('id')
            ->value('id');
    }

    #[Computed]
    public function unrecordedMatches()
    {
        if (! $this->selectedDerbyId) {
            return collect();
        }

        $scheduleId = $this->latestScheduleId;

        $query = MatchUp::where('derby_id', $this->selectedDerbyId)
            ->where('status', 'MATCHED')
            ->whereDoesntHave('result')
            ->with([
                'matchLeft.entryDetail.entry',
                'matchRight.entryDetail.entry',
                'scheduleDetails',
            ]);

        if ($scheduleId) {
            $query->orderBy(
                ScheduleDetail::select('fight_number')
                    ->whereColumn('schedule_details.match_id', 'matches.id')
                    ->where('schedule_details.schedule_id', $scheduleId)
                    ->limit(1)
            );
        }

        return $query->orderBy('match_number')->get();
    }

    #[Computed]
    public function bouts()
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        $scheduleId = $this->latestScheduleId;

        $query = MatchUp::where('derby_id', $this->selectedDerbyId)
            ->where('status', 'MATCHED')
            ->with([
                'matchLeft.entryDetail.entry',
                'matchRight.entryDetail.entry',
                'result',
                'scheduleDetails',
            ]);

        if ($scheduleId) {
            $query->orderBy(
                ScheduleDetail::select('fight_number')
                    ->whereColumn('schedule_details.match_id', 'matches.id')
                    ->where('schedule_details.schedule_id', $scheduleId)
                    ->limit(1)
            );
        }

        $query->orderBy('match_number');

        if ($this->boutFilter === 'UNRECORDED') {
            $query->whereDoesntHave('result');
        } elseif ($this->boutFilter === 'PENDING') {
            $query->whereHas('result', fn ($q) => $q->whereIn('status', ['DRAFT', 'PENDING_CONFIRMATION', 'DISPUTED']));
        } elseif ($this->boutFilter === 'CONFIRMED') {
            $query->whereHas('result', fn ($q) => $q->where('status', 'CONFIRMED'));
        }

        if (! empty(trim($this->boutSearch))) {
            $search = trim($this->boutSearch);
            $query->where(function ($q) use ($search) {
                $q->where('match_number', 'like', "%{$search}%")
                    ->orWhereHas('matchLeft.entryDetail.entry', fn ($e) => $e->where('entry_name', 'like', "%{$search}%")->orWhere('owner', 'like', "%{$search}%"))
                    ->orWhereHas('matchRight.entryDetail.entry', fn ($e) => $e->where('entry_name', 'like', "%{$search}%")->orWhere('owner', 'like', "%{$search}%"));
            });
        }

        return $query->paginate($this->perPage);
    }
}; ?>

<div 
    x-data="{ activeId: @entangle('selectedDerbyId') }"
    x-init="
        $watch('activeId', (id, oldId) => {
            if (window.Echo && oldId) {
                window.Echo.leave('derby.' + oldId);
            }
            if (window.Echo && id) {
                window.Echo.channel('derby.' + id).listen('.DerbyScoringUpdated', () => {
                    $wire.$refresh();
                });
            }
        });
        if (window.Echo && activeId) {
            window.Echo.channel('derby.' + activeId).listen('.DerbyScoringUpdated', () => {
                $wire.$refresh();
            });
        }
    "
    class="space-y-5"
>
    {{-- Top Action Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-gray-800 p-4 rounded-xl shadow-xs border border-gray-200 dark:border-gray-700">
        <div>
            <h1 class="text-xl sm:text-2xl font-black text-gray-900 dark:text-gray-100 flex items-center gap-2">
                Derby Scoring & Arena Management
            </h1>
            <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400">
                Official tournament scoring, referee result certification, and live arena monitoring.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <div class="w-52 sm:w-64">
                <select wire:model.live="selectedDerbyId" class="w-full text-xs sm:text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 font-semibold focus:ring-amber-500 focus:border-amber-500">
                    @forelse($this->derbies as $d)
                        <option value="{{ $d->id }}">
                            {{ $d->title }} ({{ $d->reference }})
                        </option>
                    @empty
                        <option value="">No derbies created</option>
                    @endforelse
                </select>
            </div>


            @if($selectedDerbyId)
                <x-ts-button sm color="primary" wire:click="$dispatch('open-scoring-rules-modal', { derbyId: {{ $selectedDerbyId }} })">
                    <x-ts-icon icon="cog-6-tooth" class="w-4 h-4 mr-1" /> Rules & Publishing
                </x-ts-button>
            @endif
        </div>
    </div>

    @if($this->summary)
        @php
            $s = $this->summary;
            $derby = $s['derby'];
            $rules = $s['rules'];
        @endphp

        {{-- Derby Status Card --}}
        <div class="bg-gradient-to-r from-slate-900 via-gray-900 to-slate-900 text-white rounded-xl p-5 shadow-sm border border-gray-800">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded text-xs font-black tracking-wider uppercase {{ $derby->status === 'OPEN' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-gray-500/20 text-gray-300' }}">
                            {{ $derby->status }}
                        </span>
                        <span class="text-xs text-gray-400 font-mono">{{ $derby->reference }}</span>
                        @if($rules->is_locked)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40 flex items-center gap-1">
                                <x-ts-icon icon="lock-closed" class="w-3.5 h-3.5 text-amber-400" /> Locked & Finalized
                            </span>
                        @endif
                        @if($s['is_published'])
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-500/20 text-blue-300 border border-blue-500/40 flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-400 animate-pulse"></span> Published to Arena
                            </span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-gray-600/30 text-gray-400 border border-gray-600/40">
                                Private (Unpublished)
                            </span>
                        @endif
                    </div>
                    <h2 class="text-2xl font-black text-white">{{ $derby->title }}</h2>
                    <p class="text-xs text-gray-300 line-clamp-1">{{ $derby->description ?: 'No description entered.' }}</p>
                </div>

                {{-- Direct Quick Links & PDF Exports --}}
                <div class="flex flex-wrap items-center gap-2">
                    
                    <a href="{{ route('scoring.export-standings-pdf', $selectedDerbyId) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold rounded-lg bg-gray-800 hover:bg-gray-700 text-gray-200 border border-gray-700 transition">
                        <x-ts-icon icon="document-arrow-down" class="w-4 h-4 text-amber-400" /> PDF Standings
                    </a>
                    <a href="{{ route('scoring.export-results-pdf', $selectedDerbyId) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold rounded-lg bg-gray-800 hover:bg-gray-700 text-gray-200 border border-gray-700 transition">
                        <x-ts-icon icon="document-text" class="w-4 h-4 text-emerald-400" /> PDF Bouts Log
                    </a>
                    @if($s['is_published'])
                        <a href="{{ url('/arena/' . $selectedDerbyId) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold rounded-lg bg-sky-600 hover:bg-sky-500 text-white transition">
                            <x-ts-icon icon="tv" class="w-4 h-4" /> Open Arena Kiosk
                        </a>
                    @endif
                    @if(! $rules->is_locked && $derby->status !== 'CLOSED')
                        <x-ts-button sm color="rose" wire:click="finalizeDerbyAction" wire:confirm="Are you sure you want to finalize this derby? This will officially lock the tournament and all results.">
                            <x-ts-icon icon="lock-closed" class="w-3.5 h-3.5 mr-1" /> Finalize & Lock
                        </x-ts-button>
                    @endif
                </div>
            </div>

            {{-- Rules Bar --}}
            <div class="mt-4 pt-3 border-t border-gray-800 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-gray-400">
                <div>Win: <strong class="text-white">{{ (float) $rules->win_points }} pt</strong></div>
                <div>Draw: <strong class="text-white">{{ (float) $rules->draw_points }} pt</strong></div>
                <div>Loss: <strong class="text-white">{{ (float) $rules->loss_points }} pt</strong></div>
                <div>Tie-Breaker: <strong class="text-white">{{ str_replace('_', ' ', $rules->tie_breaker_rule) }}</strong></div>
            </div>
        </div>

        {{-- Metrics Overview Cards --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-gray-500 dark:text-gray-400">Total Fights</div>
                <div class="text-xl sm:text-2xl font-black text-gray-900 dark:text-gray-100 mt-1">{{ $s['total_matches'] }}</div>
                <div class="text-[11px] text-gray-400">{{ $s['matched_matches'] }} paired</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-emerald-600 dark:text-emerald-400">Confirmed</div>
                <div class="text-xl sm:text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ $s['confirmed_results'] }}</div>
                <div class="text-[11px] text-gray-400">{{ $s['completion_percentage'] }}% complete</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-amber-600 dark:text-amber-400">Pending</div>
                <div class="text-xl sm:text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ $s['pending_results'] }}</div>
                <div class="text-[11px] text-gray-400">awaiting certification</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-red-600 dark:text-red-400">Disputed</div>
                <div class="text-xl sm:text-2xl font-black text-red-600 dark:text-red-400 mt-1">{{ $s['disputed_results'] }}</div>
                <div class="text-[11px] text-gray-400">suspended from tally</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-gray-500 dark:text-gray-400">Unrecorded</div>
                <div class="text-xl sm:text-2xl font-black text-gray-700 dark:text-gray-300 mt-1">{{ $s['unrecorded_matches'] }}</div>
                <div class="text-[11px] text-gray-400">upcoming bouts</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-gray-500 dark:text-gray-400">Active Entries</div>
                <div class="text-xl sm:text-2xl font-black text-blue-600 dark:text-blue-400 mt-1">{{ $s['total_entries'] }}</div>
                <div class="text-[11px] text-gray-400">participants</div>
            </div>
        </div>

        {{-- Arena Queue Operational Status Bar --}}
        @if($this->arenaState)
            @php
                $arena = $this->arenaState;
                $status = $arena->operational_status ?? 'SEQUENTIAL_ACTIVE';
            @endphp

            @if($status === 'PAUSED')
                <div class="bg-amber-500/10 border-2 border-amber-500/40 rounded-xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-sm animate-pulse-subtle">
                    <div class="flex items-start gap-3">
                        <div class="p-2.5 rounded-lg bg-amber-500/20 text-amber-500 shrink-0">
                            <x-ts-icon icon="pause-circle" class="w-6 h-6" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded text-xs font-black uppercase tracking-wider bg-amber-500 text-black">
                                    ARENA PAUSED
                                </span>
                                @if($arena->pausedFight)
                                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100">
                                        Fight #{{ $arena->pausedFight->fight_number }} on hold
                                    </span>
                                @endif
                            </div>
                            <p class="text-xs text-amber-800 dark:text-amber-200 mt-1 font-medium">
                                Reason: <span class="italic font-normal">{{ $arena->pause_reason ?: 'No reason specified' }}</span>
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            wire:click="openJumpOffModal"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-purple-600 hover:bg-purple-500 text-white shadow-sm transition cursor-pointer"
                        >
                            <x-ts-icon icon="arrow-up-right" class="w-4 h-4" />
                            Activate Jump-Off
                        </button>
                        <button
                            type="button"
                            wire:click="executeResumeFight"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white shadow-sm transition cursor-pointer"
                        >
                            <x-ts-icon icon="play" class="w-4 h-4" />
                            Resume Fight
                        </button>
                    </div>
                </div>
            @elseif($status === 'JUMP_OFF_ACTIVE')
                <div class="bg-purple-500/10 border-2 border-purple-500/40 rounded-xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-sm">
                    <div class="flex items-start gap-3">
                        <div class="p-2.5 rounded-lg bg-purple-500/20 text-purple-400 shrink-0">
                            <x-ts-icon icon="bolt" class="w-6 h-6" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded text-xs font-black uppercase tracking-wider bg-purple-600 text-white">
                                    JUMP-OFF ACTIVE
                                </span>
                                @if($arena->activeFight || $arena->activeJumpOff)
                                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100">
                                        Fight #{{ $arena->activeFight?->fight_number ?? $arena->activeJumpOff?->jumpOffFight?->fight_number }} Priority in Arena
                                    </span>
                                @endif
                            </div>
                            <div class="text-xs text-purple-800 dark:text-purple-300 mt-1 flex flex-wrap gap-x-4">
                                @if($arena->pausedFight)
                                    <span>Paused fight: <strong class="font-semibold text-gray-900 dark:text-gray-100">Fight #{{ $arena->pausedFight->fight_number }}</strong></span>
                                @endif
                                @if($arena->activeJumpOff?->jump_off_reason)
                                    <span>Reason: <span class="italic">{{ $arena->activeJumpOff->jump_off_reason }}</span></span>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            wire:click="openJumpOffModal"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-purple-600 hover:bg-purple-500 text-white shadow-sm transition cursor-pointer"
                        >
                            <x-ts-icon icon="arrow-up-right" class="w-4 h-4" />
                            Select Another Jump-Off
                        </button>
                        @if($arena->pausedFight)
                            <button
                                type="button"
                                wire:click="executeResumeFight"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-cyan-600 hover:bg-cyan-500 text-white shadow-sm transition cursor-pointer"
                                title="Resume held fight #{{ $arena->pausedFight->fight_number }} immediately"
                            >
                                <x-ts-icon icon="play" class="w-4 h-4" />
                                Resume Fight #{{ $arena->pausedFight->fight_number }}
                            </button>
                        @endif
                        <button
                            type="button"
                            wire:click="openCancelJumpOffModal"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-rose-600 hover:bg-rose-500 text-white shadow-sm transition cursor-pointer"
                        >
                            <x-ts-icon icon="x-mark" class="w-4 h-4" />
                            Cancel Jump-Off
                        </button>
                    </div>
                </div>
            @elseif($status === 'READY_TO_RESUME')
                <div class="bg-cyan-500/10 border-2 border-cyan-500/40 rounded-xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-sm">
                    <div class="flex items-start gap-3">
                        <div class="p-2.5 rounded-lg bg-cyan-500/20 text-cyan-400 shrink-0">
                            <x-ts-icon icon="arrow-path" class="w-6 h-6" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded text-xs font-black uppercase tracking-wider bg-cyan-600 text-white">
                                    READY TO RESUME
                                </span>
                                @if($arena->pausedFight)
                                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100">
                                        Jump-Off Completed &bull; Resume Fight #{{ $arena->pausedFight->fight_number }}
                                    </span>
                                @endif
                            </div>
                            <p class="text-xs text-cyan-800 dark:text-cyan-200 mt-1">
                                Previous jump-off certified. If Fight #{{ $arena->pausedFight?->fight_number }} is ready, resume it below. If still delayed, you can activate another jump-off.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            wire:click="openJumpOffModal"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-purple-600 hover:bg-purple-500 text-white shadow-sm transition cursor-pointer"
                        >
                            <x-ts-icon icon="arrow-up-right" class="w-4 h-4" />
                            Select Another Jump-Off
                        </button>
                        <button
                            type="button"
                            wire:click="executeResumeFight"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-cyan-600 hover:bg-cyan-500 text-white shadow-sm transition cursor-pointer"
                        >
                            <x-ts-icon icon="play" class="w-4 h-4" />
                            Resume Fight Now
                        </button>
                    </div>
                </div>
            
            @endif
        @endif

        {{-- Active Ring Bout - Match Result Management (Dual Split Gallera Monitor Style) --}}
        @php
            $activeSlot = $this->activeBoutSlot;
            $activeBout = $activeSlot?->match;
            $leftMatchDetail = $activeBout?->matchLeft ?? $activeBout?->matchDetails?->firstWhere('position', 'LEFT');
            $rightMatchDetail = $activeBout?->matchRight ?? $activeBout?->matchDetails?->firstWhere('position', 'RIGHT');
            $leftDetail = $leftMatchDetail?->entryDetail;
            $rightDetail = $rightMatchDetail?->entryDetail;
            $leftEntry = $leftDetail?->entry;
            $rightEntry = $rightDetail?->entry;
            $activeResult = $activeBout?->result;
            $arenaStatus = $this->arenaState?->operational_status ?? 'SEQUENTIAL_ACTIVE';
        @endphp

        @if($activeSlot && $activeBout)
            <div class="bg-white dark:bg-gray-800 rounded-2xl border-2 {{ $arenaStatus === 'JUMP_OFF_ACTIVE' ? 'border-purple-500/50 shadow-purple-500/10' : ($arenaStatus === 'PAUSED' ? 'border-amber-500/50 shadow-amber-500/10' : 'border-gray-200 dark:border-gray-700 shadow-md') }} overflow-hidden transition-all">
                {{-- Header: Live Status + Fight Info + Fast Controls --}}
                <div class="px-4 sm:px-5 py-3 bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-2.5 w-2.5 relative">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full {{ $arenaStatus === 'JUMP_OFF_ACTIVE' ? 'bg-purple-400' : ($arenaStatus === 'PAUSED' ? 'bg-amber-400' : 'bg-red-400') }} opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2.5 w-2.5 {{ $arenaStatus === 'JUMP_OFF_ACTIVE' ? 'bg-purple-500' : ($arenaStatus === 'PAUSED' ? 'bg-amber-500' : 'bg-red-500') }}"></span>
                        </span>
                        <span class="text-xs font-black uppercase tracking-wider {{ $arenaStatus === 'JUMP_OFF_ACTIVE' ? 'text-purple-600 dark:text-purple-400' : ($arenaStatus === 'PAUSED' ? 'text-amber-600 dark:text-amber-400' : 'text-red-600 dark:text-red-400') }}">
                            @if($arenaStatus === 'JUMP_OFF_ACTIVE')
                                Current Jump-Off in Arena
                            @elseif($arenaStatus === 'PAUSED')
                                Held Bout in Arena
                            @else
                                Active Ring Bout
                            @endif
                        </span>
                        <span class="px-2.5 py-0.5 rounded-md text-xs font-black bg-gray-900 text-white dark:bg-white dark:text-gray-900">
                            FIGHT #{{ $activeSlot->fight_number }}
                        </span>
                        @if($leftDetail?->category || $rightDetail?->category)
                            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300">
                                {{ $leftDetail?->category ?: $rightDetail?->category }}
                            </span>
                        @endif
                    </div>

                    {{-- Corner Swap & Pause Shortcuts --}}
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="swapPositionAction({{ $activeBout->id }}, {{ $activeSlot->fight_number }})"
                            title="Swap Corner Assignments (Red/Wala &harr; Blue/Meron)"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-amber-100 hover:bg-amber-200 dark:bg-amber-950/60 dark:hover:bg-amber-900/60 text-amber-900 dark:text-amber-200 border border-amber-300 dark:border-amber-700 transition cursor-pointer shadow-xs"
                        >
                            <x-ts-icon icon="arrows-right-left" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400" />
                            <span>Swap Position</span>
                        </button>

                        @if(! ($rules->is_locked ?? false) && $arenaStatus === 'SEQUENTIAL_ACTIVE')
                            <button
                                type="button"
                                wire:click="openPauseModal({{ $activeSlot->id }})"
                                title="Pause this fight and activate Jump-Off"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 transition cursor-pointer shadow-xs"
                            >
                                <x-ts-icon icon="pause" class="w-3.5 h-3.5 text-amber-500" />
                                <span>Pause Bout</span>
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Dual Split View: RED/WALA (Left) vs BLUE/MERON (Right) --}}
                <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-gray-200 dark:divide-gray-700">
                    {{-- WALA SIDE (Red Corner - Left) --}}
                    <div class="p-5 sm:p-6 bg-gradient-to-br from-rose-500/10 via-rose-500/5 to-transparent dark:from-rose-950/30 dark:via-rose-950/15 dark:to-transparent relative flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-3">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider bg-rose-600 text-white shadow-xs">
                                    <span class="w-2 h-2 rounded-full bg-white"></span>
                                    RED / WALA (LEFT)
                                </span>
                                <span class="text-xs font-mono font-bold text-gray-500 dark:text-gray-400">
                                    Band #{{ $leftDetail?->wing_band ?? 'N/A' }}
                                </span>
                            </div>

                            <div class="my-3">
                                <h2 class="text-xl sm:text-2xl font-black uppercase text-gray-900 dark:text-white tracking-tight truncate" title="{{ $leftEntry?->entry_name }}">
                                    {{ $leftEntry?->entry_name ?? 'Vacant Left' }}
                                </h2>
                                <div class="text-xs sm:text-sm font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wide mt-1">
                                    {{ $leftEntry?->owner ?? 'No Owner Specified' }}
                                </div>
                            </div>
                        </div>

                        <div>
                            {{-- Stats Pill --}}
                            <div class="mt-4 pt-3 border-t border-rose-200/60 dark:border-rose-900/40 flex items-center justify-between text-xs">
                                <span class="text-gray-500 dark:text-gray-400 font-semibold uppercase text-[11px]">Weight</span>
                                <span class="font-mono font-black text-sm text-gray-900 dark:text-gray-100">
                                    {{ $leftDetail?->weight ? $leftDetail->weight . 'g' : 'Not Weighed' }}
                                </span>
                            </div>

                            {{-- Corner Outcome Status if Recorded --}}
                            @if($activeResult && $activeResult->winning_position === 'LEFT')
                                <div class="mt-3 px-3 py-1.5 rounded-lg bg-emerald-500 text-white font-black text-xs uppercase tracking-wider text-center shadow-xs flex items-center justify-center gap-1.5">
                                    <x-ts-icon icon="trophy" class="w-4 h-4" /> OFFICIAL WINNER
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- MERON SIDE (Blue Corner - Right) --}}
                    <div class="p-5 sm:p-6 bg-gradient-to-br from-blue-500/10 via-blue-500/5 to-transparent dark:from-blue-950/30 dark:via-blue-950/15 dark:to-transparent relative flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-3">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider bg-blue-600 text-white shadow-xs">
                                    <span class="w-2 h-2 rounded-full bg-white"></span>
                                    BLUE / MERON (RIGHT)
                                </span>
                                <span class="text-xs font-mono font-bold text-gray-500 dark:text-gray-400">
                                    Band #{{ $rightDetail?->wing_band ?? 'N/A' }}
                                </span>
                            </div>

                            <div class="my-3">
                                <h2 class="text-xl sm:text-2xl font-black uppercase text-gray-900 dark:text-white tracking-tight truncate" title="{{ $rightEntry?->entry_name }}">
                                    {{ $rightEntry?->entry_name ?? 'Vacant Right' }}
                                </h2>
                                <div class="text-xs sm:text-sm font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wide mt-1">
                                    {{ $rightEntry?->owner ?? 'No Owner Specified' }}
                                </div>
                            </div>
                        </div>

                        <div>
                            {{-- Stats Pill --}}
                            <div class="mt-4 pt-3 border-t border-blue-200/60 dark:border-blue-900/40 flex items-center justify-between text-xs">
                                <span class="text-gray-500 dark:text-gray-400 font-semibold uppercase text-[11px]">Weight</span>
                                <span class="font-mono font-black text-sm text-gray-900 dark:text-gray-100">
                                    {{ $rightDetail?->weight ? $rightDetail->weight . 'g' : 'Not Weighed' }}
                                </span>
                            </div>

                            {{-- Corner Outcome Status if Recorded --}}
                            @if($activeResult && $activeResult->winning_position === 'RIGHT')
                                <div class="mt-3 px-3 py-1.5 rounded-lg bg-emerald-500 text-white font-black text-xs uppercase tracking-wider text-center shadow-xs flex items-center justify-center gap-1.5">
                                    <x-ts-icon icon="trophy" class="w-4 h-4" /> OFFICIAL WINNER
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Bottom Action & Result Certification Toolbar --}}
                <div class="px-4 sm:px-5 py-3.5 bg-gray-50 dark:bg-gray-800 dark:border-t dark:border-gray-700 border-t border-gray-200 flex flex-col md:flex-row items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wide">
                            Official Outcome:
                        </span>
                        @if($activeResult && $activeResult->isConfirmed())
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800">
                                <x-ts-icon icon="check" class="w-3.5 h-3.5" /> CERTIFIED: {{ $activeResult->winning_position }}
                            </span>
                        @elseif($activeResult)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-black bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-300 dark:border-amber-800">
                                PENDING: {{ $activeResult->winning_position }}
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                                Awaiting Result Entry
                            </span>
                        @endif
                    </div>

                    {{-- 1-Click Fast Outcome Buttons --}}
                    <div class="flex flex-wrap items-center gap-2">
                        @if(! ($rules->is_locked ?? false))
                            @if(! $activeResult || ! $activeResult->isConfirmed())
                                <button
                                    type="button"
                                    wire:click="confirmResult({{ $activeBout->id }}, 'LEFT')"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-black bg-rose-600 hover:bg-rose-500 text-white shadow-xs transition cursor-pointer"
                                >
                                    <span wire:loading.remove wire:target="confirmResult({{ $activeBout->id }}, 'LEFT')">
                                        <i class="bi bi-cursor"></i>&nbsp;WALA Won
                                    </span>
                                    <span wire:loading wire:target="confirmResult({{ $activeBout->id }}, 'LEFT')">
                                        <i class="bi bi-cursor"></i>&nbsp;Please wait...
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    wire:click="confirmResult({{ $activeBout->id }}, 'RIGHT')"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-black bg-blue-600 hover:bg-blue-500 text-white shadow-xs transition cursor-pointer"
                                >
                                    <span wire:loading.remove wire:target="confirmResult({{ $activeBout->id }}, 'RIGHT')">
                                        <i class="bi bi-cursor"></i>&nbsp;MERON Won
                                    </span>
                                    <span wire:loading wire:target="confirmResult({{ $activeBout->id }}, 'RIGHT')">
                                        <i class="bi bi-cursor"></i>&nbsp;Please wait...
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    wire:click="confirmResult({{ $activeBout->id }}, 'DRAW')"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-black bg-amber-500 hover:bg-amber-400 text-slate-950 shadow-xs transition cursor-pointer"
                                >
                                    <span wire:loading.remove wire:target="confirmResult({{ $activeBout->id }}, 'DRAW')">
                                        <i class="bi bi-cursor"></i>&nbsp;Tabla (Draw)
                                    </span>
                                    <span wire:loading wire:target="confirmResult({{ $activeBout->id }}, 'DRAW')">
                                        <i class="bi bi-cursor"></i>&nbsp;Please wait...
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    wire:click="confirmResult({{ $activeBout->id }}, 'CARRY_OVER')"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-black bg-slate-600 hover:bg-slate-500 text-white shadow-xs transition cursor-pointer"
                                >
                                    <span wire:loading.remove wire:target="confirmResult({{ $activeBout->id }}, 'CARRY_OVER')">
                                        <i class="bi bi-cursor"></i>&nbsp;Carry Over
                                    </span>
                                    <span wire:loading wire:target="confirmResult({{ $activeBout->id }}, 'CARRY_OVER')">
                                        <i class="bi bi-cursor"></i>&nbsp;Please wait...
                                    </span>
                                </button>
                            @endif

                            {{-- Open Full Result Modal for referee details, fight duration, or corrections --}}
                            <button
                                type="button"
                                wire:click="$dispatch('open-match-result-modal', { matchId: {{ $activeBout->id }} })"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-white dark:bg-gray-700 hover:bg-gray-100 dark:hover:bg-gray-650 text-gray-800 dark:text-gray-200 border border-gray-300 dark:border-gray-600 transition shadow-xs cursor-pointer"
                            >
                                <x-ts-icon icon="pencil-square" class="w-3.5 h-3.5 text-gray-500" />
                                <span>{{ $activeResult ? 'Manage / Edit' : 'Detailed Form...' }}</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        {{-- 2-Column Split: Top Standings Leaderboard & Latest Certified Results --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            {{-- Top Standings Preview --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-xs flex flex-col justify-between">
                <div>
                    <div class="p-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                        <h3 class="font-bold text-sm sm:text-base text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <x-ts-icon icon="numbered-list" class="w-5 h-5 text-amber-500" />
                            Leaderboard Highlights (Top 5)
                        </h3>
                        <a href="{{ route('standings-tab', ['derbyId' => $selectedDerbyId]) }}" class="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline">
                            View All ({{ $s['total_entries'] }}) &rarr;
                        </a>
                    </div>

                    <div class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @forelse($this->topStandings as $item)
                            <div class="p-3.5 flex items-center justify-between hover:bg-gray-50 dark:hover:bg-gray-700/30 transition">
                                <div class="flex items-center gap-3">
                                    <div class="w-7 h-7 rounded-full flex items-center justify-center font-black text-xs {{ $item['rank'] == 1 ? 'bg-amber-100 text-amber-800 border border-amber-300 dark:bg-amber-900/60 dark:text-amber-200 dark:border-amber-700' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300' }}">
                                        {{ $item['rank'] }}
                                    </div>
                                    <div>
                                        <div class="font-bold text-xs sm:text-sm text-gray-900 dark:text-gray-100">
                                            {{ $item['entry_name'] }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $item['owner'] }} &bull; <span class="font-medium text-gray-400">{{ $item['fights_count'] }} bouts</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-right">
                                    <div class="font-black text-base sm:text-lg text-amber-600 dark:text-amber-400">
                                        {{ number_format($item['points'], 1) }} <span class="text-xs font-normal text-gray-500">pts</span>
                                    </div>
                                    <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                                        <span class="text-emerald-600 dark:text-emerald-400">{{ $item['wins'] }}W</span> - 
                                        <span class="text-amber-600 dark:text-amber-400">{{ $item['draws'] }}D</span> - 
                                        <span class="text-gray-400">{{ $item['losses'] }}L</span>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-xs text-gray-500">
                                No confirmed scores recorded yet. Standings will populate as match results are certified.
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="p-3 bg-gray-50 dark:bg-gray-800/80 border-t border-gray-100 dark:border-gray-700 text-center">
                    <a href="{{ route('standings-tab', ['derbyId' => $selectedDerbyId]) }}" class="text-xs font-bold text-gray-700 dark:text-gray-300 hover:text-amber-600 dark:hover:text-amber-400">
                        Open Full Official Standings Table &rarr;
                    </a>
                </div>
            </div>

            {{-- Latest Confirmed Results Feed --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-xs flex flex-col justify-between">
                <div>
                    <div class="p-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                        <h3 class="font-bold text-sm sm:text-base text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <x-ts-icon icon="check-badge" class="w-5 h-5 text-emerald-500" />
                            Latest Certified Results
                        </h3>
                        <span class="text-xs text-gray-400 font-medium">Last 5 verified</span>
                    </div>

                    <div class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @forelse($s['latest_confirmed'] as $res)
                            @php
                                $match = $res->match;
                                $leftEntry = $match?->matchLeft?->entryDetail?->entry;
                                $rightEntry = $match?->matchRight?->entryDetail?->entry;
                            @endphp
                            <div class="p-3.5 flex items-center justify-between gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/30 transition">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-black text-xs text-gray-700 dark:text-gray-300">
                                            Fight #{{ $match?->match_number }}
                                        </span>
                                        @if($res->winning_position === 'LEFT')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-emerald-600 text-white">
                                                LEFT WON
                                            </span>
                                        @elseif($res->winning_position === 'RIGHT')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-sky-600 text-white">
                                                RIGHT WON
                                            </span>
                                        @elseif($res->winning_position === 'DRAW')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-amber-500 text-white">
                                                TABLA (DRAW)
                                            </span>
                                        @elseif($res->winning_position === 'NO_CONTEST')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-gray-600 text-white">
                                                WALANG LABAN
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-red-600 text-white">
                                                CANSELADO
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-gray-800 dark:text-gray-200 mt-1 font-medium">
                                        <span class="{{ $res->winning_position === 'LEFT' ? 'font-bold text-emerald-600 dark:text-emerald-400' : '' }}">{{ $leftEntry?->entry_name ?? 'Left' }}</span>
                                        <span class="text-gray-400 font-normal">vs</span>
                                        <span class="{{ $res->winning_position === 'RIGHT' ? 'font-bold text-sky-600 dark:text-sky-400' : '' }}">{{ $rightEntry?->entry_name ?? 'Right' }}</span>
                                    </div>
                                </div>

                                <div class="text-right">
                                    @if($res->fight_duration_seconds)
                                        <div class="text-xs font-mono font-bold text-gray-600 dark:text-gray-300">
                                            {{ floor($res->fight_duration_seconds / 60) }}m {{ $res->fight_duration_seconds % 60 }}s
                                        </div>
                                    @endif
                                    <div class="text-[10px] text-gray-400">
                                        {{ $res->confirmed_at?->diffForHumans() ?? 'Just now' }}
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-xs text-gray-500">
                                No matches certified yet. Certified match outcomes will stream here in real time.
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="p-3 bg-gray-50 dark:bg-gray-800/80 border-t border-gray-100 dark:border-gray-700 text-center">
                    <span class="text-xs text-gray-500">
                        Results are certified by official referees and feed live standings instantly.
                    </span>
                </div>
            </div>
        </div>

        {{-- Full Bouts & Official Results Management Table --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-xs">
            <div class="p-4 border-b border-gray-200 dark:border-gray-700 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h3 class="font-bold text-base text-gray-900 dark:text-gray-100 flex items-center gap-2">
                        Derby Bouts & Results Certification
                    </h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Select any fight below to record outcomes, submit official referee decisions, or manage certified results.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    {{-- Status Filter Pills --}}
                    <div class="inline-flex rounded-lg p-0.5 bg-gray-100 dark:bg-gray-700 text-xs font-semibold">
                        <button type="button" wire:click="$set('boutFilter', 'ALL')" class="px-2.5 py-1 rounded-md transition {{ $boutFilter === 'ALL' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                            All ({{ $s['total_matches'] }})
                        </button>
                        <button type="button" wire:click="$set('boutFilter', 'UNRECORDED')" class="px-2.5 py-1 rounded-md transition {{ $boutFilter === 'UNRECORDED' ? 'bg-white dark:bg-gray-800 text-amber-600 dark:text-amber-400 shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                            Unrecorded ({{ $s['unrecorded_matches'] }})
                        </button>
                        <button type="button" wire:click="$set('boutFilter', 'PENDING')" class="px-2.5 py-1 rounded-md transition {{ $boutFilter === 'PENDING' ? 'bg-white dark:bg-gray-800 text-blue-600 dark:text-blue-400 shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                            Pending / Disputed ({{ $s['pending_results'] + $s['disputed_results'] }})
                        </button>
                        <button type="button" wire:click="$set('boutFilter', 'CONFIRMED')" class="px-2.5 py-1 rounded-md transition {{ $boutFilter === 'CONFIRMED' ? 'bg-white dark:bg-gray-800 text-emerald-600 dark:text-emerald-400 shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                            Certified ({{ $s['confirmed_results'] }})
                        </button>
                    </div>

                    {{-- Search Input --}}
                    <div class="relative w-48 sm:w-56">
                        <input type="text" wire:model.live.debounce.300ms="boutSearch" placeholder="Search fight #, entry..." class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 pl-8 pr-3 py-1.5 focus:ring-amber-500 focus:border-amber-500">
                        <x-ts-icon icon="magnifying-glass" class="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-2.5" />
                    </div>
                </div>
            </div>

            {{-- Table --}}
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-gray-50 dark:bg-gray-800 text-gray-500 dark:text-gray-100 uppercase tracking-wider text-[11px] border-b border-gray-200 dark:border-gray-700">
                            <th class="p-3 font-bold text-center w-20">Fight #</th>
                            <th class="p-3 font-bold">Red / WALA (Left)</th>
                            <th class="p-3 font-bold  w-24"></th>
                            <th class="p-3 font-bold">Blue / MERON (Right)</th>
                            <th class="p-3 font-bold text-center w-36">Official Result</th>
                            <th class="p-3 font-bold text-center w-28">Status</th>
                            <th class="p-3 font-bold text-right pr-4 w-44">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @if($this->bouts && $this->bouts->count() > 0)
                            @foreach($this->bouts as $bout)
                                @php
                                    $left = $bout->matchLeft?->entryDetail;
                                    $right = $bout->matchRight?->entryDetail;
                                    $leftEntry = $left?->entry;
                                    $rightEntry = $right?->entry;
                                    $result = $bout->result;
                                    $scheduleSlot = $bout->scheduleDetails->firstWhere('schedule_id', $this->latestScheduleId) ?? $bout->scheduleDetails->first();
                                @endphp
                                <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-700/20 transition">
                                    {{-- Fight # --}}
                                    <td class="p-3 text-center">
                                        <div class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-gray-100 dark:bg-gray-700 font-black text-sm text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-600">
                                            {{ $scheduleSlot?->fight_number ?? $bout->match_number }}
                                        </div>
                                        @if($scheduleSlot?->start_time)
                                            <div class="text-[10px] text-gray-400 font-mono mt-0.5">
                                                {{ \Carbon\Carbon::parse($scheduleSlot->start_time)->format('g:i A') }}
                                            </div>
                                        @endif
                                    </td>

                                    {{-- Left Side --}}
                                    <td class="p-3">
                                        <div class="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-1.5 {{ $result?->winning_position === 'LEFT' ? 'text-emerald-600 dark:text-emerald-400' : '' }}">
                                            <span class="w-2 h-2 rounded-full bg-red-500 inline-block"></span>
                                            {{ $leftEntry?->entry_name ?? 'Vacant Left' }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $leftEntry?->owner ?? 'Owner -' }}
                                            @if($left?->weight)
                                                &bull; <span class="font-mono">{{ $left->weight }}g</span>
                                            @endif
                                            @if($left?->wing_band)
                                                &bull; <span class="font-mono text-gray-400">#{{ $left->wing_band }}</span>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- Swap Position Button (Between Meron and Wala) --}}
                                    <td class="p-3">
                                        <span class="text-gray-400 font-bold bg-gray-100 dark:bg-gray-700 px-2 py-1 rounded-lg">VS</span>
                                    </td>

                                    {{-- Right Side --}}
                                    <td class="p-3">
                                        <div class="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-1.5 {{ $result?->winning_position === 'RIGHT' ? 'text-sky-600 dark:text-sky-400' : '' }}">
                                            <span class="w-2 h-2 rounded-full bg-blue-500 inline-block"></span>
                                            {{ $rightEntry?->entry_name ?? 'Vacant Right' }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $rightEntry?->owner ?? 'Owner -' }}
                                            @if($right?->weight)
                                                &bull; <span class="font-mono">{{ $right->weight }}g</span>
                                            @endif
                                            @if($right?->wing_band)
                                                &bull; <span class="font-mono text-gray-400">#{{ $right->wing_band }}</span>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- Official Outcome --}}
                                    <td class="p-3 text-center">
                                        @if(! $result)
                                            <span class="text-gray-400 font-semibold italic text-[11px]">Not recorded</span>
                                        @elseif($result->winning_position === 'LEFT')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800">
                                                MERON (LEFT) WON
                                            </span>
                                            @if($result->fight_duration_seconds)
                                                <div class="text-[10px] text-gray-400 font-mono mt-0.5">
                                                    {{ floor($result->fight_duration_seconds / 60) }}m {{ $result->fight_duration_seconds % 60 }}s
                                                </div>
                                            @endif
                                        @elseif($result->winning_position === 'RIGHT')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-300 dark:border-sky-800">
                                                WALA (RIGHT) WON
                                            </span>
                                            @if($result->fight_duration_seconds)
                                                <div class="text-[10px] text-gray-400 font-mono mt-0.5">
                                                    {{ floor($result->fight_duration_seconds / 60) }}m {{ $result->fight_duration_seconds % 60 }}s
                                                </div>
                                            @endif
                                        @elseif($result->winning_position === 'DRAW')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-300 dark:border-amber-800">
                                                TABLA (DRAW)
                                            </span>
                                        @elseif($result->winning_position === 'NO_CONTEST')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-gray-200 text-gray-800 dark:bg-gray-700 dark:text-gray-300">
                                                WALANG LABAN
                                            </span>
                                        @elseif($result->winning_position === 'CARRY_OVER')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-slate-200 text-slate-800 dark:bg-slate-700 dark:text-slate-300 border border-slate-300 dark:border-slate-600">
                                                CARRY OVER
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-300 dark:border-rose-800">
                                                CANCELLED
                                            </span>
                                        @endif
                                    </td>

                                    {{-- Status --}}
                                    <td class="p-3 text-center">
                                        @if(! $result)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 dark:bg-gray-700 text-gray-500">
                                                WAITING
                                            </span>
                                        @elseif($result->status === 'CONFIRMED')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800 flex items-center justify-center gap-1">
                                                <x-ts-icon icon="check" class="w-3 h-3" /> CERTIFIED
                                            </span>
                                        @elseif($result->status === 'DISPUTED')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-800 dark:bg-red-950/60 dark:text-red-300 border border-red-300 dark:border-red-800">
                                                DISPUTED
                                            </span>
                                        @elseif($result->status === 'VOIDED')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                                                VOIDED
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-300 dark:border-amber-800">
                                                {{ $result->status }}
                                            </span>
                                        @endif
                                    </td>

                                    {{-- Action --}}
                                    <td class="p-3 text-right pr-4 whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button 
                                                type="button" 
                                                wire:click="swapPositionAction({{ $bout->id }}, {{ $scheduleSlot?->fight_number ?? $bout->match_number }})" 
                                                title="Swap Meron (Left) and Wala (Right) positions"
                                                class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-xs font-bold bg-amber-100 hover:bg-amber-200 dark:bg-amber-950/60 dark:hover:bg-amber-900/60 text-amber-900 dark:text-amber-200 border border-amber-300 dark:border-amber-700 transition shadow-xs cursor-pointer"
                                            >
                                                <x-ts-icon icon="arrows-right-left" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400" />
                                                <span>Swap</span>
                                            </button>

                                            @if(! $result)
                                                @if($scheduleSlot && ! ($rules->is_locked ?? false))
                                                    <button 
                                                        type="button" 
                                                        wire:click="openPauseModal({{ $scheduleSlot->id }})" 
                                                        title="Pause this fight and activate Jump-Off"
                                                        class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-xs font-bold bg-amber-50 hover:bg-amber-100 dark:bg-amber-950/30 dark:hover:bg-amber-900/40 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-700 transition shadow-xs cursor-pointer"
                                                    >
                                                        <x-ts-icon icon="pause" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400" />
                                                        <span>Pause</span>
                                                    </button>
                                                @endif

                                                <button type="button" wire:click="$dispatch('open-match-result-modal', { matchId: {{ $bout->id }} })" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white shadow-xs transition">
                                                    <x-ts-icon icon="pencil-square" class="w-3.5 h-3.5" />
                                                    Record Result
                                                </button>
                                            @else
                                                <button type="button" wire:click="$dispatch('open-match-result-modal', { matchId: {{ $bout->id }} })" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-800 dark:text-gray-200 border border-gray-300 dark:border-gray-600 transition">
                                                    <x-ts-icon icon="eye" class="w-3.5 h-3.5 text-gray-400" />
                                                    Manage
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        @else
                            <tr>
                                <td colspan="7" class="p-8 text-center text-xs text-gray-500">
                                    No fights matched the selected criteria.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @if($this->bouts && $this->bouts->hasPages())
                <div class="p-3 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/80">
                    {{ $this->bouts->links() }}
                </div>
            @endif
        </div>
    @else
        <div class="p-12 text-center bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <x-ts-icon icon="trophy" class="w-12 h-12 text-gray-400 mx-auto mb-3" />
            <h3 class="text-base font-bold text-gray-800 dark:text-gray-200">No Derby Selected</h3>
            <p class="text-xs text-gray-500 mt-1">Please select an event above to view scoring metrics and official standings.</p>
        </div>
    @endif

    {{-- Embedded Modals --}}
    <livewire:scoring.scoring-rules-modal />
    <livewire:scoring.match-result-modal />

    {{-- Arena Queue Operator Modals --}}
    {{-- 1. Pause Modal --}}
    <x-ts-modal wire="showPauseModal" title="Pause Fight & Hold Arena" size="md" center>
        <div class="space-y-3">
            <p class="text-xs text-gray-600 dark:text-gray-300">
                Pausing this fight puts the arena on hold. You can immediately activate a subsequent scheduled fight as a Jump-Off or resume normal play when ready.
            </p>
            <div>
                <x-ts-textarea
                    label="Reason for Pausing *"
                    wire:model="pauseReason"
                    placeholder="E.g., Cock injured in holding cage, owner delayed, handler emergency..."
                    rows="3"
                />
            </div>
        </div>
        <x-slot:footer>
            <div class="flex items-center justify-end gap-2 w-full">
                <x-ts-button flat sm wire:click="$set('showPauseModal', false)">Cancel</x-ts-button>
                <x-ts-button sm color="amber" wire:click="executePauseFight">Pause Fight</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    {{-- 2. Jump-Off Selection Modal --}}
    <x-ts-modal wire="showJumpOffModal" title="Activate Jump-Off Bout" size="2xl" center>
        <div class="space-y-4">
            <p class="text-xs text-gray-600 dark:text-gray-300">
                Select an upcoming scheduled fight to jump ahead in the queue while the current fight remains on hold.
            </p>

            <div class="max-h-72 overflow-y-auto space-y-2 divide-y divide-gray-100 dark:divide-gray-700/60 pr-1">
                @forelse($this->eligibleJumpOffFights as $candidate)
                    <label class="flex items-center justify-between p-2.5 rounded-lg border cursor-pointer transition {{ $jumpOffFightId == $candidate['schedule_detail_id'] ? 'border-purple-500 bg-purple-50/60 dark:bg-purple-950/40' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800' }}">
                        <div class="flex items-center gap-3">
                            <input
                                type="radio"
                                name="jump_off_fight"
                                value="{{ $candidate['schedule_detail_id'] }}"
                                wire:model.live="jumpOffFightId"
                                class="text-purple-600 focus:ring-purple-500"
                            />
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded text-xs font-black bg-purple-100 dark:bg-purple-950 text-purple-700 dark:text-purple-300">
                                        Fight #{{ $candidate['fight_number'] }}
                                    </span>
                                    <span class="text-xs font-bold text-gray-900 dark:text-gray-100">
                                        {{ $candidate['left']['entry_name'] }} vs {{ $candidate['right']['entry_name'] }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                    {{ $candidate['left']['owner'] }} vs {{ $candidate['right']['owner'] }} &bull; Category: {{ $candidate['category'] }}
                                </div>
                            </div>
                        </div>
                    </label>
                @empty
                    <div class="p-6 text-center text-xs text-gray-500">
                        No eligible fights available for jump-off.
                    </div>
                @endforelse
            </div>

            <div>
                <x-ts-textarea
                    label="Override Reason (Optional)"
                    wire:model="jumpOffReason"
                    placeholder="Reason for prioritizing this fight (e.g., participants ready, birds weighed in)..."
                    rows="2"
                />
            </div>
        </div>
        <x-slot:footer>
            <div class="flex items-center justify-end gap-2 w-full">
                <x-ts-button flat sm wire:click="$set('showJumpOffModal', false)">Cancel</x-ts-button>
                <x-ts-button sm color="purple" wire:click="executeActivateJumpOff" :disabled="!$jumpOffFightId">
                    Activate Jump-Off
                </x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    {{-- 3. Cancel Jump-Off Modal --}}
    <x-ts-modal wire="showCancelJumpOffModal" title="Cancel Jump-Off" size="md" center>
        <div class="space-y-3">
            <p class="text-xs text-gray-600 dark:text-gray-300">
                Cancelling the jump-off will return the arena directly to the held paused fight without certifying a result for this jump-off.
            </p>
            <div>
                <x-ts-textarea
                    label="Reason for Cancelling Jump-Off *"
                    wire:model="cancelJumpOffReason"
                    placeholder="Enter justification for cancelling this jump-off fight..."
                    rows="3"
                />
            </div>
        </div>
        <x-slot:footer>
            <div class="flex items-center justify-end gap-2 w-full">
                <x-ts-button flat sm wire:click="$set('showCancelJumpOffModal', false)">Cancel</x-ts-button>
                <x-ts-button sm color="rose" wire:click="executeCancelJumpOff">Confirm Cancel</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>
</div>
