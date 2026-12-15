<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eventos', function (Blueprint $table) {
            if (!Schema::hasColumn('eventos', 'pp_cierre_escrutinio_at')) {
                $table->timestamp('pp_cierre_escrutinio_at')
                    ->nullable()
                    ->after('estado')
                    ->comment('Fecha/hora de cierre efectivo del evento tras carga de escrutinio físico');
            }

            if (!Schema::hasColumn('eventos', 'pp_envio_ganadores_at')) {
                $table->timestamp('pp_envio_ganadores_at')
                    ->nullable()
                    ->after('pp_cierre_escrutinio_at')
                    ->index('idx_eventos_pp_envio_ganadores_at')
                    ->comment('Fecha/hora programada (+5 días por defecto) para envío automático de ganadores por cron');
            }

            if (!Schema::hasColumn('eventos', 'pp_ganadores_enviados_at')) {
                $table->timestamp('pp_ganadores_enviados_at')
                    ->nullable()
                    ->after('pp_envio_ganadores_at')
                    ->comment('Fecha/hora en que el cron confirmó el envío de todos los ganadores a GREEN/Gobtech');
            }
        });
    }

    public function down(): void
    {
        Schema::table('eventos', function (Blueprint $table) {
            if (Schema::hasColumn('eventos', 'pp_ganadores_enviados_at')) {
                $table->dropColumn('pp_ganadores_enviados_at');
            }
            if (Schema::hasColumn('eventos', 'pp_envio_ganadores_at')) {
                $table->dropIndex('idx_eventos_pp_envio_ganadores_at');
                $table->dropColumn('pp_envio_ganadores_at');
            }
            if (Schema::hasColumn('eventos', 'pp_cierre_escrutinio_at')) {
                $table->dropColumn('pp_cierre_escrutinio_at');
            }
        });
    }
};
