<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\MinibarCheck;
use App\Models\PurchaseRequest;
use App\Models\SupplierInvoice;
use App\Services\SupplierSettlement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceEditionsController extends Controller
{
    private const PAGE_SIZE = 15;

    private const CUSTOMER_STATUSES = [
        'draft' => 'Brouillon',
        'sent' => 'Émise',
        'paid' => 'Réglée',
        'overdue' => 'En retard',
        'cancelled' => 'Annulée',
    ];

    private const SUPPLIER_STATUSES = [
        'draft' => 'Brouillon',
        'unpaid' => 'Impayée',
        'partial' => 'Partiellement réglée',
        'paid' => 'Réglée',
    ];

    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $tab = $filters['tab'] ?? 'clients';

        if ($tab === 'clients') {
            $invoices = $this->clientInvoices($filters)
                ->paginate(self::PAGE_SIZE, ['*'], 'clients_page')
                ->withQueryString();
            $statusOptions = self::CUSTOMER_STATUSES;
            $serviceOptions = [
                'hebergement' => 'Hébergement',
                'minibar' => 'Mini-bar',
            ];
        } else {
            $invoices = $this->supplierInvoices($filters)
                ->paginate(self::PAGE_SIZE, ['*'], 'suppliers_page')
                ->withQueryString();
            $invoices->getCollection()->transform(function (SupplierInvoice $invoice) {
                $invoice->setAttribute(
                    'edition_status',
                    $this->supplierStatus($invoice, (int) $invoice->remaining_balance)
                );

                return $invoice;
            });
            $statusOptions = self::SUPPLIER_STATUSES;
            $serviceOptions = PurchaseRequest::DEPARTMENTS + [
                'non_renseigne' => 'Service non renseigné',
            ];
        }

        return view('editions.invoices.index', [
            'tab' => $tab,
            'filters' => $filters,
            'invoices' => $invoices,
            'statusOptions' => $statusOptions,
            'serviceOptions' => $serviceOptions,
        ]);
    }

    public function show(Request $request, string $type, int $invoice): View
    {
        abort_unless(in_array($type, ['clients', 'fournisseurs'], true), 404);

        $listUrl = route('editions.factures.index', array_merge($request->query(), ['tab' => $type]));

        if ($type === 'clients') {
            $facture = Invoice::query()
                ->with(['customer', 'booking.room.roomType', 'items', 'payments.processedBy'])
                ->findOrFail($invoice);
            $releveMinibar = MinibarCheck::query()
                ->with(['room', 'booking'])
                ->where('invoice_id', $facture->id)
                ->first();
            $pdfAvailable = $facture->pdf_path !== null
                && Storage::disk(config('filesystems.default'))->exists($facture->pdf_path);

            return view('editions.invoices.show', [
                'type' => $type,
                'invoice' => $facture,
                'status' => self::CUSTOMER_STATUSES[$facture->status] ?? $facture->status,
                'service' => $facture->isComplementaire() ? 'Mini-bar' : 'Hébergement',
                'listUrl' => $listUrl,
                'releveMinibar' => $releveMinibar,
                'pdfAvailable' => $pdfAvailable,
                'supplierPayments' => collect(),
                'remainingBalance' => (int) $facture->balance_due,
                'supplierStatuses' => self::SUPPLIER_STATUSES,
            ]);
        }

        $facture = SupplierInvoice::query()
            ->with(['supplier', 'purchaseOrder.purchaseRequest', 'createdBy'])
            ->findOrFail($invoice);
        $remainingBalance = $facture->posted_at === null
            ? null
            : app(SupplierSettlement::class)->balance($facture, Carbon::today());
        $supplierPayments = JournalEntry::query()
            ->where('source_type', SupplierInvoice::class)
            ->where('source_id', $facture->id)
            ->where('schema', 'like', 'supplier_settlement:%')
            ->whereNotNull('posted_at')
            ->with('lines')
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        return view('editions.invoices.show', [
            'type' => $type,
            'invoice' => $facture,
            'status' => self::SUPPLIER_STATUSES[$this->supplierStatus($facture, (int) $remainingBalance)],
            'listUrl' => $listUrl,
            'releveMinibar' => null,
            'pdfAvailable' => false,
            'supplierPayments' => $supplierPayments,
            'remainingBalance' => $remainingBalance,
            'supplierStatuses' => self::SUPPLIER_STATUSES,
        ]);
    }

    public function attachment(Invoice $invoice): StreamedResponse
    {
        abort_unless($invoice->pdf_path, 404);

        $disk = Storage::disk(config('filesystems.default'));
        abort_unless($disk->exists($invoice->pdf_path), 404);

        return $disk->response(
            $invoice->pdf_path,
            $invoice->invoice_number.'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'tab' => ['nullable', Rule::in(['clients', 'fournisseurs'])],
            'q' => ['nullable', 'string', 'max:120'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'service' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'clients_page' => ['nullable', 'integer', 'min:1'],
            'suppliers_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $validator->after(function ($validator) {
            $data = $validator->getData();
            $errors = $validator->errors();

            if (($data['date'] ?? null) && (($data['from'] ?? null) || ($data['to'] ?? null))
                && ! $errors->has('date') && ! $errors->has('from') && ! $errors->has('to')) {
                $errors->add('date', 'Choisissez une date précise ou une période, pas les deux.');
            }

            if (($data['from'] ?? null) && ($data['to'] ?? null)
                && ! $errors->has('from') && ! $errors->has('to')
                && $data['to'] < $data['from']) {
                $errors->add('to', 'La date de fin doit être égale ou postérieure à la date de début.');
            }
        });

        return $validator->validate();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Invoice>
     */
    private function clientInvoices(array $filters): Builder
    {
        $query = Invoice::query()->with(['customer', 'booking']);
        $this->applyDates($query, 'invoice_date', $filters);

        if ($searchText = trim((string) ($filters['q'] ?? ''))) {
            $search = '%'.$searchText.'%';
            $searchTerms = preg_split('/\s+/', $searchText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $query->where(function (Builder $query) use ($search, $searchTerms) {
                $query->where('invoice_number', 'like', $search)
                    ->orWhereHas('customer', function (Builder $customer) use ($searchTerms) {
                        foreach ($searchTerms as $term) {
                            $termSearch = '%'.$term.'%';
                            $customer->where(function (Builder $customer) use ($termSearch) {
                                $customer->where('first_name', 'like', $termSearch)
                                    ->orWhere('last_name', 'like', $termSearch);
                            });
                        }
                    });
            });
        }

        if (! empty($filters['service'])) {
            match ($filters['service']) {
                'hebergement' => $query->where('kind', Invoice::KIND_SEJOUR),
                'minibar' => $query->where('kind', Invoice::KIND_COMPLEMENTAIRE),
                default => $query->whereRaw('1 = 0'),
            };
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->orderByDesc('invoice_date')->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<SupplierInvoice>
     */
    private function supplierInvoices(array $filters): Builder
    {
        $query = SupplierInvoice::query()
            ->leftJoinSub($this->supplierBalances(), 'supplier_balances', function (JoinClause $join) {
                $join->on('supplier_balances.invoice_id', '=', 'supplier_invoices.id');
            })
            ->select('supplier_invoices.*')
            ->selectRaw('COALESCE(supplier_balances.balance, 0) AS remaining_balance')
            ->with(['supplier', 'purchaseOrder.purchaseRequest']);
        $this->applyDates($query, 'supplier_invoices.invoice_date', $filters);

        if (! empty($filters['q'])) {
            $search = '%'.$filters['q'].'%';
            $query->where(function (Builder $query) use ($search) {
                $query->where('supplier_invoices.number', 'like', $search)
                    ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', $search));
            });
        }

        if (! empty($filters['service'])) {
            if (array_key_exists($filters['service'], PurchaseRequest::DEPARTMENTS)) {
                $query->whereHas('purchaseOrder.purchaseRequest', fn (Builder $purchaseRequest) => $purchaseRequest
                    ->where('department', $filters['service']));
            } elseif ($filters['service'] === 'non_renseigne') {
                $query->whereDoesntHave(
                    'purchaseOrder.purchaseRequest',
                    fn (Builder $purchaseRequest) => $purchaseRequest->whereNotNull('department')
                );
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if (! empty($filters['status'])) {
            match ($filters['status']) {
                'draft' => $query->whereNull('supplier_invoices.posted_at'),
                'unpaid' => $query->whereNotNull('supplier_invoices.posted_at')
                    ->where('supplier_invoices.net_payable', '>', 0)
                    ->whereRaw('COALESCE(supplier_balances.balance, 0) >= supplier_invoices.net_payable'),
                'partial' => $query->whereNotNull('supplier_invoices.posted_at')
                    ->whereRaw('COALESCE(supplier_balances.balance, 0) > 0')
                    ->whereRaw('COALESCE(supplier_balances.balance, 0) < supplier_invoices.net_payable'),
                'paid' => $query->whereNotNull('supplier_invoices.posted_at')
                    ->whereRaw('COALESCE(supplier_balances.balance, 0) <= 0'),
                default => $query->whereRaw('1 = 0'),
            };
        }

        return $query->orderByDesc('supplier_invoices.invoice_date')
            ->orderByDesc('supplier_invoices.id');
    }

    private function supplierBalances(): \Illuminate\Database\Query\Builder
    {
        $sourceEntries = DB::table('journal_entries')
            ->select(['id', 'source_id'])
            ->where('source_type', SupplierInvoice::class);

        return DB::table('journal_entry_lines as supplier_lines')
            ->join('journal_entries as supplier_entries', 'supplier_entries.id', '=', 'supplier_lines.journal_entry_id')
            ->leftJoinSub($sourceEntries, 'invoice_entries', function (JoinClause $join) {
                $join->on('invoice_entries.id', '=', 'supplier_entries.id')
                    ->orOn('invoice_entries.id', '=', 'supplier_entries.reverses_id');
            })
            ->whereNotNull('invoice_entries.source_id')
            ->where('supplier_lines.account_code', Account::SUPPLIERS)
            ->whereNotNull('supplier_entries.posted_at')
            ->whereDate('supplier_entries.entry_date', '<=', today())
            ->groupBy('invoice_entries.source_id')
            ->select('invoice_entries.source_id as invoice_id')
            ->selectRaw('SUM(supplier_lines.credit) - SUM(supplier_lines.debit) AS balance');
    }

    /**
     * @param  Builder<Invoice>|Builder<SupplierInvoice>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyDates(Builder $query, string $column, array $filters): void
    {
        if (! empty($filters['date'])) {
            $query->whereDate($column, $filters['date']);

            return;
        }

        if (! empty($filters['from'])) {
            $query->whereDate($column, '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate($column, '<=', $filters['to']);
        }
    }

    private function supplierStatus(SupplierInvoice $invoice, int $balance): string
    {
        if ($invoice->posted_at === null) {
            return 'draft';
        }

        if ($balance <= 0) {
            return 'paid';
        }

        return $balance < $invoice->net_payable ? 'partial' : 'unpaid';
    }
}
