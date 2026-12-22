@extends('layouts.hotel')

@section('title', 'Factures clients et fournisseurs')

@section('content')
@php
    $query = request()->query();
    $amount = fn ($value) => number_format((int) $value / 100, 0, ',', ' ');
    $tabLabels = ['clients' => 'Factures clients', 'fournisseurs' => 'Factures fournisseurs'];
@endphp

<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary/45">Éditions · Comptabilité</p>
            <h1 class="font-heading text-2xl font-semibold text-primary sm:text-3xl">Factures clients et fournisseurs</h1>
            <p class="max-w-3xl text-sm text-primary/60">
                Consultez les factures enregistrées par les services. Cette page ne permet aucune modification.
            </p>
        </div>
        <a href="{{ route('editions.index') }}"
            class="inline-flex min-h-11 w-fit items-center rounded-lg border border-secondary/30 px-4 text-sm
                font-medium text-primary/70 transition-colors hover:bg-accent/20 hover:text-primary
                focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
            Autres éditions
        </a>
    </header>

    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $errors->first() }}
        </div>
    @endif

    <nav aria-label="Types de factures" class="flex">
        <div class="inline-flex max-w-full gap-1 overflow-x-auto rounded-xl bg-accent/25 p-1">
            @foreach($tabLabels as $key => $label)
                @php $tabQuery = array_merge($query, ['tab' => $key]); @endphp
                <a href="{{ route('editions.factures.index', $tabQuery) }}"
                    @if($tab === $key) aria-current="page" @endif
                    class="inline-flex min-h-11 shrink-0 items-center rounded-lg px-4 text-sm font-medium transition-colors
                        focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary
                        {{ $tab === $key ? 'bg-white text-primary shadow-sm' : 'text-primary/60 hover:bg-white/70 hover:text-primary' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </nav>

    <section class="rounded-2xl border border-secondary/20 bg-white shadow-sm">
        <div class="border-b border-secondary/15 px-4 py-4 sm:px-5">
            <h2 class="text-sm font-semibold text-primary">Rechercher et filtrer</h2>
            <p class="mt-1 text-xs text-primary/55">Les dates de début et de fin sont incluses dans les résultats.</p>
        </div>
        <form method="GET" action="{{ route('editions.factures.index') }}" x-data="{ loading: false }"
            x-on:submit="loading = true" x-bind:aria-busy="loading"
            class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3 xl:grid-cols-6">
            <input type="hidden" name="tab" value="{{ $tab }}">

            <label class="block sm:col-span-2 xl:col-span-2">
                <span class="mb-1.5 block text-xs font-medium text-primary/70">Numéro ou nom du tiers</span>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"
                    placeholder="Ex. FAC-2026 ou Jean Dupont"
                    class="min-h-11 w-full rounded-lg border border-secondary/30 bg-white px-3 text-sm text-primary
                        placeholder:text-primary/35 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-primary/70">Date précise</span>
                <input type="date" name="date" value="{{ $filters['date'] ?? '' }}"
                    class="min-h-11 w-full rounded-lg border border-secondary/30 bg-white px-3 text-sm text-primary
                        focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-primary/70">Du</span>
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"
                    class="min-h-11 w-full rounded-lg border border-secondary/30 bg-white px-3 text-sm text-primary
                        focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-primary/70">Au</span>
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"
                    class="min-h-11 w-full rounded-lg border border-secondary/30 bg-white px-3 text-sm text-primary
                        focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-primary/70">Service d’origine</span>
                <select name="service"
                    class="min-h-11 w-full rounded-lg border border-secondary/30 bg-white px-3 text-sm text-primary
                        focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                    <option value="">Tous les services</option>
                    @foreach($serviceOptions as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['service'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                    @if(!empty($filters['service']) && !array_key_exists($filters['service'], $serviceOptions))
                        <option value="{{ $filters['service'] }}" selected>Filtre non disponible : {{ $filters['service'] }}</option>
                    @endif
                </select>
            </label>

            @if($tab === 'clients' && !empty($posOptions))
                <label class="block">
                    <span class="mb-1.5 block text-xs font-medium text-primary/70">Point de vente (POS)</span>
                    <select name="pos"
                        class="min-h-11 w-full rounded-lg border border-secondary/30 bg-white px-3 text-sm text-primary
                            focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                        <option value="">Tous les POS</option>
                        @foreach($posOptions as $posKey => $posLabel)
                            <option value="{{ $posKey }}" @selected(($filters['pos'] ?? '') === $posKey)>{{ $posLabel }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            <label class="block sm:col-span-2 xl:col-span-2">
                <span class="mb-1.5 block text-xs font-medium text-primary/70">Statut</span>
                <select name="status"
                    class="min-h-11 w-full rounded-lg border border-secondary/30 bg-white px-3 text-sm text-primary
                        focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                    <option value="">Tous les statuts</option>
                    @foreach($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                    @if(!empty($filters['status']) && !array_key_exists($filters['status'], $statusOptions))
                        <option value="{{ $filters['status'] }}" selected>Filtre non disponible : {{ $filters['status'] }}</option>
                    @endif
                </select>
            </label>

            <div class="flex flex-wrap items-end gap-2 sm:col-span-2 xl:col-span-4">
                <button type="submit"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-white
                        transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    <span x-show="!loading">Appliquer les filtres</span>
                    <span x-cloak x-show="loading" role="status" aria-live="polite">Chargement…</span>
                </button>
                <a href="{{ route('editions.factures.index', ['tab' => $tab]) }}"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-secondary/30 px-4 text-sm
                        font-medium text-primary/70 transition-colors hover:bg-accent/20 hover:text-primary
                        focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    Réinitialiser
                </a>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-secondary/20 bg-white shadow-sm" aria-live="polite">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-secondary/15 px-4 py-4 sm:px-5">
            <h2 class="text-sm font-semibold text-primary">{{ $tabLabels[$tab] }}</h2>
            <p class="text-xs text-primary/55">
                {{ $invoices->total() }} facture{{ $invoices->total() === 1 ? '' : 's' }}
            </p>
        </div>

        @if($invoices->isEmpty())
            <div class="px-5 py-12 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-accent/25 text-primary/55">
                    <i data-lucide="file-search" class="h-5 w-5" aria-hidden="true"></i>
                </div>
                <h3 class="mt-4 text-sm font-semibold text-primary">Aucune facture trouvée</h3>
                <p class="mx-auto mt-1 max-w-md text-sm text-primary/55">
                    Essayez d’élargir la période ou de modifier vos critères de recherche.
                </p>
                <a href="{{ route('editions.factures.index', ['tab' => $tab]) }}"
                    class="mt-4 inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-semibold text-primary
                        hover:bg-accent/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    Effacer les filtres
                </a>
            </div>
        @else
            @if($tab === 'clients')
                @php
                    $groupedByPos = $invoices->getCollection()->groupBy('pos_label');
                @endphp
                <div class="divide-y divide-secondary/15">
                    @foreach($groupedByPos as $posGroupLabel => $groupItems)
                        <div class="bg-accent/15 px-4 py-2.5 sm:px-5 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-primary">{{ $posGroupLabel }}</span>
                                <span class="rounded-full bg-white/80 px-2 py-0.5 text-[11px] font-medium text-primary/70">
                                    {{ $groupItems->count() }} facture{{ $groupItems->count() > 1 ? 's' : '' }}
                                </span>
                            </div>
                            <span class="font-mono text-xs font-semibold tabular-nums text-primary/75">
                                Sous-total affiché : {{ $amount($groupItems->sum('total')) }} FCFA
                            </span>
                        </div>
                        <div class="divide-y divide-secondary/10">
                            @foreach($groupItems as $doc)
                                @php
                                    $statusCode = $doc['status_code'];
                                    $statusLabel = $statusOptions[$statusCode] ?? $statusCode;
                                    $statusStyle = match ($statusCode) {
                                        'paid' => 'bg-emerald-50 text-emerald-800',
                                        'overdue', 'unpaid' => 'bg-amber-50 text-amber-800',
                                        'cancelled' => 'bg-secondary/10 text-primary/55',
                                        default => 'bg-blue-50 text-blue-800',
                                    };
                                    $detailParams = array_merge($query, [
                                        'type' => 'clients',
                                        'invoice' => $doc['edition_key'],
                                    ]);
                                @endphp
                                <a href="{{ route('editions.factures.show', $detailParams) }}"
                                    class="group block px-4 py-4 transition-colors hover:bg-accent/10 focus-visible:outline-2
                                        focus-visible:outline-primary sm:px-5">
                                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1.5fr)_minmax(8rem,0.8fr)_minmax(8rem,0.8fr)] lg:items-center">
                                        <div class="min-w-0">
                                            <p class="truncate font-mono text-sm font-semibold text-primary group-hover:underline">
                                                {{ $doc['number'] }}
                                            </p>
                                            <p class="mt-1 text-xs text-primary/55">Facturée le {{ $doc['date']?->format('d/m/Y') ?? '—' }}</p>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-medium text-primary">{{ $doc['third_party'] }}</p>
                                            <p class="mt-1 truncate text-xs text-primary/55">POS : {{ $doc['pos_label'] }} · {{ $doc['service_label'] }}</p>
                                        </div>
                                        <div class="flex items-center justify-between gap-3 sm:justify-start lg:block">
                                            <span class="text-xs text-primary/55 lg:hidden">Montant TTC</span>
                                            <span class="whitespace-nowrap font-mono text-sm font-semibold tabular-nums text-primary">
                                                {{ $amount($doc['total']) }} FCFA
                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between gap-3 sm:justify-start lg:justify-end">
                                            <span class="text-xs text-primary/55 lg:hidden">Statut</span>
                                            <span class="inline-flex min-h-7 items-center rounded-full px-2.5 text-xs font-medium {{ $statusStyle }}">
                                                {{ $statusLabel }}
                                            </span>
                                        </div>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @else
                <div class="divide-y divide-secondary/10">
                    @foreach($invoices as $invoice)
                        @php
                            $number = $invoice->number;
                            $date = $invoice->invoice_date;
                            $thirdParty = $invoice->supplier?->name ?? 'Fournisseur non renseigné';
                            $service = $invoice->purchaseOrder?->purchaseRequest?->departmentLabel() ?? 'Service non renseigné';
                            $statusCode = $invoice->edition_status;
                            $statusLabel = $statusOptions[$statusCode] ?? $statusCode;
                            $statusStyle = match ($statusCode) {
                                'paid' => 'bg-emerald-50 text-emerald-800',
                                'overdue', 'unpaid' => 'bg-amber-50 text-amber-800',
                                'cancelled' => 'bg-secondary/10 text-primary/55',
                                default => 'bg-blue-50 text-blue-800',
                            };
                            $total = $invoice->amount_ttc;
                            $detailParams = array_merge($query, [
                                'type' => $tab,
                                'invoice' => $invoice->id,
                            ]);
                        @endphp
                        <a href="{{ route('editions.factures.show', $detailParams) }}"
                            class="group block px-4 py-4 transition-colors hover:bg-accent/10 focus-visible:outline-2
                                focus-visible:outline-primary sm:px-5">
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1.5fr)_minmax(8rem,0.8fr)_minmax(8rem,0.8fr)] lg:items-center">
                                <div class="min-w-0">
                                    <p class="truncate font-mono text-sm font-semibold text-primary group-hover:underline">
                                        {{ $number }}
                                    </p>
                                    <p class="mt-1 text-xs text-primary/55">Facturée le {{ $date?->format('d/m/Y') ?? '—' }}</p>
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-primary">{{ $thirdParty }}</p>
                                    <p class="mt-1 truncate text-xs text-primary/55">Service : {{ $service }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-3 sm:justify-start lg:block">
                                    <span class="text-xs text-primary/55 lg:hidden">Montant TTC</span>
                                    <span class="whitespace-nowrap font-mono text-sm font-semibold tabular-nums text-primary">
                                        {{ $amount($total) }} FCFA
                                    </span>
                                </div>
                                <div class="flex items-center justify-between gap-3 sm:justify-start lg:justify-end">
                                    <span class="text-xs text-primary/55 lg:hidden">Statut</span>
                                    <span class="inline-flex min-h-7 items-center rounded-full px-2.5 text-xs font-medium {{ $statusStyle }}">
                                        {{ $statusLabel }}
                                    </span>
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="border-t border-secondary/15">
                {{ $invoices->links() }}
            </div>
        @endif
    </section>
</div>
@endsection
