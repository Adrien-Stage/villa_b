@extends('layouts.hotel')

@section('title', 'Articles')

@section('content')
<div class="max-w-7xl mx-auto"
     x-data="stockItems({{ Js::from($categories->map(fn($c) => ['id' => $c->id, 'name' => $c->name])->values()) }}, {{ Js::from($suppliers->map(fn($s) => ['id' => $s->id, 'name' => $s->name])->values()) }}, {{ Js::from($unites) }}, {{ Js::from($recherche) }}, {{ Js::from($filter) }}, {{ Js::from($zones->where('is_active', true)->map(fn($z) => ['id' => $z->id, 'name' => $z->name])->values()) }}, {{ Js::from($zone?->id ?? request('zone')) }}, {{ Js::from($category?->id ?? request('category')) }})">
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-xl font-heading font-semibold text-primary">Articles</h1>
            <p class="text-sm text-primary/60 mt-0.5">Catalogue du magasin central et niveaux de stock.</p>
        </div>
        <div class="flex items-center gap-2">
            {{-- Le catalogue est tenu par le service achats ; l'économat voit les stocks et transforme. --}}
            @droit('economat.items.export')
                <a
                    href="{{ route('economat.items.export') }}"
                    class="inline-flex items-center gap-2 px-3 py-2 border border-secondary/30 text-primary text-sm
                        font-medium rounded-lg hover:bg-accent/30 transition-colors"
                    title="Exporter les articles en CSV">
                    <i data-lucide="download" class="w-4 h-4"></i> Exporter
                </a>
            @enddroit
            @droit('economat.items.import')
                <button
                    type="button"
                    onclick="document.getElementById('modal-import-stock').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-3 py-2 border border-secondary/30 text-primary text-sm
                        font-medium rounded-lg hover:bg-accent/30 transition-colors"
                    title="Importer des articles depuis un CSV">
                    <i data-lucide="upload" class="w-4 h-4"></i> Importer
                </button>
            @enddroit
            @droit('economat.items.creer')
                <button
                    type="button"
                    @click="openCreate()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-primary text-white text-sm font-medium
                        rounded-lg hover:bg-surface-dark transition-colors">
                    <i data-lucide="plus" class="w-4 h-4"></i> Nouvel article
                </button>
            @enddroit
        </div>
    </div>

    @include('economat.partials.flash')
    <x-csv-import-errors />

    <x-csv-import-modal
        id="modal-import-stock"
        title="Importer des articles (CSV)"
        :action="route('economat.items.import')"
        :template="route('economat.items.export', ['template' => 1])"
        structure="nom;reference;unite;categorie;fournisseur;stock_min;cout_moyen_fcfa;actif;zone_stockage;stock_initial"
        submit-label="Importer les articles">
        <li><strong>nom</strong> obligatoire — les noms déjà existants sont ignorés (pas de doublon)</li>
        <li><strong>categorie</strong>, <strong>fournisseur</strong> et <strong>zone_stockage</strong> optionnels, mais doivent exister s'ils sont renseignés</li>
        <li><strong>stock_initial</strong> facultatif : quantité déjà en magasin, reprise au <strong>cout_moyen_fcfa</strong> (obligatoire dans ce cas). Sans elle, le stock démarre à 0</li>
    </x-csv-import-modal>

    {{-- Barre de filtres et recherche multicritères --}}
    <div class="bg-white border border-secondary/20 rounded-xl p-4 shadow-sm mb-5">
        <form
            method="GET"
            action="{{ route('economat.items.index') }}"
            role="search"
            @submit.prevent="chercher(true)"
            class="flex flex-wrap items-center gap-3">
            {{-- Recherche textuelle --}}
            <div class="relative flex-1 min-w-[220px]">
                <i
                    data-lucide="search"
                    class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-primary/40"
                    aria-hidden="true"></i>
                <input id="recherche-articles" type="search" name="q" value="{{ $recherche }}" autocomplete="off"
                       x-model="recherche" @input="chercher()" @keydown.escape="recherche = ''; chercher(true)"
                       placeholder="Rechercher par nom, référence ou catégorie…"
                       class="w-full rounded-lg border border-secondary/20 bg-white py-2 pl-9 pr-9 text-sm text-primary
                           placeholder:text-primary/40 focus:border-primary focus:outline-none">
                <span x-show="enRecherche" x-cloak class="absolute right-3 top-1/2 -translate-y-1/2" aria-hidden="true">
                    <i
                        data-lucide="loader-circle"
                        class="h-4 w-4 animate-spin text-primary/40 motion-reduce:animate-none"></i>
                </span>
            </div>

            {{-- Filtre par Catégorie --}}
            <div class="w-full sm:w-auto min-w-[190px]">
                <label for="filtre-categorie" class="sr-only">Catégorie</label>
                <select id="filtre-categorie" name="category" x-model="selectedCategory" @change="chercher(true)"
                        class="w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:border-primary {{ $category || request('category') === 'none' ? 'border-primary bg-primary/5 text-primary font-medium' : 'border-secondary/20 bg-white text-primary' }}">
                    <option value="">Toutes les catégories</option>
                    @foreach($categories as $c)
                        <option value="{{ $c->id }}" @selected($category?->is($c) || (string) request('category') === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                    <option value="none" @selected(request('category') === 'none')>Sans catégorie</option>
                </select>
            </div>

            {{-- Filtre par Zone de stockage --}}
            <div class="w-full sm:w-auto min-w-[180px]">
                <label for="filtre-zone" class="sr-only">Zone de stockage</label>
                <select id="filtre-zone" name="zone" x-model="selectedZone" @change="chercher(true)"
                        class="w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:border-primary {{ $zone || request('zone') === 'none' ? 'border-primary bg-primary/5 text-primary font-medium' : 'border-secondary/20 bg-white text-primary' }}">
                    <option value="">Toutes les zones</option>
                    @foreach($zones as $z)
                        <option value="{{ $z->id }}" @selected($zone?->is($z) || (string) request('zone') === (string) $z->id)>{{ $z->name }}{{ $z->is_active ? '' : ' (hors service)' }}</option>
                    @endforeach
                    <option value="none" @selected(request('zone') === 'none')>Sans zone</option>
                </select>
            </div>

            {{-- Filtre rapide seuil / tous --}}
            <div class="flex items-center gap-1.5">
                <input type="hidden" name="filter" x-model="selectedFilter">
                <button type="button" @click="selectedFilter = ''; chercher(true)"
                        class="px-3 py-2 text-xs font-semibold rounded-lg border transition-colors"
                        :class="!selectedFilter ? 'bg-primary text-white border-primary shadow-sm' : 'border-secondary/20 bg-white text-primary/70 hover:bg-gray-50'">
                    Tous
                </button>
                <button type="button" @click="selectedFilter = (selectedFilter === 'alert' ? '' : 'alert'); chercher(true)"
                        class="px-3 py-2 text-xs font-semibold rounded-lg border transition-colors inline-flex
                            items-center gap-1.5"
                        :class="selectedFilter === 'alert' ? 'bg-amber-600 text-white border-amber-600 shadow-sm' : 'border-secondary/20 bg-white text-amber-700 hover:bg-amber-50/50'">
                    <span
                        class="w-2 h-2 rounded-full"
                        :class="selectedFilter === 'alert' ? 'bg-white' : 'bg-amber-500'"></span>
                    Sous le seuil
                </button>
            </div>

            {{-- Bouton réinitialiser si des filtres sont actifs --}}
            @if($category || request('category') || $zone || request('zone') || $filter || $recherche !== '')
                <a
                    href="{{ route('economat.items.index') }}"
                    class="px-3 py-2 text-xs text-primary/60 hover:text-primary underline whitespace-nowrap">
                    Effacer les filtres
                </a>
            @endif
        </form>
    </div>

    <div id="liste-articles" aria-live="polite">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <span class="text-xs text-primary/60">
                <strong>{{ $items->total() }}</strong> article{{ $items->total() > 1 ? 's' : '' }}
                @if($category) · Catégorie : <strong>{{ $category->name }}</strong>@elseif(request('category') === 'none') · <strong>Sans catégorie</strong>@endif
                @if($zone) · Zone : <strong>{{ $zone->name }}</strong>@elseif(request('zone') === 'none') · <strong>Sans zone</strong>@endif
                @if($filter === 'alert') · <span class="text-amber-700 font-medium">Sous le seuil</span>@endif
                @if($recherche !== '') · Recherche : « {{ $recherche }} »@endif
            </span>
        </div>

        <x-table
            :rows="$items"
            :empty="$recherche !== '' ? 'Aucun article ne correspond à « ' . $recherche . ' ».' : ($filter === 'alert' ? 'Aucun article sous le seuil.' : ($category || $zone || request('category') || request('zone') ? 'Aucun article ne correspond aux critères sélectionnés.' : 'Aucun article. Créez-en un pour démarrer le magasin.'))"
            empty-icon="boxes"
            caption="Articles du magasin central">
        <x-slot:head>
            <x-table.col>Article</x-table.col>
            <x-table.col hide="xl">Catégorie</x-table.col>
            <x-table.col hide="sm">Zone</x-table.col>
            <x-table.col align="right">Stock</x-table.col>
            <x-table.col align="center">Unité</x-table.col>
            <x-table.col align="right" hide="lg">Coût moyen</x-table.col>
            <x-table.col align="right">Valeur</x-table.col>
            <x-table.col actions />
        </x-slot:head>

        @foreach($items as $item)
            @php
                $level = $item->stockLevel();
                // Payloads précalculés : un @json multi-clés inline dans un
                // attribut casse le compilateur Blade.
                $editPayload = [
                    'id' => $item->id, 'name' => $item->name, 'reference' => $item->reference,
                    'unit' => $item->unit, 'description' => $item->description,
                    'stock_category_id' => $item->stock_category_id, 'supplier_id' => $item->supplier_id,
                    'min_stock' => (float) $item->min_stock, 'is_active' => (bool) $item->is_active,
                ];
                $adjustPayload = [
                    'id' => $item->id, 'name' => $item->name,
                    'unit' => $item->unit, 'current' => (float) $item->current_stock,
                ];
                $zonePayload = ['id' => $item->id, 'name' => $item->name, 'storage_zone_id' => $item->storage_zone_id];
                $openingPayload = [
                    'id' => $item->id, 'name' => $item->name, 'unit' => $item->unit,
                    'unit_cost' => (int) round($item->average_cost / 100),
                ];
            @endphp
            <x-table.row :muted="! $item->is_active">
                <x-table.cell>
                    <a
                        href="{{ route('economat.items.show', $item) }}"
                        class="font-medium text-primary hover:underline">{{ $item->name }}</a>
                    @if($item->reference)<span class="block font-mono text-[10px] text-primary/45">{{ $item->reference }}</span>@endif
                </x-table.cell>
                <x-table.cell hide="xl" class="text-xs text-primary/60">{{ $item->category?->name ?? '—' }}</x-table.cell>
                <x-table.cell hide="sm" class="text-xs text-primary/60">{{ $item->zone?->name ?? '—' }}</x-table.cell>
                <x-table.cell align="right" nowrap>
                    <span class="inline-flex items-center gap-1.5">
                        <span
                            class="h-2 w-2 rounded-full {{ in_array($level, ['out', 'safety'], true) ? 'bg-red-500' : ($level === 'low' ? 'bg-amber-500' : 'bg-green-500') }}"
                            title="{{ $level === 'safety' ? 'Sous le stock de sécurité' : ($level === 'low' ? 'Sous le stock d’alerte' : ($level === 'out' ? 'Rupture de stock' : 'Stock normal')) }}"
                            aria-hidden="true"></span>
                        <span class="font-medium text-primary font-mono">{{ rtrim(rtrim(number_format($item->current_stock, 3, ',', ' '), '0'), ',') }}</span>
                    </span>
                    @if($item->packagings->isNotEmpty())
                        <span class="block text-[10px] text-primary/50">{{ $item->stockDecompose() }}</span>
                    @endif
                </x-table.cell>
                <x-table.cell align="center" nowrap class="font-mono text-xs font-bold text-primary/70">{{ $item->shortUnit() }}</x-table.cell>
                <x-table.cell align="right" hide="lg" nowrap class="text-primary/70">{{ number_format($item->average_cost / 100, 0, ',', ' ') }}</x-table.cell>
                <x-table.cell align="right" nowrap class="font-medium">{{ number_format($item->stockValue() / 100, 0, ',', ' ') }}</x-table.cell>
                <x-table.actions :label="'Actions pour '.$item->name">
                    <x-table.action :href="route('economat.items.show', $item)" icon="eye">Fiche</x-table.action>
                    @if($item->movements_count === 0)
                        @droit('economat.items.opening')
                            <x-table.action
                                icon="package-plus"
                                x-on:click="openOpening({{ Js::from($openingPayload) }})"
                                title="Reprendre le stock déjà en magasin">Reprise du stock</x-table.action>
                        @enddroit
                    @endif
                    @droit('economat.items.transformation.voir')
                        <x-table.action :href="route('economat.items.transformation.show', $item)" icon="boxes">Transformation</x-table.action>
                    @enddroit
                    @droit('economat.items.zone')
                        <x-table.action icon="warehouse" x-on:click="openZone({{ Js::from($zonePayload) }})">Changer de zone</x-table.action>
                    @enddroit
                    @droit('economat.items.adjust')
                        <x-table.action icon="scale" x-on:click="openAdjust({{ Js::from($adjustPayload) }})">Ajuster le stock</x-table.action>
                    @enddroit
                    @droit('economat.items.modifier')
                        <x-table.action icon="pencil" x-on:click="openEdit({{ Js::from($editPayload) }})">Modifier</x-table.action>
                    @enddroit
                </x-table.actions>
            </x-table.row>
        @endforeach
    </x-table>
    </div>

    {{-- Modal création / édition --}}
    <div
        x-show="open"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(15,2,1,0.5); backdrop-filter:blur(4px);">
        <div class="absolute inset-0" @click="open = false"></div>
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg relative z-10 flex flex-col max-h-[90vh]">
            <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/20">
                <h3
                    class="font-heading font-semibold text-primary"
                    x-text="editing ? 'Modifier l\'article' : 'Nouvel article'"></h3>
                <button type="button" @click="open = false" class="text-primary/30 hover:text-primary"><i
                    data-lucide="x"
                    class="w-5 h-5"></i></button>
            </div>
            <form method="POST" :action="formAction" class="flex flex-col flex-1 min-h-0">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <div class="px-6 py-5 space-y-4 overflow-y-auto">
                    <div>
                        <label class="block text-xs font-medium text-primary/70 mb-1.5">Nom <span class="text-red-500">*</span></label>
                        <input
                            type="text"
                            name="name"
                            x-model="form.name"
                            @input="applyAutoCode()"
                            required
                            maxlength="160"
                            class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                text-primary outline-none focus:border-secondary">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="article-unite" class="block text-xs font-medium text-primary/70 mb-1.5">Unité <span class="text-red-500">*</span></label>
                            <select
                                id="article-unite"
                                name="unit"
                                x-model="form.unit"
                                required
                                class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                    text-primary outline-none focus:border-secondary">
                                <option value="">Choisir…</option>
                                <template x-for="u in unitesProposees" :key="u.value || u">
                                    <option
                                        :value="u.value || u"
                                        x-text="u.label || u"
                                        :selected="(u.value || u) === form.unit"></option>
                                </template>
                            </select>
                            @if(\App\Support\SettingsTabs::peutRegler(auth()->user(), 'economat'))
                                <a
                                    href="{{ route('settings.index', ['tab' => 'economat']) }}"
                                    class="mt-1 inline-block text-[11px] text-primary/50 underline
                                        hover:text-primary">Gérer les unités</a>
                            @endif
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-primary/70 mb-1.5">Référence</label>
                            <input
                                type="text"
                                name="reference"
                                x-model="form.reference"
                                @input="autoCode = false"
                                maxlength="60"
                                class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                    text-primary outline-none focus:border-secondary font-mono">
                        </div>
                    </div>
                    {{-- Les fournisseurs et leurs prix se tiennent au catalogue de chaque fournisseur. --}}
                    <div class="grid grid-cols-1 gap-4" :class="!editing ? 'sm:grid-cols-2' : ''">
                        <div>
                            <label class="block text-xs font-medium text-primary/70 mb-1.5">Catégorie</label>
                            <select
                                name="stock_category_id"
                                x-model="form.stock_category_id"
                                class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                    text-primary outline-none focus:border-secondary">
                                <option value="">—</option>
                                <template x-for="c in categories" :key="c.id"><option :value="c.id" x-text="c.name"></option></template>
                            </select>
                        </div>
                        {{-- La zone se propose à la création ; l'économat la change ensuite. --}}
                        <template x-if="!editing">
                            <div>
                                <label for="article-zone" class="block text-xs font-medium text-primary/70 mb-1.5">Zone de stockage</label>
                                <select
                                    id="article-zone"
                                    name="storage_zone_id"
                                    x-model="form.storage_zone_id"
                                    class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                        text-primary outline-none focus:border-secondary">
                                    <option value="">— Sans zone —</option>
                                    <template x-for="z in zones" :key="z.id"><option
                                        :value="String(z.id)"
                                        x-text="z.name"
                                        :selected="String(z.id) === String(form.storage_zone_id)"></option></template>
                                </select>
                                @if(\App\Support\SettingsTabs::peutRegler(auth()->user(), 'economat'))
                                    <a
                                        href="{{ route('settings.index', ['tab' => 'economat']) }}"
                                        class="mt-1 inline-block text-[11px] text-primary/50 underline
                                            hover:text-primary">Gérer les zones de stockage</a>
                                @endif
                            </div>
                        </template>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-primary/70 mb-1.5">Seuil d'alerte</label>
                            <input
                                type="number"
                                step="0.001"
                                min="0"
                                name="min_stock"
                                x-model="form.min_stock"
                                class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                    text-primary outline-none focus:border-secondary">
                        </div>
                        <div x-show="!editing">
                            <label class="block text-xs font-medium text-primary/70 mb-1.5">Coût moyen initial (FCFA)</label>
                            <input
                                type="number"
                                min="0"
                                name="average_cost"
                                x-model="form.average_cost"
                                class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                    text-primary outline-none focus:border-secondary">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-primary/70 mb-1.5">Description</label>
                        <textarea name="description" x-model="form.description" rows="2" maxlength="500" class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white text-primary outline-none focus:border-secondary"></textarea>
                    </div>
                    <label class="flex items-center gap-2.5 px-3 py-2.5 border border-secondary/30 rounded-lg
                        cursor-pointer">
                        <input type="hidden" name="is_active" :value="form.is_active ? 1 : 0">
                        <input
                            type="checkbox"
                            x-model="form.is_active"
                            class="w-4 h-4 rounded border-secondary/40 text-primary">
                        <span class="text-xs text-primary/80">Article actif</span>
                    </label>
                    <p class="text-[11px] text-primary/40" x-show="!editing">Le stock démarre à 0. Marchandise déjà en magasin : utilisez « Reprise » ; sinon, une réception de bon l'alimente. Les fournisseurs et leurs prix s'ajoutent au catalogue de chaque fournisseur.</p>
                </div>
                <div class="px-6 py-4 border-t border-secondary/20 flex justify-end gap-3 bg-gray-50 rounded-b-2xl">
                    <button
                        type="button"
                        @click="open = false"
                        class="px-4 py-2 text-sm text-primary/60 hover:text-primary">Annuler</button>
                    <button
                        type="submit"
                        class="px-4 py-2 bg-primary text-white text-sm font-medium rounded-lg
                            hover:bg-surface-dark"><span x-text="editing ? 'Enregistrer' : 'Créer'"></span></button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal reprise du stock initial --}}
    <div x-show="openingOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(15,2,1,0.5); backdrop-filter:blur(4px);"
         @keydown.escape.window="openingOpen = false">
        <div class="absolute inset-0" @click="openingOpen = false"></div>
        <div
            class="bg-white rounded-2xl shadow-2xl w-full max-w-md relative z-10"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titre-reprise">
            <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/20">
                <h3 id="titre-reprise" class="font-heading font-semibold text-primary">Reprise du stock initial</h3>
                <button
                    type="button"
                    @click="openingOpen = false"
                    class="text-primary/30 hover:text-primary"
                    aria-label="Fermer"><i
                    data-lucide="x"
                    class="w-5 h-5"></i></button>
            </div>
            <form method="POST" :action="openingAction">
                @csrf
                <div class="px-6 py-5 space-y-4">
                    <p class="text-sm text-primary/70">Article : <strong x-text="opening.name"></strong></p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="reprise-quantite" class="block text-xs font-medium text-primary/70 mb-1.5">Quantité en magasin <span class="text-red-500">*</span></label>
                            <input
                                id="reprise-quantite"
                                type="number"
                                step="0.001"
                                min="0.001"
                                name="quantity"
                                required
                                class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                    text-primary outline-none focus:border-secondary">
                            <p class="text-[11px] text-primary/40 mt-1" x-text="opening.unit"></p>
                        </div>
                        <div>
                            <label for="reprise-cout" class="block text-xs font-medium text-primary/70 mb-1.5">Coût unitaire (FCFA) <span class="text-red-500">*</span></label>
                            <input
                                id="reprise-cout"
                                type="number"
                                step="1"
                                min="1"
                                name="unit_cost"
                                x-model="opening.unit_cost"
                                required
                                class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                    text-primary outline-none focus:border-secondary">
                        </div>
                    </div>
                    <p class="text-[11px] text-primary/50">
                        Une seule fois, avant tout autre mouvement de l'article. Ce coût devient son coût moyen.
                        Au grand livre, la valeur entre par les à-nouveaux du comptable.
                    </p>
                </div>
                <div class="px-6 py-4 border-t border-secondary/20 flex justify-end gap-3 bg-gray-50 rounded-b-2xl">
                    <button
                        type="button"
                        @click="openingOpen = false"
                        class="px-4 py-2 text-sm text-primary/60 hover:text-primary">Annuler</button>
                    <button
                        type="submit"
                        class="px-4 py-2 bg-primary text-white text-sm font-medium rounded-lg
                            hover:bg-surface-dark">Reprendre</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal changement de zone : un geste de l'économat, sans toucher au reste de la fiche --}}
    <div x-show="zoneOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(15,2,1,0.5); backdrop-filter:blur(4px);"
         @keydown.escape.window="zoneOpen = false">
        <div class="absolute inset-0" @click="zoneOpen = false"></div>
        <div
            class="bg-white rounded-2xl shadow-2xl w-full max-w-md relative z-10"
            role="dialog"
            aria-modal="true"
            aria-labelledby="titre-zone">
            <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/20">
                <h3 id="titre-zone" class="font-heading font-semibold text-primary">Changer de zone de rangement</h3>
                <button
                    type="button"
                    @click="zoneOpen = false"
                    class="text-primary/30 hover:text-primary"
                    aria-label="Fermer"><i
                    data-lucide="x"
                    class="w-5 h-5"></i></button>
            </div>
            <form method="POST" :action="zoneAction">
                @csrf @method('PUT')
                <div class="px-6 py-5 space-y-4">
                    <p class="text-sm text-primary/70">Article : <strong x-text="zoneItem.name"></strong></p>
                    <div>
                        <label for="changer-zone" class="block text-xs font-medium text-primary/70 mb-1.5">Se range désormais dans</label>
                        <select
                            id="changer-zone"
                            name="storage_zone_id"
                            x-model="zoneItem.storage_zone_id"
                            class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                text-primary outline-none focus:border-secondary">
                            <option value="">— Sans zone —</option>
                            <template x-for="z in zones" :key="z.id"><option
                                :value="z.id"
                                x-text="z.name"
                                :selected="String(z.id) === String(zoneItem.storage_zone_id)"></option></template>
                        </select>
                        <p class="text-[11px] text-primary/40 mt-1">Le stock ne bouge pas : seule la zone où l'on trouve l'article change.</p>
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-secondary/20 flex justify-end gap-3 bg-gray-50 rounded-b-2xl">
                    <button
                        type="button"
                        @click="zoneOpen = false"
                        class="px-4 py-2 text-sm text-primary/60 hover:text-primary">Annuler</button>
                    <button
                        type="submit"
                        class="px-4 py-2 bg-primary text-white text-sm font-medium rounded-lg
                            hover:bg-surface-dark">Déplacer</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal ajustement de stock --}}
    <div
        x-show="adjustOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(15,2,1,0.5); backdrop-filter:blur(4px);">
        <div class="absolute inset-0" @click="adjustOpen = false"></div>
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md relative z-10">
            <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/20">
                <h3 class="font-heading font-semibold text-primary">Ajuster le stock</h3>
                <button type="button" @click="adjustOpen = false" class="text-primary/30 hover:text-primary"><i
                    data-lucide="x"
                    class="w-5 h-5"></i></button>
            </div>
            <form method="POST" :action="adjustAction">
                @csrf
                <div class="px-6 py-5 space-y-4">
                    <p class="text-sm text-primary/70">Article : <strong x-text="adjust.name"></strong></p>
                    <p class="text-xs text-primary/50">Stock actuel : <span
                        class="font-semibold text-primary"
                        x-text="adjust.current"></span> <span x-text="adjust.unit"></span></p>

                    <div>
                        <label class="block text-xs font-medium text-primary/70 mb-1.5">Type de stock à modifier / Cause <span class="text-red-500">*</span></label>
                        <select
                            name="adjustment_type"
                            x-model="adjust.adjustment_type"
                            required
                            class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                text-primary outline-none focus:border-secondary">
                            <option value="initial_stock">Stock initial (Inventaire de départ)</option>
                            <option value="delivery">Entrée de stock (Livraison fournisseur)</option>
                            <option value="inventory">Ajustement d'inventaire physique (Écart constaté)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-primary/70 mb-1.5">Nouveau stock total <span class="text-red-500">*</span></label>
                        <input
                            type="number"
                            step="0.001"
                            min="0"
                            name="counted_quantity"
                            x-model="adjust.counted"
                            required
                            class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                text-primary outline-none focus:border-secondary">
                        <p class="text-[11px] text-primary/40 mt-1">Le stock de cet article passera directement à cette quantité dans les mouvements.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-primary/70 mb-1.5">Motif / Justification (facultatif)</label>
                        <input
                            type="text"
                            name="reason"
                            maxlength="255"
                            placeholder="Ex: Rectification inventaire initial, BL oublié..."
                            class="w-full px-3 py-2.5 text-sm border border-secondary/30 rounded-lg bg-white
                                text-primary outline-none focus:border-secondary">
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-secondary/20 flex justify-end gap-3 bg-gray-50 rounded-b-2xl">
                    <button
                        type="button"
                        @click="adjustOpen = false"
                        class="px-4 py-2 text-sm text-primary/60 hover:text-primary">Annuler</button>
                    <button
                        type="submit"
                        class="px-4 py-2 bg-primary text-white text-sm font-medium rounded-lg
                            hover:bg-surface-dark">Valider l'ajustement</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function stockItems(categories, suppliers, unites, recherche, filtre, zones, zone, categorie) {
        const storeUrl = @js(route('economat.items.store'));
        const baseUrl = @js(url('/economat/articles'));
        const listeUrl = @js(route('economat.items.index'));
        let minuterie = null;
        let requete = null;
        return {
            categories, suppliers, unites, zones: zones || [],
            recherche: recherche ?? '',
            selectedFilter: filtre ?? '',
            selectedZone: zone !== null && zone !== undefined && zone !== '' ? String(zone) : '',
            selectedCategory: categorie !== null && categorie !== undefined && categorie !== '' ? String(categorie) : '',
            enRecherche: false,
            /**
             * Recharge la liste pour la saisie en cours : la page suivante est
             * demandée au serveur, et seule la liste est remplacée — le champ
             * garde le curseur. Une réponse dépassée par une frappe plus
             * récente est abandonnée.
             */
            chercher(immediat = false) {
                clearTimeout(minuterie);
                minuterie = setTimeout(async () => {
                    const params = new URLSearchParams();
                    if (this.selectedFilter) params.set('filter', this.selectedFilter);
                    if (this.selectedZone) params.set('zone', this.selectedZone);
                    if (this.selectedCategory) params.set('category', this.selectedCategory);
                    if (this.recherche.trim() !== '') params.set('q', this.recherche.trim());
                    const url = listeUrl + (params.toString() ? '?' + params : '');

                    requete?.abort();
                    const courante = requete = new AbortController();
                    this.enRecherche = true;
                    try {
                        const reponse = await fetch(url, { signal: courante.signal, headers: { 'Accept': 'text/html' } });
                        if (!reponse.ok) { window.location = url; return; }
                        const page = new DOMParser().parseFromString(await reponse.text(), 'text/html');
                        const nouvelle = page.getElementById('liste-articles');
                        if (!nouvelle) { window.location = url; return; }
                        document.getElementById('liste-articles').innerHTML = nouvelle.innerHTML;
                        history.replaceState(null, '', url);
                        window.refreshLucideIcons?.();
                    } catch (e) {
                        if (e.name !== 'AbortError') window.location = url;
                    } finally {
                        if (requete === courante) this.enRecherche = false;
                    }
                }, immediat ? 0 : 250);
            },
            open: false, editing: false, formAction: storeUrl, form: {},
            adjustOpen: false, adjustAction: '', adjust: {},
            openingOpen: false, openingAction: '', opening: {},
            zoneOpen: false, zoneAction: '', zoneItem: {},
            autoCode: true,
            blank() {
                let premiere = this.unites.length > 0 ? (this.unites[0].value || this.unites[0]) : '';
                return { id: null, name: '', reference: '', unit: premiere, description: '',
                    stock_category_id: this.selectedCategory !== 'none' ? this.selectedCategory : '',
                    supplier_id: '', min_stock: 0, average_cost: 0, is_active: true,
                    // La zone filtrée, si elle est en service ; sinon la première.
                    storage_zone_id: (this.selectedZone !== 'none' && this.zones.some(z => String(z.id) === String(this.selectedZone))
                        ? String(this.selectedZone)
                        : (this.zones[0]?.id !== undefined ? String(this.zones[0].id) : '')) };
            },
            // L'unité d'un article mise hors service depuis reste proposée pour lui.
            get unitesProposees() {
                let options = this.unites || [];
                let current = this.form.unit;
                if (!current) return options;
                let exists = options.some(u => (u.value || u) === current || (u.short_name || u) === current || (u.name || u) === current);
                if (!exists) {
                    return [...options, { value: current, label: current, short_name: current, name: current }];
                }
                return options;
            },
            // La référence suit le nom tant qu'elle n'a pas été saisie à la main.
            applyAutoCode() { if (this.autoCode) this.form.reference = window.suggestCode(this.form.name || ''); },
            openCreate() { this.form = this.blank(); this.autoCode = true; this.editing = false; this.formAction = storeUrl; this.open = true; },
            openEdit(item) {
                this.form = { ...this.blank(), ...item,
                    reference: item.reference ?? '', description: item.description ?? '',
                    stock_category_id: item.stock_category_id ?? '', supplier_id: item.supplier_id ?? '' };
                this.autoCode = false;
                this.editing = true; this.formAction = `${baseUrl}/${item.id}`; this.open = true;
            },
            openOpening(item) {
                this.opening = { ...item, unit_cost: item.unit_cost || '' };
                this.openingAction = `${baseUrl}/${item.id}/reprise`;
                this.openingOpen = true;
            },
            openZone(item) {
                this.zoneItem = { ...item, storage_zone_id: item.storage_zone_id ?? '' };
                this.zoneAction = `${baseUrl}/${item.id}/zone`;
                this.zoneOpen = true;
            },
            openAdjust(item) {
                this.adjust = { ...item, counted: item.current, adjustment_type: 'initial_stock' };
                this.adjustAction = `${baseUrl}/${item.id}/ajustement`;
                this.adjustOpen = true;
            },
        };
    }
</script>
@endpush
