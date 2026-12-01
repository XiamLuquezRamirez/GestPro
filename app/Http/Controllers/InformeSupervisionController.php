<?php

namespace App\Http\Controllers;

use App\Models\Contrato;
use App\Models\InformeSupervision;
use App\Services\Contratacion\InformesSupervision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Informes de supervisión de un contrato (fase 7C). Lectura: la lista (cualquier usuario
 * autenticado). Registrar, editar y eliminar: can:editar-datos. Registrar y editar llegan como
 * multipart/form-data, porque pueden traer el archivo.
 */
class InformeSupervisionController extends Controller
{
    private const MENSAJES = [
        'string' => 'Revisa :attribute: debe ser un texto.',
        'boolean' => 'Revisa :attribute: debe ser sí o no.',
        'date_format' => 'Escribe :attribute como año-mes-día.',
        'periodo_desde.required' => 'Escribe el inicio del periodo.',
        'periodo_hasta.required' => 'Escribe el fin del periodo.',
        'fecha_presentacion.required' => 'Escribe la fecha de presentación.',
        'presentado_por.required' => 'Elige quién presenta el informe.',
        'presentado_por.in' => 'Elige quién presenta el informe.',
        'resumen.required' => 'Escribe el resumen del informe.',
        'resumen.max' => 'El resumen admite hasta 5000 caracteres.',
        'numero.max' => 'El número del informe admite hasta 50 caracteres.',
        'archivo.file' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.mimes' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.extensions' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.max' => 'El archivo admite hasta 10 MB.',
        'archivo.uploaded' => 'No se pudo subir el archivo: vuelve a intentarlo (hasta 10 MB).',
        ...ContratoController::MENSAJES_VERSION,
        'actualizado.present' => 'Falta la versión del informe que estabas editando. Ciérralo y vuelve a abrirlo.',
        'actualizado.required' => 'Falta la versión del informe que estabas editando. Ciérralo y vuelve a abrirlo.',
        'actualizado.date' => 'La versión del informe no es válida. Ciérralo y vuelve a abrirlo.',
    ];

    private const ATRIBUTOS = [
        'numero' => 'el número del informe',
        'periodo_desde' => 'el inicio del periodo',
        'periodo_hasta' => 'el fin del periodo',
        'fecha_presentacion' => 'la fecha de presentación',
        'presentado_por' => 'quién presenta el informe',
        'resumen' => 'el resumen',
        'archivo' => 'el archivo',
        'quitar_archivo' => 'quitar el archivo',
        'actualizado' => 'la versión del informe',
    ];

    public function __construct(private readonly InformesSupervision $informes)
    {
    }

    /** Los informes del contrato, del más reciente al más antiguo. */
    public function index(string $contrato): JsonResponse
    {
        $fila = $this->contrato($contrato);
        if ($fila === null) {
            return $this->noExiste('El contrato no existe.');
        }

        return response()->json($this->informes->listar($fila));
    }

    /** Registra un informe: responde 201 con el informe y el aviso del contrato. */
    public function store(Request $request, string $contrato): JsonResponse
    {
        $fila = $this->contrato($contrato);
        if ($fila === null) {
            return $this->noExiste('El contrato no existe.');
        }
        $datos = $request->validate($this->reglas(true), self::MENSAJES, self::ATRIBUTOS);

        $informe = $this->informes->crear($fila, $datos, $request->file('archivo'), $request->user());

        return response()->json([
            'success' => true,
            'informe' => $this->informes->presentar($informe),
            'aviso_informe' => $this->informes->avisoDe($fila->fresh()),
        ], 201);
    }

    /**
     * Edita un informe (POST: puede traer el archivo). Los campos que no vienen no cambian;
     * `archivo` lo reemplaza y `quitar_archivo` lo quita. Trae `actualizado`.
     */
    public function update(Request $request, string $informe): JsonResponse
    {
        $fila = $this->informe($informe);
        if ($fila === null) {
            return $this->noExiste('El informe no existe.');
        }
        $datos = $request->validate([
            ...$this->reglas(false),
            'quitar_archivo' => ['sometimes', 'nullable', 'boolean'],
            'actualizado' => ['bail', 'required', 'string', 'date'],
        ], self::MENSAJES, self::ATRIBUTOS);

        $editado = $this->informes->editar(
            $fila,
            $datos,
            $request->file('archivo'),
            filter_var($datos['quitar_archivo'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $datos['actualizado'],
            $request->user()
        );

        return response()->json([
            'success' => true,
            'informe' => $this->informes->presentar($editado),
            'aviso_informe' => $this->informes->avisoDe(Contrato::query()->findOrFail($editado->contrato_id)),
        ]);
    }

    /** Elimina el informe y su archivo; responde el aviso del contrato. */
    public function destroy(Request $request, string $informe): JsonResponse
    {
        $fila = $this->informe($informe);
        if ($fila === null) {
            return $this->noExiste('El informe no existe.');
        }
        $contrato = $this->informes->eliminar($fila, $request->user());

        return response()->json([
            'success' => true,
            'mensaje' => 'Informe eliminado.',
            'aviso_informe' => $this->informes->avisoDe($contrato),
        ]);
    }

    /**
     * Al registrar, todo obligatorio salvo el número y el archivo. Al editar, lo que no viene no
     * cambia, y lo que viene no puede quedar vacío (salvo el número).
     */
    private function reglas(bool $crear): array
    {
        $obligatorio = fn (string ...$reglas) => $crear
            ? ['bail', 'required', ...$reglas]
            : ['sometimes', 'bail', 'required', ...$reglas];
        $fecha = $obligatorio('string', 'date_format:Y-m-d');

        return [
            'numero' => ['sometimes', 'nullable', 'bail', 'string', 'max:50'],
            'periodo_desde' => $fecha,
            'periodo_hasta' => $fecha,
            'fecha_presentacion' => $fecha,
            'presentado_por' => [...$obligatorio('string'), Rule::in(InformeSupervision::PRESENTADORES)],
            'resumen' => $obligatorio('string', 'max:5000'),
            // Como los anexos (ProyectoController::subirAnexo): hasta 10 MB. `mimes` mira el contenido y
            // `extensions` el nombre: con las dos, un PDF llamado x.html no pasa.
            'archivo' => ['sometimes', 'nullable', 'bail', 'file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'extensions:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'max:10240'],
        ];
    }

    /** El id llega como texto: uno de más de 18 cifras no cabe en un entero y tampoco existe. */
    private function contrato(string $id): ?Contrato
    {
        return preg_match('/^[0-9]{1,18}$/', $id) === 1 ? Contrato::find((int) $id) : null;
    }

    private function informe(string $id): ?InformeSupervision
    {
        return preg_match('/^[0-9]{1,18}$/', $id) === 1 ? InformeSupervision::find((int) $id) : null;
    }

    private function noExiste(string $mensaje): JsonResponse
    {
        return response()->json(['mensaje' => $mensaje], 404);
    }
}
