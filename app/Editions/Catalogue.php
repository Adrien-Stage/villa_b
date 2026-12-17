<?php

namespace App\Editions;

use App\Models\User;
use App\Services\PermissionResolver;
use App\Support\TenantModules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Le catalogue des éditions : tout ce que l'établissement imprime, réuni en
 * un seul endroit.
 *
 * Deux sortes d'entrées. Les éditions (Edition) sont des registres et des
 * situations que la rubrique produit elle-même, avec leurs filtres. Les
 * éditions spécialisées sont des documents qui ont déjà leur écran — fiches
 * de comptage, procès-verbaux, grand livre — et vers lesquels la rubrique
 * mène. Chacune n'apparaît qu'à qui peut déjà l'ouvrir.
 *
 * Ajouter une édition : écrire sa classe dans App\Editions\Documents, puis
 * l'inscrire ici.
 */
class Catalogue
{
    /** @var list<class-string<Edition>> */
    private const EDITIONS = [
        Documents\SituationJournaliere::class,
        Documents\SituationSynthetique::class,
        Documents\JournalVentes::class,
        Documents\JournalEncaissements::class,
        Documents\ComptesDepotPartenaires::class,
        Documents\RecapEncaissements::class,
        Documents\SessionsCaisse::class,
        Documents\Factures::class,
        Documents\Creances::class,
        Documents\Depenses::class,
        Documents\Arrivees::class,
        Documents\Departs::class,
        Documents\ClientsPresents::class,
        Documents\RegistreVoyageurs::class,
        Documents\EtatChambres::class,
        Documents\FeuilleDeRouteHousekeeping::class,
        Documents\RapportHousekeeping::class,
        Documents\JournalHousekeeping::class,
        Documents\IncidentsHousekeeping::class,
        Documents\EtatMinibars::class,
        Documents\RelevesMinibar::class,
        Documents\RechargementsMinibar::class,
        Documents\VentesRestaurantArticles::class,
        Documents\VentesBoutiqueProduits::class,
        Documents\FichesTechniquesRestaurant::class,
        Documents\Pertes::class,
        Documents\DemandesAchat::class,
        Documents\BonsCommande::class,
        Documents\Fournisseurs::class,
        Documents\HistoriqueLivraisons::class,
        Documents\BonsReception::class,
        Documents\BonsRequisition::class,
        Documents\SortiesHorsEtablissement::class,
        Documents\BonsTransfert::class,
        Documents\EtatStocks::class,
        Documents\MouvementsStock::class,
        Documents\PlanningQuarts::class,
        Documents\RegistreInterventionsTechniques::class,
    ];

    /**
     * Documents qui ont leur propre écran d'impression.
     *
     * @var list<array{famille: string, titre: string, description: string, route: string, droit: string, module?: string}>
     */
    private const SPECIALISEES = [
        ['famille' => Edition::FINANCES, 'titre' => 'Factures clients et fournisseurs',
            'description' => 'Consultez les factures clients et fournisseurs enregistrées par les services.',
            'route' => 'editions.factures.index', 'droit' => 'editions.factures.voir'],
        ['famille' => Edition::FINANCES, 'titre' => 'Grand livre', 'description' => 'Le grand livre général, compte par compte, à imprimer ou exporter depuis la comptabilité.', 'route' => 'accounting.ledger.general', 'droit' => 'accounting.ledger.general'],
        ['famille' => Edition::FINANCES, 'titre' => 'Balance des comptes',
            'description' => 'La balance générale de la période.', 'route' => 'accounting.ledger.balance',
            'droit' => 'accounting.ledger.balance'],
        ['famille' => Edition::FINANCES, 'titre' => 'Journaux comptables',
            'description' => 'Les écritures, journal par journal.', 'route' => 'accounting.ledger.journals',
            'droit' => 'accounting.ledger.journals'],
        ['famille' => Edition::FINANCES, 'titre' => 'Balance âgée des clients',
            'description' => 'Les créances par ancienneté.', 'route' => 'accounting.ledger.aged',
            'droit' => 'accounting.ledger.aged'],
        ['famille' => Edition::FINANCES, 'titre' => 'Tour de contrôle (version imprimable)',
            'description' => "Indicateurs de pilotage de l'établissement.", 'route' => 'analytics.print',
            'droit' => 'analytics.voir', 'module' => 'analytics'],
        ['famille' => Edition::ACHATS, 'titre' => 'Bons de commande (avec / sans prix)', 'description' => 'Consultation et impression des bons de commande fournisseurs en version chiffrée ou sans prix.', 'route' => 'economat.orders.index', 'droit' => 'economat.orders.voir'],
        ['famille' => Edition::ACHATS, 'titre' => 'Fiches de comptage',
            'description' => "Les listes à remplir le jour de l'inventaire, service par service.",
            'route' => 'economat.count_sheets.index', 'droit' => 'economat.count_sheets.voir'],
        ['famille' => Edition::ACHATS, 'titre' => "Procès-verbaux d'inventaire",
            'description' => 'Les inventaires du magasin et leurs procès-verbaux.',
            'route' => 'economat.stock_counts.index', 'droit' => 'economat.stock_counts.voir'],
        ['famille' => Edition::ACHATS, 'titre' => 'Contrôle et ratios (rapport)',
            'description' => 'Le rapport de contrôle des stocks et du food cost.', 'route' => 'economat.control.print',
            'droit' => 'economat.control.voir'],
        ['famille' => Edition::RESTAURATION, 'titre' => 'Fiches techniques du restaurant (Cuisine & Bar)',
            'description' => 'Registre centralisé et fiches détaillées des plats, préparations et cocktails.',
            'route' => 'restaurant.recipes.index', 'droit' => 'restaurant.recipes.voir', 'module' => 'restaurant'],
        ['famille' => Edition::HEBERGEMENT, 'titre' => 'Fiches techniques des chambres',
            'description' => 'Le coût par nuitée et la marge de chaque type de chambre.',
            'route' => 'rooms.cost_sheets.index', 'droit' => 'rooms.cost_sheets.voir'],
        ['famille' => Edition::TECHNIQUE, 'titre' => 'Tableau de bord technique',
            'description' => 'Supervision des demandes et suivi opérationnel des interventions.',
            'route' => 'technique.index', 'droit' => 'technique.voir', 'module' => 'technique'],
        ['famille' => Edition::TECHNIQUE, 'titre' => 'Dépôt et matériels de maintenance',
            'description' => 'Gestion des stocks de pièces détachées et matériels du service technique.',
            'route' => 'technique.depot.index', 'droit' => 'technique.depot.voir', 'module' => 'technique'],
    ];

    /** @return Collection<int, Edition> */
    public function toutes(): Collection
    {
        return collect(self::EDITIONS)->map(fn (string $classe) => app($classe));
    }

    public function trouver(string $cle): ?Edition
    {
        return $this->toutes()->first(fn (Edition $e) => $e->cle() === $cle);
    }

    /** @return Collection<int, Edition> */
    public function pour(?User $user): Collection
    {
        return $this->toutes()->filter(fn (Edition $e) => $e->accessiblePour($user))->values();
    }

    /** @return Collection<int, array{famille: string, titre: string, description: string, url: string}> */
    public function specialiseesPour(?User $user): Collection
    {
        $resolveur = app(PermissionResolver::class);

        return collect(self::SPECIALISEES)
            ->filter(fn (array $s) => Route::has($s['route'])
                && (! isset($s['module']) || TenantModules::has($s['module']))
                && $user !== null && $resolveur->allows($user, $s['droit']))
            ->map(fn (array $s) => $s + ['url' => route($s['route'])])
            ->values();
    }
}
