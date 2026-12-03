<?php

namespace App\Http\Controllers;

use App\Models\Contrato;
use App\Models\PagoContrato;
use App\Services\Contratacion\PagosContrato;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pagos reales de un contrato (fase 8A). Lectura: la lista con su resumen (cualquier usuario
 * autenticado). Registrar, editar y eliminar: can:editar-datos. Registrar y editar llegan como
 * multipart/form-data, porque pueden traer el archivo del comprobante. Las reglas de negocio
 * (topes, fechas, anulado) están en PagosContrato.
 */
class PagoContratoController extends Controller
{
    private const MENSAJES = [
        'string' => 'Revisa :attribute: debe ser un texto.',
        'boolean' => 'Revisa :attribute: debe ser sí o no.',
        'date_format' => 'Escribe :attribute como año-mes-día.',
        'concepto.required' => 'Elige qué se paga: un acta o el anticipo.',
        'concepto.in' => 'Elige qué se paga: un acta o el anticipo.',
        'acta_id.regex' => 'Elige un acta de este contrato.',
        'fecha_pago.required' => 'Escribe la fecha de pago.',
        'valor.required' => 'Escribe el valor del pago.',
        'valor.numeric' => 'Escribe el valor del pago como un número.',
        'valor.gt' => 'El valor del pago debe ser mayor que cero.',
        'valor.decimal' => 'El valor del pago admite hasta dos decimales.',
        'valor.max' => 'El valor del pago es demasiado grande.',
        'numero_comprobante.max' => 'El número del comprobante admite hasta 50 caracteres.',
        'observacion.max' => 'La observación admite hasta 2000 caracteres.',
        'archivo.file' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.mimes' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.extensions' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
        'archivo.max' => 'El archivo admite hasta 10 MB.',
        'archivo.uploaded' => 'No se pudo subir el archivo: vuelve a intentarlo (hasta 10 MB).',
        ...ContratoController::MENSAJES_VERSION,
        'actualizado.present' => 'Falta la versión del pago que estabas editando. Ciérralo y vuelve a abrirlo.',
        'actualizado.required' => 'Falta la versión del pago que estabas editando. Ciérralo y vuelve a abrirlo.',
        'actualizado.date' => 'La versión del pago no es válida. Ciérralo y vuelve a abrirlo.',
    ];

    private const ATRIBUTOS = [
        'concepto' => 'qué se paga',
        'acta_id' => 'el acta',
        'fecha_pago' => 'la fecha de pago',
        'valor' => 'el valor del pago',
        'numero_comprobante' => 'el número del comprobante',
        'observacion' => 'la observación',
        'archivo' => 'el archivo',
        'quitar_archivo' => 'quitar el archivo',
        'actualizado' => 'la versión del pago',
    ];

    public function __construct(private readonly PagosContrato $pagos)
    {
    }

    /** Los pagos del contrato, del más reciente al más antiguo, y el resumen. */
    public function index(string $contrato): JsonResponse
    {
        $fila = $this->contrato($contrato);
        if ($fila === null) {
            return $this->noExiste('El contrato no existe.');
        }

        return response()->json($this->pagos->listar($fila));
    }

    /** Registra un pago: responde 201 con el pago y el resumen del contrato. */
    public function store(Request $request, string $contrato): JsonResponse
    {
        $fila = $this->contrato($contrato);
        if ($fila === null) {
            return $this->noExiste('El contrato no existe.');
        }
        $datos = $request->validate($this->reglas(true), self::MENSAJES, self::ATRIBUTOS);

        $pago = $this->pagos->crear($fila, $datos, $request->file('archivo'), $request->user());

        return response()->json([
            'success' => true,
            'pago' => $this->pagos->presentar($pago),
            'resumen' => $this->pagos->resumen($fila->id),
        ], 201);
    }

    /**
     * Edita un pago (POST: puede traer el archivo). Los campos que no vienen no cambian; `archivo`
     * lo reemplaza y `quitar_archivo` lo quita. Trae `actualizado`.
     */
    public function update(Request $request, string $pago): JsonResponse
    {
        $fila = $this->pago($pago);
        if ($fila === null) {
            return $this->noExiste('El pago no existe.');
        }
        $datos = $request->validate([
            ...$this->reglas(false),
            'quitar_archivo' => ['sometimes', 'nullable', 'boolean'],
            'actualizado' => ['bail', 'required', 'string', 'date'],
        ], self::MENSAJES, self::ATRIBUTOS);

        $editado = $this->pagos->editar(
            $fila,
            $datos,
            $request->file('archivo'),
            filter_var($datos['quitar_archivo'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $datos['actualizado'],
            $request->user()
        );

        return response()->json([
            'success' => true,
            'pago' => $this->pagos->presentar($editado),
            'resumen' => $this->pagos->resumen($editado->contrato_id),
        ]);
    }

    /** Elimina el pago y su archivo; responde el resumen del contrato. */
    public function destroy(Request $request, string $pago): JsonResponse
    {
        $fila = $this->pago($pago);
        if ($fila === null) {
            return $this->noExiste('El pago no existe.');
        }
        $contrato = $this->pagos->eliminar($fila, $request->user());

        return response()->json([
            'success' => true,
            'mensaje' => 'Pago eliminado.',
            'resumen' => $this->pagos->resumen($contrato->id),
        ]);
    }

    /**
     * Al registrar, obligatorios el concepto, la fecha y el valor (el acta la exige el servicio si
     * el concepto es acta). Al editar, lo que no viene no cambia, y lo que viene no puede quedar vacío
     * (salvo el comprobante, la observación y el acta).
     */
    private function reglas(bool $crear): array
    {
        $obligatorio = fn (string ...$reglas) => $crear
            ? ['bail', 'required', ...$reglas]
            : ['sometimes', 'bail', 'required', ...$reglas];

        return [
            'concepto' => [...$obligatorio('string'), Rule::in(PagoContrato::CONCEPTOS)],
            'acta_id' => ['sometimes', 'nullable', 'bail', 'regex:/^[0-9]{1,18}$/'],
            'fecha_pago' => $obligatorio('string', 'date_format:Y-m-d'),
            // decimal(15,2): hasta 9.999.999.999.999,99.
            'valor' => $obligatorio('numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'),
            'numero_comprobante' => ['sometimes', 'nullable', 'bail', 'string', 'max:50'],
            'observacion' => ['sometimes', 'nullable', 'bail', 'string', 'max:2000'],
            // Como los informes de supervisión: `mimes` mira el contenido y `extensions` el nombre.
            'archivo' => ['sometimes', 'nullable', 'bail', 'file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'extensions:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'max:10240'],
        ];
    }

    /** El id llega como texto: uno de más de 18 cifras no cabe en un entero y tampoco existe. */
    private function contrato(string $id): ?Contrato
    {
        return preg_match('/^[0-9]{1,18}$/', $id) === 1 ? Contrato::find((int) $id) : null;
    }

    private function pago(string $id): ?PagoContrato
    {
        return preg_match('/^[0-9]{1,18}$/', $id) === 1 ? PagoContrato::find((int) $id) : null;
    }

    private function noExiste(string $mensaje): JsonResponse
    {
        return response()->json(['mensaje' => $mensaje], 404);
    }
}
