<?php

namespace App\Jobs;

use App\Models\PpIntegracionLog;
use App\Services\GreenPpService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class EnviarResultadosPpJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public array $backoff = [60, 300, 900, 3600]; // 1m, 5m, 15m, 1h

    protected int $idConvocatoria;
    protected int $idPostulacion;
    protected ?int $idEvento;
    protected ?string $requestId;
    protected ?int $logId;

    /**
     * Create a new job instance.
     * Contrato oficial: PUT /api/v1/pp/votacion/convocatorias/{id}/resultado con { "id_postulacion": int }
     */
    public function __construct(
        int $idConvocatoria,
        int $idPostulacion,
        ?int $idEvento = null,
        ?string $requestId = null,
        ?int $logId = null
    ) {
        $this->idConvocatoria = $idConvocatoria;
        $this->idPostulacion = $idPostulacion;
        $this->idEvento = $idEvento;
        $this->requestId = $requestId;
        $this->logId = $logId;
    }

    /**
     * Execute the job.
     */
    public function handle(GreenPpService $service): void
    {
        $intentoActual = $this->attempts();

        Log::info("EnviarResultadosPpJob: enviando PUT ganador postulacion #{$this->idPostulacion} para convocatoria #{$this->idConvocatoria} (Intento {$intentoActual}/{$this->tries})");

        $resultado = $service->registrarGanadorConvocatoria(
            $this->idConvocatoria,
            $this->idPostulacion,
            $this->idEvento,
            $this->requestId
        );

        $logId = $resultado['log_id'] ?? $this->logId;

        if ($logId) {
            $log = PpIntegracionLog::find($logId);
            if ($log) {
                $log->intentos = $intentoActual;
                $log->save();
            }
        }

        if (!$resultado['ok']) {
            $esReintentable = (bool)($resultado['retryable'] ?? false);

            if ($logId) {
                $log = PpIntegracionLog::find($logId);
                if ($log) {
                    $delay = $this->backoff[$intentoActual - 1] ?? 3600;
                    $debeReintentar = $esReintentable && ($intentoActual < $this->tries);
                    $log->estado = $debeReintentar ? 'REINTENTANDO' : 'FALLIDO';
                    $log->proximo_reintento_at = $debeReintentar ? Carbon::now()->addSeconds($delay) : null;
                    $log->save();
                }
            }

            // No reintentar errores definitivos de negocio (409 GANADOR_YA_REGISTRADO, 409 CONVOCATORIA_NO_CERRADA, 422, 401, 403)
            if (!$esReintentable) {
                Log::warning("EnviarResultadosPpJob: respuesta definitiva (HTTP {$resultado['status']}) para convocatoria #{$this->idConvocatoria}: " . ($resultado['error'] ?? ''));
                return;
            }

            throw new \Exception("Error transitorio enviando ganador a GREEN: " . ($resultado['error'] ?? 'Error desconocido'));
        }

        if ($logId) {
            $log = PpIntegracionLog::find($logId);
            if ($log) {
                $log->estado = 'EXITOSO';
                $log->ultimo_error = null;
                $log->proximo_reintento_at = null;
                $log->save();
            }
        }

        Log::info("EnviarResultadosPpJob: ganador #{$this->idPostulacion} registrado exitosamente (HTTP {$resultado['status']}) en GREEN para convocatoria #{$this->idConvocatoria}");
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("EnviarResultadosPpJob: se agotaron los reintentos para la convocatoria {$this->idConvocatoria}", [
            'error' => $exception->getMessage(),
        ]);

        if ($this->logId) {
            $log = PpIntegracionLog::find($this->logId);
            if ($log) {
                $log->estado = 'FALLIDO';
                $log->ultimo_error = "Se agotaron los {$this->tries} reintentos: " . $exception->getMessage();
                $log->save();
            }
        }
    }
}
