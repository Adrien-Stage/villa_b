<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Scanner Boutique — Douchette mobile</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-950 text-white antialiased">
<div class="mx-auto flex min-h-screen max-w-md flex-col px-4 py-4"
     x-data="mobileShopScanner({
         scanUrl: @js(route('shop.scanner.scan', $session->token)),
         csrfToken: @js(csrf_token()),
     })">

    <header class="mb-3 flex items-center justify-between gap-2">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-widest text-amber-300/80">Boutique · Douchette mobile</p>
            <h1 class="text-base font-bold text-white">Scanner vers Page vente</h1>
        </div>
        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold"
              :class="cameraReady ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-200'">
            <span class="h-2 w-2 rounded-full" :class="cameraReady ? 'bg-emerald-400 animate-pulse' : 'bg-amber-400'"></span>
            <span x-text="cameraReady ? 'Caméra active' : 'Prêt'"></span>
        </span>
    </header>

    {{-- Cadre caméra --}}
    <div class="relative overflow-hidden rounded-2xl border border-white/15 bg-black shadow-lg">
        <div id="shop-qr-reader" class="min-h-[260px] w-full"></div>

        <template x-if="cameraError">
            <div class="p-5 text-center text-xs text-amber-200">
                <p class="font-semibold" x-text="cameraError"></p>
            </div>
        </template>
    </div>

    {{-- Feedback dernier scan --}}
    <div class="mt-3 min-h-[64px]">
        <template x-if="lastFeedback">
            <div class="rounded-xl border px-4 py-3 text-sm transition-all"
                 :class="lastFeedback.ok
                     ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-100'
                     : 'border-rose-500/40 bg-rose-500/15 text-rose-100'"
                 role="status">
                <template x-if="lastFeedback.ok && lastFeedback.product">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold" x-text="lastFeedback.product.name"></p>
                            <p class="text-xs opacity-75" x-text="lastFeedback.product.sku + ' · Ajouté au panier'"></p>
                        </div>
                        <span class="shrink-0 font-bold tabular-nums" x-text="formatPrice(lastFeedback.product.price)"></span>
                    </div>
                </template>
                <template x-if="!lastFeedback.ok">
                    <p class="text-xs font-medium" x-text="lastFeedback.message"></p>
                </template>
            </div>
        </template>
    </div>

    {{-- Saisie manuelle de secours / test --}}
    <form @submit.prevent="submitManual()" class="mt-2 flex gap-2">
        <input type="text"
               x-model="manualCode"
               placeholder="Code SKU ou EAN-13 manuel..."
               aria-label="Saisir un code SKU ou code-barres"
               class="flex-1 rounded-xl border border-white/20 bg-white/10 px-3.5 py-2.5 text-sm text-white placeholder-white/45 outline-none focus:border-amber-300">
        <button type="submit"
                class="rounded-xl bg-amber-400 px-4 py-2.5 text-xs font-bold text-stone-950 hover:bg-amber-300">
            Envoyer
        </button>
    </form>

    {{-- Historique local de la session mobile --}}
    <div class="mt-4 flex-1 overflow-y-auto rounded-xl border border-white/10 bg-white/5 p-3">
        <div class="mb-2 flex items-center justify-between">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-white/55">Articles scannés (<span x-text="history.length"></span>)</span>
        </div>
        <template x-if="history.length === 0">
            <p class="py-4 text-center text-xs text-white/40">Visez un QR code Wetchah ou un code-barres produit…</p>
        </template>
        <ul class="space-y-1.5">
            <template x-for="(item, idx) in history" :key="idx">
                <li class="flex items-center justify-between rounded-lg bg-white/5 px-3 py-2 text-xs">
                    <span class="truncate pr-2 font-medium text-white" x-text="item.name"></span>
                    <span class="shrink-0 font-mono text-amber-200 tabular-nums" x-text="formatPrice(item.price)"></span>
                </li>
            </template>
        </ul>
    </div>
</div>

<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('mobileShopScanner', (config) => ({
        manualCode: '',
        cameraReady: false,
        cameraError: null,
        lastFeedback: null,
        history: [],
        controller: null,

        init() {
            this.$nextTick(() => {
                if (! window.WetchahShopScanner) {
                    this.cameraError = 'Module scanner non chargé. Rechargez la page.';
                    return;
                }
                this.controller = window.WetchahShopScanner.init({
                    readerElementId: 'shop-qr-reader',
                    scanEndpoint: config.scanUrl,
                    csrfToken: config.csrfToken,
                    onCameraReady: () => {
                        this.cameraReady = true;
                        this.cameraError = null;
                    },
                    onCameraError: (msg) => {
                        this.cameraReady = false;
                        this.cameraError = msg;
                    },
                    onResult: (res) => {
                        this.lastFeedback = res;
                        if (res.ok && res.product) {
                            this.history.unshift(res.product);
                            if (this.history.length > 15) this.history.pop();
                        }
                    },
                });
                this.controller.startCamera();
            });
        },

        async submitManual() {
            const code = this.manualCode.trim();
            if (! code || ! this.controller) return;
            await this.controller.submitCode(code);
            this.manualCode = '';
        },

        formatPrice(cents) {
            return new Intl.NumberFormat('fr-FR').format(Math.round((cents || 0) / 100)) + ' FCFA';
        },
    }));
});
</script>
</body>
</html>
