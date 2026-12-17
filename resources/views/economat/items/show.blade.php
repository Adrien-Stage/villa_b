@extends('layouts.hotel')

@section('title', $item->name . ' — Articles')

@section('content')
<div class="max-w-5xl mx-auto">
    <a
        href="{{ route('economat.items.index') }}"
        class="inline-flex items-center gap-1.5 text-sm text-primary/50 hover:text-primary mb-4">
        <i data-lucide="arrow-left" class="w-4 h-4"></i> Retour aux articles
    </a>

    @include('economat.partials.flash')

    <div class="bg-white border border-secondary/20 rounded-xl p-6 mb-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-heading font-semibold text-primary">{{ $item->name }}</h1>
                <p class="text-sm text-primary/50 mt-0.5">
                    {{ $item->category?->name ?? 'Sans catégorie' }}
                    @if($item->reference) · <span class="font-mono">{{ $item->reference }}</span>@endif
                    @if($item->suppliers->isNotEmpty())
                        · Fournisseur(s) : {{ $item->suppliers->pluck('name')->implode(', ') }}
                    @elseif($item->supplier)
                        · Fournisseur : {{ $item->supplier->name }}
                    @endif
                </p>
            </div>
            @php $level = $item->stockLevel(); $decompose = $item->stockDecompose(); @endphp
            <div class="text-right space-y-2">
                <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-sm font-semibold
                    {{ in_array($level, ['out', 'safety'], true) ? 'bg-red-50 text-red-700' : ($level === 'low' ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700') }}">
                    <span class="h-2 w-2 rounded-full {{ in_array($level, ['out', 'safety'], true) ? 'bg-red-500' : ($level === 'low' ? 'bg-amber-500' : 'bg-green-500') }}"></span>
                    {{ rtrim(rtrim(number_format($item->current_stock, 3, ',', ' '), '0'), ',') }} {{ $item->unit }}
                </span>
                @if($decompose)
                    <p class="text-xs text-primary/60">{{ $decompose }}</p>
                @endif
                @droit('economat.items.transformation.voir')
                    <a
                        href="{{ route('economat.items.transformation.show', $item) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-secondary/30 rounded-lg
                            text-xs font-semibold text-primary hover:bg-gray-50">
                        <i data-lucide="boxes" class="w-3.5 h-3.5"></i> Transformation
                    </a>
                @enddroit
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mt-6">
            <div class="bg-gray-50 rounded-lg p-3">
                <p class="text-[11px] uppercase tracking-wider text-primary/50">Stock d'alerte (SA)</p>
                <p class="text-base font-bold text-primary mt-1">{{ rtrim(rtrim(number_format($item->alertStockLevel(), 3, ',', ' '), '0'), ',') }}</p>
            </div>
            <div class="bg-gray-50 rounded-lg p-3">
                <p class="text-[11px] uppercase tracking-wider text-primary/50">Coût moyen (CUMP)</p>
                <p class="text-base font-bold text-primary mt-1">{{ number_format($item->average_cost / 100, 0, ',', ' ') }} <span class="text-xs text-primary/40">F</span></p>
            </div>
            <div class="bg-primary/5 border border-primary/10 rounded-lg p-3">
                <p class="text-[11px] uppercase tracking-wider text-primary/70 font-semibold">Fournisseurs</p>
                <p class="text-base font-bold text-primary mt-1">{{ $item->suppliers->count() }}</p>
                <p class="text-[10px] text-primary/50">Chacun à son prix de livraison</p>
            </div>
            <div class="bg-gray-50 rounded-lg p-3">
                <p class="text-[11px] uppercase tracking-wider text-primary/50">Dernier prix d'achat</p>
                <p class="text-base font-bold text-primary mt-1">{{ number_format($item->last_purchase_price / 100, 0, ',', ' ') }} <span class="text-xs text-primary/40">F</span></p>
            </div>
            <div class="bg-gray-50 rounded-lg p-3">
                <p class="text-[11px] uppercase tracking-wider text-primary/50">Valeur du stock</p>
                <p class="text-base font-bold text-primary mt-1">{{ number_format($item->stockValue() / 100, 0, ',', ' ') }} <span class="text-xs text-primary/40">F</span></p>
            </div>
        </div>

        <section class="mt-5 rounded-xl border border-secondary/20 bg-surface-light/30 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-primary">Politique de réapprovisionnement</h2>
                    <p class="mt-1 text-xs text-primary/60">
                        SA = SS + consommation moyenne par jour × délai de livraison convenu.
                    </p>
                </div>
                @if($item->usesCalculatedAlertStock())
                    <span class="rounded-full bg-green-50 px-2.5 py-1 text-[11px] font-semibold text-green-700">
                        SA calculé : {{ rtrim(rtrim(number_format($item->alertStockLevel(), 3, ',', ' '), '0'), ',') }} {{ $item->unit }}
                    </span>
                @else
                    <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800">
                        Seuil historique utilisé
                    </span>
                @endif
            </div>

            <div class="mt-3 grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                <p class="rounded-lg bg-white px-3 py-2 text-primary/70">
                    SS : <strong class="text-primary">{{ $item->safety_stock === null ? '—' : rtrim(rtrim(number_format((float) $item->safety_stock, 3, ',', ' '), '0'), ',') }} {{ $item->unit }}</strong>
                </p>
                <p class="rounded-lg bg-white px-3 py-2 text-primary/70">
                    Consommation/j : <strong class="text-primary">{{ $item->average_daily_consumption === null ? '—' : rtrim(rtrim(number_format((float) $item->average_daily_consumption, 3, ',', ' '), '0'), ',') }} {{ $item->unit }}</strong>
                </p>
                <p class="rounded-lg bg-white px-3 py-2 text-primary/70">
                    Délai : <strong class="text-primary">{{ $item->supplierDeliveryLeadTimeDays() === null ? 'Non défini' : $item->supplierDeliveryLeadTimeDays() . ' j' }}</strong>
                </p>
                <p class="rounded-lg bg-white px-3 py-2 text-primary/70">
                    Stock cible : <strong class="text-primary">{{ rtrim(rtrim(number_format($item->targetStockLevel(), 3, ',', ' '), '0'), ',') }} {{ $item->unit }}</strong>
                </p>
            </div>

            @droit('economat.items.policy.modifier')
                <form method="POST" action="{{ route('economat.items.policy.modifier', $item) }}"
                    class="mt-4 border-t border-secondary/15 pt-4">
                    @csrf
                    @method('PUT')
                    <p class="mb-3 text-xs text-primary/60">
                        Renseignez ensemble SS et consommation moyenne. Le délai saisi ici prévaut sur celui du
                        fournisseur; sans délai, le seuil historique reste actif.
                    </p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label for="stock-safety-{{ $item->id }}" class="mb-1 block text-xs font-medium text-primary/70">
                                Stock de sécurité (SS)
                            </label>
                            <input id="stock-safety-{{ $item->id }}" name="safety_stock" type="number" min="0"
                                max="999999999" step="0.001"
                                value="{{ old('safety_stock', $item->safety_stock) }}"
                                class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary focus:border-primary focus:outline-none">
                            @error('safety_stock')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="stock-daily-use-{{ $item->id }}" class="mb-1 block text-xs font-medium text-primary/70">
                                Consommation moyenne par jour
                            </label>
                            <input id="stock-daily-use-{{ $item->id }}" name="average_daily_consumption" type="number"
                                min="0" max="999999999" step="0.001"
                                value="{{ old('average_daily_consumption', $item->average_daily_consumption) }}"
                                class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary focus:border-primary focus:outline-none">
                            @error('average_daily_consumption')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="stock-lead-time-{{ $item->id }}" class="mb-1 block text-xs font-medium text-primary/70">
                                Délai convenu (jours)
                            </label>
                            <input id="stock-lead-time-{{ $item->id }}" name="supplier_delivery_lead_time_days"
                                type="number" min="0" max="365" step="1"
                                value="{{ old('supplier_delivery_lead_time_days', $item->supplier_delivery_lead_time_days) }}"
                                class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary focus:border-primary focus:outline-none">
                            @error('supplier_delivery_lead_time_days')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="stock-target-{{ $item->id }}" class="mb-1 block text-xs font-medium text-primary/70">
                                Stock cible / habituel
                            </label>
                            <input id="stock-target-{{ $item->id }}" name="target_stock" type="number" min="0"
                                max="999999999" step="0.001"
                                value="{{ old('target_stock', $item->target_stock) }}"
                                class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-sm text-primary focus:border-primary focus:outline-none">
                            @error('target_stock')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-[11px] text-primary/50">
                            Exemple : SS 50 + 5/j × 10 j = SA 100; cible 250. Cible vide : 2 × SA.
                        </p>
                        <button type="submit"
                            class="inline-flex min-h-10 items-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-surface-dark">
                            Enregistrer la politique
                        </button>
                    </div>
                </form>
            @enddroit
        </section>

        {{-- Où trouver l'article : l'économat le range, et le déplace d'une zone à l'autre. --}}
        <div class="mt-4 flex flex-wrap items-center gap-3 rounded-lg border border-secondary/15 px-4 py-3">
            <i data-lucide="warehouse" class="w-4 h-4 text-primary/50" aria-hidden="true"></i>
            <p class="text-sm text-primary/70">Zone de rangement : <strong class="text-primary">{{ $item->zone?->name ?? 'Sans zone' }}</strong></p>
            @droit('economat.items.zone')
                <form
                    method="POST"
                    action="{{ route('economat.items.zone', $item) }}"
                    class="ml-auto flex items-center gap-2">
                    @csrf @method('PUT')
                    <label for="fiche-zone" class="sr-only">Nouvelle zone de rangement</label>
                    <select
                        id="fiche-zone"
                        name="storage_zone_id"
                        class="px-2.5 py-1.5 text-xs border border-secondary/30 rounded-lg bg-white text-primary
                            outline-none focus:border-primary">
                        <option value="">— Sans zone —</option>
                        @foreach($zones as $z)
                            <option value="{{ $z->id }}" @selected($item->storage_zone_id === $z->id)>{{ $z->name }}</option>
                        @endforeach
                    </select>
                    <button
                        type="submit"
                        class="px-3 py-1.5 border border-secondary/30 rounded-lg text-xs font-semibold text-primary
                            hover:bg-gray-50">Déplacer</button>
                </form>
            @enddroit
        </div>

        @if($item->description)
            <p class="text-sm text-primary/60 mt-4">{{ $item->description }}</p>
        @endif
    </div>

    {{-- Fournisseurs référencés pour cet article --}}
    <div class="bg-white border border-secondary/20 rounded-xl overflow-hidden mb-6" x-data="{ openModal: false }">
        <div class="px-5 py-3.5 border-b border-secondary/15 flex flex-wrap items-center justify-between gap-3
            bg-gray-50/80">
            <div>
                <h2 class="text-sm font-semibold text-primary flex items-center gap-2">
                    <i data-lucide="truck" class="w-4 h-4 text-primary/60"></i> Fournisseurs approvisionnant cet article
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-primary/10
                        text-primary">{{ $item->suppliers->count() }}</span>
                </h2>
                <p class="text-xs text-primary/50 mt-0.5">
                    Prix par {{ $item->shortUnit() }}, du moins cher au plus cher. Une demande d'achat prend le prix du fournisseur choisi ;
                    chaque réception met à jour celui du fournisseur qui livre.
                </p>
            </div>
            @droit('economat.items.suppliers.link')
                <button
                    type="button"
                    @click="openModal = true"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-primary text-white text-xs font-semibold
                        rounded-lg hover:bg-surface-dark transition-colors">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Associer un fournisseur
                </button>
            @enddroit
        </div>

        @if($item->suppliers->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-primary/50">
                <i data-lucide="truck" class="w-8 h-8 mx-auto text-primary/30 mb-2"></i>
                <p class="font-medium">Aucun fournisseur associé pour le moment.</p>
                <p class="text-xs text-primary/40 mt-1">Associez un fournisseur pour définir son prix d'achat convenu.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50/50 text-[11px] font-semibold uppercase tracking-wider text-primary/50
                        border-b border-secondary/10">
                        <tr>
                            <th class="px-5 py-3 text-left">Fournisseur</th>
                            <th class="px-4 py-3 text-left">Contact</th>
                            <th class="px-4 py-3 text-center">Délai</th>
                            <th class="px-5 py-3 text-right">Prix d'achat (FCFA / {{ $item->shortUnit() }})</th>
                            <th class="px-4 py-3 text-right">Dernière livraison</th>
                            <th class="px-4 py-3 text-right"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @php
                            $moinsCher = $item->suppliers->first(fn ($s) => (int) $s->pivot->purchase_price > 0)?->id;
                            // La dernière livraison de chacun : son prix livré, pas une moyenne.
                            $livrees = collect(\App\Support\PrixFournisseurs::comparer($item))->keyBy('id');
                        @endphp
                        @foreach($item->suppliers as $sup)
                            @php
                                $prixConvenu = (int) ($sup->pivot->purchase_price ?? 0) / 100;
                                $derniere = $livrees[$sup->id]['derniere'] ?? null;
                            @endphp
                            <tr class="hover:bg-gray-50/40">
                                <td class="px-5 py-3">
                                    <div class="font-semibold text-primary">{{ $sup->name }}</div>
                                    @if((int) $item->supplier_id === (int) $sup->id)
                                        <span class="inline-flex items-center gap-1 text-[10px] text-emerald-700
                                            font-semibold bg-emerald-50 px-1.5 py-0.2 rounded border border-emerald-200
                                            mt-0.5">Fournisseur principal</span>
                                    @endif
                                    @if($item->suppliers->count() > 1 && $moinsCher === $sup->id)
                                        <span class="inline-flex items-center gap-1 text-[10px] text-sky-700
                                            font-semibold bg-sky-50 px-1.5 py-0.2 rounded border border-sky-200
                                            mt-0.5">Moins cher</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs text-primary/70">
                                    <div>{{ $sup->contact_name ?: '—' }}</div>
                                    <div class="text-[11px] text-primary/50">{{ $sup->phone ?: ($sup->email ?: 'Sans contact') }}</div>
                                </td>
                                <td class="px-4 py-3 text-center text-xs text-primary/60">
                                    {{ $sup->pivot->delivery_lead_time_days ? $sup->pivot->delivery_lead_time_days . ' j' : ($sup->delivery_lead_time_days ? $sup->delivery_lead_time_days . ' j' : '—') }}
                                </td>
                                <td class="px-5 py-3 text-right font-mono font-bold text-primary">
                                    @if($prixConvenu > 0)
                                        {{ number_format($prixConvenu, 0, ',', ' ') }} F
                                    @else
                                        <span class="text-xs font-sans font-semibold text-amber-700">À renseigner</span>
                                    @endif
                                    @if($sup->pivot->priced_at)
                                        <div class="text-[10px] font-sans font-normal text-primary/40">Prix du {{ \Illuminate\Support\Carbon::parse($sup->pivot->priced_at)->format('d/m/Y') }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-xs">
                                    @if($derniere)
                                        {{ number_format($derniere['prix'] / 100, 0, ',', ' ') }} F
                                        <div class="text-[10px] font-sans text-primary/40">le {{ \Illuminate\Support\Carbon::parse($derniere['date'])->format('d/m/Y') }}</div>
                                    @else
                                        <span class="font-sans text-primary/40">Pas encore livré</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    {{-- Les options de la ligne : le menu ⋮, comme tous les tableaux. --}}
                                    <x-menu-actions :label="'Actions pour '.$sup->name" class="inline-block">
                                        <x-table.action :href="route('economat.suppliers.show', $sup)" icon="file-text">Fiche du fournisseur</x-table.action>
                                        @droit('economat.items.suppliers.unlink')
                                            <x-table.action :action="route('economat.items.suppliers.unlink', [$item, $sup])" method="DELETE" icon="unlink" tone="danger"
                                                confirm="Retirer ce fournisseur de l'article ?">Retirer ce fournisseur</x-table.action>
                                        @enddroit
                                    </x-menu-actions>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- Modal associer fournisseur --}}
        <div
            x-show="openModal"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-primary/40 backdrop-blur-xs">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-5 border border-secondary/20">
                <div class="flex items-center justify-between pb-3 border-b border-secondary/15">
                    <h3 class="font-heading font-semibold text-primary">Prix d'un fournisseur</h3>
                    <button type="button" @click="openModal = false" class="text-primary/40 hover:text-primary"><i
                        data-lucide="x"
                        class="w-4 h-4"></i></button>
                </div>
                <form method="POST" action="{{ route('economat.items.suppliers.link', $item) }}" class="space-y-4 pt-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold uppercase text-primary/60 mb-1">Fournisseur *</label>
                        <select
                            name="supplier_id"
                            required
                            class="w-full px-3 py-2 text-sm border border-secondary/30 rounded-lg bg-white text-primary
                                outline-none focus:border-primary">
                            <option value="">Choisir un fournisseur...</option>
                            @foreach($allSuppliers as $s)
                                <option value="{{ $s->id }}">{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-primary/60 mb-1">Prix d'achat (FCFA / {{ $item->shortUnit() }}) *</label>
                        <input
                            type="number"
                            step="1"
                            min="1"
                            name="purchase_price"
                            required
                            placeholder="Ex: 5000"
                            class="w-full px-3 py-2 text-sm font-mono border border-secondary/30 rounded-lg bg-white
                                text-primary outline-none focus:border-primary">
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-secondary/15">
                        <button
                            type="button"
                            @click="openModal = false"
                            class="px-3 py-1.5 text-xs text-primary/60 hover:text-primary">Annuler</button>
                        <button
                            type="submit"
                            class="px-4 py-1.5 bg-primary text-white text-xs font-semibold rounded-lg
                                hover:bg-surface-dark">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Journal des mouvements --}}
    <div class="bg-white border border-secondary/20 rounded-xl overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/20 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-primary flex items-center gap-2">
                <i data-lucide="history" class="w-4 h-4 text-primary/50"></i> Historique des mouvements
            </h2>
            @droit('economat.movements.voir')
                <a
                    href="{{ route('economat.movements.index', ['article' => $item->id, 'du' => '', 'au' => '']) }}"
                    class="text-xs font-semibold text-primary/70 underline
                        hover:text-primary">Fiche de stock complète</a>
            @enddroit
        </div>
        @if($movements->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-primary/40">Aucun mouvement enregistré pour cet article.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50/70">
                        <tr>
                            <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider
                                text-primary/50">Date</th>
                            <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider
                                text-primary/50">Type</th>
                            <th class="px-3 py-3 text-center text-[11px] font-semibold uppercase tracking-wider
                                text-primary/50">Unité</th>
                            <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider
                                text-primary/50">Stock restant</th>
                            <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider
                                text-primary/50">Quantité</th>
                            <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider
                                text-primary/50">Stock Total</th>
                            <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider
                                text-primary/50">Motif</th>
                            <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider
                                text-primary/50">Par</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @foreach($movements as $m)
                            <tr>
                                <td class="px-5 py-2.5 text-primary/50 text-xs whitespace-nowrap">{{ $m->occurred_at?->format('d/m/Y H:i') }}</td>
                                <td class="px-5 py-2.5">
                                    @php
                                        $style = match($m->source_type) {
                                            'adjust_initial' => 'bg-blue-50 text-blue-700 border-blue-200',
                                            'adjust_delivery' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                            'adjust_inventory' => 'bg-amber-50 text-amber-800 border-amber-200',
                                            default => match($m->type) {
                                                'in' => 'bg-green-50 text-green-700 border-green-200',
                                                'out' => 'bg-red-50 text-red-700 border-red-200',
                                                default => 'bg-gray-100 text-gray-600 border-gray-200',
                                            },
                                        };
                                    @endphp
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $style }}">
                                        {{ $m->typeLabel() }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-center font-mono font-bold text-xs
                                    text-primary/70">{{ $item->shortUnit() }}</td>
                                <td class="px-5 py-2.5 text-right text-primary/60">{{ rtrim(rtrim(number_format($m->stockAvant(), 3, ',', ' '), '0'), ',') }}</td>
                                <td class="px-5 py-2.5 text-right font-medium {{ $m->type === 'adjustment' ? 'text-primary/40' : ($m->quantity > 0 ? 'text-green-700' : 'text-red-700') }}">
                                    @if($m->type === 'adjustment')
                                        —
                                    @else
                                        {{ $m->quantity > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($m->quantity, 3, ',', ' '), '0'), ',') }}
                                    @endif
                                </td>
                                <td class="px-5 py-2.5 text-right text-primary/70">
                                    {{ rtrim(rtrim(number_format($m->stock_after, 3, ',', ' '), '0'), ',') }}
                                    @if($m->stockApresDecompose())<span class="block text-[10px] text-primary/45">{{ $m->stockApresDecompose() }}</span>@endif
                                </td>
                                <td class="px-5 py-2.5 text-primary/50 text-xs">
                                    {{ $m->reason }}
                                    @if($m->ouvertures() && $m->source_type !== \App\Models\StockMovement::SOURCE_PACKAGING)<span class="block text-amber-700">{{ ucfirst($m->ouvertures()) }}</span>@endif
                                </td>
                                <td class="px-5 py-2.5 text-primary/50 text-xs">{{ $m->user?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
