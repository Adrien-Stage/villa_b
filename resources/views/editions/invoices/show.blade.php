@extends('layouts.hotel')

@section('title', 'Détail de la facture')

@php
    $amount = fn ($value) => number_format((int) $value / 100, 0, ',', ' ');
    $isClient = $type === 'clients';
    $isPosDoc = $isClient && isset($posDocument) && $posDocument !== null;
    $number = $isPosDoc
        ? $posDocument['number']
        : ($isClient ? $invoice->invoice_number : $invoice->number);
    $docDate = $isPosDoc ? $posDocument['date'] : $invoice->invoice_date;
    $title = $isClient ? 'Facture client' : 'Facture fournisseur';
    $service = $isPosDoc
        ? ($posDocument['pos_label'].' · '.$posDocument['service_label'])
        : ($isClient
            ? ($invoice->isComplementaire() ? 'Mini-bar' : 'Hébergement')
            : ($invoice->purchaseOrder?->purchaseRequest?->departmentLabel() ?? 'Service non renseigné'));
    $categoryLabels = [
        'room' => 'Hébergement',
        'restaurant' => 'Restaurant',
        'shop' => 'Boutique',
        'activity' => 'Activité',
        'spa' => 'Spa',
        'housekeeping' => 'Housekeeping',
        'minibar' => 'Mini-bar',
        'laundry' => 'Blanchisserie',
        'discount' => 'Remise',
        'payment' => 'Paiement',
        'penalty' => 'Pénalité',
        'package' => 'Formule',
        'tourist_tax' => 'Taxe de séjour',
        'legacy_tax' => 'Taxe',
    ];
@endphp

