<div>
    <x-ts-card>
        <div class="mb-3">
            <livewire:users.create @created="$refresh" />
        </div>

        <div class="table-responsive-wrapper">
            <x-ts-table :$headers :$sort :rows="$this->rows" paginate simple-pagination filter loading :quantity="[2, 5, 15, 25]">
                @interact('column_created_at', $row)
                    <span class="whitespace-nowrap text-xs sm:text-sm text-gray-600 dark:text-gray-400">
                        {{ $row->created_at->diffForHumans() }}
                    </span>
                @endinteract

                @interact('column_action', $row)
                    <div class="flex items-center gap-1.5 whitespace-nowrap">
                        <x-ts-button sm icon="pencil" wire:click="$dispatch('load::user', { 'user' : '{{ $row->id }}'})" />
                        <livewire:users.delete :user="$row" :key="uniqid('', true)" @deleted="$refresh" />
                    </div>
                @endinteract
            </x-ts-table>
        </div>
    </x-ts-card>

    <livewire:users.update @updated="$refresh" />
</div>
