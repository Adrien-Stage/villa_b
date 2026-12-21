@extends('layouts.hotel')

@section('title', "Dossier {$dossier->reference} — Reprise des données")

@section('content')
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full border border-secondary/30 bg-white px-2.5 py-0.5 font-mono text-xs font-semibold text-primary">
                {{ $dossier->reference }}
            </span>
            <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                {{ $dossier->typeLabel() }}
            </span>
            <span class="rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-semibold text-primary">
                {{ $dossier->statusLabel() }}
            </span>
        </div>
        <h1 class="mt-2 font-heading text-2xl font-semibold text-primary">{{ $dossier->title }}</h1>
        <p class="mt-0.5 text-xs text-primary/55">
            Origine : <strong>{{ $dossier->source_system }}</strong>
            @if($dossier->cutover_at)
                · Bascule : {{ $dossier->cutover_at->format('d/m/Y H:i') }}
            @endif
            @if($dossier->period_start_at)
                · Panne : {{ $dossier->period_start_at->format('d/m/Y H:i') }} → {{ $dossier->period_end_at?->format('d/m/Y H:i') ?? 'En cours' }}
            @endif
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('reprise.dossiers.report', $dossier) }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
            <i data-lucide="printer" class="h-3.5 w-3.5" aria-hidden="true"></i>
            Rapport de rapprochement
        </a>
        @droit('reprise.dossiers.export')
            <a href="{{ route('reprise.dossiers.export', $dossier) }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
                <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Exporter CSV
            </a>
        @enddroit
        @droit('reprise.pieces.preview')
            <form method="POST" action="{{ route('reprise.pieces.preview', $dossier) }}">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-sky-300 bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-800 hover:bg-sky-100">
                    <i data-lucide="shield-check" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Contrôle à blanc
                </button>
            </form>
        @enddroit
        @droit('reprise.pieces.appliquer')
            <form method="POST" action="{{ route('reprise.pieces.apply_batch', $dossier) }}"
                  onsubmit="return confirm('Intégrer toutes les pièces prêtes en base ?');">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                    <i data-lucide="check-check" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Appliquer les prêtes
                </button>
            </form>
        @enddroit
        @droit('reprise.dossiers.close')
            @if(! $dossier->isClosed())
                <form method="POST" action="{{ route('reprise.dossiers.close', $dossier) }}"
                      onsubmit="return confirm('Clôturer définitivement ce dossier de reprise ?');">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:opacity-95">
                        Clôturer
                    </button>
                </form>
            @endif
        @enddroit
    </div>
</div>

@include('reprise.partials.flash')

{{-- Synthèse par service --}}
<div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach($previewSummary['by_service'] as $svcKey => $svc)
        @if($svc['total_count'] > 0 || $svc['reference_cents'] !== null)
            <div class="rounded-xl border border-secondary/15 bg-white p-3.5 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-primary">{{ $svc['label'] }}</span>
                    <span class="font-mono text-[11px] text-primary/50">{{ $svc['total_count'] }} pièce(s)</span>
                </div>
                <p class="mt-1.5 font-heading text-lg font-semibold text-primary">
                    {{ number_format($svc['recovered_cents'] / 100, 0, ',', ' ') }} FCFA
                </p>
                @if($svc['reference_cents'] !== null)
                    <p class="mt-0.5 text-[11px] {{ $svc['variance_cents'] === 0 ? 'text-emerald-700' : 'text-amber-700' }}">
                        Attendu : {{ number_format($svc['reference_cents'] / 100, 0, ',', ' ') }}
                        (écart {{ number_format($svc['variance_cents'] / 100, 0, ',', ' ') }})
                    </p>
                @endif
                <p class="mt-1 text-[11px] text-primary/55">
                    {{ $svc['applied_count'] }} appliquée(s) · {{ $svc['ready_count'] }} prête(s)
                    @if($svc['conflict_count'] > 0)
                        · <span class="font-semibold text-red-700">{{ $svc['conflict_count'] }} conflit(s)</span>
                    @endif
                </p>
            </div>
        @endif
    @endforeach
