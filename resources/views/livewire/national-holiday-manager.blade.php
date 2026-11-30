<div class="space-y-4">
    <style>
        .nh-callout {
            display: flex;
            align-items: flex-start;
            gap: 0.875rem;
            padding: 0.95rem 1.15rem;
            border-radius: 0.75rem;
            border: 1px solid #bae6fd;
            border-left: 4px solid #0284c7;
            background: linear-gradient(90deg, #f0f9ff 0%, #f8fafc 100%);
            color: #0c4a6e;
        }
        .dark .nh-callout {
            border-color: rgba(56, 189, 248, 0.28);
            border-left-color: #38bdf8;
            background: linear-gradient(90deg, rgba(14, 116, 144, 0.22) 0%, rgba(17, 24, 39, 0.75) 100%);
            color: #e0f2fe;
        }
        .nh-callout-icon {
            flex-shrink: 0;
            width: 2rem;
            height: 2rem;
            border-radius: 0.5rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #e0f2fe;
            color: #0284c7;
        }
        .dark .nh-callout-icon {
            background: rgba(56, 189, 248, 0.16);
            color: #38bdf8;
        }
        .nh-callout-title {
            font-size: 0.8125rem;
            font-weight: 700;
            margin: 0 0 0.15rem 0;
        }
        .nh-callout-text {
            font-size: 0.78rem;
            line-height: 1.45;
            margin: 0;
            opacity: 0.92;
        }
        .nh-pill {
            display: inline-block;
            padding: 0.05rem 0.45rem;
            border-radius: 0.35rem;
            font-weight: 700;
            font-size: 0.72rem;
            background: rgba(2, 132, 199, 0.14);
        }
        .dark .nh-pill {
            background: rgba(56, 189, 248, 0.2);
        }
    </style>

    <div class="nh-callout">
        <div class="nh-callout-icon">
            <x-filament::icon icon="heroicon-o-information-circle" class="w-5 h-5" />
        </div>
        <div>
            <p class="nh-callout-title">Informasi Perhitungan Hari Libur (Sistem 5 Hari Kerja)</p>
            <p class="nh-callout-text">
                Hari <strong>Sabtu &amp; Minggu</strong> sudah otomatis dihitung sebagai Hari Libur (<span class="nh-pill">L</span>) untuk pola <strong>Non-Shift</strong>.
                Daftar ini khusus mencatat <strong>Hari Libur Nasional &amp; Cuti Bersama</strong> dari kalender resmi Google Indonesia.
            </p>
        </div>
    </div>

    {{ $this->table }}
</div>
