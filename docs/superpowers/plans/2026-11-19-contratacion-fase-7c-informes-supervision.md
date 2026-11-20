# Contratación, fase 7C: informes de supervisión del contrato. Plan de implementación

> **Para quien ejecute:** SUB-SKILL REQUERIDA: usar `subagent-driven-development` (recomendada) o `executing-plans` para seguir este plan tarea por tarea. Los pasos usan casillas (`- [ ]`).

**Objetivo:** que cada contrato tenga una pestaña **"Informes de supervisión"** para registrar, editar y eliminar los informes del supervisor o de la interventoría. Cada informe lleva:
- número;
- periodo;
- fecha de presentación;
- quién lo presenta;
- resumen;
- archivo opcional.

Un contrato en ejecución sin informe en los últimos 30 días (umbral configurable) muestra **"Sin informe hace N días"** en el contrato y en las listas. Los informes **no cambian** el estado, el valor, la fecha fin ni los avances del contrato.

De paso, la fase cierra un defecto de seguridad que ya existía en las subidas de anexos y actas: guardaban el archivo con la extensión que mandaba el cliente.

**Arquitectura:**
- **Migración 26:** `2026_11_19_100025_create_informes_supervision_table` crea la tabla `informes_supervision`:
  - `contrato_id`, que se borra en cascada con el contrato;
  - `numero`, `periodo_desde`, `periodo_hasta`, `fecha_presentacion`;
  - `presentado_por` (`supervisor` o `interventoria`), `resumen`;
  - `nombre_archivo`, `ruta_archivo`;
  - `usuario_creo_id` y las marcas de tiempo;
  - índice por contrato y fecha de presentación.

  Tiene guardas, y el `down()` se detiene si hay informes. Modelo `InformeSupervision` y `Contrato::informesSupervision()`. `config/contratacion.php` gana `dias_sin_informe` (30).
- **API:** el servicio `App\Services\Contratacion\InformesSupervision` y `InformeSupervisionController` ofrecen:
  - `GET /contratos/{contrato}/informes`, de lectura;
  - `POST /contratos/{contrato}/informes`, para crear (multipart);
  - `POST /informes-supervision/{informe}`, para editar, con versión: edición parcial, archivo nuevo o `quitar_archivo`;
  - `DELETE /informes-supervision/{informe}`.

  Las escrituras exigen `can:editar-datos`. Cada cambio queda en el historial del contrato (`informe_registrado`, `informe_editado`, `informe_eliminado`).
- **Archivos:** se guardan en `public/informes_supervision`, ignorada por git, con extensión de una lista blanca. Se borran al reemplazarlos, quitarlos o eliminar el informe. Las subidas de anexos y actas usan la misma lista blanca de extensiones.
- **Aviso:** `aviso_informe` (`{dias, desde, ultimo_informe, referencia}` o null) va en `presentar()`, la búsqueda, el detalle, `listarContratos` y GET /proyectos, con una sola consulta por listado. Un contrato con informes no se elimina, se anula.
- **Pantallas:**
  - la pestaña "Informes de supervisión (N)" del editor (`InformesSupervision.jsx`), con su diálogo;
  - la franja del aviso en la información del contrato;
  - el chip "Sin informe hace N días" en el módulo Contratos, la lista de Parámetros y la ficha del proyecto;
  - las utilidades puras en `utils/informesSupervision.js`, con pruebas Vitest.

**Tecnologías:** Laravel 12, PHP 8.2, MariaDB 10.4, React 18 con Laravel Mix y react-router, PHPUnit sobre SQLite en memoria, Vitest.

**Fuente:**
- La propuesta `docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md`, aprobada:
  - sección 3: los informes de supervisión como registro liviano (periodo, fecha, resumen y anexo);
  - fase 7: cada pieza se entrega por separado y no altera el avance físico ni el financiero;
  - reglas R13 y R15.
- Las fases 7A y 7B, aplicadas, cuyos patrones sigue.
- Decisiones del usuario (2026-11-19), abajo.

**Estado de partida:** rama `feature/contratacion`, igual a `main` (`c248756`). Las fases 7A y 7B están validadas y aplicadas en `gest_pro`. Pasan 1391 pruebas PHP y 969 JS.

**Datos reales comprobados hoy en `gest_pro`:** 7 contratos. Seis están en ejecución, con fechas de inicio de enero y marzo de 2026 y sin acta de inicio; uno está liquidado. Hay 0 anexos. La tabla nace vacía y ninguna cifra cambia, pero **los 6 contratos en ejecución mostrarán desde el primer día "Sin informe hace N días"**.

---

## Reglas de ejecución

- **Nada de esto se aplica a `gest_pro` sin autorización del usuario.** Allí nunca se usa `migrate:rollback`: si hay que volver atrás, se restaura el respaldo. La tarea 7 aplica la migración 26, y solo con un sí explícito.
- **La viabilización no cambia ni una respuesta ni una cifra.** Las pruebas existentes de `tests/Feature/Viabilizacion/**`, los fixtures de paridad (`tests/Fixtures/paridad_*`) y `ExpedientesContratacionAisladosTest` no se modifican y deben pasar.
- **Pruebas existentes que cambian:**
  - **PHP:** `ContratosApiTest` gana `aviso_informe` en la respuesta exacta y el texto nuevo de "no se puede eliminar" (con informes). `ContratosBusquedaApiTest` gana la clave en la fila de búsqueda.
  - **JS:** solo hay archivos de prueba nuevos.
- Commits autorizados solo en `feature/contratacion`. Sin push. Mensajes en inglés, terminados con la línea `Co-Authored-By` del modelo que comitea.
- Nomenclatura en español sin tildes para tablas, columnas, clases y métodos nuevos. Los textos para el usuario van en español con tuteo. Las migraciones, que son herramientas del operador, conservan el registro de usted.
- **"Hoy" en la zona `config('contratacion.zona')` (`America/Bogota`)**, con `AvisosContratacion::hoy()` en PHP y `fechaHoyBogota()` en JS.
- Pruebas: `php artisan test` sin definir `DB_DATABASE`, para que use SQLite en memoria, y `npm test`. Las pruebas de archivos usan una carpeta pública temporal y no dejan nada en `public/`. Si Vitest crea `resources/js/node_modules`, se borra.
- **Aplicar los bloques exactos.** Cada reemplazo aparece una sola vez en su archivo. Si no lo encuentras tal cual, detente y avisa. Se recomienda aplicarlos con un script que los lea del plan y exija una coincidencia por reemplazo.
- **No usar `git stash`, `git clean` ni `git checkout -- .`:** el usuario tiene stashes y cambios propios.
- El usuario suele tener `npm run watch` corriendo, que reescribe `public/`. Solo la tarea 4 comitea `public/`, después de `npm run production`. Nunca se comitea `public/informes_supervision`.
- No tocar ni comitear `public/images/marca-completa.png` ni `public/images/marca-completa1.png`: son cambios del usuario.
- `.env` está versionado: nunca se agrega a un commit. Comitear siempre con rutas explícitas.
- `$TMP_DIR` es el directorio temporal de la sesión, fuera del repositorio. Hay que definirlo en cada comando, porque el estado de la terminal no se conserva.
- **MariaDB no hace transaccional el DDL.** Por eso la migración 26 lleva guardas en la tabla, el índice y cada clave foránea, y se puede reintentar.
- **El prefijo de la API (`/GestPro`) es también la base del SPA.** `GET /contratos/{contrato}/informes` no coincide con ninguna ruta del SPA, que usa `/contratos/:id`. Las demás rutas son POST o DELETE.

## Decisiones de este plan

**Decisiones del usuario (2026-11-19)**
1. **Pestaña propia** "Informes de supervisión" en el contrato, con agregar, editar y eliminar.
2. **Datos livianos:** número, periodo, fecha de presentación, quién lo presenta (supervisor o interventoría), resumen y archivo opcional. No tocan los avances.
3. **Aviso cada 30 días (configurable):** "Sin informe hace N días" para los contratos en ejecución. La cuenta empieza en el último informe; si no hay ninguno, en el acta de inicio, y si tampoco hay acta, en la fecha de inicio.
4. **Carpeta propia** `public/informes_supervision`, con las reglas de los anexos (PDF, Word, Excel, JPG o PNG; hasta 10 MB).

**API y reglas**
- **Validación (422 por campo, mensajes con tuteo):**
  - las tres fechas son obligatorias;
  - el periodo termina después de empezar ("El periodo debe terminar después de empezar.");
  - la fecha de presentación no es posterior a hoy ni anterior al inicio del periodo;
  - quién lo presenta debe estar en la lista;
  - el resumen es obligatorio (hasta 5000 caracteres) y el número admite hasta 50;
  - el archivo debe tener tipo y extensión de la lista y pesar hasta 10 MB ("El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.").
- **Estado del contrato:** un contrato anulado no recibe informes nuevos (422 "El contrato está anulado."). Los informes que ya tenía se pueden editar y eliminar. Los contratos terminados y liquidados sí reciben informes, para los finales.
- **Editar:**
  - es parcial: lo que no llega no cambia, y las reglas se comprueban sobre lo que quedaría guardado;
  - exige `actualizado` del informe; si no coincide, 409 "Otra persona cambió este informe mientras lo editabas…";
  - sin cambios, no guarda nada ni deja historial;
  - un archivo nuevo reemplaza al anterior, y `quitar_archivo` quita el actual.
- **Informe que no existe:** 404 "El informe no existe.", también si otra persona lo borró en paralelo.
- **Archivos:**
  - nombre único; la extensión sale de la lista blanca, en minúsculas;
  - el nombre original se recorta a 255 caracteres;
  - si falla la transacción, se borra el archivo nuevo;
  - el anterior se borra solo después del commit, y solo si está dentro de la carpeta.
- **El contrato no se toca:** registrar o editar un informe no cambia su `updated_at`, así que el formulario abierto del contrato no da 409.
- **Eliminar el contrato:** si tiene informes, no se elimina ("Este contrato tiene actas, actividades, modificaciones o informes: anúlalo en vez de eliminarlo.").
- **Anexos y actas (`subirAnexo`, `subirActa`):** aplican la misma lista blanca de extensiones y guardan con la extensión permitida. Para archivos válidos responden igual que antes.

**Aviso `aviso_informe`**
- Solo aparece en contratos `en_ejecucion`, y cuando `dias >= dias_sin_informe`.
- `referencia` dice qué fecha se usó: `informe`, `acta_inicio` o `fecha_inicio`.
- Si el contrato no tiene ninguna de esas fechas, o la fecha de inicio es futura, no avisa.
- En los listados hace una sola consulta (`MAX(fecha_presentacion)` por contrato), y ninguna si no hay contratos en ejecución.

**Pantallas**
- **La pestaña** "Informes de supervisión (N)" aparece en contratos guardados y pide la lista al abrir el contrato.
  - Columnas: número, periodo, presentado, quién lo presenta, resumen (recortado, con "Ver más") y archivo.
  - Solo quien puede editar ve agregar, editar y eliminar.
  - En un contrato anulado no aparece "Agregar informe".
- **El diálogo:**
  - la fecha de presentación empieza en hoy, con la nota "El aviso «Sin informe» cuenta desde la fecha de presentación del último informe.";
  - permite quitar o reemplazar el archivo;
  - muestra los errores bajo cada campo;
  - un 409 o un 404 lo cierran, recargan la lista y avisan;
  - un cerrojo evita el doble envío.
- **La franja de la información:**
  - con informes: "Sin informe de supervisión hace N días (último: …)";
  - sin informes: "… (desde el acta de inicio, el …)" o "… (desde el inicio del contrato, el …)".
- **El chip** "Sin informe hace N días" aparece en el módulo Contratos, la lista de Parámetros y la ficha del proyecto.

## Fuera de esta etapa

- Pagos y obligaciones, solo si se confirman.
- **Archivos sin autenticación:** se sirven desde `public/` a quien conozca la URL, igual que los anexos. Protegerlos sería un cambio aparte para todos los archivos.

## Lo que ya se ensayó

El plan se ensayó completo en un clon descartable fuera del repositorio, y este documento se generó con el código de ese ensayo. Un script comprobó que aplicar sus bloques sobre la rama reproduce el ensayo exactamente.

- **Pruebas:** con el código de las tareas 2 y 3 pasan 1455 pruebas PHP y 997 JS. Cada tarea pasa también sus suites completas.
  - **Pruebas PHP existentes que cambiaron, todas de contratación:**
    - `ContratosApiTest`: la clave nueva y el texto de "no se elimina";
    - `ContratosBusquedaApiTest`: la clave nueva.
  - No cambió ninguna prueba de viabilización ni ningún fixture de paridad.
- **Migración en una copia de `gest_pro` con los datos reales:**
  - migrar, revertir y volver a migrar dio `SIN DIFERENCIAS` en las seis comparaciones;
  - la tabla nació vacía;
  - con informes registrados, revertir se detiene con su mensaje.
- **En el navegador, sobre esa copia,** con un Administrador y un usuario Consulta de prueba creados solo en la copia, el 2026-11-19:
  - **`/contratos`:** los 6 contratos en ejecución mostraron "Sin informe hace N días" (322 días los que empezaron el 01/01/2026). El liquidado no lo mostró.
  - **C-TEST-001:** la franja "Sin informe de supervisión hace 322 días (desde el inicio del contrato, el 01/01/2026)" y la pestaña "Informes de supervisión (0)" con "Este contrato aún no tiene informes de supervisión.".
  - **Validación:** un periodo invertido mostró "El periodo debe terminar después de empezar." bajo el campo.
  - **Agregar un informe** (01/10/2026 al 31/10/2026, Supervisor, con un PDF):
    - salió "Informe agregado" y la pestaña pasó a "(1)";
    - el archivo quedó en `public/informes_supervision` y se sirvió como `application/pdf`;
    - la franja desapareció.
  - **409:** con el diálogo abierto, otra persona editó por API. Salió "No se guardó el informe" y se conservó el cambio ajeno.
  - **Reemplazar el archivo:** salió "Informe actualizado" y el archivo anterior se borró del disco.
  - **Eliminar:** pidió confirmación, borró el archivo y el aviso volvió.
  - **Consulta:** vio la pestaña y la lista sin "Agregar informe"; crear por API le dio 403.
  - **Base:** estado, valor, fecha fin y avances iguales. El historial registró `informe_registrado`, `informe_editado` e `informe_eliminado`.
- **Las correcciones de la revisión** (abajo) se comprobaron con pruebas automáticas. La verificación en el navegador se hizo antes de ellas: la tarea 5 de este plan la repite con el código final.
- **Una revisión independiente** encontró 1 hallazgo alto, sin medios, y 8 bajos. Se corrigieron en las tareas correspondientes, salvo dos bajos aceptados.
  - **Alto (seguridad):** el archivo se guardaba con la extensión del cliente. Un HTML o SVG con contenido de PDF pasaba `mimes` y quedaba servido como página desde `public/`.
    - Ahora la extensión debe estar en una lista blanca y se guarda en minúsculas.
    - El mismo defecto existía en las subidas de anexos y actas, y se corrigió allí sin cambiar sus respuestas para archivos válidos.
  - **Bajos corregidos:**
    - un informe borrado por otra persona responde 404 en español, y la pantalla lo trata como el 409;
    - el doble envío queda bloqueado con un cerrojo;
    - el nombre original del archivo se recorta a 255 caracteres;
    - el aviso dice si cuenta desde un informe, desde el acta de inicio o desde la fecha de inicio;
    - el diálogo explica desde dónde cuenta el aviso;
    - `public/informes_supervision` está en `.gitignore`.
  - **Bajos aceptados:**
    - los archivos se sirven sin autenticación, igual que los anexos;
    - el aviso cuenta desde la fecha de presentación, así que un informe atrasado registrado hoy no lo quita. Es lo que pide la especificación.

---

### Tarea 1: Punto de partida y fotos con el código actual

Las fotos se toman **antes de cambiar código**. La copia `gestpro_verif_tmp` se conserva hasta la tarea 5.

- [ ] **Paso 1: Comprobar la rama, el estado y las pruebas**

Run: `git branch --show-current`
Expected: `feature/contratacion`

Run: `git status --short`
Expected: como mucho, `public/` (si corre `npm run watch`) y las dos imágenes del usuario.

Run: `php artisan test`
Expected: pasan todas, 1391. Si alguna falla, detenerse y avisar.

Run: `npm test`
Expected: pasan todas, 969.

- [ ] **Paso 2: Crear la copia descartable**

```bash
/c/xampp/mysql/bin/mysql -u root -e "DROP DATABASE IF EXISTS gestpro_verif_tmp; CREATE DATABASE gestpro_verif_tmp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

```bash
/c/xampp/mysql/bin/mysqldump -u root gest_pro | /c/xampp/mysql/bin/mysql -u root gestpro_verif_tmp
```

Si MySQL no responde (`ERROR 2002`), está apagado. Hay que pedirle al usuario que lo arranque desde XAMPP.

- [ ] **Paso 3: Crear los scripts de comprobación**

Si siguen en `$TMP_DIR` desde etapas anteriores, se reutilizan tal cual. Si no, se crean con este contenido.

`$TMP_DIR/gestpro_foto_contratacion2.php` toma los expedientes, con la API de viabilización, y las plantillas y requisitos del catálogo:

```php
<?php
// Foto para comparar antes y después de migrar: los expedientes, que esta etapa no debe tocar,
// y las plantillas y requisitos del catálogo, que las migraciones 16 y 17 amplían.
// Uso, desde la raíz del repositorio:
//   php gestpro_foto_contratacion2.php <archivo.json> <base esperada> [--solo-tablas]
// --solo-tablas lee las tablas sin pasar por el servicio de expedientes.
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\ProyectoExpediente;
use App\Services\Viabilizacion\ExpedienteService;
use Illuminate\Support\Facades\DB;

if (DB::getDatabaseName() !== $argv[2]) {
    exit('Abortado: la base es ' . DB::getDatabaseName() . ", se esperaba {$argv[2]}\n");
}

$columnasExpediente = ['id', 'proyecto_id', 'fase_sgr', 'fecha_configuracion', 'estado', 'fecha_radicado',
    'usuario_radicado_id', 'created_at', 'usuario_creo_id'];
$columnasFila = ['id', 'expediente_id', 'requisito_catalogo_id', 'aplica', 'cumplido', 'fecha_cumplido',
    'usuario_cumplido_id', 'observacion', 'soporte_archivo', 'soporte_nombre', 'orden', 'estado_aplicabilidad',
    'caracter', 'responsable_id', 'titulo_propio'];
// Solo las columnas que existían antes de esta etapa.
$columnasProceso = ['id', 'proyecto', 'codigo_proceso', 'tipo_proceso', 'modalidad', 'entidad_contratante',
    'tipo_proponente', 'entidad_proponente', 'monto'];

$foto = [
    'tablas' => [
        'expedientes' => DB::table('proyectos_expedientes')->orderBy('id')->get($columnasExpediente),
        'expediente_plantillas' => DB::table('expediente_plantillas')->orderBy('expediente_id')->orderBy('catalogo_version_id')->get(),
        'filas' => DB::table('proyectos_requisitos')->orderBy('id')->get($columnasFila),
        'origenes' => DB::table('proyecto_requisito_origenes')->orderBy('proyecto_requisito_id')->orderBy('requisito_catalogo_id')->get(),
        'modalidades' => DB::table('modalidades')->orderBy('id')->get(['id', 'nombre', 'activo']),
        'procesos' => DB::table('procesos_licitacion')->orderBy('id')->get($columnasProceso),
        'contratos_proceso' => DB::table('contratos')->orderBy('id')->pluck('proceso_licitacion', 'id'),
        'plantillas' => DB::table('plantillas_checklist')->orderBy('id')->get(['id', 'clave', 'nombre', 'motor', 'activo', 'todas_fuentes', 'todos_sectores']),
        'requisitos' => DB::table('requisitos_catalogo')->orderBy('id')->get(['id', 'catalogo_version_id', 'clave', 'texto', 'orden', 'activo', 'caracter', 'codigo_comun']),
    ],
];

if (! in_array('--solo-tablas', $argv, true)) {
    $servicio = app(ExpedienteService::class);
    $foto['api'] = [
        'resumen' => $servicio->resumenPorProyecto(),
        'expedientes' => ProyectoExpediente::query()->orderBy('id')->get()
            ->map(fn (ProyectoExpediente $e) => $servicio->presentar($e))->all(),
    ];
}

