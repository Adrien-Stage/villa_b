@extends('layouts.hotel')

@section('title', $entry ? 'Modifier le brouillon ' . $entry->number() : 'Nouvelle écriture comptable')

@php
    $isEdit = $entry !== null;
    $formAction = $isEdit
        ? route('accounting.ledger.entry.update', $entry)
        : route('accounting.ledger.entry.store');

    $oldLines = old('lines');
    $linesSeed = is_array($oldLines) && $oldLines !== []
        ? collect($oldLines)->map(fn ($l) => [
            'account' => (string) ($l['account'] ?? ''),
            'label' => (string) ($l['label'] ?? ''),
            'auxiliary_id' => ! empty($l['auxiliary_id']) ? (int) $l['auxiliary_id'] : '',
            'center' => (string) ($l['center'] ?? ''),
            'debit_fcfa' => ($l['debit'] ?? '') !== '' ? (string) $l['debit'] : '',
            'credit_fcfa' => ($l['credit'] ?? '') !== '' ? (string) $l['credit'] : '',
        ])->values()->all()
        : collect($initialLines)->map(fn ($l) => [
            'account' => (string) ($l['account'] ?? ''),
            'label' => (string) ($l['label'] ?? ''),
            'auxiliary_id' => ! empty($l['auxiliary_id']) ? (int) $l['auxiliary_id'] : '',
            'center' => (string) ($l['center'] ?? ''),
            'debit_fcfa' => ($l['debit_fcfa'] ?? '') !== '' ? (string) $l['debit_fcfa'] : '',
            'credit_fcfa' => ($l['credit_fcfa'] ?? '') !== '' ? (string) $l['credit_fcfa'] : '',
        ])->values()->all();

    $defaultJournal = old('journal_code', $entry?->journal?->code ?? ($preset['journal_code'] ?? 'VE'));
    $defaultDate = old('entry_date', $entry?->entry_date?->toDateString() ?? ($preset['date'] ?? now()->toDateString()));
    $defaultValueDate = old('value_date', $entry?->value_date?->toDateString() ?? ($preset['date'] ?? ''));
    $defaultRef = old('reference', $entry?->reference ?? ($preset['number'] ?? ''));
    $defaultLabel = old('label', $entry?->label ?? ($preset['label'] ?? ''));
    $defaultInvoiceKey = old('invoice_key', $selectedInvoiceKey);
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
            {{ $isEdit ? 'Modifier le brouillon ' . $entry->number() : 'Saisir une écriture comptable' }}
        </h1>
        <p class="text-sm text-primary/60 mt-1">
            Saisie en partie double SYSCOHADA, rattachable aux facturations clients (tous points de vente).
        </p>
    </div>
</div>

