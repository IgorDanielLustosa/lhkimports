<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            // Documento criptografado; o hash com chave só serve para impedir duplicidade.
            $table->text('document');
            $table->string('document_hash', 64)->unique();
            $table->string('status', 20)->default('pendente')->index();
            // Pontos-base: 1000 = 10%.
            $table->unsignedSmallInteger('commission_bps');
            $table->unsignedInteger('shipping_cents')->default(0);
            $table->unsignedSmallInteger('shipping_days')->default(7);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('slug', 100)->unique();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('slug', 190)->unique();
            $table->string('brand', 80)->nullable();
            $table->text('description');
            $table->string('status', 20)->default('rascunho');
            $table->timestamps();
            $table->index(['status', 'category_id']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('name', 80)->default('Padrão');
            $table->unsignedInteger('price_cents');
            // Unidades disponíveis para venda. Reservas já são descontadas.
            $table->unsignedInteger('stock')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->unsignedInteger('stock_after');
            $table->string('reason', 30);
            $table->string('reference', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['inventory_movements', 'product_images', 'product_variants', 'products', 'categories', 'stores'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
