<?php

namespace App\Providers;

use App\Chain\ChainClient;
use App\Chain\JsonRpcChainClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChainClient::class, fn () => new JsonRpcChainClient(config('stablepay.rpc_url')));
    }

    public function boot(): void
    {
        //
    }
}
