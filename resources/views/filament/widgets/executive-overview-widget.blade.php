<x-filament-widgets::widget>
    @php
        $cards = $this->getCards();
        $count = count($cards);
        $gridClass = $count === 4 ? 'cols-4' : 'cols-3';
    @endphp

    <style>
        .motiva-kpi-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 0.875rem;
        }
        .motiva-kpi-grid > .motiva-kpi-card {
            flex: 1 1 100%;
            min-width: 0;
        }
        @media (min-width: 640px) {
            .motiva-kpi-grid > .motiva-kpi-card {
                flex: 1 1 240px;
            }
        }
        @media (min-width: 1024px) {
            .motiva-kpi-grid.cols-3 > .motiva-kpi-card {
                flex: 1 1 250px;
            }
            .motiva-kpi-grid.cols-4 > .motiva-kpi-card {
                flex: 1 1 220px;
            }
        }
        .motiva-kpi-card {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 0.625rem;
            padding: 1.05rem 1.15rem 1rem;
            border-radius: 0.9rem;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
            text-decoration: none;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
            overflow: hidden;
        }
        .dark .motiva-kpi-card {
            background: #18181b;
            border-color: rgba(255, 255, 255, 0.1);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.35);
        }
        a.motiva-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
            border-color: #d1d5db;
        }
        .dark a.motiva-kpi-card:hover {
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.45);
            border-color: rgba(255, 255, 255, 0.22);
        }
        .motiva-kpi-accent {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            z-index: 2;
        }
        .motiva-kpi-accent.tone-amber { background: linear-gradient(90deg, #d97706, #fbbf24); }
        .motiva-kpi-accent.tone-blue { background: linear-gradient(90deg, #2563eb, #60a5fa); }
        .motiva-kpi-accent.tone-emerald { background: linear-gradient(90deg, #059669, #34d399); }
        .motiva-kpi-accent.tone-indigo { background: linear-gradient(90deg, #4f46e5, #818cf8); }
        .motiva-kpi-accent.tone-rose { background: linear-gradient(90deg, #e11d48, #fb7185); }

        .motiva-kpi-graph {
            position: absolute;
            right: 0;
            bottom: 0;
            width: 55%;
            height: 58%;
            pointer-events: none;
            opacity: 0.75;
            z-index: 0;
        }
        .dark .motiva-kpi-graph {
            opacity: 0.55;
        }
        .motiva-kpi-content {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 0.625rem;
            height: 100%;
        }
        .motiva-kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }
        .motiva-kpi-label {
            font-size: 0.8125rem;
            font-weight: 600;
            color: #6b7280;
            line-height: 1.3;
        }
        .dark .motiva-kpi-label {
            color: #9ca3af;
        }
        .motiva-kpi-icon {
            width: 2.125rem;
            height: 2.125rem;
            border-radius: 0.625rem;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .motiva-kpi-icon.tone-amber { background: #fef3c7; color: #b45309; }
        .motiva-kpi-icon.tone-blue { background: #dbeafe; color: #1d4ed8; }
        .motiva-kpi-icon.tone-emerald { background: #d1fae5; color: #047857; }
        .motiva-kpi-icon.tone-indigo { background: #e0e7ff; color: #4338ca; }
        .motiva-kpi-icon.tone-rose { background: #ffe4e6; color: #be123c; }
        .dark .motiva-kpi-icon.tone-amber { background: rgba(245, 158, 11, 0.16); color: #fbbf24; }
        .dark .motiva-kpi-icon.tone-blue { background: rgba(59, 130, 246, 0.16); color: #60a5fa; }
        .dark .motiva-kpi-icon.tone-emerald { background: rgba(16, 185, 129, 0.16); color: #34d399; }
        .dark .motiva-kpi-icon.tone-indigo { background: rgba(99, 102, 241, 0.16); color: #818cf8; }
        .dark .motiva-kpi-icon.tone-rose { background: rgba(244, 63, 94, 0.16); color: #fb7185; }

        .motiva-kpi-value {
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.2;
            color: #111827;
            font-variant-numeric: tabular-nums;
        }
        .dark .motiva-kpi-value {
            color: #f9fafb;
        }
        .motiva-kpi-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            min-height: 1.375rem;
        }
        .motiva-kpi-sub {
            font-size: 0.75rem;
            font-weight: 500;
            color: #6b7280;
            line-height: 1.35;
        }
        .dark .motiva-kpi-sub {
            color: #9ca3af;
        }
        .motiva-kpi-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            font-size: 0.6875rem;
            font-weight: 700;
            padding: 0.15rem 0.55rem;
            border-radius: 9999px;
            flex-shrink: 0;
        }
        .motiva-kpi-badge.tone-amber { background: #fef3c7; color: #b45309; }
        .motiva-kpi-badge.tone-emerald { background: #d1fae5; color: #047857; }
        .motiva-kpi-badge.tone-gray { background: #f3f4f6; color: #4b5563; }
        .dark .motiva-kpi-badge.tone-amber { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
        .dark .motiva-kpi-badge.tone-emerald { background: rgba(16, 185, 129, 0.2); color: #34d399; }
        .dark .motiva-kpi-badge.tone-gray { background: rgba(255, 255, 255, 0.08); color: #d1d5db; }
    </style>

    <div class="motiva-kpi-grid {{ $gridClass }}" wire:poll.30s>
        @foreach ($cards as $idx => $card)
            @php
                $tag = ! empty($card['url']) ? 'a' : 'div';
                $tone = $card['tone'] ?? 'blue';
                $strokeColor = match ($tone) {
                    'amber' => '#f59e0b',
                    'emerald' => '#10b981',
                    'indigo' => '#6366f1',
                    'rose' => '#f43f5e',
                    default => '#3b82f6',
                };
                $lineD = $card['spark']['line'] ?? 'M0,32 L140,32';
                $areaD = $card['spark']['area'] ?? 'M0,32 L140,32 L140,36 L0,36 Z';
                $gradId = 'motiva-spark-' . $idx . '-' . $tone;
            @endphp
            <{{ $tag }}
                @if (! empty($card['url'])) href="{{ $card['url'] }}" @endif
                class="motiva-kpi-card"
            >
                <span class="motiva-kpi-accent tone-{{ $tone }}"></span>

                <svg class="motiva-kpi-graph" viewBox="0 0 140 36" preserveAspectRatio="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="{{ $gradId }}" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="{{ $strokeColor }}" stop-opacity="0.22" />
                            <stop offset="100%" stop-color="{{ $strokeColor }}" stop-opacity="0.0" />
                        </linearGradient>
                    </defs>
                    <path d="{{ $areaD }}" fill="url(#{{ $gradId }})" />
                    <path d="{{ $lineD }}" fill="none" stroke="{{ $strokeColor }}" stroke-width="2" stroke-linecap="round" opacity="0.5" />
                </svg>

                <div class="motiva-kpi-content">
                    <div class="motiva-kpi-top">
                        <span class="motiva-kpi-label">{{ $card['label'] }}</span>
                        <span class="motiva-kpi-icon tone-{{ $tone }}">
                            <x-filament::icon :icon="$card['icon']" class="w-5 h-5" />
                        </span>
                    </div>

                    <div class="motiva-kpi-value">{{ $card['value'] }}</div>

                    <div class="motiva-kpi-footer">
                        <span class="motiva-kpi-sub">{{ $card['sub'] }}</span>
                        @if (! empty($card['badge']))
                            <span class="motiva-kpi-badge tone-{{ $card['badgeTone'] ?? 'amber' }}">
                                {{ $card['badge'] }}
                            </span>
                        @elseif (! empty($card['url']))
                            <x-filament::icon icon="heroicon-m-arrow-right" class="w-4 h-4 text-gray-400" style="flex-shrink: 0;" />
                        @endif
                    </div>
                </div>
            </{{ $tag }}>
        @endforeach
    </div>
</x-filament-widgets::widget>
