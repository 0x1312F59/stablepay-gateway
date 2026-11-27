<?php

namespace Database\Seeders;

use App\Http\Controllers\Demo\DemoController;
use App\Models\ApiKey;
use App\Models\Merchant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Creates the demo merchant for the local environment, once. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (Merchant::exists()) {
            return;
        }
        $merchant = Merchant::create([
            'name' => 'Acme Coffee Roasters',
            'wallet_address' => strtolower((string) env('DEMO_MERCHANT_WALLET')),
            'webhook_url' => env('DEMO_WEBHOOK_URL'),
            'webhook_secret' => 'whsec_'.Str::random(40),
        ]);
        [, $secret] = ApiKey::issue($merchant, 'Demo dashboard');
        Storage::put(DemoController::KEY_FILE, $secret);
    }
}
