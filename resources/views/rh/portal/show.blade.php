@extends('layouts.hotel')

@section('title', 'Mon dossier RH — Mes infos')

@section('content')
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="font-heading text-2xl font-semibold text-primary">Portail salarié — Mes infos</h1>
        <p class="mt-0.5 text-sm text-primary/55">
            Consultation de votre dossier RH visible, de vos périodes d'emploi et des documents mis à disposition.
        </p>
    </div>
    <a href="{{ route('planning.index') }}"
       class="inline-flex items-center gap-1.5 rounded-lg border border-secondary/25 bg-white px-3 py-2 text-xs font-semibold text-primary hover:bg-accent/20">
        <i data-lucide="calendar-clock" class="h-3.5 w-3.5" aria-hidden="true"></i>
        Mon planning des quarts
    </a>
</div>

@if(! $employe)
    <div class="rounded-xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900">
        <p class="font-semibold">Votre compte Wetchah n'est pas encore rattaché à un dossier salarié.</p>
        <p class="mt-1 text-xs text-amber-800/80">
            Demandez au Responsable RH ou à la direction d'associer votre compte ({{ $user->email }}) à votre fiche salarié.
        </p>
    </div>
@else
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <section class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between gap-2">
                <h2 class="font-heading text-base font-semibold text-primary">Mes informations</h2>
                <span class="rounded-md bg-secondary/15 px-2.5 py-0.5 font-mono text-xs font-semibold text-primary">
                    {{ $employe->matricule }}
                </span>
            </div>
            <dl class="grid grid-cols-2 gap-y-2.5 text-xs">
                <dt class="text-primary/55">Nom complet</dt>
                <dd class="font-semibold text-primary">{{ $employe->fullName() }}</dd>
                <dt class="text-primary/55">Poste</dt>
                <dd class="text-primary">{{ $employe->job_title }}</dd>
                <dt class="text-primary/55">Service</dt>
                <dd class="text-primary">{{ $employe->department?->name ?? 'Non affecté' }}</dd>
                <dt class="text-primary/55">Régime horaire</dt>
                <dd class="text-primary">{{ $employe->workRegime?->name ?? 'Régime du service' }}</dd>
                <dt class="text-primary/55">Statut</dt>
                <dd class="font-semibold text-primary">{{ $employe->statusLabel() }}</dd>
                <dt class="text-primary/55">Date d'embauche</dt>
                <dd class="text-primary">{{ $employe->hired_at?->format('d/m/Y') ?? '—' }}</dd>
                <dt class="text-primary/55">N° CNPS</dt>
                <dd class="font-mono text-primary">{{ $employe->cnps_number ?? '—' }}</dd>
                <dt class="text-primary/55">Contact d'urgence</dt>
                <dd class="text-primary">
                    {{ $employe->emergency_contact_name ?? '—' }}
                    @if($employe->emergency_contact_phone) · {{ $employe->emergency_contact_phone }} @endif
                </dd>
            </dl>
        </section>

        <section class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
            <h2 class="mb-4 font-heading text-base font-semibold text-primary">Mes périodes d'emploi &amp; contrats</h2>
            <div class="space-y-3 text-xs">
                @foreach($employe->periods as $periode)
                    <div class="rounded-lg border border-secondary/15 p-3">
                        <p class="font-semibold text-primary">{{ $periode->job_title }}</p>
                        <p class="mt-0.5 text-primary/60">
                            Du {{ $periode->started_at?->format('d/m/Y') }}
                            {{ $periode->ended_at ? 'au ' . $periode->ended_at->format('d/m/Y') : '— En cours' }}
                        </p>
                    </div>
                @endforeach

                @foreach($employe->contracts as $contrat)
                    <div class="rounded-lg border border-secondary/15 bg-accent/10 p-3">
                        <p class="font-semibold text-primary">
                            {{ $contrat->typeLabel() }}
                            @if($contrat->reference) · {{ $contrat->reference }} @endif
                        </p>
                        <p class="mt-0.5 text-primary/60">
                            {{ $contrat->job_title }} · Statut : {{ $contrat->statusLabel() }}
                        </p>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <section class="mt-5 rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
        <h2 class="mb-3 font-heading text-base font-semibold text-primary">Mes documents disponibles</h2>
        <div class="space-y-2.5 text-xs">
            @forelse($employe->documents as $piece)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-secondary/15 p-3">
                    <div>
                        <p class="font-semibold text-primary">{{ $piece->title }} (v{{ $piece->version }})</p>
                        <p class="text-primary/55">{{ $piece->typeLabel() }} · {{ $piece->document_date?->format('d/m/Y') ?? '—' }}</p>
                    </div>
                    <a href="{{ route('rh.mon_dossier.pieces.show', $piece) }}"
                       class="inline-flex items-center gap-1 rounded-lg border border-secondary/30 bg-white px-3 py-1.5 text-xs font-semibold text-primary hover:bg-accent/20">
                        <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Télécharger
                    </a>
                </div>
            @empty
                <p class="text-primary/50">Aucun document mis à disposition dans votre espace.</p>
            @endforelse
        </div>
    </section>
@endif
@endsection