@section('content')
<div class="mx-auto max-w-6xl space-y-5">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <a href="{{ $listUrl }}"
                class="mb-3 inline-flex min-h-10 items-center gap-2 rounded-lg pr-2 text-sm font-medium text-primary/65
                    transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                Retour à la liste
            </a>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary/45">{{ $title }}</p>
            <h1 class="mt-1 break-words font-heading text-2xl font-semibold text-primary sm:text-3xl">{{ $number }}</h1>
            <p class="mt-1 text-sm text-primary/60">{{ $service }} · {{ $docDate?->format('d/m/Y') ?? 'Date non renseignée' }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($isClient && !empty($editionKey) && \App\Support\TenantModules::has('ledger'))
                @if(!empty($linkedEntry) && app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry'))
                    <a href="{{ $linkedEntry->isDraft() && app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry.modifier') ? route('accounting.ledger.entry.edit', $linkedEntry) : route('accounting.ledger.entry', $linkedEntry) }}"
                       class="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-primary/25 bg-white px-3 text-xs font-semibold text-primary hover:bg-accent/20">
                        <i data-lucide="notebook-pen" class="w-3.5 h-3.5"></i>
                        Écriture {{ $linkedEntry->number() }} ({{ $linkedEntry->isDraft() ? 'Brouillon' : 'Validée' }})
                    </a>
                @elseif(app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry.creer'))
                    <a href="{{ route('accounting.ledger.entry.create', ['invoice' => $editionKey]) }}"
                       class="inline-flex min-h-8 items-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-semibold text-white hover:bg-surface-dark">
                        <i data-lucide="notebook-pen" class="w-3.5 h-3.5"></i>
                        Passer en écriture comptable
                    </a>
                @endif
            @endif
            <span class="inline-flex min-h-8 w-fit items-center rounded-full bg-accent/25 px-3 text-xs font-semibold text-primary">
                {{ $status }}
            </span>
        </div>
    </header>

    @if($isPosDoc)
        <div class="grid gap-5 lg:grid-cols-[minmax(0,1.7fr)_minmax(18rem,0.9fr)]">
            <div class="space-y-5">
                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">En-tête et origine</h2>
                    <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Client</dt>
                            <dd class="mt-1 text-sm font-medium text-primary">{{ $posDocument['customer_name'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Point de vente / Service</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $posDocument['pos_label'] }} · {{ $posDocument['service_label'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Document d’origine</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $posDocument['origin_label'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Auteur</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $posDocument['author'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Date</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $posDocument['date']?->format('d/m/Y H:i') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Créée le</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $posDocument['created_at']?->format('d/m/Y H:i') ?? '—' }}</dd>
                        </div>
                    </dl>
                    @if(!empty($posDocument['notes']))
                        <p class="mt-4 rounded-lg bg-accent/15 px-3 py-2 text-xs text-primary/70">{{ $posDocument['notes'] }}</p>
                    @endif
                </section>

                <section class="overflow-hidden rounded-2xl border border-secondary/20 bg-white shadow-sm">
                    <div class="border-b border-secondary/15 px-4 py-4 sm:px-5">
                        <h2 class="text-sm font-semibold text-primary">Lignes de facture</h2>
                    </div>
                    @if(empty($posDocument['lines']))
                        <p class="px-5 py-6 text-sm text-primary/60">Aucune ligne détaillée enregistrée.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-accent/15 text-left text-xs font-semibold uppercase tracking-wide text-primary/50">
                                    <tr>
                                        <th class="px-5 py-3">Désignation</th>
                                        <th class="px-4 py-3 text-right">Quantité</th>
                                        <th class="px-4 py-3 text-right">Prix unitaire</th>
                                        <th class="px-5 py-3 text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-secondary/10">
                                    @foreach($posDocument['lines'] as $line)
                                        <tr>
                                            <td class="px-5 py-3">
                                                <p class="font-medium text-primary">{{ $line['description'] }}</p>
                                                <p class="mt-0.5 text-xs text-primary/50">{{ $line['category'] }}</p>
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-primary/75">{{ $line['quantity'] }}</td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-primary/75">{{ $amount($line['unit_price']) }}</td>
                                            <td class="whitespace-nowrap px-5 py-3 text-right font-mono font-medium tabular-nums text-primary">{{ $amount($line['total_price']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">Encaissements rattachés</h2>
                    @if(empty($posDocument['payments']))
                        <p class="mt-4 rounded-lg bg-accent/15 px-3 py-3 text-sm text-primary/60">Aucun encaissement enregistré.</p>
                    @else
                        <ul class="mt-4 divide-y divide-secondary/10">
                            @foreach($posDocument['payments'] as $pmt)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                                    <div>
                                        <p class="text-sm font-medium text-primary">{{ $pmt['method'] }}</p>
                                        <p class="mt-0.5 text-xs text-primary/55">
                                            {{ $pmt['date']?->format('d/m/Y H:i') ?? '—' }}
                                            @if(!empty($pmt['reference'])) · Réf. {{ $pmt['reference'] }} @endif
                                            @if(!empty($pmt['actor'])) · {{ $pmt['actor'] }} @endif
                                        </p>
                                    </div>
                                    <span class="font-mono text-sm font-semibold tabular-nums text-primary">{{ $amount($pmt['amount']) }} FCFA</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <aside class="space-y-5">
                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">Totaux</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">Sous-total HT</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($posDocument['subtotal']) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">Taxes</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($posDocument['tax_amount']) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-secondary/15 pt-3 font-semibold">
                            <dt class="text-primary">Total TTC</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($posDocument['total_amount']) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">Réglé</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($posDocument['paid_amount']) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-secondary/15 pt-3 font-semibold">
                            <dt class="text-primary">Reste à payer</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($posDocument['balance_due']) }} FCFA</dd>
                        </div>
                    </dl>
                </section>
            </aside>
        </div>
    @elseif($isClient)
        @php
            $discount = abs((int) $invoice->items->where('category', 'discount')->sum('total_price'));
        @endphp
        <div class="grid gap-5 lg:grid-cols-[minmax(0,1.7fr)_minmax(18rem,0.9fr)]">
            <div class="space-y-5">
                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">En-tête et origine</h2>
                    <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Client</dt>
                            <dd class="mt-1 text-sm font-medium text-primary">{{ $invoice->customer?->full_name ?? 'Non renseigné' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Service d’origine</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $service }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Document d’origine</dt>
                            <dd class="mt-1 text-sm text-primary">
                                @if($invoice->booking)
                                    Réservation {{ $invoice->booking->booking_number }}
                                @else
                                    Réservation #{{ $invoice->booking_id }}
                                @endif
                            </dd>
                            @if($releveMinibar)
                                <p class="mt-1 text-xs text-primary/55">
                                    Relevé de mini-bar #{{ $releveMinibar->id }} · {{ $releveMinibar->occasionLabel() }}
                                </p>
                            @endif
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Auteur de la facture</dt>
                            <dd class="mt-1 text-sm text-primary">Non enregistré sur la facture</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Date de facture</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->invoice_date?->format('d/m/Y') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Créée le</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->created_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Envoyée le</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->sent_at?->format('d/m/Y H:i') ?? 'Non renseigné' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Mise à jour le</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->updated_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="overflow-hidden rounded-2xl border border-secondary/20 bg-white shadow-sm">
                    <div class="border-b border-secondary/15 px-4 py-4 sm:px-5">
                        <h2 class="text-sm font-semibold text-primary">Lignes de facture</h2>
                    </div>
                    @if($invoice->items->isEmpty())
                        <p class="px-5 py-6 text-sm text-primary/60">Aucune ligne détaillée n’est enregistrée pour cette facture.</p>
                    @else
                        <div class="divide-y divide-secondary/10 md:hidden">
                            @foreach($invoice->items as $item)
                                <article class="space-y-2 px-4 py-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <h3 class="break-words text-sm font-medium text-primary">{{ $item->description }}</h3>
                                            <p class="mt-1 text-xs text-primary/50">{{ $categoryLabels[$item->category] ?? $item->category }}</p>
                                        </div>
                                        <span class="shrink-0 font-mono text-sm font-semibold tabular-nums text-primary">
                                            {{ $amount($item->total_price) }} FCFA
                                        </span>
                                    </div>
                                    <p class="text-xs text-primary/60">
                                        {{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', ' '), '0'), ',') }}
                                        × {{ $amount($item->unit_price) }} FCFA
                                        @if($item->tax_amount > 0)
                                            · TVA {{ rtrim(rtrim(number_format((float) $item->tax_rate, 2, ',', ' '), '0'), ',') }} % ({{ $amount($item->tax_amount) }} FCFA)
                                        @endif
                                    </p>
                                </article>
                            @endforeach
                        </div>
                        <div class="hidden overflow-x-auto md:block">
                            <table class="min-w-full text-sm">
                                <thead class="bg-accent/15 text-left text-xs font-semibold uppercase tracking-wide text-primary/50">
                                    <tr>
                                        <th class="px-5 py-3">Désignation</th>
                                        <th class="px-4 py-3 text-right">Quantité</th>
                                        <th class="px-4 py-3 text-right">Prix unitaire</th>
                                        <th class="px-4 py-3 text-right">Taxes</th>
                                        <th class="px-5 py-3 text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-secondary/10">
                                    @foreach($invoice->items as $item)
                                        <tr>
                                            <td class="px-5 py-3">
                                                <p class="font-medium text-primary">{{ $item->description }}</p>
                                                <p class="mt-0.5 text-xs text-primary/50">{{ $categoryLabels[$item->category] ?? $item->category }}</p>
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-primary/75">{{ $item->quantity }}</td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-primary/75">{{ $amount($item->unit_price) }}</td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right text-xs text-primary/65">
                                                @if($item->tax_amount > 0)
                                                    {{ rtrim(rtrim(number_format((float) $item->tax_rate, 2, ',', ' '), '0'), ',') }} % · {{ $amount($item->tax_amount) }}
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="whitespace-nowrap px-5 py-3 text-right font-mono font-medium tabular-nums text-primary">
                                                {{ $amount($item->total_price) }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">Paiements rattachés</h2>
                    <p class="mt-1 text-xs text-primary/55">Seuls les paiements directement liés à cette facture sont détaillés ici.</p>
                    @if($invoice->payments->isEmpty())
                        <p class="mt-4 rounded-lg bg-accent/15 px-3 py-3 text-sm text-primary/60">
                            Aucun paiement directement rattaché à cette facture.
                        </p>
                    @else
                        <ul class="mt-4 divide-y divide-secondary/10">
                            @foreach($invoice->payments as $payment)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                                    <div>
                                        <p class="text-sm font-medium text-primary">{{ $payment->methodLabel() }} · {{ $payment->status }}</p>
                                        <p class="mt-0.5 text-xs text-primary/55">
                                            {{ $payment->paid_at?->format('d/m/Y H:i') ?? 'Date non renseignée' }}
                                            @if($payment->reference) · Réf. {{ $payment->reference }} @endif
                                            @if($payment->processedBy) · {{ $payment->processedBy->name }} @endif
                                        </p>
                                    </div>
                                    <span class="font-mono text-sm font-semibold tabular-nums text-primary">{{ $amount($payment->amount) }} FCFA</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <aside class="space-y-5">
                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">Totaux</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">Sous-total HT</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->subtotal) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">Remises enregistrées</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">
                                {{ $discount > 0 ? '− ' . $amount($discount) . ' FCFA' : 'Aucune' }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">Taxes</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->tax_amount) }} FCFA</dd>
                        </div>
                        @if($invoice->tourist_tax_amount > 0)
                            <div class="flex justify-between gap-3">
                                <dt class="text-primary/60">Taxe de séjour</dt>
                                <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->tourist_tax_amount) }} FCFA</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-3 border-t border-secondary/15 pt-3 font-semibold">
                            <dt class="text-primary">Total TTC</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->total_amount) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">Réglé (enregistré)</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->paid_amount) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-secondary/15 pt-3 font-semibold">
                            <dt class="text-primary">Reste à payer</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($remainingBalance) }} FCFA</dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">Pièces jointes</h2>
                    @if($pdfAvailable)
                        <a href="{{ route('editions.factures.attachment', array_merge(request()->query(), ['invoice' => $invoice->id])) }}"
                            class="mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg border border-secondary/25
                                px-3 text-sm font-medium text-primary transition-colors hover:bg-accent/15
                                focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                            target="_blank" rel="noopener">
                            <i data-lucide="file-down" class="h-4 w-4" aria-hidden="true"></i>
                            Ouvrir la facture PDF
                        </a>
                    @else
                        <p class="mt-3 text-sm text-primary/60">
                            {{ $invoice->pdf_path ? 'Le PDF est référencé, mais son fichier est indisponible.' : 'Aucune pièce jointe n’est enregistrée.' }}
                        </p>
                    @endif
                </section>
            </aside>
        </div>
    @else
        <div class="grid gap-5 lg:grid-cols-[minmax(0,1.7fr)_minmax(18rem,0.9fr)]">
            <div class="space-y-5">
                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">En-tête et origine</h2>
                    <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Fournisseur</dt>
                            <dd class="mt-1 text-sm font-medium text-primary">{{ $invoice->supplier?->name ?? 'Non renseigné' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Service d’origine</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $service }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Document d’origine</dt>
                            <dd class="mt-1 text-sm text-primary">
                                {{ $invoice->purchaseOrder?->number ?? 'Aucun bon de commande associé' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Auteur</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->createdBy?->name ?? 'Non renseigné' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Date de facture</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->invoice_date?->format('d/m/Y') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Échéance</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->due_date?->format('d/m/Y') ?? 'Non renseignée' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Comptabilisée le</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->posted_at?->format('d/m/Y H:i') ?? 'Non comptabilisée' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Créée le</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->created_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-primary/50">Mise à jour le</dt>
                            <dd class="mt-1 text-sm text-primary">{{ $invoice->updated_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium text-primary/50">Libellé enregistré</dt>
                            <dd class="mt-1 whitespace-pre-line text-sm text-primary">{{ $invoice->label }}</dd>
                        </div>
                        @if($invoice->notes)
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium text-primary/50">Notes enregistrées</dt>
                                <dd class="mt-1 whitespace-pre-line text-sm text-primary/75">{{ $invoice->notes }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>

                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">Lignes de facture</h2>
                    <p class="mt-2 text-sm text-primary/70">
                        Le libellé global enregistré est « {{ $invoice->label }} ». Les lignes avec désignation, quantité et prix unitaire
                        ne sont pas stockées pour les factures fournisseurs.
                    </p>
                    <p class="mt-2 text-xs text-primary/55">Aucune remise distincte ni pièce jointe n’est enregistrée sur ce modèle.</p>
                </section>

                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">Règlements enregistrés au grand livre</h2>
                    @if($supplierPayments->isEmpty())
                        <p class="mt-3 text-sm text-primary/60">Aucun règlement fournisseur n’est rattaché à cette facture.</p>
                    @else
                        <ul class="mt-3 divide-y divide-secondary/10">
                            @foreach($supplierPayments as $payment)
                                @php
                                    $paid = (int) $payment->lines->where('account_code', \App\Models\Account::SUPPLIERS)->sum('debit');
                                    $method = $payment->lines->firstWhere('credit', '>', 0)?->label;
                                @endphp
                                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                                    <div>
                                        <p class="text-sm font-medium text-primary">
                                            @if($method) {{ $method }} · @endif
                                            Écriture {{ $payment->number() }}
                                        </p>
                                        <p class="mt-0.5 text-xs text-primary/55">
                                            {{ $payment->entry_date?->format('d/m/Y') ?? 'Date non renseignée' }}
                                            @if($payment->reference) · Réf. {{ $payment->reference }} @endif
                                        </p>
                                    </div>
                                    <span class="font-mono text-sm font-semibold tabular-nums text-primary">{{ $amount($paid) }} FCFA</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <aside>
                <section class="rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-semibold text-primary">Montants et solde</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">Base hors taxes</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->amount_ht) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-primary/60">TVA</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->amount_vat) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-secondary/15 pt-3 font-semibold">
                            <dt class="text-primary">Total TTC</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->amount_ttc) }} FCFA</dd>
                        </div>
                        @if($invoice->withholding_amount > 0)
                            <div class="flex justify-between gap-3">
                                <dt class="text-primary/60">Retenue à la source</dt>
                                <dd class="whitespace-nowrap font-mono tabular-nums text-primary">− {{ $amount($invoice->withholding_amount) }} FCFA</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-3 font-medium">
                            <dt class="text-primary">Net à payer</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">{{ $amount($invoice->net_payable) }} FCFA</dd>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-secondary/15 pt-3 font-semibold">
                            <dt class="text-primary">Reste à payer</dt>
                            <dd class="whitespace-nowrap font-mono tabular-nums text-primary">
                                {{ $remainingBalance === null ? 'Non comptabilisée' : $amount($remainingBalance) . ' FCFA' }}
                            </dd>
                        </div>
                    </dl>
                    @if($invoice->hasWithholding() && $invoice->withholding_legal_reference)
                        <p class="mt-4 border-t border-secondary/15 pt-3 text-xs leading-relaxed text-primary/55">
                            Référence de retenue : {{ $invoice->withholding_legal_reference }}
                        </p>
                    @endif
                </section>
            </aside>
        </div>
    @endif
</div>
@endsection
