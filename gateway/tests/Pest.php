<?php

use App\Chain\ChainClient;
use App\Models\ApiKey;
use App\Models\Merchant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeChain;

pest()->extend(Tests\TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/** Points the app at a fresh in-memory chain and returns it. */
function fakeChain(): FakeChain
{
    $chain = new FakeChain;
    app()->instance(ChainClient::class, $chain);
    config([
        'stablepay.chain_id' => 31337,
        'stablepay.factory_address' => '0x00000000000000000000000000000000000000fa',
        'stablepay.token.address' => '0x00000000000000000000000000000000000000d0',
        'stablepay.token.symbol' => 'DUSD',
        'stablepay.token.decimals' => 6,
        'stablepay.confirmations' => 3,
        'stablepay.start_block' => 1,
        'stablepay.operator_private_key' => '0x59c6995e998f97a5a0044966f0945389dc9e86dae88c7a8412f4603b6b78690d',
    ]);

    return $chain;
}

/** @return array{0: Merchant, 1: string} a merchant and its API key */
function merchantWithKey(string $name = 'Test shop'): array
{
    $merchant = Merchant::create([
        'name' => $name,
        'wallet_address' => '0x976ea74026e726554db657fa54763abd0c3a0aa9',
        'webhook_url' => 'https://shop.test/webhooks',
        'webhook_secret' => 'whsec_test',
    ]);
    [, $secret] = ApiKey::issue($merchant, 'test');

    return [$merchant, $secret];
}
