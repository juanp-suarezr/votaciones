<template>
  <Head title="Integración Presupuesto Participativo (Voto Electrónico)" />

  <AuthenticatedLayout>
    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-6">

      <!-- Encabezado Principal -->
      <div class="bg-gradient-to-r from-slate-900 via-slate-800 to-emerald-950 rounded-3xl p-6 md:p-8 text-white shadow-xl border border-slate-700/50">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
          <div class="space-y-2">
            <div class="flex flex-wrap items-center gap-2">
              <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 text-xs font-bold tracking-wider uppercase">
                <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                API Voto Electrónico · Gobtech / GREEN (v1)
              </div>
              <div
                v-if="app_pruebas"
                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-400/20 border border-amber-300/50 text-amber-200 text-xs font-black tracking-wider uppercase"
              >
                <BeakerIcon class="h-3.5 w-3.5 text-amber-300" />
                MODO PRUEBAS ACTIVO (APP_PRUEBAS=true)
              </div>
            </div>
            <h1 class="text-2xl md:text-3xl font-black tracking-tight text-white">
              Integración Presupuesto Participativo
            </h1>
            <p class="text-sm text-slate-300 max-w-2xl">
              Flujo completo: <strong>1. Importar postulaciones viables a Bandeja Temporal</strong> ➔ <strong>2. Crear/Asignar Vigencia (Evento Hijo) y Sincronizar</strong> ➔ <strong>3. Enviar Proyecto Ganador (PUT)</strong>.
            </p>
          </div>

          <!-- Tarjeta de Estado de Conexión -->
          <div class="bg-white/10 backdrop-blur-md rounded-2xl p-4 border border-white/15 w-full lg:w-96 text-xs space-y-2 shrink-0">
            <div class="flex items-center justify-between gap-3">
              <span class="text-slate-300 font-semibold">Estado de Conexión:</span>
              <span
                :class="[
                  'px-2.5 py-0.5 rounded-full font-bold',
                  conexion_ok ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-rose-500/20 text-rose-300 border border-rose-500/40'
                ]"
              >
                {{ conexion_ok ? 'Conectado (HTTP ' + (conexion_status || 200) + ')' : 'Sin Conexión (HTTP ' + (conexion_status || 'ERR') + ')' }}
              </span>
            </div>
            <div class="text-[11px] text-slate-300 font-mono space-y-1">
              <div>
                <span class="text-slate-400">Endpoint:</span>
                <span class="text-amber-300 font-semibold break-all ml-1">{{ conexion_endpoint || (config.base_url + '/votacion/convocatorias') }}</span>
              </div>
              <div>
                <span class="text-slate-400">Token:</span>
                <span class="ml-1">{{ config.token_resumen }}</span>
              </div>
              <div v-if="conexion_error" class="text-rose-300 text-[10px] break-all pt-1 border-t border-white/10">
                <span class="font-bold text-rose-200">Respuesta remota:</span> {{ conexion_error }}
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Alertas de Éxito / Error -->
      <div v-if="$page.props.flash?.success" class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-sm flex items-center gap-2 shadow-sm">
        <CheckCircleIcon class="h-5 w-5 text-emerald-600 shrink-0" />
        <span>{{ $page.props.flash.success }}</span>
      </div>

      <div v-if="$page.props.errors?.error" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-sm flex items-center gap-2 shadow-sm">
        <ExclamationTriangleIcon class="h-5 w-5 text-rose-600 shrink-0" />
        <span>{{ $page.props.errors.error }}</span>
      </div>

      <!-- Tarjeta de Verificación Inmediata de Envío PUT (Evidencia visual de que el PUT funciona) -->
      <div
        v-if="evidenciaPutActiva && (app_pruebas || evidenciaPutActiva.ok)"
        :class="[
          'rounded-2xl border p-4 shadow-sm space-y-2 text-xs',
          evidenciaPutActiva.ok
            ? 'bg-emerald-50 border-emerald-300 text-emerald-950'
            : 'bg-amber-50 border-amber-300 text-amber-950'
        ]"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2 font-black text-sm">
            <CheckCircleIcon v-if="evidenciaPutActiva.ok" class="h-5 w-5 text-emerald-600 shrink-0" />
            <ExclamationTriangleIcon v-else class="h-5 w-5 text-amber-600 shrink-0" />
            <span>
              {{
                evidenciaPutActiva.ok
                  ? 'PUT VERIFICADO Y CONFIRMADO POR GOBTECH — ESTADO DEL PROYECTO ACTUALIZADO A GANADOR'
                  : 'RESULTADO DEL ÚLTIMO INTENTO PUT HACIA GOBTECH'
              }}
            </span>
          </div>
          <span
            :class="[
              'px-2.5 py-0.5 rounded-full font-mono font-black text-xs',
              evidenciaPutActiva.ok ? 'bg-emerald-700 text-white' : 'bg-amber-700 text-white'
            ]"
          >
            HTTP {{ evidenciaPutActiva.http_status || 'ERR' }}
          </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-2 font-mono text-[11px] bg-white/80 rounded-xl p-3 border border-black/5">
          <div class="md:col-span-3 break-all">
            <span class="text-gray-500">Endpoint:</span>
            <strong class="text-slate-900 ml-1">PUT {{ evidenciaPutActiva.endpoint }}</strong>
          </div>
          <div><span class="text-gray-500">Convocatoria:</span> <strong>#{{ evidenciaPutActiva.id_convocatoria }}</strong></div>
          <div><span class="text-gray-500">Postulación Ganadora:</span> <strong class="text-purple-800">#{{ evidenciaPutActiva.id_postulacion }}</strong></div>
          <div class="truncate"><span class="text-gray-500">X-Request-Id:</span> <strong>{{ evidenciaPutActiva.request_id || 'N/A' }}</strong></div>
          <div v-if="evidenciaPutActiva.data?.ronda_viabilidad">
            <span class="text-gray-500">Ronda Viabilidad:</span> <strong>#{{ evidenciaPutActiva.data.ronda_viabilidad }}</strong>
          </div>
          <div v-if="evidenciaPutActiva.data?.registrado_en" class="md:col-span-2">
            <span class="text-gray-500">Registrado en Gobtech:</span> <strong>{{ formatearFecha(evidenciaPutActiva.data.registrado_en) }}</strong>
          </div>
          <div v-if="evidenciaPutActiva.error" class="md:col-span-3 text-rose-700 font-semibold">
            Detalle: {{ evidenciaPutActiva.error }}
          </div>
        </div>

        <details class="text-[11px]">
          <summary class="cursor-pointer font-bold underline">Ver respuesta JSON exacta devuelta por Gobtech</summary>
          <pre class="mt-2 p-3 rounded-xl bg-slate-900 text-emerald-300 overflow-x-auto text-[10px]">{{ JSON.stringify(evidenciaPutActiva.respuesta || evidenciaPutActiva.respuesta_json || evidenciaPutActiva.respuesta_raw, null, 2) }}</pre>
        </details>
      </div>

      <!-- Navegación por Pestañas -->
      <div class="flex border-b border-gray-200 gap-2 overflow-x-auto pb-1.5 text-xs sm:text-sm font-semibold">
        <button
          @click="activeTab = 'convocatorias'"
          :class="[
            'px-4 py-2.5 rounded-xl transition-all flex items-center gap-2 whitespace-nowrap',
            activeTab === 'convocatorias' ? 'bg-emerald-700 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100'
          ]"
        >
          <BuildingLibraryIcon class="h-4 w-4" />
          1. Convocatorias Votables ({{ convocatorias.length }})
        </button>

        <button
          @click="activeTab = 'temp'"
          :class="[
            'px-4 py-2.5 rounded-xl transition-all flex items-center gap-2 whitespace-nowrap',
            activeTab === 'temp' ? 'bg-emerald-700 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100'
          ]"
        >
          <InboxStackIcon class="h-4 w-4" />
          2. Bandeja Temporal ({{ proyectos_temp.length }})
          <span
            v-if="pendientesTempCount > 0"
            :class="[
              'px-1.5 py-0.5 rounded-full text-[10px] font-black',
              activeTab === 'temp' ? 'bg-amber-400 text-slate-900' : 'bg-amber-100 text-amber-800'
            ]"
          >
            {{ pendientesTempCount }} pend.
          </span>
        </button>

        <button
          @click="activeTab = 'ganadores'"
          :class="[
            'px-4 py-2.5 rounded-xl transition-all flex items-center gap-2 whitespace-nowrap',
            activeTab === 'ganadores' ? 'bg-emerald-700 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100'
          ]"
        >
          <TrophyIcon class="h-4 w-4" />
          {{ app_pruebas ? '3. Escrutinio, Simulador y PUT' : '3. Escrutinio Consolidado' }} ({{ escrutinio_convocatorias.length }})
        </button>

        <button
          @click="activeTab = 'proyectos'"
          :class="[
            'px-4 py-2.5 rounded-xl transition-all flex items-center gap-2 whitespace-nowrap',
            activeTab === 'proyectos' ? 'bg-emerald-700 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100'
          ]"
        >
          <DocumentDuplicateIcon class="h-4 w-4" />
          Proyectos Activos ({{ proyectos_sincronizados.total || 0 }})
        </button>

        <button
          @click="activeTab = 'logs'"
          :class="[
            'px-4 py-2.5 rounded-xl transition-all flex items-center gap-2 whitespace-nowrap',
            activeTab === 'logs' ? 'bg-emerald-700 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100'
          ]"
        >
          <ClockIcon class="h-4 w-4" />
          Auditoría ({{ logs.total || 0 }})
        </button>

        <button
          @click="activeTab = 'homologacion'"
          :class="[
            'px-4 py-2.5 rounded-xl transition-all flex items-center gap-2 whitespace-nowrap',
            activeTab === 'homologacion' ? 'bg-emerald-700 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100'
          ]"
        >
          <MapPinIcon class="h-4 w-4" />
          Comunas ({{ homologaciones.length }})
        </button>
      </div>

      <!-- ======================================================== -->
      <!-- PESTAÑA 1: CONVOCATORIAS VOTABLES (API VOTO ELECTRÓNICO) -->
      <!-- ======================================================== -->
      <div v-if="activeTab === 'convocatorias'" class="space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
          <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-base font-bold text-gray-900">Convocatorias Votables de Proyectos (API Voto Electrónico)</h2>
              <p class="text-xs text-gray-500">
                Consultadas desde <code class="bg-gray-100 px-1.5 py-0.5 rounded text-[11px]">GET /api/v1/pp/votacion/convocatorias</code> (capacidad <code class="bg-gray-100 px-1 rounded">pp:votacion:read</code>).
              </p>
            </div>
            <div class="flex items-center gap-2">
              <button
                v-if="app_pruebas"
                @click="abrirModalImportarManual"
                class="px-3 py-1.5 bg-amber-100 hover:bg-amber-200 text-amber-900 rounded-xl text-xs font-bold flex items-center gap-1.5"
              >
                <ArrowDownTrayIcon class="h-3.5 w-3.5" />
                Importar por ID (Pruebas)
              </button>
              <button
                @click="recargarConvocatorias"
                class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 rounded-xl text-xs font-bold flex items-center gap-1.5"
              >
                <ArrowPathIcon class="h-4 w-4" />
                Refrescar API
              </button>
            </div>
          </div>

          <div v-if="convocatorias.length === 0" class="p-8 text-center text-gray-500 text-sm space-y-2">
            <InformationCircleIcon class="h-8 w-8 text-gray-400 mx-auto" />
            <p class="font-semibold text-gray-700">No se recibieron convocatorias votables desde Gobtech / GREEN.</p>
            <p class="text-xs text-gray-400 max-w-lg mx-auto">
              Verifique que el token configurado tenga la capacidad <code class="bg-gray-100 px-1 rounded">pp:votacion:read</code> y que el endpoint <code class="bg-gray-100 px-1 rounded">/api/v1/pp/votacion/convocatorias</code> esté desplegado.
            </p>
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead class="bg-gray-50 border-b border-gray-200 text-gray-600 font-bold uppercase">
                <tr>
                  <th class="py-3 px-4">ID</th>
                  <th class="py-3 px-4">Convocatoria y Comunas</th>
                  <th class="py-3 px-4">Vigencia Detectada</th>
                  <th class="py-3 px-4">Estado GREEN</th>
                  <th class="py-3 px-4">Fechas</th>
                  <th class="py-3 px-4 text-center">Viables</th>
                  <th class="py-3 px-4 text-center">Local (Temp / Sync)</th>
                  <th class="py-3 px-4 text-center">Resultado GREEN</th>
                  <th class="py-3 px-4 text-right">Acción</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 text-gray-700">
                <tr v-for="c in convocatorias" :key="c.id" class="hover:bg-gray-50/70">
                  <td class="py-3 px-4 font-mono font-bold text-slate-900">#{{ c.id }}</td>
                  <td class="py-3 px-4">
                    <div class="font-bold text-gray-900">{{ c.nombre }}</div>
                    <div v-if="c.descripcion" class="text-[11px] text-gray-400 truncate max-w-xs">{{ c.descripcion }}</div>
                    <div class="flex flex-wrap gap-1 mt-1">
                      <span
                        v-for="com in (c.comunas || [])"
                        :key="com.id"
                        class="px-1.5 py-0.5 bg-slate-100 text-slate-700 rounded text-[10px] font-medium"
                      >
                        #{{ com.id }} {{ com.nombre }}
                      </span>
                    </div>
                  </td>
                  <td class="py-3 px-4">
                    <span
                      v-if="c.vigencia_detectada"
                      class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800"
                    >
                      Vigencia {{ c.vigencia_detectada }}
                    </span>
                    <span
                      v-else
                      class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800"
                      title="No se detectó un año de vigencia en el nombre; el admin deberá asignar la vigencia manualmente"
                    >
                      Sin vigencia (manual)
                    </span>
                  </td>
                  <td class="py-3 px-4">
                    <span
                      :class="[
                        'px-2 py-0.5 rounded text-[10px] font-bold uppercase',
                        c.estado?.codigo === 'CERRADA' ? 'bg-indigo-100 text-indigo-800' :
                        c.estado?.codigo === 'ABIERTA' ? 'bg-emerald-100 text-emerald-800' :
                        c.estado?.codigo === 'PUBLICADA' ? 'bg-sky-100 text-sky-800' :
                        'bg-gray-100 text-gray-700'
                      ]"
                    >
                      {{ c.estado?.nombre || c.estado?.codigo || 'N/A' }}
                    </span>
                  </td>
                  <td class="py-3 px-4 font-mono text-[11px] whitespace-nowrap">
                    <div>Ap: {{ c.fecha_apertura || 'N/A' }}</div>
                    <div>Ci: {{ c.fecha_cierre || 'N/A' }}</div>
                  </td>
                  <td class="py-3 px-4 text-center">
                    <span class="font-black text-emerald-700 text-sm">{{ c.total_viables ?? 0 }}</span>
                  </td>
                  <td class="py-3 px-4 text-center font-mono text-[11px]">
                    <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-bold">
                      {{ c.local_temp_count || 0 }} / {{ c.local_sync_count || 0 }}
                    </span>
                  </td>
                  <td class="py-3 px-4 text-center">
                    <span
                      v-if="c.resultado && c.resultado.id_postulacion"
                      class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-800"
                    >
                      Ganador #{{ c.resultado.id_postulacion }}
                    </span>
                    <span v-else class="text-[11px] text-gray-400 italic">Sin ganador</span>
                  </td>
                  <td class="py-3 px-4 text-right">
                    <button
                      @click="abrirModalImportar(c)"
                      class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs shadow-sm transition-all inline-flex items-center gap-1.5"
                    >
                      <ArrowDownTrayIcon class="h-3.5 w-3.5" />
                      Importar Viables
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- ======================================================== -->
      <!-- PESTAÑA 2: BANDEJA TEMPORAL (pp_proyectos_temp)          -->
      <!-- ======================================================== -->
      <div v-else-if="activeTab === 'temp'" class="space-y-4">
        <!-- Barra de Flujo y Acciones Masivas -->
        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div class="space-y-1">
            <h2 class="text-sm font-black text-slate-900">Bandeja Temporal de Postulaciones Viables (`pp_proyectos_temp`)</h2>
            <p class="text-xs text-slate-600">
              Aquí llegan los proyectos tal como los entrega GREEN (capturando su <code class="bg-white px-1 rounded border">id_postulacion</code>).
              Edite el nombre/descripción real si llegaron vacíos, luego cree o seleccione la <strong>Vigencia (Evento Hijo)</strong> y sincronice.
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button
              @click="abrirModalCrearVigencia"
              class="px-3 py-2 bg-white hover:bg-slate-100 text-slate-800 border border-slate-300 rounded-xl text-xs font-bold shadow-sm inline-flex items-center gap-1.5"
            >
              <PlusCircleIcon class="h-4 w-4 text-emerald-600" />
              Paso 1: Nueva Vigencia
            </button>
            <button
              @click="seleccionarTodosPendientes"
              class="px-3 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded-xl text-xs font-bold"
            >
              Seleccionar Pendientes ({{ pendientesTempCount }})
            </button>
            <button
              @click="abrirModalSincronizarTemp"
              :disabled="selectedTempIds.length === 0"
              class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 disabled:opacity-40 text-white rounded-xl text-xs font-black shadow-md inline-flex items-center gap-1.5"
            >
              <CheckBadgeIcon class="h-4 w-4" />
              Paso 2: Sincronizar a Vigencia ({{ selectedTempIds.length }})
            </button>
          </div>
        </div>

        <!-- Filtros de Bandeja Temporal -->
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
          <div class="p-3 bg-gray-50/70 border-b border-gray-100 flex flex-wrap items-center gap-3 text-xs">
            <div class="flex items-center gap-2">
              <span class="font-bold text-gray-600">Estado:</span>
              <select v-model="filtroEstadoTemp" class="rounded-lg border-gray-300 text-xs py-1">
                <option value="TODOS">Todos ({{ proyectos_temp.length }})</option>
                <option value="PENDIENTE">Pendientes ({{ pendientesTempCount }})</option>
                <option value="SINCRONIZADO">Sincronizados ({{ sincronizadosTempCount }})</option>
              </select>
            </div>
            <div class="flex items-center gap-2">
              <span class="font-bold text-gray-600">Convocatoria:</span>
              <select v-model="filtroConvTemp" class="rounded-lg border-gray-300 text-xs py-1">
                <option value="TODAS">Todas las convocatorias</option>
                <option v-for="cid in convocatoriasEnTemp" :key="cid" :value="cid">
                  Convocatoria #{{ cid }}
                </option>
              </select>
            </div>
          </div>

          <div v-if="proyectosTempFiltrados.length === 0" class="p-8 text-center text-gray-500 text-sm">
            <InboxStackIcon class="h-8 w-8 text-gray-300 mx-auto mb-2" />
            <p>No hay postulaciones en la bandeja temporal con este filtro. Importe una convocatoria desde la pestaña <strong>1. Convocatorias Votables</strong>.</p>
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead class="bg-gray-50 border-b border-gray-200 text-gray-600 font-bold uppercase">
                <tr>
                  <th class="py-3 px-3 w-8 text-center">
                    <input
                      type="checkbox"
                      :checked="todosFiltradosSeleccionados"
                      @change="toggleSeleccionarTodosFiltrados"
                      class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
                    />
                  </th>
                  <th class="py-3 px-3">ID Post. / Conv.</th>
                  <th class="py-3 px-3">Proyecto (Editable)</th>
                  <th class="py-3 px-3">Comuna GREEN ➔ VOTA YA</th>
                  <th class="py-3 px-3">Vigencia / Evento</th>
                  <th class="py-3 px-3 text-center">Viabilidad</th>
                  <th class="py-3 px-3 text-center">Estado Sync</th>
                  <th class="py-3 px-3 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 text-gray-700">
                <tr
                  v-for="t in proyectosTempFiltrados"
                  :key="t.id"
                  :class="['hover:bg-gray-50/80', selectedTempIds.includes(t.id) ? 'bg-emerald-50/40' : '']"
                >
                  <td class="py-3 px-3 text-center">
                    <input
                      type="checkbox"
                      :value="t.id"
                      v-model="selectedTempIds"
                      class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
                    />
                  </td>
                  <td class="py-3 px-3 font-mono whitespace-nowrap">
                    <div class="font-black text-emerald-700">Post #{{ t.id_postulacion_green }}</div>
                    <div class="text-[10px] text-gray-500">Conv #{{ t.id_convocatoria_green }} ({{ t.convocatoria_estado || 'N/A' }})</div>
                  </td>
                  <td class="py-3 px-3 max-w-xs">
                    <div class="font-bold text-gray-900 flex items-center gap-1.5">
                      <span v-if="t.numero_tarjeton" class="px-1.5 py-0.5 rounded bg-slate-800 text-white text-[10px] font-mono">
                        #{{ t.numero_tarjeton }}
                      </span>
                      <span class="truncate">{{ t.nombre_proyecto || 'Sin nombre' }}</span>
                    </div>
                    <div class="text-[11px] text-gray-500 line-clamp-2 mt-0.5">{{ t.descripcion_proyecto }}</div>
                  </td>
                  <td class="py-3 px-3">
                    <div class="text-[11px] text-gray-500">
                      GREEN: <span class="font-semibold text-gray-700">#{{ t.green_comuna_id || '?' }} {{ t.green_comuna_nombre || 'Sin comuna' }}</span>
                    </div>
                    <div v-if="t.vota_comuna_id" class="text-[11px] text-emerald-700 font-bold mt-0.5">
                      ➔ {{ t.comuna_vota?.detalle || ('Subtipo #' + t.vota_comuna_id) }}
                    </div>
                    <div v-else class="text-[11px] text-rose-600 font-bold mt-0.5">
                      ⚠ Falta homologar comuna
                    </div>
                  </td>
                  <td class="py-3 px-3">
                    <div v-if="t.evento_vigencia">
                      <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 font-bold text-[10px]">
                        [ID {{ t.evento_vigencia.id }}] {{ t.evento_vigencia.nombre }}
                      </span>
                    </div>
                    <div v-else-if="t.vigencia_detectada">
                      <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold text-[10px]">
                        Detectada: {{ t.vigencia_detectada }}
                      </span>
                    </div>
                    <div v-else>
                      <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 font-bold text-[10px]">
                        Sin vigencia — asignar
                      </span>
                    </div>
                  </td>
                  <td class="py-3 px-3 text-center whitespace-nowrap">
                    <div class="font-mono font-bold text-slate-800">Ronda {{ t.viabilidad_ronda ?? '-' }}</div>
                    <span
                      :class="[
                        'px-1.5 py-0.5 rounded text-[10px] font-bold',
                        t.viabilidad_documento_generado ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'
                      ]"
                    >
                      {{ t.viabilidad_documento_generado ? 'PDF OK' : 'Sin PDF' }}
                    </span>
                  </td>
                  <td class="py-3 px-3 text-center">
                    <span
                      :class="[
                        'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase',
                        t.estado_sync === 'SINCRONIZADO' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                      ]"
                    >
                      {{ t.estado_sync }}
                    </span>
                    <div v-if="t.id_proyecto_local" class="text-[10px] text-gray-400 font-mono mt-0.5">
                      Local #{{ t.id_proyecto_local }}
                    </div>
                  </td>
                  <td class="py-3 px-3 text-right whitespace-nowrap space-x-1">
                    <button
                      @click="abrirModalEditarTemp(t)"
                      class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-lg text-[11px] font-bold inline-flex items-center gap-1"
                    >
                      <PencilSquareIcon class="h-3.5 w-3.5" />
                      Editar
                    </button>
                    <button
                      v-if="t.estado_sync !== 'SINCRONIZADO'"
                      @click="descartarTemp(t)"
                      class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded-lg text-[11px] font-bold"
                      title="Descartar de la bandeja temporal"
                    >
                      &times;
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- ======================================================== -->
      <!-- PESTAÑA 3: ESCRUTINIO, SIMULADOR Y ENVÍO PUT (PRUEBAS)   -->
      <!-- ======================================================== -->
      <div v-else-if="activeTab === 'ganadores'" class="space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-base font-bold text-gray-900">
              {{ app_pruebas ? 'Escrutinio, Simulación de Votos y Pruebas de Envío PUT' : 'Escrutinio Consolidado por Convocatoria' }}
            </h2>
            <p class="text-xs text-gray-500">
              Suma votos <strong>Virtuales + Físicos</strong><span v-if="app_pruebas"> + <strong>Simulados de Prueba</strong></span>.
              <span v-if="app_pruebas">
                Al ejecutar el <code class="bg-gray-100 px-1.5 py-0.5 rounded text-[11px]">PUT /api/v1/pp/votacion/convocatorias/{id}/resultado</code>, el estado del proyecto ganador queda marcado como enviado en VOTA YA.
              </span>
              <span v-else>
                Flujo automático activo: al finalizar el evento y cargar el escrutinio físico, el evento se cierra y el Cron (<code>pp:enviar-ganadores-programados</code>) envía los proyectos ganadores a GREEN tras 5 días de espera.
              </span>
            </p>
          </div>
          <div v-if="app_pruebas" class="flex flex-wrap items-center gap-2">
            <button
              @click="abrirModalEnviarManual"
              class="px-3 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-bold shadow-sm inline-flex items-center gap-1.5"
            >
              <PaperAirplaneIcon class="h-3.5 w-3.5" />
              Envío Manual PUT (Pruebas)
            </button>
          </div>
        </div>

        <div v-if="escrutinio_convocatorias.length === 0" class="bg-white rounded-2xl border border-gray-200 p-8 text-center text-gray-500 text-sm">
          <TrophyIcon class="h-8 w-8 text-gray-300 mx-auto mb-2" />
          <p>Aún no existen proyectos sincronizados con identificador de GREEN para consolidar escrutinio.</p>
        </div>

        <div v-else class="space-y-4">
          <div
            v-for="conv in escrutinio_convocatorias"
            :key="conv.id_convocatoria_green"
            class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden"
          >
            <!-- Cabecera de Convocatoria -->
            <div class="p-4 bg-slate-50 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
              <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="px-2 py-0.5 rounded bg-slate-900 text-white font-mono text-xs font-bold">
                    Convocatoria #{{ conv.id_convocatoria_green }}
                  </span>
                  <h3 class="font-black text-gray-900 text-sm">{{ conv.convocatoria_nombre }}</h3>
                  <span
                    :class="[
                      'px-2 py-0.5 rounded text-[10px] font-bold uppercase',
                      conv.convocatoria_estado === 'CERRADA' ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-800'
                    ]"
                  >
                    Estado GREEN: {{ conv.convocatoria_estado }}
                  </span>
                </div>
                <div class="text-xs text-gray-500 flex flex-wrap items-center gap-x-2">
                  <span>Vigencia Local: <strong class="text-gray-700">{{ conv.evento_vigencia_nombre }}</strong></span>
                  <span>·</span>
                  <span>Total Votos: <strong class="text-emerald-700">{{ conv.total_votos_convocatoria }}</strong></span>
                  <span v-if="conv.total_votos_simulados > 0" class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-bold">
                    Incluye {{ conv.total_votos_simulados }} simulados
                  </span>
                </div>
              </div>

              <div class="flex flex-wrap items-center gap-2">
                <span
                  v-if="conv.ganador_registrado_green || conv.resultado_live_green"
                  class="px-3 py-1.5 rounded-xl bg-purple-100 border border-purple-200 text-purple-900 text-xs font-bold inline-flex items-center gap-1.5"
                >
                  <CheckCircleIcon class="h-4 w-4 text-purple-700" />
                  Estado Enviado a GREEN: Postulación #{{ conv.resultado_live_green?.id_postulacion || conv.ganador_registrado_green?.id_postulacion_green }}
                </span>

                <button
                  v-if="app_pruebas && conv.total_votos_simulados > 0"
                  @click="limpiarVotosSimulados(conv.id_convocatoria_green)"
                  class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-xs font-bold"
                >
                  Limpiar Simulados ({{ conv.total_votos_simulados }})
                </button>

                <button
                  v-if="app_pruebas && conv.ganador_sugerido && !conv.hay_empate_primer_lugar"
                  @click="abrirConfirmacionGanador(conv, conv.ganador_sugerido)"
                  class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl text-xs font-black shadow-sm inline-flex items-center gap-1.5"
                >
                  <PaperAirplaneIcon class="h-3.5 w-3.5" />
                  {{ (conv.ganador_registrado_green || conv.resultado_live_green) ? 'Re-verificar PUT (Idempotente)' : 'Enviar Ganador #1 (PUT)' }}
                </button>
              </div>
            </div>

            <!-- Barra de Estado del Envío Automático por Cron (+5 días tras escrutinio físico) -->
            <div
              :class="[
                'px-4 py-2.5 border-b text-xs flex flex-wrap items-center justify-between gap-2',
                estadoCronConvocatoria(conv).clase
              ]"
            >
              <div class="flex items-center gap-2 font-semibold">
                <ClockIcon class="h-4 w-4 shrink-0" />
                <span>{{ estadoCronConvocatoria(conv).texto }}</span>
              </div>
              <div class="flex flex-wrap items-center gap-2 text-[11px] font-mono">
                <span v-if="conv.evento_estado" class="px-2 py-0.5 rounded bg-white/80 border border-current/20">
                  Evento: {{ conv.evento_estado }}
                </span>
                <span class="px-2 py-0.5 rounded bg-white/80 border border-current/20">
                  Escrutinio Físico: {{ conv.tiene_escrutinio_fisico ? 'Cargado' : 'Pendiente' }}
                </span>
                <span v-if="conv.pp_cierre_escrutinio_at" class="px-2 py-0.5 rounded bg-white/80 border border-current/20">
                  Cierre: {{ formatearFecha(conv.pp_cierre_escrutinio_at) }}
                </span>
              </div>
            </div>

            <!-- Alerta de empate o convocatoria abierta -->
            <div v-if="conv.hay_empate_primer_lugar" class="px-4 py-2.5 bg-amber-50 border-b border-amber-200 text-amber-900 text-xs font-semibold flex items-center gap-2">
              <ExclamationTriangleIcon class="h-4 w-4 text-amber-600 shrink-0" />
              <span>Existe empate en el primer lugar. Simule votos adicionales o seleccione manualmente el ganador oficial.</span>
            </div>
            <div v-if="app_pruebas && conv.convocatoria_estado !== 'CERRADA'" class="px-4 py-2 bg-sky-50 border-b border-sky-200 text-sky-900 text-[11px] flex items-center gap-2">
              <InformationCircleIcon class="h-4 w-4 text-sky-600 shrink-0" />
              <span>Regla API Gobtech: La convocatoria debe estar en estado <strong>CERRADA</strong> en GREEN para aceptar el PUT del ganador (de lo contrario devolverá HTTP 409 <code>CONVOCATORIA_NO_CERRADA</code>).</span>
            </div>

            <!-- Tabla de Proyectos Rankeados -->
            <div class="overflow-x-auto">
              <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-gray-50 border-b border-gray-100 text-gray-500 font-bold uppercase text-[11px]">
                  <tr>
                    <th class="py-2.5 px-4">Pos.</th>
                    <th class="py-2.5 px-4">ID Post. GREEN</th>
                    <th class="py-2.5 px-4">Proyecto y Estado PP</th>
                    <th class="py-2.5 px-4">Comuna</th>
                    <th class="py-2.5 px-4 text-center">Virtuales</th>
                    <th class="py-2.5 px-4 text-center">Físicos</th>
                    <th v-if="app_pruebas || conv.total_votos_simulados > 0" class="py-2.5 px-4 text-center text-amber-700">Simulados</th>
                    <th class="py-2.5 px-4 text-center">Total</th>
                    <th class="py-2.5 px-4 text-right">{{ app_pruebas ? 'Simular / PUT' : 'Presentación' }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr
                    v-for="(p, idx) in conv.proyectos"
                    :key="p.id_proyecto_local"
                    :class="[idx === 0 && p.total_votos > 0 ? 'bg-emerald-50/40' : 'hover:bg-gray-50']"
                  >
                    <td class="py-2.5 px-4 font-black text-slate-900">
                      <span
                        :class="[
                          'inline-flex items-center justify-center w-6 h-6 rounded-full text-[11px]',
                          idx === 0 && p.total_votos > 0 ? 'bg-amber-400 text-slate-900' : 'bg-gray-100 text-gray-600'
                        ]"
                      >
                        {{ idx + 1 }}
                      </span>
                    </td>
                    <td class="py-2.5 px-4 font-mono font-black text-emerald-700">
                      #{{ p.id_postulacion_green }}
                    </td>
                    <td class="py-2.5 px-4 font-semibold text-gray-900">
                      <div>
                        <span v-if="p.numero_tarjeton" class="text-[10px] font-mono bg-gray-100 px-1.5 py-0.5 rounded mr-1">T#{{ p.numero_tarjeton }}</span>
                        {{ p.nombre }}
                      </div>
                      <div v-if="p.es_ganadora_green" class="mt-1 flex flex-wrap items-center gap-1.5">
                        <span class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-900 border border-purple-200 text-[10px] font-black">
                          ✓ ESTADO ENVIADO Y CAMBIADO: GANADOR
                        </span>
                        <span v-if="p.ganador_registrado_en" class="text-[10px] text-gray-500 font-mono">
                          {{ formatearFecha(p.ganador_registrado_en) }}
                        </span>
                      </div>
                    </td>
                    <td class="py-2.5 px-4 text-gray-600">{{ p.comuna }}</td>
                    <td class="py-2.5 px-4 text-center font-mono">{{ p.votos_virtuales }}</td>
                    <td class="py-2.5 px-4 text-center font-mono">{{ p.votos_fisicos }}</td>
                    <td v-if="app_pruebas || conv.total_votos_simulados > 0" class="py-2.5 px-4 text-center font-mono font-bold text-amber-700">
                      {{ p.votos_simulados || 0 }}
                    </td>
                    <td class="py-2.5 px-4 text-center font-mono font-black text-sm text-slate-900">{{ p.total_votos }}</td>
                    <td class="py-2.5 px-4 text-right whitespace-nowrap space-x-1">
                      <a
                        :href="route('preview-votacion', p.id_proyecto_local)"
                        target="_blank"
                        class="px-2 py-1 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded-lg text-[11px] font-bold inline-block"
                        title="Abrir presentación del proyecto"
                      >
                        Ver Proyecto
                      </a>
                      <template v-if="app_pruebas">
                        <button
                          @click="simularVotoRapido(conv, p, 1)"
                          :disabled="procesando"
                          class="px-2 py-1 bg-amber-100 hover:bg-amber-200 text-amber-900 rounded-lg text-[11px] font-black"
                          title="Simular +1 voto de prueba"
                        >
                          +1
                        </button>
                        <button
                          @click="abrirModalSimularVotos(conv, p)"
                          :disabled="procesando"
                          class="px-2 py-1 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-[11px] font-bold"
                          title="Simular cantidad personalizada de votos"
                        >
                          Simular
                        </button>
                        <button
                          @click="abrirConfirmacionGanador(conv, p)"
                          class="px-2.5 py-1 bg-purple-700 hover:bg-purple-800 text-white rounded-lg text-[11px] font-bold"
                        >
                          PUT
                        </button>
                      </template>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <!-- ======================================================== -->
      <!-- PESTAÑA 4: PROYECTOS ACTIVOS EN VOTA YA (`proyectos`)    -->
      <!-- ======================================================== -->
      <div v-else-if="activeTab === 'proyectos'" class="space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
          <div class="p-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-base font-bold text-gray-900">Proyectos Sincronizados en Tarjetón (`proyectos`)</h2>
            <span class="text-xs text-gray-500 font-medium">Total: {{ proyectos_sincronizados.total || 0 }} proyectos</span>
          </div>

          <div v-if="!proyectos_sincronizados.data || proyectos_sincronizados.data.length === 0" class="p-8 text-center text-gray-500 text-sm">
            <p>Aún no se han sincronizado proyectos a ninguna vigencia. Use la pestaña <strong>2. Bandeja Temporal</strong>.</p>
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead class="bg-gray-50 border-b border-gray-200 text-gray-600 font-bold uppercase">
                <tr>
                  <th class="py-3 px-4">ID Local</th>
                  <th class="py-3 px-4">ID Post. / Conv.</th>
                  <th class="py-3 px-4 text-center">Tarjetón</th>
                  <th class="py-3 px-4">Detalle del Proyecto</th>
                  <th class="py-3 px-4">Vigencia(s)</th>
                  <th class="py-3 px-4">Comuna (Subtipo)</th>
                  <th class="py-3 px-4">Estado PP / Envío</th>
                  <th class="py-3 px-4 text-right">Presentación</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 text-gray-700">
                <tr v-for="p in proyectos_sincronizados.data" :key="p.id" class="hover:bg-gray-50">
                  <td class="py-3 px-4 font-mono font-bold text-gray-900">#{{ p.id }}</td>
                  <td class="py-3 px-4 font-mono">
                    <div class="font-black text-emerald-700">Post #{{ p.id_postulacion_green }}</div>
                    <div class="text-[10px] text-gray-400">Conv #{{ p.id_convocatoria_green }}</div>
                  </td>
                  <td class="py-3 px-4 font-mono font-bold text-center">{{ p.numero_tarjeton }}</td>
                  <td class="py-3 px-4 font-semibold text-gray-900 max-w-sm">
                    <div>{{ p.detalle }}</div>
                    <div class="text-[11px] text-gray-400 truncate">{{ p.descripcion }}</div>
                  </td>
                  <td class="py-3 px-4">
                    <div class="flex flex-wrap gap-1">
                      <span
                        v-for="hp in (p.hash_proyectos || [])"
                        :key="hp.id"
                        class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 text-[10px] font-bold"
                      >
                        {{ hp.evento?.nombre || ('Evento #' + hp.id_evento) }}
                      </span>
                    </div>
                  </td>
                  <td class="py-3 px-4 text-gray-600">
                    {{ p.parametro_detalle?.detalle || ('Subtipo #' + p.subtipo) }}
                  </td>
                  <td class="py-3 px-4">
                    <div v-if="p.estado_green === 'GANADOR' || p.pp_temp?.es_ganadora_green" class="space-y-0.5">
                      <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-purple-100 text-purple-900 border border-purple-200 inline-block">
                        ✓ Enviado: GANADOR
                      </span>
                      <div v-if="p.pp_temp?.ganador_registrado_en" class="text-[10px] text-gray-500 font-mono">
                        {{ formatearFecha(p.pp_temp.ganador_registrado_en) }}
                      </div>
                    </div>
                    <span v-else class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800">
                      {{ p.estado_green || 'VIABLE' }}
                    </span>
                  </td>
                  <td class="py-3 px-4 text-right">
                    <a
                      :href="route('preview-votacion', p.id)"
                      target="_blank"
                      class="px-2.5 py-1 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded-lg text-[11px] font-bold inline-block"
                    >
                      Ver Presentación
                    </a>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- ======================================================== -->
      <!-- PESTAÑA 5: LOGS Y AUDITORÍA DE DESPACHOS                 -->
      <!-- ======================================================== -->
      <div v-else-if="activeTab === 'logs'" class="space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
          <div class="p-4 border-b border-gray-100 flex items-center justify-between">
            <div>
              <h2 class="text-base font-bold text-gray-900">Auditoría de Transacciones con GREEN / Gobtech</h2>
              <p class="text-xs text-gray-500">Registro completo de lecturas, sincronizaciones y envíos PUT con <code>X-Request-Id</code> y reintentos idempotentes.</p>
            </div>
          </div>

          <div v-if="!logs.data || logs.data.length === 0" class="p-8 text-center text-gray-500 text-sm">
            <p>No se registran transacciones aún.</p>
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead class="bg-gray-50 border-b border-gray-200 text-gray-600 font-bold uppercase">
                <tr>
                  <th class="py-3 px-4">Fecha</th>
                  <th class="py-3 px-4">Tipo</th>
                  <th class="py-3 px-4">Conv. / Post.</th>
                  <th class="py-3 px-4">Método / Endpoint / Request-ID</th>
                  <th class="py-3 px-4 text-center">HTTP</th>
                  <th class="py-3 px-4 text-center">Estado</th>
                  <th class="py-3 px-4 text-right">Acción</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 text-gray-700">
                <tr v-for="l in logs.data" :key="l.id" class="hover:bg-gray-50">
                  <td class="py-3 px-4 font-mono text-[11px] text-gray-500 whitespace-nowrap">
                    {{ formatearFecha(l.created_at) }}
                  </td>
                  <td class="py-3 px-4">
                    <span
                      :class="[
                        'px-2 py-0.5 rounded text-[10px] font-bold',
                        l.tipo === 'OUTBOUND_RESULTADOS' ? 'bg-purple-100 text-purple-800' :
                        l.tipo === 'WEBHOOK' ? 'bg-amber-100 text-amber-800' :
                        'bg-sky-100 text-sky-800'
                      ]"
                    >
                      {{ l.tipo }}
                    </span>
                  </td>
                  <td class="py-3 px-4 font-mono font-bold whitespace-nowrap">
                    <div>{{ l.id_convocatoria_green ? 'Conv #' + l.id_convocatoria_green : 'N/A' }}</div>
                    <div v-if="l.id_postulacion_green" class="text-[10px] text-emerald-700">Post #{{ l.id_postulacion_green }}</div>
                  </td>
                  <td class="py-3 px-4 font-mono text-[11px] max-w-md">
                    <div class="truncate">
                      <span class="font-bold text-slate-900">{{ l.metodo }}</span>
                      <span class="text-gray-500 ml-1">{{ l.endpoint }}</span>
                    </div>
                    <div v-if="l.request_id" class="text-[10px] text-indigo-700">X-Request-Id: {{ l.request_id }}</div>
                    <div v-if="l.ultimo_error" class="text-[10px] text-rose-600 truncate mt-0.5">{{ l.ultimo_error }}</div>
                  </td>
                  <td class="py-3 px-4 text-center font-mono font-bold">
                    <span :class="(l.http_status === 200 || l.http_status === 201) ? 'text-emerald-700' : (l.http_status === 409 || l.http_status === 422) ? 'text-amber-600' : 'text-rose-600'">
                      {{ l.http_status || 'NET' }}
                    </span>
                  </td>
                  <td class="py-3 px-4 text-center">
                    <span
                      :class="[
                        'px-2 py-0.5 rounded text-[10px] font-bold uppercase',
                        l.estado === 'EXITOSO' ? 'bg-emerald-100 text-emerald-800' :
                        l.estado === 'REINTENTANDO' ? 'bg-amber-100 text-amber-800 animate-pulse' :
                        'bg-rose-100 text-rose-800'
                      ]"
                    >
                      {{ l.estado }}
                    </span>
                  </td>
                  <td class="py-3 px-4 text-right">
                    <button
                      v-if="app_pruebas && l.estado !== 'EXITOSO' && l.tipo === 'OUTBOUND_RESULTADOS'"
                      @click="reintentarLog(l.id)"
                      class="px-2.5 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-[11px] font-bold shadow-sm"
                    >
                      Reintentar PUT
                    </button>
                    <span v-else class="text-gray-400 italic text-[11px]">{{ l.estado === 'EXITOSO' ? 'OK' : 'Solo pruebas' }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- ======================================================== -->
      <!-- PESTAÑA 6: HOMOLOGACIÓN TERRITORIAL                      -->
      <!-- ======================================================== -->
      <div v-else-if="activeTab === 'homologacion'" class="space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
          <div class="p-4 border-b border-gray-100">
            <h2 class="text-base font-bold text-gray-900">Homologación de Comunas y Corregimientos</h2>
            <p class="text-xs text-gray-500">Equivalencia entre <code>dir_comunas</code> de GREEN y <code>parametros_detalle (com01)</code> de VOTA YA. Puede ajustar manualmente cualquier comuna.</p>
          </div>

          <div v-if="homologaciones.length === 0" class="p-8 text-center text-gray-500 text-sm">
            <p>Las comunas se registrarán automáticamente al importar convocatorias desde GREEN.</p>
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead class="bg-gray-50 border-b border-gray-200 text-gray-600 font-bold uppercase">
                <tr>
                  <th class="py-3 px-4">ID GREEN</th>
                  <th class="py-3 px-4">Comuna GREEN</th>
                  <th class="py-3 px-4">Tipo</th>
                  <th class="py-3 px-4">Comuna VOTA YA (com01)</th>
                  <th class="py-3 px-4 text-center">Estado</th>
                  <th class="py-3 px-4 text-right">Guardar</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 text-gray-700">
                <tr v-for="h in homologaciones" :key="h.id" class="hover:bg-gray-50">
                  <td class="py-3 px-4 font-mono font-bold text-slate-800">#{{ h.green_comuna_id }}</td>
                  <td class="py-3 px-4 font-semibold text-gray-900">{{ h.green_nombre }}</td>
                  <td class="py-3 px-4">{{ h.green_tipo || 'N/A' }}</td>
                  <td class="py-3 px-4">
                    <select
                      v-model="homologacionEdits[h.id]"
                      class="w-full max-w-xs text-xs rounded-lg border-gray-300 py-1"
                    >
                      <option :value="null">-- Seleccionar comuna en VOTA YA --</option>
                      <option v-for="cv in comunas_vota" :key="cv.id" :value="cv.id">
                        [#{{ cv.id }}] {{ cv.detalle }}
                      </option>
                    </select>
                  </td>
                  <td class="py-3 px-4 text-center">
                    <span
                      :class="[
                        'px-2 py-0.5 rounded text-[10px] font-bold uppercase',
                        h.vota_comuna_id ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                      ]"
                    >
                      {{ h.vota_comuna_id ? (h.homologado_manual ? 'Manual' : 'Auto') : 'Pendiente' }}
                    </span>
                  </td>
                  <td class="py-3 px-4 text-right">
                    <button
                      @click="guardarHomologacion(h.id)"
                      :disabled="!homologacionEdits[h.id]"
                      class="px-3 py-1 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white rounded-lg text-[11px] font-bold"
                    >
                      Guardar
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- ================================================================ -->
    <!-- MODAL 1: IMPORTAR POSTULACIONES VIABLES A BANDEJA TEMPORAL       -->
    <!-- ================================================================ -->
    <div v-if="modalImportarVisible" class="fixed inset-0 z-50 bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden">
        <div class="bg-slate-900 p-4 text-white flex justify-between items-center border-b-2 border-emerald-500">
          <h3 class="font-bold text-sm">Importar Postulaciones Viables a Temp</h3>
          <button @click="modalImportarVisible = false" class="text-gray-400 hover:text-white font-bold text-lg">&times;</button>
        </div>
        <form @submit.prevent="ejecutarImportarTemp" class="p-6 space-y-4 text-xs">
          <div v-if="convocatoriaSeleccionada">
            <label class="block font-bold text-gray-700 uppercase mb-1">Convocatoria GREEN #{{ convocatoriaSeleccionada.id }}</label>
            <div class="p-2.5 bg-gray-50 border rounded-xl text-gray-900 font-semibold">
              {{ convocatoriaSeleccionada.nombre }}
            </div>
            <div class="mt-2 flex items-center gap-2 text-[11px]">
              <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">
                {{ convocatoriaSeleccionada.total_viables ?? 0 }} viables
              </span>
              <span v-if="convocatoriaSeleccionada.vigencia_detectada" class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-800 font-bold">
                Vigencia detectada: {{ convocatoriaSeleccionada.vigencia_detectada }}
              </span>
              <span v-else class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                Sin vigencia explícita
              </span>
            </div>
          </div>
          <div v-else>
            <label class="block font-bold text-gray-700 uppercase mb-1">ID de Convocatoria GREEN (*)</label>
            <input type="number" v-model="formImportar.id_convocatoria" required placeholder="Ej: 36" class="w-full text-xs rounded-xl border-gray-300" />
          </div>

          <div class="p-3 rounded-xl bg-sky-50 border border-sky-200 text-sky-900 text-[11px] space-y-1">
            <p class="font-bold">Flujo recomendado (Tabla Temporal):</p>
            <p>Las postulaciones se guardarán primero en <code>pp_proyectos_temp</code> con su <code>id_postulacion</code>. Así podrá editar los nombres/descripciones (si llegan <code>null</code>) y luego asignarlas a la vigencia.</p>
          </div>

          <label class="flex items-start gap-2 cursor-pointer">
            <input type="checkbox" v-model="formImportar.auto_sincronizar" class="rounded border-gray-300 text-emerald-600 mt-0.5" />
            <span class="text-gray-700">
              <strong>Sincronizar inmediatamente si trae vigencia</strong> (crea el Evento Hijo de la vigencia y asigna los proyectos en un solo paso).
            </span>
          </label>

          <div v-if="formImportar.auto_sincronizar">
            <label class="block font-bold text-gray-700 uppercase mb-1">Vigencia destino (Opcional)</label>
            <select v-model="formImportar.id_evento_vigencia" class="w-full text-xs rounded-xl border-gray-300">
              <option :value="null">-- Crear automáticamente según vigencia detectada --</option>
              <option v-for="ev in eventos_padre" :key="ev.id" :value="ev.id">
                [ID {{ ev.id }}] {{ ev.nombre }} ({{ ev.estado }})
              </option>
            </select>
          </div>

          <div class="pt-3 border-t flex justify-end gap-2">
            <button type="button" @click="modalImportarVisible = false" class="px-4 py-2 text-gray-600 font-bold">Cancelar</button>
            <button type="submit" :disabled="procesando" class="px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-xl shadow-md disabled:opacity-50">
              {{ procesando ? 'Importando...' : 'Importar Postulaciones' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ================================================================ -->
    <!-- MODAL 2: EDITAR REGISTRO EN TABLA TEMPORAL                       -->
    <!-- ================================================================ -->
    <div v-if="modalEditarTempVisible" class="fixed inset-0 z-50 bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-gray-100 overflow-hidden">
        <div class="bg-slate-900 p-4 text-white flex justify-between items-center border-b-2 border-emerald-500">
          <h3 class="font-bold text-sm">Editar Postulación Temporal #{{ formEditarTemp.id_postulacion_green }}</h3>
          <button @click="modalEditarTempVisible = false" class="text-gray-400 hover:text-white font-bold text-lg">&times;</button>
        </div>
        <form @submit.prevent="guardarEditarTemp" class="p-6 space-y-4 text-xs">
          <div>
            <label class="block font-bold text-gray-700 uppercase mb-1">Nombre del Proyecto en Tarjetón (*)</label>
            <input type="text" v-model="formEditarTemp.nombre_proyecto" required class="w-full text-xs rounded-xl border-gray-300" />
          </div>

          <div>
            <label class="block font-bold text-gray-700 uppercase mb-1">Descripción del Proyecto</label>
            <textarea v-model="formEditarTemp.descripcion_proyecto" rows="3" class="w-full text-xs rounded-xl border-gray-300"></textarea>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-bold text-gray-700 uppercase mb-1">Comuna / Corregimiento VOTA YA</label>
              <select v-model="formEditarTemp.vota_comuna_id" class="w-full text-xs rounded-xl border-gray-300">
                <option :value="null">-- Sin asignar --</option>
                <option v-for="cv in comunas_vota" :key="cv.id" :value="cv.id">
                  [#{{ cv.id }}] {{ cv.detalle }}
                </option>
              </select>
            </div>
            <div>
              <label class="block font-bold text-gray-700 uppercase mb-1">Número de Tarjetón</label>
              <input type="number" min="1" v-model="formEditarTemp.numero_tarjeton" placeholder="Auto" class="w-full text-xs rounded-xl border-gray-300" />
            </div>
          </div>

          <div class="pt-3 border-t flex justify-end gap-2">
            <button type="button" @click="modalEditarTempVisible = false" class="px-4 py-2 text-gray-600 font-bold">Cancelar</button>
            <button type="submit" :disabled="procesando" class="px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-xl shadow-md disabled:opacity-50">
              {{ procesando ? 'Guardando...' : 'Guardar Cambios' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ================================================================ -->
    <!-- MODAL 3: CREAR NUEVA VIGENCIA (EVENTO HIJO)                      -->
    <!-- ================================================================ -->
    <div v-if="modalCrearVigenciaVisible" class="fixed inset-0 z-50 bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden">
        <div class="bg-slate-900 p-4 text-white flex justify-between items-center border-b-2 border-emerald-500">
          <h3 class="font-bold text-sm">Paso 1: Crear Vigencia (Evento Hijo de PP)</h3>
          <button @click="modalCrearVigenciaVisible = false" class="text-gray-400 hover:text-white font-bold text-lg">&times;</button>
        </div>
        <form @submit.prevent="ejecutarCrearVigencia" class="p-6 space-y-4 text-xs">
          <div>
            <label class="block font-bold text-gray-700 uppercase mb-1">Nombre de la Vigencia (*)</label>
            <input type="text" v-model="formCrearVigencia.nombre" required placeholder="Ej: Presupuesto Participativo 2027" class="w-full text-xs rounded-xl border-gray-300" />
          </div>
          <div>
            <label class="block font-bold text-gray-700 uppercase mb-1">Descripción</label>
            <textarea v-model="formCrearVigencia.descripcion" rows="2" class="w-full text-xs rounded-xl border-gray-300"></textarea>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-bold text-gray-700 uppercase mb-1">Fecha Inicio</label>
              <input type="date" v-model="formCrearVigencia.fecha_inicio" class="w-full text-xs rounded-xl border-gray-300" />
            </div>
            <div>
              <label class="block font-bold text-gray-700 uppercase mb-1">Fecha Fin</label>
              <input type="date" v-model="formCrearVigencia.fecha_fin" class="w-full text-xs rounded-xl border-gray-300" />
            </div>
          </div>
          <p class="text-[11px] text-gray-500">
            Se creará como Evento Hijo vinculado automáticamente al Evento Padre <strong>Presupuesto Participativo</strong> en <code>hash_eventos_hijos</code>.
          </p>
          <div class="pt-3 border-t flex justify-end gap-2">
            <button type="button" @click="modalCrearVigenciaVisible = false" class="px-4 py-2 text-gray-600 font-bold">Cancelar</button>
            <button type="submit" :disabled="procesando" class="px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-xl shadow-md disabled:opacity-50">
              {{ procesando ? 'Creando...' : 'Crear Vigencia' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ================================================================ -->
    <!-- MODAL 4: SINCRONIZAR TEMPORALES A VIGENCIA (PASO 1 + PASO 2)     -->
    <!-- ================================================================ -->
    <div v-if="modalSincronizarTempVisible" class="fixed inset-0 z-50 bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-gray-100 overflow-hidden">
        <div class="bg-slate-900 p-4 text-white flex justify-between items-center border-b-2 border-emerald-500">
          <h3 class="font-bold text-sm">Sincronizar {{ selectedTempIds.length }} Proyecto(s) a Vigencia</h3>
          <button @click="modalSincronizarTempVisible = false" class="text-gray-400 hover:text-white font-bold text-lg">&times;</button>
        </div>
        <form @submit.prevent="ejecutarSincronizarTemp" class="p-6 space-y-4 text-xs">
          <div class="space-y-2">
            <label class="block font-bold text-gray-700 uppercase">¿Cómo desea asignar la Vigencia (Evento Hijo)?</label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <button
                type="button"
                @click="formSincronizarTemp.modo_vigencia = 'existente'"
                :class="[
                  'p-3 rounded-xl border text-left transition-all',
                  formSincronizarTemp.modo_vigencia === 'existente' ? 'border-emerald-600 bg-emerald-50 ring-2 ring-emerald-200' : 'border-gray-200 hover:bg-gray-50'
                ]"
              >
                <div class="font-bold text-gray-900">Vigencia / Evento Existente</div>
                <div class="text-[11px] text-gray-500">Asignar a un evento ya creado en VOTA YA.</div>
              </button>
              <button
                type="button"
                @click="formSincronizarTemp.modo_vigencia = 'nueva'"
                :class="[
                  'p-3 rounded-xl border text-left transition-all',
                  formSincronizarTemp.modo_vigencia === 'nueva' ? 'border-emerald-600 bg-emerald-50 ring-2 ring-emerald-200' : 'border-gray-200 hover:bg-gray-50'
                ]"
              >
                <div class="font-bold text-gray-900">Crear Vigencia y Asignar</div>
                <div class="text-[11px] text-gray-500">Paso 1 crea el Evento Hijo, Paso 2 vincula los proyectos.</div>
              </button>
            </div>
          </div>

          <div v-if="formSincronizarTemp.modo_vigencia === 'existente'">
            <label class="block font-bold text-gray-700 uppercase mb-1">Seleccione la Vigencia / Evento Destino (*)</label>
            <select v-model="formSincronizarTemp.id_evento_vigencia" required class="w-full text-xs rounded-xl border-gray-300">
              <option :value="null">-- Seleccione un evento --</option>
              <option v-for="ev in eventos_padre" :key="ev.id" :value="ev.id">
                [ID {{ ev.id }}] {{ ev.nombre }} ({{ ev.estado }})
              </option>
            </select>
          </div>

          <div v-else-if="formSincronizarTemp.modo_vigencia === 'nueva'" class="space-y-3 p-3 bg-gray-50 rounded-xl border border-gray-200">
            <div>
              <label class="block font-bold text-gray-700 uppercase mb-1">Nombre de la Nueva Vigencia (*)</label>
              <input type="text" v-model="formSincronizarTemp.nueva_vigencia_nombre" required placeholder="Ej: Presupuesto Participativo 2027" class="w-full text-xs rounded-xl border-gray-300" />
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block font-bold text-gray-700 uppercase mb-1">Fecha Inicio</label>
                <input type="date" v-model="formSincronizarTemp.nueva_vigencia_fecha_inicio" class="w-full text-xs rounded-xl border-gray-300" />
              </div>
              <div>
                <label class="block font-bold text-gray-700 uppercase mb-1">Fecha Fin</label>
                <input type="date" v-model="formSincronizarTemp.nueva_vigencia_fecha_fin" class="w-full text-xs rounded-xl border-gray-300" />
              </div>
            </div>
          </div>

          <p class="text-[11px] text-gray-500">
            Cada proyecto se guardará en <code>proyectos</code> con su <code>id_postulacion_green</code> y <code>subtipo</code> (comuna), y se vinculará en <code>hash_proyectos</code> a la vigencia elegida.
          </p>

          <div class="pt-3 border-t flex justify-end gap-2">
            <button type="button" @click="modalSincronizarTempVisible = false" class="px-4 py-2 text-gray-600 font-bold">Cancelar</button>
            <button type="submit" :disabled="procesando" class="px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-xl shadow-md disabled:opacity-50">
              {{ procesando ? 'Sincronizando...' : 'Confirmar Sincronización' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ================================================================ -->
    <!-- MODAL 5: CONFIRMAR Y ENVIAR GANADOR ÚNICO (PUT OFICIAL - PRUEBAS)-->
    <!-- ================================================================ -->
    <div v-if="app_pruebas && modalEnviarGanadorVisible" class="fixed inset-0 z-50 bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden">
        <div class="bg-slate-900 p-4 text-white flex justify-between items-center border-b-2 border-purple-500">
          <h3 class="font-bold text-sm">Registrar Ganador en Gobtech (PUT)</h3>
          <button @click="modalEnviarGanadorVisible = false" class="text-gray-400 hover:text-white font-bold text-lg">&times;</button>
        </div>
        <form @submit.prevent="ejecutarEnvioGanador" class="p-6 space-y-4 text-xs">
          <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px]">
            <strong>Atención (Contrato Inmutable):</strong> GREEN acepta un <strong>único ganador por convocatoria</strong> y <strong>NO permite reemplazarlo ni eliminarlo</strong> una vez registrado (repetir el mismo ganador es idempotente y devuelve HTTP 200).
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-bold text-gray-700 uppercase mb-1">ID Convocatoria (*)</label>
              <input type="number" v-model="formEnvio.id_convocatoria" required class="w-full text-xs rounded-xl border-gray-300 font-mono" />
            </div>
            <div>
              <label class="block font-bold text-gray-700 uppercase mb-1">ID Postulación Ganadora (*)</label>
              <input type="number" v-model="formEnvio.id_postulacion" required class="w-full text-xs rounded-xl border-gray-300 font-mono" />
            </div>
          </div>

          <div v-if="ganadorResumen" class="p-3 bg-gray-50 border rounded-xl space-y-1">
            <div class="font-bold text-gray-900">{{ ganadorResumen.nombre }}</div>
            <div class="text-[11px] text-gray-600">
              Comuna: <strong>{{ ganadorResumen.comuna }}</strong> · Total Votos: <strong class="text-emerald-700">{{ ganadorResumen.total_votos }}</strong>
            </div>
          </div>

          <div class="p-2.5 bg-slate-900 text-emerald-300 rounded-xl font-mono text-[10px] space-y-1">
            <div>PUT {{ config.base_url }}/votacion/convocatorias/{{ formEnvio.id_convocatoria || '{id}' }}/resultado</div>
            <div>Body: { "id_postulacion": {{ formEnvio.id_postulacion || 0 }} }</div>
          </div>

          <div class="pt-3 border-t flex justify-end gap-2">
            <button type="button" @click="modalEnviarGanadorVisible = false" class="px-4 py-2 text-gray-600 font-bold">Cancelar</button>
            <button type="submit" :disabled="procesando" class="px-5 py-2.5 bg-purple-700 hover:bg-purple-800 text-white font-bold rounded-xl shadow-md disabled:opacity-50">
              {{ procesando ? 'Enviando PUT...' : 'Confirmar y Enviar Ganador' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ================================================================ -->
    <!-- MODAL 6: SIMULAR VOTOS DE PRUEBA (SOLO APP_PRUEBAS=true)         -->
    <!-- ================================================================ -->
    <div v-if="app_pruebas && modalSimularVotosVisible" class="fixed inset-0 z-50 bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-gray-100 overflow-hidden">
        <div class="bg-slate-900 p-4 text-white flex justify-between items-center border-b-2 border-amber-400">
          <h3 class="font-bold text-sm flex items-center gap-1.5">
            <BeakerIcon class="h-4 w-4 text-amber-300" />
            Simulador de Votos (APP_PRUEBAS=true)
          </h3>
          <button @click="modalSimularVotosVisible = false" class="text-gray-400 hover:text-white font-bold text-lg">&times;</button>
        </div>
        <form @submit.prevent="ejecutarSimularVotos" class="p-6 space-y-4 text-xs">
          <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-900 text-[11px]">
            Los votos generados aquí se marcan como <code>SIMULACION_PP</code> y pueden eliminarse en 1 clic sin afectar votos reales.
          </div>

          <div v-if="proyectoSimulacion" class="p-3 bg-gray-50 border rounded-xl space-y-1">
            <div class="font-bold text-gray-900">{{ proyectoSimulacion.nombre }}</div>
            <div class="text-[11px] text-gray-600">
              Postulación PP: <strong>#{{ proyectoSimulacion.id_postulacion_green }}</strong> ·
              Votos actuales: <strong>{{ proyectoSimulacion.total_votos }}</strong>
            </div>
          </div>

          <div>
            <label class="block font-bold text-gray-700 uppercase mb-1">Cantidad de Votos a Simular (1 - 500)</label>
            <input type="number" min="1" max="500" v-model="formSimular.cantidad" required class="w-full text-xs rounded-xl border-gray-300 font-mono" />
            <div class="flex gap-2 mt-2">
              <button type="button" v-for="n in [1, 5, 10, 25, 50]" :key="n" @click="formSimular.cantidad = n" class="px-2.5 py-1 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 font-bold text-[11px]">
                +{{ n }}
              </button>
            </div>
          </div>

          <div class="pt-3 border-t flex justify-end gap-2">
            <button type="button" @click="modalSimularVotosVisible = false" class="px-4 py-2 text-gray-600 font-bold">Cancelar</button>
            <button type="submit" :disabled="procesando" class="px-5 py-2.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl shadow-md disabled:opacity-50">
              {{ procesando ? 'Simulando...' : 'Inyectar Votos Simulados' }}
            </button>
          </div>
        </form>
      </div>
    </div>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
  BuildingLibraryIcon,
  DocumentDuplicateIcon,
  ClockIcon,
  MapPinIcon,
  ArrowPathIcon,
  ArrowDownTrayIcon,
  PaperAirplaneIcon,
  CheckCircleIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  InboxStackIcon,
  TrophyIcon,
  PencilSquareIcon,
  PlusCircleIcon,
  CheckBadgeIcon,
  BeakerIcon,
} from '@heroicons/vue/24/solid';

const page = usePage();

const props = defineProps({
  app_pruebas: { type: Boolean, default: false },
  ultimo_put: { type: Object, default: null },
  conexion_ok: Boolean,
  conexion_error: String,
  conexion_endpoint: String,
  conexion_status: Number,
  convocatorias: { type: Array, default: () => [] },
  proyectos_temp: { type: Array, default: () => [] },
  proyectos_sincronizados: { type: Object, default: () => ({ data: [], total: 0 }) },
  escrutinio_convocatorias: { type: Array, default: () => [] },
  logs: { type: Object, default: () => ({ data: [], total: 0 }) },
  homologaciones: { type: Array, default: () => [] },
  comunas_vota: { type: Array, default: () => [] },
  eventos_padre: { type: Array, default: () => [] },
  config: { type: Object, default: () => ({}) },
});

const activeTab = ref('convocatorias');
const procesando = ref(false);

const evidenciaPutActiva = computed(() => {
  return page.props.flash?.put_verificacion || props.ultimo_put || null;
});

// Filtros y selección de Bandeja Temporal
const filtroEstadoTemp = ref('TODOS');
const filtroConvTemp = ref('TODAS');
const selectedTempIds = ref([]);

const pendientesTempCount = computed(() =>
  props.proyectos_temp.filter((t) => t.estado_sync === 'PENDIENTE').length
);
const sincronizadosTempCount = computed(() =>
  props.proyectos_temp.filter((t) => t.estado_sync === 'SINCRONIZADO').length
);
const convocatoriasEnTemp = computed(() => {
  const ids = new Set(props.proyectos_temp.map((t) => t.id_convocatoria_green));
  return Array.from(ids).sort((a, b) => b - a);
});

const proyectosTempFiltrados = computed(() => {
  return props.proyectos_temp.filter((t) => {
    const matchEstado = filtroEstadoTemp.value === 'TODOS' || t.estado_sync === filtroEstadoTemp.value;
    const matchConv = filtroConvTemp.value === 'TODAS' || t.id_convocatoria_green == filtroConvTemp.value;
    return matchEstado && matchConv;
  });
});

const todosFiltradosSeleccionados = computed(() => {
  if (proyectosTempFiltrados.value.length === 0) return false;
  return proyectosTempFiltrados.value.every((t) => selectedTempIds.value.includes(t.id));
});

const toggleSeleccionarTodosFiltrados = () => {
  if (todosFiltradosSeleccionados.value) {
    selectedTempIds.value = [];
  } else {
    selectedTempIds.value = proyectosTempFiltrados.value.map((t) => t.id);
  }
};

const seleccionarTodosPendientes = () => {
  selectedTempIds.value = props.proyectos_temp
    .filter((t) => t.estado_sync === 'PENDIENTE')
    .map((t) => t.id);
};

// Homologaciones editables
const homologacionEdits = ref({});
watch(
  () => props.homologaciones,
  (lista) => {
    const mapa = {};
    (lista || []).forEach((h) => {
      mapa[h.id] = h.vota_comuna_id || null;
    });
    homologacionEdits.value = mapa;
  },
  { immediate: true }
);

// Modales
const modalImportarVisible = ref(false);
const convocatoriaSeleccionada = ref(null);
const formImportar = ref({
  id_convocatoria: null,
  auto_sincronizar: false,
  id_evento_vigencia: null,
});

const modalEditarTempVisible = ref(false);
const formEditarTemp = ref({
  id: null,
  id_postulacion_green: null,
  nombre_proyecto: '',
  descripcion_proyecto: '',
  vota_comuna_id: null,
  numero_tarjeton: null,
});

const modalCrearVigenciaVisible = ref(false);
const formCrearVigencia = ref({
  nombre: '',
  descripcion: '',
  fecha_inicio: '',
  fecha_fin: '',
});

const modalSincronizarTempVisible = ref(false);
const formSincronizarTemp = ref({
  modo_vigencia: 'existente',
  id_evento_vigencia: null,
  nueva_vigencia_nombre: '',
  nueva_vigencia_fecha_inicio: '',
  nueva_vigencia_fecha_fin: '',
});

const modalEnviarGanadorVisible = ref(false);
const ganadorResumen = ref(null);
const formEnvio = ref({
  id_convocatoria: null,
  id_postulacion: null,
  id_evento: null,
  en_cola: false,
});

const modalSimularVotosVisible = ref(false);
const proyectoSimulacion = ref(null);
const formSimular = ref({
  id_proyecto: null,
  id_evento: null,
  cantidad: 10,
});

// Acciones
const recargarConvocatorias = () => {
  router.reload({
    only: ['convocatorias', 'conexion_ok', 'conexion_error', 'conexion_endpoint', 'conexion_status', 'escrutinio_convocatorias'],
  });
};

const abrirModalImportar = (c) => {
  convocatoriaSeleccionada.value = c;
  formImportar.value = {
    id_convocatoria: c.id,
    auto_sincronizar: false,
    id_evento_vigencia: null,
  };
  modalImportarVisible.value = true;
};

const abrirModalImportarManual = () => {
  convocatoriaSeleccionada.value = null;
  formImportar.value = {
    id_convocatoria: null,
    auto_sincronizar: false,
    id_evento_vigencia: null,
  };
  modalImportarVisible.value = true;
};

const ejecutarImportarTemp = () => {
  procesando.value = true;
  router.post(route('pp-integracion.importar-temp'), formImportar.value, {
    preserveScroll: true,
    onSuccess: () => {
      activeTab.value = 'temp';
    },
    onFinish: () => {
      procesando.value = false;
      modalImportarVisible.value = false;
    },
  });
};

const abrirModalEditarTemp = (t) => {
  formEditarTemp.value = {
    id: t.id,
    id_postulacion_green: t.id_postulacion_green,
    nombre_proyecto: t.nombre_proyecto || '',
    descripcion_proyecto: t.descripcion_proyecto || '',
    vota_comuna_id: t.vota_comuna_id || null,
    numero_tarjeton: t.numero_tarjeton || null,
  };
  modalEditarTempVisible.value = true;
};

const guardarEditarTemp = () => {
  procesando.value = true;
  router.put(route('pp-integracion.temp.update', formEditarTemp.value.id), {
    nombre_proyecto: formEditarTemp.value.nombre_proyecto,
    descripcion_proyecto: formEditarTemp.value.descripcion_proyecto,
    vota_comuna_id: formEditarTemp.value.vota_comuna_id,
    numero_tarjeton: formEditarTemp.value.numero_tarjeton,
  }, {
    preserveScroll: true,
    onFinish: () => {
      procesando.value = false;
      modalEditarTempVisible.value = false;
    },
  });
};

const descartarTemp = (t) => {
  if (!confirm(`¿Descartar la postulación temporal #${t.id_postulacion_green} de la bandeja?`)) return;
  router.delete(route('pp-integracion.temp.destroy', t.id), { preserveScroll: true });
};

const abrirModalCrearVigencia = () => {
  const anio = new Date().getFullYear();
  formCrearVigencia.value = {
    nombre: `Presupuesto Participativo ${anio}`,
    descripcion: `Votaciones de Presupuesto Participativo - Vigencia ${anio}`,
    fecha_inicio: '',
    fecha_fin: '',
  };
  modalCrearVigenciaVisible.value = true;
};

const ejecutarCrearVigencia = () => {
  procesando.value = true;
  router.post(route('pp-integracion.crear-vigencia'), formCrearVigencia.value, {
    preserveScroll: true,
    onFinish: () => {
      procesando.value = false;
      modalCrearVigenciaVisible.value = false;
    },
  });
};

const abrirModalSincronizarTemp = () => {
  const seleccionados = props.proyectos_temp.filter((t) => selectedTempIds.value.includes(t.id));
  const vigenciaDetectada = seleccionados.map((t) => t.vigencia_detectada).find((v) => !!v);
  const primero = seleccionados[0];

  if (vigenciaDetectada) {
    formSincronizarTemp.value = {
      modo_vigencia: 'nueva',
      id_evento_vigencia: props.eventos_padre[0]?.id || null,
      nueva_vigencia_nombre: `Presupuesto Participativo ${vigenciaDetectada}`,
      nueva_vigencia_fecha_inicio: primero?.convocatoria_fecha_apertura || '',
      nueva_vigencia_fecha_fin: primero?.convocatoria_fecha_cierre || '',
    };
  } else {
    formSincronizarTemp.value = {
      modo_vigencia: props.eventos_padre.length > 0 ? 'existente' : 'nueva',
      id_evento_vigencia: props.eventos_padre[0]?.id || null,
      nueva_vigencia_nombre: `Presupuesto Participativo ${new Date().getFullYear()}`,
      nueva_vigencia_fecha_inicio: primero?.convocatoria_fecha_apertura || '',
      nueva_vigencia_fecha_fin: primero?.convocatoria_fecha_cierre || '',
    };
  }
  modalSincronizarTempVisible.value = true;
};

const ejecutarSincronizarTemp = () => {
  procesando.value = true;
  router.post(route('pp-integracion.sincronizar-temp'), {
    temp_ids: selectedTempIds.value,
    ...formSincronizarTemp.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      selectedTempIds.value = [];
    },
    onFinish: () => {
      procesando.value = false;
      modalSincronizarTempVisible.value = false;
    },
  });
};

const abrirConfirmacionGanador = (conv, proyecto) => {
  ganadorResumen.value = proyecto;
  formEnvio.value = {
    id_convocatoria: conv.id_convocatoria_green,
    id_postulacion: proyecto.id_postulacion_green,
    id_evento: conv.id_evento_vigencia || null,
    en_cola: false,
  };
  modalEnviarGanadorVisible.value = true;
};

const abrirModalEnviarManual = () => {
  ganadorResumen.value = null;
  formEnvio.value = {
    id_convocatoria: null,
    id_postulacion: null,
    id_evento: null,
    en_cola: false,
  };
  modalEnviarGanadorVisible.value = true;
};

const ejecutarEnvioGanador = () => {
  procesando.value = true;
  router.post(route('pp-integracion.enviar-ganadores'), formEnvio.value, {
    preserveScroll: true,
    onFinish: () => {
      procesando.value = false;
      modalEnviarGanadorVisible.value = false;
    },
  });
};

const abrirModalSimularVotos = (conv, proyecto) => {
  proyectoSimulacion.value = proyecto;
  formSimular.value = {
    id_proyecto: proyecto.id_proyecto_local,
    id_evento: conv.id_evento_vigencia || null,
    cantidad: 10,
  };
  modalSimularVotosVisible.value = true;
};

const simularVotoRapido = (conv, proyecto, cantidad) => {
  procesando.value = true;
  router.post(route('pp-integracion.simular-votos'), {
    id_proyecto: proyecto.id_proyecto_local,
    id_evento: conv.id_evento_vigencia || null,
    cantidad,
  }, {
    preserveScroll: true,
    onFinish: () => {
      procesando.value = false;
    },
  });
};

const ejecutarSimularVotos = () => {
  procesando.value = true;
  router.post(route('pp-integracion.simular-votos'), formSimular.value, {
    preserveScroll: true,
    onFinish: () => {
      procesando.value = false;
      modalSimularVotosVisible.value = false;
    },
  });
};

const limpiarVotosSimulados = (idConvocatoria) => {
  if (!confirm(`¿Eliminar todos los votos simulados (SIMULACION_PP) de la Convocatoria #${idConvocatoria}?`)) return;
  procesando.value = true;
  router.delete(route('pp-integracion.limpiar-votos-simulados'), {
    data: { id_convocatoria: idConvocatoria },
    preserveScroll: true,
    onFinish: () => {
      procesando.value = false;
    },
  });
};

const reintentarLog = (idLog) => {
  router.post(route('pp-integracion.reintentar', idLog), {}, { preserveScroll: true });
};

const guardarHomologacion = (id) => {
  router.put(route('pp-integracion.homologacion.update', id), {
    vota_comuna_id: homologacionEdits.value[id],
  }, { preserveScroll: true });
};

const estadoCronConvocatoria = (conv) => {
  const diasEspera = conv.dias_espera_config ?? 5;

  if (conv.pp_ganadores_enviados_at || conv.ganador_registrado_green || conv.resultado_live_green) {
    const fechaEnvio = conv.pp_ganadores_enviados_at
      || conv.ganador_registrado_green?.registrado_en
      || conv.resultado_live_green?.registrado_en;
    return {
      clase: 'bg-emerald-50 border-emerald-200 text-emerald-900',
      texto: fechaEnvio
        ? `Cron Automático: Ganador confirmado y enviado a GREEN el ${formatearFecha(fechaEnvio)}.`
        : 'Cron Automático: Ganador ya registrado en GREEN.',
    };
  }

  if (conv.pp_envio_ganadores_at) {
    const objetivo = new Date(conv.pp_envio_ganadores_at);
    const ahora = new Date();
    const diffMs = objetivo.getTime() - ahora.getTime();

    if (diffMs <= 0) {
      return {
        clase: 'bg-indigo-50 border-indigo-200 text-indigo-900',
        texto: `Cron Automático: Ventana de ${diasEspera} días cumplida (${formatearFecha(conv.pp_envio_ganadores_at)}). Listo para envío en el próximo ciclo horario del Cron.`,
      };
    }

    const totalHoras = Math.ceil(diffMs / (1000 * 60 * 60));
    const diasRestantes = Math.floor(totalHoras / 24);
    const horasRestantes = totalHoras % 24;
    const faltanteTxt = diasRestantes > 0
      ? `${diasRestantes} día(s) y ${horasRestantes} h`
      : `${horasRestantes} hora(s)`;

    return {
      clase: 'bg-amber-50 border-amber-200 text-amber-900',
      texto: `Cron Automático (+${diasEspera} días): Envío programado para el ${formatearFecha(conv.pp_envio_ganadores_at)} (faltan aprox. ${faltanteTxt}).`,
    };
  }

  return {
    clase: 'bg-slate-50 border-slate-200 text-slate-700',
    texto: `Cron Automático (+${diasEspera} días): En espera de cierre del evento y carga del escrutinio físico para iniciar la cuenta regresiva.`,
  };
};

const formatearFecha = (fechaStr) => {
  if (!fechaStr) return 'N/A';
  const d = new Date(fechaStr);
  return d.toLocaleString('es-CO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};
</script>
