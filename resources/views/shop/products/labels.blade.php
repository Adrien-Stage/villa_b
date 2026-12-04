@extends('layouts.hotel')

@section('title', 'Étiquette & QR code — ' . $product->name)

@section('content')
<div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('shop.products.index') }}"
               class="mb-2 inline-flex items-center gap-1 text-xs text-primary/55 hover:text-primary">
                <i data-lucide="arrow-left" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Retour aux articles
            </a>
            <h1 class="font-heading text-2xl font-bold text-primary">Étiquette & Code QR</h1>
            <p class="mt-0.5 text-sm text-secondary">
                {{ $product->name }} · <span class="font-mono">{{ $product->sku }}</span>
                @if($product->barcode)
                    · Code-barres : <span class="font-mono">{{ $product->barcode }}</span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @droit('shop.products.modifier')
                <a href="{{ route('shop.products.edit', $product) }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
                    <i data-lucide="pencil" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Modifier l'article
                </a>
            @enddroit
            @droit('shop.products.creer')
                <a href="{{ route('shop.products.create') }}"
                   class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary/90">
                    <i data-lucide="plus" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Nouvel article
                </a>
            @enddroit
        </div>
    </div>

    @if(session('success'))
        <div class="mb-6 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
            <i data-lucide="check-circle" class="h-4 w-4 shrink-0" aria-hidden="true"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
        {{-- OPTION 1 : CODE QR SEUL --}}
        <div class="flex flex-col justify-between rounded-2xl border border-secondary/20 bg-white p-6 shadow-sm">
            <div>
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-widest text-primary/45">Option 1</span>
                        <h2 class="font-heading text-lg font-bold text-primary">Code QR seul</h2>
                    </div>
                    <i data-lucide="qr-code" class="h-5 w-5 text-primary/50" aria-hidden="true"></i>
                </div>
                <p class="mb-5 text-xs text-secondary">
                    Téléchargez uniquement le code QR (PNG ou SVG) ou imprimez une planche de QR codes seuls à coller sur vos articles.
                </p>

                <div class="mb-5 flex flex-col items-center justify-center rounded-xl border border-dashed border-secondary/30 bg-accent/5 p-6">
                    <div class="h-40 w-40 rounded-lg bg-white p-2 shadow-sm [&>svg]:h-full [&>svg]:w-full">
                        {!! $qrSvg !!}
                    </div>
                    <p class="mt-2.5 font-mono text-xs font-semibold text-primary/70">{{ $product->sku }}</p>
                </div>

                <div class="mb-5 grid grid-cols-2 gap-2.5">
                    <a href="{{ route('shop.products.qr', ['product' => $product, 'format' => 'png']) }}"
                       class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-secondary/30 bg-white px-3 py-2.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/5">
                        <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Télécharger PNG
                    </a>
                    <a href="{{ route('shop.products.qr', ['product' => $product, 'format' => 'svg']) }}"
                       class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-secondary/30 bg-white px-3 py-2.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/5">
                        <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Télécharger SVG
                    </a>
                </div>
            </div>

            <form method="GET" action="{{ route('shop.products.labels.pdf', $product) }}" target="_blank"
                  class="space-y-3 border-t border-secondary/15 pt-4">
                <input type="hidden" name="mode" value="qr_only">
                <div class="flex items-center justify-between gap-3">
                    <label for="copies-qr" class="text-xs font-medium text-primary">Exemplaires PDF</label>
                    <input id="copies-qr" type="number" name="copies" min="1" max="60" value="12"
                           class="w-24 rounded-lg border border-secondary/30 px-2.5 py-1.5 text-right text-xs font-semibold text-primary">
                </div>
                <label class="flex items-center gap-2 text-xs text-primary/75">
                    <input type="hidden" name="show_code" value="0">
                    <input type="checkbox" name="show_code" value="1" checked
                           class="rounded border-secondary/40 text-primary focus:ring-primary">
                    Afficher le code SKU sous le QR code
                </label>
                <button type="submit"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-primary bg-white px-4 py-2.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/5">
                    <i data-lucide="printer" class="h-4 w-4" aria-hidden="true"></i>
                    Imprimer QR code seul (PDF)
                </button>
            </form>
        </div>

        {{-- OPTION 2 : ÉTIQUETTE ENTIÈRE --}}
        <div class="flex flex-col justify-between rounded-2xl border border-secondary/20 bg-white p-6 shadow-sm">
            <div>
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-widest text-primary/45">Option 2</span>
                        <h2 class="font-heading text-lg font-bold text-primary">Étiquette entière</h2>
                    </div>
                    <i data-lucide="tag" class="h-5 w-5 text-primary/50" aria-hidden="true"></i>
                </div>
                <p class="mb-5 text-xs text-secondary">
                    Planche prête à imprimer et coller comprenant le nom du produit, le prix en FCFA, le code SKU et le code QR.
                </p>

                <div class="mb-5 flex items-center justify-center rounded-xl border border-dashed border-secondary/30 bg-accent/5 p-6">
                    <div class="flex w-full max-w-[300px] items-center justify-between gap-3 rounded-xl border border-secondary/30 bg-white p-3.5 shadow-sm">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-bold text-primary">{{ $product->name }}</p>
                            <p class="mt-1 font-heading text-base font-extrabold text-primary tabular-nums">
                                {{ number_format($product->price / 100, 0, ',', ' ') }} FCFA
                            </p>
                            <p class="mt-1 font-mono text-[10px] text-primary/55">{{ $product->sku }}</p>
                            @if($product->barcode)
                                <p class="font-mono text-[10px] text-primary/45">CB : {{ $product->barcode }}</p>
                            @endif
                        </div>
                        <div class="h-20 w-20 shrink-0 rounded border border-secondary/15 p-1 [&>svg]:h-full [&>svg]:w-full">
                            {!! $qrSvg !!}
                        </div>
                    </div>
                </div>
            </div>

            <form method="GET" action="{{ route('shop.products.labels.pdf', $product) }}" target="_blank"
                  class="space-y-3 border-t border-secondary/15 pt-4">
                <input type="hidden" name="mode" value="full">
                <div class="flex items-center justify-between gap-3">
                    <label for="copies-full" class="text-xs font-medium text-primary">Nombre d'étiquettes (PDF A4)</label>
                    <input id="copies-full" type="number" name="copies" min="1" max="60" value="12"
                           class="w-24 rounded-lg border border-secondary/30 px-2.5 py-1.5 text-right text-xs font-semibold text-primary">
                </div>
                <button type="submit"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-xs font-semibold text-white transition-colors hover:bg-primary/90">
                    <i data-lucide="printer" class="h-4 w-4" aria-hidden="true"></i>
                    Imprimer l'étiquette entière (PDF)
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
