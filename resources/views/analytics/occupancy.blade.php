@extends('layouts.hotel')

@section('title', 'Hébergement & Occupation')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">

    @include('analytics.partials.filters', [
        'routeName' => 'analytics.occupancy',
        'title' => 'Hébergement & Occupation',
        'subtitle' => 'Fréquence d\'occupation, tarification moyenne, annulations et prévisions',
        'printSection' => 'occupancy',
        'exportDataset' => 'occupancy',
    ])

    @php
        $s = $occupancy['summary'];
        $d = $occupancy['deltas'];
        $c = $occupancy['cancellations'];
        $comp = $occupancy['complimentary'];
    @endphp

    {{-- KPIs Hôteliers --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-4">
            <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">
                Taux d'Occupation
                <x-kpi-legend label="Taux d'Occupation (TO)" description="Nuitées occupées divisées par la capacité totale des chambres actives vendables (hors travaux)." />
            </p>
            <p class="text-2xl font-bold text-primary mt-1">
                {{ $s['rate'] !== null ? number_format($s['rate'], 1, ',', ' ') . '%' : '—' }}
            </p>
            <p class="text-[11px] text-primary/50 mt-1">{{ $s['sold_nights'] }} / {{ $s['available_nights'] }} nuitées</p>
            <div class="mt-2">@include('analytics.partials.delta-badge', ['value' => $d['occupancy'], 'suffix' => ' pts'])</div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-4">
            <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">
                ADR (Tarif Moyen)
                <x-kpi-legend label="ADR (Average Daily Rate)" description="Prix moyen journalier encaissé par chambre occupée : CA Hébergement / Nuitées vendues." />
            </p>
            <p class="text-2xl font-bold text-primary mt-1">
                {{ $s['adr'] !== null ? number_format($s['adr'] / 100, 0, ',', ' ') : '—' }}
                <span class="text-xs font-normal text-primary/50">FCFA</span>
            </p>
            <p class="text-[11px] text-primary/50 mt-1">Sur {{ $s['sold_nights'] }} nuitées vendues</p>
            <div class="mt-2">@include('analytics.partials.delta-badge', ['value' => $d['adr']])</div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-4">
            <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">
                RevPAR
                <x-kpi-legend label="RevPAR (Revenue Per Available Room)" description="Revenu hébergement rapporté à l'ensemble des chambres vendables, occupées ou non. Mesure la performance tarif × remplissage." />
            </p>
            <p class="text-2xl font-bold text-primary mt-1">
                {{ $s['revpar'] !== null ? number_format($s['revpar'] / 100, 0, ',', ' ') : '—' }}
                <span class="text-xs font-normal text-primary/50">FCFA</span>
            </p>
            <p class="text-[11px] text-primary/50 mt-1">Par chambre vendable ({{ $s['sellable_rooms'] }})</p>
            <div class="mt-2">@include('analytics.partials.delta-badge', ['value' => $d['revpar']])</div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-4">
            <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">
                TRevPAR
                <x-kpi-legend label="TRevPAR (Total RevPAR)" description="Chiffre d'affaires total de l'hôtel (hébergement, restaurant, boutique, banquets) divisé par le total des nuitées disponibles." />
            </p>
            <p class="text-2xl font-bold text-primary mt-1">
                {{ $s['trevpar'] !== null ? number_format($s['trevpar'] / 100, 0, ',', ' ') : '—' }}
                <span class="text-xs font-normal text-primary/50">FCFA</span>
            </p>
            <p class="text-[11px] text-primary/50 mt-1">CA global / nuitées disponibles</p>
            <div class="mt-2">@include('analytics.partials.delta-badge', ['value' => $d['trevpar']])</div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-4">
            <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">
                Durée Moy. Séjour
                <x-kpi-legend label="DMS / ALOS" description="Durée Moyenne de Séjour (Average Length of Stay) : nombre moyen de nuits par réservation active sur la période." />
            </p>
            <p class="text-2xl font-bold text-primary mt-1">
                {{ number_format($occupancy['avg_stay'], 1, ',', ' ') }}
                <span class="text-xs font-normal text-primary/50">nuits</span>
            </p>
            <p class="text-[11px] text-primary/50 mt-1">Sur {{ $occupancy['stays_count'] }} séjour(s) actif(s)</p>
            <p class="text-[11px] text-primary/40 mt-2">DMS / ALOS</p>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-4">
            <p class="text-[11px] font-semibold text-primary/50 uppercase tracking-wider">
                Annulations & Gratuités
                <x-kpi-legend label="Manque à gagner & No-Show" description="No-Show = client confirmé non présenté sans annulation. Gratuités = séjours offerts valorisés au tarif normal." />
            </p>
            <p class="text-lg font-bold text-primary mt-1">
                {{ $c['cancelled_count'] }} annul. / {{ $c['no_show_count'] }} no-show
            </p>
            <p class="text-[11px] text-rose-700 mt-0.5">
                Taux : {{ number_format($c['cancelled_rate'], 1) }}% · {{ number_format($c['no_show_rate'], 1) }}%
            </p>
            <p class="text-[11px] text-primary/55 mt-1.5">
                Gratuités : {{ $comp['count'] }} ({{ $comp['nights'] }} nuits · {{ number_format($comp['shortfall'] / 100, 0, ',', ' ') }} FCFA)
            </p>
        </div>
    </div>

    {{-- Graphique par jour de semaine + Prévisions J+30 / J+90 --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-secondary/15 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="font-heading font-semibold text-primary">Fréquence d'occupation par jour de la semaine</h2>
                    <p class="text-xs text-primary/50">Permet d'identifier les jours creux et les pics de remplissage (Lundi → Dimanche)</p>
                </div>
                <button type="button" onclick="downloadOccChart('weekdayChart', 'occupation-jours-semaine.png')"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-secondary/20 text-xs font-medium text-primary/70 hover:text-primary hover:bg-accent/20">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    PNG
                </button>
            </div>
            <div class="relative h-72 w-full">
                <canvas id="weekdayChart"></canvas>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-6 space-y-5">
            <div>
                <h2 class="font-heading font-semibold text-primary">Prévisions en portefeuille</h2>
                <p class="text-xs text-primary/50 mt-0.5">Réservations confirmées et en cours à venir</p>
            </div>

            @foreach(['next_30' => 'Horizon J+30', 'next_90' => 'Horizon J+90'] as $k => $title)
                @php $f = $occupancy['forecast'][$k]; @endphp
                <div class="rounded-xl bg-accent/15 border border-secondary/15 p-4 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-primary/70">{{ $title }}</span>
                        <span class="text-sm font-bold text-primary">{{ number_format($f['occupancy_rate'], 1, ',', ' ') }}%</span>
                    </div>
                    <div class="h-2 bg-white rounded-full overflow-hidden border border-secondary/15">
                        <div class="h-full bg-primary rounded-full" style="width: {{ min(100, $f['occupancy_rate']) }}%"></div>
                    </div>
                    <div class="flex items-center justify-between text-[11px] text-primary/60 pt-1">
                        <span>{{ $f['confirmed_nights'] }} / {{ $f['available_nights'] }} nuits</span>
                        <span class="font-semibold text-primary">{{ number_format($f['expected_revenue'] / 100, 0, ',', ' ') }} FCFA</span>
                    </div>
                    <p class="text-[10px] text-primary/45">Du {{ $f['from'] }} au {{ $f['to'] }}</p>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Tableau par type de chambre --}}
    <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-heading font-semibold text-primary">Performance par type de chambre</h2>
                <p class="text-xs text-primary/50">Taux d'occupation, nuitées vendues et ADR par catégorie</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-secondary/15 text-sm">
                <thead class="bg-accent/20 text-xs uppercase tracking-wider text-primary/60">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Catégorie</th>
                        <th class="px-5 py-3 text-right font-semibold">Chambres</th>
                        <th class="px-5 py-3 text-right font-semibold">Nuitées vendues / dispo</th>
                        <th class="px-5 py-3 text-right font-semibold">Occupation</th>
                        <th class="px-5 py-3 text-right font-semibold">CA Chambres</th>
                        <th class="px-5 py-3 text-right font-semibold">ADR</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    @forelse($occupancy['byRoomType'] as $rt)
                        <tr class="hover:bg-accent/10">
                            <td class="px-5 py-3.5 font-medium text-primary">
                                {{ $rt['name'] }}
                                @if($rt['code'])
                                    <span class="ml-1.5 text-[11px] px-1.5 py-0.5 rounded bg-secondary/15 text-primary/70">{{ $rt['code'] }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right text-primary/75">{{ $rt['rooms_count'] }}</td>
                            <td class="px-5 py-3.5 text-right text-primary/75">{{ $rt['sold_nights'] }} / {{ $rt['available_nights'] }}</td>
                            <td class="px-5 py-3.5 text-right">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700">
                                    {{ number_format($rt['occupancy_rate'], 1, ',', ' ') }}%
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-right font-semibold text-primary">{{ number_format($rt['revenue'] / 100, 0, ',', ' ') }} FCFA</td>
                            <td class="px-5 py-3.5 text-right text-primary/75">
                                {{ $rt['adr'] !== null ? number_format($rt['adr'] / 100, 0, ',', ' ') . ' FCFA' : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-sm text-primary/50">Aucune catégorie de chambre active.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const occWhiteBgPlugin = {
    id: 'occWhiteBg',
    beforeDraw: (chart) => {
        const ctx = chart.canvas.getContext('2d');
        ctx.save();
        ctx.globalCompositeOperation = 'destination-over';
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, chart.canvas.width, chart.canvas.height);
        ctx.restore();
    }
};
window.occCharts = {};
window.downloadOccChart = function(id, filename) {
    const c = window.occCharts[id];
    if (!c) return;
    const a = document.createElement('a');
    a.href = c.toBase64Image('image/png', 1.0);
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
};

document.addEventListener('DOMContentLoaded', function() {
    const weekday = @json($occupancy['byWeekday']);
    const ctx = document.getElementById('weekdayChart').getContext('2d');
    window.occCharts['weekdayChart'] = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: weekday.map(d => d.label),
            datasets: [{
                label: 'Taux d\'occupation (%)',
                data: weekday.map(d => d.occupancy_rate),
                backgroundColor: '#3b82f6',
                borderRadius: 6,
                maxBarThickness: 42,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#372c24',
                    callbacks: {
                        label: (item) => {
                            const row = weekday[item.dataIndex];
                            return `${row.occupancy_rate}% (${row.sold_nights} / ${row.available} nuits)`;
                        }
                    }
                }
            },
            scales: {
                x: { grid: { display: false } },
                y: {
                    beginAtZero: true,
                    max: 100,
                    ticks: { callback: (v) => v + '%' },
                    grid: { color: 'rgba(138, 123, 107, 0.1)' }
                }
            }
        },
        plugins: [occWhiteBgPlugin]
    });
});
</script>
@endpush
@endsection