file_put_contents($argv[1], json_encode($foto, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo 'Expedientes: ' . count($foto['tablas']['expedientes']) . ', filas: ' . count($foto['tablas']['filas'])
    . ', plantillas: ' . count($foto['tablas']['plantillas']) . ', requisitos: ' . count($foto['tablas']['requisitos'])
    . (isset($foto['api']) ? ', con API' : ', solo tablas') . "\n";
```

`$TMP_DIR/gestpro_foto_contratacion3.php` toma los contratos con su ejecución, los procesos y los listados de la API:

```php
<?php
// Foto para comparar antes y después de migrar: contratos (con su ejecución), procesos y
// expedientes de viabilización, que esta etapa no debe alterar.
// Uso, desde la raíz del repositorio:
//   php gestpro_foto_contratacion3.php <archivo.json> <base esperada> [--solo-tablas]
// --solo-tablas lee las tablas sin pasar por controladores ni servicios.
// El estado del contrato cambia a propósito (texto libre → valor controlado): se compara el
// texto original, que la migración guarda en estado_original.
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\ProyectoController;
use App\Models\ProyectoExpediente;
use App\Services\Viabilizacion\ExpedienteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (DB::getDatabaseName() !== $argv[2]) {
    exit('Abortado: la base es ' . DB::getDatabaseName() . ", se esperaba {$argv[2]}\n");
}

// Solo las columnas que existían antes de esta etapa (sin estado, que se compara aparte).
$columnasContrato = ['id', 'proyecto', 'n_contrato', 'objeto', 'contratante', 'contratista', 'valor', 'valor_inicial',
    'fecha_inicio', 'fecha_fin', 'fecha_fin_inicial', 'interventoria', 'avance_fisico', 'avance_financiero',
    'anticipo', 'porcentaje_anticipo', 'proceso_licitacion'];
$columnasProceso = ['id', 'proyecto', 'codigo_proceso', 'tipo_proceso', 'modalidad', 'entidad_contratante',
    'tipo_proponente', 'entidad_proponente', 'monto', 'objeto', 'plataforma', 'url_proceso', 'estado',
    'usuario_creo_id', 'created_at', 'updated_at'];
$estadoTexto = Schema::hasColumn('contratos', 'estado_original') ? 'COALESCE(estado_original, estado)' : 'estado';

$foto = [
    'tablas' => [
        'contratos' => DB::table('contratos')->orderBy('id')->get($columnasContrato),
        'estado_texto' => DB::table('contratos')->orderBy('id')->pluck(DB::raw($estadoTexto), 'id'),
        'procesos' => DB::table('procesos_licitacion')->orderBy('id')->get($columnasProceso),
        'actas' => DB::table('avance_financiero')->orderBy('id')->get(),
        'actividades' => DB::table('actividades_contrato')->orderBy('id')->get(),
        'avances_actividad' => DB::table('actividad_avances')->orderBy('id')->get(),
        'modificaciones' => DB::table('modificaciones_contrato')->orderBy('id')->get(),
        'anexos' => DB::table('anexos_contratos')->orderBy('id')->get(),
        'expedientes' => DB::table('proyectos_expedientes')->orderBy('id')->get(['id', 'proyecto_id', 'estado']),
        'filas' => DB::table('proyectos_requisitos')->orderBy('id')->get(['id', 'expediente_id', 'cumplido', 'estado_aplicabilidad']),
    ],
];

if (! in_array('--solo-tablas', $argv, true)) {
    $controlador = app(ProyectoController::class);
    $sinEstado = function (array $contrato): array {
        unset($contrato['estado']);

        return $contrato;
    };
    $porProyecto = [];
    foreach (DB::table('contratos')->whereNotNull('proyecto')->distinct()->orderBy('proyecto')->pluck('proyecto') as $proyecto) {
        $respuesta = $controlador->listarContratos(new Request(['proyecto' => $proyecto]));
        $porProyecto[$proyecto] = array_map($sinEstado, json_decode($respuesta->getContent(), true));
    }
    $proyectos = json_decode($controlador->proyectos()->getContent(), true);
    $contratosDeProyectos = [];
    foreach ($proyectos as $proyecto) {
        foreach ($proyecto['contratos'] ?? [] as $contrato) {
            $contratosDeProyectos[$contrato['id']] = $sinEstado($contrato);
        }
    }
    ksort($contratosDeProyectos);
    $servicio = app(ExpedienteService::class);
    $foto['api'] = [
        'listar_contratos' => $porProyecto,
        'contratos_en_proyectos' => $contratosDeProyectos,
        'resumen_expedientes' => $servicio->resumenPorProyecto(),
        'expedientes' => ProyectoExpediente::query()->orderBy('id')->get()
            ->map(fn (ProyectoExpediente $e) => $servicio->presentar($e))->all(),
    ];
}

file_put_contents($argv[1], json_encode($foto, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo 'Contratos: ' . count($foto['tablas']['contratos']) . ', procesos: ' . count($foto['tablas']['procesos'])
    . ', actas: ' . count($foto['tablas']['actas']) . ', expedientes: ' . count($foto['tablas']['expedientes'])
    . (isset($foto['api']) ? ', con API' : ', solo tablas') . "\n";
```

`$TMP_DIR/gestpro_comparar_contratacion3.php` es el mismo comparador para las dos fotos:

```php
<?php
// Comprueba que todo lo que había antes sigue igual después. Lo nuevo (campos que la etapa
// agrega) se permite; un valor distinto o algo que falta, no.
// Uso: php gestpro_comparar_contratacion3.php <antes.json> <despues.json>

function comparar(mixed $antes, mixed $despues, string $ruta, array &$diferencias): void
{
    if (is_array($antes)) {
        if (! is_array($despues)) {
            $diferencias[] = "{$ruta}: ya no es una lista u objeto";

            return;
        }
        foreach ($antes as $clave => $valor) {
            if (! array_key_exists($clave, $despues)) {
                $diferencias[] = "{$ruta}.{$clave}: falta";
                continue;
            }
            comparar($valor, $despues[$clave], "{$ruta}.{$clave}", $diferencias);
        }

        return;
    }
    if ($antes !== $despues) {
        $diferencias[] = "{$ruta}: " . json_encode($antes, JSON_UNESCAPED_UNICODE) . ' → ' . json_encode($despues, JSON_UNESCAPED_UNICODE);
    }
}

$antes = json_decode(file_get_contents($argv[1]), true);
$despues = json_decode(file_get_contents($argv[2]), true);
$diferencias = [];
comparar($antes, $despues, '', $diferencias);

if ($diferencias) {
    echo 'DIFERENCIAS: ' . count($diferencias) . "\n" . implode("\n", array_slice($diferencias, 0, 40)) . "\n";
    exit(1);
}
echo "SIN DIFERENCIAS\n";
```

- [ ] **Paso 4: Tomar las fotos de antes, con el código actual**

Desde la raíz del repositorio, por cada foto (`2` y `3`), una completa y una solo de tablas:

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c13_antes_$f.json" gestpro_verif_tmp; DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c13_tablas_antes_$f.json" gestpro_verif_tmp --solo-tablas; done
```

Expected: `Expedientes: 14, filas: 331, plantillas: 5, requisitos: 241` y `Contratos: 7, procesos: 3, actas: 2, expedientes: 14`, con las cifras actuales de `gest_pro`.

---

### Tarea 2: API de informes de supervisión (migración 26)

La migración 26 con la tabla `informes_supervision`, el modelo y `dias_sin_informe` en la configuración; el servicio `InformesSupervision` y `InformeSupervisionController` con la lista, crear, editar (con versión, archivo nuevo o `quitar_archivo`) y eliminar, el historial y los archivos en `public/informes_supervision` con extensión de lista blanca; `aviso_informe` (con `referencia`) en `presentar()`, la búsqueda, el detalle, `listarContratos` y GET /proyectos; los informes impiden eliminar el contrato. Las subidas de anexos y actas aplican la misma lista blanca de extensiones. El contrato no cambia.

**Files:**
- Create: `app/Http/Controllers/InformeSupervisionController.php`
- Create: `app/Models/InformeSupervision.php`
- Create: `app/Services/Contratacion/InformesSupervision.php`
- Create: `database/migrations/2026_11_19_100025_create_informes_supervision_table.php`
- Test (create): `tests/Feature/Contratacion/InformesSupervisionApiTest.php`
- Test (create): `tests/Feature/Contratacion/SubidaArchivosContratoApiTest.php`
- Modify: `.gitignore`
- Modify: `app/Http/Controllers/ProyectoController.php`
- Modify: `app/Models/Contrato.php`
- Modify: `app/Services/Contratacion/ContratosService.php`
- Modify: `config/contratacion.php`
- Modify: `routes/contratacion.php`
- Test: `tests/Feature/Contratacion/ContratosApiTest.php`
- Test: `tests/Feature/Contratacion/ContratosBusquedaApiTest.php`

- [ ] **Paso 1: Escribir las pruebas que fallan**

Crear `tests/Feature/Contratacion/InformesSupervisionApiTest.php`:

```php
<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\Contrato;
use App\Models\InformeSupervision;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Contratacion\InformesSupervision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 7C: informes de supervisión del contrato (GET/POST /contratos/{id}/informes,
 * POST/DELETE /informes-supervision/{id}), su archivo en public/informes_supervision, el historial,
 * el aviso `aviso_informe` en los listados y la migración 26. Hoy es el 19 de noviembre de 2026 (en
 * Bogotá) salvo que la prueba diga otra cosa. La carpeta pública es una temporal: nada queda en
 * public/.
 */
class InformesSupervisionApiTest extends TestCase
{
    use RefreshDatabase;

    private const HOY = '2026-11-19';

    private const CARPETA = 'informes_supervision';

    private Proyecto $proyecto;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(self::HOY . ' 10:00:00');
        $this->proyecto = Proyecto::create(['nombre' => 'Acueducto veredal']);
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-informes-' . uniqid();
        File::ensureDirectoryExists($this->publico);
        $this->app->usePublicPath($this->publico);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publico);
        parent::tearDown();
    }

    private function como(Rol|User $quien = Rol::Gestor): static
    {
        $usuario = $quien instanceof User ? $quien : User::factory()->create(['rol' => $quien]);

        return $this->withHeader('Authorization', 'Bearer ' . auth('api')->login($usuario));
    }

    private function contrato(array $mas = []): Contrato
    {
        return Contrato::create([
            'proyecto' => $this->proyecto->id,
            'n_contrato' => 'C-001-2026',
            'objeto' => 'Construcción del acueducto veredal',
            'valor_inicial' => 1000000,
            'valor' => 1000000,
            'fecha_inicio' => '2026-02-01',
            'fecha_fin_inicial' => '2026-12-31',
            'fecha_fin' => '2026-12-31',
            'avance_fisico' => 80,
            'avance_financiero' => 60,
            'estado' => Contrato::EN_EJECUCION,
            ...$mas,
        ]);
    }

    private function datos(array $mas = []): array
    {
        return [
            'numero' => 'INF-01',
            'periodo_desde' => '2026-10-01',
            'periodo_hasta' => '2026-10-31',
            'fecha_presentacion' => '2026-11-05',
            'presentado_por' => 'supervisor',
            'resumen' => 'Avance de excavaciones y redes según lo programado.',
            ...$mas,
        ];
    }

    private function crear(Contrato $contrato, array $mas = [], Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->post("/GestPro/contratos/{$contrato->id}/informes", $this->datos($mas), ['Accept' => 'application/json']);
    }

    private function editar(int $informe, array $datos, Rol|User $quien = Rol::Gestor, bool $conVersion = true)
    {
        if ($conVersion) {
            $datos = ['actualizado' => $this->version($informe), ...$datos];
        }

        return $this->como($quien)->post("/GestPro/informes-supervision/{$informe}", $datos, ['Accept' => 'application/json']);
    }

    private function version(int $informe): ?string
    {
        return InformeSupervision::find($informe)?->updated_at?->format('Y-m-d H:i:s');
    }

    private function pdf(string $nombre = 'informe.pdf', int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, $kb, 'application/pdf');
    }

    private function enDisco(?string $ruta): bool
    {
        return $ruta !== null && is_file($this->publico . DIRECTORY_SEPARATOR . $ruta);
    }

    /**
     * Los archivos de la carpeta de informes. En Windows, un archivo borrado mientras el
     * UploadedFile::fake() de la prueba todavía tiene abierto su temporal sigue en el listado
     * (borrado pendiente) aunque is_file() ya diga que no existe: no cuenta.
     */
    private function archivos(): array
    {
        $carpeta = $this->publico . DIRECTORY_SEPARATOR . self::CARPETA;
        if (! is_dir($carpeta)) {
            return [];
        }

        return array_values(array_filter(
            array_diff(scandir($carpeta), ['.', '..']),
            fn (string $nombre) => is_file($carpeta . DIRECTORY_SEPARATOR . $nombre),
        ));
    }

    /** @return list<array{0: string, 1: ?array, 2: ?array}> */
    private function eventos(Contrato $contrato): array
    {
        return DB::table('checklist_historial')
            ->where('entidad_tipo', 'contrato')
            ->where('entidad_id', $contrato->id)
            ->orderBy('id')->get()
            ->map(fn ($h) => [$h->evento, json_decode((string) $h->antes, true), json_decode((string) $h->despues, true)])
            ->all();
    }

    /** Lo que los informes no deben tocar del contrato. */
    private function intocable(Contrato $contrato): array
    {
        $c = $contrato->fresh();

        return [
            $c->avance_fisico, $c->avance_financiero, (string) $c->valor, (string) $c->valor_inicial,
            $c->fecha_fin?->format('Y-m-d'), $c->fecha_fin_inicial?->format('Y-m-d'), $c->estado,
            $c->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    // ------------------------------------------------------------------ permisos y 404

    public function test_sin_token_responde_401_y_consulta_lee_pero_no_escribe(): void
    {
        $c = $this->contrato();
        // Sin pasar por la API: así el pedido sin token no lleva el de otra prueba.
        $id = InformeSupervision::create([...$this->datos(), 'contrato_id' => $c->id])->id;

        $this->getJson("/GestPro/contratos/{$c->id}/informes")->assertUnauthorized();
        $this->postJson("/GestPro/contratos/{$c->id}/informes", $this->datos())->assertUnauthorized();
        $this->postJson("/GestPro/informes-supervision/{$id}", ['resumen' => 'x'])->assertUnauthorized();
        $this->deleteJson("/GestPro/informes-supervision/{$id}")->assertUnauthorized();

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/informes")->assertOk()->assertJsonCount(1);
        $this->crear($c, [], Rol::Consulta)->assertForbidden();
        $this->editar($id, ['resumen' => 'Otro'], Rol::Consulta)->assertForbidden();
        $this->como(Rol::Consulta)->deleteJson("/GestPro/informes-supervision/{$id}")->assertForbidden();

        $this->assertSame(1, InformeSupervision::count());
        $this->assertSame('Avance de excavaciones y redes según lo programado.', InformeSupervision::find($id)->resumen);

        // El administrador sí escribe.
        $this->crear($c, [], Rol::Administrador)->assertCreated();
    }

    public function test_lo_que_no_existe_responde_404(): void
    {
        $this->como()->getJson('/GestPro/contratos/9999/informes')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/contratos/9999/informes', $this->datos())
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/informes-supervision/9999', ['actualizado' => '2026-11-19 10:00:00'])
            ->assertNotFound()->assertExactJson(['mensaje' => 'El informe no existe.']);
        $this->como()->deleteJson('/GestPro/informes-supervision/9999')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El informe no existe.']);
        // Un id de más de 18 cifras tampoco existe (no revienta).
        $this->como()->getJson('/GestPro/contratos/12345678901234567890/informes')->assertNotFound();
    }

    // ------------------------------------------------------------------ crear

    public function test_crea_un_informe_sin_archivo(): void
    {
        $c = $this->contrato();
        $usuario = User::factory()->create(['rol' => Rol::Gestor, 'name' => 'Ana Gestora']);
        $antes = $this->intocable($c);

        $r = $this->crear($c, ['numero' => '  INF-01  '], $usuario)->assertCreated();

        $id = $r->json('informe.id');
        $r->assertExactJson([
            'success' => true,
            'informe' => [
                'id' => $id,
                'numero' => 'INF-01',
                'periodo_desde' => '2026-10-01',
                'periodo_hasta' => '2026-10-31',
                'fecha_presentacion' => '2026-11-05',
                'presentado_por' => 'supervisor',
                'resumen' => 'Avance de excavaciones y redes según lo programado.',
                'nombre_archivo' => null,
                'ruta_archivo' => null,
                'usuario_creo' => 'Ana Gestora',
                'created_at' => '2026-11-19 10:00:00',
                'updated_at' => '2026-11-19 10:00:00',
            ],
            // El 5 de noviembre fue hace 14 días: no avisa.
            'aviso_informe' => null,
        ]);
        $fila = InformeSupervision::find($id);
        $this->assertSame($c->id, (int) $fila->contrato_id);
        $this->assertSame($usuario->id, (int) $fila->usuario_creo_id);
        $this->assertSame([], $this->archivos());
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_crea_un_informe_con_archivo_en_su_carpeta(): void
    {
        $c = $this->contrato();

        $r = $this->crear($c, ['archivo' => $this->pdf('Informe octubre.pdf'), 'numero' => ''])->assertCreated();

        $this->assertNull($r->json('informe.numero'));
        $this->assertSame('Informe octubre.pdf', $r->json('informe.nombre_archivo'));
        $ruta = $r->json('informe.ruta_archivo');
        $this->assertMatchesRegularExpression('#^informes_supervision/\d+_[0-9a-f]+\.pdf$#', $ruta);
        $this->assertTrue($this->enDisco($ruta));
        $this->assertCount(1, $this->archivos());
    }

    #[DataProvider('estadosQueRecibenInformes')]
    public function test_los_estados_distintos_de_anulado_reciben_informes(string $estado): void
    {
        $this->crear($this->contrato(['estado' => $estado]))->assertCreated();
    }

    public static function estadosQueRecibenInformes(): array
    {
        return [
            'celebrado' => [Contrato::CELEBRADO],
            'en ejecución' => [Contrato::EN_EJECUCION],
            'suspendido' => [Contrato::SUSPENDIDO],
            'terminado' => [Contrato::TERMINADO],
            'liquidado' => [Contrato::LIQUIDADO],
        ];
    }

    public function test_un_contrato_anulado_no_recibe_informes_ni_queda_su_archivo(): void
    {
        $c = $this->contrato(['estado' => Contrato::ANULADO]);

        $this->crear($c, ['archivo' => $this->pdf()])->assertUnprocessable()
            ->assertExactJson(['mensaje' => 'El contrato está anulado.']);

        $this->assertSame(0, InformeSupervision::count());
        $this->assertSame([], $this->archivos());
        $this->assertSame([], $this->eventos($c));
    }

    // ------------------------------------------------------------------ validaciones

    public static function invalidos(): array
    {
        return [
            'sin periodo desde' => [['periodo_desde' => ''], 'periodo_desde', 'Escribe el inicio del periodo.'],
            'periodo desde sin formato' => [['periodo_desde' => '01/10/2026'], 'periodo_desde', 'Escribe el inicio del periodo como año-mes-día.'],
            'sin periodo hasta' => [['periodo_hasta' => ''], 'periodo_hasta', 'Escribe el fin del periodo.'],
            'periodo hasta sin formato' => [['periodo_hasta' => '2026-13-01'], 'periodo_hasta', 'Escribe el fin del periodo como año-mes-día.'],
            'sin fecha de presentación' => [['fecha_presentacion' => ''], 'fecha_presentacion', 'Escribe la fecha de presentación.'],
            'fecha de presentación sin formato' => [['fecha_presentacion' => 'ayer'], 'fecha_presentacion', 'Escribe la fecha de presentación como año-mes-día.'],
            'periodo invertido' => [['periodo_desde' => '2026-10-31', 'periodo_hasta' => '2026-10-01'], 'periodo_hasta', 'El periodo debe terminar después de empezar.'],
            'presentación futura' => [['fecha_presentacion' => '2026-11-20'], 'fecha_presentacion', 'La fecha de presentación no puede ser posterior a hoy.'],
            'presentación antes del periodo' => [['fecha_presentacion' => '2026-09-30'], 'fecha_presentacion', 'La fecha de presentación no puede ser anterior al inicio del periodo.'],
            'sin quién presenta' => [['presentado_por' => ''], 'presentado_por', 'Elige quién presenta el informe.'],
            'quién presenta fuera de la lista' => [['presentado_por' => 'contratista'], 'presentado_por', 'Elige quién presenta el informe.'],
            'sin resumen' => [['resumen' => '   '], 'resumen', 'Escribe el resumen del informe.'],
            'resumen muy largo' => [['resumen' => str_repeat('a', 5001)], 'resumen', 'El resumen admite hasta 5000 caracteres.'],
            'número muy largo' => [['numero' => str_repeat('1', 51)], 'numero', 'El número del informe admite hasta 50 caracteres.'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_valida_cada_campo_con_su_mensaje(array $datos, string $campo, string $mensaje): void
    {
        $c = $this->contrato();

        $this->crear($c, $datos)->assertUnprocessable()->assertJsonPath("errors.{$campo}.0", $mensaje);

        $this->assertSame(0, InformeSupervision::count());
    }

    public function test_el_archivo_tiene_las_reglas_de_los_anexos(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['archivo' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.');
        $this->crear($c, ['archivo' => $this->pdf('grande.pdf', 10241)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo admite hasta 10 MB.');
        $this->crear($c, ['archivo' => 'no-es-un-archivo'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.');

        $this->assertSame(0, InformeSupervision::count());
        $this->assertSame([], $this->archivos());

        // Los demás tipos de los anexos, y 10 MB justos, sí.
        foreach (['a.docx', 'b.xlsx', 'c.png'] as $nombre) {
            $this->crear($c, ['archivo' => UploadedFile::fake()->create($nombre, 5)])->assertCreated();
        }
        $this->crear($c, ['archivo' => $this->pdf('justo.pdf', 10240)])->assertCreated();
        $this->assertCount(4, $this->archivos());
    }

    /**
     * La extensión con que se guarda sale de la lista blanca, no del cliente: un archivo con
     * contenido de PDF llamado x.html quedaría servido como página desde public/.
     */
    public function test_una_extension_no_permitida_se_rechaza_aunque_el_contenido_sea_pdf(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');

        foreach (['x.html', 'x.htm', 'x.svg', 'x', 'x.pdf.html'] as $nombre) {
            $this->crear($c, ['archivo' => $this->pdf($nombre)])
                ->assertUnprocessable()
                ->assertJsonPath('errors.archivo', ['El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.']);
            $this->editar($id, ['archivo' => $this->pdf($nombre)])
                ->assertUnprocessable()
                ->assertJsonPath('errors.archivo', ['El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.']);
        }

        $this->assertSame(1, InformeSupervision::count());
        $this->assertNull(InformeSupervision::find($id)->ruta_archivo);
        $this->assertSame([], $this->archivos());
    }

    public function test_la_extension_en_mayusculas_se_guarda_en_minusculas(): void
    {
        $c = $this->contrato();

        $r = $this->crear($c, ['archivo' => $this->pdf('INFORME.PDF')])->assertCreated();

        $this->assertSame('INFORME.PDF', $r->json('informe.nombre_archivo'));
        $this->assertMatchesRegularExpression('#^informes_supervision/\d+_[0-9a-f]+\.pdf$#', $r->json('informe.ruta_archivo'));
        $this->assertTrue($this->enDisco($r->json('informe.ruta_archivo')));

        $editado = $this->editar($r->json('informe.id'), ['archivo' => UploadedFile::fake()->create('Foto.JPG', 5)])->assertOk();
        $this->assertMatchesRegularExpression('#^informes_supervision/\d+_[0-9a-f]+\.jpg$#', $editado->json('informe.ruta_archivo'));
    }

    /** El servicio tampoco guarda una extensión fuera de la lista, aunque lo llamen sin validar. */
    public function test_el_servicio_rechaza_una_extension_no_permitida(): void
    {
        $c = $this->contrato();

        try {
            app(InformesSupervision::class)->crear($c, $this->datos(), $this->pdf('x.html'), null);
            $this->fail('Debió rechazar el archivo.');
        } catch (ValidationException $e) {
            $this->assertSame(['archivo' => ['El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.']], $e->errors());
        }
        $this->assertSame(0, InformeSupervision::count());
        $this->assertSame([], $this->archivos());
    }

    /** nombre_archivo es varchar(255): un nombre más largo se recorta (en MariaDB estricto daría 500). */
    public function test_un_nombre_de_archivo_largo_se_recorta_a_255_caracteres(): void
    {
        $c = $this->contrato();
        $largo = str_repeat('á', 296) . '.pdf';
        $this->assertSame(300, mb_strlen($largo));

        $r = $this->crear($c, ['archivo' => $this->pdf($largo)])->assertCreated();

        $esperado = mb_substr($largo, 0, 255);
        $this->assertSame($esperado, $r->json('informe.nombre_archivo'));
        $this->assertSame($esperado, InformeSupervision::find($r->json('informe.id'))->nombre_archivo);
        $this->assertMatchesRegularExpression('#\.pdf$#', $r->json('informe.ruta_archivo'));

        $otro = str_repeat('b', 296) . '.png';
        $this->editar($r->json('informe.id'), ['archivo' => UploadedFile::fake()->create($otro, 5)])->assertOk()
            ->assertJsonPath('informe.nombre_archivo', mb_substr($otro, 0, 255));
    }

    public function test_un_error_de_fechas_no_deja_el_archivo_en_disco(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['fecha_presentacion' => '2026-11-25', 'archivo' => $this->pdf()])->assertUnprocessable();

        $this->assertSame([], $this->archivos());
    }

    public function test_si_la_transaccion_falla_despues_de_mover_el_archivo_lo_borra(): void
    {
        $c = $this->contrato();
        DB::listen(function ($consulta) {
            if (str_contains($consulta->sql, 'insert into "checklist_historial"')) {
                throw new RuntimeException('Falla simulada del historial.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->crear($c, ['archivo' => $this->pdf()]);
            $this->fail('Debía fallar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Falla simulada del historial.', $e->getMessage());
        }

        $this->assertSame(0, InformeSupervision::count());
        $this->assertSame([], $this->archivos());
    }

    public function test_la_fecha_de_presentacion_no_es_posterior_a_hoy_en_bogota(): void
    {
        // 03:00 del 20 en UTC son las 22:00 del 19 en Bogotá: hoy es el 19.
        $this->travelTo('2026-11-20 03:00:00');
        $c = $this->contrato();

        $this->crear($c, ['fecha_presentacion' => '2026-11-20'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_presentacion.0', 'La fecha de presentación no puede ser posterior a hoy.');
        $this->crear($c, ['fecha_presentacion' => '2026-11-19'])->assertCreated();

        // 05:00 del 20 en UTC ya es el 20 en Bogotá.
        $this->travelTo('2026-11-20 05:00:00');
        $this->crear($c, ['fecha_presentacion' => '2026-11-20'])->assertCreated();
    }

    public function test_el_periodo_de_un_solo_dia_y_la_presentacion_el_mismo_dia_se_aceptan(): void
    {
        $this->crear($this->contrato(), [
            'periodo_desde' => '2026-11-19', 'periodo_hasta' => '2026-11-19', 'fecha_presentacion' => '2026-11-19',
        ])->assertCreated();
    }

    // ------------------------------------------------------------------ lista

    public function test_la_lista_va_de_la_presentacion_mas_reciente_a_la_mas_antigua(): void
    {
        $c = $this->contrato();
        $otro = $this->contrato(['n_contrato' => 'OTRO']);
        $viejo = $this->crear($c, ['numero' => 'A', 'fecha_presentacion' => '2026-10-01', 'periodo_desde' => '2026-09-01', 'periodo_hasta' => '2026-09-30'])->json('informe.id');
        $mismoDia1 = $this->crear($c, ['numero' => 'B'])->json('informe.id');
        $mismoDia2 = $this->crear($c, ['numero' => 'C', 'presentado_por' => 'interventoria'])->json('informe.id');
        $this->crear($otro, ['numero' => 'D']);

        $lista = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/informes")->assertOk()->json();

        $this->assertSame([$mismoDia2, $mismoDia1, $viejo], array_column($lista, 'id'));
        $this->assertSame(
            ['id', 'numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen',
                'nombre_archivo', 'ruta_archivo', 'usuario_creo', 'created_at', 'updated_at'],
            array_keys($lista[0]),
        );
        $this->assertSame('interventoria', $lista[0]['presentado_por']);
        $this->assertSame([], $this->como()->getJson("/GestPro/contratos/{$this->contrato(['n_contrato' => 'V'])->id}/informes")->assertOk()->json());
    }

    public function test_la_lista_no_hace_consultas_por_informe(): void
    {
        $c = $this->contrato();
        $this->crear($c);
        $this->como(Rol::Consulta);
        DB::enableQueryLog();
        $this->getJson("/GestPro/contratos/{$c->id}/informes")->assertOk();
        $una = count(DB::getQueryLog());

        $this->crear($c, [], User::factory()->create(['rol' => Rol::Gestor]));
        $this->crear($c, [], User::factory()->create(['rol' => Rol::Gestor]));
        $this->como(Rol::Consulta);
        DB::flushQueryLog();
        $this->getJson("/GestPro/contratos/{$c->id}/informes")->assertOk()->assertJsonCount(3);
        $this->assertSame($una, count(DB::getQueryLog()));
    }

    // ------------------------------------------------------------------ editar

    public function test_edita_solo_lo_que_viene(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('octubre.pdf')])->json('informe.id');
        $ruta = InformeSupervision::find($id)->ruta_archivo;
        $antes = $this->intocable($c);
        $this->travelTo(self::HOY . ' 11:00:00');

        $r = $this->editar($id, ['resumen' => 'Resumen corregido.', 'presentado_por' => 'interventoria'])->assertOk();

        $r->assertJsonPath('informe.resumen', 'Resumen corregido.')
            ->assertJsonPath('informe.presentado_por', 'interventoria')
            ->assertJsonPath('informe.numero', 'INF-01')
            ->assertJsonPath('informe.periodo_desde', '2026-10-01')
            ->assertJsonPath('informe.periodo_hasta', '2026-10-31')
            ->assertJsonPath('informe.fecha_presentacion', '2026-11-05')
            ->assertJsonPath('informe.nombre_archivo', 'octubre.pdf')
            ->assertJsonPath('informe.ruta_archivo', $ruta)
            ->assertJsonPath('informe.updated_at', '2026-11-19 11:00:00')
            ->assertJsonPath('aviso_informe', null);
        $this->assertTrue($this->enDisco($ruta));
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_editar_valida_con_lo_que_quedaria_guardado(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');

        // Solo el fin del periodo, antes del inicio guardado.
        $this->editar($id, ['periodo_hasta' => '2026-09-30'])->assertUnprocessable()
            ->assertJsonPath('errors.periodo_hasta.0', 'El periodo debe terminar después de empezar.');
        // Solo el inicio, después de la presentación guardada.
        $this->editar($id, ['periodo_desde' => '2026-11-10', 'periodo_hasta' => '2026-11-15'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_presentacion.0', 'La fecha de presentación no puede ser anterior al inicio del periodo.');
        // Un campo obligatorio que viene vacío.
        $this->editar($id, ['resumen' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.resumen.0', 'Escribe el resumen del informe.');
        $this->editar($id, ['fecha_presentacion' => '2026-12-01'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_presentacion.0', 'La fecha de presentación no puede ser posterior a hoy.');

        $this->assertSame('2026-10-31', InformeSupervision::find($id)->periodo_hasta->format('Y-m-d'));
    }

    public function test_editar_sin_version_o_con_una_vieja(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        $vieja = $this->version($id);
        $this->travelTo(self::HOY . ' 10:05:00');
        $this->editar($id, ['resumen' => 'Primero.'])->assertOk();

        $this->editar($id, ['resumen' => 'Segundo.', 'actualizado' => $vieja], Rol::Gestor, false)->assertStatus(409)
            ->assertExactJson(['mensaje' => 'Otra persona cambió este informe mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.']);
        $this->editar($id, ['resumen' => 'Tercero.'], Rol::Gestor, false)->assertUnprocessable()
            ->assertJsonValidationErrors('actualizado');

        $this->assertSame('Primero.', InformeSupervision::find($id)->resumen);
    }

    public function test_dos_cambios_en_el_mismo_segundo_cambian_la_version(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        $primera = $this->version($id);

        $this->editar($id, ['resumen' => 'Uno.'])->assertOk();

        $this->assertNotSame($primera, $this->version($id));
        $this->editar($id, ['resumen' => 'Dos.', 'actualizado' => $primera], Rol::Gestor, false)->assertStatus(409);
    }

    public function test_editar_sin_cambios_no_cambia_la_version_ni_el_historial(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        $version = $this->version($id);
        $this->travelTo(self::HOY . ' 12:00:00');

        $this->editar($id, ['resumen' => 'Avance de excavaciones y redes según lo programado.', 'numero' => 'INF-01'])->assertOk();

        $this->assertSame($version, $this->version($id));
        $this->assertSame(['informe_registrado'], array_column($this->eventos($c), 0));
    }

    public function test_reemplazar_el_archivo_borra_el_anterior(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('informe.id');
        $anterior = InformeSupervision::find($id)->ruta_archivo;

        $r = $this->editar($id, ['archivo' => UploadedFile::fake()->create('v2.docx', 5)])->assertOk();

        $nueva = $r->json('informe.ruta_archivo');
        $this->assertNotSame($anterior, $nueva);
        $this->assertSame('v2.docx', $r->json('informe.nombre_archivo'));
        $this->assertFalse($this->enDisco($anterior));
        $this->assertTrue($this->enDisco($nueva));
        $this->assertCount(1, $this->archivos());
    }

    public function test_quitar_el_archivo_lo_borra_del_disco(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('informe.id');
        $anterior = InformeSupervision::find($id)->ruta_archivo;

        $this->editar($id, ['quitar_archivo' => '1'])->assertOk()
            ->assertJsonPath('informe.nombre_archivo', null)
            ->assertJsonPath('informe.ruta_archivo', null);

        $this->assertFalse($this->enDisco($anterior));
        $this->assertSame([], $this->archivos());
        // Quitar sin archivo no cambia nada.
        $version = $this->version($id);
        $this->editar($id, ['quitar_archivo' => '1'])->assertOk();
        $this->assertSame($version, $this->version($id));
    }

    public function test_un_error_al_editar_conserva_el_archivo_anterior_y_no_deja_el_nuevo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('informe.id');
        $anterior = InformeSupervision::find($id)->ruta_archivo;

        $this->editar($id, ['archivo' => $this->pdf('v2.pdf'), 'periodo_hasta' => '2026-01-01'])->assertUnprocessable();
        $this->editar($id, ['archivo' => $this->pdf('v3.pdf'), 'actualizado' => '2020-01-01 00:00:00'], Rol::Gestor, false)->assertStatus(409);

        $this->assertTrue($this->enDisco($anterior));
        $this->assertSame([basename($anterior)], $this->archivos());
    }

    public function test_no_borra_archivos_fuera_de_su_carpeta(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        File::ensureDirectoryExists($this->publico . '/anexos_contratos');
        file_put_contents($this->publico . '/anexos_contratos/ajeno.pdf', 'x');
        // Una ruta guardada a mano que apunta a otra carpeta.
        DB::table('informes_supervision')->where('id', $id)->update(['ruta_archivo' => 'informes_supervision/../anexos_contratos/ajeno.pdf', 'nombre_archivo' => 'ajeno.pdf']);

        $this->editar($id, ['quitar_archivo' => '1'])->assertOk();
        $this->assertFileExists($this->publico . '/anexos_contratos/ajeno.pdf');
    }

    // ------------------------------------------------------------------ eliminar

    public function test_elimina_el_informe_y_su_archivo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf()])->json('informe.id');
        $otro = $this->crear($c, ['archivo' => $this->pdf()])->json('informe.id');
        $ruta = InformeSupervision::find($id)->ruta_archivo;
        $antes = $this->intocable($c);

        $this->como()->deleteJson("/GestPro/informes-supervision/{$id}")->assertOk()
            ->assertExactJson(['success' => true, 'mensaje' => 'Informe eliminado.', 'aviso_informe' => null]);

        $this->assertNull(InformeSupervision::find($id));
        $this->assertNotNull(InformeSupervision::find($otro));
        $this->assertFalse($this->enDisco($ruta));
        $this->assertTrue($this->enDisco(InformeSupervision::find($otro)->ruta_archivo));
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_eliminar_el_ultimo_informe_vuelve_a_avisar(): void
    {
        $c = $this->contrato(['fecha_acta_inicio' => '2026-08-01']);
        $id = $this->crear($c)->json('informe.id');

        $this->como()->deleteJson("/GestPro/informes-supervision/{$id}")->assertOk()
            ->assertJsonPath('aviso_informe', ['dias' => 110, 'desde' => '2026-08-01', 'ultimo_informe' => null, 'referencia' => 'acta_inicio']);
    }

    // ------------------------------------------------------------------ historial

    /** Otro lo eliminó entre la lectura del controlador y el bloqueo: 404 con el mensaje del controlador. */
    public function test_editar_o_eliminar_un_informe_que_ya_no_existe_responde_404(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        $leido = InformeSupervision::find($id);
        $version = $this->version($id);
        DB::table('informes_supervision')->where('id', $id)->delete();
        $servicio = app(InformesSupervision::class);

        foreach ([
            fn () => $servicio->editar($leido, ['resumen' => 'Otro.'], null, false, $version, null),
            fn () => $servicio->eliminar($leido, null),
        ] as $llamada) {
            try {
                $llamada();
                $this->fail('Debió responder 404.');
            } catch (HttpResponseException $e) {
                $this->assertSame(404, $e->getResponse()->getStatusCode());
                $this->assertSame(['mensaje' => 'El informe no existe.'], $e->getResponse()->getData(true));
            }
        }
        $this->assertSame(['informe_registrado'], array_column($this->eventos($c), 0));
    }

    public function test_el_historial_registra_los_tres_eventos(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('octubre.pdf')])->json('informe.id');
        $this->travelTo(self::HOY . ' 11:00:00');
        $this->editar($id, ['resumen' => 'Corregido.', 'archivo' => $this->pdf('octubre-v2.pdf')])->assertOk();
        $this->editar($id, ['numero' => 'INF-01', 'fecha_presentacion' => '2026-11-06'])->assertOk();
        $this->como()->deleteJson("/GestPro/informes-supervision/{$id}")->assertOk();

        $eventos = $this->eventos($c);
        $this->assertSame(['informe_registrado', 'informe_editado', 'informe_editado', 'informe_eliminado'], array_column($eventos, 0));

        $datos = [
            'informe_id' => $id,
            'numero' => 'INF-01',
            'periodo_desde' => '2026-10-01',
            'periodo_hasta' => '2026-10-31',
            'fecha_presentacion' => '2026-11-05',
            'presentado_por' => 'supervisor',
            'resumen' => 'Avance de excavaciones y redes según lo programado.',
            'archivo' => 'octubre.pdf',
        ];
        $this->assertSame([null, $datos], [$eventos[0][1], $eventos[0][2]]);
        // Solo lo que cambió (el archivo como nombre), con el informe.
        $this->assertSame(
            [['informe_id' => $id, 'resumen' => $datos['resumen'], 'archivo' => 'octubre.pdf'], ['informe_id' => $id, 'resumen' => 'Corregido.', 'archivo' => 'octubre-v2.pdf']],
            [$eventos[1][1], $eventos[1][2]],
        );
        $this->assertSame(
            [['informe_id' => $id, 'fecha_presentacion' => '2026-11-05'], ['informe_id' => $id, 'fecha_presentacion' => '2026-11-06']],
            [$eventos[2][1], $eventos[2][2]],
        );
        $this->assertSame(
            [[...$datos, 'resumen' => 'Corregido.', 'fecha_presentacion' => '2026-11-06', 'archivo' => 'octubre-v2.pdf'], null],
            [$eventos[3][1], $eventos[3][2]],
        );
    }

    // ------------------------------------------------------------------ aviso_informe

    public function test_el_aviso_desde_el_acta_de_inicio_la_fecha_de_inicio_o_el_ultimo_informe(): void
    {
        $desdeActa = $this->contrato(['n_contrato' => 'A', 'fecha_acta_inicio' => '2026-10-16', 'fecha_inicio' => '2026-01-01']);
        $desdeInicio = $this->contrato(['n_contrato' => 'B', 'fecha_acta_inicio' => null, 'fecha_inicio' => '2026-09-01']);
        $sinFechas = $this->contrato(['n_contrato' => 'C', 'fecha_acta_inicio' => null, 'fecha_inicio' => null]);
        $reciente = $this->contrato(['n_contrato' => 'D', 'fecha_acta_inicio' => '2026-01-01']);
        $this->crear($reciente, ['fecha_presentacion' => '2026-10-21', 'periodo_desde' => '2026-10-01', 'periodo_hasta' => '2026-10-20']);
        $viejo = $this->contrato(['n_contrato' => 'E', 'fecha_acta_inicio' => '2026-01-01']);
        $this->crear($viejo, ['fecha_presentacion' => '2026-08-01', 'periodo_desde' => '2026-07-01', 'periodo_hasta' => '2026-07-31']);
        $this->crear($viejo, ['fecha_presentacion' => '2026-10-20', 'periodo_desde' => '2026-09-01', 'periodo_hasta' => '2026-09-30']);
        $justoAntes = $this->contrato(['n_contrato' => 'F', 'fecha_acta_inicio' => '2026-10-21']);
        $suspendido = $this->contrato(['n_contrato' => 'G', 'estado' => Contrato::SUSPENDIDO, 'fecha_acta_inicio' => '2026-01-01']);
        $terminado = $this->contrato(['n_contrato' => 'H', 'estado' => Contrato::TERMINADO, 'fecha_acta_inicio' => '2026-01-01']);

        $esperado = [
            // 34 días desde el acta (no desde la fecha de inicio).
            $desdeActa->id => ['dias' => 34, 'desde' => '2026-10-16', 'ultimo_informe' => null, 'referencia' => 'acta_inicio'],
            $desdeInicio->id => ['dias' => 79, 'desde' => '2026-09-01', 'ultimo_informe' => null, 'referencia' => 'fecha_inicio'],
            $sinFechas->id => null,
            // 29 días: todavía no.
            $reciente->id => null,
            // Cuenta el más reciente, aunque se haya registrado antes otro más viejo.
            $viejo->id => ['dias' => 30, 'desde' => '2026-10-20', 'ultimo_informe' => '2026-10-20', 'referencia' => 'informe'],
            $justoAntes->id => null,
            $suspendido->id => null,
            $terminado->id => null,
        ];

        $busqueda = collect($this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk()->json())->keyBy('id');
        $listado = collect($this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk()->json())->keyBy('id');
        $proyectos = collect(collect($this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk()->json())
            ->firstWhere('id', $this->proyecto->id)['contratos'])->keyBy('id');
        $ficha = collect($this->como(Rol::Consulta)->getJson("/GestPro/proyectos/{$this->proyecto->id}/ficha")->assertOk()->json('contratos'))->keyBy('id');

        foreach ($esperado as $id => $aviso) {
            $this->assertSame($aviso, $busqueda[$id]['aviso_informe'], "búsqueda #{$id}");
            $this->assertSame($aviso, $listado[$id]['aviso_informe'], "listado #{$id}");
            $this->assertSame($aviso, $proyectos[$id]['aviso_informe'], "proyectos #{$id}");
            $this->assertSame($aviso, $ficha[$id]['aviso_informe'], "ficha #{$id}");
            $this->assertSame($aviso, $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$id}/detalle")->assertOk()->json('aviso_informe'), "detalle #{$id}");
        }

        // Y en presentar(): la respuesta de guardar el contrato.
        $c = $desdeActa->fresh();
        $this->como()->postJson('/GestPro/guardarContrato', ['formContrato' => [
            'id' => $c->id, 'actualizado' => $c->updated_at->format('Y-m-d H:i:s'), 'n_contrato' => $c->n_contrato,
            'objeto' => $c->objeto, 'valor_inicial' => $c->valor_inicial, 'estado' => $c->estado, 'proyecto' => $c->proyecto,
        ], 'anexos' => null])->assertOk()->assertJsonPath('contrato.aviso_informe', $esperado[$desdeActa->id]);
    }

    public function test_el_aviso_cuenta_los_dias_en_bogota(): void
    {
        $c = $this->contrato(['fecha_acta_inicio' => '2026-10-20']);
        // 03:00 del 19 en UTC son las 22:00 del 18 en Bogotá: 29 días.
        $this->travelTo('2026-11-19 03:00:00');
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->assertJsonPath('aviso_informe', null);

        $this->travelTo('2026-11-19 05:00:00');
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()
            ->assertJsonPath('aviso_informe', ['dias' => 30, 'desde' => '2026-10-20', 'ultimo_informe' => null, 'referencia' => 'acta_inicio']);
    }

    public function test_el_umbral_es_configurable(): void
    {
        $this->assertSame(30, config('contratacion.dias_sin_informe'));
        $c = $this->contrato(['fecha_acta_inicio' => '2026-11-09']);
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->assertJsonPath('aviso_informe', null);

        config(['contratacion.dias_sin_informe' => 10]);
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()
            ->assertJsonPath('aviso_informe', ['dias' => 10, 'desde' => '2026-11-09', 'ultimo_informe' => null, 'referencia' => 'acta_inicio']);
    }

    public function test_crear_un_informe_quita_el_aviso(): void
    {
        $c = $this->contrato(['fecha_acta_inicio' => '2026-08-01']);
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()
            ->assertJsonPath('aviso_informe.dias', 110);

        $this->crear($c)->assertCreated()->assertJsonPath('aviso_informe', null);
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->assertJsonPath('aviso_informe', null);
    }

    public function test_el_aviso_no_hace_consultas_por_fila_y_ninguna_sin_contratos_en_ejecucion(): void
    {
        $this->contrato(['n_contrato' => 'T', 'estado' => Contrato::TERMINADO]);
        $this->contrato(['n_contrato' => 'L', 'estado' => Contrato::LIQUIDADO]);
        DB::enableQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk();
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'informes_supervision')));

        $a = $this->contrato(['n_contrato' => 'A', 'fecha_acta_inicio' => '2026-01-01']);
        $this->crear($a);
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk();
        $busqueda = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk();
        $proyectos = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk();
        $listado = count(DB::getQueryLog());

        // Dos contratos más en ejecución, uno con informes: las mismas consultas de informes.
        $b = $this->contrato(['n_contrato' => 'B', 'fecha_acta_inicio' => '2026-01-01']);
        $this->crear($b);
        $this->crear($b);
        $this->contrato(['n_contrato' => 'C', 'fecha_acta_inicio' => '2026-01-01']);
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk();
        $this->assertSame($busqueda, count(DB::getQueryLog()));
        $informes = array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'informes_supervision'));
        $this->assertCount(1, $informes);
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk();
        // GET /proyectos consulta los anexos, actas y actividades de cada contrato (ya era así).
        $this->assertSame($proyectos + 2 * 3, count(DB::getQueryLog()));
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk();
        // listarContratos consulta anexos, actas, modificaciones y actividades de cada contrato (ya era así).
        $this->assertSame($listado + 2 * 4, count(DB::getQueryLog()));
    }

    // ------------------------------------------------------------------ eliminar el contrato

    public function test_no_se_elimina_un_contrato_con_informes(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['archivo' => $this->pdf()]);

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones o informes: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, InformeSupervision::count());
        $this->assertCount(1, $this->archivos());
    }

    public function test_el_contrato_tiene_sus_informes(): void
    {
        $c = $this->contrato();
        $this->crear($c);
        $this->crear($this->contrato(['n_contrato' => 'Otro']));

        $this->assertSame(1, $c->informesSupervision()->count());
        $this->assertSame($c->id, (int) $c->informesSupervision()->first()->contrato->id);
    }

    // ------------------------------------------------------------------ migración

    private function migracion(): object
    {
        return require database_path('migrations/2026_11_19_100025_create_informes_supervision_table.php');
    }

    public function test_la_migracion_crea_la_tabla_y_su_rollback_se_detiene_con_informes(): void
    {
        $columnas = collect(Schema::getColumns('informes_supervision'))->keyBy('name');
        foreach (['numero', 'nombre_archivo', 'ruta_archivo', 'usuario_creo_id'] as $columna) {
            $this->assertTrue($columnas[$columna]['nullable'], $columna);
        }
        foreach (['contrato_id', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen'] as $columna) {
            $this->assertFalse($columnas[$columna]['nullable'], $columna);
        }
        $this->assertNotNull(collect(Schema::getIndexes('informes_supervision'))
            ->first(fn ($i) => $i['columns'] === ['contrato_id', 'fecha_presentacion']));

        $migracion = $this->migracion();
        $migracion->up(); // ya migrada: no falla
        $c = $this->contrato();
        $this->crear($c)->assertCreated();

        try {
            $migracion->down();
            $this->fail('El rollback debía detenerse.');
        } catch (RuntimeException $e) {
            $this->assertSame('No se puede revertir: hay informes de supervisión registrados, que se perderían. Restaure un respaldo.', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('informes_supervision'));

        DB::table('informes_supervision')->delete();
        $migracion->down();
        $migracion->down();
        $this->assertFalse(Schema::hasTable('informes_supervision'));
        $migracion->up();
        $migracion->up();
        $this->assertTrue(Schema::hasTable('informes_supervision'));
    }

    public function test_los_informes_caen_con_el_contrato_y_el_usuario_queda_en_null(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $usuario = User::factory()->create(['rol' => Rol::Gestor]);
        $c = $this->contrato();
        $id = $this->crear($c, [], $usuario)->json('informe.id');

        $usuario->delete();
        $this->assertNull(InformeSupervision::find($id)->usuario_creo_id);

        DB::table('contratos')->where('id', $c->id)->delete();
        $this->assertSame(0, InformeSupervision::count());
    }
}
```

Crear `tests/Feature/Contratacion/SubidaArchivosContratoApiTest.php`:

```php
<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Subidas de archivos del contrato (POST /subirAnexo y /subirActa): la extensión con que se guarda
 * el archivo en public/ sale de una lista blanca, no de lo que diga el cliente. Un archivo con
 * contenido de PDF llamado x.html no puede quedar servido como página. La carpeta pública es una
 * temporal: nada queda en public/.
 */
class SubidaArchivosContratoApiTest extends TestCase
{
    use RefreshDatabase;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-subidas-' . uniqid();
        File::ensureDirectoryExists($this->publico);
        $this->app->usePublicPath($this->publico);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publico);
        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, string>}> */
    public static function subidas(): array
    {
        return [
            'anexo' => ['/GestPro/subirAnexo', 'anexos_contratos', ['descripcion' => 'Minuta']],
            'acta' => ['/GestPro/subirActa', 'actas_avance', []],
        ];
    }

    private function subir(string $url, array $extra, UploadedFile $archivo)
    {
        $usuario = User::factory()->create(['rol' => Rol::Gestor]);

        return $this->withHeader('Authorization', 'Bearer ' . auth('api')->login($usuario))
            ->post($url, [...$extra, 'archivo' => $archivo], ['Accept' => 'application/json']);
    }

    /** @return list<string> */
    private function archivos(string $carpeta): array
    {
        $ruta = $this->publico . DIRECTORY_SEPARATOR . $carpeta;
        if (! is_dir($ruta)) {
            return [];
        }

        return array_values(array_filter(
            array_diff(scandir($ruta), ['.', '..']),
            fn (string $nombre) => is_file($ruta . DIRECTORY_SEPARATOR . $nombre),
        ));
    }

    #[DataProvider('subidas')]
    public function test_un_archivo_valido_se_sube_como_hasta_ahora(string $url, string $carpeta, array $extra): void
    {
        $r = $this->subir($url, $extra, UploadedFile::fake()->create('minuta.pdf', 20, 'application/pdf'))->assertOk();

        $this->assertSame(['success', 'ruta', 'nombre_original', 'mensaje'], array_keys($r->json()));
        $this->assertTrue($r->json('success'));
        $this->assertSame('minuta.pdf', $r->json('nombre_original'));
        $this->assertSame('Archivo subido correctamente', $r->json('mensaje'));
        $this->assertMatchesRegularExpression('#^' . $carpeta . '/\d+_[0-9a-f]+\.pdf$#', $r->json('ruta'));
        $this->assertTrue(is_file($this->publico . DIRECTORY_SEPARATOR . $r->json('ruta')));
    }

    #[DataProvider('subidas')]
    public function test_la_extension_en_mayusculas_se_guarda_en_minusculas(string $url, string $carpeta, array $extra): void
    {
        $r = $this->subir($url, $extra, UploadedFile::fake()->create('ACTA.PDF', 20, 'application/pdf'))->assertOk();

        $this->assertSame('ACTA.PDF', $r->json('nombre_original'));
        $this->assertMatchesRegularExpression('#^' . $carpeta . '/\d+_[0-9a-f]+\.pdf$#', $r->json('ruta'));
    }

    /** Hoy, un tipo inválido responde 500 con el mensaje de la validación. */
    #[DataProvider('subidas')]
    public function test_un_tipo_invalido_se_rechaza(string $url, string $carpeta, array $extra): void
    {
        $this->subir($url, $extra, UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))
            ->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'mensaje' => 'Error al subir el archivo: The archivo field must be a file of type: pdf, doc, docx, xls, xlsx, jpg, jpeg, png.',
            ]);
        $this->assertSame([], $this->archivos($carpeta));
    }

    /** @return list<array{0: string}> */
    public static function nombresPeligrosos(): array
    {
        return [['x.html'], ['x.htm'], ['x.svg'], ['x'], ['x.php'], ['x.pdf.html']];
    }

    /** Con contenido de PDF pero una extensión no permitida: igual que un tipo inválido. */
    public function test_una_extension_no_permitida_se_rechaza_como_un_tipo_invalido(): void
    {
        foreach (self::subidas() as [$url, $carpeta, $extra]) {
            foreach (self::nombresPeligrosos() as [$nombre]) {
                $this->subir($url, $extra, UploadedFile::fake()->create($nombre, 10, 'application/pdf'))
                    ->assertStatus(500)
                    ->assertExactJson([
                        'success' => false,
                        'mensaje' => 'Error al subir el archivo: The archivo field must be a file of type: pdf, doc, docx, xls, xlsx, jpg, jpeg, png.',
                    ]);
            }
            $this->assertSame([], $this->archivos($carpeta), $url);
        }
    }
}
```

En `tests/Feature/Contratacion/ContratosApiTest.php`, reemplazar (1 de 2):

```php
                'aviso_cierre' => null,
                // Fase 7B.
                'aviso_suspension' => null,
                'anticipo' => true,
                'porcentaje_anticipo' => 30,
                'avance_fisico' => 10,
```

por:

```php
                'aviso_cierre' => null,
                // Fase 7B.
                'aviso_suspension' => null,
                // Fase 7C.
                'aviso_informe' => null,
                'anticipo' => true,
                'porcentaje_anticipo' => 30,
                'avance_fisico' => 10,
```

En `tests/Feature/Contratacion/ContratosApiTest.php`, reemplazar (2 de 2):

```php
        $crearDependencia($contrato);

        $this->como()->postJson(self::ELIMINAR, ['id' => $contrato->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades o modificaciones: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($contrato->id));
        $this->assertSame(1, AnexoContrato::count());
```

por:

```php
        $crearDependencia($contrato);

        $this->como()->postJson(self::ELIMINAR, ['id' => $contrato->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones o informes: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($contrato->id));
        $this->assertSame(1, AnexoContrato::count());
```

En `tests/Feature/Contratacion/ContratosBusquedaApiTest.php`, reemplazar (1 de 1):

```php
                // Fase 7A: datos de cierre y su aviso.
                'fecha_terminacion_real', 'fecha_liquidacion', 'valor_liquidado',
                'avance_fisico', 'avance_financiero', 'tipo_contrato', 'proyecto', 'proceso', 'aviso_proceso', 'aviso_cierre',
                // Fase 7B: aviso de suspensión.
                'aviso_suspension', 'secop_id_contrato', 'updated_at'],
            array_keys($fila),
        );
        $this->assertSame($c->id, $fila['id']);
```

por:

```php
                // Fase 7A: datos de cierre y su aviso.
                'fecha_terminacion_real', 'fecha_liquidacion', 'valor_liquidado',
                'avance_fisico', 'avance_financiero', 'tipo_contrato', 'proyecto', 'proceso', 'aviso_proceso', 'aviso_cierre',
                // Fase 7B: aviso de suspensión; fase 7C: aviso de informe de supervisión.
                'aviso_suspension', 'aviso_informe', 'secop_id_contrato', 'updated_at'],
            array_keys($fila),
        );
        $this->assertSame($c->id, $fila['id']);
```

- [ ] **Paso 2: Comprobar que fallan**

Run: `php artisan test tests/Feature/Contratacion/InformesSupervisionApiTest.php tests/Feature/Contratacion/SubidaArchivosContratoApiTest.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php`
Expected: FALLAN 66 y pasan 96. En `InformesSupervisionApiTest` fallan las 57, porque el modelo `InformeSupervision`, las rutas y la tabla aún no existen ("Class ... InformeSupervision not found", "Failed asserting that 500 is identical to 404." y similares). En `SubidaArchivosContratoApiTest` fallan 3 y pasan 4: fallan las de la extensión en mayúsculas y la de la extensión no permitida; las de archivos válidos y tipo inválido ya pasan, porque fijan el comportamiento actual. En `ContratosApiTest` fallan 5: la de la respuesta exacta, porque falta `aviso_informe`, y los 4 casos de "no se elimina un contrato con actas…", que esperan el texto nuevo que menciona los informes. En `ContratosBusquedaApiTest` falla 1, la de la forma exacta de la fila.

- [ ] **Paso 3: Implementar**

Crear `app/Http/Controllers/InformeSupervisionController.php`:

```php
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
```

Crear `app/Models/InformeSupervision.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Informe de supervisión de un contrato (fase 7C): lo escribe InformesSupervision. */
class InformeSupervision extends Model
{
    public const SUPERVISOR = 'supervisor';
    public const INTERVENTORIA = 'interventoria';
    public const PRESENTADORES = [self::SUPERVISOR, self::INTERVENTORIA];

    protected $table = 'informes_supervision';

    protected $fillable = [
        'contrato_id', 'numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por',
        'resumen', 'nombre_archivo', 'ruta_archivo', 'usuario_creo_id',
    ];

    protected $casts = [
        'contrato_id' => 'integer',
        'periodo_desde' => 'date',
        'periodo_hasta' => 'date',
        'fecha_presentacion' => 'date',
        'usuario_creo_id' => 'integer',
    ];

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    public function usuarioCreo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_creo_id');
    }
}
```

Crear `app/Services/Contratacion/InformesSupervision.php`:

```php
<?php

namespace App\Services\Contratacion;

use App\Exceptions\ReglaNegocioException;
use App\Models\Contrato;
use App\Models\InformeSupervision;
use App\Models\User;
use App\Services\Viabilizacion\HistorialChecklist;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Informes de supervisión de un contrato (fase 7C): registrar, editar, eliminar, listar y el aviso
 * de los contratos sin informe reciente.
 *
 * Reglas:
 * - Un informe tiene número (opcional), periodo (desde y hasta), fecha de presentación, quién lo
 *   presenta (InformeSupervision::PRESENTADORES), resumen y un archivo opcional. El periodo no
 *   termina antes de empezar; la fecha de presentación no es posterior a hoy (en
 *   config('contratacion.zona')) ni anterior al inicio del periodo. Al editar se valida con lo que
 *   quedaría guardado: los campos que no vienen no cambian.
 * - Un contrato anulado no recibe informes; los demás estados sí (también terminado y liquidado:
 *   los informes finales). Editar y eliminar los que ya tiene se permite en cualquier estado.
 * - No tocan el contrato: ni su avance físico ni el financiero, ni el valor, la fecha fin, el estado
 *   o su updated_at (el formulario del contrato no queda desactualizado por un informe).
 * - Editar trae `actualizado`, el updated_at del informe que tenía el formulario: si ya no es el de
 *   la fila, se rechaza (409). Sin cambios no cambia la versión ni deja historial. Si otro lo
 *   eliminó entretanto, editar y eliminar responden 404 (NO_EXISTE).
 * - El archivo va a public/informes_supervision con un nombre único (time()_uniqid().ext, como los
 *   anexos). La extensión es la del cliente en minúsculas solo si está en EXTENSIONES; si no, se
 *   rechaza (un PDF llamado x.html quedaría servido como página). El nombre original se guarda
 *   recortado a 255 caracteres. Reemplazarlo o quitarlo (`quitar_archivo`) borra el anterior;
 *   eliminar el informe borra el suyo. Solo se borran archivos dentro de esa carpeta, y solo cuando la fila ya cambió: si la
 *   transacción falla, el archivo nuevo se borra y el anterior se conserva.
 * - Todo queda en checklist_historial (entidad contrato, registrarContrato): `informe_registrado`
 *   con sus datos, `informe_editado` con solo lo que cambió (el archivo como su nombre) e
 *   `informe_eliminado` con los datos que tenía. Cada uno lleva `informe_id`.
 * - aviso(): un contrato en ejecución avisa cuando pasaron config('contratacion.dias_sin_informe')
 *   días o más desde la referencia: la fecha de presentación del último informe; sin informes, la
 *   del acta de inicio; sin ella, la de inicio; sin ninguna, no avisa. `referencia` dice cuál
 *   ('informe', 'acta_inicio' o 'fecha_inicio'). ultimosDe() trae el último
 *   informe de muchos contratos con una sola consulta, ninguna si no hay contratos en ejecución.
 */
final class InformesSupervision
{
    use ControlDeVersion;

    public const CARPETA = 'informes_supervision';

    /** Extensiones con que se guarda un archivo (las mismas de la regla `mimes`). */
    public const EXTENSIONES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];

    public const TIPO_DE_ARCHIVO = 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.';

    public const NO_EXISTE = 'El informe no existe.';

    public const ANULADO = 'El contrato está anulado.';

    public const DESACTUALIZADO = 'Otra persona cambió este informe mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const PERIODO_INVERTIDO = 'El periodo debe terminar después de empezar.';

    public const PRESENTACION_FUTURA = 'La fecha de presentación no puede ser posterior a hoy.';

    public const PRESENTACION_ANTES_DEL_PERIODO = 'La fecha de presentación no puede ser anterior al inicio del periodo.';

    /** Campos del informe, en el orden del historial. */
    private const CAMPOS = ['numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen'];

    private const FECHAS = ['periodo_desde', 'periodo_hasta', 'fecha_presentacion'];

    public function __construct(
        private readonly HistorialChecklist $historial,
        private readonly AvisosContratacion $avisos,
    ) {
    }

    /**
     * Los informes del contrato, del más reciente al más antiguo (fecha de presentación, luego id).
     *
     * @return list<array<string, mixed>>
     */
    public function listar(Contrato $contrato): array
    {
        return $contrato->informesSupervision()
            ->with('usuarioCreo:id,name')
            ->orderByDesc('fecha_presentacion')
            ->orderByDesc('id')
            ->get()
            ->map(fn (InformeSupervision $i) => $this->presentar($i))
            ->all();
    }

    /** @param array<string, mixed> $datos campos de CAMPOS */
    public function crear(Contrato $contrato, array $datos, ?UploadedFile $archivo, ?User $usuario): InformeSupervision
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            return DB::transaction(function () use ($contrato, $valores, $archivo, $usuario, &$nueva) {
                // Con el contrato bloqueado: así no se elimina ni se anula mientras se registra.
                $actual = Contrato::query()->whereKey($contrato->id)->lockForUpdate()->firstOrFail();
                if ($actual->estado === Contrato::ANULADO) {
                    throw new ReglaNegocioException(self::ANULADO);
                }
                $this->exigirFechas($valores);

                $nueva = $archivo !== null ? $this->guardarArchivo($archivo) : null;
                $informe = InformeSupervision::create([
                    ...$valores,
                    'contrato_id' => $actual->id,
                    'nombre_archivo' => $nueva !== null ? self::nombreOriginal($archivo) : null,
                    'ruta_archivo' => $nueva,
                    'usuario_creo_id' => $usuario?->id,
                ]);
                $this->historial->registrarContrato($actual, 'informe_registrado', [], $this->datosDe($informe), $usuario);

                return $informe;
            });
        } catch (Throwable $e) {
            $this->borrarArchivo($nueva);
            throw $e;
        }
    }

    /**
     * Cambia los campos que trae el pedido; los demás no cambian. Con `$archivo` lo reemplaza; con
     * `$quitarArchivo` (y sin archivo) lo quita. `$actualizado` es el updated_at que tenía el
     * formulario.
     *
     * @param array<string, mixed> $datos campos de CAMPOS
     */
    public function editar(InformeSupervision $informe, array $datos, ?UploadedFile $archivo, bool $quitarArchivo, ?string $actualizado, ?User $usuario): InformeSupervision
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            [$actual, $anterior] = DB::transaction(function () use ($informe, $valores, $archivo, $quitarArchivo, $actualizado, $usuario, &$nueva) {
                $actual = $this->bloquear($informe);
                $this->exigirVersion($actual, $actualizado, self::DESACTUALIZADO);
                $antes = $this->datosDe($actual);
                $this->exigirFechas([...$antes, ...$valores]);

                $cambios = array_filter($valores, fn ($valor, string $campo) => $valor !== $antes[$campo], ARRAY_FILTER_USE_BOTH);
                $anterior = $actual->ruta_archivo;
                $columnas = $cambios;
                if ($archivo !== null) {
                    $nueva = $this->guardarArchivo($archivo);
                    $columnas += ['nombre_archivo' => self::nombreOriginal($archivo), 'ruta_archivo' => $nueva];
                } elseif ($quitarArchivo && ($actual->ruta_archivo !== null || $actual->nombre_archivo !== null)) {
                    $columnas += ['nombre_archivo' => null, 'ruta_archivo' => null];
                }
                $cambiaArchivo = array_key_exists('ruta_archivo', $columnas);
                if ($columnas === []) {
                    return [$actual, null];
                }

                $this->adelantarActualizado($actual);
                $actual->fill($columnas)->save();
                $contrato = Contrato::query()->findOrFail($actual->contrato_id);
                $id = ['informe_id' => $actual->id];
                $this->historial->registrarContrato(
                    $contrato,
                    'informe_editado',
                    [...$id, ...array_intersect_key($antes, $cambios), ...($cambiaArchivo ? ['archivo' => $antes['archivo']] : [])],
                    [...$id, ...$cambios, ...($cambiaArchivo ? ['archivo' => $actual->nombre_archivo] : [])],
                    $usuario
                );

                return [$actual, $cambiaArchivo ? $anterior : null];
            });
        } catch (Throwable $e) {
            $this->borrarArchivo($nueva);
            throw $e;
        }

        // El anterior, solo cuando la fila ya no lo nombra.
        $this->borrarArchivo($anterior);

        return $actual;
    }

    public function eliminar(InformeSupervision $informe, ?User $usuario): Contrato
    {
        [$contrato, $ruta] = DB::transaction(function () use ($informe, $usuario) {
            $actual = $this->bloquear($informe);
            $contrato = Contrato::query()->findOrFail($actual->contrato_id);
            $this->historial->registrarContrato($contrato, 'informe_eliminado', $this->datosDe($actual), [], $usuario);
            $ruta = $actual->ruta_archivo;
            $actual->delete();

            return [$contrato, $ruta];
        });
        $this->borrarArchivo($ruta);

        return $contrato;
    }

    /** @return array<string, mixed> el informe como lo devuelve la API */
    public function presentar(InformeSupervision $informe): array
    {
        $informe->loadMissing('usuarioCreo:id,name');
        $momento = fn (?\DateTimeInterface $valor) => $valor?->format('Y-m-d H:i:s');

        return [
            'id' => $informe->id,
            'numero' => $informe->numero,
            'periodo_desde' => $informe->periodo_desde?->format('Y-m-d'),
            'periodo_hasta' => $informe->periodo_hasta?->format('Y-m-d'),
            'fecha_presentacion' => $informe->fecha_presentacion?->format('Y-m-d'),
            'presentado_por' => $informe->presentado_por,
            'resumen' => $informe->resumen,
            'nombre_archivo' => $informe->nombre_archivo,
            'ruta_archivo' => $informe->ruta_archivo,
            'usuario_creo' => $informe->usuarioCreo?->name,
            'created_at' => $momento($informe->created_at),
            'updated_at' => $momento($informe->updated_at),
        ];
    }

    /** El aviso de un contrato: una consulta si está en ejecución, ninguna si no. */
    public function avisoDe(Contrato $contrato): ?array
    {
        $ultimo = self::ultimosDe([$contrato->id => $contrato->estado])[$contrato->id] ?? null;

        return self::aviso(
            $contrato->estado, $ultimo, $contrato->fecha_acta_inicio?->format('Y-m-d'), $contrato->fecha_inicio?->format('Y-m-d'),
            $this->avisos->hoy()->toDateString()
        );
    }

    /**
     * La fecha de presentación del último informe de los contratos en ejecución, en una sola
     * consulta (ninguna si no hay contratos en ejecución). Los que no tienen informes no aparecen.
     *
     * @param array<int, ?string> $estados contrato_id => estado
     * @return array<int, string> contrato_id => año-mes-día
     */
    public static function ultimosDe(array $estados): array
    {
        $ids = array_keys(array_filter($estados, fn (?string $estado) => $estado === Contrato::EN_EJECUCION));
        if ($ids === []) {
            return [];
        }

        return DB::table('informes_supervision')
            ->whereIn('contrato_id', $ids)
            ->groupBy('contrato_id')
            ->selectRaw('contrato_id, MAX(fecha_presentacion) as ultimo')
            ->get()
            ->mapWithKeys(fn ($f) => [(int) $f->contrato_id => substr((string) $f->ultimo, 0, 10)])
            ->all();
    }

    /**
     * Cuántos días lleva sin informe un contrato en ejecución, o null si no está en ejecución, no
     * tiene desde cuándo contar o no llega al umbral (config('contratacion.dias_sin_informe')).
     * Las fechas son año-mes-día (con o sin hora).
     *
     * @return ?array{dias: int, desde: string, ultimo_informe: ?string, referencia: 'informe'|'acta_inicio'|'fecha_inicio'}
     */
    public static function aviso(?string $estado, ?string $ultimoInforme, ?string $actaInicio, ?string $inicio, string $hoy): ?array
    {
        if ($estado !== Contrato::EN_EJECUCION) {
            return null;
        }
        $dia = fn (?string $valor) => $valor === null || $valor === '' ? null : substr($valor, 0, 10);
        $ultimoInforme = $dia($ultimoInforme);
        [$desde, $referencia] = match (true) {
            $ultimoInforme !== null => [$ultimoInforme, 'informe'],
            $dia($actaInicio) !== null => [$dia($actaInicio), 'acta_inicio'],
            $dia($inicio) !== null => [$dia($inicio), 'fecha_inicio'],
            default => [null, null],
        };
        if ($desde === null) {
            return null;
        }
        $dias = (int) round(Carbon::parse($desde, 'UTC')->diffInDays(Carbon::parse($hoy, 'UTC'), false));
        if ($dias < (int) config('contratacion.dias_sin_informe', 30)) {
            return null;
        }

        return ['dias' => $dias, 'desde' => $desde, 'ultimo_informe' => $ultimoInforme, 'referencia' => $referencia];
    }

    /**
     * Completa filas de contratos (con id, estado, fecha_acta_inicio y fecha_inicio) con
     * `aviso_informe`, con una sola consulta para todas.
     *
     * @param iterable<object> $filas
     */
    public function agregarAviso(iterable $filas): void
    {
        $filas = Collection::make($filas);
        $ultimos = self::ultimosDe($filas->mapWithKeys(fn ($f) => [(int) $f->id => $f->estado])->all());
        $hoy = $this->avisos->hoy()->toDateString();
        foreach ($filas as $fila) {
            $fila->aviso_informe = self::aviso(
                $fila->estado, $ultimos[(int) $fila->id] ?? null, $fila->fecha_acta_inicio ?? null, $fila->fecha_inicio ?? null, $hoy
            );
        }
    }

    /**
     * Valores del pedido como quedarían guardados: textos recortados; el número vacío como null.
     * Un obligatorio vacío ya lo rechazó la validación del controlador.
     */
    private function valores(array $datos): array
    {
        $valores = array_intersect_key($datos, array_flip(self::CAMPOS));
        foreach ($valores as $campo => $valor) {
            $texto = trim((string) $valor);
            $valores[$campo] = $texto !== '' ? $texto : null;
        }

        return array_replace(array_intersect_key(array_flip(self::CAMPOS), $valores), $valores);
    }

    /** @param array<string, ?string> $valores las fechas como quedarían guardadas */
    private function exigirFechas(array $valores): void
    {
        $desde = $valores['periodo_desde'] ?? null;
        $hasta = $valores['periodo_hasta'] ?? null;
        $presentacion = $valores['fecha_presentacion'] ?? null;
        if ($desde !== null && $hasta !== null && $hasta < $desde) {
            throw ValidationException::withMessages(['periodo_hasta' => self::PERIODO_INVERTIDO]);
        }
        if ($presentacion !== null && $presentacion > $this->avisos->hoy()->toDateString()) {
            throw ValidationException::withMessages(['fecha_presentacion' => self::PRESENTACION_FUTURA]);
        }
        if ($presentacion !== null && $desde !== null && $presentacion < $desde) {
            throw ValidationException::withMessages(['fecha_presentacion' => self::PRESENTACION_ANTES_DEL_PERIODO]);
        }
    }

    /** @return array<string, mixed> el informe para el historial y para comparar: los CAMPOS, el id y el nombre del archivo */
    private function datosDe(InformeSupervision $informe): array
    {
        $datos = ['informe_id' => $informe->id];
        foreach (self::CAMPOS as $campo) {
            $valor = $informe->{$campo};
            $datos[$campo] = in_array($campo, self::FECHAS, true) ? $valor?->format('Y-m-d') : $valor;
        }

        return [...$datos, 'archivo' => $informe->nombre_archivo];
    }

    /** El informe bloqueado; si otro lo eliminó entretanto, 404 como el controlador. */
    private function bloquear(InformeSupervision $informe): InformeSupervision
    {
        $actual = InformeSupervision::query()->whereKey($informe->id)->lockForUpdate()->first();
        if ($actual === null) {
            throw new HttpResponseException(response()->json(['mensaje' => self::NO_EXISTE], 404));
        }

        return $actual;
    }

    /** El nombre original, recortado al largo de la columna (varchar 255). */
    private static function nombreOriginal(UploadedFile $archivo): string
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

    /** Mueve el archivo a public/informes_supervision y devuelve su ruta relativa a public/. */
    private function guardarArchivo(UploadedFile $archivo): string
    {
        $extension = self::extensionPermitida($archivo);
        if ($extension === null) {
            throw ValidationException::withMessages(['archivo' => self::TIPO_DE_ARCHIVO]);
        }
        $nombre = time() . '_' . uniqid() . '.' . $extension;
        $carpeta = public_path(self::CARPETA);
        if (! is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }
        $archivo->move($carpeta, $nombre);

        return self::CARPETA . '/' . $nombre;
    }

    /** Borra el archivo de un informe si existe y está dentro de public/informes_supervision. */
    private function borrarArchivo(?string $ruta): void
    {
        if ($ruta === null) {
            return;
        }
        $carpeta = realpath(public_path(self::CARPETA));
        $archivo = realpath(public_path($ruta));
        if ($carpeta !== false && $archivo !== false && is_file($archivo)
            && str_starts_with($archivo, $carpeta . DIRECTORY_SEPARATOR)) {
            unlink($archivo);
        }
    }
}
```

Crear `database/migrations/2026_11_19_100025_create_informes_supervision_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Informes de supervisión de un contrato (fase 7C): un registro liviano con el número, el periodo,
 * la fecha de presentación, quién lo presenta (supervisor o interventoría), el resumen y un archivo
 * opcional en public/informes_supervision (`ruta_archivo`, relativa a public/; `nombre_archivo`, el
 * original). Cae con el contrato; el usuario que lo registró queda en null si se elimina. No toca
 * el avance físico ni el financiero. Nace vacía.
 */
return new class extends Migration
{
    private const TABLA = 'informes_supervision';
    private const INDICE = 'informes_supervision_contrato_fecha_index';

    /** Columna => [tabla, acción al eliminar]. */
    private const FORANEAS = [
        'contrato_id' => ['contratos', 'cascade'],
        'usuario_creo_id' => ['users', 'set null'],
    ];

    public function up(): void
    {
        // En MariaDB el DDL no es transaccional y Laravel agrega el índice y las claves foráneas
        // con sentencias aparte: cada paso lleva su guarda, para poder reintentar sin dejar nada
        // a medias. El índice va antes de las claves foráneas: la del contrato lo usa.
        if (! Schema::hasTable(self::TABLA)) {
            Schema::create(self::TABLA, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contrato_id');
                $table->string('numero', 50)->nullable();
                $table->date('periodo_desde');
                $table->date('periodo_hasta');
                $table->date('fecha_presentacion');
                $table->string('presentado_por', 20);
                $table->text('resumen');
                $table->string('nombre_archivo')->nullable();
                $table->string('ruta_archivo')->nullable();
                $table->unsignedBigInteger('usuario_creo_id')->nullable();
                $table->timestamps();
            });
        }
        if (! $this->indice()) {
            Schema::table(self::TABLA, function (Blueprint $table) {
                $table->index(['contrato_id', 'fecha_presentacion'], self::INDICE);
            });
        }
        foreach (self::FORANEAS as $columna => [$tabla, $accion]) {
            if (! $this->foranea($columna)) {
                Schema::table(self::TABLA, function (Blueprint $table) use ($columna, $tabla, $accion) {
                    $table->foreign($columna)->references('id')->on($tabla)->onDelete($accion);
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLA)) {
            return;
        }
        if (DB::table(self::TABLA)->exists()) {
            throw new RuntimeException('No se puede revertir: hay informes de supervisión registrados, que se perderían. Restaure un respaldo.');
        }

        // La tabla cae con su índice y sus claves foráneas. Los archivos de la carpeta no: sin
        // filas, no queda ninguno que sea de un informe.
        Schema::drop(self::TABLA);
    }

    private function indice(): ?array
    {
        return collect(Schema::getIndexes(self::TABLA))
            ->first(fn ($i) => ! $i['primary'] && $i['columns'] === ['contrato_id', 'fecha_presentacion']);
    }

    private function foranea(string $columna): ?array
    {
        return collect(Schema::getForeignKeys(self::TABLA))->first(fn ($f) => $f['columns'] === [$columna]);
    }
};
```

En `.gitignore`, reemplazar (1 de 1):

```
/public/build
/public/hot
/public/storage
/storage/*.key
/storage/pail
/vendor
```

por:

```
/public/build
/public/hot
/public/storage
/public/informes_supervision/
/storage/*.key
/storage/pail
/vendor
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (1 de 5):

```php

class ProyectoController extends Controller
{
    public function proyectos()
    {
        $proyectos = $this->consultaProyectos()->get();
```

por:

```php

class ProyectoController extends Controller
{
    /**
     * Anexos y actas: `mimes` mira el contenido y `extensions` el nombre. El archivo se guarda en
     * public/ con la extensión del cliente (en minúsculas): sin `extensions`, un archivo con
     * contenido de PDF llamado x.html (o x.svg, o sin extensión) pasaría y quedaría servido como
     * página.
     */
    private const REGLA_ARCHIVO = 'required|file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|extensions:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|max:10240';

    /** Una extensión no permitida responde igual que un tipo inválido (el mensaje de `mimes`). */
    private static function mensajesArchivo(): array
    {
        return ['archivo.extensions' => __('validation.mimes')];
    }

    public function proyectos()
    {
        $proyectos = $this->consultaProyectos()->get();
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (2 de 5):

```php
        app(ContratosService::class)->agregarAvisoCierre($todos);
        // Fase 7B: desde cuándo está suspendido y si su reinicio previsto venció (una consulta).
        app(ContratosService::class)->agregarAvisoSuspension($todos);

        return response()->json($proyectos);
    }
```

por:

```php
        app(ContratosService::class)->agregarAvisoCierre($todos);
        // Fase 7B: desde cuándo está suspendido y si su reinicio previsto venció (una consulta).
        app(ContratosService::class)->agregarAvisoSuspension($todos);
        // Fase 7C: días sin informe de supervisión (una consulta).
        app(ContratosService::class)->agregarAvisoInforme($todos);

        return response()->json($proyectos);
    }
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (3 de 5):

```php
                
                // Validar el archivo
                $request->validate([
                    'archivo' => 'required|file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|max:10240', // 10MB máximo
                    'descripcion' => 'required|string|max:255'
                ]);

                // Generar nombre único para el archivo
                $nombreArchivo = time() . '_' . uniqid() . '.' . $archivo->getClientOriginalExtension();
                
                // Crear directorio si no existe
                $directorio = 'anexos_contratos';
```

por:

```php
                
                // Validar el archivo
                $request->validate([
                    'archivo' => self::REGLA_ARCHIVO, // 10MB máximo
                    'descripcion' => 'required|string|max:255'
                ], self::mensajesArchivo());

                // Generar nombre único para el archivo, con la extensión de la lista blanca
                $nombreArchivo = time() . '_' . uniqid() . '.' . strtolower($archivo->getClientOriginalExtension());
                
                // Crear directorio si no existe
                $directorio = 'anexos_contratos';
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (4 de 5):

```php
                $archivo = $request->file('archivo');

                $request->validate([
                    'archivo' => 'required|file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|max:10240',
                ]);

                $nombreArchivo = time() . '_' . uniqid() . '.' . $archivo->getClientOriginalExtension();

                $directorio = 'actas_avance';
                $rutaCompleta = public_path($directorio);
```

por:

```php
                $archivo = $request->file('archivo');

                $request->validate([
                    'archivo' => self::REGLA_ARCHIVO,
                ], self::mensajesArchivo());

                $nombreArchivo = time() . '_' . uniqid() . '.' . strtolower($archivo->getClientOriginalExtension());

                $directorio = 'actas_avance';
                $rutaCompleta = public_path($directorio);
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (5 de 5):

```php
        app(ContratosService::class)->agregarProcesos($contratos, true);
        app(ContratosService::class)->agregarAvisoCierre($contratos);
        app(ContratosService::class)->agregarAvisoSuspension($contratos);
        app(ContratosService::class)->agregarDetalle($contratos);

        return response()->json($contratos);
```

por:

```php
        app(ContratosService::class)->agregarProcesos($contratos, true);
        app(ContratosService::class)->agregarAvisoCierre($contratos);
        app(ContratosService::class)->agregarAvisoSuspension($contratos);
        app(ContratosService::class)->agregarAvisoInforme($contratos);
        app(ContratosService::class)->agregarDetalle($contratos);

        return response()->json($contratos);
```

En `app/Models/Contrato.php`, reemplazar (1 de 1):

```php
    {
        return $this->hasMany(ModificacionContrato::class, 'contrato_id');
    }
}
```

por:

```php
    {
        return $this->hasMany(ModificacionContrato::class, 'contrato_id');
    }

    /** Fase 7C: los informes de supervisión. */
    public function informesSupervision(): HasMany
    {
        return $this->hasMany(InformeSupervision::class, 'contrato_id');
    }
}
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (1 de 11):

```php
 * - Editar trae `actualizado`, el updated_at que tenía el formulario: si ya no es el de la fila,
 *   se rechaza (409). Cambiar los anexos también cambia la versión. Registrar o quitar una modificación recalcula sin cambiar la versión: no
 *   toca lo que edita el formulario.
 * - No se elimina un contrato con actas (financieras o físicas), actividades o modificaciones: se
 *   anula. Al eliminar se borran sus anexos, las filas y los archivos.
 * - Todo queda en checklist_historial (entidad_tipo = contrato, sin expediente): al editar, solo
 *   lo que cambió; al eliminar, los datos para saber qué era.
 * - La búsqueda, el detalle y el listado por proyecto traen `aviso_proceso`: lo que avisa el
```

por:

```php
 * - Editar trae `actualizado`, el updated_at que tenía el formulario: si ya no es el de la fila,
 *   se rechaza (409). Cambiar los anexos también cambia la versión. Registrar o quitar una modificación recalcula sin cambiar la versión: no
 *   toca lo que edita el formulario.
 * - No se elimina un contrato con actas (financieras o físicas), actividades, modificaciones o
 *   informes de supervisión: se anula. Al eliminar se borran sus anexos, las filas y los archivos.
 * - Todo queda en checklist_historial (entidad_tipo = contrato, sin expediente): al editar, solo
 *   lo que cambió; al eliminar, los datos para saber qué era.
 * - La búsqueda, el detalle y el listado por proyecto traen `aviso_proceso`: lo que avisa el
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (2 de 11):

```php
 *   (eso lo hace «Reiniciar»); sin suspensión abierta sí sale. Al crear, cualquier estado.
 * - presentar(), la búsqueda, el detalle y los listados por proyecto traen `aviso_suspension`
 *   (SuspensionContratos::aviso): en los listados, con una sola consulta para todas las filas.
 */
final class ContratosService
{
```

por:

```php
 *   (eso lo hace «Reiniciar»); sin suspensión abierta sí sale. Al crear, cualquier estado.
 * - presentar(), la búsqueda, el detalle y los listados por proyecto traen `aviso_suspension`
 *   (SuspensionContratos::aviso): en los listados, con una sola consulta para todas las filas.
 * - Fase 7C: los informes de supervisión también impiden eliminar el contrato. presentar(), la
 *   búsqueda, el detalle y los listados por proyecto traen `aviso_informe`
 *   (InformesSupervision::aviso): en los listados, con una sola consulta para todas las filas.
 */
final class ContratosService
{
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (3 de 11):

```php

    public const DESACTUALIZADO = 'Otra persona cambió este contrato mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const CON_REGISTROS = 'Este contrato tiene actas, actividades o modificaciones: anúlalo en vez de eliminarlo.';

    public const FIN_ANTERIOR = 'La fecha de fin no puede ser anterior a la de inicio.';
```

por:

```php

    public const DESACTUALIZADO = 'Otra persona cambió este contrato mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const CON_REGISTROS = 'Este contrato tiene actas, actividades, modificaciones o informes: anúlalo en vez de eliminarlo.';

    public const FIN_ANTERIOR = 'La fecha de fin no puede ser anterior a la de inicio.';
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (4 de 11):

```php
        private readonly HistorialChecklist $historial,
        private readonly ExpedientesContratacion $expedientes,
        private readonly AvisosContratacion $avisosContratacion,
    ) {
    }
```

por:

```php
        private readonly HistorialChecklist $historial,
        private readonly ExpedientesContratacion $expedientes,
        private readonly AvisosContratacion $avisosContratacion,
        private readonly InformesSupervision $informes,
    ) {
    }
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (5 de 11):

```php
            $conRegistros = AvanceFinanciero::query()->where('contrato_id', $actual->id)->exists()
                || AvanceFisico::query()->where('contrato_id', $actual->id)->exists()
                || $actual->actividades()->exists()
                || $actual->modificaciones()->exists();
            if ($conRegistros) {
                throw new ReglaNegocioException(self::CON_REGISTROS);
            }
```

por:

```php
            $conRegistros = AvanceFinanciero::query()->where('contrato_id', $actual->id)->exists()
                || AvanceFisico::query()->where('contrato_id', $actual->id)->exists()
                || $actual->actividades()->exists()
                || $actual->modificaciones()->exists()
                || $actual->informesSupervision()->exists();
            if ($conRegistros) {
                throw new ReglaNegocioException(self::CON_REGISTROS);
            }
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (6 de 11):

```php
                $contrato->estado === Contrato::SUSPENDIDO ? SuspensionContratos::abierta($contrato->id) : null,
                $this->avisosContratacion->hoy()->toDateString()
            ),
            'anticipo' => (bool) $contrato->anticipo,
            'porcentaje_anticipo' => $this->entero($contrato->porcentaje_anticipo),
            'avance_fisico' => $this->entero($contrato->avance_fisico),
```

por:

```php
                $contrato->estado === Contrato::SUSPENDIDO ? SuspensionContratos::abierta($contrato->id) : null,
                $this->avisosContratacion->hoy()->toDateString()
            ),
            // Fase 7C: días sin informe de supervisión (una consulta si está en ejecución).
            'aviso_informe' => $this->informes->avisoDe($contrato),
            'anticipo' => (bool) $contrato->anticipo,
            'porcentaje_anticipo' => $this->entero($contrato->porcentaje_anticipo),
            'avance_fisico' => $this->entero($contrato->avance_fisico),
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (7 de 11):

```php
        }
    }

    /**
     * Lo que avisa el proceso de un contrato en el módulo Contratos: null si no tiene etapas
     * vencidas, ni el cierre vencido, ni está sin actualización.
```

por:

```php
        }
    }

    /**
     * Completa las filas de contratos de los listados (consultas con DB::table que traen el id, el
     * estado, la fecha del acta de inicio y la de inicio) con `aviso_informe`
     * (InformesSupervision::aviso): una sola consulta para el último informe de todas las filas en
     * ejecución, ninguna si no hay en ejecución.
     *
     * @param iterable<object> $filas
     */
    public function agregarAvisoInforme(iterable $filas): void
    {
        $this->informes->agregarAviso($filas);
    }

    /**
     * Lo que avisa el proceso de un contrato en el módulo Contratos: null si no tiene etapas
     * vencidas, ni el cierre vencido, ni está sin actualización.
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (8 de 11):

```php
                'contratos.id', 'contratos.n_contrato', 'contratos.objeto', 'contratos.contratista', 'contratos.contratante',
                'contratos.estado', 'contratos.valor', 'contratos.valor_inicial', 'contratos.fecha_inicio', 'contratos.fecha_fin',
                'contratos.avance_fisico', 'contratos.avance_financiero', 'contratos.secop_id_contrato', 'contratos.updated_at',
                'contratos.proceso_licitacion',
                'contratos.fecha_terminacion_real', 'contratos.fecha_liquidacion', 'contratos.valor_liquidado',
                'contratos.proyecto as proyecto_id', 'proyectos.nombre as proyecto_nombre',
                'contratos.tipo_contrato_id', 'tipos_procesos.nombre as tipo_nombre',
```

por:

```php
                'contratos.id', 'contratos.n_contrato', 'contratos.objeto', 'contratos.contratista', 'contratos.contratante',
                'contratos.estado', 'contratos.valor', 'contratos.valor_inicial', 'contratos.fecha_inicio', 'contratos.fecha_fin',
                'contratos.avance_fisico', 'contratos.avance_financiero', 'contratos.secop_id_contrato', 'contratos.updated_at',
                'contratos.proceso_licitacion', 'contratos.fecha_acta_inicio',
                'contratos.fecha_terminacion_real', 'contratos.fecha_liquidacion', 'contratos.valor_liquidado',
                'contratos.proyecto as proyecto_id', 'proyectos.nombre as proyecto_nombre',
                'contratos.tipo_contrato_id', 'tipos_procesos.nombre as tipo_nombre',
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (9 de 11):

```php
        $this->agregarProcesos($filas, true, $resumenes);
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);

        return $filas->map(fn ($f) => [
            'id' => (int) $f->id,
```

por:

```php
        $this->agregarProcesos($filas, true, $resumenes);
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);

        return $filas->map(fn ($f) => [
            'id' => (int) $f->id,
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (10 de 11):

```php
            'aviso_proceso' => $f->aviso_proceso,
            'aviso_cierre' => $f->aviso_cierre,
            'aviso_suspension' => $f->aviso_suspension,
            'secop_id_contrato' => $f->secop_id_contrato,
            'updated_at' => $f->updated_at,
        ])->all();
    }

    /**
     * El contrato con la misma forma que un elemento de GET /listarContratos (con `aviso_proceso`, `aviso_cierre` y `aviso_suspension`),
     * más `proyecto_nombre`, o null si no existe.
     */
    public function detalle(int $id): ?object
```

por:

```php
            'aviso_proceso' => $f->aviso_proceso,
            'aviso_cierre' => $f->aviso_cierre,
            'aviso_suspension' => $f->aviso_suspension,
            'aviso_informe' => $f->aviso_informe,
            'secop_id_contrato' => $f->secop_id_contrato,
            'updated_at' => $f->updated_at,
        ])->all();
    }

    /**
     * El contrato con la misma forma que un elemento de GET /listarContratos (con `aviso_proceso`, `aviso_cierre`, `aviso_suspension` y `aviso_informe`),
     * más `proyecto_nombre`, o null si no existe.
     */
    public function detalle(int $id): ?object
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (11 de 11):

