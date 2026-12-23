<?php

namespace App\Support;

/**
 * Catalogue des droits : une entrée par couple module.action, et les rôles
 * qui la détiennent.
 *
 * Jusqu'ici les droits vivaient éparpillés dans les middlewares « role: » de
 * routes/web.php, dans @role() au fil des vues, et dans la carte des modules
 * par rôle du modèle User. Trois sources, aucune vue d'ensemble, et rien qui
 * permette de dire « le comptable consulte l'économat mais n'y crée pas
 * d'article » sans toucher au code.
 *
 * Ce fichier ne change rien à l'exécution. Il est l'inventaire fidèle de ce
 * que le code fait aujourd'hui — dérivé de la table de routage elle-même, pas
 * recopié à la main — et PermissionCatalogConformityTest interdit qu'il en
 * diverge. Il devient ainsi la base sûre à partir de laquelle la matrice
 * pourra être éditée depuis l'ERP.
 *
 * Convention de nommage : le nom de route, dont le dernier segment est
 * normalisé en verbe métier (voir / creer / modifier / supprimer). Les actions
 * propres au métier — approve, deliver, receive, adjust, export, import —
 * gardent leur nom : ce sont elles qui portent la séparation des tâches.
 *
 * Le manager écrit sur l'hébergement, les statistiques et l'administration.
 * Ailleurs — restauration, boutique, économat, comptabilité — il consulte
 * sans saisir : ces services ont leurs responsables, et le directeur d'hôtel
 * qui saisirait à leur place brouillerait la responsabilité de chacun.
 *
 * Trois exceptions. Valider ou refuser une demande d'achat : ce n'est pas une
 * saisie à la place de l'économe mais la décision de dépense, que la
 * direction se réserve. Créer les restaurants de l'hôtel, leurs salles, et
 * composer leurs équipes : c'est la structure de l'hôtel, non l'exploitation
 * d'un restaurant. Tenir la liste des unités de mesure, que tous les services
 * emploient : c'est un référentiel de l'hôtel, non une saisie de magasin. Le
 * comptage des caisses, lui, est contresigné par la comptabilité seule
 * (CashClosurePolicy).
 *
 * Le responsable financier dirige la comptabilité (il détient les droits du
 * comptable) et fixe les prix de tous les services : grille tarifaire des
 * chambres, packs, partenaires, prestations, carte, boutique, mini-bar — en
 * plus de ceux qui les fixaient déjà. Il encadre l'économat et le contrôle de
 * gestion sans en faire le travail : il valide les demandes d'achat et
 * consulte ce que consulte le contrôleur.
 *
 * Le gabarit n'écrit que les rôles qui reçoivent un droit pour eux-mêmes ;
 * all() le complète de ce que la hiérarchie implique (voir RoleCatalog) : un
 * chef détient les droits de ses membres, et l'administrateur consulte tout.
 *
 * Les rôles d'un droit sont l'INTERSECTION des middlewares « role: » qui
 * gardaient la route, car ils s'empilaient : 54 routes en portaient deux, un
 * groupe large et une garde interne étroite, et chacun devait passer. Les
 * réunir aurait ouvert aux commis ce que le chef seul pouvait faire.
 */
class PermissionCatalog
{
    /**
     * Verbes de route ramenés à un verbe de droit. Ce qui n'y figure pas est
     * une action métier et se conserve tel quel.
     */
    private const VERBES = [
        'index' => 'voir',   'show' => 'voir',   'list' => 'voir',
        'search' => 'voir',  'data' => 'voir',   'print' => 'voir',
        'summary' => 'voir', 'recueil' => 'voir',
        'create' => 'creer', 'store' => 'creer',
        'edit' => 'modifier', 'update' => 'modifier', 'patch' => 'modifier',
        'destroy' => 'supprimer', 'delete' => 'supprimer',
        // « export » et « import » gardent leur nom : extraire une liste de
        // clients n'est pas la consulter, et une importation en masse n'est
        // pas une création. Les fondre dans voir/creer alignerait leurs droits
        // sur les plus larges des deux.
    ];

