<template>
  <Head title="Proyectos de Presupuesto Participativo" />

  <AuthenticatedLayout :breadCrumbLinks="breadcrumbLinks">
    <div class="max-w-7xl mx-auto py-4 px-2 sm:px-4 lg:px-6 space-y-5">

      <!-- Encabezado Institucional -->
      <div class="bg-gradient-to-r from-slate-900 via-slate-800 to-sky-950 rounded-3xl p-6 text-white shadow-lg border border-slate-700/50">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div class="space-y-1">
            <div class="inline-flex items-center gap-2 px-3 py-0.5 rounded-full bg-sky-500/20 border border-sky-400/30 text-sky-200 text-[11px] font-bold uppercase tracking-wider">
              Presupuesto Participativo · Banco de Proyectos
            </div>
            <h1 class="text-2xl md:text-3xl font-black tracking-tight text-white">
              Gestión de Proyectos
            </h1>
            <p class="text-xs sm:text-sm text-slate-300 max-w-2xl">
              Consulte proyectos por comuna, vigencia (evento hijo), participación en votación y estado de ganador o sincronización con Gobtech.
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <Link
              v-if="$page.props.user?.permissions?.includes('eventos-editar')"
              :href="route('pp-integracion.index')"
              class="px-4 py-2.5 bg-white/10 hover:bg-white/20 text-white border border-white/20 rounded-xl text-xs font-bold transition-all inline-flex items-center gap-1.5"
            >
              <ArrowPathIcon class="h-4 w-4 text-emerald-300" />
              Integración PP
            </Link>
            <Link
              :href="route('proyectos.create')"
              class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-black shadow-md transition-all inline-flex items-center gap-1.5"
            >
              <PlusIcon class="h-4 w-4" />
              Nuevo Proyecto
            </Link>
          </div>
        </div>
      </div>

      <!-- Tarjetas KPI de Resumen -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm flex items-center justify-between">
          <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500">Total Proyectos</p>
            <p class="text-2xl font-black text-slate-900 mt-0.5">{{ resumen?.total ?? proyectos.total }}</p>
          </div>
          <div class="h-10 w-10 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center">
            <FolderIcon class="h-5 w-5" />
          </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm flex items-center justify-between">
          <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500">Entraron a Votación</p>
            <p class="text-2xl font-black text-sky-700 mt-0.5">{{ resumen?.en_votacion ?? 0 }}</p>
          </div>
          <div class="h-10 w-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center">
            <CheckBadgeIcon class="h-5 w-5" />
          </div>
        </div>

        <div
          @click="filtrarSoloGanadores"
          class="bg-white rounded-2xl border border-gray-200 hover:border-emerald-400 cursor-pointer p-4 shadow-sm flex items-center justify-between transition-all"
          title="Clic para ver todos los proyectos ganadores ordenados por votación"
        >
          <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500">Ganadores (Ver todos)</p>
            <p class="text-2xl font-black text-emerald-700 mt-0.5">{{ resumen?.ganadores ?? 0 }}</p>
          </div>
          <div class="h-10 w-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
            <TrophyIcon class="h-5 w-5" />
          </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm flex items-center justify-between">
          <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500">Integrados PP (Gobtech)</p>
            <p class="text-2xl font-black text-purple-700 mt-0.5">{{ resumen?.vinculados_pp ?? 0 }}</p>
          </div>
          <div class="h-10 w-10 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center">
            <GlobeAltIcon class="h-5 w-5" />
          </div>
        </div>
      </div>

      <!-- Barra de Filtros -->
      <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 space-y-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2 text-xs font-bold text-slate-700 uppercase tracking-wider">
            <FunnelIcon class="h-4 w-4 text-sky-600" />
            Filtros de Búsqueda
          </div>
          <button
            v-if="hayFiltrosActivos"
            @click="limpiarFiltros"
            class="text-xs font-bold text-rose-600 hover:text-rose-800 inline-flex items-center gap-1"
          >
            <XMarkIcon class="h-3.5 w-3.5" />
            Limpiar filtros
          </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 text-xs">
          <!-- Búsqueda de texto -->
          <div class="lg:col-span-3 relative">
            <MagnifyingGlassIcon class="h-4 w-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="filtros.search"
              type="text"
              placeholder="Buscar nombre, tarjetón o ID PP..."
              class="w-full pl-9 pr-3 py-2 rounded-xl border-gray-300 text-xs focus:border-sky-500 focus:ring-sky-500"
            />
          </div>

          <!-- Filtro Comuna -->
          <div class="lg:col-span-3">
            <select
              v-model="filtros.comuna"
              @change="aplicarFiltros"
              class="w-full py-2 rounded-xl border-gray-300 text-xs focus:border-sky-500 focus:ring-sky-500"
            >
              <option value="">Todas las Comunas / Corregimientos</option>
              <option v-for="c in comunas" :key="c.id" :value="c.id">
                {{ c.detalle }}
              </option>
            </select>
          </div>

          <!-- Filtro Evento Hijo de PP -->
          <div class="lg:col-span-2">
            <select
              v-model="filtros.evento"
              @change="aplicarFiltros"
              class="w-full py-2 rounded-xl border-gray-300 text-xs focus:border-sky-500 focus:ring-sky-500"
            >
              <option value="">Todos los Eventos Hijos</option>
              <option v-for="ev in eventos_hijos" :key="ev.id" :value="ev.id">
                [ID {{ ev.id }}] {{ ev.nombre }}
              </option>
            </select>
          </div>

          <!-- Reordenamiento -->
          <div class="lg:col-span-2">
            <select
              v-model="filtros.orden"
              @change="aplicarFiltros"
              class="w-full py-2 rounded-xl border-gray-300 text-xs font-semibold text-slate-800 focus:border-sky-500 focus:ring-sky-500"
            >
              <option value="recientes">Orden: Más recientes</option>
              <option value="ganadores_primero">Orden: Ganadores primero</option>
              <option value="mas_votados">Orden: Mayor votación</option>
              <option value="tarjeton">Orden: N° Tarjetón</option>
              <option value="nombre">Orden: Nombre A-Z</option>
            </select>
          </div>

          <!-- Filtro Estado -->
          <div class="lg:col-span-2">
            <select
              v-model="filtros.estado"
              @change="aplicarFiltros"
              class="w-full py-2 rounded-xl border-gray-300 text-xs focus:border-sky-500 focus:ring-sky-500"
            >
              <option value="">Estado: Todos</option>
              <option value="1">Activo</option>
              <option value="0">Bloqueado</option>
            </select>
          </div>
        </div>

        <!-- Píldoras rápidas de Participación / Ganadores -->
        <div class="flex flex-wrap items-center gap-2 pt-1 border-t border-gray-100 text-[11px]">
          <span class="font-bold text-gray-500 mr-1">Participación / Resultado:</span>
          <button
            v-for="op in opcionesResultado"
            :key="op.value"
            @click="seleccionarResultado(op.value)"
            :class="[
              'px-3 py-1 rounded-full font-bold transition-all border',
              filtros.resultado === op.value
                ? 'bg-slate-900 text-white border-slate-900 shadow-sm'
                : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100'
            ]"
          >
            {{ op.label }}
          </button>
        </div>
      </div>

      <!-- Alertas Flash -->
      <div v-if="$page.props.flash?.success" class="p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-semibold flex items-center gap-2">
        <CheckCircleIcon class="h-4 w-4 text-emerald-600 shrink-0" />
        <span>{{ $page.props.flash.success }}</span>
      </div>

      <!-- Tabla de Proyectos -->
      <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div v-if="!proyectos.data || proyectos.data.length === 0" class="p-12 text-center space-y-2">
          <FolderIcon class="h-10 w-10 text-gray-300 mx-auto" />
          <p class="text-sm font-bold text-gray-700">No se encontraron proyectos con los filtros seleccionados.</p>
          <p class="text-xs text-gray-400">Pruebe ajustando la comuna, el evento hijo o limpiando la búsqueda.</p>
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-xs border-collapse">
            <thead>
              <tr class="bg-slate-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-slate-600">
                <th class="py-3.5 px-4">Tarjetón y Proyecto</th>
                <th class="py-3.5 px-4">Comuna y Vigencia (Evento Hijo)</th>
                <th class="py-3.5 px-4 text-center">Votación</th>
                <th class="py-3.5 px-4 text-center">Resultado / Ganador</th>
                <th class="py-3.5 px-4 text-center">Estado</th>
                <th class="py-3.5 px-4 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-700">
              <tr
                v-for="ev in proyectos.data"
                :key="ev.id"
                :class="[
                  'transition-colors hover:bg-slate-50/80',
                  ev.es_ganador ? 'bg-emerald-50/25' : ''
                ]"
              >
                <!-- Tarjetón + Nombre + Trazabilidad PP -->
                <td class="py-3.5 px-4 max-w-md">
                  <div class="flex items-start gap-2.5">
                    <span
                      class="shrink-0 inline-flex items-center justify-center min-w-[2.2rem] px-2 py-1 rounded-lg bg-slate-900 text-white font-mono font-black text-xs"
                      title="Número de Tarjetón"
                    >
                      #{{ ev.numero_tarjeton ?? '-' }}
                    </span>
                    <div class="min-w-0">
                      <p class="font-bold text-gray-900 text-xs sm:text-sm leading-snug">
                        {{ ev.detalle }}
                      </p>
                      <p v-if="ev.descripcion" class="text-[11px] text-gray-500 line-clamp-1 mt-0.5">
                        {{ ev.descripcion }}
                      </p>
                      <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                        <span v-if="ev.tipo_proyecto?.nombre" class="px-2 py-0.5 rounded bg-gray-100 text-gray-600 text-[10px] font-semibold">
                          {{ ev.tipo_proyecto.nombre }}
                        </span>
                        <span
                          v-if="ev.id_postulacion_green"
                          class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[10px] font-mono font-bold"
                          :title="'Convocatoria GREEN #' + ev.id_convocatoria_green"
                        >
                          PP Post #{{ ev.id_postulacion_green }} · Conv #{{ ev.id_convocatoria_green }}
                        </span>
                      </div>
                    </div>
                  </div>
                </td>

                <!-- Comuna + Evento Hijo -->
                <td class="py-3.5 px-4">
                  <div class="inline-flex items-center gap-1 text-xs font-bold text-slate-800">
                    <MapPinIcon class="h-3.5 w-3.5 text-sky-600 shrink-0" />
                    <span>{{ ev.parametro_detalle?.detalle || ('Subtipo #' + ev.subtipo) }}</span>
                  </div>
                  <div class="mt-1 flex flex-wrap gap-1">
                    <span
                      v-for="hp in (ev.hash_proyectos || [])"
                      :key="hp.id"
                      class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-800 border border-indigo-100 text-[10px] font-bold"
                    >
                      {{ hp.evento?.nombre || ('Evento #' + hp.id_evento) }}
                    </span>
                    <span
                      v-if="!ev.hash_proyectos || ev.hash_proyectos.length === 0"
                      class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 text-[10px] font-semibold"
                    >
                      Sin evento asignado
                    </span>
                  </div>
                </td>

                <!-- Participación en Votación -->
                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                  <div v-if="ev.entro_a_votacion" class="space-y-1">
                    <span
                      :class="[
                        'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold',
                        ev.evento_cerrado
                          ? 'bg-slate-100 text-slate-800 border border-slate-300'
                          : ev.total_votos > 0
                            ? 'bg-sky-100 text-sky-900 border border-sky-200'
                            : 'bg-slate-100 text-slate-700 border border-slate-200'
                      ]"
                    >
                      {{ ev.evento_cerrado ? 'Votación cerrada' : (ev.total_votos > 0 ? 'En votación activa' : 'En tarjetón') }}
                    </span>
                    <div class="font-mono font-black text-sm text-slate-900">
                      {{ ev.total_votos }} <span class="text-[10px] font-normal text-gray-500">votos</span>
                    </div>
                    <div v-if="ev.total_votos > 0" class="text-[10px] text-gray-400 font-mono">
                      V: {{ ev.votos_virtuales }} · F: {{ ev.votos_fisicos }}
                    </div>
                    <div v-if="ev.fecha_fin_evento" class="text-[9px] text-gray-400 font-mono">
                      Cierre: {{ formatearFechaCorta(ev.fecha_fin_evento) }}
                    </div>
                  </div>
                  <span v-else class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-500">
                    Sin votación
                  </span>
                </td>

                <!-- Resultado / Ganador -->
                <td class="py-3.5 px-4 text-center">
                  <!-- Ganador confirmado / enviado a PP Gobtech -->
                  <div v-if="ev.es_ganador_pp_enviado" class="space-y-1">
                    <span
                      class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black bg-purple-100 text-purple-900 border border-purple-300 shadow-sm"
                      :title="ev.pp_temp?.request_id_envio ? 'X-Request-Id: ' + ev.pp_temp.request_id_envio : 'Confirmado en Gobtech'"
                    >
                      <TrophyIcon class="h-3.5 w-3.5 text-purple-700" />
                      GANADOR · ENVIADO PP
                    </span>
                    <div v-if="ev.pp_temp?.ganador_registrado_en" class="text-[10px] text-gray-500 font-mono">
                      {{ formatearFecha(ev.pp_temp.ganador_registrado_en) }}
                    </div>
                  </div>

                  <!-- Ganador por escrutinio local (evento cerrado) -->
                  <div v-else-if="ev.es_ganador">
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-900 border border-emerald-300">
                      <TrophyIcon class="h-3.5 w-3.5 text-emerald-700" />
                      GANADOR
                    </span>
                  </div>

                  <!-- Liderando en evento activo -->
                  <div v-else-if="ev.esta_liderando">
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-200">
                      Liderando (#1)
                    </span>
                  </div>

                  <!-- Participó en evento cerrado y no ganó -->
                  <div v-else-if="ev.entro_a_votacion && ev.evento_cerrado">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-600 border border-gray-200">
                      No ganador
                    </span>
                  </div>

                  <!-- En curso o pendiente -->
                  <div v-else>
                    <span class="text-[11px] text-gray-400 italic">
                      {{ ev.entro_a_votacion ? 'En votación' : 'Pendiente' }}
                    </span>
                  </div>
                </td>

                <!-- Estado Activo / Bloqueado -->
                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                  <span
                    :class="[
                      'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase',
                      ev.estado == 1
                        ? 'bg-emerald-100 text-emerald-800 border border-emerald-200'
                        : 'bg-rose-100 text-rose-800 border border-rose-200'
                    ]"
                  >
                    <span :class="['h-1.5 w-1.5 rounded-full', ev.estado == 1 ? 'bg-emerald-600' : 'bg-rose-600']"></span>
                    {{ ev.estado == 1 ? 'Activo' : 'Bloqueado' }}
                  </span>
                </td>

                <!-- Acciones -->
                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5">
                    <Link
                      v-if="ev.hash_proyectos && ev.hash_proyectos.length > 0"
                      :href="route('preview-votacion', ev.id)"
                      class="px-2.5 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded-lg text-[11px] font-bold inline-flex items-center gap-1"
                      title="Ver presentación / vista previa del proyecto"
                    >
                      <EyeIcon class="h-3.5 w-3.5" />
                      Ver
                    </Link>

                    <Link
                      :href="route('proyectos.edit', ev.id)"
                      class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-lg text-[11px] font-bold inline-flex items-center gap-1"
                      title="Editar proyecto"
                    >
                      <PencilSquareIcon class="h-3.5 w-3.5" />
                      Editar
                    </Link>

                    <button
                      @click="confirmarCambioEstado(ev)"
                      :class="[
                        'px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition-colors',
                        ev.estado == 1
                          ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200'
                          : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200'
                      ]"
                    >
                      {{ ev.estado == 1 ? 'Bloquear' : 'Activar' }}
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Paginación -->
        <div class="flex flex-col sm:flex-row items-center justify-between gap-3 border-t border-gray-100 bg-gray-50/50 px-5 py-4 text-xs text-gray-500">
          <div>
            Mostrando <strong>{{ proyectos.from || 0 }}</strong> a <strong>{{ proyectos.to || 0 }}</strong> de <strong>{{ proyectos.total || 0 }}</strong> proyectos
          </div>
          <Pagination :links="proyectos.links" />
        </div>
      </div>
    </div>

    <!-- Modal para Bloquear / Activar Proyecto -->
    <Modal :show="confirmingAction" @close="closeModal">
      <div class="p-6 space-y-4">
        <h2 class="text-base font-black text-gray-900">
          ¿Desea {{ proyectoSeleccionado?.estado == 1 ? 'bloquear' : 'activar' }} este proyecto?
        </h2>

        <p class="text-xs text-gray-600">
          Proyecto: <strong>{{ proyectoSeleccionado?.detalle }}</strong>.<br />
          Ingrese su contraseña actual para confirmar el cambio de estado (no se borran votos históricos).
        </p>

        <div>
          <InputLabel for="password" value="Contraseña de confirmación" />
          <TextInput
            id="password"
            ref="passwordInput"
            v-model="form.password"
            type="password"
            class="mt-1 block w-full text-xs"
            placeholder="Ingrese su contraseña"
            @keyup.enter="ejecutarCambioEstado"
          />
          <InputError :message="form.errors.password" class="mt-2" />
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <SecondaryButton @click="closeModal">Cancelar</SecondaryButton>
          <DangerButton
            :class="{ 'opacity-25': form.processing }"
            :disabled="form.processing"
            @click="ejecutarCambioEstado"
          >
            {{ proyectoSeleccionado?.estado == 1 ? 'Confirmar Bloqueo' : 'Confirmar Activación' }}
          </DangerButton>
        </div>
      </div>
    </Modal>
  </AuthenticatedLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import {
  MagnifyingGlassIcon,
  FunnelIcon,
  XMarkIcon,
  PlusIcon,
  FolderIcon,
  CheckBadgeIcon,
  CheckCircleIcon,
  TrophyIcon,
  GlobeAltIcon,
  MapPinIcon,
  EyeIcon,
  PencilSquareIcon,
  ArrowPathIcon,
} from '@heroicons/vue/24/solid';