@include('accounting.ledger.partials.nav')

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
        <span class="font-mono text-[11px] text-amber-800">{{ $entry->number() }}</span>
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
          journalCode: @js($defaultJournal),
          entryDate: @js($defaultDate),
          valueDate: @js($defaultValueDate),
          reference: @js($defaultRef),
          label: @js($defaultLabel),
          invoiceKey: @js($defaultInvoiceKey),
          presetUrl: @js(route('accounting.ledger.entry.invoice_preset')),
      })"
      class="space-y-5">
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    {{-- Lien avec une facture client (multi-POS) --}}
    <section class="rounded-xl border border-secondary/20 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-2 mb-3">
            <div>
                <h2 class="text-sm font-semibold text-primary">Facture client associée (optionnel)</h2>
                <p class="text-xs text-primary/55 mt-0.5">
                    Sélectionnez une facture Hébergement, Mini-bar, POS Réception, Restaurant, Buffet, Banquet ou Boutique pour pré-remplir le tiers client (411000) et les lignes suggérées.
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[1fr_auto] gap-3 items-end">
            <div>
                <label for="invoice_key" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">
                    Facture client (tous POS)
                </label>
                <select id="invoice_key" name="invoice_key" x-model="invoiceKey"
                        @change="loadInvoicePreset()"
                        class="w-full h-10 px-3 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                    <option value="">— Écriture comptable libre (sans facture client liée) —</option>
                    @foreach($clientInvoices as $inv)
                        @php
                            $statusTag = match($inv['entry_status']) {
                                'posted' => ' [Déjà validée '.$inv['entry_number'].']',
                                'draft' => ' [Brouillon '.$inv['entry_number'].']',
                                default => '',
                            };
                        @endphp
                        <option value="{{ $inv['edition_key'] }}">
                            {{ $inv['number'] }} · {{ $inv['service_label'] }} ({{ $inv['pos_label'] }}) · {{ $inv['third_party'] }} · {{ number_format($inv['total'] / 100, 0, ',', ' ') }} FCFA · {{ $inv['date_fr'] }}{{ $statusTag }}
                        </option>
                    @endforeach
                </select>
            </div>

            <button type="button"
                    x-show="invoiceKey !== ''"
                    @click="loadInvoicePreset()"
                    class="h-10 px-3.5 rounded-lg border border-secondary/25 bg-accent/15 text-xs font-semibold text-primary hover:bg-accent/30 inline-flex items-center gap-1.5">
                <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                Pré-remplir les lignes
            </button>
        </div>

        <template x-if="existingEntryWarning">
            <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
                <span>
                    Cette facture est déjà liée à l’écriture <strong x-text="existingEntryWarning.number"></strong>.
                </span>
                <a :href="existingEntryWarning.url" class="font-semibold underline hover:no-underline">
                    Ouvrir l’écriture existante
                </a>
            </div>
        </template>
    </section>

    {{-- En-tête de l'écriture --}}
    <section class="rounded-xl border border-secondary/20 bg-white p-5 shadow-sm">
        <h2 class="text-sm font-semibold text-primary mb-3">Informations de l’écriture</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div>
                <label for="journal_code" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">Journal</label>
                <select id="journal_code" name="journal_code" x-model="journalCode" required
                        class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                    @foreach($journals as $j)
                        <option value="{{ $j->code }}">{{ $j->code }} — {{ $j->label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="entry_date" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">Date comptable</label>
                <input id="entry_date" type="date" name="entry_date" x-model="entryDate" required
                       class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
            </div>
            <div>
                <label for="value_date" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">Date pièce (opt.)</label>
                <input id="value_date" type="date" name="value_date" x-model="valueDate"
                       class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
            </div>
            <div>
                <label for="reference" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">N° Pièce / Référence</label>
                <input id="reference" type="text" name="reference" x-model="reference" maxlength="80" placeholder="Ex. H-2026-0001"
                       class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs font-mono text-primary outline-none focus:border-primary">
            </div>
            <div>
                <label for="label" class="block text-[11px] font-semibold uppercase tracking-wider text-primary/55 mb-1">Libellé général</label>
                <input id="label" type="text" name="label" x-model="label" required maxlength="255" placeholder="Objet de l’écriture"
                       class="w-full h-9 px-2.5 rounded-lg border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
            </div>
        </div>
    </section>

    {{-- Lignes Débit / Crédit --}}
    <section class="rounded-xl border border-secondary/20 bg-white shadow-sm overflow-hidden">
        <div class="px-5 py-3.5 border-b border-secondary/15 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-primary">Lignes comptables (montants en FCFA)</h2>
                <p class="text-[11px] text-primary/55">Au moins 2 lignes équilibrées (Total Débit = Total Crédit &gt; 0).</p>
            </div>
            <button type="button" @click="addLine()"
                    class="px-3 py-1.5 rounded-lg border border-secondary/25 bg-accent/15 text-xs font-semibold text-primary hover:bg-accent/30 inline-flex items-center gap-1.5">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                Ajouter une ligne
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-accent/20 text-primary/50 uppercase tracking-wider text-[10px]">
                    <tr>
                        <th class="px-3 py-2.5 text-left font-semibold min-w-[210px]">Compte SYSCOHADA</th>
                        <th class="px-3 py-2.5 text-left font-semibold min-w-[160px]">Libellé ligne</th>
                        <th class="px-3 py-2.5 text-left font-semibold min-w-[170px]">Tiers client (411/419)</th>
                        <th class="px-3 py-2.5 text-left font-semibold min-w-[130px]">Centre</th>
                        <th class="px-3 py-2.5 text-right font-semibold w-32">Débit (FCFA)</th>
                        <th class="px-3 py-2.5 text-right font-semibold w-32">Crédit (FCFA)</th>
                        <th class="px-2 py-2.5 w-10"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <template x-for="(line, idx) in lines" :key="idx">
                        <tr class="hover:bg-accent/5">
                            <td class="px-3 py-2">
                                <select :name="`lines[${idx}][account]`" x-model="line.account" required
                                        class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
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
                                <select :name="`lines[${idx}][auxiliary_id]`" x-model="line.auxiliary_id"
                                        class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                                    <option value="">— Aucun —</option>
                                    @foreach($customers as $cust)
                                        <option value="{{ $cust->id }}">{{ $cust->full_name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-3 py-2">
                                <select :name="`lines[${idx}][center]`" x-model="line.center"
                                        class="w-full h-8 px-2 rounded border border-secondary/25 bg-white text-xs text-primary outline-none focus:border-primary">
                                    <option value="">—</option>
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
                                <button type="button" @click="removeLine(idx)" x-show="lines.length > 2"
                                        class="p-1 rounded text-primary/40 hover:text-red-600 hover:bg-red-50" title="Retirer">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot class="border-t-2 border-secondary/25 bg-accent/15 text-xs font-semibold text-primary">
                    <tr>
                        <td colspan="4" class="px-3 py-2.5 text-right uppercase tracking-wider text-[10px]">
                            <span class="mr-3">Totaux</span>
                            <span x-show="isBalanced" class="inline-flex items-center rounded bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-[10px] text-emerald-700">
                                Équilibrée
                            </span>
                            <span x-show="!isBalanced" class="inline-flex items-center rounded bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] text-amber-800">
                                Écart : <span class="ml-1 tabular-nums" x-text="formatFcfa(Math.abs(totalDebit - totalCredit))"></span> FCFA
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
        journalCode: cfg.journalCode || 'VE',
        entryDate: cfg.entryDate || '',
        valueDate: cfg.valueDate || '',
        reference: cfg.reference || '',
        label: cfg.label || '',
        invoiceKey: cfg.invoiceKey || '',
        existingEntryWarning: null,
        addLine() {
            this.lines.push({ account: '', label: '', auxiliary_id: '', center: '', debit_fcfa: '', credit_fcfa: '' });
        },
        removeLine(idx) {
            if (this.lines.length > 2) {
                this.lines.splice(idx, 1);
            }
        },
        get totalDebit() {
            return this.lines.reduce((s, l) => s + (Number(l.debit_fcfa) || 0), 0);
        },
        get totalCredit() {
            return this.lines.reduce((s, l) => s + (Number(l.credit_fcfa) || 0), 0);
        },
        get nonZeroLinesCount() {
            return this.lines.filter(l => (Number(l.debit_fcfa) || 0) > 0 || (Number(l.credit_fcfa) || 0) > 0).length;
        },
        get isBalanced() {
            return this.totalDebit > 0 && Math.abs(this.totalDebit - this.totalCredit) < 0.01 && this.nonZeroLinesCount >= 2;
        },
        formatFcfa(val) {
            return Math.round(Number(val) || 0).toLocaleString('fr-FR');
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
                this.journalCode = data.journal_code || this.journalCode;
                if (data.date) {
                    this.entryDate = data.date;
                    this.valueDate = data.date;
                }
                this.reference = data.number || '';
                this.label = data.label || '';
                if (Array.isArray(data.lines) && data.lines.length >= 2) {
                    this.lines = data.lines.map(l => ({
                        account: l.account || '',
                        label: l.label || '',
                        auxiliary_id: l.auxiliary_id || '',
                        center: l.center || '',
                        debit_fcfa: Number(l.debit_fcfa) > 0 ? l.debit_fcfa : '',
                        credit_fcfa: Number(l.credit_fcfa) > 0 ? l.credit_fcfa : '',
                    }));
                }
            } catch (_) {}
        }
    };
}
</script>
@endsection
