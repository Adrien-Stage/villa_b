<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\ReceptionSale;
use App\Models\ReceptionSaleItem;
use App\Models\RestaurantBanquet;
use App\Models\RestaurantBanquetPayment;
use App\Models\RestaurantCustomerOrder;
use App\Models\RestaurantCustomerOrderItem;
use App\Models\RestaurantMenuItem;
use App\Models\RestaurantRecipe;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\ShopOrder;
use App\Models\ShopOrderItem;
use App\Models\ShopProduct;
use App\Models\StockItem;
use App\Support\Countries;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Service d'analytique hôtelière avancé pour la tuile « Analytique ».
 *
 * Centralise les indicateurs exécutifs (CA, évolutions N-1, TO, ADR, RevPAR,
 * TRevPAR, DMS, fréquence par type de chambre et jour de semaine, prévisions
 * J+30/J+90), l'analyse clientèle (récurrence, segments, top clients, pays) et
 * les palmarès produits/services avec marges estimées lorsque les coûts
 * existent.
 *
 * Tous les montants monétaires internes sont exprimés en centimes (entiers).
 */
class HotelAnalyticsService
{
    /** Statuts qui ne représentent pas une occupation réelle ou confirmée. */
    private const NON_OCCUPYING_STATUSES = [
        BookingStatus::DRAFT->value,
        BookingStatus::CANCELLED->value,
        BookingStatus::NO_SHOW->value,
    ];

    /** Noms français des jours de la semaine (index ISO 1..7). */
    private const WEEKDAY_LABELS = [
        1 => 'Lundi',
        2 => 'Mardi',
        3 => 'Mercredi',
        4 => 'Jeudi',
        5 => 'Vendredi',
        6 => 'Samedi',
        7 => 'Dimanche',
    ];

    public function __construct(
        private readonly RoomCostingService $costing,
    ) {}

    // ── Résolution de période & comparaison ─────────────────────────────────

