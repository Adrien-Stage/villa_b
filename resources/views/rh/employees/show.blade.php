@extends('layouts.hotel')

@section('title', $employe->fullName() . ' (' . $employe->matricule . ') — RH')

@section('content')
@php
    $badgeStatut = match ($employe->status) {
        'actif'    => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'en_conge' => 'bg-sky-50 text-sky-700 border-sky-200',
        'suspendu' => 'bg-amber-50 text-amber-800 border-amber-200',
        'sorti'    => 'bg-slate-100 text-slate-600 border-slate-200',
        default    => 'bg-slate-100 text-slate-600 border-slate-200',
    };
    $periodeActive = $employe->periods->firstWhere('is_current', true);
@endphp

<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div>
        <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="font-heading text-2xl font-semibold text-primary">{{ $employe->fullName() }}</h1>
            <span class="rounded-md bg-secondary/15 px-2.5 py-0.5 font-mono text-xs font-semibold text-primary">
                {{ $employe->matricule }}
            </span>
            <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $badgeStatut }}">
                {{ $employe->statusLabel() }}
            </span>
        </div>
        <p class="mt-1 text-sm text-primary/60">
            {{ $employe->job_title }}
            @if($employe->department)
                · {{ $employe->department->name }}
            @endif
            @if($employe->user)
                · Compte Wetchah : <span class="font-medium text-primary">{{ $employe->user->email }}</span>
            @else
                · <span class="text-amber-700">Salarié sans compte Wetchah</span>
            @endif
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('rh.dossiers.index') }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-secondary/25 bg-white px-3 py-2 text-xs font-semibold text-primary hover:bg-accent/20">
            <i data-lucide="arrow-left" class="h-3.5 w-3.5" aria-hidden="true"></i>
            Liste
        </a>
        @droit('rh.dossiers.modifier')
            <a href="{{ route('rh.dossiers.edit', $employe) }}"
               class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:opacity-95">
                <i data-lucide="pencil" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Modifier
            </a>
        @enddroit
        @droit('rh.dossiers.supprimer')
            <form method="POST" action="{{ route('rh.dossiers.destroy', $employe) }}"
                  onsubmit="return confirm('Placer ce dossier salarié et ses pièces dans la corbeille ?');">
                @csrf
                @method('DELETE')
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">
                    <i data-lucide="trash-2" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Supprimer
                </button>
            </form>
        @enddroit
    </div>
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

