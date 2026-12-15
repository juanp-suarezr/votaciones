<template>
  <Head title="Vista Previa de Votación" />

  <AuthenticatedLayout :breadCrumbLinks="breadcrumbLinks">
    <template #header>
      Vista Previa de Votación - {{ evento }} <br>
      Proyecto: {{ proyecto.detalle }}
    </template>

    <div class="items-center flex flex-col justify-center mx-2">
      <div class="sm:flex w-full sm:grid md:grid-cols-2 grid-cols-2 gap-4 mt-6">
        <!-- votos proyectos -->
        <div
          class="flex flex-col w-full h-full p-2 inline-block m-auto mb-4 rounded-lg shadow-xl bg-gray-200 text-gray-800"
        >
          <div class="mx-auto w-full flex justify-center items-center">
            <div
              v-if="proyecto.tipo_proyecto && proyecto.tipo_proyecto.imagen == null"
              class="w-full flex justify-center items-center h-[200pt] sm:h-[300pt] bg-indigo-200 text-indigo-800"
            >
              <p class="m-auto sm:text-4xxl text-xxl object-cover">
                {{ getInitials(proyecto.detalle) }}
              </p>
            </div>
            <div
              v-else
              class="w-full h-[200pt] sm:h-[300pt] bg-indigo-200 text-indigo-800"
            >
              <img
                :src="getImageProyectoUrl(proyecto.tipo_proyecto.imagen)"
                alt="Imagen de proyecto"
                class="w-full h-full object-cover"
              />
            </div>
          </div>
          <Tag
            :value="getComuna(proyecto.subtipo)"
            class="!bg-primary text-[8px] sm:text-sm !text-white w-full flex p-2"
          />

          <!-- Indicador de Estado Sincronizado / Enviado a Presupuesto Participativo (Gobtech) -->
          <div
            v-if="pp_envio_estado && pp_envio_estado.vinculado_pp"
            :class="[
              'mt-3 rounded-xl p-3 border text-xs sm:text-sm shadow-sm',
              pp_envio_estado.estado_enviado_o_cambiado
                ? 'bg-emerald-50 border-emerald-300 text-emerald-950'
                : 'bg-sky-50 border-sky-200 text-sky-900'
            ]"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="font-extrabold flex items-center gap-1.5">
                <span
                  :class="[
                    'inline-block h-2.5 w-2.5 rounded-full',
                    pp_envio_estado.estado_enviado_o_cambiado ? 'bg-emerald-600' : 'bg-sky-500'
                  ]"
                ></span>
                {{
                  pp_envio_estado.estado_enviado_o_cambiado
                    ? 'ESTADO ENVIADO Y ACTUALIZADO EN PRESUPUESTO PARTICIPATIVO (GOBTECH)'
                    : 'PROYECTO SINCRONIZADO DESDE PRESUPUESTO PARTICIPATIVO (GOBTECH)'
                }}
              </span>
              <span
                :class="[
                  'px-2.5 py-0.5 rounded-full text-[11px] font-black uppercase',
                  pp_envio_estado.estado_enviado_o_cambiado
                    ? 'bg-purple-700 text-white'
                    : 'bg-sky-200 text-sky-900'
                ]"
              >
                {{ pp_envio_estado.estado_green }}
              </span>
            </div>
            <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-1 text-[11px] font-mono opacity-90">
              <div>Convocatoria PP: <strong>#{{ pp_envio_estado.id_convocatoria_green }}</strong></div>
              <div>Postulación PP: <strong>#{{ pp_envio_estado.id_postulacion_green }}</strong></div>
              <div v-if="pp_envio_estado.registrado_en">
                Confirmado el: <strong>{{ formatearFechaPp(pp_envio_estado.registrado_en) }}</strong>
              </div>
              <div v-if="pp_envio_estado.http_status">
                Respuesta PUT: <strong>HTTP {{ pp_envio_estado.http_status }}</strong>
              </div>
              <div v-if="pp_envio_estado.request_id" class="sm:col-span-2 truncate">
                X-Request-Id: <strong>{{ pp_envio_estado.request_id }}</strong>
              </div>
            </div>
          </div>

          <!-- proyecto -->
          <div class="mt-4 mx-auto">
            <h2 class="sm:text-4xl text-2xl font-bold capitalize text-justify">
              Tarjetón -- {{ proyecto.numero_tarjeton }}
            </h2>

            <p class="sm:text-2xl text-xl text-justify">
              <b>Nombre Proyecto:</b> <br />
              {{ proyecto.detalle }}
            </p>

            <p class="sm:text-2xl text-xl text-justify">
              <b>Descripción:</b> <br />
              {{ truncate(proyecto.descripcion, 80) }}
              <span
                v-if="proyecto.descripcion.length > 80"
                class="text-blue-600 cursor-pointer underline"
                @click="showModal(pro)"
              >
                Ver más
              </span>
            </p>
          </div>
        </div>
        
      </div>

      <!-- botón regresar -->
      <div class="flex justify-center mt-8">
        <SecondaryButton @click="regresar">
          Regresar
        </SecondaryButton>
      </div>
    </div>

    <!-- Modal para mostrar la descripción completa -->
    <div
      v-if="modalVisible"
      class="fixed inset-0 bg-black px-4 sm:px-44 bg-opacity-50 flex items-center justify-center z-50"
    >
      <div class="bg-white p-6 rounded-lg w-full">
        <h2 class="sm:text-4xl text-xl font-bold mb-4 text-center">
          Detalle del Proyecto
        </h2>
        <p class="mb-4 text-base sm:text-2xl">
          {{ modalProyecto.proyecto.detalle }}
        </p>
        <p class="mb-4 text-base sm:text-2xl">
          <b>descripción:</b> {{ modalProyecto.proyecto.descripcion }}
        </p>
        <button
          @click="modalVisible = false"
          class="bg-indigo-600 text-white px-4 py-2 rounded"
        >
          Cerrar
        </button>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, router } from "@inertiajs/vue3";
import Tag from "primevue/tag";
import { ref } from "vue";
import comunas from "@/shared/comunas_completas.json"; // Importa el JSON
import SecondaryButton from "@/Components/SecondaryButton.vue";

const props = defineProps({
  proyecto: Object,
  evento: String,
  pp_envio_estado: {
    type: Object,
    default: null,
  },
});

const formatearFechaPp = (fechaStr) => {
  if (!fechaStr) return '';
  return new Date(fechaStr).toLocaleString('es-CO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

const breadcrumbLinks = [{ url: "", text: "Vista Previa de proyecto" }];
//modales
const modalVisible = ref(false);
//info
const modalProyecto = ref({ proyecto: { detalle: "" } });

//funtion para avatar letter
const getInitials = function (name) {
  let parts = name.split(" ");
  let initials = "";
  let count = 0;

  for (var i = 0; i < parts.length && count < 2; i++) {
    if (parts[i].length > 0 && parts[i] !== "") {
      initials += parts[i][0];
      count++;
    }
  }
  return initials;
};

//MOSTRAR IMAGEN EN TABLA
const getImageProyectoUrl = (imageName) => {
  return `/storage/uploads/proyectos/${imageName}`;
};

const getComuna = (idComuna) => {
  return comunas.find((item) => item.value == idComuna)?.label;
};

const truncate = (text, length) => {
  if (!text) return "";
  return text.length > length ? text.substring(0, length) + "..." : text;
};

const showModal = (pro) => {
  modalProyecto.value = pro;
  modalVisible.value = true;
};

const regresar = () => {
  router.back();
};
</script>