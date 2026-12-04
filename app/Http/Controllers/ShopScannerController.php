<?php

namespace App\Http\Controllers;

use App\Models\ShopProduct;
use App\Models\ShopScannerScan;
use App\Models\ShopScannerSession;
use App\Models\Tenant;
use App\Services\ShopQrCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Pont « Téléphone = douchette sans fil » relié à la Page vente ouverte sur PC :
 * le PC crée un canal d'appairage avec QR code, le téléphone lit les QR codes
 * Wetchah ou codes-barres fabricant (EAN-13) et pousse chaque article scanné
 * dans le panier de la Page vente.
 */
class ShopScannerController extends Controller
{
    private const SESSION_TTL_HOURS = 12;

    public function __construct(private ShopQrCodeService $qrCodes)
    {
    }

    public function createSession(): JsonResponse
    {
        $user = Auth::user();
        $tenantId = Tenant::current()?->id;

        // Fermer d'éventuelles anciennes sessions actives de cet utilisateur sur
        // ce terminal afin de ne garder qu'un canal propre par session de vente.
        ShopScannerSession::query()
            ->where('user_id', $user->id)
            ->whereNull('closed_at')
            ->update(['closed_at' => now()]);

        $session = ShopScannerSession::create([
            'token' => Str::random(32),
            'user_id' => $user->id,
            'tenant_id' => $tenantId,
            'expires_at' => now()->addHours(self::SESSION_TTL_HOURS),
        ]);

        $scanUrl = route('shop.scanner.show', $session->token);

        return response()->json([
            'id' => $session->id,
            'token' => $session->token,
            'scan_url' => $scanUrl,
            'qr_svg_data_uri' => $this->qrCodes->renderSvgDataUri($scanUrl, 6),
            'expires_at' => $session->expires_at->toIso8601String(),
        ]);
    }

    public function show(string $token): View
    {
        $session = $this->resolveAccessibleSession($token);

        if ($session->paired_at === null) {
            $session->update(['paired_at' => now()]);
        }

        return view('shop.scanner.show', [
            'session' => $session,
        ]);
    }

    public function scan(Request $request, string $token): JsonResponse
    {
        $session = $this->resolveAccessibleSession($token);

        $validated = $request->validate([
            'code' => 'required|string|max:128',
        ], [
            'code.required' => 'Aucun code détecté.',
        ]);

        $code = trim($validated['code']);
        if ($code === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Code vide.',
            ], 422);
        }

        $product = ShopProduct::query()
            ->where('is_active', true)
            ->where(function ($query) use ($code) {
                $query->where('sku', $code)
                    ->orWhere('barcode', $code);
            })
            ->first();

        if (! $product) {
            return response()->json([
                'ok' => false,
                'message' => "Aucun article actif trouvé pour le code « {$code} ».",
            ], 404);
        }

        if ($product->stock_quantity <= 0) {
            return response()->json([
                'ok' => false,
                'message' => "« {$product->name} » est en rupture de stock.",
            ], 422);
        }

        if ($session->paired_at === null) {
            $session->update(['paired_at' => now()]);
        }

        $scan = ShopScannerScan::create([
            'shop_scanner_session_id' => $session->id,
            'shop_product_id' => $product->id,
            'scanned_code' => $code,
            'scanned_by_user_id' => Auth::id(),
        ]);

        return response()->json([
            'ok' => true,
            'scan_id' => $scan->id,
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'price' => (int) $product->price,
                'stock_quantity' => (int) $product->stock_quantity,
            ],
        ]);
    }

    public function poll(Request $request, string $token): JsonResponse
    {
        $session = ShopScannerSession::where('token', $token)->firstOrFail();
        $user = Auth::user();

        if (! $user || (! $user->isAdmin() && (int) $session->user_id !== (int) $user->id)) {
            abort(403, 'Session scanner non autorisée pour ce poste.');
        }

        if (! $session->isActive()) {
            return response()->json([
                'active' => false,
                'paired' => $session->paired_at !== null,
                'scans' => [],
            ]);
        }

        $afterId = max(0, (int) $request->query('after_id', 0));

        $pendingScans = $session->scans()
            ->with('product')
            ->whereNull('consumed_at')
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->get();

        if ($pendingScans->isNotEmpty()) {
            ShopScannerScan::whereIn('id', $pendingScans->pluck('id'))
                ->update(['consumed_at' => now()]);
        }

        return response()->json([
            'active' => true,
            'paired' => $session->paired_at !== null,
            'scans' => $pendingScans->map(function (ShopScannerScan $scan) {
                $p = $scan->product;

                return [
                    'id' => $scan->id,
                    'scanned_code' => $scan->scanned_code,
                    'product' => $p ? [
                        'id' => $p->id,
                        'name' => $p->name,
                        'sku' => $p->sku,
                        'barcode' => $p->barcode,
                        'price' => (int) $p->price,
                        'stock_quantity' => (int) $p->stock_quantity,
                    ] : null,
                ];
            })->filter(fn (array $item) => $item['product'] !== null)->values(),
        ]);
    }

    private function resolveAccessibleSession(string $token): ShopScannerSession
    {
        $session = ShopScannerSession::where('token', $token)->firstOrFail();

        $currentTenantId = Tenant::current()?->id;
        if ($session->tenant_id !== null && $currentTenantId !== null && (int) $session->tenant_id !== (int) $currentTenantId) {
            abort(403, 'Cette session scanner appartient à un autre établissement.');
        }

        if (! $session->isActive()) {
            abort(410, 'Cette session scanner a expiré ou a été fermée. Régénérez un QR code sur la Page vente.');
        }

        return $session;
    }
}
