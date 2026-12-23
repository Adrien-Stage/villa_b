@extends('layouts.hotel')

@section('title', $entry ? 'Modifier le brouillon ' . $entry->displayPieceNumber() : 'Saisie comptable')

@php
    $isEdit = $entry !== null;
    $activeJournalCode = old('journal_code', $entry?->journal?->code ?? $selectedType);
    $activeTypeInfo = $activeJournalCode ? ($pieceTypes[$activeJournalCode] ?? null) : null;

    $formAction = $isEdit
        ? route('accounting.ledger.entry.update', $entry)
        : route('accounting.ledger.entry.store');

    $oldLines = old('lines');
    $linesSeed = is_array($oldLines) && $oldLines !== []
        ? collect($oldLines)->map(fn ($l) => [
            'account' => (string) ($l['account'] ?? ''),
            'account_kind' => (string) ($l['account_kind'] ?? 'general'),
            'label' => (string) ($l['label'] ?? ''),
            'auxiliary_type' => (string) ($l['auxiliary_type'] ?? ''),
            'auxiliary_id' => ! empty($l['auxiliary_id']) ? (int) $l['auxiliary_id'] : '',
            'center' => (string) ($l['center'] ?? ''),
            'due_date' => (string) ($l['due_date'] ?? ''),
            'debit_fcfa' => ($l['debit'] ?? '') !== '' ? (string) $l['debit'] : '',
            'credit_fcfa' => ($l['credit'] ?? '') !== '' ? (string) $l['credit'] : '',
        ])->values()->all()
        : collect($initialLines)->map(fn ($l) => [
            'account' => (string) ($l['account'] ?? ''),
            'account_kind' => (string) ($l['account_kind'] ?? 'general'),
            'label' => (string) ($l['label'] ?? ''),
            'auxiliary_type' => (string) ($l['auxiliary_type'] ?? ''),
            'auxiliary_id' => ! empty($l['auxiliary_id']) ? (int) $l['auxiliary_id'] : '',
            'center' => (string) ($l['center'] ?? ''),
            'due_date' => (string) ($l['due_date'] ?? ''),
            'debit_fcfa' => ($l['debit_fcfa'] ?? '') !== '' ? (string) $l['debit_fcfa'] : '',
            'credit_fcfa' => ($l['credit_fcfa'] ?? '') !== '' ? (string) $l['credit_fcfa'] : '',
        ])->values()->all();

    $defaultDate = old('entry_date', $entry?->entry_date?->toDateString() ?? ($preset['date'] ?? now()->toDateString()));
    $defaultValueDate = old('value_date', $entry?->value_date?->toDateString() ?? ($preset['date'] ?? ''));
    $defaultDueDate = old('due_date', $entry?->due_date?->toDateString() ?? ($preset['due_date'] ?? ''));
    $defaultInvoiceNumber = old('invoice_number', $entry?->invoice_number ?? ($preset['number'] ?? ($entry?->reference && $entry->reference !== $entry->piece_number ? $entry->reference : '')));
    $defaultLabel = old('label', $entry?->label ?? ($preset['label'] ?? ''));
    $defaultInvoiceKey = old('invoice_key', $selectedInvoiceKey);

    $invoiceOptions = $clientInvoices->values()->all();
@endphp

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ $isEdit ? route('accounting.ledger.entry', $entry) : route('accounting.ledger.journals') }}"
           class="text-xs text-primary/50 hover:text-primary inline-flex items-center gap-1 mb-2">
            <i data-lucide="arrow-left" class="w-3 h-3"></i>
            {{ $isEdit ? 'Retour à la fiche écriture' : 'Retour aux journaux' }}
        </a>
        <h1 class="text-2xl font-semibold text-primary font-heading">
            @if($isEdit)
                Modifier le brouillon {{ $entry->displayPieceNumber() }}
            @elseif($activeTypeInfo)
                Saisie comptable — {{ $activeTypeInfo['label'] }} ({{ $activeTypeInfo['code'] }})
            @else
                Nouvelle saisie comptable
            @endif
        </h1>
        <p class="text-sm text-primary/60 mt-1">
            {{ $activeTypeInfo
                ? "Saisie dédiée au journal {$activeTypeInfo['label']} — numérotation automatique de pièce {$nextPieceNumber}."
                : 'Étape 1 : choisissez le type de pièce à saisir pour ouvrir le formulaire dédié.' }}
        </p>
    </div>
