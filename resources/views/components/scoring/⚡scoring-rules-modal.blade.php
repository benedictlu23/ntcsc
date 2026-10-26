<?php

use App\Models\Derby\Derby;
use App\Models\Scoring\DerbyScoringRule;
use App\Services\Scoring\DerbyScoringService;
use Livewire\Attributes\On;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

new class extends Component
{
    use Interactions;

    public bool $showModal = false;

    public ?int $derbyId = null;

    public ?string $derbyTitle = null;

    public float $win_points = 1.00;

    public float $draw_points = 0.50;

    public float $loss_points = 0.00;

    public float $no_contest_points = 0.00;

    public string $tie_breaker_rule = 'CO_CHAMPIONS';

    public bool $is_published = false;

    #[On('open-scoring-rules-modal')]
    public function openModal(int $derbyId): void
    {
        $this->derbyId = $derbyId;
        $derby = Derby::findOrFail($derbyId);
        $this->derbyTitle = $derby->title;

        $service = app(DerbyScoringService::class);
        $rules = $service->getOrCreateRules($derbyId, auth()->id());

        $this->win_points = (float) $rules->win_points;
        $this->draw_points = (float) $rules->draw_points;
        $this->loss_points = (float) $rules->loss_points;
        $this->no_contest_points = (float) $rules->no_contest_points;
        $this->tie_breaker_rule = $rules->tie_breaker_rule;
        $this->is_published = (bool) $rules->is_published;

        $this->showModal = true;
    }

    public function save(DerbyScoringService $service): void
    {
        $this->validate([
            'win_points' => 'required|numeric|min:0|max:99',
            'draw_points' => 'required|numeric|min:0|max:99',
            'loss_points' => 'required|numeric|min:0|max:99',
            'no_contest_points' => 'required|numeric|min:0|max:99',
            'tie_breaker_rule' => 'required|string|in:CO_CHAMPIONS,TOTAL_WINS_FIRST,FASTEST_KILL,HEAD_TO_HEAD',
            'is_published' => 'boolean',
        ]);

        try {
            $service->updateRules($this->derbyId, [
                'win_points' => $this->win_points,
                'draw_points' => $this->draw_points,
                'loss_points' => $this->loss_points,
                'no_contest_points' => $this->no_contest_points,
                'tie_breaker_rule' => $this->tie_breaker_rule,
                'is_published' => $this->is_published,
            ], auth()->id());

            $this->toast()->success(
                'Scoring Rules Updated',
                'Scoring rules and publication settings have been saved successfully.'
            )->send();

            $this->dispatch('scoring-rules-updated', derbyId: $this->derbyId);
            $this->showModal = false;
        } catch (\Throwable $e) {
            $this->toast()->error('Error', 'Failed to save rules: ' . $e->getMessage())->send();
        }
    }
}; ?>

<div>
    <x-ts-modal wire="showModal" :title="'Derby Scoring Rules & Publication' . ($derbyTitle ? ' — ' . $derbyTitle : '')" size="2xl" center>
        <div class="space-y-4">
            <div class="p-3 bg-blue-50 dark:bg-blue-950/40 rounded-lg border border-blue-200 dark:border-blue-900/60 text-xs text-blue-800 dark:text-blue-300">
                <span class="font-semibold">Philippine Derby Scoring Standards:</span> Default values are preset to 1.0 point for Win, 0.5 points for Draw (Tabla), and 0 points for Loss or No Contest. Modifying points takes immediate effect on official standings.
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <x-ts-input
                        label="Win Points *"
                        type="number"
                        step="0.25"
                        min="0"
                        wire:model="win_points"
                        hint="Default: 1.00 (Panalo)"
                    />
                </div>
                <div>
                    <x-ts-input
                        label="Draw Points *"
                        type="number"
                        step="0.25"
                        min="0"
                        wire:model="draw_points"
                        hint="Default: 0.50 (Tabla)"
                    />
                </div>
                <div>
                    <x-ts-input
                        label="Loss Points *"
                        type="number"
                        step="0.25"
                        min="0"
                        wire:model="loss_points"
                        hint="Default: 0.00 (Talo)"
                    />
                </div>
                <div>
                    <x-ts-input
                        label="No Contest *"
                        type="number"
                        step="0.25"
                        min="0"
                        wire:model="no_contest_points"
                        hint="Default: 0.00 (Walang Laban)"
                    />
                </div>
            </div>

            <div>
                <x-ts-select.styled
                    label="Tournament Tie-Breaker Rule *"
                    wire:model="tie_breaker_rule"
                    :options="[
                        ['label' => 'Co-Champions / Shared Rank (Standard PH Derby Rule)', 'value' => 'CO_CHAMPIONS'],
                        ['label' => 'Total Wins First (Then Least Losses)', 'value' => 'TOTAL_WINS_FIRST'],
                        ['label' => 'Fastest Kill Time (Cumulative Seconds Won)', 'value' => 'FASTEST_KILL'],
                        ['label' => 'Head-to-Head Result (Direct Match Winner)', 'value' => 'HEAD_TO_HEAD'],
                    ]"
                    select="label:label|value:value"
                />
            </div>

            <div class="pt-2 border-t border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between p-3 bg-gray-50 dark:bg-gray-800/60 rounded-lg">
                    <div>
                        <div class="text-sm font-semibold text-gray-900 dark:text-gray-100">Publish Derby to Public Landing Page & Arena</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">When enabled, anonymous visitors can view published results, live matches, and standings.</div>
                    </div>
                    <div>
                        <x-ts-toggle wire:model="is_published" />
                    </div>
                </div>
            </div>
        </div>

        <x-slot:footer>
            <div class="flex items-center justify-end gap-2 w-full">
                <x-ts-button flat sm wire:click="$set('showModal', false)">Cancel</x-ts-button>
                <x-ts-button sm wire:click="save">Save Scoring Rules</x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-modal>
</div>
