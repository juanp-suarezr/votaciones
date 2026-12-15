<?php

namespace App\Http\Controllers;

use App\Events\VotoCreado;
use Illuminate\Support\Facades\Request as RequestFacade;
use App\Http\Controllers\Controller;
use App\Models\Eventos;
use App\Models\Hash_proyectos;
use App\Models\Hash_votantes;
use App\Models\Informacion_votantes;
use App\Models\Proyectos;
use App\Models\Tipo_proyectos;
use App\Models\Votos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Symfony\Contracts\EventDispatcher\Event;

class VotosController extends Controller
{
    public function index()
    {



        $infoVotante = [];
        if (Auth::user()->jurado) {

            $infoVotante = Informacion_votantes::where('id', RequestFacade::input('id_votante'))->get();
        } else {
            $infoVotante = Informacion_votantes::where('id_user', Auth::id())->get();
        }




        $votos = Votos::where('id_votante', $infoVotante[0]->id)->where('id_eventos', RequestFacade::input('evento'))->first();

        if ($votos) {
            return redirect()->route('dashboard', [
                'error' => true,
            ])->with('success', 'Recurso almacenado exitosamente');
        };

        $eventoId = RequestFacade::input('evento');
        $eventoModel = $eventoId
            ? Eventos::with(['evento_hijo.evento_padre:id,nombre,tipos', 'padre:id,nombre,tipos'])->find($eventoId)
            : null;

        $tipoEventoParam = (string) RequestFacade::input('tipo_evento', '');
        $tiposEventoDb = (string) ($eventoModel?->tipos ?? '');

        // Revisar también si el evento padre (vía hash_eventos_hijos o columna evento_padre) es de tipo Presupuesto Participativo
        $tiposPadreDb = '';
        $esDeEventoPadrePP = false;
        if ($eventoModel) {
            $padres = $eventoModel->evento_hijo
                ->pluck('evento_padre')
                ->filter();

            if ((int) $eventoModel->evento_padre > 1 && $eventoModel->padre) {
                $padres->push($eventoModel->padre);
            }

            $tiposPadreDb = $padres->pluck('tipos')->filter()->implode('|');
            $nombresPadreDb = $padres->pluck('nombre')->filter()->implode('|');

            $esDeEventoPadrePP = stripos($tiposPadreDb, 'Presupuesto Participativo') !== false
                || stripos($nombresPadreDb, 'Presupuesto Participativo') !== false;
        }

        $tiposCombinados = trim($tipoEventoParam . '|' . $tiposEventoDb . '|' . $tiposPadreDb);

        if (stripos($tiposEventoDb . '|' . $tipoEventoParam, 'Delegados') !== false) {
            return Inertia::render(

                'Votos/VotosDelegados',

                [
                    'delegados' => Hash_votantes::query()
                        ->when(RequestFacade::input('evento') || RequestFacade::input('subtipo_user'), function ($query) {
                            $evento = RequestFacade::input('evento');
                            $subtipo_user = RequestFacade::input('subtipo_user');
                            $query->where('id_evento', $evento)
                                ->where('subtipo', 'like', $subtipo_user);
                        })->where('candidato', 1)->with('votante')->get(),

                    'proyectos' => Hash_proyectos::query()
                        ->when(RequestFacade::input('evento') || RequestFacade::input('subtipo_user'), function ($query) {
                            $evento = RequestFacade::input('evento');
                            $subtipo_user = RequestFacade::input('subtipo_user');

                            $query->whereHas('proyecto', function ($query) use ($subtipo_user) {
                                $query->where('subtipo', 'like', '%' . $subtipo_user . '%')
                                    ->where('estado', 1);
                            });
                            $query->whereHas('evento', function ($query) use ($evento) {
                                $query->where('evento_padre', 'like', '%' . $evento . '%');
                            });
                        })->with('proyecto')->get(),


                    'votante' => $infoVotante,

                ]

            );
        } else if (
            $esDeEventoPadrePP
            || stripos($tiposCombinados, 'Proyecto') !== false
            || stripos($tiposCombinados, 'Presupuesto Participativo') !== false
            || ($eventoId && Hash_proyectos::where('id_evento', $eventoId)->exists())
        ) {

            $subtipoUser = RequestFacade::input('subtipo_user');
            if ((empty($subtipoUser) || (int) $subtipoUser === 0) && !empty($infoVotante) && isset($infoVotante[0])) {
                $subtipoUser = $infoVotante[0]->comuna ?: Hash_votantes::where('id_votante', $infoVotante[0]->id)
                    ->where('subtipo', '>', 0)
                    ->value('subtipo');
            }

            $proyectosVotacion = Hash_proyectos::query()
                ->when($eventoId, function ($query) use ($eventoId) {
                    $query->where('id_evento', $eventoId);
                })
                ->whereHas('proyecto', function ($query) use ($subtipoUser) {
                    $query->where('estado', 1);
                    if (!empty($subtipoUser) && (int) $subtipoUser > 0) {
                        $query->where('subtipo', (int) $subtipoUser);
                    }
                })
                ->with('proyecto.tipo_proyecto')
                ->get();

            Tipo_proyectos::asignarImagenesAleatoriasPruebas($proyectosVotacion);

            return Inertia::render(

                'Votos/Proyectos',

                [

                    'proyectos' => $proyectosVotacion,


                    'votante' => $infoVotante,
                    'last_vote' => RequestFacade::input('last_vote'),
                    'evento' => $eventoModel?->nombre,

                ]

            );
        };

        // 1. Primer filtro: tipos configurados en el Evento
        $tiposEvento = [];
        if ($eventoModel && !empty($eventoModel->tipos)) {
            $tiposEvento = array_values(array_filter(
                array_map('trim', explode('|', (string) $eventoModel->tipos)),
                fn($t) => !in_array($t, ['withBanner', 'Proyecto', 'Delegados']) && $t !== ''
            ));
        }

        // 2. Tipos del Votante
        $tipoUserParam = RequestFacade::input('tipo_user');
        if (empty($tipoUserParam) && !empty($infoVotante) && isset($infoVotante[0])) {
            $tipoUserParam = Hash_votantes::where('id_evento', $eventoId)
                ->where('id_votante', $infoVotante[0]->id)
                ->value('tipo');
        }

        $tiposVotante = [];
        if (!empty($tipoUserParam)) {
            $tiposVotante = array_values(array_filter(
                array_map('trim', explode('|', (string) $tipoUserParam)),
                fn($t) => $t !== ''
            ));
        }

        // 3. Relación / Intersección de tipos:
        // - Si el evento tiene tipos específicos y el usuario tiene tipos, se obtiene la intersección.
        // - Si hay coincidencia, solo se habilitan los tipos que el evento permite y que el usuario posee.
        // - Si no hay intersección o el evento no tiene tipos restrictivos, se usan los tipos del votante.
        if (!empty($tiposEvento) && !empty($tiposVotante)) {
            $interseccion = array_values(array_intersect($tiposEvento, $tiposVotante));
            $tiposValidos = !empty($interseccion) ? $interseccion : $tiposVotante;
        } elseif (!empty($tiposEvento)) {
            $tiposValidos = $tiposEvento;
        } else {
            $tiposValidos = $tiposVotante;
        }

        // 4. Consulta de candidatos del evento que correspondan a los tipos válidos
        $candidatos = Hash_votantes::query()
            ->where('id_evento', $eventoId)
            ->where('candidato', 1)
            ->when(!empty($tiposValidos), function ($query) use ($tiposValidos) {
                $query->where(function ($sub) use ($tiposValidos) {
                    foreach ($tiposValidos as $tipo) {
                        $sub->orWhere('tipo', $tipo)
                            ->orWhere('tipo', 'like', $tipo . '|%')
                            ->orWhere('tipo', 'like', '%|' . $tipo)
                            ->orWhere('tipo', 'like', '%|' . $tipo . '|%');
                    }
                });
            })
            ->with('votante')
            ->get();

        // 5. Presentación al azar de los candidatos (solo votación general / interna)
        // Se preserva el "Voto en Blanco" al final si está presente
        [$votoBlanco, $candidatosRegulares] = $candidatos->partition(function ($c) {
            $nombre = trim($c->votante->nombre ?? '');
            return stripos($nombre, 'blanco') !== false;
        });

        $candidatosPresentacion = $candidatosRegulares->shuffle()->concat($votoBlanco)->values();

        return Inertia::render(
            'Votos/Index',
            [
                'candidatos' => $candidatosPresentacion,
                'votante' => $infoVotante,
            ]
        );
    }

