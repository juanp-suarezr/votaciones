<?php

use App\Exports\FuncionariosExports;
use App\Http\Controllers\ActaPresencialController;
use App\Http\Controllers\ActasComisionPersonalController;
use App\Http\Controllers\ActasVirtualesController;
use App\Http\Controllers\AnalisisController;
use App\Http\Controllers\AnalisisPresupuestoController;
use App\Http\Controllers\auditoriasController;
use App\Http\Controllers\Auth\FaceController;
use App\Http\Controllers\CandidatosController;
use App\Http\Controllers\cargueMasivoController;
use App\Http\Controllers\CargueVotantesFisicoController;
use App\Http\Controllers\CedulaController;
use App\Http\Controllers\CertificadosController;
use App\Http\Controllers\DelegadosController;
use App\Http\Controllers\EventosController;
use App\Http\Controllers\FuncionariosController;
use App\Http\Controllers\InscripcionCandidatosController;
use App\Http\Controllers\JuradosController;
use App\Http\Controllers\ParametrosController;
use App\Http\Controllers\ParametrosDetalleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProyectosController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RutasController;
use App\Http\Controllers\TiposController;
use App\Http\Controllers\ValidacionesController;
use App\Http\Controllers\ValidationController;
use App\Http\Controllers\VotantesPresencialController;
use App\Http\Controllers\VotosController;
use App\Http\Controllers\DuplicidadJuradoController;
use App\Models\Acta_fin;
use App\Models\Acta_inicio;
use App\Models\Eventos;
use App\Models\Funcionarios_planeacion;
use App\Models\Hash_proyectos;
use App\Models\Hash_votantes;
use App\Models\Informacion_votantes;
use App\Models\Parametros;
use App\Models\ParametrosDetalle;
use App\Models\RutasVotaciones;
use App\Models\UsuariosBiometricos;
use App\Models\Votos;
use Carbon\Carbon;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// routes/api.php



Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    } else {
        return redirect()->route('welcome');
    }
});

Route::get('/home', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    } else {
        return redirect()->route('welcome');
    }
});

// Formulario público de inscripción de candidatos - Comisión de Personal
Route::get('/inscripcion-candidatos', [InscripcionCandidatosController::class, 'formulario'])
    ->middleware('verificar.estado')
    ->name('candidatos.inscripcion.publica');

Route::post('/inscripcion-candidatos/consultar', [InscripcionCandidatosController::class, 'consultarFuncionario'])
    ->middleware('verificar.estado')
    ->name('candidatos.inscripcion.consultar');

Route::post('/inscripcion-candidatos/guardar', [InscripcionCandidatosController::class, 'store'])
    ->middleware('verificar.estado')
    ->name('candidatos.inscripcion.store');

//pagina consulta de certificados para descargar
Route::get('/certificado', function () {

    return Inertia::render('Certificados', []);
});

//soporte envio solicitud
Route::post('/enviarSolicitud', [ValidacionesController::class, 'enviarSolicitud'])->name('enviarSolicitud');

//Consultar por qr de carnet
Route::get('/consulta-certificado/{evento_id}/{votante_id}', function ($evento_id, $votante_id) {
    $voto = Votos::select('id', 'id_votante', 'id_eventos', 'isVirtual')
        ->with(['votante:id,nombre,tipo_documento,identificacion,comuna']) // corregido el with
        ->where('id_eventos', $evento_id)
        ->where('id_votante', $votante_id)
        ->firstOrFail();

    $comuna = ParametrosDetalle::select('id', 'detalle')->findOrFail($voto->votante->comuna);

    $evento = Eventos::select('id', 'nombre', 'fecha_inicio')->findOrFail($evento_id);

    return view('consulta_certificado', [
        'voto' => $voto,
        'evento' => $evento,
        'annio' => Carbon::parse($evento->fecha_inicio)->year,
        'comuna' => $comuna->detalle,
    ]);
})->name('consulta.certificado.publica');

