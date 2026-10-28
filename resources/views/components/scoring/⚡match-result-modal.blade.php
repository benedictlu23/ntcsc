<?php

use App\Models\DerbyMatchUp\MatchUp;
use App\Models\Scoring\DerbyResult;
use App\Services\Scoring\DerbyScoringService;
use Livewire\Attributes\On;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

new class extends Component
{
    use Interactions;

    public bool $showModal = false;

    public ?int $matchId = null;

    public ?int $derbyId = null;

    public ?int $matchNumber = null;

    public ?string $derbyTitle = null;

    // LEFT side details
    public ?string $leftEntryName = null;

    public ?string $leftOwner = null;

    public ?string $leftCategory = null;

    public ?string $leftWeight = null;

    public ?string $leftWingBand = null;

    // RIGHT side details
    public ?string $rightEntryName = null;

    public ?string $rightOwner = null;

    public ?string $rightCategory = null;

    public ?string $rightWeight = null;

    public ?string $rightWingBand = null;

    // Existing result state
    public ?int $resultId = null;

    public ?string $currentWinningPosition = null;

    public ?string $currentStatus = null;

    public ?int $currentDuration = null;

    public ?string $currentRemarks = null;

    public ?string $recordedByName = null;

    public ?string $confirmedByName = null;

    public ?string $confirmedAt = null;

    public array $resultLogs = [];

    // Form inputs for new entry or correction
    public ?string $selectedPosition = null;

    public ?int $fightDuration = null;

    public ?string $remarks = null;

    public string $formStatus = 'PENDING_CONFIRMATION';

    // Correction / Dispute / Void Reason
    public bool $showReasonModal = false;

    public string $reasonAction = '';

    public string $actionReason = '';

    #[On('open-match-result-modal')]
    public function openModal(int $matchId): void
    {
        $this->matchId = $matchId;
        $this->loadMatchData();
        $this->showModal = true;
    }

    public function loadMatchData(): void
    {
        $match = MatchUp::with([
            'derby',
            'matchLeft.entryDetail.entry',
            'matchRight.entryDetail.entry',
            'result.recorder',
            'result.confirmer',
            'result.logs.user',
        ])->findOrFail($this->matchId);

        $this->derbyId = (int) $match->derby_id;
        $this->matchNumber = $match->match_number;
        $this->derbyTitle = $match->derby?->title;

        $left = $match->matchLeft?->entryDetail;
        $this->leftEntryName = $left?->entry?->entry_name ?? 'N/A';
        $this->leftOwner = $left?->entry?->owner ?? 'N/A';
        $this->leftCategory = $left?->category ?? ($left?->entry?->category ?? 'COCK');
        $this->leftWeight = $left?->weight ? (string) $left->weight : '-';
        $this->leftWingBand = $left?->wing_band ?? '-';

        $right = $match->matchRight?->entryDetail;
        $this->rightEntryName = $right?->entry?->entry_name ?? 'N/A';
        $this->rightOwner = $right?->entry?->owner ?? 'N/A';
        $this->rightCategory = $right?->category ?? ($right?->entry?->category ?? 'COCK');
        $this->rightWeight = $right?->weight ? (string) $right->weight : '-';
        $this->rightWingBand = $right?->wing_band ?? '-';

        $result = $match->result;

        if ($result) {
            $this->resultId = $result->id;
            $this->currentWinningPosition = $result->winning_position;
            $this->currentStatus = $result->status;
            $this->currentDuration = $result->fight_duration_seconds;
            $this->currentRemarks = $result->remarks;
            $this->recordedByName = $result->recorder?->name;
            $this->confirmedByName = $result->confirmer?->name;
            $this->confirmedAt = $result->confirmed_at?->format('M d, Y h:i A');

            // Default form inputs to existing result
            $this->selectedPosition = $result->winning_position;
            $this->fightDuration = $result->fight_duration_seconds;
            $this->remarks = $result->remarks;

            $this->resultLogs = $result->logs->map(function ($log) {
                return [
                    'id' => $log->id,
                    'action' => $log->action,
                    'user_name' => $log->user?->name ?? 'System',
                    'reason' => $log->reason,
                    'created_at' => $log->created_at?->format('M d, Y h:i A'),
                ];
            })->toArray();
        } else {
            $this->resetResultState();
        }
    }

    protected function resetResultState(): void
    {
        $this->resultId = null;
        $this->currentWinningPosition = null;
        $this->currentStatus = null;
        $this->currentDuration = null;
        $this->currentRemarks = null;
        $this->recordedByName = null;
        $this->confirmedByName = null;
        $this->confirmedAt = null;
        $this->resultLogs = [];

        $this->selectedPosition = null;
        $this->fightDuration = null;
        $this->remarks = null;
        $this->formStatus = 'PENDING_CONFIRMATION';
        $this->showReasonModal = false;
        $this->actionReason = '';
    }

    public function selectPosition(string $position): void
    {
        $this->selectedPosition = $position;
    }

    public function submitResult(DerbyScoringService $service): void
    {
        if (! $this->selectedPosition) {
            $this->toast()->warning('Selection Required', 'Please select a match outcome before submitting.')->send();

            return;
        }

        try {
            $service->recordResult(
                $this->matchId,
                [
                    'derby_id' => $this->derbyId,
                    'winning_position' => $this->selectedPosition,
                    'fight_duration_seconds' => $this->fightDuration,
                    'remarks' => $this->remarks,
                    'status' => $this->formStatus,
                ],
                auth()->id(),
                request()->ip()
            );

            $this->toast()->success('Result Recorded', 'Match outcome recorded successfully.')->send();
            $this->loadMatchData();
            $this->dispatch('match-result-updated', matchId: $this->matchId);
        } catch (\Throwable $e) {
            $this->toast()->error('Recording Failed', $e->getMessage())->send();
        }
    }

    public function confirmResult(DerbyScoringService $service): void
    {
        if (! $this->resultId) {
            return;
        }

        try {
            $service->confirmResult($this->resultId, auth()->id(), request()->ip());
            $this->toast()->success('Result Confirmed', 'Match result certified and posted to official standings.')->send();
            $this->loadMatchData();
            $this->dispatch('match-result-updated', matchId: $this->matchId);
        } catch (\Throwable $e) {
            $this->toast()->error('Confirmation Failed', $e->getMessage())->send();
        }
    }

    public function swapPositionModal(DerbyScoringService $service): void
    {
        if (! $this->matchId) {
            return;
        }

        try {
            $service->swapMatchPosition($this->matchId, auth()->id(), 'Positions swapped via result modal', request()->ip());
            $this->toast()->success('Positions Swapped', 'Meron and Wala positions swapped successfully. Arena displays and standings updated.')->send();
            $this->loadMatchData();
            $this->dispatch('match-result-updated', matchId: $this->matchId);
        } catch (\Throwable $e) {
            $this->toast()->error('Swap Failed', $e->getMessage())->send();
        }
    }

    public function openReasonPrompt(string $action): void
    {
        $this->reasonAction = $action;
        $this->actionReason = '';
        $this->showReasonModal = true;
    }

    public function executeReasonAction(DerbyScoringService $service): void
    {
        $reason = trim($this->actionReason);
        if (empty($reason)) {
            $this->toast()->warning('Reason Required', 'You must provide an official justification reason.')->send();

            return;
        }

        try {
            if ($this->reasonAction === 'CORRECTION') {
                if (! $this->selectedPosition) {
                    $this->toast()->warning('Selection Required', 'Please choose the corrected outcome.')->send();

                    return;
                }

                $service->correctResult(
                    $this->resultId,
                    [
                        'winning_position' => $this->selectedPosition,
                        'fight_duration_seconds' => $this->fightDuration,
                        'remarks' => $this->remarks,
                    ],
                    auth()->id(),
                    $reason,
                    request()->ip()
                );
                $this->toast()->success('Correction Applied', 'Official match result has been corrected and logged.')->send();
            } elseif ($this->reasonAction === 'DISPUTE') {
                $service->disputeResult($this->resultId, auth()->id(), $reason, request()->ip());
                $this->toast()->warning('Dispute Logged', 'Match result suspended from standings pending resolution.')->send();
            } elseif ($this->reasonAction === 'VOID') {
                $service->voidResult($this->resultId, auth()->id(), $reason, request()->ip());
                $this->toast()->info('Result Voided', 'Match result nullified and removed from standings.')->send();
            }

            $this->showReasonModal = false;
            $this->loadMatchData();
            $this->dispatch('match-result-updated', matchId: $this->matchId);
        } catch (\Throwable $e) {
            $this->toast()->error('Action Failed', $e->getMessage())->send();
        }
    }
}; ?>

