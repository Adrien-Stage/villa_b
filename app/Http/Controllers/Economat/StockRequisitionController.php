<?php

namespace App\Http\Controllers\Economat;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PointOfSale;
use App\Models\ServiceStore;
use App\Models\StockItem;
use App\Models\StockRequisition;
use App\Models\StockRequisitionLine;
use App\Models\User;
use App\Notifications\StockRequisitionSubmitted;
use App\Notifications\StockRequisitionUpdated;
use App\Services\DocumentExporter;
use App\Services\Notifier;
use App\Services\RestaurantContext;
use App\Services\StockRequisitionService;
use App\Support\Document\Colonne;
use App\Support\Document\Document;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Demandes des départements à l'économat.
 *
 * Un membre d'un service demande ; son chef vise ; l'économe valide puis
 * livre. L'économe, la direction, le responsable financier et le contrôle
 * voient toutes les demandes ; un chef voit les siennes et celles de son
 * service ; un membre, les siennes. Seul le chef du service (ou la
 * direction) vise ses demandes, et seul l'économat valide et livre.
 */
class StockRequisitionController extends Controller
{
    use \App\Http\Controllers\Concerns\PaginatesLists;

    /**
     * Plafond d'export. Au-delà, la production du document devient un
     * traitement long : on borne, et le document le dit en pied de page
     * plutôt que de rendre une liste tronquée en silence.
     */
    private const MAX_EXPORT = 2000;

    public function __construct(private Notifier $notifier)
    {
    }

    public function index(Request $request): View
    {
        $requisitions = $this->filtrer($request)->paginate(self::PAR_PAGE)->withQueryString();

        $statsQuery = StockRequisition::query()->visiblesPour(Auth::user());
        if (($service = $request->query('service')) && array_key_exists($service, StockRequisition::DEPARTMENTS)) {
            $statsQuery->where('department', $service);
        }
        if ($debut = $this->date($request->query('du'))) {
            $statsQuery->whereDate('created_at', '>=', $debut);
        }
        if ($fin = $this->date($request->query('au'))) {
            $statsQuery->whereDate('created_at', '<=', $fin);
        }

        $stats = [
            'total'     => (clone $statsQuery)->count(),
            'a_viser'   => (clone $statsQuery)->where('status', StockRequisition::STATUS_AWAITING_ENDORSEMENT)->count(),
            'pending'   => (clone $statsQuery)->where('status', StockRequisition::STATUS_PENDING)->count(),
            'approved'  => (clone $statsQuery)->where('status', StockRequisition::STATUS_APPROVED)->count(),
            'delivered' => (clone $statsQuery)->where('status', StockRequisition::STATUS_DELIVERED)->count(),
        ];

        return view('economat.requisitions.index', [
            'requisitions' => $requisitions,
            'isKeeper'     => $this->isStoreKeeper(),
            'viseur'       => StockRequisition::servicesDirigesPar(Auth::user()) !== [],
            'filtres'      => $this->filtresAppliques($request),
            'stats'        => $stats,
        ]);
    }

    /**
     * Sort la liste en document imprimable ou exportable.
     *
     * Les mêmes filtres que l'écran, appliqués à la même requête : un export
     * qui ne rendrait pas ce que l'écran affiche serait pire qu'absent.
     * Pas de pagination ici — on exporte la sélection entière, pas la page.
     */
    public function export(Request $request, DocumentExporter $exporteur)
    {
        $format = (string) $request->query('format', DocumentExporter::FORMAT_IMPRESSION);

        abort_unless(DocumentExporter::formatValide($format), 404);

        $lignes = $this->filtrer($request)->limit(self::MAX_EXPORT)->get();

        AuditLog::record(Auth::id(), 'export', 'Export des demandes à l\'économat (' . $format . ') — '
            . $lignes->count() . ' ligne(s)', 'economat', ['format' => $format, 'filtres' => $request->query()]);

        $document = Document::intitule('Demandes à l\'économat')
            ->sousTitre($this->isStoreKeeper()
                ? 'Sollicitations des services auprès du magasin central'
                : 'Mes sollicitations auprès du magasin central')
            ->filtres($this->filtresAppliques($request))
            ->colonnes([
                Colonne::texte('number', 'N°'),
                Colonne::dateHeure('created_at', 'Demandée le'),
                Colonne::texte('department_label', 'Service'),
                Colonne::texte('requestedBy.name', 'Demandeur'),
                Colonne::nombre('lines_count', 'Articles'),
                Colonne::texte('status_label', 'Statut'),
                Colonne::texte('purpose', 'Motif'),
            ])
            ->lignes($lignes)
            ->note($lignes->count() >= self::MAX_EXPORT
                ? 'Export limité aux ' . self::MAX_EXPORT
                    . ' demandes les plus récentes. Affinez les filtres pour le reste.'
                : null);

        return $exporteur->rendre($document, $format);
    }

