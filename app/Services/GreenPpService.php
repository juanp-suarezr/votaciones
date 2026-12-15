<?php

namespace App\Services;

use App\Models\Acta_escrutino;
use App\Models\Eventos;
use App\Models\Hash_eventos_hijos;
use App\Models\Hash_proyectos;
use App\Models\Informacion_votantes;
use App\Models\ParametrosDetalle;
use App\Models\PpHomologacionComuna;
use App\Models\PpIntegracionLog;
use App\Models\PpProyectoTemp;
use App\Models\Proyectos;
use App\Models\Tipo_proyectos;
use App\Models\Votos;
use App\Models\Votos_fisicos;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class GreenPpService
{
    public const TIPOS_EVENTO_PP_DEFAULT = [
        'Votante',
        'Proyecto',
        'Presupuesto Participativo',
        'withBanner',
    ];

    protected string $baseUrl;
    protected string $token;
    protected int $timeout;

    public function __construct()
    {
        $rawUrl = rtrim(config('services.green_pp.base_url', 'http://localhost/api/v1/pp'), '/');

        // Normalizar para asegurar que incluya el prefijo /api/v1/pp (y quitar /votacion si alguien lo puso en .env)
        $rawUrl = preg_replace('#/votacion$#', '', $rawUrl);
        if (!str_ends_with($rawUrl, '/api/v1/pp') && !str_contains($rawUrl, '/api/v1/pp')) {
            $rawUrl .= '/api/v1/pp';
        }

        $this->baseUrl = $rawUrl;
        $this->token = config('services.green_pp.token', '1|hrpLFod7R2ppecAdGgN9d1LntnAn9PMDjRycMR2353377cdd');
        $this->timeout = (int)config('services.green_pp.timeout', 15);
    }

    /**
     * Cliente HTTP base configurado con Bearer Token y cabeceras JSON
     */
    protected function client(array $extraHeaders = [])
    {
        $http = Http::withToken($this->token)
            ->timeout($this->timeout)
            ->acceptJson();

        if (!empty($extraHeaders)) {
            $http = $http->withHeaders($extraHeaders);
        }

        return $http;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    // =========================================================================
    // SECCIÓN 1: API OFICIAL DE VOTO ELECTRÓNICO (/api/v1/pp/votacion/*)
    // =========================================================================

    /**
     * 1.1. Consulta las convocatorias votables (modalidad PROYECTOS, no BORRADOR ni eliminadas)
     * GET /api/v1/pp/votacion/convocatorias
     * Requiere capacidad: pp:votacion:read
     */
    public function listarConvocatoriasVotables(): array
    {
        $endpoint = "{$this->baseUrl}/votacion/convocatorias";

        try {
            $response = $this->client()->get($endpoint);

            $this->registrarLog([
                'tipo' => 'INBOUND_SYNC',
                'endpoint' => $endpoint,
                'metodo' => 'GET',
                'respuesta_recibida' => $response->body(),
                'http_status' => $response->status(),
                'estado' => $response->successful() ? 'EXITOSO' : 'FALLIDO',
                'ultimo_error' => $response->successful() ? null : ($response->json('message') ?? 'Error consultando convocatorias votables'),
            ]);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'data' => $response->json('data', []),
                ];
            }

            $remoteMsg = $response->json('message') ?? $response->body();
            return [
                'ok' => false,
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'error' => "[HTTP {$response->status()}] Respuesta del servidor remoto ({$endpoint}): {$remoteMsg}",
                'data' => [],
            ];
        } catch (\Throwable $th) {
            $this->registrarLog([
                'tipo' => 'INBOUND_SYNC',
                'endpoint' => $endpoint,
                'metodo' => 'GET',
                'http_status' => 0,
                'estado' => 'FALLIDO',
                'ultimo_error' => $th->getMessage(),
            ]);

            Log::error("GreenPpService: error conectando con {$endpoint}", ['error' => $th->getMessage()]);

            return [
                'ok' => false,
                'endpoint' => $endpoint,
                'http_status' => 0,
                'error' => "Fallo de conexión hacia {$endpoint}: " . $th->getMessage(),
                'data' => [],
            ];
        }
    }

    /**
     * Alias compatible hacia atrás: apunta al endpoint de convocatorias votables
     */
    public function listarConvocatorias(array $filtros = []): array
    {
        return $this->listarConvocatoriasVotables();
    }

    /**
     * 1.2. Consulta la convocatoria y sus postulaciones VIABLES (listas para tarjetón)
     * GET /api/v1/pp/votacion/convocatorias/{id}/postulaciones
     * Requiere capacidad: pp:votacion:read
     */
    public function obtenerPostulacionesViables(int $idConvocatoria): array
    {
        $endpoint = "{$this->baseUrl}/votacion/convocatorias/{$idConvocatoria}/postulaciones";

        try {
            $response = $this->client()->get($endpoint);

            $this->registrarLog([
                'tipo' => 'INBOUND_SYNC',
                'id_convocatoria_green' => $idConvocatoria,
                'endpoint' => $endpoint,
                'metodo' => 'GET',
                'respuesta_recibida' => $response->body(),
                'http_status' => $response->status(),
                'estado' => $response->successful() ? 'EXITOSO' : 'FALLIDO',
                'ultimo_error' => $response->successful() ? null : ($response->json('message') ?? 'Error obteniendo postulaciones viables'),
            ]);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'data' => $response->json('data', []),
                ];
            }

            $remoteMsg = $response->json('message') ?? $response->body();
            return [
                'ok' => false,
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'error' => "[HTTP {$response->status()}] Respuesta del servidor remoto ({$endpoint}): {$remoteMsg}",
                'data' => null,
            ];
        } catch (\Throwable $th) {
            $this->registrarLog([
                'tipo' => 'INBOUND_SYNC',
                'id_convocatoria_green' => $idConvocatoria,
                'endpoint' => $endpoint,
                'metodo' => 'GET',
                'http_status' => 0,
                'estado' => 'FALLIDO',
                'ultimo_error' => $th->getMessage(),
            ]);

            return [
                'ok' => false,
                'endpoint' => $endpoint,
                'http_status' => 0,
                'error' => "Fallo de conexión hacia {$endpoint}: " . $th->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Consulta genérica alternativa (API de lectura general GET /api/v1/pp/convocatorias/{id})
     */
    public function obtenerConvocatoria(int $idConvocatoria): array
    {
        return $this->obtenerPostulacionesViables($idConvocatoria);
    }

    // =========================================================================
    // SECCIÓN 2: TABLA TEMPORAL (STAGING) DE PROYECTOS PP (pp_proyectos_temp)
    // =========================================================================

    /**
     * 2.1. Importa una convocatoria y sus postulaciones VIABLES a la tabla temporal `pp_proyectos_temp`.
     * No modifica las tablas productivas (`proyectos` / `hash_proyectos`) hasta que el administrador
     * revise/complete los nombres (si vienen null en v1) y sincronice a la vigencia correspondiente.
     */
    public function importarConvocatoriaATemp(int $idConvocatoria): array
    {
        $res = $this->obtenerPostulacionesViables($idConvocatoria);

        if (!$res['ok'] || empty($res['data'])) {
            return [
                'ok' => false,
                'error' => $res['error'] ?? 'No se pudo obtener las postulaciones viables desde GREEN.',
            ];
        }

        $data = $res['data'];
        $comunasConvocatoria = $data['comunas'] ?? [];
        $postulaciones = $data['postulaciones'] ?? [];

        // Recolectar todas las comunas (de la convocatoria + las individuales de cada postulación) para homologarlas
        $todasComunasGreen = [];
        foreach ($comunasConvocatoria as $cg) {
            if (!empty($cg['id'])) {
                $todasComunasGreen[$cg['id']] = $cg;
            }
        }
        foreach ($postulaciones as $post) {
            if (!empty($post['comuna']['id'])) {
                $cid = $post['comuna']['id'];
                if (!isset($todasComunasGreen[$cid])) {
                    $todasComunasGreen[$cid] = [
                        'id' => $cid,
                        'nombre' => $post['comuna']['nombre'] ?? "Comuna {$cid}",
                        'tipo_comuna' => null,
                    ];
                }
            }
        }

        $comunasHomologadas = $this->homologarComunas(array_values($todasComunasGreen));

        // Detectar vigencia explícita (si viene campo 'vigencia' o un año 20XX en el nombre de la convocatoria)
        $vigenciaDetectada = $this->detectarVigencia($data);

        $convEstado = is_array($data['estado'] ?? null)
            ? ($data['estado']['codigo'] ?? null)
            : ($data['estado'] ?? null);

        $resultadoGreen = $data['resultado'] ?? null;

        $creadosTemp = 0;
        $actualizadosTemp = 0;
        $idsTemp = [];

        foreach ($postulaciones as $post) {
            $idPostulacion = $post['id'] ?? null;
            if (!$idPostulacion) {
                continue;
            }

            // Resolver comuna propia de la postulación, o fallback a la primera comuna de la convocatoria
            $greenComunaId = $post['comuna']['id'] ?? ($comunasConvocatoria[0]['id'] ?? null);
            $greenComunaNombre = $post['comuna']['nombre'] ?? ($comunasConvocatoria[0]['nombre'] ?? null);
            $votaComunaId = ($greenComunaId && isset($comunasHomologadas[$greenComunaId]))
                ? $comunasHomologadas[$greenComunaId]['vota_id']
                : null;

            $viabilidad = $post['viabilidad'] ?? [];
            $viabilidadFecha = !empty($viabilidad['fecha']) ? Carbon::parse($viabilidad['fecha']) : null;
            $esGanadora = (bool)($post['ganadora'] ?? false);

            $ganadorRegistradoEn = null;
            if ($esGanadora && !empty($resultadoGreen['registrado_en'])) {
                $ganadorRegistradoEn = Carbon::parse($resultadoGreen['registrado_en']);
            }

            $temp = PpProyectoTemp::where('id_postulacion_green', $idPostulacion)->first();
            $esNuevo = !$temp;

            if ($esNuevo) {
                $temp = new PpProyectoTemp();
                $temp->id_postulacion_green = $idPostulacion;
                $temp->estado_sync = 'PENDIENTE';
            }

            $temp->id_convocatoria_green = $idConvocatoria;
            $temp->convocatoria_nombre = $data['nombre'] ?? null;
            $temp->convocatoria_estado = $convEstado;
            $temp->convocatoria_fecha_publicacion = $data['fecha_publicacion'] ?? null;
            $temp->convocatoria_fecha_apertura = $data['fecha_apertura'] ?? null;
            $temp->convocatoria_fecha_cierre = $data['fecha_cierre'] ?? null;
            $temp->vigencia_detectada = $vigenciaDetectada;

            $temp->green_comuna_id = $greenComunaId;
            $temp->green_comuna_nombre = $greenComunaNombre;

            // Solo sobrescribir vota_comuna_id si no ha sido asignado aún
            if (!$temp->vota_comuna_id && $votaComunaId) {
                $temp->vota_comuna_id = $votaComunaId;
            }

            // Preservar ediciones manuales del admin si GREEN envía null en nombre/descripción
            if (!empty($post['nombre_proyecto'])) {
                $temp->nombre_proyecto = $post['nombre_proyecto'];
            } elseif ($esNuevo || empty($temp->nombre_proyecto)) {
                $comunaSufijo = $greenComunaNombre ? " ({$greenComunaNombre})" : '';
                $temp->nombre_proyecto = "Proyecto PP #{$idPostulacion}{$comunaSufijo}";
            }

            if (!empty($post['descripcion_proyecto'])) {
                $temp->descripcion_proyecto = $post['descripcion_proyecto'];
            } elseif ($esNuevo || empty($temp->descripcion_proyecto)) {
                $rondaTxt = isset($viabilidad['ronda']) ? " - Ronda Viabilidad #{$viabilidad['ronda']}" : '';
                $temp->descripcion_proyecto = "Postulación viable #{$idPostulacion} de la convocatoria " . ($data['nombre'] ?? "#{$idConvocatoria}") . "{$rondaTxt}.";
            }

            $temp->viabilidad_ronda = $viabilidad['ronda'] ?? null;
            $temp->viabilidad_fecha = $viabilidadFecha;
            $temp->viabilidad_documento_generado = (bool)($viabilidad['documento_generado'] ?? false);
            $temp->es_ganadora_green = $esGanadora;
            if ($ganadorRegistradoEn) {
                $temp->ganador_registrado_en = $ganadorRegistradoEn;
            }
            $temp->payload_raw = $post;
            $temp->save();

            // Si ya existía proyecto sincronizado localmente y GREEN ya lo marca ganador, reflejar estado_green
            if ($esGanadora && $temp->id_proyecto_local) {
                Proyectos::where('id', $temp->id_proyecto_local)->update(['estado_green' => 'GANADOR']);
            }

            $idsTemp[] = $temp->id;
            if ($esNuevo) {
                $creadosTemp++;
            } else {
                $actualizadosTemp++;
            }
        }

        return [
            'ok' => true,
            'convocatoria_id' => $idConvocatoria,
            'convocatoria_nombre' => $data['nombre'] ?? '',
            'convocatoria_estado' => $convEstado,
            'vigencia_detectada' => $vigenciaDetectada,
            'comunas_homologadas' => count($comunasHomologadas),
            'total_viables' => count($postulaciones),
            'creados_temp' => $creadosTemp,
            'actualizados_temp' => $actualizadosTemp,
            'ids_temp' => $idsTemp,
            'convocatoria_data' => $data,
        ];
    }

    // =========================================================================
    // SECCIÓN 3: CREACIÓN DE VIGENCIA (EVENTO HIJO) Y SINCRONIZACIÓN A EVENTO
    // =========================================================================

    /**
     * 3.1. Paso 1: Crea o resuelve el Evento Hijo correspondiente a una Vigencia
     * y lo vincula al Evento Padre institucional "Presupuesto Participativo" en `hash_eventos_hijos`.
     */
    public function crearOResolverVigencia(
        string $nombreVigencia,
        ?string $descripcion = null,
        ?string $fechaInicio = null,
        ?string $fechaFin = null,
        string $estado = 'Activo'
    ): array {
        $eventoPadre = $this->resolverEventoPadreInstitucional();
        $nombreLimpio = trim($nombreVigencia);

        $eventoHijo = Eventos::whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower($nombreLimpio, 'UTF-8')])
            ->where(function ($q) {
                $q->whereNull('evento_padre')->orWhere('evento_padre', 0);
            })
            ->first();

        $fueCreado = false;
        if (!$eventoHijo) {
            $inicio = $fechaInicio ? Carbon::parse($fechaInicio)->format('Y-m-d H:i:s') : Carbon::now()->format('Y-m-d H:i:s');
            $fin = $fechaFin ? Carbon::parse($fechaFin)->format('Y-m-d H:i:s') : Carbon::now()->addDays(30)->format('Y-m-d H:i:s');

            $eventoHijo = Eventos::create([
                'nombre' => $nombreLimpio,
                'descripcion' => $descripcion ?: "Votaciones de proyectos de {$nombreLimpio}.",
                'dependencias' => $eventoPadre->dependencias ?: 'Secretaría de Planeación - Presupuesto Participativo',
                'tipos' => implode('|', self::TIPOS_EVENTO_PP_DEFAULT),
                'evento_padre' => 0,
                'fecha_inicio' => $inicio,
                'fecha_fin' => $fin,
                'estado' => $estado,
            ]);
            $fueCreado = true;
        } else {
            $this->asegurarTiposEventoPp($eventoHijo);
        }

        Hash_eventos_hijos::firstOrCreate([
            'id_evento_padre' => $eventoPadre->id,
            'id_evento_hijo' => $eventoHijo->id,
        ]);

        return [
            'evento_padre' => $eventoPadre,
            'evento_vigencia' => $eventoHijo,
            'creado' => $fueCreado,
        ];
    }

    /**
     * 3.2. Paso 2: Sincroniza registros seleccionados de `pp_proyectos_temp` hacia las tablas productivas
     * (`proyectos` y `hash_proyectos`) vinculados a la Vigencia (Evento Hijo).
     *
     * Reglas de negocio:
     * - Si el admin elige crear nueva vigencia (o trae vigencia detectada y pide crearla),
     *   PRIMERO crea la vigencia (Evento Hijo) en `eventos` + `hash_eventos_hijos` y LUEGO asigna los proyectos.
     * - Si NO se recibe vigencia, usa la vigencia/evento existente elegida por el administrador.
     */
    public function sincronizarTempAVigencia(
        array $tempIds,
        ?int $idEventoVigencia = null,
        ?array $datosNuevaVigencia = null
    ): array {
        $registrosTemp = PpProyectoTemp::whereIn('id', $tempIds)
            ->orderBy('id_postulacion_green', 'asc')
            ->get();

        if ($registrosTemp->isEmpty()) {
            return [
                'ok' => false,
                'error' => 'No se encontraron proyectos temporales válidos para sincronizar.',
            ];
        }

        // PASO 1: Resolver o crear la Vigencia (Evento Hijo)
        $eventoVigencia = null;
        $vigenciaCreada = false;

        if ($idEventoVigencia) {
            $eventoVigencia = Eventos::find($idEventoVigencia);
            if (!$eventoVigencia) {
                return [
                    'ok' => false,
                    'error' => "El evento de vigencia #{$idEventoVigencia} no existe.",
                ];
            }
            // Asegurar vínculo con el Evento Padre y tipos estándar de PP
            $this->asegurarTiposEventoPp($eventoVigencia);
            $eventoPadre = $this->resolverEventoPadreInstitucional();
            Hash_eventos_hijos::firstOrCreate([
                'id_evento_padre' => $eventoPadre->id,
                'id_evento_hijo' => $eventoVigencia->id,
            ]);
        } elseif (!empty($datosNuevaVigencia['nombre'])) {
            $resVig = $this->crearOResolverVigencia(
                $datosNuevaVigencia['nombre'],
                $datosNuevaVigencia['descripcion'] ?? null,
                $datosNuevaVigencia['fecha_inicio'] ?? null,
                $datosNuevaVigencia['fecha_fin'] ?? null,
                $datosNuevaVigencia['estado'] ?? 'Activo'
            );
            $eventoVigencia = $resVig['evento_vigencia'];
            $vigenciaCreada = $resVig['creado'];
        } else {
            // Verificar si los registros temporales traen una vigencia_detectada
            $primeraVigencia = $registrosTemp->pluck('vigencia_detectada')->filter()->first();
            if (!$primeraVigencia) {
                return [
                    'ok' => false,
                    'error' => 'Los proyectos importados no traen vigencia explícita. Por favor seleccione una vigencia existente o cree una nueva vigencia antes de sincronizar.',
                ];
            }
            $primero = $registrosTemp->first();
            $resVig = $this->crearOResolverVigencia(
                "Presupuesto Participativo {$primeraVigencia}",
                "Votaciones de proyectos de Presupuesto Participativo - Vigencia {$primeraVigencia}.",
                $primero->convocatoria_fecha_apertura,
                $primero->convocatoria_fecha_cierre
            );
            $eventoVigencia = $resVig['evento_vigencia'];
            $vigenciaCreada = $resVig['creado'];
        }

        // PASO 2: Sincronizar cada registro temporal a `proyectos` y `hash_proyectos`
        $tipoProyecto = Tipo_proyectos::firstOrCreate(
            ['nombre' => 'Presupuesto Participativo'],
            ['nombre' => 'Presupuesto Participativo']
        );

        $creados = 0;
        $actualizados = 0;
        $omitidosSinComuna = [];

        DB::beginTransaction();
        try {
            foreach ($registrosTemp as $temp) {
                if (!$temp->vota_comuna_id) {
                    $omitidosSinComuna[] = $temp->id_postulacion_green;
                    continue;
                }

                $proyecto = Proyectos::where('id_postulacion_green', $temp->id_postulacion_green)->first();
                $esNuevo = !$proyecto;

                if ($esNuevo) {
                    $proyecto = new Proyectos();
                    $proyecto->id_postulacion_green = $temp->id_postulacion_green;
                }

                // Determinar número de tarjetón (editado, existente o consecutivo por vigencia+comuna)
                $numeroTarjeton = $temp->numero_tarjeton ?: ($proyecto->numero_tarjeton ?: null);
                if (!$numeroTarjeton) {
                    $maxTarjeton = Proyectos::where('subtipo', $temp->vota_comuna_id)
                        ->whereHas('hash_proyectos', function ($q) use ($eventoVigencia) {
                            $q->where('id_evento', $eventoVigencia->id);
                        })
                        ->max('numero_tarjeton');
                    $numeroTarjeton = ((int)$maxTarjeton) + 1;
                }

                $proyecto->id_convocatoria_green = $temp->id_convocatoria_green;
                $proyecto->detalle = Str::limit($temp->nombre_proyecto ?: "Proyecto PP #{$temp->id_postulacion_green}", 490);
                $proyecto->descripcion = Str::limit($temp->descripcion_proyecto ?: "Postulación viable #{$temp->id_postulacion_green}", 590);
                $proyecto->tipo = 'Proyecto';
                $proyecto->subtipo = $temp->vota_comuna_id;
                $proyecto->numero_tarjeton = $numeroTarjeton;
                $proyecto->id_tipo = $tipoProyecto->id;
                $proyecto->estado = 1;
                $proyecto->estado_green = $temp->es_ganadora_green ? 'GANADOR' : 'VIABLE';
                $proyecto->save();

                // Vincular en tabla puente hash_proyectos con el Evento Hijo (Vigencia)
                Hash_proyectos::firstOrCreate([
                    'id_proyecto' => $proyecto->id,
                    'id_evento' => $eventoVigencia->id,
                ]);

                // Actualizar trazabilidad en tabla temporal
                $temp->numero_tarjeton = $numeroTarjeton;
                $temp->estado_sync = 'SINCRONIZADO';
                $temp->id_proyecto_local = $proyecto->id;
                $temp->id_evento_vigencia = $eventoVigencia->id;
                $temp->sincronizado_at = Carbon::now();
                $temp->save();

                if ($esNuevo) {
                    $creados++;
                } else {
                    $actualizados++;
                }
            }

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            Log::error('GreenPpService: error sincronizando proyectos temporales a vigencia', ['error' => $th->getMessage()]);
            return [
                'ok' => false,
                'error' => 'Error guardando proyectos en base de datos: ' . $th->getMessage(),
            ];
        }

        $resumen = [
            'ok' => true,
            'evento_vigencia_id' => $eventoVigencia->id,
            'evento_vigencia_nombre' => $eventoVigencia->nombre,
            'vigencia_creada' => $vigenciaCreada,
            'proyectos_creados' => $creados,
            'proyectos_actualizados' => $actualizados,
            'omitidos_sin_comuna' => $omitidosSinComuna,
        ];

        $this->registrarLog([
            'tipo' => 'INBOUND_SYNC',
            'id_convocatoria_green' => $registrosTemp->first()->id_convocatoria_green,
            'id_evento_vota' => $eventoVigencia->id,
            'endpoint' => 'LOCAL_TEMP_TO_VIGENCIA',
            'metodo' => 'SYNC',
            'payload_enviado' => ['temp_ids' => $tempIds, 'id_evento_vigencia' => $eventoVigencia->id],
            'respuesta_recibida' => json_encode($resumen),
            'http_status' => 200,
            'estado' => 'EXITOSO',
        ]);

        return $resumen;
    }

    /**
     * Flujo directo (ej. Webhook o comando CLI): Importa a temporal y si hay vigencia detectada o seleccionada, sincroniza de una vez.
     */
    public function sincronizarConvocatoria(int $idConvocatoria, ?int $idEventoVigencia = null, bool $soloTemporal = false): array
    {
        $resTemp = $this->importarConvocatoriaATemp($idConvocatoria);
        if (!$resTemp['ok']) {
            return $resTemp;
        }

        if ($soloTemporal || empty($resTemp['ids_temp'])) {
            return array_merge($resTemp, [
                'modo' => 'SOLO_TEMPORAL',
                'proyectos_creados' => 0,
                'proyectos_actualizados' => 0,
            ]);
        }

        // Si no se especificó evento y NO se detectó vigencia, dejar en temporal para decisión del administrador
        if (!$idEventoVigencia && empty($resTemp['vigencia_detectada'])) {
            return array_merge($resTemp, [
                'modo' => 'PENDIENTE_VIGENCIA',
                'proyectos_creados' => 0,
                'proyectos_actualizados' => 0,
                'mensaje' => 'Postulaciones importadas a la bandeja temporal. No se detectó vigencia automática; asigne una vigencia manualmente desde el panel.',
            ]);
        }

        $resSync = $this->sincronizarTempAVigencia($resTemp['ids_temp'], $idEventoVigencia);
        if (!$resSync['ok']) {
            return array_merge($resTemp, $resSync);
        }

        return array_merge($resTemp, $resSync, ['modo' => 'SINCRONIZADO_COMPLETO']);
    }

    // =========================================================================
    // SECCIÓN 4: CÁLCULO DE ESCRUTINIO Y ENVÍO DE GANADOR (PUT OFICIAL)
    // =========================================================================

    /**
     * 4.0. Registra el cierre efectivo de un evento de Presupuesto Participativo tras la carga del
     * escrutinio físico (o cierre automático si ya tiene actas físicas) y programa el envío automático
     * de ganadores por Cron tras los días de espera configurados (por defecto 5 días).
     */
    public function registrarCierreYProgramarEnvio(
        Eventos $evento,
        ?Carbon $fechaReferencia = null,
        string $origen = 'ESCRUTINIO_FISICO'
    ): array {
        $ahora = $fechaReferencia ? $fechaReferencia->copy() : Carbon::now();
        $diasEspera = max(0, (int) config('services.green_pp.dias_espera_envio', 5));

        $tieneProyectosGreen = Proyectos::whereNotNull('id_postulacion_green')
            ->whereHas('hash_proyectos', function ($q) use ($evento) {
                $q->where('id_evento', $evento->id);
            })
            ->exists();

        $esEventoPp = $tieneProyectosGreen
            || Str::contains((string) $evento->tipos, 'Presupuesto Participativo');

        $fechaFinPasada = !empty($evento->fecha_fin)
            && Carbon::parse($evento->fecha_fin)->lte($ahora);

        $debeCerrar = $esEventoPp || $fechaFinPasada;
        $cerroAhora = false;

        if ($debeCerrar && $evento->estado !== 'Cerrado') {
            $evento->estado = 'Cerrado';
            $cerroAhora = true;
        }

        $programado = false;
        $hasCronCols = Schema::hasColumn('eventos', 'pp_envio_ganadores_at');

        if ($esEventoPp && $hasCronCols && $evento->pp_ganadores_enviados_at === null) {
            $evento->pp_cierre_escrutinio_at = $ahora;
            $evento->pp_envio_ganadores_at = $ahora->copy()->addDays($diasEspera);
            $programado = true;
        }

        if ($cerroAhora || $programado) {
            $evento->save();
        }

        if ($programado && $tieneProyectosGreen) {
            $this->registrarLog([
                'tipo' => 'CRON_PROGRAMACION',
                'id_evento_vota' => $evento->id,
                'endpoint' => 'cron:pp:enviar-ganadores-programados',
                'metodo' => 'SCHEDULE',
                'payload_enviado' => [
                    'origen' => $origen,
                    'evento_id' => $evento->id,
                    'evento_nombre' => $evento->nombre,
                    'dias_espera' => $diasEspera,
                    'cierre_escrutinio_at' => $evento->pp_cierre_escrutinio_at?->toIso8601String(),
                    'envio_ganadores_at' => $evento->pp_envio_ganadores_at?->toIso8601String(),
                ],
                'respuesta_recibida' => "Envío automático programado para {$evento->pp_envio_ganadores_at?->format('Y-m-d H:i:s')} (+{$diasEspera} días).",
                'http_status' => 200,
                'estado' => 'PENDIENTE',
                'proximo_reintento_at' => $evento->pp_envio_ganadores_at,
            ]);
        }

        return [
            'es_evento_pp' => $esEventoPp,
            'tiene_proyectos_green' => $tieneProyectosGreen,
            'evento_cerrado' => $evento->estado === 'Cerrado',
            'cerro_ahora' => $cerroAhora,
            'programado' => $programado,
            'dias_espera' => $diasEspera,
            'pp_cierre_escrutinio_at' => $hasCronCols ? $evento->pp_cierre_escrutinio_at?->toIso8601String() : null,
            'pp_envio_ganadores_at' => $hasCronCols ? $evento->pp_envio_ganadores_at?->toIso8601String() : null,
        ];
    }

    /**
     * 4.1. Calcula el escrutinio consolidado (votos virtuales + votos físicos) por convocatoria GREEN
     * para identificar el único proyecto ganador de cada convocatoria.
     *
     * @param int|null  $idEventoVigencia Filtra por una vigencia (evento hijo) específica.
     * @param bool|null $incluirSimulados Si es false, excluye votos SIMULACION_PP (usado siempre por el Cron productivo).
     */
    public function calcularEscrutinioPorConvocatoria(?int $idEventoVigencia = null, ?bool $incluirSimulados = null): array
    {
        $contarSimulados = $incluirSimulados ?? (bool) config('app.pruebas', false);
        $hasCronCols = Schema::hasColumn('eventos', 'pp_envio_ganadores_at');
        $diasEsperaConfig = max(0, (int) config('services.green_pp.dias_espera_envio', 5));

        $eventoSelect = $hasCronCols
            ? 'id,nombre,estado,fecha_fin,pp_cierre_escrutinio_at,pp_envio_ganadores_at,pp_ganadores_enviados_at'
            : 'id,nombre,estado,fecha_fin';

        $query = Proyectos::whereNotNull('id_postulacion_green')
            ->whereNotNull('id_convocatoria_green')
            ->with(['parametroDetalle:id,detalle', "hash_proyectos.evento:{$eventoSelect}"]);

        if ($idEventoVigencia) {
            $query->whereHas('hash_proyectos', function ($q) use ($idEventoVigencia) {
                $q->where('id_evento', $idEventoVigencia);
            });
        }

        $proyectos = $query->get();
        if ($proyectos->isEmpty()) {
            return [];
        }

        $proyectoIds = $proyectos->pluck('id')->all();

        // Conteo votos virtuales reales por proyecto (excluyendo simulados)
        $votosVirtualesQuery = Votos::whereIn('id_proyecto', $proyectoIds)
            ->where(function ($q) {
                $q->whereNull('tipo')->orWhere('tipo', '!=', 'SIMULACION_PP');
            })
            ->select('id_proyecto', DB::raw('COUNT(*) as total'));
        if ($idEventoVigencia) {
            $votosVirtualesQuery->where('id_eventos', $idEventoVigencia);
        }
        $votosVirtuales = $votosVirtualesQuery->groupBy('id_proyecto')->pluck('total', 'id_proyecto');

        // Conteo votos simulados de pruebas por proyecto (tipo = 'SIMULACION_PP')
        $votosSimulados = collect();
        if ($contarSimulados) {
            $votosSimuladosQuery = Votos::whereIn('id_proyecto', $proyectoIds)
                ->where('tipo', 'SIMULACION_PP')
                ->select('id_proyecto', DB::raw('COUNT(*) as total'));
            if ($idEventoVigencia) {
                $votosSimuladosQuery->where('id_eventos', $idEventoVigencia);
            }
            $votosSimulados = $votosSimuladosQuery->groupBy('id_proyecto')->pluck('total', 'id_proyecto');
        }

        // Conteo votos físicos por proyecto (sumando actas de escrutinio físico)
        $votosFisicosQuery = Votos_fisicos::join('acta_escrutino', 'votos_fisicos.id_acta', '=', 'acta_escrutino.id')
            ->whereIn('votos_fisicos.id_proyecto', $proyectoIds)
            ->select('votos_fisicos.id_proyecto', DB::raw('SUM(votos_fisicos.cantidad) as total'));
        if ($idEventoVigencia) {
            $votosFisicosQuery->where('acta_escrutino.id_evento', $idEventoVigencia);
        }
        $votosFisicos = $votosFisicosQuery->groupBy('votos_fisicos.id_proyecto')->pluck('total', 'id_proyecto');

        // Verificar qué eventos ya cuentan con al menos un acta de escrutinio físico cargada
        $eventoIds = $proyectos->flatMap(fn ($p) => $p->hash_proyectos->pluck('id_evento'))->filter()->unique()->values()->all();
        $eventosConFisico = !empty($eventoIds)
            ? Acta_escrutino::whereIn('id_evento', $eventoIds)
                ->where(function ($q) {
                    $q->whereNull('tipo')->orWhere('tipo', '!=', 'virtual');
                })
                ->distinct()
                ->pluck('id_evento')
                ->flip()
                ->all()
            : [];

        // Cargar metadatos desde pp_proyectos_temp para enriquecer convocatoria
        $temps = PpProyectoTemp::whereIn('id_postulacion_green', $proyectos->pluck('id_postulacion_green')->all())
            ->get()
            ->keyBy('id_postulacion_green');

        $agrupado = [];

        foreach ($proyectos as $p) {
            $convId = (int)$p->id_convocatoria_green;
            $temp = $temps->get($p->id_postulacion_green);
            $evRel = $idEventoVigencia
                ? ($p->hash_proyectos->firstWhere('id_evento', $idEventoVigencia) ?? $p->hash_proyectos->first())
                : $p->hash_proyectos->first();
            $evObj = $evRel?->evento;

            $virt = (int)($votosVirtuales[$p->id] ?? 0);
            $sim = $contarSimulados ? (int)($votosSimulados[$p->id] ?? 0) : 0;
            $fis = (int)($votosFisicos[$p->id] ?? 0);
            $total = $virt + $fis + $sim;

            if (!isset($agrupado[$convId])) {
                $idEvVig = $evObj?->id ?: ($temp?->id_evento_vigencia ?: $evRel?->id_evento);
                $agrupado[$convId] = [
                    'id_convocatoria_green' => $convId,
                    'convocatoria_nombre' => $temp?->convocatoria_nombre ?: "Convocatoria #{$convId}",
                    'convocatoria_estado' => $temp?->convocatoria_estado ?: 'DESCONOCIDO',
                    'id_evento_vigencia' => $idEvVig,
                    'evento_vigencia_nombre' => $evObj?->nombre ?: 'Sin evento',
                    'evento_estado' => $evObj?->estado ?: null,
                    'evento_fecha_fin' => $evObj?->fecha_fin ? Carbon::parse($evObj->fecha_fin)->toIso8601String() : null,
                    'tiene_escrutinio_fisico' => $idEvVig ? isset($eventosConFisico[$idEvVig]) : false,
                    'pp_cierre_escrutinio_at' => $hasCronCols ? $evObj?->pp_cierre_escrutinio_at?->toIso8601String() : null,
                    'pp_envio_ganadores_at' => $hasCronCols ? $evObj?->pp_envio_ganadores_at?->toIso8601String() : null,
                    'pp_ganadores_enviados_at' => $hasCronCols ? $evObj?->pp_ganadores_enviados_at?->toIso8601String() : null,
                    'dias_espera_config' => $diasEsperaConfig,
                    'ganador_registrado_green' => null,
                    'proyectos' => [],
                ];
            }

            if ($temp?->es_ganadora_green || $p->estado_green === 'GANADOR') {
                $agrupado[$convId]['ganador_registrado_green'] = [
                    'id_postulacion_green' => $p->id_postulacion_green,
                    'id_proyecto_local' => $p->id,
                    'nombre' => $p->detalle,
                    'registrado_en' => $temp?->ganador_registrado_en?->toIso8601String(),
                    'request_id' => $temp?->request_id_envio,
                ];
            }

            $agrupado[$convId]['proyectos'][] = [
                'id_proyecto_local' => $p->id,
                'id_postulacion_green' => (int)$p->id_postulacion_green,
                'numero_tarjeton' => $p->numero_tarjeton,
                'nombre' => $p->detalle,
                'comuna' => $p->parametroDetalle?->detalle ?: ("Comuna #{$p->subtipo}"),
                'votos_virtuales' => $virt,
                'votos_fisicos' => $fis,
                'votos_simulados' => $sim,
                'total_votos' => $total,
                'es_ganadora_green' => (bool)($temp?->es_ganadora_green || $p->estado_green === 'GANADOR'),
                'ganador_registrado_en' => $temp?->ganador_registrado_en?->toIso8601String(),
                'request_id_envio' => $temp?->request_id_envio,
            ];
        }

        // Ordenar proyectos de mayor a menor votación y marcar ganador + posible empate
        foreach ($agrupado as $convId => &$grupo) {
            usort($grupo['proyectos'], function ($a, $b) {
                if ($b['total_votos'] !== $a['total_votos']) {
                    return $b['total_votos'] <=> $a['total_votos'];
                }
                return $a['id_postulacion_green'] <=> $b['id_postulacion_green'];
            });

            $lider = $grupo['proyectos'][0] ?? null;
            $segundo = $grupo['proyectos'][1] ?? null;

            $grupo['total_votos_convocatoria'] = array_sum(array_column($grupo['proyectos'], 'total_votos'));
            $grupo['total_votos_simulados'] = array_sum(array_column($grupo['proyectos'], 'votos_simulados'));
            $grupo['ganador_sugerido'] = ($lider && $lider['total_votos'] > 0) ? $lider : null;
            $grupo['hay_empate_primer_lugar'] = ($lider && $segundo && $lider['total_votos'] > 0 && $lider['total_votos'] === $segundo['total_votos']);
        }
        unset($grupo);

        krsort($agrupado);
        return array_values($agrupado);
    }

    /**
     * 4.1.b. Simula votos de prueba (solo habilitado con APP_PRUEBAS=true) para un proyecto sincronizado.
     * Marca los votos con `tipo = 'SIMULACION_PP'` sin disparar VotosObserver para poder limpiarlos en 1 clic.
     */
    public function simularVotosProyecto(int $idProyectoLocal, int $cantidad = 1, ?int $idEvento = null): array
    {
        $proyecto = Proyectos::with('hash_proyectos')->find($idProyectoLocal);
        if (!$proyecto || !$proyecto->id_postulacion_green) {
            return [
                'ok' => false,
                'error' => 'El proyecto no existe o no está vinculado a una postulación de Presupuesto Participativo.',
            ];
        }

        $eventoId = $idEvento ?: $proyecto->hash_proyectos->first()?->id_evento;
        if (!$eventoId) {
            return [
                'ok' => false,
                'error' => 'El proyecto no tiene una vigencia (evento) asociada en hash_proyectos.',
            ];
        }

        // Resolver un id_votante válido existente en la tabla votantes para respetar integridad referencial
        $idVotante = Auth::user()?->votantes?->id
            ?: Informacion_votantes::orderBy('id', 'asc')->value('id');

        if (!$idVotante) {
            return [
                'ok' => false,
                'error' => 'No existe ningún registro base en la tabla votantes para asociar el voto simulado.',
            ];
        }

        $cantidadSegura = max(1, min(500, $cantidad));
        $ahora = Carbon::now();

        Votos::withoutEvents(function () use ($cantidadSegura, $idVotante, $proyecto, $eventoId, $ahora) {
            $lote = [];
            for ($i = 0; $i < $cantidadSegura; $i++) {
                $lote[] = [
                    'id_votante' => $idVotante,
                    'id_candidato' => 0,
                    'id_proyecto' => $proyecto->id,
                    'id_eventos' => $eventoId,
                    'tipo' => 'SIMULACION_PP',
                    'subtipo' => $proyecto->subtipo,
                    'isVirtual' => 1,
                    'estado' => 'activo',
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
            Votos::insert($lote);
        });

        return [
            'ok' => true,
            'proyecto_id' => $proyecto->id,
            'proyecto_nombre' => $proyecto->detalle,
            'id_postulacion_green' => $proyecto->id_postulacion_green,
            'id_convocatoria_green' => $proyecto->id_convocatoria_green,
            'cantidad_agregada' => $cantidadSegura,
        ];
    }

    /**
     * 4.1.c. Elimina únicamente los votos marcados como `SIMULACION_PP` (por convocatoria o proyecto).
     */
    public function limpiarVotosSimulados(?int $idConvocatoria = null, ?int $idProyecto = null): int
    {
        $query = Votos::where('tipo', 'SIMULACION_PP');

        if ($idProyecto) {
            $query->where('id_proyecto', $idProyecto);
        } elseif ($idConvocatoria) {
            $proyectoIds = Proyectos::where('id_convocatoria_green', $idConvocatoria)->pluck('id')->all();
            if (empty($proyectoIds)) {
                return 0;
            }
            $query->whereIn('id_proyecto', $proyectoIds);
        }

        return (int) Votos::withoutEvents(fn () => $query->delete());
    }

    /**
     * 4.1.d. Devuelve la evidencia del último despacho PUT ejecutado (exitoso o fallido)
     */
    public function obtenerUltimoResultadoPut(): ?array
    {
        $log = PpIntegracionLog::where('tipo', 'OUTBOUND_RESULTADOS')
            ->where('metodo', 'PUT')
            ->with('proyecto:id,detalle,estado_green')
            ->orderBy('id', 'desc')
            ->first();

        if (!$log) {
            return null;
        }

        $respDecoded = json_decode((string) $log->respuesta_recibida, true);

        return [
            'log_id' => $log->id,
            'ok' => in_array((int) $log->http_status, [200, 201], true),
            'http_status' => $log->http_status,
            'estado' => $log->estado,
            'endpoint' => $log->endpoint,
            'metodo' => $log->metodo,
            'request_id' => $log->request_id,
            'id_convocatoria' => $log->id_convocatoria_green,
            'id_postulacion' => $log->id_postulacion_green,
            'proyecto_nombre' => $log->proyecto?->detalle,
            'proyecto_estado_green' => $log->proyecto?->estado_green,
            'payload_enviado' => $log->payload_enviado,
            'respuesta_json' => is_array($respDecoded) ? $respDecoded : null,
            'respuesta_raw' => $log->respuesta_recibida,
            'ultimo_error' => $log->ultimo_error,
            'fecha' => $log->created_at?->toIso8601String(),
        ];
    }

    /**
     * 4.2. Registra el proyecto ganador único de una convocatoria en GREEN / Gobtech.
     * Endpoint oficial: PUT /api/v1/pp/votacion/convocatorias/{id}/resultado
     * Requiere capacidad: pp:votacion:write
     * Body JSON: { "id_postulacion": <int> }
     * Header opcional: X-Request-Id (máx 100 chars: [A-Za-z0-9._:-])
     */
    public function registrarGanadorConvocatoria(
        int $idConvocatoria,
        int $idPostulacion,
        ?int $idEvento = null,
        ?string $requestId = null
    ): array {
        $endpoint = "{$this->baseUrl}/votacion/convocatorias/{$idConvocatoria}/resultado";

        // Sanitizar o generar X-Request-Id conforme al contrato ([A-Za-z0-9._:-], máx 100)
        $reqId = $requestId ?: sprintf('VOTAYA-EV%s-CONV%d-POST%d', $idEvento ?? 0, $idConvocatoria, $idPostulacion);
        $reqId = substr(preg_replace('/[^A-Za-z0-9._:-]/', '-', $reqId), 0, 100);

        $payload = [
            'id_postulacion' => $idPostulacion,
        ];

        $proyectoLocal = Proyectos::where('id_postulacion_green', $idPostulacion)->first();

        try {
            $response = $this->client(['X-Request-Id' => $reqId])
                ->asJson()
                ->put($endpoint, $payload);

            $status = $response->status();
            $json = $response->json() ?? [];
            $codigoNegocio = $json['codigo'] ?? null;

            // 201 (registrado por primera vez) o 200 (idempotente: mismo ganador ya estaba registrado)
            $exitoso = in_array($status, [200, 201], true);

            // Solo reintentar automáticamente si es error transitorio de red/servidor/rate-limit (429, 5xx)
            $retryable = ($status === 429 || $status >= 500);

            $mensajeError = null;
            if (!$exitoso) {
                $mensajeError = $json['message'] ?? "Error HTTP {$status}";
                if ($codigoNegocio) {
                    $mensajeError = "[{$codigoNegocio}] {$mensajeError}";
                }
            }

            $log = $this->registrarLog([
                'tipo' => 'OUTBOUND_RESULTADOS',
                'id_convocatoria_green' => $idConvocatoria,
                'id_evento_vota' => $idEvento,
                'id_proyecto_local' => $proyectoLocal?->id,
                'id_postulacion_green' => $idPostulacion,
                'endpoint' => $endpoint,
                'metodo' => 'PUT',
                'request_id' => $reqId,
                'payload_enviado' => $payload,
                'respuesta_recibida' => $response->body(),
                'http_status' => $status,
                'estado' => $exitoso ? 'EXITOSO' : 'FALLIDO',
                'ultimo_error' => $mensajeError,
            ]);

            if ($exitoso) {
                $registradoEn = !empty($json['data']['registrado_en'])
                    ? Carbon::parse($json['data']['registrado_en'])
                    : Carbon::now();

                PpProyectoTemp::where('id_postulacion_green', $idPostulacion)->update([
                    'es_ganadora_green' => true,
                    'ganador_registrado_en' => $registradoEn,
                    'request_id_envio' => $reqId,
                    'convocatoria_estado' => 'CERRADA',
                ]);

                if ($proyectoLocal) {
                    $proyectoLocal->estado_green = 'GANADOR';
                    $proyectoLocal->save();
                }
            } elseif ($status === 409 && $codigoNegocio === 'GANADOR_YA_REGISTRADO' && !empty($json['resultado_vigente']['id_postulacion'])) {
                // Sincronizar localmente el ganador que ya existía en GREEN
                $idPostVigente = (int)$json['resultado_vigente']['id_postulacion'];
                $fechaVigente = !empty($json['resultado_vigente']['registrado_en'])
                    ? Carbon::parse($json['resultado_vigente']['registrado_en'])
                    : Carbon::now();

                PpProyectoTemp::where('id_postulacion_green', $idPostVigente)->update([
                    'es_ganadora_green' => true,
                    'ganador_registrado_en' => $fechaVigente,
                ]);
                Proyectos::where('id_postulacion_green', $idPostVigente)->update(['estado_green' => 'GANADOR']);
            }

            return [
                'ok' => $exitoso,
                'retryable' => $retryable,
                'log_id' => $log->id,
                'request_id' => $reqId,
                'endpoint' => $endpoint,
                'status' => $status,
                'codigo' => $codigoNegocio,
                'data' => $json['data'] ?? null,
                'resultado_vigente' => $json['resultado_vigente'] ?? null,
                'respuesta' => $json ?: $response->body(),
                'error' => $mensajeError,
            ];
        } catch (\Throwable $th) {
            $log = $this->registrarLog([
                'tipo' => 'OUTBOUND_RESULTADOS',
                'id_convocatoria_green' => $idConvocatoria,
                'id_evento_vota' => $idEvento,
                'id_proyecto_local' => $proyectoLocal?->id,
                'id_postulacion_green' => $idPostulacion,
                'endpoint' => $endpoint,
                'metodo' => 'PUT',
                'request_id' => $reqId,
                'payload_enviado' => $payload,
                'http_status' => 0,
                'estado' => 'FALLIDO',
                'ultimo_error' => $th->getMessage(),
            ]);

            return [
                'ok' => false,
                'retryable' => true,
                'log_id' => $log->id,
                'request_id' => $reqId,
                'endpoint' => $endpoint,
                'status' => 0,
                'error' => "Fallo de conexión hacia {$endpoint}: " . $th->getMessage(),
            ];
        }
    }

    /**
     * Alias compatible hacia atrás: despacha el ganador principal al nuevo endpoint PUT
     */
    public function enviarResultadosGanadores(int $idConvocatoria, array $ganadores, ?int $idEvento = null, ?string $requestId = null): array
    {
        $ganador = $ganadores[0] ?? null;
        $idPostulacion = (int)($ganador['id_postulacion_green'] ?? $ganador['id_postulacion'] ?? 0);

        if ($idPostulacion <= 0) {
            return [
                'ok' => false,
                'retryable' => false,
                'error' => 'No se proporcionó un id_postulacion válido para registrar el ganador.',
            ];
        }

        return $this->registrarGanadorConvocatoria($idConvocatoria, $idPostulacion, $idEvento, $requestId);
    }

    // =========================================================================
    // SECCIÓN 5: HOMOLOGACIÓN TERRITORIAL Y UTILIDADES INTERNAS
    // =========================================================================

    /**
     * Detecta si la convocatoria trae una vigencia explícita (campo `vigencia` o año `20XX` en `nombre`).
     * Si no la trae, retorna null para que el administrador elija o cree la vigencia destino.
     */
    public function detectarVigencia(array $convocatoriaData): ?string
    {
        if (!empty($convocatoriaData['vigencia'])) {
            return (string)$convocatoriaData['vigencia'];
        }

        $nombre = (string)($convocatoriaData['nombre'] ?? '');
        if (preg_match('/\b(20\d{2})\b/', $nombre, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Homologa las comunas que vienen de GREEN con las de parametros_detalle (codParametro = 'com01')
     */
    public function homologarComunas(array $comunasGreen): array
    {
        $homologadas = [];
        $catalogoVota = ParametrosDetalle::where('codParametro', 'com01')->get();

        foreach ($comunasGreen as $cg) {
            if (empty($cg['id'])) {
                continue;
            }
            $greenId = (int)$cg['id'];
            $greenNombre = (string)($cg['nombre'] ?? "Comuna {$greenId}");
            $greenTipo = $cg['tipo_comuna'] ?? null;
            $greenGrupo = $cg['grupo'] ?? null;

            // 1. Buscar en tabla de homologación previa
            $registroHomologado = PpHomologacionComuna::where('green_comuna_id', $greenId)->first();

            if ($registroHomologado && $registroHomologado->vota_comuna_id) {
                $homologadas[$greenId] = [
                    'green_id' => $greenId,
                    'green_nombre' => $greenNombre,
                    'vota_id' => $registroHomologado->vota_comuna_id,
                    'vota_nombre' => $registroHomologado->vota_nombre,
                ];
                continue;
            }

            // 2. Búsqueda automática por coincidencia fonética/texto (ignorando tildes, 'Comuna', 'Corregimiento')
            $nombreLimpio = $this->normalizarTexto($greenNombre);
            $votaMatch = null;
            if ($nombreLimpio !== '') {
                $votaMatch = $catalogoVota->first(function ($c) use ($nombreLimpio) {
                    $detalleLimpio = $this->normalizarTexto($c->detalle);
                    if ($detalleLimpio === '') return false;
                    return $detalleLimpio === $nombreLimpio
                        || str_contains($detalleLimpio, $nombreLimpio)
                        || str_contains($nombreLimpio, $detalleLimpio);
                });
            }

            $votaId = $votaMatch ? $votaMatch->id : null;
            $votaNombre = $votaMatch ? $votaMatch->detalle : null;

            // Guardar o actualizar registro de homologación
            PpHomologacionComuna::updateOrCreate(
                ['green_comuna_id' => $greenId],
                [
                    'green_nombre' => $greenNombre,
                    'green_tipo' => $greenTipo,
                    'green_grupo' => $greenGrupo,
                    'vota_comuna_id' => $votaId,
                    'vota_nombre' => $votaNombre,
                    'homologado_manual' => false,
                ]
            );

            if ($votaId) {
                $homologadas[$greenId] = [
                    'green_id' => $greenId,
                    'green_nombre' => $greenNombre,
                    'vota_id' => $votaId,
                    'vota_nombre' => $votaNombre,
                ];
            }
        }

        return $homologadas;
    }

    /**
     * Resuelve o crea el Evento Padre institucional ("Presupuesto Participativo") con evento_padre = 1
     */
    protected function resolverEventoPadreInstitucional(): Eventos
    {
        $padre = Eventos::where('evento_padre', 1)
            ->where('nombre', 'like', '%Presupuesto%')
            ->first();

        if (!$padre) {
            $padre = Eventos::where('nombre', 'Presupuesto Participativo')
                ->first();
        }

        if (!$padre) {
            $padre = Eventos::create([
                'nombre' => 'Presupuesto Participativo',
                'descripcion' => 'Evento Padre Institucional de Presupuesto Participativo de la Alcaldía de Pereira.',
                'dependencias' => 'Secretaría de Planeación - Presupuesto Participativo',
                'tipos' => implode('|', self::TIPOS_EVENTO_PP_DEFAULT),
                'evento_padre' => 1,
                'fecha_inicio' => Carbon::now()->startOfYear()->format('Y-m-d H:i:s'),
                'fecha_fin' => Carbon::now()->endOfYear()->format('Y-m-d H:i:s'),
                'estado' => 'Activo',
            ]);
        } else {
            if ($padre->evento_padre != 1) {
                $padre->evento_padre = 1;
                $padre->save();
            }
        }

        return $padre;
    }

    /**
     * Garantiza que el evento de Presupuesto Participativo contenga los tipos requeridos:
     * Votante|Proyecto|Presupuesto Participativo|withBanner (sin duplicar ni perder otros existentes).
     */
    protected function asegurarTiposEventoPp(Eventos $evento): void
    {
        $actuales = collect(explode('|', (string) $evento->tipos))
            ->map(fn ($t) => trim($t))
            ->filter(fn ($t) => $t !== '' && strtoupper($t) !== 'NA')
            ->values()
            ->all();

        $fusionados = array_values(array_unique(array_merge($actuales, self::TIPOS_EVENTO_PP_DEFAULT)));
        $nuevoValor = implode('|', $fusionados);

        if ($evento->tipos !== $nuevoValor) {
            $evento->tipos = $nuevoValor;
            $evento->save();
        }
    }

    /**
     * Normaliza cadenas para comparación sin tildes ni mayúsculas
     */
    protected function normalizarTexto(string $str): string
    {
        $str = mb_strtolower(trim($str), 'UTF-8');
        $str = str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'comuna', 'corregimiento', '-', '_'],
            ['a', 'e', 'i', 'o', 'u', 'n', '', '', ' ', ' '],
            $str
        );
        return trim(preg_replace('/\s+/', ' ', $str));
    }

    /**
     * Registra un log de auditoría en pp_integracion_logs
     */
    protected function registrarLog(array $datos): PpIntegracionLog
    {
        try {
            return PpIntegracionLog::create($datos);
        } catch (\Throwable $th) {
            Log::error('GreenPpService: no se pudo guardar log de auditoría', ['error' => $th->getMessage()]);
            return new PpIntegracionLog($datos);
        }
    }
}
