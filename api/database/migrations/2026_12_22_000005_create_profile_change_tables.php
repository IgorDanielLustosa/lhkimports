<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('from_role', 20);
            $table->string('to_role', 20);
            $table->string('status', 30)->index();
            // Igual a user_id enquanto está aberta e nulo depois: o banco impede duas abertas para a mesma conta.
            $table->unsignedBigInteger('open_key')->nullable()->unique();
            $table->char('token_hash', 64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('invite_sent_at')->nullable();
            $table->timestamp('invite_failed_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('mfa_verified_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            // Última função na equipe; o acesso vem sempre de users.role.
            $table->string('role', 20);
            $table->boolean('active')->default(true)->index();
            $table->timestamp('joined_at');
            $table->timestamp('rejoined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
        });

        // Quem já é da equipe ganha o vínculo.
        foreach (DB::table('users')->where('role', '!=', 'cliente')->get(['id', 'role', 'created_at']) as $user) {
            DB::table('team_members')->insert([
                'user_id' => $user->id, 'role' => $user->role, 'active' => true,
                'joined_at' => $user->created_at ?? now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('team_members');
        Schema::dropIfExists('profile_change_requests');
    }
};
