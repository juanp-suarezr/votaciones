<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Tabla temporal (staging) de proyectos/postulaciones viables importados desde PP (Gobtech / GREEN)
        if (!Schema::hasTable('pp_proyectos_temp')) {
            Schema::create('pp_proyectos_temp', function (Blueprint $table) {
                $table->id();

                // Identificadores externos de GREEN / Gobtech
                $table->unsignedBigInteger('id_postulacion_green')->unique();
                $table->unsignedBigInteger('id_convocatoria_green')->index();
                $table->string('convocatoria_nombre', 255)->nullable();
                $table->string('convocatoria_estado', 50)->nullable(); // CREADA, PUBLICADA, ABIERTA, CERRADA
                $table->date('convocatoria_fecha_publicacion')->nullable();
                $table->date('convocatoria_fecha_apertura')->nullable();
                $table->date('convocatoria_fecha_cierre')->nullable();

                // Vigencia detectada (año ej: 2027) o null si la API no trae vigencia explícita
                $table->string('vigencia_detectada', 20)->nullable()->index();

                // Información territorial (desde postulacion.comuna o convocatoria.comunas)
                $table->unsignedBigInteger('green_comuna_id')->nullable()->index();
                $table->string('green_comuna_nombre', 150)->nullable();
                $table->unsignedBigInteger('vota_comuna_id')->nullable()->index(); // parametros_detalle (com01)

                // Datos del proyecto (editables por admin si llegan null en v1 de GREEN)
                $table->string('nombre_proyecto', 500)->nullable();
                $table->text('descripcion_proyecto')->nullable();
                $table->integer('numero_tarjeton')->nullable();

                // Datos de viabilidad del Comité (endpoint /votacion/convocatorias/{id}/postulaciones)
                $table->integer('viabilidad_ronda')->nullable();
                $table->timestamp('viabilidad_fecha')->nullable();
                $table->boolean('viabilidad_documento_generado')->default(false);

                // Estado de ganador en GREEN
                $table->boolean('es_ganadora_green')->default(false);
                $table->timestamp('ganador_registrado_en')->nullable();
                $table->string('request_id_envio', 100)->nullable();

                // Control de sincronización hacia tablas definitivas (eventos / proyectos / hash_proyectos)
                $table->string('estado_sync', 30)->default('PENDIENTE')->index(); // PENDIENTE, SINCRONIZADO, DESCARTADO
                $table->unsignedBigInteger('id_proyecto_local')->nullable()->index();
                $table->unsignedBigInteger('id_evento_vigencia')->nullable()->index();
                $table->timestamp('sincronizado_at')->nullable();

                // Payload crudo completo para trazabilidad/auditoría
                $table->json('payload_raw')->nullable();

                $table->timestamps();
            });
        }

        // 2. Campo X-Request-Id en pp_integracion_logs para trazabilidad de PUT resultado
        if (Schema::hasTable('pp_integracion_logs')) {
            Schema::table('pp_integracion_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('pp_integracion_logs', 'request_id')) {
                    $table->string('request_id', 100)->nullable()->index()->after('metodo');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pp_proyectos_temp');

        if (Schema::hasTable('pp_integracion_logs')) {
            Schema::table('pp_integracion_logs', function (Blueprint $table) {
                if (Schema::hasColumn('pp_integracion_logs', 'request_id')) {
                    $table->dropColumn('request_id');
                }
            });
        }
    }
};
