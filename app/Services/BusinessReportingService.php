<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\CashRegisterDisbursement;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntryLine;
use App\Models\Payment;
use App\Models\ReceptionSale;
use App\Models\RestaurantBanquetPayment;
use App\Models\RestaurantCustomerOrder;
use App\Models\Room;
use App\Models\ShopOrder;
use App\Models\StockItem;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Support\Countries;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Source unique de vérité des chiffres business/financiers d'un
 * établissement. Consommé à la fois par l'espace analytics du manager
 * et par l'API de reporting exploitée par la console business de wetchah_erp —
 * pour que le propriétaire voie exactement les mêmes montants que son directeur.
 *
 * Tous les montants sont en centimes (entiers) sauf mention contraire.
 */
class BusinessReportingService
{
    /** Seuils locaux (centimes). */
    private const CASH_DISCREPANCY_ALERT = 100000;   // 1 000 FCFA

    private const DISBURSEMENT_ALERT = 5000000;  // 50 000 FCFA

    private const CUSTOMER_LEADERBOARD_SIZE = 50;

    private const NON_OCCUPYING_STATUSES = [
        BookingStatus::DRAFT->value,
        BookingStatus::CANCELLED->value,
        BookingStatus::NO_SHOW->value,
    ];

    /**
     * Bornes [début, fin] pour une période nommée (ou personnalisée).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function periodRange(string $period, ?string $from = null, ?string $to = null): array
    {
        if ($period === 'custom' && $from && $to) {
            try {
                $start = Carbon::parse($from)->startOfDay();
                $end = Carbon::parse($to)->endOfDay();

                if ($end->lt($start)) {
                    [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
                }

                return [$start, $end];
            } catch (\Throwable) {
                // Repli vers ce mois si bornes invalides
            }
        }

        $start = match ($period) {
            'today' => Carbon::today(),
            'week' => Carbon::now()->startOfWeek(),
            'year' => Carbon::now()->startOfYear(),
            default => Carbon::now()->startOfMonth(),
        };

        return [$start, Carbon::now()->endOfDay()];
    }

    /**
     * Période précédente comparable (même durée écoulée, décalée d'une unité).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function previousRange(string $period, ?string $from = null, ?string $to = null): array
    {
        [$start, $end] = $this->periodRange($period, $from, $to);

        if ($period === 'custom' && $from && $to) {
            $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
            $prevEnd = $start->copy()->subDay()->endOfDay();
            $prevStart = $prevEnd->copy()->subDays($days - 1)->startOfDay();

            return [$prevStart, $prevEnd];
        }

        $elapsed = $start->diffInSeconds($end);
        $prevStart = match ($period) {
            'today' => $start->copy()->subDay(),
            'week' => $start->copy()->subWeek(),
            'year' => $start->copy()->subYear(),
            default => $start->copy()->subMonthNoOverflow(),
        };

        return [$prevStart, $prevStart->copy()->addSeconds($elapsed)];
    }

    // ── Revenus ───────────────────────────────────────────────────────────────

    /**
     * Revenu par pôle sur une période (en centimes).
     */
    public function revenue(Carbon $start, Carbon $end): array
    {
        $hotel = (int) Payment::serviceSettlements()->where('status', 'completed')
            ->whereBetween('paid_at', [$start, $end])
            ->sum('amount');

        $restaurant = (int) RestaurantCustomerOrder::where('payment_status', 'paid')
            ->whereBetween('paid_at', [$start, $end])
            ->sum('amount_paid');

        $shop = (int) ShopOrder::where('payment_status', 'paid')
            ->whereBetween('paid_at', [$start, $end])
            ->sum('total_amount');

        $banquet = (int) RestaurantBanquetPayment::whereBetween('paid_at', [$start, $end])
            ->sum('amount');

        $receptionServices = (int) ReceptionSale::whereIn('payment_status', ['paid', 'charged_to_room'])
            ->whereBetween('created_at', [$start, $end])
            ->sum('total_amount');

        return [
            'hotel' => $hotel,
            'restaurant' => $restaurant,
            'shop' => $shop,
            'banquet' => $banquet,
            'reception_services' => $receptionServices,
            'total' => $hotel + $restaurant + $shop + $banquet,
        ];
    }

