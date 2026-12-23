@extends('layouts.hotel')

@section('title', 'Périodes comptables')

@php
    $canLock = app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.periods.lock');
    $canUnlock = app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.periods.unlock');
    $hasUnlockablePeriod = $canUnlock && $exercices->contains(
        fn ($ex) => ! $ex->isClosed() && $ex->periods->contains(fn ($p) => $p->isLocked())
    );
@endphp

@section('content')
<div x-data="{
        unlockModalOpen: false,
        unlockAction: '',
        unlockPeriodLabel: '',
        unlockReason: '',
        openUnlock(actionUrl, label) {
            this.unlockAction = actionUrl;
            this.unlockPeriodLabel = label;
            this.unlockReason = '';
            this.unlockModalOpen = true;
        }
    }">

<div class="mb-4">
    <h1 class="text-2xl font-semibold text-primary font-heading">Exercices et périodes</h1>
    <p class="text-sm text-primary/60 mt-1">Verrouillage et principe d'indépendance des exercices (cut-off) — Acte Uniforme OHADA</p>
</div>

@include('accounting.ledger.partials.nav')

@if(session('success'))
    <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm
        text-green-700">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm
        text-red-700">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700">
        <ul class="list-disc pl-4 space-y-0.5">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="px-4 py-3 mb-5 rounded-xl bg-accent/20 border border-secondary/20 text-[11px] text-primary/75
    leading-relaxed space-y-1.5">
    <p>
        <strong>Verrouillage &amp; Article 22 de l'Acte Uniforme.</strong> L'Acte Uniforme impose de verrouiller au plus tard <strong>un mois</strong> après la fin de chaque période mensuelle.
    </p>
    <p>
        <strong>Principe d’indépendance des exercices (cut-off).</strong> Le respect des exercices impose de rattacher à chaque période comptable uniquement les charges et les produits qui la concernent, sans les mélanger avec ceux des exercices précédents ou suivants. À titre exceptionnel et exclusivement pour le comptable, une période verrouillée d’un exercice encore ouvert peut être déverrouillée avec motif afin d’y passer une <strong>contre-passation</strong> sur la période concernée, avant d’être reverrouillée.
    </p>
</div>

<form method="POST" action="{{ route('accounting.ledger.years.open') }}" class="flex flex-col sm:flex-row gap-2 mb-6">
    @csrf
    <input type="number" name="year" min="2000" max="2100" value="{{ now()->year }}" required
           class="w-full sm:w-40 rounded-lg border border-secondary/25 bg-white text-sm p-2.5">
    <button
        type="submit"
        class="px-4 py-2.5 bg-primary text-white text-xs font-semibold rounded-lg hover:bg-surface-dark
            transition-colors shrink-0">
        Ouvrir cet exercice
    </button>
</form>

