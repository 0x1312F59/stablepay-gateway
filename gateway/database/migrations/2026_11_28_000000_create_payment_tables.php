<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Token amounts are uint256 base units. They are stored as NUMERIC(78, 0), which holds
     * every uint256 exactly, and handled in PHP as strings with bcmath, never as floats.
     */
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('wallet_address', 42);
            $table->string('webhook_url')->nullable();
            $table->text('webhook_secret');
            $table->timestamps();
        });

        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('prefix', 16);
            $table->char('key_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->string('reference')->nullable();
            $table->string('description')->nullable();
            $table->unsignedBigInteger('chain_id');
            $table->string('token_address', 42);
            $table->decimal('amount', 78, 0);
            $table->decimal('amount_confirmed', 78, 0)->default(0);
            $table->decimal('amount_pending', 78, 0)->default(0);
            $table->char('salt', 66);
            $table->string('deposit_address', 42)->unique();
            $table->string('status', 20)->index();
            $table->json('metadata')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->decimal('swept_amount', 78, 0)->default(0);
            $table->string('sweep_tx_hash', 66)->nullable();
            $table->timestamp('swept_at')->nullable();
            $table->timestamps();
            $table->unique(['merchant_id', 'reference']);
        });

        // Token transfers into deposit addresses, as seen on-chain.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('tx_hash', 66);
            $table->unsignedInteger('log_index');
            $table->unsignedBigInteger('block_number')->index();
            $table->string('block_hash', 66);
            $table->string('from_address', 42);
            $table->decimal('amount', 78, 0);
            $table->boolean('after_expiry')->default(false);
            $table->timestamps();
            $table->unique(['tx_hash', 'log_index']);
        });

        // Hashes of recently scanned blocks, compared on every pass to detect reorganisations.
        Schema::create('scanned_blocks', function (Blueprint $table) {
            $table->unsignedBigInteger('number')->primary();
            $table->string('hash', 66);
        });

        Schema::create('watcher_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_block');
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->json('payload');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('webhook_event_id', 32);
            $table->foreign('webhook_event_id')->references('id')->on('webhook_events')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt');
            $table->string('url');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('error')->nullable();
            $table->unsignedInteger('duration_ms');
            $table->timestamps();
        });

        // What the built-in demo store received, so the demo can show webhooks arriving.
        Schema::create('demo_store_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 32);
            $table->string('type', 40);
            $table->boolean('signature_valid');
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['demo_store_receipts', 'webhook_deliveries', 'webhook_events', 'watcher_state', 'scanned_blocks',
            'payments', 'invoices', 'api_keys', 'merchants'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
