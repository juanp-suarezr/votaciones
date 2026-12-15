<?php

namespace App\Http\Controllers;

use App\Models\Eventos;
use App\Models\Hash_eventos_hijos;
use App\Models\Hash_proyectos;
use App\Models\Hash_votantes;
use App\Models\Informacion_votantes;
use App\Models\Parametros;
use App\Models\ParametrosDetalle;
use App\Models\PpIntegracionLog;
use App\Models\Proyectos;
use App\Models\Tipo_proyectos;
use App\Models\Tipos;
use App\Models\User;
use App\Models\Votos;
use App\Models\Votos_fisicos;
use Illuminate\Support\Facades\Request as RequestFacade;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;
use Spatie\Permission\Models\Role;

use Inertia\Inertia;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ProyectosController extends Controller

{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    function __construct()
    {
        $this->middleware('permission:eventos-listar|eventos-crear|eventos-editar|eventos-eliminar', ['only' => ['index', 'store']]);
        $this->middleware('permission:eventos-crear', ['only' => ['create', 'store']]);
        $this->middleware('permission:eventos-editar', ['only' => ['edit', 'update']]);
        $this->middleware('permission:eventos-eliminar', ['only' => ['destroy']]);
    }

    public function index()
    {
        $search = trim((string) RequestFacade::input('search', ''));
        $estado = RequestFacade::input('estado');
        $comuna = RequestFacade::input('comuna');
        $evento = RequestFacade::input('evento');
        $resultadoFiltro = RequestFacade::input('resultado'); // en_votacion | ganadores | no_ganadores | sin_votos
        $incluirSimulados = (bool) config('app.pruebas', false);

        // 1. Calcular totales de votos (virtuales + físicos) por proyecto y detectar ganadores por (evento, subtipo)
        $votosVirtQuery = Votos::whereNotNull('id_proyecto')
            ->where('id_proyecto', '>', 0);
        if (!$incluirSimulados) {
            $votosVirtQuery->where(function ($q) {
                $q->whereNull('tipo')->orWhere('tipo', '!=', 'SIMULACION_PP');
            });
        }
        $votosVirtPorProyecto = $votosVirtQuery
            ->select('id_proyecto', DB::raw('COUNT(*) as total'))
            ->groupBy('id_proyecto')
            ->pluck('total', 'id_proyecto');

        $votosFisPorProyecto = Votos_fisicos::whereNotNull('id_proyecto')
            ->where('id_proyecto', '>', 0)
            ->select('id_proyecto', DB::raw('SUM(cantidad) as total'))
            ->groupBy('id_proyecto')
            ->pluck('total', 'id_proyecto');

        // Mapa de proyectos con votos > 0
        $todosIdsConVotos = $votosVirtPorProyecto->keys()
            ->merge($votosFisPorProyecto->keys())
            ->unique()
            ->values();

        $totalesPorProyecto = [];
        foreach ($todosIdsConVotos as $pid) {
            $tot = (int) ($votosVirtPorProyecto[$pid] ?? 0) + (int) ($votosFisPorProyecto[$pid] ?? 0);
            if ($tot > 0) {
                $totalesPorProyecto[(int) $pid] = $tot;
            }
        }

        // Identificar ganadores locales por (evento, comuna/subtipo) para eventos con votos
        $hashAll = Hash_proyectos::with([
            'evento:id,nombre,estado',
            'proyecto:id,subtipo,estado_green,id_postulacion_green',
        ])->get();

        $maxPorGrupo = []; // ["eventoId_subtipo" => maxVotos]
        foreach ($hashAll as $hp) {
            if (!$hp->proyecto) continue;
            $pid = (int) $hp->id_proyecto;
            $tot = $totalesPorProyecto[$pid] ?? 0;
            $key = $hp->id_evento . '_' . ($hp->proyecto->subtipo ?? '0');
            if (!isset($maxPorGrupo[$key]) || $tot > $maxPorGrupo[$key]) {
                $maxPorGrupo[$key] = $tot;
            }
        }

        $ganadoresIds = [];
        $liderandoIds = [];
        $enVotacionIds = array_keys($totalesPorProyecto);

        foreach ($hashAll as $hp) {
            if (!$hp->proyecto) continue;
            $pid = (int) $hp->id_proyecto;
            $tot = $totalesPorProyecto[$pid] ?? 0;
            $estadoEv = mb_strtolower((string) ($hp->evento?->estado ?? ''));
            $eventoCerrado = in_array($estadoEv, ['cerrado', 'finalizado', 'inactivo'], true);
            $eventoActivoOCerrado = $eventoCerrado || $estadoEv === 'activo';

            if ($eventoActivoOCerrado) {
                $enVotacionIds[] = $pid;
            }

            if ($hp->proyecto->estado_green === 'GANADOR') {
                $ganadoresIds[] = $pid;
                continue;
            }

            $key = $hp->id_evento . '_' . ($hp->proyecto->subtipo ?? '0');
            if ($tot > 0 && isset($maxPorGrupo[$key]) && $tot === $maxPorGrupo[$key]) {
                if ($eventoCerrado) {
                    $ganadoresIds[] = $pid;
                } else {
                    $liderandoIds[] = $pid;
                }
            }
        }

        // También incluir cualquier proyecto con estado_green = 'GANADOR' aunque no tenga hash
        $ganadoresGreenDirectos = Proyectos::where('estado_green', 'GANADOR')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ganadoresIds = array_values(array_unique(array_merge($ganadoresIds, $ganadoresGreenDirectos)));
        $liderandoIds = array_values(array_unique(array_diff($liderandoIds, $ganadoresIds)));
        $enVotacionIds = array_values(array_unique($enVotacionIds));

        // 2. Construir consulta filtrada de proyectos
        $baseQuery = Proyectos::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('detalle', 'like', '%' . $search . '%')
                        ->orWhere('descripcion', 'like', '%' . $search . '%')
                        ->orWhere('tipo', 'like', '%' . $search . '%')
                        ->orWhere('numero_tarjeton', 'like', '%' . $search . '%')
                        ->orWhere('id_postulacion_green', 'like', '%' . $search . '%')
                        ->orWhere('id_convocatoria_green', 'like', '%' . $search . '%');
                });
            })
            ->when($estado !== null && $estado !== '', function ($query) use ($estado) {
                $query->where('estado', $estado);
            })
            ->when($comuna !== null && $comuna !== '', function ($query) use ($comuna) {
                $query->where('subtipo', $comuna);
            })
            ->when($evento !== null && $evento !== '', function ($query) use ($evento) {
                $query->whereHas('hash_proyectos', function ($q) use ($evento) {
                    $q->where('id_evento', $evento);
                });
            })
            ->when($resultadoFiltro, function ($query, $res) use ($ganadoresIds, $enVotacionIds, $totalesPorProyecto) {
                if ($res === 'ganadores') {
                    $query->whereIn('id', empty($ganadoresIds) ? [-1] : $ganadoresIds);
                } elseif ($res === 'en_votacion') {
                    $query->whereIn('id', empty($enVotacionIds) ? [-1] : $enVotacionIds);
                } elseif ($res === 'no_ganadores') {
                    $noGanadores = array_values(array_diff($enVotacionIds, $ganadoresIds));
                    $query->whereIn('id', empty($noGanadores) ? [-1] : $noGanadores);
                } elseif ($res === 'sin_votos') {
                    $conVotos = array_keys($totalesPorProyecto);
                    if (!empty($conVotos)) {
                        $query->whereNotIn('id', $conVotos);
                    }
                } elseif ($res === 'pp_gobtech') {
                    $query->whereNotNull('id_postulacion_green');
                }
            });

        // KPIs sobre el conjunto filtrado
        $filteredIds = (clone $baseQuery)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $resumenKpis = [
            'total' => count($filteredIds),
            'en_votacion' => count(array_intersect($filteredIds, $enVotacionIds)),
            'ganadores' => count(array_intersect($filteredIds, $ganadoresIds)),
            'vinculados_pp' => (clone $baseQuery)->whereNotNull('id_postulacion_green')->count(),
        ];

        // Paginación enriquecida con métricas de votación y resultado
        $ganadoresSet = array_flip($ganadoresIds);
        $liderandoSet = array_flip($liderandoIds);
        $enVotacionSet = array_flip($enVotacionIds);

        $hasPpTempTable = Schema::hasTable('pp_proyectos_temp') && method_exists(Proyectos::class, 'ppTemp');

        $relations = [
            'parametroDetalle:id,detalle',
            'tipo_proyecto:id,nombre,imagen',
            'hash_proyectos.evento:id,nombre,estado',
        ];
        if ($hasPpTempTable) {
            $relations[] = 'ppTemp:id,id_postulacion_green,id_convocatoria_green,es_ganadora_green,ganador_registrado_en,request_id_envio,convocatoria_estado';
        }

        $proyectos = $baseQuery
            ->with($relations)
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->withQueryString()
            ->through(function ($p) use ($votosVirtPorProyecto, $votosFisPorProyecto, $ganadoresSet, $liderandoSet, $enVotacionSet, $hasPpTempTable) {
                $pid = (int) $p->id;
                $virt = (int) ($votosVirtPorProyecto[$pid] ?? 0);
                $fis = (int) ($votosFisPorProyecto[$pid] ?? 0);
                $total = $virt + $fis;

                $esGanadorPp = ($p->estado_green === 'GANADOR') || ($hasPpTempTable && (bool) $p->ppTemp?->es_ganadora_green);
                $esGanador = $esGanadorPp || isset($ganadoresSet[$pid]);
                $estaLiderando = !$esGanador && isset($liderandoSet[$pid]);
                $entroVotacion = $total > 0 || isset($enVotacionSet[$pid]);

                $eventoPrincipal = $p->hash_proyectos->first()?->evento;
                $estadoEvento = mb_strtolower((string) ($eventoPrincipal?->estado ?? ''));
                $eventoCerrado = in_array($estadoEvento, ['cerrado', 'finalizado', 'inactivo'], true);

                $p->votos_virtuales = $virt;
                $p->votos_fisicos = $fis;
                $p->total_votos = $total;
                $p->entro_a_votacion = $entroVotacion;
                $p->es_ganador = $esGanador;
                $p->es_ganador_pp_enviado = $esGanadorPp;
                $p->esta_liderando = $estaLiderando;
                $p->evento_cerrado = $eventoCerrado;

                return $p;
            });

        // 3. Catálogos para los filtros: Comunas (com01) y Eventos Hijos de Presupuesto Participativo
        $comunas = ParametrosDetalle::where('codParametro', 'com01')
            ->orderBy('detalle', 'asc')
            ->get(['id', 'detalle']);

        $idsHijosPp = Hash_eventos_hijos::pluck('id_evento_hijo')->unique()->all();
        $idsConProyectos = Hash_proyectos::pluck('id_evento')->unique()->all();
        $idsEventosRelevantes = array_values(array_unique(array_merge($idsHijosPp, $idsConProyectos)));

        $eventosHijos = Eventos::where(function ($q) use ($idsEventosRelevantes) {
                if (!empty($idsEventosRelevantes)) {
                    $q->whereIn('id', $idsEventosRelevantes);
                }
                $q->orWhere('tipos', 'like', '%Proyecto%')
                    ->orWhere('nombre', 'like', '%Presupuesto%');
            })
            ->where(function ($q) {
                $q->whereNull('evento_padre')->orWhere('evento_padre', 0);
            })
            ->orderBy('id', 'desc')
            ->get(['id', 'nombre', 'estado']);

        return Inertia::render(
            'Proyectos/Index',
            [
                'proyectos' => $proyectos,
                'comunas' => $comunas,
                'eventos_hijos' => $eventosHijos,
                'resumen' => $resumenKpis,
                'filters' => RequestFacade::only(['search', 'estado', 'comuna', 'evento', 'resultado']),
            ]
        );
    }

    public function create()
    {
        $tipos = Tipos::pluck('nombre', 'nombre')->all();
        $parametros = Parametros::where('estado', 1)->get();
        $subtipos = ParametrosDetalle::where('estado', 1)->get();
        $eventos = Eventos::where('tipos', 'LIKE', '%Proyecto%')->where('estado', '!=', 'Bloqueado')->get();
        $tipo_proyectos = Tipo_proyectos::select('nombre', 'id')->get();

        return Inertia::render('Proyectos/Add', [
            'tipos' => $tipos,
            'parametros' => $parametros,
            'subtipos' => $subtipos,
            'eventos' => $eventos,
            'tipo_proyectos' => $tipo_proyectos,

        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'detalle' => 'required|string|max:500',
            'descripcion' => 'required|string|max:600',
            'tipo' => 'required',
            'subtipo' => 'required',
            'numero_tarjeton' => 'required',
            'estado' => 'required',
            'tipo_proyecto' => 'required',

        ]);

        $fileName = 'NA';


        DB::beginTransaction(); // Iniciar la transacción


        try {

            // Crear el usuario
            $proyecto = Proyectos::create([
                'detalle' => $request->detalle,
                'descripcion' => $request->descripcion,
                'tipo' => $request->tipo,
                'subtipo' => $request->subtipo,
                'numero_tarjeton' => $request->numero_tarjeton,
                'id_tipo' => $request->tipo_proyecto,
                'estado' => $request->estado,
            ]);

            //save
            $proyecto->save();

            foreach ($request->eventos as $evento) {

                Hash_proyectos::create([
                    'id_proyecto' => $proyecto->id,  // ID del votante
                    'id_evento' => $evento,  // ID del evento
                ]);
            }


            // Confirmar la transacción
            DB::commit();


            return back()->with('success', 'Proyecto creado exitosamente');
        } catch (\Exception $e) {
            // Si ocurre algún error, revertir todos los cambios
            DB::rollBack();

            // Puedes optar por lanzar el error o retornar un mensaje de error
            return redirect()->back()->withErrors(['error' => 'Error al crear el parametro: ' . $e->getMessage()]);
        }
    }


    public function edit(Request $request, $id_proyecto)
    {

        $tipos = Tipos::pluck('nombre', 'nombre')->all();
        $parametros = Parametros::where('estado', 1)->get();
        $subtipos = ParametrosDetalle::where('estado', 1)->get();
        $eventos = Eventos::where('tipos', 'LIKE', '%Proyecto%')->get();
        $proyecto = Proyectos::with('hash_proyectos')->find($id_proyecto);
        $tipo_proyectos = Tipo_proyectos::select('nombre', 'id')->get();

        $proyecto->eventos = optional($proyecto->hash_proyectos)
            ->pluck('id_evento') // Extrae el campo `nombre` de cada `evento` relacionado
            ->unique() // Elimina duplicados, si es necesario
            ->implode('|');

        return Inertia::render('Proyectos/Edit', [
            'tipos' => $tipos,
            'parametros' => $parametros,
            'subtipos' => $subtipos,
            'eventos' => $eventos,
            'proyecto' => $proyecto,
            'tipo_proyectos' => $tipo_proyectos,
        ]);
    }

    public function updateProyecto(Request $request)
    {


        $hash_proyectos = Hash_proyectos::where('id_proyecto', $request->id)->get();
        $proyecto = Proyectos::find($request->id);

        $request->validate([
            'detalle' => 'required|string|max:400',
            'descripcion' => 'required|string|max:600',
            'tipo' => 'required',
            'subtipo' => '',
            'numero_tarjeton' => 'required',
            'estado' => 'required',
            'tipo_proyecto' => 'required',

        ]);

        DB::beginTransaction(); // Iniciar la transacción


        try {


            // Crear el usuario
            $proyecto->update([
                'detalle' => $request->detalle,
                'descripcion' => $request->descripcion,
                'tipo' => $request->tipo,
                'subtipo' => $request->input('subtipo.id', 0), // Aseguramos que subtipo tenga un valor por defecto si no se envía
                'numero_tarjeton' => $request->numero_tarjeton,
                'id_tipo' => $request->tipo_proyecto,
                'estado' => $request->estado,
            ]);

            if ($hash_proyectos->isEmpty()) {
                // Si no hay hash_proyectos, creamos uno nuevo

                foreach ($request->eventos as $idEvento) {
                    if($idEvento == null || $idEvento == 'NaN') continue; // Evitar insertar eventos nulos
                    Hash_proyectos::create([
                        'id_proyecto' => $request->id,  // ID del proyecto
                        'id_evento' =>  $idEvento,  // ID del evento
                        'tipo' => $request->tipo,  // Asignamos el tipo que ya tenemos
                        'subtipo' => $request->subtipo,  // Asignamos el subtipo que ya tenemos
                    ]);
                }
            } else {
                $nuevosARegistrar = array_diff($request->eventos, $hash_proyectos->pluck('id_evento')->toArray());
                // 3. Insertar solo los nuevos
                if (!empty($nuevosARegistrar)) {
                    $data = [];
                    foreach ($nuevosARegistrar as $idEvento) {
                        $data[] = [
                            'id_proyecto' => $request->id,
                            'id_evento' => $idEvento,
                            'tipo' => $request->tipo,  // Asignamos el tipo que ya tenemos
                            'subtipo' => $request->subtipo,  // Asignamos el subtipo que ya tenemos
                        ];
                    }
                    Hash_proyectos::insert($data);
                }
            }


            //save
            $proyecto->save();

            // Confirmar la transacción
            DB::commit();

            return back()
                ->with('success', 'Parametro actualizado exitosamente');
        } catch (\Exception $e) {
            // Si ocurre algún error, revertir todos los cambios
            DB::rollBack();

            // Puedes optar por lanzar el error o retornar un mensaje de error
            return redirect()->back()->withErrors(['error' => 'Error al actualizar el parametro: ' . $e->getMessage()]);
        }
    }

    public function destroy(Request $request, $id)
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $proyecto = Proyectos::findOrFail($id);
        $proyecto->estado = $proyecto->estado == 1 ? 0 : 1;
        $proyecto->save();

        return back()
            ->with('success', $proyecto->estado == 1 ? 'Proyecto activado exitosamente' : 'Proyecto bloqueado exitosamente');
    }

    public function previewProyecto($id)
    {
        $hasPpTempTable = Schema::hasTable('pp_proyectos_temp') && method_exists(Proyectos::class, 'ppTemp');
        $hasPpLogsTable = Schema::hasTable('pp_integracion_logs');

        $relations = ['tipo_proyecto', 'parametroDetalle'];
        if ($hasPpTempTable) {
            $relations[] = 'ppTemp:id,id_postulacion_green,id_convocatoria_green,convocatoria_nombre,convocatoria_estado,viabilidad_ronda,es_ganadora_green,ganador_registrado_en,request_id_envio';
        }

        $proyecto = Proyectos::with($relations)->findOrFail($id);

        // Obtener el primer evento asociado al proyecto
        $hashProyecto = Hash_proyectos::where('id_proyecto', $id)->first();
        if (!$hashProyecto) {
            abort(404, 'Proyecto no asociado a ningún evento');
        }

        $evento = Eventos::findOrFail($hashProyecto->id_evento)->nombre;

        $ppEnvioEstado = null;
        if ($proyecto->id_postulacion_green) {
            $ultimoLogPut = $hasPpLogsTable
                ? PpIntegracionLog::where('tipo', 'OUTBOUND_RESULTADOS')
                    ->where('id_postulacion_green', $proyecto->id_postulacion_green)
                    ->whereIn('http_status', [200, 201])
                    ->orderBy('id', 'desc')
                    ->first()
                : null;

            $ppTemp = $hasPpTempTable ? $proyecto->ppTemp : null;

            $enviado = ($proyecto->estado_green === 'GANADOR')
                || (bool) $ppTemp?->es_ganadora_green
                || (bool) $ultimoLogPut;

            $ppEnvioEstado = [
                'vinculado_pp' => true,
                'id_postulacion_green' => $proyecto->id_postulacion_green,
                'id_convocatoria_green' => $proyecto->id_convocatoria_green,
                'estado_green' => $proyecto->estado_green ?: ($enviado ? 'GANADOR' : 'VIABLE'),
                'estado_enviado_o_cambiado' => $enviado,
                'http_status' => $ultimoLogPut?->http_status,
                'request_id' => $ppTemp?->request_id_envio ?: $ultimoLogPut?->request_id,
                'registrado_en' => $ppTemp?->ganador_registrado_en?->toIso8601String() ?: $ultimoLogPut?->created_at?->toIso8601String(),
                'endpoint' => $ultimoLogPut?->endpoint,
            ];
        }

        return Inertia::render('Proyectos/PreviewVotacion', [
            'proyecto' => $proyecto,
            'evento' => $evento,
            'pp_envio_estado' => $ppEnvioEstado,
        ]);
    }
}