//Consultar por qr de funcionario planeacion
Route::get('/consulta-funcionario/{identificacion}/{id}', function ($identificacion, $id) {

    $funcionario = Funcionarios_planeacion::where('identificacion', $identificacion)
        ->where('id', $id)
        ->firstOrFail();

    return view('consulta_funcionario', [
        'funcionario' => $funcionario,
    ]);
})->name('consulta.funcionario.publica');

//registro jurados
// Route::get('/registro-jurados-@djdo33kc', [JuradosController::class, 'create'])->name('registro.jurados');
// Route::post('/registro-jurados-@djdo33kc', [JuradosController::class, 'store'])->name('jurados.store');

//landing welcome
Route::get('/welcome', function () {
    // Verificar si la ruta de register está bloqueada
    $rutaRegister = RutasVotaciones::where('path', 'register')->first();
    $registerBloqueado = $rutaRegister && $rutaRegister->estado == 0;

    return Inertia::render('Welcome', [
        'eventos' => Eventos::where('estado', 'Activo')->get(),
        'puntos_votacion' => ParametrosDetalle::where('estado', 1)
            ->where('codParametro', 'pt_v')
            ->get(),
        'isActive' => Eventos::where('estado', 'activo')
            ->whereRaw("LOWER(tipos) LIKE ?", ['%presupuesto participativo%'])
            ->exists(),
        'comunas' => ParametrosDetalle::where('codParametro', 'com01')
            ->where('habilitada', 1)
            ->get(),
        'registerBloqueado' => $registerBloqueado,
    ]);
})->name('welcome');

//landing comunas - barrio
Route::get('/cual-es-mi-sector', function () {
    return Inertia::render('ComunasBarrios', [

        'isActive' => Eventos::where('estado', 'activo')
            ->whereRaw("LOWER(tipos) LIKE ?", ['%presupuesto participativo%'])
            ->exists(),
    ]);
})->name('ComunasBarrios');

//pagina validacion por comuna
Route::get('/duplicidad/{id}', [DuplicidadJuradoController::class, 'index']);
Route::post('/duplicidad/{id}/validar', [DuplicidadJuradoController::class, 'validar']);

//GESTION CERTIFICADOS
//descargar
Route::get('/certificados/descargar/{id}/{idVotante?}/{id_padre?}', [CertificadosController::class, 'descargarCertificado'])->name('certificados.descargar');
//ver eventos a los que voto el votante segun identificacion
Route::get('/validar-certificado/{identificacion}', [VotosController::class, 'verificar']);

//pagina de resultados presupuesto participativo inicial sencilla
Route::get('/resultado-seleccionar-comuna', [AnalisisPresupuestoController::class, 'indexComuna'])->middleware('verificar.estado');
//pagina resultado para el ciudadano
Route::get('/resultado-presupuesto', [AnalisisPresupuestoController::class, 'ResultadosPresupuesto'])->name('resultado-presupuesto');

//pagina de resultados presupuesto participativo mas detallada
Route::get('/resultado-evento', [AnalisisPresupuestoController::class, 'index']);
Route::get('/resultado-comunas', [AnalisisPresupuestoController::class, 'ResultadosComunas'])->name('resultado-comunas');
Route::get('/resultado-generales', [AnalisisPresupuestoController::class, 'ResultadosGenerales'])->name('resultado-generales');

