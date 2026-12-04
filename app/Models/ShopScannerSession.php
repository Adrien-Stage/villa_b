<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShopScannerSession extends Model
{
    protected $fillable = [
        'token',
        'user_id',
        'tenant_id',
        'paired_at',
        'expires_at',
        'closed_at',
    ];

    protected $casts = [
        'paired_at' => 'datetime',
        'expires_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(ShopScannerScan::class);
    }

    public function isActive(): bool
    {
        return $this->closed_at === null && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
