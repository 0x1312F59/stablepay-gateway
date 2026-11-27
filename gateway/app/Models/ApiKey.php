<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiKey extends Model
{
    protected $fillable = ['merchant_id', 'name', 'prefix', 'key_hash', 'last_used_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /**
     * Creates a key and returns it with its plain-text secret, which is shown once and only
     * stored as a SHA-256 hash.
     *
     * @return array{0: ApiKey, 1: string}
     */
    public static function issue(Merchant $merchant, string $name): array
    {
        $secret = 'sk_'.Str::random(40);
        $key = $merchant->apiKeys()->create([
            'name' => $name,
            'prefix' => substr($secret, 0, 10),
            'key_hash' => hash('sha256', $secret),
        ]);

        return [$key, $secret];
    }

    public static function findBySecret(string $secret): ?self
    {
        return self::query()->where('key_hash', hash('sha256', $secret))->first();
    }
}