    public function indexJurado()
    {



        $infoVotante = [];
        if (Auth::user()->jurado) {

            $infoVotante = Informacion_votantes::where('id', RequestFacade::input('id_votante'))->get();
        }
        $id_evento_padre = RequestFacade::input('id_evento_padre');
        $subtipo = RequestFacade::input('subtipo_user');

        $votos = Votos::where('id_votante', $infoVotante[0]->id)->where('id_eventos', RequestFacade::input('evento'))->first();

        if ($votos) {
            return redirect()->back()->with('error', 'Voto realizado');
        };



        $proyectosJurado = Hash_proyectos::query()
            ->when(RequestFacade::input('evento') || RequestFacade::input('subtipo_user'), function ($query) {
                $evento = RequestFacade::input('evento');
                $subtipo_user = RequestFacade::input('subtipo_user');

                $query->where('id_evento', $evento)
                ->whereHas('proyecto', function ($query) use ($subtipo_user) {
                    $query->where('estado', 1);
                    if (!empty($subtipo_user) && is_numeric($subtipo_user)) {
                        $query->where('subtipo', (int) $subtipo_user);
                    } elseif (!empty($subtipo_user)) {
                        $query->where('subtipo', 'like', '%' . $subtipo_user . '%');
                    }
                });
            })->with('proyecto.tipo_proyecto')->get();

        Tipo_proyectos::asignarImagenesAleatoriasPruebas($proyectosJurado);

        return Inertia::render(

            'Votos/ProyectosJurados',

            [

                'proyectos' => $proyectosJurado,


                'votante' => $infoVotante,
                'last_vote' => RequestFacade::input('last_vote'),

            ]

        );
    }

