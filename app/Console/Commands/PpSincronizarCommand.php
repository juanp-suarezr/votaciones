<?php

namespace App\Console\Commands;

use App\Services\GreenPpService;
use Illuminate\Console\Command;

class PpSincronizarCommand extends Command
{
    protected $signature = 'pp:sincronizar
                            {--id= : ID de la convocatoria votable a importar}
                            {--solo-temp : Importar únicamente a la tabla temporal pp_proyectos_temp sin pasar a proyectos}
                            {--evento-vigencia= : ID del evento hijo (vigencia) local al cual asignar}
                            {--enviar-ganador= : ID de convocatoria para registrar ganador (PUT /votacion/convocatorias/{id}/resultado)}
                            {--postulacion= : ID de la postulación ganadora (usado con --enviar-ganador)}';

    protected $description = 'Interactúa con la API de Voto Electrónico de Presupuesto Participativo (GREEN / Gobtech)';

    public function handle(GreenPpService $service)
    {
        $idConvocatoria = $this->option('id');
        $soloTemp = (bool)$this->option('solo-temp');
        $idEventoVigencia = $this->option('evento-vigencia');
        $enviarGanadorConv = $this->option('enviar-ganador');
        $idPostulacion = $this->option('postulacion');

        $this->info("===========================================================");
        $this->info(" INTEGRACIÓN VOTA YA <-> GOBTECH (API VOTO ELECTRÓNICO)");
        $this->info(" Base URL: " . $service->getBaseUrl());
        $this->info("===========================================================");

        // Caso 1: Registrar ganador (PUT /votacion/convocatorias/{id}/resultado)
        if ($enviarGanadorConv) {
            if (!$idPostulacion) {
                $this->error("Debe indicar --postulacion=<ID_POSTULACION> junto con --enviar-ganador.");
                return 1;
            }
            $this->warn("Registrando ganador PUT: Convocatoria #{$enviarGanadorConv} -> Postulación #{$idPostulacion}...");
            $resEnvio = $service->registrarGanadorConvocatoria((int)$enviarGanadorConv, (int)$idPostulacion, $idEventoVigencia ? (int)$idEventoVigencia : null);

            if ($resEnvio['ok']) {
                $this->info("✓ Ganador registrado exitosamente (HTTP {$resEnvio['status']}). X-Request-Id: {$resEnvio['request_id']} | Log ID: {$resEnvio['log_id']}");
            } else {
                $this->error("✗ Fallo registrando ganador [HTTP {$resEnvio['status']}]: " . ($resEnvio['error'] ?? 'Error desconocido'));
                $this->line("Detalle guardado en pp_integracion_logs ID: " . ($resEnvio['log_id'] ?? 'N/A'));
            }
            return $resEnvio['ok'] ? 0 : 1;
        }

        // Caso 2: Importar a temporal (y opcionalmente sincronizar a vigencia)
        if ($idConvocatoria) {
            $this->info("Importando postulaciones viables de convocatoria #{$idConvocatoria}...");
            $res = $service->sincronizarConvocatoria(
                (int)$idConvocatoria,
                $idEventoVigencia ? (int)$idEventoVigencia : null,
                $soloTemp
            );

            if ($res['ok']) {
                $this->info("✓ Proceso finalizado (Modo: " . ($res['modo'] ?? 'OK') . ").");
                $this->table(['Parámetro', 'Valor'], [
                    ['Convocatoria ID', $res['convocatoria_id'] ?? 'N/A'],
                    ['Nombre', $res['convocatoria_nombre'] ?? 'N/A'],
                    ['Estado GREEN', $res['convocatoria_estado'] ?? 'N/A'],
                    ['Vigencia Detectada', $res['vigencia_detectada'] ?? 'No detectada (asignación manual)'],
                    ['Postulaciones Viables', $res['total_viables'] ?? 0],
                    ['Temp Creadas / Actualizadas', ($res['creados_temp'] ?? 0) . ' / ' . ($res['actualizados_temp'] ?? 0)],
                    ['Evento Vigencia ID', $res['evento_vigencia_id'] ?? 'Pendiente'],
                    ['Proyectos Creados / Actualizados', ($res['proyectos_creados'] ?? 0) . ' / ' . ($res['proyectos_actualizados'] ?? 0)],
                ]);
                if (!empty($res['mensaje'])) {
                    $this->warn($res['mensaje']);
                }
            } else {
                $this->error("✗ Error: " . ($res['error'] ?? 'Error desconocido'));
            }
            return $res['ok'] ? 0 : 1;
        }

        // Caso 3: Listar convocatorias votables (GET /votacion/convocatorias)
        $this->info("Consultando convocatorias votables (GET /votacion/convocatorias)...");
        $res = $service->listarConvocatoriasVotables();

        if (!$res['ok']) {
            $this->error("Error conectando con la API de GREEN: " . ($res['error'] ?? 'Error de conexión'));
            return 1;
        }

        $convocatorias = $res['data'] ?? [];
        if (empty($convocatorias)) {
            $this->warn("No se encontraron convocatorias votables en la API.");
            return 0;
        }

        $rows = [];
        foreach ($convocatorias as $c) {
            $estado = is_array($c['estado'] ?? null) ? ($c['estado']['codigo'] ?? 'N/A') : ($c['estado'] ?? 'N/A');
            $comunas = is_array($c['comunas'] ?? null) ? implode(', ', array_column($c['comunas'], 'nombre')) : 'N/A';
            $ganador = !empty($c['resultado']['id_postulacion']) ? '#' . $c['resultado']['id_postulacion'] : 'Pendiente';

            $rows[] = [
                $c['id'] ?? 'N/A',
                $c['nombre'] ?? 'Sin nombre',
                $estado,
                $c['fecha_apertura'] ?? 'N/A',
                $c['fecha_cierre'] ?? 'N/A',
                $comunas,
                $c['total_viables'] ?? 0,
                $ganador,
            ];
        }

        $this->table(
            ['ID', 'Nombre', 'Estado', 'Apertura', 'Cierre', 'Comunas', 'Viables', 'Ganador'],
            $rows
        );

        $this->info("Comandos disponibles:");
        $this->line("  php artisan pp:sincronizar --id=<ID> --solo-temp");
        $this->line("  php artisan pp:sincronizar --id=<ID> --evento-vigencia=<EVENTO_ID>");
        $this->line("  php artisan pp:sincronizar --enviar-ganador=<ID_CONV> --postulacion=<ID_POST>");

        return 0;
    }
}
