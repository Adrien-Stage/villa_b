<?php

use App\Models\CashRegisterSession;
use App\Models\Role;
use App\Models\User;
use App\Support\RoleCatalog;
use App\Support\WorkResume;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(TenantSeeder::class);
    RoleCatalog::sync();
    config(['session.check_inactivity_in_tests' => true]);
});

function createWorkResumeUser(string $roleSlug = 'reception', array $overrides = []): User
{
    $user = User::factory()->create(array_merge([
        'role' => $roleSlug,
        'password' => Hash::make('MotDePasseValide123!'),
        'is_active' => true,
    ], $overrides));
    $user->roles()->sync(Role::where('slug', $roleSlug)->pluck('id'));

    return $user->fresh();
}

test('la mise en veille côté client conserve la page de travail et y ramène le même utilisateur', function () {
    $user = createWorkResumeUser('reception', ['email' => 'alice@wetchah.test']);

    $logoutResponse = $this->actingAs($user)->postJson(route('logout'), [
        'force' => '1',
        'inactivity' => '1',
        'resume_url' => '/profile?section=infos#preferences',
    ]);

    $logoutResponse->assertOk()
        ->assertJson([
            'ok' => true,
            'redirect' => route('login', ['expired' => 'inactivity'], false),
        ]);

    expect(session('url.intended'))->toBe('/profile?section=infos#preferences')
        ->and((int) session(WorkResume::SESSION_USER_KEY))->toBe($user->id);

    $loginResponse = $this->post(route('login'), [
        'email' => 'alice@wetchah.test',
        'password' => 'MotDePasseValide123!',
    ]);

    $loginResponse->assertRedirect('/profile?section=infos#preferences');
});

test('l expiration serveur sur GET, POST ou sondage conserve la page de travail sans pointer sur un sondage ni POST', function () {
    $user = createWorkResumeUser('reception', ['email' => 'bob@wetchah.test']);

    // 1. Expiration sur requête PATCH avec Referer = /profile
    $postResponse = $this->actingAs($user)
        ->withSession(['last_user_activity_at' => now()->subMinutes(25)->timestamp])
        ->withHeaders(['Referer' => url('/profile?tab=securite')])
        ->patch(route('profile.update'), ['name' => 'Bob Test']);

    $postResponse->assertRedirect(route('login'));
    expect(session('url.intended'))->toBe('/profile?tab=securite');

    // Reconnexion -> retour sur /profile?tab=securite (et non sur une URL POST/PATCH)
    $this->post(route('login'), [
        'email' => 'bob@wetchah.test',
        'password' => 'MotDePasseValide123!',
    ])->assertRedirect('/profile?tab=securite');

    // 2. Expiration sur sondage JSON en arrière-plan depuis /settings
    $pollResponse = $this->actingAs($user)
        ->withSession(['last_user_activity_at' => now()->subMinutes(25)->timestamp])
        ->withHeaders([
            'X-Background-Poll' => '1',
            'Referer' => url('/settings'),
        ])
        ->getJson(route('notifications.unread'));

    $pollResponse->assertStatus(401);
    expect(session('url.intended'))->toBe('/settings');
});

test('la reprise de secours après session expirée (419) ramène sur la page et bloque toute URL externe', function () {
    $user = createWorkResumeUser('reception', ['email' => 'claire@wetchah.test']);

    // URL interne valide fournie par le client pour le même utilisateur
    $this->post(route('login'), [
        'email' => 'claire@wetchah.test',
        'password' => 'MotDePasseValide123!',
        'standby_user_id' => (string) $user->id,
        'standby_resume_url' => '/settings?tab=general#theme',
    ])->assertRedirect('/settings?tab=general#theme');

    auth()->logout();
    session()->invalidate();

    // URL externe malveillante rejetée -> retour sécurisé vers le dashboard
    foreach (['https://evil.example/steal', '//evil.example/steal', 'javascript:alert(1)', '/logout'] as $unsafeUrl) {
        $this->post(route('login'), [
            'email' => 'claire@wetchah.test',
            'password' => 'MotDePasseValide123!',
            'standby_user_id' => (string) $user->id,
            'standby_resume_url' => $unsafeUrl,
        ])->assertRedirect(route('dashboard', absolute: false));

        auth()->logout();
        session()->invalidate();
    }
});