Route::get('/dashboard', function () {


    $eventos_admin = Cache::remember('eventos_admin', 2, function () {
        return Eventos::whereNot('estado', 'Pendiente')->whereNot('nombre', 'Admin')->with('votos')->get();
    });

    $votantes = Cache::remember('votantes', 5, function () {
        return Hash_votantes::select('id_evento')->whereHas('votante.user.roles', function ($query) {
            $query->where('name', '!=', 'votoBlanco'); // Excluye roles con 'votoBlanco'
        })
            ->with(['votante.user.roles'])->get();
    });

    $info_votante = [];
    $eventos = [];
    $votos = [];
    if (Auth::user()->votantes) {
        $info_votante = Hash_votantes::where('id_votante', Auth::user()->votantes->id)->with(['votante:id,Isdriver'])->get();

        $comunas_activas = ParametrosDetalle::where('codParametro', 'com01')
            ->where('estado', 1)
            ->pluck('id')
            ->toArray();

        $comuna_usuario = Auth::user()->votantes->comuna ?? null;
        if (!is_numeric($comuna_usuario) || (int) $comuna_usuario <= 0) {
            $comuna_usuario = $info_votante
                ->pluck('subtipo')
                ->first(fn ($s) => is_numeric($s) && (int) $s > 0);
        }
        $comuna_usuario = is_numeric($comuna_usuario) && (int) $comuna_usuario > 0
            ? (int) $comuna_usuario
            : null;

        $eventosQuery = Eventos::whereNot('nombre', '=', 'Admin')
            ->withCount(['hash_proyectos' => function ($q) use ($comuna_usuario) {
                $q->whereHas('proyecto', function ($q2) use ($comuna_usuario) {
                    $q2->where('estado', 1);
                    if ($comuna_usuario) {
                        $q2->where('subtipo', $comuna_usuario);
                    }
                });
            }])
            ->with([
                'votantes' => function ($query) {
                    $query->where('id_votante', Auth::user()->votantes->id);
                },
                'evento_hijo.evento_padre:id,nombre,tipos',
                'eventos_hijos.eventos' => function ($q) use ($comuna_usuario) {
                    $q->withCount(['hash_proyectos' => function ($qCount) use ($comuna_usuario) {
                        $qCount->whereHas('proyecto', function ($q2) use ($comuna_usuario) {
                            $q2->where('estado', 1);
                            if ($comuna_usuario) {
                                $q2->where('subtipo', $comuna_usuario);
                            }
                        });
                    }])->whereHas('hash_proyectos.proyecto', function ($q2) use ($comuna_usuario) {
                        $q2->where('estado', 1);
                        if ($comuna_usuario) {
                            $q2->where('subtipo', $comuna_usuario);
                        }
                    });
                },
            ]);

        $eventos = $eventosQuery->get();

        if (Auth::user()->email == 'ppt') {
            $eventos = $eventos->filter(function ($evento) use ($comunas_activas, $comuna_usuario) {
                // Verifica si el usuario tiene comuna activa
                return in_array($comuna_usuario, $comunas_activas);
            })->values();
        }

        $votos = Votos::where('id_votante', Auth::user()->votantes->id)
            ->select('id_votante', 'id_eventos', 'id_candidato', 'id_proyecto')
            ->get();
    }

    $existeActa = null;
    $cierre = null;
    $registro_biometrico = UsuariosBiometricos::where('user_id', Auth::user()->id)
        ->exists();
    if (Auth::user()->jurado) {



        $evento_padre = Eventos::where('id', Auth::user()->jurado->id_evento)
            ->with(['eventos_hijos.eventos' => function ($q) {
                $q->whereHas('hash_proyectos'); // solo trae los hijos que tienen proyectos
            }])
            ->first();

        foreach ($evento_padre->eventos_hijos as $event) {

            if ($existeActa === false) {
                continue;
            }
            if ($cierre === false) {
                continue;
            }
            $existeActa = Acta_inicio::where('id_jurado', Auth::user()->jurado->id)
                ->where('id_evento', $event->id_evento_hijo)
                ->exists();


            $cierre = Acta_fin::where('id_jurado', Auth::user()->jurado->id)
                ->where('id_evento', $event->id_evento_hijo)
                ->exists();
        }
    }



    // Obtén todos los tipos individuales de los objetos en $info_votante descomponiendo por '|'
    $tipos = collect($info_votante)
        ->pluck('tipo')
        ->flatMap(function ($tipo) {
            return explode('|', (string) $tipo);
        })
        ->map(fn($t) => trim($t))
        ->filter(fn($t) => $t !== '')
        ->unique()
        ->values()
        ->all();

    $candidatosVotadosIds = collect($votos)->pluck('id_candidato')->filter()->unique()->all();

    $candidatos = Hash_votantes::where('candidato', 1)
        ->where(function ($query) use ($tipos, $candidatosVotadosIds) {
            if (!empty($candidatosVotadosIds)) {
                $query->whereIn('id_votante', $candidatosVotadosIds);
            }
            if (!empty($tipos)) {
                $query->orWhere(function ($sub) use ($tipos) {
                    foreach ($tipos as $tipo) {
                        $sub->orWhere('tipo', $tipo)
                            ->orWhere('tipo', 'like', $tipo . '|%')
                            ->orWhere('tipo', 'like', '%|' . $tipo)
                            ->orWhere('tipo', 'like', '%|' . $tipo . '|%');
                    }
                });
            }
        })
        ->with('votante')
        ->get();

    return Inertia::render('Dashboard', [
        'eventos' => $eventos,
        'votos' => $votos,
        'proyectos' => Hash_proyectos::with('proyecto')->get(),
        'candidatos' => $candidatos,
        'eventos_admin' => $eventos_admin,
        'votantes' => $votantes,
        'info_votante' => $info_votante ? $info_votante->where('subtipo', '!=', 0)->values() : 0,
        'existe_acta' => $existeActa,
        'cierre' => $cierre,
        'registro_biometrico' => $registro_biometrico,
        'puntos_votacion' => ParametrosDetalle::where('estado', 1)
            ->where('codParametro', 'pt_v')
            ->get(),

    ]);
})->middleware(['auth', 'verified'])->name('dashboard');


