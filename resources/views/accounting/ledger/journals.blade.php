@extends('layouts.hotel')

@section('title', 'Journaux')

@php
    $fcfa = fn ($c) => number_format($c / 100, 0, ',', ' ');
@endphp

@section('content')
<div x-data="{ openTypeModal: false }">
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-2xl font-semibold text-primary font-heading">Journaux</h1>
        <p class="text-sm text-primary/60 mt-1">{{ $periode['label'] }}</p>
    </div>

    @droit('accounting.ledger.entry.creer')
        <button type="button"
                @click="openTypeModal = true"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-primary text-white text-xs font-semibold hover:bg-surface-dark shadow-sm transition-colors">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            Nouvelle écriture
        </button>
    @enddroit
</div>

{{-- Étape 1 : Modale de sélection du type de pièce avant ouverture du formulaire --}}
@droit('accounting.ledger.entry.creer')
<div x-show="openTypeModal" x-cloak
     @keydown.escape.window="openTypeModal = false"
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4">
    <div @click.outside="openTypeModal = false"
         class="w-full max-w-2xl rounded-2xl bg-white border border-secondary/20 shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-secondary/15 flex items-center justify-between gap-3">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-primary/50">Étape 1 sur 2</p>
                <h2 class="text-base font-semibold text-primary font-heading">Sélectionner le type de pièce à saisir</h2>
            </div>
            <button type="button" @click="openTypeModal = false"
                    class="p-1.5 rounded-lg text-primary/45 hover:text-primary hover:bg-accent/20">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach(\App\Models\Journal::pieceTypes() as $type)
                <a href="{{ route('accounting.ledger.entry.create', ['type' => $type['code']]) }}"
                   class="group flex items-start gap-3 rounded-xl border border-secondary/25 p-4 hover:border-primary hover:bg-accent/15 transition-colors">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary group-hover:bg-primary group-hover:text-white transition-colors">
                        <i data-lucide="{{ $type['icon'] }}" class="w-5 h-5"></i>
                    </span>
                    <span class="min-w-0">
                        <span class="flex items-center gap-2">
                            <span class="text-sm font-semibold text-primary">{{ $type['label'] }}</span>
                            <span class="font-mono text-[10px] font-semibold px-1.5 py-0.5 rounded bg-accent/40 text-primary/75">{{ $type['code'] }}</span>
                        </span>
                        <span class="block text-xs text-primary/60 mt-0.5">{{ $type['description'] }}</span>
                    </span>
                </a>
            @endforeach
        </div>
        <div class="px-5 py-3 bg-accent/10 border-t border-secondary/15 flex items-center justify-between text-xs text-primary/60">
            <span>L’écriture sera verrouillée sur le journal sélectionné.</span>
            <button type="button" @click="openTypeModal = false"
                    class="px-3 py-1.5 rounded-lg border border-secondary/25 bg-white text-primary hover:bg-accent/20">
                Annuler
            </button>
        </div>
    </div>
</div>
@enddroit

@include('accounting.ledger.partials.nav')

@php
    $dateRangeParams = array_filter([
        'from' => request('from'),
        'to' => request('to'),
    ]);
@endphp

<div class="flex flex-wrap items-center gap-1.5 mb-4">
    <a href="{{ route('accounting.ledger.journals', $dateRangeParams) }}"
       class="px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ !$journal ? 'bg-primary text-white' : 'bg-white border border-secondary/25 text-primary/60 hover:text-primary' }}">
        Tous
    </a>
    @foreach($journaux as $j)
        <a href="{{ route('accounting.ledger.journals', array_merge($dateRangeParams, ['journal' => $j->id])) }}"
           class="px-3 py-1.5 rounded-lg text-xs font-medium transition-colors {{ $journal?->id === $j->id ? 'bg-primary text-white' : 'bg-white border border-secondary/25 text-primary/60 hover:text-primary' }}"
           title="{{ $j->label }}">
            <span class="font-mono">{{ $j->code }}</span>
        </a>
    @endforeach
    @if($dateRangeParams !== [])
        <a href="{{ route('accounting.ledger.journals', array_filter(['journal' => $journal?->id])) }}"
           class="ml-auto px-3 py-1.5 rounded-lg text-xs font-medium border border-secondary/25 bg-accent/15 text-primary/75 hover:text-primary hover:bg-accent/30 transition-colors">
            Tout l’exercice
        </a>
    @endif
</div>

<x-table
    :rows="$ecritures"
    empty="Aucune écriture sur cette période."
    empty-icon="book-open"
    caption="Écritures du journal">
    <x-slot:head>
        <x-table.col>Date</x-table.col>
        <x-table.col>Jnl</x-table.col>
        <x-table.col hide="lg">Pièce</x-table.col>
        <x-table.col>Libellé</x-table.col>
        <x-table.col>Statut</x-table.col>
        <x-table.col align="center" hide="xl">Lignes</x-table.col>
        <x-table.col align="right">Montant</x-table.col>
        <x-table.col actions />
    </x-slot:head>

    @foreach($ecritures as $e)
        <x-table.row :href="route('accounting.ledger.entry', $e)" :muted="$e->isReversed()">
            <x-table.cell nowrap class="text-primary/70">{{ $e->entry_date->format('d/m/Y') }}</x-table.cell>
            <x-table.cell><span class="inline-flex rounded bg-accent/40 px-1.5 py-0.5 text-[10px] font-semibold
                text-primary">{{ $e->journal?->code }}</span></x-table.cell>
            <x-table.cell hide="lg" class="font-mono text-primary/70">
                @if($e->piece_number)
                    <span class="inline-flex rounded bg-primary/10 px-1.5 py-0.5 text-[11px] font-semibold text-primary mr-1">{{ $e->piece_number }}</span>
                @endif
                @if($e->invoice_number)
                    <span class="text-primary/65">{{ $e->invoice_number }}</span>
                @elseif(!$e->piece_number)
                    {{ $e->reference ?: '—' }}
                @elseif($e->reference && $e->reference !== $e->piece_number)
                    <span class="text-primary/65">{{ $e->reference }}</span>
                @endif
            </x-table.cell>
            <x-table.cell>
                <a href="{{ route('accounting.ledger.entry', $e) }}" class="text-primary hover:underline">{{ $e->label }}</a>
                @if($e->isReversed())
                    <span class="ml-1 inline-flex rounded bg-red-50 px-1.5 py-0.5 text-[10px] font-semibold
                        text-red-700">extournée</span>
                @elseif($e->isReversal())
                    <span class="ml-1 inline-flex rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold
                        text-amber-700">extourne</span>
                @endif
            </x-table.cell>
            <x-table.cell>
                @if($e->isDraft())
                    <span class="inline-flex rounded bg-amber-50 border border-amber-200 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">Brouillon</span>
                @else
                    <span class="inline-flex rounded bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700">Validée</span>
                @endif
            </x-table.cell>
            <x-table.cell align="center" hide="xl" class="text-primary/50">{{ $e->lines->count() }}</x-table.cell>
            <x-table.cell align="right" nowrap class="font-medium">{{ $fcfa($e->totalDebit()) }}</x-table.cell>
            <x-table.actions :label="'Actions pour l\'écriture '.$e->label">
                <x-table.action :href="route('accounting.ledger.entry', $e)" icon="eye">Ouvrir</x-table.action>
                @if($e->canBeEdited() && app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.entry.modifier'))
                    <x-table.action :href="route('accounting.ledger.entry.edit', $e)" icon="pencil">Modifier</x-table.action>
                @endif
            </x-table.actions>
        </x-table.row>
    @endforeach
</x-table>
</div>
@endsection
