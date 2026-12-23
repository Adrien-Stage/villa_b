<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Journal comptable : ventes, achats, banque, caisse, opérations diverses. */
class Journal extends Model
{
    public const SALES = 'VT';

    public const PURCHASES = 'AC';

    public const BANK = 'BQ';

    public const CASH = 'CA';

    public const MISC = 'OD';

    /**
     * Catalogue ordonné des 5 types de pièces sélectionnables à la saisie comptable.
     *
     * @return array<string, array{code: string, label: string, description: string, icon: string}>
     */
    public static function pieceTypes(): array
    {
        return [
            self::PURCHASES => [
                'code' => self::PURCHASES,
                'label' => 'Achat',
                'description' => 'Factures fournisseurs, achats et prestations reçues.',
                'icon' => 'shopping-cart',
            ],
            self::BANK => [
                'code' => self::BANK,
                'label' => 'Banque',
                'description' => 'Encaissements bancaires, virements, chèques et cartes.',
                'icon' => 'landmark',
            ],
            self::CASH => [
                'code' => self::CASH,
                'label' => 'Caisse',
                'description' => 'Mouvements d’espèces et opérations de caisse.',
                'icon' => 'wallet',
            ],
            self::MISC => [
                'code' => self::MISC,
                'label' => 'Opérations Diverses',
                'description' => 'Régularisations, paie, TVA et écritures diverses.',
                'icon' => 'layers',
            ],
            self::SALES => [
                'code' => self::SALES,
                'label' => 'Vente',
                'description' => 'Factures clients (Hébergement, Restaurant, Banquet, Boutique).',
                'icon' => 'receipt',
            ],
        ];
    }

    protected $fillable = ['code', 'label', 'default_account', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public static function byCode(string $code): ?self
    {
        return static::query()->where('code', $code)->first();
    }
}
