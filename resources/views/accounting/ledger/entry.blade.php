@extends('layouts.hotel')

@section('title', 'Écriture ' . $entry->id)

@php
    $fcfa = fn ($c) => number_format($c / 100, 0, ',', ' ');
@endphp

@section('content')
<a
    href="{{ route('accounting.ledger.journals') }}"
    class="text-xs text-primary/50 hover:text-primary flex items-center gap-1 mb-4">
    <i data-lucide="arrow-left" class="w-3 h-3"></i> Retour aux journaux
</a>

@if(session('success'))
    <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm
        text-green-700">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm
        text-red-700">{{ session('error') }}</div>
@endif

<div class="bg-white rounded-xl border border-secondary/20 shadow-sm overflow-hidden mb-4">
    <div class="px-5 py-4 border-b border-secondary/15 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-lg font-semibold text-primary font-heading">{{ $entry->label }}</h1>
            <p class="text-xs text-primary/55 mt-1">
                {{ $entry->number() }}
                @if($entry->piece_number) · pièce <span class="font-mono font-semibold text-primary">{{ $entry->piece_number }}</span> @endif
                @if($entry->invoice_number) · facture <span class="font-mono">{{ $entry->invoice_number }}</span> @elseif($entry->reference && $entry->reference !== $entry->piece_number) · réf. <span class="font-mono">{{ $entry->reference }}</span> @endif
                · {{ $entry->entry_date->format('d/m/Y') }}
                @if($entry->due_date) · échéance {{ $entry->due_date->format('d/m/Y') }} @endif
                @if($entry->value_date) · opération du {{ $entry->value_date->format('d/m/Y') }} @endif
                · journal <span class="font-mono">{{ $entry->journal?->code }}</span>
                · {{ $entry->period?->label() }}
            </p>
            <p class="text-[11px] text-primary/50 mt-1">
                @if($entry->createdBy)
                    Créée par <strong>{{ $entry->createdBy->name }}</strong> le {{ $entry->created_at?->format('d/m/Y à H:i') }}
                @endif
                @if($entry->updatedBy && $entry->last_edited_at)
                    · Modifiée par <strong>{{ $entry->updatedBy->name }}</strong> le {{ $entry->last_edited_at->format('d/m/Y à H:i') }}
                @endif
                @if($entry->validatedBy && $entry->posted_at)
                    · Validée par <strong>{{ $entry->validatedBy->name }}</strong> le {{ $entry->posted_at->format('d/m/Y à H:i') }}
                @endif
            </p>
            @if(!empty($invoiceLink))
                <p class="text-xs text-primary/70 mt-1.5">
                    Facture client liée :
                    <span class="font-semibold">{{ $invoiceLink['service_label'] }}</span> —
                    @if(app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'editions.factures.voir'))
                        <a href="{{ route('editions.factures.show', ['type' => $invoiceLink['route_type'] ?? 'clients', 'invoice' => $invoiceLink['edition_key']]) }}"
                           class="font-mono font-semibold text-primary underline hover:no-underline">{{ $invoiceLink['number'] }}</a>
                    @else
                        <span class="font-mono font-semibold">{{ $invoiceLink['number'] }}</span>
                    @endif
                </p>
            @endif
        </div>
        <div class="flex flex-wrap gap-1.5 shrink-0">
            @if($entry->isDraft())
                <span class="inline-flex items-center px-2 py-1 rounded-lg bg-amber-50 text-amber-800 text-[11px] font-semibold">Brouillon modifiable</span>
            @else
                <span class="inline-flex items-center px-2 py-1 rounded-lg bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Validée</span>
            @endif
            @if($entry->isReversed())
                <span class="inline-flex items-center px-2 py-1 rounded-lg bg-red-50 text-red-700 text-[11px]
                    font-semibold">Extournée</span>
            @elseif($entry->isReversal())
                <span class="inline-flex items-center px-2 py-1 rounded-lg bg-amber-50 text-amber-700 text-[11px]
                    font-semibold">Contre-passation</span>
            @endif
            @if($entry->period?->isLocked())
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-accent/40 text-primary/70
                    text-[11px] font-semibold">
                    <i data-lucide="lock" class="w-3 h-3"></i> Période verrouillée
                </span>
            @endif
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-xs">
            <thead class="bg-accent/20 text-primary/45 uppercase tracking-widest text-[10px]">
                <tr>
                    <th class="px-5 py-2.5 text-left font-semibold">Compte</th>
                    <th class="px-3 py-2.5 text-left font-semibold">Type</th>
                    <th class="px-3 py-2.5 text-left font-semibold">Libellé</th>
                    <th class="px-3 py-2.5 text-left font-semibold">Tiers</th>
                    <th class="px-3 py-2.5 text-left font-semibold">Échéance</th>
                    <th class="px-3 py-2.5 text-left font-semibold">Centre</th>
                    <th class="px-3 py-2.5 text-right font-semibold">Débit</th>
                    <th class="px-5 py-2.5 text-right font-semibold">Crédit</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-secondary/10">
                @foreach($entry->lines as $l)
                    <tr class="hover:bg-accent/10">
                        <td class="px-5 py-2 font-mono text-primary whitespace-nowrap">
                            <a
                                href="{{ route('accounting.ledger.general', ['compte' => $l->account_code]) }}"
                                class="hover:underline">{{ $l->account_code }}</a>
                        </td>
                        <td class="px-3 py-2 text-primary/60">{{ ($l->account_kind ?? 'general') === 'tiers' ? 'Tiers' : 'Général' }}</td>
                        <td class="px-3 py-2 text-primary/70">{{ $l->label ?: '—' }}</td>
                        <td class="px-3 py-2 text-primary/60">{{ $l->auxiliary?->full_name ?? $l->auxiliary?->name ?? '—' }}</td>
                        <td class="px-3 py-2 text-primary/60 whitespace-nowrap">{{ $l->due_date?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-3 py-2 text-primary/60">
                            {{ $l->analytic_center ? ($centers[$l->analytic_center] ?? $l->analytic_center) : '—' }}
                        </td>
                        <td class="px-3 py-2 text-right text-primary/80 whitespace-nowrap">{{ $l->debit ? $fcfa($l->debit) : '' }}</td>
                        <td class="px-5 py-2 text-right text-primary/80 whitespace-nowrap">{{ $l->credit ? $fcfa($l->credit) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="bg-accent/20 font-semibold text-primary">
                <tr>
                    <td colspan="6" class="px-5 py-2.5 text-right uppercase tracking-widest text-[10px]">Totaux</td>
                    <td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $fcfa($entry->totalDebit()) }}</td>
                    <td class="px-5 py-2.5 text-right whitespace-nowrap">{{ $fcfa($entry->totalCredit()) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

{{-- Chaînage des extournes --}}
@if($entry->reverses || $entry->reversedBy)
    <div class="mb-4 rounded-xl border border-secondary/20 bg-white p-4 text-xs text-primary/70">
        @if($entry->reverses)
            Cette écriture contre-passe
            <a
                href="{{ route('accounting.ledger.entry', $entry->reverses) }}"
                class="font-semibold text-primary hover:underline">« {{ $entry->reverses->label }} »</a>
            du {{ $entry->reverses->entry_date->format('d/m/Y') }}.
        @endif
        @if($entry->reversedBy)
            Cette écriture a été contre-passée par
            <a
                href="{{ route('accounting.ledger.entry', $entry->reversedBy) }}"
                class="font-semibold text-primary hover:underline">« {{ $entry->reversedBy->label }} »</a>
            du {{ $entry->reversedBy->entry_date->format('d/m/Y') }}.
        @endif
    </div>
@endif

{{-- Actions sur brouillon --}}
@if($entry->isDraft())
    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50/70 p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="text-xs text-amber-900">
            <p class="font-semibold">Ce brouillon n’est pas encore validé au grand livre</p>
            <p class="text-amber-800/90 mt-0.5">Vous pouvez le modifier autant de fois que nécessaire avec traçabilité de chaque modification avant validation.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($entry->canBeEdited() && app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry.modifier'))
                <a href="{{ route('accounting.ledger.entry.edit', $entry) }}"
                   class="px-3.5 py-2 rounded-lg border border-primary/30 bg-white text-xs font-semibold text-primary hover:bg-accent/20 inline-flex items-center gap-1.5">
                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Modifier le brouillon
                </a>
            @endif
            @if(app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry.validate'))
                <form method="POST" action="{{ route('accounting.ledger.entry.validate', $entry) }}">
                    @csrf
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-primary text-xs font-semibold text-white hover:bg-surface-dark shadow-sm">
                        Valider au grand livre
                    </button>
                </form>
            @endif
            @if(app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry.supprimer'))
                <form method="POST" action="{{ route('accounting.ledger.entry.destroy', $entry) }}"
                      onsubmit="return confirm('Supprimer ce brouillon ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="px-3 py-2 rounded-lg border border-red-200 bg-white text-xs font-semibold text-red-700 hover:bg-red-50">
                        Supprimer
                    </button>
                </form>
            @endif
        </div>
    </div>
@endif

{{-- Contre-passation --}}
@if($entry->isPosted() && !$entry->isReversed() && !$entry->isReversal()
    && app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry.reverse'))
    <div class="mb-4 rounded-xl border border-secondary/20 bg-white p-4">
        <h2 class="text-sm font-semibold text-primary mb-1">Contre-passer cette écriture</h2>
        <p class="text-xs text-primary/60 mb-3">
            La correction crée une écriture inverse à la date ouverte sélectionnée. La date d’origine reste visible.
        </p>
        <form
            method="POST"
            action="{{ route('accounting.ledger.entry.reverse', $entry) }}"
            class="flex flex-col sm:flex-row gap-2">
            @csrf
            <label class="sr-only" for="reversal-date">Date comptable de la correction</label>
            <input type="date" name="date" id="reversal-date" value="{{ old('date', today()->toDateString()) }}"
                min="{{ $entry->entry_date->toDateString() }}" max="{{ today()->toDateString() }}" required
                class="rounded-lg border border-secondary/25 bg-white text-sm p-2.5">
            <input type="text" name="reason" required minlength="5" maxlength="255"
                   placeholder="Motif de la correction (obligatoire)"
                   class="w-full rounded-lg border border-secondary/25 bg-white text-sm p-2.5">
            <button
                type="submit"
                class="px-4 py-2.5 bg-primary text-white text-xs font-semibold rounded-lg hover:bg-surface-dark
                    transition-colors shrink-0">
                Contre-passer
            </button>
            @if(app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry.creer'))
                <button
                    type="submit"
                    formaction="{{ route('accounting.ledger.entry.reverse_redraft', $entry) }}"
                    class="px-4 py-2.5 border border-primary/30 bg-accent/15 text-primary text-xs font-semibold rounded-lg hover:bg-accent/30 transition-colors shrink-0">
                    Contre-passer &amp; modifier en brouillon
                </button>
            @endif
        </form>
        @error('reason')<p class="text-xs text-red-500 mt-1.5">{{ $message }}</p>@enderror
        @error('date')<p class="text-xs text-red-500 mt-1.5">{{ $message }}</p>@enderror
    </div>
@endif

@if(isset($auditHistory) && $auditHistory->isNotEmpty())
    <div class="rounded-xl border border-secondary/20 bg-white overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/15">
            <h2 class="text-sm font-semibold text-primary">Historique de saisie et modifications</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-accent/15 text-primary/50 uppercase tracking-wider text-[10px]">
                    <tr>
                        <th class="px-5 py-2 text-left font-semibold">Date &amp; Heure</th>
                        <th class="px-3 py-2 text-left font-semibold">Utilisateur</th>
                        <th class="px-5 py-2 text-left font-semibold">Opération</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    @foreach($auditHistory as $log)
                        <tr>
                            <td class="px-5 py-2 whitespace-nowrap tabular-nums text-primary/70">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                            <td class="px-3 py-2 font-medium text-primary">{{ $log->user?->name ?? 'Système' }}</td>
                            <td class="px-5 py-2 text-primary/75">{{ $log->action }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