@forelse($exercices as $exercice)
    <div class="bg-white rounded-xl border border-secondary/20 shadow-sm overflow-hidden mb-4">
        <div class="px-5 py-3 border-b border-secondary/15 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-primary">{{ $exercice->label }}</h2>
                <p class="text-xs text-primary/50">
                    {{ $exercice->starts_on->format('d/m/Y') }} — {{ $exercice->ends_on->format('d/m/Y') }}
                </p>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @if($exercice->hasOpeningBalance())
                    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-green-50 text-green-700
                        text-[11px] font-semibold">
                        <i data-lucide="check" class="w-3 h-3"></i> À-nouveaux repris
                    </span>
                @else
                    <a href="{{ route('accounting.ledger.opening', ['exercice' => $exercice->id]) }}"
                       class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-amber-50 text-amber-800
                           text-[11px] font-semibold hover:bg-amber-100 transition-colors">
                        <i data-lucide="import" class="w-3 h-3"></i> Reprendre les à-nouveaux
                    </a>
                @endif
                @if($exercice->isClosed())
                    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-accent/40 text-primary/70
                        text-[11px] font-semibold">
                        <i data-lucide="lock" class="w-3 h-3"></i> Exercice clos
                    </span>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-px bg-secondary/10">
            @foreach($exercice->periods->sortBy('starts_on') as $p)
                @php
                    $isOpenPeriod = ! $exercice->isClosed() && ! $p->isLocked();
                    $periodEntriesUrl = $isOpenPeriod
                        ? route('accounting.ledger.journals', [
                            'from' => $p->starts_on->toDateString(),
                            'to' => $p->ends_on->toDateString(),
                        ])
                        : null;
                @endphp
                <div class="bg-white px-4 py-3 flex items-center justify-between gap-3">
                    @if($periodEntriesUrl)
                        <a href="{{ $periodEntriesUrl }}"
                           title="Consulter les écritures de {{ $p->label() }}"
                           class="group min-w-0 flex-1 block -m-1.5 p-1.5 rounded-lg hover:bg-accent/15 transition-colors">
                            <p class="text-xs font-semibold text-primary group-hover:underline inline-flex items-center gap-1">
                                <span>{{ $p->label() }}</span>
                                <i data-lucide="arrow-up-right" class="w-3 h-3 text-primary/45 group-hover:text-primary"></i>
                            </p>
                            <p class="text-[10px] text-primary/45">
                                @if($p->wasUnlocked())
                                    <span class="text-amber-800 font-semibold">
                                        Déverrouillée le {{ $p->unlocked_at?->format('d/m/Y à H:i') }}
                                        @if($p->unlockedBy) par {{ $p->unlockedBy->name }} @endif
                                    </span>
                                    @if($p->unlock_reason)
                                        <span class="block text-[10px] text-amber-700/90 truncate" title="{{ $p->unlock_reason }}">
                                            Motif : {{ $p->unlock_reason }}
                                        </span>
                                    @endif
                                @elseif($p->isOverdue())
                                    <span class="text-amber-700 font-semibold">À verrouiller depuis le {{ $p->lockDeadline()->format('d/m/Y') }}</span>
                                @else
                                    Ouverte — délai au {{ $p->lockDeadline()->format('d/m/Y') }}
                                @endif
                            </p>
                        </a>
                    @else
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-semibold text-primary">{{ $p->label() }}</p>
                            <p class="text-[10px] text-primary/45">
                                @if($exercice->isClosed())
                                    Exercice clos — archive définitive
                                @else
                                    Verrouillée le {{ $p->locked_at?->format('d/m/Y') }}
                                    @if($p->lockedBy) par {{ $p->lockedBy->name }} @endif
                                @endif
                            </p>
                        </div>
                    @endif

                    @if($exercice->isClosed())
                        <i data-lucide="lock" class="w-4 h-4 text-primary/30 shrink-0" title="Exercice clos"></i>
                    @elseif($p->isLocked())
                        <div class="flex items-center gap-2 shrink-0">
                            <i data-lucide="lock" class="w-3.5 h-3.5 text-primary/35" title="Période verrouillée"></i>
                            @if($canUnlock)
                                <button type="button"
                                        @click="openUnlock(@js(route('accounting.ledger.periods.unlock', $p)), @js($p->label()))"
                                        class="px-2.5 py-1.5 rounded-lg border border-amber-300 bg-amber-50 text-amber-900 text-[11px] font-semibold hover:bg-amber-100 transition-colors">
                                    Déverrouiller
                                </button>
                            @endif
                        </div>
                    @elseif($canLock)
                        <form method="POST" action="{{ route('accounting.ledger.periods.lock', $p) }}" class="shrink-0"
                              onsubmit="return confirm('Verrouiller {{ $p->label() }} ? Les écritures de la période seront protégées.');">
                            @csrf
                            <button type="submit"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition-colors
                                        {{ $p->isOverdue() ? 'bg-amber-500 text-white hover:bg-amber-600' : 'border border-secondary/25 text-primary/60 hover:text-primary hover:bg-accent/20' }}">
                                Verrouiller
                            </button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@empty
    <div class="bg-white rounded-xl border border-secondary/20 p-8 text-center text-primary/50 text-sm">
        Aucun exercice ouvert.
    </div>
@endforelse

{{-- Modale de déverrouillage exceptionnel (comptable uniquement) --}}
@if($hasUnlockablePeriod)
    <div x-show="unlockModalOpen" x-cloak
         @keydown.escape.window="unlockModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4">
        <div @click.outside="unlockModalOpen = false"
             class="w-full max-w-md rounded-2xl bg-white border border-secondary/20 shadow-xl overflow-hidden">
            <div class="px-5 py-4 border-b border-secondary/15 flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-700">Indépendance des exercices (cut-off)</p>
                    <h2 class="text-base font-semibold text-primary font-heading">
                        Déverrouiller <span x-text="unlockPeriodLabel"></span>
                    </h2>
                </div>
                <button type="button" @click="unlockModalOpen = false"
                        class="p-1.5 rounded-lg text-primary/45 hover:text-primary hover:bg-accent/20">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form method="POST" :action="unlockAction" class="p-5 space-y-4 text-xs">
                @csrf
                <p class="text-primary/70 leading-relaxed">
                    Cette action rouvre temporairement la période afin d’y enregistrer une <strong>contre-passation</strong> rattachée à l’exercice concerné. L’opération est tracée au journal d’audit. Pensez à reverrouiller la période juste après.
                </p>

                <div>
                    <label for="unlock_reason" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1.5">
                        Motif obligatoire (cut-off / contre-passation)
                    </label>
                    <textarea id="unlock_reason"
                              name="reason"
                              x-model="unlockReason"
                              rows="3"
                              minlength="5"
                              maxlength="255"
                              required
                              placeholder="Ex. Contre-passation d'une facture mal imputée sur la période (respect du cut-off)."
                              class="w-full rounded-lg border border-secondary/25 bg-white p-2.5 text-xs text-primary outline-none focus:border-primary"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="unlockModalOpen = false"
                            class="px-3.5 py-2 rounded-lg border border-secondary/25 bg-white text-primary hover:bg-accent/15">
                        Annuler
                    </button>
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-amber-600 text-white font-semibold hover:bg-amber-700 shadow-sm">
                        Confirmer le déverrouillage
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

</div>
@endsection
