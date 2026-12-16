@extends('layouts.hotel')

@section('title', 'Tour de contrôle — Vue d\'ensemble')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">

    @include('analytics.partials.filters', [
        'routeName' => 'analytics.index',
        'title' => 'Tour de contrôle',
        'subtitle' => 'Supervision globale des performances financières et opérationnelles',
        'printSection' => 'overview',
        'exportDataset' => 'overview',
    ])

    @php
        $hotelPercent   = $totalRevenue > 0 ? ($hotelRevenue / $totalRevenue) * 100 : 0;
        $restPercent    = $totalRevenue > 0 ? ($restaurantRevenue / $totalRevenue) * 100 : 0;
        $shopPercent    = $totalRevenue > 0 ? ($shopRevenue / $totalRevenue) * 100 : 0;
        $banquetPercent = $totalRevenue > 0 ? ($banquetRevenue / $totalRevenue) * 100 : 0;
        $rangeParams    = array_filter([
            'period' => $period,
            'year'   => $year,
            'from'   => $isCustom ? $customFrom : null,
            'to'     => $isCustom ? $customTo : null,
        ]);
    @endphp

    {{-- KPIs Financiers principaux --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        {{-- CA Global --}}
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5 relative overflow-hidden">
            <div class="flex justify-between items-start gap-2">
                <div>
                    <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">
                        CA Global
                        <x-kpi-legend label="CA Global" description="Somme des encaissements validés : Hébergement, Restaurant, Boutique et Banquets sur la période." />
                    </p>
                    <h3 class="text-xl font-bold text-primary mt-1">
                        {{ number_format($totalRevenue / 100, 0, ',', ' ') }}
                        <span class="text-xs font-normal text-primary/50">FCFA</span>
                    </h3>
                </div>
                <div class="w-9 h-9 rounded-full bg-emerald-50 flex items-center justify-center text-emerald-600 shrink-0">
                    <i data-lucide="trending-up" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-3 flex items-center justify-between gap-2">
                @include('analytics.partials.delta-badge', ['value' => $deltas['total']])
                <span class="text-[11px] text-primary/45 truncate">{{ number_format($prevTotalRevenue / 100, 0, ',', ' ') }} préc.</span>
            </div>
        </div>

        {{-- Hébergement --}}
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5">
            <div class="flex justify-between items-start gap-2">
                <div>
                    <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">Hébergement</p>
                    <h3 class="text-xl font-bold text-primary mt-1">{{ number_format($hotelRevenue / 100, 0, ',', ' ') }}</h3>
                </div>
                <div class="w-9 h-9 rounded-full bg-blue-50 flex items-center justify-center text-blue-600 shrink-0">
                    <i data-lucide="bed-double" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-3 flex items-center gap-2">
                <div class="flex-1 h-1.5 bg-blue-50 rounded-full overflow-hidden">
                    <div class="h-full bg-blue-500 rounded-full" style="width: {{ $hotelPercent }}%"></div>
                </div>
                <span class="text-[11px] font-semibold text-blue-600">{{ number_format($hotelPercent, 1) }}%</span>
            </div>
            <div class="mt-2">
                @include('analytics.partials.delta-badge', ['value' => $deltas['hotel']])
            </div>
        </div>

        {{-- Restaurant --}}
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5">
            <div class="flex justify-between items-start gap-2">
                <div>
                    <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">Restaurant</p>
                    <h3 class="text-xl font-bold text-primary mt-1">{{ number_format($restaurantRevenue / 100, 0, ',', ' ') }}</h3>
                </div>
                <div class="w-9 h-9 rounded-full bg-orange-50 flex items-center justify-center text-orange-600 shrink-0">
                    <i data-lucide="utensils" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-3 flex items-center gap-2">
                <div class="flex-1 h-1.5 bg-orange-50 rounded-full overflow-hidden">
                    <div class="h-full bg-orange-500 rounded-full" style="width: {{ $restPercent }}%"></div>
                </div>
                <span class="text-[11px] font-semibold text-orange-600">{{ number_format($restPercent, 1) }}%</span>
            </div>
            <div class="mt-2">
                @include('analytics.partials.delta-badge', ['value' => $deltas['restaurant']])
            </div>
        </div>

        {{-- Boutique --}}
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5">
            <div class="flex justify-between items-start gap-2">
                <div>
                    <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">Boutique</p>
                    <h3 class="text-xl font-bold text-primary mt-1">{{ number_format($shopRevenue / 100, 0, ',', ' ') }}</h3>
                </div>
                <div class="w-9 h-9 rounded-full bg-purple-50 flex items-center justify-center text-purple-600 shrink-0">
                    <i data-lucide="shopping-bag" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-3 flex items-center gap-2">
                <div class="flex-1 h-1.5 bg-purple-50 rounded-full overflow-hidden">
                    <div class="h-full bg-purple-500 rounded-full" style="width: {{ $shopPercent }}%"></div>
                </div>
                <span class="text-[11px] font-semibold text-purple-600">{{ number_format($shopPercent, 1) }}%</span>
            </div>
            <div class="mt-2">
                @include('analytics.partials.delta-badge', ['value' => $deltas['shop']])
            </div>
        </div>

        {{-- Banquets & Salles --}}
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5">
            <div class="flex justify-between items-start gap-2">
                <div>
                    <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">Banquets</p>
                    <h3 class="text-xl font-bold text-primary mt-1">{{ number_format($banquetRevenue / 100, 0, ',', ' ') }}</h3>
                </div>
                <div class="w-9 h-9 rounded-full bg-teal-50 flex items-center justify-center text-teal-600 shrink-0">
                    <i data-lucide="sparkles" class="w-4 h-4"></i>
                </div>
            </div>
            <div class="mt-3 flex items-center gap-2">
                <div class="flex-1 h-1.5 bg-teal-50 rounded-full overflow-hidden">
                    <div class="h-full bg-teal-500 rounded-full" style="width: {{ $banquetPercent }}%"></div>
                </div>
                <span class="text-[11px] font-semibold text-teal-600">{{ number_format($banquetPercent, 1) }}%</span>
            </div>
            <div class="mt-2">
                @include('analytics.partials.delta-badge', ['value' => $deltas['banquet']])
            </div>
        </div>
    </div>

    {{-- Graphiques principaux --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-secondary/15 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="font-heading font-semibold text-primary">Évolution des revenus par secteur</h2>
                    <p class="text-xs text-primary/50">Comparaison avec la courbe totale de la période précédente</p>
                </div>
                <button type="button" onclick="downloadAnalyticsChart('revenueChart', 'evolution-revenus.png')"
                        title="Télécharger en PNG"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-secondary/20 text-xs font-medium text-primary/70 hover:text-primary hover:bg-accent/20 transition-colors">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    PNG
                </button>
            </div>
            <div class="relative h-72 w-full">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <h2 class="font-heading font-semibold text-primary">Répartition globale</h2>
                <button type="button" onclick="downloadAnalyticsChart('distributionChart', 'repartition-revenus.png')"
                        title="Télécharger en PNG"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-secondary/20 text-xs font-medium text-primary/70 hover:text-primary hover:bg-accent/20 transition-colors">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    PNG
                </button>
            </div>
            <div class="relative h-52 w-full flex justify-center">
                <canvas id="distributionChart"></canvas>
            </div>

            <div class="mt-5 space-y-2.5">
                <div class="flex items-center justify-between text-xs">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#3b82f6]"></span>
                        <span class="text-primary/70">Hébergement</span>
                    </div>
                    <span class="font-medium text-primary">{{ number_format($hotelPercent, 1) }}%</span>
                </div>
                <div class="flex items-center justify-between text-xs">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#f97316]"></span>
                        <span class="text-primary/70">Restaurant</span>
                    </div>
                    <span class="font-medium text-primary">{{ number_format($restPercent, 1) }}%</span>
                </div>
                <div class="flex items-center justify-between text-xs">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#a855f7]"></span>
                        <span class="text-primary/70">Boutique</span>
                    </div>
                    <span class="font-medium text-primary">{{ number_format($shopPercent, 1) }}%</span>
                </div>
                <div class="flex items-center justify-between text-xs">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#14b8a6]"></span>
                        <span class="text-primary/70">Banquets</span>
                    </div>
                    <span class="font-medium text-primary">{{ number_format($banquetPercent, 1) }}%</span>
                </div>
            </div>
        </div>
    </div>

    {{-- KPIs Hôteliers en direct & Accès rapides aux analyses détaillées --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <a href="{{ route('analytics.occupancy', $rangeParams) }}"
           class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5 hover:border-primary/40 transition-colors group">
            <div class="flex items-center justify-between">
                <div class="w-10 h-10 rounded-full bg-blue-50 flex items-center justify-center text-blue-600">
                    <i data-lucide="percent" class="w-5 h-5"></i>
                </div>
                @include('analytics.partials.delta-badge', ['value' => $deltas['occupancy'], 'suffix' => ' pts'])
            </div>
            <p class="text-xs text-primary/50 uppercase tracking-wider font-medium mt-3">
                Taux d'Occupation
                <x-kpi-legend label="Taux d'Occupation (TO)" description="Part des chambres vendues sur le parc disponible : (Nuitées vendues / Nuitées vendables) × 100." />
            </p>
            <p class="text-2xl font-bold text-primary mt-0.5">
                {{ $occupancySummary['rate'] !== null ? number_format($occupancySummary['rate'], 1, ',', ' ') . '%' : '—' }}
            </p>
            <p class="text-xs text-primary/50 mt-1 flex items-center justify-between">
                <span>{{ $occupancySummary['sold_nights'] }} / {{ $occupancySummary['available_nights'] }} nuitées</span>
                <span class="text-primary font-medium group-hover:underline">Détails →</span>
            </p>
        </a>

        <a href="{{ route('analytics.occupancy', $rangeParams) }}"
           class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5 hover:border-primary/40 transition-colors group">
            <div class="flex items-center justify-between">
                <div class="w-10 h-10 rounded-full bg-amber-50 flex items-center justify-center text-amber-600">
                    <i data-lucide="coins" class="w-5 h-5"></i>
                </div>
                @include('analytics.partials.delta-badge', ['value' => $deltas['revpar']])
            </div>
            <p class="text-xs text-primary/50 uppercase tracking-wider font-medium mt-3">
                RevPAR / ADR
                <x-kpi-legend label="RevPAR & ADR" description="RevPAR = Revenu hébergement / Chambres vendables totales. ADR = Tarif moyen réel d'une nuitée vendue." />
            </p>
            <p class="text-2xl font-bold text-primary mt-0.5">
                {{ $occupancySummary['revpar'] !== null ? number_format($occupancySummary['revpar'] / 100, 0, ',', ' ') : '—' }}
                <span class="text-xs font-normal text-primary/50">FCFA</span>
            </p>
            <p class="text-xs text-primary/50 mt-1 flex items-center justify-between">
                <span>ADR : {{ $occupancySummary['adr'] !== null ? number_format($occupancySummary['adr'] / 100, 0, ',', ' ') . ' FCFA' : '—' }}</span>
                <span class="text-primary font-medium group-hover:underline">Occupation →</span>
            </p>
        </a>

        <a href="{{ route('analytics.clients', $rangeParams) }}"
           class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5 hover:border-primary/40 transition-colors group">
            <div class="flex items-center justify-between">
                <div class="w-10 h-10 rounded-full bg-accent/40 flex items-center justify-center text-primary">
                    <i data-lucide="book-open-check" class="w-5 h-5"></i>
                </div>
                @include('analytics.partials.delta-badge', ['value' => $deltas['bookings']])
            </div>
            <p class="text-xs text-primary/50 uppercase tracking-wider font-medium mt-3">Nouvelles Réservations</p>
            <p class="text-2xl font-bold text-primary mt-0.5">{{ $bookingsCount }}</p>
            <p class="text-xs text-primary/50 mt-1 flex items-center justify-between">
                <span>{{ $prevBookingsCount }} période préc.</span>
                <span class="text-primary font-medium group-hover:underline">Clientèle →</span>
            </p>
        </a>

        <a href="{{ route('analytics.rankings', $rangeParams) }}"
           class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5 hover:border-primary/40 transition-colors group">
            <div class="flex items-center justify-between">
                <div class="w-10 h-10 rounded-full bg-emerald-50 flex items-center justify-center text-emerald-700">
                    <i data-lucide="trophy" class="w-5 h-5"></i>
                </div>
                <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-accent/30 text-primary">Services & POS</span>
            </div>
            <p class="text-xs text-primary/50 uppercase tracking-wider font-medium mt-3">Services Réception</p>
            <p class="text-2xl font-bold text-primary mt-0.5">
                {{ number_format($receptionServicesRevenue / 100, 0, ',', ' ') }}
                <span class="text-xs font-normal text-primary/50">FCFA</span>
            </p>
            <p class="text-xs text-primary/50 mt-1 flex items-center justify-between">
                <span>Prestations & extras</span>
                <span class="text-primary font-medium group-hover:underline">Palmarès →</span>
            </p>
        </a>
    </div>

</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const analyticsWhiteBgPlugin = {
    id: 'analyticsWhiteBg',
    beforeDraw: (chart) => {
        const ctx = chart.canvas.getContext('2d');
        ctx.save();
        ctx.globalCompositeOperation = 'destination-over';
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, chart.canvas.width, chart.canvas.height);
        ctx.restore();
    }
};

window.analyticsCharts = window.analyticsCharts || {};

window.downloadAnalyticsChart = function(canvasId, filename) {
    const chart = window.analyticsCharts[canvasId];
    if (!chart) return;
    const link = document.createElement('a');
    link.href = chart.toBase64Image('image/png', 1.0);
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
};

document.addEventListener('DOMContentLoaded', function() {
    const labels = @json($chartLabels);
    const dataHotel = @json($chartHotel);
    const dataRestaurant = @json($chartRestaurant);
    const dataShop = @json($chartShop);
    const dataBanquet = @json($chartBanquet);
    const dataPrevTotal = @json($chartPrevTotal);

    Chart.defaults.font.family = "'Inter', sans-serif";
    Chart.defaults.color = '#8A7B6B';

    const ctxRevenue = document.getElementById('revenueChart').getContext('2d');
    window.analyticsCharts['revenueChart'] = new Chart(ctxRevenue, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Hébergement (FCFA)',
                    data: dataHotel,
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.08)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true,
                    pointRadius: 2.5
                },
                {
                    label: 'Restaurant (FCFA)',
                    data: dataRestaurant,
                    borderColor: '#f97316',
                    backgroundColor: 'rgba(249, 115, 22, 0.05)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true,
                    pointRadius: 2
                },
                {
                    label: 'Boutique (FCFA)',
                    data: dataShop,
                    borderColor: '#a855f7',
                    backgroundColor: 'rgba(168, 85, 247, 0.05)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true,
                    pointRadius: 2
                },
                {
                    label: 'Banquets (FCFA)',
                    data: dataBanquet,
                    borderColor: '#14b8a6',
                    backgroundColor: 'rgba(20, 184, 166, 0.05)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: false,
                    pointRadius: 2
                },
                {
                    label: 'Total période préc. (FCFA)',
                    data: dataPrevTotal,
                    borderColor: '#9ca3af',
                    borderDash: [5, 5],
                    borderWidth: 1.5,
                    tension: 0.3,
                    fill: false,
                    pointRadius: 0
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    position: 'top',
                    labels: { usePointStyle: true, boxWidth: 8, font: { size: 11 } }
                },
                tooltip: {
                    backgroundColor: '#372c24',
                    titleColor: '#c4a882',
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        label: (ctx) => `${ctx.dataset.label}: ${new Intl.NumberFormat('fr-FR').format(ctx.parsed.y ?? 0)}`
                    }
                }
            },
            scales: {
                x: { grid: { display: false, drawBorder: false } },
                y: {
                    grid: { color: 'rgba(138, 123, 107, 0.1)', drawBorder: false },
                    ticks: {
                        callback: (value) => new Intl.NumberFormat('fr-FR', { notation: 'compact', compactDisplay: 'short' }).format(value)
                    }
                }
            }
        },
        plugins: [analyticsWhiteBgPlugin]
    });

    const ctxDist = document.getElementById('distributionChart').getContext('2d');
    const hPct = {{ number_format($hotelPercent, 1, '.', '') }};
    const rPct = {{ number_format($restPercent, 1, '.', '') }};
    const sPct = {{ number_format($shopPercent, 1, '.', '') }};
    const bPct = {{ number_format($banquetPercent, 1, '.', '') }};
    const hasData = hPct > 0 || rPct > 0 || sPct > 0 || bPct > 0;

    window.analyticsCharts['distributionChart'] = new Chart(ctxDist, {
        type: 'doughnut',
        data: {
            labels: ['Hébergement', 'Restaurant', 'Boutique', 'Banquets'],
            datasets: [{
                data: hasData ? [hPct, rPct, sPct, bPct] : [1],
                backgroundColor: hasData ? ['#3b82f6', '#f97316', '#a855f7', '#14b8a6'] : ['#e5e7eb'],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '74%',
            plugins: {
                legend: { display: false },
                tooltip: {
                    enabled: hasData,
                    backgroundColor: '#372c24',
                    callbacks: { label: (ctx) => `${ctx.label}: ${ctx.parsed}%` }
                }
            }
        },
        plugins: [analyticsWhiteBgPlugin]
    });
});
</script>
@endpush
@endsection