    /**
     * Requête filtrée, partagée par l'écran et par l'export.
     *
     * Un seul endroit : deux requêtes distinctes finiraient par diverger, et
     * l'écart ne se verrait qu'au moment où quelqu'un compare le papier à
     * l'écran.
     */
    private function filtrer(Request $request): Builder
    {
        // Un membre voit ses demandes, un chef aussi celles de son service.
        $query = StockRequisition::with('requestedBy', 'lines')->withCount('lines')->latest()
            ->visiblesPour(Auth::user());

        if (($statut = $request->query('statut')) && array_key_exists($statut, StockRequisition::STATUSES)) {
            $query->where('status', $statut);
        }

        if (($service = $request->query('service')) && array_key_exists($service, StockRequisition::DEPARTMENTS)) {
            $query->where('department', $service);
        }

        if ($debut = $this->date($request->query('du'))) {
            $query->whereDate('created_at', '>=', $debut);
        }

        if ($fin = $this->date($request->query('au'))) {
            $query->whereDate('created_at', '<=', $fin);
        }

        if ($recherche = trim((string) $request->query('recherche'))) {
            $query->where(function ($q) use ($recherche) {
                $q->where('number', 'like', '%' . $recherche . '%')
                    ->orWhere('purpose', 'like', '%' . $recherche . '%');
            });
        }

        return $query;
    }

    /** Filtres retenus, tels qu'ils s'impriment en en-tête du document. */
    private function filtresAppliques(Request $request): array
    {
        return array_filter([
            'Statut'     => StockRequisition::STATUSES[$request->query('statut')] ?? null,
            'Service'    => StockRequisition::DEPARTMENTS[$request->query('service')] ?? null,
            'Du'         => $this->date($request->query('du'))?->format('d/m/Y'),
            'Au'         => $this->date($request->query('au'))?->format('d/m/Y'),
            'Recherche'  => trim((string) $request->query('recherche')) ?: null,
        ]);
    }

    /** Une date invalide est ignorée plutôt que de faire échouer l'écran. */
    private function date(?string $valeur): ?Carbon
    {
        if (!$valeur) {
            return null;
        }

        try {
            return Carbon::parse($valeur);
        } catch (\Throwable) {
            return null;
        }
    }

