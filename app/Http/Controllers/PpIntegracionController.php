<?php

namespace App\Http\Controllers;

use App\Jobs\EnviarResultadosPpJob;
use App\Models\Eventos;
use App\Models\ParametrosDetalle;
use App\Models\PpHomologacionComuna;
use App\Models\PpIntegracionLog;
use App\Models\PpProyectoTemp;
use App\Models\Proyectos;
use App\Services\GreenPpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class PpIntegracionController extends Controller
{
    protected GreenPpService $greenService;

    public function __construct(GreenPpService $greenService)
    {
        $this->greenService = $greenService;
    }

    /**
     * Garantiza que acciones exclusivas de pruebas (simulador de votos, PUT de pruebas)
     * solo puedan ejecutarse cuando APP_PRUEBAS=true en el archivo .env.
     */
    protected function asegurarModoPruebas(): void
    {
        if (!config('app.pruebas', false)) {
            abort(403, 'Esta acción de integración/pruebas solo está disponible cuando APP_PRUEBAS=true en el archivo .env.');
        }
    }

    /**
     * Panel de control de la integración con Presupuesto Participativo (Voto Electrónico)
     */
    public function index(Request $request)
    {
        // 1. Consultar convocatorias votables desde API Voto Electrónico (GET /api/v1/pp/votacion/convocatorias)
        $resultadoConvocatorias = $this->greenService->listarConvocatoriasVotables();
        $convocatorias = $resultadoConvocatorias['ok'] ? $resultadoConvocatorias['data'] : [];

        // Enriquecer cada convocatoria con el conteo local en tabla temporal y vigencia detectada
        $hasTempTable = Schema::hasTable('pp_proyectos_temp');
        $conteoTempPorConv = $hasTempTable
            ? PpProyectoTemp::selectRaw('id_convocatoria_green, COUNT(*) as total_temp, SUM(CASE WHEN estado_sync = "SINCRONIZADO" THEN 1 ELSE 0 END) as total_sync')
                ->groupBy('id_convocatoria_green')
                ->get()
                ->keyBy('id_convocatoria_green')
            : collect();

        foreach ($convocatorias as &$conv) {
            $cid = $conv['id'] ?? null;
            $stats = $cid ? $conteoTempPorConv->get($cid) : null;
            $conv['vigencia_detectada'] = $this->greenService->detectarVigencia($conv);
            $conv['local_temp_count'] = (int)($stats->total_temp ?? 0);
            $conv['local_sync_count'] = (int)($stats->total_sync ?? 0);
        }
        unset($conv);

        // 2. Bandeja temporal de proyectos PP (pp_proyectos_temp)
        $proyectosTemp = $hasTempTable
            ? PpProyectoTemp::with(['comunaVota:id,detalle', 'eventoVigencia:id,nombre,estado', 'proyectoLocal:id,detalle,numero_tarjeton,estado_green'])
                ->where('estado_sync', '!=', 'DESCARTADO')
                ->orderByRaw("CASE WHEN estado_sync = 'PENDIENTE' THEN 0 ELSE 1 END")
                ->orderBy('id_convocatoria_green', 'desc')
                ->orderBy('id_postulacion_green', 'asc')
                ->get()
            : collect();

        // 3. Proyectos sincronizados en la BD definitiva (`proyectos`)
        $syncRelations = [
            'parametroDetalle:id,detalle',
            'tipo_proyecto:id,nombre',
            'hash_proyectos.evento:id,nombre,estado',
        ];
        if ($hasTempTable && method_exists(Proyectos::class, 'ppTemp')) {
            $syncRelations[] = 'ppTemp:id,id_postulacion_green,es_ganadora_green,ganador_registrado_en,request_id_envio,convocatoria_estado';
        }
        $proyectosSincronizados = Proyectos::whereNotNull('id_postulacion_green')
            ->with($syncRelations)
            ->orderBy('id', 'desc')
            ->paginate(15, ['*'], 'page_proyectos');

        // 4. Escrutinio consolidado (votos virtuales + físicos) por convocatoria para envío de ganador único
        $escrutinioConvocatorias = $this->greenService->calcularEscrutinioPorConvocatoria();

        // Enriquecer escrutinio con estado en vivo de GREEN si la conexión estuvo activa
        $convocatoriasLiveById = collect($convocatorias)->keyBy('id');
        foreach ($escrutinioConvocatorias as &$esc) {
            $live = $convocatoriasLiveById->get($esc['id_convocatoria_green']);
            if ($live) {
                $esc['convocatoria_estado'] = is_array($live['estado'] ?? null)
                    ? ($live['estado']['codigo'] ?? $esc['convocatoria_estado'])
                    : ($live['estado'] ?? $esc['convocatoria_estado']);
                $esc['convocatoria_nombre'] = $live['nombre'] ?? $esc['convocatoria_nombre'];
                if (!empty($live['resultado'])) {
                    $esc['resultado_live_green'] = $live['resultado'];
                }
            }
        }
        unset($esc);

        // 5. Logs de auditoría
        $logs = PpIntegracionLog::with(['evento:id,nombre', 'proyecto:id,detalle'])
            ->orderBy('id', 'desc')
            ->paginate(20, ['*'], 'page_logs');

        // 6. Homologaciones territoriales y catálogo local de comunas (com01)
        $homologaciones = PpHomologacionComuna::with('comunaVota:id,detalle')
            ->orderBy('green_comuna_id', 'asc')
            ->get();

        $comunasVota = ParametrosDetalle::where('codParametro', 'com01')
            ->orderBy('detalle', 'asc')
            ->get(['id', 'detalle', 'estado']);

        // 7. Eventos hijos (Vigencias de Presupuesto Participativo) disponibles
        $eventosVigencia = Eventos::where(function ($q) {
                $q->whereNull('evento_padre')->orWhere('evento_padre', 0);
            })
            ->where(function ($q) {
                $q->where('nombre', 'like', '%Presupuesto%')
                    ->orWhere('tipos', 'like', '%Proyecto%');
            })
            ->orderBy('id', 'desc')
            ->get(['id', 'nombre', 'estado', 'fecha_inicio', 'fecha_fin']);

        return Inertia::render('IntegracionPP/Index', [
            'app_pruebas' => (bool) config('app.pruebas', false),
            'ultimo_put' => $this->greenService->obtenerUltimoResultadoPut(),
            'conexion_ok' => $resultadoConvocatorias['ok'],
            'conexion_error' => $resultadoConvocatorias['error'] ?? null,
            'conexion_endpoint' => $resultadoConvocatorias['endpoint'] ?? ($this->greenService->getBaseUrl() . '/votacion/convocatorias'),
            'conexion_status' => $resultadoConvocatorias['http_status'] ?? null,
            'convocatorias' => $convocatorias,
            'proyectos_temp' => $proyectosTemp,
            'proyectos_sincronizados' => $proyectosSincronizados,
            'escrutinio_convocatorias' => $escrutinioConvocatorias,
            'logs' => $logs,
            'homologaciones' => $homologaciones,
            'comunas_vota' => $comunasVota,
            'eventos_padre' => $eventosVigencia,
            'config' => [
                'base_url' => $this->greenService->getBaseUrl(),
                'token_resumen' => substr(config('services.green_pp.token'), 0, 10) . '...',
            ],
        ]);
    }

    /**
     * Paso A: Importa las postulaciones VIABLES de una convocatoria a la tabla temporal `pp_proyectos_temp`.
     * Si el admin marca `auto_sincronizar` y la convocatoria trae vigencia (o selecciona una), ejecuta además Paso 1 + Paso 2.
     */
    public function importarTemp(Request $request)
    {
        $request->validate([
            'id_convocatoria' => 'required|integer',
            'auto_sincronizar' => 'nullable|boolean',
            'id_evento_vigencia' => 'nullable|integer',
        ]);

        $idConvocatoria = (int)$request->id_convocatoria;
        $autoSync = (bool)$request->boolean('auto_sincronizar', false);
        $idEvento = $request->id_evento_vigencia ? (int)$request->id_evento_vigencia : null;

        if ($autoSync) {
            $res = $this->greenService->sincronizarConvocatoria($idConvocatoria, $idEvento, false);
        } else {
            $res = $this->greenService->importarConvocatoriaATemp($idConvocatoria);
        }

        if (!$res['ok']) {
            return redirect()->back()->withErrors(['error' => 'Error importando desde GREEN: ' . ($res['error'] ?? 'Error desconocido')]);
        }

        if ($autoSync && ($res['modo'] ?? '') === 'SINCRONIZADO_COMPLETO') {
            $msgVig = !empty($res['vigencia_creada']) ? "Vigencia '{$res['evento_vigencia_nombre']}' creada automáticamente. " : "Vigencia '{$res['evento_vigencia_nombre']}'. ";
            return redirect()->back()->with('success', "Convocatoria #{$idConvocatoria} importada y sincronizada. {$msgVig}{$res['proyectos_creados']} proyectos creados, {$res['proyectos_actualizados']} actualizados.");
        }

        $vigMsg = !empty($res['vigencia_detectada'])
            ? "Vigencia detectada: {$res['vigencia_detectada']}."
            : "No se recibió vigencia explícita; revise los proyectos en la Bandeja Temporal y asígnelos a una vigencia.";

        return redirect()->back()->with(
            'success',
            "Convocatoria #{$idConvocatoria} importada a Bandeja Temporal: {$res['total_viables']} postulaciones viables ({$res['creados_temp']} nuevas, {$res['actualizados_temp']} actualizadas). {$vigMsg}"
        );
    }

    /**
     * Alias compatible con la ruta anterior `/pp-integracion/sincronizar`
     */
    public function sincronizar(Request $request)
    {
        $request->merge([
            'id_evento_vigencia' => $request->input('id_evento_vigencia', $request->input('id_evento_padre')),
            'auto_sincronizar' => $request->input('auto_sincronizar', false),
        ]);
        return $this->importarTemp($request);
    }

    /**
     * Permite editar nombre, descripción, comuna homologada o número de tarjetón de un proyecto en la tabla temporal.
     * Fundamental mientras GREEN devuelva `nombre_proyecto: null` y `descripcion_proyecto: null`.
     */
    public function actualizarTemp(Request $request, $id)
    {
        $temp = PpProyectoTemp::findOrFail($id);

        $validated = $request->validate([
            'nombre_proyecto' => 'required|string|max:490',
            'descripcion_proyecto' => 'nullable|string|max:1500',
            'vota_comuna_id' => 'nullable|integer|exists:parametros_detalle,id',
            'numero_tarjeton' => 'nullable|integer|min:1|max:999',
        ]);

        $temp->nombre_proyecto = $validated['nombre_proyecto'];
        $temp->descripcion_proyecto = $validated['descripcion_proyecto'] ?? $temp->descripcion_proyecto;
        $temp->vota_comuna_id = $validated['vota_comuna_id'] ?? $temp->vota_comuna_id;
        $temp->numero_tarjeton = $validated['numero_tarjeton'] ?? $temp->numero_tarjeton;
        $temp->save();

        // Si ya estaba sincronizado, reflejar inmediatamente los ajustes en la tabla definitiva `proyectos`
        if ($temp->id_proyecto_local) {
            $proyecto = Proyectos::find($temp->id_proyecto_local);
            if ($proyecto) {
                $proyecto->detalle = $temp->nombre_proyecto;
                $proyecto->descripcion = $temp->descripcion_proyecto;
                if ($temp->vota_comuna_id) {
                    $proyecto->subtipo = $temp->vota_comuna_id;
                }
                if ($temp->numero_tarjeton) {
                    $proyecto->numero_tarjeton = $temp->numero_tarjeton;
                }
                $proyecto->save();
            }
        }

        return redirect()->back()->with('success', "Postulación temporal #{$temp->id_postulacion_green} actualizada correctamente.");
    }

    /**
     * Descarta un registro temporal pendiente (no elimina proyectos ya votados/sincronizados)
     */
    public function descartarTemp(Request $request, $id)
    {
        $temp = PpProyectoTemp::findOrFail($id);
        if ($temp->estado_sync === 'SINCRONIZADO') {
            return redirect()->back()->withErrors(['error' => 'No se puede descartar un proyecto que ya fue sincronizado a una vigencia.']);
        }

        $temp->estado_sync = 'DESCARTADO';
        $temp->save();

        return redirect()->back()->with('success', "Postulación temporal #{$temp->id_postulacion_green} descartada de la bandeja.");
    }

    /**
     * Paso 1 Independiente: Crea una nueva Vigencia (Evento Hijo vinculado al Evento Padre "Presupuesto Participativo")
     */
    public function crearVigencia(Request $request)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:200',
            'descripcion' => 'nullable|string|max:500',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date',
            'estado' => 'nullable|string|in:Activo,Pendiente,Inactivo',
        ]);

        $res = $this->greenService->crearOResolverVigencia(
            $validated['nombre'],
            $validated['descripcion'] ?? null,
            $validated['fecha_inicio'] ?? null,
            $validated['fecha_fin'] ?? null,
            $validated['estado'] ?? 'Activo'
        );

        $ev = $res['evento_vigencia'];
        $msg = $res['creado']
            ? "Vigencia (Evento Hijo) '{$ev->nombre}' [ID #{$ev->id}] creada y vinculada al Evento Padre '{$res['evento_padre']->nombre}'."
            : "La vigencia '{$ev->nombre}' [ID #{$ev->id}] ya existía y fue vinculada al Evento Padre.";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Paso 2: Sincroniza los proyectos seleccionados de `pp_proyectos_temp` hacia `proyectos` y `hash_proyectos`
     * en la vigencia elegida (o creando la nueva vigencia primero).
     */
    public function sincronizarTemp(Request $request)
    {
        $validated = $request->validate([
            'temp_ids' => 'required|array|min:1',
            'temp_ids.*' => 'integer|exists:pp_proyectos_temp,id',
            'modo_vigencia' => 'required|string|in:existente,nueva,auto',
            'id_evento_vigencia' => 'nullable|integer|exists:eventos,id',
            'nueva_vigencia_nombre' => 'nullable|string|max:200',
            'nueva_vigencia_descripcion' => 'nullable|string|max:500',
            'nueva_vigencia_fecha_inicio' => 'nullable|date',
            'nueva_vigencia_fecha_fin' => 'nullable|date',
        ]);

        $idEvento = null;
        $datosNuevaVigencia = null;

        if ($validated['modo_vigencia'] === 'existente') {
            if (empty($validated['id_evento_vigencia'])) {
                return redirect()->back()->withErrors(['error' => 'Debe seleccionar una vigencia / evento existente.']);
            }
            $idEvento = (int)$validated['id_evento_vigencia'];
        } elseif ($validated['modo_vigencia'] === 'nueva') {
            if (empty($validated['nueva_vigencia_nombre'])) {
                return redirect()->back()->withErrors(['error' => 'Debe indicar el nombre de la nueva vigencia a crear.']);
            }
            $datosNuevaVigencia = [
                'nombre' => $validated['nueva_vigencia_nombre'],
                'descripcion' => $validated['nueva_vigencia_descripcion'] ?? null,
                'fecha_inicio' => $validated['nueva_vigencia_fecha_inicio'] ?? null,
                'fecha_fin' => $validated['nueva_vigencia_fecha_fin'] ?? null,
            ];
        }

        $res = $this->greenService->sincronizarTempAVigencia(
            $validated['temp_ids'],
            $idEvento,
            $datosNuevaVigencia
        );

        if (!$res['ok']) {
            return redirect()->back()->withErrors(['error' => $res['error'] ?? 'Error al sincronizar proyectos a la vigencia.']);
        }

        $msg = "Sincronización completada hacia '{$res['evento_vigencia_nombre']}' (ID #{$res['evento_vigencia_id']}): "
            . "{$res['proyectos_creados']} proyectos creados, {$res['proyectos_actualizados']} actualizados.";

        if (!empty($res['vigencia_creada'])) {
            $msg = "Paso 1: Vigencia creada. Paso 2: " . $msg;
        }

        if (!empty($res['omitidos_sin_comuna'])) {
            $omitidosStr = implode(', #', $res['omitidos_sin_comuna']);
            $msg .= " Advertencia: las postulaciones #{$omitidosStr} se omitieron por no tener comuna homologada en VOTA YA.";
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Permite homologar manualmente una comuna de GREEN hacia parametros_detalle (com01)
     */
    public function actualizarHomologacion(Request $request, $id)
    {
        $homologacion = PpHomologacionComuna::findOrFail($id);

        $validated = $request->validate([
            'vota_comuna_id' => 'required|integer|exists:parametros_detalle,id',
        ]);

        $comunaVota = ParametrosDetalle::findOrFail($validated['vota_comuna_id']);

        $homologacion->vota_comuna_id = $comunaVota->id;
        $homologacion->vota_nombre = $comunaVota->detalle;
        $homologacion->homologado_manual = true;
        $homologacion->save();

        // Actualizar automáticamente los proyectos temporales pendientes con esta comuna de GREEN
        if (Schema::hasTable('pp_proyectos_temp')) {
            PpProyectoTemp::where('green_comuna_id', $homologacion->green_comuna_id)
                ->whereNull('vota_comuna_id')
                ->update(['vota_comuna_id' => $comunaVota->id]);
        }

        return redirect()->back()->with('success', "Comuna GREEN #{$homologacion->green_comuna_id} ({$homologacion->green_nombre}) homologada a '{$comunaVota->detalle}'.");
    }

    /**
     * Simula votos de prueba (solo visible y ejecutable si APP_PRUEBAS=true)
     */
    public function simularVotos(Request $request)
    {
        $this->asegurarModoPruebas();

        $validated = $request->validate([
            'id_proyecto' => 'required|integer|exists:proyectos,id',
            'cantidad' => 'required|integer|min:1|max:500',
            'id_evento' => 'nullable|integer',
        ]);

        $res = $this->greenService->simularVotosProyecto(
            (int) $validated['id_proyecto'],
            (int) $validated['cantidad'],
            !empty($validated['id_evento']) ? (int) $validated['id_evento'] : null
        );

        if (!$res['ok']) {
            return redirect()->back()->withErrors(['error' => $res['error'] ?? 'No se pudieron simular los votos.']);
        }

        return redirect()->back()->with(
            'success',
            "Simulación ejecutada: +{$res['cantidad_agregada']} voto(s) de prueba agregados al proyecto '{$res['proyecto_nombre']}' (Postulación #{$res['id_postulacion_green']})."
        );
    }

    /**
     * Limpia votos simulados de pruebas (solo si APP_PRUEBAS=true)
     */
    public function limpiarVotosSimulados(Request $request)
    {
        $this->asegurarModoPruebas();

        $validated = $request->validate([
            'id_convocatoria' => 'nullable|integer',
            'id_proyecto' => 'nullable|integer',
        ]);

        $eliminados = $this->greenService->limpiarVotosSimulados(
            !empty($validated['id_convocatoria']) ? (int) $validated['id_convocatoria'] : null,
            !empty($validated['id_proyecto']) ? (int) $validated['id_proyecto'] : null
        );

        return redirect()->back()->with('success', "Limpieza completada: se eliminaron {$eliminados} voto(s) simulados de prueba.");
    }

    /**
     * Paso Final: Registra el proyecto ganador único de una convocatoria en GREEN / Gobtech.
     * Endpoint oficial: PUT /api/v1/pp/votacion/convocatorias/{id}/resultado { "id_postulacion": int }
     * Protegido por APP_PRUEBAS=true para evitar disparos en producción mientras esté en fase de pruebas.
     */
    public function enviarResultados(Request $request)
    {
        $this->asegurarModoPruebas();

        $validated = $request->validate([
            'id_convocatoria' => 'required|integer',
            'id_postulacion' => 'nullable|integer',
            'id_evento' => 'nullable|integer',
            'en_cola' => 'nullable|boolean',
        ]);

        $idConvocatoria = (int)$validated['id_convocatoria'];
        $idEvento = !empty($validated['id_evento']) ? (int)$validated['id_evento'] : null;
        $idPostulacion = !empty($validated['id_postulacion']) ? (int)$validated['id_postulacion'] : null;
        $enCola = (bool)$request->boolean('en_cola', false);

        // Si no se especificó id_postulacion explícito, calcular automáticamente el ganador #1 del escrutinio
        if (!$idPostulacion) {
            $escrutinios = $this->greenService->calcularEscrutinioPorConvocatoria($idEvento);
            $conv = collect($escrutinios)->firstWhere('id_convocatoria_green', $idConvocatoria);

            if (!$conv || empty($conv['ganador_sugerido'])) {
                return redirect()->back()->withErrors(['error' => "No se registran votos para los proyectos de la convocatoria #{$idConvocatoria} o no hay proyectos sincronizados con ID de GREEN."]);
            }

            if (!empty($conv['hay_empate_primer_lugar'])) {
                return redirect()->back()->withErrors(['error' => "Existe un empate en el primer lugar de la convocatoria #{$idConvocatoria}. Seleccione manualmente el proyecto ganador definitivo antes de enviarlo a GREEN."]);
            }

            $idPostulacion = (int)$conv['ganador_sugerido']['id_postulacion_green'];
            $idEvento = $idEvento ?: ($conv['id_evento_vigencia'] ?? null);
        }

        $requestId = sprintf('VOTAYA-EV%d-CONV%d-POST%d', $idEvento ?? 0, $idConvocatoria, $idPostulacion);

        if ($enCola) {
            EnviarResultadosPpJob::dispatch($idConvocatoria, $idPostulacion, $idEvento, $requestId);
            return redirect()->back()->with('success', "Envío PUT del ganador (Postulación #{$idPostulacion} - Convocatoria #{$idConvocatoria}) encolado con X-Request-Id {$requestId}.");
        }

        // Envío inmediato con feedback directo de HTTP 201 / 200 / 409 / 422
        $res = $this->greenService->registrarGanadorConvocatoria($idConvocatoria, $idPostulacion, $idEvento, $requestId);

        $verificacionFlash = [
            'ok' => $res['ok'],
            'http_status' => $res['status'] ?? 0,
            'endpoint' => $res['endpoint'] ?? null,
            'request_id' => $res['request_id'] ?? $requestId,
            'id_convocatoria' => $idConvocatoria,
            'id_postulacion' => $idPostulacion,
            'codigo' => $res['codigo'] ?? null,
            'data' => $res['data'] ?? null,
            'resultado_vigente' => $res['resultado_vigente'] ?? null,
            'respuesta' => $res['respuesta'] ?? null,
            'error' => $res['error'] ?? null,
        ];

        if ($res['ok']) {
            $notaIdem = ($res['status'] === 200) ? ' (confirmación idempotente: ya estaba registrado)' : ' (registrado por primera vez en Gobtech)';
            return redirect()->back()
                ->with('put_verificacion', $verificacionFlash)
                ->with(
                    'success',
                    "¡PUT exitoso! Ganador enviado y estado actualizado: Convocatoria #{$idConvocatoria} -> Postulación #{$idPostulacion} [HTTP {$res['status']}]{$notaIdem}."
                );
        }

        // Si falló por red/5xx/429, encolar automáticamente reintentos en segundo plano
        if (!empty($res['retryable'])) {
            EnviarResultadosPpJob::dispatch($idConvocatoria, $idPostulacion, $idEvento, $requestId, $res['log_id'] ?? null)
                ->delay(now()->addMinute());
            return redirect()->back()
                ->with('put_verificacion', $verificacionFlash)
                ->withErrors([
                    'error' => "Error transitorio enviando ganador ({$res['error']}). Se programó reintento automático en cola (Log #{$res['log_id']}).",
                ]);
        }

        return redirect()->back()
            ->with('put_verificacion', $verificacionFlash)
            ->withErrors([
                'error' => "GREEN rechazó el registro del ganador [HTTP {$res['status']}]: {$res['error']}",
            ]);
    }

    /**
     * Reintenta un despacho PUT de resultado que haya fallado (idempotente con mismo X-Request-Id)
     */
    public function reintentar(Request $request, $idLog)
    {
        $this->asegurarModoPruebas();

        $log = PpIntegracionLog::findOrFail($idLog);

        if ($log->tipo !== 'OUTBOUND_RESULTADOS') {
            return redirect()->back()->withErrors(['error' => 'Solo se pueden reintentar despachos salientes de resultados.']);
        }

        $payload = $log->payload_enviado ?? [];
        $idConvocatoria = $log->id_convocatoria_green ?? ($payload['id_convocatoria'] ?? null);
        $idPostulacion = $log->id_postulacion_green
            ?? ($payload['id_postulacion'] ?? ($payload['ganadores'][0]['id_postulacion'] ?? null));

        if (!$idConvocatoria || !$idPostulacion) {
            return redirect()->back()->withErrors(['error' => 'El log no contiene id_convocatoria e id_postulacion para reintentar.']);
        }

        $res = $this->greenService->registrarGanadorConvocatoria(
            (int)$idConvocatoria,
            (int)$idPostulacion,
            $log->id_evento_vota,
            $log->request_id
        );

        $verificacionFlash = [
            'ok' => $res['ok'],
            'http_status' => $res['status'] ?? 0,
            'endpoint' => $res['endpoint'] ?? null,
            'request_id' => $res['request_id'] ?? $log->request_id,
            'id_convocatoria' => (int)$idConvocatoria,
            'id_postulacion' => (int)$idPostulacion,
            'codigo' => $res['codigo'] ?? null,
            'data' => $res['data'] ?? null,
            'resultado_vigente' => $res['resultado_vigente'] ?? null,
            'respuesta' => $res['respuesta'] ?? null,
            'error' => $res['error'] ?? null,
        ];

        if ($res['ok']) {
            $log->estado = 'EXITOSO';
            $log->ultimo_error = null;
            $log->save();
            return redirect()->back()
                ->with('put_verificacion', $verificacionFlash)
                ->with('success', "Reintento PUT exitoso [HTTP {$res['status']}] para Convocatoria #{$idConvocatoria} / Postulación #{$idPostulacion}.");
        }

        return redirect()->back()
            ->with('put_verificacion', $verificacionFlash)
            ->withErrors(['error' => "Reintento fallido [HTTP {$res['status']}]: {$res['error']}"]);
    }

    /**
     * Endpoint Webhook para recibir notificaciones automáticas de GREEN (Producción)
     * POST /api/integracion/green-pp/webhook
     */
    public function webhook(Request $request)
    {
        $secretEsperado = config('services.green_pp.webhook_secret');
        $signatureRecibida = $request->header('X-Hub-Signature-256') ?? $request->header('X-Webhook-Secret') ?? $request->bearerToken();

        if ($secretEsperado && $signatureRecibida !== $secretEsperado) {
            Log::warning('Webhook GREEN PP: intento de acceso no autorizado', ['ip' => $request->ip()]);
            return response()->json(['message' => 'No autorizado'], 401);
        }

        $evento = $request->input('evento') ?? $request->input('event');
        $idConvocatoria = $request->input('id_convocatoria') ?? $request->input('convocatoria_id');

        Log::info('Webhook GREEN PP recibido', ['evento' => $evento, 'id_convocatoria' => $idConvocatoria]);

        PpIntegracionLog::create([
            'tipo' => 'WEBHOOK',
            'id_convocatoria_green' => $idConvocatoria,
            'endpoint' => '/api/integracion/green-pp/webhook',
            'metodo' => 'POST',
            'payload_enviado' => $request->all(),
            'respuesta_recibida' => json_encode(['recibido' => true]),
            'http_status' => 200,
            'estado' => 'EXITOSO',
        ]);

        $resImport = null;
        if ($idConvocatoria) {
            // Por seguridad, importar a la bandeja temporal para revisión/sincronización
            $resImport = $this->greenService->importarConvocatoriaATemp((int)$idConvocatoria);
        }

        return response()->json([
            'ok' => true,
            'mensaje' => 'Webhook procesado exitosamente',
            'convocatoria_id' => $idConvocatoria,
            'importacion_temp' => $resImport ? [
                'ok' => $resImport['ok'],
                'total_viables' => $resImport['total_viables'] ?? 0,
                'vigencia_detectada' => $resImport['vigencia_detectada'] ?? null,
            ] : null,
        ], 200);
    }
}
