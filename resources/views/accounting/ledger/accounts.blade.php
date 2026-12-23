@extends('layouts.hotel')

@section('title', 'Plan de comptes')

@php
    $classLabels = \App\Models\Account::CLASS_LABELS;
    $defaultAccountType = old('account_type', $tab === 'tiers' ? 'tiers' : 'general');
@endphp

@section('content')
<div class="mb-4">
    <h1 class="text-2xl font-semibold text-primary font-heading">Plan de comptes</h1>
    <p class="text-sm text-primary/60 mt-1">SYSCOHADA révisé — plan général et plan tiers</p>
</div>

@include('accounting.ledger.partials.nav')

@if (session('success'))
    <div role="status" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ session('success') }}
    </div>
@endif

@if ($errors->any())
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700">
        <p class="font-semibold mb-1">Impossible de créer le compte :</p>
        <ul class="list-disc pl-4 space-y-0.5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Formulaire de création d'un compte (général ou tiers) --}}
@if (app(\App\Services\PermissionResolver::class)->allows(auth()->user(), 'accounting.ledger.accounts.creer'))
    <section class="bg-white border border-secondary/20 rounded-xl p-5 mb-5 shadow-sm"
             x-data="{
                 code: @js((string) old('code', '')),
                 accountType: @js($defaultAccountType),
                 classLabels: @js($classLabels),
                 get detectedClass() {
                     const first = this.code.trim().charAt(0);
                     if (!/^[1-9]$/.test(first)) return null;
                     return { num: first, label: this.classLabels[first] || '' };
                 }
             }">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <div>
                <h2 class="text-sm font-semibold text-primary font-heading">Créer un compte comptable</h2>
                <p class="text-xs text-primary/60 mt-0.5">
                    Le code doit comporter entre 3 et 8 chiffres ; le compte est automatiquement classé selon son premier chiffre.
                </p>
            </div>
            <template x-if="detectedClass">
                <span class="inline-flex items-center gap-1.5 rounded-lg bg-accent/35 border border-secondary/25 px-3 py-1 text-xs font-semibold text-primary">
                    Classe <span x-text="detectedClass.num"></span> — <span x-text="detectedClass.label"></span>
                </span>
            </template>
        </div>

        <form action="{{ route('accounting.ledger.accounts.store') }}" method="POST"
              class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-end text-xs">
            @csrf
            <input type="hidden" name="kind" value="account">

            <div class="md:col-span-3">
                <span class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1.5">Type de compte</span>
                <div class="flex items-center gap-4 h-10 px-3 rounded-lg border border-secondary/25 bg-white text-xs text-primary">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="radio" name="account_type" value="general" x-model="accountType"
                               class="text-primary focus:ring-primary">
                        <span>Compte général</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="radio" name="account_type" value="tiers" x-model="accountType"
                               class="text-primary focus:ring-primary">
                        <span>Compte tiers</span>
                    </label>
                </div>
            </div>

            <div class="md:col-span-2">
                <label for="account_code" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1.5">
                    Code (3 à 8 car.)
                </label>
                <input id="account_code"
                       name="code"
                       type="text"
                       x-model="code"
                       inputmode="numeric"
                       minlength="3"
                       maxlength="8"
                       pattern="[1-9][0-9]{2,7}"
                       required
                       placeholder="Ex. 411001"
                       class="w-full h-10 px-3 rounded-lg border border-secondary/25 bg-white font-mono text-xs text-primary outline-none focus:border-primary">
            </div>

            <div class="md:col-span-4">
                <label for="account_label" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1.5">
                    Libellé du compte
                </label>
                <input id="account_label"
                       name="label"
                       type="text"
                       value="{{ old('label') }}"
                       maxlength="180"
                       required
                       placeholder="Intitulé du compte"
                       class="w-full h-10 px-3 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
            </div>

            <div class="md:col-span-2">
                <label for="account_postable" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1.5">
                    Usage
                </label>
                <select id="account_postable" name="is_postable"
                        class="w-full h-10 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                    <option value="1" @selected(old('is_postable', '1') == '1')>Compte imputable</option>
                    <option value="0" @selected(old('is_postable') === '0')>Regroupement</option>
                </select>
            </div>

            <div class="md:col-span-1 flex justify-end">
                <button type="submit"
                        class="w-full h-10 px-3 rounded-lg bg-primary text-white text-xs font-semibold hover:bg-surface-dark transition-colors shadow-sm">
                    Créer
                </button>
            </div>
        </form>
    </section>
@endif

{{-- Onglets Plan général / Comptes tiers --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-4 border-b border-secondary/20 pb-3">
    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Vue du plan comptable">
        <a href="{{ route('accounting.ledger.accounts', array_filter(['tab' => 'general', 'classe' => $classe, 'q' => request('q')])) }}"
           role="tab"
           aria-selected="{{ $tab === 'general' ? 'true' : 'false' }}"
           class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors {{ $tab === 'general' ? 'bg-primary text-white shadow-sm' : 'bg-white border border-secondary/25 text-primary/70 hover:text-primary' }}">
            <span>Plan général</span>
            <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ $tab === 'general' ? 'bg-white/20 text-white' : 'bg-accent/40 text-primary' }}">{{ $generalCount }}</span>
        </a>

        <a href="{{ route('accounting.ledger.accounts', array_filter(['tab' => 'tiers', 'q' => request('q')])) }}"
           role="tab"
           aria-selected="{{ $tab === 'tiers' ? 'true' : 'false' }}"
           class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors {{ $tab === 'tiers' ? 'bg-primary text-white shadow-sm' : 'bg-white border border-secondary/25 text-primary/70 hover:text-primary' }}">
            <span>Plan tiers</span>
            <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ $tab === 'tiers' ? 'bg-white/20 text-white' : 'bg-accent/40 text-primary' }}">{{ $tiersCount }}</span>
        </a>
    </div>