    /**
     * Droits servis par une route qui écrit — POST, PUT, PATCH ou DELETE.
     *
     * Lire cette qualité dans le nom du droit ne marche pas : « claim »,
     * « produce » ou « periods.lock » écrivent sans le dire, et
     * « accounting.revenue_journal » ne fait que lire sans porter de verbe.
     * La liste est donc dérivée des méthodes HTTP réelles, comme le reste du
     * catalogue l'est de la table de routage, et PermissionCatalogConformityTest
     * interdit qu'elle en diverge.
     *
     * Un droit servi à la fois en GET et en POST compte comme une écriture :
     * c'est le pouvoir le plus large qu'il confère.
     */
    private const ECRITURES = [
        'accounting.cash_reviews.creer',
        'accounting.expenses.creer',
        'accounting.expenses.modifier',
        'accounting.expenses.supprimer',
        'accounting.ledger.accounts.creer',
        'accounting.ledger.analytic.mirror',
        'accounting.ledger.assets.creer',
        'accounting.ledger.entry.creer',
        'accounting.ledger.entry.modifier',
        'accounting.ledger.entry.reverse',
        'accounting.ledger.entry.supprimer',
        'accounting.ledger.entry.validate',
        'accounting.ledger.exchange.import',
        'accounting.ledger.exchange.match',
        'accounting.ledger.exchange.payment',
        'accounting.ledger.fiscal.creer',
        'accounting.ledger.night_audit.run',
        'accounting.ledger.opening.creer',
        'accounting.ledger.periods.lock',
        'accounting.ledger.periods.unlock',
        'accounting.ledger.reconcile',
        'accounting.ledger.reconcile.auto',
        'accounting.ledger.reconcile.undo',
        'accounting.ledger.statutory.close',
        'accounting.ledger.statutory.dsf',
        'accounting.ledger.suppliers.creer',
        'accounting.ledger.suppliers.pay',
        'accounting.ledger.years.open',
        'bookings.approve',
        'bookings.cancel',
        'bookings.cash_register.close.creer',
        'bookings.cash_register.disbursements.creer',
        'bookings.cash_register.open.creer',
        'bookings.handovers.creer',
        'bookings.handovers.take.creer',
        'bookings.checkIn',
        'bookings.checkOut',
        'bookings.minibar.request',
        'invoices.payments.creer',
        'bookings.checkin_code.send',
        'bookings.confirm',
        'bookings.creer',
        'bookings.drafts.save',
        'bookings.drafts.supprimer',
        'bookings.folio.add',
        'bookings.folio.remove',
        'bookings.modifier',
        'bookings.payment.add',
        'customers.creer',
        'customers.import',
        'customers.modifier',
        'economat.categories.creer',
        'economat.categories.modifier',
        'economat.categories.supprimer',
        'economat.classeur.confirm',
        'economat.classeur.import',
        'economat.control.suggestions.creer',
        'economat.external_issues.cancel',
        'economat.external_issues.creer',
        'economat.items.adjust',
        'economat.items.creer',
        'economat.items.import',
        'economat.items.modifier',
        'economat.items.opening',
        'economat.items.policy.modifier',
        'economat.items.supprimer',
        'economat.items.suppliers.link',
        'economat.items.suppliers.unlink',
        'economat.items.transformation.cut',
        'economat.items.zone',
        'economat.items.transformation.open',
        'economat.items.transformation.packagings',
        'economat.orders.cancel',
        'economat.orders.approve',
        'economat.orders.creer',
        'economat.orders.notes',
        'economat.orders.receive',
        'economat.orders.send',
        'economat.orders.transmit',
        'economat.purchase_requests.approve',
        'economat.purchase_requests.cancel',
        'economat.purchase_requests.convert',
        'economat.purchase_requests.creer',
        'economat.purchase_requests.modifier',
        'economat.purchase_requests.reject',
        'economat.receipts.attachments.creer',
        'economat.receipts.attachments.supprimer',
        'economat.receipts.cancel',
        'economat.receipts.creer',
        'economat.receipts.direct.creer',
        'economat.requisitions.approve',
        'economat.requisitions.cancel',
        'economat.requisitions.creer',
        'economat.requisitions.deliver',
        'economat.requisitions.endorse',
        'economat.requisitions.reject',
        'economat.suppliers.creer',
        'economat.suppliers.modifier',
        'economat.suppliers.supprimer',
        'economat.zones.creer',
        'economat.zones.modifier',
        'economat.zones.supprimer',
        'economat.units.creer',
        'economat.units.modifier',
        'economat.units.supprimer',
        'economat.stores.counts.cancel',
        'economat.stores.counts.close',
        'economat.stores.counts.creer',
        'economat.stores.counts.modifier',
        'economat.stores.counts.reject',
        'economat.stores.counts.submit',
        'economat.stores.creer',
        'economat.stores.modifier',
        'economat.stores.supprimer',
        'economat.transfers.cancel',
        'economat.transfers.creer',
        'economat.stock_counts.cancel',
        'economat.stock_counts.close',
        'economat.stock_counts.creer',
        'economat.stock_counts.import',
        'economat.stock_counts.modifier',
        'economat.stock_counts.reject',
        'economat.stock_counts.submit',
        'groups.addRoom',
        'groups.cancel',
        'groups.checkInAll',
        'groups.checkOutAll',
        'groups.creer',
        'groups.folio.add',
        'groups.modifier',
        'groups.payment.add',
        'groups.removeRoom',
        'housekeeping.assignments.creer',
        'housekeeping.available',
        'housekeeping.clean',
        'housekeeping.inspect',
        'housekeeping.issue',
        'housekeeping.ready',
        'housekeeping.reject',
        'housekeeping.resolve_issue',
        'housekeeping.stayover',
        'housekeeping.transmettre_technique',
        'housekeeping.minibar.articles.creer',
        'housekeeping.minibar.articles.modifier',
        'housekeeping.minibar.check',
        'housekeeping.minibar.defective',
        'housekeeping.minibar.depot',
        'housekeeping.minibar.restock',
        'housekeeping.minibar.rooms.modifier',
        'housekeeping.minibar.standards.modifier',
        'housekeeping.teams.creer',
        'planning.affectations.creer',
        'planning.affectations.supprimer',
        'planning.publier',
        'planning.recopier',
        'reception.pos.sales.creer',
        'restaurant.banquets.creer',
        'restaurant.banquets.modifier',
        'restaurant.banquets.payments.creer',
        'restaurant.banquets.status',
        'restaurant.billing.paid',
        'restaurant.billing.unpaid',
        'restaurant.cash_register.close.creer',
        'restaurant.cash_register.disbursements.creer',
        'restaurant.cash_register.open.creer',
        'restaurant.breakfast.serve',
        'restaurant.buffets.close',
        'restaurant.buffets.creer',
        'restaurant.buffets.entries.creer',
        'restaurant.menus.categories.creer',
        'restaurant.menus.categories.modifier',
        'restaurant.menus.categories.supprimer',
        'restaurant.menus.import',
        'restaurant.menus.items.creer',
        'restaurant.menus.items.modifier',
        'restaurant.menus.items.supprimer',
        'restaurant.bar.allocate_volume',
        'restaurant.bar.configure',
        'restaurant.bar.count_bottle',
        'restaurant.bar.open_bottle',
        'restaurant.orders.bar_ready',
        'restaurant.orders.claim',
        'restaurant.orders.creer',
        'restaurant.orders.preparing',
        'restaurant.orders.ready',
        'restaurant.orders.reassign',
        'restaurant.orders.send_to_kitchen',
        'restaurant.orders.served',
        'restaurant.orders.status',
        'restaurant.pantry.categories.creer',
        'restaurant.pantry.categories.modifier',
        'restaurant.pantry.categories.supprimer',
        'restaurant.pantry.import',
        'restaurant.pantry.items.creer',
        'restaurant.pantry.items.modifier',
        'restaurant.pantry.items.receive',
        'restaurant.pantry.items.supprimer',
        'restaurant.pantry.movements.creer',
        'restaurant.recipes.creer',
        'restaurant.recipes.import',
        'restaurant.recipes.modifier',
        'restaurant.recipes.produce',
        'restaurant.recipes.supprimer',
        'restaurant.restaurants.creer',
        'restaurant.restaurants.modifier',
        'restaurant.restaurants.spaces.creer',
        'restaurant.restaurants.spaces.modifier',
        'restaurant.restaurants.team.modifier',
        'restaurant.shifts.close',
        'restaurant.shifts.open',
        'restaurant.stock_counts.cancel',
        'restaurant.stock_counts.close',
        'restaurant.stock_counts.creer',
        'restaurant.stock_counts.modifier',
        'restaurant.stock_counts.reject',
        'restaurant.stock_counts.submit',
        'restaurant.stock_counts.supprimer',
        'restaurant.waste.creer',
        'rooms.cost_sheets.assumptions',
        'rooms.cost_sheets.import',
        'rooms.cost_sheets.items.creer',
        'rooms.cost_sheets.items.modifier',
        'rooms.cost_sheets.items.supprimer',
        'rooms.cost_sheets.starter',
        'rooms.creer',
        'rooms.images.supprimer',
        'rooms.import',
        'rooms.modifier',
        'pilotage.budget.modifier',
        'pilotage.budget.valider',
        'pilotage.forecast.modifier',
        'pilotage.forecast.valider',
        'pilotage.seuils.modifier',
        'rooms.rates.creer',
        'rooms.rates.modifier',
        'rooms.rates.supprimer',
        'rooms.rates.types.modifier',
        'rooms.supprimer',
        'rooms.types.creer',
        'rooms.types.import',
        'rooms.types.modifier',
        'rooms.types.supprimer',
        'rooms.updateStatus',
        'settings.cancellation_policies.creer',
        'settings.cancellation_policies.default',
        'settings.cancellation_policies.modifier',
        'settings.cancellation_policies.supprimer',
        'settings.import',
        'settings.modifier',
        'settings.packages.creer',
        'settings.packages.import',
        'settings.packages.modifier',
        'settings.packages.supprimer',
        'settings.partners.creer',
        'partners.wallet.credit',
        'partners.wallet.debit',
        'partners.wallet.reverse',
        'settings.partners.import',
        'settings.partners.modifier',
        'settings.partners.supprimer',
        'settings.quarts.creer',
        'settings.quarts.modifier',
        'settings.quarts.supprimer',
        'settings.regimes.creer',
        'settings.regimes.modifier',
        'settings.regimes.supprimer',
        'settings.services.creer',
        'settings.services.import',
        'settings.services.modifier',
        'settings.services.supprimer',
        'shop.cash_register.close.creer',
        'shop.cash_register.disbursements.creer',
        'shop.cash_register.open.creer',
        'shop.orders.creer',
        'shop.orders.paid',
        'shop.orders.refund',
        'shop.products.creer',
        'shop.products.import',
        'shop.products.modifier',
        'shop.products.supprimer',
        'shop.scanner.creer',
        'technique.demandes.assign',
        'technique.demandes.cancel',
        'technique.demandes.complete',
        'technique.demandes.submit',
        'technique.demandes.approve',
        'technique.demandes.rework',
        'technique.demandes.creer',
        'technique.demandes.parts',
        'technique.demandes.reopen',
        'technique.demandes.start',
        'technique.demandes.take',
        'technique.equipe.modifier',
        'users.creer',
        'users.modifier',
        'users.resetPassword',
        'users.resendWelcome',
        'users.toggleStatus',
        'rh.dossiers.creer',
        'rh.dossiers.modifier',
        'rh.dossiers.supprimer',
        'rh.dossiers.periodes.cloturer',
        'rh.dossiers.periodes.ouvrir',
        'rh.dossiers.contrats.creer',
        'rh.dossiers.pieces.creer',
        'rh.dossiers.pieces.supprimer',
        'reprise.dossiers.creer',
        'reprise.dossiers.close',
        'reprise.dossiers.supprimer',
        'reprise.carnets.creer',
        'reprise.justificatifs.creer',
        'reprise.justificatifs.supprimer',
        'reprise.pieces.creer',
        'reprise.pieces.modifier',
        'reprise.pieces.import',
        'reprise.pieces.preview',
        'reprise.pieces.valider',
        'reprise.pieces.appliquer',
        'reprise.pieces.appliquer_financier',
        'reprise.pieces.supprimer',
        'reprise.mappings.creer',
        'reprise.mappings.supprimer',
        'reprise.archive.creer',
        // Administration : rôles et droits de l'hôtel, interventions.
        'droits.apercu',
        'droits.exceptions.creer',
        'droits.exceptions.supprimer',
        'droits.modifier',
        'interventions.creer',
        'interventions.terminer',
    ];

    /** Ce droit laisse-t-il seulement consulter ? */
    public static function estLecture(string $permission): bool
    {
        return ! in_array($permission, self::ECRITURES, true);
    }

    /** @return list<string> droits qui écrivent */
    public static function ecritures(): array
    {
        return self::ECRITURES;
    }

    /**
     * Droit correspondant à un nom de route.
     *
     * Partagé avec le test de conformité : la règle de correspondance ne doit
     * exister qu'en un seul endroit, sinon le test cesse de prouver quoi que
     * ce soit.
     */
    public static function permissionForRoute(string $routeName): string
    {
        $droitExplicite = match ($routeName) {
            'editions.dossier', 'editions.dossier.print' => 'editions.voir',
            'editions.dossier.export' => 'editions.export',
            'editions.factures.index', 'editions.factures.show', 'editions.factures.attachment' => 'editions.factures.voir',
            'accounting.ledger.suppliers.advance' => 'accounting.ledger.suppliers.pay',
            'accounting.revenue_journal.export' => 'accounting.revenue_journal',
            'accounting.ledger.entry.create', 'accounting.ledger.entry.store', 'accounting.ledger.entry.invoice_preset', 'accounting.ledger.entry.reverse_redraft' => 'accounting.ledger.entry.creer',
            'accounting.ledger.entry.edit', 'accounting.ledger.entry.update' => 'accounting.ledger.entry.modifier',
            'accounting.ledger.entry.validate' => 'accounting.ledger.entry.validate',
            'accounting.ledger.entry.destroy' => 'accounting.ledger.entry.supprimer',
            'shop.products.labels', 'shop.products.labels.pdf', 'shop.products.qr' => 'shop.products.labels',
            'shop.scanner.session.store', 'shop.scanner.session.poll', 'shop.scanner.show', 'shop.scanner.scan' => 'shop.scanner.creer',
            'analytics.occupancy', 'analytics.clients', 'analytics.rankings', 'analytics.export' => 'analytics.voir',
            'reprise.dossiers.report' => 'reprise.dossiers.voir',
            'reprise.carnets.store' => 'reprise.carnets.creer',
            'reprise.justificatifs.store' => 'reprise.justificatifs.creer',
            'reprise.justificatifs.show' => 'reprise.justificatifs.voir',
            'reprise.justificatifs.destroy' => 'reprise.justificatifs.supprimer',
            'reprise.pieces.store' => 'reprise.pieces.creer',
            'reprise.pieces.import_preview', 'reprise.pieces.import_commit' => 'reprise.pieces.import',
            'reprise.pieces.preview' => 'reprise.pieces.preview',
            'reprise.pieces.resolve' => 'reprise.pieces.modifier',
            'reprise.pieces.validate' => 'reprise.pieces.valider',
            'reprise.pieces.apply', 'reprise.pieces.apply_batch' => 'reprise.pieces.appliquer',
            'reprise.pieces.apply_financial' => 'reprise.pieces.appliquer_financier',
            'reprise.pieces.cancel' => 'reprise.pieces.supprimer',
            'reprise.mappings.template' => 'reprise.mappings.voir',
            'reprise.archive.attachment' => 'reprise.justificatifs.voir',
            default => null,
        };
        if ($droitExplicite !== null) {
            return $droitExplicite;
        }

        $segments = explode('.', $routeName);

        if (count($segments) === 1) {
            return $segments[0].'.voir';
        }

        $action = array_pop($segments);

        return implode('.', $segments).'.'.(self::VERBES[$action] ?? $action);
    }

