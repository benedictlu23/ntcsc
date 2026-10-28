<?php

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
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

    public ?string $categoryFilter = null;

    public string $search = '';

    // Entry history modal
    public bool $showHistoryModal = false;

    public ?int $historyEntryId = null;

    public ?string $historyEntryName = null;

    public ?string $historyOwner = null;

    public array $entryHistory = [];

    public function mount(?int $derbyId = null): void
    {
        if ($derbyId) {
            $this->selectedDerbyId = $derbyId;
        } else {
            $active = Derby::whereNotIn('status', ['CANCELLED'])
                ->orderBy('schedule', 'desc')
                ->first();
            $this->selectedDerbyId = $active?->id;
        }
    }

    #[On('match-result-updated')]
    #[On('scoring-rules-updated')]
    public function onDataUpdated(): void
    {
        // Reactive refresh
    }

    #[Computed]
    public function derbies()
    {
        return Derby::orderBy('created_at', 'desc')->get();
    }

    #[Computed]
    public function currentDerby()
    {
        return $this->selectedDerbyId ? Derby::with('scoringRule')->find($this->selectedDerbyId) : null;
    }

    #[Computed]
    public function standings()
    {
        if (! $this->selectedDerbyId) {
            return [];
        }

        $service = app(DerbyScoringService::class);
        $standings = $service->calculateStandings($this->selectedDerbyId, $this->categoryFilter ?: null);

        if (! empty(trim($this->search))) {
            $term = strtolower(trim($this->search));
            $standings = array_filter($standings, function ($item) use ($term) {
                return str_contains(strtolower($item['entry_name']), $term)
                    || str_contains(strtolower($item['owner']), $term)
                    || str_contains(strtolower($item['place'] ?? ''), $term);
            });
        }

        return array_values($standings);
    }

    public function openHistoryModal(int $entryId): void
    {
        $entry = Entry::findOrFail($entryId);
        $this->historyEntryId = $entryId;
        $this->historyEntryName = $entry->entry_name;
        $this->historyOwner = $entry->owner;

        $service = app(DerbyScoringService::class);
        $this->entryHistory = $service->getEntryMatchHistory($entryId);

        $this->showHistoryModal = true;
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
    class="space-y-4"
>
    {{-- Header & Derby Selection Bar --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-gray-800 p-4 rounded-xl shadow-xs border border-gray-200 dark:border-gray-700">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('scoring-dashboard') }}" class="text-xs text-gray-500 dark:text-gray-400 hover:text-amber-500 flex items-center gap-1 font-semibold">
                    &larr; Scoring Dashboard
                </a>
                <span class="text-gray-300 dark:text-gray-600">/</span>
                <span class="text-xs font-bold text-amber-600 dark:text-amber-400 uppercase">Standings</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-black text-gray-900 dark:text-gray-100 mt-1 flex items-center gap-2">
                <x-ts-icon icon="chart-bar" class="w-6 h-6 text-amber-500" />
                Tournament Leaderboard & Results
            </h1>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <div class="w-64 sm:w-72">
                <select wire:model.live="selectedDerbyId" class="w-full text-xs sm:text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 font-semibold focus:ring-amber-500 focus:border-amber-500">
                    @foreach($this->derbies as $d)
                        <option value="{{ $d->id }}">{{ $d->title }} ({{ $d->reference }})</option>
                    @endforeach
                </select>
            </div>

            @if($selectedDerbyId)
                <a href="{{ route('scoring.export-standings-pdf', $selectedDerbyId) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-lg bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-800 dark:text-gray-200 border border-gray-300 dark:border-gray-600 transition">
                    <x-ts-icon icon="document-arrow-down" class="w-4 h-4 text-amber-500" /> Export PDF
                </a>
                <x-ts-button sm color="primary" wire:click="$dispatch('open-scoring-rules-modal', { derbyId: {{ $selectedDerbyId }} })">
                    <x-ts-icon icon="cog-6-tooth" class="w-4 h-4 mr-1" /> Rules
                </x-ts-button>
            @endif
        </div>
    </div>

    {{-- Controls: Category Tabs & Search Bar --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-gray-800 p-3 rounded-xl border border-gray-200 dark:border-gray-700">
        {{-- Category Pills --}}
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 sm:pb-0">
            <button
                type="button"
                wire:click="$set('categoryFilter', null)"
                class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition {{ is_null($categoryFilter) ? 'bg-amber-500 text-slate-950 shadow-xs' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200' }}"
            >
                All Categories
            </button>
            <button
                type="button"
                wire:click="$set('categoryFilter', 'COCK')"
                class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition {{ $categoryFilter === 'COCK' ? 'bg-amber-500 text-slate-950 shadow-xs' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200' }}"
            >
                Cock
            </button>
            <button
                type="button"
                wire:click="$set('categoryFilter', 'STAG')"
                class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition {{ $categoryFilter === 'STAG' ? 'bg-amber-500 text-slate-950 shadow-xs' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200' }}"
            >
                Stag
            </button>
            <button
                type="button"
                wire:click="$set('categoryFilter', 'BULLSTAG')"
                class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition {{ $categoryFilter === 'BULLSTAG' ? 'bg-amber-500 text-slate-950 shadow-xs' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200' }}"
            >
                Bullstag
            </button>
        </div>

        {{-- Search input --}}
        <div class="w-full sm:w-64">
            <x-ts-input
                placeholder="Search entry, owner, place..."
                wire:model.live.debounce.300ms="search"
                prefix="magnifying-glass"
                sm
            />
        </div>
    </div>

    {{-- Main Standings Table --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs sm:text-sm">
                <thead>
                    <tr class="bg-gray-50 dark:bg-gray-700/60 border-b border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 uppercase text-[11px] font-bold tracking-wider">
                        <th class="py-3 px-3 sm:px-4 text-center w-14">Rank</th>
                        <th class="py-3 px-3 sm:px-4">Entry / Team</th>
                        <th class="py-3 px-3 sm:px-4">Owner & Origin</th>
                        <th class="py-3 px-2 sm:px-3 text-center">Cat</th>
                        <th class="py-3 px-2 sm:px-3 text-center">Fights</th>
                        <th class="py-3 px-2 sm:px-3 text-center text-emerald-600 dark:text-emerald-400 font-bold">W</th>
                        <th class="py-3 px-2 sm:px-3 text-center text-amber-600 dark:text-amber-400 font-bold">D</th>
                        <th class="py-3 px-2 sm:px-3 text-center text-gray-400">L</th>
                        <th class="py-3 px-3 sm:px-4 text-center text-amber-600 dark:text-amber-400 font-black">Score</th>
                        <th class="py-3 px-2 sm:px-3 text-center font-mono">Time</th>
                        <th class="py-3 px-3 sm:px-4 text-right">Breakdown</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                    @forelse($this->standings as $row)
                        <tr class="hover:bg-amber-50/40 dark:hover:bg-gray-700/40 transition">
                            <td class="py-3 px-3 sm:px-4 text-center">
                                @php
                                    $rankBadge = match((int) $row['rank']) {
                                        1 => 'bg-amber-400 text-slate-950 font-black shadow-xs',
                                        2 => 'bg-slate-300 text-slate-900 font-bold',
                                        3 => 'bg-amber-700 text-white font-bold',
                                        default => 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 font-semibold',
                                    };
                                @endphp
                                <span class="inline-flex items-center justify-center min-w-[28px] h-7 px-1.5 rounded-full text-xs {{ $rankBadge }}">
                                    {{ $row['rank'] }}{{ $row['is_tied'] ? '=' : '' }}
                                </span>
                            </td>
                            <td class="py-3 px-3 sm:px-4 font-bold text-gray-900 dark:text-gray-100">
                                {{ $row['entry_name'] }}
                            </td>
                            <td class="py-3 px-3 sm:px-4 text-gray-600 dark:text-gray-300">
                                <div class="font-medium text-xs">{{ $row['owner'] }}</div>
                                @if($row['place'])
                                    <div class="text-[11px] text-gray-400">{{ $row['place'] }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-2 sm:px-3 text-center">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300">
                                    {{ $row['category'] ?: 'COCK' }}
                                </span>
                            </td>
                            <td class="py-3 px-2 sm:px-3 text-center font-semibold text-gray-700 dark:text-gray-300">
                                {{ $row['fights_count'] }}
                            </td>
                            <td class="py-3 px-2 sm:px-3 text-center font-bold text-emerald-600 dark:text-emerald-400">
                                {{ $row['wins'] }}
                            </td>
                            <td class="py-3 px-2 sm:px-3 text-center font-bold text-amber-600 dark:text-amber-400">
                                {{ $row['draws'] }}
                            </td>
                            <td class="py-3 px-2 sm:px-3 text-center text-gray-400">
                                {{ $row['losses'] }}
                            </td>
                            <td class="py-3 px-3 sm:px-4 text-center font-black text-base text-amber-600 dark:text-amber-400">
                                {{ number_format($row['points'], 1) }}
                            </td>
                            <td class="py-3 px-2 sm:px-3 text-center text-xs font-mono text-gray-500">
                                @if($row['total_duration_seconds'] > 0)
                                    {{ floor($row['total_duration_seconds'] / 60) }}m {{ $row['total_duration_seconds'] % 60 }}s
                                @else
                                    -
                                @endif
                            </td>
                            <td class="py-3 px-3 sm:px-4 text-right">
                                <button
                                    type="button"
                                    wire:click="openHistoryModal({{ $row['entry_id'] }})"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-lg bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-800 dark:text-gray-200 transition"
                                >
                                    <x-ts-icon icon="list-bullet" class="w-3.5 h-3.5" /> Bouts
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="p-8 text-center text-xs text-gray-500">
                                No entries or scores matching criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Entry Match History Modal --}}
    <x-ts-modal wire="showHistoryModal" :title="'Bout Breakdown — ' . $historyEntryName . ' (' . $historyOwner . ')'" size="3xl" center>
        <div class="space-y-3">
            @if(count($entryHistory) > 0)
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-gray-50 dark:bg-gray-700/60 border-b border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 uppercase text-[10px] font-bold">
                                <th class="py-2.5 px-3 text-center">Fight #</th>
                                <th class="py-2.5 px-3">Rooster Info</th>
                                <th class="py-2.5 px-3">Opponent</th>
                                <th class="py-2.5 px-3 text-center">Outcome</th>
                                <th class="py-2.5 px-3 text-center">Score</th>
                                <th class="py-2.5 px-3 text-center font-mono">Time</th>
                                <th class="py-2.5 px-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                            @foreach($entryHistory as $b)
                                <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30">
                                    <td class="py-2.5 px-3 text-center font-bold">
                                        #{{ $b['fight_number'] ?: $b['match_number'] }}
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <div class="font-bold">{{ $b['my_rooster']['wing_band'] ?: '-' }}</div>
                                        <div class="text-[10px] text-gray-400">Wt: {{ $b['my_rooster']['weight'] ?: '-' }}</div>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <div class="font-bold text-gray-900 dark:text-gray-100">{{ $b['opponent']['entry_name'] }}</div>
                                        <div class="text-[10px] text-gray-400">{{ $b['opponent']['owner'] }} (Band: {{ $b['opponent']['wing_band'] }})</div>
                                    </td>
                                    <td class="py-2.5 px-3 text-center">
                                        @php
                                            $outBadge = match($b['outcome']) {
                                                'WIN' => 'bg-emerald-600 text-white',
                                                'DRAW' => 'bg-amber-500 text-white',
                                                'LOSS' => 'bg-gray-500 text-white',
                                                'NO_CONTEST' => 'bg-gray-700 text-white',
                                                'CANCELLED' => 'bg-red-600 text-white',
                                                'CARRY_OVER' => 'bg-slate-600 text-white',
                                                default => 'bg-blue-600 text-white',
                                            };
                                        @endphp
                                        <span class="px-2 py-0.5 rounded text-[10px] font-black {{ $outBadge }}">
                                            {{ $b['outcome'] }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-black text-amber-600 dark:text-amber-400">
                                        {{ number_format($b['points_earned'], 1) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-mono text-[11px] text-gray-500">
                                        {{ $b['fight_duration_seconds'] ? $b['fight_duration_seconds'] . 's' : '-' }}
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <span class="text-[10px] font-semibold text-gray-500 uppercase">
                                            {{ $b['result_status'] }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-6 text-center text-xs text-gray-500">
                    No fights recorded for this participant yet.
                </div>
            @endif
        </div>
        <x-slot:footer>
            <div class="flex items-center justify-end w-full">
                <x-ts-button flat sm wire:click="$set('showHistoryModal', false)">Close</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>

    {{-- Embedded Modals --}}
    <livewire:scoring.scoring-rules-modal />
    <livewire:scoring.match-result-modal />
</div>