</div>

{{-- Filtres de recherche --}}
<form method="GET" action="{{ route('accounting.ledger.accounts') }}" class="flex flex-col sm:flex-row gap-2 mb-4">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <x-live-search
        name="q"
        target="#accounts-container"
        placeholder="Rechercher un code ou un intitulé…"
        width="w-full sm:max-w-sm"
    />
    @if ($tab === 'general')
        <select
            name="classe"
            onchange="this.form.submit()"
            class="rounded-lg border border-secondary/25 bg-white text-sm p-2.5">
            <option value="">Toutes les classes</option>
            @foreach ($classLabels as $num => $libelle)
                <option value="{{ $num }}" @selected($classe === $num)>Classe {{ $num }} — {{ $libelle }}</option>
            @endforeach
        </select>
    @endif
    <button
        type="submit"
        class="px-4 py-2.5 bg-primary text-white text-xs font-semibold rounded-lg hover:bg-surface-dark
            transition-colors shrink-0">
        Filtrer
    </button>
</form>

<div id="accounts-container">
@if ($tab === 'tiers')
    <div class="bg-white rounded-xl border border-secondary/20 shadow-sm overflow-hidden mb-4">
        <div class="px-5 py-3 border-b border-secondary/15 bg-accent/10 flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-primary">Plan tiers</h2>
            <span class="text-xs text-primary/60">{{ $tiersCount }} compte(s)</span>
        </div>
        @if ($tiersAccounts->isEmpty())
            <div class="p-8 text-center text-primary/50 text-sm">
                Aucun compte trouvé dans le plan tiers. Créez un compte tiers depuis le formulaire ci-dessus.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="bg-accent/15 text-primary/50 uppercase tracking-wider text-[10px]">
                        <tr>
                            <th class="px-5 py-2.5 text-left font-semibold">Code</th>
                            <th class="px-3 py-2.5 text-left font-semibold">Intitulé</th>
                            <th class="px-3 py-2.5 text-left font-semibold">Classe</th>
                            <th class="px-5 py-2.5 text-right font-semibold">Statut</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        @foreach ($tiersAccounts as $compte)
                            <tr class="hover:bg-accent/10 {{ $compte->is_postable ? '' : 'bg-accent/5' }}">
                                <td class="px-5 py-2.5 font-mono font-semibold whitespace-nowrap text-primary">
                                    {{ $compte->code }}
                                </td>
                                <td class="px-3 py-2.5 text-primary/80">
                                    {{ $compte->label }}
                                </td>
                                <td class="px-3 py-2.5 text-primary/60">
                                    Classe {{ $compte->account_class }} — {{ $classLabels[$compte->account_class] ?? '' }}
                                </td>
                                <td class="px-5 py-2.5 text-right whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded bg-secondary/15 text-primary text-[10px] font-semibold">
                                        tiers
                                    </span>
                                    @unless($compte->is_postable)
                                        <span class="ml-1 inline-flex px-1.5 py-0.5 rounded bg-accent/40 text-primary/60 text-[10px] font-semibold">
                                            regroupement
                                        </span>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@else
    @forelse ($comptes as $classeNum => $lignes)
        <div class="bg-white rounded-xl border border-secondary/20 shadow-sm overflow-hidden mb-4">
            <div class="px-5 py-3 border-b border-secondary/15 bg-accent/10">
                <h2 class="text-sm font-semibold text-primary">
                    Classe {{ $classeNum }} — {{ $classLabels[$classeNum] ?? '' }}
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <tbody class="divide-y divide-secondary/10">
                        @foreach ($lignes as $compte)
                            <tr class="hover:bg-accent/10 {{ $compte->is_postable ? '' : 'bg-accent/5' }}">
                                <td class="px-5 py-2 font-mono whitespace-nowrap {{ $compte->is_postable ? 'text-primary' : 'text-primary/45 font-semibold' }}">
                                    {{ $compte->code }}
                                </td>
                                <td class="px-3 py-2 {{ $compte->is_postable ? 'text-primary/75' : 'text-primary/45 font-semibold uppercase text-[10px] tracking-wider' }}">
                                    {{ $compte->label }}
                                </td>
                                <td class="px-5 py-2 text-right whitespace-nowrap">
                                    @unless($compte->is_postable)
                                        <span class="inline-flex px-1.5 py-0.5 rounded bg-accent/40 text-primary/60
                                            text-[10px] font-semibold">regroupement</span>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="bg-white rounded-xl border border-secondary/20 p-8 text-center text-primary/50 text-sm">
            Aucun compte ne correspond à cette recherche.
        </div>
    @endforelse
@endif
</div>
@endsection
