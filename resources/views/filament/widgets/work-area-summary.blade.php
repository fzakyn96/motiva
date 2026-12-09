<x-filament-widgets::widget>
    @php
        $summary = $this->getSummaryData();
        $isByArea = $summary['mode'] === 'by_area';
        $isSupervisorOnly = (bool) ($summary['isSupervisorOnly'] ?? false);
        $totals = $summary['totals'];
        $tripRows = $isByArea ? $summary['rows'] : ($summary['tripRows'] ?? []);
        $overtimeRows = $isByArea ? $summary['rows'] : ($summary['overtimeRows'] ?? []);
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
        .was-kpi-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.875rem;
            margin-bottom: 1.125rem;
        }
        @media (min-width: 768px) {
            .was-kpi-grid.cols-3 {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }
        .was-kpi-card {
            border-radius: 0.75rem;
            border: 1px solid #e5e7eb;
            background-color: rgba(249, 250, 251, 0.85);
            padding: 0.875rem 1rem;
        }
        .dark .was-kpi-card {
            border-color: rgba(255, 255, 255, 0.1);
            background-color: rgba(255, 255, 255, 0.04);
        }
        .was-kpi-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }
        .was-kpi-value {
            margin-top: 0.5rem;
            font-size: 1.125rem;
            font-weight: 700;
            line-height: 1.3;
        }
    </style>

    <div class="space-y-6">
        {{-- SECTION 1: REKAPITULASI PERJALANAN DINAS --}}
        <x-filament::section
            icon="heroicon-o-briefcase"
            icon-color="info"
        >
            <x-slot name="heading">
                {{ $isByArea
                    ? 'Rekapitulasi Perjalanan Dinas Semua Area Kerja'
                    : 'Rekapitulasi Perjalanan Dinas — ' . $summary['areaLabel'] }}
            </x-slot>

            <x-slot name="description">
                Ringkasan realisasi Biaya SPPD, Rekap Perjalanan Dinas, dan Rekap Tiket &amp; Akomodasi.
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

            {{-- Ringkasan 3 Pilar Biaya Perjalanan Dinas --}}
            <div class="was-kpi-grid {{ $isSupervisorOnly ? '' : 'cols-3' }}">
                <div class="was-kpi-card">
                    <div class="was-kpi-head">
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Realisasi Biaya SPPD</span>
                        <x-filament::badge color="info" size="sm">{{ $totals['sppd_approved'] }} / {{ $totals['sppd_total'] }} SPPD</x-filament::badge>
                    </div>
                    <div class="was-kpi-value text-gray-950 dark:text-white">
                        Rp {{ number_format($totals['sppd_cost'], 0, ',', '.') }}
                    </div>
                </div>

                @if (! $isSupervisorOnly)
                    <div class="was-kpi-card">
                        <div class="was-kpi-head">
                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Rekap Perjalanan Dinas</span>
                            <x-filament::badge color="success" size="sm">{{ $totals['travel_recap_count'] }} dokumen</x-filament::badge>
                        </div>
                        <div class="was-kpi-value text-success-600 dark:text-success-400">
                            Rp {{ number_format($totals['travel_recap_total'], 0, ',', '.') }}
                        </div>
                    </div>

                    <div class="was-kpi-card">
                        <div class="was-kpi-head">
                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Rekap Tiket &amp; Akomodasi</span>
                            <x-filament::badge color="primary" size="sm">{{ $totals['transport_recap_count'] }} dokumen</x-filament::badge>
                        </div>
                        <div class="was-kpi-value text-primary-600 dark:text-primary-400">
                            Rp {{ number_format($totals['transport_recap_total'], 0, ',', '.') }}
                        </div>
                    </div>
                @endif
            </div>

            {{-- Tampilan Desktop (Tabel) --}}
            <div class="hidden md:block fi-ta-content relative divide-y divide-gray-200 overflow-x-auto rounded-xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
                <table class="fi-ta-table w-full table-auto divide-y divide-gray-200 text-start dark:divide-white/5">
                    <thead class="divide-y divide-gray-200 dark:divide-white/5">
                        <tr class="bg-gray-50 dark:bg-white/5">
                            @if ($isByArea)
                                <th class="fi-ta-header-cell px-3 py-3 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Area Kerja</th>
                                <th class="fi-ta-header-cell px-3 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">SPPD (Disetujui / Total)</th>
                                <th class="fi-ta-header-cell px-3 py-3 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Realisasi Biaya SPPD</th>
                                <th class="fi-ta-header-cell px-3 py-3 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Rekap Perjalanan Dinas</th>
                                <th class="fi-ta-header-cell px-3 py-3 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Rekap Tiket &amp; Akomodasi</th>
                            @else
                                <th class="fi-ta-header-cell px-3 py-3 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Pegawai</th>
                                <th class="fi-ta-header-cell px-3 py-3 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Jabatan</th>
                                <th class="fi-ta-header-cell px-3 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">SPPD (Disetujui / Total)</th>
                                <th class="fi-ta-header-cell px-3 py-3 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Realisasi Biaya SPPD</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 whitespace-nowrap dark:divide-white/5">
                        @forelse ($tripRows as $row)
                            <tr class="fi-ta-row transition duration-75 hover:bg-gray-50 dark:hover:bg-white/5">
                                @if ($isByArea)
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
                                    <td class="fi-ta-cell px-3 py-3 text-end text-sm font-medium text-gray-900 dark:text-gray-100">
                                        Rp {{ number_format($row['sppd_cost'], 0, ',', '.') }}
                                    </td>
                                    <td class="fi-ta-cell px-3 py-3 text-end text-sm">
                                        <div class="font-semibold text-success-600 dark:text-success-400">
                                            Rp {{ number_format($row['travel_recap_total'], 0, ',', '.') }}
                                        </div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $row['travel_recap_count'] }} dokumen</div>
                                    </td>
                                    <td class="fi-ta-cell px-3 py-3 text-end text-sm">
                                        <div class="font-semibold text-primary-600 dark:text-primary-400">
                                            Rp {{ number_format($row['transport_recap_total'], 0, ',', '.') }}
                                        </div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $row['transport_recap_count'] }} dokumen</div>
                                    </td>
                                @else
                                    <td class="fi-ta-cell px-3 py-3 text-sm font-semibold text-gray-950 dark:text-white">
                                        <div class="flex items-center gap-2">
                                            <span>{{ $row['name'] }}</span>
                                            @if (! empty($row['nip']))
                                                <x-filament::badge color="gray" size="sm">{{ $row['nip'] }}</x-filament::badge>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="fi-ta-cell px-3 py-3 text-sm text-gray-600 dark:text-gray-400">{{ $row['position'] }}</td>
                                    <td class="fi-ta-cell px-3 py-3 text-center text-sm">
                                        <x-filament::badge :color="$row['sppd_approved'] > 0 ? 'info' : 'gray'" size="sm">
                                            {{ $row['sppd_approved'] }} / {{ $row['sppd_total'] }}
                                        </x-filament::badge>
                                    </td>
                                    <td class="fi-ta-cell px-3 py-3 text-end text-sm font-semibold text-gray-950 dark:text-white">
                                        Rp {{ number_format($row['sppd_cost'], 0, ',', '.') }}
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isByArea ? 5 : 4 }}" class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Belum ada data perjalanan dinas pada periode ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="was-tfoot">
                        <tr>
                            @if ($isByArea)
                                <td class="px-3 py-3 text-sm font-bold text-gray-950 dark:text-white">Grand Total</td>
                                <td class="px-3 py-3 text-center text-sm font-bold text-gray-950 dark:text-white">{{ $totals['sppd_approved'] }} / {{ $totals['sppd_total'] }}</td>
                                <td class="px-3 py-3 text-end text-sm font-bold text-gray-950 dark:text-white">Rp {{ number_format($totals['sppd_cost'], 0, ',', '.') }}</td>
                                <td class="px-3 py-3 text-end text-sm font-bold text-success-600 dark:text-success-400">
                                    Rp {{ number_format($totals['travel_recap_total'], 0, ',', '.') }}
                                    <span class="block text-xs font-normal text-gray-500 dark:text-gray-400">{{ $totals['travel_recap_count'] }} dokumen</span>
                                </td>
                                <td class="px-3 py-3 text-end text-sm font-bold text-primary-600 dark:text-primary-400">
                                    Rp {{ number_format($totals['transport_recap_total'], 0, ',', '.') }}
                                    <span class="block text-xs font-normal text-gray-500 dark:text-gray-400">{{ $totals['transport_recap_count'] }} dokumen</span>
                                </td>
                            @else
                                <td colspan="2" class="px-3 py-3 text-sm font-bold text-gray-950 dark:text-white">Total {{ $summary['areaLabel'] }}</td>
                                <td class="px-3 py-3 text-center text-sm font-bold text-gray-950 dark:text-white">{{ $totals['sppd_approved'] }} / {{ $totals['sppd_total'] }}</td>
                                <td class="px-3 py-3 text-end text-sm font-bold text-gray-950 dark:text-white">Rp {{ number_format($totals['sppd_cost'], 0, ',', '.') }}</td>
                            @endif
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Tampilan Mobile (Kartu Responsif) --}}
            <div class="md:hidden space-y-3">
                @forelse ($tripRows as $row)
                    <div class="rounded-xl border border-gray-200 bg-white p-3.5 space-y-2.5 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-sm font-bold text-gray-950 dark:text-white">{{ $row['name'] }}</div>
                                <div class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ $isByArea ? $row['code'] : ($row['position'] . (! empty($row['nip']) ? ' • ' . $row['nip'] : '')) }}
                                </div>
                            </div>
                            <x-filament::badge :color="$row['sppd_approved'] > 0 ? 'info' : 'gray'" size="sm">
                                SPPD {{ $row['sppd_approved'] }}/{{ $row['sppd_total'] }}
                            </x-filament::badge>
                        </div>
                        <div class="grid grid-cols-1 gap-1.5 border-t border-gray-100 pt-2 text-xs dark:border-white/10">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-500 dark:text-gray-400">Realisasi Biaya SPPD</span>
                                <span class="font-semibold text-gray-950 dark:text-white">Rp {{ number_format($row['sppd_cost'], 0, ',', '.') }}</span>
                            </div>
                            @if ($isByArea)
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500 dark:text-gray-400">Rekap Perjalanan Dinas ({{ $row['travel_recap_count'] }} dok)</span>
                                    <span class="font-semibold text-success-600 dark:text-success-400">Rp {{ number_format($row['travel_recap_total'], 0, ',', '.') }}</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500 dark:text-gray-400">Rekap Tiket &amp; Akomodasi ({{ $row['transport_recap_count'] }} dok)</span>
                                    <span class="font-semibold text-primary-600 dark:text-primary-400">Rp {{ number_format($row['transport_recap_total'], 0, ',', '.') }}</span>
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">
                        Belum ada data perjalanan dinas pada periode ini.
                    </div>
                @endforelse
            </div>
        </x-filament::section>

        {{-- SECTION 2: REKAPITULASI LEMBUR (SPKL) --}}
        <x-filament::section
            icon="heroicon-o-clock"
            icon-color="warning"
        >
            <x-slot name="heading">
                {{ $isByArea
                    ? 'Rekapitulasi Lembur (SPKL) Semua Area Kerja'
                    : 'Rekapitulasi Lembur (SPKL) — ' . $summary['areaLabel'] }}
            </x-slot>

            <x-slot name="description">
                Ringkasan jumlah SPKL selesai, total jam lembur, dan realisasi nilai lembur.
            </x-slot>

            <x-slot name="headerEnd">
                <div class="flex flex-wrap items-center gap-2">
                    <x-filament::badge color="warning" size="sm" icon="heroicon-m-clock">
                        {{ number_format($totals['ot_hours'], 1) }} jam
                    </x-filament::badge>
                    <x-filament::badge color="primary" size="sm" icon="heroicon-m-banknotes">
                        Rp {{ number_format($totals['ot_pay'], 0, ',', '.') }}
                    </x-filament::badge>
                </div>
            </x-slot>

            {{-- Tampilan Desktop (Tabel) --}}
            <div class="hidden md:block fi-ta-content relative divide-y divide-gray-200 overflow-x-auto rounded-xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
                <table class="fi-ta-table w-full table-auto divide-y divide-gray-200 text-start dark:divide-white/5">
                    <thead class="divide-y divide-gray-200 dark:divide-white/5">
                        <tr class="bg-gray-50 dark:bg-white/5">
                            @if ($isByArea)
                                <th class="fi-ta-header-cell px-3 py-3 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Area Kerja</th>
                            @else
                                <th class="fi-ta-header-cell px-3 py-3 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Pegawai</th>
                                <th class="fi-ta-header-cell px-3 py-3 text-start text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Jabatan</th>
                            @endif
                            <th class="fi-ta-header-cell px-3 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">SPKL (Selesai / Total)</th>
                            <th class="fi-ta-header-cell px-3 py-3 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Jam Lembur</th>
                            <th class="fi-ta-header-cell px-3 py-3 text-end text-xs font-semibold uppercase tracking-wider text-gray-600 dark:text-gray-300">Nilai Lembur</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 whitespace-nowrap dark:divide-white/5">
                        @forelse ($overtimeRows as $row)
                            <tr class="fi-ta-row transition duration-75 hover:bg-gray-50 dark:hover:bg-white/5">
                                @if ($isByArea)
                                    <td class="fi-ta-cell px-3 py-3 text-sm font-semibold text-gray-950 dark:text-white">
                                        <div class="flex items-center gap-2">
                                            <span>{{ $row['name'] }}</span>
                                            <x-filament::badge color="gray" size="sm">{{ $row['code'] }}</x-filament::badge>
                                        </div>
                                    </td>
                                @else
                                    <td class="fi-ta-cell px-3 py-3 text-sm font-semibold text-gray-950 dark:text-white">
                                        <div class="flex items-center gap-2">
                                            <span>{{ $row['name'] }}</span>
                                            @if (! empty($row['nip']))
                                                <x-filament::badge color="gray" size="sm">{{ $row['nip'] }}</x-filament::badge>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="fi-ta-cell px-3 py-3 text-sm text-gray-600 dark:text-gray-400">{{ $row['position'] }}</td>
                                @endif
                                <td class="fi-ta-cell px-3 py-3 text-center text-sm">
                                    <x-filament::badge :color="$row['ot_approved'] > 0 ? 'warning' : 'gray'" size="sm">
                                        {{ $row['ot_approved'] }} / {{ $row['ot_total'] }}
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
                                <td colspan="{{ $isByArea ? 4 : 5 }}" class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Belum ada data lembur pada periode ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="was-tfoot">
                        <tr>
                            <td colspan="{{ $isByArea ? 1 : 2 }}" class="px-3 py-3 text-sm font-bold text-gray-950 dark:text-white">
                                {{ $isByArea ? 'Grand Total' : 'Total ' . $summary['areaLabel'] }}
                            </td>
                            <td class="px-3 py-3 text-center text-sm font-bold text-gray-950 dark:text-white">{{ $totals['ot_approved'] }} / {{ $totals['ot_total'] }}</td>
                            <td class="px-3 py-3 text-end text-sm font-bold text-gray-950 dark:text-white">{{ number_format($totals['ot_hours'], 1) }} jam</td>
                            <td class="px-3 py-3 text-end text-sm font-bold text-primary-600 dark:text-primary-400">Rp {{ number_format($totals['ot_pay'], 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Tampilan Mobile (Kartu Responsif) --}}
            <div class="md:hidden space-y-3">
                @forelse ($overtimeRows as $row)
                    <div class="rounded-xl border border-gray-200 bg-white p-3.5 space-y-2.5 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-sm font-bold text-gray-950 dark:text-white">{{ $row['name'] }}</div>
                                <div class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ $isByArea ? $row['code'] : ($row['position'] . (! empty($row['nip']) ? ' • ' . $row['nip'] : '')) }}
                                </div>
                            </div>
                            <x-filament::badge :color="$row['ot_approved'] > 0 ? 'warning' : 'gray'" size="sm">
                                SPKL {{ $row['ot_approved'] }}/{{ $row['ot_total'] }}
                            </x-filament::badge>
                        </div>
                        <div class="grid grid-cols-2 gap-2 border-t border-gray-100 pt-2 text-xs dark:border-white/10">
                            <div>
                                <div class="text-gray-500 dark:text-gray-400">Jam Lembur</div>
                                <div class="font-semibold text-gray-950 dark:text-white">{{ number_format($row['ot_hours'], 1) }} jam</div>
                            </div>
                            <div class="text-end">
                                <div class="text-gray-500 dark:text-gray-400">Nilai Lembur</div>
                                <div class="font-semibold text-primary-600 dark:text-primary-400">Rp {{ number_format($row['ot_pay'], 0, ',', '.') }}</div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">
                        Belum ada data lembur pada periode ini.
                    </div>
                @endforelse
            </div>
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
