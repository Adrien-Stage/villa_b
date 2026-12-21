<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Correspondance réutilisable entre identifiants/colonnes d'un logiciel source
 * et les référentiels Wetchah (chambres, clients, fournisseurs, articles…).
 */
class RecoveryMapping extends Model
{
    public const TYPES = [
        'column_alias' => 'Colonne d\'export CSV/Excel',
        'room' => 'Chambre',
        'customer' => 'Client',
        'supplier' => 'Fournisseur',
        'stock_item' => 'Article économat',
        'shop_product' => 'Produit boutique',
        'payment_method' => 'Mode de paiement',
        'point_of_sale' => 'Point de vente / Restaurant',
        'account' => 'Compte comptable',
    ];

    protected $fillable = [
        'source_origin',
        'mapping_type',
        'external_key',
        'internal_id',
        'internal_label',
        'created_by',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->mapping_type] ?? $this->mapping_type;
    }
}
