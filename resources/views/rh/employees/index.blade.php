@extends('layouts.hotel')

@section('title', 'Dossiers salariés — RH')

@section('content')
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="font-heading text-2xl font-semibold text-primary">Dossiers salariés</h1>
        <p class="mt-0.5 text-sm text-primary/50">
            {{ $stats['total'] }} dossier{{ $stats['total'] > 1 ? 's' : '' }} enregistré{{ $stats['total'] > 1 ? 's' : '' }} dans l'établissement
        </p>
    </div>

    @droit('rh.dossiers.creer')
        <a href="{{ route('rh.dossiers.create') }}"
           class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white
               hover:opacity-95 transition-opacity">
            <i data-lucide="user-plus" class="h-3.5 w-3.5" aria-hidden="true"></i>
            Nouveau dossier
        </a>
    @enddroit
</div>

@if(session('success'))
    <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700" role="status">
        {{ session('success') }}
    </div>
@endif

@if($errors->any())
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="rounded-xl border border-secondary/15 bg-white p-3.5 text-center shadow-sm">
        <p class="font-heading text-2xl font-semibold text-primary">{{ $stats['total'] }}</p>
        <p class="mt-1 text-xs text-primary/50">Dossiers totaux</p>
    </div>
    <div class="rounded-xl border border-secondary/15 bg-white p-3.5 text-center shadow-sm">
        <p class="font-heading text-2xl font-semibold text-emerald-600">{{ $stats['actifs'] }}</p>
        <p class="mt-1 text-xs text-primary/50">En poste</p>
    </div>
    <div class="rounded-xl border border-secondary/15 bg-white p-3.5 text-center shadow-sm">
        <p class="font-heading text-2xl font-semibold text-amber-600">{{ $stats['sans_compte'] }}</p>
        <p class="mt-1 text-xs text-primary/50">Sans compte Wetchah</p>
    </div>
    <div class="rounded-xl border border-secondary/15 bg-white p-3.5 text-center shadow-sm">
        <p class="font-heading text-2xl font-semibold text-slate-500">{{ $stats['sortis'] }}</p>
        <p class="mt-1 text-xs text-primary/50">Sortis d'effectif</p>
    </div>
</div>

<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap items-center gap-1.5">
        @php
            $filtresStatut = ['' => 'Tous'] + \App\Models\HrEmployee::STATUTS;
        @endphp
        @foreach($filtresStatut as $cle => $libelle)
            <a href="{{ route('rh.dossiers.index', array_merge(request()->except('status', 'page'), $cle !== '' ? ['status' => $cle] : [])) }}"
               class="rounded-full px-3 py-1.5 text-xs font-medium transition-colors
                   {{ request('status', '') === $cle ? 'bg-primary text-white' : 'border border-secondary/30 bg-white text-primary/65 hover:text-primary' }}">
                {{ $libelle }}
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('rh.dossiers.index') }}" class="flex min-w-0 flex-wrap items-center gap-2">
        @if(request('status'))
            <input type="hidden" name="status" value="{{ request('status') }}">
        @endif

        <select name="department_id" aria-label="Filtrer par service" onchange="this.form.submit()"
                class="rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">
            <option value="">Tous les services</option>
            @foreach($departments as $dept)
                <option value="{{ $dept->id }}" @selected((string) request('department_id') === (string) $dept->id)>
                    {{ $dept->name }}
                </option>
            @endforeach
        </select>

        <select name="account" aria-label="Filtrer par compte Wetchah" onchange="this.form.submit()"
                class="rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">
            <option value="">Tous (avec/sans compte)</option>
            <option value="with" @selected(request('account') === 'with')>Avec compte Wetchah</option>
            <option value="without" @selected(request('account') === 'without')>Sans compte Wetchah</option>
        </select>

        <input type="search" name="q" value="{{ request('q') }}" placeholder="Nom, matricule, poste…"
               aria-label="Rechercher un dossier salarié"
               class="w-48 rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">

        <button type="submit"
                class="rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white hover:opacity-90">
            Filtrer
        </button>

        @if(request()->hasAny(['q', 'department_id', 'account', 'status']))
            <a href="{{ route('rh.dossiers.index') }}"
               class="rounded-lg border border-secondary/25 bg-white px-3 py-2 text-xs font-medium text-primary/70 hover:text-primary">
                Réinitialiser
            </a>
        @endif
    </form>