</div>

@if($previewSummary['missing_numbers'] !== [])
    <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
        <p class="font-semibold">Trous de numéros détectés dans les carnets papier :</p>
        <ul class="mt-1 list-inside list-disc space-y-0.5">
            @foreach($previewSummary['missing_numbers'] as $miss)
                <li>
                    <strong>{{ $services[$miss['service']] ?? $miss['service'] }} — {{ $miss['source_name'] }} ({{ $miss['series_code'] }}) :</strong>
                    numéros manquants {{ implode(', ', array_slice($miss['gaps'], 0, 15)) }}{{ count($miss['gaps']) > 15 ? '…' : '' }}
                </li>
            @endforeach
        </ul>
    </div>
@endif

@if($importPreview)
    <div class="mb-6 rounded-xl border border-indigo-200 bg-indigo-50/60 p-4">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-indigo-950">Aperçu d'import en attente (aucune écriture métier effectuée)</h2>
                <p class="text-xs text-indigo-800">
                    {{ $importPreview['summary']['ready'] }} prête(s),
                    {{ $importPreview['summary']['duplicate_same_hash'] }} doublon(s) ignoré(s),
                    {{ $importPreview['summary']['conflict'] }} conflit(s),
                    {{ $importPreview['summary']['already_exists'] }} déjà existante(s) en base.
                </p>
            </div>
            @droit('reprise.pieces.import')
                <form method="POST" action="{{ route('reprise.pieces.import_commit', $dossier) }}">
                    @csrf
                    <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">
                        Créer les brouillons analysés
                    </button>
                </form>
            @enddroit
        </div>
        <div class="max-h-60 overflow-auto rounded-lg border border-indigo-200 bg-white">
            <table class="min-w-full text-left text-xs">
                <thead class="bg-indigo-50 text-indigo-900">
                    <tr>
                        <th class="px-3 py-2">Ligne</th>
                        <th class="px-3 py-2">Référence</th>
                        <th class="px-3 py-2">Date</th>
                        <th class="px-3 py-2">Montant FCFA</th>
                        <th class="px-3 py-2">Verdict</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-indigo-100">
                    @foreach($importPreview['rows'] as $row)
                        <tr>
                            <td class="px-3 py-1.5 font-mono">{{ $row['row_number'] }}</td>
                            <td class="px-3 py-1.5 font-semibold">{{ $row['external_reference'] }}</td>
                            <td class="px-3 py-1.5">{{ $row['business_date'] }}</td>
                            <td class="px-3 py-1.5">{{ number_format(($row['amount_cents'] ?? 0) / 100, 0, ',', ' ') }}</td>
                            <td class="px-3 py-1.5">{{ $row['analysis_status'] }} — {{ $row['analysis_note'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div x-data="{ tab: 'pieces' }" class="space-y-4">
    <div class="flex flex-wrap gap-2 border-b border-secondary/20 pb-2">
        <button type="button" @click="tab = 'pieces'"
                :class="tab === 'pieces' ? 'bg-primary text-white' : 'bg-white text-primary border border-secondary/25'"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold">
            Pièces du dossier ({{ $items->total() }})
        </button>
        @droit('reprise.pieces.creer')
            <button type="button" @click="tab = 'saisie'"
                    :class="tab === 'saisie' ? 'bg-primary text-white' : 'bg-white text-primary border border-secondary/25'"
                    class="rounded-lg px-3.5 py-2 text-xs font-semibold">
                Saisie manuelle &amp; Import CSV/XLSX
            </button>
        @enddroit
        <button type="button" @click="tab = 'carnets'"
                :class="tab === 'carnets' ? 'bg-primary text-white' : 'bg-white text-primary border border-secondary/25'"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold">
            Carnets papier ({{ $dossier->registers->count() }})
        </button>
        @droit('reprise.justificatifs.voir')
            <button type="button" @click="tab = 'justificatifs'"
                    :class="tab === 'justificatifs' ? 'bg-primary text-white' : 'bg-white text-primary border border-secondary/25'"
                    class="rounded-lg px-3.5 py-2 text-xs font-semibold">
                Justificatifs privés ({{ $dossier->attachments->count() }})
            </button>
        @enddroit
        <button type="button" @click="tab = 'audit'"
                :class="tab === 'audit' ? 'bg-primary text-white' : 'bg-white text-primary border border-secondary/25'"
                class="rounded-lg px-3.5 py-2 text-xs font-semibold">
            Journal de traçabilité
        </button>
    </div>

    {{-- ONGLET PIÈCES --}}
    <div x-show="tab === 'pieces'">
        <form method="GET" action="{{ route('reprise.dossiers.show', $dossier) }}" class="mb-4 flex flex-wrap gap-2">
            <select name="service" onchange="this.form.submit()" class="rounded-lg border border-secondary/30 bg-white px-3 py-1.5 text-xs">
                <option value="">Tous les services</option>
                @foreach($services as $k => $v)
                    <option value="{{ $k }}" @selected(request('service') === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" class="rounded-lg border border-secondary/30 bg-white px-3 py-1.5 text-xs">
                <option value="">Tous les statuts</option>
                @foreach(\App\Models\RecoveryItem::STATUSES as $k => $v)
                    <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <select name="document_type" onchange="this.form.submit()" class="rounded-lg border border-secondary/30 bg-white px-3 py-1.5 text-xs">
                <option value="">Tous les types de pièces</option>
                @foreach($documentTypes as $k => $v)
                    <option value="{{ $k }}" @selected(request('document_type') === $k)>{{ $v }}</option>
                @endforeach
            </select>
        </form>

        <x-table :rows="$items" empty="Aucune pièce enregistrée dans ce dossier." empty-icon="file-text" caption="Pièces de reprise">
            <x-slot:head>
                <x-table.col>Référence</x-table.col>
                <x-table.col>Type &amp; Service</x-table.col>
                <x-table.col hide="sm">Date métier</x-table.col>
                <x-table.col align="right">Montant</x-table.col>
                <x-table.col>Statut &amp; Contrôle</x-table.col>
                <x-table.col actions />
            </x-slot:head>

            @foreach($items as $piece)
                @php
                    $stBadge = match ($piece->status) {
                        'draft'            => 'border-slate-200 bg-slate-100 text-slate-700',
                        'ready'            => 'border-sky-200 bg-sky-50 text-sky-700',
                        'applied'          => 'border-emerald-200 bg-emerald-50 text-emerald-700',
                        'archived'         => 'border-purple-200 bg-purple-50 text-purple-700',
                        'conflict'         => 'border-red-200 bg-red-50 text-red-700',
                        'matched_existing' => 'border-amber-200 bg-amber-50 text-amber-800',
                        'cancelled'        => 'border-slate-200 bg-slate-50 text-slate-400',
                        default            => 'border-slate-200 bg-slate-100 text-slate-600',
                    };
                    $applyRoute = $piece->requiresFinancialApproval()
                        ? route('reprise.pieces.apply_financial', [$dossier, $piece])
                        : route('reprise.pieces.apply', [$dossier, $piece]);
                    $applyPerm = $piece->requiresFinancialApproval() ? 'reprise.pieces.appliquer_financier' : 'reprise.pieces.appliquer';
                @endphp
                <x-table.row>
                    <x-table.cell nowrap>
                        <span class="font-mono text-xs font-semibold text-primary">{{ $piece->external_reference }}</span>
                        @if($piece->paper_author_name)
                            <span class="block text-[11px] text-primary/50">Auteur : {{ $piece->paper_author_name }}</span>
                        @endif
                    </x-table.cell>
                    <x-table.cell>
                        <p class="text-xs font-semibold text-primary">{{ $piece->documentTypeLabel() }}</p>
                        <p class="text-[11px] text-primary/55">
                            {{ $services[$piece->service] ?? $piece->service }}
                            @if($piece->requiresFinancialApproval())
                                · <span class="font-medium text-amber-700">Financier / Comptable</span>
                            @endif
                        </p>
                    </x-table.cell>
                    <x-table.cell hide="sm" nowrap>
                        <span class="text-xs text-primary">{{ $piece->business_date?->format('d/m/Y') ?? '—' }}</span>
                        @if($piece->real_occurred_at)
                            <span class="block text-[11px] text-primary/50">{{ $piece->real_occurred_at->format('H:i') }}</span>
                        @endif
                    </x-table.cell>
                    <x-table.cell align="right" nowrap>
                        <span class="font-semibold text-primary">{{ $piece->formattedAmount() }}</span>
                    </x-table.cell>
                    <x-table.cell>
                        <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-semibold {{ $stBadge }}">
                            {{ $piece->statusLabel() }}
                        </span>
                        @if($piece->validation_errors)
                            <p class="mt-1 text-[11px] text-red-700">{{ implode(' · ', $piece->validation_errors) }}</p>
                        @elseif($piece->target_model_type)
                            <p class="mt-1 text-[11px] text-emerald-700">Cible : {{ class_basename($piece->target_model_type) }}#{{ $piece->target_model_id }}</p>
                        @endif
                    </x-table.cell>
                    <x-table.cell>
                        <div class="flex flex-wrap justify-end gap-1.5">
                            @if(in_array($piece->status, ['conflict', 'matched_existing'], true))
                                @droit('reprise.pieces.modifier')
                                    <form method="POST" action="{{ route('reprise.pieces.resolve', [$dossier, $piece]) }}">
                                        @csrf
                                        <input type="hidden" name="resolution" value="keep_draft">
                                        <button type="submit" class="rounded bg-amber-600 px-2 py-1 text-[11px] font-semibold text-white">Forcer brouillon</button>
                                    </form>
                                    <form method="POST" action="{{ route('reprise.pieces.resolve', [$dossier, $piece]) }}">
                                        @csrf
                                        <input type="hidden" name="resolution" value="cancel">
                                        <button type="submit" class="rounded bg-slate-200 px-2 py-1 text-[11px] font-semibold text-slate-700">Écarter</button>
                                    </form>
                                @enddroit
                            @elseif($piece->status === 'draft')
                                @droit('reprise.pieces.valider')
                                    <form method="POST" action="{{ route('reprise.pieces.validate', [$dossier, $piece]) }}">
                                        @csrf
                                        <button type="submit" class="rounded bg-sky-600 px-2.5 py-1 text-[11px] font-semibold text-white">Valider</button>
                                    </form>
                                @enddroit
                            @elseif($piece->status === 'ready')
                                @droit($applyPerm)
                                    <form method="POST" action="{{ $applyRoute }}">
                                        @csrf
                                        <button type="submit" class="rounded bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white">Intégrer</button>
                                    </form>
                                @enddroit
                            @endif

                            @if(! in_array($piece->status, ['applied', 'archived', 'cancelled'], true))
                                @droit('reprise.pieces.supprimer')
                                    <form method="POST" action="{{ route('reprise.pieces.cancel', [$dossier, $piece]) }}">
                                        @csrf
                                        <button type="submit" class="rounded border border-secondary/30 px-2 py-1 text-[11px] text-primary/70">Annuler</button>
                                    </form>
                                @enddroit
                            @endif
                        </div>
                    </x-table.cell>
                </x-table.row>
            @endforeach
        </x-table>
    </div>

    {{-- ONGLET SAISIE & IMPORT --}}
    @droit('reprise.pieces.creer')
        <div x-show="tab === 'saisie'" class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            @droit('reprise.pieces.import')
                <form method="POST" action="{{ route('reprise.pieces.import_preview', $dossier) }}" enctype="multipart/form-data"
                      class="space-y-4 rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
                    @csrf
                    <h3 class="font-heading text-base font-semibold text-primary">Importer un fichier CSV ou XLSX</h3>
                    <p class="text-xs text-primary/60">
                        Téléchargez les modèles vierges depuis <a href="{{ route('reprise.mappings.index') }}" class="underline">Correspondances &amp; Modèles</a>.
                        L'import analyse d'abord les doublons et conflits sans rien écrire dans l'exploitation.
                    </p>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Type de pièces du fichier *</label>
                        <select name="document_type" required class="w-full rounded-lg border border-secondary/30 px-3 py-2 text-xs text-primary">
                            @foreach(\App\Services\Reprise\RepriseImportService::TEMPLATES as $typeKey => $def)
                                <option value="{{ $typeKey }}">{{ $documentTypes[$typeKey] ?? $typeKey }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Fichier (.csv, .xlsx) *</label>
                        <input type="file" name="file" required accept=".csv,.xlsx,.xls,.txt" class="w-full text-xs">
                    </div>
                    <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">
                        Analyser le fichier (sans écriture)
                    </button>
                </form>
            @enddroit

            <form method="POST" action="{{ route('reprise.pieces.store', $dossier) }}"
                  class="space-y-3 rounded-xl border border-secondary/15 bg-white p-5 shadow-sm">
                @csrf
                <h3 class="font-heading text-base font-semibold text-primary">Saisir une pièce papier en brouillon</h3>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Type de pièce *</label>
                        <select name="document_type" class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                            @foreach($documentTypes as $k => $v)
                                <option value="{{ $k }}">{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Référence / N° papier *</label>
                        <input type="text" name="external_reference" required placeholder="Ex : TKT-RES-042"
                               class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Date métier réelle *</label>
                        <input type="date" name="business_date" required value="{{ now()->toDateString() }}"
                               class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Date &amp; heure réelles</label>
                        <input type="datetime-local" name="real_occurred_at"
                               class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Montant (FCFA)</label>
                        <input type="number" step="1" min="0" name="amount_fcfa" value="0"
                               class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Traitement espèces / caisse</label>
                        <select name="cash_handling" class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                            @foreach($cashHandlings as $k => $v)
                                <option value="{{ $k }}">{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Auteur initial sur carnet papier</label>
                        <input type="text" name="paper_author_name" placeholder="Ex : Réceptionniste Nuit"
                               class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Chambre (si hébergement/ménage)</label>
                        <input type="text" name="payload[room_number]" placeholder="N° chambre"
                               class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Réf. article / produit / compte</label>
                        <input type="text" name="payload[stock_item_ref_or_name]" placeholder="Réf. article ou libellé"
                               class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-primary">Note / Détail</label>
                        <input type="text" name="payload[notes]" placeholder="Observation ou détail ticket"
                               class="w-full rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    </div>
                </div>
                <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">
                    Enregistrer en brouillon
                </button>
            </form>
        </div>
    @enddroit

    {{-- ONGLET CARNETS --}}
    <div x-show="tab === 'carnets'" class="space-y-4">
        @droit('reprise.carnets.creer')
            <form method="POST" action="{{ route('reprise.carnets.store', $dossier) }}"
                  class="grid grid-cols-1 gap-3 rounded-xl border border-secondary/15 bg-white p-4 shadow-sm sm:grid-cols-6">
                @csrf
                <select name="service" required class="rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                    @foreach($services as $k => $v)
                        <option value="{{ $k }}">{{ $v }}</option>
                    @endforeach
                </select>
                <input type="text" name="source_name" required placeholder="Nom du carnet (ex : Tickets resto)" class="rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                <input type="text" name="series_code" placeholder="Préfixe (ex : TKT)" class="rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                <input type="number" name="expected_start_number" min="1" placeholder="N° début" class="rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                <input type="number" name="expected_end_number" min="1" placeholder="N° fin" class="rounded-lg border border-secondary/30 px-2.5 py-2 text-xs">
                <button type="submit" class="rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white">Ajouter carnet</button>
            </form>
        @enddroit

        <div class="rounded-xl border border-secondary/15 bg-white p-4 shadow-sm">
            @forelse($dossier->registers as $reg)
                <div class="flex flex-wrap items-center justify-between border-b border-secondary/10 py-2.5 last:border-0">
                    <div>
                        <p class="text-xs font-semibold text-primary">{{ $reg->source_name }} ({{ $reg->series_code }})</p>
                        <p class="text-[11px] text-primary/55">
                            {{ $services[$reg->service] ?? $reg->service }} · Plage {{ $reg->expected_start_number ?? '?' }} → {{ $reg->expected_end_number ?? '?' }}
                        </p>
                    </div>
                    <span class="text-[11px] text-primary/50">Déclaré par {{ $reg->createdBy?->name ?? '—' }}</span>
                </div>
            @empty
                <p class="text-xs text-primary/55">Aucun carnet ou lot papier déclaré pour l'instant.</p>
            @endforelse
        </div>
    </div>

    {{-- ONGLET JUSTIFICATIFS PRIVÉS --}}
    @droit('reprise.justificatifs.voir')
        <div x-show="tab === 'justificatifs'" class="space-y-4">
            @droit('reprise.justificatifs.creer')
                <form method="POST" action="{{ route('reprise.justificatifs.store', $dossier) }}" enctype="multipart/form-data"
                      class="flex flex-wrap items-center gap-3 rounded-xl border border-secondary/15 bg-white p-4 shadow-sm">
                    @csrf
                    <input type="text" name="title" placeholder="Intitulé du scan / bordereau" class="flex-1 rounded-lg border border-secondary/30 px-3 py-2 text-xs">
                    <input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,.xlsx,.xls" class="text-xs">
                    <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">Déposer justificatif</button>
                </form>
            @enddroit

            <div class="rounded-xl border border-secondary/15 bg-white p-4 shadow-sm">
                @forelse($dossier->attachments as $att)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-secondary/10 py-2.5 last:border-0">
                        <div>
                            <p class="text-xs font-semibold text-primary">{{ $att->title }}</p>
                            <p class="text-[11px] text-primary/55">
                                {{ $att->original_name }} · {{ $att->formattedSize() }} · Déposé par {{ $att->uploadedBy?->name ?? '—' }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('reprise.justificatifs.show', [$dossier, $att]) }}"
                               class="rounded border border-secondary/30 px-2.5 py-1 text-xs font-semibold text-primary hover:bg-primary/5">
                                Télécharger
                            </a>
                            @droit('reprise.justificatifs.supprimer')
                                <form method="POST" action="{{ route('reprise.justificatifs.destroy', [$dossier, $att]) }}"
                                      onsubmit="return confirm('Mettre ce justificatif à la corbeille ?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded border border-red-200 px-2.5 py-1 text-xs text-red-700">Supprimer</button>
                                </form>
                            @enddroit
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-primary/55">Aucun justificatif privé déposé.</p>
                @endforelse
            </div>
        </div>
    @enddroit

    {{-- ONGLET AUDIT --}}
    <div x-show="tab === 'audit'" class="rounded-xl border border-secondary/15 bg-white p-4 shadow-sm">
        @forelse($auditLogs as $log)
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-secondary/10 py-2 text-xs last:border-0">
                <span class="font-medium text-primary">{{ $log->action }}</span>
                <span class="text-primary/55">{{ $log->user?->name ?? 'Système' }} · {{ $log->created_at?->format('d/m/Y H:i') }}</span>
            </div>
        @empty
            <p class="text-xs text-primary/55">Aucune trace enregistrée.</p>
        @endforelse
    </div>
</div>
@endsection
