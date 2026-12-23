<?php

namespace App\Support;

/**
 * Le nom des droits, dit en clair.
 *
 * Le catalogue (PermissionCatalog) nomme un droit comme sa route :
 * « economat.orders.send ». C'est exact et stable, mais illisible pour qui
 * règle les accès d'une personne depuis sa fiche. Chaque droit reçoit ici
 * l'écran qu'il concerne et l'action qu'il permet : « Bons de commande —
 * Envoyer au fournisseur ».
 *
 * Un droit ajouté au catalogue doit être nommé ici :
 * PermissionLabelsTest le vérifie. Sans nom, il s'affiche par son code.
 */
class PermissionLabels
{
    /** Services, dans l'ordre où l'application les présente. */
    public const MODULES = [
        'rooms' => 'Chambres', 'bookings' => 'Réservations', 'groups' => 'Groupes', 'agenda' => 'Agenda',
        'customers' => 'Clients', 'reception' => 'POS Réception', 'invoices' => 'Factures',
        'partners' => 'Partenaires et comptes dépôt',
        'housekeeping' => 'Housekeeping', 'restaurant' => 'Restaurant', 'shop' => 'Boutique',
        'economat' => 'Économat', 'technique' => 'Technique', 'accounting' => 'Comptabilité', 'achats' => 'Achats', 'pilotage' => 'Pilotage', 'analytics' => 'Analytique',
        'editions' => 'Éditions', 'planning' => 'Planning', 'rh' => 'Ressources humaines', 'reprise' => 'Reprise des données', 'settings' => 'Paramètres', 'users' => 'Utilisateurs', 'droits' => 'Rôles & droits',
        'interventions' => 'Interventions', 'audit' => "Journal d'audit", 'support' => 'Support',
        'test-popup' => 'Divers',
    ];

    /**
     * Groupes de la matrice des droits, dans leur ordre d'affichage : le
     * service qui fait le travail, pas le préfixe technique du droit — les
     * fournisseurs et les bons de commande relèvent des achats, même si leurs
     * routes vivent sous /economat.
     */
    public const GROUPES = [
        'direction' => 'Direction & pilotage',
        'hebergement' => 'Hébergement',
        'caisse_reception' => 'Caisse & facturation réception',
        'offre' => 'Offre commerciale',
        'housekeeping' => 'Housekeeping',
        'restaurant' => 'Restaurant',
        'boutique' => 'Boutique',
        'achats' => 'Achats',
        'economat' => 'Économat',
        'technique' => 'Technique',
        'rh' => 'Ressources humaines',
        'reprise' => 'Reprise des données',
        'comptabilite' => 'Comptabilité & finances',
        'commun' => 'Commun à tout le personnel',
        'administration' => 'Administration',
        'autre' => 'Autres',
    ];

    /**
     * Préfixe de droit => groupe. Le préfixe le plus précis l'emporte :
     * economat.suppliers passe avant economat. Dans un groupe, les écrans
     * suivent l'ordre de cette liste.
     */
    private const CLASSEMENT = [
        'analytics' => 'direction',
        'pilotage' => 'direction',

        'bookings' => 'hebergement',
        'groups' => 'hebergement',
        'agenda' => 'hebergement',
        'rooms' => 'hebergement',
        'rooms.types' => 'hebergement',
        'rooms.rates' => 'hebergement',
        'customers' => 'hebergement',

        'bookings.cash_register' => 'caisse_reception',
        'reception' => 'caisse_reception',
        'bookings.folio' => 'caisse_reception',
        'bookings.payment' => 'caisse_reception',
        'invoices' => 'caisse_reception',
        'bookings.handovers' => 'caisse_reception',

        'settings.services' => 'offre',
        'settings.packages' => 'offre',
        'settings.cancellation_policies' => 'offre',
        'settings.partners' => 'offre',
        'partners.wallet' => 'comptabilite',

        'housekeeping' => 'housekeeping',
        'housekeeping.minibar' => 'housekeeping',

        // Le restaurant : la salle, la caisse, la cuisine, puis la configuration.
        'restaurant.orders' => 'restaurant',
        'restaurant.bar' => 'restaurant',
        'restaurant.buffets' => 'restaurant',
        'restaurant.banquets' => 'restaurant',
        'restaurant.breakfast' => 'restaurant',
        'restaurant.shifts' => 'restaurant',
        'restaurant.kitchen' => 'restaurant',
        'restaurant.cash_register' => 'restaurant',
        'restaurant.billing' => 'restaurant',
        'restaurant.menus' => 'restaurant',
        'restaurant.recipes' => 'restaurant',
        'restaurant.pantry' => 'restaurant',
        'restaurant.stock_counts' => 'restaurant',
        'restaurant.consumption' => 'restaurant',
        'restaurant.waste' => 'restaurant',
        'restaurant.restaurants' => 'restaurant',
        'restaurant' => 'restaurant',

        'shop' => 'boutique',

        // Le responsable des achats tient les fournisseurs et les bons de commande.
        'achats' => 'achats',
        'economat.purchase_requests' => 'achats',
        'economat.control.suggestions' => 'achats',
        'economat.suppliers' => 'achats',
        'economat.items.suppliers' => 'achats',
        'economat.orders' => 'achats',

        // Le magasin : ce que l'économe et le magasinier tiennent.
        'economat' => 'economat',
        'economat.items' => 'economat',
        'economat.categories' => 'economat',
        'economat.units' => 'economat',
        'economat.zones' => 'economat',
        'economat.receipts' => 'economat',
        'economat.movements' => 'economat',
        'economat.requisitions' => 'economat',
        'economat.stores' => 'economat',
        'economat.transfers' => 'economat',
        'economat.stock_counts' => 'economat',
        'economat.count_sheets' => 'economat',
        'economat.cuts' => 'economat',
        'economat.external_issues' => 'economat',
        'economat.classeur' => 'economat',
        'economat.control' => 'economat',

        'technique' => 'technique',

        'rh.mon_dossier' => 'commun',
        'rh' => 'rh',
        'reprise' => 'reprise',

        'accounting' => 'comptabilite',
        'rooms.cost_sheets' => 'comptabilite',

        'editions' => 'commun',
        'planning' => 'commun',

        'users' => 'administration',
        'droits' => 'administration',
        'settings' => 'administration',
        'settings.quarts' => 'administration',
        'settings.regimes' => 'administration',
        'audit' => 'administration',
        'interventions' => 'administration',
        'support' => 'administration',
    ];

    /** Droits de développement, absents de la matrice. */
    private const HORS_MATRICE = ['test-popup'];

