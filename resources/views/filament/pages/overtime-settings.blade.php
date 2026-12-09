<x-filament-panels::page>
    <div x-data="{ tab: 'settings' }" class="space-y-6">
        <x-filament::tabs>
            <x-filament::tabs.item
                alpine-active="tab === 'settings'"
                x-on:click="tab = 'settings'"
                icon="heroicon-o-cog-6-tooth"
            >
                Pengaturan Lembur &amp; PP 35/2021
            </x-filament::tabs.item>

            <x-filament::tabs.item
                alpine-active="tab === 'holidays'"
                x-on:click="tab = 'holidays'"
                icon="heroicon-o-calendar-days"
            >
                Master Hari Libur Nasional (Google Calendar)
            </x-filament::tabs.item>
        </x-filament::tabs>

        <div x-show="tab === 'settings'">
            <form wire:submit="save" class="space-y-6">
                {{ $this->form }}

                <div class="flex justify-end">
                    <x-filament::button type="submit" icon="heroicon-o-check">
                        Simpan Pengaturan
                    </x-filament::button>
                </div>
            </form>
        </div>

        <div x-show="tab === 'holidays'" x-cloak>
            @livewire(\App\Livewire\NationalHolidayManager::class)
        </div>
    </div>
</x-filament-panels::page>
