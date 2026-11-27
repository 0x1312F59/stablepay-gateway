<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'invoice_id', 'tx_hash', 'log_index', 'block_number', 'block_hash', 'from_address', 'amount', 'after_expiry',
    ];

    protected function casts(): array
    {
        return ['amount' => 'string', 'after_expiry' => 'boolean', 'block_number' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
