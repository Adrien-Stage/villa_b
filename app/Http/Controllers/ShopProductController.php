<?php

namespace App\Http\Controllers;

use App\Models\ShopCategory;
use App\Models\ShopProduct;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ShopProductController extends Controller
{
    private const MESSAGES = [
        'sku.unique' => 'Ce code article est déjà utilisé : choisissez-en un autre.',
        'barcode.unique' => 'Ce code-barres est déjà utilisé par un autre article.',
        'shop_category_id.required' => 'Choisissez ou saisissez une catégorie.',
        'shop_category_id.required_without' => 'Choisissez ou saisissez une catégorie.',
        'category_name.max' => 'Le nom de la catégorie ne doit pas dépasser 255 caractères.',
        'name.required' => "Indiquez le nom de l'article.",
        'price.required' => 'Indiquez le prix en FCFA.',
        'stock_quantity.required' => 'Indiquez la quantité en stock.',
        'reorder_level.required' => 'Indiquez le niveau de réassort.',
        'image.max' => "L'image ne doit pas dépasser 2 Mo.",
        'image.image' => 'Le fichier choisi doit être une image.',
        'image.mimes' => "L'image doit être au format JPG, PNG ou WebP.",
    ];

    public function index(Request $request): View
    {
        $tenant = \App\Models\Tenant::current();
        $query = ShopProduct::query()
            ->with('category');

        // Filtres
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%")
                    ->orWhere('sku', 'ilike', "%{$search}%")
                    ->orWhere('barcode', 'ilike', "%{$search}%");
            });
        }

        if ($categoryId = $request->input('category')) {
            $query->where('shop_category_id', $categoryId);
        }

        if ($status = $request->input('status')) {
            $query->where('is_active', $status === 'active');
        }

        $view = $request->input('view', 'list');
        $products = $query->orderBy('name')->paginate(15)->withQueryString();
        $categories = ShopCategory::query()
            ->orderBy('sort_order')
            ->get();

        return view('shop.products.index', [
            'products' => $products,
            'categories' => $categories,
            'view' => $view,
        ]);
    }

    public function create(): View
    {
        $tenant = \App\Models\Tenant::current();
        $categories = ShopCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $nextSku = $this->generateSku($tenant->id);

        return view('shop.products.create', [
            'categories' => $categories,
            'nextSku' => $nextSku,
        ]);
    }

    public function store(Request $request)
    {
        $tenant = \App\Models\Tenant::current();

        // Auto-générer le SKU si vide
        if (!$request->filled('sku')) {
            $request->merge(['sku' => $this->generateSku($tenant->id)]);
        }

        [$validated, $categoryName] = $this->validateProductPayload($request);

        // Convertir le prix en centimes
        $validated['price'] = (int)($validated['price'] * 100);
        $validated['tenant_id'] = $tenant->id;
        $validated['is_active'] = $request->has('is_active');

        // Gérer l'upload de l'image
        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('shop/products', 'public');
        }

        // Retirer les champs non persistés sur ShopProduct
        unset($validated['image'], $validated['category_name']);

        $product = DB::transaction(function () use ($validated, $categoryName) {
            $validated['shop_category_id'] = $this->resolveCategoryId($validated['shop_category_id'] ?? null, $categoryName);

            return ShopProduct::create($validated);
        });

        return redirect()->route('shop.products.labels', $product)
            ->with('success', 'Article créé avec succès. Choisissez ci-dessous le QR code seul ou l’impression de l’étiquette complète.');
    }

    public function edit(ShopProduct $product): View
    {
        $tenant = \App\Models\Tenant::current();

        $categories = ShopCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        // Format price for display (convert centimes to FCFA)
        $product->display_price = $product->price / 100;

        return view('shop.products.edit', [
            'product' => $product,
            'categories' => $categories,
        ]);
    }

    public function update(Request $request, ShopProduct $product)
    {
        $tenant = \App\Models\Tenant::current();

        [$validated, $categoryName] = $this->validateProductPayload($request, $product);

        // Convertir le prix en centimes
        $validated['price'] = (int)($validated['price'] * 100);
        $validated['is_active'] = $request->has('is_active');

        // Gérer l'upload de l'image
        if ($request->hasFile('image')) {
            // Supprimer l'ancienne image si elle existe
            if ($product->image_path) {
                Storage::disk('public')->delete($product->image_path);
            }
            $validated['image_path'] = $request->file('image')->store('shop/products', 'public');
        }

        // Supprimer l'image si demandé
        if ($request->boolean('remove_image') && $product->image_path) {
            Storage::disk('public')->delete($product->image_path);
            $validated['image_path'] = null;
        }

        // Retirer les champs non persistés sur ShopProduct
        unset($validated['image'], $validated['category_name']);

        DB::transaction(function () use ($product, $validated, $categoryName) {
            $validated['shop_category_id'] = $this->resolveCategoryId($validated['shop_category_id'] ?? null, $categoryName);
            $product->update($validated);
        });

        return redirect()->route('shop.products.index')
            ->with('success', 'Article mis à jour avec succès');
    }

    public function destroy(ShopProduct $product)
    {
        // Son image part avec lui dans la corbeille.
        $productName = $product->name;
        $product->delete();

        \App\Models\AuditLog::record(
            Auth::id(),
            'sensitive_action',
            "Suppression du produit boutique : {$productName}",
            'shop',
            ['product_id' => $product->id, 'name' => $productName]
        );

        return redirect()->route('shop.products.index')
            ->with('success', 'Article supprimé avec succès');
    }

    /**
     * Génère un SKU automatique au format ART-XXXXXX
     */
    private function generateSku(int $tenantId): string
    {
        // Le plus grand numéro est cherché ici plutôt que par une requête
        // propre à un moteur : même résultat sous PostgreSQL et SQLite.
        $dernier = ShopProduct::query()
            ->where('sku', 'like', 'ART-%')
            ->pluck('sku')
            ->map(fn (string $sku) => preg_match('/^ART-(\d+)$/', $sku, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return 'ART-' . str_pad($dernier + 1, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Normalise et valide le formulaire d'article boutique (création et édition).
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function validateProductPayload(Request $request, ?ShopProduct $product = null): array
    {
        $barcode = trim((string) $request->input('barcode', ''));
        $categoryName = trim((string) $request->input('category_name', ''));
        $request->merge([
            'barcode' => $barcode !== '' ? $barcode : null,
            'shop_category_id' => $request->filled('shop_category_id') ? $request->input('shop_category_id') : null,
            'category_name' => $categoryName !== '' ? $categoryName : null,
        ]);

        $ignoreSuffix = $product ? ',' . $product->id : '';

        $validated = $request->validate([
            'shop_category_id' => 'required_without:category_name|nullable|exists:shop_categories,id',
            'category_name' => 'nullable|string|max:255',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:2048',
            'sku' => 'required|string|unique:shop_products,sku' . $ignoreSuffix,
            'barcode' => 'nullable|string|max:128|unique:shop_products,barcode' . $ignoreSuffix,
            'price' => 'required|numeric|min:0',
            'stock_quantity' => 'required|integer|min:0',
            'reorder_level' => 'required|integer|min:0',
        ], self::MESSAGES);

        return [$validated, $categoryName];
    }

    /**
     * Retourne l'ID de la catégorie choisie, réutilise une catégorie existante
     * de même nom (insensible à la casse), ou crée automatiquement la nouvelle.
     */
    private function resolveCategoryId(mixed $categoryId, string $categoryName): int
    {
        if ($categoryId !== null && $categoryId !== '') {
            return (int) ShopCategory::query()->whereKey((int) $categoryId)->firstOrFail()->id;
        }

        $normalizedTarget = mb_strtolower($categoryName);
        $existing = ShopCategory::query()
            ->get()
            ->first(fn (ShopCategory $category) => mb_strtolower(trim($category->name)) === $normalizedTarget);

        if ($existing) {
            return (int) $existing->id;
        }

        $created = ShopCategory::create([
            'name' => $categoryName,
            'sort_order' => ((int) ShopCategory::max('sort_order')) + 1,
            'is_active' => true,
        ]);

        return (int) $created->id;
    }
}
