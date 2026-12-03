<?php

namespace App\Services\Contratacion;

use App\Models\AnexoContrato;
use App\Models\Contrato;
use App\Models\User;
use App\Services\Viabilizacion\HistorialChecklist;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Anexos de un contrato guardado: se agregan y se eliminan al momento, como las actas, los pagos
 * o las obligaciones (antes solo quedaban al pulsar «Actualizar Contrato» y se perdían si no).
 * - El archivo va a public/anexos_contratos con un nombre único; la fecha del anexo es hoy en la
 *   zona `contratacion.zona`.
 * - No cambian la versión del contrato (updated_at): un formulario abierto puede guardarse.
 * - Todo queda en el historial del contrato (anexo_agregado, anexo_eliminado).
 * - Al eliminar, el archivo se borra solo si ningún otro anexo usa la misma ruta.
 * Un contrato nuevo sigue subiendo el archivo con /subirAnexo y guarda sus anexos al crearse.
 */
final class AnexosContrato
{
    public const CARPETA = 'anexos_contratos';

    public const NO_EXISTE = 'El anexo no existe.';

    public const CONTRATO_NO_EXISTE = 'El contrato no existe.';

    public function __construct(private readonly HistorialChecklist $historial)
    {
    }

    public function agregar(Contrato $contrato, string $descripcion, UploadedFile $archivo, ?User $usuario): AnexoContrato
    {
        $ruta = null;

        try {
            return DB::transaction(function () use ($contrato, $descripcion, $archivo, $usuario, &$ruta) {
                // Con el contrato bloqueado: así no se elimina mientras se agrega.
                $actual = Contrato::query()->whereKey($contrato->id)->lockForUpdate()->first();
                if ($actual === null) {
                    throw new HttpResponseException(response()->json(['mensaje' => self::CONTRATO_NO_EXISTE], 404));
                }
                $ruta = $this->archivos()->guardar($archivo);
                $anexo = $actual->anexos()->create([
                    'descripcion' => $descripcion,
                    'nombre_archivo' => ArchivosEnCarpeta::nombreOriginal($archivo),
                    'ruta_archivo' => $ruta,
                    'fecha' => now(config('contratacion.zona', 'America/Bogota'))->toDateString(),
                ]);
                $this->historial->registrarContrato($actual, 'anexo_agregado', [], $this->datosDe($anexo), $usuario);

                return $anexo;
            });
        } catch (Throwable $e) {
            $this->archivos()->borrar($ruta);
            throw $e;
        }
    }

    public function eliminar(AnexoContrato $anexo, ?User $usuario): void
    {
        $ruta = DB::transaction(function () use ($anexo, $usuario) {
            $actual = AnexoContrato::query()->whereKey($anexo->id)->lockForUpdate()->first();
            if ($actual === null) {
                throw new HttpResponseException(response()->json(['mensaje' => self::NO_EXISTE], 404));
            }
            $contrato = Contrato::query()->findOrFail($actual->contrato_id);
            $this->historial->registrarContrato($contrato, 'anexo_eliminado', $this->datosDe($actual), [], $usuario);
            $actual->delete();

            return $actual->ruta_archivo;
        });

        // El archivo, solo cuando la fila ya no está, y si ningún otro anexo lo usa.
        if ($ruta !== null && ! AnexoContrato::query()->where('ruta_archivo', $ruta)->exists()) {
            $this->archivos()->borrar($ruta);
        }
    }

    /** El anexo como lo trae el contrato en la API. */
    public function presentar(AnexoContrato $anexo): array
    {
        return [
            'id' => $anexo->id,
            'descripcion' => $anexo->descripcion,
            'nombre_archivo' => $anexo->nombre_archivo,
            'ruta_archivo' => $anexo->ruta_archivo,
            'fecha' => $anexo->fecha?->format('Y-m-d'),
        ];
    }

    private function datosDe(AnexoContrato $anexo): array
    {
        return [
            'descripcion' => $anexo->descripcion,
            'nombre_archivo' => $anexo->nombre_archivo,
            'ruta_archivo' => $anexo->ruta_archivo,
            'fecha' => $anexo->fecha?->format('Y-m-d'),
        ];
    }

    private function archivos(): ArchivosEnCarpeta
    {
        return new ArchivosEnCarpeta(self::CARPETA);
    }
}