```php
        $this->agregarProcesos($filas, true);
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarDetalle($filas);

        return $fila;
```

por:

```php
        $this->agregarProcesos($filas, true);
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);
        $this->agregarDetalle($filas);

        return $fila;
```

En `config/contratacion.php`, reemplazar (1 de 1):

```php
    // Un proceso está sin actualización si pasaron estos días o más desde su última actividad.
    'dias_sin_actualizacion' => (int) env('CONTRATACION_DIAS_SIN_ACTUALIZACION', 15),

];
```

por:

```php
    // Un proceso está sin actualización si pasaron estos días o más desde su última actividad.
    'dias_sin_actualizacion' => (int) env('CONTRATACION_DIAS_SIN_ACTUALIZACION', 15),

    // Un contrato en ejecución está sin informe de supervisión si pasaron estos días o más desde el
    // último (o, sin informes, desde el acta de inicio o la fecha de inicio).
    'dias_sin_informe' => (int) env('CONTRATACION_DIAS_SIN_INFORME', 30),

];
```

En `routes/contratacion.php`, reemplazar (1 de 3):

```php
 */

use App\Http\Controllers\ContratoController;
use App\Http\Controllers\ProcesoContratacionController;
use App\Http\Controllers\SecopController;
use App\Http\Controllers\TableroContratacionController;
```