    /**
     * Série d'évolution du revenu (en FCFA pour l'affichage direct).
     */
    public function revenueSeries(string $period, Carbon $start, Carbon $end): array
    {
        $labels = [];
        $hotel = [];
        $restaurant = [];
        $shop = [];
        $banquet = [];

        $daysSpan = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;

        if ($period === 'year' || $daysSpan > 92) {
            if ($period === 'year') {
                $mHotel = $this->monthlySum(Payment::serviceSettlements()->where('status', 'completed'), 'paid_at', 'amount', $start, $end);
                $mResto = $this->monthlySum(RestaurantCustomerOrder::where('payment_status', 'paid'), 'paid_at', 'amount_paid', $start, $end);
                $mShop = $this->monthlySum(ShopOrder::where('payment_status', 'paid'), 'paid_at', 'total_amount', $start, $end);
                $mBanquet = $this->monthlySum(RestaurantBanquetPayment::query(), 'paid_at', 'amount', $start, $end);

                for ($m = 1; $m <= Carbon::now()->month; $m++) {
                    $labels[] = Carbon::create()->month($m)->locale('fr')->shortMonthName;
                    $hotel[] = ($mHotel[$m] ?? 0) / 100;
                    $restaurant[] = ($mResto[$m] ?? 0) / 100;
                    $shop[] = ($mShop[$m] ?? 0) / 100;
                    $banquet[] = ($mBanquet[$m] ?? 0) / 100;
                }
            } else {
                $dHotel = $this->dailySum(Payment::serviceSettlements()->where('status', 'completed'), 'paid_at', 'amount', $start, $end);
                $dResto = $this->dailySum(RestaurantCustomerOrder::where('payment_status', 'paid'), 'paid_at', 'amount_paid', $start, $end);
                $dShop = $this->dailySum(ShopOrder::where('payment_status', 'paid'), 'paid_at', 'total_amount', $start, $end);
                $dBanquet = $this->dailySum(RestaurantBanquetPayment::query(), 'paid_at', 'amount', $start, $end);

                $buckets = [];
                $cursor = $start->copy()->startOfDay();
                while ($cursor->lte($end)) {
                    $ym = $cursor->format('Y-m');
                    $day = $cursor->format('Y-m-d');
                    $buckets[$ym] ??= ['label' => $cursor->locale('fr')->isoFormat('MMM YY'), 'h' => 0, 'r' => 0, 's' => 0, 'b' => 0];
                    $buckets[$ym]['h'] += $dHotel[$day] ?? 0;
                    $buckets[$ym]['r'] += $dResto[$day] ?? 0;
                    $buckets[$ym]['s'] += $dShop[$day] ?? 0;
                    $buckets[$ym]['b'] += $dBanquet[$day] ?? 0;
                    $cursor->addDay();
                }

                foreach ($buckets as $b) {
                    $labels[] = $b['label'];
                    $hotel[] = $b['h'] / 100;
                    $restaurant[] = $b['r'] / 100;
                    $shop[] = $b['s'] / 100;
                    $banquet[] = $b['b'] / 100;
                }
            }
        } else {
            $dHotel = $this->dailySum(Payment::serviceSettlements()->where('status', 'completed'), 'paid_at', 'amount', $start, $end);
            $dResto = $this->dailySum(RestaurantCustomerOrder::where('payment_status', 'paid'), 'paid_at', 'amount_paid', $start, $end);
            $dShop = $this->dailySum(ShopOrder::where('payment_status', 'paid'), 'paid_at', 'total_amount', $start, $end);
            $dBanquet = $this->dailySum(RestaurantBanquetPayment::query(), 'paid_at', 'amount', $start, $end);

            $cursor = $start->copy()->startOfDay();
            while ($cursor <= $end) {
                $key = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d/m');
                $hotel[] = ($dHotel[$key] ?? 0) / 100;
                $restaurant[] = ($dResto[$key] ?? 0) / 100;
                $shop[] = ($dShop[$key] ?? 0) / 100;
                $banquet[] = ($dBanquet[$key] ?? 0) / 100;
                $cursor->addDay();
            }
        }

        return compact('labels', 'hotel', 'restaurant', 'shop', 'banquet');
    }

    private function dailySum($query, string $dateCol, string $amountCol, Carbon $start, Carbon $end): array
    {
        return $query->whereBetween($dateCol, [$start, $end])
            ->selectRaw("DATE($dateCol) as d, SUM($amountCol) as total")
            ->groupByRaw("DATE($dateCol)")
            ->pluck('total', 'd')
            ->map(fn ($v) => (int) $v)
            ->toArray();
    }