    /**
     * La configuration de l'établissement que l'administrateur règle.
     * Décrire les chambres de l'hôtel n'est pas l'exploiter.
     */
    private const CONFIGURATION = [
        'rooms.creer', 'rooms.modifier', 'rooms.supprimer', 'rooms.images.supprimer', 'rooms.import',
        'rooms.types.creer', 'rooms.types.modifier', 'rooms.types.supprimer', 'rooms.types.import',
    ];

    /**
     * Les restaurants de l'hôtel et leurs salles, que l'administrateur règle
     * aussi : les décrire n'est pas les exploiter.
     */
    private const CONFIGURATION_RESTAURANTS = [
        'restaurant.restaurants.creer', 'restaurant.restaurants.modifier',
        'restaurant.restaurants.spaces.creer', 'restaurant.restaurants.spaces.modifier',
    ];

    /** Toutes les fonctions de l'établissement, hors administration et support. */
    private const TOUT_LE_PERSONNEL = [
        'accountant', 'cashier', 'controller', 'econome', 'finance_manager', 'housekeeping_leader',
        'housekeeping_staff', 'housekeeping_supervisor', 'manager', 'purchasing_manager', 'reception', 'reception_chief',
        'restaurant_barman', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager', 'restaurant_staff',
        'rh_manager', 'shop_cashier', 'shop_manager', 'storekeeper', 'tech_manager', 'technician',
    ];

    /**
     * Le personnel qui agit dans l'exploitation : tout le personnel, moins le
     * contrôle (contrôleur de gestion, auditeur qualité), qui ne participe pas
     * aux opérations qu'il surveille.
     */
    private const PERSONNEL_OPERATIONNEL = [
        'accountant', 'cashier', 'econome', 'finance_manager', 'housekeeping_leader',
        'housekeeping_staff', 'housekeeping_supervisor', 'manager', 'purchasing_manager', 'reception', 'reception_chief',
        'restaurant_barman', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager', 'restaurant_staff',
        'rh_manager', 'shop_cashier', 'shop_manager', 'storekeeper', 'tech_manager', 'technician',
    ];

    /** Ceux qui planifient le personnel : les chefs de service et la direction. */
    private const CHEFS_DE_SERVICE = [
        'econome', 'finance_manager', 'housekeeping_leader', 'manager', 'purchasing_manager', 'reception_chief',
        'restaurant_chief', 'restaurant_manager', 'shop_manager', 'tech_manager',
    ];

    /**
     * Les quarts de travail de l'hôtel, que l'administrateur règle aussi :
     * les décrire n'est pas planifier le personnel.
     */
    private const CONFIGURATION_QUARTS = [
        'settings.quarts.creer', 'settings.quarts.modifier', 'settings.quarts.supprimer',
        'settings.regimes.creer', 'settings.regimes.modifier', 'settings.regimes.supprimer',
    ];

    /**
     * Paramètres de l'établissement que l'administrateur règle : l'onglet
     * Général seulement (SettingsTabs borne chaque onglet). Tarifs,
     * prestations et partenaires restent des décisions de la direction.
     */
    private const PARAMETRES = ['settings.modifier'];

    /** Le responsable financier : la comptabilité, les tarifs et les prix. */
    public const RESPONSABLE_FINANCIER = 'finance_manager';

    /**
     * Les comptes du personnel, que l'administrateur crée et tient. Avec la
     * configuration, ce sont ses seules écritures : il administre
     * l'application, il ne tient aucun service.
     */
    private const ADMINISTRATION = [
        'users.creer', 'users.modifier', 'users.resetPassword', 'users.resendWelcome', 'users.toggleStatus',
        // Affecter le personnel à l'équipe d'un restaurant, c'est tenir son compte.
        'restaurant.restaurants.team.modifier',
        'droits.modifier', 'droits.apercu', 'droits.exceptions.creer', 'droits.exceptions.supprimer',
        'interventions.creer', 'interventions.terminer',
    ];

    /**
     * Services que l'auditeur qualité consulte pour ses contrôles : fiches de
     * ventes, produits, prestations et services de l'exploitation. Ni la
     * comptabilité, ni les caisses, ni les fiches de coût : le contrôle
     * financier relève du contrôle de gestion. Ni l'export du fichier clients :
     * ses contrôles portent sur les ventes, pas sur les personnes. Ni les
     * brouillons de réservation, travail en cours de la réception.
     */
    private const AUDIT_QUALITE_SERVICES = [
        'agenda', 'bookings', 'customers', 'economat', 'groups', 'housekeeping',
        'invoices', 'reception', 'restaurant', 'rooms', 'shop',
    ];

    private const AUDIT_QUALITE_EXCLUS = [
        'bookings.cash_register.', 'bookings.handovers.', 'shop.cash_register.', 'restaurant.cash_register.', 'rooms.cost_sheets.', 'customers.export',
        'bookings.drafts.',
        // Terminal POS Réception : strictement réservé au service Réception / Front-Office.
        'reception.pos.',
        // Contrôle & ratios, écarts d'inventaire : au contrôle de gestion seul.
        'economat.control.voir', 'economat.control.variances.',
    ];

    /** Catalogues de prestations, rangés dans les paramètres. */
    private const AUDIT_QUALITE_CATALOGUES = ['settings.services.export', 'settings.packages.export'];

    /**
     * Actes exclusifs métier non-dérogeables (Lot 1, Constats S6, S7, S8, S9).
     *
     * L'administrateur informatique ne les détient jamais dans son catalogue,
     * et même une intervention de dépannage ne les lui ouvre pas.
     * Aucune exception individuelle (allow) ne peut lever un refus portant
     * sur ces actes.
     */
    public const ACTES_EXCLUSIFS = [
        // Exclusivités Contrôleur de gestion (Constat S7 & S8)
        'economat.items.adjust',
        'economat.items.opening',
        'economat.items.modifier',
        'economat.items.supprimer',
        'economat.suppliers.modifier',
        'economat.suppliers.supprimer',
        'economat.items.suppliers.link',
        'economat.items.suppliers.unlink',
        'economat.control.variances.voir',
        'economat.control.voir',
        'economat.stock_counts.creer',
        'economat.stock_counts.modifier',
        'economat.stock_counts.import',
        'economat.stock_counts.submit',
        'economat.stores.counts.creer',
        'economat.stores.counts.modifier',
        'economat.stores.counts.submit',
        'restaurant.stock_counts.creer',
        'restaurant.stock_counts.modifier',
        'restaurant.stock_counts.submit',

        // Exclusivités Achats (bons de commande)
        'economat.orders.cancel',
        'economat.orders.send',
        'economat.orders.transmit',

        // Exclusivités Magasinier / Économat (réception physique & mouvements)
        'economat.orders.receive',
        'economat.receipts.creer',
        'economat.receipts.direct.creer',
        'economat.receipts.cancel',
        'economat.external_issues.cancel',
        'economat.external_issues.creer',
        'economat.items.transformation.cut',
        'economat.items.transformation.open',
        'economat.items.transformation.packagings',
        'economat.items.zone',

        // Exclusivités Comptabilité / Finance / RAF
        'accounting.cash_reviews.creer',
        'accounting.expenses.creer',
        'accounting.expenses.modifier',
        'accounting.expenses.supprimer',
        'accounting.ledger.accounts.creer',
        'accounting.ledger.analytic.mirror',
        'accounting.ledger.assets.creer',
        'accounting.ledger.entry.creer',
        'accounting.ledger.entry.modifier',
        'accounting.ledger.entry.reverse',
        'accounting.ledger.entry.supprimer',
        'accounting.ledger.entry.validate',
        'accounting.ledger.exchange.import',
        'accounting.ledger.exchange.match',
        'accounting.ledger.exchange.payment',
        'accounting.ledger.fiscal.creer',
        'accounting.ledger.night_audit.run',
        'accounting.ledger.opening.creer',
        'accounting.ledger.periods.lock',
        'accounting.ledger.periods.unlock',
        'accounting.ledger.reconcile',
        'accounting.ledger.reconcile.auto',
        'accounting.ledger.reconcile.undo',
        'accounting.ledger.statutory.close',
        'accounting.ledger.statutory.dsf',
        'accounting.ledger.suppliers.creer',
        'accounting.ledger.suppliers.pay',
        'accounting.ledger.years.open',
        'pilotage.budget.modifier',
        'pilotage.budget.valider',
        'pilotage.forecast.modifier',
        'pilotage.forecast.valider',
        'pilotage.seuils.modifier',

        // Validation / Clôture inventaire (Constat S8 - Exclusivité RAF)
        'economat.stock_counts.close',
        'economat.stock_counts.reject',
        'economat.stock_counts.cancel',
        'economat.stores.counts.close',
        'economat.stores.counts.reject',
        'economat.stores.counts.cancel',
        'restaurant.stock_counts.close',
        'restaurant.stock_counts.reject',
        'restaurant.stock_counts.cancel',

        // Caisses opérationnelles
        'bookings.cash_register.close.creer',
        'bookings.cash_register.disbursements.creer',
        'bookings.cash_register.open.creer',
        'restaurant.cash_register.close.creer',
        'restaurant.cash_register.open.creer',
        'shop.cash_register.close.creer',
        'shop.cash_register.open.creer',

        // Terminal POS Réception (exclusivité Réception / Front-Office)
        'reception.pos.history',
        'reception.pos.receipt',
        'reception.pos.sales.creer',
        'reception.pos.voir',

        // Application financière & à-nouveaux de reprise (exclusivité Comptabilité / Finance)
        'reprise.pieces.appliquer_financier',
    ];