por:

```php
 */

use App\Http\Controllers\ContratoController;
use App\Http\Controllers\InformeSupervisionController;
use App\Http\Controllers\ProcesoContratacionController;
use App\Http\Controllers\SecopController;
use App\Http\Controllers\TableroContratacionController;
```

En `routes/contratacion.php`, reemplazar (2 de 3):

```php
Route::get('/contratos/{contrato}/detalle', [ContratoController::class, 'detalle'])
    ->whereNumber('contrato')
    ->name('contratos.detalle');

// Vista "Contratación" del tablero: todos los procesos, con filtros. El tablero del SPA es
// /dashboard?vista=contratacion: esta ruta no coincide con ninguna del SPA.
```

por:

```php
Route::get('/contratos/{contrato}/detalle', [ContratoController::class, 'detalle'])
    ->whereNumber('contrato')
    ->name('contratos.detalle');
// Informes de supervisión del contrato (fase 7C). Es ruta de API bajo /GestPro: el SPA no usa
// /contratos/{id}/informes.
Route::get('/contratos/{contrato}/informes', [InformeSupervisionController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.informes.index');

// Vista "Contratación" del tablero: todos los procesos, con filtros. El tablero del SPA es
// /dashboard?vista=contratacion: esta ruta no coincide con ninguna del SPA.
```

