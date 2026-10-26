<?php

use App\Models\Derby\Derby;
use App\Services\Scoring\DerbyScoringService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

new #[Layout('layouts.public-arena')] class extends Component
{
    public ?int $derbyId = null;

    public ?string $categoryFilter = null;

    public string $search = '';

    public function mount(int $derbyId): void
    {
        $this->derbyId = $derbyId;
    }

    #[Computed]
    public function derby()
    {
        return Derby::with(['scoringRule'])->find($this->derbyId);
    }

    #[Computed]
    public function isPublished(): bool
    {
        return (bool) $this->derby?->scoringRule?->is_published;
    }

    #[Computed]
    public function standings()
    {
        if (! $this->isPublished) {
            return [];
        }

        $service = app(DerbyScoringService::class);
        $standings = $service->calculateStandings($this->derbyId, $this->categoryFilter ?: null);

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
}; ?>

<div 
    x-data 
    x-init="if (window.Echo && {{ $derbyId ? $derbyId : 'null' }}) {
        window.Echo.channel('derby.{{ $derbyId }}').listen('.DerbyScoringUpdated', () => {
            const jitter = Math.floor(Math.random() * 800);
            setTimeout(() => { $wire.$refresh(); }, jitter);
        });
    }"
    class="min-h-screen bg-slate-950 text-white p-4 sm:p-6 lg:p-8"
