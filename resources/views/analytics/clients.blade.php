@extends('layouts.hotel')

@section('title', 'Clientèle & Provenance')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">

    @include('analytics.partials.filters', [
        'routeName' => 'analytics.clients',
        'title' => 'Clientèle & Provenance',
        'subtitle' => 'Récurrence, segmentation (Individuel / Entreprise / Groupe) et marchés émetteurs',
        'printSection' => 'clients',
        'exportDataset' => 'clients',
    ])

    @php $k = $clientsData['kpis']; @endphp

    {{-- KPIs Clientèle --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5">
            <p class="text-xs font-semibold text-primary/50 uppercase tracking-wider">Clients sur la période</p>
            <p class="text-2xl font-bold text-primary mt-1">{{ $k['active_customers'] }}</p>
            <p class="text-xs text-primary/50 mt-1">{{ $k['total_stays'] }} séjour(s) actif(s)</p>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5">
            <p class="text-xs font-semibold text-primary/50 uppercase tracking-wider">
                Clients récurrents vs nouveaux
                <x-kpi-legend label="Taux de rétention" description="Pourcentage de clients actifs sur la période ayant déjà effectué au moins 2 séjours non annulés dans l'établissement." />
            </p>
            <p class="text-2xl font-bold text-primary mt-1">
                {{ $k['recurring_customers'] }}
                <span class="text-sm font-normal text-primary/50">récurrents / {{ $k['new_customers'] }} nouveaux</span>
            </p>
            <p class="text-xs text-emerald-700 font-medium mt-1">Taux de rétention : {{ number_format($k['retention_rate'], 1, ',', ' ') }}%</p>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5">
            <p class="text-xs font-semibold text-primary/50 uppercase tracking-wider">
                Part des séjours fidèles
                <x-kpi-legend label="Séjours fidèles" description="Proportion des séjours de la période réalisée par des clients récurrents (≥ 2 visites)." />
            </p>
            <p class="text-2xl font-bold text-primary mt-1">{{ number_format($k['recurring_stays_share'], 1, ',', ' ') }}%</p>
            <p class="text-xs text-primary/50 mt-1">Séjours effectués par des clients ≥ 2 visites</p>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-5">
            <p class="text-xs font-semibold text-primary/50 uppercase tracking-wider">Poids CA des récurrents</p>
            <p class="text-2xl font-bold text-primary mt-1">{{ number_format($k['recurring_revenue_share'], 1, ',', ' ') }}%</p>
            <p class="text-xs text-primary/50 mt-1">Part du chiffre d'affaires généré par les habitués</p>
        </div>
    </div>

    {{-- Segmentation + Provenance géographique --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Segments --}}
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-6 space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-heading font-semibold text-primary">Répartition par segment de clientèle</h2>
                    <p class="text-xs text-primary/50">Individuels, Entreprises / Conventions partenaires et Groupes</p>
                </div>
                <button type="button" onclick="downloadClientChart('segmentChart', 'segments-clientele.png')"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-secondary/20 text-xs font-medium text-primary/70 hover:text-primary hover:bg-accent/20">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    PNG
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                <div class="relative h-48">
                    <canvas id="segmentChart"></canvas>
                </div>
                <div class="space-y-3">
                    @foreach($clientsData['segments'] as $seg)
                        <div class="p-3 rounded-lg bg-accent/15 border border-secondary/10">
                            <div class="flex items-center justify-between text-xs font-semibold text-primary">
                                <span>{{ $seg['label'] }}</span>
                                <span>{{ number_format($seg['share'], 1, ',', ' ') }}%</span>
                            </div>
                            <div class="flex items-center justify-between text-[11px] text-primary/60 mt-1">
                                <span>{{ $seg['stays'] }} séjour(s) · {{ $seg['nights'] }} nuits</span>
                                <span class="font-semibold text-primary">{{ number_format($seg['revenue'] / 100, 0, ',', ' ') }} FCFA</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            @if(!empty($clientsData['topPartners']))
                <div class="pt-3 border-t border-secondary/10">
                    <p class="text-xs font-semibold uppercase tracking-wider text-primary/50 mb-2">Top Entreprises / Conventions partenaires</p>
                    <div class="space-y-1.5">
                        @foreach($clientsData['topPartners'] as $partner)
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-medium text-primary">{{ $partner['name'] }} <span class="text-primary/45">({{ $partner['stays'] }} séjours · {{ $partner['nights'] }} nuits)</span></span>
                                <span class="font-semibold text-primary">{{ number_format($partner['revenue'] / 100, 0, ',', ' ') }} FCFA</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- Provenance géographique --}}
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 p-6 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-heading font-semibold text-primary">Pays & Nationalités les plus présents</h2>
                    <p class="text-xs text-primary/50">Croisement fiche Client (pays/nationalité) & fiche Police Check-in (Guest)</p>
                </div>
                @if($clientsData['unknownGeoCount'] > 0)
                    <span class="text-[11px] px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 font-medium">
                        {{ $clientsData['unknownGeoCount'] }} fiche(s) non renseignée(s)
                    </span>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-secondary/10 text-xs sm:text-sm">
                    <thead class="bg-accent/15 text-[11px] uppercase text-primary/60">
                        <tr>
                            <th class="px-3 py-2 text-left">Pays / Nationalité</th>
                            <th class="px-3 py-2 text-right">Clients</th>
                            <th class="px-3 py-2 text-right">Séjours</th>
                            <th class="px-3 py-2 text-right">Nuitées</th>
                            <th class="px-3 py-2 text-right">CA estimé</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @forelse($clientsData['topCountries'] as $geo)
                            <tr class="hover:bg-accent/10">
                                <td class="px-3 py-2.5 font-medium text-primary">
                                    {{ $geo['label'] }}
                                    @if($geo['continent'])
                                        <span class="ml-1 text-[10px] text-primary/45">{{ $geo['continent'] }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-right text-primary/80">{{ $geo['customers'] }}</td>
                                <td class="px-3 py-2.5 text-right text-primary/80">{{ $geo['stays'] }}</td>
                                <td class="px-3 py-2.5 text-right text-primary/80">{{ $geo['nights'] }}</td>
                                <td class="px-3 py-2.5 text-right font-semibold text-primary">{{ number_format($geo['revenue'] / 100, 0, ',', ' ') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-6 text-center text-primary/45">Aucune provenance géographique enregistrée sur cette période.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if(!empty($clientsData['guestNationalities']))
                <div class="pt-3 border-t border-secondary/10">
                    <p class="text-xs font-semibold uppercase tracking-wider text-primary/50 mb-2">Top nationalités relevées au Check-in (fiches occupants)</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach($clientsData['guestNationalities'] as $gn)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs bg-accent/25 text-primary font-medium">
                                {{ $gn['label'] }} <span class="text-primary/60">({{ $gn['count'] }})</span>
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Top Clients par CA et par Nuitées --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10">
                <h2 class="font-heading font-semibold text-primary">Top Clients par Chiffre d'affaires</h2>
                <p class="text-xs text-primary/50">Classement incluant séjours, restaurant et boutique rattachés</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-secondary/10 text-xs sm:text-sm">
                    <thead class="bg-accent/15 text-[11px] uppercase text-primary/60">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Client</th>
                            <th class="px-4 py-2.5 text-center">Statut</th>
                            <th class="px-4 py-2.5 text-right">Séjours</th>
                            <th class="px-4 py-2.5 text-right">CA généré</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @forelse($clientsData['topByRevenue'] as $client)
                            <tr class="hover:bg-accent/10">
                                <td class="px-4 py-2.5">
                                    <a href="{{ route('customers.show', $client['id']) }}" class="font-semibold text-primary hover:underline">
                                        {{ $client['name'] }}
                                    </a>
                                    <span class="block text-[11px] text-primary/50">{{ $client['origin'] }}{{ $client['partner_name'] ? ' · ' . $client['partner_name'] : '' }}</span>
                                </td>
                                <td class="px-4 py-2.5 text-center">
                                    @if($client['is_recurring'])
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700">Récurrent ({{ $client['lifetime_stays'] }})</span>
                                    @else
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-medium bg-blue-50 text-blue-700">Nouveau</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 text-right text-primary/75">{{ $client['stays'] }} ({{ $client['nights'] }} n.)</td>
                                <td class="px-4 py-2.5 text-right font-bold text-primary">{{ number_format($client['revenue'] / 100, 0, ',', ' ') }} FCFA</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-primary/45">Aucun client actif sur cette période.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10">
                <h2 class="font-heading font-semibold text-primary">Top Clients par Volume de Nuitées</h2>
                <p class="text-xs text-primary/50">Clients les plus présents en hébergement et panier moyen par séjour</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-secondary/10 text-xs sm:text-sm">
                    <thead class="bg-accent/15 text-[11px] uppercase text-primary/60">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Client</th>
                            <th class="px-4 py-2.5 text-right">Nuitées</th>
                            <th class="px-4 py-2.5 text-right">Séjours</th>
                            <th class="px-4 py-2.5 text-right">Panier moy.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @forelse($clientsData['topByNights'] as $client)
                            <tr class="hover:bg-accent/10">
                                <td class="px-4 py-2.5">
                                    <a href="{{ route('customers.show', $client['id']) }}" class="font-semibold text-primary hover:underline">
                                        {{ $client['name'] }}
                                    </a>
                                    <span class="block text-[11px] text-primary/50">{{ $client['origin'] }}</span>
                                </td>
                                <td class="px-4 py-2.5 text-right font-bold text-primary">{{ $client['nights'] }}</td>
                                <td class="px-4 py-2.5 text-right text-primary/75">{{ $client['stays'] }}</td>
                                <td class="px-4 py-2.5 text-right text-primary/80">{{ number_format($client['avg_spend_per_stay'] / 100, 0, ',', ' ') }} FCFA</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-primary/45">Aucun client actif sur cette période.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const clientWhiteBgPlugin = {
    id: 'clientWhiteBg',
    beforeDraw: (chart) => {
        const ctx = chart.canvas.getContext('2d');
        ctx.save();
        ctx.globalCompositeOperation = 'destination-over';
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, chart.canvas.width, chart.canvas.height);
        ctx.restore();
    }
};
window.clientCharts = {};
window.downloadClientChart = function(id, filename) {
    const c = window.clientCharts[id];
    if (!c) return;
    const a = document.createElement('a');
    a.href = c.toBase64Image('image/png', 1.0);
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
};

document.addEventListener('DOMContentLoaded', function() {
    const segments = @json($clientsData['segments']);
    const total = segments.reduce((acc, s) => acc + s.stays, 0);
    const ctx = document.getElementById('segmentChart').getContext('2d');
    window.clientCharts['segmentChart'] = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: segments.map(s => s.label),
            datasets: [{
                data: total > 0 ? segments.map(s => s.stays) : [1],
                backgroundColor: total > 0 ? ['#3b82f6', '#14b8a6', '#f97316'] : ['#e5e7eb'],
                borderWidth: 0,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',
            plugins: {
                legend: { display: false },
                tooltip: { enabled: total > 0, backgroundColor: '#372c24' }
            }
        },
        plugins: [clientWhiteBgPlugin]
    });
});
</script>
@endpush
@endsection
