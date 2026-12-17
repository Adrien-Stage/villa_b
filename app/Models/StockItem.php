<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Article détenu au magasin central. Le stock courant est le résultat des
 * mouvements ; il est maintenu en colonne pour éviter de rejouer le journal à
 * chaque affichage, mais reste reconstituable à partir de stock_movements.
 *
 * Les montants sont en centimes FCFA.
 */
class StockItem extends Model
{
    // Effacé par un bouton « Supprimer », il passe par la corbeille.
    use \App\Models\Concerns\VaALaCorbeille;

    use HasFactory;

    protected $fillable = [
        'stock_category_id', 'storage_zone_id', 'name', 'reference', 'unit', 'description',
        'current_stock', 'min_stock', 'safety_stock', 'average_daily_consumption', 'target_stock',
        'supplier_delivery_lead_time_days',
        'average_cost', 'last_purchase_price',
        'supplier_id', 'is_active', 'tenant_id',
    ];

    protected $casts = [
        'current_stock'       => 'decimal:3',
        'min_stock'           => 'decimal:3',
        'safety_stock'        => 'decimal:3',
        'average_daily_consumption' => 'decimal:3',
        'target_stock'        => 'decimal:3',
        'supplier_delivery_lead_time_days' => 'integer',
        'average_cost'        => 'integer',
        'last_purchase_price' => 'integer',
        'is_active'           => 'boolean',
    ];

    protected static function booted(): void
    {
        // Un article créé sans zone (import, réception directe…) se range dans
        // la première zone en service ; une zone laissée vide exprès le reste.
        static::creating(function (self $item) {
            if (! array_key_exists('storage_zone_id', $item->getAttributes())) {
                $item->storage_zone_id = StorageZone::parDefaut()?->id;
            }
        });
    }

    // ── Relations ────────────────────────────────────────────────────────────

    public function category(): BelongsTo
    {
        return $this->belongsTo(StockCategory::class, 'stock_category_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Où l'article se range : cave, épicerie, chambre froide… */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(StorageZone::class, 'storage_zone_id');
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'stock_item_supplier')
            ->withPivot(['purchase_price', 'priced_at', 'unit', 'supplier_reference', 'delivery_lead_time_days'])
            ->withTimestamps();
    }

    /**
     * Les tarifs connus de l'article, fournisseur => prix en FCFA entiers :
     * ce que les formulaires de demande et de commande proposent.
     *
     * @return array<int, int>
     */
    public function tarifsFcfa(): array
    {
        return $this->suppliers
            ->filter(fn ($s) => (int) $s->pivot->purchase_price > 0)
            ->mapWithKeys(fn ($s) => [(int) $s->id => (int) round($s->pivot->purchase_price / 100)])
            ->all();
    }

    /** Prix convenu auprès d'un fournisseur précis (en centimes FCFA), ou null si non lié. */
    public function supplierPriceFor(int|Supplier|null $supplier): ?int
    {
        $supplierId = $supplier instanceof Supplier ? $supplier->id : (int) $supplier;
        if (! $supplierId) {
            return null;
        }

        if ($this->relationLoaded('suppliers')) {
            $pivot = $this->suppliers->firstWhere('id', $supplierId)?->pivot;
            return $pivot && (int) $pivot->purchase_price > 0 ? (int) $pivot->purchase_price : null;
        }

        $price = $this->suppliers()->where('suppliers.id', $supplierId)->value('purchase_price');
        return $price !== null && (int) $price > 0 ? (int) $price : null;
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** Conditionnements de l'article, du plus petit au plus grand. */
    public function packagings(): HasMany
    {
        return $this->hasMany(StockItemPackaging::class)->orderBy('factor');
    }

    public function pantryItems(): HasMany
    {
        return $this->hasMany(RestaurantPantryItem::class);
    }

    public function pantryItem(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(RestaurantPantryItem::class);
    }

    public function stockCountLines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }

    public function purchaseRequestLines(): HasMany
    {
        return $this->hasMany(PurchaseRequestLine::class);
    }

