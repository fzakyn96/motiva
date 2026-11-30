<x-filament-widgets::widget>
    @php
        $summary = $this->getSummaryData();
    @endphp

    <style>
        .was-tfoot {
            border-top: 2px solid #e5e7eb;
            background-color: #f9fafb;
        }
        .dark .was-tfoot {
            border-top-color: rgba(255, 255, 255, 0.14);
            background-color: rgba(255, 255, 255, 0.04);
        }
    </style>

    <x-filament::section
        icon="heroicon-o-building-office-2"
        icon-color="info"
    >
        <x-slot name="heading">
            {{ $summary['mode'] === 'by_area'
                ? 'Rekapitulasi Perjalanan Dinas & Lembur Semua Area Kerja (PKJ)'
                : 'Monitoring Perjalanan Dinas & Lembur Pegawai — ' . $summary['areaLabel'] }}
        </x-slot>

        <x-slot name="headerEnd">
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::badge color="info" size="sm" icon="heroicon-m-map-pin">
                    {{ $summary['areaLabel'] }}
                </x-filament::badge>
                <x-filament::badge color="primary" size="sm" icon="heroicon-m-calendar">
                    {{ $summary['periodLabel'] }}
                </x-filament::badge>
            </div>
        </x-slot>

        <div class="fi-ta-content relative divide-y divide-gray-200 overflow-x-auto rounded-xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
            @if ($summary['mode'] === 'by_area')
                <table class="fi-ta-table w-full table-auto divide-y divide-gray-200 text-start dark:divide-white/5">
                    <thead class="divide-y divide-gray-200 dark:divide-white/5">
                        <tr class="bg-gray-50 dark:bg-white/5">
                            <th class="fi-ta-header-cell px-3 py-3.5 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Area Kerja
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-center text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                SPPD (Disetujui / Total)
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Biaya SPPD
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-center text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                SPKL (Selesai / Total)
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Jam Lembur
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Nilai Lembur
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Total Dinas + Lembur
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 whitespace-nowrap dark:divide-white/5">
                        @forelse ($summary['rows'] as $row)
                            <tr class="fi-ta-row transition duration-75 hover:bg-gray-50 dark:hover:bg-white/5">
                                <td class="fi-ta-cell px-3 py-3 text-sm font-semibold text-gray-950 dark:text-white">
                                    <div class="flex items-center gap-2">
                                        <span>{{ $row['name'] }}</span>
                                        <x-filament::badge color="gray" size="sm">{{ $row['code'] }}</x-filament::badge>
                                    </div>
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-center text-sm">
                                    <x-filament::badge :color="$row['sppd_approved'] > 0 ? 'info' : 'gray'" size="sm">
                                        {{ $row['sppd_approved'] }} / {{ $row['sppd_total'] }}
                                    </x-filament::badge>
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-end text-sm text-gray-700 dark:text-gray-200">
                                    Rp {{ number_format($row['sppd_cost'], 0, ',', '.') }}
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-center text-sm">
                                    <x-filament::badge :color="$row['ot_approved'] > 0 ? 'warning' : 'gray'" size="sm">
                                        {{ $row['ot_approved'] }} / {{ $row['ot_total'] }}
                                    </x-filament::badge>
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-end text-sm text-gray-700 dark:text-gray-200">
                                    {{ number_format($row['ot_hours'], 1) }} jam
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-end text-sm text-gray-700 dark:text-gray-200">
                                    Rp {{ number_format($row['ot_pay'], 0, ',', '.') }}
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-end text-sm font-bold text-primary-600 dark:text-primary-400">
                                    Rp {{ number_format($row['combined'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Belum ada data Area Kerja.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="was-tfoot">
                        <tr>
                            <td class="px-3 py-3 text-sm font-bold text-gray-950 dark:text-white">Grand Total</td>
                            <td class="px-3 py-3 text-center text-sm font-bold text-gray-950 dark:text-white">
                                {{ $summary['totals']['sppd_approved'] }} / {{ $summary['totals']['sppd_total'] }}
                            </td>
                            <td class="px-3 py-3 text-end text-sm font-bold text-gray-950 dark:text-white">
                                Rp {{ number_format($summary['totals']['sppd_cost'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-3 text-center text-sm font-bold text-gray-950 dark:text-white">
                                {{ $summary['totals']['ot_approved'] }} / {{ $summary['totals']['ot_total'] }}
                            </td>
                            <td class="px-3 py-3 text-end text-sm font-bold text-gray-950 dark:text-white">
                                {{ number_format($summary['totals']['ot_hours'], 1) }} jam
                            </td>
                            <td class="px-3 py-3 text-end text-sm font-bold text-gray-950 dark:text-white">
                                Rp {{ number_format($summary['totals']['ot_pay'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-3 text-end text-sm font-bold text-success-600 dark:text-success-400">
                                Rp {{ number_format($summary['totals']['sppd_cost'] + $summary['totals']['ot_pay'], 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            @else
                <table class="fi-ta-table w-full table-auto divide-y divide-gray-200 text-start dark:divide-white/5">
                    <thead class="divide-y divide-gray-200 dark:divide-white/5">
                        <tr class="bg-gray-50 dark:bg-white/5">
                            <th class="fi-ta-header-cell px-3 py-3.5 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Pegawai
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Jabatan
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-center text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                SPPD (Disetujui / Total)
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Biaya SPPD
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-center text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                SPKL Selesai
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Jam Lembur
                            </th>
                            <th class="fi-ta-header-cell px-3 py-3.5 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                Nilai Lembur
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 whitespace-nowrap dark:divide-white/5">
                        @forelse ($summary['rows'] as $row)
                            <tr class="fi-ta-row transition duration-75 hover:bg-gray-50 dark:hover:bg-white/5">
                                <td class="fi-ta-cell px-3 py-3 text-sm font-semibold text-gray-950 dark:text-white">
                                    <div class="flex items-center gap-2">
                                        <span>{{ $row['name'] }}</span>
                                        <x-filament::badge color="gray" size="sm">{{ $row['nip'] }}</x-filament::badge>
                                    </div>
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-sm text-gray-600 dark:text-gray-300">
                                    {{ $row['position'] }}
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-center text-sm">
                                    <x-filament::badge :color="$row['sppd_approved'] > 0 ? 'info' : 'gray'" size="sm">
                                        {{ $row['sppd_approved'] }} / {{ $row['sppd_total'] }}
                                    </x-filament::badge>
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-end text-sm text-gray-700 dark:text-gray-200">
                                    Rp {{ number_format($row['sppd_cost'], 0, ',', '.') }}
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-center text-sm">
                                    <x-filament::badge :color="$row['ot_approved'] > 0 ? 'warning' : 'gray'" size="sm">
                                        {{ $row['ot_approved'] }}
                                    </x-filament::badge>
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-end text-sm text-gray-700 dark:text-gray-200">
                                    {{ number_format($row['ot_hours'], 1) }} jam
                                </td>
                                <td class="fi-ta-cell px-3 py-3 text-end text-sm font-semibold text-primary-600 dark:text-primary-400">
                                    Rp {{ number_format($row['ot_pay'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Belum ada aktivitas SPPD atau Lembur pada periode ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (! empty($summary['rows']))
                        <tfoot class="was-tfoot">
                            <tr>
                                <td colspan="2" class="px-3 py-3 text-sm font-bold text-gray-950 dark:text-white">
                                    Total {{ $summary['areaLabel'] }}
                                </td>
                                <td class="px-3 py-3 text-center text-sm font-bold text-gray-950 dark:text-white">
                                    {{ $summary['totals']['sppd_approved'] }} / {{ $summary['totals']['sppd_total'] }}
                                </td>
                                <td class="px-3 py-3 text-end text-sm font-bold text-gray-950 dark:text-white">
                                    Rp {{ number_format($summary['totals']['sppd_cost'], 0, ',', '.') }}
                                </td>
                                <td class="px-3 py-3 text-center text-sm font-bold text-gray-950 dark:text-white">
                                    {{ $summary['totals']['ot_approved'] }}
                                </td>
                                <td class="px-3 py-3 text-end text-sm font-bold text-gray-950 dark:text-white">
                                    {{ number_format($summary['totals']['ot_hours'], 1) }} jam
                                </td>
                                <td class="px-3 py-3 text-end text-sm font-bold text-success-600 dark:text-success-400">
                                    Rp {{ number_format($summary['totals']['ot_pay'], 0, ',', '.') }}
                                </td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
