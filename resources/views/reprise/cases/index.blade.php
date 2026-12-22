@extends('layouts.hotel')

@section('title', 'Dossiers de reprise — Migration & Pannes')

@section('content')
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="font-heading text-2xl font-semibold text-primary">Reprise des données</h1>
        <p class="mt-0.5 text-sm text-primary/55">
            Migration d'établissement, reprise après période d'indisponibilité et rapprochement avant écriture.
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        @droit('reprise.mappings.voir')
            <a href="{{ route('reprise.mappings.index') }}"
               class="inline-flex items-center gap-2 rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
                <i data-lucide="arrow-left-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Correspondances &amp; Modèles
            </a>
        @enddroit
        @droit('reprise.archive.voir')
            <a href="{{ route('reprise.archive.index') }}"
               class="inline-flex items-center gap-2 rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
                <i data-lucide="archive" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Archive historique
            </a>
        @enddroit
        @droit('reprise.dossiers.creer')
            <a href="{{ route('reprise.dossiers.create') }}"
               class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:opacity-95 transition-opacity">
                <i data-lucide="folder-plus" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Ouvrir un dossier
            </a>
        @enddroit
    </div>
</div>

@include('reprise.partials.flash')

@if(auth()->user()?->isAdmin() && ! app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'reprise.dossiers.creer'))
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-xs text-amber-900">
        <div>
            <p class="font-semibold">Mode consultation (Administrateur)</p>
            <p class="mt-0.5 text-amber-800/90">
                La création de dossier, la saisie et l'import de reprise sont réservés aux rôles métiers (Manager, Responsable financier, Comptable, Chefs de service) ou à l'administrateur sous <strong>Intervention</strong> déclarée (périmètre « Reprise des données »).
            </p>
        </div>
        <a href="{{ route('interventions.index') }}"
           class="shrink-0 rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100">
            Déclarer une intervention
        </a>
    </div>
@endif

<div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="rounded-xl border border-secondary/15 bg-white p-3.5 text-center shadow-sm">
        <p class="font-heading text-2xl font-semibold text-primary">{{ $stats['total'] }}</p>
        <p class="mt-1 text-xs text-primary/50">Dossiers totaux</p>
    </div>
    <div class="rounded-xl border border-secondary/15 bg-white p-3.5 text-center shadow-sm">
        <p class="font-heading text-2xl font-semibold text-indigo-600">{{ $stats['migration'] }}</p>
        <p class="mt-1 text-xs text-primary/50">Migrations d'établissement</p>
    </div>
    <div class="rounded-xl border border-secondary/15 bg-white p-3.5 text-center shadow-sm">
        <p class="font-heading text-2xl font-semibold text-amber-600">{{ $stats['outage'] }}</p>
        <p class="mt-1 text-xs text-primary/50">Reprises après panne</p>
    </div>
    <div class="rounded-xl border border-secondary/15 bg-white p-3.5 text-center shadow-sm">
        <p class="font-heading text-2xl font-semibold text-emerald-600">{{ $stats['open'] }}</p>
        <p class="mt-1 text-xs text-primary/50">Dossiers en cours</p>
    </div>
</div>

<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap items-center gap-1.5">
        @foreach(['' => 'Tous les modes'] + \App\Models\RecoveryCase::TYPES as $key => $label)
            <a href="{{ route('reprise.dossiers.index', array_merge(request()->except('type', 'page'), $key !== '' ? ['type' => $key] : [])) }}"
               class="rounded-full px-3 py-1.5 text-xs font-medium transition-colors
                   {{ request('type', '') === $key ? 'bg-primary text-white' : 'border border-secondary/30 bg-white text-primary/65 hover:text-primary' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('reprise.dossiers.index') }}" class="flex flex-wrap items-center gap-2">
        @if(request('type'))
            <input type="hidden" name="type" value="{{ request('type') }}">
        @endif
        <select name="status" onchange="this.form.submit()" aria-label="Filtrer par statut"
                class="rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">
            <option value="">Tous les statuts</option>
            @foreach(\App\Models\RecoveryCase::STATUSES as $k => $v)
                <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Référence, titre ou source..."
               class="rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">
        <button type="submit" class="rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white">Filtrer</button>
    </form>