    /** Droit => [écran, action]. */
    private const LIBELLES = [
        // ── Comptabilité ──
        'accounting.voir' => ['Comptabilité', 'Consulter'],
        'accounting.cash' => ['Trésorerie', 'Consulter'],
        'accounting.cash_reviews' => ['Contrôle des caisses', 'Consulter'],
        'accounting.cash_reviews.creer' => ['Contrôle des caisses', 'Contresigner une clôture'],
        'accounting.expenses' => ['Dépenses', 'Consulter'],
        'accounting.expenses.creer' => ['Dépenses', 'Saisir'],
        'accounting.expenses.modifier' => ['Dépenses', 'Modifier'],
        'accounting.expenses.supprimer' => ['Dépenses', 'Supprimer'],
        'accounting.income_statement' => ['Compte de résultat', 'Consulter'],
        'accounting.journal' => ['Journal des opérations', 'Consulter'],
        'accounting.revenue_journal' => ['Journal des recettes', 'Consulter'],
        'accounting.receivables' => ['Créances clients', 'Consulter'],
        'accounting.ledger.voir' => ['Comptabilité générale', 'Consulter'],
        'accounting.ledger.accounts' => ['Plan comptable', 'Consulter'],
        'accounting.ledger.accounts.creer' => ['Plan comptable', 'Paramétrer les comptes, centres et taux'],
        'accounting.ledger.aged' => ['Balance âgée', 'Consulter'],
        'accounting.ledger.analytic' => ['Comptabilité analytique', 'Consulter'],
        'accounting.ledger.analytic.margins' => ['Comptabilité analytique', 'Consulter les marges'],
        'accounting.ledger.analytic.mirror' => ['Comptabilité analytique', 'Passer les écritures de reflet'],
        'accounting.ledger.assets.voir' => ['Registre des immobilisations', 'Consulter'],
        'accounting.ledger.assets.creer' => ['Registre des immobilisations', 'Comptabiliser les mouvements'],
        'accounting.ledger.auxiliary' => ['Comptes auxiliaires', 'Consulter'],
        'accounting.ledger.auxiliary.ledger' => ['Comptes auxiliaires', 'Consulter le grand livre auxiliaire'],
        'accounting.ledger.balance' => ['Balance', 'Consulter'],
        'accounting.ledger.general' => ['Grand livre', 'Consulter'],
        'accounting.ledger.journals' => ['Journaux comptables', 'Consulter'],
        'accounting.ledger.entry' => ['Écritures comptables', 'Consulter'],
        'accounting.ledger.entry.reverse' => ['Écritures comptables', 'Contrepasser'],
        'accounting.ledger.exchange.voir' => ['Échanges comptables', 'Consulter'],
        'accounting.ledger.exchange.import' => ['Échanges comptables', 'Importer un relevé ou des écritures'],
        'accounting.ledger.exchange.match' => ['Échanges comptables', 'Pointer un relevé'],
        'accounting.ledger.exchange.payment' => ['Échanges comptables', 'Enregistrer les pièces d’encaissement'],
        'accounting.ledger.fiscal.voir' => ['Suivi fiscal des factures', 'Consulter'],
        'accounting.ledger.fiscal.creer' => ['Suivi fiscal des factures', 'Consigner les pièces et accusés'],
        'accounting.ledger.fiscal.export' => ['Suivi fiscal des factures', 'Télécharger les pièces'],
        'accounting.ledger.night_audit' => ['Audit de nuit', 'Consulter'],
        'accounting.ledger.night_audit.run' => ['Audit de nuit', 'Lancer'],
        'accounting.ledger.opening' => ['À-nouveaux', 'Consulter'],
        'accounting.ledger.opening.creer' => ['À-nouveaux', 'Saisir'],
        'accounting.ledger.periods' => ['Périodes comptables', 'Consulter'],
        'accounting.ledger.periods.lock' => ['Périodes comptables', 'Clôturer'],
        'accounting.ledger.periods.unlock' => ['Périodes comptables', 'Déverrouiller (cut-off / contre-passation)'],
        'accounting.ledger.reconcile' => ['Lettrage', 'Consulter'],
        'accounting.ledger.reconcile.auto' => ['Lettrage', 'Lettrer automatiquement'],
        'accounting.ledger.reconcile.undo' => ['Lettrage', 'Délettrer'],
        'accounting.ledger.statutory.voir' => ['Livres et arrêté comptable', 'Consulter'],
        'accounting.ledger.statutory.export' => ['Livres et arrêté comptable', 'Exporter les éditions'],
        'accounting.ledger.statutory.close' => ['Livres et arrêté comptable', 'Clôturer et archiver un exercice'],
        'accounting.ledger.statutory.dsf' => ['Livres et arrêté comptable', 'Préremplir le modèle DSF'],
        'accounting.ledger.suppliers' => ['Factures fournisseurs', 'Consulter la liste'],
        'accounting.ledger.suppliers.voir' => ['Factures fournisseurs', 'Consulter une facture'],
        'accounting.ledger.suppliers.creer' => ['Factures fournisseurs', 'Saisir'],
        'accounting.ledger.suppliers.pay' => ['Factures fournisseurs', 'Enregistrer un règlement'],
        'accounting.ledger.withholding' => ['Retenues à la source', 'Consulter'],
        'accounting.ledger.years.open' => ['Exercices comptables', 'Ouvrir un exercice'],

        // ── Agenda, analytique, journal ──
        'agenda.voir' => ['Agenda', 'Consulter'],
        'analytics.voir' => ['Tour de contrôle', 'Consulter'],
        'audit.voir' => ["Journal d'audit", 'Consulter'],

        // ── Réservations ──
        'bookings.voir' => ['Réservations', 'Consulter'],
        'bookings.creer' => ['Réservations', 'Créer'],
        'bookings.modifier' => ['Réservations', 'Modifier'],
        'bookings.confirm' => ['Réservations', 'Confirmer'],
        'bookings.approve' => ['Réservations', 'Valider un séjour offert'],
        'bookings.cancel' => ['Réservations', 'Annuler'],
        'bookings.cancellation_receipt' => ['Réservations', "Imprimer l'avis d'annulation"],
        'bookings.checkIn' => ['Séjours', 'Enregistrer une arrivée'],
        'bookings.checkOut' => ['Séjours', 'Enregistrer un départ'],
        'bookings.minibar.request' => ['Séjours', 'Demander le relevé du mini-bar au départ'],
        'bookings.handovers.voir' => ['Passations de service', 'Consulter'],
        'bookings.handovers.creer' => ['Passations de service', 'Remettre le tiroir en fin de quart'],
        'bookings.handovers.take' => ['Passations de service', 'Lire une passation à reprendre'],
        'bookings.handovers.take.creer' => ['Passations de service', 'Reprendre le service et le tiroir'],
        'bookings.checkin_code.send' => ['Séjours', "Envoyer le code d'arrivée"],
        'bookings.folio.add' => ['Folio du séjour', 'Ajouter une prestation'],
        'bookings.folio.remove' => ['Folio du séjour', 'Retirer une prestation'],
        'bookings.payment.add' => ['Folio du séjour', 'Encaisser un paiement'],
        'bookings.drafts.voir' => ['Brouillons de réservation', 'Consulter'],
        'bookings.drafts.save' => ['Brouillons de réservation', 'Enregistrer'],
        'bookings.drafts.resume' => ['Brouillons de réservation', 'Rouvrir'],
        'bookings.drafts.continue' => ['Brouillons de réservation', 'Reprendre la saisie'],
        'bookings.drafts.supprimer' => ['Brouillons de réservation', 'Supprimer'],
        'bookings.cash_register.voir' => ['Caisse de la réception', 'Consulter'],
        'bookings.cash_register.open' => ['Caisse de la réception', "Afficher l'ouverture"],
        'bookings.cash_register.open.creer' => ['Caisse de la réception', 'Ouvrir la caisse'],
        'bookings.cash_register.close' => ['Caisse de la réception', 'Afficher la clôture'],
        'bookings.cash_register.close.creer' => ['Caisse de la réception', 'Clôturer la caisse'],
        'bookings.cash_register.disbursements.creer' => ['Caisse de la réception', 'Enregistrer une sortie'],

        // ── Clients ──
        'customers.voir' => ['Clients', 'Consulter'],
        'customers.creer' => ['Clients', 'Créer'],
        'customers.modifier' => ['Clients', 'Modifier'],
        'customers.export' => ['Clients', 'Exporter'],
        'customers.import' => ['Clients', 'Importer'],

        // ── Rôles & droits, interventions, support ──
        'droits.voir' => ['Rôles & droits', 'Consulter'],
        'droits.modifier' => ['Rôles & droits', 'Modifier les droits des rôles'],
        'droits.apercu' => ['Rôles & droits', 'Prévisualiser un changement'],
        'droits.exceptions.creer' => ['Exceptions nominatives', 'Accorder ou retirer un accès'],
        'droits.exceptions.supprimer' => ['Exceptions nominatives', 'Lever une exception'],
        'interventions.voir' => ['Interventions', 'Consulter'],
        'interventions.creer' => ['Interventions', 'Déclarer une intervention'],
        'interventions.terminer' => ['Interventions', 'Terminer une intervention'],
        'support.sessions.voir' => ["Sessions d'assistance", 'Consulter'],

        // ── Économat ──
        'economat.voir' => ['Économat', "Consulter la vue d'ensemble"],
        'economat.categories.voir' => ['Catégories d\'articles', 'Consulter'],
        'economat.categories.creer' => ['Catégories d\'articles', 'Créer'],
        'economat.categories.modifier' => ['Catégories d\'articles', 'Modifier'],
        'economat.categories.supprimer' => ['Catégories d\'articles', 'Supprimer'],
        'technique.voir' => ['Tableau technique', 'Consulter toutes les demandes'],
        'technique.demandes.voir' => ['Demandes d\'intervention', 'Consulter les siennes (et celles des services dirigés)'],
        'technique.demandes.creer' => ['Demandes d\'intervention', 'Demander une intervention'],
        'technique.demandes.reopen' => ['Demandes d\'intervention', 'Rouvrir une intervention terminée'],
        'technique.demandes.cancel' => ['Demandes d\'intervention', 'Annuler une demande non commencée'],
        'technique.demandes.assign' => ['Demandes d\'intervention', 'Affecter à un technicien'],
        'technique.demandes.take' => ['Demandes d\'intervention', 'Prendre une demande'],
        'technique.demandes.start' => ['Demandes d\'intervention', 'Commencer l\'intervention'],
        'technique.demandes.parts' => ['Demandes d\'intervention', 'Employer des pièces du dépôt'],
        'technique.demandes.complete' => ['Demandes d\'intervention', 'Terminer avec un compte rendu'],
        'technique.demandes.submit' => ['Demandes d\'intervention', 'Soumettre le compte rendu au visa'],
        'technique.demandes.approve' => ['Demandes d\'intervention', 'Viser une intervention terminée'],
        'technique.demandes.rework' => ['Demandes d\'intervention', 'Renvoyer une intervention en reprise'],
        'technique.equipe.voir' => ['Équipe technique', 'Consulter'],
        'technique.equipe.modifier' => ['Équipe technique', 'Régler les spécialités'],
        'technique.depot.voir' => ['Dépôt technique', 'Consulter'],
        'economat.classeur.voir' => ['Classeur Excel', 'Consulter les imports'],
        'economat.classeur.export' => ['Classeur Excel', 'Exporter un magasin'],
        'economat.classeur.import' => ['Classeur Excel', 'Déposer un classeur (aperçu)'],
        'economat.classeur.confirm' => ['Classeur Excel', 'Confirmer un import'],
        'economat.items.voir' => ['Articles', 'Consulter'],
        'economat.items.creer' => ['Articles', 'Créer'],
        'economat.items.modifier' => ['Articles', 'Modifier'],
        'economat.items.policy.modifier' => ['Articles', 'Régler la politique de stock (SA, SS, consommation)'],
        'economat.items.supprimer' => ['Articles', 'Supprimer'],
        'economat.items.suppliers.link' => ['Articles', 'Fixer le prix d\'un fournisseur'],
        'economat.items.suppliers.unlink' => ['Articles', 'Retirer un fournisseur'],
        'economat.items.adjust' => ['Articles', 'Ajuster le stock'],
        'economat.items.opening' => ['Articles', 'Saisir le stock initial'],
        'economat.items.export' => ['Articles', 'Exporter'],
        'economat.items.import' => ['Articles', 'Importer'],
        'economat.items.transformation.voir' => ['Articles', 'Consulter les conditionnements'],
        'economat.items.transformation.packagings' => ['Articles', 'Définir les conditionnements'],
        'economat.items.transformation.open' => ['Articles', 'Ouvrir un carton ou un paquet'],
        'economat.items.transformation.cut' => ['Articles', 'Découper vers le garde-manger'],
        'economat.items.zone' => ['Articles', 'Changer la zone de rangement'],
        'economat.cuts.voir' => ['Bons de découpe', 'Consulter et imprimer'],
        'economat.movements.voir' => ['Mouvements de stock', 'Consulter'],
        'economat.movements.export' => ['Mouvements de stock', 'Exporter'],
        'economat.suppliers.voir' => ['Fournisseurs', 'Consulter'],
        'economat.suppliers.creer' => ['Fournisseurs', 'Créer'],
        'economat.suppliers.modifier' => ['Fournisseurs', 'Modifier'],
        'economat.suppliers.supprimer' => ['Fournisseurs', 'Supprimer'],
        'economat.zones.creer' => ['Zones de rangement', 'Créer'],
        'economat.zones.modifier' => ['Zones de rangement', 'Modifier'],
        'economat.zones.supprimer' => ['Zones de rangement', 'Supprimer'],
        'economat.units.creer' => ['Unités de stockage', 'Créer'],
        'economat.units.modifier' => ['Unités de stockage', 'Modifier ou mettre hors service'],
        'economat.units.supprimer' => ['Unités de stockage', 'Supprimer'],
        'economat.purchase_requests.voir' => ["Demandes d'achat", 'Consulter'],
        'economat.purchase_requests.creer' => ["Demandes d'achat", 'Créer'],
        'economat.purchase_requests.fournisseurs' => ["Demandes d'achat", "Comparer les fournisseurs d'un article"],
        'economat.purchase_requests.modifier' => ["Demandes d'achat", 'Modifier'],
        'economat.purchase_requests.approve' => ["Demandes d'achat", 'Approuver'],
        'economat.purchase_requests.reject' => ["Demandes d'achat", 'Refuser'],
        'economat.purchase_requests.cancel' => ["Demandes d'achat", 'Annuler'],
        'economat.purchase_requests.convert' => ["Demandes d'achat", 'Transformer en bon de commande'],
        'economat.orders.voir' => ['Bons de commande', 'Consulter'],
        'economat.orders.approve' => ['Bons de commande', 'Valider à son étape'],
        'economat.orders.notes' => ['Bons de commande', 'Modifier les remarques destinées au fournisseur'],
        'economat.orders.creer' => ['Bons de commande', 'Créer'],
        'economat.orders.fournisseurs' => ['Bons de commande', 'Comparer les fournisseurs d\'un article'],
        'economat.orders.send' => ['Bons de commande', 'Envoyer au fournisseur'],
        'economat.orders.transmit' => ['Bons de commande', 'Marquer comme transmis sans email'],
        'economat.orders.receive' => ['Bons de commande', 'Réceptionner'],
        'economat.orders.cancel' => ['Bons de commande', 'Annuler'],
        'economat.orders.export' => ['Bons de commande', 'Exporter'],
        'economat.receipts.voir' => ["Bons d'entrée", 'Consulter'],
        'economat.receipts.creer' => ["Bons d'entrée", 'Enregistrer une réception'],
        'economat.receipts.attachments.voir' => ["Bons d'entrée", 'Ouvrir les bordereaux de livraison'],
        'economat.receipts.attachments.creer' => ["Bons d'entrée", 'Joindre un bordereau de livraison'],
        'economat.receipts.attachments.supprimer' => ["Bons d'entrée", 'Retirer un bordereau (vers la corbeille)'],
        'economat.receipts.direct.creer' => ["Bons d'entrée", 'Réception directe, sans bon de commande'],
        'economat.receipts.cancel' => ["Bons d'entrée", 'Annuler'],
        'economat.receipts.export' => ["Bons d'entrée", 'Exporter'],
        'economat.requisitions.voir' => ['Bons de réquisition', 'Consulter'],
        'economat.requisitions.creer' => ['Bons de réquisition', 'Demander'],
        'economat.requisitions.approve' => ['Bons de réquisition', 'Approuver'],
        'economat.requisitions.reject' => ['Bons de réquisition', 'Refuser'],
        'economat.requisitions.deliver' => ['Bons de réquisition', 'Livrer'],
        'economat.requisitions.cancel' => ['Bons de réquisition', 'Annuler'],
        'economat.requisitions.export' => ['Bons de réquisition', 'Exporter'],
        'economat.requisitions.endorse' => ['Bons de réquisition', 'Viser (chef de service)'],
        'economat.external_issues.voir' => ['Sorties hors établissement', 'Consulter'],
        'economat.external_issues.creer' => ['Sorties hors établissement', 'Valider une sortie'],
        'economat.external_issues.cancel' => ['Sorties hors établissement', 'Annuler'],
        'economat.external_issues.export' => ['Sorties hors établissement', 'Exporter'],
        'economat.stock_counts.voir' => ['Inventaires du magasin', 'Consulter'],
        'economat.stock_counts.creer' => ['Inventaires du magasin', 'Ouvrir un inventaire'],
        'economat.stock_counts.modifier' => ['Inventaires du magasin', 'Saisir le comptage'],
        'economat.stock_counts.submit' => ['Inventaires du magasin', 'Soumettre au RAF'],
        'economat.stock_counts.close' => ['Inventaires du magasin', 'Valider et régulariser'],
        'economat.stock_counts.reject' => ['Inventaires du magasin', 'Rejeter l\'inventaire'],
        'economat.stock_counts.cancel' => ['Inventaires du magasin', 'Annuler'],
        'economat.stock_counts.report' => ['Inventaires du magasin', 'Imprimer le procès-verbal'],
        'economat.stock_counts.export' => ['Inventaires du magasin', 'Télécharger le fichier de comptage'],
        'economat.stock_counts.import' => ['Inventaires du magasin', 'Importer le fichier de comptage'],
        'economat.count_sheets.voir' => ['Fiches de comptage', 'Imprimer'],
        'economat.stores.voir' => ['Dépôts de service', 'Consulter'],
        'economat.stores.creer' => ['Dépôts de service', 'Créer'],
        'economat.stores.modifier' => ['Dépôts de service', 'Modifier'],
        'economat.stores.supprimer' => ['Dépôts de service', 'Supprimer'],
        'economat.transfers.voir' => ['Transferts vers les dépôts de l\'économat', 'Consulter'],
        'economat.transfers.creer' => ['Transferts vers les dépôts de l\'économat', 'Approvisionner un dépôt'],
        'economat.transfers.cancel' => ['Transferts vers les dépôts de l\'économat', 'Annuler'],
        'economat.stores.counts.voir' => ['Inventaires des dépôts', 'Consulter'],
        'economat.stores.counts.creer' => ['Inventaires des dépôts', 'Ouvrir un inventaire'],
        'economat.stores.counts.modifier' => ['Inventaires des dépôts', 'Saisir le comptage'],
        'economat.stores.counts.submit' => ['Inventaires des dépôts', 'Soumettre au RAF'],
        'economat.stores.counts.close' => ['Inventaires des dépôts', 'Valider et régulariser'],
        'economat.stores.counts.reject' => ['Inventaires des dépôts', 'Rejeter l\'inventaire'],
        'economat.stores.counts.cancel' => ['Inventaires des dépôts', 'Annuler'],
        'economat.control.voir' => ['Contrôle & ratios', 'Consulter'],
        'economat.control.variances.voir' => ['Contrôle & ratios', "Consulter les écarts d'inventaire"],
        'economat.control.suggestions.voir' => ["Propositions d'achat", 'Consulter'],
        'economat.control.suggestions.creer' => ["Propositions d'achat", 'Créer les demandes proposées'],

        // ── Groupes ──
        'groups.voir' => ['Groupes', 'Consulter'],
        'groups.creer' => ['Groupes', 'Créer'],
        'groups.modifier' => ['Groupes', 'Modifier'],
        'groups.cancel' => ['Groupes', 'Annuler'],
        'groups.addRoom' => ['Groupes', 'Ajouter une chambre'],
        'groups.removeRoom' => ['Groupes', 'Retirer une chambre'],
        'groups.checkInAll' => ['Groupes', 'Enregistrer toutes les arrivées'],
        'groups.checkOutAll' => ['Groupes', 'Enregistrer tous les départs'],
        'groups.folio.add' => ['Groupes', 'Ajouter une prestation au folio'],
        'groups.payment.add' => ['Groupes', 'Encaisser un paiement'],
        'groups.invoice' => ['Groupes', 'Éditer la facture'],

        // ── Housekeeping ──
        'housekeeping.voir' => ['Housekeeping', 'Consulter'],
        'housekeeping.assignments.creer' => ['Housekeeping', 'Affecter les chambres'],
        'housekeeping.teams.creer' => ['Housekeeping', 'Composer les équipes'],
        'housekeeping.clean' => ['Housekeeping', 'Commencer le nettoyage d’une chambre'],
        'housekeeping.inspect' => ['Housekeeping', 'Contrôler une chambre nettoyée'],
        'housekeeping.ready' => ['Housekeeping', 'Marquer une chambre nettoyée'],
        'housekeeping.reject' => ['Housekeeping', 'Refuser une chambre'],
        'housekeeping.available' => ['Housekeeping', 'Remettre une chambre en vente'],
        'housekeeping.issue' => ['Housekeeping', 'Signaler un problème'],
        'housekeeping.resolve_issue' => ['Housekeeping', 'Lever un signalement'],
        'housekeeping.transmettre_technique' => ['Housekeeping', 'Transmettre un signalement au service technique'],
        'housekeeping.stayover' => ['Housekeeping', 'Terminer une recouche'],
        'housekeeping.journal.voir' => ['Housekeeping', 'Consulter le suivi des chambres'],
        'housekeeping.minibar.voir' => ['Mini-bars', 'Consulter les réglages et les montants'],
        'housekeeping.minibar.depot' => ['Mini-bars', 'Choisir le dépôt du mini-bar'],
        'housekeeping.minibar.articles.creer' => ['Mini-bars', 'Ajouter un article'],
        'housekeeping.minibar.articles.modifier' => ['Mini-bars', 'Modifier un article et son prix'],
        'housekeeping.minibar.standards.modifier' => ['Mini-bars', 'Régler la dotation d’un type de chambre'],
        'housekeeping.minibar.rooms.voir' => ['Mini-bars', 'Consulter le mini-bar d’une chambre'],
        'housekeeping.minibar.rooms.modifier' => ['Mini-bars', 'Régler la dotation d’une chambre'],
        'housekeeping.minibar.check' => ['Mini-bars', 'Relever les consommations'],
        'housekeeping.minibar.defective' => ['Mini-bars', 'Signaler un produit défectueux ou avarié'],
        'housekeeping.minibar.restock' => ['Mini-bars', 'Recharger un mini-bar'],

        // ── Factures, POS réception ──
        'invoices.voir' => ['Factures', 'Consulter'],
        'invoices.payments.creer' => ['Factures', 'Encaisser une facture complémentaire'],
        'reception.pos.voir' => ['POS Réception', 'Consulter'],
        'reception.pos.sales.creer' => ['POS Réception', 'Encaisser une vente'],
        'reception.pos.receipt' => ['POS Réception', 'Imprimer un ticket'],
        'reception.pos.history' => ['POS Réception', "Consulter l'historique"],

        // ── Restaurant ──
        'restaurant.restaurants.voir' => ['Restaurants', 'Consulter'],
        'restaurant.restaurants.creer' => ['Restaurants', 'Créer'],
        'restaurant.restaurants.modifier' => ['Restaurants', 'Modifier (services, modes)'],
        'restaurant.restaurants.spaces.creer' => ['Restaurants', 'Ajouter une salle'],
        'restaurant.restaurants.spaces.modifier' => ['Restaurants', 'Modifier une salle'],
        'restaurant.restaurants.team.modifier' => ['Restaurants', "Composer l'équipe"],
        'restaurant.orders.voir' => ['Commandes', 'Consulter'],
        'restaurant.orders.creer' => ['Commandes', 'Prendre une commande'],
        'restaurant.orders.claim' => ['Commandes', 'Prendre en charge'],
        'restaurant.orders.reassign' => ['Commandes', 'Réaffecter à un serveur'],
        'restaurant.orders.send_to_kitchen' => ['Commandes', 'Envoyer en cuisine'],
        'restaurant.orders.preparing' => ['Commandes', 'Passer en préparation'],
        'restaurant.orders.ready' => ['Commandes', 'Signaler prête'],
        'restaurant.orders.bar_ready' => ['Commandes', 'Signaler les boissons prêtes'],
        'restaurant.orders.served' => ['Commandes', 'Signaler servie'],
        'restaurant.orders.status' => ['Commandes', 'Changer le statut'],
        'restaurant.kitchen.voir' => ['Cuisine', "Consulter l'écran cuisine"],
        'restaurant.bar.voir' => ['Bar', 'Consulter les tickets de préparation du bar'],
        'restaurant.bar.depot.voir' => ['Dépôt Bar', 'Consulter le stock et les mouvements du bar'],
        'restaurant.bar.bottles.voir' => ['Historique des bouteilles', 'Consulter les prélèvements par bouteille'],
        'restaurant.bar.menu.voir' => ['Carte du bar', 'Consulter les boissons et leurs fiches techniques'],
        'restaurant.bar.sales.voir' => ['Ventes Bar', 'Consulter les boissons réglées ou reportées sur un séjour'],
        'restaurant.bar.open_bottle' => ['Ouvrir une bouteille', 'Convertir une bouteille fermée en volume disponible'],
        'restaurant.bar.configure' => ['Configurer une boisson', 'Associer une boisson à ses articles de stock et doses'],
        'restaurant.bar.count_bottle' => ['Compter une bouteille', 'Enregistrer le volume mesuré et justifier un écart'],
        'restaurant.bar.allocate_volume' => ['Attribuer un prélèvement', 'Rattacher un volume non attribué à sa bouteille'],
        'restaurant.breakfast.voir' => ['Petits-déjeuners', 'Consulter'],
        'restaurant.breakfast.serve' => ['Petits-déjeuners', 'Pointer un petit-déjeuner servi'],
        'restaurant.buffets.voir' => ['Buffets', 'Consulter'],
        'restaurant.buffets.creer' => ['Buffets', 'Ouvrir un buffet'],
        'restaurant.buffets.entries.creer' => ['Buffets', 'Enregistrer une entrée'],
        'restaurant.buffets.close' => ['Buffets', 'Clore un buffet'],
        'restaurant.banquets.voir' => ['Banquets', 'Consulter'],
        'restaurant.banquets.creer' => ['Banquets', 'Créer un devis'],
        'restaurant.banquets.modifier' => ['Banquets', 'Modifier'],
        'restaurant.banquets.status' => ['Banquets', 'Changer le statut'],
        'restaurant.banquets.payments.creer' => ['Banquets', 'Encaisser un acompte ou un solde'],
        'restaurant.menus.voir' => ['Carte', 'Consulter'],
        'restaurant.menus.categories.creer' => ['Carte', 'Créer une catégorie'],
        'restaurant.menus.categories.modifier' => ['Carte', 'Modifier une catégorie'],
        'restaurant.menus.categories.supprimer' => ['Carte', 'Supprimer une catégorie'],
        'restaurant.menus.items.creer' => ['Carte', 'Créer un plat'],
        'restaurant.menus.items.modifier' => ['Carte', 'Modifier un plat'],
        'restaurant.menus.items.supprimer' => ['Carte', 'Supprimer un plat'],
        'restaurant.menus.export' => ['Carte', 'Exporter'],
        'restaurant.menus.import' => ['Carte', 'Importer'],
        'restaurant.recipes.voir' => ['Fiches techniques', 'Consulter'],
        'restaurant.recipes.creer' => ['Fiches techniques', 'Créer'],
        'restaurant.recipes.modifier' => ['Fiches techniques', 'Modifier'],
        'restaurant.recipes.supprimer' => ['Fiches techniques', 'Supprimer'],
        'restaurant.recipes.produce' => ['Fiches techniques', 'Produire une préparation'],
        'restaurant.recipes.export' => ['Fiches techniques', 'Exporter'],
        'restaurant.recipes.import' => ['Fiches techniques', 'Importer'],
        'restaurant.pantry.voir' => ['Garde-manger', 'Consulter'],
        'restaurant.pantry.categories.creer' => ['Garde-manger', 'Créer une catégorie'],
        'restaurant.pantry.categories.modifier' => ['Garde-manger', 'Modifier une catégorie'],
        'restaurant.pantry.categories.supprimer' => ['Garde-manger', 'Supprimer une catégorie'],
        'restaurant.pantry.items.creer' => ['Garde-manger', 'Créer un article'],
        'restaurant.pantry.items.modifier' => ['Garde-manger', 'Modifier un article'],
        'restaurant.pantry.items.supprimer' => ['Garde-manger', 'Supprimer un article'],
        'restaurant.pantry.items.receive' => ['Garde-manger', 'Recevoir une livraison'],
        'restaurant.pantry.movements.creer' => ['Garde-manger', 'Enregistrer un mouvement'],
        'restaurant.pantry.export' => ['Garde-manger', 'Exporter'],
        'restaurant.pantry.import' => ['Garde-manger', 'Importer'],
        'restaurant.stock_counts.voir' => ['Inventaires du restaurant', 'Consulter'],
        'restaurant.stock_counts.creer' => ['Inventaires du restaurant', 'Ouvrir un inventaire'],
        'restaurant.stock_counts.modifier' => ['Inventaires du restaurant', 'Saisir le comptage'],
        'restaurant.stock_counts.submit' => ['Inventaires du restaurant', 'Soumettre au RAF'],
        'restaurant.stock_counts.close' => ['Inventaires du restaurant', 'Valider et régulariser'],
        'restaurant.stock_counts.reject' => ['Inventaires du restaurant', 'Rejeter l\'inventaire'],
        'restaurant.stock_counts.cancel' => ['Inventaires du restaurant', 'Annuler'],
        'restaurant.stock_counts.supprimer' => ['Inventaires du restaurant', 'Supprimer'],
        'restaurant.waste.voir' => ['Pertes & déchets', 'Consulter'],
        'restaurant.waste.creer' => ['Pertes & déchets', 'Déclarer une perte'],
        'restaurant.consumption.voir' => ['Consommation & ratios', 'Consulter'],
        'restaurant.shifts.open' => ['Services de salle', 'Ouvrir un service'],
        'restaurant.shifts.close' => ['Services de salle', 'Clôturer un service'],
        'restaurant.billing.voir' => ['Facturation', 'Consulter'],
        'restaurant.billing.paid' => ['Facturation', 'Encaisser une note'],
        'restaurant.billing.unpaid' => ['Facturation', 'Annuler un encaissement'],
        'restaurant.billing.receipt' => ['Facturation', 'Imprimer un ticket'],
        'restaurant.cash_register.voir' => ['Caisse du restaurant', 'Consulter'],
        'restaurant.cash_register.open' => ['Caisse du restaurant', "Afficher l'ouverture"],
        'restaurant.cash_register.open.creer' => ['Caisse du restaurant', 'Ouvrir la caisse'],
        'restaurant.cash_register.close' => ['Caisse du restaurant', 'Afficher la clôture'],
        'restaurant.cash_register.close.creer' => ['Caisse du restaurant', 'Clôturer la caisse'],
        'restaurant.cash_register.disbursements.creer' => ['Caisse du restaurant', 'Enregistrer une sortie'],

        // ── Chambres ──
        'rooms.voir' => ['Chambres', 'Consulter'],
        'rooms.creer' => ['Chambres', 'Créer'],
        'rooms.modifier' => ['Chambres', 'Modifier'],
        'rooms.supprimer' => ['Chambres', 'Supprimer'],
        'rooms.updateStatus' => ['Chambres', 'Changer le statut'],
        'rooms.images.supprimer' => ['Chambres', 'Supprimer une photo'],
        'rooms.export' => ['Chambres', 'Exporter'],
        'rooms.import' => ['Chambres', 'Importer'],
        'rooms.types.creer' => ['Types de chambre', 'Créer'],
        'rooms.types.modifier' => ['Types de chambre', 'Modifier'],
        'rooms.types.supprimer' => ['Types de chambre', 'Supprimer'],
        'rooms.types.export' => ['Types de chambre', 'Exporter'],
        'rooms.types.import' => ['Types de chambre', 'Importer'],
        'achats.voir' => ['Achats', 'Consulter le tableau des achats'],
        'pilotage.voir' => ['Pilotage', 'Consulter le tableau de bord'],
        'pilotage.budget.voir' => ['Pilotage', 'Consulter le budget'],
        'pilotage.budget.modifier' => ['Pilotage', 'Établir le budget'],
        'pilotage.budget.valider' => ['Pilotage', 'Valider le budget annuel (RAF)'],
        'pilotage.forecast.voir' => ['Pilotage', 'Consulter les prévisions (forecast)'],
        'pilotage.forecast.modifier' => ['Pilotage', 'Établir les prévisions (forecast)'],
        'pilotage.forecast.valider' => ['Pilotage', 'Valider les prévisions (RAF)'],
        'pilotage.seuils.modifier' => ['Pilotage', 'Régler les seuils d\'alerte'],
        'rooms.rates.voir' => ['Grille tarifaire', 'Consulter'],
        'rooms.rates.creer' => ['Grille tarifaire', 'Ajouter un tarif'],
        'rooms.rates.modifier' => ['Grille tarifaire', 'Modifier un tarif'],
        'rooms.rates.supprimer' => ['Grille tarifaire', 'Supprimer un tarif'],
        'rooms.rates.types.modifier' => ['Grille tarifaire', 'Fixer le prix de base'],
        'rooms.cost_sheets.voir' => ['Fiches techniques des chambres', 'Consulter'],
        'rooms.cost_sheets.items.creer' => ['Fiches techniques des chambres', 'Ajouter une ligne'],
        'rooms.cost_sheets.items.modifier' => ['Fiches techniques des chambres', 'Modifier une ligne'],
        'rooms.cost_sheets.items.supprimer' => ['Fiches techniques des chambres', 'Supprimer une ligne'],
        'rooms.cost_sheets.assumptions' => ['Fiches techniques des chambres', 'Régler les hypothèses'],
        'rooms.cost_sheets.starter' => ['Fiches techniques des chambres', 'Charger le modèle de départ'],
        'rooms.cost_sheets.document' => ['Fiches techniques des chambres', 'Imprimer'],
        'rooms.cost_sheets.export' => ['Fiches techniques des chambres', 'Exporter'],
        'rooms.cost_sheets.import' => ['Fiches techniques des chambres', 'Importer'],

        // ── Éditions ──
        'editions.voir' => ['Éditions', 'Consulter et imprimer'],
        'editions.export' => ['Éditions', 'Exporter (PDF, Excel, Word)'],

        // ── Planning des quarts ──
        'planning.voir' => ['Planning des quarts', 'Consulter'],
        'planning.affectations.creer' => ['Planning des quarts', 'Placer une personne sur un quart'],
        'planning.affectations.supprimer' => ['Planning des quarts', "Retirer une personne d'un quart"],
        'planning.recopier' => ['Planning des quarts', 'Recopier la semaine précédente'],
        'planning.publier' => ['Planning des quarts', 'Envoyer le planning au personnel'],

        // ── Paramètres ──
        'settings.voir' => ['Paramètres', 'Consulter'],
        'settings.modifier' => ['Paramètres', 'Enregistrer les réglages'],
        'settings.export' => ['Paramètres', 'Exporter'],
        'settings.import' => ['Paramètres', 'Importer'],
        'settings.services.creer' => ['Prestations', 'Créer'],
        'settings.services.modifier' => ['Prestations', 'Modifier'],
        'settings.services.supprimer' => ['Prestations', 'Supprimer'],
        'settings.services.export' => ['Prestations', 'Exporter'],
        'settings.services.import' => ['Prestations', 'Importer'],
        'settings.partners.creer' => ['Partenaires', 'Créer'],
        'settings.partners.attachments.voir' => ['Partenaires', 'Télécharger les conventions signées'],
        'partners.wallet.voir' => ['Comptes dépôt partenaires', 'Consulter les soldes et mouvements'],
        'partners.wallet.proof' => ['Comptes dépôt partenaires', 'Télécharger un justificatif'],
        'partners.wallet.credit' => ['Comptes dépôt partenaires', 'Approvisionner'],
        'partners.wallet.debit' => ['Comptes dépôt partenaires', 'Régler sur accord du partenaire'],
        'partners.wallet.reverse' => ['Comptes dépôt partenaires', 'Annuler par contre-opération'],
        'settings.partners.modifier' => ['Partenaires', 'Modifier'],
        'settings.partners.supprimer' => ['Partenaires', 'Supprimer'],
        'settings.partners.export' => ['Partenaires', 'Exporter'],
        'settings.partners.import' => ['Partenaires', 'Importer'],
        'settings.packages.creer' => ["Packs d'hébergement", 'Créer'],
        'settings.packages.modifier' => ["Packs d'hébergement", 'Modifier'],
        'settings.packages.supprimer' => ["Packs d'hébergement", 'Supprimer'],
        'settings.packages.export' => ["Packs d'hébergement", 'Exporter'],
        'settings.packages.import' => ["Packs d'hébergement", 'Importer'],
        'settings.cancellation_policies.creer' => ["Politiques d'annulation", 'Créer'],
        'settings.cancellation_policies.modifier' => ["Politiques d'annulation", 'Modifier'],
        'settings.cancellation_policies.supprimer' => ["Politiques d'annulation", 'Supprimer'],
        'settings.cancellation_policies.default' => ["Politiques d'annulation", 'Choisir la politique par défaut'],
        'settings.quarts.creer' => ['Quarts de travail', 'Créer'],
        'settings.quarts.modifier' => ['Quarts de travail', 'Modifier'],
        'settings.quarts.supprimer' => ['Quarts de travail', 'Supprimer'],
        'settings.regimes.creer' => ['Régimes horaires', 'Créer'],
        'settings.regimes.modifier' => ['Régimes horaires', 'Modifier'],
        'settings.regimes.supprimer' => ['Régimes horaires', 'Supprimer'],

        // ── Boutique ──
        'shop.products.voir' => ['Produits', 'Consulter'],
        'shop.products.creer' => ['Produits', 'Créer'],
        'shop.products.modifier' => ['Produits', 'Modifier'],
        'shop.products.supprimer' => ['Produits', 'Supprimer'],
        'shop.products.export' => ['Produits', 'Exporter'],
        'shop.products.import' => ['Produits', 'Importer'],
        'shop.products.labels' => ['Produits', 'Imprimer étiquettes et QR'],
        'shop.orders.voir' => ['Ventes', 'Consulter'],
        'shop.orders.creer' => ['Ventes', 'Enregistrer une vente'],
        'shop.orders.paid' => ['Ventes', 'Encaisser'],
        'shop.orders.refund' => ['Ventes', 'Rembourser'],
        'shop.orders.receipt' => ['Ventes', 'Imprimer un ticket'],
        'shop.scanner.creer' => ['Ventes', 'Scanner avec téléphone'],
        'shop.cash_register.voir' => ['Caisse de la boutique', 'Consulter'],
        'shop.cash_register.open' => ['Caisse de la boutique', "Afficher l'ouverture"],
        'shop.cash_register.open.creer' => ['Caisse de la boutique', 'Ouvrir la caisse'],
        'shop.cash_register.close' => ['Caisse de la boutique', 'Afficher la clôture'],
        'shop.cash_register.close.creer' => ['Caisse de la boutique', 'Clôturer la caisse'],
        'shop.cash_register.disbursements.creer' => ['Caisse de la boutique', 'Enregistrer une sortie'],

        // ── Utilisateurs ──
        'users.voir' => ['Personnel', 'Consulter'],
        'users.creer' => ['Personnel', 'Créer un compte'],
        'users.modifier' => ['Personnel', 'Modifier un compte'],
        'users.resetPassword' => ['Personnel', 'Réinitialiser un mot de passe'],
        'users.resendWelcome' => ['Personnel', 'Renvoyer les identifiants d\'accès'],
        'users.toggleStatus' => ['Personnel', 'Activer ou désactiver un compte'],

        // ── Ressources Humaines ──
        'rh.mon_dossier.voir' => ['Portail salarié — Mes infos', 'Consulter mon dossier'],
        'rh.mon_dossier.pieces.voir' => ['Portail salarié — Mes infos', 'Télécharger mes pièces'],
        'rh.dossiers.voir' => ['Dossiers salariés', 'Consulter'],
        'rh.dossiers.creer' => ['Dossiers salariés', 'Créer un dossier'],
        'rh.dossiers.modifier' => ['Dossiers salariés', 'Modifier un dossier'],
        'rh.dossiers.supprimer' => ['Dossiers salariés', 'Supprimer un dossier'],
        'rh.dossiers.periodes.cloturer' => ['Périodes d\'emploi', 'Enregistrer une sortie'],
        'rh.dossiers.periodes.ouvrir' => ['Périodes d\'emploi', 'Ouvrir une nouvelle période'],
        'rh.dossiers.contrats.creer' => ['Contrats de travail', 'Enregistrer un contrat'],
        'rh.dossiers.pieces.voir' => ['Pièces justificatives RH', 'Consulter et télécharger'],
        'rh.dossiers.pieces.creer' => ['Pièces justificatives RH', 'Déposer ou remplacer'],
        'rh.dossiers.pieces.supprimer' => ['Pièces justificatives RH', 'Supprimer une pièce'],

        // ── Reprise des données ──
        'reprise.dossiers.voir' => ['Dossiers de reprise', 'Consulter dossiers et rapports'],
        'reprise.dossiers.creer' => ['Dossiers de reprise', 'Ouvrir un dossier'],
        'reprise.dossiers.close' => ['Dossiers de reprise', 'Clôturer un dossier'],
        'reprise.dossiers.supprimer' => ['Dossiers de reprise', 'Mettre un dossier à la corbeille'],
        'reprise.dossiers.export' => ['Dossiers de reprise', 'Exporter le rapprochement CSV'],
        'reprise.carnets.creer' => ['Carnets & lots papier', 'Déclarer un carnet ou une plage'],
        'reprise.justificatifs.voir' => ['Justificatifs privés de reprise', 'Consulter et télécharger'],
        'reprise.justificatifs.creer' => ['Justificatifs privés de reprise', 'Déposer un scan ou classeur'],
        'reprise.justificatifs.supprimer' => ['Justificatifs privés de reprise', 'Supprimer un justificatif'],
        'reprise.pieces.creer' => ['Pièces de reprise', 'Saisir un brouillon'],
        'reprise.pieces.modifier' => ['Pièces de reprise', 'Arbitrer un conflit'],
        'reprise.pieces.import' => ['Pièces de reprise', 'Importer CSV / XLSX'],
        'reprise.pieces.preview' => ['Pièces de reprise', 'Exécuter l\'aperçu sans écriture'],
        'reprise.pieces.valider' => ['Pièces de reprise', 'Valider un brouillon pour intégration'],
        'reprise.pieces.appliquer' => ['Pièces de reprise', 'Appliquer les pièces opérationnelles'],
        'reprise.pieces.appliquer_financier' => ['Pièces de reprise', 'Appliquer pièces financières, caisse & bascule'],
        'reprise.pieces.supprimer' => ['Pièces de reprise', 'Annuler une pièce'],
        'reprise.mappings.voir' => ['Correspondances & Modèles', 'Consulter et télécharger les modèles'],
        'reprise.mappings.creer' => ['Correspondances & Modèles', 'Enregistrer une correspondance'],
        'reprise.mappings.supprimer' => ['Correspondances & Modèles', 'Supprimer une correspondance'],
        'reprise.archive.voir' => ['Archive historique', 'Consulter l\'archive en lecture seule'],
        'reprise.archive.creer' => ['Archive historique', 'Classer une pièce historique'],
        'reprise.archive.export' => ['Archive historique', 'Exporter l\'archive CSV'],

        // ── Divers ──
        'test-popup.voir' => ['Fenêtre de test', 'Consulter'],
    ];

