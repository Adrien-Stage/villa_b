<?php

use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscussionController;
use App\Http\Controllers\GroupBookingController;
use App\Http\Controllers\HousekeepingController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RestaurantBillingController;
use App\Http\Controllers\RestaurantMenuController;
use App\Http\Controllers\RestaurantOrderController;
use App\Http\Controllers\RestaurantPantryController;
use App\Http\Controllers\RestaurantPortalController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\Shop\CashRegisterController;
use App\Http\Controllers\ShopOrderController;
use App\Http\Controllers\ShopProductController;
use App\Http\Controllers\ShopProductLabelController;
use App\Http\Controllers\ShopScannerController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// ===== PWA (application installable) =====
// Publiques : le navigateur récupère le manifeste et les icônes avant même
// que l'utilisateur soit connecté, sinon l'installation est impossible.
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
// Sans extension « .png » : une URL se terminant par .png serait interceptée
// par la règle nginx des fichiers statiques (try_files $uri =404) et n'arriverait
// jamais jusqu'à Laravel, l'icône étant générée à la volée. Le type est de toute
// façon annoncé par l'en-tête Content-Type et par le champ « type » du manifeste.
Route::get('/pwa/icon/{size}', [PwaController::class, 'icon'])->whereNumber('size')
    ->name('pwa.icon');
// Chemin historique demandé d'office par les navigateurs, les marque-pages et
// les aperçus de lien — et référencé comme icône par les notifications push.
// Il servait un fichier vide de 0 octet hérité du squelette Laravel.
Route::get('/favicon.ico', [PwaController::class, 'favicon'])->name('pwa.favicon');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');

// ===== AUTH ROUTES (Breeze) =====
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AchatsController;
use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\AnalyticController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AssistanceController;
use App\Http\Controllers\AuditJournalController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NouveauMotDePasseController;
use App\Http\Controllers\AuxiliaryController;
use App\Http\Controllers\BookingDraftController;
use App\Http\Controllers\BookingMinibarController;
use App\Http\Controllers\CancellationPolicyController;
use App\Http\Controllers\CashClosureReviewController;
use App\Http\Controllers\CustomerCsvController;
use App\Http\Controllers\DossierJournalierController;
use App\Http\Controllers\EditionController;
use App\Http\Controllers\FixedAssetController;
use App\Http\Controllers\HousekeepingMinibarController;
use App\Http\Controllers\InterventionController;
use App\Http\Controllers\InvoiceEditionsController;
use App\Http\Controllers\InvoicePaymentController;
use App\Http\Controllers\LedgerBooksController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\LedgerExchangeController;
use App\Http\Controllers\LedgerFiscalController;
use App\Http\Controllers\LedgerManualEntryController;
use App\Http\Controllers\MailNotificationController;
use App\Http\Controllers\PartnerOrganizationController;
use App\Http\Controllers\PartnerWalletController;
use App\Http\Controllers\PilotageController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\Reception\ReceptionPosController;
use App\Http\Controllers\Reception\ShiftHandoverController;
use App\Http\Controllers\Reprise\RecoveryArchiveController;
use App\Http\Controllers\Reprise\RecoveryCaseController;
use App\Http\Controllers\Reprise\RecoveryItemController;
use App\Http\Controllers\Reprise\RecoveryMappingController;
use App\Http\Controllers\RestaurantBanquetController;
use App\Http\Controllers\RestaurantBarController;
use App\Http\Controllers\RestaurantBreakfastController;
use App\Http\Controllers\RestaurantBuffetController;
use App\Http\Controllers\RestaurantCashRegisterController;
use App\Http\Controllers\RestaurantConsumptionController;
use App\Http\Controllers\RestaurantContextController;
use App\Http\Controllers\RestaurantCsvController;
use App\Http\Controllers\RestaurantKitchenController;
use App\Http\Controllers\RestaurantRecipeController;
use App\Http\Controllers\RestaurantSetupController;
use App\Http\Controllers\RestaurantShiftController;
use App\Http\Controllers\RestaurantStockCountController;
use App\Http\Controllers\RestaurantWasteController;
use App\Http\Controllers\Rh\EmployeeController;
use App\Http\Controllers\Rh\EmployeePortalController;
use App\Http\Controllers\RoleRightsController;
use App\Http\Controllers\RoomCostSheetController;
use App\Http\Controllers\RoomCostSheetCsvController;
use App\Http\Controllers\RoomCsvController;
use App\Http\Controllers\RoomPackageController;
use App\Http\Controllers\RoomRateController;
use App\Http\Controllers\ServiceCatalogController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SettingsCsvController;
use App\Http\Controllers\ShopProductCsvController;
use App\Http\Controllers\SiteSyncController;
use App\Http\Controllers\StockItemCsvController;
use App\Http\Controllers\SupplierInvoiceController;
use App\Http\Controllers\SupportSessionController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\WorkRegimeController;
use App\Http\Controllers\WorkShiftController;

// L'ancienne console « admin global » (/admin) est retirée : reste de
// l'époque multi-établissements, elle gérait des établissements depuis
// l'intérieur de l'un d'eux. L'administrateur — le service informatique de
// l'hôtel — se connecte comme tout le monde ; ses écrans (journal d'audit,
// rôles et droits, interventions) vivent dans l'application.

// Entrée en mode assistance depuis le PMS (jeton signé, pas d'auth préalable)
Route::get('/assistance/enter', [AssistanceController::class, 'enter'])->name('assistance.enter');

// Login & page de veille (écran verrouillé après inactivité)
Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store']);
Route::get('/veille', [AuthenticatedSessionController::class, 'standby'])->name('veille');

// Logout
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

// Page d'accueil → dashboard si connecté, sinon login directement
Route::get('/', function () {
    return Auth::check() ? redirect()->route('dashboard') : redirect()->route('login');
});

// ===== PORTAIL CLIENT (QR MENU) =====
Route::prefix('portal')->name('portal.')->middleware('module:restaurant')->group(function () {
    Route::get('/{tenant:slug}/restaurant', [RestaurantPortalController::class, 'menu'])->name('restaurant.menu');
    Route::post('/{tenant:slug}/restaurant/orders', [RestaurantPortalController::class, 'store'])
        ->name('restaurant.store');
    Route::get('/{tenant:slug}/restaurant/orders/{order}', [RestaurantPortalController::class, 'order'])
        ->whereNumber('order')->name('restaurant.order');
});

