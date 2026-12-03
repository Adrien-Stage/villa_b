@extends('layouts.hotel')

@section('title', 'Historique des ventes — Boutique')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    @php
        $hasActiveSession = \App\Models\CashRegisterSession::where('user_id', auth()->id())
            ->whereNull('closed_at')
            ->exists();
        $methodLabels = [
            'cash'         => 'Espèces',
            'mobile_money' => 'Mobile Money',
            'card'         => 'Carte bancaire',
            'room_charge'  => 'Débit chambre',
            'other'        => 'Autre',
        ];
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-heading text-3xl font-bold text-primary">Historique des ventes</h1>
            <p class="mt-1 text-sm text-secondary">Toutes les ventes effectuées à la boutique</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @undroit('shop.cash_register.open.creer', 'shop.cash_register.close.creer', 'shop.orders.creer')
                @if(!$hasActiveSession)
                    <a href="{{ route('shop.cash_register.open') }}"
                       class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-medium text-white transition-colors hover:bg-emerald-700">
                        <i data-lucide="lock-open" class="h-4 w-4" aria-hidden="true"></i>
                        Ouvrir la caisse
                    </a>
                @else
                    <a href="{{ route('shop.cash_register.close') }}"
                       class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5 text-sm font-medium text-red-700 transition-colors hover:bg-red-100"
                       title="Fermer la caisse">
                        <i data-lucide="lock" class="h-4 w-4" aria-hidden="true"></i>
                        Fermer
                    </a>
                    <a href="{{ route('shop.orders.create') }}"
                       class="inline-flex items-center gap-2 rounded-lg bg-primary px-5 py-2.5 text-sm font-medium text-white transition-colors hover:bg-primary/90">
                        <i data-lucide="shopping-cart" class="h-4 w-4" aria-hidden="true"></i>
                        Nouvelle vente
                    </a>
                @endif
            @endundroit
        </div>
    </div>

    @if ($message = session('success'))
        <div class="mb-6 flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 p-4 text-green-800">
            <i data-lucide="check-circle" class="h-5 w-5 shrink-0" aria-hidden="true"></i>
            <span>{{ $message }}</span>
        </div>
    @endif

    {{-- Barre de recherche en direct à la saisie + filtres complets --}}
    <form method="GET" action="{{ route('shop.orders.index') }}"
          class="mb-6 grid grid-cols-1 gap-3 rounded-xl border border-secondary/20 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6">
        <div class="lg:col-span-2">
            <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-primary/60">Recherche à la saisie</label>
            <x-live-search
                name="search"
                target="#shop-orders-table-container"
                placeholder="N° vente, client, téléphone ou article..."
                class="w-full"
                containerClass="relative w-full"
            />
        </div>

        <div>
            <label for="filter_payment_status" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-primary/60">Statut paiement</label>
            <select id="filter_payment_status" name="payment_status"
                    class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">
                <option value="">Tous les statuts</option>
                <option value="paid" @selected(request('payment_status') === 'paid')>Payée</option>
                <option value="unpaid" @selected(request('payment_status') === 'unpaid')>En attente</option>
                <option value="refunded" @selected(request('payment_status') === 'refunded')>Remboursée</option>
            </select>
        </div>

        <div>
            <label for="filter_payment_method" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-primary/60">Mode de règlement</label>
            <select id="filter_payment_method" name="payment_method"
                    class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">
                <option value="">Tous les modes</option>
                @foreach($methodLabels as $key => $label)
                    <option value="{{ $key }}" @selected(request('payment_method') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="filter_date_from" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-primary/60">Du</label>
            <input id="filter_date_from" type="date" name="date_from" value="{{ request('date_from') }}"
                   class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">
        </div>

        <div>
            <label for="filter_date_to" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-primary/60">Au</label>
            <input id="filter_date_to" type="date" name="date_to" value="{{ request('date_to') }}"
                   class="w-full rounded-lg border border-secondary/30 bg-white px-3 py-2 text-xs text-primary outline-none focus:border-secondary">
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 lg:col-span-6">
            <div class="flex items-center gap-2">
                <label for="filter_created_by" class="text-xs font-medium text-primary/70">Vendeur :</label>
                <select id="filter_created_by" name="created_by"
                        class="rounded-lg border border-secondary/30 bg-white px-3 py-1.5 text-xs text-primary outline-none focus:border-secondary">
                    <option value="">Tous les vendeurs</option>
                    @foreach($cashiers as $cashier)
                        <option value="{{ $cashier->id }}" @selected((string) request('created_by') === (string) $cashier->id)>
                            {{ $cashier->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            @if(request()->anyFilled(['search', 'payment_status', 'payment_method', 'date_from', 'date_to', 'created_by']))
                <a href="{{ route('shop.orders.index') }}" class="text-xs font-medium text-primary/65 hover:text-primary hover:underline">
                    Réinitialiser les filtres
                </a>
            @endif
        </div>
    </form>

    <div id="shop-orders-table-container">
        <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-secondary/15 bg-white p-4 shadow-sm">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-primary/50">Ventes affichées</p>
                <p class="mt-1 font-heading text-2xl font-bold text-primary">{{ $stats['count'] }}</p>
            </div>
            <div class="rounded-xl border border-secondary/15 bg-white p-4 shadow-sm">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-primary/50">Total encaissé (payées)</p>
                <p class="mt-1 font-heading text-2xl font-bold text-emerald-700">{{ number_format($stats['paid_total'] / 100, 0, ',', ' ') }} FCFA</p>
            </div>
            <div class="rounded-xl border border-secondary/15 bg-white p-4 shadow-sm">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-primary/50">Volume total filtré</p>
                <p class="mt-1 font-heading text-2xl font-bold text-primary">{{ number_format($stats['all_total'] / 100, 0, ',', ' ') }} FCFA</p>
            </div>
        </div>

        <x-table
            :rows="$orders"
            empty="Aucune vente trouvée."
            empty-icon="shopping-cart"
            caption="Historique des ventes de la boutique">
            <x-slot:head>
                <x-table.col>Vente &amp; Articles</x-table.col>
                <x-table.col>Client / Chambre</x-table.col>
                <x-table.col hide="md">Règlement</x-table.col>
                <x-table.col align="right">Montant</x-table.col>
                <x-table.col>Statut</x-table.col>
                <x-table.col hide="lg">Date &amp; Vendeur</x-table.col>
                <x-table.col actions />
            </x-slot:head>

            @foreach($orders as $order)
                <x-table.row :href="route('shop.orders.show', $order)">
                    <x-table.cell>
                        <a href="{{ route('shop.orders.show', $order) }}" class="font-medium text-primary hover:underline whitespace-nowrap">{{ $order->order_number }}</a>
                        <p class="max-w-[230px] truncate text-xs text-primary/55"
                           title="{{ $order->total_items }} article(s) · {{ $order->items->map(fn ($i) => $i->product?->name)->filter()->implode(', ') }}">
                            {{ $order->total_items }} article(s)
                            @if($order->items->isNotEmpty())
                                · {{ $order->items->take(2)->map(fn ($i) => $i->product?->name)->filter()->implode(', ') }}{{ $order->items->count() > 2 ? '…' : '' }}
                            @endif
                        </p>
                    </x-table.cell>
                    <x-table.cell>
                        <p class="font-medium text-primary">{{ $order->customer_name }}</p>
                        @if($order->booking?->room)
                            <p class="text-xs text-primary/55">Chambre {{ $order->booking->room->number }}</p>
                        @elseif($order->customer_phone)
                            <p class="text-xs text-primary/50">{{ $order->customer_phone }}</p>
                        @endif
                    </x-table.cell>
                    <x-table.cell hide="md" nowrap class="text-xs text-primary/75">
                        {{ $methodLabels[$order->payment_method] ?? ($order->payment_method ?: '—') }}
                    </x-table.cell>
                    <x-table.cell align="right" nowrap class="font-medium">{{ number_format($order->total_amount / 100, 0, ',', ' ') }} FCFA</x-table.cell>
                    <x-table.cell nowrap>
                        @if($order->payment_status === 'paid')
                            <span class="rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700">Payée</span>
                        @elseif($order->payment_status === 'unpaid')
                            <span class="rounded-full bg-yellow-50 px-2.5 py-0.5 text-xs font-medium text-yellow-700">En attente</span>
                        @else
                            <span class="rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700">Remboursée</span>
                        @endif
                    </x-table.cell>
                    <x-table.cell hide="lg" nowrap class="text-xs text-primary/60">
                        <span>{{ $order->created_at->locale('fr')->format('d M Y H:i') }}</span>
                        <span class="block text-[11px] text-primary/45">{{ $order->createdBy?->name ?? '—' }}</span>
                    </x-table.cell>
                    <x-table.actions :label="'Actions pour la vente '.$order->order_number">
                        <x-table.action :href="route('shop.orders.show', $order)" icon="eye">Ouvrir</x-table.action>
                        <x-table.action :href="route('shop.orders.receipt', $order)" icon="printer">Ticket</x-table.action>
                    </x-table.actions>
                </x-table.row>
            @endforeach
        </x-table>
    </div>
</div>
@endsection
