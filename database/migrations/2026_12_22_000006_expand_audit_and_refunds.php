<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Só acrescenta: nenhum registro de auditoria existente é reescrito. */
return new class extends Migration
{
    private const PROTECTED = ['audit_logs', 'audit_seals'];

    private const NEW_COLUMNS = ['event_id', 'actor_type', 'actor_name', 'actor_email', 'actor_role', 'module', 'result', 'description',
        'before', 'after', 'customer_id', 'customer_name', 'customer_email', 'order_id', 'transaction_id', 'refund_id', 'gateway',
        'payment_method', 'payment_status', 'user_agent', 'request_id', 'session_ref', 'key_id', 'signature'];

    public function up(): void
    {
        // O histórico não pode depender da existência futura do cadastro.
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropForeign(['user_id']));

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->char('event_id', 26)->nullable()->unique();
            $table->string('actor_type', 20)->nullable();
            $table->string('actor_name', 120)->nullable()->index();
            $table->string('actor_email', 190)->nullable()->index();
            $table->string('actor_role', 30)->nullable();
            $table->string('module', 30)->nullable();
            $table->string('result', 10)->nullable()->index();
            $table->string('description', 255)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_email', 190)->nullable()->index();
            $table->char('order_id', 26)->nullable()->index();
            $table->string('transaction_id', 100)->nullable()->index();
            $table->char('refund_id', 26)->nullable()->index();
            $table->string('gateway', 30)->nullable();
            $table->string('payment_method', 30)->nullable();
            $table->string('payment_status', 30)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->char('request_id', 26)->nullable();
            $table->char('session_ref', 16)->nullable();
            $table->char('key_id', 8)->nullable();
            $table->char('signature', 64)->nullable();
            $table->index(['module', 'created_at']);
            $table->index(['gateway', 'created_at']);
        });

        // Corrente de selos: cada um depende do anterior. O selo 0 cobre os registros anteriores a esta versão.
        Schema::create('audit_seals', function (Blueprint $table) {
            $table->unsignedBigInteger('seq')->primary();
            $table->unsignedBigInteger('audit_log_id')->nullable()->unique();
            $table->char('key_id', 8);
            $table->char('prev_hash', 64);
            $table->char('hash', 64);
            $table->timestamp('created_at');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('method', 30)->nullable();
            $table->string('provider_status', 30)->nullable();
            $table->string('provider_detail', 80)->nullable();
            $table->unsignedInteger('refunded_cents')->default(0);
        });
        DB::table('payments')->where('status', 'reembolsado')->update(['refunded_cents' => DB::raw('amount_cents')]);

        Schema::create('refunds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('order_id')->constrained()->restrictOnDelete();
            // "painel" quando alguém da loja pediu; "provedor" quando nasceu fora do sistema.
            $table->string('source', 10)->default('painel');
            $table->unsignedBigInteger('requested_by')->nullable()->index();
            $table->string('requester_name', 120)->nullable();
            $table->string('requester_email', 190)->nullable();
            $table->string('requester_role', 30)->nullable();
            $table->string('status', 25)->index();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('confirmed_cents')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('provider', 30);
            $table->string('provider_refund_id', 100)->nullable();
            $table->string('provider_status', 30)->nullable();
            $table->string('error_code', 60)->nullable();
            $table->string('error_message', 300)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('confirmed_via', 20)->nullable();
            $table->string('confirmation_event', 150)->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_refund_id']);
        });

        $this->protect();
    }

    public function down(): void
    {
        foreach (self::PROTECTED as $table) {
            foreach (['update', 'delete'] as $operation) {
                DB::unprepared("drop trigger if exists {$table}_no_{$operation}");
            }
        }
        Schema::dropIfExists('refunds');
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['method', 'provider_status', 'provider_detail', 'refunded_cents']));
        Schema::dropIfExists('audit_seals');
        Schema::table('audit_logs', function (Blueprint $table) {
            foreach (['event_id' => 'dropUnique', 'actor_name' => 'dropIndex', 'actor_email' => 'dropIndex', 'result' => 'dropIndex', 'customer_id' => 'dropIndex',
                'customer_email' => 'dropIndex', 'order_id' => 'dropIndex', 'transaction_id' => 'dropIndex', 'refund_id' => 'dropIndex'] as $column => $drop) {
                $table->{$drop}([$column]);
            }
            $table->dropIndex(['module', 'created_at']);
            $table->dropIndex(['gateway', 'created_at']);
        });
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropColumn(self::NEW_COLUMNS));
        Schema::table('audit_logs', fn (Blueprint $table) => $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete());
    }

    /** O próprio banco recusa alterar ou apagar, mesmo em comandos feitos fora da aplicação. */
    private function protect(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        foreach (self::PROTECTED as $table) {
            foreach (['update', 'delete'] as $operation) {
                $body = $sqlite
                    ? "begin select raise(abort, 'A auditoria so aceita novos registros.'); end"
                    : "for each row signal sqlstate '45000' set message_text = 'A auditoria so aceita novos registros.'";
                try {
                    DB::unprepared("create trigger {$table}_no_{$operation} before {$operation} on {$table} {$body}");
                } catch (Throwable $error) {
                    // Sem permissão para criar gatilhos: a assinatura continua acusando mudanças. app:diagnostico mostra a falta.
                    report($error);
                }
            }
        }
    }
};