    public function goodsReceiptLines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }

    // ── Portées ──────────────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Articles à réapprovisionner : stock au niveau du seuil ou en dessous. */
    public function scopeBelowThreshold(Builder $query): Builder
    {
        $threshold = self::alertStockSql();

        // Keep SQL-based dashboards and PHP stock-level checks on the same SA formula.
        return $query->whereRaw("stock_items.current_stock <= ({$threshold})")
            ->whereRaw("({$threshold}) > 0");
    }

    // ── État ─────────────────────────────────────────────────────────────────

    public function isOutOfStock(): bool
    {
        return (float) $this->current_stock <= 0;
    }

    public function isBelowThreshold(): bool
    {
        $threshold = $this->alertStockLevel();

        return $threshold > 0 && (float) $this->current_stock <= $threshold;
    }

    public function isBelowSafetyStock(): bool
    {
        return (float) $this->safety_stock > 0
            && (float) $this->current_stock < (float) $this->safety_stock;
    }

    public function usesCalculatedAlertStock(): bool
    {
        return $this->safety_stock !== null
            && $this->average_daily_consumption !== null
            && $this->supplierDeliveryLeadTimeDays() !== null;
    }

    public function alertStockLevel(): float
    {
        if ($this->safety_stock === null || $this->average_daily_consumption === null) {
            return (float) $this->min_stock;
        }

        $deliveryDays = $this->supplierDeliveryLeadTimeDays();
        if ($deliveryDays === null) {
            return (float) $this->min_stock;
        }

        return (float) $this->safety_stock + (float) $this->average_daily_consumption * $deliveryDays;
    }

    public function targetStockLevel(): float
    {
        return $this->target_stock !== null
            ? (float) $this->target_stock
            : max($this->alertStockLevel() * 2, 1.0);
    }

    public function supplierDeliveryLeadTimeDays(): ?int
    {
        if ($this->supplier_delivery_lead_time_days !== null) {
            return (int) $this->supplier_delivery_lead_time_days;
        }

        return $this->supplierDefaultDeliveryLeadTimeDays();
    }

    public function supplierDefaultDeliveryLeadTimeDays(): ?int
    {
        if ($this->supplier_id === null) {
            return null;
        }

        $preferred = $this->relationLoaded('suppliers')
            ? $this->suppliers->firstWhere('id', $this->supplier_id)
            : $this->suppliers()->whereKey($this->supplier_id)->first();
        if ($preferred?->pivot?->delivery_lead_time_days !== null) {
            return (int) $preferred->pivot->delivery_lead_time_days;
        }

        $supplier = $this->relationLoaded('supplier') ? $this->supplier : $this->supplier()->first();

        return $supplier?->delivery_lead_time_days !== null
            ? (int) $supplier->delivery_lead_time_days
            : null;
    }

    /**
     * Niveau d'alerte : 'out' (rupture), 'safety' (réserve entamée), 'low' (sous le SA), 'ok'.
     * Sert à colorer les listes sans dupliquer la logique dans les vues.
     */
    public function stockLevel(): string
    {
        if ($this->isOutOfStock()) {
            return 'out';
        }

        if ($this->isBelowSafetyStock()) {
            return 'safety';
        }

        return $this->isBelowThreshold() ? 'low' : 'ok';
    }

    private static function alertStockSql(): string
    {
        $deliveryDays = 'COALESCE('
            . 'stock_items.supplier_delivery_lead_time_days, '
            . '(SELECT stock_item_supplier.delivery_lead_time_days FROM stock_item_supplier '
            . 'WHERE stock_item_supplier.stock_item_id = stock_items.id '
            . 'AND stock_item_supplier.supplier_id = stock_items.supplier_id LIMIT 1), '
            . '(SELECT suppliers.delivery_lead_time_days FROM suppliers '
            . 'WHERE suppliers.id = stock_items.supplier_id LIMIT 1))';

        return 'CASE WHEN stock_items.safety_stock IS NOT NULL '
            . 'AND stock_items.average_daily_consumption IS NOT NULL '
            . "AND {$deliveryDays} IS NOT NULL "
            . "THEN stock_items.safety_stock + stock_items.average_daily_consumption * ({$deliveryDays}) "
            . 'ELSE stock_items.min_stock END';
    }

    /** Valeur du stock détenu, au coût moyen pondéré. */
    public function stockValue(): int
    {
        return (int) round((float) $this->current_stock * $this->average_cost);
    }

    /**
     * Compte de classe 3 qui valorise l'article. La catégorie le décide ;
     * sans catégorie ni compte, l'article reste une fourniture d'économat.
     */
    public function stockAccount(): string
    {
        return $this->category?->effectiveStockAccount() ?? Account::STOCK_STORE;
    }

    /** Quantité réellement servable pour une demande. */
    public function availableFor(float $requested): float
    {
        return min($requested, max(0, (float) $this->current_stock));
    }

    // ── Conditionnements ─────────────────────────────────────────────────────

    public function aDesConditionnements(): bool
    {
        return $this->relationLoaded('packagings') ? $this->packagings->isNotEmpty() : $this->packagings()->exists();
    }

    /** Unités de l'article contenues dans un conditionnement ; 1 pour l'unité de l'article. */
    public function facteurDe(?string $conditionnement): float
    {
        if ($conditionnement === null || $conditionnement === '' || $conditionnement === $this->unit) {
            return 1.0;
        }

        $niveau = $this->packagings->firstWhere('name', $conditionnement);
        if ($niveau === null) {
            throw new \InvalidArgumentException("« {$this->name} » n'a pas de conditionnement « {$conditionnement} ».");
        }

        return (float) $niveau->factor;
    }

    /** Stock décomposé en unités fermées : « 4 cartons · 19 paquets · 5 pièces ». Null sans conditionnement. */
    public function stockDecompose(): ?string
    {
        $etat = app(\App\Services\Conditionnements::class)->etatDe($this);

        return $etat === null ? null : \App\Support\Conditionnement::decomposition($etat, (string) $this->unit);
    }

    /** Nom court / symbole de l'unité de stock (ex: kg, pcs, l). */
    public function shortUnit(): string
    {
        return StockUnit::symbolFor($this->unit);
    }

    /**
     * Les unités dans lesquelles on peut demander ou sortir cet article : la
     * sienne, puis ses conditionnements. Pour les formulaires.
     *
     * @return list<array{nom: string, facteur: float, fermes: int|null}>
     */
    public function unitesDeSaisie(): array
    {
        $unites = [['nom' => (string) $this->unit, 'facteur' => 1.0, 'fermes' => null]];
        foreach ($this->packagings as $niveau) {
            $unites[] = ['nom' => $niveau->name, 'facteur' => (float) $niveau->factor, 'fermes' => (int) $niveau->closed_count];
        }

        return $unites;
    }
}
