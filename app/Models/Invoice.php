<?php

// app/Models/Invoice.php

namespace App\Models;

use App\Services\PosInvoiceNumberService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Invoice : Facture finale générée au check-out
 *
 * CDC Section 4.8.2 : Facturation PDF brandée
 *
 * PRINCIPE :
 * - Immuable une fois émise (correction = avoir + nouvelle facture)
 * - Numérotation séquentielle légale
 * - Contient les lignes de facturation détaillées
 */
class Invoice extends Model
{
    use HasFactory;

    /** Facture du séjour, émise au check-out. */
    public const KIND_SEJOUR = 'sejour';

    /** Facture complémentaire : consommé au mini-bar après la clôture de la note. */
    public const KIND_COMPLEMENTAIRE = 'complementaire';

    protected $fillable = [
        'kind',
        'booking_id',
        'customer_id',

        // Numérotation légale
        'invoice_number',       // F-2025-000001 (séquentiel annuel)
        'invoice_date',

        // Montants
        'subtotal',             // Total avant taxes
        'tax_amount',           // TVA et taxes locales
        'tourist_tax_amount',
        'total_amount',         // TTC

        // Paiement
        'paid_amount',
        'balance_due',
        'status',               // 'draft', 'sent', 'paid', 'overdue', 'cancelled'

        // Documents
        'pdf_path',             // Stockage MinIO
        'sent_at',
        'sent_to_email',

        // Notes légales
        'legal_notes',          // Mentions obligatoires Cameroun
        'internal_notes',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'subtotal' => 'integer',
        'tax_amount' => 'integer',
        'tourist_tax_amount' => 'integer',
        'total_amount' => 'integer',
        'paid_amount' => 'integer',
        'balance_due' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Lignes de facture détaillées
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** Encaissements qui soldent cette facture. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isComplementaire(): bool
    {
        return $this->kind === self::KIND_COMPLEMENTAIRE;
    }

    /**
     * Numéro suivant, séquentiel par année et préfixé par POS :
     * H-2026-0001 (Hébergement) ou MB-2026-0001 (Mini-bar complémentaire).
     */
    public static function prochainNumero(?string $kind = null): string
    {
        $service = app(PosInvoiceNumberService::class);

        return $kind === self::KIND_COMPLEMENTAIRE
            ? $service->forMinibar()
            : $service->forHebergement();
    }
}
