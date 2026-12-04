<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        // Clôture journalière : porte sur la veille, donc à une heure où
        // plus rien ne bouge. Le planificateur tourne déjà dans le conteneur
        // (supervisord lance schedule:work) — rien à installer.
        $schedule->command('night-audit:run')
            ->dailyAt('04:00')
            ->withoutOverlapping();

        // Alerte de verrouillage. Volontairement SANS --force : le
        // verrouillage est définitif, il reste un geste humain. La commande
        // se contente de signaler ce qui dépasse le délai de l'Article 22.
        $schedule->command('ledger:lock-periods')
            ->monthlyOn(5, '06:00');

        // Inventaires généraux : rappel la veille et le jour même, avant
        // l'arrivée des équipes du matin.
        $schedule->command('inventaire:rappel')
            ->dailyAt('06:30');

        // Planning des quarts : le dimanche matin, les chefs programment la
        // semaine qui vient.
        $schedule->command('planning:rappel')
            ->weeklyOn(0, '08:00');

        // Pilotage de gestion : les dérives du mois (budget, coût matière,
        // marge), constatées après la clôture de nuit et avant la journée.
        $schedule->command('pilotage:alertes')
            ->dailyAt('07:30')
            ->withoutOverlapping();

        // Interventions de l'administrateur : clôture des échues et trace
        // vers la console, rattrapée si elle était injoignable.
        $schedule->command('interventions:transmettre')
            ->everyFiveMinutes()
            ->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        // Fait confiance aux en-têtes X-Forwarded-* (reverse proxy HTTPS / ngrok)
        // pour générer les URLs d'assets, formulaires et QR codes en HTTPS.
        $middleware->trustProxies(at: '*');

        $middleware->encryptCookies(except: [
            \App\Support\WorkResume::RESET_COOKIE,
        ]);

        $middleware->web(append: [
            // Paramètres : réponses en JSON pour la barre « Enregistrer » unique.
            \App\Http\Middleware\EnregistrementUnifie::class,
            \App\Http\Middleware\TrackUserOnlineStatus::class,
            \App\Http\Middleware\LogUserActivity::class,
            // Mot de passe provisoire : rien d'autre avant d'avoir choisi le sien.
            \App\Http\Middleware\ExigerNouveauMotDePasse::class,
        ]);

        // RBAC Middleware aliases
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRoleAccess::class,
            // Garde par droit module.action, résolu depuis le nom de la route.
            'permission' => \App\Http\Middleware\EnsurePermission::class,
            'module' => \App\Http\Middleware\EnsureModuleEnabled::class,
            'caisse' => \App\Http\Middleware\EnsureCashRegisterOpen::class,
            'reporting.token' => \App\Http\Middleware\ValidateReportingToken::class,
            'orchestration.token' => \App\Http\Middleware\ValidateOrchestrationToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $exception, \Illuminate\Http\Request $request) {
            if ($response->getStatusCode() === 419 && ! $request->is('login', 'logout', 'veille')) {
                $resumeUrl = \App\Support\WorkResume::resolveFromRequest($request);
                if ($request->hasSession() && $resumeUrl) {
                    $request->session()->put('url.intended', $resumeUrl);
                }

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Votre session a expiré. Veuillez vous reconnecter.',
                        'redirect' => route('login', ['expired' => 'inactivity']),
                    ], 419);
                }

                return redirect()->route('login', ['expired' => 'inactivity'])
                    ->with('veille', true);
            }

            return $response;
        });
    })->create();