const props = defineProps({
  proyectos: Object,
  comunas: { type: Array, default: () => [] },
  eventos_hijos: { type: Array, default: () => [] },
  resumen: { type: Object, default: () => ({}) },
  filters: { type: Object, default: () => ({}) },
});

const breadcrumbLinks = [{ url: '', text: 'Listado de Proyectos' }];

const filtros = ref({
  search: props.filters?.search || '',
  comuna: props.filters?.comuna || '',
  evento: props.filters?.evento || '',
  estado: props.filters?.estado ?? '',
  resultado: props.filters?.resultado || '',
  orden: props.filters?.orden || 'recientes',
});

const opcionesResultado = [
  { value: '', label: 'Todos' },
  { value: 'ganadores', label: '🏆 Todos los Ganadores' },
  { value: 'en_votacion', label: 'Entró a votación' },
  { value: 'no_ganadores', label: 'No ganadores' },
  { value: 'sin_votos', label: 'Sin votos' },
  { value: 'pp_gobtech', label: 'Integrados PP (Gobtech)' },
];

const hayFiltrosActivos = computed(() => {
  return Boolean(
    filtros.value.search ||
    filtros.value.comuna ||
    filtros.value.evento ||
    filtros.value.estado !== '' ||
    filtros.value.resultado ||
    (filtros.value.orden && filtros.value.orden !== 'recientes')
  );
});