En `routes/contratacion.php`, reemplazar (3 de 3):

```php
    Route::post('/contratos/{contrato}/reiniciar', [ContratoController::class, 'reiniciar'])
        ->whereNumber('contrato')
        ->name('contratos.reiniciar');
});

// SECOP II (datos abiertos): consultar para importar contratos. Administrador o Gestor, con
```

por:

```php
    Route::post('/contratos/{contrato}/reiniciar', [ContratoController::class, 'reiniciar'])
        ->whereNumber('contrato')
        ->name('contratos.reiniciar');

    // Informes de supervisión (fase 7C): registrar, editar (POST: puede traer el archivo) y eliminar.
    Route::post('/contratos/{contrato}/informes', [InformeSupervisionController::class, 'store'])
        ->whereNumber('contrato')
        ->name('contratos.informes.store');
    Route::post('/informes-supervision/{informe}', [InformeSupervisionController::class, 'update'])
        ->whereNumber('informe')
        ->name('informes-supervision.update');
    Route::delete('/informes-supervision/{informe}', [InformeSupervisionController::class, 'destroy'])
        ->whereNumber('informe')
        ->name('informes-supervision.destroy');
});

// SECOP II (datos abiertos): consultar para importar contratos. Administrador o Gestor, con
```

- [ ] **Paso 4: Comprobar que pasan**

Run: `php artisan test tests/Feature/Contratacion/InformesSupervisionApiTest.php tests/Feature/Contratacion/SubidaArchivosContratoApiTest.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php`
Expected: pasan todas.

Run: `php artisan test`
Expected: 1455 passed.

- [ ] **Paso 5: Commit**

```bash
git add app/Http/Controllers/InformeSupervisionController.php app/Models/InformeSupervision.php app/Services/Contratacion/InformesSupervision.php database/migrations/2026_11_19_100025_create_informes_supervision_table.php tests/Feature/Contratacion/InformesSupervisionApiTest.php tests/Feature/Contratacion/SubidaArchivosContratoApiTest.php .gitignore app/Http/Controllers/ProyectoController.php app/Models/Contrato.php app/Services/Contratacion/ContratosService.php config/contratacion.php routes/contratacion.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php
git commit -m "feat: supervision reports API (migration 26)"
```

---

### Tarea 3: Pestaña de informes de supervisión en el contrato

La pestaña "Informes de supervisión (N)" del editor del contrato (`InformesSupervision.jsx`) con la lista, el diálogo de agregar y editar (archivo, quitar o reemplazar, errores por campo, 409 y 404, cerrojo contra doble envío) y eliminar; la franja del aviso en la información del contrato y el chip "Sin informe hace N días" en el módulo Contratos, la lista de Parámetros y la ficha del proyecto. Las utilidades puras, en `utils/informesSupervision.js`, con pruebas Vitest.

**Files:**
- Create: `resources/js/components/contratos/InformesSupervision.jsx`
- Create: `resources/js/utils/informesSupervision.js`
- Test (create): `resources/js/utils/informesSupervision.test.js`
- Modify: `resources/css/Contratacion.css`
- Modify: `resources/js/components/FichaProyecto.jsx`
- Modify: `resources/js/components/contratos/ContratoEditor.jsx`
- Modify: `resources/js/components/contratos/ContratosModulo.jsx`
- Modify: `resources/js/components/contratos/ContratosProyecto.jsx`

- [ ] **Paso 1: Escribir las pruebas que fallan**

Crear `resources/js/utils/informesSupervision.test.js`:

```js
import { readFileSync } from 'node:fs';
import { describe, it, expect } from 'vitest';
import {
    CAMPOS_INFORME,
    EXTENSIONES_ARCHIVO,
    MENSAJES_INFORME,
    NOTA_FECHA_PRESENTACION,
    PRESENTADORES,
    camposParaEnviar,
    contratoTrasInforme,
    datosInforme,
    erroresInforme,
    esInformeInexistente,
    etiquetaPresentadoPor,
    formularioInforme,
    informeVacio,
    resumenRecortado,
    textoAvisoInforme,
    textoFranjaInforme,
    textoPeriodo,
} from './informesSupervision';

const HOY = '2026-11-19';
const leer = (ruta) => readFileSync(new URL(ruta, import.meta.url), 'utf8');

const INFORME = {
    id: 7,
    numero: 'Informe No. 3',
    periodo_desde: '2026-10-01',
    periodo_hasta: '2026-10-31',
    fecha_presentacion: '2026-11-05',
    presentado_por: 'interventoria',
    resumen: 'Avance según cronograma.',
    nombre_archivo: 'informe-octubre.pdf',
    ruta_archivo: 'informes_supervision/1763_abc.pdf',
    usuario_creo: 'Ana',
    created_at: '2026-11-05 10:00:00',
    updated_at: '2026-11-06 08:30:00',
};

const valido = (cambios = {}) => ({ ...formularioInforme(INFORME, HOY), ...cambios });
const archivo = (nombre, tamano = 1000) => ({ name: nombre, size: tamano });

describe('quién presenta el informe', () => {
    it('ofrece los valores de InformeSupervision::PRESENTADORES con sus etiquetas', () => {
        const modelo = leer('../../../app/Models/InformeSupervision.php');
        const valor = (nombre) => modelo.match(new RegExp(`const ${nombre} = '([a-z_]+)'`))[1];
        expect(PRESENTADORES.map(([v]) => v)).toEqual([valor('SUPERVISOR'), valor('INTERVENTORIA')]);
        expect(PRESENTADORES.map(([, e]) => e)).toEqual(['Supervisor', 'Interventoría']);
    });

    it('da la etiqueta, o una raya sin valor', () => {
        expect(etiquetaPresentadoPor('supervisor')).toBe('Supervisor');
        expect(etiquetaPresentadoPor('interventoria')).toBe('Interventoría');
        expect(etiquetaPresentadoPor(null)).toBe('—');
        expect(etiquetaPresentadoPor('otro')).toBe('otro');
    });
});

describe('los mensajes', () => {
    it('son los del servicio y del controlador', () => {
        const servicio = leer('../../../app/Services/Contratacion/InformesSupervision.php');
        const controlador = leer('../../../app/Http/Controllers/InformeSupervisionController.php');
        const constante = (nombre) => servicio.match(new RegExp(`const ${nombre} = '([^']+)'`))[1];
        const regla = (clave) => controlador.match(new RegExp(`'${clave.replace('.', '\\.')}' => '([^']+)'`))[1];
        expect(MENSAJES_INFORME.periodoInvertido).toBe(constante('PERIODO_INVERTIDO'));
        expect(MENSAJES_INFORME.presentacionFutura).toBe(constante('PRESENTACION_FUTURA'));
        expect(MENSAJES_INFORME.presentacionAntesDelPeriodo).toBe(constante('PRESENTACION_ANTES_DEL_PERIODO'));
        expect(MENSAJES_INFORME.sinDesde).toBe(regla('periodo_desde.required'));
        expect(MENSAJES_INFORME.sinHasta).toBe(regla('periodo_hasta.required'));
        expect(MENSAJES_INFORME.sinPresentacion).toBe(regla('fecha_presentacion.required'));
        expect(MENSAJES_INFORME.sinPresentadoPor).toBe(regla('presentado_por.required'));
        expect(MENSAJES_INFORME.sinResumen).toBe(regla('resumen.required'));
        expect(MENSAJES_INFORME.resumenLargo).toBe(regla('resumen.max'));
        expect(MENSAJES_INFORME.numeroLargo).toBe(regla('numero.max'));
        expect(MENSAJES_INFORME.archivoTipo).toBe(regla('archivo.mimes'));
        expect(MENSAJES_INFORME.archivoGrande).toBe(regla('archivo.max'));
    });
});

