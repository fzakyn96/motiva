<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $recap->title }}</title>
    <style>
        @page { margin: 22px 28px; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10px; color: #000; line-height: 1.3; }
        .logo-row { text-align: right; margin-bottom: 8px; }
        .doc-title { text-align: center; font-weight: bold; font-size: 11.5px; line-height: 1.4; margin-bottom: 10px; }
        .intro { text-align: center; font-size: 10px; margin-bottom: 12px; }
        table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        table.data-table th, table.data-table td { border: 1px solid #000; padding: 5px 6px; vertical-align: middle; }
        table.data-table th { background-color: #9fc5e8; font-weight: bold; text-align: center; }
        .text-center { text-align: center; }
        .text-right { text-align: right; white-space: nowrap; }
        .font-bold { font-weight: bold; }
        .summary-row td { background-color: #9fc5e8; font-weight: bold; }
        table.sign-table { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
        table.sign-table th, table.sign-table td { border: 1px solid #000; padding: 5px 6px; text-align: center; vertical-align: middle; font-size: 9.5px; }
        .sign-space { height: 65px; }
    </style>
</head>
<body>
    @php
        $logoPath = public_path('images/logo-pkj.png');
        $logoBase64 = file_exists($logoPath) ? base64_encode(file_get_contents($logoPath)) : null;
        $preparedBy = $signatories['prepared_by'] ?? null;
        $checkedBy = ($signatories['checked_by'] ?? collect())->isNotEmpty() ? $signatories['checked_by'] : collect([null]);
        $approvedBy = $signatories['approved_by'] ?? null;
        $sigService = app(\App\Services\Signature\SignatureService::class);
    @endphp

    <div class="logo-row">
        @if ($logoBase64)
            <img src="data:image/png;base64,{{ $logoBase64 }}" style="height: 36px;">
        @endif
    </div>

    <div class="doc-title">
        Rekapitulasi Biaya Reimbursement Lembur<br>
        {{ $recap->work_name }}<br>
        Periode {{ $periodLabel }}
        @if(!empty($recap->recap_number))
            <div style="font-size: 9.5px; font-weight: normal; margin-top: 2px;">{{ $recap->recap_number }}</div>
        @endif
    </div>

    <div class="intro">
        Penyedia Jasa telah memenuhi syarat untuk menerima pembayaran reimbursement sebagaimana yang tercantum dalam Kerangka Acuan Kerja (KAK) dan Kontrak (beserta perubahannya apabila ada), dengan rincian sebagai berikut:
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 30px;">No.</th>
                <th style="width: 90px;">NIP</th>
                <th>Nama</th>
                <th style="width: 150px;">Posisi</th>
                <th style="width: 95px;">Periode</th>
                <th style="width: 110px;">Lembur NO Shift</th>
                <th style="width: 110px;">Lembur NO Non-Shift</th>
                <th style="width: 110px;">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse($recap->items as $index => $item)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-center">{{ $item->employee?->identity_number ?? '-' }}</td>
                    <td>{{ $item->employee?->name ?? '-' }}</td>
                    <td>{{ $item->employee?->position?->name ?? '-' }}</td>
                    <td class="text-center font-bold">{{ $periodLabel }}</td>
                    <td class="text-right">{{ number_format((float) $item->shift_amount, 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) $item->non_shift_amount, 0, ',', '.') }}</td>
                    <td class="text-right font-bold">{{ number_format((float) $item->total_amount, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center">Belum ada data SPKL yang disetujui pada periode ini.</td>
                </tr>
            @endforelse
            <tr class="summary-row">
                <td colspan="5" class="text-center">Grand Total</td>
                <td class="text-right">{{ number_format((float) $recap->total_shift_amount, 0, ',', '.') }}</td>
                <td class="text-right">{{ number_format((float) $recap->total_non_shift_amount, 0, ',', '.') }}</td>
                <td class="text-right">{{ number_format((float) $recap->grand_total, 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <table class="sign-table">
        <tr>
            <th>PT Permata Karya Jasa</th>
            <th colspan="{{ $checkedBy->count() + 1 }}">PT Perusahaan Gas Negara (Persero) Tbk.</th>
        </tr>
        <tr>
            <td>Disusun oleh</td>
            <td colspan="{{ $checkedBy->count() }}">Diperiksa oleh</td>
            <td>Disetujui oleh</td>
        </tr>
        <tr>
            <td class="sign-space">
                @include('signatures.pdf-stamp', [
                    'render' => $sigService->resolveRenderData($recap, $preparedBy, 'requester', $step0Approved ?? (bool) $preparedBy),
                    'align' => 'center',
                    'emptyHeight' => '55px',
                ])
            </td>
            @foreach ($checkedBy as $checker)
                @php
                    $isCheckerSigned = ($step1Approved ?? false)
                        || ($checker && in_array((string) $checker->id, $approvedManagerIds ?? [], true));
                @endphp
                <td class="sign-space">
                    @include('signatures.pdf-stamp', [
                        'render' => $sigService->resolveRenderData($recap, $checker, 'manager', $isCheckerSigned),
                        'align' => 'center',
                        'emptyHeight' => '55px',
                    ])
                </td>
            @endforeach
            <td class="sign-space">
                @include('signatures.pdf-stamp', [
                    'render' => $sigService->resolveRenderData($recap, $approvedBy, 'division_head', $step2Approved ?? false),
                    'align' => 'center',
                    'emptyHeight' => '55px',
                ])
            </td>
        </tr>
        <tr>
            <td><strong>{{ $preparedBy?->name ?? 'Khairul Khitam' }}</strong></td>
            @foreach ($checkedBy as $checker)
                <td><strong>{{ $checker?->name ?? 'Manajer Unit Kerja' }}</strong></td>
            @endforeach
            <td><strong>{{ $approvedBy?->name ?? 'Division Head' }}</strong></td>
        </tr>
        <tr>
            <td>{{ $preparedBy?->position?->name ?? 'Business Division Head' }}</td>
            @foreach ($checkedBy as $checker)
                <td>{{ $checker?->position?->name ?? 'Manajer' }}</td>
            @endforeach
            <td>{{ $approvedBy?->position?->name ?? 'Division Head Asset Integrity Management System' }}</td>
        </tr>
    </table>
</body>
</html>