    /** Libellé du service d'un droit. */
    public static function module(string $droit): string
    {
        $prefixe = explode('.', $droit)[0];

        return self::MODULES[$prefixe] ?? $prefixe;
    }

    /** Écran que le droit concerne ; le code faute de nom. */
    public static function ecran(string $droit): string
    {
        return self::LIBELLES[$droit][0] ?? $droit;
    }

    /** Action que le droit permet ; le code faute de nom. */
    public static function action(string $droit): string
    {
        return self::LIBELLES[$droit][1] ?? $droit;
    }

    /** « Bons de commande — Envoyer au fournisseur ». */
    public static function complet(string $droit): string
    {
        return isset(self::LIBELLES[$droit])
            ? self::LIBELLES[$droit][0].' — '.self::LIBELLES[$droit][1]
            : $droit;
    }

    public static function estNomme(string $droit): bool
    {
        return isset(self::LIBELLES[$droit]);
    }

    /** Préfixe de classement d'un droit : le plus précis connu, ou null. */
    private static function prefixe(string $droit): ?string
    {
        $segments = explode('.', $droit);

        for ($n = count($segments); $n >= 1; $n--) {
            $prefixe = implode('.', array_slice($segments, 0, $n));
            if (array_key_exists($prefixe, self::CLASSEMENT)) {
                return $prefixe;
            }
        }

        return null;
    }

