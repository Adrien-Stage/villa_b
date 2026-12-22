@extends('layouts.hotel')

@section('title', 'Page vente — Boutique')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"
     x-data="shopSaleTerminal(@js($products), @js($bookings), @js($customers))">

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-heading text-2xl font-bold text-primary">Page vente</h1>
            <p class="text-xs text-primary/55">Point de vente dédié — sélectionnez les articles à gauche puis encaissez.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @droit('shop.scanner.creer')
                <button type="button"
                        @click="openScannerModal()"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3.5 py-2 text-xs font-semibold transition-colors"
                        :class="scannerSession
                            ? (scannerPaired
                                ? 'border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100'
                                : 'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100')
                            : 'border-secondary/30 bg-white text-primary hover:bg-primary/5'">
                    <i data-lucide="smartphone" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    <span x-text="scannerSession ? (scannerPaired ? 'Téléphone connecté' : 'Appairage en cours…') : 'Téléphone scanner'"></span>
                </button>
            @enddroit
            @droit('shop.orders.voir')
                <a href="{{ route('shop.orders.index') }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-secondary/30 bg-white px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
                    <i data-lucide="history" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Historique
                </a>
            @enddroit
            @droit('shop.cash_register.close.creer')
                <a href="{{ route('shop.cash_register.close') }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-3.5 py-2 text-xs font-semibold text-red-700 hover:bg-red-100">
                    <i data-lucide="lock" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Fermer la caisse
                </a>
            @enddroit
        </div>
    </div>

    @if(session('success'))
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
            <div class="flex flex-wrap items-center gap-2">
                <i data-lucide="check-circle" class="h-4 w-4 shrink-0" aria-hidden="true"></i>
                <span>{{ session('success') }}</span>
                @if((int) session('last_change_cents', 0) > 0)
                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-900">
                        Monnaie à rendre : {{ number_format(session('last_change_cents') / 100, 0, ',', ' ') }} FCFA
                    </span>
                @endif
            </div>
            @if(session('last_order_id'))
                <div class="flex items-center gap-2">
                    <a href="{{ route('shop.orders.receipt', session('last_order_id')) }}" target="_blank"
                       class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800">
                        Imprimer le ticket
                    </a>
                    <a href="{{ route('shop.orders.show', session('last_order_id')) }}"
                       class="rounded-lg border border-emerald-300 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100">
                        Détail
                    </a>
                </div>
            @endif
        </div>
    @endif

    @if($errors->any())
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <ul class="list-inside list-disc space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('shop.orders.store') }}" method="POST" class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        @csrf
        <input type="hidden" name="encaisser" value="1">

        {{-- COLONNE GAUCHE : Recherche + Catalogue d'articles cliquables --}}
        <aside class="flex flex-col rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm lg:col-span-4 lg:h-[calc(100vh-12rem)]">
            <div class="relative mb-4 shrink-0">
                <i data-lucide="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-primary/40" aria-hidden="true"></i>
                <input type="text"
                       x-model="productSearch"
                       @keydown.enter.prevent="addExactMatchFromSearch()"
                       placeholder="Recherche article, SKU ou code-barres..."
                       aria-label="Rechercher un article"
                       class="w-full rounded-full border border-secondary/30 bg-accent/5 py-2.5 pl-10 pr-9 text-sm text-primary placeholder-primary/40 outline-none focus:border-primary focus:bg-white">
                <button type="button"
                        x-show="productSearch"
                        x-cloak
                        @click="productSearch = ''"
                        aria-label="Effacer la recherche"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-primary/40 hover:text-primary">
                    <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                </button>
            </div>

            <div class="flex-1 space-y-2 overflow-y-auto pr-1">
                <template x-for="product in filteredProducts" :key="product.id">
                    <button type="button"
                            @click="addProduct(product)"
                            class="flex w-full items-center justify-between gap-3 rounded-xl border border-secondary/20 bg-white px-3.5 py-3 text-left transition-all hover:border-primary hover:bg-primary/5 active:scale-[0.99]">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-primary" x-text="product.name"></p>
                            <p class="mt-0.5 text-[11px] text-primary/55">
                                <span x-text="product.sku || '—'"></span>
                                · Stock : <span class="font-medium" x-text="product.stock_quantity"></span>
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            <span class="block font-heading text-sm font-bold text-primary tabular-nums" x-text="formatPrice(product.price)"></span>
                            <template x-if="quantityInCart(product.id) > 0">
                                <span class="mt-0.5 inline-block rounded-full bg-primary px-2 py-0.5 text-[10px] font-semibold text-white"
                                      x-text="'× ' + quantityInCart(product.id)"></span>
                            </template>
                        </div>
                    </button>
                </template>

                <div x-show="filteredProducts.length === 0" x-cloak class="py-10 text-center text-xs text-primary/50">
                    Aucun article disponible correspondant à cette recherche.
                </div>
            </div>
        </aside>

        {{-- COLONNE DROITE : Écran total + Écran remboursement + Panier + Montant perçu + Bouton Encaisser --}}
        <section class="flex flex-col gap-4 lg:col-span-8 lg:h-[calc(100vh-12rem)]">

            {{-- ÉCRAN DE PRIX TOTAL + ÉCRAN DE REMBOURSEMENT --}}
            <div class="grid shrink-0 grid-cols-1 gap-4 sm:grid-cols-12">
                <div class="flex flex-col justify-between rounded-2xl border border-secondary/20 bg-white p-5 shadow-sm sm:col-span-8">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-widest text-primary/55">Prix total à payer</span>
                        <span class="rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-semibold text-primary"
                              x-text="totalItemsCount + ' article(s)'"></span>
                    </div>
                    <p class="mt-2 font-heading text-3xl font-bold tracking-tight text-primary tabular-nums sm:text-4xl"
                       x-text="formatPrice(totalCents)"></p>
                </div>

                <div class="flex flex-col justify-between rounded-2xl border border-secondary/20 bg-white p-5 shadow-sm sm:col-span-4">
                    <span class="text-xs font-semibold uppercase tracking-widest text-primary/55"
                          x-text="insufficientCash ? 'Reste à percevoir' : 'Remboursement / Monnaie'"></span>
                    <p class="mt-2 font-heading text-2xl font-bold tabular-nums sm:text-3xl"
                       :class="insufficientCash ? 'text-red-600' : 'text-emerald-700'"
                       x-text="insufficientCash ? formatPrice(remainingCents) : formatPrice(changeCents)"></p>
                </div>
            </div>

            {{-- PANIER CENTRAL : Article × Quantité | Prix total --}}
            <div class="flex min-h-0 flex-1 flex-col rounded-2xl border border-secondary/20 bg-white shadow-sm">
                <div class="flex shrink-0 items-center justify-between border-b border-secondary/15 px-5 py-3">
                    <h2 class="text-xs font-semibold uppercase tracking-widest text-primary">Panier</h2>
                    <button type="button"
                            x-show="cart.length > 0"
                            x-cloak
                            @click="clearCart()"
                            class="text-xs font-medium text-red-600 hover:underline">
                        Vider le panier
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-5 py-3">
                    <template x-if="cart.length === 0">
                        <div class="flex h-full min-h-[180px] flex-col items-center justify-center text-center text-primary/45">
                            <i data-lucide="shopping-cart" class="mb-2 h-8 w-8 opacity-40" aria-hidden="true"></i>
                            <p class="text-sm font-medium">Le panier est vide</p>
                            <p class="mt-0.5 text-xs">Cliquez sur un article dans la liste à gauche pour l'ajouter.</p>
                        </div>
                    </template>

                    <div class="divide-y divide-secondary/10" x-show="cart.length > 0" x-cloak>
                        <template x-for="(item, index) in cart" :key="item.product_id">
                            <div class="grid grid-cols-12 items-center gap-3 py-3">
                                <input type="hidden" :name="`items[${index}][product_id]`" :value="item.product_id">
                                <input type="hidden" :name="`items[${index}][quantity]`" :value="item.quantity">

                                {{-- Nom article --}}
                                <div class="col-span-5 min-w-0">
                                    <p class="truncate text-sm font-semibold text-primary" x-text="item.name"></p>
                                    <p class="text-[11px] text-primary/50" x-text="formatPrice(item.price) + ' / u.'"></p>
                                </div>

                                {{-- Symbole X --}}
                                <div class="col-span-1 text-center text-sm font-bold text-primary/50">×</div>

                                {{-- Quantité éditable --}}
                                <div class="col-span-3 flex items-center justify-center">
                                    <div class="inline-flex items-center rounded-full border border-secondary/30 bg-accent/5 px-1.5 py-1">
                                        <button type="button"
                                                @click="decrement(index)"
                                                class="flex h-6 w-6 items-center justify-center rounded-full text-sm font-bold text-primary hover:bg-white">
                                            -
                                        </button>
                                        <input type="number"
                                               min="1"
                                               :max="item.max_stock"
                                               :value="item.quantity"
                                               @input="setQuantity(index, $event.target.value)"
                                               aria-label="Quantité"
                                               class="w-12 bg-transparent text-center text-sm font-semibold text-primary tabular-nums outline-none">
                                        <button type="button"
                                                @click="increment(index)"
                                                class="flex h-6 w-6 items-center justify-center rounded-full text-sm font-bold text-primary hover:bg-white">
                                            +
                                        </button>
                                    </div>
                                </div>

                                {{-- Prix total ligne + Supprimer --}}
                                <div class="col-span-3 flex items-center justify-end gap-2">
                                    <span class="font-heading text-sm font-bold text-primary tabular-nums"
                                          x-text="formatPrice(item.price * item.quantity)"></span>
                                    <button type="button"
                                            @click="removeLine(index)"
                                            aria-label="Retirer l'article"
                                            class="rounded-lg p-1.5 text-red-500 hover:bg-red-50">
                                        <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            {{-- BARRE DU BAS : Champ montant perçu + Options règlement + Bouton Encaisser --}}
            <div class="shrink-0 rounded-2xl border border-secondary/20 bg-white p-4 shadow-sm">
                <div class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end">
                    <div class="md:col-span-4">
                        <label for="amount_received_fcfa" class="mb-1 block text-xs font-semibold text-primary/70">
                            Montant perçu (FCFA)
                        </label>
                        <div class="flex gap-1.5">
                            <input type="number"
                                   id="amount_received_fcfa"
                                   name="amount_received_fcfa"
                                   min="0"
                                   step="1"
                                   x-model="amountReceivedInput"
                                   :disabled="paymentMethod === 'room_charge'"
                                   placeholder="Montant perçu..."
                                   class="w-full rounded-xl border border-secondary/35 px-3.5 py-2.5 text-sm font-semibold text-primary tabular-nums outline-none focus:border-primary disabled:bg-slate-100">
                            <button type="button"
                                    x-show="totalCents > 0 && paymentMethod === 'cash'"
                                    @click="amountReceivedInput = String(Math.round(totalCents / 100))"
                                    class="shrink-0 rounded-xl border border-secondary/30 px-2.5 py-2 text-[11px] font-semibold text-primary hover:bg-primary/5"
                                    title="Montant exact">
                                Exact
                            </button>
                        </div>
                    </div>

                    <div class="md:col-span-3">
                        <label for="payment_method" class="mb-1 block text-xs font-semibold text-primary/70">
                            Mode de règlement
                        </label>
                        <select id="payment_method" name="payment_method" x-model="paymentMethod" required
                                class="w-full rounded-xl border border-secondary/35 bg-white px-3 py-2.5 text-sm text-primary outline-none focus:border-primary">
                            <option value="cash">Espèces</option>
                            <option value="mtn_momo">MTN Money</option>
                            <option value="orange_money">Orange Money</option>
                            <option value="card">Carte bancaire</option>
                            <option value="room_charge">Débiter sur chambre</option>
                            <option value="other">Autre</option>
                        </select>
                    </div>

                    <div class="md:col-span-3">
                        <label class="mb-1 block text-xs font-semibold text-primary/70"
                               x-text="paymentMethod === 'room_charge' ? 'Chambre (résident) *' : 'Client (optionnel)'"></label>

                        <template x-if="paymentMethod === 'room_charge'">
                            <select name="booking_id" x-model="selectedBookingId" required
                                    class="w-full rounded-xl border border-secondary/35 bg-white px-3 py-2.5 text-sm text-primary outline-none focus:border-primary">
                                <option value="">-- Choisir chambre --</option>
                                @foreach($bookings as $booking)
                                    <option value="{{ $booking->id }}">
                                        Ch. {{ $booking->room?->number ?? '—' }} — {{ $booking->customer?->full_name ?? ($booking->customer?->last_name ?? 'Client') }}
                                    </option>
                                @endforeach
                            </select>
                        </template>

                        <template x-if="paymentMethod !== 'room_charge'">
                            <select name="customer_id" x-model="selectedCustomerId"
                                    class="w-full rounded-xl border border-secondary/35 bg-white px-3 py-2.5 text-sm text-primary outline-none focus:border-primary">
                                <option value="">Client de passage</option>
                                @foreach($customers as $customer)
                                    <option value="{{ $customer->id }}">
                                        {{ trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) }}
                                    </option>
                                @endforeach
                            </select>
                        </template>
                    </div>

                    <div class="md:col-span-2">
                        <button type="submit"
                                :disabled="cart.length === 0 || insufficientCash || (paymentMethod === 'room_charge' && !selectedBookingId)"
                                class="flex w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:opacity-95 disabled:cursor-not-allowed disabled:opacity-40">
                            <i data-lucide="banknote" class="h-4 w-4" aria-hidden="true"></i>
                            Encaisser
                        </button>
                    </div>
                </div>
            </div>
        </section>
    </form>

    {{-- Bandeau fugace lorsqu'un article est reçu depuis le scanner mobile --}}
    <div x-show="lastScannedLabel"
         x-cloak
         x-transition
         class="fixed bottom-5 right-5 z-40 flex items-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-xs font-semibold text-emerald-900 shadow-lg"
         role="status">
        <i data-lucide="scan-line" class="h-4 w-4 text-emerald-700" aria-hidden="true"></i>
        <span x-text="'Scanné : ' + lastScannedLabel"></span>
    </div>

    {{-- Modale d'appairage Téléphone = douchette sans fil --}}
    <div x-show="scannerModalOpen"
         x-cloak
         @keydown.escape.window="scannerModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs">
        <div @click.outside="scannerModalOpen = false"
             class="w-full max-w-md rounded-2xl border border-secondary/20 bg-white p-6 shadow-2xl">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-heading text-lg font-bold text-primary">Téléphone en mode douchette</h2>
                    <p class="mt-0.5 text-xs text-primary/60">
                        Flashez ce QR code avec votre téléphone : chaque produit scanné s'ajoutera ici dans le panier.
                    </p>
                </div>
                <button type="button" @click="scannerModalOpen = false"
                        aria-label="Fermer"
                        class="rounded-lg p-1 text-primary/50 hover:bg-primary/5 hover:text-primary">
                    <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                </button>
            </div>

            <template x-if="scannerLoading">
                <div class="py-12 text-center text-xs text-primary/60">Préparation du QR code d'appairage…</div>
            </template>

            <template x-if="scannerError">
                <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-xs text-red-700" x-text="scannerError"></div>
            </template>

            <template x-if="scannerSession && !scannerLoading">
                <div class="space-y-4">
                    <div class="flex flex-col items-center rounded-xl border border-dashed border-secondary/30 bg-accent/5 p-5">
                        <img :src="scannerSession.qr_svg_data_uri" alt="QR code d'appairage téléphone"
                             class="h-48 w-48 rounded-lg bg-white p-2 shadow-sm">
                        <span class="mt-3 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-semibold"
                              :class="scannerPaired ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
                            <span class="h-2 w-2 rounded-full" :class="scannerPaired ? 'bg-emerald-600' : 'bg-amber-500 animate-pulse'"></span>
                            <span x-text="scannerPaired ? 'Téléphone connecté — prêt à scanner' : 'En attente de connexion du téléphone…'"></span>
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <input type="text" readonly :value="scannerSession.scan_url"
                               class="flex-1 rounded-lg border border-secondary/25 bg-gray-50 px-3 py-2 font-mono text-[11px] text-primary/75">
                        <button type="button" @click="copyScannerLink()"
                                class="rounded-lg border border-secondary/30 px-3 py-2 text-xs font-semibold text-primary hover:bg-primary/5">
                            <span x-text="copiedLink ? 'Copié' : 'Copier'"></span>
                        </button>
                    </div>

                    <p class="text-[11px] text-primary/50">
                        Astuce : gardez la session active pendant toute la journée ; elle reste connectée même après chaque encaissement.
                    </p>

                    <div class="flex items-center justify-between border-t border-secondary/15 pt-3">
                        <button type="button" @click="disconnectScanner()"
                                class="text-xs font-medium text-red-600 hover:underline">
                            Déconnecter le téléphone
                        </button>
                        <button type="button" @click="createNewScannerSession()"
                                class="rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary/90">
                            Nouveau QR code
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('shopSaleTerminal', function (products = [], bookings = [], customers = []) {
        const oldItems = @js(old('items', []));
        const initialCart = Array.isArray(oldItems)
            ? oldItems.map(entry => {
                const product = products.find(p => p.id == entry.product_id);
                if (!product) return null;
                const qty = Math.max(1, Math.min(product.stock_quantity, parseInt(entry.quantity || 1, 10) || 1));
                return {
                    product_id: product.id,
                    name: product.name,
                    price: product.price,
                    quantity: qty,
                    max_stock: product.stock_quantity,
                };
            }).filter(Boolean)
            : [];

        return {
            products,
            bookings,
            customers,
            productSearch: '',
            cart: initialCart,
            amountReceivedInput: @js(old('amount_received_fcfa', '')),
            paymentMethod: '{{ old('payment_method', 'cash') }}',
            selectedBookingId: '{{ old('booking_id', '') }}',
            selectedCustomerId: '{{ old('customer_id', '') }}',
            scannerModalOpen: false,
            scannerLoading: false,
            scannerError: null,
            scannerSession: null,
            scannerPaired: false,
            scannerLastId: 0,
            scannerPollTimer: null,
            lastScannedLabel: '',
            lastScannedTimer: null,
            copiedLink: false,

            init() {
                this.restoreScannerSession();
                window.WetchahWorkResume?.registerAdapter('shopSaleTerminal', {
                    capture: () => {
                        if (
                            this.cart.length === 0
                            && !this.amountReceivedInput
                            && this.paymentMethod === 'cash'
                            && !this.selectedBookingId
                            && !this.selectedCustomerId
                        ) {
                            return null;
                        }
                        return {
                            cart: this.cart.map((i) => ({ product_id: i.product_id, quantity: i.quantity })),
                            amountReceivedInput: this.amountReceivedInput,
                            paymentMethod: this.paymentMethod,
                            selectedBookingId: this.selectedBookingId,
                            selectedCustomerId: this.selectedCustomerId,
                        };
                    },
                    restore: (saved) => {
                        if (!saved || !Array.isArray(saved.cart)) return false;
                        const restoredCart = saved.cart.map((entry) => {
                            const product = this.products.find((p) => p.id == entry.product_id);
                            if (!product) return null;
                            const qty = Math.max(1, Math.min(product.stock_quantity, parseInt(entry.quantity || 1, 10) || 1));
                            return {
                                product_id: product.id,
                                name: product.name,
                                price: product.price,
                                quantity: qty,
                                max_stock: product.stock_quantity,
                            };
                        }).filter(Boolean);

                        const changed = restoredCart.length > 0 || Boolean(saved.amountReceivedInput);
                        if (restoredCart.length > 0) this.cart = restoredCart;
                        if (saved.amountReceivedInput !== undefined) this.amountReceivedInput = saved.amountReceivedInput;
                        if (saved.paymentMethod) this.paymentMethod = saved.paymentMethod;
                        if (saved.selectedBookingId !== undefined) this.selectedBookingId = saved.selectedBookingId;
                        if (saved.selectedCustomerId !== undefined) this.selectedCustomerId = saved.selectedCustomerId;

                        this.$nextTick(() => {
                            if (window.refreshLucideIcons) window.refreshLucideIcons();
                        });
                        return changed;
                    },
                });
            },

            get filteredProducts() {
                const term = this.productSearch.trim().toLowerCase();
                if (!term) return this.products;
                return this.products.filter(p =>
                    (p.name || '').toLowerCase().includes(term) ||
                    (p.sku || '').toLowerCase().includes(term) ||
                    (p.barcode || '').toLowerCase().includes(term)
                );
            },

            addExactMatchFromSearch() {
                const code = this.productSearch.trim().toLowerCase();
                if (!code) return;
                const exact = this.products.find(p =>
                    (p.sku || '').toLowerCase() === code ||
                    (p.barcode || '').toLowerCase() === code
                );
                if (exact) {
                    this.addProduct(exact);
                    this.productSearch = '';
                    this.flashScannedProduct(exact.name);
                }
            },

            restoreScannerSession() {
                try {
                    const raw = sessionStorage.getItem('wetchah_shop_scanner_session');
                    if (!raw) return;
                    const saved = JSON.parse(raw);
                    if (saved?.token) {
                        this.scannerSession = saved;
                        this.startScannerPolling();
                    }
                } catch (_) {
                    sessionStorage.removeItem('wetchah_shop_scanner_session');
                }
            },

            async openScannerModal() {
                this.scannerModalOpen = true;
                this.$nextTick(() => {
                    if (window.refreshLucideIcons) window.refreshLucideIcons();
                });
                if (!this.scannerSession) {
                    await this.createNewScannerSession();
                }
            },

            async createNewScannerSession() {
                this.scannerLoading = true;
                this.scannerError = null;
                this.stopScannerPolling();
                try {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
                        || document.querySelector('input[name="_token"]')?.value
                        || @js(csrf_token());
                    const res = await fetch(@js(route('shop.scanner.session.store')), {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const data = await res.json();
                    this.scannerSession = data;
                    this.scannerPaired = false;
                    this.scannerLastId = 0;
                    sessionStorage.setItem('wetchah_shop_scanner_session', JSON.stringify(data));
                    this.startScannerPolling();
                } catch (_) {
                    this.scannerError = 'Impossible de démarrer la session scanner.';
                } finally {
                    this.scannerLoading = false;
                }
            },

            startScannerPolling() {
                this.stopScannerPolling();
                if (!this.scannerSession?.token) return;
                this.pollScanner();
                this.scannerPollTimer = setInterval(() => this.pollScanner(), 900);
            },

            stopScannerPolling() {
                if (this.scannerPollTimer) {
                    clearInterval(this.scannerPollTimer);
                    this.scannerPollTimer = null;
                }
            },

            async pollScanner() {
                if (!this.scannerSession?.token) return;
                const url = @js(url('/shop/scanner/sessions')) + '/' + encodeURIComponent(this.scannerSession.token) + '/poll?after_id=' + this.scannerLastId;
                try {
                    const res = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (res.status === 404 || res.status === 410 || res.status === 403) {
                        this.disconnectScanner();
                        return;
                    }
                    if (!res.ok) return;
                    const data = await res.json();
                    if (data.active === false) {
                        this.disconnectScanner();
                        return;
                    }
                    this.scannerPaired = Boolean(data.paired);
                    if (Array.isArray(data.scans)) {
                        for (const scan of data.scans) {
                            if (scan.id > this.scannerLastId) this.scannerLastId = scan.id;
                            if (scan.product) {
                                const matched = this.products.find(p => p.id === scan.product.id) || scan.product;
                                if (!this.products.some(p => p.id === matched.id)) {
                                    this.products.push(matched);
                                }
                                this.addProduct(matched);
                                this.flashScannedProduct(matched.name);
                            }
                        }
                    }
                } catch (_) {
                    // Réessai automatique au cycle suivant
                }
            },

            disconnectScanner() {
                this.stopScannerPolling();
                this.scannerSession = null;
                this.scannerPaired = false;
                this.scannerModalOpen = false;
                sessionStorage.removeItem('wetchah_shop_scanner_session');
            },

            copyScannerLink() {
                if (!this.scannerSession?.scan_url) return;
                navigator.clipboard?.writeText(this.scannerSession.scan_url);
                this.copiedLink = true;
                setTimeout(() => { this.copiedLink = false; }, 1800);
            },

            flashScannedProduct(name) {
                this.lastScannedLabel = name;
                if (this.lastScannedTimer) clearTimeout(this.lastScannedTimer);
                this.lastScannedTimer = setTimeout(() => { this.lastScannedLabel = ''; }, 2400);
            },

            get totalItemsCount() {
                return this.cart.reduce((sum, item) => sum + item.quantity, 0);
            },

            get totalCents() {
                return this.cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
            },

            get amountReceivedCents() {
                const raw = parseFloat(this.amountReceivedInput);
                if (isNaN(raw) || raw < 0) return null;
                return Math.round(raw * 100);
            },

            get insufficientCash() {
                return this.paymentMethod === 'cash'
                    && this.totalCents > 0
                    && this.amountReceivedCents !== null
                    && this.amountReceivedInput !== ''
                    && this.amountReceivedCents < this.totalCents;
            },

            get remainingCents() {
                if (!this.insufficientCash) return 0;
                return this.totalCents - this.amountReceivedCents;
            },

            get changeCents() {
                if (this.amountReceivedCents === null || this.amountReceivedInput === '' || this.totalCents === 0) {
                    return 0;
                }
                return Math.max(0, this.amountReceivedCents - this.totalCents);
            },

            quantityInCart(productId) {
                const line = this.cart.find(i => i.product_id === productId);
                return line ? line.quantity : 0;
            },

            addProduct(product) {
                const existing = this.cart.find(i => i.product_id === product.id);
                if (existing) {
                    if (existing.quantity < product.stock_quantity) {
                        existing.quantity++;
                    }
                    window.WetchahWorkResume?.notifyDirty();
                    return;
                }
                this.cart.push({
                    product_id: product.id,
                    name: product.name,
                    price: product.price,
                    quantity: 1,
                    max_stock: product.stock_quantity,
                });
                window.WetchahWorkResume?.notifyDirty();
                this.$nextTick(() => {
                    if (window.refreshLucideIcons) window.refreshLucideIcons();
                });
            },

            increment(index) {
                const line = this.cart[index];
                if (line && line.quantity < line.max_stock) {
                    line.quantity++;
                    window.WetchahWorkResume?.notifyDirty();
                }
            },

            decrement(index) {
                const line = this.cart[index];
                if (!line) return;
                if (line.quantity > 1) {
                    line.quantity--;
                    window.WetchahWorkResume?.notifyDirty();
                } else {
                    this.removeLine(index);
                }
            },

            setQuantity(index, rawValue) {
                const line = this.cart[index];
                if (!line) return;
                const parsed = parseInt(rawValue, 10);
                if (isNaN(parsed) || parsed < 1) {
                    line.quantity = 1;
                } else if (parsed > line.max_stock) {
                    line.quantity = line.max_stock;
                } else {
                    line.quantity = parsed;
                }
                window.WetchahWorkResume?.notifyDirty();
            },

            removeLine(index) {
                this.cart.splice(index, 1);
                window.WetchahWorkResume?.notifyDirty();
            },

            clearCart() {
                this.cart = [];
                this.amountReceivedInput = '';
                window.WetchahWorkResume?.notifyDirty();
            },

            formatPrice(cents) {
                const fcfa = Math.round((cents || 0) / 100);
                return new Intl.NumberFormat('fr-FR').format(fcfa) + ' FCFA';
            },
        };
    });
});
</script>
@endpush
@endsection