test('un autre utilisateur se connectant après une mise en veille ne récupère jamais la page du précédent', function () {
    $alice = createWorkResumeUser('reception', ['email' => 'alice.poste@wetchah.test']);
    $paul = createWorkResumeUser('manager', ['email' => 'paul.poste@wetchah.test']);

    $this->actingAs($alice)->postJson(route('logout'), [
        'force' => '1',
        'inactivity' => '1',
        'resume_url' => '/profile',
    ])->assertOk();

    // Paul se connecte sur le poste resté en veille : aucune redirection vers l'écran d'Alice
    $this->post(route('login'), [
        'email' => 'paul.poste@wetchah.test',
        'password' => 'MotDePasseValide123!',
        'standby_user_id' => (string) $alice->id,
        'standby_resume_url' => '/profile',
    ])->assertRedirect(route('dashboard', absolute: false));
});

test('un clic explicite sur Se déconnecter efface toute reprise et émet le cookie de réinitialisation', function () {
    $user = createWorkResumeUser('reception', ['email' => 'david@wetchah.test']);

    $response = $this->actingAs($user)
        ->withSession([
            'url.intended' => '/profile',
            WorkResume::SESSION_USER_KEY => $user->id,
        ])
        ->post(route('logout'));

    $response->assertRedirect('/');
    $response->assertPlainCookie(WorkResume::RESET_COOKIE, (string) $user->id);
    expect(session('url.intended'))->toBeNull()
        ->and(session(WorkResume::SESSION_USER_KEY))->toBeNull();

    // Reconnexion suivante -> retourne bien sur le tableau de bord
    $this->post(route('login'), [
        'email' => 'david@wetchah.test',
        'password' => 'MotDePasseValide123!',
    ])->assertRedirect(route('dashboard', absolute: false));
});

test('annuler la déconnexion sur modal caisse ouverte ne réinitialise pas le travail en cours', function () {
    $user = createWorkResumeUser('reception');
    CashRegisterSession::create([
        'user_id' => $user->id,
        'module' => 'reception',
        'status' => 'open',
        'opening_amount' => 10000,
        'opened_at' => now(),
    ]);

    // 1er clic sans force : affiche le modal sans déconnecter ni poser le cookie de reset
    $blocked = $this->actingAs($user)
        ->from(route('profile.edit'))
        ->post(route('logout'));

    $blocked->assertRedirect(route('profile.edit'))
        ->assertSessionHas('confirm_logout_caisse_open', true)
        ->assertCookieMissing(WorkResume::RESET_COOKIE);

    $this->assertAuthenticatedAs($user);

    // Confirmation « Déconnexion (Pause) » avec force=1 -> réinitialise et émet le cookie
    $forced = $this->actingAs($user)->post(route('logout'), ['force' => '1']);
    $forced->assertRedirect('/');
    $forced->assertPlainCookie(WorkResume::RESET_COOKIE, (string) $user->id);
    $this->assertGuest();
});

test('une erreur 419 sur action authentifiée bascule vers la veille tout en gardant la page source', function () {
    $user = createWorkResumeUser('reception', ['email' => 'emilie@wetchah.test']);

    Route::middleware('web')->post('/__test-csrf-expired', function () {
        throw new TokenMismatchException('CSRF token mismatch.');
    });

    $expiredPost = $this->actingAs($user)
        ->withHeaders(['Referer' => url('/profile?section=password')])
        ->post('/__test-csrf-expired');

    $expiredPost->assertRedirect(route('login', ['expired' => 'inactivity']))
        ->assertSessionHas('veille', true);
    expect(session('url.intended'))->toBe('/profile?section=password');
});

test('les écrans authentifiés et la page de connexion exposent les marqueurs de persistance et reprise', function () {
    $user = createWorkResumeUser('reception');

    $dashboardHtml = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
    expect($dashboardHtml)
        ->toContain('<meta name="wetchah-auth-user" content="'.$user->id.'">')
        ->toContain('wetchah-flash-success')
        ->toContain('wetchah-validation-errors');

    $pausedModalHtml = $this->actingAs($user)
        ->withSession(['paused_caisse_session' => ['id' => 99, 'module' => 'shop']])
        ->get(route('dashboard'))
        ->assertOk()
        ->getContent();
    expect($pausedModalHtml)
        ->toContain('action="'.route('cash_register.resume').'"')
        ->toContain('data-no-draft');

    auth()->logout();
    session()->invalidate();

    $loginHtml = $this->get(route('login', ['expired' => 'inactivity']))->assertOk()->getContent();
    expect($loginHtml)
        ->toContain('name="standby_user_id"')
        ->toContain('name="standby_resume_url"')
        ->toContain('wetchah_work_reset');
});
