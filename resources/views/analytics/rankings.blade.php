@extends('layouts.hotel')

@section('title', 'Palmarès & Rentabilité des ventes')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">

    @include('analytics.partials.filters', [
        'routeName' => 'analytics.rankings',
        'title' => 'Palmarès & Rentabilité des ventes',
        'subtitle' => 'Activités les plus rentables, Top/Flop articles et services avec marges estimées',
        'printSection' => 'rankings',
        'exportDataset' => 'rankings',
    ])

    {{-- Synthèse comparative par pôle --}}
    <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10">
            <h2 class="font-heading font-semibold text-primary">Comparatif de rentabilité par pôle d'activité</h2>
            <p class="text-xs text-primary/50">
                Les marges estimées utilisent les fiches techniques recettes (Restaurant), fiches coût chambres (Hébergement) et coûts moyens d'économat (Boutique) lorsqu'ils sont renseignés.
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-secondary/15 text-sm">
                <thead class="bg-accent/20 text-xs uppercase tracking-wider text-primary/60">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Pôle d'activité</th>
                        <th class="px-5 py-3 text-right font-semibold">Volume</th>
                        <th class="px-5 py-3 text-right font-semibold">Chiffre d'affaires</th>
                        <th class="px-5 py-3 text-right font-semibold">Coût direct estimé</th>
                        <th class="px-5 py-3 text-right font-semibold">
                            Marge brute estimée
                            <x-kpi-legend label="Marge brute estimée" description="Chiffre d'affaires moins le coût matière / fiche technique configuré. Reste vide si aucun coût n'est saisi." />
                        </th>
                        <th class="px-5 py-3 text-right font-semibold">Taux marge</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    @foreach($rankings['poles'] as $pole)
                        <tr class="hover:bg-accent/10">
                            <td class="px-5 py-3.5 font-semibold text-primary">{{ $pole['label'] }}</td>
                            <td class="px-5 py-3.5 text-right text-primary/75">{{ $pole['volume'] }} {{ $pole['unit'] }}</td>
                            <td class="px-5 py-3.5 text-right font-bold text-primary">{{ number_format($pole['revenue'] / 100, 0, ',', ' ') }} FCFA</td>
                            <td class="px-5 py-3.5 text-right text-primary/70">
                                {{ $pole['cost'] !== null ? number_format($pole['cost'] / 100, 0, ',', ' ') . ' FCFA' : 'Coût non renseigné' }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-semibold {{ ($pole['margin'] ?? 0) >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ $pole['margin'] !== null ? number_format($pole['margin'] / 100, 0, ',', ' ') . ' FCFA' : '—' }}
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                @if($pole['margin_pct'] !== null)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold {{ $pole['margin_pct'] >= 30 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                        {{ number_format($pole['margin_pct'], 1, ',', ' ') }}%
                                    </span>
                                @else
                                    <span class="text-xs text-primary/40">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Restaurant & Bar : Top 10 & Flop 10 --}}
    @php $resto = $rankings['restaurant']; @endphp
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                <div>
                    <h3 class="font-heading font-semibold text-primary">Restaurant & Bar — Top 10 ventes</h3>
                    <p class="text-xs text-primary/50">{{ $resto['total_qty'] }} unité(s) vendue(s) · {{ number_format($resto['total_revenue'] / 100, 0, ',', ' ') }} FCFA</p>
                </div>
                <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-orange-50 text-orange-700">
                    {{ $resto['costed_count'] }}/{{ $resto['items_count'] }} avec fiche coût
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-secondary/10 text-xs sm:text-sm">
                    <thead class="bg-accent/15 text-[11px] uppercase text-primary/60">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Article</th>
                            <th class="px-4 py-2.5 text-right">Qté</th>
                            <th class="px-4 py-2.5 text-right">CA</th>
                            <th class="px-4 py-2.5 text-right">Marge est.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @forelse($resto['top'] as $item)
                            <tr class="hover:bg-accent/10">
                                <td class="px-4 py-2.5 font-medium text-primary">{{ $item['name'] }}</td>
                                <td class="px-4 py-2.5 text-right text-primary/70">{{ $item['qty'] }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold text-primary">{{ number_format($item['revenue'] / 100, 0, ',', ' ') }}</td>
                                <td class="px-4 py-2.5 text-right">
                                    @if($item['margin'] !== null)
                                        <span class="font-medium text-emerald-700">{{ number_format($item['margin'] / 100, 0, ',', ' ') }}</span>
                                        <span class="text-[10px] text-primary/45">({{ $item['margin_pct'] }}%)</span>
                                    @else
                                        <span class="text-[11px] text-primary/40">Coût n/r</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-primary/45">Aucune vente restaurant sur la période.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10">
                <h3 class="font-heading font-semibold text-primary">Restaurant & Bar — Flop 10 (faibles rotations)</h3>
                <p class="text-xs text-primary/50">Articles vendus générant le moins de chiffre d'affaires sur la période</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-secondary/10 text-xs sm:text-sm">
                    <thead class="bg-accent/15 text-[11px] uppercase text-primary/60">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Article</th>
                            <th class="px-4 py-2.5 text-right">Qté</th>
                            <th class="px-4 py-2.5 text-right">CA</th>
                            <th class="px-4 py-2.5 text-right">Marge est.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @forelse($resto['flop'] as $item)
                            <tr class="hover:bg-accent/10">
                                <td class="px-4 py-2.5 font-medium text-primary">{{ $item['name'] }}</td>
                                <td class="px-4 py-2.5 text-right text-primary/70">{{ $item['qty'] }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold text-primary">{{ number_format($item['revenue'] / 100, 0, ',', ' ') }}</td>
                                <td class="px-4 py-2.5 text-right">
                                    @if($item['margin'] !== null)
                                        <span class="font-medium text-primary/80">{{ number_format($item['margin'] / 100, 0, ',', ' ') }}</span>
                                    @else
                                        <span class="text-[11px] text-primary/40">Coût n/r</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-primary/45">Aucune vente restaurant sur la période.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Boutique : Top 10 & Flop 10 --}}
    @php $shop = $rankings['shop']; @endphp
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                <div>
                    <h3 class="font-heading font-semibold text-primary">Boutique — Top 10 produits</h3>
                    <p class="text-xs text-primary/50">{{ $shop['total_qty'] }} article(s) · {{ number_format($shop['total_revenue'] / 100, 0, ',', ' ') }} FCFA</p>
                </div>
                <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-purple-50 text-purple-700">
                    {{ $shop['costed_count'] }}/{{ $shop['items_count'] }} rapproché(s) économat
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-secondary/10 text-xs sm:text-sm">
                    <thead class="bg-accent/15 text-[11px] uppercase text-primary/60">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Produit</th>
                            <th class="px-4 py-2.5 text-right">Qté</th>
                            <th class="px-4 py-2.5 text-right">CA</th>
                            <th class="px-4 py-2.5 text-right">Marge est.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @forelse($shop['top'] as $item)
                            <tr class="hover:bg-accent/10">
                                <td class="px-4 py-2.5 font-medium text-primary">
                                    {{ $item['name'] }}
                                    <span class="block text-[11px] text-primary/45">{{ $item['category'] }}</span>
                                </td>
                                <td class="px-4 py-2.5 text-right text-primary/70">{{ $item['qty'] }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold text-primary">{{ number_format($item['revenue'] / 100, 0, ',', ' ') }}</td>
                                <td class="px-4 py-2.5 text-right">
                                    @if($item['margin'] !== null)
                                        <span class="font-medium text-emerald-700">{{ number_format($item['margin'] / 100, 0, ',', ' ') }}</span>
                                        <span class="text-[10px] text-primary/45">({{ $item['margin_pct'] }}%)</span>
                                    @else
                                        <span class="text-[11px] text-primary/40">Coût n/r</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-primary/45">Aucune vente boutique sur la période.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10">
                <h3 class="font-heading font-semibold text-primary">Boutique — Flop 10 produits</h3>
                <p class="text-xs text-primary/50">Produits vendus à plus faible chiffre d'affaires sur la période</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-secondary/10 text-xs sm:text-sm">
                    <thead class="bg-accent/15 text-[11px] uppercase text-primary/60">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Produit</th>
                            <th class="px-4 py-2.5 text-right">Qté</th>
                            <th class="px-4 py-2.5 text-right">CA</th>
                            <th class="px-4 py-2.5 text-right">Marge est.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @forelse($shop['flop'] as $item)
                            <tr class="hover:bg-accent/10">
                                <td class="px-4 py-2.5 font-medium text-primary">{{ $item['name'] }}</td>
                                <td class="px-4 py-2.5 text-right text-primary/70">{{ $item['qty'] }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold text-primary">{{ number_format($item['revenue'] / 100, 0, ',', ' ') }}</td>
                                <td class="px-4 py-2.5 text-right">
                                    @if($item['margin'] !== null)
                                        <span class="font-medium text-primary/80">{{ number_format($item['margin'] / 100, 0, ',', ' ') }}</span>
                                    @else
                                        <span class="text-[11px] text-primary/40">Coût n/r</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-primary/45">Aucune vente boutique sur la période.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Hébergement (Formules & Catégories) + Services Réception & Banquets --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10">
                <h3 class="font-heading font-semibold text-primary">Hébergement — Formules & Types de chambre</h3>
                <p class="text-xs text-primary/50">Revenu séjours et marge estimée selon les fiches techniques chambres</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-secondary/10 text-xs sm:text-sm">
                    <thead class="bg-accent/15 text-[11px] uppercase text-primary/60">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Formule / Tarif</th>
                            <th class="px-4 py-2.5 text-right">Nuitées</th>
                            <th class="px-4 py-2.5 text-right">CA</th>
                            <th class="px-4 py-2.5 text-right">Marge est.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @forelse($rankings['packages']['by_package'] as $pkg)
                            <tr class="hover:bg-accent/10">
                                <td class="px-4 py-2.5 font-medium text-primary">{{ $pkg['name'] }}</td>
                                <td class="px-4 py-2.5 text-right text-primary/70">{{ $pkg['nights'] }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold text-primary">{{ number_format($pkg['revenue'] / 100, 0, ',', ' ') }}</td>
                                <td class="px-4 py-2.5 text-right">
                                    @if($pkg['margin'] !== null)
                                        <span class="font-medium text-emerald-700">{{ number_format($pkg['margin'] / 100, 0, ',', ' ') }}</span>
                                        <span class="text-[10px] text-primary/45">({{ $pkg['margin_pct'] }}%)</span>
                                    @else
                                        <span class="text-[11px] text-primary/40">Fiche coût n/r</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-primary/45">Aucun séjour sur la période.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-secondary/15 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10">
                <h3 class="font-heading font-semibold text-primary">Services Réception & Banquets</h3>
                <p class="text-xs text-primary/50">Prestations annexes encaissées/facturées et événements salles</p>
            </div>
            <div class="divide-y divide-secondary/10">
                <div class="p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-primary/50 mb-2">Top Services Réception</p>
                    @forelse(array_slice($rankings['services']['reception_items'], 0, 6) as $srv)
                        <div class="flex items-center justify-between py-1.5 text-xs sm:text-sm">
                            <span class="text-primary font-medium">{{ $srv['name'] }} <span class="text-[11px] text-primary/45">({{ $srv['qty'] }})</span></span>
                            <span class="font-semibold text-primary">{{ number_format($srv['revenue'] / 100, 0, ',', ' ') }} FCFA</span>
                        </div>
                    @empty
                        <p class="text-xs text-primary/45 py-2">Aucune prestation réception vendue sur la période.</p>
                    @endforelse
                </div>

                <div class="p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-primary/50 mb-2">Banquets & Salles ({{ $rankings['services']['banquets_count'] }})</p>
                    @forelse(array_slice($rankings['services']['banquets'], 0, 6) as $bq)
                        <div class="flex items-center justify-between py-1.5 text-xs sm:text-sm">
                            <div>
                                <span class="text-primary font-medium">{{ $bq['title'] }}</span>
                                <span class="block text-[11px] text-primary/45">{{ $bq['space'] }} · {{ $bq['event_date'] }} · {{ $bq['covers'] }} couverts</span>
                            </div>
                            <span class="font-semibold text-primary">{{ number_format($bq['revenue'] / 100, 0, ',', ' ') }} FCFA</span>
                        </div>
                    @empty
                        <p class="text-xs text-primary/45 py-2">Aucun banquet sur la période.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

</div>
@endsection