>
    @if($this->derby && $this->isPublished)
        <div class="max-w-6xl mx-auto space-y-5">
            {{-- Header --}}
            <header class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-gray-800">
                <div>
                    <div class="flex items-center gap-2 text-xs text-gray-400 mb-1">
                        <a href="{{ url('/') }}" class="hover:text-amber-400">&larr; Public Portal</a>
                        <span>/</span>
                        <a href="{{ route('public.arena', ['derbyId' => $derbyId]) }}" class="hover:text-amber-400">Live Arena</a>
                        <span>/</span>
                        <span class="text-amber-400 font-bold uppercase">Official Standings</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-black text-white uppercase tracking-tight">
                        {{ $this->derby->title }}
                    </h1>
                    <p class="text-xs text-gray-400 font-mono mt-0.5">{{ $this->derby->reference }} &bull; Certified Tournament Results</p>
                </div>

                <div class="flex items-center gap-3">
                    <a href="{{ route('public.arena', ['derbyId' => $derbyId]) }}" class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black transition flex items-center gap-1.5">
                        <x-ts-icon icon="tv" class="w-4 h-4" /> Arena View
                    </a>
                    <a href="{{ route('login') }}" class="px-3.5 py-2 rounded-xl bg-gray-900 border border-gray-800 hover:bg-gray-800 text-gray-400 hover:text-white text-xs font-bold transition">
                        Staff Login
                    </a>
                </div>
            </header>

            {{-- Filter & Search Bar --}}
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 bg-gray-900/90 p-3 rounded-xl border border-gray-800">
                <div class="flex items-center gap-1.5 overflow-x-auto w-full sm:w-auto">
                    <button
                        type="button"
                        wire:click="$set('categoryFilter', null)"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition {{ is_null($categoryFilter) ? 'bg-amber-500 text-slate-950 shadow-xs' : 'bg-gray-800 text-gray-300 hover:bg-gray-700' }}"
                    >
                        All
                    </button>
                    <button
                        type="button"
                        wire:click="$set('categoryFilter', 'COCK')"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition {{ $categoryFilter === 'COCK' ? 'bg-amber-500 text-slate-950 shadow-xs' : 'bg-gray-800 text-gray-300 hover:bg-gray-700' }}"
                    >
                        Cock
                    </button>
                    <button
                        type="button"
                        wire:click="$set('categoryFilter', 'STAG')"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition {{ $categoryFilter === 'STAG' ? 'bg-amber-500 text-slate-950 shadow-xs' : 'bg-gray-800 text-gray-300 hover:bg-gray-700' }}"
                    >
                        Stag
                    </button>
                    <button
                        type="button"
                        wire:click="$set('categoryFilter', 'BULLSTAG')"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase transition {{ $categoryFilter === 'BULLSTAG' ? 'bg-amber-500 text-slate-950 shadow-xs' : 'bg-gray-800 text-gray-300 hover:bg-gray-700' }}"
                    >
                        Bullstag
                    </button>
                </div>

                <div class="w-full sm:w-64">
                    <input
                        type="text"
                        placeholder="Search team or owner..."
                        wire:model.live.debounce.300ms="search"
                        class="w-full text-xs rounded-lg bg-gray-800 border-gray-700 text-white placeholder-gray-400 focus:border-amber-500 focus:ring-amber-500"
                    />
                </div>
            </div>

            {{-- Public Standings Table --}}
            <div class="bg-gray-900/90 rounded-2xl border border-gray-800 overflow-hidden shadow-xl">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs sm:text-sm">
                        <thead>
                            <tr class="bg-gray-800/80 border-b border-gray-800 text-gray-400 uppercase text-[11px] font-bold tracking-wider">
                                <th class="py-3 px-4 text-center w-16">Rank</th>
                                <th class="py-3 px-4">Entry / Team</th>
                                <th class="py-3 px-4">Owner</th>
                                <th class="py-3 px-3 text-center">Cat</th>
                                <th class="py-3 px-3 text-center">Fights</th>
                                <th class="py-3 px-3 text-center text-emerald-400 font-bold">W</th>
                                <th class="py-3 px-3 text-center text-amber-400 font-bold">D</th>
                                <th class="py-3 px-3 text-center text-gray-500">L</th>
                                <th class="py-3 px-4 text-center text-amber-400 font-black">Score</th>
                                <th class="py-3 px-3 text-center font-mono">Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-800/60">
                            @forelse($this->standings as $row)
                                <tr class="hover:bg-gray-800/40 transition">
                                    <td class="py-3 px-4 text-center">
                                        @php
                                            $rankClass = match((int) $row['rank']) {
                                                1 => 'bg-amber-400 text-slate-950 font-black',
                                                2 => 'bg-slate-300 text-slate-900 font-bold',
                                                3 => 'bg-amber-700 text-white font-bold',
                                                default => 'bg-gray-800 text-gray-300 font-semibold',
                                            };
                                        @endphp
                                        <span class="inline-flex items-center justify-center min-w-[28px] h-7 px-1.5 rounded-full text-xs {{ $rankClass }}">
                                            {{ $row['rank'] }}{{ $row['is_tied'] ? '=' : '' }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 font-bold text-white">
                                        {{ $row['entry_name'] }}
                                    </td>
                                    <td class="py-3 px-4 text-gray-300">
                                        {{ $row['owner'] }}
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-gray-800 text-gray-300">
                                            {{ $row['category'] ?: 'COCK' }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-3 text-center font-semibold text-gray-300">
                                        {{ $row['fights_count'] }}
                                    </td>
                                    <td class="py-3 px-3 text-center font-bold text-emerald-400">
                                        {{ $row['wins'] }}
                                    </td>
                                    <td class="py-3 px-3 text-center font-bold text-amber-400">
                                        {{ $row['draws'] }}
                                    </td>
                                    <td class="py-3 px-3 text-center text-gray-500">
                                        {{ $row['losses'] }}
                                    </td>
                                    <td class="py-3 px-4 text-center font-black text-base text-amber-400">
                                        {{ number_format($row['points'], 1) }}
                                    </td>
                                    <td class="py-3 px-3 text-center font-mono text-gray-400 text-xs">
                                        @if($row['total_duration_seconds'] > 0)
                                            {{ floor($row['total_duration_seconds'] / 60) }}m {{ $row['total_duration_seconds'] % 60 }}s
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="p-8 text-center text-xs text-gray-500">
                                        No entries or confirmed points recorded yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @else
        <div class="min-h-[60vh] flex flex-col items-center justify-center p-8 text-center">
            <x-ts-icon icon="no-symbol" class="w-16 h-16 text-gray-700 mb-4" />
            <h2 class="text-2xl font-black text-white">Results Not Available</h2>
            <p class="text-sm text-gray-400 mt-2 max-w-md">
                This derby is either private or has not yet been authorized for public release by event officials.
            </p>
            <div class="mt-6 flex items-center gap-3">
                <a href="{{ url('/') }}" class="px-4 py-2 rounded-xl bg-gray-800 hover:bg-gray-700 text-xs font-bold text-white transition">
                    &larr; Back to Home
                </a>
                <a href="{{ route('login') }}" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-xs font-bold text-slate-950 transition">
                    Staff Login
                </a>
            </div>
        </div>
    @endif
</div>
