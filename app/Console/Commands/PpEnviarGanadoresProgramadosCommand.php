<?php

namespace App\Console\Commands;

use App\Jobs\EnviarResultadosPpJob;
use App\Models\Eventos;
use App\Services\GreenPpService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PpEnviarGanadoresProgramadosCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'pp:enviar-ganadores-programados
                            {--evento= : ID específico de evento (vigencia) a procesar}
                            {--dry-run : Simula el cálculo sin ejecutar peticiones PUT a GREEN/Gobtech}
                            {--forzar : Ignora la espera de 5 días (solo habilitado cuando APP_PRUEBAS=true)}';

    /**
     * The console command description.
     */
    protected $description = 'Envía automáticamente a GREEN/Gobtech los proyectos ganadores de eventos de Presupuesto Participativo cerrados tras cumplir la ventana de espera (5 días por defecto).';

    public function handle(GreenPpService $greenService): int
    {
        if (!Schema::hasColumn('eventos', 'pp_envio_ganadores_at')) {
            $this->warn('Las columnas de programación PP aún no existen en la tabla eventos. Ejecute la migración pendiente.');
            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $forzar = (bool) $this->option('forzar');
        $eventoFiltro = $this->option('evento');

        if ($forzar && !config('app.pruebas', false)) {
            $this->error('La opción --forzar solo está permitida cuando APP_PRUEBAS=true en el archivo .env.');
            return self::FAILURE;
        }

        $ahora = Carbon::now();

        $query = Eventos::where('estado', 'Cerrado')
            ->whereNotNull('pp_cierre_escrutinio_at')
            ->whereNotNull('pp_envio_ganadores_at')
            ->whereNull('pp_ganadores_enviados_at');

        if (!empty($eventoFiltro)) {
            $query->where('id', (int) $eventoFiltro);
        }

        if (!$forzar) {
            $query->where('pp_envio_ganadores_at', '<=', $ahora);
        }

        $eventos = $query->orderBy('pp_envio_ganadores_at', 'asc')->get();

        if ($eventos->isEmpty()) {
            $this->info('[' . $ahora->format('Y-m-d H:i:s') . '] No hay eventos de Presupuesto Participativo pendientes de envío programado.');
            return self::SUCCESS;
        }

        $this->info("Se encontraron {$eventos->count()} evento(s) listos para envío automático de ganadores.");

        $enviosRealizados = 0;

        foreach ($eventos as $evento) {
            $this->line("------------------------------------------------------------");
            $this->info("Procesando Evento #{$evento->id}: {$evento->nombre}");
            $this->line("  Cierre escrutinio : " . $evento->pp_cierre_escrutinio_at?->format('Y-m-d H:i:s'));
            $this->line("  Envío programado  : " . $evento->pp_envio_ganadores_at?->format('Y-m-d H:i:s'));

            // Siempre excluir votos simulados (SIMULACION_PP) en el envío automático oficial
            $convocatorias = $greenService->calcularEscrutinioPorConvocatoria((int) $evento->id, false);

            if (empty($convocatorias)) {
                $this->warn("  Evento #{$evento->id} no tiene proyectos vinculados a GREEN/Gobtech.");
                if (!$dryRun) {
                    $evento->pp_ganadores_enviados_at = Carbon::now();
                    $evento->save();
                }
                continue;
            }

            $todasCompletadas = true;

            foreach ($convocatorias as $conv) {
                $convId = (int) $conv['id_convocatoria_green'];
                $convNombre = $conv['convocatoria_nombre'] ?? "Convocatoria #{$convId}";

                if (!empty($conv['ganador_registrado_green'])) {
                    $idYaEnviado = $conv['ganador_registrado_green']['id_postulacion_green'] ?? '?';
                    $this->line("  [OK] Convocatoria #{$convId} ({$convNombre}): ganador ya registrado (Postulación #{$idYaEnviado}).");
                    continue;
                }

                if (!empty($conv['hay_empate_primer_lugar'])) {
                    $this->warn("  [OMITIDO] Convocatoria #{$convId} ({$convNombre}): existe empate en el primer lugar. Requiere revisión manual.");
                    Log::warning("Cron PP: Empate en primer lugar para Evento #{$evento->id}, Convocatoria #{$convId}.");
                    $todasCompletadas = false;
                    continue;
                }

                $ganador = $conv['ganador_sugerido'] ?? null;
                if (!$ganador || empty($ganador['id_postulacion_green'])) {
                    $this->warn("  [OMITIDO] Convocatoria #{$convId} ({$convNombre}): sin votos reales registrados (virtuales + físicos = 0).");
                    Log::warning("Cron PP: Sin votos reales para Evento #{$evento->id}, Convocatoria #{$convId}.");
                    $todasCompletadas = false;
                    continue;
                }

                $idPostulacion = (int) $ganador['id_postulacion_green'];
                $nombreGanador = $ganador['nombre'] ?? "Postulación #{$idPostulacion}";
                $totalVotos = (int) ($ganador['total_votos'] ?? 0);

                if ($dryRun) {
                    $this->info("  [DRY-RUN] Enviaría PUT convocatoria #{$convId} -> id_postulacion={$idPostulacion} ({$nombreGanador}, {$totalVotos} votos reales).");
                    continue;
                }

                // Respetar límite oficial de tasa de Gobtech: máximo 10 escrituras/minuto por token
                if ($enviosRealizados > 0) {
                    sleep(7);
                }

                $resultado = $greenService->registrarGanadorConvocatoria($convId, $idPostulacion, (int) $evento->id);
                $enviosRealizados++;

                $status = (int) ($resultado['status'] ?? 0);
                $codigo = $resultado['codigo'] ?? null;

                if (!empty($resultado['ok'])) {
                    $this->info("  [ENVIADO HTTP {$status}] Convocatoria #{$convId} -> Postulación #{$idPostulacion} ({$nombreGanador}, {$totalVotos} votos).");
                    Log::info("Cron PP: Ganador enviado exitosamente para Evento #{$evento->id}, Convocatoria #{$convId}, Postulación #{$idPostulacion} (HTTP {$status}).");
                } elseif ($status === 409 && $codigo === 'GANADOR_YA_REGISTRADO') {
                    $this->warn("  [YA REGISTRADO HTTP 409] Convocatoria #{$convId}: GREEN ya tenía un ganador vigente; sincronizado localmente.");
                } elseif ($status === 409 && $codigo === 'CONVOCATORIA_NO_CERRADA') {
                    $this->warn("  [PENDIENTE HTTP 409] Convocatoria #{$convId} aún no está CERRADA en GREEN. Se reintentará en el próximo ciclo del Cron.");
                    $todasCompletadas = false;
                } elseif (!empty($resultado['retryable'])) {
                    $this->error("  [ERROR TRANSITORIO HTTP {$status}] Convocatoria #{$convId}: " . ($resultado['error'] ?? 'Error de conexión'));
                    if (config('queue.default') !== 'sync') {
                        EnviarResultadosPpJob::dispatch(
                            $convId,
                            $idPostulacion,
                            (int) $evento->id,
                            $resultado['request_id'] ?? null,
                            $resultado['log_id'] ?? null
                        )->delay(Carbon::now()->addMinutes(5));
                        $this->line("    -> Encolado en EnviarResultadosPpJob con backoff.");
                    }
                    $todasCompletadas = false;
                } else {
                    $this->error("  [ERROR HTTP {$status}] Convocatoria #{$convId}: " . ($resultado['error'] ?? 'Error desconocido'));
                    Log::error("Cron PP: Error enviando ganador para Evento #{$evento->id}, Convocatoria #{$convId}: " . ($resultado['error'] ?? 'Error desconocido'));
                    $todasCompletadas = false;
                }
            }

            if (!$dryRun && $todasCompletadas) {
                $evento->pp_ganadores_enviados_at = Carbon::now();
                $evento->save();
                $this->info("  => Evento #{$evento->id} marcado como ENVIADO COMPLETO ({$evento->pp_ganadores_enviados_at->format('Y-m-d H:i:s')}).");
            } elseif (!$dryRun) {
                $this->warn("  => Evento #{$evento->id} permanece pendiente para el próximo ciclo del Cron.");
            }
        }

        return self::SUCCESS;
    }
}
