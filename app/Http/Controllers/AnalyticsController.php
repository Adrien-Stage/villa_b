<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\RestaurantCustomerOrder;
use App\Models\ShopOrder;
use App\Services\HotelAnalyticsService;
use App\Services\SpreadsheetService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly HotelAnalyticsService $analytics,
        private readonly SpreadsheetService $spreadsheet,
    ) {}

    /**
     * Vue d'ensemble — synthèse financière, évolutions N-1, TO & RevPAR.
     */
    public function index(Request $request): View
    {
        $ctx = $this->analytics->resolvePeriod($request);
        $data = $this->analytics->overview(
            $ctx['period'],
            $ctx['year'],
            $ctx['startDate'],
            $ctx['endDate'],
            $ctx['prevStartDate'],
            $ctx['prevEndDate']
        );

        return view('analytics.index', array_merge($ctx, $data));
    }

    /**
     * Sous-page Hébergement & Occupation — TO, ADR, RevPAR, TRevPAR, DMS,
     * annulations/no-shows, gratuités, par type/jour et prévisions J+30/J+90.
     */
    public function occupancy(Request $request): View
    {
        $ctx = $this->analytics->resolvePeriod($request);
        $data = $this->analytics->occupancy(
            $ctx['startDate'],
            $ctx['endDate'],
            $ctx['prevStartDate'],
            $ctx['prevEndDate']
        );

        return view('analytics.occupancy', array_merge($ctx, ['occupancy' => $data]));
    }

    /**
     * Sous-page Clientèle & Provenance — nouveaux vs récurrents, Top clients,
     * segments Individuel / Entreprise / Groupe et pays/nationalités.
     */
    public function clients(Request $request): View
    {
        $ctx = $this->analytics->resolvePeriod($request);
        $data = $this->analytics->clients($ctx['startDate'], $ctx['endDate']);

        return view('analytics.clients', array_merge($ctx, ['clientsData' => $data]));
    }

    /**
     * Sous-page Palmarès & Rentabilité — Top/Flop Restaurant, Boutique,
     * Formules/Chambres, Services Réception & Banquets avec marges estimées.
     */
    public function rankings(Request $request): View
    {
        $ctx = $this->analytics->resolvePeriod($request);
        $data = $this->analytics->rankings($ctx['startDate'], $ctx['endDate']);

        return view('analytics.rankings', array_merge($ctx, ['rankings' => $data]));
    }

    /**
     * Export CSV (UTF-8 BOM, séparateur ;) pour ouverture directe dans Excel.
     */
    public function export(Request $request): StreamedResponse
    {
        $ctx = $this->analytics->resolvePeriod($request);
        $dataset = (string) $request->query('dataset', 'overview');

        $payload = $this->analytics->exportDataset(
            $dataset,
            $ctx['period'],
            $ctx['year'],
            $ctx['startDate'],
            $ctx['endDate']
        );

        return $this->spreadsheet->exportCsv(
            $payload['filename'],
            $payload['headers'],
            $payload['rows']
        );
    }

    /**
     * Rapports imprimables multi-sections et multi-départements.
     */
    public function print(Request $request): View
    {
        $ctx = $this->analytics->resolvePeriod($request);
        $department = (string) $request->query('department', 'all');
        $section = (string) $request->query('section', 'overview');

        $startDate = $ctx['startDate'];
        $endDate = $ctx['endDate'];

        // Données de base conservées pour compatibilité complète avec AnalyticsYearFilterTest
        $revenues = $this->analytics->revenuesForRange($startDate, $endDate);

        $hotelRevenue = $revenues['hotel'];
        $restaurantRevenue = $revenues['restaurant'];
        $shopRevenue = $revenues['shop'];
        $banquetRevenue = $revenues['banquet'];
        $totalRevenue = $revenues['total'];
        $bookingsCount = Booking::whereBetween('created_at', [$startDate, $endDate])->count();
        $restaurantOrdersCount = RestaurantCustomerOrder::where('payment_status', 'paid')
            ->whereBetween('paid_at', [$startDate, $endDate])
            ->count();
        $shopOrdersCount = ShopOrder::where('payment_status', 'paid')
            ->whereBetween('paid_at', [$startDate, $endDate])
            ->count();

        $occupancyData = $section === 'occupancy'
            ? $this->analytics->occupancy($startDate, $endDate, $ctx['prevStartDate'], $ctx['prevEndDate'])
            : null;
        $clientsData = $section === 'clients'
            ? $this->analytics->clients($startDate, $endDate)
            : null;
        $rankingsData = $section === 'rankings'
            ? $this->analytics->rankings($startDate, $endDate)
            : null;

        return view('analytics.print', array_merge($ctx, compact(
            'department',
            'section',
            'hotelRevenue',
            'bookingsCount',
            'restaurantRevenue',
            'restaurantOrdersCount',
            'shopRevenue',
            'shopOrdersCount',
            'banquetRevenue',
            'totalRevenue',
            'occupancyData',
            'clientsData',
            'rankingsData'
        )));
    }
}
