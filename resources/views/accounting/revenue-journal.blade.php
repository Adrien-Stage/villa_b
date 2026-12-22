@extends('layouts.hotel')

@section('title', 'Journal des encaissements')

@php
    $fcfa = fn ($c) => number_format(((int) $c) / 100, 0, ',', ' ') . ' FCFA';
    $fcfaCell = fn ($c) => ((int) $c) !== 0 ? number_format(((int) $c) / 100, 0, ',', ' ') : '—';

    $buckets = [
        \App\Services\RevenueJournal::BUCKET_CASH     => 'Espèces',
        \App\Services\RevenueJournal::BUCKET_MTN      => 'MTN Money',
        \App\Services\RevenueJournal::BUCKET_ORANGE   => 'Orange Money',
        \App\Services\RevenueJournal::BUCKET_CARD     => 'Carte',
        \App\Services\RevenueJournal::BUCKET_TRANSFER => 'Virement',
    ];
    if ($journal['has_legacy_momo_bucket']) {
        $buckets[\App\Services\RevenueJournal::BUCKET_LEGACY_MOMO] = 'Mobile Money (ancien)';
    }
    if ($journal['has_other_bucket']) {
        $buckets[\App\Services\RevenueJournal::BUCKET_OTHER] = 'Autres modes';
    }

    $currentYear = (int) now()->year;
    $yearOptions = range($currentYear + 1, max(2024, $currentYear - 5));
    $canOpenEditions = app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'editions.factures.voir');
@endphp

