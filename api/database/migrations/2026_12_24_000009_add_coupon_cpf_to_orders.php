<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Resumo do CPF que usou o cupom, para valer uma vez por CPF. O número não é guardado no pedido. */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('coupon_cpf_hash', 64)->nullable();
            $table->index(['coupon_cpf_hash', 'coupon_id']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['coupon_cpf_hash', 'coupon_id']);
            $table->dropColumn('coupon_cpf_hash');
        });
    }
};