    //consultar votacion segun identificacion
    public function verificar($identificacion)
    {

        $registro = Votos::select(
            'id_votante',
            'id_eventos',
            'subtipo',
            'created_at',

        )
            ->whereNotNull('subtipo')
            ->whereHas('votante', function ($query) use ($identificacion) {
                if ($identificacion) {
                    $query->where('identificacion', $identificacion);
                }
            })
            ->with([
                'votante:id,nombre,tipo_documento,identificacion,genero',
                'evento:id,nombre',
                'evento.evento_hijo.evento_padre:id',
            ])
            ->paginate(5)
            ->withQueryString(); // Mantener los parámetros en la URL


        return response()->json(['registro' => $registro]);
    }


    //voto normal y por proyecto solo
    public function store(Request $request)
    {
        try {

            // Validación de los datos
            $request->validate([
                'id_votante' => 'required',
                'id_candidato' => 'required',
                'id_eventos' => 'required',
                'tipo' => 'required',
            ]);


            if ($request->isProyecto) {
                // Crear el voto
                $Votos = Votos::create([
                    'id_votante' => $request->id_votante,
                    'id_candidato' => 0,
                    'id_proyecto' => $request->id_candidato,
                    'id_eventos' => $request->id_eventos,
                    'tipo' => $request->tipo,
                    'subtipo' => $request->subtipo,
                    'isVirtual' => Auth::user()->jurado ? 0 : 1,
                ]);

                if (Auth::user()->jurado) {
                    $votante = Informacion_votantes::find($request->id_votante);
                    $votante->id_jurado = Auth::user()->jurado->id;
                    $votante->save();
                }

                // Asocia la información del usuario
                $Votos->save();
            } else {
                // Crear el voto
                $Votos = Votos::create([
                    'id_votante' => $request->id_votante,
                    'id_candidato' => $request->id_candidato,
                    'id_eventos' => $request->id_eventos,
                    'tipo' => $request->tipo,
                ]);

                // Asocia la información del usuario
                $Votos->save();
                // Dispara el evento
                event(new VotoCreado($Votos));
            }





            if (Auth::user()->jurado) {

                if ($request->last_vote <= 0) {

                    // Redirige con mensaje de éxito
                    return redirect()->route('dashboard', [])->with('success', 'Recurso almacenado exitosamente');
                } else {

                    return redirect()->route('votacionPresencial.eventos', [
                        'id_votante' => $request->id_votante,
                    ])->with('success', 'Recurso almacenado exitosamente');
                }
            }

            // Redirige con mensaje de éxito
            return redirect()->route('votos.store', [
                'tipo_evento' => $request->id_eventos,
                'tipo_user' => $request->tipo
            ])->with('success', 'Recurso almacenado exitosamente');
        } catch (\Exception $e) {
            // Captura cualquier error y maneja la excepción

            // Puedes utilizar Inertia o cualquier otro mecanismo para notificar el error.
            // Capturamos la excepción y devolvemos el mensaje de error a Inertia
            return Redirect::back()->with('error', $e->getMessage());
        }
    }

