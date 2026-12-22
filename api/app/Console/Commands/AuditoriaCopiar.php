<?php

namespace App\Console\Commands;

use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Cópia incremental, criptografada, fora do banco. Cada arquivo traz registros e selos de um intervalo. */
class AuditoriaCopiar extends Command
{
    protected $signature = 'auditoria:copiar {--ler= : Mostra o conteúdo de uma cópia, uma linha por registro}';

    protected $description = 'Copia os registros novos da auditoria para fora do banco';

    private const FOLDER = 'auditoria/copias';

    private const PER_FILE = 5000;

    public function handle(): int
    {
        if ($file = $this->option('ler')) {
            $this->output->write(gzdecode(Crypt::decryptString(Storage::disk('local')->get(self::FOLDER.'/'.basename($file)) ?? throw new RuntimeException('Cópia não encontrada.'))));

            return self::SUCCESS;
        }

        $failed = false;
        foreach (array_filter(['local', (string) config('auditoria.external_disk')]) as $name) {
            $count = rescue(fn () => $this->copy(Storage::disk($name)), false);
            $failed = $failed || $count === false;
            if ($count !== 0) {
                Audit::automatic('rotina', fn () => Audit::log('auditoria.copiada', null, ['destino' => $name, 'registros' => (int) $count], result: $count === false ? 'erro' : 'sucesso'));
            }
            $this->line($count === false ? "[falha] {$name}" : "[ok] {$name}: {$count} registro(s)");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function copy(Filesystem $disk): int
    {
        $last = collect($disk->files(self::FOLDER))->map(fn ($file) => preg_match('/-(\d+)\.enc$/', $file, $match) ? (int) $match[1] : 0)->max() ?? 0;
        $total = 0;

        // Espera alguns minutos: um registro com número menor ainda pode estar sendo gravado.
        while (($logs = DB::table('audit_logs')->where('id', '>', $last)->where('created_at', '<', now()->subMinutes(5))->orderBy('id')->limit(self::PER_FILE)->get())->isNotEmpty()) {
            $seals = DB::table('audit_seals')->whereIn('audit_log_id', $logs->pluck('id'))->get()->keyBy('audit_log_id');
            $lines = $logs->map(fn ($log) => json_encode(['registro' => $log, 'selo' => $seals->get($log->id)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))->implode("\n")."\n";
            $path = sprintf('%s/%s-%d-%d.enc', self::FOLDER, now()->format('Y-m-d'), $logs->first()->id, $logs->last()->id);
            if (! $disk->put($path, Crypt::encryptString(gzencode($lines, 9)))) {
                throw new RuntimeException('Não foi possível gravar a cópia da auditoria.');
            }
            $last = $logs->last()->id;
            $total += $logs->count();
        }

        return $total;
    }
}
