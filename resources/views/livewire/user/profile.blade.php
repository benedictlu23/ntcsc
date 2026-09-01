<div @updated="$dispatch('name-updated', { name: $event.detail.name })">
    <x-ts-card :header="__('Edit Your Profile')">
        <form id="update-profile" wire:submit="save">
            <div class="space-y-4 sm:space-y-6">
                <div>
                    <x-ts-input label="{{ __('Name') }} *" wire:model="user.name" required />
                </div>
                <div>
                    <x-ts-input label="{{ __('Email') }} *" value="{{ $user->email }}" disabled />
                </div>
                <div>
                    <x-ts-password :label="__('Password')"
                                :hint="__('The password will only be updated if you set the value of this field')"
                                wire:model="password"
                                rules
                                generator
                                x-on:generate="$wire.set('password_confirmation', $event.detail.password)" />
                </div>
                <div>
                    <x-ts-password :label="__('Confirm password')" wire:model="password_confirmation" rules />
                </div>
            </div>
        </form>
        <x-slot:footer>
            <div class="flex justify-end w-full sm:w-auto">
                <x-ts-button type="submit" form="update-profile" class="w-full sm:w-auto">
                    @lang('Save')
                </x-ts-button>
            </div>
        </x-slot:footer>
    </x-ts-card>
</div>
