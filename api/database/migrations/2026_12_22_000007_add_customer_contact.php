<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('phone_verified_via', 20)->nullable();
            $table->text('cpf')->nullable();
        });

        // Cada código enviado e o que aconteceu com ele. Não guarda o código nem o número inteiro.
        Schema::create('contact_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('channel', 20);
            $table->string('provider', 30);
            $table->string('phone_hash', 64);
            $table->string('phone_end', 4);
            $table->string('code_hash', 64);
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_confirmations');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['phone', 'phone_verified_at', 'phone_verified_via', 'cpf']));
    }
};
