<x-filament-panels::page>
    <div x-data="{ mainTab: 'settings' }" class="space-y-6">
        <div class="flex flex-wrap gap-2 border-b border-gray-200 dark:border-gray-700 pb-3">
            <button
                type="button"
                @click="mainTab = 'settings'"
                :class="mainTab === 'settings'
                    ? 'bg-primary-600 text-white shadow-sm'
                    : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700'"
                class="px-4 py-2 rounded-lg text-sm font-semibold transition"
            >
                Pengaturan SPPD, Fee &amp; Lembur
            </button>
            <button
                type="button"
                @click="mainTab = 'holidays'"
                :class="mainTab === 'holidays'
                    ? 'bg-primary-600 text-white shadow-sm'
                    : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700'"
                class="px-4 py-2 rounded-lg text-sm font-semibold transition"
            >
                Master Hari Libur Nasional (Google Calendar)
            </button>
        </div>

        <div x-show="mainTab === 'settings'">
            <form wire:submit="save" class="space-y-6">
                {{ $this->form }}

                <div class="flex justify-end">
                    <x-filament::button type="submit" icon="heroicon-o-check" size="lg">
                        Simpan Semua Pengaturan
                    </x-filament::button>
                </div>
            </form>
        </div>

        <div x-show="mainTab === 'holidays'" x-cloak>
            @livewire(\App\Livewire\NationalHolidayManager::class)
        </div>
    </div>
</x-filament-panels::page>