describe('el formulario', () => {
    it('vacío empieza con la fecha de presentación de hoy', () => {
        expect(informeVacio(HOY)).toEqual({
            numero: '', periodo_desde: '', periodo_hasta: '', fecha_presentacion: HOY, presentado_por: '', resumen: '',
            archivo: null, quitar_archivo: false,
        });
        expect(formularioInforme(null, HOY)).toEqual(informeVacio(HOY));
    });

    it('desde un informe toma sus datos (las fechas sin hora y los nulos como texto vacío)', () => {
        expect(formularioInforme({ ...INFORME, numero: null, periodo_desde: '2026-10-01 00:00:00' }, HOY)).toEqual({
            numero: '', periodo_desde: '2026-10-01', periodo_hasta: '2026-10-31', fecha_presentacion: '2026-11-05',
            presentado_por: 'interventoria', resumen: 'Avance según cronograma.', archivo: null, quitar_archivo: false,
        });
    });

    it('nombra los campos como la API', () => {
        expect(CAMPOS_INFORME).toEqual(['numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen', 'archivo']);
    });
});

describe('los errores locales', () => {
    it('sin errores con un formulario válido', () => {
        expect(erroresInforme(valido(), HOY)).toEqual({});
    });

    it('pide los obligatorios', () => {
        expect(erroresInforme({ ...informeVacio(HOY), fecha_presentacion: '', resumen: '   ' }, HOY)).toEqual({
            periodo_desde: MENSAJES_INFORME.sinDesde,
            periodo_hasta: MENSAJES_INFORME.sinHasta,
            fecha_presentacion: MENSAJES_INFORME.sinPresentacion,
            presentado_por: MENSAJES_INFORME.sinPresentadoPor,
            resumen: MENSAJES_INFORME.sinResumen,
        });
    });

    it('rechaza quién presenta fuera de la lista', () => {
        expect(erroresInforme(valido({ presentado_por: 'contratista' }), HOY)).toEqual({ presentado_por: MENSAJES_INFORME.sinPresentadoPor });
    });

    it('el periodo no termina antes de empezar (el mismo día sí)', () => {
        expect(erroresInforme(valido({ periodo_hasta: '2026-09-30' }), HOY)).toEqual({ periodo_hasta: MENSAJES_INFORME.periodoInvertido });
        expect(erroresInforme(valido({ periodo_hasta: '2026-10-01' }), HOY)).toEqual({});
    });

    it('la fecha de presentación no es posterior a hoy ni anterior al inicio del periodo', () => {
        expect(erroresInforme(valido({ fecha_presentacion: '2026-11-20' }), HOY)).toEqual({ fecha_presentacion: MENSAJES_INFORME.presentacionFutura });
        expect(erroresInforme(valido({ fecha_presentacion: HOY }), HOY)).toEqual({});
        expect(erroresInforme(valido({ fecha_presentacion: '2026-09-30' }), HOY)).toEqual({ fecha_presentacion: MENSAJES_INFORME.presentacionAntesDelPeriodo });
        // Dentro del periodo vale: un informe parcial.
        expect(erroresInforme(valido({ fecha_presentacion: '2026-10-15' }), HOY)).toEqual({});
    });

    it('limita el número y el resumen (sin contar los espacios de los extremos)', () => {
        expect(erroresInforme(valido({ numero: 'x'.repeat(51) }), HOY)).toEqual({ numero: MENSAJES_INFORME.numeroLargo });
        expect(erroresInforme(valido({ numero: ` ${'x'.repeat(50)} ` }), HOY)).toEqual({});
        expect(erroresInforme(valido({ resumen: 'x'.repeat(5001) }), HOY)).toEqual({ resumen: MENSAJES_INFORME.resumenLargo });
        expect(erroresInforme(valido({ resumen: 'x'.repeat(5000) }), HOY)).toEqual({});
    });

    it('revisa el tipo y el tamaño del archivo nuevo, como los anexos', () => {
        expect(erroresInforme(valido({ archivo: archivo('informe.PDF') }), HOY)).toEqual({});
        expect(erroresInforme(valido({ archivo: archivo('foto.jpeg') }), HOY)).toEqual({});
        expect(erroresInforme(valido({ archivo: archivo('programa.exe') }), HOY)).toEqual({ archivo: MENSAJES_INFORME.archivoTipo });
        expect(erroresInforme(valido({ archivo: archivo('sin-extension') }), HOY)).toEqual({ archivo: MENSAJES_INFORME.archivoTipo });
        expect(erroresInforme(valido({ archivo: archivo('grande.pdf', 10 * 1024 * 1024 + 1) }), HOY)).toEqual({ archivo: MENSAJES_INFORME.archivoGrande });
        expect(erroresInforme(valido({ archivo: archivo('justo.pdf', 10 * 1024 * 1024) }), HOY)).toEqual({});
    });
});

describe('lo que se envía', () => {
    it('al registrar: los campos y el archivo si hay uno', () => {
        const formulario = { ...valido({ numero: '  No. 4 ', resumen: ' Bien. ' }) };
        expect(camposParaEnviar(formulario)).toEqual({
            numero: 'No. 4', periodo_desde: '2026-10-01', periodo_hasta: '2026-10-31', fecha_presentacion: '2026-11-05',
            presentado_por: 'interventoria', resumen: 'Bien.',
        });
        const conArchivo = archivo('a.pdf');
        expect(camposParaEnviar({ ...formulario, archivo: conArchivo }).archivo).toBe(conArchivo);
    });

    it('al editar: la versión del informe y quitar_archivo; sin el archivo si no cambia', () => {
        expect(camposParaEnviar(valido(), INFORME)).toEqual({
            numero: 'Informe No. 3', periodo_desde: '2026-10-01', periodo_hasta: '2026-10-31', fecha_presentacion: '2026-11-05',
            presentado_por: 'interventoria', resumen: 'Avance según cronograma.', quitar_archivo: '0', actualizado: '2026-11-06 08:30:00',
        });
        expect(camposParaEnviar(valido({ quitar_archivo: true }), INFORME).quitar_archivo).toBe('1');
    });

    it('al editar con un archivo nuevo lo reemplaza: no se pide quitar el anterior', () => {
        const nuevo = archivo('nuevo.pdf');
        const datos = camposParaEnviar(valido({ archivo: nuevo, quitar_archivo: true }), INFORME);
        expect(datos.archivo).toBe(nuevo);
        expect(datos.quitar_archivo).toBe('0');
    });

    it('el número vacío va vacío (el servidor lo guarda como nulo)', () => {
        expect(camposParaEnviar(valido({ numero: '  ' })).numero).toBe('');
    });

    it('datosInforme arma el FormData con los mismos campos', () => {
        const nuevo = new Blob(['%PDF'], { type: 'application/pdf' });
        const datos = datosInforme(valido({ archivo: nuevo }), INFORME);
        expect(datos).toBeInstanceOf(FormData);
        expect(datos.get('resumen')).toBe('Avance según cronograma.');
        expect(datos.get('actualizado')).toBe('2026-11-06 08:30:00');
        expect(datos.get('quitar_archivo')).toBe('0');
        expect(datos.get('archivo')).toBeInstanceOf(Blob);
        expect(datosInforme(valido(), INFORME).has('archivo')).toBe(false);
    });
});

describe('el aviso', () => {
    it('el chip: "Sin informe hace N días"', () => {
        expect(textoAvisoInforme({ dias: 34, desde: '2026-10-16', ultimo_informe: '2026-10-16' })).toBe('Sin informe hace 34 días');
        expect(textoAvisoInforme({ dias: 1, desde: '2026-11-18', ultimo_informe: null })).toBe('Sin informe hace 1 día');
        expect(textoAvisoInforme(null)).toBeNull();
        expect(textoAvisoInforme({})).toBeNull();
    });

    it('la franja: según la referencia, el último informe, el acta de inicio o el inicio del contrato', () => {
        expect(textoFranjaInforme({ dias: 34, desde: '2026-10-16', ultimo_informe: '2026-10-16', referencia: 'informe' }))
            .toBe('Sin informe de supervisión hace 34 días (último: 16/10/2026)');
        expect(textoFranjaInforme({ dias: 45, desde: '2026-10-05', ultimo_informe: null, referencia: 'acta_inicio' }))
            .toBe('Sin informe de supervisión hace 45 días (desde el acta de inicio, el 05/10/2026)');
        expect(textoFranjaInforme({ dias: 1, desde: '2026-11-18', ultimo_informe: null, referencia: 'fecha_inicio' }))
            .toBe('Sin informe de supervisión hace 1 día (desde el inicio del contrato, el 18/11/2026)');
        expect(textoFranjaInforme(null)).toBeNull();
    });

    it('la franja sin referencia (una respuesta anterior): por el último informe o desde el inicio', () => {
        expect(textoFranjaInforme({ dias: 34, desde: '2026-10-16', ultimo_informe: '2026-10-16' }))
            .toBe('Sin informe de supervisión hace 34 días (último: 16/10/2026)');
        expect(textoFranjaInforme({ dias: 45, desde: '2026-10-05', ultimo_informe: null }))
            .toBe('Sin informe de supervisión hace 45 días (desde el inicio del contrato, el 05/10/2026)');
        expect(textoFranjaInforme({ dias: 45, desde: null, ultimo_informe: null, referencia: 'acta_inicio' }))
            .toBe('Sin informe de supervisión hace 45 días (desde el acta de inicio)');
    });

    it('las referencias son las de InformesSupervision::aviso()', () => {
        const servicio = leer('../../../app/Services/Contratacion/InformesSupervision.php');
        const usadas = [...servicio.matchAll(/=> \[\$[^\]]+, '([a-z_]+)'\]/g)].map((m) => m[1]);
        expect(usadas).toEqual(['informe', 'acta_inicio', 'fecha_inicio']);
    });

    it('el contrato abierto toma el aviso de la respuesta (null si no avisa)', () => {
        const abierto = { id: 3, updated_at: 'v1', aviso_informe: { dias: 40 } };
        expect(contratoTrasInforme(abierto, null)).toEqual({ id: 3, updated_at: 'v1', aviso_informe: null });
        expect(contratoTrasInforme(abierto, undefined)).toEqual({ id: 3, updated_at: 'v1', aviso_informe: null });
        expect(contratoTrasInforme(abierto, { dias: 31 }).aviso_informe).toEqual({ dias: 31 });
    });
});

describe('el informe que ya no existe', () => {
    it('es un 404 (otra persona lo eliminó): se trata como el 409', () => {
        expect(esInformeInexistente({ response: { status: 404, data: { mensaje: 'El informe no existe.' } } })).toBe(true);
        expect(esInformeInexistente({ response: { status: 409 } })).toBe(false);
        expect(esInformeInexistente({ response: { status: 422 } })).toBe(false);
        expect(esInformeInexistente(new Error('red'))).toBe(false);
        expect(esInformeInexistente(undefined)).toBe(false);
    });
});

describe('el diálogo', () => {
    it('explica desde cuándo cuenta el aviso', () => {
        expect(NOTA_FECHA_PRESENTACION).toBe('El aviso «Sin informe» cuenta desde la fecha de presentación del último informe.');
    });

    it('acepta las extensiones del servicio', () => {
        const servicio = leer('../../../app/Services/Contratacion/InformesSupervision.php');
        const lista = servicio.match(/const EXTENSIONES = \[([^\]]+)\]/)[1].match(/[a-z]+/g);
        expect(EXTENSIONES_ARCHIVO).toEqual(lista);
    });
});

describe('los textos de la lista', () => {
    it('el periodo', () => {
        expect(textoPeriodo('2026-10-01', '2026-10-31')).toBe('Del 01/10/2026 al 31/10/2026');
        expect(textoPeriodo('2026-10-01', null)).toBe('—');
    });

    it('el resumen recortado por palabras, con "…" si se recortó', () => {
        expect(resumenRecortado('Corto.', 20)).toEqual({ texto: 'Corto.', recortado: false });
        expect(resumenRecortado('Uno dos tres cuatro cinco', 12)).toEqual({ texto: 'Uno dos tres…', recortado: true });
        expect(resumenRecortado('Palabralarguisima', 5)).toEqual({ texto: 'Palab…', recortado: true });
        expect(resumenRecortado(null)).toEqual({ texto: '', recortado: false });
        expect(resumenRecortado('a'.repeat(160)).recortado).toBe(true);
    });
});
```

- [ ] **Paso 2: Comprobar que fallan**

Run: `npx vitest run resources/js/utils/informesSupervision.test.js`
Expected: FALLA el archivo `informesSupervision.test.js` sin llegar a correr sus pruebas, porque `utils/informesSupervision.js` aún no existe ("Cannot find module './informesSupervision'").

- [ ] **Paso 3: Implementar**

Crear `resources/js/components/contratos/InformesSupervision.jsx`:

```jsx
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { faEdit, faPlus, faTrash } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Swal from 'sweetalert2';
import axios from '../../axios';
import { esEdicionDesactualizada, textoFecha } from '../../utils/contratacion';
import { erroresCierre } from '../../utils/contratos';
import {
    ACEPTA_ARCHIVO, CAMPOS_INFORME, NOTA_FECHA_PRESENTACION, PRESENTADORES, datosInforme, erroresInforme, esInformeInexistente,
    etiquetaPresentadoPor, formularioInforme, resumenRecortado, textoFranjaInforme, textoPeriodo,
} from '../../utils/informesSupervision';
import { fechaHoyBogota } from '../../utils/expedienteContratacion';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { DialogoSecop } from './SecopContrato';
import '../../../css/Plantillas.css';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';

// El archivo de un informe se abre como los anexos: su ruta es relativa a public/.
const urlArchivo = (ruta) => `/${ruta}`;

/**
 * Los informes de supervisión del contrato `contratoId` (GET /contratos/{id}/informes): `informes`
 * es null mientras no cargan (o sin contrato guardado); `error`, el mensaje si fallaron. `cargar()`
 * los vuelve a pedir y resuelve true si llegaron. Una respuesta atrasada (de otra carga) se descarta.
 */
export const useInformesSupervision = (contratoId) => {
    const [informes, setInformes] = useState(null);
    const [error, setError] = useState(null);
    const turno = useRef(0);

    const cargar = useCallback(async () => {
        if (!contratoId) return false;
        const propio = ++turno.current;
        try {
            const { data } = await axios.get(`/contratos/${contratoId}/informes`);
            if (propio !== turno.current) return false;
            setInformes(Array.isArray(data) ? data : []);
            setError(null);
            return true;
        } catch (e) {
            if (propio !== turno.current) return false;
            setError(mensajeApi(e));
            return false;
        }
    }, [contratoId]);

    useEffect(() => { cargar(); }, [cargar]);

    return { informes, error, cargar };
};

/**
 * La franja de la información del contrato cuando lleva `dias_sin_informe` días o más sin informe
 * de supervisión (`aviso_informe`): "Sin informe de supervisión hace N días (último: …)". Nada sin aviso.
 */
export const FranjaInforme = ({ aviso }) => {
    const texto = textoFranjaInforme(aviso);
    if (!texto) return null;
    return (
        <div className="ct-suspension" role="status">
            <strong>{texto}</strong>
            <small>Registra el informe en la pestaña «Informes de supervisión». Los informes no cambian el avance físico ni el financiero.</small>
        </div>
    );
};

/**
 * El diálogo para registrar (sin `informe`) o editar un informe del contrato: número, quién lo
 * presenta, periodo, fecha de presentación, resumen y un archivo opcional (al editar, el actual se
 * puede quitar o reemplazar). Valida como el servidor (con hoy en Bogotá) y muestra junto a cada
 * campo los errores de un 422. Un cerrojo síncrono (`enviandoRef`) evita un doble envío antes de
 * que `enviando` llegue a pintarse.
 *
 * - `onGuardado(data)`: la respuesta ({ informe, aviso_informe }); quien lo pinta cierra el diálogo.
 * - `onDesactualizado(error)`: un 409 (otra persona cambió el informe) o, al editar, un 404 (otra
 *   persona lo eliminó); quien lo pinta cierra el diálogo, avisa y recarga la lista.
 * - `onCerrar()`: Cancelar, la "×", Escape o un clic en el fondo (no mientras se guarda).
 */
