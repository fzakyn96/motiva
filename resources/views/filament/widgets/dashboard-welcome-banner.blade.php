<x-filament-widgets::widget>
    @php
        $d = $this->getBannerData();
        /** @var \App\Models\User|null $user */
        $user = $d['user'];
        $employee = $d['employee'];
        $roles = $user ? $user->getRoleNames()->implode(', ') : 'Pengguna';

        $createActions = [];
        if (\App\Filament\Admin\Resources\MemoResource::canCreate()) {
            $createActions[] = [
                'label' => 'Buat Memo Dinas',
                'sub' => 'Pengajuan perjalanan dinas baru',
                'href' => \App\Filament\Admin\Resources\MemoResource::getUrl('create'),
                'icon' => 'heroicon-o-plus-circle',
                'tone' => 'amber',
            ];
        }
        if (\App\Filament\Admin\Resources\OvertimeOrderResource::canCreate()) {
            $createActions[] = [
                'label' => 'Buat Perintah Lembur (SPKL)',
                'sub' => 'Surat perintah kerja lembur',
                'href' => \App\Filament\Admin\Resources\OvertimeOrderResource::getUrl('create'),
                'icon' => 'heroicon-o-clock',
                'tone' => 'blue',
            ];
        }

        $approvalActions = [];
        if (\App\Filament\Admin\Resources\MemoApprovalResource::canViewAny()) {
            $approvalActions[] = [
                'label' => 'Persetujuan Memo',
                'count' => (int) $d['pendingMemo'],
                'href' => \App\Filament\Admin\Resources\MemoApprovalResource::getUrl('index'),
                'icon' => 'heroicon-o-document-check',
                'tone' => 'amber',
            ];
        }
        if (\App\Filament\Admin\Resources\SppdApprovalResource::canViewAny()) {
            $approvalActions[] = [
                'label' => 'Persetujuan SPPD',
                'count' => (int) $d['pendingSppd'],
                'href' => \App\Filament\Admin\Resources\SppdApprovalResource::getUrl('index'),
                'icon' => 'heroicon-o-clipboard-document-check',
                'tone' => 'blue',
            ];
        }
        if (\App\Filament\Admin\Resources\SppdCostApprovalResource::canViewAny()) {
            $approvalActions[] = [
                'label' => 'Persetujuan Biaya SPPD',
                'count' => (int) $d['pendingSppdCost'],
                'href' => \App\Filament\Admin\Resources\SppdCostApprovalResource::getUrl('index'),
                'icon' => 'heroicon-o-calculator',
                'tone' => 'rose',
            ];
        }
        if (\App\Filament\Admin\Resources\OvertimeApprovalResource::canViewAny()) {
            $approvalActions[] = [
                'label' => 'Persetujuan Lembur',
                'count' => (int) $d['pendingOvertime'],
                'href' => \App\Filament\Admin\Resources\OvertimeApprovalResource::getUrl('index'),
                'icon' => 'heroicon-o-clock',
                'tone' => 'indigo',
            ];
        }
        if (\App\Filament\Admin\Resources\TransportAccommodationApprovalResource::canViewAny() && ($d['isDivisionHead'] || $user?->hasAnyRole(['Superadmin', 'Admin', 'Manager']))) {
            $approvalActions[] = [
                'label' => 'Persetujuan Rekap Tiket',
                'count' => (int) $d['pendingTransportRecap'],
                'href' => \App\Filament\Admin\Resources\TransportAccommodationApprovalResource::getUrl('index'),
                'icon' => 'heroicon-o-ticket',
                'tone' => 'emerald',
            ];
        }
        if (\App\Filament\Admin\Resources\OfficialTravelApprovalResource::canViewAny() && ($d['isDivisionHead'] || $user?->hasAnyRole(['Superadmin', 'Admin', 'Manager']))) {
            $approvalActions[] = [
                'label' => 'Persetujuan Rekap Dinas',
                'count' => (int) $d['pendingTravelRecap'],
                'href' => \App\Filament\Admin\Resources\OfficialTravelApprovalResource::getUrl('index'),
                'icon' => 'heroicon-o-document-chart-bar',
                'tone' => 'amber',
            ];
        }

        if (\App\Filament\Admin\Resources\OvertimeRecapApprovalResource::canViewAny() && ($d['isDivisionHead'] || $user?->hasAnyRole(['Superadmin', 'Admin', 'Manager']))) {
            $approvalActions[] = [
                'label' => 'Persetujuan Rekap Lembur',
                'count' => (int) ($d['pendingOvertimeRecap'] ?? 0),
                'href' => \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::getUrl('index'),
                'icon' => 'heroicon-o-calculator',
                'tone' => 'indigo',
            ];
        }

        $financeActions = [];
        if ($d['isHrOrAdmin'] && \App\Filament\Admin\Resources\SppdCostResource::canViewAny()) {
            $financeActions[] = [
                'label' => 'Hitung Biaya SPPD',
                'count' => (int) $d['uncalculatedSppdCost'],
                'href' => \App\Filament\Admin\Resources\SppdCostResource::getUrl('index'),
                'icon' => 'heroicon-o-calculator',
                'tone' => 'amber',
            ];
        }
        if ($d['isHrOrAdmin'] && \App\Filament\Admin\Resources\TransportAccommodationRecapResource::canViewAny()) {
            $financeActions[] = [
                'label' => 'Rekap Tiket & Akomodasi',
                'count' => null,
                'href' => \App\Filament\Admin\Resources\TransportAccommodationRecapResource::getUrl('index'),
                'icon' => 'heroicon-o-ticket',
                'tone' => 'blue',
            ];
        }
        if ($d['isHrOrAdmin'] && \App\Filament\Admin\Resources\OfficialTravelRecapResource::canViewAny()) {
            $financeActions[] = [
                'label' => 'Rekap Perjalanan Dinas',
                'count' => null,
                'href' => \App\Filament\Admin\Resources\OfficialTravelRecapResource::getUrl('index'),
                'icon' => 'heroicon-o-document-chart-bar',
                'tone' => 'emerald',
            ];
        }
        if (\App\Filament\Admin\Resources\OvertimeRecapResource::canViewAny() && $d['isHrOrAdmin']) {
            $financeActions[] = [
                'label' => 'Rekap Bulanan Lembur',
                'count' => null,
                'href' => \App\Filament\Admin\Resources\OvertimeRecapResource::getUrl('index'),
                'icon' => 'heroicon-o-calendar-days',
                'tone' => 'emerald',
            ];
        }

        $staffActions = [];
        if ($d['isStaff'] && \App\Filament\Admin\Resources\SppdResource::canViewAny()) {
            $staffActions[] = [
                'label' => 'SPPD Saya',
                'badge' => $d['draftSppdForStaff'] > 0 ? $d['draftSppdForStaff'] . ' Draf' : null,
                'href' => \App\Filament\Admin\Resources\SppdResource::getUrl('index'),
                'icon' => 'heroicon-o-paper-airplane',
                'tone' => $d['draftSppdForStaff'] > 0 ? 'amber' : 'blue',
            ];
        }
        if ($d['isStaff'] && \App\Filament\Admin\Resources\SppdCostResource::canViewAny()) {
            $staffActions[] = [
                'label' => 'Biaya SPPD Saya',
                'badge' => $d['pendingSppdCostForStaff'] > 0 ? $d['pendingSppdCostForStaff'] . ' Menunggu' : null,
                'href' => \App\Filament\Admin\Resources\SppdCostResource::getUrl('index'),
                'icon' => 'heroicon-o-banknotes',
                'tone' => $d['pendingSppdCostForStaff'] > 0 ? 'amber' : 'emerald',
            ];
        }
        if ($d['isStaff'] && \App\Filament\Admin\Resources\OvertimeOrderResource::canViewAny()) {
            $staffActions[] = [
                'label' => 'Lembur Saya (SPKL)',
                'badge' => $d['awaitingOvertimeReportForStaff'] > 0 ? $d['awaitingOvertimeReportForStaff'] . '' : null,
                'href' => \App\Filament\Admin\Resources\OvertimeOrderResource::getUrl('index'),
                'icon' => 'heroicon-o-clock',
                'tone' => $d['awaitingOvertimeReportForStaff'] > 0 ? 'amber' : 'indigo',
            ];
        }

    @endphp

    <style>
        .motiva-wb-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 1rem;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
            overflow: hidden;
        }
        .dark .motiva-wb-card {
            background: #18181b;
            border-color: rgba(255, 255, 255, 0.1);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.35);
        }
        .motiva-wb-hero {
            padding: 1.125rem 1.25rem;
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.09) 0%, rgba(59, 130, 246, 0.06) 55%, rgba(16, 185, 129, 0.05) 100%);
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            flex-direction: column;
            gap: 0.875rem;
        }
        .dark .motiva-wb-hero {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.12) 0%, rgba(59, 130, 246, 0.09) 60%, rgba(16, 185, 129, 0.07) 100%);
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }
        @media (min-width: 768px) {
            .motiva-wb-hero {
                padding: 1.25rem 1.5rem;
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
            }
        }
        .motiva-wb-hero-left {
            display: flex;
            align-items: flex-start;
            gap: 0.875rem;
            min-width: 0;
        }
        .motiva-wb-avatar {
            width: 2.75rem;
            height: 2.75rem;
            border-radius: 0.75rem;
            background: linear-gradient(135deg, #d97706, #f59e0b);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(217, 119, 6, 0.25);
        }
        .motiva-wb-title {
            font-size: 1.0625rem;
            font-weight: 700;
            line-height: 1.35;
            color: #111827;
            margin: 0;
        }
        .dark .motiva-wb-title {
            color: #f9fafb;
        }
        .motiva-wb-desc {
            font-size: 0.8125rem;
            line-height: 1.45;
            color: #4b5563;
            margin: 0.25rem 0 0;
        }
        .dark .motiva-wb-desc {
            color: #9ca3af;
        }
        .motiva-wb-badges {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.4rem;
            margin-top: 0.5rem;
        }
        .motiva-wb-hero-cta {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            width: 100%;
            flex-shrink: 0;
        }
        @media (min-width: 640px) {
            .motiva-wb-hero-cta {
                flex-direction: row;
                flex-wrap: wrap;
                align-items: center;
            }
        }
        @media (min-width: 768px) {
            .motiva-wb-hero-cta {
                width: auto;
                justify-content: flex-end;
                gap: 0.625rem;
            }
        }
        .motiva-wb-body {
            padding: 1rem 1.25rem 1.25rem;
            display: flex;
            flex-direction: column;
            gap: 1.125rem;
        }
        @media (min-width: 768px) {
            .motiva-wb-body {
                padding: 1.25rem 1.5rem 1.5rem;
                gap: 1.25rem;
            }
        }
        .motiva-wb-section-title {
            font-size: 0.6875rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #6b7280;
            margin: 0 0 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }
        .dark .motiva-wb-section-title {
            color: #9ca3af;
        }
        .motiva-wb-grid-primary {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.625rem;
        }
        @media (min-width: 640px) {
            .motiva-wb-grid-primary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .motiva-wb-grid-tiles {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .motiva-wb-grid-tiles > .motiva-wb-tile {
            flex: 1 1 100%;
            min-width: 0;
        }
        @media (min-width: 480px) {
            .motiva-wb-grid-tiles > .motiva-wb-tile {
                flex: 1 1 200px;
            }
        }
        .motiva-wb-primary-btn {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            padding: 0.625rem 0.95rem;
            border-radius: 0.75rem;
            text-decoration: none;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
            color: #ffffff;
            min-height: 2.875rem;
            width: 100%;
        }
        @media (min-width: 640px) {
            .motiva-wb-primary-btn {
                width: auto;
            }
        }
        .motiva-wb-primary-btn:hover {
            transform: translateY(-1px);
        }
        .motiva-wb-primary-btn.tone-amber {
            background: linear-gradient(135deg, #d97706, #f59e0b);
            box-shadow: 0 4px 12px rgba(217, 119, 6, 0.22);
        }
        .motiva-wb-primary-btn.tone-blue {
            background: linear-gradient(135deg, #2563eb, #3b82f6);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.22);
        }
        .motiva-wb-primary-btn.tone-rose {
            background: linear-gradient(135deg, #dc2626, #ef4444);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.22);
        }
        .motiva-wb-primary-btn-icon {
            width: 2.125rem;
            height: 2.125rem;
            border-radius: 0.5rem;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .motiva-wb-primary-btn-title {
            font-size: 0.875rem;
            font-weight: 700;
            line-height: 1.25;
        }
        .motiva-wb-primary-btn-sub {
            font-size: 0.75rem;
            opacity: 0.88;
            line-height: 1.25;
        }
        .motiva-wb-tile {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.5rem 0.65rem;
            border-radius: 0.625rem;
            border: 1px solid #e5e7eb;
            background: #f9fafb;
            text-decoration: none;
            transition: all 0.15s ease;
            min-height: 2.5rem;
        }
        .dark .motiva-wb-tile {
            border-color: rgba(255, 255, 255, 0.09);
            background: rgba(255, 255, 255, 0.03);
        }
        .motiva-wb-tile:hover {
            border-color: #d1d5db;
            background: #ffffff;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.06);
            transform: translateY(-1px);
        }
        .dark .motiva-wb-tile:hover {
            border-color: rgba(255, 255, 255, 0.2);
            background: rgba(255, 255, 255, 0.06);
        }
        .motiva-wb-tile.has-pending {
            border-color: #fcd34d;
            background: #fffbeb;
        }
        .dark .motiva-wb-tile.has-pending {
            border-color: rgba(245, 158, 11, 0.45);
            background: rgba(245, 158, 11, 0.09);
        }
        .motiva-wb-tile-left {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            min-width: 0;
        }
        .motiva-wb-tile-icon {
            width: 2rem;
            height: 2rem;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .motiva-wb-tile-icon.tone-amber { background: #fef3c7; color: #b45309; }
        .motiva-wb-tile-icon.tone-blue { background: #dbeafe; color: #1d4ed8; }
        .motiva-wb-tile-icon.tone-rose { background: #ffe4e6; color: #be123c; }
        .motiva-wb-tile-icon.tone-indigo { background: #e0e7ff; color: #4338ca; }
        .motiva-wb-tile-icon.tone-emerald { background: #d1fae5; color: #047857; }
        .dark .motiva-wb-tile-icon.tone-amber { background: rgba(245, 158, 11, 0.18); color: #fbbf24; }
        .dark .motiva-wb-tile-icon.tone-blue { background: rgba(59, 130, 246, 0.18); color: #60a5fa; }
        .dark .motiva-wb-tile-icon.tone-rose { background: rgba(244, 63, 94, 0.18); color: #fb7185; }
        .dark .motiva-wb-tile-icon.tone-indigo { background: rgba(99, 102, 241, 0.18); color: #818cf8; }
        .dark .motiva-wb-tile-icon.tone-emerald { background: rgba(16, 185, 129, 0.18); color: #34d399; }

        .motiva-wb-tile-label {
            font-size: 0.8125rem;
            font-weight: 600;
            color: #1f2937;
            line-height: 1.3;
        }
        .dark .motiva-wb-tile-label {
            color: #f3f4f6;
        }
        .motiva-wb-pill {
            font-size: 0.75rem;
            font-weight: 700;
            padding: 0.125rem 0.5rem;
            border-radius: 9999px;
            flex-shrink: 0;
            background: #e5e7eb;
            color: #4b5563;
        }
        .dark .motiva-wb-pill {
            background: rgba(255, 255, 255, 0.12);
            color: #d1d5db;
        }
        .motiva-wb-pill.active {
            background: #f59e0b;
            color: #ffffff;
        }
        .motiva-wb-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .motiva-wb-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.5rem 0.8rem;
            border-radius: 0.625rem;
            border: 1px solid #e5e7eb;
            background: #ffffff;
            color: #374151;
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .dark .motiva-wb-chip {
            border-color: rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.04);
            color: #e5e7eb;
        }
        .motiva-wb-chip:hover {
            border-color: #9ca3af;
            background: #f9fafb;
        }
        .dark .motiva-wb-chip:hover {
            border-color: rgba(255, 255, 255, 0.25);
            background: rgba(255, 255, 255, 0.08);
        }
        .motiva-wb-chip.is-danger {
            border-color: #fca5a5;
            background: #fef2f2;
            color: #b91c1c;
        }
        .dark .motiva-wb-chip.is-danger {
            border-color: rgba(239, 68, 68, 0.45);
            background: rgba(239, 68, 68, 0.14);
            color: #fca5a5;
        }
        @media (max-width: 639px) {
            .motiva-wb-chip {
                width: 100%;
                justify-content: flex-start;
            }
        }
    </style>

    <div class="motiva-wb-card">
        {{-- Hero Greeting & Identity --}}
        <div class="motiva-wb-hero">
            <div class="motiva-wb-hero-left">
                <div class="motiva-wb-avatar">
                    <x-filament::icon icon="heroicon-o-sparkles" class="w-5 h-5" />
                </div>
                <div style="min-width: 0;">
                    <h2 class="motiva-wb-title">
                        Selamat Datang, {{ $employee?->name ?? $user?->name ?? 'Pengguna' }}
                    </h2>
                    <div class="motiva-wb-badges">
                        <x-filament::badge color="primary" size="sm" icon="heroicon-m-shield-check">
                            {{ !empty($d['isBusinessDivisionHead']) ? 'Business Division Head (Perkasa)' : ($roles ?: 'User') }}
                        </x-filament::badge>

                        @if ($employee?->organization)
                            <span class="hidden sm:inline-flex">
                                <x-filament::badge color="gray" size="sm" icon="heroicon-m-building-library">
                                    {{ $employee->organization->name }}
                                </x-filament::badge>
                            </span>
                        @endif

                        @if ($employee?->workArea)
                            <x-filament::badge color="success" size="sm" icon="heroicon-m-map-pin">
                                {{ $employee->workArea->name }}
                            </x-filament::badge>
                        @endif

                        @if ($employee?->department)
                            <span class="hidden sm:inline-flex">
                                <x-filament::badge color="info" size="sm" icon="heroicon-m-building-office-2">
                                    Unit {{ $employee->department->name }}
                                </x-filament::badge>
                            </span>
                        @endif

                        @if ($d['hasSignature'])
                            <x-filament::badge color="success" size="sm" icon="heroicon-m-check-badge">
                                Tanda Tangan Digital Aktif
                            </x-filament::badge>
                        @else
                            <x-filament::badge color="warning" size="sm" icon="heroicon-m-exclamation-triangle">
                                Tanda Tangan Belum Diatur
                            </x-filament::badge>
                        @endif
                    </div>
                </div>
            </div>

            @if (! empty($createActions) || (! $d['hasSignature'] && \App\Filament\Admin\Pages\SignatureSettingsPage::canAccess()))
                <div class="motiva-wb-hero-cta">
                    @foreach ($createActions as $act)
                        <a href="{{ $act['href'] }}" class="motiva-wb-primary-btn tone-{{ $act['tone'] }}">
                            <span class="motiva-wb-primary-btn-icon">
                                <x-filament::icon :icon="$act['icon']" class="w-5 h-5" />
                            </span>
                            <span style="min-width: 0;">
                                <div class="motiva-wb-primary-btn-title">{{ $act['label'] }}</div>
                                <div class="motiva-wb-primary-btn-sub">{{ $act['sub'] }}</div>
                            </span>
                        </a>
                    @endforeach

                    @if (! $d['hasSignature'] && \App\Filament\Admin\Pages\SignatureSettingsPage::canAccess())
                        <a href="{{ \App\Filament\Admin\Pages\SignatureSettingsPage::getUrl() }}" class="motiva-wb-primary-btn tone-rose">
                            <span class="motiva-wb-primary-btn-icon">
                                <x-filament::icon icon="heroicon-o-pencil-square" class="w-5 h-5" />
                            </span>
                            <span style="min-width: 0;">
                                <div class="motiva-wb-primary-btn-title">Atur Tanda Tangan Digital</div>
                                <div class="motiva-wb-primary-btn-sub">Wajib diatur 1x sebelum menyetujui</div>
                            </span>
                        </a>
                    @endif
                </div>
            @endif
        </div>

        {{-- Categorized Quick Actions (Desktop + Mobile Friendly) --}}
        @if (! empty($approvalActions) || ! empty($financeActions) || ! empty($staffActions))
        <div class="motiva-wb-body">

            @if (! empty($approvalActions))
                <div>
                    <div class="motiva-wb-section-title">Persetujuan</div>
                    <div class="motiva-wb-grid-tiles">
                        @foreach ($approvalActions as $act)
                            <a href="{{ $act['href'] }}" class="motiva-wb-tile {{ $act['count'] > 0 ? 'has-pending' : '' }}">
                                <span class="motiva-wb-tile-left">
                                    <span class="motiva-wb-tile-icon tone-{{ $act['tone'] }}">
                                        <x-filament::icon :icon="$act['icon']" class="w-4 h-4" />
                                    </span>
                                    <span class="motiva-wb-tile-label">{{ $act['label'] }}</span>
                                </span>
                                @if ($act['count'] > 0)
                                    <span class="motiva-wb-pill active">
                                        {{ $act['count'] }}
                                    </span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if (! empty($financeActions))
                <div>
                    <div class="motiva-wb-section-title">Keuangan &amp; Rekapitulasi</div>
                    <div class="motiva-wb-grid-tiles">
                        @foreach ($financeActions as $act)
                            <a href="{{ $act['href'] }}" class="motiva-wb-tile {{ ($act['count'] ?? 0) > 0 ? 'has-pending' : '' }}">
                                <span class="motiva-wb-tile-left">
                                    <span class="motiva-wb-tile-icon tone-{{ $act['tone'] }}">
                                        <x-filament::icon :icon="$act['icon']" class="w-4 h-4" />
                                    </span>
                                    <span class="motiva-wb-tile-label">{{ $act['label'] }}</span>
                                </span>
                                @if ($act['count'] !== null && $act['count'] > 0)
                                    <span class="motiva-wb-pill active">{{ $act['count'] }}</span>
                                @else
                                    <x-filament::icon icon="heroicon-m-chevron-right" class="w-4 h-4 text-gray-400" />
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if (! empty($staffActions))
                <div>
                    <div class="motiva-wb-section-title">Portal Pegawai</div>
                    <div class="motiva-wb-grid-tiles">
                        @foreach ($staffActions as $act)
                            <a href="{{ $act['href'] }}" class="motiva-wb-tile {{ ! empty($act['badge']) ? 'has-pending' : '' }}">
                                <span class="motiva-wb-tile-left">
                                    <span class="motiva-wb-tile-icon tone-{{ $act['tone'] }}">
                                        <x-filament::icon :icon="$act['icon']" class="w-4 h-4" />
                                    </span>
                                    <span class="motiva-wb-tile-label">{{ $act['label'] }}</span>
                                </span>
                                @if (! empty($act['badge']))
                                    <span class="motiva-wb-pill active">{{ $act['badge'] }}</span>
                                @else
                                    <x-filament::icon icon="heroicon-m-chevron-right" class="w-4 h-4 text-gray-400" />
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

        </div>
        @endif
    </div>
</x-filament-widgets::widget>