    /** Groupe de la matrice d'un droit ; null pour un droit hors matrice. */
    public static function groupe(string $droit): ?string
    {
        if (in_array(explode('.', $droit)[0], self::HORS_MATRICE, true)) {
            return null;
        }

        $prefixe = self::prefixe($droit);

        return $prefixe === null ? 'autre' : self::CLASSEMENT[$prefixe];
    }

    /**
     * Droits rangés pour la matrice : groupe => droits, dans l'ordre des
     * groupes, puis des écrans, puis des actions.
     *
     * @param  iterable<string>  $droits
     * @return array<string, list<string>>
     */
    public static function matrice(iterable $droits): array
    {
        $ordreDesEcrans = array_flip(array_keys(self::CLASSEMENT));
        $ordreDesActions = array_flip(array_keys(self::LIBELLES));
        $groupes = [];

        foreach ($droits as $droit) {
            if (($groupe = self::groupe($droit)) !== null) {
                $groupes[$groupe][] = $droit;
            }
        }

        foreach ($groupes as &$liste) {
            usort($liste, fn (string $a, string $b): int => ($ordreDesEcrans[self::prefixe($a)] ?? PHP_INT_MAX) <=> ($ordreDesEcrans[self::prefixe($b)] ?? PHP_INT_MAX)
                ?: strcmp(self::ecran($a), self::ecran($b))
                ?: ($ordreDesActions[$a] ?? PHP_INT_MAX) <=> ($ordreDesActions[$b] ?? PHP_INT_MAX)
                ?: strcmp($a, $b));
        }
        unset($liste);

        $rang = array_flip(array_keys(self::GROUPES));
        uksort($groupes, fn (string $a, string $b): int => ($rang[$a] ?? PHP_INT_MAX) <=> ($rang[$b] ?? PHP_INT_MAX));

        return $groupes;
    }

