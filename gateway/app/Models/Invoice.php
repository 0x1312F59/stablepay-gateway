<?php

namespace App\Models;

use App\Payments\InvoiceStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasUlids;

    /** Mirrors the column defaults, so a freshly created model has them without a reload. */
    protected $attributes = [
        'amount_confirmed' => '0',
        'amount_pending' => '0',
        'swept_amount' => '0',
    ];

    protected $fillable = [
        'merchant_id', 'reference', 'description', 'chain_id', 'token_address', 'amount', 'amount_confirmed',
        'amount_pending', 'salt', 'deposit_address', 'status', 'metadata', 'expires_at', 'paid_at',
        'swept_amount', 'sweep_tx_hash', 'swept_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'metadata' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'swept_at' => 'datetime',
            // Amounts stay exact decimal strings; never cast to int or float.
            'amount' => 'string',
            'amount_confirmed' => 'string',
            'amount_pending' => 'string',
            'swept_amount' => 'string',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('block_number')->orderBy('log_index');
    }

    public function webhookEvents(): HasMany
    {
        return $this->hasMany(WebhookEvent::class)->orderBy('created_at');
    }
}