    /**
     * Actes strictement non-dérogeables (Lot 1, Constats S6, S7, S8, S9).
     *
     * Un refus posé sur ces actes ne peut être levé par aucune exception locale
     * de l'établissement (Constat S9). De même, un refus posé par la console
     * ERP (ORIGINE_ERP) prime toujours sur une exception locale.
     */
    public const NON_DEROGEABLES = [
        // Exclusivités de contrôle de gestion (Constat S7 & S8)
        'economat.items.adjust',
        'economat.items.opening',
        'economat.items.modifier',
        'economat.items.supprimer',
        'economat.suppliers.modifier',
        'economat.suppliers.supprimer',
        'economat.items.suppliers.link',
        'economat.items.suppliers.unlink',
        'economat.control.variances.voir',
        'economat.control.voir',
        'economat.stock_counts.submit',
        'economat.stores.counts.submit',
        'restaurant.stock_counts.submit',

        // Validation / Clôture inventaire (Constat S8)
        'economat.stock_counts.close',
        'economat.stock_counts.reject',
        'economat.stores.counts.close',
        'economat.stores.counts.reject',
        'restaurant.stock_counts.close',
        'restaurant.stock_counts.reject',

        // Écritures comptables réservées
        'accounting.ledger.accounts.creer',
        'accounting.ledger.assets.creer',
        'accounting.ledger.entry.creer',
        'accounting.ledger.entry.modifier',
        'accounting.ledger.entry.reverse',
        'accounting.ledger.entry.supprimer',
        'accounting.ledger.entry.validate',
        'accounting.ledger.exchange.import',
        'accounting.ledger.exchange.match',
        'accounting.ledger.exchange.payment',
        'accounting.ledger.fiscal.creer',
        'accounting.ledger.periods.lock',
        'accounting.ledger.periods.unlock',
        'accounting.ledger.reconcile',
        'accounting.ledger.statutory.close',
        'accounting.ledger.statutory.dsf',
        'accounting.ledger.suppliers.pay',
        'accounting.ledger.years.open',
        'accounting.cash_reviews.creer',
        'pilotage.budget.valider',
        'pilotage.forecast.valider',

        // Terminal POS Réception (exclusivité Réception / Front-Office)
        'reception.pos.history',
        'reception.pos.receipt',
        'reception.pos.sales.creer',
        'reception.pos.voir',

        // Application financière & à-nouveaux de reprise (exclusivité Comptabilité / Finance)
        'reprise.pieces.appliquer_financier',
    ];

    /** Indique si un droit est strictement non dérogeable */
    public static function estNonDerogeable(string $permission): bool
    {
        return in_array($permission, self::NON_DEROGEABLES, true);
    }

    /** Indique si un droit relève de l'administration technique et informatique */
    public static function estDroitAdmin(string $droit): bool
    {
        $prefix = explode('.', $droit)[0];

        if (in_array($prefix, ['users', 'droits', 'audit', 'interventions', 'support', 'technique', 'test-popup'], true)) {
            return true;
        }

        if (str_starts_with($droit, 'settings.')) {
            return true;
        }

        if (in_array($droit, self::CONFIGURATION, true)
            || in_array($droit, self::CONFIGURATION_RESTAURANTS, true)
            || in_array($droit, self::CONFIGURATION_QUARTS, true)
            || in_array($droit, self::ADMINISTRATION, true)) {
            return true;
        }

        return false;
    }

    /** @var array<string, list<string>>|null */
    private static ?array $complet = null;

    /**
     * @return array<string, list<string>> droit => rôles qui le détiennent,
     *                                     hiérarchie comprise
     */
    public static function all(): array
    {
        return self::$complet ??= self::completer(self::gabarit());
    }

    /**
     * Le gabarit, complété de ce que la hiérarchie et les fonctions de
     * contrôle impliquent :
     *  - un chef détient les droits de ses membres, en chaîne ;
     *  - l'administrateur détient les droits techniques et administratifs,
     *    consulte l'exploitation (hors exclusivités contrôle), et n'écrit
     *    dans l'exploitation que sous intervention déclarée (Constat S6) ;
     *  - le responsable financier consulte ce que consulte le contrôle de
     *    gestion ;
     *  - le support de l'éditeur consulte tout, sans rien extraire ;
     *  - le contrôleur de gestion assure l'audit qualité et conformité.
     *
     * @param  array<string, list<string>>  $gabarit
     * @return array<string, list<string>>
     */
    private static function completer(array $gabarit): array
    {
        $complet = [];

        foreach ($gabarit as $droit => $roles) {
            $roles = RoleCatalog::avecCeuxQuiLesIncluent($roles);

            // Attribution des droits à l'administrateur (Constat S6) :
            // 1. Administration des comptes, de la sécurité, des droits et technique
            // 2. Configuration et maintenance
            // 3. Consultation de l'exploitation (hors exclusivités de contrôle de gestion)
            // L'administrateur n'a aucun droit d'écriture sur l'exploitation dans le gabarit.
            if (self::estDroitAdmin($droit)) {
                $roles[] = RoleCatalog::ADMIN;
            } elseif (self::estLecture($droit)
                && ! in_array($droit, ['economat.control.voir', 'economat.control.variances.voir'], true)
                && ! str_starts_with($droit, 'reception.pos.')) {
                $roles[] = RoleCatalog::ADMIN;
            }

            // L'audit qualité est fusionné avec le contrôle de gestion
            if (self::pourAuditQualite($droit)) {
                $roles[] = DutySegregation::CONTROLE_DE_GESTION;
            }

            // Le responsable financier consulte tout ce que consulte le
            // contrôle de gestion : les chiffres de tous les services. Il
            // encadre le contrôleur sans en prendre le rôle, qui ne se cumule
            // avec aucun rôle opérationnel (DutySegregation).
            if (in_array(DutySegregation::CONTROLE_DE_GESTION, $roles, true) && self::estLecture($droit)) {
                $roles[] = self::RESPONSABLE_FINANCIER;
            }

            // Le support diagnostique : il consulte, sans extraire de fichier
            // ni écrire. Le terminal POS Réception et les justificatifs RH
            // confidentiels restent strictement protégés.
            if (self::estLecture($droit) && ! str_ends_with($droit, '.export')
                && ! str_starts_with($droit, 'reception.pos.')
                && ! str_starts_with($droit, 'rh.dossiers.pieces.')
                && ! str_starts_with($droit, 'reprise.justificatifs.')) {
                $roles[] = RoleCatalog::SUPPORT;
            }

            $roles = array_values(array_unique($roles));
            sort($roles);
            $complet[$droit] = $roles;
        }

        return $complet;
    }

    private static function pourAuditQualite(string $droit): bool
    {
        if (in_array($droit, self::AUDIT_QUALITE_CATALOGUES, true)) {
            return true;
        }

        if (! self::estLecture($droit)
            || ! in_array(explode('.', $droit)[0], self::AUDIT_QUALITE_SERVICES, true)) {
            return false;
        }

        foreach (self::AUDIT_QUALITE_EXCLUS as $exclu) {
            if (str_starts_with($droit, $exclu)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Droits de chaque module de l'établissement (TenantModules), par le
     * préfixe de leur nom. Une rubrique du menu apparaît à qui détient au
     * moins un de ces droits (User::hasModuleAccess).
     */
    private const PREFIXES_DES_MODULES = [
        'hebergement' => ['rooms', 'bookings', 'groups', 'customers', 'reception', 'agenda'],
        'reservations' => ['bookings', 'groups', 'agenda'],
        'clients' => ['customers'],
        'housekeeping' => ['housekeeping'],
        'restaurant' => ['restaurant'],
        'economat' => ['economat'],
        'shop' => ['shop'],
        'boutique' => ['shop'],
        'comptabilite' => ['accounting'],
        'accounting' => ['accounting'],
        'ledger' => ['accounting'],
        'analytics' => ['analytics'],
        'utilisateurs' => ['users'],
        'parametres' => ['settings'],
        'technique' => ['technique'],
        'rh' => ['rh'],
    ];

    /** @return list<string> droits du module ; vide pour un module sans droit catalogué */
    public static function droitsDuModule(string $module): array
    {
        $prefixes = self::PREFIXES_DES_MODULES[$module] ?? null;

        if ($prefixes === null) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::all()),
            static fn (string $droit): bool => in_array(explode('.', $droit)[0], $prefixes, true)
        ));
    }

    /** @return list<string> droits de configuration de l'établissement */
    public static function configuration(): array
    {
        return self::CONFIGURATION;
    }

    /**
     * Écritures d'administration : configuration, comptes et droits.
     * L'administrateur détient aussi toutes les autres ; celles-là ne sont
     * pas des opérations métier et ne portent pas sa marque au journal.
     *
     * @return list<string>
     */
    public static function ecrituresDeLAdministrateur(): array
    {
        return [...self::CONFIGURATION, ...self::CONFIGURATION_RESTAURANTS, ...self::CONFIGURATION_QUARTS, ...self::PARAMETRES, ...self::ADMINISTRATION];
    }

