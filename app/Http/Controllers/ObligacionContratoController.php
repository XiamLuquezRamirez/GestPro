<?php

namespace App\Http\Controllers;

use App\Models\Contrato;
use App\Models\ObligacionContrato;
use App\Services\Contratacion\ObligacionesContrato;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Obligaciones de un contrato (fase 8B). Lectura: la lista con su resumen (cualquier usuario
 * autenticado). Registrar, editar y eliminar: can:editar-datos. Registrar y editar llegan como
 * multipart/form-data, porque pueden traer el archivo de evidencia. Las reglas que dependen de
 * varios campos (cumplida, no aplica, anulado) están en ObligacionesContrato.
 */
class ObligacionContratoController extends Controller
{
    private const MENSAJES = [
        'string' => 'Revisa :attribute: debe ser un texto.',
        'boolean' => 'Revisa :attribute: debe ser sí o no.',
        'date_format' => 'Escribe :attribute como año-mes-día.',
        'tipo.required' => 'Elige el tipo de obligación.',
        'tipo.in' => 'Elige el tipo de obligación.',
        'descripcion.required' => 'Escribe la obligación.',
        'descripcion.max' => 'La obligación admite hasta 5000 caracteres.',
        'estado.required' => 'Elige el estado de la obligación.',
        'estado.in' => 'Elige el estado de la obligación.',
        'observacion.max' => 'La observación admite hasta 2000 caracteres.',
        'archivo.file' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.mimes' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.extensions' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.max' => 'El archivo admite hasta 10 MB.',
        'archivo.uploaded' => 'No se pudo subir el archivo: vuelve a intentarlo (hasta 10 MB).',
        ...ContratoController::MENSAJES_VERSION,
        'actualizado.present' => 'Falta la versión de la obligación que estabas editando. Ciérrala y vuelve a abrirla.',
        'actualizado.required' => 'Falta la versión de la obligación que estabas editando. Ciérrala y vuelve a abrirla.',
        'actualizado.date' => 'La versión de la obligación no es válida. Ciérrala y vuelve a abrirla.',
    ];

    private const ATRIBUTOS = [
        'tipo' => 'el tipo de obligación',
        'descripcion' => 'la obligación',
        'fecha_limite' => 'la fecha límite',
        'estado' => 'el estado de la obligación',
        'fecha_cumplimiento' => 'la fecha de cumplimiento',
        'observacion' => 'la observación',
        'archivo' => 'el archivo',
        'quitar_archivo' => 'quitar el archivo',
        'actualizado' => 'la versión de la obligación',
    ];

    public function __construct(private readonly ObligacionesContrato $obligaciones)
    {
    }

    /**
     * Las obligaciones del contrato (pendientes primero), el resumen, y `aviso_obligaciones` y
     * `obligaciones_pendientes` del contrato.
     */
    public function index(string $contrato): JsonResponse
    {
        $fila = $this->contrato($contrato);
        if ($fila === null) {
            return $this->noExiste('El contrato no existe.');
        }

        return response()->json($this->obligaciones->listar($fila));
    }

    /**
     * Registra una obligación: responde 201 con la obligación, el resumen, y `aviso_obligaciones` y
     * `obligaciones_pendientes` del contrato.
     */
    public function store(Request $request, string $contrato): JsonResponse
    {
        $fila = $this->contrato($contrato);
        if ($fila === null) {
            return $this->noExiste('El contrato no existe.');
        }
        $datos = $request->validate($this->reglas(true), self::MENSAJES, self::ATRIBUTOS);

        $obligacion = $this->obligaciones->crear($fila, $datos, $request->file('archivo'), $request->user());

        return response()->json($this->respuesta($obligacion, $fila->fresh()), 201);
    }

    /**
     * Edita una obligación (POST: puede traer el archivo). Los campos que no vienen no cambian;
     * `archivo` lo reemplaza y `quitar_archivo` lo quita. Trae `actualizado`.
     */
    public function update(Request $request, string $obligacion): JsonResponse
    {
        $fila = $this->obligacion($obligacion);
        if ($fila === null) {
            return $this->noExiste(ObligacionesContrato::NO_EXISTE);
        }
        $datos = $request->validate([
            ...$this->reglas(false),
            'quitar_archivo' => ['sometimes', 'nullable', 'boolean'],
            'actualizado' => ['bail', 'required', 'string', 'date'],
        ], self::MENSAJES, self::ATRIBUTOS);

        $editada = $this->obligaciones->editar(
            $fila,
            $datos,
            $request->file('archivo'),
            filter_var($datos['quitar_archivo'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $datos['actualizado'],
            $request->user()
        );

        return response()->json($this->respuesta($editada, Contrato::query()->findOrFail($editada->contrato_id)));
    }

    /** Elimina la obligación y su archivo; responde el resumen, el aviso y las pendientes del contrato. */
    public function destroy(Request $request, string $obligacion): JsonResponse
    {
        $fila = $this->obligacion($obligacion);
        if ($fila === null) {
            return $this->noExiste(ObligacionesContrato::NO_EXISTE);
        }
        $contrato = $this->obligaciones->eliminar($fila, $request->user());

        return response()->json([
            'success' => true,
            'mensaje' => 'Obligación eliminada.',
            'resumen' => $this->obligaciones->resumen($contrato),
            ...$this->obligaciones->datosDeContrato($contrato->id, $contrato->estado),
        ]);
    }

    private function respuesta(ObligacionContrato $obligacion, Contrato $contrato): array
    {
        return [
            'success' => true,
            'obligacion' => $this->obligaciones->presentar($obligacion, null, $contrato->estado),
            'resumen' => $this->obligaciones->resumen($contrato),
            ...$this->obligaciones->datosDeContrato($contrato->id, $contrato->estado),
        ];
    }

    /**
     * Al registrar, obligatorios el tipo y la descripción (el estado, si viene, no puede quedar
     * vacío: sin él, pendiente). Al editar, lo que no viene no cambia, y lo que viene no puede
     * quedar vacío (salvo la fecha límite, la fecha de cumplimiento y la observación).
     */
    private function reglas(bool $crear): array
    {
        $obligatorio = fn (string ...$reglas) => $crear
            ? ['bail', 'required', ...$reglas]
            : ['sometimes', 'bail', 'required', ...$reglas];

        return [
            'tipo' => [...$obligatorio('string'), Rule::in(ObligacionContrato::TIPOS)],
            'descripcion' => $obligatorio('string', 'max:5000'),
            'fecha_limite' => ['sometimes', 'nullable', 'bail', 'string', 'date_format:Y-m-d'],
            'estado' => ['sometimes', 'bail', 'required', 'string', Rule::in(ObligacionContrato::ESTADOS)],
            'fecha_cumplimiento' => ['sometimes', 'nullable', 'bail', 'string', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'bail', 'string', 'max:2000'],
            // Como los informes y los pagos: `mimes` mira el contenido y `extensions` el nombre.
            'archivo' => ['sometimes', 'nullable', 'bail', 'file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'extensions:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'max:10240'],
        ];
    }

    /** El id llega como texto: uno de más de 18 cifras no cabe en un entero y tampoco existe. */
    private function contrato(string $id): ?Contrato
    {
        return preg_match('/^[0-9]{1,18}$/', $id) === 1 ? Contrato::find((int) $id) : null;
    }

    private function obligacion(string $id): ?ObligacionContrato
    {
        return preg_match('/^[0-9]{1,18}$/', $id) === 1 ? ObligacionContrato::find((int) $id) : null;
    }

    private function noExiste(string $mensaje): JsonResponse
    {
        return response()->json(['mensaje' => $mensaje], 404);
    }
}
