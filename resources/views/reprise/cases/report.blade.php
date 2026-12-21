@extends('layouts.hotel')

@section('title', "Rapport de rapprochement — {$dossier->reference}")

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="font-heading text-2xl font-semibold text-primary">Rapport de rapprochement — {{ $dossier->reference }}</h1>
        <p class="text-sm text-primary/60">{{ $dossier->title }} ({{ $dossier->typeLabel() }})</p>
    </div>
    <div class="flex gap-2 print:hidden">
        <button type="button" onclick="window.print()" class="rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">Imprimer</button>
        <a href="{{ route('reprise.dossiers.show', $dossier) }}" class="rounded-lg border border-secondary/30 bg-white px-4 py-2 text-xs font-semibold text-primary">Retour</a>
    </div>
</div>

<div class="mb-6 overflow-hidden rounded-xl border border-secondary/20 bg-white shadow-sm">
    <table class="min-w-full text-left text-xs">
        <thead class="bg-primary/5 text-primary">
            <tr>
                <th class="px-4 py-2.5">Service</th>
                <th class="px-4 py-2.5 text-right">Pièces</th>
                <th class="px-4 py-2.5 text-right">Appliquées</th>
                <th class="px-4 py-2.5 text-right">Conflits</th>
                <th class="px-4 py-2.5 text-right">Total repris</th>
                <th class="px-4 py-2.5 text-right">Total référence</th>
                <th class="px-4 py-2.5 text-right">Écart</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-secondary/10">
            @foreach($previewSummary['by_service'] as $svc)
                <tr>
                    <td class="px-4 py-2 font-semibold text-primary">{{ $svc['label'] }}</td>
                    <td class="px-4 py-2 text-right">{{ $svc['total_count'] }}</td>
                    <td class="px-4 py-2 text-right">{{ $svc['applied_count'] }}</td>
                    <td class="px-4 py-2 text-right">{{ $svc['conflict_count'] }}</td>
                    <td class="px-4 py-2 text-right font-semibold">{{ number_format($svc['recovered_cents'] / 100, 0, ',', ' ') }} FCFA</td>
                    <td class="px-4 py-2 text-right">{{ $svc['reference_cents'] !== null ? number_format($svc['reference_cents'] / 100, 0, ',', ' ') . ' FCFA' : '—' }}</td>
                    <td class="px-4 py-2 text-right">{{ $svc['variance_cents'] !== null ? number_format($svc['variance_cents'] / 100, 0, ',', ' ') . ' FCFA' : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="overflow-hidden rounded-xl border border-secondary/20 bg-white shadow-sm">
    <table class="min-w-full text-left text-xs">
        <thead class="bg-primary/5 text-primary">
            <tr>
                <th class="px-4 py-2.5">Service</th>
                <th class="px-4 py-2.5">Référence</th>
                <th class="px-4 py-2.5">Type</th>
                <th class="px-4 py-2.5">Date</th>
                <th class="px-4 py-2.5 text-right">Montant</th>
                <th class="px-4 py-2.5">Auteur papier / Saisisseur / Valideur</th>
                <th class="px-4 py-2.5">Statut</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-secondary/10">
            @foreach($items as $item)
                <tr>
                    <td class="px-4 py-2">{{ $services[$item->service] ?? $item->service }}</td>
                    <td class="px-4 py-2 font-mono font-semibold">{{ $item->external_reference }}</td>
                    <td class="px-4 py-2">{{ $item->documentTypeLabel() }}</td>
                    <td class="px-4 py-2">{{ $item->business_date?->format('d/m/Y') }}</td>
                    <td class="px-4 py-2 text-right font-semibold">{{ $item->formattedAmount() }}</td>
                    <td class="px-4 py-2 text-[11px] text-primary/70">
                        {{ $item->paper_author_name ?: '—' }} / {{ $item->enteredBy?->name ?: '—' }} / {{ $item->validatedBy?->name ?: '—' }}
                    </td>
                    <td class="px-4 py-2">{{ $item->statusLabel() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
