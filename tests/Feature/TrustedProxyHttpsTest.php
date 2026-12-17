<?php

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('les URLs et formulaires basculent en HTTPS derriere un reverse proxy X-Forwarded-Proto', function () {
    Tenant::updateOrCreate(['slug' => 'wetchah-app'], ['name' => 'Hôtel de test', 'is_active' => true]);

    $response = $this->withServerVariables([
        'HTTP_HOST' => 'demo-hotel.ngrok-free.app',
        'HTTP_X_FORWARDED_HOST' => 'demo-hotel.ngrok-free.app',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_PORT' => '443',
        'REMOTE_ADDR' => '172.17.0.1',
    ])->get('/login');

    $response->assertOk()
        ->assertSee('https://demo-hotel.ngrok-free.app/login', false)
        ->assertSee('https://demo-hotel.ngrok-free.app/manifest.webmanifest', false)
        ->assertDontSee('http://demo-hotel.ngrok-free.app/login', false);
});

test('le QR code d appairage scanner genere une URL HTTPS derriere un proxy HTTPS', function () {
    RoleCatalog::sync();
    Tenant::updateOrCreate(['slug' => 'wetchah-app'], ['name' => 'Hôtel de test', 'is_active' => true]);
    activerModules(['shop']);

    $user = User::factory()->create(['role' => 'shop_manager', 'is_active' => true]);
    $user->roles()->sync(Role::where('slug', 'shop_manager')->pluck('id'));

    $response = $this->actingAs($user)->withServerVariables([
        'HTTP_HOST' => 'demo-hotel.ngrok-free.app',
        'HTTP_X_FORWARDED_HOST' => 'demo-hotel.ngrok-free.app',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_PORT' => '443',
        'REMOTE_ADDR' => '172.17.0.1',
    ])->postJson('/shop/scanner/sessions');

    $response->assertOk();
    expect($response->json('scan_url'))->toStartWith('https://demo-hotel.ngrok-free.app/shop/scanner/');
});