<div x-data="{ tab: 'profil' }" class="space-y-5">
    <nav class="flex flex-wrap gap-2 border-b border-secondary/20 pb-3" aria-label="Sections du dossier salarié">
        <button type="button" @click="tab = 'profil'"
                :class="tab === 'profil' ? 'bg-primary text-white' : 'bg-white text-primary/70 border border-secondary/25 hover:text-primary'"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors">
            Profil &amp; État civil
        </button>
        <button type="button" @click="tab = 'periodes'"
                :class="tab === 'periodes' ? 'bg-primary text-white' : 'bg-white text-primary/70 border border-secondary/25 hover:text-primary'"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors">
            Périodes d'emploi ({{ $employe->periods->count() }})
        </button>
        <button type="button" @click="tab = 'contrats'"
                :class="tab === 'contrats' ? 'bg-primary text-white' : 'bg-white text-primary/70 border border-secondary/25 hover:text-primary'"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors">
            Contrats ({{ $employe->contracts->count() }})
        </button>
        <button type="button" @click="tab = 'pieces'"
                :class="tab === 'pieces' ? 'bg-primary text-white' : 'bg-white text-primary/70 border border-secondary/25 hover:text-primary'"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors">
            Pièces privées ({{ $employe->documents->where('is_current', true)->count() }})
        </button>
        <button type="button" @click="tab = 'historique'"
                :class="tab === 'historique' ? 'bg-primary text-white' : 'bg-white text-primary/70 border border-secondary/25 hover:text-primary'"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors">
            Historique ({{ $employe->histories->count() }})
        </button>
    </nav>

    {{-- 1. PROFIL & ÉTAT CIVIL --}}
    <div x-show="tab === 'profil'" class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <div class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
            <h2 class="mb-3 font-heading text-base font-semibold text-primary">Identité &amp; état civil</h2>
            <dl class="grid grid-cols-2 gap-y-2.5 text-xs">
                <dt class="text-primary/55">Matricule</dt>
                <dd class="font-mono font-semibold text-primary">{{ $employe->matricule }}</dd>
                <dt class="text-primary/55">Genre</dt>
                <dd class="text-primary">{{ \App\Models\HrEmployee::GENRES[$employe->gender] ?? 'Non précisé' }}</dd>
                <dt class="text-primary/55">Naissance</dt>
                <dd class="text-primary">
                    {{ $employe->birth_date?->format('d/m/Y') ?? '—' }}
                    @if($employe->birth_place) ({{ $employe->birth_place }}) @endif
                </dd>
                <dt class="text-primary/55">Nationalité</dt>
                <dd class="text-primary">{{ $employe->nationality ?? '—' }}</dd>
                <dt class="text-primary/55">N° CNI / Passeport</dt>
                <dd class="font-mono text-primary">{{ $employe->national_id_number ?? '—' }}</dd>
                <dt class="text-primary/55">N° CNPS</dt>
                <dd class="font-mono text-primary">{{ $employe->cnps_number ?? '—' }}</dd>
            </dl>
        </div>

        <div class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
            <h2 class="mb-3 font-heading text-base font-semibold text-primary">Poste, contacts &amp; urgence</h2>
            <dl class="grid grid-cols-2 gap-y-2.5 text-xs">
                <dt class="text-primary/55">Service</dt>
                <dd class="font-medium text-primary">{{ $employe->department?->name ?? 'Non affecté' }}</dd>
                <dt class="text-primary/55">Régime horaire</dt>
                <dd class="text-primary">{{ $employe->workRegime?->name ?? 'Régime du service' }}</dd>
                <dt class="text-primary/55">Embauche initiale</dt>
                <dd class="text-primary">{{ $employe->hired_at?->format('d/m/Y') ?? '—' }}</dd>
                <dt class="text-primary/55">Téléphone</dt>
                <dd class="text-primary">{{ $employe->phone ?? '—' }}</dd>
                <dt class="text-primary/55">Email personnel</dt>
                <dd class="text-primary">{{ $employe->personal_email ?? '—' }}</dd>
                <dt class="text-primary/55">Adresse</dt>
                <dd class="text-primary">{{ $employe->address ?? '—' }}</dd>
                <dt class="text-primary/55">Contact d'urgence</dt>
                <dd class="text-primary">
                    {{ $employe->emergency_contact_name ?? '—' }}
                    @if($employe->emergency_contact_phone) · {{ $employe->emergency_contact_phone }} @endif
                </dd>
            </dl>
            @if($employe->notes)
                <div class="mt-4 rounded-lg bg-accent/15 p-3 text-xs text-primary/80">
                    <p class="mb-1 font-semibold text-primary">Notes RH</p>
                    <p class="whitespace-pre-line">{{ $employe->notes }}</p>
                </div>
            @endif
        </div>
    </div>

    {{-- 2. PÉRIODES D'EMPLOI --}}
    <div x-show="tab === 'periodes'" class="space-y-5">
        <div class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
            <h2 class="mb-3 font-heading text-base font-semibold text-primary">Périodes d'emploi enregistrées</h2>
            <div class="space-y-3">
                @forelse($employe->periods as $periode)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-secondary/15 p-3.5 text-xs">
                        <div>
                            <p class="font-semibold text-primary">
                                {{ $periode->job_title }}
                                @if($periode->department) · {{ $periode->department->name }} @endif
                            </p>
                            <p class="mt-0.5 text-primary/60">
                                Du {{ $periode->started_at?->format('d/m/Y') }}
                                @if($periode->ended_at)
                                    au {{ $periode->ended_at->format('d/m/Y') }}
                                    @if($periode->end_reason) — Motif : {{ $periode->end_reason }} @endif
                                @else
                                    — <span class="font-semibold text-emerald-700">En cours</span>
                                @endif
                            </p>
                        </div>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $periode->is_current ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                            {{ $periode->is_current ? 'Période active' : 'Clôturée' }}
                        </span>
                    </div>
                @empty
                    <p class="text-xs text-primary/50">Aucune période enregistrée.</p>
                @endforelse
            </div>
        </div>

        @if($periodeActive)
            @droit('rh.dossiers.periodes.cloturer')
                <form method="POST" action="{{ route('rh.dossiers.periodes.cloturer', $employe) }}"
                      class="rounded-xl border border-red-200 bg-red-50/40 p-5">
                    @csrf
                    <h3 class="mb-3 font-heading text-sm font-semibold text-red-900">Enregistrer une sortie d'effectif</h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label for="ended_at" class="mb-1 block text-xs font-semibold text-red-900/80">Date de sortie *</label>
                            <input id="ended_at" type="date" name="ended_at" value="{{ now()->toDateString() }}" required
                                   class="w-full rounded-lg border border-red-200 bg-white px-3 py-2 text-xs text-primary">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="end_reason" class="mb-1 block text-xs font-semibold text-red-900/80">Motif de sortie *</label>
                            <input id="end_reason" type="text" name="end_reason" required maxlength="160"
                                   placeholder="Ex : Fin de CDD, démission, départ négocié…"
                                   class="w-full rounded-lg border border-red-200 bg-white px-3 py-2 text-xs text-primary">
                        </div>
                    </div>
                    <div class="mt-3 flex justify-end">
                        <button type="submit"
                                class="rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700">
                            Clôturer la période et marquer sorti
                        </button>
                    </div>
                </form>
            @enddroit
        @else
            @droit('rh.dossiers.periodes.ouvrir')
                <form method="POST" action="{{ route('rh.dossiers.periodes.ouvrir', $employe) }}"
                      class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-5">
                    @csrf
                    <h3 class="mb-3 font-heading text-sm font-semibold text-emerald-900">Enregistrer un retour (Nouvelle période d'emploi)</h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label for="reopen_started_at" class="mb-1 block text-xs font-semibold text-emerald-900/80">Date de reprise *</label>
                            <input id="reopen_started_at" type="date" name="started_at" value="{{ now()->toDateString() }}" required
                                   class="w-full rounded-lg border border-emerald-200 bg-white px-3 py-2 text-xs text-primary">
                        </div>
                        <div>
                            <label for="reopen_dept" class="mb-1 block text-xs font-semibold text-emerald-900/80">Service</label>
                            <select id="reopen_dept" name="department_id"
                                    class="w-full rounded-lg border border-emerald-200 bg-white px-3 py-2 text-xs text-primary">
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}" @selected($employe->department_id === $dept->id)>{{ $dept->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="reopen_job" class="mb-1 block text-xs font-semibold text-emerald-900/80">Poste *</label>
                            <input id="reopen_job" type="text" name="job_title" value="{{ $employe->job_title }}" required maxlength="120"
                                   class="w-full rounded-lg border border-emerald-200 bg-white px-3 py-2 text-xs text-primary">
                        </div>
                    </div>
                    <div class="mt-3 flex justify-end">
                        <button type="submit"
                                class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                            Ouvrir la nouvelle période
                        </button>
                    </div>
                </form>
            @enddroit
        @endif
    </div>

    {{-- 3. CONTRATS --}}
    <div x-show="tab === 'contrats'" class="space-y-5">
        <div class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
            <h2 class="mb-3 font-heading text-base font-semibold text-primary">Contrats &amp; avenants</h2>
            <div class="space-y-3">
                @forelse($employe->contracts as $contrat)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-secondary/15 p-3.5 text-xs">
                        <div>
                            <p class="font-semibold text-primary">
                                {{ $contrat->typeLabel() }}
                                @if($contrat->reference) · Réf. {{ $contrat->reference }} @endif
                                — {{ $contrat->job_title }}
                            </p>
                            <p class="mt-0.5 text-primary/60">
                                Du {{ $contrat->starts_at?->format('d/m/Y') }}
                                @if($contrat->ends_at) au {{ $contrat->ends_at->format('d/m/Y') }} @else (durée indéterminée) @endif
                                · Date d'effet {{ $contrat->effective_at?->format('d/m/Y') }}
                                @if($contrat->baseSalaryFcfa() !== null)
                                    · Salaire de base : {{ number_format($contrat->baseSalaryFcfa(), 0, ',', ' ') }} FCFA
                                @endif
                            </p>
                        </div>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $contrat->status === 'actif' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                            {{ $contrat->statusLabel() }}
                        </span>
                    </div>
                @empty
                    <p class="text-xs text-primary/50">Aucun contrat enregistré pour ce dossier.</p>
                @endforelse
            </div>
        </div>

        @droit('rh.dossiers.contrats.creer')
            <form method="POST" action="{{ route('rh.dossiers.contrats.store', $employe) }}"
                  class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
                @csrf
                <h3 class="mb-3 font-heading text-sm font-semibold text-primary">Ajouter un contrat ou un avenant</h3>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label for="contract_type" class="mb-1 block text-xs font-semibold text-primary/70">Type *</label>
                        <select id="contract_type" name="contract_type" required
                                class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary">
                            @foreach(\App\Models\HrContract::TYPES as $cle => $libelle)
                                <option value="{{ $cle }}">{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="contract_ref" class="mb-1 block text-xs font-semibold text-primary/70">Référence</label>
                        <input id="contract_ref" type="text" name="reference" maxlength="80" placeholder="Ex : CTR-2026-014"
                               class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs text-primary">
                    </div>
                    <div>
                        <label for="contract_job" class="mb-1 block text-xs font-semibold text-primary/70">Poste *</label>
                        <input id="contract_job" type="text" name="job_title" value="{{ $employe->job_title }}" required maxlength="120"
                               class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs text-primary">
                    </div>
                    <div>
                        <label for="contract_starts" class="mb-1 block text-xs font-semibold text-primary/70">Date de début *</label>
                        <input id="contract_starts" type="date" name="starts_at" value="{{ now()->toDateString() }}" required
                               class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs text-primary">
                    </div>
                    <div>
                        <label for="contract_ends" class="mb-1 block text-xs font-semibold text-primary/70">Date de fin (si CDD/essai)</label>
                        <input id="contract_ends" type="date" name="ends_at"
                               class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs text-primary">
                    </div>
                    <div>
                        <label for="base_salary_fcfa" class="mb-1 block text-xs font-semibold text-primary/70">Salaire de base (FCFA)</label>
                        <input id="base_salary_fcfa" type="number" name="base_salary_fcfa" min="0" step="1"
                               class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs text-primary">
                    </div>
                </div>
                <label class="mt-3 inline-flex items-center gap-2 text-xs text-primary/80">
                    <input type="checkbox" name="replace_active_contract" value="1" checked class="rounded border-secondary/40">
                    Marquer l'éventuel contrat actif précédent comme remplacé
                </label>
                <div class="mt-3 flex justify-end">
                    <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:opacity-95">
                        Enregistrer le contrat
                    </button>
                </div>
            </form>
        @enddroit
    </div>

    {{-- 4. PIÈCES JUSTIFICATIVES PRIVÉES --}}
    <div x-show="tab === 'pieces'" class="space-y-5">
        <div class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
            <h2 class="mb-3 font-heading text-base font-semibold text-primary">Pièces classées (stockage privé)</h2>
            <div class="space-y-3">
                @forelse($employe->documents as $piece)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3.5 text-xs
                        {{ $piece->is_current ? 'border-secondary/20 bg-white' : 'border-slate-200 bg-slate-50 opacity-75' }}">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary">
                                    {{ $piece->typeLabel() }}
                                </span>
                                <span class="font-semibold text-primary">{{ $piece->title }}</span>
                                <span class="rounded bg-secondary/20 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-primary">
                                    v{{ $piece->version }}
                                </span>
                                @if(! $piece->is_current)
                                    <span class="rounded bg-slate-200 px-2 py-0.5 text-[10px] font-medium text-slate-700">Archivée</span>
                                @endif
                                <span class="rounded px-2 py-0.5 text-[10px] font-medium {{ $piece->is_confidential ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' }}">
                                    {{ $piece->is_confidential ? 'Confidentiel RH' : 'Visible salarié' }}
                                </span>
                            </div>
                            <p class="mt-1 text-primary/55">
                                {{ $piece->original_name }} ({{ $piece->formattedSize() }})
                                · Date pièce : {{ $piece->document_date?->format('d/m/Y') ?? '—' }}
                                · Déposée par {{ $piece->uploadedBy?->name ?? 'Système' }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @droit('rh.dossiers.pieces.voir')
                                <a href="{{ route('rh.dossiers.pieces.show', [$employe, $piece]) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-secondary/30 bg-white px-2.5 py-1.5 text-xs font-semibold text-primary hover:bg-accent/20">
                                    <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                    Télécharger
                                </a>
                            @enddroit
                            @droit('rh.dossiers.pieces.supprimer')
                                <form method="POST" action="{{ route('rh.dossiers.pieces.destroy', [$employe, $piece]) }}"
                                      onsubmit="return confirm('Mettre cette pièce à la corbeille ?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="rounded-lg border border-red-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">
                                        Supprimer
                                    </button>
                                </form>
                            @enddroit
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-primary/50">Aucune pièce déposée dans ce dossier.</p>
                @endforelse
            </div>
        </div>

        @droit('rh.dossiers.pieces.creer')
            <form method="POST" action="{{ route('rh.dossiers.pieces.store', $employe) }}" enctype="multipart/form-data"
                  class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
                @csrf
                <h3 class="mb-3 font-heading text-sm font-semibold text-primary">Déposer ou remplacer une pièce justificative</h3>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label for="doc_type" class="mb-1 block text-xs font-semibold text-primary/70">Type de pièce *</label>
                        <select id="doc_type" name="type"
                                class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary">
                            @foreach(\App\Models\HrDocument::TYPES as $cle => $libelle)
                                <option value="{{ $cle }}">{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="doc_title" class="mb-1 block text-xs font-semibold text-primary/70">Libellé *</label>
                        <input id="doc_title" type="text" name="title" required maxlength="160" placeholder="Ex : CNI recto-verso"
                               class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs text-primary">
                    </div>
                    <div>
                        <label for="doc_date" class="mb-1 block text-xs font-semibold text-primary/70">Date du document</label>
                        <input id="doc_date" type="date" name="document_date" value="{{ now()->toDateString() }}"
                               class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs text-primary">
                    </div>
                    <div>
                        <label for="replaced_document_id" class="mb-1 block text-xs font-semibold text-primary/70">
                            Remplace une pièce existante (nouvelle version)
                        </label>
                        <select id="replaced_document_id" name="replaced_document_id"
                                class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary">
                            <option value="">Nouvelle pièce (v1)</option>
                            @foreach($employe->documents->where('is_current', true) as $existante)
                                <option value="{{ $existante->id }}">
                                    {{ $existante->title }} (v{{ $existante->version }} → v{{ $existante->version + 1 }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="doc_file" class="mb-1 block text-xs font-semibold text-primary/70">Fichier (PDF, JPG, PNG — max 10 Mo) *</label>
                        <input id="doc_file" type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.heic"
                               class="w-full text-xs text-primary">
                    </div>
                    <div class="flex items-end">
                        <label class="inline-flex items-center gap-2 text-xs text-primary/80">
                            <input type="checkbox" name="is_confidential" value="1" checked class="rounded border-secondary/40">
                            Pièce confidentielle RH (masquée du portail salarié)
                        </label>
                    </div>
                </div>
                <div class="mt-4 flex justify-end">
                    <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:opacity-95">
                        Déposer la pièce en stockage privé
                    </button>
                </div>
            </form>
        @enddroit
    </div>

    {{-- 5. HISTORIQUE DES CHANGEMENTS --}}
    <div x-show="tab === 'historique'" class="rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
        <h2 class="mb-3 font-heading text-base font-semibold text-primary">Historique complet depuis l'embauche</h2>
        <div class="space-y-3">
            @forelse($employe->histories as $entree)
                <div class="rounded-lg border border-secondary/15 p-3.5 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="rounded bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary">
                            {{ $entree->eventLabel() }}
                        </span>
                        <span class="text-primary/55">
                            Effet : {{ $entree->effective_at?->format('d/m/Y') }}
                            · Par {{ $entree->actor?->name ?? 'Système' }}
                        </span>
                    </div>
                    <p class="mt-1.5 font-medium text-primary">{{ $entree->summary }}</p>
                    @if($entree->reason)
                        <p class="mt-0.5 text-primary/65">Motif : {{ $entree->reason }}</p>
                    @endif
                </div>
            @empty
                <p class="text-xs text-primary/50">Aucun événement enregistré.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
