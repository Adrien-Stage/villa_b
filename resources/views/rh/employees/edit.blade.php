@extends('layouts.hotel')

@section('title', 'Modifier ' . $employe->fullName() . ' — RH')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="font-heading text-2xl font-semibold text-primary">Modifier le dossier de {{ $employe->fullName() }}</h1>
        <p class="mt-0.5 text-sm text-primary/50">Matricule {{ $employe->matricule }} · Toute modification est historisée.</p>
    </div>
    <a href="{{ route('rh.dossiers.show', $employe) }}"
       class="inline-flex items-center gap-1.5 rounded-lg border border-secondary/25 bg-white px-3 py-2 text-xs font-semibold text-primary hover:bg-accent/20">
        <i data-lucide="arrow-left" class="h-3.5 w-3.5" aria-hidden="true"></i>
        Retour à la fiche
    </a>
</div>

@if($errors->any())
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('rh.dossiers.update', $employe) }}">
    @csrf
    @method('PUT')
    @include('rh.employees._form', ['employe' => $employe])

    <div class="mt-6 flex items-center justify-end gap-3">
        <a href="{{ route('rh.dossiers.show', $employe) }}"
           class="rounded-lg border border-secondary/30 bg-white px-4 py-2 text-xs font-semibold text-primary hover:bg-accent/20">
            Annuler
        </a>
        <button type="submit"
                class="rounded-lg bg-primary px-5 py-2 text-xs font-semibold text-white hover:opacity-95">
            Enregistrer les modifications
        </button>
    </div>
</form>
@endsection