    /**
     * Résout la période active, ses bornes, le millésime et la période
     * précédente comparable à partir de la requête HTTP.
     *
     * @return array{
     *   period: string,
     *   year: int,
     *   annees: array<int, int>,
     *   startDate: Carbon,
     *   endDate: Carbon,
     *   periodLabel: string,
     *   prevStartDate: Carbon,
     *   prevEndDate: Carbon,
     *   prevLabel: string,
     *   isCustom: bool,
     *   customFrom: ?string,
     *   customTo: ?string,
     * }
     */
    public function resolvePeriod(Request $request): array
    {
        $annees = $this->anneesDisponibles();
        $year = $this->anneeChoisie($request, $annees);
        $period = (string) $request->query('period', 'month');

        if (! in_array($period, ['today', 'week', 'month', 'year', 'custom'], true)) {
            $period = 'month';
        }

        $customFrom = $request->query('from');
        $customTo = $request->query('to');

        if ($period === 'custom' && $customFrom && $customTo) {
            try {
                $startDate = Carbon::parse($customFrom)->startOfDay();
                $endDate = Carbon::parse($customTo)->endOfDay();

                if ($endDate->lt($startDate)) {
                    [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
                }

                $daysCount = (int) $startDate->copy()->startOfDay()->diffInDays($endDate->copy()->startOfDay()) + 1;
                $prevEndDate = $startDate->copy()->subDay()->endOfDay();
                $prevStartDate = $prevEndDate->copy()->subDays($daysCount - 1)->startOfDay();

                return [
                    'period' => 'custom',
                    'year' => $year,
                    'annees' => $annees,
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                    'periodLabel' => 'du '.$startDate->format('d/m/Y').' au '.$endDate->format('d/m/Y'),
                    'prevStartDate' => $prevStartDate,
                    'prevEndDate' => $prevEndDate,
                    'prevLabel' => 'période précédente ('.$daysCount.' j)',
                    'isCustom' => true,
                    'customFrom' => $startDate->toDateString(),
                    'customTo' => $endDate->toDateString(),
                ];
            } catch (\Throwable) {
                $period = 'month';
            }
        } elseif ($period === 'custom') {
            $period = 'month';
        }

        [$startDate, $endDate] = $this->intervalle($period, $year);
        [$prevStartDate, $prevEndDate, $prevLabel] = $this->previousInterval($period, $year, $startDate, $endDate);
        $periodLabel = $this->libellePeriode($period, $year);

        return [
            'period' => $period,
            'year' => $year,
            'annees' => $annees,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'periodLabel' => $periodLabel,
            'prevStartDate' => $prevStartDate,
            'prevEndDate' => $prevEndDate,
            'prevLabel' => $prevLabel,
            'isCustom' => false,
            'customFrom' => $startDate->toDateString(),
            'customTo' => $endDate->toDateString(),
        ];
    }

    /**
     * Extraction du numéro de mois, compatible PostgreSQL et SQLite.
     */
    private function extractionMois(string $colonne): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', {$colonne}) AS INTEGER)"
            : "EXTRACT(MONTH FROM {$colonne})";
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function intervalle(string $period, int $year): array
    {
        if ($period === 'year') {
            $debut = Carbon::create($year, 1, 1)->startOfYear();

            return [
                $debut,
                $year < Carbon::now()->year ? $debut->copy()->endOfYear() : Carbon::now()->endOfDay(),
            ];
        }

        $debut = match ($period) {
            'today' => Carbon::today(),
            'week' => Carbon::now()->startOfWeek(),
            default => Carbon::now()->startOfMonth(),
        };

        return [$debut, Carbon::now()->endOfDay()];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function previousInterval(string $period, int $year, Carbon $start, Carbon $end): array
    {
        if ($period === 'year') {
            $prevYear = $year - 1;
            $prevStart = Carbon::create($prevYear, 1, 1)->startOfYear();
            $prevEnd = $year < Carbon::now()->year
                ? $prevStart->copy()->endOfYear()
                : $end->copy()->subYear();

            return [$prevStart, $prevEnd, "l'année {$prevYear}"];
        }

        $elapsed = $start->diffInSeconds($end);

        return match ($period) {
            'today' => [
                $start->copy()->subDay(),
                $end->copy()->subDay(),
                'hier',
            ],
            'week' => [
                $start->copy()->subWeek(),
                $start->copy()->subWeek()->addSeconds($elapsed),
                'semaine précédente',
            ],
            default => [
                $start->copy()->subMonthNoOverflow(),
                $start->copy()->subMonthNoOverflow()->addSeconds($elapsed),
                'mois précédent',
            ],
        };
    }

    /**
     * @return array<int, int>
     */
    public function anneesDisponibles(): array
    {
        $premiers = array_filter([
            Payment::serviceSettlements()->where('status', 'completed')->min('paid_at'),
            RestaurantCustomerOrder::where('payment_status', 'paid')->min('paid_at'),
            ShopOrder::where('payment_status', 'paid')->min('paid_at'),
            RestaurantBanquetPayment::min('paid_at'),
            Booking::min('created_at'),
        ]);

        $depart = $premiers
            ? min(array_map(fn ($date) => Carbon::parse($date)->year, $premiers))
            : Carbon::now()->year;

        return range(Carbon::now()->year, min($depart, Carbon::now()->year));
    }

    /**
     * @param  array<int, int>  $annees
     */
    private function anneeChoisie(Request $request, array $annees): int
    {
        $year = (int) $request->query('year', Carbon::now()->year);

        return in_array($year, $annees, true) ? $year : Carbon::now()->year;
    }

    private function libellePeriode(string $period, int $year): string
    {
        if ($period === 'year') {
            return $year === Carbon::now()->year ? 'cette année' : "l'année {$year}";
        }

        return match ($period) {
            'today' => "aujourd'hui",
            'week' => 'cette semaine',
            default => 'ce mois',
        };
    }

    public function deltaPct(int|float $current, int|float $previous): ?float
    {
        if ($previous <= 0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    // ── 1. Vue d'ensemble ───────────────────────────────────────────────────

    public function overview(
        string $period,
        int $year,
        Carbon $startDate,
        Carbon $endDate,
        Carbon $prevStartDate,
        Carbon $prevEndDate
    ): array {
        $current = $this->revenuesForRange($startDate, $endDate);
        $previous = $this->revenuesForRange($prevStartDate, $prevEndDate);

        $bookingsCount = Booking::whereBetween('created_at', [$startDate, $endDate])->count();
        $prevBookingsCount = Booking::whereBetween('created_at', [$prevStartDate, $prevEndDate])->count();

        // Taux d'occupation & RevPAR en temps réel sur la période
        $occCurrent = $this->occupancySummary($startDate, $endDate, $current['hotel'], $current['total']);
        $occPrevious = $this->occupancySummary($prevStartDate, $prevEndDate, $previous['hotel'], $previous['total']);

        // Séries graphiques (compatibilité stricte avec AnalyticsYearFilterTest)
        $series = $this->revenueSeries($period, $year, $startDate, $endDate);
        $prevSeries = $this->previousTotalSeries($period, $prevStartDate, $prevEndDate, count($series['chartLabels']));

        return [
            'hotelRevenue' => $current['hotel'],
            'restaurantRevenue' => $current['restaurant'],
            'shopRevenue' => $current['shop'],
            'banquetRevenue' => $current['banquet'],
            'receptionServicesRevenue' => $current['reception_services'],
            'totalRevenue' => $current['total'],
            'prevTotalRevenue' => $previous['total'],
            'deltas' => [
                'total' => $this->deltaPct($current['total'], $previous['total']),
                'hotel' => $this->deltaPct($current['hotel'], $previous['hotel']),
                'restaurant' => $this->deltaPct($current['restaurant'], $previous['restaurant']),
                'shop' => $this->deltaPct($current['shop'], $previous['shop']),
                'banquet' => $this->deltaPct($current['banquet'], $previous['banquet']),
                'bookings' => $this->deltaPct($bookingsCount, $prevBookingsCount),
                'occupancy' => ($occCurrent['rate'] !== null && $occPrevious['rate'] !== null)
                    ? round($occCurrent['rate'] - $occPrevious['rate'], 1)
                    : null,
                'revpar' => $this->deltaPct($occCurrent['revpar'] ?? 0, $occPrevious['revpar'] ?? 0),
            ],
            'bookingsCount' => $bookingsCount,
            'prevBookingsCount' => $prevBookingsCount,
            'occupancySummary' => $occCurrent,
            'chartLabels' => $series['chartLabels'],
            'chartHotel' => $series['chartHotel'],
            'chartRestaurant' => $series['chartRestaurant'],
            'chartShop' => $series['chartShop'],
            'chartBanquet' => $series['chartBanquet'],
            'chartPrevTotal' => $prevSeries,
        ];
    }

    /**
     * Revenus encaissés par pôle (en centimes).
     * Note : les ventes directes réception créent déjà un Payment lié, donc
     * `reception_services` est retourné à titre informatif sans l'additionner
     * une seconde fois au CA Global.
     *
     * @return array{hotel: int, restaurant: int, shop: int, banquet: int, reception_services: int, total: int}
     */
    public function revenuesForRange(CarbonInterface $start, CarbonInterface $end): array
    {
        $hotel = (int) Payment::serviceSettlements()
            ->where('status', 'completed')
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

    private function revenueSeries(string $period, int $year, Carbon $startDate, Carbon $endDate): array
    {
        $chartLabels = [];
        $chartHotel = [];
        $chartRestaurant = [];
        $chartShop = [];
        $chartBanquet = [];

        $daysSpan = (int) $startDate->copy()->startOfDay()->diffInDays($endDate->copy()->startOfDay()) + 1;

        if ($period === 'year') {
            $mois = $this->extractionMois('paid_at');

            $monthlyHotel = $this->monthlyMap(
                Payment::serviceSettlements()->where('status', 'completed'),
                'paid_at',
                'amount',
                $mois,
                $startDate,
                $endDate
            );
            $monthlyResto = $this->monthlyMap(
                RestaurantCustomerOrder::where('payment_status', 'paid'),
                'paid_at',
                'amount_paid',
                $mois,
                $startDate,
                $endDate
            );
            $monthlyShop = $this->monthlyMap(
                ShopOrder::where('payment_status', 'paid'),
                'paid_at',
                'total_amount',
                $mois,
                $startDate,
                $endDate
            );
            $monthlyBanquet = $this->monthlyMap(
                RestaurantBanquetPayment::query(),
                'paid_at',
                'amount',
                $mois,
                $startDate,
                $endDate
            );

            $dernierMois = $year < Carbon::now()->year ? 12 : Carbon::now()->month;

            for ($i = 1; $i <= $dernierMois; $i++) {
                $chartLabels[] = Carbon::create()->month($i)->locale('fr')->shortMonthName;
                $chartHotel[] = ($monthlyHotel[$i] ?? 0) / 100;
                $chartRestaurant[] = ($monthlyResto[$i] ?? 0) / 100;
                $chartShop[] = ($monthlyShop[$i] ?? 0) / 100;
                $chartBanquet[] = ($monthlyBanquet[$i] ?? 0) / 100;
            }
        } elseif ($daysSpan > 92) {
            // Plage personnalisée longue : regroupement mensuel (mois/année)
            $dailyHotel = $this->dailyMap(Payment::serviceSettlements()->where('status', 'completed'), 'paid_at', 'amount', $startDate, $endDate);
            $dailyResto = $this->dailyMap(RestaurantCustomerOrder::where('payment_status', 'paid'), 'paid_at', 'amount_paid', $startDate, $endDate);
            $dailyShop = $this->dailyMap(ShopOrder::where('payment_status', 'paid'), 'paid_at', 'total_amount', $startDate, $endDate);
            $dailyBanquet = $this->dailyMap(RestaurantBanquetPayment::query(), 'paid_at', 'amount', $startDate, $endDate);

            $buckets = [];
            $cursor = $startDate->copy()->startOfDay();
            while ($cursor->lte($endDate)) {
                $ym = $cursor->format('Y-m');
                $day = $cursor->format('Y-m-d');
                $buckets[$ym] ??= [
                    'label' => $cursor->locale('fr')->isoFormat('MMM YY'),
                    'hotel' => 0,
                    'resto' => 0,
                    'shop' => 0,
                    'banquet' => 0,
                ];
                $buckets[$ym]['hotel'] += $dailyHotel[$day] ?? 0;
                $buckets[$ym]['resto'] += $dailyResto[$day] ?? 0;
                $buckets[$ym]['shop'] += $dailyShop[$day] ?? 0;
                $buckets[$ym]['banquet'] += $dailyBanquet[$day] ?? 0;
                $cursor->addDay();
            }

            foreach ($buckets as $b) {
                $chartLabels[] = $b['label'];
                $chartHotel[] = $b['hotel'] / 100;
                $chartRestaurant[] = $b['resto'] / 100;
                $chartShop[] = $b['shop'] / 100;
                $chartBanquet[] = $b['banquet'] / 100;
            }
        } else {
            $dailyHotel = $this->dailyMap(Payment::serviceSettlements()->where('status', 'completed'), 'paid_at', 'amount', $startDate, $endDate);
            $dailyResto = $this->dailyMap(RestaurantCustomerOrder::where('payment_status', 'paid'), 'paid_at', 'amount_paid', $startDate, $endDate);
            $dailyShop = $this->dailyMap(ShopOrder::where('payment_status', 'paid'), 'paid_at', 'total_amount', $startDate, $endDate);
            $dailyBanquet = $this->dailyMap(RestaurantBanquetPayment::query(), 'paid_at', 'amount', $startDate, $endDate);

            $cursor = $startDate->copy()->startOfDay();
            while ($cursor <= $endDate) {
                $dateStr = $cursor->format('Y-m-d');
                $chartLabels[] = $cursor->format('d/m');
                $chartHotel[] = ($dailyHotel[$dateStr] ?? 0) / 100;
                $chartRestaurant[] = ($dailyResto[$dateStr] ?? 0) / 100;
                $chartShop[] = ($dailyShop[$dateStr] ?? 0) / 100;
                $chartBanquet[] = ($dailyBanquet[$dateStr] ?? 0) / 100;
                $cursor->addDay();
            }
        }

        return compact('chartLabels', 'chartHotel', 'chartRestaurant', 'chartShop', 'chartBanquet');
    }

    /**
     * Série totale de la période précédente alignée sur le nombre de points du graphe.
     *
     * @return array<int, float>
     */
    private function previousTotalSeries(string $period, Carbon $prevStart, Carbon $prevEnd, int $pointsCount): array
    {
        if ($pointsCount <= 0) {
            return [];
        }

        if ($period === 'year') {
            $mois = $this->extractionMois('paid_at');
            $mHotel = $this->monthlyMap(Payment::serviceSettlements()->where('status', 'completed'), 'paid_at', 'amount', $mois, $prevStart, $prevEnd);
            $mResto = $this->monthlyMap(RestaurantCustomerOrder::where('payment_status', 'paid'), 'paid_at', 'amount_paid', $mois, $prevStart, $prevEnd);
            $mShop = $this->monthlyMap(ShopOrder::where('payment_status', 'paid'), 'paid_at', 'total_amount', $mois, $prevStart, $prevEnd);
            $mBanquet = $this->monthlyMap(RestaurantBanquetPayment::query(), 'paid_at', 'amount', $mois, $prevStart, $prevEnd);

            $out = [];
            for ($i = 1; $i <= $pointsCount; $i++) {
                $sum = ($mHotel[$i] ?? 0) + ($mResto[$i] ?? 0) + ($mShop[$i] ?? 0) + ($mBanquet[$i] ?? 0);
                $out[] = $sum / 100;
            }

            return $out;
        }

        $dHotel = $this->dailyMap(Payment::serviceSettlements()->where('status', 'completed'), 'paid_at', 'amount', $prevStart, $prevEnd);
        $dResto = $this->dailyMap(RestaurantCustomerOrder::where('payment_status', 'paid'), 'paid_at', 'amount_paid', $prevStart, $prevEnd);
        $dShop = $this->dailyMap(ShopOrder::where('payment_status', 'paid'), 'paid_at', 'total_amount', $prevStart, $prevEnd);
        $dBanquet = $this->dailyMap(RestaurantBanquetPayment::query(), 'paid_at', 'amount', $prevStart, $prevEnd);

        $daysSpan = (int) $prevStart->copy()->startOfDay()->diffInDays($prevEnd->copy()->startOfDay()) + 1;
        if ($daysSpan > 92) {
            $buckets = [];
            $cursor = $prevStart->copy()->startOfDay();
            while ($cursor->lte($prevEnd)) {
                $ym = $cursor->format('Y-m');
                $day = $cursor->format('Y-m-d');
                $buckets[$ym] = ($buckets[$ym] ?? 0) + ($dHotel[$day] ?? 0) + ($dResto[$day] ?? 0) + ($dShop[$day] ?? 0) + ($dBanquet[$day] ?? 0);
                $cursor->addDay();
            }

            return array_slice(array_map(fn ($v) => $v / 100, array_values($buckets)), 0, $pointsCount);
        }

        $out = [];
        $cursor = $prevStart->copy()->startOfDay();
        for ($i = 0; $i < $pointsCount; $i++) {
            $key = $cursor->format('Y-m-d');
            $out[] = (($dHotel[$key] ?? 0) + ($dResto[$key] ?? 0) + ($dShop[$key] ?? 0) + ($dBanquet[$key] ?? 0)) / 100;
            $cursor->addDay();
        }

        return $out;
    }

    /**
     * @return array<int, int>
     */
    private function monthlyMap($query, string $dateCol, string $amountCol, string $moisExpr, Carbon $start, Carbon $end): array
    {
        return $query
            ->whereBetween($dateCol, [$start, $end])
            ->selectRaw("{$moisExpr} as month, SUM({$amountCol}) as total")
            ->groupByRaw($moisExpr)
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->month => (int) $r->total])
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function dailyMap($query, string $dateCol, string $amountCol, Carbon $start, Carbon $end): array
    {
        return $query
            ->whereBetween($dateCol, [$start, $end])
            ->selectRaw("DATE({$dateCol}) as date, SUM({$amountCol}) as total")
            ->groupByRaw("DATE({$dateCol})")
            ->get()
            ->mapWithKeys(fn ($r) => [(string) $r->date => (int) $r->total])
            ->all();
    }

    // ── 2. Hébergement & Occupation ─────────────────────────────────────────

    private function occupancySummary(Carbon $start, Carbon $end, int $hotelRevenue, int $totalRevenue): array
    {
        $sellableRooms = Room::query()->sellable()->count();
        $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
        $availableNights = $sellableRooms * $days;

        $debut = $start->copy()->startOfDay();
        $fin = $end->copy()->startOfDay()->addDay();

        $soldNights = (int) Booking::query()
            ->whereNotIn('status', self::NON_OCCUPYING_STATUSES)
            ->where('check_in', '<', $fin)
            ->where('check_out', '>', $debut)
            ->get(['id', 'check_in', 'check_out'])
            ->sum(function (Booking $b) use ($debut, $fin) {
                $arr = $b->check_in->copy()->startOfDay()->max($debut);
                $dep = $b->check_out->copy()->startOfDay()->min($fin);

                return max(0, (int) $arr->diffInDays($dep));
            });

        return [
            'sellable_rooms' => $sellableRooms,
            'days' => $days,
            'available_nights' => $availableNights,
            'sold_nights' => $soldNights,
            'rate' => $availableNights > 0 ? round($soldNights * 100 / $availableNights, 1) : null,
            'adr' => $soldNights > 0 ? intdiv($hotelRevenue, $soldNights) : null,
            'revpar' => $availableNights > 0 ? intdiv($hotelRevenue, $availableNights) : null,
            'trevpar' => $availableNights > 0 ? intdiv($totalRevenue, $availableNights) : null,
        ];
    }

    public function occupancy(Carbon $start, Carbon $end, Carbon $prevStart, Carbon $prevEnd): array
    {
        $revenues = $this->revenuesForRange($start, $end);
        $prevRevenues = $this->revenuesForRange($prevStart, $prevEnd);

        $summary = $this->occupancySummary($start, $end, $revenues['hotel'], $revenues['total']);
        $prevSummary = $this->occupancySummary($prevStart, $prevEnd, $prevRevenues['hotel'], $prevRevenues['total']);

        $debut = $start->copy()->startOfDay();
        $fin = $end->copy()->startOfDay()->addDay();

        // Séjours occupant une nuit sur la période
        $overlappingBookings = Booking::query()
            ->with(['room.roomType'])
            ->whereNotIn('status', self::NON_OCCUPYING_STATUSES)
            ->where('check_in', '<', $fin)
            ->where('check_out', '>', $debut)
            ->get();

        // Ventilation par type de chambre + par jour de la semaine
        $roomTypes = RoomType::query()
            ->withCount(['rooms as sellable_rooms_count' => fn ($q) => $q->sellable()])
            ->orderBy('name')
            ->get();

        $typeStats = [];
        foreach ($roomTypes as $rt) {
            $typeStats[$rt->id] = [
                'id' => $rt->id,
                'name' => $rt->name,
                'code' => $rt->code,
                'rooms_count' => (int) $rt->sellable_rooms_count,
                'available_nights' => (int) $rt->sellable_rooms_count * $summary['days'],
                'sold_nights' => 0,
                'room_revenue' => 0,
            ];
        }

        // Comptage du nombre d'occurrences de chaque jour de semaine (1..7) dans l'intervalle
        $weekdayOccurrences = array_fill(1, 7, 0);
        $cursor = $debut->copy();
        while ($cursor->lt($fin)) {
            $weekdayOccurrences[$cursor->dayOfWeekIso]++;
            $cursor->addDay();
        }

        $weekdaySold = array_fill(1, 7, 0);

        $complimentaryCount = 0;
        $complimentaryNights = 0;
        $complimentaryShortfall = 0;

        foreach ($overlappingBookings as $booking) {
            $arr = $booking->check_in->copy()->startOfDay()->max($debut);
            $dep = $booking->check_out->copy()->startOfDay()->min($fin);
            $nights = max(0, (int) $arr->diffInDays($dep));
            if ($nights === 0) {
                continue;
            }

            $totalNights = max(1, (int) ($booking->total_nights ?: $booking->check_in->diffInDays($booking->check_out)));
            $prorata = $nights / $totalNights;
            $roomRev = (int) round(((int) ($booking->total_room_amount ?: ($booking->price_per_night * $totalNights))) * $prorata);

            if ($booking->is_complimentary) {
                $complimentaryCount++;
                $complimentaryNights += $nights;
                $complimentaryShortfall += (int) round(((int) $booking->complimentary_value) * $prorata);
            }

            $rtId = $booking->room?->room_type_id;
            if ($rtId && isset($typeStats[$rtId])) {
                $typeStats[$rtId]['sold_nights'] += $nights;
                $typeStats[$rtId]['room_revenue'] += $roomRev;
            }

            $nightCursor = $arr->copy();
            while ($nightCursor->lt($dep)) {
                $weekdaySold[$nightCursor->dayOfWeekIso]++;
                $nightCursor->addDay();
            }
        }

        $byRoomType = collect($typeStats)->map(function (array $row) {
            $avail = $row['available_nights'];
            $sold = $row['sold_nights'];

            return [
                'id' => $row['id'],
                'name' => $row['name'],
                'code' => $row['code'],
                'rooms_count' => $row['rooms_count'],
                'available_nights' => $avail,
                'sold_nights' => $sold,
                'occupancy_rate' => $avail > 0 ? round($sold * 100 / $avail, 1) : 0.0,
                'revenue' => $row['room_revenue'],
                'adr' => $sold > 0 ? intdiv($row['room_revenue'], $sold) : null,
            ];
        })->sortByDesc('sold_nights')->values()->all();

        $sellableRooms = $summary['sellable_rooms'];
        $byWeekday = [];
        for ($iso = 1; $iso <= 7; $iso++) {
            $avail = $sellableRooms * $weekdayOccurrences[$iso];
            $sold = $weekdaySold[$iso];
            $byWeekday[] = [
                'day_iso' => $iso,
                'label' => self::WEEKDAY_LABELS[$iso],
                'sold_nights' => $sold,
                'available' => $avail,
                'occupancy_rate' => $avail > 0 ? round($sold * 100 / $avail, 1) : 0.0,
            ];
        }

        // DMS (Durée moyenne de séjour)
        $avgStay = $overlappingBookings->isNotEmpty()
            ? round((float) $overlappingBookings->avg(fn (Booking $b) => max(1, (int) ($b->total_nights ?: $b->check_in->diffInDays($b->check_out)))), 1)
            : 0.0;

        // Annulations & No-shows sur la période
        $createdInPeriod = Booking::whereBetween('created_at', [$start, $end])->count();
        $cancelledCount = Booking::where('status', BookingStatus::CANCELLED->value)
            ->whereBetween('updated_at', [$start, $end])
            ->count();
        $noShowCount = Booking::where('status', BookingStatus::NO_SHOW->value)
            ->whereBetween('check_in', [$start, $end])
            ->count();

        // On rapporte au portefeuille pertinent : séjours actifs + annulations + no-shows
        $denominator = max($overlappingBookings->count() + $cancelledCount + $noShowCount, $createdInPeriod);
        $cancelRate = $denominator > 0 ? round($cancelledCount * 100 / $denominator, 1) : 0.0;
        $noShowRate = $denominator > 0 ? round($noShowCount * 100 / $denominator, 1) : 0.0;

        $penaltiesAmount = (int) BookingCancellation::whereBetween('cancelled_at', [$start, $end])
            ->where('penalty_waived', false)
            ->sum('penalty_amount');

        // Prévisions J+30 et J+90 à partir d'aujourd'hui
        $forecast = [
            'next_30' => $this->forwardOccupancy(30, $sellableRooms),
            'next_90' => $this->forwardOccupancy(90, $sellableRooms),
        ];

        return [
            'summary' => $summary,
            'prevSummary' => $prevSummary,
            'deltas' => [
                'occupancy' => ($summary['rate'] !== null && $prevSummary['rate'] !== null)
                    ? round($summary['rate'] - $prevSummary['rate'], 1)
                    : null,
                'adr' => $this->deltaPct($summary['adr'] ?? 0, $prevSummary['adr'] ?? 0),
                'revpar' => $this->deltaPct($summary['revpar'] ?? 0, $prevSummary['revpar'] ?? 0),
                'trevpar' => $this->deltaPct($summary['trevpar'] ?? 0, $prevSummary['trevpar'] ?? 0),
            ],
            'avg_stay' => $avgStay,
            'stays_count' => $overlappingBookings->count(),
            'cancellations' => [
                'cancelled_count' => $cancelledCount,
                'cancelled_rate' => $cancelRate,
                'no_show_count' => $noShowCount,
                'no_show_rate' => $noShowRate,
                'penalties' => $penaltiesAmount,
            ],
            'complimentary' => [
                'count' => $complimentaryCount,
                'nights' => $complimentaryNights,
                'shortfall' => $complimentaryShortfall,
            ],
            'byRoomType' => $byRoomType,
            'byWeekday' => $byWeekday,
            'forecast' => $forecast,
        ];
    }

    private function forwardOccupancy(int $days, int $sellableRooms): array
    {
        $debut = Carbon::today()->startOfDay();
        $fin = $debut->copy()->addDays($days);

        $available = $sellableRooms * $days;

        $bookings = Booking::query()
            ->whereIn('status', [BookingStatus::CONFIRMED->value, BookingStatus::CHECKED_IN->value])
            ->where('check_in', '<', $fin)
            ->where('check_out', '>', $debut)
            ->get(['id', 'check_in', 'check_out', 'total_nights', 'total_room_amount', 'price_per_night']);

        $confirmedNights = 0;
        $expectedRevenue = 0;

        foreach ($bookings as $b) {
            $arr = $b->check_in->copy()->startOfDay()->max($debut);
            $dep = $b->check_out->copy()->startOfDay()->min($fin);
            $nights = max(0, (int) $arr->diffInDays($dep));
            if ($nights === 0) {
                continue;
            }
            $confirmedNights += $nights;
            $totalNights = max(1, (int) ($b->total_nights ?: $b->check_in->diffInDays($b->check_out)));
            $baseRoomAmount = (int) ($b->total_room_amount ?: ($b->price_per_night * $totalNights));
            $expectedRevenue += (int) round($baseRoomAmount * ($nights / $totalNights));
        }

        return [
            'days' => $days,
            'from' => $debut->format('d/m/Y'),
            'to' => $fin->copy()->subDay()->format('d/m/Y'),
            'available_nights' => $available,
            'confirmed_nights' => $confirmedNights,
            'occupancy_rate' => $available > 0 ? round($confirmedNights * 100 / $available, 1) : 0.0,
            'expected_revenue' => $expectedRevenue,
        ];
    }

    // ── 3. Clientèle & Provenance ───────────────────────────────────────────

    public function clients(Carbon $start, Carbon $end): array
    {
        // Réservations dont le check-in tombe dans la période (ou actives sur la période)
        $debut = $start->copy()->startOfDay();
        $fin = $end->copy()->startOfDay()->addDay();

        $periodBookings = Booking::query()
            ->with(['customer', 'partnerOrganization', 'groupBooking', 'guests'])
            ->whereNotIn('status', self::NON_OCCUPYING_STATUSES)
            ->where('check_in', '<', $fin)
            ->where('check_out', '>', $debut)
            ->get();

        // Encaissements complétés sur la période par client (hébergement via booking ou direct POS/boutique)
        $paymentsByCustomer = Payment::query()
            ->where('payments.status', 'completed')
            ->whereBetween('payments.paid_at', [$start, $end])
            ->leftJoin('bookings', 'payments.booking_id', '=', 'bookings.id')
            ->selectRaw('COALESCE(payments.customer_id, bookings.customer_id) as cid, SUM(payments.amount) as revenue')
            ->groupByRaw('COALESCE(payments.customer_id, bookings.customer_id)')
            ->pluck('revenue', 'cid');

        // Commandes resto/boutique rattachées à un client (direct ou via sa réservation)
        $restoByCustomer = RestaurantCustomerOrder::query()
            ->leftJoin('bookings', 'restaurant_customer_orders.booking_id', '=', 'bookings.id')
            ->where('restaurant_customer_orders.payment_status', 'paid')
            ->whereBetween('restaurant_customer_orders.paid_at', [$start, $end])
            ->whereNotNull('bookings.customer_id')
            ->selectRaw('bookings.customer_id as cid, SUM(restaurant_customer_orders.amount_paid) as revenue')
            ->groupBy('bookings.customer_id')
            ->pluck('revenue', 'cid');

        $shopByCustomer = ShopOrder::query()
            ->leftJoin('bookings', 'shop_orders.booking_id', '=', 'bookings.id')
            ->where('shop_orders.payment_status', 'paid')
            ->whereBetween('shop_orders.paid_at', [$start, $end])
            ->whereRaw('COALESCE(shop_orders.customer_id, bookings.customer_id) IS NOT NULL')
            ->selectRaw('COALESCE(shop_orders.customer_id, bookings.customer_id) as cid, SUM(shop_orders.total_amount) as revenue')
            ->groupByRaw('COALESCE(shop_orders.customer_id, bookings.customer_id)')
            ->pluck('revenue', 'cid');

        $customerIds = $periodBookings->pluck('customer_id')->filter()->unique()->values()->all();

        // Historique global des clients concernés jusqu'à la fin de période pour distinguer récurrents vs nouveaux
        $lifetimeCounts = empty($customerIds)
            ? collect()
            : Booking::query()
                ->whereIn('customer_id', $customerIds)
                ->whereNotIn('status', self::NON_OCCUPYING_STATUSES)
                ->where('check_in', '<=', $end)
                ->selectRaw('customer_id, COUNT(*) as stays, MIN(check_in) as first_stay')
                ->groupBy('customer_id')
                ->get()
                ->keyBy('customer_id');

        // Agrégation clients, segments et provenance
        $clientRows = [];
        $segments = [
            'individual' => ['label' => 'Individuels', 'stays' => 0, 'nights' => 0, 'revenue' => 0],
            'partner' => ['label' => 'Entreprises & Conventions', 'stays' => 0, 'nights' => 0, 'revenue' => 0],
            'group' => ['label' => 'Groupes & Séminaires', 'stays' => 0, 'nights' => 0, 'revenue' => 0],
        ];
        $partnersAgg = [];

        $geoAgg = [];
        $unknownGeoCount = 0;
        $seenCustomerGeo = [];

        foreach ($periodBookings as $booking) {
            $arr = $booking->check_in->copy()->startOfDay()->max($debut);
            $dep = $booking->check_out->copy()->startOfDay()->min($fin);
            $nights = max(0, (int) $arr->diffInDays($dep));

            $bookingRevenue = (int) ($booking->paid_amount ?: $booking->total_amount ?: 0);

            // Segmentation sans chevauchement : Groupe > Entreprise partenaire > Individuel
            if ($booking->group_booking_id !== null) {
                $segKey = 'group';
            } elseif ($booking->partner_organization_id !== null) {
                $segKey = 'partner';
                $pId = $booking->partner_organization_id;
                $partnersAgg[$pId] ??= [
                    'id' => $pId,
                    'name' => $booking->partnerOrganization?->name ?? 'Partenaire #'.$pId,
                    'type' => $booking->partnerOrganization?->type ?? 'entreprise',
                    'stays' => 0,
                    'nights' => 0,
                    'revenue' => 0,
                ];
                $partnersAgg[$pId]['stays']++;
                $partnersAgg[$pId]['nights'] += $nights;
                $partnersAgg[$pId]['revenue'] += $bookingRevenue;
            } else {
                $segKey = 'individual';
            }

            $segments[$segKey]['stays']++;
            $segments[$segKey]['nights'] += $nights;
            $segments[$segKey]['revenue'] += $bookingRevenue;

            // Client agrégé
            $customer = $booking->customer;
            if ($customer) {
                $cid = $customer->id;
                if (! isset($clientRows[$cid])) {
                    $lifeCount = (int) ($lifetimeCounts[$cid]->stays ?? 1);
                    $isRecurring = $lifeCount >= 2;
                    $periodRev = (int) ($paymentsByCustomer[$cid] ?? 0)
                        + (int) ($restoByCustomer[$cid] ?? 0)
                        + (int) ($shopByCustomer[$cid] ?? 0);

                    $geoResolved = $this->resolveOriginLabel($customer->country, $customer->nationality);

                    $clientRows[$cid] = [
                        'id' => $cid,
                        'name' => trim($customer->first_name.' '.$customer->last_name) ?: 'Client #'.$cid,
                        'email' => $customer->email,
                        'phone' => $customer->phone,
                        'is_vip' => (bool) $customer->is_vip,
                        'is_recurring' => $isRecurring,
                        'lifetime_stays' => $lifeCount,
                        'stays' => 0,
                        'nights' => 0,
                        'revenue' => $periodRev,
                        'booked_value' => 0,
                        'origin' => $geoResolved['label'] ?? 'Non renseigné',
                        'partner_name' => $booking->partnerOrganization?->name,
                    ];
                }

                $clientRows[$cid]['stays']++;
                $clientRows[$cid]['nights'] += $nights;
                $clientRows[$cid]['booked_value'] += $bookingRevenue;

                if (! isset($seenCustomerGeo[$cid])) {
                    $seenCustomerGeo[$cid] = true;
                    $guestFallback = $booking->guests->first(fn (Guest $g) => ! empty($g->nationality))?->nationality;
                    $origin = $this->resolveOriginLabel($customer->country, $customer->nationality, $guestFallback);
                    $revForGeo = max($clientRows[$cid]['revenue'], $clientRows[$cid]['booked_value']);

                    if ($origin === null) {
                        $unknownGeoCount++;
                    } else {
                        $key = $origin['key'];
                        $geoAgg[$key] ??= [
                            'code' => $origin['code'],
                            'label' => $origin['label'],
                            'continent' => $origin['continent'],
                            'customers' => 0,
                            'stays' => 0,
                            'nights' => 0,
                            'revenue' => 0,
                        ];
                        $geoAgg[$key]['customers']++;
                        $geoAgg[$key]['revenue'] += $revForGeo;
                    }
                }

                // Compléter séjours / nuitées sur le pays du client
                $guestFallback = $booking->guests->first(fn (Guest $g) => ! empty($g->nationality))?->nationality;
                $origin = $this->resolveOriginLabel($customer->country, $customer->nationality, $guestFallback);
                if ($origin !== null && isset($geoAgg[$origin['key']])) {
                    $geoAgg[$origin['key']]['stays']++;
                    $geoAgg[$origin['key']]['nights'] += $nights;
                }
            }
        }

        // Si un client a eu un revenu direct sans séjour actif, s'assurer que le CA affiché inclut au moins booked_value si payment non rattaché
        $clientsCollection = collect($clientRows)->map(function (array $row) {
            $effectiveRevenue = $row['revenue'] > 0 ? $row['revenue'] : $row['booked_value'];

            return array_merge($row, [
                'revenue' => $effectiveRevenue,
                'avg_spend_per_stay' => $row['stays'] > 0 ? intdiv($effectiveRevenue, $row['stays']) : $effectiveRevenue,
            ]);
        });

        $activeCustomersCount = $clientsCollection->count();
        $recurringCustomersCount = $clientsCollection->where('is_recurring', true)->count();
        $newCustomersCount = $activeCustomersCount - $recurringCustomersCount;
        $recurringStays = (int) $clientsCollection->where('is_recurring', true)->sum('stays');
        $totalStays = (int) $clientsCollection->sum('stays');
        $totalClientRev = (int) $clientsCollection->sum('revenue');
        $recurringRev = (int) $clientsCollection->where('is_recurring', true)->sum('revenue');

        $topByRevenue = $clientsCollection->sortByDesc('revenue')->take(15)->values()->all();
        $topByNights = $clientsCollection->sortByDesc('nights')->take(15)->values()->all();

        $segmentsOut = collect($segments)->map(function (array $s, string $key) use ($totalStays) {
            return [
                'key' => $key,
                'label' => $s['label'],
                'stays' => $s['stays'],
                'nights' => $s['nights'],
                'revenue' => $s['revenue'],
                'share' => $totalStays > 0 ? round($s['stays'] * 100 / $totalStays, 1) : 0.0,
            ];
        })->values()->all();

        $topPartners = collect($partnersAgg)->sortByDesc('revenue')->take(10)->values()->all();

        $topCountries = collect($geoAgg)
            ->sortByDesc(fn ($g) => [$g['customers'], $g['nights'], $g['revenue']])
            ->values()
            ->all();

        // Fiches Guests check-in sur la période (police du tourisme) pour croisement nationalités
        $guestNationalities = Guest::query()
            ->whereHas('booking', fn ($q) => $q
                ->whereNotIn('status', self::NON_OCCUPYING_STATUSES)
                ->where('check_in', '<', $fin)
                ->where('check_out', '>', $debut))
            ->whereNotNull('nationality')
            ->where('nationality', '!=', '')
            ->pluck('nationality')
            ->map(fn ($n) => $this->resolveOriginLabel(null, $n))
            ->filter()
            ->groupBy('key')
            ->map(fn (Collection $items) => [
                'label' => $items->first()['label'],
                'count' => $items->count(),
            ])
            ->sortByDesc('count')
            ->take(10)
            ->values()
            ->all();

        return [
            'kpis' => [
                'active_customers' => $activeCustomersCount,
                'total_stays' => $totalStays,
                'new_customers' => $newCustomersCount,
                'recurring_customers' => $recurringCustomersCount,
                'retention_rate' => $activeCustomersCount > 0 ? round($recurringCustomersCount * 100 / $activeCustomersCount, 1) : 0.0,
                'recurring_stays_share' => $totalStays > 0 ? round($recurringStays * 100 / $totalStays, 1) : 0.0,
                'recurring_revenue_share' => $totalClientRev > 0 ? round($recurringRev * 100 / $totalClientRev, 1) : 0.0,
            ],
            'segments' => $segmentsOut,
            'topPartners' => $topPartners,
            'topByRevenue' => $topByRevenue,
            'topByNights' => $topByNights,
            'topCountries' => $topCountries,
            'unknownGeoCount' => $unknownGeoCount,
            'guestNationalities' => $guestNationalities,
        ];
    }

    /**
     * Normalise un code pays / nationalité en croisant Customer et Guest.
     *
     * @return array{key: string, code: ?string, label: string, continent: ?string}|null
     */
    private function resolveOriginLabel(?string $country, ?string $customerNationality = null, ?string $guestNationality = null): ?array
    {
        foreach ([$country, $customerNationality, $guestNationality] as $raw) {
            if ($raw === null) {
                continue;
            }
            $clean = trim($raw);
            if ($clean === '') {
                continue;
            }

            $iso = Countries::normalize($clean);
            if ($iso !== null) {
                return [
                    'key' => 'iso:'.$iso,
                    'code' => $iso,
                    'label' => Countries::name($iso) ?? $iso,
                    'continent' => Countries::continent($iso),
                ];
            }

            // Correspondance par nom français exact dans le référentiel config/countries.php
            $needle = mb_strtolower($clean);
            foreach (Countries::all() as $code => $meta) {
                if (mb_strtolower($meta[0]) === $needle) {
                    return [
                        'key' => 'iso:'.$code,
                        'code' => $code,
                        'label' => $meta[0],
                        'continent' => $meta[1] ?? null,
                    ];
                }
            }

            // Libellé libre (ex: « Camerounaise », « Sénégalaise ») conservé proprement
            return [
                'key' => 'raw:'.$needle,
                'code' => null,
                'label' => ucfirst($clean),
                'continent' => null,
            ];
        }

        return null;
    }

    // ── 4. Palmarès & Rentabilité des ventes ────────────────────────────────

    public function rankings(Carbon $start, Carbon $end): array
    {
        $restaurant = $this->restaurantRankings($start, $end);
        $shop = $this->shopRankings($start, $end);
        $packages = $this->accommodationRankings($start, $end);
        $services = $this->servicesAndBanquetsRankings($start, $end);

        // Synthèse comparative des activités
        $poles = [
            $this->poleSummaryRow('Hébergement (séjours)', $packages['total_revenue'], $packages['total_nights'], 'nuitées', $packages['total_cost']),
            $this->poleSummaryRow('Restaurant & Bar', $restaurant['total_revenue'], $restaurant['total_qty'], 'articles', $restaurant['total_cost']),
            $this->poleSummaryRow('Boutique', $shop['total_revenue'], $shop['total_qty'], 'articles', $shop['total_cost']),
            $this->poleSummaryRow('Services Réception', $services['reception_revenue'], $services['reception_qty'], 'prestations', null),
            $this->poleSummaryRow('Banquets & Événements', $services['banquets_revenue'], $services['banquets_count'], 'événements', null),
        ];

        usort($poles, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return [
            'poles' => $poles,
            'restaurant' => $restaurant,
            'shop' => $shop,
            'packages' => $packages,
            'services' => $services,
        ];
    }

    private function poleSummaryRow(string $label, int $revenue, int $volume, string $unit, ?int $cost): array
    {
        $margin = $cost !== null ? $revenue - $cost : null;
        $marginPct = ($cost !== null && $revenue > 0) ? round($margin * 100 / $revenue, 1) : null;

        return [
            'label' => $label,
            'revenue' => $revenue,
            'volume' => $volume,
            'unit' => $unit,
            'cost' => $cost,
            'margin' => $margin,
            'margin_pct' => $marginPct,
        ];
    }

    private function restaurantRankings(Carbon $start, Carbon $end): array
    {
        $rows = RestaurantCustomerOrderItem::query()
            ->join('restaurant_customer_orders', 'restaurant_customer_order_items.restaurant_customer_order_id', '=', 'restaurant_customer_orders.id')
            ->where('restaurant_customer_orders.payment_status', 'paid')
            ->whereBetween('restaurant_customer_orders.paid_at', [$start, $end])
            ->selectRaw('restaurant_customer_order_items.menu_item_id, restaurant_customer_order_items.item_name, SUM(restaurant_customer_order_items.quantity) as qty, SUM(restaurant_customer_order_items.total_price) as revenue')
            ->groupBy('restaurant_customer_order_items.menu_item_id', 'restaurant_customer_order_items.item_name')
            ->get();

        // Fiches recettes actives indexées par menu_item_id
        $recipes = RestaurantRecipe::query()
            ->dishes()
            ->active()
            ->with('lines.item')
            ->whereNotNull('restaurant_menu_item_id')
            ->get()
            ->keyBy('restaurant_menu_item_id');

        $menuItems = RestaurantMenuItem::query()
            ->whereIn('id', $rows->pluck('menu_item_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $items = $rows->map(function ($r) use ($recipes, $menuItems) {
            $qty = (int) $r->qty;
            $revenue = (int) $r->revenue;
            $recipe = $r->menu_item_id ? $recipes->get($r->menu_item_id) : null;
            $menu = $r->menu_item_id ? $menuItems->get($r->menu_item_id) : null;

            $unitCost = $recipe ? (int) round($recipe->unitCost()) : null;
            $cost = $unitCost !== null ? $unitCost * $qty : null;
            $margin = $cost !== null ? $revenue - $cost : null;

            return [
                'id' => $r->menu_item_id,
                'name' => $menu?->name ?? $r->item_name ?? 'Article',
                'type' => $menu?->type ?? 'food',
                'qty' => $qty,
                'revenue' => $revenue,
                'unit_cost' => $unitCost,
                'cost' => $cost,
                'margin' => $margin,
                'margin_pct' => ($margin !== null && $revenue > 0) ? round($margin * 100 / $revenue, 1) : null,
            ];
        })->values();

        $totalCosted = $items->filter(fn ($i) => $i['cost'] !== null);

        return [
            'top' => $items->sortByDesc('revenue')->take(10)->values()->all(),
            'flop' => $items->sortBy('revenue')->take(10)->values()->all(),
            'total_qty' => (int) $items->sum('qty'),
            'total_revenue' => (int) $items->sum('revenue'),
            'total_cost' => $totalCosted->isNotEmpty() ? (int) $totalCosted->sum('cost') : null,
            'costed_count' => $totalCosted->count(),
            'items_count' => $items->count(),
        ];
    }

    private function shopRankings(Carbon $start, Carbon $end): array
    {
        $rows = ShopOrderItem::query()
            ->join('shop_orders', 'shop_order_items.shop_order_id', '=', 'shop_orders.id')
            ->where('shop_orders.payment_status', 'paid')
            ->whereBetween('shop_orders.paid_at', [$start, $end])
            ->selectRaw('shop_order_items.shop_product_id, SUM(shop_order_items.quantity) as qty, SUM(shop_order_items.item_total) as revenue')
            ->groupBy('shop_order_items.shop_product_id')
            ->get();

        $products = ShopProduct::query()
            ->with('category')
            ->whereIn('id', $rows->pluck('shop_product_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        // Rapprochement optionnel avec l'économat (StockItem.reference == ShopProduct.sku ou nom exact)
        $stockByRef = StockItem::query()
            ->where('average_cost', '>', 0)
            ->get(['id', 'reference', 'name', 'average_cost']);
        $costByRef = $stockByRef->filter(fn ($s) => ! empty($s->reference))
            ->mapWithKeys(fn ($s) => [mb_strtolower(trim($s->reference)) => (int) $s->average_cost]);
        $costByName = $stockByRef
            ->mapWithKeys(fn ($s) => [mb_strtolower(trim($s->name)) => (int) $s->average_cost]);

        $items = $rows->map(function ($r) use ($products, $costByRef, $costByName) {
            $product = $products->get($r->shop_product_id);
            $qty = (int) $r->qty;
            $revenue = (int) $r->revenue;

            $unitCost = null;
            if ($product) {
                $skuKey = $product->sku ? mb_strtolower(trim($product->sku)) : '';
                $nameKey = mb_strtolower(trim($product->name));
                $unitCost = ($skuKey !== '' ? $costByRef->get($skuKey) : null) ?? $costByName->get($nameKey);
            }

            $cost = $unitCost !== null ? $unitCost * $qty : null;
            $margin = $cost !== null ? $revenue - $cost : null;

            return [
                'id' => $r->shop_product_id,
                'name' => $product?->name ?? 'Produit #'.$r->shop_product_id,
                'category' => $product?->category?->name ?? 'Boutique',
                'qty' => $qty,
                'revenue' => $revenue,
                'unit_cost' => $unitCost,
                'cost' => $cost,
                'margin' => $margin,
                'margin_pct' => ($margin !== null && $revenue > 0) ? round($margin * 100 / $revenue, 1) : null,
            ];
        })->values();

        $totalCosted = $items->filter(fn ($i) => $i['cost'] !== null);

        return [
            'top' => $items->sortByDesc('revenue')->take(10)->values()->all(),
            'flop' => $items->sortBy('revenue')->take(10)->values()->all(),
            'total_qty' => (int) $items->sum('qty'),
            'total_revenue' => (int) $items->sum('revenue'),
            'total_cost' => $totalCosted->isNotEmpty() ? (int) $totalCosted->sum('cost') : null,
            'costed_count' => $totalCosted->count(),
            'items_count' => $items->count(),
        ];
    }

    private function accommodationRankings(Carbon $start, Carbon $end): array
    {
        $debut = $start->copy()->startOfDay();
        $fin = $end->copy()->startOfDay()->addDay();

        $bookings = Booking::query()
            ->with(['room.roomType', 'roomPackage'])
            ->whereNotIn('status', self::NON_OCCUPYING_STATUSES)
            ->where('check_in', '<', $fin)
            ->where('check_out', '>', $debut)
            ->get();

        // Fiches de coût par type de chambre
        $roomTypes = RoomType::all();
        $costPerNightByType = [];
        foreach ($roomTypes as $rt) {
            $sheet = $this->costing->sheetFor($rt);
            if ($sheet['is_configured']) {
                $costPerNightByType[$rt->id] = (int) $sheet['total_cost'];
            }
        }

        $byPackage = [];
        $byType = [];

        $totalRevenue = 0;
        $totalNights = 0;
        $totalCost = 0;
        $hasAnyCost = false;

        foreach ($bookings as $b) {
            $arr = $b->check_in->copy()->startOfDay()->max($debut);
            $dep = $b->check_out->copy()->startOfDay()->min($fin);
            $nights = max(0, (int) $arr->diffInDays($dep));
            if ($nights === 0) {
                continue;
            }

            $fullNights = max(1, (int) ($b->total_nights ?: $b->check_in->diffInDays($b->check_out)));
            $prorata = $nights / $fullNights;
            $baseStay = (int) ($b->total_room_amount ?: ($b->price_per_night * $fullNights)) + (int) ($b->package_amount ?? 0);
            $rev = (int) round($baseStay * $prorata);

            $rtId = $b->room?->room_type_id;
            $unitCost = $rtId && isset($costPerNightByType[$rtId]) ? $costPerNightByType[$rtId] : null;
            $cost = $unitCost !== null ? $unitCost * $nights : null;

            $totalNights += $nights;
            $totalRevenue += $rev;
            if ($cost !== null) {
                $hasAnyCost = true;
                $totalCost += $cost;
            }

            $pkgId = $b->room_package_id ?? 0;
            $pkgLabel = $b->roomPackage?->name ?? 'Tarif standard (chambre seule)';
            $byPackage[$pkgId] ??= ['name' => $pkgLabel, 'stays' => 0, 'nights' => 0, 'revenue' => 0, 'cost' => 0, 'has_cost' => false];
            $byPackage[$pkgId]['stays']++;
            $byPackage[$pkgId]['nights'] += $nights;
            $byPackage[$pkgId]['revenue'] += $rev;
            if ($cost !== null) {
                $byPackage[$pkgId]['has_cost'] = true;
                $byPackage[$pkgId]['cost'] += $cost;
            }

            $typeName = $b->room?->roomType?->name ?? 'Non classé';
            $typeKey = $rtId ?? 0;
            $byType[$typeKey] ??= ['name' => $typeName, 'stays' => 0, 'nights' => 0, 'revenue' => 0, 'cost' => 0, 'has_cost' => false];
            $byType[$typeKey]['stays']++;
            $byType[$typeKey]['nights'] += $nights;
            $byType[$typeKey]['revenue'] += $rev;
            if ($cost !== null) {
                $byType[$typeKey]['has_cost'] = true;
                $byType[$typeKey]['cost'] += $cost;
            }
        }

        $format = function (array $rows) {
            return collect($rows)->map(function (array $r) {
                $cost = $r['has_cost'] ? $r['cost'] : null;
                $margin = $cost !== null ? $r['revenue'] - $cost : null;

                return [
                    'name' => $r['name'],
                    'stays' => $r['stays'],
                    'nights' => $r['nights'],
                    'revenue' => $r['revenue'],
                    'cost' => $cost,
                    'margin' => $margin,
                    'margin_pct' => ($margin !== null && $r['revenue'] > 0) ? round($margin * 100 / $r['revenue'], 1) : null,
                ];
            })->sortByDesc('revenue')->values()->all();
        };

        return [
            'by_package' => $format($byPackage),
            'by_room_type' => $format($byType),
            'total_nights' => $totalNights,
            'total_revenue' => $totalRevenue,
            'total_cost' => $hasAnyCost ? $totalCost : null,
        ];
    }

    private function servicesAndBanquetsRankings(Carbon $start, Carbon $end): array
    {
        $serviceItems = ReceptionSaleItem::query()
            ->join('reception_sales', 'reception_sale_items.reception_sale_id', '=', 'reception_sales.id')
            ->whereIn('reception_sales.payment_status', ['paid', 'charged_to_room'])
            ->whereBetween('reception_sales.created_at', [$start, $end])
            ->selectRaw('reception_sale_items.name, COALESCE(reception_sale_items.category, \'Autre\') as category, SUM(reception_sale_items.quantity) as qty, SUM(reception_sale_items.total_price) as revenue')
            ->groupBy('reception_sale_items.name', 'reception_sale_items.category')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($r) => [
                'name' => $r->name,
                'category' => $r->category,
                'qty' => (int) $r->qty,
                'revenue' => (int) $r->revenue,
            ])
            ->values()
            ->all();

        $banquets = RestaurantBanquet::query()
            ->with('space')
            ->where('status', '!=', 'canceled')
            ->whereBetween('event_date', [$start->toDateString(), $end->toDateString()])
            ->orderByDesc('total_amount')
            ->get();

        $banquetPayments = (int) RestaurantBanquetPayment::whereBetween('paid_at', [$start, $end])->sum('amount');

        return [
            'reception_items' => $serviceItems,
            'reception_qty' => (int) collect($serviceItems)->sum('qty'),
            'reception_revenue' => (int) collect($serviceItems)->sum('revenue'),
            'banquets' => $banquets->map(fn (RestaurantBanquet $b) => [
                'reference' => $b->reference,
                'title' => $b->title,
                'space' => $b->space?->name ?? 'Espace non précisé',
                'event_date' => $b->event_date?->format('d/m/Y'),
                'covers' => (int) $b->covers,
                'revenue' => (int) $b->total_amount,
                'status' => $b->status,
            ])->all(),
            'banquets_count' => $banquets->count(),
            'banquets_revenue' => $banquetPayments > 0 ? $banquetPayments : (int) $banquets->sum('total_amount'),
        ];
    }

    // ── 5. Export CSV UTF-8 BOM (Excel-ready) ───────────────────────────────

    /**
     * @return array{filename: string, headers: array<int, string>, rows: array<int, array<int, string|int|float>>}
     */
    public function exportDataset(string $dataset, string $period, int $year, Carbon $start, Carbon $end): array
    {
        $suffix = $start->format('Ymd').'-'.$end->format('Ymd');

        $payload = match ($dataset) {
            'occupancy' => $this->exportOccupancy($suffix, $start, $end),
            'clients' => $this->exportClients($suffix, $start, $end),
            'rankings' => $this->exportRankings($suffix, $start, $end),
            default => $this->exportOverview($suffix, $period, $year, $start, $end),
        };

        $payload['rows'] = array_map(
            fn (array $row) => array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $row),
            $payload['rows']
        );

        return $payload;
    }

    /** Neutralise les formules Excel/Calc (=, +, -, @, tabulation, CR) dans les chaînes CSV. */
    private function sanitizeCsvCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        if (preg_match('/^[=+\-@\t\r]/', $value) === 1 && ! is_numeric($value)) {
            return "'".$value;
        }

        return $value;
    }

    private function exportOverview(string $suffix, string $period, int $year, Carbon $start, Carbon $end): array
    {
        $revenues = $this->revenuesForRange($start, $end);
        $occ = $this->occupancySummary($start, $end, $revenues['hotel'], $revenues['total']);

        return [
            'filename' => "analytique-synthese-{$suffix}.csv",
            'headers' => ['Indicateur', 'Période', 'Valeur', 'Unité'],
            'rows' => [
                ['CA Global', $start->format('d/m/Y').' - '.$end->format('d/m/Y'), $revenues['total'] / 100, 'FCFA'],
                ['CA Hébergement', $start->format('d/m/Y').' - '.$end->format('d/m/Y'), $revenues['hotel'] / 100, 'FCFA'],
                ['CA Restaurant', $start->format('d/m/Y').' - '.$end->format('d/m/Y'), $revenues['restaurant'] / 100, 'FCFA'],
                ['CA Boutique', $start->format('d/m/Y').' - '.$end->format('d/m/Y'), $revenues['shop'] / 100, 'FCFA'],
                ['CA Banquets & Événements', $start->format('d/m/Y').' - '.$end->format('d/m/Y'), $revenues['banquet'] / 100, 'FCFA'],
                ['Taux d\'occupation', $start->format('d/m/Y').' - '.$end->format('d/m/Y'), $occ['rate'] ?? 0, '%'],
                ['ADR (Tarif moyen journalier)', $start->format('d/m/Y').' - '.$end->format('d/m/Y'), ($occ['adr'] ?? 0) / 100, 'FCFA'],
                ['RevPAR', $start->format('d/m/Y').' - '.$end->format('d/m/Y'), ($occ['revpar'] ?? 0) / 100, 'FCFA'],
            ],
        ];
    }

    private function exportOccupancy(string $suffix, Carbon $start, Carbon $end): array
    {
        $data = $this->occupancy($start, $end, $start, $end);

        $rows = [];
        foreach ($data['byRoomType'] as $rt) {
            $rows[] = [
                $rt['name'],
                $rt['rooms_count'],
                $rt['available_nights'],
                $rt['sold_nights'],
                $rt['occupancy_rate'],
                $rt['revenue'] / 100,
                $rt['adr'] !== null ? $rt['adr'] / 100 : '',
            ];
        }

        return [
            'filename' => "analytique-occupation-{$suffix}.csv",
            'headers' => ['Type de chambre', 'Chambres actives', 'Nuitées disponibles', 'Nuitées vendues', 'Taux d\'occupation (%)', 'CA Chambres (FCFA)', 'ADR (FCFA)'],
            'rows' => $rows,
        ];
    }

    private function exportClients(string $suffix, Carbon $start, Carbon $end): array
    {
        $data = $this->clients($start, $end);

        $rows = [];
        foreach ($data['topByRevenue'] as $c) {
            $rows[] = [
                $c['name'],
                $c['origin'],
                $c['is_recurring'] ? 'Récurrent' : 'Nouveau',
                $c['partner_name'] ?? 'Individuel / Autre',
                $c['stays'],
                $c['nights'],
                $c['revenue'] / 100,
                $c['avg_spend_per_stay'] / 100,
            ];
        }

        return [
            'filename' => "analytique-clients-{$suffix}.csv",
            'headers' => ['Client', 'Pays / Nationalité', 'Statut', 'Partenaire / Segment', 'Séjours', 'Nuitées', 'CA Généré (FCFA)', 'Panier moyen (FCFA)'],
            'rows' => $rows,
        ];
    }

    private function exportRankings(string $suffix, Carbon $start, Carbon $end): array
    {
        $data = $this->rankings($start, $end);

        $rows = [];
        foreach ($data['restaurant']['top'] as $item) {
            $rows[] = [
                'Restaurant & Bar',
                $item['name'],
                $item['qty'],
                $item['revenue'] / 100,
                $item['cost'] !== null ? $item['cost'] / 100 : 'Non renseigné',
                $item['margin'] !== null ? $item['margin'] / 100 : 'Non renseigné',
                $item['margin_pct'] !== null ? $item['margin_pct'].'%' : '—',
            ];
        }
        foreach ($data['shop']['top'] as $item) {
            $rows[] = [
                'Boutique',
                $item['name'],
                $item['qty'],
                $item['revenue'] / 100,
                $item['cost'] !== null ? $item['cost'] / 100 : 'Non renseigné',
                $item['margin'] !== null ? $item['margin'] / 100 : 'Non renseigné',
                $item['margin_pct'] !== null ? $item['margin_pct'].'%' : '—',
            ];
        }
        foreach ($data['services']['reception_items'] as $item) {
            $rows[] = [
                'Services Réception',
                $item['name'],
                $item['qty'],
                $item['revenue'] / 100,
                'Non renseigné',
                'Non renseigné',
                '—',
            ];
        }

        return [
            'filename' => "analytique-palmares-{$suffix}.csv",
            'headers' => ['Pôle', 'Produit / Prestation', 'Quantité vendue', 'CA (FCFA)', 'Coût estimé (FCFA)', 'Marge estimée (FCFA)', 'Taux de marge'],
            'rows' => $rows,
        ];
    }
}
