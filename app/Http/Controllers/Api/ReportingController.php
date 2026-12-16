<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\BusinessReportingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API de reporting business (lecture seule) consommée par la console
 * business de wetchah_erp. Chaque endpoint renvoie les données de CET
 * établissement ; l'agrégation entre établissements et les tendances sont
 * calculées côté wetchah_erp.
 *
 * Protégée par le middleware reporting.token (Authorization: Bearer <SECRET>).
 */
class ReportingController extends Controller
{
    public function __construct(private BusinessReportingService $reporting) {}

    /**
     * @return array{period: string, from: ?string, to: ?string}
     */
    private function resolveParams(Request $request): array
    {
        $p = (string) $request->query('period', 'month');
        $from = $request->query('from');
        $to = $request->query('to');

        $period = in_array($p, ['today', 'week', 'month', 'year', 'custom'], true) ? $p : 'month';

        return [
            'period' => $period,
            'from' => is_string($from) ? $from : null,
            'to' => is_string($to) ? $to : null,
        ];
    }

    /** Résumé 360° pour la page d'accueil business. */
    public function summary(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);

        return response()->json($this->reporting->summary($p['period'], $p['from'], $p['to']));
    }

    /** Séries d'évolution du revenu (graphes). */
    public function revenue(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);
        [$start, $end] = $this->reporting->periodRange($p['period'], $p['from'], $p['to']);

        return response()->json([
            'period' => $p['period'],
            'totals' => $this->reporting->revenue($start, $end),
            'series' => $this->reporting->revenueSeries($p['period'], $start, $end),
        ]);
    }

    /** Audit de caisse : sessions avec écart déclaré vs théorique. */
    public function cashAudit(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);
        [$start, $end] = $this->reporting->periodRange($p['period'], $p['from'], $p['to']);

        return response()->json([
            'period' => $p['period'],
            'summary' => $this->reporting->cashSummary($start, $end),
            'sessions' => $this->reporting->cashSessions($start, $end),
        ]);
    }

    /** Dépenses / décaissements / charges / factures fournisseurs. */
    public function expenses(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);
        [$start, $end] = $this->reporting->periodRange($p['period'], $p['from'], $p['to']);

        return response()->json([
            'period' => $p['period'],
            'expenses' => $this->reporting->expenses($start, $end),
        ]);
    }

    /** Personnel de l'établissement. */
    public function staff(): JsonResponse
    {
        return response()->json($this->reporting->staff());
    }

    /** Analytique de la clientèle : valeur, classements, RFM, marchés émetteurs. */
    public function customers(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);
        [$start, $end] = $this->reporting->periodRange($p['period'], $p['from'], $p['to']);

        return response()->json(array_merge(
            ['period' => $p['period']],
            $this->reporting->customers($start, $end)
        ));
    }

    /** Factures (rapports financiers formels). */
    public function invoices(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);
        [$start, $end] = $this->reporting->periodRange($p['period'], $p['from'], $p['to']);

        $invoices = Invoice::whereBetween('invoice_date', [$start, $end])->get();

        return response()->json([
            'period' => $p['period'],
            'summary' => [
                'count' => $invoices->count(),
                'total_invoiced' => (int) $invoices->sum('total_amount'),
                'total_paid' => (int) $invoices->sum('paid_amount'),
                'total_due' => (int) $invoices->sum('balance_due'),
                'by_status' => $invoices->groupBy('status')->map->count()->toArray(),
            ],
            'items' => $invoices->sortByDesc('invoice_date')->values()->map(fn (Invoice $i) => [
                'number' => $i->invoice_number,
                'date' => $i->invoice_date?->format('d/m/Y'),
                'total' => (int) $i->total_amount,
                'paid' => (int) $i->paid_amount,
                'due' => (int) $i->balance_due,
                'status' => $i->status,
                'has_pdf' => ! empty($i->pdf_path),
            ])->all(),
        ]);
    }

    /** Rapport financier complet (page Rapport / audit + exports). */
    public function finance(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);

        return response()->json($this->reporting->financeReport($p['period'], $p['from'], $p['to']));
    }

    /** Alertes/anomalies détectées localement. */
    public function alerts(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);
        [$start, $end] = $this->reporting->periodRange($p['period'], $p['from'], $p['to']);

        return response()->json([
            'period' => $p['period'],
            'alerts' => $this->reporting->localAlerts($start, $end),
        ]);
    }

    /** Contrôle d'exploitation détaillé : écarts caisse, gratuités, annulations, stock, AuditLog. */
    public function control(Request $request): JsonResponse
    {
        $p = $this->resolveParams($request);
        [$start, $end] = $this->reporting->periodRange($p['period'], $p['from'], $p['to']);

        return response()->json(array_merge(
            ['period' => $p['period'], 'range_label' => $start->format('d/m/Y').' – '.$end->format('d/m/Y')],
            $this->reporting->controlDetails($start, $end)
        ));
    }
}