    private function monthlySum($query, string $dateCol, string $amountCol, Carbon $start, Carbon $end): array
    {
        $expr = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', $dateCol) AS INTEGER)"
            : "EXTRACT(MONTH FROM $dateCol)";

        return $query->whereBetween($dateCol, [$start, $end])
            ->selectRaw("$expr as m, SUM($amountCol) as total")
            ->groupByRaw($expr)
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->m => (int) $r->total])
            ->toArray();
    }

    public function paymentMethods(Carbon $start, Carbon $end): array
    {
        return Payment::serviceSettlements()->where('status', 'completed')
            ->whereBetween('paid_at', [$start, $end])
            ->selectRaw('method, COUNT(*) as n, SUM(amount) as total')
            ->groupBy('method')
            ->get()
            ->map(fn ($r) => [
                'method' => $r->method,
                'count' => (int) $r->n,
                'total' => (int) $r->total,
            ])
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    // ── Occupation & KPIs Hôteliers ─────────────────────────────────────────

    public function occupancy(?Carbon $start = null, ?Carbon $end = null, ?int $hotelRevenue = null, ?int $totalRevenue = null): array
    {
        $totalRooms = Room::where('is_active', true)->count();
        $occupied = Room::where('is_active', true)->where('status', RoomStatus::OCCUPIED->value)->count();

        $base = [
            'rooms_total' => $totalRooms,
            'rooms_occupied' => $occupied,
            'rate' => $totalRooms > 0 ? round($occupied / $totalRooms * 100, 1) : 0.0,
        ];

        if ($start === null || $end === null) {
            return $base;
        }

        $sellableRooms = Room::query()->sellable()->count();
        $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
        $availableNights = $sellableRooms * $days;

        $debut = $start->copy()->startOfDay();
        $fin = $end->copy()->startOfDay()->addDay();

        $bookings = Booking::query()
            ->whereNotIn('status', self::NON_OCCUPYING_STATUSES)
            ->where('check_in', '<', $fin)
            ->where('check_out', '>', $debut)
            ->get(['id', 'check_in', 'check_out', 'total_nights']);

        $soldNights = (int) $bookings->sum(function (Booking $b) use ($debut, $fin) {
            $arr = $b->check_in->copy()->startOfDay()->max($debut);
            $dep = $b->check_out->copy()->startOfDay()->min($fin);

            return max(0, (int) $arr->diffInDays($dep));
        });

        $avgStay = $bookings->isNotEmpty()
            ? round((float) $bookings->avg(fn (Booking $b) => max(1, (int) ($b->total_nights ?: $b->check_in->diffInDays($b->check_out)))), 1)
            : 0.0;

        $revH = $hotelRevenue ?? 0;
        $revT = $totalRevenue ?? $revH;

        return array_merge($base, [
            'period_rate' => $availableNights > 0 ? round($soldNights * 100 / $availableNights, 1) : 0.0,
            'available_nights' => $availableNights,
            'sold_nights' => $soldNights,
            'adr' => $soldNights > 0 ? intdiv($revH, $soldNights) : 0,
            'revpar' => $availableNights > 0 ? intdiv($revH, $availableNights) : 0,
            'trevpar' => $availableNights > 0 ? intdiv($revT, $availableNights) : 0,
            'avg_stay' => $avgStay,
        ]);
    }

    // ── Caisse (audit écart déclaré vs théorique) ─────────────────────────────

    public function cashSummary(Carbon $start, Carbon $end): array
    {
        $closed = CashRegisterSession::whereNotNull('closed_at')
            ->whereBetween('closed_at', [$start, $end])
            ->get();

        $withDiscrepancy = $closed->filter(fn ($s) => (int) $s->discrepancy_amount !== 0);
        $pendingReview = CashRegisterSession::where('status', 'pending_review')->count();

        return [
            'sessions_closed' => $closed->count(),
            'sessions_open' => CashRegisterSession::whereNull('closed_at')->count(),
            'sessions_pending' => $pendingReview,
            'sessions_with_gap' => $withDiscrepancy->count(),
            'total_discrepancy' => (int) $closed->sum('discrepancy_amount'),
            'worst_discrepancy' => (int) ($withDiscrepancy->min('discrepancy_amount') ?? 0),
        ];
    }

    public function cashSessions(Carbon $start, Carbon $end): Collection
    {
        return CashRegisterSession::with(['user', 'witness'])
            ->whereBetween('opened_at', [$start, $end])
            ->orderByDesc('opened_at')
            ->get()
            ->map(fn (CashRegisterSession $s) => [
                'id' => $s->id,
                'module' => $s->module,
                'user' => $s->user?->name ?? '—',
                'witness' => $s->witness?->name,
                'status' => $s->status,
                'opened_at' => $s->opened_at?->format('d/m/Y H:i'),
                'closed_at' => $s->closed_at?->format('d/m/Y H:i'),
                'opening' => (int) $s->opening_amount,
                'theoretical' => (int) $s->theoretical_closing_amount,
                'declared' => (int) $s->actual_closing_amount,
                'discrepancy' => (int) $s->discrepancy_amount,
            ]);
    }

    // ── Dépenses réelles (Caisse + Notes de frais + Factures fournisseurs) ────

    public function expenses(Carbon $start, Carbon $end): array
    {
        $disbursements = CashRegisterDisbursement::with(['user', 'session'])
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('created_at')
            ->get();

        $accountingExpenses = Expense::with('recordedBy')
            ->whereBetween('occurred_at', [$start, $end])
            ->orderByDesc('occurred_at')
            ->get();

        $supplierInvoices = SupplierInvoice::with('supplier')
            ->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()])
            ->orderByDesc('invoice_date')
            ->get();

        $disbursementTotal = (int) $disbursements->sum('amount');
        $accountingTotal = (int) $accountingExpenses->sum('amount');
        $supplierTotal = (int) $supplierInvoices->sum('amount_ttc');

        $items = [];
        foreach ($disbursements as $d) {
            $items[] = [
                'source' => 'Caisse',
                'category' => $d->session?->module ?? 'caisse',
                'amount' => (int) $d->amount,
                'reason' => $d->reason,
                'user' => $d->user?->name ?? '—',
                'module' => $d->session?->module ?? '—',
                'at' => $d->created_at?->format('d/m/Y H:i'),
                'ts' => $d->created_at?->timestamp ?? 0,
            ];
        }
        foreach ($accountingExpenses as $e) {
            $items[] = [
                'source' => 'Charge directe',
                'category' => $e->category ?? 'exploitation',
                'amount' => (int) $e->amount,
                'reason' => $e->label,
                'user' => $e->recordedBy?->name ?? '—',
                'module' => $e->payment_method ?? 'comptabilite',
                'at' => $e->occurred_at?->format('d/m/Y'),
                'ts' => $e->occurred_at?->timestamp ?? 0,
            ];
        }
        foreach ($supplierInvoices as $si) {
            $items[] = [
                'source' => 'Facture fournisseur',
                'category' => 'fournisseur',
                'amount' => (int) $si->amount_ttc,
                'reason' => trim(($si->number ? $si->number.' — ' : '').($si->label ?: ($si->supplier?->name ?? 'Fournisseur'))),
                'user' => $si->supplier?->name ?? '—',
                'module' => 'achats',
                'at' => $si->invoice_date?->format('d/m/Y'),
                'ts' => $si->invoice_date?->timestamp ?? 0,
            ];
        }

        usort($items, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        $total = $disbursementTotal + $accountingTotal + $supplierTotal;

        return [
            'total' => $total,
            'cash_disbursements_total' => $disbursementTotal,
            'accounting_expenses_total' => $accountingTotal,
            'supplier_invoices_total' => $supplierTotal,
            'count' => count($items),
            'items' => $items,
        ];
    }

    // ── Trésorerie, Créances clients & Dettes fournisseurs ───────────────────

    public function treasuryBalances(): array
    {
        $accounts = Account::query()
            ->where('account_class', 5)
            ->orderBy('code')
            ->get(['code', 'label']);

        if ($accounts->isEmpty()) {
            return ['total' => 0, 'accounts' => []];
        }

        $sums = JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->whereNotNull('journal_entries.posted_at')
            ->whereIn('journal_entry_lines.account_code', $accounts->pluck('code'))
            ->selectRaw('journal_entry_lines.account_code as code, COALESCE(SUM(journal_entry_lines.debit) - SUM(journal_entry_lines.credit), 0) as balance')
            ->groupBy('journal_entry_lines.account_code')
            ->pluck('balance', 'code');

        $rows = $accounts->map(fn (Account $a) => [
            'code' => $a->code,
            'label' => $a->label,
            'balance' => (int) ($sums[$a->code] ?? 0),
        ])->values()->all();

        return [
            'total' => (int) collect($rows)->sum('balance'),
            'accounts' => $rows,
        ];
    }

    public function unpaidCustomerInvoices(): array
    {
        $invoices = Invoice::with('customer')
            ->where('balance_due', '>', 0)
            ->where('status', '!=', 'cancelled')
            ->orderBy('invoice_date')
            ->get();

        $items = $invoices->map(function (Invoice $i) {
            $daysOpen = $i->invoice_date ? (int) $i->invoice_date->diffInDays(now()) : 0;

            return [
                'id' => $i->id,
                'number' => $i->invoice_number,
                'customer' => $i->customer ? trim($i->customer->first_name.' '.$i->customer->last_name) : '—',
                'date' => $i->invoice_date?->format('d/m/Y'),
                'days_open' => $daysOpen,
                'total' => (int) $i->total_amount,
                'paid' => (int) $i->paid_amount,
                'due' => (int) $i->balance_due,
                'status' => $i->status,
                'is_overdue' => $i->status === 'overdue' || $daysOpen > 15,
            ];
        })->values()->all();

        return [
            'count' => count($items),
            'total_due' => (int) collect($items)->sum('due'),
            'overdue_count' => collect($items)->where('is_overdue', true)->count(),
            'items' => $items,
        ];
    }

    public function unpaidSupplierInvoices(): array
    {
        $settlement = app(SupplierSettlement::class);
        $today = now();
        $invoices = SupplierInvoice::with('supplier')
            ->whereNotNull('posted_at')
            ->orderBy('due_date')
            ->get();

        $items = [];
        foreach ($invoices as $si) {
            $balance = $settlement->balance($si, $today);
            if ($balance <= 0) {
                continue;
            }
            $overdueDays = ($si->due_date && $si->due_date->isPast())
                ? (int) $si->due_date->diffInDays($today)
                : 0;

            $items[] = [
                'id' => $si->id,
                'number' => $si->number,
                'supplier' => $si->supplier?->name ?? 'Fournisseur',
                'label' => $si->label,
                'invoice_date' => $si->invoice_date?->format('d/m/Y'),
                'due_date' => $si->due_date?->format('d/m/Y') ?? '—',
                'overdue_days' => $overdueDays,
                'total_ttc' => (int) $si->amount_ttc,
                'balance_due' => $balance,
            ];
        }

        return [
            'count' => count($items),
            'total_due' => (int) collect($items)->sum('balance_due'),
            'overdue_count' => collect($items)->where('overdue_days', '>', 0)->count(),
            'items' => $items,
        ];
    }

    // ── Personnel ─────────────────────────────────────────────────────────────

    public function staff(): array
    {
        $users = User::orderBy('name')->get();

        return [
            'total' => $users->count(),
            'active' => $users->where('is_active', true)->count(),
            'by_role' => $users->groupBy('role')->map->count()->toArray(),
            'members' => $users->map(fn (User $u) => [
                'name' => $u->name,
                'role' => $u->role,
                'is_active' => (bool) $u->is_active,
                'last_login' => $u->last_login_at?->diffForHumans(),
            ])->all(),
        ];
    }

    // ── Clientèle ─────────────────────────────────────────────────────────────

    public function customers(Carbon $start, Carbon $end): array
    {
        $excluded = [BookingStatus::CANCELLED->value, BookingStatus::NO_SHOW->value];
        $home = Countries::normalize((string) config('app.home_country', 'CM')) ?? 'CM';

        $attribution = 'COALESCE(payments.customer_id, bookings.customer_id)';

        $revenueByCustomer = Payment::query()
            ->where('payments.status', 'completed')
            ->whereBetween('payments.paid_at', [$start, $end])
            ->leftJoin('bookings', 'payments.booking_id', '=', 'bookings.id')
            ->selectRaw("{$attribution} as cid, SUM(payments.amount) as revenue")
            ->groupByRaw($attribution)
            ->pluck('revenue', 'cid');

        $periodStays = Booking::query()
            ->whereBetween('check_in', [$start, $end])
            ->whereNotIn('status', $excluded)
            ->selectRaw('customer_id, SUM(total_nights) as nights, COUNT(*) as stays')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $lifetime = Booking::query()
            ->whereNotIn('status', $excluded)
            ->selectRaw('customer_id, COUNT(*) as stays, MAX(check_in) as last_stay')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $customers = Customer::query()
            ->select(['id', 'first_name', 'last_name', 'email', 'country', 'nationality',
                'total_spent', 'total_nights_stayed', 'is_vip', 'created_at'])
            ->get();

        $spends = $customers->pluck('total_spent')->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => $v > 0)->sort()->values();
        $highSpend = $spends->isEmpty()
            ? 0
            : (int) $spends[min($spends->count() - 1, (int) floor($spends->count() * 0.8))];

        $rows = [];
        $rfm = ['champions' => 0, 'fideles' => 0, 'prometteurs' => 0,
            'nouveaux' => 0, 'a_risque' => 0, 'endormis' => 0, 'occasionnels' => 0];
        $geo = [];
        $keys = [];
        $withoutEmail = 0;
        $withCountry = 0;
        $domestic = 0;
        $repeatCount = 0;
        $stayedCount = 0;
        $newInPeriod = 0;

        foreach ($customers as $c) {
            $periodRevenue = (int) ($revenueByCustomer[$c->id] ?? 0);
            $periodNights = (int) ($periodStays[$c->id]->nights ?? 0);
            $periodBookings = (int) ($periodStays[$c->id]->stays ?? 0);
            $freq = (int) ($lifetime[$c->id]->stays ?? 0);
            $lastStay = ($lifetime[$c->id]->last_stay ?? null);
            $ltv = (int) $c->total_spent;

            $email = $c->email ? strtolower(trim($c->email)) : null;
            if ($email) {
                $keys[md5($email)] = true;
            } else {
                $withoutEmail++;
            }

            if ($c->created_at && $c->created_at->between($start, $end)) {
                $newInPeriod++;
            }
            if ($freq >= 1) {
                $stayedCount++;
                if ($freq >= 2) {
                    $repeatCount++;
                }
            }

            $iso = Countries::normalize($c->country) ?? Countries::normalize($c->nationality);
            if ($iso) {
                $withCountry++;
                if ($iso === $home) {
                    $domestic++;
                }

                $geo[$iso] ??= ['customers' => 0, 'revenue' => 0];
                $geo[$iso]['customers']++;
                $geo[$iso]['revenue'] += $periodRevenue;
            }

            $rfm[$this->rfmSegment($freq, $lastStay, $ltv, $c->created_at, $highSpend)]++;

            if ($periodRevenue > 0 || $periodNights > 0) {
                $rows[] = [
                    'key' => $email ? md5($email) : 'id:'.$c->id,
                    'name' => trim($c->first_name.' '.$c->last_name),
                    'email' => $email,
                    'country' => $iso,
                    'continent' => $iso ? Countries::continent($iso) : null,
                    'revenue' => $periodRevenue,
                    'nights' => $periodNights,
                    'bookings' => $periodBookings,
                    'ltv' => $ltv,
                    'is_vip' => (bool) $c->is_vip,
                ];
            }
        }

        $byRevenue = collect($rows)->sortByDesc('revenue')
            ->take(self::CUSTOMER_LEADERBOARD_SIZE)->values()->all();

        $byProfit = collect($rows)->filter(fn ($r) => $r['nights'] > 0)
            ->sortByDesc(fn ($r) => intdiv($r['revenue'], max(1, $r['nights'])))
            ->take(self::CUSTOMER_LEADERBOARD_SIZE)->values()->all();

        $periodRevenueTotal = collect($rows)->sum('revenue');
        $periodStaysTotal = collect($rows)->sum('bookings');

        $geoRows = [];
        foreach ($geo as $iso => $agg) {
            $geoRows[] = [
                'country' => $iso,
                'name' => Countries::name($iso),
                'continent' => Countries::continent($iso),
                'numeric' => Countries::numeric($iso),
                'customers' => $agg['customers'],
                'revenue' => $agg['revenue'],
            ];
        }
        usort($geoRows, fn ($a, $b) => $b['customers'] <=> $a['customers']);

        return [
            'currency' => 'XAF',
            'home_country' => $home,
            'totals' => [
                'customers' => $customers->count(),
                'new' => $newInPeriod,
                'without_email' => $withoutEmail,
                'with_country' => $withCountry,
                'domestic' => $domestic,
                'stayed' => $stayedCount,
                'repeat' => $repeatCount,
                'revenue' => $periodRevenueTotal,
                'stays' => $periodStaysTotal,
                'ltv_sum' => (int) $customers->sum('total_spent'),
            ],
            'customer_keys' => array_keys($keys),
            'top_revenue' => $byRevenue,
            'top_profitable' => $byProfit,
            'rfm' => $rfm,
            'geo' => $geoRows,
        ];
    }

    private function rfmSegment(int $frequency, $lastStay, int $monetary, ?Carbon $createdAt, int $highSpend): string
    {
        if ($frequency === 0) {
            return ($createdAt && $createdAt->diffInDays(now()) <= 90) ? 'nouveaux' : 'endormis';
        }

        $recency = Carbon::parse($lastStay)->diffInDays(now());

        return match (true) {
            $recency > 365 => 'endormis',
            $recency <= 90 && $frequency >= 3 && $monetary >= $highSpend => 'champions',
            $recency <= 180 && $frequency >= 3 => 'fideles',
            $recency <= 180 && $frequency === 2 => 'prometteurs',
            $recency <= 90 && $frequency === 1 => 'nouveaux',
            $frequency >= 2 => 'a_risque',
            default => 'occasionnels',
        };
    }

    // ── Alertes & Contrôle d'exploitation à distance ────────────────────────

    public function localAlerts(Carbon $start, Carbon $end): array
    {
        $alerts = [];

        CashRegisterSession::with('user')
            ->whereNotNull('closed_at')
            ->whereBetween('closed_at', [$start, $end])
            ->get()
            ->filter(fn ($s) => (int) $s->discrepancy_amount !== 0)
            ->each(function ($s) use (&$alerts) {
                $gap = (int) $s->discrepancy_amount;
                $alerts[] = [
                    'type' => 'cash_discrepancy',
                    'severity' => abs($gap) >= self::CASH_DISCREPANCY_ALERT * 5 ? 'high' : (abs($gap) >= self::CASH_DISCREPANCY_ALERT ? 'medium' : 'low'),
                    'category' => 'caisse',
                    'amount' => $gap,
                    'director' => $s->user?->name ?? 'Caissier',
                    'title' => 'Écart de caisse',
                    'message' => "Caisse {$s->module} de ".($s->user?->name ?? 'un employé').' : écart exact de '
                        .number_format(abs($gap) / 100, ($gap % 100 === 0 ? 0 : 2), ',', ' ').' FCFA '
                        .($gap < 0 ? '(manquant)' : '(excédent)').'.',
                    'at' => $s->closed_at?->format('d/m/Y H:i'),
                ];
            });

        CashRegisterDisbursement::with('user')
            ->whereBetween('created_at', [$start, $end])
            ->where('amount', '>=', self::DISBURSEMENT_ALERT)
            ->get()
            ->each(function ($d) use (&$alerts) {
                $alerts[] = [
                    'type' => 'large_disbursement',
                    'severity' => 'medium',
                    'category' => 'depense',
                    'amount' => (int) $d->amount,
                    'director' => $d->user?->name ?? 'Caissier',
                    'title' => 'Décaissement important',
                    'message' => number_format((int) $d->amount / 100, 0, ',', ' ').' FCFA sortis par '
                        .($d->user?->name ?? 'un employé')." — motif : {$d->reason}.",
                    'at' => $d->created_at?->format('d/m/Y H:i'),
                ];
            });

        // Gratuités accordées sur la période
        Booking::with(['customer', 'room'])
            ->where('is_complimentary', true)
            ->whereNotIn('status', [BookingStatus::CANCELLED->value, BookingStatus::NO_SHOW->value])
            ->where('check_in', '<=', $end)
            ->where('check_out', '>=', $start)
            ->get()
            ->each(function (Booking $b) use (&$alerts) {
                $alerts[] = [
                    'type' => 'complimentary_stay',
                    'severity' => (int) $b->complimentary_value >= 10000000 ? 'high' : 'medium',
                    'category' => 'recette',
                    'amount' => (int) $b->complimentary_value,
                    'title' => 'Séjour gratuit ('.$b->booking_number.')',
                    'message' => 'Chambre '.($b->room?->number ?? '—').' · Manque à gagner : '
                        .number_format((int) $b->complimentary_value / 100, 0, ',', ' ').' FCFA'
                        .($b->complimentary_reason ? " — {$b->complimentary_reason}" : ''),
                    'at' => $b->check_in?->format('d/m/Y'),
                ];
            });

        // Factures clients impayées en retard
        $receivables = $this->unpaidCustomerInvoices();
        foreach (array_slice($receivables['items'], 0, 10) as $inv) {
            if (! $inv['is_overdue']) {
                continue;
            }
            $alerts[] = [
                'type' => 'overdue_invoice',
                'severity' => $inv['days_open'] > 30 ? 'high' : 'medium',
                'category' => 'creance',
                'amount' => $inv['due'],
                'title' => 'Créance client en retard ('.$inv['number'].')',
                'message' => "{$inv['customer']} — Dû : ".number_format($inv['due'] / 100, 0, ',', ' ')." FCFA ({$inv['days_open']} j).",
                'at' => $inv['date'],
            ];
        }

        // Ruptures / sous-seuils de stock
        StockItem::active()->where(function ($query) {
            $query->belowThreshold()->orWhere('stock_items.current_stock', '<=', 0);
        })
            ->with(['supplier', 'suppliers'])
            ->limit(10)
            ->get()
            ->each(function (StockItem $item) use (&$alerts) {
                $alerts[] = [
                    'type' => 'low_stock',
                    'severity' => (float) $item->current_stock <= 0 || $item->isBelowSafetyStock() ? 'high' : 'low',
                    'category' => 'stock',
                    'amount' => 0,
                    'title' => (float) $item->current_stock <= 0 ? 'Rupture de stock'
                        : ($item->isBelowSafetyStock() ? 'Stock de sécurité entamé' : 'Stock sous le SA'),
                    'message' => "{$item->name} : {$item->current_stock} {$item->unit} (SA {$item->alertStockLevel()}"
                        . ($item->safety_stock !== null ? ", SS {$item->safety_stock}" : '') . ').',
                    'at' => now()->format('d/m/Y'),
                ];
            });

        return $alerts;
    }

    /**
     * Données détaillées de contrôle à distance (onglet « Contrôle & Interpellations »).
     */
    public function controlDetails(Carbon $start, Carbon $end): array
    {
        $cashDiscrepancies = CashRegisterSession::with('user')
            ->whereNotNull('closed_at')
            ->whereBetween('closed_at', [$start, $end])
            ->where(fn ($q) => $q->where('discrepancy_amount', '!=', 0)->orWhere('status', 'pending_review'))
            ->orderByDesc('closed_at')
            ->get()
            ->map(fn (CashRegisterSession $s) => [
                'id' => $s->id,
                'module' => $s->module,
                'user' => $s->user?->name ?? '—',
                'status' => $s->status,
                'theoretical' => (int) $s->theoretical_closing_amount,
                'declared' => (int) $s->actual_closing_amount,
                'discrepancy' => (int) $s->discrepancy_amount,
                'closed_at' => $s->closed_at?->format('d/m/Y H:i'),
                'notes' => $s->closing_notes,
            ])->values()->all();

        $complimentary = Booking::with(['customer', 'room', 'creator'])
            ->where('is_complimentary', true)
            ->whereNotIn('status', [BookingStatus::CANCELLED->value, BookingStatus::NO_SHOW->value])
            ->where('check_in', '<=', $end)
            ->where('check_out', '>=', $start)
            ->orderByDesc('check_in')
            ->get()
            ->map(fn (Booking $b) => [
                'booking_number' => $b->booking_number,
                'customer' => $b->customer ? trim($b->customer->first_name.' '.$b->customer->last_name) : '—',
                'room' => $b->room?->number ?? '—',
                'nights' => (int) $b->total_nights,
                'value' => (int) $b->complimentary_value,
                'reason' => $b->complimentary_reason ?? '—',
                'check_in' => $b->check_in?->format('d/m/Y'),
            ])->values()->all();

        $cancellations = BookingCancellation::with(['booking.customer', 'cancelledBy'])
            ->whereBetween('cancelled_at', [$start, $end])
            ->orderByDesc('cancelled_at')
            ->get()
            ->map(fn (BookingCancellation $c) => [
                'number' => $c->cancellation_number,
                'booking_number' => $c->booking?->booking_number ?? '—',
                'customer' => $c->booking?->customer ? trim($c->booking->customer->first_name.' '.$c->booking->customer->last_name) : '—',
                'reason' => $c->reason_description ?: $c->reason_code,
                'penalty' => (int) $c->penalty_amount,
                'penalty_waived' => (bool) $c->penalty_waived,
                'by' => $c->cancelledBy?->name ?? '—',
                'at' => $c->cancelled_at?->format('d/m/Y H:i'),
            ])->values()->all();

        $lowStock = StockItem::active()->where(function ($query) {
            $query->belowThreshold()->orWhere('stock_items.current_stock', '<=', 0);
        })
            ->with(['supplier', 'suppliers'])
            ->orderBy('current_stock')
            ->limit(30)
            ->get()
            ->map(fn (StockItem $i) => [
                'reference' => $i->reference,
                'name' => $i->name,
                'unit' => $i->unit,
                'current_stock' => (float) $i->current_stock,
                'min_stock' => $i->alertStockLevel(),
                'safety_stock' => $i->safety_stock !== null ? (float) $i->safety_stock : null,
                'target_stock' => $i->target_stock !== null ? (float) $i->target_stock : null,
                'average_cost' => (int) $i->average_cost,
            ])->values()->all();

        $auditLogs = AuditLog::with('user')
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('created_at')
            ->limit(40)
            ->get()
            ->map(fn (AuditLog $log) => [
                'at' => $log->created_at?->format('d/m/Y H:i'),
                'user' => $log->user?->name ?? 'Système',
                'module' => $log->module ?? '—',
                'event_type' => $log->event_type,
                'action' => $log->action,
            ])->values()->all();

        return [
            'cash_discrepancies' => $cashDiscrepancies,
            'complimentary' => $complimentary,
            'cancellations' => $cancellations,
            'low_stock' => $lowStock,
            'audit_logs' => $auditLogs,
            'receivables' => $this->unpaidCustomerInvoices(),
            'supplier_payables' => $this->unpaidSupplierInvoices(),
        ];
    }

    // ── Rapport financier complet (page Rapport / audit) ──────────────────────

    public function financeReport(string $period, ?string $from = null, ?string $to = null): array
    {
        [$start, $end] = $this->periodRange($period, $from, $to);

        $revenue = $this->revenue($start, $end);
        $expenses = $this->expenses($start, $end);
        $treasury = $this->treasuryBalances();
        $receivables = $this->unpaidCustomerInvoices();
        $payables = $this->unpaidSupplierInvoices();
        $cash = $this->cashSummary($start, $end);
        $sessions = $this->cashSessions($start, $end)->values()->all();
        $occ = $this->occupancy($start, $end, $revenue['hotel'], $revenue['total']);

        $invoices = Invoice::whereBetween('invoice_date', [$start, $end])->get();
        $invoiceSummary = [
            'count' => $invoices->count(),
            'total_invoiced' => (int) $invoices->sum('total_amount'),
            'total_paid' => (int) $invoices->sum('paid_amount'),
            'total_due' => (int) $invoices->sum('balance_due'),
        ];

        return [
            'period' => $period,
            'range_label' => $start->format('d/m/Y').' – '.$end->format('d/m/Y'),
            'currency' => (string) env('TENANT_CURRENCY', 'XAF'),
            'revenue' => $revenue,
            'occupancy' => $occ,
            'payment_methods' => $this->paymentMethods($start, $end),
            'invoices' => $invoiceSummary,
            'receivables' => $receivables,
            'supplier_payables' => $payables,
            'treasury' => $treasury,
            'expenses' => $expenses,
            'cash' => $cash,
            'cash_sessions' => $sessions,
            'net' => $revenue['total'] - (int) $expenses['total'],
        ];
    }

    // ── Résumé 360° (page d'accueil business) ─────────────────────────────────

    public function summary(string $period, ?string $from = null, ?string $to = null): array
    {
        [$start, $end] = $this->periodRange($period, $from, $to);
        [$prevStart, $prevEnd] = $this->previousRange($period, $from, $to);

        $revenue = $this->revenue($start, $end);
        $expenses = $this->expenses($start, $end);
        $cash = $this->cashSummary($start, $end);
        $occ = $this->occupancy($start, $end, $revenue['hotel'], $revenue['total']);
        $receivables = $this->unpaidCustomerInvoices();
        $payables = $this->unpaidSupplierInvoices();
        $treasury = $this->treasuryBalances();

        return [
            'period' => $period,
            'range_label' => $start->format('d/m/Y').' – '.$end->format('d/m/Y'),
            'currency' => (string) env('TENANT_CURRENCY', 'XAF'),
            'revenue' => $revenue,
            'revenue_previous' => $this->revenue($prevStart, $prevEnd),
            'expenses_total' => $expenses['total'],
            'net' => $revenue['total'] - $expenses['total'],
            'occupancy' => $occ,
            'bookings' => [
                'total' => Booking::whereBetween('created_at', [$start, $end])->count(),
                'pending' => Booking::where('status', BookingStatus::PENDING->value)->count(),
                'confirmed' => Booking::where('status', BookingStatus::CONFIRMED->value)->count(),
                'checked_in' => Booking::where('status', BookingStatus::CHECKED_IN->value)->count(),
            ],
            'cash' => $cash,
            'receivables_due' => $receivables['total_due'],
            'payables_due' => $payables['total_due'],
            'treasury_total' => $treasury['total'],
            'staff' => ['total' => User::count(), 'active' => User::where('is_active', true)->count()],
            'alerts_count' => count($this->localAlerts($start, $end)),
        ];
    }
}