let searchTimer = null;
watch(
  () => filtros.value.search,
  () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      aplicarFiltros();
    }, 350);
  }
);

const aplicarFiltros = () => {
  const query = {};
  if (filtros.value.search) query.search = filtros.value.search;
  if (filtros.value.comuna) query.comuna = filtros.value.comuna;
  if (filtros.value.evento) query.evento = filtros.value.evento;
  if (filtros.value.estado !== '') query.estado = filtros.value.estado;
  if (filtros.value.resultado) query.resultado = filtros.value.resultado;
  if (filtros.value.orden && filtros.value.orden !== 'recientes') query.orden = filtros.value.orden;

  router.get(route('proyectos.index'), query, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  });
};

const seleccionarResultado = (val) => {
  filtros.value.resultado = val;
  if (val === 'ganadores' && filtros.value.orden === 'recientes') {
    filtros.value.orden = 'mas_votados';
  }
  aplicarFiltros();
};

const filtrarSoloGanadores = () => {
  filtros.value.resultado = 'ganadores';
  filtros.value.orden = 'mas_votados';
  aplicarFiltros();
};

const limpiarFiltros = () => {
  filtros.value = {
    search: '',
    comuna: '',
    evento: '',
    estado: '',
    resultado: '',
    orden: 'recientes',
  };
  aplicarFiltros();
};

// Modal bloquear / activar
const confirmingAction = ref(false);
const proyectoSeleccionado = ref(null);
const passwordInput = ref(null);
const form = useForm({
  password: '',
});

const confirmarCambioEstado = (proyecto) => {
  proyectoSeleccionado.value = proyecto;
  confirmingAction.value = true;
};

const closeModal = () => {
  confirmingAction.value = false;
  proyectoSeleccionado.value = null;
  form.reset();
  form.clearErrors();
};

const ejecutarCambioEstado = () => {
  if (!proyectoSeleccionado.value) return;
  form.delete(route('proyectos.destroy', proyectoSeleccionado.value.id), {
    preserveScroll: true,
    onSuccess: () => closeModal(),
    onError: () => passwordInput.value?.focus(),
    onFinish: () => form.reset(),
  });
};

const formatearFecha = (fechaStr) => {
  if (!fechaStr) return '';
  return new Date(fechaStr).toLocaleString('es-CO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

const formatearFechaCorta = (fechaStr) => {
  if (!fechaStr) return '';
  return new Date(fechaStr).toLocaleDateString('es-CO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  });
};
</script>