</div>

@include('accounting.ledger.partials.nav')

@if(! $isEdit && $activeTypeInfo === null)
    {{-- ÉTAPE 1 : Sélection obligatoire du type de pièce avant d'ouvrir le formulaire --}}
    <section class="rounded-xl border border-secondary/20 bg-white p-6 shadow-sm">
        <div class="mb-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-primary/50">Étape 1 sur 2</p>
            <h2 class="text-base font-semibold text-primary font-heading">Sélectionner le type de pièce à saisir</h2>
            <p class="text-xs text-primary/60 mt-1">
                Choisissez la nature de l’opération. L’écriture sera automatiquement enregistrée sur le journal correspondant pour éviter toute erreur d’imputation.
            </p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
            @foreach($pieceTypes as $type)
                <a href="{{ route('accounting.ledger.entry.create', ['type' => $type['code']]) }}"
                   class="group flex items-start gap-3.5 rounded-xl border border-secondary/25 bg-white p-4 hover:border-primary hover:bg-accent/10 transition-colors shadow-sm">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary group-hover:bg-primary group-hover:text-white transition-colors">
                        <i data-lucide="{{ $type['icon'] }}" class="w-5 h-5"></i>
                    </span>
                    <span class="min-w-0">
                        <span class="flex items-center gap-2">
                            <span class="text-sm font-semibold text-primary">{{ $type['label'] }}</span>
                            <span class="font-mono text-[10px] font-semibold px-1.5 py-0.5 rounded bg-accent/40 text-primary/75">{{ $type['code'] }}</span>
                        </span>
                        <span class="block text-xs text-primary/60 mt-1">{{ $type['description'] }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    </section>
@else
    @if($isEdit)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="font-semibold">Statut : Brouillon modifiable</span>
                @if($entry->createdBy)
                    · Créé par <strong>{{ $entry->createdBy->name }}</strong> le {{ $entry->created_at?->format('d/m/Y à H:i') }}
                @endif
                @if($entry->updatedBy && $entry->last_edited_at)
                    · Dernière modification par <strong>{{ $entry->updatedBy->name }}</strong> le {{ $entry->last_edited_at->format('d/m/Y à H:i') }}
                @endif
            </div>
            <span class="font-mono text-[11px] font-semibold text-amber-800">{{ $entry->displayPieceNumber() }} · {{ $entry->number() }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700">
            <p class="font-semibold mb-1">Impossible d’enregistrer l’écriture :</p>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ $formAction }}"
          x-data="ledgerEntryForm({
              lines: @js($linesSeed),
              journalCode: @js($activeJournalCode),
              entryDate: @js($defaultDate),
              valueDate: @js($defaultValueDate),
              dueDate: @js($defaultDueDate),
              invoiceNumber: @js($defaultInvoiceNumber),
              label: @js($defaultLabel),
              invoiceKey: @js($defaultInvoiceKey),
              accounts: @js($accountOptions),
              invoices: @js($invoiceOptions),
              presetUrl: @js(route('accounting.ledger.entry.invoice_preset')),
          })"
          @submit="prepareSubmit($event)"
          class="space-y-5">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <input type="hidden" name="journal_code" :value="journalCode">
        <input type="hidden" name="invoice_key" :value="invoiceKey">
        <input type="hidden" name="value_date" :value="valueDate">

        {{-- Bandeau Type verrouillé + En-tête de la pièce --}}
        <section class="rounded-xl border border-secondary/20 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-4 mb-4 border-b border-secondary/15">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white">
                        <i data-lucide="{{ $activeTypeInfo['icon'] ?? 'file-text' }}" class="w-3.5 h-3.5"></i>
                        Type : {{ $activeTypeInfo['label'] ?? $activeJournalCode }} ({{ $activeJournalCode }})
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-accent/35 border border-secondary/20 px-3 py-1.5 text-xs font-mono font-semibold text-primary">
                        N° Pièce : {{ $nextPieceNumber }}
                    </span>
                </div>
                @if(! $isEdit)
                    <a href="{{ route('accounting.ledger.entry.create') }}"
                       class="text-xs font-medium text-primary/60 hover:text-primary underline">
                        Changer de type de pièce
                    </a>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                <div>
                    <label for="entry_date" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">
                        Date
                    </label>
                    <input id="entry_date" type="date" name="entry_date" x-model="entryDate" required
                           class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                </div>

                <div>
                    <label for="piece_number_preview" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">
                        N° de la pièce
                    </label>
                    <input id="piece_number_preview" type="text" value="{{ $nextPieceNumber }}" readonly
                           class="w-full h-9 px-2.5 rounded-lg border border-secondary/20 bg-accent/20 text-xs font-mono font-semibold text-primary outline-none cursor-default">
                </div>

                <div class="relative" @click.outside="invoiceDropdownOpen = false">
                    <label for="invoice_number" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">
                        N° Facture
                    </label>
                    <div class="flex gap-1.5">
                        <input id="invoice_number"
                               type="text"
                               name="invoice_number"
                               x-model="invoiceNumber"
                               @focus="invoiceDropdownOpen = true"
                               @input="onInvoiceInput()"
                               maxlength="80"
                               autocomplete="off"
                               placeholder="Ex. H-2026-0001"
                               class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs font-mono text-primary outline-none focus:border-primary">
                        <button type="button"
                                x-show="invoiceKey !== ''"
                                @click="loadInvoicePreset()"
                                title="Pré-remplir les lignes à partir de la facture"
                                class="h-9 px-2.5 shrink-0 rounded-lg border border-secondary/25 bg-accent/20 text-[11px] font-semibold text-primary hover:bg-accent/35">
                            Pré-remplir
                        </button>
                    </div>

                    <div x-show="invoiceDropdownOpen && filteredInvoices.length > 0" x-cloak
                         class="absolute z-30 left-0 right-0 mt-1 max-h-60 overflow-y-auto rounded-xl border border-secondary/25 bg-white shadow-lg divide-y divide-secondary/10">
                        <template x-for="inv in filteredInvoices" :key="inv.edition_key">
                            <button type="button"
                                    @click="selectInvoice(inv)"
                                    class="w-full px-3 py-2 text-left hover:bg-accent/15 flex items-center justify-between gap-2 text-xs">
                                <span class="min-w-0">
                                    <span class="font-mono font-semibold text-primary" x-text="inv.number"></span>
                                    <span class="text-primary/65 ml-1" x-text="'· ' + inv.third_party"></span>
                                    <span class="block text-[10px] text-primary/45" x-text="inv.service_label + ' (' + inv.pos_label + ') · ' + inv.date_fr"></span>
                                </span>
                                <span class="shrink-0 font-mono text-[11px] font-semibold text-primary" x-text="formatFcfa(inv.total / 100) + ' F'"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <div>
                    <label for="due_date" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">
                        Date d'échéance (optionnel)
                    </label>
                    <input id="due_date" type="date" name="due_date" x-model="dueDate"
                           @change="if (!composer.due_date) composer.due_date = dueDate"
                           class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                </div>

                <div>
                    <label for="label" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">
                        Libellé
                    </label>
                    <input id="label" type="text" name="label" x-model="label" required maxlength="255"
                           placeholder="Objet de la pièce comptable"
                           class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                </div>
            </div>

            <template x-if="existingEntryWarning">
                <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
                    <span>
                        Cette facture est déjà liée à l’écriture <strong x-text="existingEntryWarning.piece_number || existingEntryWarning.number"></strong>.
                    </span>
                    <a :href="existingEntryWarning.url" class="font-semibold underline hover:no-underline">
                        Ouvrir l’écriture existante
                    </a>
                </div>
            </template>
        </section>

        {{-- Saisie d'une ligne comptable (Boutons radio Général/Tiers, autocomplétion, échéance, Débit/Crédit) --}}
        <section class="rounded-xl border border-secondary/20 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-sm font-semibold text-primary">Saisie des mouvements de la pièce</h2>
                    <p class="text-[11px] text-primary/55">
                        Sélectionnez <strong>Général</strong> ou <strong>Tiers</strong> pour filtrer les numéros de compte, puis ajoutez chaque ligne jusqu’à l’équilibre Débit = Crédit.
                    </p>
                </div>
                <button type="button"
                        x-show="imbalanceAmount > 0"
                        @click="fillRemainingBalance()"
                        class="px-3 py-1.5 rounded-lg border border-primary/25 bg-primary/5 text-[11px] font-semibold text-primary hover:bg-primary/10">
                    Solder l’écart (<span x-text="suggestedSideLabel + ' ' + formatFcfa(imbalanceAmount) + ' FCFA'"></span>)
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end rounded-xl border border-secondary/20 bg-accent/10 p-3.5">
                {{-- Radios Général / Tiers --}}
                <div class="md:col-span-2">
                    <span class="block text-[10px] font-semibold uppercase tracking-wider text-primary/60 mb-1.5">Type de compte</span>
                    <div class="flex items-center gap-3 h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" name="_composer_kind" value="general" x-model="composer.account_kind"
                                   @change="onKindChange()" class="text-primary focus:ring-primary">
                            <span>Général</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" name="_composer_kind" value="tiers" x-model="composer.account_kind"
                                   @change="onKindChange()" class="text-primary focus:ring-primary">
                            <span>Tiers</span>
                        </label>
                    </div>
                </div>

                {{-- N° de compte avec propositions dynamiques --}}
                <div class="md:col-span-3 relative" @click.outside="accountDropdownOpen = false">
                    <label class="block text-[10px] font-semibold uppercase tracking-wider text-primary/60 mb-1.5">N° de compte</label>
                    <input type="text"
                           x-model="composer.accountSearch"
                           @focus="accountDropdownOpen = true"
                           @input="onAccountSearchInput()"
                           @keydown.enter.prevent="pickFirstMatchingAccount()"
                           autocomplete="off"
                           :placeholder="composer.account_kind === 'tiers' ? 'Ex. 411, 401, Clients…' : 'Ex. 706, 521, 601…'"
                           class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs font-mono text-primary outline-none focus:border-primary">
                    <p x-show="selectedAccountLabel" class="mt-1 text-[10px] text-primary/65 truncate" x-text="selectedAccountLabel"></p>

                    <div x-show="accountDropdownOpen && filteredAccounts.length > 0" x-cloak
                         class="absolute z-30 left-0 right-0 mt-1 max-h-56 overflow-y-auto rounded-xl border border-secondary/25 bg-white shadow-lg divide-y divide-secondary/10">
                        <template x-for="acc in filteredAccounts" :key="acc.code">
                            <button type="button"
                                    @click="selectAccount(acc)"
                                    class="w-full px-3 py-2 text-left hover:bg-accent/15 flex items-center justify-between gap-2 text-xs">
                                <span class="font-mono font-semibold text-primary shrink-0" x-text="acc.code"></span>
                                <span class="text-primary/75 truncate text-right" x-text="acc.label"></span>
                            </button>
                        </template>
                    </div>
                </div>

                {{-- Libellé ligne --}}
                <div class="md:col-span-3">
                    <label class="block text-[10px] font-semibold uppercase tracking-wider text-primary/60 mb-1.5">Libellé</label>
                    <input type="text" x-model="composer.label" maxlength="180"
                           placeholder="Libellé de l’écriture…"
                           class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                </div>

                {{-- Date d'échéance (optionnel) --}}
                <div class="md:col-span-2">
                    <label class="block text-[10px] font-semibold uppercase tracking-wider text-primary/60 mb-1.5">Échéance (opt.)</label>
                    <input type="date" x-model="composer.due_date"
                           class="w-full h-9 px-2 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                </div>

                {{-- Montant divisé en Débit / Crédit --}}
                <div class="md:col-span-2">
                    <div class="flex items-center justify-between text-[10px] font-semibold uppercase tracking-wider text-primary/60 mb-1.5">
                        <span>Montant</span>
                        <span class="inline-flex gap-2 normal-case font-medium">
                            <label class="inline-flex items-center gap-1 cursor-pointer">
                                <input type="radio" name="_composer_side" value="debit" x-model="composer.side" class="text-primary focus:ring-primary">
                                <span>Débit</span>
                            </label>
                            <label class="inline-flex items-center gap-1 cursor-pointer">
                                <input type="radio" name="_composer_side" value="credit" x-model="composer.side" class="text-primary focus:ring-primary">
                                <span>Crédit</span>
                            </label>
                        </span>
                    </div>
                    <input type="number" step="1" min="0" x-model="composer.amount"
                           @keydown.enter.prevent="commitComposerLine()"
                           placeholder="0 FCFA"
                           class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-right tabular-nums text-primary outline-none focus:border-primary">
                </div>

                {{-- Tiers Wetchah optionnel si compte tiers + bouton Ajouter --}}
                <div class="md:col-span-12 flex flex-wrap items-center justify-between gap-3 pt-1">
                    <div class="flex flex-wrap items-center gap-2.5" x-show="composer.account_kind === 'tiers'" x-cloak>
                        <label class="text-[11px] font-medium text-primary/65">Tiers associé (optionnel) :</label>
                        <select x-model="composer.auxCombo" @change="syncComposerAux()"
                                class="h-8 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                            <option value="">— Sans rattachement tiers —</option>
                            <optgroup label="Clients">
                                @foreach($customers as $cust)
                                    <option value="customer:{{ $cust->id }}">{{ $cust->full_name }}</option>
                                @endforeach
                            </optgroup>
                            <optgroup label="Fournisseurs">
                                @foreach($suppliers as $sup)
                                    <option value="supplier:{{ $sup->id }}">{{ $sup->name }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                    </div>

                    <div class="flex items-center gap-2 ml-auto">
                        <span x-show="composerError" class="text-[11px] font-medium text-red-600" x-text="composerError"></span>
                        <button type="button" @click="commitComposerLine()"
                                class="h-9 px-4 rounded-lg bg-primary text-white text-xs font-semibold hover:bg-surface-dark inline-flex items-center gap-1.5 shadow-sm">
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                            Ajouter la ligne
                        </button>
                    </div>
                </div>
            </div>
        </section>

        {{-- Tableau des lignes de la pièce --}}
        <section class="rounded-xl border border-secondary/20 bg-white shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-secondary/15 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-primary">Lignes de la pièce <span class="font-mono">{{ $nextPieceNumber }}</span></h2>
                    <p class="text-[11px] text-primary/55">Au moins 2 lignes équilibrées (Total Débit = Total Crédit &gt; 0).</p>
                </div>
                <button type="button" @click="addBlankLine()"
                        class="px-3 py-1.5 rounded-lg border border-secondary/25 bg-accent/15 text-xs font-semibold text-primary hover:bg-accent/30 inline-flex items-center gap-1.5">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    Ligne vide
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="bg-accent/20 text-primary/50 uppercase tracking-wider text-[10px]">
                        <tr>
                            <th class="px-3 py-2.5 text-left font-semibold w-24">Type</th>
                            <th class="px-3 py-2.5 text-left font-semibold min-w-[210px]">N° Compte</th>
                            <th class="px-3 py-2.5 text-left font-semibold min-w-[150px]">Libellé</th>
                            <th class="px-3 py-2.5 text-left font-semibold w-32">Échéance</th>
                            <th class="px-3 py-2.5 text-left font-semibold min-w-[150px]">Tiers / Centre</th>
                            <th class="px-3 py-2.5 text-right font-semibold w-32">Débit (FCFA)</th>
                            <th class="px-3 py-2.5 text-right font-semibold w-32">Crédit (FCFA)</th>
                            <th class="px-2 py-2.5 w-10"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <template x-if="lines.length === 0">
                            <tr>
                                <td colspan="8" class="px-5 py-8 text-center text-primary/50 text-xs">
                                    Aucune ligne ajoutée pour le moment. Saisissez une ligne ci-dessus et cliquez sur « Ajouter la ligne ».
                                </td>
                            </tr>
                        </template>
                        <template x-for="(line, idx) in lines" :key="idx">
                            <tr class="hover:bg-accent/5">
                                <td class="px-3 py-2">
                                    <select :name="`lines[${idx}][account_kind]`" x-model="line.account_kind"
                                            class="w-full h-8 px-1.5 rounded border border-secondary/25 bg-white text-[11px] text-primary outline-none focus:border-primary">
                                        <option value="general">Général</option>
                                        <option value="tiers">Tiers</option>
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <select :name="`lines[${idx}][account]`" x-model="line.account" required
                                            class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-xs font-mono text-primary outline-none focus:border-primary">
                                        <option value="">Choisir un compte…</option>
                                        @foreach($accounts as $acc)
                                            <option value="{{ $acc->code }}">{{ $acc->code }} — {{ $acc->label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <input type="text" :name="`lines[${idx}][label]`" x-model="line.label" maxlength="180"
                                           placeholder="Détail…"
                                           class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="date" :name="`lines[${idx}][due_date]`" x-model="line.due_date"
                                           class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-[11px] text-primary outline-none focus:border-primary">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="hidden" :name="`lines[${idx}][auxiliary_type]`" :value="line.auxiliary_type">
                                    <input type="hidden" :name="`lines[${idx}][auxiliary_id]`" :value="line.auxiliary_id">
                                    <select :name="`lines[${idx}][center]`" x-model="line.center"
                                            class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-[11px] text-primary outline-none focus:border-primary">
                                        <option value="">— Centre —</option>
                                        @foreach($centers as $cCode => $cLabel)
                                            <option value="{{ $cCode }}">{{ $cLabel }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="1" min="0"
                                           :name="`lines[${idx}][debit]`" x-model="line.debit_fcfa"
                                           @input="if (Number(line.debit_fcfa) > 0) line.credit_fcfa = ''"
                                           class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-xs text-right tabular-nums text-primary outline-none focus:border-primary">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="1" min="0"
                                           :name="`lines[${idx}][credit]`" x-model="line.credit_fcfa"
                                           @input="if (Number(line.credit_fcfa) > 0) line.debit_fcfa = ''"
                                           class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-xs text-right tabular-nums text-primary outline-none focus:border-primary">
                                </td>
                                <td class="px-2 py-2 text-center">
                                    <button type="button" @click="removeLine(idx)"
                                            class="p-1 rounded text-primary/40 hover:text-red-600 hover:bg-red-50" title="Retirer">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot class="border-t-2 border-secondary/25 bg-accent/15 text-xs font-semibold text-primary">
                        <tr>
                            <td colspan="5" class="px-3 py-2.5 text-right uppercase tracking-wider text-[10px]">
                                <span class="mr-3">Totaux</span>
                                <span x-show="isBalanced" class="inline-flex items-center rounded bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-[10px] text-emerald-700">
                                    Équilibrée
                                </span>
                                <span x-show="!isBalanced" class="inline-flex items-center rounded bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] text-amber-800">
                                    Écart : <span class="ml-1 tabular-nums" x-text="formatFcfa(imbalanceAmount)"></span> FCFA
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatFcfa(totalDebit) + ' FCFA'"></td>
                            <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatFcfa(totalCredit) + ' FCFA'"></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-end gap-2.5">
            <a href="{{ $isEdit ? route('accounting.ledger.entry', $entry) : route('accounting.ledger.journals') }}"
               class="px-4 py-2 rounded-lg border border-secondary/25 bg-white text-xs font-medium text-primary hover:bg-accent/15">
                Annuler
            </a>
            <button type="submit" name="action" value="draft"
                    class="px-4 py-2 rounded-lg border border-primary/30 bg-white text-xs font-semibold text-primary hover:bg-accent/20">
                {{ $isEdit ? 'Enregistrer les modifications du brouillon' : 'Enregistrer en brouillon' }}
            </button>
            <button type="submit" name="action" value="validate"
                    :disabled="!isBalanced"
                    :class="!isBalanced ? 'opacity-50 cursor-not-allowed' : 'hover:bg-surface-dark'"
                    class="px-5 py-2 rounded-lg bg-primary text-xs font-semibold text-white shadow-sm transition-colors">
                {{ $isEdit ? 'Modifier et valider au grand livre' : 'Enregistrer et valider au grand livre' }}
            </button>
        </div>
    </form>

    <script>
    function ledgerEntryForm(cfg) {
        return {
            lines: cfg.lines || [],
            journalCode: cfg.journalCode || 'VT',
            entryDate: cfg.entryDate || '',
            valueDate: cfg.valueDate || '',
            dueDate: cfg.dueDate || '',
            invoiceNumber: cfg.invoiceNumber || '',
            label: cfg.label || '',
            invoiceKey: cfg.invoiceKey || '',
            accounts: cfg.accounts || [],
            invoices: cfg.invoices || [],
            invoiceDropdownOpen: false,
            accountDropdownOpen: false,
            existingEntryWarning: null,
            composerError: '',
            composer: {
                account_kind: cfg.journalCode === 'AC' || cfg.journalCode === 'VT' ? 'tiers' : 'general',
                account: '',
                accountSearch: '',
                label: cfg.label || '',
                due_date: cfg.dueDate || '',
                side: cfg.journalCode === 'AC' ? 'credit' : 'debit',
                amount: '',
                auxCombo: '',
                auxiliary_type: '',
                auxiliary_id: '',
                center: '',
            },
            get filteredAccounts() {
                const term = (this.composer.accountSearch || '').trim().toLowerCase();
                return this.accounts
                    .filter(a => a.kind === this.composer.account_kind)
                    .filter(a => !term || a.code.toLowerCase().includes(term) || a.label.toLowerCase().includes(term))
                    .slice(0, 25);
            },
            get selectedAccountLabel() {
                const found = this.accounts.find(a => a.code === this.composer.account);
                return found ? `${found.code} — ${found.label}` : '';
            },
            get filteredInvoices() {
                const term = (this.invoiceNumber || '').trim().toLowerCase();
                const expectedKind = this.journalCode === 'AC' ? 'supplier' : (this.journalCode === 'OD' ? null : 'client');
                return this.invoices
                    .filter(inv => !expectedKind || inv.kind === expectedKind)
                    .filter(inv => !term || inv.number.toLowerCase().includes(term) || (inv.third_party || '').toLowerCase().includes(term))
                    .slice(0, 20);
            },
            get totalDebit() {
                return this.lines.reduce((s, l) => s + (Number(l.debit_fcfa) || 0), 0);
            },
            get totalCredit() {
                return this.lines.reduce((s, l) => s + (Number(l.credit_fcfa) || 0), 0);
            },
            get imbalanceAmount() {
                return Math.abs(this.totalDebit - this.totalCredit);
            },
            get suggestedSideLabel() {
                return this.totalDebit >= this.totalCredit ? 'Crédit' : 'Débit';
            },
            get nonZeroLinesCount() {
                return this.lines.filter(l => (Number(l.debit_fcfa) || 0) > 0 || (Number(l.credit_fcfa) || 0) > 0).length;
            },
            get isBalanced() {
                return this.totalDebit > 0 && this.imbalanceAmount < 0.01 && this.nonZeroLinesCount >= 2;
            },
            formatFcfa(val) {
                return Math.round(Number(val) || 0).toLocaleString('fr-FR');
            },
            onKindChange() {
                this.composer.account = '';
                this.composer.accountSearch = '';
                this.composer.auxCombo = '';
                this.composer.auxiliary_type = '';
                this.composer.auxiliary_id = '';
                this.accountDropdownOpen = true;
            },
            onAccountSearchInput() {
                this.accountDropdownOpen = true;
                const exact = this.accounts.find(a => a.kind === this.composer.account_kind && a.code === this.composer.accountSearch.trim());
                this.composer.account = exact ? exact.code : '';
            },
            pickFirstMatchingAccount() {
                if (this.filteredAccounts.length > 0) {
                    this.selectAccount(this.filteredAccounts[0]);
                }
            },
            selectAccount(acc) {
                this.composer.account = acc.code;
                this.composer.accountSearch = acc.code;
                this.composer.account_kind = acc.kind;
                this.accountDropdownOpen = false;
            },
            syncComposerAux() {
                if (!this.composer.auxCombo) {
                    this.composer.auxiliary_type = '';
                    this.composer.auxiliary_id = '';
                    return;
                }
                const [type, id] = this.composer.auxCombo.split(':');
                this.composer.auxiliary_type = type || '';
                this.composer.auxiliary_id = id ? Number(id) : '';
            },
            fillRemainingBalance() {
                if (this.imbalanceAmount <= 0) return;
                this.composer.side = this.totalDebit >= this.totalCredit ? 'credit' : 'debit';
                this.composer.amount = Math.round(this.imbalanceAmount);
            },
            commitComposerLine() {
                this.composerError = '';
                if (!this.composer.account) {
                    const first = this.filteredAccounts[0];
                    if (first && first.code === this.composer.accountSearch.trim()) {
                        this.composer.account = first.code;
                    } else {
                        this.composerError = 'Sélectionnez un N° de compte valide dans la liste.';
                        return false;
                    }
                }
                const amt = Number(this.composer.amount) || 0;
                if (amt <= 0) {
                    this.composerError = 'Saisissez un montant supérieur à zéro.';
                    return false;
                }
                this.lines.push({
                    account: this.composer.account,
                    account_kind: this.composer.account_kind,
                    label: this.composer.label || this.label || '',
                    auxiliary_type: this.composer.auxiliary_type || '',
                    auxiliary_id: this.composer.auxiliary_id || '',
                    center: this.composer.center || '',
                    due_date: this.composer.due_date || this.dueDate || '',
                    debit_fcfa: this.composer.side === 'debit' ? amt : '',
                    credit_fcfa: this.composer.side === 'credit' ? amt : '',
                });
                this.composer.account = '';
                this.composer.accountSearch = '';
                this.composer.amount = '';
                this.composer.auxCombo = '';
                this.composer.auxiliary_type = '';
                this.composer.auxiliary_id = '';
                this.composer.side = this.totalDebit > this.totalCredit ? 'credit' : 'debit';
                return true;
            },
            addBlankLine() {
                this.lines.push({
                    account: '',
                    account_kind: 'general',
                    label: this.label || '',
                    auxiliary_type: '',
                    auxiliary_id: '',
                    center: '',
                    due_date: this.dueDate || '',
                    debit_fcfa: '',
                    credit_fcfa: '',
                });
            },
            removeLine(idx) {
                this.lines.splice(idx, 1);
            },
            prepareSubmit() {
                if (this.composer.account && (Number(this.composer.amount) || 0) > 0) {
                    this.commitComposerLine();
                }
            },
            onInvoiceInput() {
                this.invoiceDropdownOpen = true;
                const match = this.invoices.find(i => i.number.toLowerCase() === (this.invoiceNumber || '').trim().toLowerCase());
                this.invoiceKey = match ? match.edition_key : '';
                if (!match) this.existingEntryWarning = null;
            },
            selectInvoice(inv) {
                this.invoiceNumber = inv.number;
                this.invoiceKey = inv.edition_key;
                if (inv.due_date && !this.dueDate) {
                    this.dueDate = inv.due_date;
                    this.composer.due_date = inv.due_date;
                }
                this.invoiceDropdownOpen = false;
                this.loadInvoicePreset();
            },
            async loadInvoicePreset() {
                this.existingEntryWarning = null;
                if (!this.invoiceKey) return;
                try {
                    const res = await fetch(cfg.presetUrl + '?invoice=' + encodeURIComponent(this.invoiceKey), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (!data.found) return;
                    if (data.existing_entry) {
                        this.existingEntryWarning = data.existing_entry;
                    }
                    if (data.date) {
                        this.valueDate = data.date;
                    }
                    if (data.due_date) {
                        this.dueDate = data.due_date;
                        this.composer.due_date = data.due_date;
                    }
                    this.invoiceNumber = data.number || this.invoiceNumber;
                    if (!this.label) {
                        this.label = data.label || '';
                    }
                    if (this.label && !this.composer.label) {
                        this.composer.label = this.label;
                    }
                    if (Array.isArray(data.lines) && data.lines.length >= 2) {
                        this.lines = data.lines.map(l => ({
                            account: l.account || '',
                            account_kind: l.account_kind || 'general',
                            label: l.label || '',
                            auxiliary_type: l.auxiliary_type && l.auxiliary_type.includes('Supplier') ? 'supplier' : (l.auxiliary_id ? 'customer' : ''),
                            auxiliary_id: l.auxiliary_id || '',
                            center: l.center || '',
                            due_date: data.due_date || this.dueDate || '',
                            debit_fcfa: Number(l.debit_fcfa) > 0 ? l.debit_fcfa : '',
                            credit_fcfa: Number(l.credit_fcfa) > 0 ? l.credit_fcfa : '',
                        }));
                    }
                } catch (_) {}
            }
        };
    }
    </script>
@endif
@endsection
