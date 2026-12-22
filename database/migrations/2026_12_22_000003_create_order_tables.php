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

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->json('states')->nullable();
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('free_above_cents')->nullable();
            $table->unsignedSmallInteger('days');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('type', 20);
            $table->unsignedInteger('value')->default(0);
            $table->unsignedInteger('min_items_cents')->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('announced')->default(false);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->string('status', 25)->index();
            $table->text('shipping_address');
            $table->foreignId('coupon_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('items_cents');
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('shipping_cents');
            $table->unsignedInteger('total_cents');
            $table->string('shipping_method', 60);
            $table->unsignedSmallInteger('shipping_days');
            $table->string('carrier', 60)->nullable();
            $table->string('tracking_code', 60)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('product_name', 160);
            $table->string('variant_name', 80);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('unit_cost_cents')->nullable();
            $table->unsignedSmallInteger('quantity');
        });

        Schema::create('order_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->constrained()->restrictOnDelete();
            $table->string('status', 25);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('order_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('reason', 1000);
            $table->string('status', 20)->default('solicitada')->index();
            $table->string('answer', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 1000)->nullable();
            $table->string('status', 20)->default('pendente')->index();
            $table->timestamps();
            $table->unique(['product_id', 'user_id']);
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'product_id']);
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

        // Livro financeiro: só recebe inclusões. Correções geram novo lançamento.
    }

    public function down(): void
    {
        foreach (['payment_events', 'payments', 'favorites', 'reviews', 'order_requests', 'order_histories', 'order_items', 'orders', 'coupons', 'shipping_methods', 'cart_items', 'addresses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
