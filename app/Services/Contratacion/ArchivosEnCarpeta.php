<?php

namespace App\Services\Contratacion;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Archivos de una carpeta de public/ (los informes de supervisión de la 7C y los comprobantes de
 * pago de la 8A):
 * - Se guardan con un nombre único (time()_uniqid().ext, como los anexos). La extensión es la del
 *   cliente en minúsculas solo si está en EXTENSIONES; si no, se rechaza en `archivo` (un PDF
 *   llamado x.html quedaría servido como página).
 * - El nombre original se guarda recortado a 255 caracteres (varchar 255).
 * - Solo se borran archivos que existen dentro de la carpeta (una ruta con ../ no sale de ella).
 */
final class ArchivosEnCarpeta
{
    /** Extensiones con que se guarda un archivo (las mismas de la regla `mimes`). */
    public const EXTENSIONES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];

    public const TIPO_DE_ARCHIVO = 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.';

    /** @param string $carpeta la carpeta, relativa a public/ */
    public function __construct(private readonly string $carpeta)
    {
    }

    /** El nombre original, recortado al largo de la columna (varchar 255). */
    public static function nombreOriginal(UploadedFile $archivo): string
    {
        return mb_substr($archivo->getClientOriginalName(), 0, 255);
    }

    /**
     * La extensión con que se guarda: la del cliente en minúsculas, solo si está en EXTENSIONES.
     * `mimes` mira el contenido, no el nombre: sin esto un PDF llamado x.html quedaría servido
     * como página desde public/.
     */
    public static function extensionPermitida(UploadedFile $archivo): ?string
    {
        $extension = strtolower($archivo->getClientOriginalExtension());

        return in_array($extension, self::EXTENSIONES, true) ? $extension : null;
    }

    /** Mueve el archivo a la carpeta y devuelve su ruta relativa a public/. */
    public function guardar(UploadedFile $archivo): string
    {
        $extension = self::extensionPermitida($archivo);
        if ($extension === null) {
            throw ValidationException::withMessages(['archivo' => self::TIPO_DE_ARCHIVO]);
        }
        $nombre = time() . '_' . uniqid() . '.' . $extension;
        $carpeta = public_path($this->carpeta);
        if (! is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }
        $archivo->move($carpeta, $nombre);

        return $this->carpeta . '/' . $nombre;
    }

    /** Borra el archivo si existe y está dentro de la carpeta. */
    public function borrar(?string $ruta): void
    {
        if ($ruta === null) {
            return;
        }
        $carpeta = realpath(public_path($this->carpeta));
        $archivo = realpath(public_path($ruta));
        if ($carpeta !== false && $archivo !== false && is_file($archivo)
            && str_starts_with($archivo, $carpeta . DIRECTORY_SEPARATOR)) {
            unlink($archivo);
        }
    }
}