@section('content')
<div class="mb-4 flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold text-primary font-heading">Journal des encaissements</h1>
        <p class="text-sm text-primary/60 mt-1">
            Détail chronologique des encaissements par facture et par mode de règlement ({{ $period['label'] }}).
        </p>
    </div>

    {{-- Sélecteur de période avancé : Jour (défaut aujourd'hui), Mois, Période du/au, Année --}}
    <div x-data="{ mode: @js($period['mode']) }"
         class="rounded-xl border border-secondary/20 bg-white p-2.5 shadow-sm">
        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex rounded-lg bg-accent/20 p-0.5 text-xs font-medium">
                @foreach(['day' => 'Jour', 'month' => 'Mois', 'range' => 'Période', 'year' => 'Année'] as $key => $lbl)
                    <button type="button"
                            @click="mode = '{{ $key }}'"
                            :class="mode === '{{ $key }}' ? 'bg-white text-primary shadow-sm font-semibold' : 'text-primary/60 hover:text-primary'"
                            class="px-2.5 py-1.5 rounded-md transition-colors">
                        {{ $lbl }}
                    </button>
                @endforeach
            </div>

            @if($period['prev_query'])
                <a href="{{ route('accounting.revenue_journal', $period['prev_query']) }}"
                   class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-secondary/20 text-primary/60 hover:text-primary hover:bg-accent/20"
                   aria-label="Période précédente">
                    <i data-lucide="chevron-left" class="w-4 h-4"></i>
                </a>
            @endif

            <form method="GET" action="{{ route('accounting.revenue_journal') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="mode" :value="mode">

                <template x-if="mode === 'day'">
                    <div class="flex items-center gap-1.5">
                        <input type="date" name="date" value="{{ $period['date'] }}" onchange="this.form.submit()"
                               aria-label="Jour précis"
                               class="h-8 px-2.5 text-xs border border-secondary/25 rounded-lg bg-white text-primary outline-none focus:border-primary">
                        <a href="{{ route('accounting.revenue_journal', ['mode' => 'day', 'date' => now()->toDateString()]) }}"
                           class="h-8 inline-flex items-center px-2.5 text-[11px] font-medium rounded-lg border border-secondary/20 text-primary/70 hover:bg-accent/20">
                            Aujourd'hui
                        </a>
                    </div>
                </template>

                <template x-if="mode === 'month'">
                    <input type="month" name="month" value="{{ $period['month'] }}" onchange="this.form.submit()"
                           aria-label="Mois"
                           class="h-8 px-2.5 text-xs border border-secondary/25 rounded-lg bg-white text-primary outline-none focus:border-primary">
                </template>

                <template x-if="mode === 'range'">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <label class="text-[11px] text-primary/60">Du</label>
                        <input type="date" name="from" value="{{ $period['from']->toDateString() }}"
                               class="h-8 px-2 text-xs border border-secondary/25 rounded-lg bg-white text-primary outline-none focus:border-primary">
                        <label class="text-[11px] text-primary/60">au</label>
                        <input type="date" name="to" value="{{ $period['to']->toDateString() }}"
                               class="h-8 px-2 text-xs border border-secondary/25 rounded-lg bg-white text-primary outline-none focus:border-primary">
                        <button type="submit" class="h-8 px-3 rounded-lg bg-primary text-white text-xs font-semibold hover:opacity-95">
                            Appliquer
                        </button>
                    </div>
                </template>

                <template x-if="mode === 'year'">
                    <select name="year" onchange="this.form.submit()" aria-label="Année"
                            class="h-8 px-2.5 text-xs border border-secondary/25 rounded-lg bg-white text-primary outline-none focus:border-primary">
                        @foreach($yearOptions as $y)
                            <option value="{{ $y }}" @selected((int) $period['year'] === (int) $y)>{{ $y }}</option>
                        @endforeach
                    </select>
                </template>
            </form>

            @if($period['next_query'])
                <a href="{{ route('accounting.revenue_journal', $period['next_query']) }}"
                   class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-secondary/20 text-primary/60 hover:text-primary hover:bg-accent/20"
                   aria-label="Période suivante">
                    <i data-lucide="chevron-right" class="w-4 h-4"></i>
                </a>
            @endif

            <div class="flex flex-wrap items-center gap-1.5 border-l border-secondary/20 pl-2">
                <a href="{{ route('accounting.revenue_journal.export', $period['export_query'] + ['format' => 'impression']) }}"
                   target="_blank" rel="noopener"
                   class="h-8 inline-flex items-center gap-1.5 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs font-medium text-primary hover:bg-accent/20">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Imprimer
                </a>
                <a href="{{ route('accounting.revenue_journal.export', $period['export_query'] + ['format' => 'pdf']) }}"
                   class="h-8 inline-flex items-center gap-1.5 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs font-medium text-primary hover:bg-accent/20">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i> PDF
                </a>
                <a href="{{ route('accounting.revenue_journal.export', $period['export_query'] + ['format' => 'excel']) }}"
                   class="h-8 inline-flex items-center gap-1.5 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs font-medium text-primary hover:bg-accent/20">
                    <i data-lucide="sheet" class="w-3.5 h-3.5"></i> Excel
                </a>
                <a href="{{ route('accounting.revenue_journal.export', $period['export_query'] + ['format' => 'csv']) }}"
                   class="h-8 inline-flex items-center gap-1.5 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs font-medium text-primary hover:bg-accent/20">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i> CSV
                </a>
            </div>
        </div>
    </div>
</div>

@include('accounting.partials.nav')

@if($journal['total'] === 0)
    <div class="bg-white rounded-xl border border-secondary/20 p-10 text-center shadow-sm">
        <p class="text-sm text-primary/50">Aucun encaissement sur {{ $period['label'] }}.</p>
    </div>
@else
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-secondary/20 p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-widest text-primary/40">Total encaissé ({{ count($journal['encaissements']) }} pièce(s))</p>
            <p class="text-2xl font-heading font-bold text-primary mt-1">{{ $fcfa($journal['total']) }}</p>
        </div>
        @foreach(array_slice($journal['par_point_de_vente'], 0, 3, true) as $point => $montant)
            <div class="bg-white rounded-xl border border-secondary/20 p-5 shadow-sm">
                <p class="text-[10px] font-semibold uppercase tracking-widest text-primary/40">{{ $point }}</p>
                <p class="text-xl font-heading font-bold text-primary mt-1">{{ $fcfa($montant) }}</p>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-secondary/20 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-secondary/20 bg-accent/10">
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-primary/50 whitespace-nowrap">Date / Heure</th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-primary/50 whitespace-nowrap">Point de vente</th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-primary/50 whitespace-nowrap">Référence facture</th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-primary/50">Client</th>
                        @foreach($buckets as $bKey => $bLabel)
                            <th class="px-3 py-2.5 text-right text-[11px] font-semibold uppercase tracking-wider text-primary/50 whitespace-nowrap">{{ $bLabel }}</th>
                        @endforeach
                        <th class="px-3 py-2.5 text-right text-[11px] font-semibold uppercase tracking-wider text-primary/70 whitespace-nowrap">Total (FCFA)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    @foreach($journal['encaissements'] as $row)
                        <tr class="hover:bg-accent/5 {{ $row['point_de_vente'] === 'Non rattaché' ? 'bg-amber-50/50' : '' }}">
                            <td class="px-3 py-2.5 whitespace-nowrap text-xs text-primary/70 tabular-nums">
                                {{ $row['paid_at'] ? \Carbon\Carbon::parse($row['paid_at'])->format('d/m/Y H:i') : '—' }}
                            </td>
                            <td class="px-3 py-2.5 whitespace-nowrap text-xs font-medium text-primary">
                                {{ $row['point_de_vente'] }}
                                @if($row['point_de_vente'] === 'Non rattaché')
                                    <span class="block text-[10px] font-normal text-amber-700">recettes sans point de vente</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 whitespace-nowrap text-xs">
                                @if($row['is_pending_invoice'])
                                    <span class="inline-flex items-center rounded-md bg-amber-50 border border-amber-200 px-2 py-0.5 text-[11px] font-medium text-amber-800">
                                        Acompte — en attente de facture
                                    </span>
                                @elseif($row['edition_key'] && $canOpenEditions)
                                    <a href="{{ route('editions.factures.show', ['type' => 'clients', 'invoice' => $row['edition_key']]) }}"
                                       class="font-mono font-semibold text-primary underline decoration-primary/40 hover:decoration-primary">
                                        {{ $row['invoice_ref'] }}
                                    </a>
                                @else
                                    <span class="font-mono font-semibold text-primary">{{ $row['invoice_ref'] ?? '—' }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-xs text-primary/80 max-w-[180px] truncate" title="{{ $row['client'] }}">
                                {{ $row['client'] }}
                            </td>
                            @foreach($buckets as $bKey => $bLabel)
                                <td class="px-3 py-2.5 text-right text-xs tabular-nums {{ $row['bucket'] === $bKey ? 'font-medium text-primary' : 'text-primary/35' }}">
                                    {{ $row['bucket'] === $bKey ? $fcfaCell($row['montant']) : '—' }}
                                </td>
                            @endforeach
                            <td class="px-3 py-2.5 text-right text-xs font-semibold tabular-nums text-primary whitespace-nowrap">
                                {{ $fcfaCell($row['montant']) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-secondary/30 bg-accent/10">
                        <td colspan="4" class="px-3 py-3 text-[11px] font-semibold uppercase tracking-wider text-primary/60">
                            Total période ({{ count($journal['encaissements']) }} encaissement(s))
                        </td>
                        @foreach($buckets as $bKey => $bLabel)
                            <td class="px-3 py-3 text-right text-xs font-semibold tabular-nums text-primary whitespace-nowrap">
                                {{ $fcfaCell($journal['par_bucket'][$bKey] ?? 0) }}
                            </td>
                        @endforeach
                        <td class="px-3 py-3 text-right font-heading font-bold tabular-nums text-primary whitespace-nowrap">
                            {{ $fcfa($journal['total']) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <p class="mt-3 text-[11px] leading-relaxed text-primary/40">
        Une vente de réception rattachée à un règlement n'est comptée qu'une fois : c'est le même
        argent, enregistré deux fois. Les recettes sans point de vente apparaissent sous
        « Non rattaché » plutôt que d'être tues, pour que le total tombe juste.
    </p>
@endif
@endsection