    public function create(Request $request, RestaurantContext $contexte): View
    {
        $items = StockItem::active()->with('category', 'packagings')->orderBy('name')->get();

        $departments = $this->departementsDe(Auth::user());

        // Services où la demande passera d'abord par le chef : l'écran le dit.
        $avecVisa = array_values(array_filter(
            array_keys($departments),
            fn (string $service) => StockRequisition::visaRequis(Auth::user(), $service)
        ));

        // Dépôts que ces services alimentent : la livraison y entrera en stock.
        $restaurantsAccessibles = $contexte->accessibles($request->user())->pluck('id');
        $stores = ServiceStore::active()
            ->whereIn('department', array_keys($departments))
            ->where(fn (Builder $query) => $query->whereNull('point_of_sale_id')->orWhereIn('point_of_sale_id',
                $restaurantsAccessibles))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'department', 'point_of_sale_id']);

        // Restaurants dont la personne peut alimenter le garde-manger : ceux
        // qui tiennent un stock.
        $restaurants = $contexte->offrant($request->user(), PointOfSale::SERVICE_STOCK);
        $restaurantParDefaut = $restaurants->firstWhere('id', $contexte->pourCreation(Auth::user())?->id)
            ?? $restaurants->first();

        $depotParDefaut = $stores->firstWhere('id', $request->integer('depot'));

        return view('economat.requisitions.create', compact('items', 'departments', 'stores', 'restaurants',
            'restaurantParDefaut', 'avecVisa', 'depotParDefaut'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // On demande pour son propre service : c'est son chef qui visera.
            'department'  => ['required', 'in:' . implode(',', array_keys($this->departementsDe(Auth::user())))],
            // Le dépôt doit appartenir au service qui demande : le bar ne
            // reçoit pas ce que l'hébergement a demandé.
            'service_store_id' => ['nullable', \Illuminate\Validation\Rule::exists('service_stores', 'id')
                ->where('is_active', true)
                ->where('department', $request->input('department'))],
            'point_of_sale_id' => ['nullable', 'integer'],
            'purpose'     => ['nullable', 'string', 'max:500'],
            'lines'       => ['required', 'array', 'min:1'],
            'lines.*.stock_item_id' => ['required', 'exists:stock_items,id'],
            'lines.*.quantity'      => ['required', 'numeric', 'min:0.001'],
            'lines.*.packaging'     => ['nullable', 'string', 'max:40'],
        ], [
            'department.in'           => "Vous ne pouvez demander que pour votre service.",
            'lines.required'          => 'Ajoutez au moins un article à votre demande.',
            'service_store_id.exists' => "Ce dépôt n'appartient pas au service émetteur.",
        ]);

        // Une livraison au restaurant désigne la cuisine ou le bar qui la reçoit.
        $restaurant = null;
        if (! empty($validated['service_store_id'])) {
            $depotChoisi = \App\Models\ServiceStore::find($validated['service_store_id']);
            if ($depotChoisi && $depotChoisi->point_of_sale_id) {
                $restaurant = $depotChoisi->pointOfSale;
                if (! app(RestaurantContext::class)->peutVoir($request->user(), $restaurant)) {
                    return back()->withInput()
                        ->withErrors(
                        ['service_store_id' => "Ce dépôt appartient à un restaurant qui ne vous est pas accessible."]);
                }
            }
        } elseif ($validated['department'] === 'restaurant') {
            $contexte = app(\App\Services\RestaurantContext::class);
            $restaurant = isset($validated['point_of_sale_id'])
                ? $contexte->accessibles(Auth::user())->firstWhere('id', (int) $validated['point_of_sale_id'])
                : $contexte->pourCreation(Auth::user());

            if (! $restaurant) {
                return back()->withInput()
                    ->withErrors(['point_of_sale_id' => "Ce restaurant n'existe pas ou ne vous est pas accessible."]);
            }

            // La livraison entrera dans son garde-manger : il doit en tenir un.
            $restaurant->exiger(\App\Models\PointOfSale::SERVICE_STOCK);
        }

        try {
            $requisition = $this->enregistrer($validated, $restaurant);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['lines' => $e->getMessage()]);
        }

        if ($requisition->canBeEndorsed()) {
            // Le chef du service vise d'abord : c'est lui qu'on prévient.
            foreach ($this->viseurs($requisition) as $chef) {
                $this->notifier->send($chef, new StockRequisitionSubmitted($requisition));
            }

            return redirect()
                ->route('economat.requisitions.show', $requisition)
                ->with('success', "Demande {$requisition->number} transmise à votre chef de service pour visa.");
        }

        // L'economat doit savoir qu'une demande attend son arbitrage.
        $this->notifier->toRoles(['econome', 'manager'], new StockRequisitionSubmitted($requisition), Auth::id());

        return redirect()
            ->route('economat.requisitions.show', $requisition)
            ->with('success', "Demande {$requisition->number} transmise à l'économat.");
    }

    /**
     * Visa du chef de service : il vise la demande d'un membre de son service,
     * qui part alors à l'économat, ou la refuse avec un motif.
     */
    public function endorse(Request $request, StockRequisition $requisition,
        StockRequisitionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:viser,refuser'],
            'notes'    => ['nullable', 'string', 'max:500', 'required_if:decision,refuser'],
        ], [
            'notes.required_if' => 'Donnez le motif du refus : le demandeur le lira.',
        ]);

        if (!$requisition->peutEtreViseePar(Auth::user())) {
            abort(403, "Seul le chef de ce service, ou la direction, vise cette demande.");
        }

        try {
            $validated['decision'] === 'viser'
                ? $service->endorse($requisition, $validated['notes'] ?? null)
                : $service->declineEndorsement($requisition, $validated['notes']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $requisition->refresh();
        $this->notifier->send($requisition->requestedBy, new StockRequisitionUpdated($requisition));

        if ($validated['decision'] === 'refuser') {
            return back()->with('success', "Demande {$requisition->number} refusée : elle n'ira pas à l'économat.");
        }

        $this->notifier->toRoles(['econome', 'manager'], new StockRequisitionSubmitted($requisition), Auth::id());

        return back()->with('success', "Demande {$requisition->number} visée : elle part à l'économat.");
    }

    public function show(StockRequisition $requisition): View
    {
        $this->authorizeView($requisition);

        $requisition->load('lines.item.category', 'requestedBy', 'endorsedBy', 'reviewedBy', 'serviceStore');

        return view('economat.requisitions.show', [
            'requisition' => $requisition,
            'isKeeper'    => $this->isStoreKeeper(),
            'peutViser'   => $requisition->peutEtreViseePar(Auth::user()),
        ]);
    }

    /**
     * Impression officielle du Bon de Réquisition / Bon de sortie magasin.
     */
    public function print(StockRequisition $requisition): View
    {
        $this->authorizeView($requisition);

        $requisition->load('lines.item.category', 'requestedBy', 'endorsedBy', 'reviewedBy', 'serviceStore');

        return view('economat.requisitions.print', [
            'requisition' => $requisition,
            'tenant'      => $requisition->tenant_id ? \App\Models\Tenant::find($requisition
                ->tenant_id) : \App\Models\Tenant::first(),
        ]);
    }

    public function approve(Request $request, StockRequisition $requisition,
        StockRequisitionService $service): RedirectResponse
    {
        $this->authorizeKeeper('economat.requisitions.approve');

        try {
            $service->approve($requisition, $request->input('review_notes'));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->notifier->send($requisition->fresh()->requestedBy, new StockRequisitionUpdated($requisition->fresh()));

        return back()->with('success', "Demande {$requisition->number} validée. Vous pouvez procéder à la livraison.");
    }

    public function reject(Request $request, StockRequisition $requisition,
        StockRequisitionService $service): RedirectResponse
    {
        $this->authorizeKeeper('economat.requisitions.reject');

        try {
            $service->reject($requisition, $request->input('review_notes'));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->notifier->send($requisition->fresh()->requestedBy, new StockRequisitionUpdated($requisition->fresh()));

        return back()->with('success', "Demande {$requisition->number} refusée.");
    }

    /** Livraison : déstocke les quantités réellement servies. */
    /** Crée la demande et ses lignes, en une transaction. */
    private function enregistrer(array $validated, ?\App\Models\PointOfSale $restaurant): StockRequisition
    {
        return DB::transaction(function () use ($validated, $restaurant) {
            $user = Auth::user();
            $signature = $user ? $user->signatureName() : null;

            // Le chef qui demande pour son service porte lui-même le visa.
            $visaRequis = StockRequisition::visaRequis($user, $validated['department']);

            $requisition = StockRequisition::create([
                'status'              => $visaRequis ? StockRequisition::STATUS_AWAITING_ENDORSEMENT : StockRequisition::STATUS_PENDING,
                'endorsed_by'         => $visaRequis ? null : $user->id,
                'endorsed_at'         => $visaRequis ? null : now(),
                'department'          => $validated['department'],
                'service_store_id'    => $validated['service_store_id'] ?? null,
                'point_of_sale_id'    => $restaurant?->id,
                'purpose'             => $validated['purpose'] ?? null,
                'requested_by'        => Auth::id(),
                'requester_signature' => $signature,
                'tenant_id'           => Auth::user()->tenant_id
                    ?? \App\Models\Tenant::current()?->id,
            ]);

            $articles = StockItem::with('packagings')->whereKey(collect($validated['lines'])->pluck('stock_item_id'))
                ->get()->keyBy('id');

            foreach ($validated['lines'] as $line) {
                // Demandé en paquets ou en cartons : la ligne garde le
                // conditionnement, et sa quantité dans l'unité de l'article.
                $article = $articles->get((int) $line['stock_item_id']);
                $conditionnement = trim((string) ($line['packaging'] ?? ''));
                $conditionnement = $conditionnement === '' || $conditionnement === $article
                    ?->unit ? null : $conditionnement;
                $facteur = $conditionnement !== null ? $article->facteurDe($conditionnement) : 1.0;

                StockRequisitionLine::create([
                    'stock_requisition_id' => $requisition->id,
                    'stock_item_id'        => $line['stock_item_id'],
                    'quantity_requested'   => round((float) $line['quantity'] * $facteur, 3),
                    'packaging_name'       => $conditionnement,
                    'packaging_quantity'   => $conditionnement !== null ? $line['quantity'] : null,
                ]);
            }

            return $requisition;
        });
    }

    public function deliver(Request $request, StockRequisition $requisition,
        StockRequisitionService $service): RedirectResponse
    {
        $this->authorizeKeeper('economat.requisitions.deliver');

        $validated = $request->validate([
            'issued'   => ['nullable', 'array'],
            'issued.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $service->deliver($requisition, array_map('floatval', $validated['issued'] ?? []));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->notifier->send($requisition->fresh()->requestedBy, new StockRequisitionUpdated($requisition->fresh()));

        return back()->with('success', "Articles livrés au département — demande {$requisition->number} clôturée.");
    }

    public function cancel(StockRequisition $requisition): RedirectResponse
    {
        // Le demandeur peut annuler sa demande ; l'économe aussi.
        if (!$this->isStoreKeeper() && $requisition->requested_by !== Auth::id()) {
            abort(403);
        }
        if (!$requisition->canBeCancelled()) {
            return back()->with('error', 'Cette demande ne peut plus être annulée.');
        }

        $requisition->update(['status' => StockRequisition::STATUS_CANCELLED]);

        return back()->with('success', "Demande {$requisition->number} annulée.");
    }

    // ── Habilitations ────────────────────────────────────────────────────────

    /**
     * Vue globale sur les demandes : le magasin (chef économe et magasinier),
     * la direction, le responsable financier et le contrôle — contrôleur de
     * gestion, auditeur qualité, administrateur. Les autres ne voient que
     * leurs demandes.
     *
     * Cette vue ne donne pas le droit d'agir : le responsable financier
     * consulte tous les services, mais ne vise que les demandes du sien et
     * ne valide ni ne livre rien (les droits d'action restent à l'économat).
     */
    private function isStoreKeeper(): bool
    {
        $user = Auth::user();

        return $user->isAdmin()
            || $user->exerce(['storekeeper', 'manager', 'controller', 'finance_manager']);
    }

    /** Traiter une demande pose le droit de son geste : approuver, refuser, servir. */
    private function authorizeKeeper(string $droit): void
    {
        if (!app(\App\Services\PermissionResolver::class)->allows(Auth::user(), $droit)) {
            abort(403, "Seul l'économat peut traiter cette demande.");
        }
    }

    private function authorizeView(StockRequisition $requisition): void
    {
        if (!StockRequisition::query()->visiblesPour(Auth::user())->whereKey($requisition->id)->exists()) {
            abort(403);
        }
    }

    /**
     * Services pour lesquels cette personne demande : ceux dont elle exerce
     * la fonction, directement ou comme chef. Sans service précis (économe,
     * direction, contrôle), elle demande pour « autre ».
     *
     * @return array<string, string>
     */
    private function departementsDe(User $user): array
    {
        // L'administrateur détient tous les droits : il demande pour tout service.
        if ($user->isAdmin()) {
            return StockRequisition::DEPARTMENTS;
        }

        $departments = collect(StockRequisition::DEPARTMENT_ROLES)
            ->filter(fn ($roles) => $user->exerce($roles))
            ->keys()
            ->mapWithKeys(fn ($key) => [$key => StockRequisition::DEPARTMENTS[$key]])
            ->all();

        return $departments ?: ['autre' => StockRequisition::DEPARTMENTS['autre']];
    }

    /**
     * Qui prévenir d'une demande à viser : les chefs du service (pour un
     * restaurant, ceux qui y travaillent). Sans chef, la direction.
     *
     * @return Collection<int, User>
     */
    private function viseurs(StockRequisition $requisition): Collection
    {
        $chefs = User::query()->active()
            ->havingRole(StockRequisition::CHEFS[$requisition->department] ?? ['manager'])
            ->whereKeyNot($requisition->requested_by)
            ->get()
            ->filter(fn ($chef) => $requisition->peutEtreViseePar($chef));

        if ($chefs->isNotEmpty()) {
            return $chefs->values();
        }

        return User::query()->active()->havingRole(['manager'])
            ->whereKeyNot($requisition->requested_by)->get();
    }
}