export const DialogoInforme = ({ contrato, informe = null, onGuardado, onDesactualizado, onCerrar }) => {
    const hoy = fechaHoyBogota();
    const [formulario, setFormulario] = useState(() => formularioInforme(informe, hoy));
    const [errores, setErrores] = useState({});
    const [general, setGeneral] = useState(null);
    const [enviando, setEnviando] = useState(false);
    const enviandoRef = useRef(false);
    const [foco, setFoco] = useState(0);
    const cuerpo = useRef(null);
    const entradaArchivo = useRef(null);

    // Tras un error, el foco va al primer campo con error.
    useEffect(() => {
        if (!foco) return;
        const campo = CAMPOS_INFORME.find((c) => errores[c]);
        if (campo) cuerpo.current?.querySelector(`[name="${campo}"]`)?.focus();
    }, [foco]);

    const limpiarError = (nombre) => setErrores((prev) => (prev[nombre] ? { ...prev, [nombre]: undefined } : prev));

    const cambiar = (e) => {
        const { name, value } = e.target;
        limpiarError(name);
        setFormulario((prev) => ({ ...prev, [name]: value }));
    };

    const elegirArchivo = (e) => {
        limpiarError('archivo');
        const elegido = e.target.files?.[0] ?? null;
        setFormulario((prev) => ({ ...prev, archivo: elegido }));
    };

    const descartarArchivo = () => {
        limpiarError('archivo');
        if (entradaArchivo.current) entradaArchivo.current.value = '';
        setFormulario((prev) => ({ ...prev, archivo: null }));
    };

    const enviar = async (e) => {
        e.preventDefault();
        if (enviandoRef.current) return;
        const locales = erroresInforme(formulario, hoy);
        setErrores(locales);
        setGeneral(null);
        if (Object.keys(locales).length) {
            setFoco((n) => n + 1);
            return;
        }
        enviandoRef.current = true;
        setEnviando(true);
        try {
            const ruta = informe ? `/informes-supervision/${informe.id}` : `/contratos/${contrato.id}/informes`;
            const { data } = await axios.post(ruta, datosInforme(formulario, informe), {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            onGuardado(data);
        } catch (error) {
            enviandoRef.current = false;
            setEnviando(false);
            if (esEdicionDesactualizada(error) || (informe && esInformeInexistente(error))) {
                onDesactualizado(error);
                return;
            }
            // Los 422 son por campo o un `mensaje` (p. ej. "El contrato está anulado.").
            const delServidor = erroresCierre(error, CAMPOS_INFORME);
            if (delServidor) {
                setErrores(delServidor.campos);
                setGeneral(delServidor.general);
                if (Object.keys(delServidor.campos).length) setFoco((n) => n + 1);
                return;
            }
            setGeneral(mensajeApi(error));
        }
    };

    const cerrar = () => { if (!enviandoRef.current) onCerrar(); };

    const describir = (nombre, nota) => [
        errores[nombre] ? `informe-${nombre}-error` : null, nota ? `informe-${nombre}-nota` : null,
    ].filter(Boolean).join(' ') || undefined;

    // Un campo con su etiqueta, su nota y su error.
    const campo = (nombre, etiqueta, control, { nota = null, ancho = false } = {}) => (
        <div className={`pl-campo${ancho ? ' ct-cierre-ancho' : ''}`}>
            <label htmlFor={`informe-${nombre}`}>{etiqueta}</label>
            {React.cloneElement(control, {
                id: `informe-${nombre}`,
                name: nombre,
                value: formulario[nombre] ?? '',
                onChange: cambiar,
                disabled: enviando,
                'aria-invalid': Boolean(errores[nombre]),
                'aria-describedby': describir(nombre, nota),
            })}
            {nota && <small id={`informe-${nombre}-nota`} className="ct-secop-nota">{nota}</small>}
            {errores[nombre] && <small id={`informe-${nombre}-error`} className="ct-error-campo" role="alert">{errores[nombre]}</small>}
        </div>
    );

    const conArchivoActual = Boolean(informe?.ruta_archivo);
    const notaArchivo = 'PDF, Word, Excel o una imagen JPG o PNG, hasta 10 MB.';

    return (
        <DialogoSecop
            titulo={informe ? 'Editar el informe de supervisión' : 'Agregar un informe de supervisión'}
            etiqueta={`Contrato ${contrato?.n_contrato || 'sin número'}`}
            estrecho
            onCerrar={cerrar}
        >
            <form ref={cuerpo} className="ct-cierre-formulario" onSubmit={enviar} noValidate>
                <p className="contrato-nota ct-cierre-explicacion">
                    Registra el informe del supervisor o de la interventoría por el periodo que cubre. No cambia el avance físico ni el financiero del contrato. El cambio queda en el historial del contrato.
                </p>
                {general && <p className="pl-error ct-cierre-explicacion" role="alert">{general}</p>}
                {campo('numero', 'Número del informe (opcional)', <input type="text" maxLength={50} placeholder="Por ejemplo, Informe No. 3" />)}
                {campo('presentado_por', 'Lo presenta *', (
                    <select>
                        <option value="">Elige…</option>
                        {PRESENTADORES.map(([valor, etiqueta]) => <option key={valor} value={valor}>{etiqueta}</option>)}
                    </select>
                ))}
                {campo('periodo_desde', 'Periodo desde *', <input type="date" max={hoy} />)}
                {campo('periodo_hasta', 'Periodo hasta *', <input type="date" min={formulario.periodo_desde || undefined} />)}
                {campo('fecha_presentacion', 'Fecha de presentación *', <input type="date" min={formulario.periodo_desde || undefined} max={hoy} />, {
                    nota: NOTA_FECHA_PRESENTACION,
                })}
                {campo('resumen', 'Resumen *', (
                    <textarea rows="4" maxLength={5000} placeholder="Qué informa: avance, novedades, recomendaciones" />
                ), { ancho: true })}

                <div className="pl-campo ct-cierre-ancho">
                    <label htmlFor="informe-archivo">
                        {conArchivoActual && !formulario.quitar_archivo ? 'Reemplazar el archivo (opcional)' : 'Archivo (opcional)'}
                    </label>
                    {conArchivoActual && (
                        <div className="ct-informe-archivo-actual">
                            {formulario.quitar_archivo ? (
                                <span>Se quitará <strong>{informe.nombre_archivo || 'el archivo'}</strong> al guardar.</span>
                            ) : (
                                <span>
                                    Archivo actual:{' '}
                                    <a href={urlArchivo(informe.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                        {informe.nombre_archivo || 'ver archivo'}
                                    </a>
                                </span>
                            )}
                            <button
                                type="button"
                                className="gp-boton"
                                disabled={enviando}
                                onClick={() => setFormulario((prev) => ({ ...prev, quitar_archivo: !prev.quitar_archivo }))}
                            >
                                {formulario.quitar_archivo ? 'Conservar el archivo' : 'Quitar el archivo'}
                            </button>
                        </div>
                    )}
                    <input
                        ref={entradaArchivo}
                        type="file"
                        id="informe-archivo"
                        name="archivo"
                        accept={ACEPTA_ARCHIVO}
                        onChange={elegirArchivo}
                        disabled={enviando}
                        aria-invalid={Boolean(errores.archivo)}
                        aria-describedby={describir('archivo', notaArchivo)}
                    />
                    {formulario.archivo && (
                        <div className="ct-informe-archivo-actual">
                            <span>{conArchivoActual ? 'Reemplaza al actual: ' : 'Se subirá: '}<strong>{formulario.archivo.name}</strong></span>
                            <button type="button" className="gp-boton" onClick={descartarArchivo} disabled={enviando}>No subirlo</button>
                        </div>
                    )}
                    <small id="informe-archivo-nota" className="ct-secop-nota">{notaArchivo}</small>
                    {errores.archivo && <small id="informe-archivo-error" className="ct-error-campo" role="alert">{errores.archivo}</small>}
                </div>

                <div className="pl-formulario-acciones ct-cierre-ancho">
                    <button type="button" className="gp-boton" onClick={cerrar} disabled={enviando}>Cancelar</button>
                    <button type="submit" className="gp-boton gp-boton-primario" disabled={enviando}>
                        {enviando ? 'Guardando…' : (informe ? 'Guardar cambios' : 'Agregar informe')}
                    </button>
                </div>
            </form>
        </DialogoSecop>
    );
};

// El resumen de una fila: recortado, con "Ver más" / "Ver menos" si no cabe.
const ResumenInforme = ({ resumen }) => {
    const [abierto, setAbierto] = useState(false);
    const corto = resumenRecortado(resumen);
    return (
        <span className="ct-informe-resumen">
            {abierto || !corto.recortado ? String(resumen ?? '').trim() : corto.texto}
            {corto.recortado && (
                <button type="button" className="ct-informe-ver-mas" onClick={() => setAbierto((v) => !v)} aria-expanded={abierto}>
                    {abierto ? 'Ver menos' : 'Ver más'}
                </button>
            )}
        </span>
    );
};

/**
 * La pestaña «Informes de supervisión» de un contrato guardado: la lista (número, periodo, fecha
 * de presentación, quién lo presenta, resumen y archivo) y, con `puedeEditar`, agregar (salvo un
 * contrato anulado), editar y eliminar. Quien la pinta tiene la lista (useInformesSupervision).
 *
 * - `informes`, `error`, `onRecargar()`: la lista, el error de su carga y volver a pedirla.
 * - `onAviso(aviso)`: tras registrar, editar o eliminar, el `aviso_informe` del contrato que trae la
 *   respuesta (quien la pinta lo pone en el contrato abierto y recarga las listas).
 */
const InformesSupervision = ({ contrato, informes, error, puedeEditar, onRecargar, onAviso }) => {
    // El diálogo abierto: null, { informe: null } (agregar) o { informe } (editar).
    const [dialogo, setDialogo] = useState(null);
    // El informe que se está eliminando: el estado deshabilita los botones; el cerrojo síncrono evita
    // un segundo clic antes de que se pinte.
    const [eliminando, setEliminando] = useState(null);
    const eliminandoRef = useRef(false);
    const anulado = contrato?.estado === 'anulado';

    // Tras guardar o eliminar: el aviso del contrato, la lista recargada y el aviso de éxito.
    const trasCambio = async (aviso, titulo) => {
        onAviso(aviso ?? null);
        const recargada = await onRecargar();
        await Swal.fire(recargada
            ? { icon: 'success', title: titulo }
            : { icon: 'warning', titleText: titulo, text: 'No se pudo actualizar la lista de informes: cierra el contrato y vuelve a abrirlo para ver lo último.' });
    };

    const alGuardar = async (data) => {
        const editado = Boolean(dialogo?.informe);
        setDialogo(null);
        await trasCambio(data?.aviso_informe, editado ? 'Informe actualizado' : 'Informe agregado');
    };

    // Otra persona cambió (409) o eliminó (404) el informe: se recarga la lista y se avisa.
    const alDesactualizado = async (e) => {
        setDialogo(null);
        await Promise.all([
            onRecargar(),
            Swal.fire({ icon: 'warning', titleText: 'No se guardó el informe', text: mensajeApi(e) }),
        ]);
    };

    const eliminar = async (informe) => {
        if (eliminandoRef.current) return;
        eliminandoRef.current = true;
        setEliminando(informe.id);
        try {
            await confirmarYEliminar(informe);
        } finally {
            eliminandoRef.current = false;
            setEliminando(null);
        }
    };

    const confirmarYEliminar = async (informe) => {
        const nombre = informe.numero ? `el informe «${informe.numero}»` : 'este informe';
        const respuesta = await Swal.fire({
            icon: 'warning',
            title: '¿Eliminar el informe?',
            text: `Se eliminará ${nombre} (${textoPeriodo(informe.periodo_desde, informe.periodo_hasta).toLowerCase()})${informe.nombre_archivo ? ' y su archivo' : ''}. Queda en el historial del contrato.`,
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
        });
        if (!respuesta.isConfirmed) return;
        let data;
        try {
            ({ data } = await axios.delete(`/informes-supervision/${informe.id}`));
        } catch (e) {
            await Swal.fire({ icon: 'error', titleText: 'No se eliminó el informe', text: mensajeApi(e) });
            onRecargar();
            return;
        }
        await trasCambio(data?.aviso_informe, 'Informe eliminado');
    };

    return (
        <div className="contratos-modal-section">
            <p className="contratos-info">
                Los informes del supervisor o de la interventoría, del más reciente al más antiguo. No cambian el avance físico ni el financiero del contrato.
            </p>

            {puedeEditar && (
                <div className="ct-informes-acciones">
                    {anulado ? (
                        <small className="ct-cierre-nota">El contrato está anulado: no recibe informes nuevos.</small>
                    ) : (
                        <button type="button" className="gp-boton gp-boton-primario" onClick={() => setDialogo({ informe: null })}>
                            <FontAwesomeIcon icon={faPlus} /> Agregar informe
                        </button>
                    )}
                </div>
            )}

            {error && (
                <p className="pl-error" role="alert">
                    No se pudieron traer los informes: {error}{' '}
                    <button type="button" className="gp-boton" onClick={() => onRecargar()}>Reintentar</button>
                </p>
            )}
            {informes === null && !error && <p className="gp-vacio">Cargando informes…</p>}
            {informes !== null && informes.length === 0 && <p className="gp-vacio">Este contrato aún no tiene informes de supervisión.</p>}
            {informes !== null && informes.length > 0 && (
                <div className="table-content ct-informes">
                    <table>
                        <thead>
                            <tr>
                                <th>Número</th>
                                <th>Periodo</th>
                                <th>Presentado</th>
                                <th>Lo presenta</th>
                                <th>Resumen</th>
                                <th>Archivo</th>
                                {puedeEditar && <th>Acciones</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {informes.map((informe) => (
                                <tr key={informe.id}>
                                    <td data-etiqueta="Número" className={informe.numero ? undefined : 'ct-sin-dato'}>{informe.numero || 'Sin número'}</td>
                                    <td data-etiqueta="Periodo">{textoPeriodo(informe.periodo_desde, informe.periodo_hasta)}</td>
                                    <td data-etiqueta="Presentado">{textoFecha(informe.fecha_presentacion)}</td>
                                    <td data-etiqueta="Lo presenta">{etiquetaPresentadoPor(informe.presentado_por)}</td>
                                    <td data-etiqueta="Resumen"><ResumenInforme resumen={informe.resumen} /></td>
                                    <td data-etiqueta="Archivo">
                                        {informe.ruta_archivo ? (
                                            <a href={urlArchivo(informe.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                                {informe.nombre_archivo || 'Ver archivo'}
                                            </a>
                                        ) : <span className="ct-sin-dato">Sin archivo</span>}
                                    </td>
                                    {puedeEditar && (
                                        <td data-etiqueta="Acciones">
                                            <div className="anexo-actions">
                                                <button
                                                    type="button"
                                                    className="btn-view-anexo"
                                                    onClick={() => setDialogo({ informe })}
                                                    disabled={eliminando !== null}
                                                    title="Editar informe"
                                                    aria-label="Editar informe"
                                                >
                                                    <FontAwesomeIcon icon={faEdit} />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn-delete-anexo"
                                                    onClick={() => eliminar(informe)}
                                                    disabled={eliminando !== null}
                                                    aria-busy={eliminando === informe.id || undefined}
                                                    title="Eliminar informe"
                                                    aria-label="Eliminar informe"
                                                >
                                                    <FontAwesomeIcon icon={faTrash} />
                                                </button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {dialogo && (
                <DialogoInforme
                    contrato={contrato}
                    informe={dialogo.informe}
                    onGuardado={alGuardar}
                    onDesactualizado={alDesactualizado}
                    onCerrar={() => setDialogo(null)}
                />
            )}
        </div>
    );
};

export default InformesSupervision;
```

Crear `resources/js/utils/informesSupervision.js`:

```js
// Lógica de presentación de los informes de supervisión de un contrato (fase 7C): el formulario
// del diálogo, lo que se envía a POST /contratos/{id}/informes y /informes-supervision/{id}, los
// errores locales (los mismos mensajes que InformeSupervisionController e InformesSupervision) y
// los textos de la lista y del aviso `aviso_informe`.
// Funciones puras, probadas en informesSupervision.test.js. Van aparte de contratos.js, que ya
// reúne el formulario del contrato y sus otras pestañas.

import { textoFecha } from './contratacion';

/** Quién presenta el informe: los valores de InformeSupervision::PRESENTADORES (el test lo comprueba). */
export const PRESENTADORES = [
    ['supervisor', 'Supervisor'],
    ['interventoria', 'Interventoría'],
];

export const etiquetaPresentadoPor = (valor) => PRESENTADORES.find(([v]) => v === valor)?.[1] ?? (valor || '—');

/** Los campos del diálogo, con los nombres de la API, en su orden (para el foco del primer error). */
export const CAMPOS_INFORME = ['numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen', 'archivo'];

const MAXIMO_NUMERO = 50;
const MAXIMO_RESUMEN = 5000;
// Como los anexos (ProyectoController::subirAnexo): estas extensiones y hasta 10 MB.
export const EXTENSIONES_ARCHIVO = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];
export const ACEPTA_ARCHIVO = EXTENSIONES_ARCHIVO.map((e) => `.${e}`).join(',');
const MAXIMO_BYTES = 10 * 1024 * 1024;

/** Los mensajes de InformeSupervisionController e InformesSupervision (el test los compara). */
export const MENSAJES_INFORME = {
    sinDesde: 'Escribe el inicio del periodo.',
    sinHasta: 'Escribe el fin del periodo.',
    sinPresentacion: 'Escribe la fecha de presentación.',
    sinPresentadoPor: 'Elige quién presenta el informe.',
    sinResumen: 'Escribe el resumen del informe.',
    resumenLargo: `El resumen admite hasta ${MAXIMO_RESUMEN} caracteres.`,
    numeroLargo: `El número del informe admite hasta ${MAXIMO_NUMERO} caracteres.`,
    periodoInvertido: 'El periodo debe terminar después de empezar.',
    presentacionFutura: 'La fecha de presentación no puede ser posterior a hoy.',
    presentacionAntesDelPeriodo: 'La fecha de presentación no puede ser anterior al inicio del periodo.',
    archivoTipo: 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
    archivoGrande: 'El archivo admite hasta 10 MB.',
};

const vacio = (valor) => valor === null || valor === undefined || String(valor).trim() === '';
const texto = (valor) => (valor === null || valor === undefined ? '' : String(valor));
const recortado = (valor) => texto(valor).trim();
// Las fechas pueden traer la hora: el input date quiere el día.
const comoFecha = (valor) => (vacio(valor) ? '' : String(valor).slice(0, 10));

/**
 * El formulario de un informe nuevo: la fecha de presentación empieza en `hoy` (año-mes-día en la
 * zona de contratación). `archivo` es el File elegido (null: ninguno nuevo) y `quitar_archivo`,
 * si se quita el que ya tiene.
 */
export const informeVacio = (hoy) => ({
    numero: '',
    periodo_desde: '',
    periodo_hasta: '',
    fecha_presentacion: comoFecha(hoy),
    presentado_por: '',
    resumen: '',
    archivo: null,
    quitar_archivo: false,
});

/** El formulario del diálogo: el de un informe de la API para editarlo, o uno vacío sin `informe`. */
export const formularioInforme = (informe, hoy) => {
    if (!informe) return informeVacio(hoy);
    return {
        numero: texto(informe.numero),
        periodo_desde: comoFecha(informe.periodo_desde),
        periodo_hasta: comoFecha(informe.periodo_hasta),
        fecha_presentacion: comoFecha(informe.fecha_presentacion),
        presentado_por: texto(informe.presentado_por),
        resumen: texto(informe.resumen),
        archivo: null,
        quitar_archivo: false,
    };
};

const extension = (nombre) => {
    const partes = String(nombre ?? '').toLowerCase().split('.');
    return partes.length > 1 ? partes.pop() : '';
};

const sinNulos = (errores) => Object.fromEntries(Object.entries(errores).filter(([, mensaje]) => mensaje));

/**
 * Errores del diálogo por campo, con los mensajes del servidor; {} si se puede enviar. `hoy` es el
 * día (año-mes-día) en la zona de contratación. El orden de las reglas de la fecha de presentación
 * es el del servidor: primero la futura, luego la anterior al periodo.
 */
export const erroresInforme = (formulario, hoy) => {
    const desde = comoFecha(formulario?.periodo_desde);
    const hasta = comoFecha(formulario?.periodo_hasta);
    const presentacion = comoFecha(formulario?.fecha_presentacion);
    let errorHasta = null;
    if (!hasta) errorHasta = MENSAJES_INFORME.sinHasta;
    else if (desde && hasta < desde) errorHasta = MENSAJES_INFORME.periodoInvertido;
    let errorPresentacion = null;
    if (!presentacion) errorPresentacion = MENSAJES_INFORME.sinPresentacion;
    else if (presentacion > hoy) errorPresentacion = MENSAJES_INFORME.presentacionFutura;
    else if (desde && presentacion < desde) errorPresentacion = MENSAJES_INFORME.presentacionAntesDelPeriodo;
    const resumen = recortado(formulario?.resumen);
    let errorResumen = null;
    if (!resumen) errorResumen = MENSAJES_INFORME.sinResumen;
    else if (resumen.length > MAXIMO_RESUMEN) errorResumen = MENSAJES_INFORME.resumenLargo;
    const archivo = formulario?.archivo;
    let errorArchivo = null;
    if (archivo) {
        if (!EXTENSIONES_ARCHIVO.includes(extension(archivo.name))) errorArchivo = MENSAJES_INFORME.archivoTipo;
        else if (Number(archivo.size) > MAXIMO_BYTES) errorArchivo = MENSAJES_INFORME.archivoGrande;
    }
    return sinNulos({
        numero: recortado(formulario?.numero).length > MAXIMO_NUMERO ? MENSAJES_INFORME.numeroLargo : null,
        periodo_desde: desde ? null : MENSAJES_INFORME.sinDesde,
        periodo_hasta: errorHasta,
        fecha_presentacion: errorPresentacion,
        presentado_por: PRESENTADORES.some(([v]) => v === formulario?.presentado_por) ? null : MENSAJES_INFORME.sinPresentadoPor,
        resumen: errorResumen,
        archivo: errorArchivo,
    });
};

/**
 * Los campos que se envían, como objeto. Al registrar (sin `informe`): los datos y el archivo si
 * se eligió uno. Al editar: además la versión del informe (`actualizado`, su `updated_at`) y
 * `quitar_archivo` ('1' solo si se quita sin elegir otro: un archivo nuevo ya reemplaza al
 * anterior). El archivo va solo si cambia.
 */
export const camposParaEnviar = (formulario, informe = null) => {
    const campos = {
        numero: recortado(formulario?.numero),
        periodo_desde: comoFecha(formulario?.periodo_desde),
        periodo_hasta: comoFecha(formulario?.periodo_hasta),
        fecha_presentacion: comoFecha(formulario?.fecha_presentacion),
        presentado_por: texto(formulario?.presentado_por),
        resumen: recortado(formulario?.resumen),
    };
    if (formulario?.archivo) campos.archivo = formulario.archivo;
    if (informe) {
        campos.quitar_archivo = formulario?.quitar_archivo && !formulario?.archivo ? '1' : '0';
        campos.actualizado = informe.updated_at ?? '';
    }
    return campos;
};

/** El FormData (multipart) de camposParaEnviar, para POST /contratos/{id}/informes o /informes-supervision/{id}. */
export const datosInforme = (formulario, informe = null) => {
    const datos = new FormData();
    Object.entries(camposParaEnviar(formulario, informe)).forEach(([campo, valor]) => datos.append(campo, valor));
    return datos;
};

const diasTexto = (dias) => `${dias} ${Number(dias) === 1 ? 'día' : 'días'}`;
const conDias = (aviso) => aviso && !vacio(aviso.dias) && Number.isFinite(Number(aviso.dias));

/** El chip de las listas (`aviso_informe` de la API): "Sin informe hace 34 días"; null sin aviso. */
export const textoAvisoInforme = (aviso) => (conDias(aviso) ? `Sin informe hace ${diasTexto(Number(aviso.dias))}` : null);

/**
 * La franja de la información del contrato, según `referencia` (la fecha desde la que cuenta):
 * "Sin informe de supervisión hace 34 días (último: 16/10/2026)" ('informe'), "(desde el acta de
 * inicio, el 05/10/2026)" ('acta_inicio') o "(desde el inicio del contrato, el 05/10/2026)"
 * ('fecha_inicio'). Sin `referencia` (una respuesta anterior), por `ultimo_informe`. null sin aviso.
 */
export const textoFranjaInforme = (aviso) => {
    if (!conDias(aviso)) return null;
    const conDesde = (texto) => `${texto}${vacio(aviso.desde) ? '' : `, el ${textoFecha(aviso.desde)}`}`;
    const referencia = aviso.referencia ?? (vacio(aviso.ultimo_informe) ? 'fecha_inicio' : 'informe');
    let texto;
    if (referencia === 'informe') texto = `último: ${textoFecha(vacio(aviso.ultimo_informe) ? aviso.desde : aviso.ultimo_informe)}`;
    else if (referencia === 'acta_inicio') texto = conDesde('desde el acta de inicio');
    else texto = conDesde('desde el inicio del contrato');
    return `Sin informe de supervisión hace ${diasTexto(Number(aviso.dias))} (${texto})`;
};

/**
 * Editar un informe que otra persona eliminó entretanto responde 404 ("El informe no existe."): el
 * diálogo lo trata como el 409, se cierra, avisa y recarga la lista.
 */
export const esInformeInexistente = (error) => error?.response?.status === 404;

/** La nota junto a la fecha de presentación en el diálogo. */
export const NOTA_FECHA_PRESENTACION = 'El aviso «Sin informe» cuenta desde la fecha de presentación del último informe.';

/** El contrato abierto tras registrar, editar o eliminar un informe: toma el `aviso_informe` de la respuesta (la versión no cambia). */
export const contratoTrasInforme = (abierto, aviso) => ({ ...abierto, aviso_informe: aviso ?? null });

/** "Del 01/10/2026 al 31/10/2026"; una raya si falta alguna fecha. */
export const textoPeriodo = (desde, hasta) => (vacio(desde) || vacio(hasta) ? '—' : `Del ${textoFecha(desde)} al ${textoFecha(hasta)}`);

/**
 * El resumen para la lista: hasta `maximo` caracteres, cortado en la última palabra completa y con
 * "…"; `recortado` dice si se cortó (para ofrecer "ver más").
 */
export const resumenRecortado = (resumen, maximo = 140) => {
    const completo = recortado(resumen);
    if (completo.length <= maximo) return { texto: completo, recortado: false };
    const trozo = completo.slice(0, maximo + 1);
    const corte = trozo.lastIndexOf(' ');
    const base = corte > 0 ? trozo.slice(0, corte) : completo.slice(0, maximo);
    return { texto: `${base.trimEnd()}…`, recortado: true };
};
```

En `resources/css/Contratacion.css`, reemplazar (1 de 1):

```css
@media (max-width: 720px) {
    .ct-suspension { flex-direction: column; align-items: flex-start; }
}
```

por:

```css
@media (max-width: 720px) {
    .ct-suspension { flex-direction: column; align-items: flex-start; }
}

/* ---------- Informes de supervisión del contrato (fase 7C) ---------- */

/* La franja reusa la de la suspensión (ámbar): solo cambia el texto. */
.ct-informes-acciones { display: flex; justify-content: flex-end; margin: 0 0 .9rem; }
.ct-informes-acciones .ct-cierre-nota { text-align: right; }
.ct-informes td[data-etiqueta="Periodo"], .ct-informes td[data-etiqueta="Presentado"] { white-space: nowrap; }
/* El resumen de la fila, recortado, con "Ver más". */
.ct-informe-resumen { display: inline-block; max-width: 28rem; white-space: pre-line; overflow-wrap: anywhere; }
.ct-informe-ver-mas { margin-left: .35rem; padding: 0; font: inherit; font-size: .8rem; color: var(--gp-azul-texto); background: none; border: 0; cursor: pointer; text-decoration: underline; }
/* El archivo actual o el elegido en el diálogo, con su botón. */
.ct-informe-archivo-actual { display: flex; flex-wrap: wrap; gap: .35rem .7rem; align-items: center; font-size: .86rem; color: var(--gp-texto-2); }
.ct-informes .anexo-actions button:disabled { opacity: .5; cursor: not-allowed; }

@media (max-width: 720px) {
    .ct-informes-acciones { justify-content: stretch; }
    .ct-informes-acciones .gp-boton { flex: 1 1 auto; justify-content: center; }
    .ct-informes-acciones .ct-cierre-nota { text-align: left; }
    .ct-informes td[data-etiqueta="Periodo"], .ct-informes td[data-etiqueta="Presentado"] { white-space: normal; }
    .ct-informe-resumen { max-width: none; text-align: right; }
}
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (1 de 3):

```jsx
import { datosGenerales, errorDeFicha, esIdProyecto, filaProceso, resumenFormulacion } from '../utils/fichaProyecto';
import { estadoDesdeFicha, estadoNuevoContratoDeProyecto, filaContrato, puedeEditarContratos, rutaContrato } from '../utils/contratosModulo';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../utils/contratos';
import { RUTA_CONTRATOS } from '../utils/navegacion';
import ChipsAvisosProceso from './ChipsAvisosProceso';
import ProcesosProyecto from './ProcesosProyecto';
```

por:

```jsx
import { datosGenerales, errorDeFicha, esIdProyecto, filaProceso, resumenFormulacion } from '../utils/fichaProyecto';
import { estadoDesdeFicha, estadoNuevoContratoDeProyecto, filaContrato, puedeEditarContratos, rutaContrato } from '../utils/contratosModulo';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../utils/informesSupervision';
import { RUTA_CONTRATOS } from '../utils/navegacion';
import ChipsAvisosProceso from './ChipsAvisosProceso';
import ProcesosProyecto from './ProcesosProyecto';
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (2 de 3):

```jsx
};

const Contratos = ({ proyecto, contratos, edita }) => {
    // Como en la lista del módulo Contratos: con el aviso de datos de cierre que faltan y el de suspensión.
    const filas = contratos.map((c) => ({
        ...filaContrato(c), avisoCierre: textoAvisoCierre(c.aviso_cierre),
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
    }));
    return (
        <Bloque
```

por:

```jsx
};

const Contratos = ({ proyecto, contratos, edita }) => {
    // Como en la lista del módulo Contratos: con el aviso de datos de cierre que faltan, el de
    // suspensión y el de días sin informe de supervisión.
    const filas = contratos.map((c) => ({
        ...filaContrato(c), avisoCierre: textoAvisoCierre(c.aviso_cierre),
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        avisoInforme: textoAvisoInforme(c.aviso_informe), detalleInforme: textoFranjaInforme(c.aviso_informe) ?? undefined,
    }));
    return (
        <Bloque
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (3 de 3):

```jsx
                                        <span className={`ct-estado ct-estado-${f.tono}`} title={f.avisoSuspension ?? undefined}>{f.estado}</span>
                                        {f.avisoCierre && <span className="ct-aviso-cierre ct-estado ct-estado-ambar">{f.avisoCierre}</span>}
                                        {f.chipSuspension && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.avisoSuspension}>{f.chipSuspension}</span>}
                                    </td>
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
```

por:

```jsx
                                        <span className={`ct-estado ct-estado-${f.tono}`} title={f.avisoSuspension ?? undefined}>{f.estado}</span>
                                        {f.avisoCierre && <span className="ct-aviso-cierre ct-estado ct-estado-ambar">{f.avisoCierre}</span>}
                                        {f.chipSuspension && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.avisoSuspension}>{f.chipSuspension}</span>}
                                        {f.avisoInforme && <span className="ct-aviso-cierre ct-estado ct-estado-ambar" title={f.detalleInforme}>{f.avisoInforme}</span>}
                                    </td>
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (1 de 9):

```jsx
    opcionesTipoContrato, primerCampoConError, procesoDelContrato, procesoElegido, sumaPesos, validarContrato, valorVigente, vigentesDistintos,
} from '../../utils/contratos';
import { opcionesProyecto } from '../../utils/contratosModulo';
import { formatoMoneda, limpiarMoneda, monedaEnEdicion, numeroDeMoneda } from '../../utils/moneda';
import { htmlErrores, mensajeApi } from '../../utils/plantillasChecklist';
import {
```

por:

```jsx
    opcionesTipoContrato, primerCampoConError, procesoDelContrato, procesoElegido, sumaPesos, validarContrato, valorVigente, vigentesDistintos,
} from '../../utils/contratos';
import { opcionesProyecto } from '../../utils/contratosModulo';
import { contratoTrasInforme } from '../../utils/informesSupervision';
import { formatoMoneda, limpiarMoneda, monedaEnEdicion, numeroDeMoneda } from '../../utils/moneda';
import { htmlErrores, mensajeApi } from '../../utils/plantillasChecklist';
import {
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (2 de 9):

```jsx
} from '../../utils/secop';
import { BloqueCierre, DialogoCierre } from './CierreContrato';
import { DialogoSuspension, FranjaSuspension } from './SuspensionContrato';
import { BuscarSecop, DiferenciasSecop } from './SecopContrato';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';
```

por:

```jsx
} from '../../utils/secop';
import { BloqueCierre, DialogoCierre } from './CierreContrato';
import { DialogoSuspension, FranjaSuspension } from './SuspensionContrato';
import InformesSupervision, { FranjaInforme, useInformesSupervision } from './InformesSupervision';
import { BuscarSecop, DiferenciasSecop } from './SecopContrato';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (3 de 9):

```jsx
};

/**
 * Un contrato, nuevo o existente: su formulario y las pestañas de anexos, actas, actividades y
 * modificaciones, con el pie de Cancelar y Guardar. Se pinta dentro de un `.contratos-modal`
 * (pone su `.contratos-modal-body` y su `.modal-actions`) y se monta de nuevo para cada contrato.
 *
 * - `proyecto`: el proyecto del contrato nuevo ({id, nombre}) o null; sus procesos llenan el select.
 * - `contrato`: el que se edita (un elemento de GET /listarContratos o de /contratos/{id}/detalle), o null para uno nuevo.
```

por:

```jsx
};

/**
 * Un contrato, nuevo o existente: su formulario y las pestañas de anexos, actas, actividades,
 * modificaciones e informes de supervisión (fase 7C), con el pie de Cancelar y Guardar. Se pinta
 * dentro de un `.contratos-modal` (pone su `.contratos-modal-body` y su `.modal-actions`) y se
 * monta de nuevo para cada contrato.
 *
 * - `proyecto`: el proyecto del contrato nuevo ({id, nombre}) o null; sus procesos llenan el select.
 * - `contrato`: el que se edita (un elemento de GET /listarContratos o de /contratos/{id}/detalle), o null para uno nuevo.
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (4 de 9):

```jsx
 * - `recargar(id)`: vuelve a traer los contratos tras un cambio en las pestañas; resuelve el contrato `id` recargado o null.
 * - `onCambio()` (opcional): tras terminar, liquidar, suspender o reiniciar el contrato (o eliminar
 *   una suspensión), para que quien lo pinta (y quien
 *   pinta a este) recargue lo suyo: el contrato tiene una versión nueva.
 * - `onGuardado(contrato)`: tras guardar (con los avisos ya mostrados); quien lo pinta cierra el editor.
 * - `onCancelar()`: "Cancelar" o "Volver a la lista".
 * - `onOcupado(ocupado)` (opcional): true al empezar a guardar y false al terminar (tras `onGuardado`,
```

por:

```jsx
 * - `recargar(id)`: vuelve a traer los contratos tras un cambio en las pestañas; resuelve el contrato `id` recargado o null.
 * - `onCambio()` (opcional): tras terminar, liquidar, suspender o reiniciar el contrato (o eliminar
 *   una suspensión), para que quien lo pinta (y quien
 *   pinta a este) recargue lo suyo: el contrato tiene una versión nueva. También tras registrar,
 *   editar o eliminar un informe de supervisión: cambia su `aviso_informe` (no su versión).
 * - `onGuardado(contrato)`: tras guardar (con los avisos ya mostrados); quien lo pinta cierra el editor.
 * - `onCancelar()`: "Cancelar" o "Volver a la lista".
 * - `onOcupado(ocupado)` (opcional): true al empezar a guardar y false al terminar (tras `onGuardado`,
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (5 de 9):

```jsx
    // Suspensión y reinicio (fase 7B): el diálogo abierto ('suspender', 'reiniciar' o null).
    const [dialogoSuspension, setDialogoSuspension] = useState(null);
    const idNotaCierre = useId();
    // El formulario del último render, para comparar con SECOP II cuando llega la respuesta.
    const formularioActual = useRef(formContrato);
    formularioActual.current = formContrato;
```

por:

```jsx
    // Suspensión y reinicio (fase 7B): el diálogo abierto ('suspender', 'reiniciar' o null).
    const [dialogoSuspension, setDialogoSuspension] = useState(null);
    const idNotaCierre = useId();
    // Informes de supervisión (fase 7C): su lista (GET /contratos/{id}/informes; null mientras
    // carga) da la cantidad de la pestaña. No cuentan como cambios sin guardar del formulario.
    const { informes, error: errorInformes, cargar: cargarInformes } = useInformesSupervision(editingContrato?.id);
    // El formulario del último render, para comparar con SECOP II cuando llega la respuesta.
    const formularioActual = useRef(formContrato);
    formularioActual.current = formContrato;
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (6 de 9):

```jsx
        ]);
    };

    // ---------- Suspensión y reinicio del contrato (fase 7B) ----------

    // Tras suspender o reiniciar, como tras terminar o liquidar: el contrato abierto toma el estado,
```

por:

```jsx
        ]);
    };

    // ---------- Informes de supervisión (fase 7C) ----------

    // Tras registrar, editar o eliminar un informe: el contrato abierto toma el `aviso_informe` de
    // la respuesta (la versión no cambia: lo escrito en el formulario se sigue pudiendo guardar) y
    // quien lo pinta recarga sus listas, para que el chip "Sin informe hace N días" se actualice.
    const alCambiarInformes = (aviso) => {
        setEditingContrato(prev => contratoTrasInforme(prev, aviso));
        avisarCambio();
        recargarTrasCierre(editingContrato?.id);
    };

    // ---------- Suspensión y reinicio del contrato (fase 7B) ----------

    // Tras suspender o reiniciar, como tras terminar o liquidar: el contrato abierto toma el estado,
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (7 de 9):

```jsx
                            <FontAwesomeIcon icon={faFile} /> Modificaciones ({modificaciones.length})
                        </button>
                    )}
                </div>

                {/* Contenido de la pestaña de información */}
```

por:

```jsx
                            <FontAwesomeIcon icon={faFile} /> Modificaciones ({modificaciones.length})
                        </button>
                    )}
                    {editingContrato && (
                        <button
                            className={`contrato-tab ${contratoActiveTab === 'informes' ? 'active' : ''}`}
                            onClick={() => setContratoActiveTab('informes')}
                        >
                            <FontAwesomeIcon icon={faFileSignature} /> Informes de supervisión{informes ? ` (${informes.length})` : ''}
                        </button>
                    )}
                </div>

                {/* Contenido de la pestaña de información */}
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (8 de 9):

```jsx
                            Completa los datos del contrato. Los campos marcados con * son obligatorios.
                        </p>
                        {editingContrato && <FranjaSuspension aviso={editingContrato.aviso_suspension} />}
                        {(puedeEditar || referenciaContratoSecop.id) && (
                            <section className="ct-secop" aria-labelledby="secop-titulo">
                                <div className="ct-secop-cabecera">
```

por:

```jsx
                            Completa los datos del contrato. Los campos marcados con * son obligatorios.
                        </p>
                        {editingContrato && <FranjaSuspension aviso={editingContrato.aviso_suspension} />}
                        {editingContrato && <FranjaInforme aviso={editingContrato.aviso_informe} />}
                        {(puedeEditar || referenciaContratoSecop.id) && (
                            <section className="ct-secop" aria-labelledby="secop-titulo">
                                <div className="ct-secop-cabecera">
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (9 de 9):

```jsx
                        </div>
                    </div>
                )}
            </div>

            {dialogoSecop?.tipo === 'buscar' && (
```

por:

```jsx
                        </div>
                    </div>
                )}

                {/* Contenido de la pestaña de informes de supervisión (fase 7C) */}
                {contratoActiveTab === 'informes' && editingContrato && (
                    <InformesSupervision
                        contrato={editingContrato}
                        informes={informes}
                        error={errorInformes}
                        puedeEditar={puedeEditar}
                        onRecargar={cargarInformes}
                        onAviso={alCambiarInformes}
                    />
                )}
            </div>

            {dialogoSecop?.tipo === 'buscar' && (
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (1 de 3):

```jsx
} from '../../utils/contratosModulo';
import { avisoProcesoContrato } from '../../utils/avisosContratacion';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { RUTA_CONTRATOS } from '../../utils/navegacion';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { mensajeSecop } from '../../utils/secop';
```

por:

```jsx
} from '../../utils/contratosModulo';
import { avisoProcesoContrato } from '../../utils/avisosContratacion';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { RUTA_CONTRATOS } from '../../utils/navegacion';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { mensajeSecop } from '../../utils/secop';
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (2 de 3):

```jsx
        ...filaContrato(c), avisoProceso: c.aviso_proceso, avisoCierre: textoAvisoCierre(c.aviso_cierre),
        // Fase 7B: desde cuándo está suspendido (como título) y el chip si su reinicio previsto venció.
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
    })), [contratos]);
    // Al abrir un contrato se lleva la lista con sus filtros, para volver a ella.
    const estadoNavegacion = { lista: search };
```

por:

```jsx
        ...filaContrato(c), avisoProceso: c.aviso_proceso, avisoCierre: textoAvisoCierre(c.aviso_cierre),
        // Fase 7B: desde cuándo está suspendido (como título) y el chip si su reinicio previsto venció.
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        // Fase 7C: "Sin informe hace N días" (con el detalle como título).
        avisoInforme: textoAvisoInforme(c.aviso_informe), detalleInforme: textoFranjaInforme(c.aviso_informe) ?? undefined,
    })), [contratos]);
    // Al abrir un contrato se lleva la lista con sus filtros, para volver a ella.
    const estadoNavegacion = { lista: search };
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (3 de 3):

```jsx
                                        <span className={`ct-estado ct-estado-${f.tono}`} title={f.avisoSuspension ?? undefined}>{f.estado}</span>
                                        {f.avisoCierre && <span className="ct-aviso-cierre ct-estado ct-estado-ambar">{f.avisoCierre}</span>}
                                        {f.chipSuspension && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.avisoSuspension}>{f.chipSuspension}</span>}
                                    </td>
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
```

por:

```jsx
                                        <span className={`ct-estado ct-estado-${f.tono}`} title={f.avisoSuspension ?? undefined}>{f.estado}</span>
                                        {f.avisoCierre && <span className="ct-aviso-cierre ct-estado ct-estado-ambar">{f.avisoCierre}</span>}
                                        {f.chipSuspension && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.avisoSuspension}>{f.chipSuspension}</span>}
                                        {f.avisoInforme && <span className="ct-aviso-cierre ct-estado ct-estado-ambar" title={f.detalleInforme}>{f.avisoInforme}</span>}
                                    </td>
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
```

En `resources/js/components/contratos/ContratosProyecto.jsx`, reemplazar (1 de 3):

```jsx
import axios from '../../axios';
import { avisarError } from '../../utils/avisosPlantillas';
import { chipAvisoSuspension, etiquetaEstadoContrato, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { formatoMoneda } from '../../utils/moneda';
import ContratoEditor, { pedirProcesosProyecto, pedirTiposContrato } from './ContratoEditor';
import '../../../css/Parametros.css';
```

por:

```jsx
import axios from '../../axios';
import { avisarError } from '../../utils/avisosPlantillas';
import { chipAvisoSuspension, etiquetaEstadoContrato, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { formatoMoneda } from '../../utils/moneda';
import ContratoEditor, { pedirProcesosProyecto, pedirTiposContrato } from './ContratoEditor';
import '../../../css/Parametros.css';
```

En `resources/js/components/contratos/ContratosProyecto.jsx`, reemplazar (2 de 3):

```jsx
        setEditor(null);
    };

    // Eliminar contrato. El servidor lo rechaza si tiene actas, actividades o modificaciones, y
    // explica por qué: en ese caso se anula.
    const handleDeleteContrato = async (contrato) => {
        const { isConfirmed } = await Swal.fire({
```

por:

```jsx
        setEditor(null);
    };

    // Eliminar contrato. El servidor lo rechaza si tiene actas, actividades, modificaciones o informes, y
    // explica por qué: en ese caso se anula.
    const handleDeleteContrato = async (contrato) => {
        const { isConfirmed } = await Swal.fire({
```

En `resources/js/components/contratos/ContratosProyecto.jsx`, reemplazar (3 de 3):

```jsx
                                                                    {chipAvisoSuspension(contrato.aviso_suspension)}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td>
                                                            <span className="anexos-count">
```

por:

```jsx
                                                                    {chipAvisoSuspension(contrato.aviso_suspension)}
                                                                </span>
                                                            )}
                                                            {textoAvisoInforme(contrato.aviso_informe) && (
                                                                <span className="ct-aviso-cierre ct-estado ct-estado-ambar" title={textoFranjaInforme(contrato.aviso_informe)}>
                                                                    {textoAvisoInforme(contrato.aviso_informe)}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td>
                                                            <span className="anexos-count">
```

- [ ] **Paso 4: Comprobar que pasan**

Run: `npx vitest run resources/js/utils/informesSupervision.test.js`
Expected: pasan todas.

Run: `php artisan test`
Expected: 1455 passed.

Run: `npm test`
Expected: 997 passed.

- [ ] **Paso 5: Commit**

```bash
git add resources/js/components/contratos/InformesSupervision.jsx resources/js/utils/informesSupervision.js resources/js/utils/informesSupervision.test.js resources/css/Contratacion.css resources/js/components/FichaProyecto.jsx resources/js/components/contratos/ContratoEditor.jsx resources/js/components/contratos/ContratosModulo.jsx resources/js/components/contratos/ContratosProyecto.jsx
git commit -m "feat: supervision reports tab in the contract editor"
```

---

### Tarea 4: Compilar para producción

- [ ] **Paso 1: Compilar**

Run: `npm run production`
Expected: `Compiled Successfully`, sin errores.

Justo antes de comitear, comprobar que `public/js/app.js` es el de producción: minificado y sin comentarios `/***/` al inicio. Si `npm run watch` lo reescribió, compilar otra vez.

- [ ] **Paso 2: Commit**

```bash
git add public/js/app.js public/js/app.js.map public/mix-manifest.json
git commit -m "build: production bundle for procurement phase 7C"
```

Los archivos que no cambiaron se omiten. `public/css/app.css` no se comitea si no cambió.

---

### Tarea 5: Verificación en la copia descartable

Usa la copia y las fotos de la tarea 1. Nunca `gest_pro`.

- [ ] **Paso 1: Migrar, revertir y volver a migrar, comparando**

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate --force
```

Expected: se aplica `2026_11_19_100025_create_informes_supervision_table`.

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c13_despues_$f.json" gestpro_verif_tmp && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c13_antes_$f.json" "$TMP_DIR/c13_despues_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces. El comparador admite claves nuevas; un valor distinto o algo que falta, no.

```bash
/c/xampp/mysql/bin/mysql -u root gestpro_verif_tmp -e "SELECT COUNT(*) FROM informes_supervision;"
```

Expected: `0`.

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate:rollback --step=1 --force
```

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c13_rb_$f.json" gestpro_verif_tmp --solo-tablas && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c13_tablas_antes_$f.json" "$TMP_DIR/c13_rb_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces.

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate --force
```

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c13_re_$f.json" gestpro_verif_tmp && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c13_antes_$f.json" "$TMP_DIR/c13_re_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces.

- [ ] **Paso 2: Probar en el navegador sobre la copia**

Compilar en desarrollo (`npx mix`) si `public/` no tiene el código de esta fase. Arrancar el servidor desde `public/`, en un puerto libre (`netstat -ano | grep 8796`):

```bash
cd public && DB_DATABASE=gestpro_verif_tmp php -S 127.0.0.1:8796 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

Crear un Administrador de prueba y un usuario Consulta de prueba, solo en la copia. Nunca usar sesiones de usuarios reales de `gest_pro`:

```bash
DB_DATABASE=gestpro_verif_tmp php artisan tinker --execute="App\Models\User::factory()->create(['email' => 'verif@gestpro.test', 'rol' => App\Enums\Rol::Administrador]); App\Models\User::factory()->create(['email' => 'consulta@gestpro.test', 'rol' => App\Enums\Rol::Consulta]);"
```

Crear un PDF de prueba en `$TMP_DIR` (por ejemplo, `printf '%%PDF-1.4\n%%EOF\n' > "$TMP_DIR/informe_prueba.pdf"`) y una copia con otro nombre (`informe_prueba2.pdf`). Entrar por `http://127.0.0.1:8796/GestPro/` como el Administrador de prueba, borrando `localStorage` si hay una sesión anterior. Todo lo que sigue se hace **solo en la copia**.

Comprobar:

1. **Aviso en las listas:** en `/contratos`, en la lista de contratos del proyecto en Parámetros y en la ficha `/proyectos/1`, los contratos en ejecución muestran el chip "Sin informe hace N días" (sus fechas de inicio son de marzo o enero de 2026). El contrato liquidado 00028 no lo muestra.
2. **En `C-TEST-001` (id 6):**
   - la información muestra la franja del aviso, contando desde el inicio del contrato;
   - la pestaña "Informes de supervisión (0)" muestra la lista vacía y "Agregar informe".
3. **Agregar un informe:**
   - con fecha de presentación futura, o con el fin del periodo antes del inicio, el diálogo muestra el error bajo el campo y no guarda;
   - con periodo del 01/10/2026 al 31/10/2026, presentación de hoy, presentado por "Supervisor", un resumen y el PDF de prueba, guarda;
   - la pestaña pasa a "(1)", el enlace abre el archivo, la franja y el chip desaparecen, y `public/informes_supervision` tiene el archivo.
4. **Editar el informe:** cambiar el resumen y reemplazar el archivo por `informe_prueba2.pdf`. El archivo anterior desaparece de `public/informes_supervision`.
5. **409:** con el diálogo de edición abierto, editar el mismo informe por API con su `updated_at`. Al guardar en la pantalla, avisa que otra persona lo cambió y se conserva el cambio de la API.
6. **Eliminar el informe:** pide confirmación, borra el archivo del disco y el aviso vuelve.
7. **El usuario Consulta de prueba** ve la pestaña y la lista sin botones de agregar, editar ni eliminar. `POST /contratos/6/informes` con su token responde 403.
8. **Las cifras no cambian:**

```bash
/c/xampp/mysql/bin/mysql -u root gestpro_verif_tmp -e "SELECT id, estado, valor, fecha_fin, avance_fisico, avance_financiero FROM contratos WHERE id = 6; SELECT evento FROM checklist_historial WHERE entidad_tipo='contrato' AND entidad_id = 6 ORDER BY id;"
```

Expected:
- estado, valor, fecha fin y avances como en la foto de antes;
- el historial tiene `informe_registrado`, `informe_editado` e `informe_eliminado`.

En la consola del navegador no hay errores nuevos. Los únicos esperados son los 401 de una sesión vieja, los 422 y 409 provocados y el 403 del usuario Consulta.

- [ ] **Paso 3: Comprobar que revertir se detiene con informes**

Registrar por API un informe sin archivo en un contrato de la copia. Con ese informe todavía ahí:

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate:rollback --step=1 --force
```

Expected: se detiene con "No se puede revertir: hay informes de supervisión registrados, que se perderían. Restaure un respaldo." y la tabla sigue ahí.

Borrar los archivos de prueba que queden en `public/informes_supervision`; la carpeta no se comitea.

- [ ] **Paso 4: Limpiar**

Detener el servidor, eliminar la copia y devolver `public/` a lo comiteado si se compiló en desarrollo:

```bash
/c/xampp/mysql/bin/mysql -u root -e "DROP DATABASE gestpro_verif_tmp;"
```

- [ ] **Paso 5: Ejecutar las suites una última vez**

Run: `php artisan test`
Expected: pasan todas, 1455.

Run: `npm test`
Expected: pasan todas, 997.

---

### Tarea 6: Informar y pedir validación

- [ ] **Paso 1: Actualizar el estado de la propuesta**

En `docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md`, reemplazar:

```markdown
La fase 7B (suspensión y reinicio del contrato, migración 25) está validada y aplicada en `gest_pro` (2026-11-19).
```

por:

```markdown
La fase 7B (suspensión y reinicio del contrato, migración 25) está validada y aplicada en `gest_pro` (2026-11-19). La fase 7C (informes de supervisión, migración 26) está implementada y verificada en copia, pendiente de validar y aplicar en `gest_pro`.
```

```bash
git add docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md
git commit -m "docs: mark procurement phase 7C as implemented"
```

- [ ] **Paso 2: Informar**

Informar:
- los totales de pruebas;
- las comparaciones (migrar, revertir y volver a migrar) y que revertir se detiene con informes;
- lo revisado en el navegador.

Pedir **dos** decisiones por separado:
1. si valida la fase 7C;
2. si autoriza aplicar la migración 26 en `gest_pro`.

Recordar que la tabla nace vacía y ninguna cifra cambia, pero los 6 contratos en ejecución de `gest_pro` mostrarán desde el primer día "Sin informe hace N días": ninguno tiene informes y empezaron hace más de 30 días.

---

### Tarea 7: Aplicar en `gest_pro` (solo con autorización)

No ejecutar esta tarea sin un sí explícito del usuario a este paso. Si la comparación muestra diferencias, restaurar el respaldo: no usar `migrate:rollback`.

- [ ] **Paso 1: Respaldar**

```bash
/c/xampp/mysql/bin/mysqldump -u root gest_pro > "$TMP_DIR/gest_pro_antes_contratacion_fase7c.sql"
```

Expected: el archivo existe y termina en `-- Dump completed`.

- [ ] **Paso 2: Tomar las fotos antes de migrar (solo tablas)**

```bash
for f in 2 3; do php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c13_real_antes_$f.json" gest_pro --solo-tablas; done
```

- [ ] **Paso 3: Migrar hacia adelante**

Run: `php artisan migrate --force`
Expected: se aplica `2026_11_19_100025_create_informes_supervision_table`.

- [ ] **Paso 4: Comparar**

```bash
for f in 2 3; do php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c13_real_despues_$f.json" gest_pro && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c13_real_antes_$f.json" "$TMP_DIR/c13_real_despues_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces.

- [ ] **Paso 5: Informar**

Dar el resultado y la ruta completa del respaldo, y avisar que está en una carpeta temporal.

---

## Criterio de la fase

La fase está lista cuando:

- cada contrato tiene la pestaña "Informes de supervisión", donde se registran, editan y eliminan informes con número, periodo, fecha de presentación, quién lo presenta, resumen y archivo opcional, por API y en pantalla;
- los archivos quedan en `public/informes_supervision` y se borran al reemplazarlos, quitarlos o eliminar el informe;
- un contrato en ejecución sin informe en los últimos 30 días (configurable) muestra "Sin informe hace N días" en el contrato, el módulo Contratos, la lista de Parámetros y la ficha del proyecto;
- cada informe registrado, editado y eliminado queda en el historial del contrato;
- un contrato con informes no se elimina: se anula;
- el estado, el valor, la fecha fin y los avances del contrato no cambian;
- la viabilización no cambia: mismas respuestas, mismas cifras, y sus pruebas y la paridad del evaluador pasan;
- ningún dato cambia al migrar ni al revertir, y revertir se detiene si hay informes.
