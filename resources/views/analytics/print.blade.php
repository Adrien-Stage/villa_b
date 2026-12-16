@extends('layouts.hotel')

@section('title', 'Impression Rapport')

@section('content')

@php
    $backRoute = match($section ?? 'overview') {
        'occupancy' => 'analytics.occupancy',
        'clients'   => 'analytics.clients',
        'rankings'  => 'analytics.rankings',
        default     => 'analytics.index',
    };
@endphp

{{-- En-tête --}}
<div class="no-print print:hidden flex items-center justify-between mb-6">
    <div>
        <a href="{{ route($backRoute, array_filter(['period' => $period, 'year' => $year, 'from' => $isCustom ? $customFrom : null, 'to' => $isCustom ? $customTo : null])) }}"
            class="text-xs text-primary/50 hover:text-primary transition-colors flex items-center gap-1 mb-2">
            <i data-lucide="arrow-left" class="w-3 h-3"></i>
            Retour au tableau de bord
        </a>
        <h1 class="font-heading text-2xl font-semibold text-primary">Rapport Analytique</h1>
        <p class="text-sm text-primary/50 mt-0.5">
            Période : {{ $startDate->locale('fr')->isoFormat('D MMM YYYY') }} au {{ $endDate->locale('fr')->isoFormat('D MMM YYYY') }}
        </p>
    </div>

    <div class="flex items-center gap-2">
        <button onclick="window.print()"
            class="flex items-center gap-2 px-4 py-2 bg-white border border-secondary/30 text-primary text-sm
                font-medium rounded-lg hover:bg-accent/20 transition-colors">
            <i data-lucide="printer" class="w-4 h-4"></i>
            Imprimer
        </button>
    </div>
</div>

