<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Tipo_proyectos extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'tipo_proyectos';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nombre',
        'imagen',

    ];

    //RELACION USER CON parametros detalle
    public function tipo_proyecto()
    {
        return $this->hasMany(Proyectos::class, 'id_tipo', 'id');
    }

    /**
     * Determina si el nombre del tipo corresponde a Presupuesto Participativo
     * (acepta "Presupuesto Participativo", "presupuesto_participativo", etc.).
     */
    public static function esPresupuestoParticipativo(?string $nombre): bool
    {
        if ($nombre === null || trim($nombre) === '') {
            return false;
        }

        $normalizado = Str::of($nombre)
            ->ascii()
            ->lower()
            ->replace(['_', '-'], ' ')
            ->squish()
            ->toString();

        return $normalizado === 'presupuesto participativo';
    }

    /**
     * Solo cuando APP_PRUEBAS=true: asigna en memoria (sin modificar BD) imágenes aleatorias
     * tomadas de los demás tipos de proyectos cuando un proyecto es de tipo Presupuesto Participativo
     * y se va a mostrar en las vistas de votación.
     *
     * @param iterable $items Colección de Hash_proyectos (con ->proyecto) o de Proyectos
     */
    public static function asignarImagenesAleatoriasPruebas(iterable $items): void
    {
        if (!config('app.pruebas', false)) {
            return;
        }

        $imagenesOtrosTipos = self::whereNotNull('imagen')
            ->where('imagen', '!=', '')
            ->where('imagen', '!=', 'NA')
            ->get(['id', 'nombre', 'imagen'])
            ->filter(fn ($tipo) => !self::esPresupuestoParticipativo($tipo->nombre))
            ->pluck('imagen')
            ->filter(fn ($img) => is_string($img) && trim($img) !== '' && strtoupper(trim($img)) !== 'NA')
            ->unique()
            ->values()
            ->all();

        if (empty($imagenesOtrosTipos)) {
            return;
        }

        $pool = $imagenesOtrosTipos;
        shuffle($pool);

        foreach ($items as $item) {
            $proyecto = $item instanceof Proyectos ? $item : ($item->proyecto ?? null);
            if (!$proyecto || !$proyecto->tipo_proyecto) {
                continue;
            }

            if (!self::esPresupuestoParticipativo($proyecto->tipo_proyecto->nombre)) {
                continue;
            }

            if (empty($pool)) {
                $pool = $imagenesOtrosTipos;
                shuffle($pool);
            }

            $tipoClonado = clone $proyecto->tipo_proyecto;
            $tipoClonado->imagen = array_pop($pool);
            $proyecto->setRelation('tipo_proyecto', $tipoClonado);
        }
    }

}