    /**
     * Rôles qui reçoivent chaque droit pour eux-mêmes.
     *
     * @return array<string, list<string>>
     */
    private static function gabarit(): array
    {
        return [
            // ── Restauration ──
            // Restaurants multiples : la direction crée les restaurants et
            // leurs salles ; le responsable de restaurant compose l'équipe des
            // restaurants où il travaille.
            'restaurant.restaurants.voir' => ['controller', 'manager', 'restaurant_manager'],
            'restaurant.restaurants.creer' => ['manager'],
            'restaurant.restaurants.modifier' => ['manager'],
            'restaurant.restaurants.spaces.creer' => ['manager'],
            'restaurant.restaurants.spaces.modifier' => ['manager'],
            'restaurant.restaurants.team.modifier' => ['manager', 'restaurant_manager'],
            // Chaque restaurant a son bar : les boissons s'y préparent.
            'restaurant.bar.voir' => ['controller', 'finance_manager', 'manager', 'restaurant_barman', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager', 'restaurant_staff'],
            'restaurant.bar.bottles.voir' => ['controller', 'finance_manager', 'manager', 'restaurant_barman', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.bar.depot.voir' => ['controller', 'finance_manager', 'manager', 'restaurant_barman', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.bar.menu.voir' => ['controller', 'finance_manager', 'manager', 'restaurant_barman', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.bar.sales.voir' => ['controller', 'finance_manager', 'manager', 'restaurant_barman', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.bar.open_bottle' => ['restaurant_barman', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.bar.configure' => ['restaurant_barman', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.bar.count_bottle' => ['restaurant_chief', 'restaurant_manager'],
            'restaurant.bar.allocate_volume' => ['restaurant_barman', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.orders.bar_ready' => ['restaurant_barman', 'restaurant_staff'],
            // Buffet au forfait : le responsable ouvre le service, la caisse
            // enregistre les entrées.
            'restaurant.buffets.voir' => ['cashier', 'controller', 'manager', 'restaurant_chief', 'restaurant_staff'],
            'restaurant.buffets.creer' => ['restaurant_manager'],
            'restaurant.buffets.entries.creer' => ['cashier'],
            'restaurant.buffets.close' => ['restaurant_manager'],
            // Banquets : le responsable du restaurant et la réception (demandes sur place
            // ou par téléphone) consultent les disponibilités et établissent les devis ;
            // l'acompte et le solde s'encaissent au restaurant ou à la caisse réception.
            'restaurant.banquets.voir' => ['cashier', 'controller', 'manager', 'reception', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.banquets.creer' => ['reception', 'restaurant_manager'],
            'restaurant.banquets.modifier' => ['reception', 'restaurant_manager'],
            'restaurant.banquets.status' => ['reception', 'restaurant_manager'],
            'restaurant.banquets.payments.creer' => ['cashier', 'reception'],
            'restaurant.billing.paid' => ['cashier'],
            // Caisse du restaurant : le caissier, et le responsable de
            // restaurant qui l'inclut, s'il faut encaisser à sa place.
            'restaurant.cash_register.voir' => ['cashier', 'controller', 'manager'],
            // Les écrans d'ouverture et de comptage se consultent comme le
            // reste du restaurant ; seul le titulaire y enregistre.
            'restaurant.cash_register.open' => ['cashier', 'manager'],
            'restaurant.cash_register.open.creer' => ['cashier'],
            'restaurant.cash_register.close' => ['cashier', 'manager'],
            'restaurant.cash_register.close.creer' => ['cashier'],
            'restaurant.cash_register.disbursements.creer' => ['cashier'],
            'restaurant.billing.receipt' => ['cashier', 'controller', 'manager', 'reception'],
            'restaurant.billing.unpaid' => ['cashier'],
            'restaurant.billing.voir' => ['cashier', 'controller', 'manager', 'reception'],
            'restaurant.breakfast.serve' => ['restaurant_staff'],
            'restaurant.breakfast.voir' => ['cashier', 'controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_staff'],
            'restaurant.kitchen.voir' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_staff'],
            'restaurant.menus.categories.creer' => ['restaurant_chief', 'restaurant_manager'],
            'restaurant.menus.categories.modifier' => ['restaurant_chief', 'restaurant_manager'],
            'restaurant.menus.categories.supprimer' => ['restaurant_chief', 'restaurant_manager'],
            'restaurant.menus.export' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager', 'restaurant_staff'],
            'restaurant.menus.import' => ['restaurant_chief', 'restaurant_manager'],
            'restaurant.menus.items.creer' => ['restaurant_chief', 'restaurant_manager'],
            // Le responsable financier fixe aussi les prix de la carte.
            'restaurant.menus.items.modifier' => ['finance_manager', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.menus.items.supprimer' => ['restaurant_chief', 'restaurant_manager'],
            'restaurant.menus.voir' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager', 'restaurant_staff'],
            'restaurant.orders.claim' => ['restaurant_staff'],
            'restaurant.orders.creer' => ['restaurant_staff'],
            'restaurant.orders.preparing' => ['restaurant_chief', 'restaurant_cook'],
            'restaurant.orders.ready' => ['restaurant_chief', 'restaurant_cook'],
            'restaurant.orders.reassign' => ['restaurant_manager'],
            'restaurant.orders.send_to_kitchen' => ['restaurant_staff'],
            'restaurant.orders.served' => ['restaurant_staff'],
            'restaurant.orders.status' => ['restaurant_manager'],
            'restaurant.orders.voir' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_staff'],
            'restaurant.pantry.categories.creer' => ['restaurant_chief'],
            'restaurant.pantry.categories.modifier' => ['restaurant_chief'],
            'restaurant.pantry.categories.supprimer' => ['restaurant_chief'],
            'restaurant.pantry.export' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook'],
            'restaurant.pantry.import' => ['restaurant_chief'],
            'restaurant.pantry.items.creer' => ['restaurant_chief'],
            'restaurant.pantry.items.modifier' => ['restaurant_chief'],
            'restaurant.pantry.items.receive' => ['restaurant_chief'],
            'restaurant.pantry.items.supprimer' => ['restaurant_chief'],
            'restaurant.pantry.movements.creer' => ['restaurant_chief'],
            'restaurant.pantry.voir' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager'],
            'restaurant.recipes.creer' => ['restaurant_chief'],
            'restaurant.recipes.export' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook'],
            'restaurant.recipes.import' => ['restaurant_chief'],
            'restaurant.recipes.modifier' => ['restaurant_chief'],
            'restaurant.recipes.produce' => ['restaurant_chief'],
            'restaurant.recipes.supprimer' => ['restaurant_chief'],
            'restaurant.recipes.voir' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager'],
            'restaurant.shifts.close' => ['restaurant_staff'],
            'restaurant.shifts.open' => ['restaurant_staff'],
            'restaurant.stock_counts.cancel' => ['controller', 'manager'],
            'restaurant.stock_counts.close' => ['manager'],
            'restaurant.stock_counts.creer' => ['controller'],
            'restaurant.stock_counts.modifier' => ['controller'],
            'restaurant.stock_counts.reject' => ['manager'],
            'restaurant.stock_counts.submit' => ['controller'],
            'restaurant.stock_counts.supprimer' => ['controller', 'manager'],
            'restaurant.stock_counts.voir' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager'],
            'restaurant.consumption.voir' => ['controller', 'manager', 'restaurant_chief', 'restaurant_manager'],
            'restaurant.waste.creer' => ['restaurant_chief', 'restaurant_cook'],
            'restaurant.waste.voir' => ['controller', 'manager', 'restaurant_chief', 'restaurant_cook', 'restaurant_staff'],

            // ── Comptabilité ──
            'accounting.cash' => ['accountant', 'manager'],
            'accounting.cash_reviews' => ['accountant', 'manager'],
            'accounting.cash_reviews.creer' => ['accountant'],
            'accounting.expenses' => ['accountant', 'manager'],
            'accounting.expenses.creer' => ['accountant'],
            'accounting.expenses.modifier' => ['accountant'],
            'accounting.expenses.supprimer' => ['accountant'],
            'accounting.income_statement' => ['accountant', 'manager'],
            'accounting.journal' => ['accountant', 'manager'],
            'accounting.ledger.accounts' => ['accountant', 'manager'],
            'accounting.ledger.accounts.creer' => ['accountant'],
            'accounting.ledger.aged' => ['accountant', 'manager'],
            'accounting.ledger.analytic' => ['accountant', 'manager'],
            'accounting.ledger.analytic.margins' => ['accountant', 'manager'],
            'accounting.ledger.analytic.mirror' => ['accountant'],
            'accounting.ledger.assets.voir' => ['accountant', 'manager'],
            'accounting.ledger.assets.creer' => ['accountant'],
            'accounting.ledger.auxiliary' => ['accountant', 'manager'],
            'accounting.ledger.auxiliary.ledger' => ['accountant', 'manager'],
            'accounting.ledger.balance' => ['accountant', 'manager'],
            'accounting.ledger.entry' => ['accountant', 'manager'],
            'accounting.ledger.entry.creer' => ['accountant'],
            'accounting.ledger.entry.modifier' => ['accountant'],
            'accounting.ledger.entry.reverse' => ['accountant'],
            'accounting.ledger.entry.supprimer' => ['accountant'],
            'accounting.ledger.entry.validate' => ['accountant'],
            'accounting.ledger.exchange.voir' => ['accountant', 'manager'],
            'accounting.ledger.exchange.import' => ['accountant'],
            'accounting.ledger.exchange.match' => ['accountant'],
            'accounting.ledger.exchange.payment' => ['accountant'],
            'accounting.ledger.fiscal.voir' => ['accountant', 'manager'],
            'accounting.ledger.fiscal.creer' => ['accountant'],
            'accounting.ledger.fiscal.export' => ['accountant', 'manager'],
            'accounting.ledger.general' => ['accountant', 'manager'],
            'accounting.ledger.journals' => ['accountant', 'manager'],
            'accounting.ledger.night_audit' => ['accountant', 'manager'],
            'accounting.ledger.night_audit.run' => ['accountant'],
            'accounting.ledger.opening' => ['accountant', 'manager'],
            'accounting.ledger.opening.creer' => ['accountant'],
            'accounting.ledger.periods' => ['accountant', 'manager'],
            'accounting.ledger.periods.lock' => ['accountant'],
            'accounting.ledger.periods.unlock' => ['accountant'],
            'accounting.ledger.reconcile' => ['accountant'],
            'accounting.ledger.reconcile.auto' => ['accountant'],
            'accounting.ledger.reconcile.undo' => ['accountant'],
            'accounting.ledger.statutory.close' => ['accountant'],
            'accounting.ledger.statutory.dsf' => ['accountant'],
            'accounting.ledger.statutory.export' => ['accountant', 'manager'],
            'accounting.ledger.statutory.voir' => ['accountant', 'manager'],
            'accounting.ledger.suppliers' => ['accountant', 'manager'],
            'accounting.ledger.suppliers.creer' => ['accountant'],
            'accounting.ledger.suppliers.pay' => ['accountant'],
            'accounting.ledger.suppliers.voir' => ['accountant', 'controller', 'manager'],
            'accounting.ledger.voir' => ['accountant', 'controller', 'manager'],
            'accounting.ledger.withholding' => ['accountant', 'manager'],
            'accounting.ledger.years.open' => ['accountant'],
            'accounting.receivables' => ['accountant', 'manager'],
            // Journal des encaissements : consultation, comme le reste du module.
            'accounting.revenue_journal' => ['accountant', 'controller', 'manager'],
            'accounting.voir' => ['accountant', 'controller', 'manager'],

            // ── Réservations ──
            'bookings.approve' => ['manager'],
            'bookings.cancel' => ['manager', 'reception'],
            'bookings.cancellation_receipt' => ['controller', 'manager', 'reception'],
            'bookings.cash_register.close' => ['manager', 'reception'],
            'bookings.cash_register.close.creer' => ['manager', 'reception'],
            'bookings.cash_register.disbursements.creer' => ['manager', 'reception'],
            'bookings.cash_register.open' => ['manager', 'reception'],
            'bookings.cash_register.open.creer' => ['manager', 'reception'],
            'bookings.cash_register.voir' => ['controller', 'manager', 'reception'],
            // Passation de service : le réceptionniste remet le tiroir en fin
            // de quart et reprend celui de son collègue. La comptabilité, qui
            // contrôle les caisses, relit les passations.
            'bookings.handovers.voir' => ['accountant', 'controller', 'manager', 'reception'],
            'bookings.handovers.creer' => ['manager', 'reception'],
            'bookings.handovers.take' => ['manager', 'reception'],
            'bookings.handovers.take.creer' => ['manager', 'reception'],
            'bookings.checkIn' => ['manager', 'reception'],
            'bookings.checkOut' => ['manager', 'reception'],
            // Au départ, la réception demande le relevé du mini-bar avant de
            // clore la note.
            'bookings.minibar.request' => ['manager', 'reception'],
            'bookings.checkin_code.send' => ['manager', 'reception'],
            'bookings.confirm' => ['manager', 'reception'],
            'bookings.creer' => ['manager', 'reception'],
            'bookings.drafts.continue' => ['manager', 'reception'],
            'bookings.drafts.resume' => ['manager', 'reception'],
            'bookings.drafts.save' => ['manager', 'reception'],
            'bookings.drafts.supprimer' => ['manager', 'reception'],
            'bookings.drafts.voir' => ['controller', 'manager', 'reception'],
            'bookings.folio.add' => ['manager', 'reception'],
            'bookings.folio.remove' => ['manager', 'reception'],
            'bookings.modifier' => ['manager', 'reception'],
            'bookings.payment.add' => ['manager', 'reception'],
            'bookings.voir' => ['controller', 'manager', 'reception'],

            // ── Économat ──
            'economat.categories.creer' => ['purchasing_manager'],
            'economat.categories.modifier' => ['purchasing_manager'],
            'economat.categories.supprimer' => ['purchasing_manager'],
            'economat.categories.voir' => ['controller', 'manager', 'purchasing_manager'],
            // Classeur Excel d'un magasin : tous ceux qui suivent le stock le
            // lisent et l'exportent ; seul le service achats l'importe et le confirme.
            'economat.classeur.confirm' => ['purchasing_manager'],
            'economat.classeur.export' => ['controller', 'manager', 'purchasing_manager'],
            'economat.classeur.import' => ['purchasing_manager'],
            'economat.classeur.voir' => ['controller', 'manager', 'purchasing_manager'],
            'economat.control.suggestions.creer' => ['econome', 'purchasing_manager'],
            'economat.count_sheets.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.control.suggestions.voir' => ['controller', 'econome', 'manager', 'purchasing_manager'],
            'economat.control.variances.voir' => ['controller'],
            'economat.control.voir' => ['controller'],
            // Sortie de matériel hors de l'établissement : l'économe la valide.
            'economat.external_issues.cancel' => ['econome'],
            'economat.external_issues.creer' => ['econome'],
            'economat.external_issues.export' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.external_issues.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.items.adjust' => ['controller'],
            'economat.items.creer' => ['purchasing_manager'],
            'economat.items.export' => ['controller', 'manager', 'purchasing_manager'],
            'economat.items.import' => ['purchasing_manager'],
            'economat.items.modifier' => ['controller'],
            'economat.items.opening' => ['controller'],
            'economat.items.policy.modifier' => ['controller', 'econome', 'manager', 'purchasing_manager'],
            'economat.items.supprimer' => ['controller'],
            // Le prix d'un article chez un fournisseur : seul le contrôleur
            // de gestion le modifie ou le délie (Constat S7).
            'economat.items.suppliers.link' => ['controller'],
            'economat.items.suppliers.unlink' => ['controller'],
            'economat.items.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            // Transformation : l'économe définit les conditionnements ; le
            // magasinier peut aussi ouvrir un carton ou un paquet.
            'economat.items.transformation.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.items.transformation.packagings' => ['purchasing_manager'],
            'economat.items.transformation.open' => ['econome', 'storekeeper'],
            // La découpe vers le garde-manger : l'économe la saisit, en présence du chef.
            'economat.items.transformation.cut' => ['econome'],
            // Ranger la marchandise : l'économat déplace un article d'une zone à l'autre.
            'economat.items.zone' => ['econome'],
            'economat.cuts.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            // Le responsable des achats commande ; l'économat réceptionne. Tout
            // bon naît d'une demande d'achat approuvée : le bon saisi de toutes
            // pièces, qui engagerait une dépense sans approbation, n'est plus
            // ouvert qu'à l'administrateur.
            'economat.orders.approve' => ['finance_manager', 'manager', 'purchasing_manager'],
            'economat.orders.cancel' => ['purchasing_manager'],
            'economat.orders.creer' => ['purchasing_manager'],
            'economat.orders.export' => ['controller', 'manager', 'purchasing_manager'],
            'economat.orders.fournisseurs' => ['manager', 'purchasing_manager'],
            'economat.orders.notes' => ['purchasing_manager'],
            'economat.orders.receive' => ['econome', 'storekeeper'],
            'economat.orders.send' => ['purchasing_manager'],
            // Le bon parvenu sans email (main propre, téléphone) : même acte qu'un envoi.
            'economat.orders.transmit' => ['purchasing_manager'],
            'economat.orders.voir' => ['controller', 'finance_manager', 'manager', 'purchasing_manager'],
            // Le journal des mouvements : qui consulte le stock le lit.
            'economat.movements.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.movements.export' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            // Le droit ouvre la décision, mais l'étape courante et le rôle
            // exact sont aussi vérifiés par le service de circuit.
            'economat.purchase_requests.approve' => ['controller', 'finance_manager', 'manager', 'purchasing_manager'],
            // Seuls les acteurs du circuit d'approvisionnement (économat, achats, direction)
            // saisissent ou consultent des demandes d'achat : les services expriment leurs
            // besoins via les demandes à l'économat (réquisitions), puis l'économe émet
            // une demande d'achat en cas d'indisponibilité de stock.
            'economat.purchase_requests.cancel' => ['econome', 'manager', 'purchasing_manager'],
            'economat.purchase_requests.convert' => ['purchasing_manager'],
            'economat.purchase_requests.creer' => ['econome', 'manager', 'purchasing_manager'],
            // Comparer les fournisseurs d'un article en saisissant une demande.
            'economat.purchase_requests.fournisseurs' => ['manager', 'purchasing_manager'],
            'economat.purchase_requests.modifier' => ['purchasing_manager'],
            'economat.purchase_requests.reject' => ['controller', 'finance_manager', 'manager', 'purchasing_manager'],
            'economat.purchase_requests.voir' => ['controller', 'finance_manager', 'econome', 'manager', 'purchasing_manager'],
            // Bordereaux de livraison : qui réceptionne les joint ; l'économe
            // seul les retire, et ils partent à la corbeille.
            'economat.receipts.attachments.creer' => ['econome', 'storekeeper'],
            'economat.receipts.attachments.supprimer' => ['econome'],
            'economat.receipts.attachments.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.receipts.cancel' => ['econome'],
            'economat.receipts.creer' => ['econome', 'storekeeper'],
            // Recevoir sans commande engage une dépense : c'est l'économe qui
            // en décide, pas le responsable des achats (qui commande mais ne réceptionne pas).
            'economat.receipts.direct.creer' => ['econome'],
            // Le responsable des achats suit les livraisons de ses commandes.
            'economat.receipts.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.receipts.export' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.requisitions.approve' => ['econome'],
            // Chaque membre d'un service demande ; son chef vise avant l'économat.
            'economat.requisitions.cancel' => ['econome', 'housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'reception', 'restaurant_barman', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager', 'restaurant_staff', 'shop_cashier', 'shop_manager', 'tech_manager', 'technician'],
            'economat.requisitions.creer' => ['accountant', 'econome', 'housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'reception', 'restaurant_barman', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager', 'restaurant_staff', 'shop_cashier', 'shop_manager', 'tech_manager', 'technician'],
            'economat.requisitions.deliver' => ['econome', 'storekeeper'],
            'economat.requisitions.endorse' => ['finance_manager', 'housekeeping_leader', 'manager', 'reception_chief', 'restaurant_chief', 'restaurant_manager', 'shop_manager', 'tech_manager'],
            'economat.requisitions.reject' => ['econome'],
            'economat.requisitions.voir' => ['accountant', 'controller', 'econome', 'housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager', 'purchasing_manager', 'reception', 'restaurant_barman', 'restaurant_chief', 'restaurant_cook', 'restaurant_manager', 'restaurant_staff', 'shop_cashier', 'shop_manager', 'storekeeper', 'tech_manager', 'technician'],
            // Extraire une liste n'est pas la consulter : droit distinct.
            'economat.requisitions.export' => ['controller', 'econome', 'housekeeping_leader', 'manager', 'purchasing_manager', 'reception', 'restaurant_chief', 'restaurant_manager', 'shop_manager', 'storekeeper', 'tech_manager'],
            // Le fichier des fournisseurs : les achats créent, le contrôle modifie et supprime.
            'economat.suppliers.creer' => ['purchasing_manager'],
            'economat.suppliers.modifier' => ['controller'],
            'economat.suppliers.supprimer' => ['controller'],
            // Le comptable rapproche et paie les factures fournisseurs : il lit leur fiche.
            'economat.suppliers.voir' => ['accountant', 'controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            // Les unités de mesure des articles, employées dans tout le PMS :
            // un référentiel de l'hôtel que l'économe et la direction tiennent.
            'economat.units.creer' => ['econome', 'manager', 'purchasing_manager'],
            'economat.units.modifier' => ['econome', 'manager', 'purchasing_manager'],
            'economat.units.supprimer' => ['econome', 'manager', 'purchasing_manager'],
            // Les zones de rangement : l'économat et la direction.
            'economat.zones.creer' => ['econome', 'manager'],
            'economat.zones.modifier' => ['econome', 'manager'],
            'economat.zones.supprimer' => ['econome', 'manager'],
            'economat.stores.counts.cancel' => ['controller', 'manager'],
            'economat.stores.counts.close' => ['manager'],
            'economat.stores.counts.creer' => ['controller'],
            'economat.stores.counts.modifier' => ['controller'],
            'economat.stores.counts.reject' => ['manager'],
            'economat.stores.counts.submit' => ['controller'],
            'economat.stores.counts.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.stores.creer' => ['econome'],
            'economat.stores.modifier' => ['econome'],
            'economat.stores.supprimer' => ['econome'],
            'economat.stores.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            // Le bon de transfert vers un dépôt de l'économat : le même geste
            // qu'une livraison sur demande, sans demande. L'économe seul annule.
            'economat.transfers.cancel' => ['econome'],
            'economat.transfers.creer' => ['econome', 'storekeeper'],
            'economat.transfers.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.stock_counts.cancel' => ['controller', 'manager'],
            'economat.stock_counts.close' => ['manager'],
            'economat.stock_counts.creer' => ['controller'],
            // Le fichier de comptage : qui compte le télécharge et l'importe.
            'economat.stock_counts.export' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.stock_counts.import' => ['controller'],
            'economat.stock_counts.modifier' => ['controller'],
            'economat.stock_counts.reject' => ['manager'],
            'economat.stock_counts.report' => ['controller', 'econome', 'manager', 'purchasing_manager'],
            'economat.stock_counts.submit' => ['controller'],
            'economat.stock_counts.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],
            'economat.voir' => ['controller', 'econome', 'manager', 'purchasing_manager', 'storekeeper'],

            // ── Chambres ──
            'rooms.cost_sheets.assumptions' => ['accountant', 'manager'],
            'rooms.cost_sheets.export' => ['accountant', 'controller', 'manager'],
            'rooms.cost_sheets.import' => ['accountant', 'manager'],
            'rooms.cost_sheets.items.creer' => ['accountant', 'manager'],
            'rooms.cost_sheets.items.modifier' => ['accountant', 'manager'],
            'rooms.cost_sheets.items.supprimer' => ['accountant', 'manager'],
            'rooms.cost_sheets.starter' => ['accountant', 'manager'],
            'rooms.cost_sheets.voir' => ['accountant', 'controller', 'manager'],
            'rooms.cost_sheets.document' => ['accountant', 'controller', 'manager'],
            'rooms.creer' => ['manager', 'reception_chief'],
            'rooms.export' => ['controller', 'manager', 'reception'],
            'rooms.images.supprimer' => ['manager', 'reception_chief'],
            'rooms.import' => ['manager', 'reception_chief'],
            'rooms.modifier' => ['manager', 'reception_chief'],
            'rooms.supprimer' => ['manager', 'reception_chief'],
            'rooms.types.creer' => ['manager', 'reception_chief'],
            'rooms.types.export' => ['controller', 'manager', 'reception'],
            // Le pilotage de gestion : tableau de bord, budget, seuils d'alerte.
            // Le contrôleur de gestion établit le budget et règle les seuils —
            // ce n'est pas une opération d'exploitation, sa vue d'ensemble n'en
            // souffre pas —, avec le responsable financier ; la direction lit.
            // Le tableau de bord des achats : demandes à approuver, à commander,
            // bons à envoyer, livraisons attendues, alertes de stock.
            'achats.voir' => ['controller', 'finance_manager', 'manager', 'purchasing_manager'],
            'pilotage.voir' => ['controller', 'finance_manager', 'manager'],
            'pilotage.budget.voir' => ['controller', 'finance_manager', 'manager'],
            'pilotage.budget.modifier' => ['controller', 'finance_manager'],
            'pilotage.budget.valider' => ['finance_manager', 'manager'],
            'pilotage.forecast.voir' => ['controller', 'finance_manager', 'manager'],
            'pilotage.forecast.modifier' => ['controller', 'finance_manager'],
            'pilotage.forecast.valider' => ['finance_manager', 'manager'],
            'pilotage.seuils.modifier' => ['controller', 'finance_manager'],
            // La grille tarifaire des chambres : prix de base de chaque type
            // et tarifs par critère (saison, week-end, événement, long séjour,
            // dernière minute). Le responsable financier la fixe, avec la
            // direction et le chef de réception ; la réception la consulte.
            'rooms.rates.voir' => ['controller', 'finance_manager', 'manager', 'reception'],
            'rooms.rates.creer' => ['finance_manager', 'manager', 'reception_chief'],
            'rooms.rates.modifier' => ['finance_manager', 'manager', 'reception_chief'],
            'rooms.rates.supprimer' => ['finance_manager', 'manager', 'reception_chief'],
            'rooms.rates.types.modifier' => ['finance_manager', 'manager', 'reception_chief'],
            'rooms.types.import' => ['manager', 'reception_chief'],
            'rooms.types.modifier' => ['manager', 'reception_chief'],
            'rooms.types.supprimer' => ['manager', 'reception_chief'],
            'rooms.updateStatus' => ['manager', 'reception'],
            'rooms.voir' => ['controller', 'manager', 'reception'],

            // ── Paramètres ──
            'settings.cancellation_policies.creer' => ['manager'],
            'settings.cancellation_policies.default' => ['manager'],
            'settings.cancellation_policies.modifier' => ['manager'],
            'settings.cancellation_policies.supprimer' => ['manager'],
            'settings.export' => ['controller', 'housekeeping_leader', 'manager', 'reception_chief', 'restaurant_chief', 'restaurant_manager', 'shop_manager'],
            'settings.import' => ['finance_manager', 'housekeeping_leader', 'manager', 'reception_chief', 'restaurant_chief', 'restaurant_manager', 'shop_manager'],
            'settings.modifier' => ['finance_manager', 'housekeeping_leader', 'manager', 'reception_chief', 'restaurant_chief', 'restaurant_manager', 'shop_manager'],
            'settings.packages.creer' => ['finance_manager', 'manager'],
            'settings.packages.export' => ['controller', 'manager'],
            'settings.packages.import' => ['finance_manager', 'manager'],
            'settings.packages.modifier' => ['finance_manager', 'manager'],
            'settings.packages.supprimer' => ['finance_manager', 'manager'],
            'settings.partners.creer' => ['finance_manager', 'manager'],
            'settings.partners.attachments.voir' => ['finance_manager', 'manager', 'accountant', 'controller', 'reception'],
            'partners.wallet.voir' => ['finance_manager', 'accountant', 'controller', 'manager', 'reception'],
            'partners.wallet.proof' => ['finance_manager', 'accountant', 'controller', 'manager', 'reception'],
            'partners.wallet.credit' => ['finance_manager', 'accountant'],
            'partners.wallet.debit' => ['reception'],
            'partners.wallet.reverse' => ['finance_manager', 'accountant'],
            'settings.partners.export' => ['controller', 'manager'],
            'settings.partners.import' => ['finance_manager', 'manager'],
            'settings.partners.modifier' => ['finance_manager', 'manager'],
            'settings.partners.supprimer' => ['finance_manager', 'manager'],
            'settings.services.creer' => ['finance_manager', 'manager'],
            'settings.services.export' => ['controller', 'manager'],
            'settings.services.import' => ['finance_manager', 'manager'],
            'settings.services.modifier' => ['finance_manager', 'manager'],
            'settings.services.supprimer' => ['finance_manager', 'manager'],

            // ── Boutique ──
            'shop.cash_register.close' => ['manager', 'shop_cashier', 'shop_manager'],
            'shop.cash_register.close.creer' => ['shop_cashier', 'shop_manager'],
            'shop.cash_register.disbursements.creer' => ['shop_cashier', 'shop_manager'],
            'shop.cash_register.open' => ['manager', 'shop_cashier', 'shop_manager'],
            'shop.cash_register.open.creer' => ['shop_cashier', 'shop_manager'],
            'shop.cash_register.voir' => ['controller', 'manager', 'shop_manager'],
            'shop.orders.creer' => ['shop_cashier', 'shop_manager'],
            'shop.orders.paid' => ['shop_cashier', 'shop_manager'],
            'shop.orders.receipt' => ['controller', 'manager', 'reception', 'shop_cashier', 'shop_manager'],
            'shop.orders.refund' => ['shop_cashier', 'shop_manager'],
            'shop.orders.voir' => ['controller', 'manager', 'reception', 'shop_cashier', 'shop_manager'],
            'shop.products.creer' => ['shop_manager'],
            'shop.products.export' => ['controller', 'manager', 'shop_manager'],
            'shop.products.import' => ['shop_manager'],
            'shop.products.labels' => ['controller', 'manager', 'shop_manager'],
            // Le responsable financier fixe aussi les prix de la boutique.
            'shop.products.modifier' => ['finance_manager', 'shop_manager'],
            'shop.products.supprimer' => ['shop_manager'],
            'shop.products.voir' => ['controller', 'manager', 'shop_manager'],
            'shop.scanner.creer' => ['shop_cashier', 'shop_manager'],

            // ── Groupes ──
            'groups.addRoom' => ['manager'],
            'groups.cancel' => ['manager'],
            'groups.checkInAll' => ['manager', 'reception'],
            'groups.checkOutAll' => ['manager', 'reception'],
            'groups.creer' => ['manager'],
            'groups.folio.add' => ['manager', 'reception'],
            'groups.invoice' => ['manager', 'reception'],
            'groups.modifier' => ['manager'],
            'groups.payment.add' => ['manager', 'reception'],
            'groups.removeRoom' => ['manager'],
            'groups.voir' => ['controller', 'manager', 'reception'],

            // ── Housekeeping ──
            // Le responsable des étages compose les équipes ; la gouvernante
            // affecte les chambres, contrôle et remet en vente. Contrôler reste
            // ouvert à l'équipe : son chef d'équipe valide les chambres qu'elle
            // a faites (HousekeepingController::ensureCanValidate).
            'housekeeping.assignments.creer' => ['housekeeping_leader', 'housekeeping_supervisor', 'manager'],
            'housekeeping.available' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.clean' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.inspect' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.issue' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.ready' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.reject' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.resolve_issue' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.stayover' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.transmettre_technique' => ['housekeeping_leader', 'housekeeping_supervisor', 'manager'],
            'housekeeping.teams.creer' => ['housekeeping_leader', 'manager'],
            'housekeeping.voir' => ['controller', 'housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            // Qui a nettoyé, contrôlé, rechargé quelle chambre, et à quelle heure.
            'housekeeping.journal.voir' => ['controller', 'housekeeping_leader', 'housekeeping_supervisor', 'manager'],
            // Mini-bars : le responsable des étages règle articles, prix, dépôt
            // et dotations ; l'équipe relève les consommations ; la gouvernante
            // recharge depuis le dépôt. Les montants restent hors de vue de
            // l'équipe : la page des réglages ne lui est pas ouverte.
            'housekeeping.minibar.voir' => ['controller', 'housekeeping_leader', 'housekeeping_supervisor', 'manager'],
            'housekeeping.minibar.depot' => ['housekeeping_leader', 'manager'],
            'housekeeping.minibar.articles.creer' => ['housekeeping_leader', 'manager'],
            // Le prix d'un article du mini-bar : le responsable financier aussi.
            'housekeeping.minibar.articles.modifier' => ['finance_manager', 'housekeeping_leader', 'manager'],
            'housekeeping.minibar.standards.modifier' => ['housekeeping_leader', 'manager'],
            'housekeeping.minibar.rooms.voir' => ['controller', 'housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.minibar.rooms.modifier' => ['housekeeping_leader', 'manager'],
            'housekeeping.minibar.check' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.minibar.defective' => ['housekeeping_leader', 'housekeeping_staff', 'housekeeping_supervisor', 'manager'],
            'housekeeping.minibar.restock' => ['housekeeping_leader', 'housekeeping_supervisor', 'manager'],

            // ── Clients ──
            'customers.creer' => ['manager', 'reception'],
            'customers.export' => ['controller', 'manager', 'reception'],
            'customers.import' => ['manager', 'reception'],
            'customers.modifier' => ['manager', 'reception'],
            'customers.voir' => ['controller', 'manager', 'reception'],

            // ── Réception ──
            'reception.pos.history' => ['reception'],
            'reception.pos.receipt' => ['reception'],
            'reception.pos.sales.creer' => ['reception'],
            'reception.pos.voir' => ['reception'],

            // ── Utilisateurs ──
            // ── Administration ──
            // L'administrateur (ajouté par completer()) règle la couche de
            // l'hôtel, déclare ses interventions et lit le journal. Le contrôle
            // de gestion consulte droits et journal ; la direction suit les
            // interventions et les sessions du support.
            'droits.voir' => ['controller'],
            'droits.apercu' => [],
            'droits.modifier' => [],
            'droits.exceptions.creer' => [],
            'droits.exceptions.supprimer' => [],
            'interventions.voir' => ['manager'],
            'interventions.creer' => [],
            'interventions.terminer' => [],
            'audit.voir' => ['controller'],
            'support.sessions.voir' => ['manager'],

            'users.creer' => ['manager'],
            'users.modifier' => ['manager'],
            'users.resetPassword' => ['manager'],
            'users.resendWelcome' => ['manager'],
            'users.toggleStatus' => ['manager'],
            'users.voir' => ['controller', 'manager'],

            // ── Technique (maintenance) ──
            // Tout le personnel demande une intervention et suit les siennes
            // (le contrôleur borne la liste) ; le responsable technique affecte,
            // les techniciens interviennent et portent leurs pièces.
            'technique.voir' => ['controller', 'manager', 'tech_manager', 'technician'],
            'technique.demandes.voir' => self::TOUT_LE_PERSONNEL,
            'technique.demandes.creer' => self::PERSONNEL_OPERATIONNEL,
            'technique.demandes.reopen' => self::PERSONNEL_OPERATIONNEL,
            'technique.demandes.cancel' => self::PERSONNEL_OPERATIONNEL,
            'technique.demandes.assign' => ['manager', 'tech_manager'],
            'technique.demandes.take' => ['tech_manager', 'technician'],
            'technique.demandes.start' => ['tech_manager', 'technician'],
            'technique.demandes.parts' => ['tech_manager', 'technician'],
            'technique.demandes.complete' => ['tech_manager', 'technician'],
            'technique.demandes.submit' => ['tech_manager', 'technician'],
            'technique.demandes.approve' => ['manager', 'tech_manager'],
            'technique.demandes.rework' => ['manager', 'tech_manager'],
            'technique.equipe.voir' => ['manager', 'tech_manager'],
            'technique.equipe.modifier' => ['manager', 'tech_manager'],
            'technique.depot.voir' => ['manager', 'tech_manager', 'technician'],

            // ── Agenda ──
            'agenda.voir' => ['controller', 'manager', 'reception'],

            // ── Analytique ──
            'analytics.voir' => ['controller', 'manager'],

            // ── Factures ──
            'invoices.voir' => ['controller', 'manager', 'reception'],
            // La facture complémentaire s'encaisse comme le séjour.
            'invoices.payments.creer' => ['manager', 'reception'],

            // ── Éditions ──
            // La rubrique s'ouvre à tout le personnel ; chaque édition y pose
            // en plus le droit des données qu'elle montre (App\Editions).
            'editions.voir' => self::TOUT_LE_PERSONNEL,
            'editions.export' => self::TOUT_LE_PERSONNEL,
            'editions.factures.voir' => ['accountant', 'controller', 'finance_manager', 'manager'],

            // ── Planning des quarts ──
            // Chacun consulte ses quarts ; les chefs de service planifient
            // leur personnel, la direction tous les services (PlanningService).
            'planning.voir' => self::TOUT_LE_PERSONNEL,
            'planning.affectations.creer' => self::CHEFS_DE_SERVICE,
            'planning.affectations.supprimer' => self::CHEFS_DE_SERVICE,
            'planning.recopier' => self::CHEFS_DE_SERVICE,
            'planning.publier' => self::CHEFS_DE_SERVICE,
            'settings.quarts.creer' => ['manager'],
            'settings.quarts.modifier' => ['manager'],
            'settings.quarts.supprimer' => ['manager'],
            'settings.regimes.creer' => ['manager'],
            'settings.regimes.modifier' => ['manager'],
            'settings.regimes.supprimer' => ['manager'],

            // ── Ressources Humaines (Lot 1 : Dossier salarié & Portail salarié) ──
            'rh.mon_dossier.voir' => self::TOUT_LE_PERSONNEL,
            'rh.mon_dossier.pieces.voir' => self::TOUT_LE_PERSONNEL,
            'rh.dossiers.voir' => ['controller', 'manager', 'rh_manager'],
            'rh.dossiers.creer' => ['manager', 'rh_manager'],
            'rh.dossiers.modifier' => ['manager', 'rh_manager'],
            'rh.dossiers.supprimer' => ['manager', 'rh_manager'],
            'rh.dossiers.periodes.cloturer' => ['manager', 'rh_manager'],
            'rh.dossiers.periodes.ouvrir' => ['manager', 'rh_manager'],
            'rh.dossiers.contrats.creer' => ['manager', 'rh_manager'],
            'rh.dossiers.pieces.voir' => ['manager', 'rh_manager'],
            'rh.dossiers.pieces.creer' => ['manager', 'rh_manager'],
            'rh.dossiers.pieces.supprimer' => ['manager', 'rh_manager'],

            // ── Reprise des données (Migration, Pannes & Archive) ──
            'reprise.dossiers.voir' => [
                'controller', 'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.dossiers.creer' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.dossiers.close' => ['manager', 'finance_manager', 'accountant'],
            'reprise.dossiers.supprimer' => ['manager', 'finance_manager'],
            'reprise.dossiers.export' => ['controller', 'manager', 'finance_manager', 'accountant'],
            'reprise.carnets.creer' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.justificatifs.voir' => [
                'controller', 'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.justificatifs.creer' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.justificatifs.supprimer' => ['manager', 'finance_manager', 'accountant'],
            'reprise.pieces.creer' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.pieces.modifier' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.pieces.import' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.pieces.preview' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.pieces.valider' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.pieces.appliquer' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            // Strict SoD : seules la comptabilité et la direction financière appliquent
            // les pièces monétaires, régularisations de caisse et à-nouveaux de bascule.
            'reprise.pieces.appliquer_financier' => ['finance_manager', 'accountant'],
            'reprise.pieces.supprimer' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.mappings.voir' => [
                'controller', 'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.mappings.creer' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.mappings.supprimer' => ['manager', 'finance_manager', 'accountant'],
            'reprise.archive.voir' => [
                'controller', 'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.archive.creer' => [
                'manager', 'finance_manager', 'accountant',
                'reception_chief', 'restaurant_manager', 'restaurant_chief',
                'shop_manager', 'housekeeping_leader', 'econome', 'purchasing_manager',
            ],
            'reprise.archive.export' => ['controller', 'manager', 'finance_manager', 'accountant'],

            // ── Divers ──
            'test-popup.voir' => ['controller', 'manager'],
        ];
    }

    /** Modules déclarés, dans l'ordre alphabétique. */
    public static function modules(): array
    {
        $modules = array_map(
            static fn (string $droit): string => explode('.', $droit)[0],
            array_keys(self::all())
        );

        $modules = array_values(array_unique($modules));
        sort($modules);

        return $modules;
    }

    /** Droits détenus aujourd'hui par un rôle. */
    public static function forRole(string $role): array
    {
        return array_keys(array_filter(
            self::all(),
            static fn (array $roles): bool => in_array($role, $roles, true)
        ));
    }

    /** Rôles détenant un droit. Tableau vide si le droit n'existe pas. */
    public static function roles(string $permission): array
    {
        return self::all()[$permission] ?? [];
    }
}