// Toutes les routes de l'app nécessitent d'être connecté et vérifié
Route::middleware(['auth', 'verified'])->group(function () {

    // --- DASHBOARD & LANCEUR D'APPLICATIONS ---
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');
    Route::get('/dashboard/activite', [DashboardController::class, 'overview'])
        ->name('dashboard.overview');

    // --- PARAMETRES ---
    // Visible par tous : le contrôleur et la vue n'ouvrent que les onglets que
    // le rôle permet, et renvoient au profil la personne sans onglet à régler.
    // L'écriture (settings.update, export, import) reste sous « permission ».
    Route::get('/settings', [SettingsController::class, 'index'])
        ->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'update'])
        ->name('settings.update')
        ->middleware('permission');
    Route::get('/settings/export/{tab}', [SettingsCsvController::class, 'exportSettings'])
        ->name('settings.export')
        ->middleware('permission');
    Route::post('/settings/import/{tab}', [SettingsCsvController::class, 'importSettings'])
        ->name('settings.import')
        ->middleware('permission');

    // Catalogue des prestations (onglet "Prestations" des paramètres)
    Route::middleware('permission')->group(function () {
        Route::post('/settings/services', [ServiceCatalogController::class, 'store'])
            ->name('settings.services.store');
        Route::put('/settings/services/{serviceItem}', [ServiceCatalogController::class, 'update'])
            ->name('settings.services.update');
        Route::delete('/settings/services/{serviceItem}', [ServiceCatalogController::class,
            'destroy'])
            ->name('settings.services.destroy');

        Route::get('/settings/services-export', [SettingsCsvController::class, 'exportServices'])
            ->name('settings.services.export');
        Route::post('/settings/services-import', [SettingsCsvController::class, 'importServices'])
            ->name('settings.services.import');

        // Organisations partenaires (onglet "Partenaires" des paramètres).
        // Réservé au manager : ces conventions engagent des remises.
        Route::post('/settings/partners', [PartnerOrganizationController::class, 'store'])
            ->name('settings.partners.store');
        Route::put('/settings/partners/{partnerOrganization}',
            [PartnerOrganizationController::class, 'update'])
            ->name('settings.partners.update');
        Route::delete('/settings/partners/{partnerOrganization}',
            [PartnerOrganizationController::class, 'destroy'])
            ->name('settings.partners.destroy');
        Route::get('/settings/partners-export', [SettingsCsvController::class, 'exportPartners'])
            ->name('settings.partners.export');
        Route::post('/settings/partners-import', [SettingsCsvController::class, 'importPartners'])
            ->name('settings.partners.import');
        Route::get('/settings/partners/{partnerOrganization}/attachments/{attachment}',
            [PartnerOrganizationController::class, 'attachment'])
            ->name('settings.partners.attachments.show');

        // Packs d'hébergement (onglet "Hébergement" des paramètres).
        Route::post('/settings/packages', [RoomPackageController::class, 'store'])
            ->name('settings.packages.store');
        Route::put('/settings/packages/{roomPackage}', [RoomPackageController::class, 'update'])
            ->name('settings.packages.update');
        Route::delete('/settings/packages/{roomPackage}', [RoomPackageController::class,
            'destroy'])
            ->name('settings.packages.destroy');
        Route::get('/settings/packages-export', [SettingsCsvController::class, 'exportPackages'])
            ->name('settings.packages.export');
        Route::post('/settings/packages-import', [SettingsCsvController::class, 'importPackages'])
            ->name('settings.packages.import');

        // Politiques d'annulation (onglet "Hébergement" des paramètres).
        Route::post('/settings/cancellation-policies', [CancellationPolicyController::class,
            'store'])
            ->name('settings.cancellation_policies.store');
        Route::put('/settings/cancellation-policies/{cancellationPolicy}',
            [CancellationPolicyController::class, 'update'])
            ->name('settings.cancellation_policies.update');
        Route::delete('/settings/cancellation-policies/{cancellationPolicy}',
            [CancellationPolicyController::class, 'destroy'])
            ->name('settings.cancellation_policies.destroy');
        Route::post('/settings/cancellation-policies/{cancellationPolicy}/default',
            [CancellationPolicyController::class, 'setDefault'])
            ->name('settings.cancellation_policies.default');
    });

    // --- COMPTES DÉPÔT PARTENAIRES ---
    Route::middleware('permission')->group(function () {
        $wallets = PartnerWalletController::class;
        Route::get('/partners/deposits', [$wallets, 'index'])->name('partners.wallet.index');
        Route::get('/partners/{partner}/deposit', [$wallets, 'show'])->name('partners.wallet.show');
        Route::post('/partners/{partner}/deposit/credit', [$wallets, 'credit'])->name('partners.wallet.credit');
        Route::post('/partners/{partner}/deposit/debit', [$wallets, 'debit'])->name('partners.wallet.debit');
        Route::post('/partners/{partner}/deposit/{entry}/reverse', [$wallets, 'reverse'])
            ->name('partners.wallet.reverse');
        Route::get('/partners/{partner}/deposit/{entry}/proof', [$wallets, 'proof'])->name('partners.wallet.proof');
    });

    // --- ASSISTANT IA (Kuété) ---
    Route::post('/ai-chat', [AiAssistantController::class, 'chat'])->name('ai.chat');

    // --- REPRISE DE CAISSE (HEBERGEMENT & BOUTIQUE) ---
    Route::post('/cash-register/resume', [App\Http\Controllers\Reception\CashRegisterController::class, 'resume'])
        ->name('cash_register.resume');

    // --- NOTIFICATIONS INTERNES ---
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/unread', [NotificationController::class, 'unread'])->name('unread');
        Route::post('/{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('readAll');
    });

    // Abonnements Web Push (notifications système)
    Route::prefix('push')->name('push.')->group(function () {
        Route::get('/vapid-key', [PushSubscriptionController::class, 'vapidKey'])->name('vapid');
        Route::post('/subscribe', [PushSubscriptionController::class, 'store'])
            ->name('subscribe');
        Route::post('/unsubscribe', [PushSubscriptionController::class, 'destroy'])
            ->name('unsubscribe');
    });

    // --- TICKETS DE SUPPORT (bouton « Suggestion » de la barre supérieure) ---
    // Ouvert à tous les rôles : c'est le canal par lequel le personnel remonte
    // un problème ou une amélioration au support technique, qui les traite
    // depuis l'ERP. Aucun module ni rôle requis, sinon la remontée se perdrait
    // exactement là où elle est la plus utile.
    Route::prefix('support-tickets')->name('support-tickets.')->group(function () {
        Route::get('/', [SupportTicketController::class, 'index'])->name('index');
        Route::post('/', [SupportTicketController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('store');
    });

    // --- DISCUSSION INTERNE ---
    Route::prefix('discussions')->name('discussions.')->middleware('module:discussions')->group(function () {
        Route::get('/', [DiscussionController::class, 'index'])->name('index');
        Route::get('/conversations/list', [DiscussionController::class, 'conversationsList'])
            ->name('conversations.list');
        Route::get('/unread-summary', [DiscussionController::class, 'unreadSummary'])->name('unreadSummary');
        Route::post('/conversations', [DiscussionController::class, 'createConversation'])->name('conversations.store');
        Route::patch('/conversations/{conversation}', [DiscussionController::class, 'updateGroup'])
            ->name('conversations.update');
        Route::post('/conversations/{conversation}/members', [DiscussionController::class, 'addGroupMembers'])
            ->name('conversations.members.store');
        Route::delete('/conversations/{conversation}/members/{member}', [DiscussionController::class,
            'removeGroupMember'])->name('conversations.members.destroy');
        Route::post('/conversations/{conversation}/leave', [DiscussionController::class, 'leaveGroup'])
            ->name('conversations.leave');
        Route::get('/conversations/{conversation}/poll', [DiscussionController::class, 'poll'])
            ->name('conversations.poll');
        Route::post('/conversations/{conversation}/archive', [DiscussionController::class, 'archiveConversation'])
            ->name('conversations.archive');
        Route::delete('/conversations/{conversation}', [DiscussionController::class, 'destroyConversation'])
            ->name('conversations.destroy');
        Route::delete('/messages/{message}', [DiscussionController::class, 'destroyMessage'])->name('messages.destroy');
        Route::post('/', [DiscussionController::class, 'store'])->name('store');
    });

    // --- PROFIL ---
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    // Mot de passe provisoire : l'employé choisit le sien avant d'aller plus
    // loin (ExigerNouveauMotDePasse).
    Route::get('/mot-de-passe/nouveau', [NouveauMotDePasseController::class, 'edit'])
        ->name('password.nouveau');
    Route::put('/mot-de-passe/nouveau', [NouveauMotDePasseController::class, 'update'])
        ->name('password.nouveau.update');

    // --- CHAMBRES ---
    // Chambres : géré par manager/réception. Le housekeeping change les statuts
    // depuis son propre module, plus depuis cette rubrique.
    Route::prefix('rooms')->name('rooms.')->middleware('permission')->group(function () {
        Route::get('/', [RoomController::class, 'index'])->name('index');
        Route::post('/', [RoomController::class, 'store'])->middleware('permission')->name('store');

        // Import / export CSV — déclarés avant /{room} pour ne pas être
        // capturés par le binding de modèle (sinon "export" = id de chambre)
        Route::get('/export', [RoomCsvController::class, 'exportRooms'])
            ->middleware('permission')->name('export');
        Route::post('/import', [RoomCsvController::class, 'importRooms'])
            ->middleware('permission')->name('import');
        Route::get('/types/export', [RoomCsvController::class, 'exportTypes'])
            ->middleware('permission')->name('types.export');
        Route::post('/types/import', [RoomCsvController::class, 'importTypes'])
            ->middleware('permission')->name('types.import');

        Route::get('/{room}', [RoomController::class, 'show'])->name('show');
        Route::put('/{room}', [RoomController::class, 'update'])->middleware('permission')->name('update');
        Route::delete('/{room}', [RoomController::class, 'destroy'])->middleware('permission')->name('destroy');
        Route::delete('/{room}/images/{image}', [RoomController::class, 'destroyImage'])->middleware('permission')
            ->name('images.destroy');

        // Types de chambres - seulement manager
        Route::post('/types/store', [RoomController::class, 'storeType'])->middleware('permission')
            ->name('types.store');
        Route::put('/types/{roomType}', [RoomController::class, 'updateType'])->middleware('permission')
            ->name('types.update');
        Route::delete('/types/{roomType}', [RoomController::class, 'destroyType'])->middleware('permission')
            ->name('types.destroy');
    });

    // --- PILOTAGE (contrôle de gestion) ---
    // Tableau de bord, budget, prévisions et seuils d'alerte : le contrôleur de gestion et
    // le responsable financier les établissent, la direction les valide et consulte.
    Route::prefix('pilotage')->name('pilotage.')->middleware('permission')->group(function () {
        $c = PilotageController::class;

        Route::get('/', [$c, 'index'])->name('index');
        Route::put('/seuils', [$c, 'updateSeuils'])->name('seuils.update');
        Route::get('/budget', [$c, 'budget'])->name('budget.index');
        Route::put('/budget/{annee}', [$c, 'updateBudget'])->whereNumber('annee')->name('budget.update');
        Route::post('/budget/{annee}/valider', [$c, 'validateBudget'])->whereNumber('annee')->name('budget.valider');
        Route::get('/previsions', [$c, 'forecast'])->name('forecast.index');
        Route::put('/previsions/{annee}', [$c, 'updateForecast'])->whereNumber('annee')->name('forecast.update');
        Route::post('/previsions/{annee}/valider', [$c, 'validateForecast'])->whereNumber('annee')
            ->name('forecast.valider');
    });

    // --- GRILLE TARIFAIRE DES CHAMBRES ---
    // Prix de base et tarifs par critère : le responsable financier, la
    // direction et le chef de réception la fixent ; la réception la consulte.
    Route::prefix('hebergement/tarifs')->name('rooms.rates.')->middleware('permission')->group(function () {
        $c = RoomRateController::class;

        Route::get('/', [$c, 'index'])->name('index');
        Route::post('/', [$c, 'store'])->name('store');
        Route::put('/types/{roomType}', [$c, 'updateType'])->whereNumber('roomType')->name('types.update');
        Route::put('/{rate}', [$c, 'update'])->whereNumber('rate')->name('update');
        Route::delete('/{rate}', [$c, 'destroy'])->whereNumber('rate')->name('destroy');
    });

    // --- FICHES TECHNIQUES DES CHAMBRES (marge sur une chambre louée) ---
    // Donnée de gestion : réservée au manager et au comptable. Préfixe hors du
    // groupe « rooms » pour ne pas heurter sa route rooms/{room}.
    Route::prefix('hebergement/fiches-techniques')->name('rooms.cost_sheets.')->middleware('permission')
        ->group(function () {
            $c = RoomCostSheetController::class;

            Route::get('/', [$c, 'index'])->name('index');
            // Déclaré avant /{roomType} par prudence, même si la contrainte
            // numérique protège déjà : l'ordre reste lisible pour la suite.
            Route::get('/export', [RoomCostSheetCsvController::class, 'export'])->name('export');
            // Document consolidé — impression, PDF, tableur, traitement de texte.
            // Distinct du classeur ci-dessus, qui sert à remplir les fiches et se
            // réimporte : celui-ci se lit et se classe.
            Route::get('/document', [$c, 'document'])->name('document');
            Route::post('/import', [RoomCostSheetCsvController::class, 'import'])->name('import');
            Route::get('/{roomType}', [$c, 'show'])->whereNumber('roomType')->name('show');
            Route::put('/{roomType}/hypotheses', [$c, 'updateAssumptions'])->whereNumber('roomType')->name('assumptions');
            Route::post('/{roomType}/demarrage-rapide', [$c, 'applyStarter'])->whereNumber('roomType')->name('starter');
            Route::post('/{roomType}/postes', [$c, 'storeItem'])->whereNumber('roomType')->name('items.store');
            Route::put('/{roomType}/postes/{item}', [$c, 'updateItem'])->whereNumber('roomType')->whereNumber('item')
                ->name('items.update');
            Route::delete('/{roomType}/postes/{item}', [$c, 'destroyItem'])->whereNumber('roomType')->whereNumber('item')
                ->name('items.destroy');
        });
    Route::post('/rooms/{room}/status', [RoomController::class, 'updateStatus'])
        ->middleware('permission')
        ->name('rooms.updateStatus');

    // --- AGENDA ---
    // L'agenda a sa propre entrée de menu : le calendrier des séjours n'est
    // plus une seconde vue de la liste des réservations.
    Route::get('/agenda', [BookingController::class, 'agenda'])
        ->middleware('permission')
        ->name('agenda.index');

    // --- MODE POS RÉCEPTION ---
    Route::prefix('reception/pos')->name('reception.pos.')->middleware('permission')->group(function () {
        Route::get('/', [ReceptionPosController::class, 'index'])->name('index');
        Route::post('/sales', [ReceptionPosController::class, 'store'])
            ->name('sales.store');
        Route::get('/sales/{sale}/receipt', [ReceptionPosController::class, 'receipt'])
            ->name('receipt');
        Route::get('/history', [ReceptionPosController::class, 'history'])
            ->name('history');
    });

    // --- RÉSERVATIONS ---
    Route::prefix('bookings')->name('bookings.')->middleware('permission')->group(function () {
        Route::get('/', [BookingController::class, 'index'])->name('index');
        Route::get('/create', [BookingController::class, 'create'])->name('create');
        Route::post('/', [BookingController::class, 'store'])->name('store');

        // --- BROUILLONS DE RÉSERVATION ---
        Route::prefix('drafts')->name('drafts.')->group(function () {
            Route::get('/', [BookingDraftController::class, 'index'])
                ->name('index');
            Route::post('/save', [BookingDraftController::class, 'save'])
                ->name('save');
            Route::get('/{token}/resume', [BookingDraftController::class, 'resume'])
                ->name('resume');
            Route::get('/{token}/continue', [BookingDraftController::class, 'continue'])
                ->name('continue');
            Route::delete('/{token}', [BookingDraftController::class, 'destroy'])
                ->name('destroy');
        });

        // Caisse Réception
        Route::get('/cash-register', [App\Http\Controllers\Reception\CashRegisterController::class, 'index'])
            ->name('cash_register.index');
        Route::get('/cash-register/open', [App\Http\Controllers\Reception\CashRegisterController::class,
            'showOpenForm'])->name('cash_register.open');
        Route::post('/cash-register/open', [App\Http\Controllers\Reception\CashRegisterController::class, 'open'])
            ->name('cash_register.open.store');
        Route::post('/cash-register/disbursements', [App\Http\Controllers\Reception\CashRegisterController::class,
            'storeDisbursement'])->name('cash_register.disbursements.store');
        // Fermeture : celui qui a ouvert la caisse la ferme (le contrôleur
        // scope la session à auth()->id()) — pas de restriction de rôle.
        Route::get('/cash-register/close', [App\Http\Controllers\Reception\CashRegisterController::class,
            'showCloseForm'])->name('cash_register.close');
        Route::post('/cash-register/close', [App\Http\Controllers\Reception\CashRegisterController::class, 'close'])
            ->name('cash_register.close.store');

        // Passation de service : en fin de quart, le réceptionniste remet le
        // tiroir et ses consignes ; celui qui lui succède les reprend après
        // avoir lu ce que le quart a fait. Déclarées avant /{booking}.
        Route::get('/passations', [ShiftHandoverController::class, 'index'])
            ->name('handovers.index');
        Route::middleware('caisse')->group(function () {
            Route::get('/passation/remettre', [ShiftHandoverController::class,
                'create'])->name('handovers.create');
            Route::post('/passation/remettre', [ShiftHandoverController::class,
                'store'])->name('handovers.store');
        });
        Route::get('/passations/{handover}', [ShiftHandoverController::class, 'show'])
            ->whereNumber('handover')->name('handovers.show');
        Route::get('/passations/{handover}/reprendre', [ShiftHandoverController::class,
            'take'])->whereNumber('handover')->name('handovers.take');
        Route::post('/passations/{handover}/reprendre', [ShiftHandoverController::class,
            'takeStore'])->whereNumber('handover')->name('handovers.take.store');

        Route::get('/{booking}', [BookingController::class, 'show'])->name('show');
        Route::get('/{booking}/summary', [BookingController::class, 'summary'])->name('summary');
        Route::get('/{booking}/edit', [BookingController::class, 'edit'])->name('edit');

        // Envoi du code de check-in : hors caisse, expédier un courriel
        // n'engage aucun mouvement d'espèces.
        Route::post('/{booking}/code-checkin', [BookingController::class, 'sendCheckinCode'])
            ->name('checkin_code.send');

        // Validation d'un séjour offert : aucun argent ne circule, et la
        // traçabilité ne vient pas du verrou de caisse mais de l'écriture au
        // journal d'audit que pose approve() — approbateur, client, valeur du
        // manque à gagner. Exiger une caisse ouverte bloquait l'arbitrage du
        // manager au moment même où on le sollicite, et le faisait en
        // redirigeant en silence : l'approbation semblait aboutir sans l'avoir
        // fait.
        Route::post('/{booking}/approve', [BookingController::class, 'approve'])->name('approve');
        Route::get('/{booking}/cancellation-receipt', [BookingController::class, 'cancellationReceipt'])
            ->name('cancellation_receipt');

        // Départ du client : la réception demande le relevé du mini-bar avant
        // de clore la note. Rien n'est encaissé : la caisse n'est pas exigée.
        Route::post('/{booking}/mini-bar', [BookingMinibarController::class, 'request'])
            ->name('minibar.request');

        // Actions métier : impossibles tant que la caisse n'est pas ouverte
        Route::middleware('caisse')->group(function () {
            Route::put('/{booking}', [BookingController::class, 'update'])->name('update');
            Route::post('/{booking}/checkin', [BookingController::class, 'checkIn'])->name('checkIn');
            Route::post('/{booking}/checkout', [BookingController::class, 'checkOut'])->name('checkOut');
            Route::post('/{booking}/confirm', [BookingController::class, 'confirm'])->name('confirm');
            Route::post('/{booking}/cancel', [BookingController::class, 'cancel'])->name('cancel');
            Route::post('/{booking}/folio', [BookingController::class, 'addFolioItem'])->middleware('permission')
                ->name('folio.add');
            Route::delete('/{booking}/folio/{folioItem}', [BookingController::class, 'removeFolioItem'])
                ->middleware('permission')->name('folio.remove');
            Route::post('/{booking}/payment', [BookingController::class, 'addPayment'])->middleware('permission')
                ->name('payment.add');
        });
    });

    Route::prefix('groups')->name('groups.')->middleware('permission')->group(function () {
        Route::get('/', [GroupBookingController::class, 'index'])->name('index');
        Route::get('/create', [GroupBookingController::class, 'create'])->middleware('permission')
            ->name('create');
        Route::post('/', [GroupBookingController::class, 'store'])->middleware('permission')
            ->name('store');
        Route::get('/{groupBooking}', [GroupBookingController::class, 'show'])->name('show');
        Route::post('/{groupBooking}/room', [GroupBookingController::class, 'addRoom'])->middleware('permission')
            ->name('addRoom');
        Route::delete('/{groupBooking}/room/{booking}', [GroupBookingController::class, 'removeRoom'])
            ->middleware('permission')->name('removeRoom');
        Route::post('/{groupBooking}/checkin', [GroupBookingController::class, 'checkInAll'])->name('checkInAll');
        Route::post('/{groupBooking}/checkout', [GroupBookingController::class, 'checkOutAll'])->name('checkOutAll');
        Route::post('/{groupBooking}/folio', [GroupBookingController::class, 'addGroupFolioItem'])->name('folio.add');
        Route::post('/{groupBooking}/payment', [GroupBookingController::class, 'addGroupPayment'])
            ->middleware('permission')->name('payment.add');
        Route::get('/{groupBooking}/invoice', [GroupBookingController::class, 'invoice'])->middleware('permission')
            ->name('invoice');
        Route::get('/{groupBooking}/edit', [GroupBookingController::class, 'edit'])->middleware('permission')
            ->name('edit');
        Route::put('/{groupBooking}', [GroupBookingController::class, 'update'])->middleware('permission')
            ->name('update');
        Route::post('/{groupBooking}/cancel', [GroupBookingController::class, 'cancel'])->middleware('permission')
            ->name('cancel');
    });

    // --- CLIENTS ---
    Route::prefix('customers')->name('customers.')->middleware('permission')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        // Import / export CSV — déclarés avant /{customer} pour ne pas être capturés par le binding.
        Route::get('/export', [CustomerCsvController::class, 'export'])
            ->middleware('permission')->name('export');
        Route::post('/import', [CustomerCsvController::class, 'import'])
            ->middleware('permission')->name('import');
        Route::get('/create', [CustomerController::class, 'create'])->middleware('permission')->name('create');
        Route::post('/', [CustomerController::class, 'store'])->middleware('permission')->name('store');
        Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
        Route::get('/{customer}/edit', [CustomerController::class, 'edit'])->middleware('permission')->name('edit');
        Route::put('/{customer}', [CustomerController::class, 'update'])->middleware('permission')->name('update');
    });

    // --- HOUSEKEEPING ---
    Route::prefix('housekeeping')->name('housekeeping.')->middleware(['permission', 'module:housekeeping'])
        ->group(function () {
            Route::get('/', [HousekeepingController::class, 'index'])->name('index');
            // Qui a nettoyé, contrôlé, rechargé quelle chambre, et à quelle heure.
            Route::get('/suivi', [HousekeepingController::class, 'journal'])->name('journal.index');
            Route::post('/teams', [HousekeepingController::class, 'storeTeam'])->middleware('permission')
                ->name('teams.store');
            Route::post('/assignments', [HousekeepingController::class, 'assignRooms'])->middleware('permission')
                ->name('assignments.store');
            Route::post('/{room}/clean', [HousekeepingController::class, 'markCleaning'])->name('clean');
            Route::post('/{room}/ready', [HousekeepingController::class, 'markReady'])->name('ready');
            Route::post('/{room}/inspect', [HousekeepingController::class, 'markInspected'])->name('inspect');
            Route::post('/{room}/available', [HousekeepingController::class, 'markAvailable'])->name('available');
            Route::post('/{room}/reject', [HousekeepingController::class, 'rejectCleaning'])->name('reject');
            Route::post('/{room}/issue', [HousekeepingController::class, 'reportIssue'])->name('issue');
            Route::post('/{room}/resolve-issue', [HousekeepingController::class, 'resolveIssue'])->name('resolve_issue');
            Route::post('/{room}/transmettre-technique', [HousekeepingController::class, 'escalateToTechnique'])
                ->name('transmettre_technique');
            // Recouche d'une chambre occupée : le client la garde.
            Route::post('/{room}/recouche', [HousekeepingController::class, 'markStayoverDone'])->name('stayover');

            // Mini-bars : réglages (articles, prix, dépôt, dotations), puis le
            // mini-bar de chaque chambre — relevé des consommations et rechargement.
            Route::get('/mini-bars', [HousekeepingMinibarController::class,
                'index'])->name('minibar.index');
            Route::post('/mini-bars/depot', [HousekeepingMinibarController::class,
                'depot'])->name('minibar.depot');
            Route::post('/mini-bars/articles', [HousekeepingMinibarController::class,
                'storeArticle'])->name('minibar.articles.store');
            Route::put('/mini-bars/articles/{article}', [HousekeepingMinibarController::class,
                'updateArticle'])->whereNumber('article')->name('minibar.articles.update');
            Route::put('/mini-bars/dotations/{roomType}', [HousekeepingMinibarController::class,
                'updateStandards'])->whereNumber('roomType')->name('minibar.standards.update');
            Route::get('/{room}/mini-bar', [HousekeepingMinibarController::class,
                'show'])->whereNumber('room')->name('minibar.rooms.show');
            Route::put('/{room}/mini-bar/dotation', [HousekeepingMinibarController::class,
                'updateRoom'])->whereNumber('room')->name('minibar.rooms.update');
            Route::post('/{room}/mini-bar/releve', [HousekeepingMinibarController::class,
                'check'])->whereNumber('room')->name('minibar.check');
            Route::post('/{room}/mini-bar/recharge', [HousekeepingMinibarController::class,
                'restock'])->whereNumber('room')->name('minibar.restock');
            Route::post('/{room}/mini-bar/defectueux', [HousekeepingMinibarController::class,
                'reportDefective'])->whereNumber('room')->name('minibar.defective');
        });

    // --- RESTAURANT (menus) ---
    // Restaurant dans lequel on travaille : le choix ne donne aucun droit,
    // il ne fait que borner ce que les écrans montrent.
    Route::post('/restaurant/restaurant-courant', [RestaurantContextController::class, 'choisir'])
        ->middleware('module:restaurant')->name('restaurant.courant');

    // Lecture (manager peut consulter), Écriture réservée au staff restaurant
    Route::prefix('restaurant')->name('restaurant.')->middleware(['permission', 'module:restaurant'])
        ->group(function () {
            Route::get('/menus', [RestaurantMenuController::class, 'index'])->name('menus.index');
            Route::get('/menus-export', [RestaurantCsvController::class, 'exportMenus'])
                ->name('menus.export');
            Route::get('/breakfast', [RestaurantBreakfastController::class, 'index'])
                ->name('breakfast.index');
            Route::post('/breakfast/{entitlement}/serve', [RestaurantBreakfastController::class,
                'serve'])->whereNumber('entitlement')->name('breakfast.serve');
            Route::get('/orders', [RestaurantOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [RestaurantOrderController::class, 'show'])->whereNumber('order')
                ->name('orders.show');
            Route::get('/kitchen', [RestaurantKitchenController::class, 'index'])
                ->name('kitchen.index');
            // Chaque restaurant a son bar : les boissons y sont préparées.
            Route::get('/bar', [RestaurantKitchenController::class, 'bar'])->name('bar.index');
            Route::get('/bar/depot', [RestaurantBarController::class, 'depot'])
                ->name('bar.depot.index');
            Route::get('/bar/carte', [RestaurantBarController::class, 'menu'])->name('bar.menu.index');
            Route::get('/bar/ventes', [RestaurantBarController::class, 'sales'])
                ->name('bar.sales.index');
            Route::get('/bar/bouteilles/{bottle}', [RestaurantBarController::class, 'bottle'])
                ->whereNumber('bottle')->name('bar.bottles.show');
            Route::post('/bar/bouteilles', [RestaurantBarController::class, 'open'])
                ->name('bar.open_bottle');
            Route::post('/bar/bouteilles/{bottle}/comptage', [RestaurantBarController::class, 'count'])
                ->whereNumber('bottle')->name('bar.count_bottle');
            Route::post('/bar/bouteilles/{bottle}/attribution', [RestaurantBarController::class,
                'allocate'])->whereNumber('bottle')->name('bar.allocate_volume');
            Route::put('/bar/carte/{item}', [RestaurantBarController::class, 'configure'])
                ->whereNumber('item')->name('bar.configure');
        });

    // Gestion du restaurant : coûts, stocks et inventaires. La salle en est
    // écartée — masquer le lien sans fermer l'URL n'aurait rien masqué.
    Route::prefix('restaurant')->name('restaurant.')->middleware(['permission', 'module:restaurant'])
        ->group(function () {
            Route::get('/pantry-export', [RestaurantCsvController::class, 'exportPantry'])
                ->name('pantry.export');
            Route::get('/recipes-export', [RestaurantCsvController::class, 'exportRecipes'])
                ->name('recipes.export');
            Route::get('/pantry', [RestaurantPantryController::class, 'index'])->name('pantry.index');
            Route::get('/recipes', [RestaurantRecipeController::class, 'index'])
                ->name('recipes.index');
            Route::get('/recipes/recueil', [RestaurantRecipeController::class, 'printAll'])
                ->name('recipes.recueil');
            Route::get('/recipes/{recipe}/print', [RestaurantRecipeController::class, 'print'])
                ->whereNumber('recipe')->name('recipes.print');
            Route::get('/bar/menu/{item}/print', [RestaurantRecipeController::class, 'printBarDrink'])
                ->whereNumber('item')->name('bar.menu.print');
            Route::get('/stock-counts', [RestaurantStockCountController::class, 'index'])
                ->name('stock_counts.index');
            Route::get('/stock-counts/{stockCount}', [RestaurantStockCountController::class, 'show'])
                ->whereNumber('stockCount')->name('stock_counts.show');
            Route::get('/waste', [RestaurantWasteController::class, 'index'])->name('waste.index');
            Route::get('/waste/create', [RestaurantWasteController::class, 'create'])
                ->name('waste.create');
            Route::get('/waste/{waste}', [RestaurantWasteController::class, 'show'])
                ->whereNumber('waste')->name('waste.show');
            Route::get('/waste/{waste}/print', [RestaurantWasteController::class, 'print'])
                ->whereNumber('waste')->name('waste.print');
            Route::get('/consumption', [RestaurantConsumptionController::class, 'index'])
                ->name('consumption.index');
        });

    // Cuisine : réception des bons et signalement des plats prêts (cuisinier + chef)
    Route::prefix('restaurant')->name('restaurant.')->middleware(['permission', 'module:restaurant'])
        ->group(function () {
            Route::post('/orders/{order}/preparing', [RestaurantOrderController::class, 'markPreparing'])
                ->whereNumber('order')->name('orders.preparing');
            Route::post('/orders/{order}/ready', [RestaurantOrderController::class, 'markReady'])->whereNumber('order')
                ->name('orders.ready');
        });

    // Salle : prise de service, transmission en cuisine, service (serveur + chef)
    Route::prefix('restaurant')->name('restaurant.')->middleware(['permission', 'module:restaurant'])
        ->group(function () {
            Route::post('/shifts/open', [RestaurantShiftController::class, 'open'])
                ->name('shifts.open');
            Route::post('/shifts/close', [RestaurantShiftController::class, 'close'])
                ->name('shifts.close');

            Route::post('/orders/{order}/send-to-kitchen', [RestaurantOrderController::class, 'sendToKitchen'])
                ->whereNumber('order')->name('orders.send_to_kitchen');
            Route::post('/orders/{order}/served', [RestaurantOrderController::class, 'markServed'])->whereNumber('order')
                ->name('orders.served');
            Route::post('/orders/{order}/bar-ready', [RestaurantKitchenController::class, 'barReady'])
                ->whereNumber('order')->name('orders.bar_ready');
            Route::post('/orders/{order}/claim', [RestaurantOrderController::class, 'claim'])->whereNumber('order')
                ->name('orders.claim');
            Route::post('/orders/{order}/reassign', [RestaurantOrderController::class, 'reassign'])->whereNumber('order')
                ->name('orders.reassign');
        });

    // Écriture RESTAURANT — manager exclu
    Route::prefix('restaurant')->name('restaurant.')->middleware(['permission', 'module:restaurant'])
        ->group(function () {
            Route::post('/orders', [RestaurantOrderController::class, 'store'])->name('orders.store');
            Route::post('/orders/{order}/status', [RestaurantOrderController::class, 'updateStatus'])->whereNumber('order')
                ->name('orders.status');
            // Le serveur n'ouvre plus le garde-manger : il n'a plus à en sortir
            // des mouvements de stock.
            Route::post('/pantry/items/{item}/movements', [RestaurantPantryController::class, 'storeMovement'])
                ->middleware('permission')->name('pantry.movements.store');

            Route::middleware('permission')->group(function () {
                Route::post('/menus/categories', [RestaurantMenuController::class, 'storeCategory'])
                    ->name('menus.categories.store');
                Route::put('/menus/categories/{category}', [RestaurantMenuController::class, 'updateCategory'])
                    ->name('menus.categories.update');
                Route::delete('/menus/categories/{category}', [RestaurantMenuController::class, 'destroyCategory'])
                    ->name('menus.categories.destroy');

                Route::post('/menus-import', [RestaurantCsvController::class, 'importMenus'])
                    ->name('menus.import');
                Route::post('/pantry-import', [RestaurantCsvController::class, 'importPantry'])
                    ->name('pantry.import');
                Route::post('/recipes-import', [RestaurantCsvController::class, 'importRecipes'])
                    ->name('recipes.import');
                Route::post('/menus/items', [RestaurantMenuController::class, 'storeItem'])->name('menus.items.store');
                Route::put('/menus/items/{item}', [RestaurantMenuController::class, 'updateItem'])
                    ->name('menus.items.update');
                Route::delete('/menus/items/{item}', [RestaurantMenuController::class, 'destroyItem'])
                    ->name('menus.items.destroy');

                Route::post('/pantry/categories', [RestaurantPantryController::class, 'storeCategory'])
                    ->name('pantry.categories.store');
                Route::put('/pantry/categories/{category}', [RestaurantPantryController::class, 'updateCategory'])
                    ->name('pantry.categories.update');
                Route::delete('/pantry/categories/{category}', [RestaurantPantryController::class, 'destroyCategory'])
                    ->name('pantry.categories.destroy');

                Route::post('/pantry/items', [RestaurantPantryController::class, 'storeItem'])->name('pantry.items.store');
                Route::put('/pantry/items/{item}', [RestaurantPantryController::class, 'updateItem'])
                    ->name('pantry.items.update');
                Route::delete('/pantry/items/{item}', [RestaurantPantryController::class, 'destroyItem'])
                    ->name('pantry.items.destroy');

                // Réception de marchandise : saisie en unités d'achat, valorisée.
                Route::post('/pantry/items/{item}/receive', [RestaurantPantryController::class, 'receive'])
                    ->name('pantry.items.receive');

                // Fiches techniques
                Route::post('/recipes', [RestaurantRecipeController::class, 'store'])
                    ->name('recipes.store');
                Route::put('/recipes/{recipe}', [RestaurantRecipeController::class, 'update'])
                    ->name('recipes.update');
                Route::delete('/recipes/{recipe}', [RestaurantRecipeController::class, 'destroy'])
                    ->name('recipes.destroy');
                Route::post('/recipes/{recipe}/produce', [RestaurantRecipeController::class,
                    'produce'])->name('recipes.produce');

                // Inventaire physique
                Route::post('/stock-counts', [RestaurantStockCountController::class, 'store'])
                    ->name('stock_counts.store');
                Route::put('/stock-counts/{stockCount}', [RestaurantStockCountController::class,
                    'update'])->name('stock_counts.update');
                Route::post('/stock-counts/{stockCount}/soumettre',
                    [RestaurantStockCountController::class, 'submit'])->whereNumber('stockCount')
                    ->name('stock_counts.submit');
                Route::post('/stock-counts/{stockCount}/rejeter',
                    [RestaurantStockCountController::class, 'reject'])->whereNumber('stockCount')
                    ->name('stock_counts.reject');
                Route::post('/stock-counts/{stockCount}/close', [RestaurantStockCountController::class,
                    'close'])->name('stock_counts.close');
                Route::post('/stock-counts/{stockCount}/annuler',
                    [RestaurantStockCountController::class, 'cancel'])->whereNumber('stockCount')
                    ->name('stock_counts.cancel');
                Route::delete('/stock-counts/{stockCount}', [RestaurantStockCountController::class,
                    'destroy'])->name('stock_counts.destroy');

                // Déclaration de pertes & gaspillage
                Route::post('/waste', [RestaurantWasteController::class, 'store'])
                    ->name('waste.store');
            });
        });

    // --- RESTAURANT (facturation interne) ---
    // Lecture (manager peut consulter)
    Route::prefix('restaurant')->name('restaurant.')->middleware(['permission', 'module:restaurant'])
        ->group(function () {
            Route::get('/billing', [RestaurantBillingController::class, 'index'])->name('billing.index');
            Route::get('/billing/{order}', [RestaurantBillingController::class, 'show'])->whereNumber('order')
                ->name('billing.show');
            Route::get('/billing/{order}/receipt', [RestaurantBillingController::class, 'receipt'])->whereNumber('order')
                ->name('billing.receipt');

            // Caisse du restaurant : une par restaurant, une session par personne.
            Route::get('/cash-register', [RestaurantCashRegisterController::class, 'index'])
                ->name('cash_register.index');
            Route::get('/cash-register/open', [RestaurantCashRegisterController::class,
                'showOpenForm'])->name('cash_register.open');
            Route::get('/cash-register/close', [RestaurantCashRegisterController::class,
                'showCloseForm'])->name('cash_register.close');
        });

    // Écriture facturation — manager exclu
    Route::prefix('restaurant')->name('restaurant.')->middleware(['permission', 'module:restaurant'])
        ->group(function () {
            Route::post('/billing/{order}/paid', [RestaurantBillingController::class, 'markPaid'])->whereNumber('order')
                ->name('billing.paid');
            Route::post('/billing/{order}/unpaid', [RestaurantBillingController::class, 'markUnpaid'])->whereNumber('order')
                ->name('billing.unpaid');

            Route::post('/cash-register/open', [RestaurantCashRegisterController::class, 'open'])
                ->name('cash_register.open.store');
            Route::post('/cash-register/close', [RestaurantCashRegisterController::class, 'close'])
                ->name('cash_register.close.store');
            Route::post('/cash-register/disbursements', [RestaurantCashRegisterController::class,
                'storeDisbursement'])->name('cash_register.disbursements.store');
        });

    // --- RESTAURANTS MULTIPLES ---
    // Les restaurants de l'hôtel, leurs salles et leurs équipes ; le buffet au
    // forfait ; les banquets réservés dans l'un ou l'autre restaurant.
    Route::prefix('restaurant')->name('restaurant.')->middleware(['permission', 'module:restaurant'])
        ->group(function () {
            Route::get('/restaurants', [RestaurantSetupController::class, 'index'])
                ->name('restaurants.index');
            Route::post('/restaurants', [RestaurantSetupController::class, 'store'])
                ->name('restaurants.store');
            Route::put('/restaurants/{restaurant}', [RestaurantSetupController::class, 'update'])
                ->whereNumber('restaurant')->name('restaurants.update');
            Route::put('/restaurants/{restaurant}/equipe', [RestaurantSetupController::class,
                'updateTeam'])->whereNumber('restaurant')->name('restaurants.team.update');
            Route::post('/restaurants/{restaurant}/salles', [RestaurantSetupController::class,
                'storeSpace'])->whereNumber('restaurant')->name('restaurants.spaces.store');
            Route::put('/salles/{space}', [RestaurantSetupController::class, 'updateSpace'])
                ->whereNumber('space')->name('restaurants.spaces.update');

            Route::get('/buffets', [RestaurantBuffetController::class, 'index'])
                ->name('buffets.index');
            Route::post('/buffets', [RestaurantBuffetController::class, 'store'])
                ->name('buffets.store');
            Route::get('/buffets/{buffet}', [RestaurantBuffetController::class, 'show'])
                ->whereNumber('buffet')->name('buffets.show');
            Route::post('/buffets/{buffet}/entries', [RestaurantBuffetController::class, 'storeEntry'])
                ->whereNumber('buffet')->name('buffets.entries.store');
            Route::post('/buffets/{buffet}/close', [RestaurantBuffetController::class, 'close'])
                ->whereNumber('buffet')->name('buffets.close');

            Route::get('/banquets', [RestaurantBanquetController::class, 'index'])
                ->name('banquets.index');
            Route::post('/banquets', [RestaurantBanquetController::class, 'store'])
                ->name('banquets.store');
            Route::get('/banquets/{banquet}', [RestaurantBanquetController::class, 'show'])
                ->whereNumber('banquet')->name('banquets.show');
            Route::get('/banquets/{banquet}/imprimer', [RestaurantBanquetController::class, 'print'])
                ->whereNumber('banquet')->name('banquets.print');
            Route::put('/banquets/{banquet}', [RestaurantBanquetController::class, 'update'])
                ->whereNumber('banquet')->name('banquets.update');
            Route::post('/banquets/{banquet}/status', [RestaurantBanquetController::class, 'status'])
                ->whereNumber('banquet')->name('banquets.status');
            Route::post('/banquets/{banquet}/payments', [RestaurantBanquetController::class,
                'storePayment'])->whereNumber('banquet')->name('banquets.payments.store');
        });

    Route::prefix('invoices')->name('invoices.')->middleware('permission')->group(function () {
        Route::get('/{invoice}', [InvoiceController::class, 'show'])->name('show');
        // Facture complémentaire (mini-bar relevé après le départ), réglée
        // plus tard à la caisse de la réception.
        Route::post('/{invoice}/encaissement', [InvoicePaymentController::class, 'store'])
            ->middleware('caisse')->name('payments.store');
    });

    // --- ÉDITIONS ---
    // Le point où l'on retrouve tout ce qui s'imprime : registres, situations,
    // pièces. Chaque édition pose en plus le droit des données qu'elle montre.
    Route::middleware('permission')->prefix('editions')->name('editions.')->group(function () {
        $editions = EditionController::class;
        Route::get('/', [$editions, 'index'])->name('index');
        $dossier = DossierJournalierController::class;
        Route::get('/dossier-journalier', [$dossier, 'show'])->name('dossier');
        Route::get('/dossier-journalier/imprimer', [$dossier, 'print'])->name('dossier.print');
        Route::get('/dossier-journalier/telecharger', [$dossier, 'export'])->name('dossier.export');
        $factures = InvoiceEditionsController::class;
        Route::get('/factures-transversales', [$factures, 'index'])->name('factures.index');
        Route::get('/factures-transversales/clients/{invoice}/piece-jointe', [$factures, 'attachment'])
            ->whereNumber('invoice')->name('factures.attachment');
        Route::get('/factures-transversales/{type}/{invoice}', [$factures, 'show'])
            ->where(['type' => 'clients|fournisseurs', 'invoice' => '[A-Za-z0-9-]+'])->name('factures.show');
        Route::get('/{edition}', [$editions, 'show'])->where('edition', '[a-z0-9-]+')->name('show');
        Route::get('/{edition}/imprimer', [$editions, 'print'])->where('edition', '[a-z0-9-]+')->name('print');
        Route::get('/{edition}/telecharger', [$editions, 'export'])->where('edition', '[a-z0-9-]+')->name('export');
    });

    // --- PLANNING DES QUARTS ---
    // Chaque chef place son personnel sur les quarts de l'hôtel, semaine par
    // semaine ; chacun consulte ses quarts.
    Route::middleware('permission')->group(function () {
        Route::get('/planning', [PlanningController::class, 'index'])->name('planning.index');
        Route::post('/planning/affectations', [PlanningController::class, 'store'])
            ->name('planning.affectations.store');
        Route::delete('/planning/affectations/{affectation}', [PlanningController::class,
            'destroy'])->whereNumber('affectation')->name('planning.affectations.destroy');
        Route::post('/planning/recopier', [PlanningController::class, 'recopier'])
            ->name('planning.recopier');
        Route::post('/planning/publier', [PlanningController::class, 'publier'])
            ->name('planning.publier');

        // Les régimes et quarts de l'hôtel, définis par la direction (Paramètres › Horaires & quarts).
        Route::post('/settings/regimes', [WorkRegimeController::class, 'store'])
            ->name('settings.regimes.store');
        Route::put('/settings/regimes/{regime}', [WorkRegimeController::class, 'update'])
            ->whereNumber('regime')->name('settings.regimes.update');
        Route::delete('/settings/regimes/{regime}', [WorkRegimeController::class, 'destroy'])
            ->whereNumber('regime')->name('settings.regimes.destroy');

        Route::post('/settings/quarts', [WorkShiftController::class, 'store'])
            ->name('settings.quarts.store');
        Route::put('/settings/quarts/{quart}', [WorkShiftController::class, 'update'])
            ->whereNumber('quart')->name('settings.quarts.update');
        Route::delete('/settings/quarts/{quart}', [WorkShiftController::class, 'destroy'])
            ->whereNumber('quart')->name('settings.quarts.destroy');
    });

    // --- RESSOURCES HUMAINES (Lot 1 : Dossier salarié & Portail « Mes infos ») ---
    Route::prefix('rh')->name('rh.')->middleware(['permission', 'module:rh'])->group(function () {
        Route::get('/mon-dossier', [EmployeePortalController::class, 'show'])
            ->name('mon_dossier.show');
        Route::get('/mon-dossier/pieces/{document}', [EmployeePortalController::class, 'downloadDocument'])
            ->whereNumber('document')->name('mon_dossier.pieces.show');

        Route::get('/dossiers', [EmployeeController::class, 'index'])->name('dossiers.index');
        Route::get('/dossiers/nouveau', [EmployeeController::class, 'create'])
            ->name('dossiers.create');
        Route::post('/dossiers', [EmployeeController::class, 'store'])->name('dossiers.store');
        Route::get('/dossiers/{employe}', [EmployeeController::class, 'show'])
            ->whereNumber('employe')->name('dossiers.show');
        Route::get('/dossiers/{employe}/modifier', [EmployeeController::class, 'edit'])
            ->whereNumber('employe')->name('dossiers.edit');
        Route::put('/dossiers/{employe}', [EmployeeController::class, 'update'])
            ->whereNumber('employe')->name('dossiers.update');
        Route::delete('/dossiers/{employe}', [EmployeeController::class, 'destroy'])
            ->whereNumber('employe')->name('dossiers.destroy');

        Route::post('/dossiers/{employe}/periodes/cloturer', [EmployeeController::class, 'closePeriod'])
            ->whereNumber('employe')->name('dossiers.periodes.cloturer');
        Route::post('/dossiers/{employe}/periodes/ouvrir', [EmployeeController::class, 'reopenPeriod'])
            ->whereNumber('employe')->name('dossiers.periodes.ouvrir');

        Route::post('/dossiers/{employe}/contrats', [EmployeeController::class, 'storeContract'])
            ->whereNumber('employe')->name('dossiers.contrats.store');

        Route::post('/dossiers/{employe}/pieces', [EmployeeController::class, 'storeDocument'])
            ->whereNumber('employe')->name('dossiers.pieces.store');
        Route::get('/dossiers/{employe}/pieces/{document}', [EmployeeController::class, 'downloadDocument'])
            ->whereNumber(['employe', 'document'])->name('dossiers.pieces.show');
        Route::delete('/dossiers/{employe}/pieces/{document}', [EmployeeController::class, 'destroyDocument'])
            ->whereNumber(['employe', 'document'])->name('dossiers.pieces.destroy');
    });

    // --- REPRISE DES DONNÉES (Migration, Pannes & Archive historique) ---
    Route::prefix('reprise')->name('reprise.')->middleware('permission')->group(function () {
        $cases = RecoveryCaseController::class;
        $items = RecoveryItemController::class;
        $mappings = RecoveryMappingController::class;
        $archive = RecoveryArchiveController::class;

        Route::get('/dossiers', [$cases, 'index'])->name('dossiers.index');
        Route::get('/dossiers/nouveau', [$cases, 'create'])->name('dossiers.create');
        Route::post('/dossiers', [$cases, 'store'])->name('dossiers.store');
        Route::get('/dossiers/{dossier}', [$cases, 'show'])->whereNumber('dossier')->name('dossiers.show');
        Route::post('/dossiers/{dossier}/cloturer', [$cases, 'close'])->whereNumber('dossier')->name('dossiers.close');
        Route::delete('/dossiers/{dossier}', [$cases, 'destroy'])->whereNumber('dossier')->name('dossiers.destroy');
        Route::get('/dossiers/{dossier}/rapport', [$cases, 'report'])->whereNumber('dossier')->name('dossiers.report');
        Route::get('/dossiers/{dossier}/export', [$cases, 'export'])->whereNumber('dossier')->name('dossiers.export');

        Route::post('/dossiers/{dossier}/carnets', [$cases, 'storeRegister'])->whereNumber('dossier')->name('carnets.store');
        Route::post('/dossiers/{dossier}/justificatifs', [$cases, 'storeAttachment'])->whereNumber('dossier')->name('justificatifs.store');
        Route::get('/dossiers/{dossier}/justificatifs/{justificatif}', [$cases, 'downloadAttachment'])
            ->whereNumber(['dossier', 'justificatif'])->name('justificatifs.show');
        Route::delete('/dossiers/{dossier}/justificatifs/{justificatif}', [$cases, 'destroyAttachment'])
            ->whereNumber(['dossier', 'justificatif'])->name('justificatifs.destroy');

        Route::post('/dossiers/{dossier}/pieces', [$items, 'store'])->whereNumber('dossier')->name('pieces.store');
        Route::post('/dossiers/{dossier}/pieces/import-apercu', [$items, 'importPreview'])
            ->whereNumber('dossier')->name('pieces.import_preview');
        Route::post('/dossiers/{dossier}/pieces/import-confirmer', [$items, 'importCommit'])
            ->whereNumber('dossier')->name('pieces.import_commit');
        Route::post('/dossiers/{dossier}/pieces/apercu', [$items, 'preview'])
            ->whereNumber('dossier')->name('pieces.preview');
        Route::post('/dossiers/{dossier}/pieces/appliquer-lot', [$items, 'applyBatch'])
            ->whereNumber('dossier')->name('pieces.apply_batch');
        Route::post('/dossiers/{dossier}/pieces/{piece}/conflit', [$items, 'resolve'])
            ->whereNumber(['dossier', 'piece'])->name('pieces.resolve');
        Route::post('/dossiers/{dossier}/pieces/{piece}/valider', [$items, 'validateItem'])
            ->whereNumber(['dossier', 'piece'])->name('pieces.validate');
        Route::post('/dossiers/{dossier}/pieces/{piece}/appliquer', [$items, 'apply'])
            ->whereNumber(['dossier', 'piece'])->name('pieces.apply');
        Route::post('/dossiers/{dossier}/pieces/{piece}/appliquer-financier', [$items, 'applyFinancial'])
            ->whereNumber(['dossier', 'piece'])->name('pieces.apply_financial');
        Route::post('/dossiers/{dossier}/pieces/{piece}/annuler', [$items, 'cancel'])
            ->whereNumber(['dossier', 'piece'])->name('pieces.cancel');

        Route::get('/correspondances', [$mappings, 'index'])->name('mappings.index');
        Route::post('/correspondances', [$mappings, 'store'])->name('mappings.store');
        Route::delete('/correspondances/{mapping}', [$mappings, 'destroy'])->whereNumber('mapping')->name('mappings.destroy');
        Route::get('/correspondances/modele/{type}', [$mappings, 'downloadTemplate'])->name('mappings.template');

        Route::get('/archive', [$archive, 'index'])->name('archive.index');
        Route::post('/archive', [$archive, 'store'])->name('archive.store');
        Route::get('/archive/export', [$archive, 'export'])->name('archive.export');
        Route::get('/archive/{archive}', [$archive, 'show'])->whereNumber('archive')->name('archive.show');
        Route::get('/archive/{archive}/justificatif', [$archive, 'attachment'])
            ->whereNumber('archive')->name('archive.attachment');
    });

    // --- UTILISATEURS (staff) ---
    Route::prefix('users')->name('users.')->middleware('permission')->group(function () {
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::post('/', [UserManagementController::class, 'store'])->name('store');
        Route::get('/{user}', [UserManagementController::class, 'show'])->whereNumber('user')->name('show');
        Route::put('/{user}', [UserManagementController::class, 'update'])->name('update');
        Route::post('/{user}/toggle-status', [UserManagementController::class, 'toggleStatus'])->name('toggleStatus');
        Route::post('/{user}/reinitialiser-mot-de-passe', [UserManagementController::class, 'resetPassword'])
            ->whereNumber('user')->name('resetPassword');
        Route::post('/{user}/renvoyer-bienvenue', [MailNotificationController::class,
            'resendWelcome'])->whereNumber('user')->name('resendWelcome');
    });

    // --- NOTIFICATIONS EMAIL (MailerSend) ---
    Route::prefix('notifications/mail')->name('mail.')->middleware('auth')->group(function () {
        Route::post('/test', [MailNotificationController::class, 'sendTest'])->name('test');
        Route::post('/purchase-orders/{order}', [MailNotificationController::class,
            'sendPurchaseOrder'])->whereNumber('order')->name('purchase_order');
    });

    // --- ADMINISTRATION (service informatique) ---
    // L'administrateur règle les rôles et les droits de l'hôtel — la couche de
    // l'établissement —, consulte le journal, et n'écrit dans l'exploitation
    // que pendant une intervention déclarée, motivée et tracée.
    Route::middleware('permission')->group(function () {
        $droits = RoleRightsController::class;
        Route::get('/droits', [$droits, 'index'])->name('droits.index');
        Route::put('/droits', [$droits, 'update'])->name('droits.update');
        Route::post('/droits/apercu', [$droits, 'apercu'])->name('droits.apercu');
        Route::post('/droits/exceptions', [$droits, 'storeException'])->name('droits.exceptions.store');
        Route::delete('/droits/exceptions/{grant}', [$droits, 'destroyException'])->whereNumber('grant')
            ->name('droits.exceptions.destroy');

        $interventions = InterventionController::class;
        Route::get('/interventions', [$interventions, 'index'])->name('interventions.index');
        Route::post('/interventions', [$interventions, 'store'])->name('interventions.store');
        Route::post('/interventions/{intervention}/terminer', [$interventions, 'terminer'])->whereNumber('intervention')
            ->name('interventions.terminer');

        Route::get('/journal-audit', [AuditJournalController::class, 'index'])
            ->name('audit.index');
        Route::get('/support/sessions', [SupportSessionController::class, 'index'])
            ->name('support.sessions.index');
    });

    // --- COMPTABILITÉ (comptabilité de caisse : hébergement + resto + boutique) ---
    Route::prefix('accounting')->name('accounting.')->middleware('permission')->group(function () {
        $c = AccountingController::class;

        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/journal', [$c, 'journal'])->name('journal');
        Route::get('/compte-de-resultat', [$c, 'incomeStatement'])->name('income_statement');

        // Comptage contradictoire : file des caisses comptées attendant la
        // contresignature d'un tiers. Le contrôleur vérifie lui-même que
        // l'utilisateur est habilité selon la politique de l'établissement,
        // et qu'il n'est pas le déclarant.
        $rev = CashClosureReviewController::class;

        Route::get('/controles-caisse', [$rev, 'index'])->name('cash_reviews');
        Route::post('/controles-caisse/{session}', [$rev, 'store'])->whereNumber('session')->name('cash_reviews.store');
        Route::get('/creances', [$c, 'receivables'])->name('receivables');
        Route::get('/caisse', [$c, 'cash'])->name('cash');
        Route::get('/journal-encaissements', [$c, 'revenueJournal'])->name('revenue_journal');
        Route::get('/journal-encaissements/exporter', [$c, 'exportRevenueJournal'])->name('revenue_journal.export');

        Route::get('/depenses', [$c, 'expenses'])->name('expenses');
        Route::post('/depenses', [$c, 'storeExpense'])->name('expenses.store');
        Route::put('/depenses/{expense}', [$c, 'updateExpense'])->name('expenses.update');
        Route::delete('/depenses/{expense}', [$c, 'destroyExpense'])->name('expenses.destroy');

        // --- COMPTABILITÉ AVANCÉE (grand livre SYSCOHADA) ---
        // S'ajoute à la comptabilité de caisse ci-dessus sans la remplacer :
        // l'une répond au quotidien de la réception, l'autre à l'obligation
        // légale et au pilotage.
        // Activable par établissement depuis l'ERP : tout le monde n'a pas
        // besoin d'un grand livre. La comptabilité de caisse ci-dessus, elle,
        // reste toujours accessible.
        Route::prefix('ledger')->name('ledger.')->middleware('module:ledger')->group(function () {
            $l = LedgerController::class;

            Route::get('/', [$l, 'index'])->name('index');
            Route::get('/plan-de-comptes', [$l, 'accounts'])->name('accounts');
            Route::post('/plan-de-comptes', [$l, 'storeAccountConfiguration'])->name('accounts.store');
            Route::get('/journaux', [$l, 'journals'])->name('journals');
            Route::get('/grand-livre', [$l, 'generalLedger'])->name('general');
            Route::get('/balance', [$l, 'balance'])->name('balance');

            // Clôture journalière — déclarée avant /ecritures/{entry}.
            Route::get('/cloture', [$l, 'nightAudits'])->name('night_audit');
            Route::post('/cloture', [$l, 'runNightAudit'])->name('night_audit.run');

            // Périodes et exercices — le verrouillage matérialise l'Article 22.
            Route::get('/periodes', [$l, 'periods'])->name('periods');
            Route::post('/exercices', [$l, 'openYear'])->name('years.open');
            $books = LedgerBooksController::class;
            Route::get('/livres', [$books, 'index'])->name('statutory.index');
            Route::get('/livres/export', [$books, 'export'])->name('statutory.export');
            Route::post('/exercices/{year}/arrete', [$books, 'close'])->name('statutory.close');
            Route::post('/exercices/{year}/dsf', [$books, 'dsf'])->name('statutory.dsf');
            $exchange = LedgerExchangeController::class;
            Route::get('/echanges', [$exchange, 'index'])->name('exchange.index');
            Route::post('/echanges/import', [$exchange, 'import'])->name('exchange.import');
            Route::post('/echanges/paiements', [$exchange, 'payment'])->name('exchange.payment');
            Route::post('/echanges/pointage/{line}', [$exchange, 'matchLine'])->whereNumber('line')->name('exchange.match');
            $assets = FixedAssetController::class;
            Route::get('/immobilisations', [$assets, 'index'])->name('assets.index');
            Route::post('/immobilisations', [$assets, 'store'])->name('assets.store');
            $fiscal = LedgerFiscalController::class;
            Route::get('/fiscalite', [$fiscal, 'index'])->name('fiscal.index');
            Route::post('/fiscalite', [$fiscal, 'store'])->name('fiscal.store');
            Route::get('/fiscalite/pieces/{event}', [$fiscal, 'export'])->whereNumber('event')->name('fiscal.export');
            Route::post('/periodes/{period}/verrouiller', [$l, 'lockPeriod'])->name('periods.lock');
            Route::post('/periodes/{period}/deverrouiller', [$l, 'unlockPeriod'])->name('periods.unlock');

            // Reprise des à-nouveaux — déclarée avant /ecritures/{entry}.
            Route::get('/a-nouveaux', [$l, 'openingBalance'])->name('opening');
            Route::post('/a-nouveaux', [$l, 'storeOpeningBalance'])->name('opening.store');

            // Comptabilité auxiliaire et lettrage : le détail par tiers derrière
            // les comptes collectifs, et la balance âgée qui en découle.
            $aux = AuxiliaryController::class;

            Route::get('/auxiliaire', [$aux, 'index'])->name('auxiliary');
            Route::get('/auxiliaire/tiers', [$aux, 'ledger'])->name('auxiliary.ledger');
            Route::get('/balance-agee', [$aux, 'agedBalance'])->name('aged');
            Route::post('/lettrage', [$aux, 'reconcile'])->name('reconcile');
            Route::post('/lettrage/annuler', [$aux, 'unreconcile'])->name('reconcile.undo');
            Route::post('/lettrage/auto', [$aux, 'autoReconcile'])->name('reconcile.auto');

            // Fournisseurs : factures reçues et retenues à la source.
            $fou = SupplierInvoiceController::class;

            Route::get('/fournisseurs', [$fou, 'index'])->name('suppliers');
            Route::get('/fournisseurs/nouvelle', [$fou, 'create'])->name('suppliers.create');
            Route::post('/fournisseurs', [$fou, 'store'])->name('suppliers.store');
            Route::post('/fournisseurs/avances', [$fou, 'advance'])->name('suppliers.advance');
            Route::get('/retenues', [$fou, 'withholdingStatement'])->name('withholding');
            Route::get('/fournisseurs/{invoice}', [$fou, 'show'])->whereNumber('invoice')->name('suppliers.show');
            Route::post('/fournisseurs/{invoice}/reglements', [$fou, 'pay'])->whereNumber('invoice')->name('suppliers.pay');

            // Analytique (classe 9) : rentabilité par point de vente.
            $ana = AnalyticController::class;

            Route::get('/analytique', [$ana, 'index'])->name('analytic');
            Route::get('/analytique/marges', [$ana, 'margins'])->name('analytic.margins');
            Route::post('/analytique/reflet', [$ana, 'postMirror'])->name('analytic.mirror');

            $manual = LedgerManualEntryController::class;
            Route::get('/ecritures/nouvelle', [$manual, 'create'])->name('entry.create');
            Route::get('/ecritures/facture-client', [$manual, 'invoicePreset'])->name('entry.invoice_preset');
            Route::post('/ecritures', [$manual, 'store'])->name('entry.store');
            Route::get('/ecritures/{entry}/modifier', [$manual, 'edit'])->whereNumber('entry')->name('entry.edit');
            Route::put('/ecritures/{entry}', [$manual, 'update'])->whereNumber('entry')->name('entry.update');
            Route::post('/ecritures/{entry}/valider', [$manual, 'validateEntry'])->whereNumber('entry')->name('entry.validate');
            Route::delete('/ecritures/{entry}', [$manual, 'destroy'])->whereNumber('entry')->name('entry.destroy');
            Route::post('/ecritures/{entry}/extourne-brouillon', [$manual, 'reverseAndRedraft'])->whereNumber('entry')->name('entry.reverse_redraft');

            Route::get('/ecritures/{entry}', [$l, 'show'])->whereNumber('entry')->name('entry');
            Route::post('/ecritures/{entry}/extourne', [$l, 'reverse'])->whereNumber('entry')->name('entry.reverse');
        });
    });

    // --- ACHATS ---
    // Le tableau de bord du circuit d'achat : demandes à approuver et à
    // commander, bons à envoyer, livraisons attendues, alertes de stock. Les
    // écrans du circuit eux-mêmes restent ceux de l'économat (economat.*).
    Route::prefix('achats')->name('achats.')->middleware('permission')->group(function () {
        Route::get('/', [AchatsController::class, 'index'])->name('index');
    });

    // --- ÉCONOMAT / INVENTAIRE ---
    Route::prefix('economat')->name('economat.')->group(function () {
        $eco = 'App\\Http\\Controllers\\Economat\\';

        // Gestion du magasin : réservée à l'économe (et manager/admin).
        Route::middleware('permission')->group(function () use ($eco) {
            Route::get('/', [$eco.'EconomatController', 'index'])->name('index');

            // Articles
            Route::get('/articles', [$eco.'StockItemController', 'index'])->name('items.index');
            Route::post('/articles', [$eco.'StockItemController', 'store'])->name('items.store');
            // Import / export CSV — avant /articles/{item} (contrainte numérique, pas de collision).
            Route::get('/articles-export', [StockItemCsvController::class, 'export'])
                ->name('items.export');
            Route::post('/articles-import', [StockItemCsvController::class, 'import'])
                ->name('items.import');
            Route::get('/articles/{item}', [$eco.'StockItemController', 'show'])->whereNumber('item')
                ->name('items.show');
            Route::put('/articles/{item}', [$eco.'StockItemController', 'update'])->whereNumber('item')
                ->name('items.update');
            Route::put('/articles/{item}/politique-stock', [$eco.'StockItemController', 'updatePolicy'])
                ->whereNumber('item')->name('items.policy.modifier');
            Route::post('/articles/{item}/ajustement', [$eco.'StockItemController', 'adjust'])->whereNumber('item')
                ->name('items.adjust');
            Route::post('/articles/{item}/reprise', [$eco.'StockItemController', 'opening'])->whereNumber('item')
                ->name('items.opening');
            Route::post('/articles/{item}/fournisseurs', [$eco.'StockItemController', 'linkSupplier'])
                ->whereNumber('item')->name('items.suppliers.link');
            Route::delete('/articles/{item}/fournisseurs/{supplier}', [$eco.'StockItemController', 'unlinkSupplier'])
                ->whereNumber('item')->whereNumber('supplier')->name('items.suppliers.unlink');
            // Transformation : conditionnements de l'article et ouverture d'unités fermées.
            Route::get('/articles/{item}/transformation', [$eco.'StockItemTransformationController', 'show'])
                ->whereNumber('item')->name('items.transformation.show');
            Route::post('/articles/{item}/conditionnements', [$eco.'StockItemTransformationController', 'packagings'])
                ->whereNumber('item')->name('items.transformation.packagings');
            Route::post('/articles/{item}/ouverture', [$eco.'StockItemTransformationController', 'open'])
                ->whereNumber('item')->name('items.transformation.open');
            Route::post('/articles/{item}/decoupe', [$eco.'StockItemTransformationController', 'cut'])
                ->whereNumber('item')->name('items.transformation.cut');
            Route::get('/decoupes/{cut}', [$eco.'StockCutController', 'show'])->whereNumber('cut')->name('cuts.show');
            Route::get('/decoupes/{cut}/imprimer', [$eco.'StockCutController', 'print'])->whereNumber('cut')
                ->name('cuts.print');
            Route::delete('/articles/{item}', [$eco.'StockItemController', 'destroy'])->whereNumber('item')
                ->name('items.destroy');

            // Unités de stockage des articles (réglées dans Paramètres › Économat)
            Route::post('/unites', [$eco.'StockUnitController', 'store'])->name('units.store');
            Route::put('/unites/{unite}', [$eco.'StockUnitController', 'update'])->whereNumber('unite')
                ->name('units.update');
            Route::delete('/unites/{unite}', [$eco.'StockUnitController', 'destroy'])->whereNumber('unite')
                ->name('units.destroy');

            // Zones de rangement de l'économat (Paramètres › Économat), et la zone d'un article.
            Route::post('/zones', [$eco.'StorageZoneController', 'store'])->name('zones.store');
            Route::put('/zones/{zone}', [$eco.'StorageZoneController', 'update'])->whereNumber('zone')
                ->name('zones.update');
            Route::delete('/zones/{zone}', [$eco.'StorageZoneController', 'destroy'])->whereNumber('zone')
                ->name('zones.destroy');
            Route::put('/articles/{item}/zone', [$eco.'StorageZoneController', 'moveItem'])->whereNumber('item')
                ->name('items.zone');

            // Sorties de matériel hors de l'établissement (prêt, réparation, don…)
            Route::get('/sorties-externes', [$eco.'ExternalIssueController', 'index'])->name('external_issues.index');
            Route::get('/sorties-externes/export', [$eco.'ExternalIssueController', 'export'])
                ->name('external_issues.export');
            Route::get('/sorties-externes/nouvelle', [$eco.'ExternalIssueController', 'create'])
                ->name('external_issues.create');
            Route::post('/sorties-externes', [$eco.'ExternalIssueController', 'store'])
                ->name('external_issues.store');
            Route::get('/sorties-externes/{sortie}', [$eco.'ExternalIssueController', 'show'])->whereNumber('sortie')
                ->name('external_issues.show');
            Route::get('/sorties-externes/{sortie}/imprimer', [$eco.'ExternalIssueController', 'print'])
                ->whereNumber('sortie')->name('external_issues.print');
            Route::post('/sorties-externes/{sortie}/annuler', [$eco.'ExternalIssueController', 'cancel'])
                ->whereNumber('sortie')->name('external_issues.cancel');

            // Classeur Excel d'un magasin (central ou dépôt) : export, import avec aperçu.
            Route::get('/classeur', [$eco.'StockWorkbookController', 'index'])->name('classeur.index');
            Route::get('/classeur/export', [$eco.'StockWorkbookController', 'export'])->name('classeur.export');
            Route::post('/classeur/import', [$eco.'StockWorkbookController', 'import'])->name('classeur.import');
            Route::get('/classeur/imports/{import}', [$eco.'StockWorkbookController', 'show'])->whereNumber('import')
                ->name('classeur.show');
            Route::post('/classeur/imports/{import}/confirmer', [$eco.'StockWorkbookController', 'confirm'])
                ->whereNumber('import')->name('classeur.confirm');

            // Mouvements de stock : tous les articles, ou la fiche de stock d'un seul
            Route::get('/mouvements', [$eco.'StockMovementController', 'index'])->name('movements.index');
            Route::get('/mouvements/export', [$eco.'StockMovementController', 'export'])->name('movements.export');

            // Catégories d'articles et leur compte de stock
            Route::get('/categories', [$eco.'StockCategoryController', 'index'])->name('categories.index');
            Route::post('/categories', [$eco.'StockCategoryController', 'store'])->name('categories.store');
            Route::put('/categories/{category}', [$eco.'StockCategoryController', 'update'])->whereNumber('category')
                ->name('categories.update');
            Route::delete('/categories/{category}', [$eco.'StockCategoryController', 'destroy'])
                ->whereNumber('category')->name('categories.destroy');

            // Dépôts de service (étages, mini-bar, bar, pâtisserie…)
            Route::get('/depots', [$eco.'ServiceStoreController', 'index'])->name('stores.index');
            Route::post('/depots', [$eco.'ServiceStoreController', 'store'])->name('stores.store');
            Route::get('/depots/{store}', [$eco.'ServiceStoreController', 'show'])->whereNumber('store')
                ->name('stores.show');
            Route::put('/depots/{store}', [$eco.'ServiceStoreController', 'update'])->whereNumber('store')
                ->name('stores.update');
            Route::delete('/depots/{store}', [$eco.'ServiceStoreController', 'destroy'])->whereNumber('store')
                ->name('stores.destroy');
            // Bons de transfert : l'économat approvisionne ses propres dépôts.
            Route::get('/depots/{store}/approvisionner', [$eco.'StockTransferController', 'create'])
                ->whereNumber('store')->name('transfers.create');
            Route::post('/depots/{store}/approvisionner', [$eco.'StockTransferController', 'store'])
                ->whereNumber('store')->name('transfers.store');
            Route::get('/transferts/{transfert}', [$eco.'StockTransferController', 'show'])->whereNumber('transfert')
                ->name('transfers.show');
            Route::get('/transferts/{transfert}/imprimer', [$eco.'StockTransferController', 'print'])
                ->whereNumber('transfert')->name('transfers.print');
            Route::post('/transferts/{transfert}/annuler', [$eco.'StockTransferController', 'cancel'])
                ->whereNumber('transfert')->name('transfers.cancel');
            Route::post('/depots/{store}/inventaires', [$eco.'ServiceStoreCountController', 'store'])
                ->whereNumber('store')->name('stores.counts.store');
            Route::get('/depots/inventaires/{count}', [$eco.'ServiceStoreCountController', 'show'])
                ->whereNumber('count')->name('stores.counts.show');
            Route::put('/depots/inventaires/{count}', [$eco.'ServiceStoreCountController', 'update'])
                ->whereNumber('count')->name('stores.counts.update');
            Route::post('/depots/inventaires/{count}/soumettre', [$eco.'ServiceStoreCountController', 'submit'])
                ->whereNumber('count')->name('stores.counts.submit');
            Route::post('/depots/inventaires/{count}/rejeter', [$eco.'ServiceStoreCountController', 'reject'])
                ->whereNumber('count')->name('stores.counts.reject');
            Route::post('/depots/inventaires/{count}/cloturer', [$eco.'ServiceStoreCountController', 'close'])
                ->whereNumber('count')->name('stores.counts.close');
            Route::post('/depots/inventaires/{count}/annuler', [$eco.'ServiceStoreCountController', 'cancel'])
                ->whereNumber('count')->name('stores.counts.cancel');

            // Fournisseurs
            Route::get('/fournisseurs', [$eco.'SupplierController', 'index'])->name('suppliers.index');
            Route::get('/fournisseurs/{supplier}', [$eco.'SupplierController', 'show'])->whereNumber('supplier')
                ->name('suppliers.show');
            Route::post('/fournisseurs', [$eco.'SupplierController', 'store'])->name('suppliers.store');
            Route::put('/fournisseurs/{supplier}', [$eco.'SupplierController', 'update'])->name('suppliers.update');
            Route::delete('/fournisseurs/{supplier}', [$eco.'SupplierController', 'destroy'])
                ->name('suppliers.destroy');

            // Bons de commande
            Route::get('/bons', [$eco.'PurchaseOrderController', 'index'])->name('orders.index');
            Route::get('/bons/export', [$eco.'PurchaseOrderController', 'export'])->name('orders.export');
            Route::get('/bons/nouveau', [$eco.'PurchaseOrderController', 'create'])->name('orders.create');
            Route::post('/bons', [$eco.'PurchaseOrderController', 'store'])->name('orders.store');
            Route::get('/bons/articles/{item}/fournisseurs', [$eco.'PurchaseOrderController', 'fournisseurs'])
                ->whereNumber('item')->name('orders.fournisseurs');
            Route::get('/bons/{order}', [$eco.'PurchaseOrderController', 'show'])->whereNumber('order')
                ->name('orders.show');
            Route::get('/bons/{order}/imprimer', [$eco.'PurchaseOrderController', 'print'])->whereNumber('order')
                ->name('orders.print');
            Route::post('/bons/{order}/approuver', [$eco.'PurchaseOrderController', 'approve'])
                ->whereNumber('order')->name('orders.approve');
            Route::post('/bons/{order}/remarques-fournisseur', [$eco.'PurchaseOrderController', 'notes'])
                ->whereNumber('order')->name('orders.notes');
            Route::post('/bons/{order}/envoyer', [$eco.'PurchaseOrderController', 'send'])->whereNumber('order')
                ->name('orders.send');
            // Bon parvenu au fournisseur sans email : main propre, téléphone, WhatsApp.
            Route::post('/bons/{order}/transmis', [$eco.'PurchaseOrderController', 'transmit'])->whereNumber('order')
                ->name('orders.transmit');
            Route::post('/bons/{order}/reception', [$eco.'PurchaseOrderController', 'receive'])->whereNumber('order')
                ->name('orders.receive');
            Route::post('/bons/{order}/annuler', [$eco.'PurchaseOrderController', 'cancel'])->whereNumber('order')
                ->name('orders.cancel');

            // Bons de réception (Goods Receipts)
            Route::get('/receptions', [$eco.'GoodsReceiptController', 'index'])->name('receipts.index');
            Route::get('/receptions/export', [$eco.'GoodsReceiptController', 'export'])->name('receipts.export');
            // Réception directe : marchandise arrivée sans bon de commande.
            Route::get('/receptions/directe', [$eco.'GoodsReceiptController', 'createDirect'])
                ->name('receipts.direct.create');
            Route::post('/receptions/directe', [$eco.'GoodsReceiptController', 'storeDirect'])
                ->name('receipts.direct.store');
            Route::get('/bons/{order}/receptionner', [$eco.'GoodsReceiptController', 'create'])->whereNumber('order')
                ->name('receipts.create');
            Route::post('/bons/{order}/receptionner', [$eco.'GoodsReceiptController', 'store'])->whereNumber('order')
                ->name('receipts.store');
            Route::get('/receptions/{receipt}', [$eco.'GoodsReceiptController', 'show'])->whereNumber('receipt')
                ->name('receipts.show');
            Route::get('/receptions/{receipt}/imprimer', [$eco.'GoodsReceiptController', 'print'])
                ->whereNumber('receipt')->name('receipts.print');
            Route::post('/receptions/{receipt}/annuler', [$eco.'GoodsReceiptController', 'cancel'])
                ->whereNumber('receipt')->name('receipts.cancel');
            // Bordereaux de livraison : joints, ouverts, retirés (vers la corbeille).
            Route::post('/receptions/{receipt}/bordereaux', [$eco.'GoodsReceiptAttachmentController', 'store'])
                ->whereNumber('receipt')->name('receipts.attachments.store');
            Route::get('/receptions/{receipt}/bordereaux/{attachment}', [$eco.'GoodsReceiptAttachmentController',
                'show'])->whereNumber('receipt')->whereNumber('attachment')->name('receipts.attachments.show');
            Route::delete('/receptions/{receipt}/bordereaux/{attachment}', [$eco.'GoodsReceiptAttachmentController',
                'destroy'])->whereNumber('receipt')->whereNumber('attachment')->name('receipts.attachments.destroy');

            // Traitement des demandes d'achat (approbation / rejet / conversion)
            Route::post('/demandes-achat/{purchaseRequest}/approuver', [$eco.'PurchaseRequestController', 'approve'])
                ->whereNumber('purchaseRequest')->name('purchase_requests.approve');
            Route::post('/demandes-achat/{purchaseRequest}/refuser', [$eco.'PurchaseRequestController', 'reject'])
                ->whereNumber('purchaseRequest')->name('purchase_requests.reject');
            Route::post('/demandes-achat/{purchaseRequest}/convertir', [$eco.'PurchaseRequestController', 'convert'])
                ->whereNumber('purchaseRequest')->name('purchase_requests.convert');

            // Traitement des demandes (validation / livraison)
            Route::post('/demandes/{requisition}/valider', [$eco.'StockRequisitionController', 'approve'])
                ->whereNumber('requisition')->name('requisitions.approve');
            Route::post('/demandes/{requisition}/refuser', [$eco.'StockRequisitionController', 'reject'])
                ->whereNumber('requisition')->name('requisitions.reject');
            Route::post('/demandes/{requisition}/livrer', [$eco.'StockRequisitionController', 'deliver'])
                ->whereNumber('requisition')->name('requisitions.deliver');

            // Fiches de comptage par service (inventaire général)
            Route::get('/fiches-comptage', [$eco.'CountSheetController', 'index'])->name('count_sheets.index');
            Route::get('/fiches-comptage/imprimer', [$eco.'CountSheetController', 'print'])
                ->name('count_sheets.print');

            // Inventaires physiques & PV d'écarts
            Route::get('/inventaires', [$eco.'StockCountController', 'index'])->name('stock_counts.index');
            Route::get('/inventaires/nouveau', [$eco.'StockCountController', 'create'])->name('stock_counts.create');
            // Fichier de comptage (Excel) à remplir après le comptage, puis à importer.
            Route::get('/inventaires/fichier-comptage', [$eco.'StockCountController', 'fichier'])
                ->name('stock_counts.export');
            Route::post('/inventaires/{stockCount}/import', [$eco.'StockCountController', 'import'])
                ->whereNumber('stockCount')->name('stock_counts.import');
            Route::post('/inventaires', [$eco.'StockCountController', 'store'])->name('stock_counts.store');
            Route::get('/inventaires/{stockCount}', [$eco.'StockCountController', 'show'])->whereNumber('stockCount')
                ->name('stock_counts.show');
            Route::put('/inventaires/{stockCount}', [$eco.'StockCountController', 'update'])
                ->whereNumber('stockCount')->name('stock_counts.update');
            Route::post('/inventaires/{stockCount}/soumettre', [$eco.'StockCountController', 'submit'])
                ->whereNumber('stockCount')->name('stock_counts.submit');
            Route::post('/inventaires/{stockCount}/rejeter', [$eco.'StockCountController', 'reject'])
                ->whereNumber('stockCount')->name('stock_counts.reject');
            Route::post('/inventaires/{stockCount}/cloturer', [$eco.'StockCountController', 'close'])
                ->whereNumber('stockCount')->name('stock_counts.close');
            Route::post('/inventaires/{stockCount}/annuler', [$eco.'StockCountController', 'cancel'])
                ->whereNumber('stockCount')->name('stock_counts.cancel');
            Route::get('/inventaires/{stockCount}/pv', [$eco.'StockCountController', 'report'])
                ->whereNumber('stockCount')->name('stock_counts.report');

            // Contrôle, alertes, propositions de commande et ratios
            Route::get('/controle', [$eco.'StockControlController', 'index'])->name('control.index');
            Route::get('/controle/propositions', [$eco.'StockControlController', 'suggestions'])
                ->name('control.suggestions.index');
            Route::post('/controle/propositions', [$eco.'StockControlController', 'generatePurchaseRequest'])
                ->name('control.suggestions.store');
            Route::get('/controle/ecarts', [$eco.'StockControlController', 'variances'])
                ->name('control.variances.index');
            Route::get('/controle/imprimer', [$eco.'StockControlController', 'printReport'])->name('control.print');
        });

        // Demandes & Demandes d'achat : ouvertes aussi aux responsables de département qui
        // sollicitent l'économat. Le contrôleur cloisonne à leurs propres demandes.
        Route::middleware('permission')->group(function () use ($eco) {
            // Demandes d'achat internes
            Route::get('/demandes-achat', [$eco.'PurchaseRequestController', 'index'])
                ->name('purchase_requests.index');
            Route::get('/demandes-achat/nouvelle', [$eco.'PurchaseRequestController', 'create'])
                ->name('purchase_requests.create');
            Route::post('/demandes-achat', [$eco.'PurchaseRequestController', 'store'])
                ->name('purchase_requests.store');
            // La carte des fournisseurs d'un article, à la saisie d'une demande.
            Route::get('/demandes-achat/articles/{item}/fournisseurs', [$eco.'PurchaseRequestController',
                'fournisseurs'])->whereNumber('item')->name('purchase_requests.fournisseurs');
            Route::get('/demandes-achat/{purchaseRequest}', [$eco.'PurchaseRequestController', 'show'])
                ->whereNumber('purchaseRequest')->name('purchase_requests.show');
            Route::get('/demandes-achat/{purchaseRequest}/modifier', [$eco.'PurchaseRequestController', 'edit'])
                ->whereNumber('purchaseRequest')->name('purchase_requests.edit');
            Route::put('/demandes-achat/{purchaseRequest}', [$eco.'PurchaseRequestController', 'update'])
                ->whereNumber('purchaseRequest')->name('purchase_requests.update');
            Route::get('/demandes-achat/{purchaseRequest}/imprimer', [$eco.'PurchaseRequestController', 'print'])
                ->whereNumber('purchaseRequest')->name('purchase_requests.print');
            Route::post('/demandes-achat/{purchaseRequest}/annuler', [$eco.'PurchaseRequestController', 'cancel'])
                ->whereNumber('purchaseRequest')->name('purchase_requests.cancel');

            // Demandes internes
            Route::get('/demandes', [$eco.'StockRequisitionController', 'index'])->name('requisitions.index');
            // Impression et export : mêmes filtres que l'écran, même garde.
            Route::get('/demandes/export', [$eco.'StockRequisitionController', 'export'])
                ->name('requisitions.export');
            Route::get('/demandes/nouvelle', [$eco.'StockRequisitionController', 'create'])
                ->name('requisitions.create');
            Route::post('/demandes', [$eco.'StockRequisitionController', 'store'])->name('requisitions.store');
            Route::get('/demandes/{requisition}', [$eco.'StockRequisitionController', 'show'])
                ->whereNumber('requisition')->name('requisitions.show');
            Route::get('/demandes/{requisition}/imprimer', [$eco.'StockRequisitionController', 'print'])
                ->whereNumber('requisition')->name('requisitions.print');
            Route::post('/demandes/{requisition}/annuler', [$eco.'StockRequisitionController', 'cancel'])
                ->whereNumber('requisition')->name('requisitions.cancel');
            // Visa du chef de service avant l'économat (le contrôleur vérifie le service).
            Route::post('/demandes/{requisition}/viser', [$eco.'StockRequisitionController', 'endorse'])
                ->whereNumber('requisition')->name('requisitions.endorse');
        });
    });

    // --- TECHNIQUE (maintenance) ---
    // Demandes d'intervention : tout le personnel en fait ; le service
    // technique les affecte, les traite et y porte ses pièces.
    Route::prefix('technique')->name('technique.')->middleware(['permission', 'module:technique'])->group(function () {
        $tec = 'App\\Http\\Controllers\\Technique\\';
        Route::get('/', [$tec.'MaintenanceRequestController', 'index'])->name('index');
        Route::get('/demandes', [$tec.'MaintenanceRequestController', 'list'])->name('demandes.index');
        Route::get('/demandes/nouvelle', [$tec.'MaintenanceRequestController', 'create'])->name('demandes.create');
        Route::post('/demandes', [$tec.'MaintenanceRequestController', 'store'])->name('demandes.store');
        Route::get('/demandes/{demande}', [$tec.'MaintenanceRequestController', 'show'])->whereNumber('demande')
            ->name('demandes.show');
        Route::get('/demandes/{demande}/imprimer', [$tec.'MaintenanceRequestController', 'print'])
            ->whereNumber('demande')->name('demandes.print');
        Route::post('/demandes/{demande}/affecter', [$tec.'MaintenanceRequestController', 'assign'])
            ->whereNumber('demande')->name('demandes.assign');
        Route::post('/demandes/{demande}/prendre', [$tec.'MaintenanceRequestController', 'take'])
            ->whereNumber('demande')->name('demandes.take');
        Route::post('/demandes/{demande}/commencer', [$tec.'MaintenanceRequestController', 'start'])
            ->whereNumber('demande')->name('demandes.start');
        Route::post('/demandes/{demande}/pieces', [$tec.'MaintenanceRequestController', 'parts'])
            ->whereNumber('demande')->name('demandes.parts');
        Route::post('/demandes/{demande}/soumettre', [$tec.'MaintenanceRequestController', 'submit'])
            ->whereNumber('demande')->name('demandes.submit');
        Route::post('/demandes/{demande}/viser', [$tec.'MaintenanceRequestController', 'approve'])
            ->whereNumber('demande')->name('demandes.approve');
        Route::post('/demandes/{demande}/reprise', [$tec.'MaintenanceRequestController', 'rework'])
            ->whereNumber('demande')->name('demandes.rework');
        Route::post('/demandes/{demande}/terminer', [$tec.'MaintenanceRequestController', 'complete'])
            ->whereNumber('demande')->name('demandes.complete');
        Route::post('/demandes/{demande}/rouvrir', [$tec.'MaintenanceRequestController', 'reopen'])
            ->whereNumber('demande')->name('demandes.reopen');
        Route::post('/demandes/{demande}/annuler', [$tec.'MaintenanceRequestController', 'cancel'])
            ->whereNumber('demande')->name('demandes.cancel');
        Route::get('/equipe', [$tec.'TechnicalTeamController', 'index'])->name('equipe.index');
        Route::put('/equipe/{user}', [$tec.'TechnicalTeamController', 'update'])->whereNumber('user')
            ->name('equipe.update');
        Route::get('/depot', [$tec.'TechnicalTeamController', 'depot'])->name('depot.index');
    });

    // --- SHOP ---
    // Lecture seule pour le manager (GET uniquement)
    Route::prefix('shop')->name('shop.')->middleware(['permission', 'module:shop'])->group(function () {
        Route::get('/cash-register', [CashRegisterController::class, 'index'])->middleware('permission')
            ->name('cash_register.index');
        Route::get('/products', [ShopProductController::class, 'index'])->middleware('permission')
            ->name('products.index');
        Route::get('/products/{product}/etiquette', [ShopProductLabelController::class, 'show'])->whereNumber('product')
            ->middleware('permission')->name('products.labels');
        Route::get('/products/{product}/qr', [ShopProductLabelController::class, 'qr'])->whereNumber('product')
            ->middleware('permission')->name('products.qr');
        Route::get('/products/{product}/etiquette/pdf', [ShopProductLabelController::class, 'pdf'])->whereNumber('product')
            ->middleware('permission')->name('products.labels.pdf');
        Route::get('/products-export', [ShopProductCsvController::class, 'export'])
            ->middleware('permission')->name('products.export');
        Route::get('/orders', [ShopOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}/receipt', [ShopOrderController::class, 'receipt'])->whereNumber('order')
            ->name('orders.receipt');
        Route::get('/orders/{order}', [ShopOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    });

    // Écriture SHOP — manager totalement exclu
    Route::prefix('shop')->name('shop.')->middleware(['permission', 'module:shop'])->group(function () {
        // Caisse — ouverture : shop_manager + shop_cashier
        Route::get('/cash-register/open', [CashRegisterController::class, 'showOpenForm'])->name('cash_register.open');
        Route::post('/cash-register/open', [CashRegisterController::class, 'open'])->name('cash_register.open.store');
        Route::post('/cash-register/disbursements', [CashRegisterController::class, 'storeDisbursement'])
            ->name('cash_register.disbursements.store');

        // Caisse — fermeture : celui qui a ouvert la caisse la ferme (le
        // contrôleur scope la session à auth()->id()) — pas de restriction
        // supplémentaire au-delà du groupe (shop_manager + shop_cashier).
        Route::get('/cash-register/close', [CashRegisterController::class, 'showCloseForm'])
            ->name('cash_register.close');
        Route::post('/cash-register/close', [CashRegisterController::class, 'close'])
            ->name('cash_register.close.store');

        // Commandes & Scanner téléphone
        Route::get('/orders/create', [ShopOrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [ShopOrderController::class, 'store'])->name('orders.store');
        Route::post('/scanner/sessions', [ShopScannerController::class, 'createSession'])->name('scanner.session.store');
        Route::get('/scanner/sessions/{token}/poll', [ShopScannerController::class, 'poll'])->name('scanner.session.poll');
        Route::get('/scanner/{token}', [ShopScannerController::class, 'show'])->name('scanner.show');
        Route::post('/scanner/{token}/scan', [ShopScannerController::class, 'scan'])->name('scanner.scan');
        Route::patch('/orders/{order}/paid', [ShopOrderController::class, 'markAsPaid'])->whereNumber('order')
            ->name('orders.paid');
        Route::patch('/orders/{order}/refund', [ShopOrderController::class, 'refund'])->whereNumber('order')
            ->name('orders.refund');

        // Articles — shop_manager uniquement
        Route::middleware('permission')->group(function () {
            Route::get('/products/create', [ShopProductController::class, 'create'])->name('products.create');
            Route::post('/products', [ShopProductController::class, 'store'])->name('products.store');
            Route::post('/products-import', [ShopProductCsvController::class, 'import'])
                ->name('products.import');
            Route::get('/products/{product}/edit', [ShopProductController::class, 'edit'])->whereNumber('product')
                ->name('products.edit');
            Route::patch('/products/{product}', [ShopProductController::class, 'update'])->whereNumber('product')
                ->name('products.update');
            Route::delete('/products/{product}', [ShopProductController::class, 'destroy'])->whereNumber('product')
                ->name('products.destroy');
        });
    });
});

// ===== ROUTE DE TEST POUR POPUP =====
Route::middleware(['auth'])->group(function () {
    Route::get('/test-popup', function () {
        return response()->json(['access_denied' => true, 'message' => 'Ceci est un test du popup d\'accès refusé']);
    })->middleware('permission')->name('test-popup');

    // Statut de la liaison avec le site vitrine (badge du header)
    Route::get('/site-sync/status', [SiteSyncController::class, 'status'])
        ->name('site-sync.status');
});

// ==========================================
// ANALYTICS (Manager uniquement)
// ==========================================
Route::middleware(['auth', 'permission', 'module:analytics'])->prefix('analytics')->name('analytics.')
    ->group(function () {
        Route::get('/', [AnalyticsController::class, 'index'])->name('index');
        Route::get('/occupation', [AnalyticsController::class, 'occupancy'])->name('occupancy');
        Route::get('/clientele', [AnalyticsController::class, 'clients'])->name('clients');
        Route::get('/palmares', [AnalyticsController::class, 'rankings'])->name('rankings');
        Route::get('/export', [AnalyticsController::class, 'export'])->name('export');
        Route::get('/print', [AnalyticsController::class, 'print'])->name('print');
    });
// Routes Breeze (login, register, etc.) — déjà générées, ne pas toucher
// require __DIR__.'/auth.php';
