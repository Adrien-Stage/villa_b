<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lot P2 : Archive historique en lecture seule des pièces closes issues d'un
 * ancien logiciel. Ne modifie jamais les soldes de départ ni la caisse.
 */
class RecoveryArchive extends Model
{
    public const TYPES = [
        'facture_close' => 'Facture séjour close',
        'sejour_clos' => 'Dossier de séjour clos',
        'ticket_restaurant' => 'Ticket restaurant / bar',
        'vente_boutique' => 'Vente boutique',
        'bon_economat' => 'Bon d\'économat / livraison',
        'piece_comptable' => 'Pièce comptable historique',
    ];

    protected $fillable = [
        'recovery_case_id',
        'recovery_item_id',
        'source_origin',
        'document_type',
        'external_number',
        'document_date',
        'third_party_name',
        'customer_id',
        'supplier_id',
        'total_cents',
        'paid_cents',
        'tax_cents',
        'payment_status',
        'lines_summary',
        'raw_payload',
        'disk',
        'attachment_path',
        'original_filename',
        'archived_by',
    ];

    protected $casts = [
        'document_date' => 'date',
        'total_cents' => 'integer',
        'paid_cents' => 'integer',
        'tax_cents' => 'integer',
        'lines_summary' => 'array',
        'raw_payload' => 'array',
    ];

    public function recoveryCase(): BelongsTo
    {
        return $this->belongsTo(RecoveryCase::class);
    }

    public function recoveryItem(): BelongsTo
    {
        return $this->belongsTo(RecoveryItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->document_type] ?? $this->document_type;
    }

    public function formattedTotal(): string
    {
        return number_format($this->total_cents / 100, 0, ',', ' ').' FCFA';
    }
}
