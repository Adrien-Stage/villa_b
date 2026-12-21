@extends('layouts.hotel')

@section('title', 'Nouveau dossier de reprise')

@section('content')
<div class="mb-6 flex items-center justify-between gap-3">
    <div>
        <h1 class="font-heading text-2xl font-semibold text-primary">Ouvrir un dossier de reprise</h1>
        <p class="mt-0.5 text-sm text-primary/55">
            Choisissez le mode adapté : migration initiale d'établissement ou rattrapage après indisponibilité.
        </p>
    </div>
    <a href="{{ route('reprise.dossiers.index') }}"
       class="rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
        Retour aux dossiers
    </a>
</div>

@include('reprise.partials.flash')

<form method="POST" action="{{ route('reprise.dossiers.store') }}"
      x-data="{ type: '{{ old('type', 'outage') }}' }"
      class="space-y-6 rounded-xl border border-secondary/15 bg-white p-6 shadow-sm">
    @csrf

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition-colors"
               :class="type === 'migration' ? 'border-primary bg-primary/5' : 'border-secondary/20'">
            <input type="radio" name="type" value="migration" x-model="type" class="mt-1">
            <div>
                <p class="font-semibold text-primary">Migration d'établissement</p>
                <p class="mt-0.5 text-xs text-primary/60">
                    Reprise des encours à la bascule : séjours en cours, réservations futures, stocks d'ouverture, bons partiels, créances/dettes et à-nouveaux.
                </p>
            </div>
        </label>

        <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition-colors"
               :class="type === 'outage' ? 'border-primary bg-primary/5' : 'border-secondary/20'">
            <input type="radio" name="type" value="outage" x-model="type" class="mt-1">
            <div>
                <p class="font-semibold text-primary">Période d'indisponibilité</p>
                <p class="mt-0.5 text-xs text-primary/60">
                    Rattrapage des opérations saisies sur carnets papier pendant une panne électrique, Internet ou serveur, avec préservation des dates et caisses clôturées.
                </p>
            </div>
        </label>
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div>
            <label class="mb-1 block text-xs font-semibold text-primary">Intitulé du dossier *</label>
            <input type="text" name="title" value="{{ old('title') }}" required
                   placeholder="Ex : Coupure réseau 02/12 ou Bascule hôtel"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-primary">
        </div>
        <div>
            <label class="mb-1 block text-xs font-semibold text-primary">Origine / Système source</label>
            <input type="text" name="source_system" value="{{ old('source_system') }}"
                   placeholder="Ex : pms_precedent, excel_bascule, carnets_decembre"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-primary">
        </div>
    </div>

    <div x-show="type === 'migration'" class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div>
            <label class="mb-1 block text-xs font-semibold text-primary">Date et heure de bascule</label>
            <input type="datetime-local" name="cutover_at" value="{{ old('cutover_at') }}"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-primary">
        </div>
    </div>

    <div x-show="type === 'outage'" class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div>
            <label class="mb-1 block text-xs font-semibold text-primary">Début d'indisponibilité</label>
            <input type="datetime-local" name="period_start_at" value="{{ old('period_start_at') }}"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-primary">
        </div>
        <div>
            <label class="mb-1 block text-xs font-semibold text-primary">Fin d'indisponibilité</label>
            <input type="datetime-local" name="period_end_at" value="{{ old('period_end_at') }}"
                   class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-primary">
        </div>
    </div>

    <div>
        <p class="mb-2 text-xs font-semibold text-primary">Totaux attendus de référence par service (en FCFA, facultatif pour rapprochement)</p>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach($services as $key => $label)
                <div>
                    <label class="mb-1 block text-[11px] text-primary/65">{{ $label }}</label>
                    <input type="number" step="1" min="0" name="reference_totals[{{ $key }}]"
                           value="{{ old("reference_totals.{$key}") }}" placeholder="0"
                           class="w-full rounded-lg border border-secondary/30 px-2.5 py-1.5 text-xs text-primary outline-none focus:border-primary">
                </div>
            @endforeach
        </div>
    </div>

    <div>
        <label class="mb-1 block text-xs font-semibold text-primary">Notes &amp; contexte</label>
        <textarea name="notes" rows="3" class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-sm text-primary outline-none focus:border-primary">{{ old('notes') }}</textarea>
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ route('reprise.dossiers.index') }}" class="rounded-lg border border-secondary/30 px-4 py-2 text-xs font-semibold text-primary">
            Annuler
        </a>
        <button type="submit" class="rounded-lg bg-primary px-5 py-2 text-xs font-semibold text-white hover:opacity-95">
            Créer le dossier
        </button>
    </div>
</form>
@endsection