</div>

<x-table :rows="$dossiers" empty="Aucun dossier de reprise enregistré." empty-icon="archive-restore" caption="Dossiers de reprise">
    <x-slot:head>
        <x-table.col>Référence</x-table.col>
        <x-table.col>Dossier &amp; Source</x-table.col>
        <x-table.col hide="sm">Mode</x-table.col>
        <x-table.col hide="md">Avancement des pièces</x-table.col>
        <x-table.col>Statut</x-table.col>
        <x-table.col actions />
    </x-slot:head>

    @foreach($dossiers as $dossier)
        @php
            $badge = match ($dossier->status) {
                'draft'       => 'border-sky-200 bg-sky-50 text-sky-700',
                'in_progress' => 'border-amber-200 bg-amber-50 text-amber-800',
                'reconciled'  => 'border-emerald-200 bg-emerald-50 text-emerald-700',
                'closed'      => 'border-slate-200 bg-slate-100 text-slate-600',
                default       => 'border-slate-200 bg-slate-100 text-slate-600',
            };
        @endphp
        <x-table.row :href="route('reprise.dossiers.show', $dossier)">
            <x-table.cell nowrap>
                <a href="{{ route('reprise.dossiers.show', $dossier) }}" class="font-mono text-xs font-semibold text-primary hover:underline">
                    {{ $dossier->reference }}
                </a>
            </x-table.cell>
            <x-table.cell>
                <a href="{{ route('reprise.dossiers.show', $dossier) }}" class="font-semibold text-primary hover:underline">
                    {{ $dossier->title }}
                </a>
                <p class="text-[11px] text-primary/50">Origine : {{ $dossier->source_system }}</p>
            </x-table.cell>
            <x-table.cell hide="sm">
                <span class="text-xs font-medium text-primary">{{ $dossier->typeLabel() }}</span>
                @if($dossier->cutover_at)
                    <span class="block text-[11px] text-primary/50">Bascule : {{ $dossier->cutover_at->format('d/m/Y H:i') }}</span>
                @elseif($dossier->period_start_at)
                    <span class="block text-[11px] text-primary/50">Panne : {{ $dossier->period_start_at->format('d/m/Y H:i') }}</span>
                @endif
            </x-table.cell>
            <x-table.cell hide="md">
                <div class="flex flex-wrap gap-1.5 text-[11px]">
                    <span class="rounded bg-slate-100 px-2 py-0.5 text-slate-700">{{ $dossier->items_count }} pièce(s)</span>
                    @if($dossier->conflict_count > 0)
                        <span class="rounded bg-red-50 px-2 py-0.5 font-semibold text-red-700">{{ $dossier->conflict_count }} conflit(s)</span>
                    @endif
                    @if($dossier->ready_count > 0)
                        <span class="rounded bg-sky-50 px-2 py-0.5 text-sky-700">{{ $dossier->ready_count }} prête(s)</span>
                    @endif
                    @if($dossier->applied_count > 0)
                        <span class="rounded bg-emerald-50 px-2 py-0.5 text-emerald-700">{{ $dossier->applied_count }} intégrée(s)</span>
                    @endif
                </div>
            </x-table.cell>
            <x-table.cell>
                <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-semibold {{ $badge }}">
                    {{ $dossier->statusLabel() }}
                </span>
            </x-table.cell>
            <x-table.actions :label="'Actions pour ' . $dossier->reference">
                <x-table.action :href="route('reprise.dossiers.show', $dossier)" icon="eye">Ouvrir le dossier</x-table.action>
                <x-table.action :href="route('reprise.dossiers.report', $dossier)" icon="printer">Rapport de rapprochement</x-table.action>
            </x-table.actions>
        </x-table.row>
    @endforeach
</x-table>
@endsection
