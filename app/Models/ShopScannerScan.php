<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopScannerScan extends Model
{
    protected $fillable = [
        'shop_scanner_session_id',
        'shop_product_id',
        'scanned_code',
        'scanned_by_user_id',
        'consumed_at',
    ];

    protected $casts = [
        'consumed_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ShopScannerSession::class, 'shop_scanner_session_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopProduct::class, 'shop_product_id');
    }
}