Route::middleware('auth')->group(function () {
    Route::get('/about', fn() => Inertia::render('About'))->name('about');
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    //cambiar estado isDrver votante
    Route::post('/marcar-driver', [UserController::class, 'marcarDriver'])->name('marcar-driver');


    //update proyectos
    Route::post('/proyecto-update', [ProyectosController::class, 'updateProyecto'])->name('proyectoUpdate');
    //mostrar preview proyectos
    Route::get('/preview-votacion/{id}', [ProyectosController::class, 'previewProyecto'])->name('preview-votacion');
    //PLANTILLA EXCEL para cargue masivo
    //usuario
    Route::get('plantillaRes', [cargueMasivoController::class, 'plantillaRes'])->name('plantillaRes.excel');
    //jurados
    Route::get('plantillaJur', [cargueMasivoController::class, 'plantillaJur'])->name('plantillaJur.excel');

    //import excel carga masiva
    //usuarios
    Route::post('/cargueVotantes', [CargueMasivoController::class, 'cargueVotantes'])->name('cargueVotantes');
    //jurados
    Route::post('/cargueJurados', [CargueMasivoController::class, 'cargueJurados'])->name('cargueJurados');

    //gestion registros desde gestor
    Route::get('/registro-gestion-administrativa', [ValidacionesController::class, 'registroGestion']);
    //historial registros
    Route::get('/historial_registros', [ValidacionesController::class, 'historial'])->name('historial_registros');
    //show registros segun historial
    Route::get('/historial_registros/{id}', [ValidacionesController::class, 'showHistorial'])->name('historial_registros.show');
    //GESTION REGISTROS
    Route::post('/aprobar-registro', [ValidacionesController::class, 'aprobarRegistro'])->name('aprobarRegistro');
    Route::post('/rechazar-registro', [ValidacionesController::class, 'rechazarRegistro'])->name('rechazarRegistro');
    Route::post('/desbloquear-registro', [ValidacionesController::class, 'desbloquearRegistro'])->name('desbloquearRegistro');


    //validar identificacion
    Route::post('/validar-identificacion-presencial', [ValidationController::class, 'verificar']);
    //validar face ia desde gestor
    Route::post('/face-validate-gestor', [FaceController::class, 'validateFace'])->name('face-validate-gestor');
    //recibir y crear usuario
    Route::post('/CreateUser', [ValidationController::class, 'verify'])->name('create-user');
    //usuarios duplicados
    Route::get('/usuarios-duplicados/{id_user}', [ValidationController::class, 'usuariosDuplicados'])->name('usuarios-duplicados');
    //actualizacion de datos con imgs
    Route::post('/corregir-datos', [ValidationController::class, 'corregirDatos'])->name('corregirDatos');
    //validar face ia
    Route::post('/face-validate-correccion', [FaceController::class, 'validateFaceCorreccion'])->name('face-validate-correccion');
    //actualizacion de datos delegado o jurado
    Route::post('/delegados-update', [DelegadosController::class, 'updateDelegados'])->name('delegados.updateDelegados');

    //AUDITORIAS
    Route::get('/auditorias', [auditoriasController::class, 'index'])->name('auditorias');
    Route::get('/auditoria-validaciones', [auditoriasController::class, 'auditoriaValidaciones'])->name('auditoria-validaciones');
    //exportar auditoria validaciones excel
    Route::get('/auditoria-validaciones/excel', [auditoriasController::class, 'excel'])->name('auditoriaVal.excel');

    //iniciar acta presencial tic
    Route::get('/ActaInicial', [ActaPresencialController::class, 'actaInicial_create'])->name('ActaInicial.create');
    //cerrar acta presencial tic
    Route::get('/ActaCerrar', [ActaPresencialController::class, 'actaCerrar_create'])->name('ActaCerrar.create');

    //registro biometrico jurado
    Route::get('/registro-biometrico-jurado', [JuradosController::class, 'registroBiometrico'])->name('registro-biometrico-jurado');
    //validar face ia jurado
    Route::post('/face-validate-jurado', [FaceController::class, 'validateFaceJurado'])->name('face-validate-jurado');
    //Registrar biometricamente jurado
    Route::post('/registro-biometrico-jurado', [JuradosController::class, 'storeBiometrico'])->name('registro-biometrico-jurado');


    //Listar votaciones para jurado y votar
    Route::get('/votacionPresencial/eventos', [VotantesPresencialController::class, 'ShowEventos'])->name('votacionPresencial.eventos');
    //voto presencial electronico
    Route::get('/votos-jurados', [VotosController::class, 'indexJurado'])->name('votos-jurados.index');

    //descargar excel
    Route::get('/votantes/exportar', [VotantesPresencialController::class, 'excel'])->name('votantes.excel');
    //obtener comunas por evento
    Route::get('/votantes/comunas-por-evento', [VotantesPresencialController::class, 'getComunasPorEvento'])->name('votantes.comunasPorEvento');
    //descargar excel funcionarios planeacion
    Route::get('/funcionarios/exportar', [FuncionariosController::class, 'zip'])->name('funcionarios.zip');

    //RUTAS PARA CARGUE VOTANTES FISICO
    Route::get('/votantesFisicos', [CargueVotantesFisicoController::class, 'index'])->name('votantesFisicos.index');
    Route::post('/votantesFisicos/cargueMasivo', [CargueVotantesFisicoController::class, 'cargueMasivo'])->name('votantesFisicos.cargueMasivo');

    //RUTA PARA CARGAR INFORMACIÓN DE VOTANTES
    Route::get('/votantesFisicos/cargarInformacion', [CargueVotantesFisicoController::class, 'paginaCargarInformacion'])->name('votantesFisicos.cargarInformacion');
    Route::post('/votantesFisicos/cargarInformacion', [CargueVotantesFisicoController::class, 'cargarInformacion'])->name('votantesFisicos.cargarInformacion');

    //RUTAS PARA IMPORTAR FUNCIONARIOS
    Route::post('/funcionarios/import', [FuncionariosController::class, 'import'])->name('funcionarios.import');
    Route::patch('/funcionarios/{funcionario}/status', [FuncionariosController::class, 'changeStatus'])->name('funcionarios.changeStatus');
 });

