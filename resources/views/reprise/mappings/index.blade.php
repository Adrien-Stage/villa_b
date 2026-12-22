@extends('layouts.hotel')

@section('title', 'Correspondances & Modèles de reprise')

@section('content')
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="font-heading text-2xl font-semibold text-primary">Correspondances &amp; Modèles CSV / XLSX</h1>
        <p class="mt-0.5 text-sm text-primary/55">
            Téléchargez les gabarits prêts à remplir et mémorisez les tables de correspondance entre l'ancien système et Wetchah.
        </p>
    </div>
    <a href="{{ route('reprise.dossiers.index') }}"
       class="rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
        Retour aux dossiers
    </a>
</div>

@include('reprise.partials.flash')

@if(auth()->user()?->isAdmin() && ! app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'reprise.mappings.creer'))
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-xs text-amber-900">
        <div>
            <p class="font-semibold">Mode consultation (Administrateur)</p>
            <p class="mt-0.5 text-amber-800/90">
                L'ajout et la suppression de correspondances nécessitent un rôle métier habilité ou une <strong>Intervention</strong> active (« Reprise des données »).
            </p>
        </div>
        <a href="{{ route('interventions.index') }}"
           class="shrink-0 rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100">
            Déclarer une intervention
        </a>
    </div>
@endif

<div class="mb-6 rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
    <h2 class="mb-3 font-heading text-base font-semibold text-primary">Modèles téléchargeables par domaine</h2>
    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
        @foreach($templates as $typeKey => $def)
            <div class="flex items-center justify-between gap-2 rounded-lg border border-secondary/20 px-3 py-2.5">
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-primary">{{ $docTypes[$typeKey] ?? $typeKey }}</p>
                    <p class="text-[11px] text-primary/50">{{ count($def['columns']) }} colonnes</p>
                </div>
                <div class="flex shrink-0 gap-1.5">
                    <a href="{{ route('reprise.mappings.template', ['type' => $typeKey, 'format' => 'csv']) }}"
                       class="rounded border border-secondary/30 px-2 py-1 text-[11px] font-semibold text-primary hover:bg-primary/5">CSV</a>
                    <a href="{{ route('reprise.mappings.template', ['type' => $typeKey, 'format' => 'xlsx']) }}"
                       class="rounded bg-primary px-2 py-1 text-[11px] font-semibold text-white">XLSX</a>
                </div>
            </div>
        @endforeach
    </div>
</div>

@droit('reprise.mappings.creer')
    <form method="POST" action="{{ route('reprise.mappings.store') }}"
          class="mb-6 grid grid-cols-1 gap-3 rounded-xl border border-secondary/15 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-3">
        @csrf
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Origine source *</label>
            <input type="text" name="source_origin" required value="migration_legacy" placeholder="migration_legacy"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Type de correspondance *</label>
            <select name="mapping_type" required class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
                @foreach($types as $k => $v)
                    <option value="{{ $k }}">{{ $v }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Code / Libellé source *</label>
            <input type="text" name="external_key" required placeholder="Ex : CH-101 ou F-042"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">ID ou code cible Wetchah *</label>
            <input type="text" name="internal_id" required placeholder="Ex : 101 ou 521000"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="mb-1 block text-[11px] font-semibold text-primary/70">Libellé lisible</label>
            <input type="text" name="internal_label" placeholder="Facultatif"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs">
        </div>
        <div class="flex items-end">
            <button type="submit" class="w-full rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">Enregistrer</button>
        </div>
    </form>
@enddroit

<x-table :rows="$mappings" empty="Aucune correspondance enregistrée." empty-icon="arrow-left-right" caption="Correspondances">
    <x-slot:head>
        <x-table.col>Origine</x-table.col>
        <x-table.col>Type</x-table.col>
        <x-table.col>Clé externe</x-table.col>
        <x-table.col>Cible Wetchah</x-table.col>
        <x-table.col actions />
    </x-slot:head>
    @foreach($mappings as $map)
        <x-table.row>
            <x-table.cell nowrap>{{ $map->source_origin }}</x-table.cell>
            <x-table.cell>{{ $map->typeLabel() }}</x-table.cell>
            <x-table.cell nowrap><span class="font-mono font-semibold">{{ $map->external_key }}</span></x-table.cell>
            <x-table.cell>{{ $map->internal_label ?: $map->internal_id }} <span class="font-mono text-[11px] text-primary/50">({{ $map->internal_id }})</span></x-table.cell>
            <x-table.cell>
                @droit('reprise.mappings.supprimer')
                    <form method="POST" action="{{ route('reprise.mappings.destroy', $map) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded border border-red-200 px-2.5 py-1 text-xs text-red-700">Supprimer</button>
                    </form>
                @enddroit
            </x-table.cell>
        </x-table.row>
    @endforeach
</x-table>
@endsection
