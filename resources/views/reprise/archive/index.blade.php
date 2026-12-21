@extends('layouts.hotel')

@section('title', 'Archive historique (lecture seule)')

@section('content')
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="font-heading text-2xl font-semibold text-primary">Archive historique (lecture seule)</h1>
        <p class="mt-0.5 text-sm text-primary/55">
            Pièces antérieures à la bascule : consultation et justificatifs sans aucune écriture sur les soldes actuels.
        </p>
    </div>
    <div class="flex gap-2">
        @droit('reprise.archive.export')
            <a href="{{ route('reprise.archive.export', request()->query()) }}"
               class="rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
                Exporter CSV
            </a>
        @enddroit
        <a href="{{ route('reprise.dossiers.index') }}"
           class="rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
            Dossiers de reprise
        </a>
    </div>
</div>

@include('reprise.partials.flash')

@droit('reprise.archive.creer')
    <form method="POST" action="{{ route('reprise.archive.store') }}" enctype="multipart/form-data"
          class="mb-6 grid grid-cols-1 gap-3 rounded-xl border border-secondary/15 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-3">
        @csrf
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Type de pièce *</label>
            <select name="document_type" required class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
                @foreach($types as $k => $v)
                    <option value="{{ $k }}">{{ $v }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Date du document *</label>
            <input type="date" name="document_date" required value="{{ now()->toDateString() }}" class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Numéro de document *</label>
            <input type="text" name="external_number" required placeholder="Ex : FAC-2024-091" class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Client / Fournisseur</label>
            <input type="text" name="third_party_name" placeholder="Nom du tiers" class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Montant indicatif (FCFA)</label>
            <input type="number" step="1" min="0" name="total_fcfa" placeholder="0" class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Origine</label>
            <input type="text" name="source_origin" value="archive_manuelle" class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div class="lg:col-span-2">
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Résumé / Observations</label>
            <input type="text" name="summary" placeholder="Note consultative sans impact sur les soldes" class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div class="flex flex-col justify-between gap-2">
            <div>
                <label class="mb-1 block text-[11px] font-semibold text-primary/70">Scan / Justificatif privé</label>
                <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,.xlsx,.xls" class="w-full text-xs">
            </div>
            <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">Classer en archive</button>
        </div>
    </form>
@enddroit

<form method="GET" action="{{ route('reprise.archive.index') }}" class="mb-4 flex flex-wrap gap-2">
    <select name="document_type" onchange="this.form.submit()" class="rounded-lg border border-secondary/30 bg-white px-3 py-1.5 text-xs">
        <option value="">Tous les types</option>
        @foreach($types as $k => $v)
            <option value="{{ $k }}" @selected(request('document_type') === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <input type="date" name="date_from" value="{{ request('date_from') }}" class="rounded-lg border border-secondary/30 bg-white px-2.5 py-1.5 text-xs">
    <input type="date" name="date_to" value="{{ request('date_to') }}" class="rounded-lg border border-secondary/30 bg-white px-2.5 py-1.5 text-xs">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="N°, tiers ou origine..." class="rounded-lg border border-secondary/30 bg-white px-3 py-1.5 text-xs">
    <button type="submit" class="rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white">Rechercher</button>
</form>

<x-table :rows="$archives" empty="Aucune archive historique enregistrée." empty-icon="archive" caption="Archive historique">
    <x-slot:head>
        <x-table.col>Date</x-table.col>
        <x-table.col>Numéro &amp; Origine</x-table.col>
        <x-table.col hide="sm">Type</x-table.col>
        <x-table.col hide="md">Tiers</x-table.col>
        <x-table.col align="right">Montant</x-table.col>
        <x-table.col actions />
    </x-slot:head>
    @foreach($archives as $arc)
        <x-table.row :href="route('reprise.archive.show', $arc)">
            <x-table.cell nowrap>{{ $arc->document_date?->format('d/m/Y') }}</x-table.cell>
            <x-table.cell>
                <a href="{{ route('reprise.archive.show', $arc) }}" class="font-mono font-semibold text-primary hover:underline">{{ $arc->external_number }}</a>
                <p class="text-[11px] text-primary/55">{{ $arc->source_origin }}</p>
            </x-table.cell>
            <x-table.cell hide="sm">{{ $arc->typeLabel() }}</x-table.cell>
            <x-table.cell hide="md">{{ $arc->third_party_name ?: '—' }}</x-table.cell>
            <x-table.cell align="right" nowrap>{{ $arc->formattedTotal() }}</x-table.cell>
            <x-table.actions :label="'Archive ' . $arc->external_number">
                <x-table.action :href="route('reprise.archive.show', $arc)" icon="eye">Consulter</x-table.action>
            </x-table.actions>
        </x-table.row>
    @endforeach
</x-table>
@endsection
