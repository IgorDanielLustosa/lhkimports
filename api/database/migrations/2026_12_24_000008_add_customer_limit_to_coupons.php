<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Vazio mantém como era: sem limite por cliente. */
    public function up(): void
    {
        Schema::table('coupons', fn (Blueprint $table) => $table->unsignedInteger('max_uses_per_customer')->nullable());
    }

    public function down(): void
    {
        Schema::table('coupons', fn (Blueprint $table) => $table->dropColumn('max_uses_per_customer'));
    }
};