<div>
    {{-- Main Match Result Modal --}}
    <x-ts-modal wire="showModal" :title="'Match Result Management — Fight #' . $matchNumber . ($derbyTitle ? ' (' . $derbyTitle . ')' : '')" size="3xl" center>
        <div class="space-y-4">
            {{-- Section Header & Quick Swap Button --}}
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-gray-500 uppercase tracking-wider">
                    Pairing Corners (Meron vs Wala)
                </span>
                <button 
                    type="button" 
                    wire:click="swapPositionModal" 
                    wire:confirm="Swap Meron and Wala positions for this fight?" 
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-500/10 hover:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-500/30 transition shadow-xs"
                >
                    <x-ts-icon icon="arrows-right-left" class="w-3.5 h-3.5 text-amber-500" />
                    Swap Meron ⇄ Wala
                </button>
            </div>

            {{-- Opponent Comparison Cards --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                {{-- LEFT Entry Card --}}
                <div class="p-3.5 rounded-xl border-2 transition {{ $selectedPosition === 'LEFT' ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-950/40' : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800' }}">
                    <div class="flex items-center justify-between mb-2">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-bold bg-emerald-600 text-white uppercase tracking-wider">
                            LEFT
                        </span>
                        <span class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">{{ $leftCategory }}</span>
                    </div>
                    <div class="font-bold text-sm sm:text-base text-gray-900 dark:text-gray-100 truncate">{{ $leftEntryName }}</div>
                    <div class="text-xs text-blue-600 dark:text-blue-400 font-medium truncate mb-2">Owner: {{ $leftOwner }}</div>
                    <div class="grid grid-cols-2 gap-1 text-xs text-gray-600 dark:text-gray-300 pt-2 border-t border-gray-100 dark:border-gray-700">
                        <div>Weight: <span class="font-bold text-gray-900 dark:text-gray-100">{{ $leftWeight }}</span></div>
                        <div>Wing Band: <span class="font-bold text-gray-900 dark:text-gray-100">{{ $leftWingBand }}</span></div>
                    </div>
                </div>

                {{-- RIGHT Entry Card --}}
                <div class="p-3.5 rounded-xl border-2 transition {{ $selectedPosition === 'RIGHT' ? 'border-sky-500 bg-sky-50/70 dark:bg-sky-950/40' : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800' }}">
                    <div class="flex items-center justify-between mb-2">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-bold bg-sky-600 text-white uppercase tracking-wider">
                            RIGHT
                        </span>
                        <span class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">{{ $rightCategory }}</span>
                    </div>
                    <div class="font-bold text-sm sm:text-base text-gray-900 dark:text-gray-100 truncate">{{ $rightEntryName }}</div>
                    <div class="text-xs text-blue-600 dark:text-blue-400 font-medium truncate mb-2">Owner: {{ $rightOwner }}</div>
                    <div class="grid grid-cols-2 gap-1 text-xs text-gray-600 dark:text-gray-300 pt-2 border-t border-gray-100 dark:border-gray-700">
                        <div>Weight: <span class="font-bold text-gray-900 dark:text-gray-100">{{ $rightWeight }}</span></div>
                        <div>Wing Band: <span class="font-bold text-gray-900 dark:text-gray-100">{{ $rightWingBand }}</span></div>
                    </div>
                </div>
            </div>

            {{-- Current Status Banner (If Result Exists) --}}
            @if($resultId)
                <div class="p-3.5 rounded-lg border {{ $currentStatus === 'CONFIRMED' ? 'bg-green-50 border-green-200 dark:bg-green-950/40 dark:border-green-800 text-green-900 dark:text-green-300' : ($currentStatus === 'DISPUTED' ? 'bg-red-50 border-red-200 dark:bg-red-950/40 dark:border-red-800 text-red-900 dark:text-red-300' : 'bg-amber-50 border-amber-200 dark:bg-amber-950/40 dark:border-amber-800 text-amber-900 dark:text-amber-300') }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider px-2 py-0.5 rounded {{ $currentStatus === 'CONFIRMED' ? 'bg-green-600 text-white' : ($currentStatus === 'DISPUTED' ? 'bg-red-600 text-white' : 'bg-amber-500 text-white') }}">
                                {{ $currentStatus }}
                            </span>
                            <span class="text-sm font-semibold">
                                Result: 
                                @if($currentWinningPosition === 'LEFT')
                                    <span class="text-emerald-700 dark:text-emerald-300 font-bold">LEFT WON ({{ $leftEntryName }})</span>
                                @elseif($currentWinningPosition === 'RIGHT')
                                    <span class="text-sky-700 dark:text-sky-300 font-bold">RIGHT WON ({{ $rightEntryName }})</span>
                                @elseif($currentWinningPosition === 'DRAW')
                                    <span class="font-bold text-amber-700 dark:text-amber-300">DRAW (Tabla / BDL)</span>
                                @elseif($currentWinningPosition === 'NO_CONTEST')
                                    <span class="font-bold text-gray-700 dark:text-gray-300">NO CONTEST (Walang Laban)</span>
                                @elseif($currentWinningPosition === 'CARRY_OVER')
                                    <span class="font-bold text-slate-700 dark:text-slate-300">CARRY OVER (Walang Pasya)</span>
                                @else
                                    <span class="font-bold text-red-700 dark:text-red-300">CANCELLED (Canselado)</span>
                                @endif
                            </span>
                        </div>
                        @if($currentDuration)
                            <div class="text-xs font-medium">
                                Duration: <span class="font-bold">{{ $currentDuration }}s</span> ({{ floor($currentDuration / 60) }}m {{ $currentDuration % 60 }}s)
                            </div>
                        @endif
                    </div>
                    <div class="mt-2 text-xs flex flex-wrap gap-x-4 gap-y-1 text-gray-500 dark:text-gray-400">
                        @if($recordedByName)
                            <span>Recorded by: <strong>{{ $recordedByName }}</strong></span>
                        @endif
                        @if($confirmedByName)
                            <span>Certified by: <strong>{{ $confirmedByName }}</strong> on {{ $confirmedAt }}</span>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Outcome Selector Buttons --}}
            <div>
                <label class="block text-xs font-bold uppercase text-gray-700 dark:text-gray-300 mb-2">
                    {{ $resultId ? 'Modify / Select Outcome:' : 'Select Official Outcome *:' }}
                </label>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2">
                    <button type="button" wire:click="selectPosition('LEFT')" class="p-2.5 rounded-lg border-2 text-center transition flex flex-col items-center justify-center {{ $selectedPosition === 'LEFT' ? 'border-emerald-600 bg-emerald-600 text-white shadow-md' : 'border-gray-200 dark:border-gray-700 hover:border-emerald-500 text-gray-800 dark:text-gray-200' }}">
                        <span class="font-bold text-xs uppercase">LEFT Wins</span>
                        <span class="text-[10px] opacity-80">(Panalo)</span>
                    </button>
                    <button type="button" wire:click="selectPosition('RIGHT')" class="p-2.5 rounded-lg border-2 text-center transition flex flex-col items-center justify-center {{ $selectedPosition === 'RIGHT' ? 'border-sky-600 bg-sky-600 text-white shadow-md' : 'border-gray-200 dark:border-gray-700 hover:border-sky-500 text-gray-800 dark:text-gray-200' }}">
                        <span class="font-bold text-xs uppercase">RIGHT Wins</span>
                        <span class="text-[10px] opacity-80">(Panalo)</span>
                    </button>
                    <button type="button" wire:click="selectPosition('DRAW')" class="p-2.5 rounded-lg border-2 text-center transition flex flex-col items-center justify-center {{ $selectedPosition === 'DRAW' ? 'border-amber-500 bg-amber-500 text-white shadow-md' : 'border-gray-200 dark:border-gray-700 hover:border-amber-500 text-gray-800 dark:text-gray-200' }}">
                        <span class="font-bold text-xs uppercase">DRAW</span>
                        <span class="text-[10px] opacity-80">(Tabla / BDL)</span>
                    </button>
                    <button type="button" wire:click="selectPosition('NO_CONTEST')" class="p-2.5 rounded-lg border-2 text-center transition flex flex-col items-center justify-center {{ $selectedPosition === 'NO_CONTEST' ? 'border-gray-600 bg-gray-600 text-white shadow-md' : 'border-gray-200 dark:border-gray-700 hover:border-gray-500 text-gray-800 dark:text-gray-200' }}">
                        <span class="font-bold text-xs uppercase">NO CONTEST</span>
                        <span class="text-[10px] opacity-80">(Walang Laban)</span>
                    </button>
                    <button type="button" wire:click="selectPosition('CARRY_OVER')" class="p-2.5 rounded-lg border-2 text-center transition flex flex-col items-center justify-center {{ $selectedPosition === 'CARRY_OVER' ? 'border-slate-600 bg-slate-700 text-white shadow-md' : 'border-gray-200 dark:border-gray-700 hover:border-slate-500 text-gray-800 dark:text-gray-200' }}">
                        <span class="font-bold text-xs uppercase">CARRY OVER</span>
                        <span class="text-[10px] opacity-80">(Walang Pasya)</span>
                    </button>
                    <button type="button" wire:click="selectPosition('CANCELLED')" class="p-2.5 rounded-lg border-2 text-center transition flex flex-col items-center justify-center {{ $selectedPosition === 'CANCELLED' ? 'border-red-600 bg-red-600 text-white shadow-md' : 'border-gray-200 dark:border-gray-700 hover:border-red-500 text-gray-800 dark:text-gray-200' }}">
                        <span class="font-bold text-xs uppercase">CANCELLED</span>
                        <span class="text-[10px] opacity-80">(Canselado)</span>
                    </button>
                </div>
            </div>

            {{-- Optional Duration & Remarks --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                <div>
                    <x-ts-input
                        label="Fight Duration (Seconds)"
                        type="number"
                        min="0"
                        wire:model="fightDuration"
                        hint="E.g. 135 (equivalent to 2m 15s). Used for Fastest Kill awards."
                    />
                </div>
                <div>
                    <x-ts-input
                        label="Remarks / Referee Notes"
                        type="text"
                        wire:model="remarks"
                        hint="Optional notes (e.g., gaffing issue, foul, count)"
                    />
                </div>
            </div>

            {{-- Action Buttons --}}
            <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-2">
                    @if($resultId)
                        @if($currentStatus !== 'CONFIRMED')
                            <x-ts-button sm color="emerald" wire:click="confirmResult">
                                <x-ts-icon icon="check-badge" class="w-4 h-4 mr-1" /> Certify & Confirm
                            </x-ts-button>
                        @endif

                        <x-ts-button sm color="amber" outline wire:click="openReasonPrompt('CORRECTION')">
                            <x-ts-icon icon="pencil-square" class="w-4 h-4 mr-1" /> Submit Correction
                        </x-ts-button>

                        @if($currentStatus !== 'DISPUTED')
                            <x-ts-button sm color="red" outline wire:click="openReasonPrompt('DISPUTE')">
                                <x-ts-icon icon="exclamation-circle" class="w-4 h-4 mr-1" /> Dispute
                            </x-ts-button>
                        @endif

                        @if($currentStatus !== 'VOIDED')
                            <x-ts-button sm color="secondary" outline wire:click="openReasonPrompt('VOID')">
                                <x-ts-icon icon="no-symbol" class="w-4 h-4 mr-1" /> Void
                            </x-ts-button>
                        @endif
                    @else
                        <x-ts-button sm color="primary" wire:click="submitResult">
                            <x-ts-icon icon="check" class="w-4 h-4 mr-1" /> Record Official Result
                        </x-ts-button>
                    @endif
                </div>

                <x-ts-button flat sm wire:click="$set('showModal', false)">Close</x-ts-button>
            </div>

            {{-- Audit Log History (If Any) --}}
            @if(count($resultLogs) > 0)
                <div class="pt-3 border-t border-gray-200 dark:border-gray-700">
                    <div class="text-xs font-bold uppercase text-gray-500 dark:text-gray-400 mb-2">Change History & Audit Trail:</div>
                    <div class="space-y-1.5 max-h-36 overflow-y-auto text-xs bg-gray-50 dark:bg-gray-800/70 p-2.5 rounded-lg border border-gray-200 dark:border-gray-700">
                        @foreach($resultLogs as $log)
                            <div class="flex items-start justify-between gap-2 pb-1 border-b border-gray-200/50 dark:border-gray-700/50 last:border-0 last:pb-0">
                                <div>
                                    <span class="font-bold text-gray-900 dark:text-gray-100">[{{ $log['action'] }}]</span>
                                    <span class="text-gray-600 dark:text-gray-300">by {{ $log['user_name'] }}</span>
                                    @if($log['reason'])
                                        <div class="text-[11px] text-gray-500 italic">"{{ $log['reason'] }}"</div>
                                    @endif
                                </div>
                                <span class="text-[10px] text-gray-400 whitespace-nowrap">{{ $log['created_at'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </x-ts-modal>

    {{-- Justification Prompt Modal for Corrections, Disputes, and Voids --}}
    <x-ts-modal wire="showReasonModal" :title="'Reason Required — ' . $reasonAction" size="md" center>
        <div class="space-y-3">
            <div class="text-xs text-gray-600 dark:text-gray-300">
                To guarantee audit integrity, a documented justification reason is required for this action.
            </div>
            <div>
                <x-ts-textarea
                    label="Official Reason / Referee Note *"
                    wire:model="actionReason"
                    placeholder="Enter reason for modifying or voiding this match result..."
                    rows="3"
                />
            </div>
        </div>
        <x-slot:footer>
            <div class="flex items-center justify-end gap-2 w-full">
                <x-ts-button flat sm wire:click="$set('showReasonModal', false)">Cancel</x-ts-button>
                <x-ts-button sm color="primary" wire:click="executeReasonAction">Confirm Action</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>
</div>