</div>

<x-table :rows="$employees" empty="Aucun dossier salarié trouvé." empty-icon="users" caption="Dossiers salariés">
    <x-slot:head>
        <x-table.col>Matricule</x-table.col>
        <x-table.col>Salarié</x-table.col>
        <x-table.col hide="sm">Service &amp; poste</x-table.col>
        <x-table.col hide="md">Compte Wetchah</x-table.col>
        <x-table.col hide="lg">Contrat actif</x-table.col>
        <x-table.col>Statut</x-table.col>
        <x-table.col actions />
    </x-slot:head>

    @foreach($employees as $employe)
        @php
            $badgeStatut = match ($employe->status) {
                'actif'    => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'en_conge' => 'bg-sky-50 text-sky-700 border-sky-200',
                'suspendu' => 'bg-amber-50 text-amber-800 border-amber-200',
                'sorti'    => 'bg-slate-100 text-slate-600 border-slate-200',
                default    => 'bg-slate-100 text-slate-600 border-slate-200',
            };
        @endphp
        <x-table.row :href="route('rh.dossiers.show', $employe)">
            <x-table.cell nowrap>
                <a href="{{ route('rh.dossiers.show', $employe) }}"
                   class="font-mono text-xs font-semibold text-primary hover:underline">
                    {{ $employe->matricule }}
                </a>
            </x-table.cell>
            <x-table.cell>
                <a href="{{ route('rh.dossiers.show', $employe) }}" class="font-semibold text-primary hover:underline">
                    {{ $employe->fullName() }}
                </a>
                @if($employe->phone)
                    <p class="text-[11px] text-primary/50">{{ $employe->phone }}</p>
                @endif
            </x-table.cell>
            <x-table.cell hide="sm">
                <p class="font-medium text-primary">{{ $employe->job_title }}</p>
                <p class="text-[11px] text-primary/55">{{ $employe->department?->name ?? 'Service non renseigné' }}</p>
            </x-table.cell>
            <x-table.cell hide="md">
                @if($employe->user)
                    <span class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-[11px] font-medium text-indigo-700">
                        <i data-lucide="link-2" class="h-3 w-3" aria-hidden="true"></i>
                        {{ $employe->user->name }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[11px] font-medium text-amber-800">
                        Sans compte
                    </span>
                @endif
            </x-table.cell>
            <x-table.cell hide="lg">
                @if($employe->activeContract)
                    <span class="text-xs font-medium text-primary">{{ $employe->activeContract->typeLabel() }}</span>
                    <span class="block text-[11px] text-primary/50">
                        Depuis {{ $employe->activeContract->starts_at?->format('d/m/Y') }}
                    </span>
                @else
                    <span class="text-xs text-primary/40">Aucun contrat actif</span>
                @endif
            </x-table.cell>
            <x-table.cell>
                <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeStatut }}">
                    {{ $employe->statusLabel() }}
                </span>
            </x-table.cell>
            <x-table.actions :label="'Actions pour ' . $employe->fullName()">
                <x-table.action :href="route('rh.dossiers.show', $employe)" icon="eye">Ouvrir le dossier</x-table.action>
                @droit('rh.dossiers.modifier')
                    <x-table.action :href="route('rh.dossiers.edit', $employe)" icon="pencil">Modifier</x-table.action>
                @enddroit
            </x-table.actions>
        </x-table.row>
    @endforeach
</x-table>
@endsection