    /**
     * Ce que la console d'orchestration affiche de chaque droit : son groupe,
     * son écran, son action. Elle range sa matrice comme celle de l'hôtel.
     *
     * @param  iterable<string>  $droits
     * @return array<string, array{groupe: string, groupe_libelle: string, ecran: string, action: string, rang: int}>
     */
    public static function classement(iterable $droits): array
    {
        $resultat = [];
        $rang = 0;

        foreach (self::matrice($droits) as $groupe => $liste) {
            foreach ($liste as $droit) {
                $resultat[$droit] = [
                    'groupe' => $groupe,
                    'groupe_libelle' => self::GROUPES[$groupe],
                    'ecran' => self::ecran($droit),
                    'action' => self::action($droit),
                    'rang' => $rang++,
                ];
            }
        }

        return $resultat;
    }

    /**
     * Droits rangés par service puis par écran, dans l'ordre des services.
     *
     * @param  iterable<string>  $droits
     * @return array<string, array<string, list<string>>> service => écran => droits
     */
    public static function ranger(iterable $droits): array
    {
        $resultat = [];

        foreach (self::matrice($droits) as $groupe => $liste) {
            foreach ($liste as $droit) {
                $resultat[self::GROUPES[$groupe]][self::ecran($droit)][] = $droit;
            }
        }

        return $resultat;
    }
}
