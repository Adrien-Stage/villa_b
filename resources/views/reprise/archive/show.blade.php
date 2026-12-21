@extends('layouts.hotel')

@section('title', $archive->external_number . ' — Archive historique')

@section('content')
<div class="mb-6 flex items-center justify-between gap-3">
    <div>
        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
            {{ $archive->typeLabel() }}
        </span>
        <h1 class="mt-2 font-heading text-2xl font-semibold text-primary">Archive {{ $archive->external_number }}</h1>
    </div>
    <a href="{{ route('reprise.archive.index') }}"
       class="rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary">
        Retour à l'archive
    </a>
</div>

<div class="space-y-4 rounded-xl border border-secondary/15 bg-white p-6 shadow-sm">
    <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
        <div>
            <dt class="text-xs text-primary/55">Numéro de pièce</dt>
            <dd class="font-mono font-semibold text-primary">{{ $archive->external_number }}</dd>
        </div>
        <div>
            <dt class="text-xs text-primary/55">Date du document</dt>
            <dd class="font-semibold text-primary">{{ $archive->document_date?->format('d/m/Y') }}</dd>
        </div>
        <div>
            <dt class="text-xs text-primary/55">Tiers</dt>
            <dd class="font-semibold text-primary">{{ $archive->third_party_name ?: '—' }}</dd>
        </div>
        <div>
            <dt class="text-xs text-primary/55">Montant indicatif</dt>
            <dd class="font-semibold text-primary">{{ $archive->formattedTotal() }}</dd>
        </div>
        <div>
            <dt class="text-xs text-primary/55">Origine</dt>
            <dd class="font-semibold text-primary">{{ $archive->source_origin }}</dd>
        </div>
        <div>
            <dt class="text-xs text-primary/55">Archivé par</dt>
            <dd class="font-semibold text-primary">{{ $archive->archivedBy?->name ?? '—' }}</dd>
        </div>
    </dl>

    @if(! empty($archive->lines_summary))
        <div class="border-t border-secondary/10 pt-4">
            <p class="text-xs font-semibold text-primary/60">Résumé</p>
            <ul class="mt-1 list-inside list-disc text-sm text-primary">
                @foreach($archive->lines_summary as $line)
                    <li>{{ is_string($line) ? $line : json_encode($line) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($archive->attachment_path)
        @droit('reprise.justificatifs.voir')
            <div class="flex items-center justify-between border-t border-secondary/10 pt-4">
                <div>
                    <p class="text-xs font-semibold text-primary">Justificatif privé joint</p>
                    <p class="text-xs text-primary/55">{{ $archive->original_filename ?: 'scan' }}</p>
                </div>
                <a href="{{ route('reprise.archive.attachment', $archive) }}"
                   class="rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white">
                    Télécharger le scan
                </a>
            </div>
        @enddroit
    @endif
</div>
@endsection