{{-- Corps du rapport --}}
<div class="bg-white rounded-xl shadow-sm overflow-hidden max-w-4xl" id="report-print">

    {{-- En-tête établissement --}}
    <div class="px-8 py-6 border-b border-secondary/10">
        <div class="flex items-start justify-between">
            <div>
                @php
                    $printTenant = Auth::user()->tenant ?? \App\Models\Tenant::first();
                    $printTenantName = $printTenant?->name ?? 'Villa Boutanga';
                    $printTenantLogo = !empty($printTenant->settings['logo']) ? asset('storage/' . $printTenant->settings['logo']) : asset('images/logo.png');
                    $printTenantAddress = $printTenant?->address ?? 'Bafoussam, Cameroun';
                @endphp
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-12 h-12 rounded-full overflow-hidden border border-secondary/20 flex-shrink-0">
                        <img src="{{ $printTenantLogo }}" alt="{{ $printTenantName }}" class="w-full h-full object-cover">
                    </div>
                    <div>
                        <h2 class="font-heading text-xl font-bold text-primary">{{ $printTenantName }}</h2>
                        <p class="text-xs text-primary/50">Établissement hôtelier</p>
                    </div>
                </div>
                <p class="text-xs text-primary/50">{{ $printTenantAddress }}</p>
            </div>

            <div class="text-right">
                <h3 class="text-lg font-heading font-bold text-primary uppercase tracking-wider">
                    @if(($section ?? 'overview') === 'occupancy')
                        Rapport Hébergement & Occupation
                    @elseif(($section ?? 'overview') === 'clients')
                        Rapport Clientèle & Provenance
                    @elseif(($section ?? 'overview') === 'rankings')
                        Rapport Palmarès & Rentabilité
                    @elseif($department === 'hotel')
                        Rapport Hébergement
                    @elseif($department === 'restaurant')
                        Rapport Restaurant
                    @elseif($department === 'shop')
                        Rapport Boutique
                    @else
                        Rapport Global
                    @endif
                </h3>
                <p class="text-xs font-semibold text-primary/50 mt-2 uppercase tracking-widest">Période</p>
                <p class="text-sm text-primary font-medium">Du {{ $startDate->format('d/m/Y') }} au {{ $endDate->format('d/m/Y') }}</p>
            </div>
        </div>
    </div>

    @if(($section ?? 'overview') === 'occupancy' && $occupancyData)
        @php $s = $occupancyData['summary']; @endphp
        <div class="px-8 py-6 border-b border-secondary/10 grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div>
                <p class="text-xs uppercase text-primary/45">Occupation</p>
                <p class="text-xl font-bold text-primary">{{ $s['rate'] !== null ? number_format($s['rate'], 1, ',', ' ') . '%' : '—' }}</p>
                <p class="text-xs text-primary/50">{{ $s['sold_nights'] }} / {{ $s['available_nights'] }} nuits</p>
            </div>
            <div>
                <p class="text-xs uppercase text-primary/45">ADR</p>
                <p class="text-xl font-bold text-primary">{{ $s['adr'] !== null ? number_format($s['adr'] / 100, 0, ',', ' ') . ' FCFA' : '—' }}</p>
            </div>
            <div>
                <p class="text-xs uppercase text-primary/45">RevPAR</p>
                <p class="text-xl font-bold text-primary">{{ $s['revpar'] !== null ? number_format($s['revpar'] / 100, 0, ',', ' ') . ' FCFA' : '—' }}</p>
            </div>
            <div>
                <p class="text-xs uppercase text-primary/45">DMS</p>
                <p class="text-xl font-bold text-primary">{{ number_format($occupancyData['avg_stay'], 1, ',', ' ') }} nuits</p>
            </div>
        </div>
        <div class="px-8 py-5">
            <h4 class="text-xs font-bold uppercase tracking-wider text-primary/50 mb-3">Détail par type de chambre</h4>
            <table class="w-full text-sm border-collapse">
                <thead>
                    <tr class="border-b border-secondary/20 text-xs uppercase text-primary/50">
                        <th class="py-2 text-left">Type</th>
                        <th class="py-2 text-right">Nuitées</th>
                        <th class="py-2 text-right">TO</th>
                        <th class="py-2 text-right">CA (FCFA)</th>
                        <th class="py-2 text-right">ADR (FCFA)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($occupancyData['byRoomType'] as $rt)
                        <tr class="border-b border-secondary/10">
                            <td class="py-2 font-medium text-primary">{{ $rt['name'] }}</td>
                            <td class="py-2 text-right">{{ $rt['sold_nights'] }} / {{ $rt['available_nights'] }}</td>
                            <td class="py-2 text-right">{{ number_format($rt['occupancy_rate'], 1, ',', ' ') }}%</td>
                            <td class="py-2 text-right">{{ number_format($rt['revenue'] / 100, 0, ',', ' ') }}</td>
                            <td class="py-2 text-right">{{ $rt['adr'] !== null ? number_format($rt['adr'] / 100, 0, ',', ' ') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif(($section ?? 'overview') === 'clients' && $clientsData)
        @php $k = $clientsData['kpis']; @endphp
        <div class="px-8 py-6 border-b border-secondary/10 grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div><p class="text-xs uppercase text-primary/45">Clients actifs</p><p class="text-xl font-bold text-primary">{{ $k['active_customers'] }}</p></div>
            <div><p class="text-xs uppercase text-primary/45">Récurrents</p><p class="text-xl font-bold text-primary">{{ $k['recurring_customers'] }}</p></div>
            <div><p class="text-xs uppercase text-primary/45">Nouveaux</p><p class="text-xl font-bold text-primary">{{ $k['new_customers'] }}</p></div>
            <div><p class="text-xs uppercase text-primary/45">Rétention</p><p class="text-xl font-bold text-primary">{{ number_format($k['retention_rate'], 1, ',', ' ') }}%</p></div>
        </div>
        <div class="px-8 py-5 space-y-6">
            <div>
                <h4 class="text-xs font-bold uppercase tracking-wider text-primary/50 mb-2">Top Clients par CA</h4>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-secondary/20 text-xs uppercase text-primary/50">
                            <th class="py-2 text-left">Client</th>
                            <th class="py-2 text-left">Provenance</th>
                            <th class="py-2 text-right">Séjours</th>
                            <th class="py-2 text-right">CA (FCFA)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($clientsData['topByRevenue'] as $c)
                            <tr class="border-b border-secondary/10">
                                <td class="py-2 font-medium text-primary">{{ $c['name'] }}</td>
                                <td class="py-2 text-primary/70">{{ $c['origin'] }}</td>
                                <td class="py-2 text-right">{{ $c['stays'] }}</td>
                                <td class="py-2 text-right font-semibold">{{ number_format($c['revenue'] / 100, 0, ',', ' ') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @elseif(($section ?? 'overview') === 'rankings' && $rankingsData)
        <div class="px-8 py-5 space-y-6">
            <div>
                <h4 class="text-xs font-bold uppercase tracking-wider text-primary/50 mb-2">Rentabilité par pôle</h4>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-secondary/20 text-xs uppercase text-primary/50">
                            <th class="py-2 text-left">Pôle</th>
                            <th class="py-2 text-right">Volume</th>
                            <th class="py-2 text-right">CA (FCFA)</th>
                            <th class="py-2 text-right">Marge est.</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rankingsData['poles'] as $pole)
                            <tr class="border-b border-secondary/10">
                                <td class="py-2 font-medium text-primary">{{ $pole['label'] }}</td>
                                <td class="py-2 text-right">{{ $pole['volume'] }} {{ $pole['unit'] }}</td>
                                <td class="py-2 text-right font-semibold">{{ number_format($pole['revenue'] / 100, 0, ',', ' ') }}</td>
                                <td class="py-2 text-right">{{ $pole['margin'] !== null ? number_format($pole['margin'] / 100, 0, ',', ' ') . ' (' . $pole['margin_pct'] . '%)' : 'Coût n/r' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        {{-- Vue globale / par département (comportement d'origine préservé) --}}
        <div class="px-8 py-6 border-b border-secondary/10 grid grid-cols-2 lg:grid-cols-4 gap-6">
            @if($department === 'all' || $department === 'hotel')
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-primary/40 mb-2">Hébergement</p>
                <p class="text-2xl font-bold text-primary">{{ number_format($hotelRevenue / 100, 0, ',', ' ') }} <span class="text-xs font-normal">FCFA</span></p>
                <p class="text-xs text-primary/50 mt-1">{{ $bookingsCount }} Réservation(s)</p>
            </div>
            @endif

            @if($department === 'all' || $department === 'restaurant')
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-primary/40 mb-2">Restaurant</p>
                <p class="text-2xl font-bold text-primary">{{ number_format($restaurantRevenue / 100, 0, ',', ' ') }} <span class="text-xs font-normal">FCFA</span></p>
                <p class="text-xs text-primary/50 mt-1">{{ $restaurantOrdersCount }} Commande(s)</p>
            </div>
            @endif

            @if($department === 'all' || $department === 'shop')
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-primary/40 mb-2">Boutique</p>
                <p class="text-2xl font-bold text-primary">{{ number_format($shopRevenue / 100, 0, ',', ' ') }} <span class="text-xs font-normal">FCFA</span></p>
                <p class="text-xs text-primary/50 mt-1">{{ $shopOrdersCount }} Vente(s)</p>
            </div>
            @endif

            @if($department === 'all')
            <div class="lg:border-l lg:border-secondary/20 lg:pl-6">
                <p class="text-xs font-semibold uppercase tracking-widest text-primary/40 mb-2">CA Total</p>
                <p class="text-2xl font-bold text-primary">{{ number_format($totalRevenue / 100, 0, ',', ' ') }} <span class="text-xs font-normal">FCFA</span></p>
            </div>
            @endif
        </div>

        @if($department === 'all')
        <div class="px-8 py-4">
            <div class="grid grid-cols-12 gap-4 py-2 border-b border-secondary/20 mb-1">
                <div class="col-span-6 text-xs font-semibold uppercase tracking-widest text-primary/40">Département</div>
                <div class="col-span-3 text-xs font-semibold uppercase tracking-widest text-primary/40 text-right">Montant (FCFA)</div>
                <div class="col-span-3 text-xs font-semibold uppercase tracking-widest text-primary/40 text-right">Part (%)</div>
            </div>

            <div class="grid grid-cols-12 gap-4 py-3 border-b border-secondary/10 items-center">
                <div class="col-span-6 text-sm text-primary font-medium">Hébergement</div>
                <div class="col-span-3 text-sm text-primary/70 text-right">{{ number_format($hotelRevenue / 100, 0, ',', ' ') }}</div>
                <div class="col-span-3 text-sm font-medium text-primary text-right">{{ $totalRevenue > 0 ? number_format(($hotelRevenue / $totalRevenue) * 100, 1) : 0 }}%</div>
            </div>
            <div class="grid grid-cols-12 gap-4 py-3 border-b border-secondary/10 items-center">
                <div class="col-span-6 text-sm text-primary font-medium">Restaurant</div>
                <div class="col-span-3 text-sm text-primary/70 text-right">{{ number_format($restaurantRevenue / 100, 0, ',', ' ') }}</div>
                <div class="col-span-3 text-sm font-medium text-primary text-right">{{ $totalRevenue > 0 ? number_format(($restaurantRevenue / $totalRevenue) * 100, 1) : 0 }}%</div>
            </div>
            <div class="grid grid-cols-12 gap-4 py-3 border-b border-secondary/10 items-center">
                <div class="col-span-6 text-sm text-primary font-medium">Boutique</div>
                <div class="col-span-3 text-sm text-primary/70 text-right">{{ number_format($shopRevenue / 100, 0, ',', ' ') }}</div>
                <div class="col-span-3 text-sm font-medium text-primary text-right">{{ $totalRevenue > 0 ? number_format(($shopRevenue / $totalRevenue) * 100, 1) : 0 }}%</div>
            </div>
            <div class="grid grid-cols-12 gap-4 py-3 border-b border-secondary/10 items-center">
                <div class="col-span-6 text-sm text-primary font-medium">Banquets & Événements</div>
                <div class="col-span-3 text-sm text-primary/70 text-right">{{ number_format(($banquetRevenue ?? 0) / 100, 0, ',', ' ') }}</div>
                <div class="col-span-3 text-sm font-medium text-primary text-right">{{ $totalRevenue > 0 ? number_format((($banquetRevenue ?? 0) / $totalRevenue) * 100, 1) : 0 }}%</div>
            </div>

            <div class="grid grid-cols-12 gap-4 py-4 items-center bg-accent/5 rounded-lg mt-2 px-2">
                <div class="col-span-6 text-sm font-bold text-primary">TOTAL GÉNÉRAL</div>
                <div class="col-span-3 text-sm font-bold text-primary text-right">{{ number_format($totalRevenue / 100, 0, ',', ' ') }}</div>
                <div class="col-span-3 text-sm font-bold text-primary text-right">100%</div>
            </div>
        </div>
        @endif
    @endif

    {{-- Pied de page --}}
    <div class="px-8 py-4 border-t border-secondary/10 bg-accent/5 mt-6">
        <p class="text-xs text-primary/40 text-center">
            Document généré automatiquement par le système analytique {{ $printTenantName }}. Usage interne uniquement.
        </p>
        <p class="text-[10px] text-primary/30 text-center mt-1">
            Généré le {{ now()->format('d/m/Y à H:i') }} par {{ auth()->user()->name }}
        </p>
    </div>
</div>

<style>
    @page { size: A4 portrait; margin: 0mm !important; }
    @media print {
        html, body { background: #ffffff !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
        .no-print, header, aside, nav, button { display: none !important; }
        #report-print { margin: 0 auto !important; padding: 10mm 14mm !important; -webkit-box-decoration-break: clone; box-decoration-break: clone; width: 100% !important; max-width: 100% !important; box-shadow: none !important; border-radius: 0 !important; border: none !important; }
    }
</style>

@push('scripts')
<script>
    window.onload = function() {
        setTimeout(() => { window.print(); }, 500);
    };
</script>
@endpush
@endsection
