<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoStoreReceipt extends Model
{
    protected $fillable = ['event_id', 'type', 'signature_valid', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'signature_valid' => 'boolean'];
    }
}