    //voto candidato y proyecto
    public function storeDelegadoProyecto(Request $request)
    {
        try {
            // Validación de los datos
            $request->validate([
                'id_votante' => 'required',
                'id_candidato' => 'required',
                'id_candidato1' => 'required',
                'id_proyecto' => 'required',
                'id_evento_padre' => 'required',
                'id_evento' => 'required',
                'tipo' => 'required',
                'subtipo' => 'required',
            ]);


            // Crear el voto 1 delegado
            $Votos = Votos::create([
                'id_votante' => $request->id_votante,
                'id_candidato' => $request->id_candidato,
                'id_proyecto' => null,
                'id_eventos' => $request->id_evento_padre,
                'tipo' => $request->tipo,
                'subtipo' => $request->subtipo,

            ]);

            // Crear el voto 2 delegado mujer
            $Votos1 = Votos::create([
                'id_votante' => $request->id_votante,
                'id_candidato' => $request->id_candidato1,
                'id_proyecto' => null,
                'id_eventos' => $request->id_evento_padre,
                'tipo' => $request->tipo,
                'subtipo' => $request->subtipo,
            ]);


            // Crear el proyecto
            $Votos2 = Votos::create([
                'id_votante' => $request->id_votante,
                'id_candidato' => 0,
                'id_proyecto' => $request->id_proyecto,
                'id_eventos' => $request->id_evento,
                'tipo' => $request->tipo,
                'subtipo' => $request->subtipo,
            ]);


            // Dispara el evento
            // event(new VotoCreado($Votos));
            // event(new VotoCreado($Votos1));
            // event(new VotoCreado($Votos2));

            // Redirige con mensaje de éxito
            return redirect()->route('dashboard', [
                'tipo_evento' => $request->id_evento,
                'tipo_user' => $request->tipo,

            ])->with('success', 'Recurso almacenado exitosamente');
        } catch (\Exception $e) {
            // Captura cualquier error y maneja la excepción

            // Puedes utilizar Inertia o cualquier otro mecanismo para notificar el error.
            // Capturamos la excepción y devolvemos el mensaje de error a Inertia
            return Redirect::back()->with('error', $e->getMessage());
        }
    }
}
