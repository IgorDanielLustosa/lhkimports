<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('recipient', 100);
            $table->string('phone', 20);
            $table->string('zip', 8);
            $table->string('street', 120);
            $table->string('number', 20);
            $table->string('complement', 80)->nullable();
            $table->string('district', 80);
            $table->string('city', 80);
            $table->char('state', 2);
            $table->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
            $table->unique(['user_id', 'product_variant_id']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Impede que um clique duplo crie dois pedidos.
            $table->uuid('idempotency_key');
            $table->string('status', 20)->index();
            // Cópia criptografada do endereço no momento da compra.
            $table->text('shipping_address');
            $table->unsignedInteger('items_cents');
            $table->unsignedInteger('shipping_cents');
            $table->unsignedInteger('total_cents');
            $table->timestamp('expires_at')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
        });

        Schema::create('seller_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->unsignedInteger('items_cents');
            $table->unsignedInteger('shipping_cents');
            $table->unsignedInteger('commission_cents');
            $table->string('carrier', 60)->nullable();
            $table->string('tracking_code', 60)->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'store_id']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('product_name', 160);
            $table->string('variant_name', 80);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedSmallInteger('quantity');
        });

        Schema::create('order_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->unique()->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('checkout_id', 100)->nullable();
            $table->text('checkout_url')->nullable();
            $table->string('provider_payment_id', 100)->nullable();
            $table->string('status', 20);
            $table->unsignedInteger('amount_cents');
            $table->char('currency', 3)->default('BRL');
            $table->timestamps();
            $table->unique(['provider', 'provider_payment_id']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30);
            $table->string('event_id', 150);
            $table->string('provider_payment_id', 100);
            $table->string('result', 40)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('status', 20)->index();
            $table->string('reference', 100)->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        // Livro financeiro: só recebe inclusões. Correções geram novo lançamento.
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payout_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->integer('amount_cents');
            $table->timestamp('created_at');
            $table->unique(['seller_order_id', 'type']);
            $table->unique(['payout_id', 'type']);
            $table->index('store_id');
        });
    }

    public function down(): void
    {
        foreach (['ledger_entries', 'payouts', 'payment_events', 'payments', 'order_histories', 'order_items', 'seller_orders', 'orders', 'cart_items', 'addresses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
