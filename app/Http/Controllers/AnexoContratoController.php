<?php

namespace App\Http\Controllers;

use App\Models\AnexoContrato;
use App\Models\Contrato;
use App\Services\Contratacion\AnexosContrato;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Anexos de un contrato guardado: agregar (multipart/form-data, con el archivo) y eliminar, al
 * momento. can:editar-datos. Las reglas están en AnexosContrato.
 */
class AnexoContratoController extends Controller
{
    private const MENSAJES = [
        'string' => 'Revisa :attribute: debe ser un texto.',
        'descripcion.required' => 'Escribe la descripción del anexo.',
        'descripcion.max' => 'La descripción admite hasta 255 caracteres.',
        'archivo.required' => 'Elige el archivo del anexo.',
        'archivo.file' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.mimes' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.extensions' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.max' => 'El archivo admite hasta 10 MB.',
        'archivo.uploaded' => 'No se pudo subir el archivo: vuelve a intentarlo (hasta 10 MB).',
    ];

    private const ATRIBUTOS = [
        'descripcion' => 'la descripción',
        'archivo' => 'el archivo',
    ];

    public function __construct(private readonly AnexosContrato $anexos)
    {
    }

    /** Agrega el anexo: responde 201 con el anexo. */
    public function store(Request $request, string $contrato): JsonResponse
    {
        $fila = preg_match('/^[0-9]{1,18}$/', $contrato) === 1 ? Contrato::find((int) $contrato) : null;
        if ($fila === null) {
            return response()->json(['mensaje' => AnexosContrato::CONTRATO_NO_EXISTE], 404);
        }
        $datos = $request->validate([
            'descripcion' => ['bail', 'required', 'string', 'max:255'],
            // Como los informes, los pagos y las obligaciones: `mimes` mira el contenido y `extensions` el nombre.
            'archivo' => ['bail', 'required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'extensions:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'max:10240'],
        ], self::MENSAJES, self::ATRIBUTOS);

        $anexo = $this->anexos->agregar($fila, trim($datos['descripcion']), $request->file('archivo'), $request->user());

        return response()->json(['success' => true, 'anexo' => $this->anexos->presentar($anexo)], 201);
    }

    /** Elimina el anexo y su archivo (si ningún otro anexo lo usa). */
    public function destroy(Request $request, string $anexo): JsonResponse
    {
        $fila = preg_match('/^[0-9]{1,18}$/', $anexo) === 1 ? AnexoContrato::find((int) $anexo) : null;
        if ($fila === null) {
            return response()->json(['mensaje' => AnexosContrato::NO_EXISTE], 404);
        }
        $this->anexos->eliminar($fila, $request->user());

        return response()->json(['success' => true, 'mensaje' => 'Anexo eliminado.']);
    }
}