Route::group(['middleware' => ['auth']], function () {
    Route::resource('users', UserController::class)->middleware('auth');
    Route::resource('roles', RoleController::class);
    Route::resource('tipos', TiposController::class);
    Route::resource('parametros', ParametrosController::class);
    Route::resource('parametrosDetalle', ParametrosDetalleController::class);
    Route::resource('proyectos', ProyectosController::class);

    // Rutas para migrar / asignar usuarios entre eventos de votación
    Route::get('/eventos/migrar-usuarios', [EventosController::class, 'migrarUsuariosView'])->name('eventos.migrar.view');
    Route::get('/eventos/estadisticas-votantes/{id}', [EventosController::class, 'estadisticasVotantesEvento'])->name('eventos.estadisticas.votantes');
    Route::get('/eventos/{id}/votantes-listado', [EventosController::class, 'listarVotantesEvento'])->name('eventos.votantes.listado');
    Route::post('/eventos/ejecutar-migracion', [EventosController::class, 'ejecutarMigracionUsuarios'])->name('eventos.migrar.ejecutar');

    Route::resource('eventos', EventosController::class);
    Route::resource('votos', VotosController::class);
    Route::resource('candidatos', CandidatosController::class);
    Route::get('analisis/reporte-pdf/{idEvento}', [AnalisisController::class, 'exportarPdf'])->name('analisis.reporte.pdf');
    Route::get('analisis/reporte-word/{idEvento}', [AnalisisController::class, 'exportarWord'])->name('analisis.reporte.word');
    Route::resource('analisis', AnalisisController::class);

    Route::resource('gestion_registros', ValidacionesController::class);
    Route::resource('delegados', DelegadosController::class);
    Route::resource('corregir-registro', ValidationController::class);
    Route::resource('votantesPresencial', VotantesPresencialController::class);
    Route::resource('actaPresencial', ActaPresencialController::class);
    Route::resource('actasVirtuales', ActasVirtualesController::class);
    Route::resource('registro-jurados', JuradosController::class);
    Route::resource('rutas', RutasController::class);

    //funcionarios planeacion
    Route::resource('funcionarios', FuncionariosController::class);

    // Validación de postulaciones de candidatos, auditoría y actas oficiales (validador-candidatos, Supervisor, Administrador y Firmante)
    Route::middleware('role_or_permission:validador-candidatos|Supervisor|Administrador|Firmante|validador-candidatos-listar|actas-comision-listar|firmante-panel')->group(function () {
        Route::get('/postulaciones-candidatos', [InscripcionCandidatosController::class, 'index'])->name('postulaciones-candidatos.index');
        Route::post('/postulaciones-candidatos/{id}/aprobar', [InscripcionCandidatosController::class, 'aprobar'])->name('postulaciones-candidatos.aprobar');
        Route::post('/postulaciones-candidatos/{id}/rechazar', [InscripcionCandidatosController::class, 'rechazar'])->name('postulaciones-candidatos.rechazar');
        Route::get('/postulaciones-candidatos/historial', [InscripcionCandidatosController::class, 'historial'])->name('postulaciones-candidatos.historial');

        // Módulo 1: Actas Oficiales de Comisión de Personal (Evento ID 25)
        Route::get('/actas-comision-personal', [ActasComisionPersonalController::class, 'comisionPersonal'])->name('actas-comision.index');
        Route::get('/actas-comision', [ActasComisionPersonalController::class, 'comisionPersonal']);

        // Módulo 2: Actas Generales de Votación (para otros eventos, excluyendo Presupuesto Participativo)
        Route::get('/actas-generales', [ActasComisionPersonalController::class, 'actasGenerales'])->name('actas-generales.index');

        // Visualización web y Descarga PDF oficial
        Route::get('/actas-oficiales/acta/{tipo}', [ActasComisionPersonalController::class, 'show'])->name('actas-comision.show');
        Route::get('/actas-oficiales/acta/{tipo}/pdf', [ActasComisionPersonalController::class, 'pdf'])->name('actas-comision.pdf');

        // Gestión de Secretarios Firmantes del Evento (Administrador / Mesa)
        Route::get('/actas-comision-firmantes', [ActasComisionPersonalController::class, 'firmantes'])->name('actas-comision.firmantes');
        Route::get('/actas-comision-firmantes/buscar-cedula', [ActasComisionPersonalController::class, 'buscarFirmantePorCedula'])->name('actas-comision.firmantes.buscar-cedula');
        Route::post('/actas-comision-firmantes/reordenar', [ActasComisionPersonalController::class, 'reordenarFirmantes'])->name('actas-comision.firmantes.reordenar');
        Route::post('/actas-comision-firmantes', [ActasComisionPersonalController::class, 'guardarFirmante'])->name('actas-comision.firmantes.store');
        Route::post('/actas-comision-firmantes/{id}/actualizar', [ActasComisionPersonalController::class, 'actualizarFirmante'])->name('actas-comision.firmantes.update');
        Route::delete('/actas-comision-firmantes/{id}', [ActasComisionPersonalController::class, 'eliminarFirmante'])->name('actas-comision.firmantes.destroy');

        // Módulo de Autogestión de Firma Digital y Asignación de Eventos (Usuario con rol Firmante)
        Route::get('/mi-firma-digital', [ActasComisionPersonalController::class, 'miFirma'])->name('firmante.mi-firma');
        Route::post('/mi-firma-digital', [ActasComisionPersonalController::class, 'guardarMiFirma'])->name('firmante.mi-firma.guardar');

        // Módulo de Integración con Presupuesto Participativo (GREEN / Gobtech - Voto Electrónico)
        Route::get('/pp-integracion', [\App\Http\Controllers\PpIntegracionController::class, 'index'])->name('pp-integracion.index');
        Route::post('/pp-integracion/importar-temp', [\App\Http\Controllers\PpIntegracionController::class, 'importarTemp'])->name('pp-integracion.importar-temp');
        Route::put('/pp-integracion/temp/{id}', [\App\Http\Controllers\PpIntegracionController::class, 'actualizarTemp'])->name('pp-integracion.temp.update');
        Route::delete('/pp-integracion/temp/{id}', [\App\Http\Controllers\PpIntegracionController::class, 'descartarTemp'])->name('pp-integracion.temp.destroy');
        Route::post('/pp-integracion/crear-vigencia', [\App\Http\Controllers\PpIntegracionController::class, 'crearVigencia'])->name('pp-integracion.crear-vigencia');
        Route::post('/pp-integracion/sincronizar-temp', [\App\Http\Controllers\PpIntegracionController::class, 'sincronizarTemp'])->name('pp-integracion.sincronizar-temp');
        Route::put('/pp-integracion/homologacion/{id}', [\App\Http\Controllers\PpIntegracionController::class, 'actualizarHomologacion'])->name('pp-integracion.homologacion.update');
        Route::post('/pp-integracion/sincronizar', [\App\Http\Controllers\PpIntegracionController::class, 'sincronizar'])->name('pp-integracion.sincronizar');
        Route::post('/pp-integracion/enviar-ganadores', [\App\Http\Controllers\PpIntegracionController::class, 'enviarResultados'])->name('pp-integracion.enviar-ganadores');
        Route::post('/pp-integracion/reintentar/{id}', [\App\Http\Controllers\PpIntegracionController::class, 'reintentar'])->name('pp-integracion.reintentar');
        Route::post('/pp-integracion/simular-votos', [\App\Http\Controllers\PpIntegracionController::class, 'simularVotos'])->name('pp-integracion.simular-votos');
        Route::delete('/pp-integracion/limpiar-votos-simulados', [\App\Http\Controllers\PpIntegracionController::class, 'limpiarVotosSimulados'])->name('pp-integracion.limpiar-votos-simulados');
    });
    
});



// Respaldo para servir archivos públicos de storage/app/public en hostings donde LiteSpeed/Apache no sigue el symlink
Route::get('/storage/{path}', function (string $path) {
    $cleanPath = ltrim(str_replace(['\\', "\0"], ['/', ''], $path), '/');
    if ($cleanPath === '' || str_contains($cleanPath, '..')) {
        abort(404);
    }

    $baseDir = realpath(storage_path('app/public'));
    $fullPath = realpath(storage_path('app/public/' . $cleanPath));

    if (!$baseDir || !$fullPath || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
        abort(404);
    }

    return response()->file($fullPath, [
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('path', '.*')->name('storage.fallback');

require __DIR__ . '/auth.php';
