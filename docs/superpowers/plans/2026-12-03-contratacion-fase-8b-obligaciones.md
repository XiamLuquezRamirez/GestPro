# Contratación, fase 8B: obligaciones del contrato. Plan de implementación

> **Para quien ejecute:** SUB-SKILL REQUERIDA: usar `subagent-driven-development` (recomendada) o `executing-plans` para seguir este plan tarea por tarea. Los pasos usan casillas (`- [ ]`).

**Objetivo:** que cada contrato tenga una pestaña **"Obligaciones"** para registrar las obligaciones generales y específicas del contratista. Cada obligación lleva descripción, fecha límite opcional, estado (pendiente, cumplida o no aplica), fecha de cumplimiento, observación y evidencia opcional. Un contrato con obligaciones pendientes vencidas muestra **"N obligaciones vencidas"** en su información y en las listas. Las obligaciones **no tienen peso**: no cambian el avance físico, las actividades ni ninguna otra cifra del contrato. Con esta fase se cierra la decisión abierta 5 de la propuesta (pagos y obligaciones).

**Arquitectura:**
- **Migración 28:** `2026_12_03_100027_create_obligaciones_contrato_table` crea la tabla `obligaciones_contrato`. Lleva guardas por paso y su `down()` se detiene si hay obligaciones. Columnas:
  - `contrato_id`, que se borra en cascada con el contrato;
  - `tipo` (`general` o `especifica`), `descripcion`, `fecha_limite`;
  - `estado` (`pendiente`, `cumplida` o `no_aplica`), `fecha_cumplimiento`, `observacion`;
  - la evidencia en archivo, `usuario_creo_id` y las marcas de tiempo;
  - índices por contrato y estado, y por contrato y fecha límite.
- **Modelo:** `ObligacionContrato` y `Contrato::obligaciones()`.
- **API:** el servicio `App\Services\Contratacion\ObligacionesContrato` y `ObligacionContratoController`:
  - `GET /contratos/{contrato}/obligaciones`: la lista, su resumen y el aviso del contrato;
  - `POST /contratos/{contrato}/obligaciones`: crear (multipart);
  - `POST /obligaciones-contrato/{obligacion}`: editar, con control de versión;
  - `DELETE /obligaciones-contrato/{obligacion}`;
  - la escritura exige `can:editar-datos`;
  - el historial del contrato registra `obligacion_registrada`, `obligacion_editada` y `obligacion_eliminada`;
  - la evidencia va a `public/obligaciones_contratos`, ignorada por git, con `ArchivosEnCarpeta`.
- **Aviso:** `aviso_obligaciones` (`{vencidas, proxima_vencida}` o null) y `obligaciones_pendientes` llegan en `presentar()`, la búsqueda, el detalle, `listarContratos` y GET /proyectos, con una consulta por listado. Un contrato con obligaciones no se elimina: se anula.
- **Pantallas:**
  - la pestaña "Obligaciones (N)" (`ObligacionesContrato.jsx`) con lista, filtros, "Marcar cumplida" y diálogo;
  - la franja en la información del contrato;
  - el chip en el módulo Contratos, la lista de Parámetros y la ficha del proyecto;
  - las franjas del contrato abierto se actualizan al terminar, liquidar, suspender o reiniciar;
  - las utilidades puras van en `utils/obligacionesContrato.js`, con pruebas Vitest.

**Tecnologías:** Laravel 12, PHP 8.2, MariaDB 10.4, React 18 con Laravel Mix y react-router, PHPUnit sobre SQLite en memoria, Vitest.

**Fuente:**
- La propuesta `docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md`, aprobada:
  - sección 3: "Obligaciones: tabla propia sin peso", porque mezclarlas con las actividades falsearía el avance;
  - decisión abierta 5, confirmada el 2026-12-03;
  - reglas R13 y R15.
- Las fases 7C y 8A, aplicadas, cuyos patrones sigue.
- Decisiones del usuario (2026-12-03), abajo.

**Estado de partida:** rama `feature/contratacion`, igual a `main` (`7a1effb`). La fase 8A está validada y aplicada en `gest_pro`. Pasan 1509 pruebas PHP y 1049 JS.

**Datos reales comprobados en `gest_pro`:** 7 contratos (6 en ejecución y 1 liquidado), sin obligaciones. La tabla nace vacía y ninguna cifra cambia.

---

## Reglas de ejecución

- **Nada de esto se aplica a `gest_pro` sin autorización del usuario.** Allí nunca se usa `migrate:rollback`: si hay que volver atrás, se restaura el respaldo. La tarea 7 aplica la migración 28, y solo con un sí explícito.
- **La viabilización no cambia ni una respuesta ni una cifra.** Las pruebas existentes de `tests/Feature/Viabilizacion/**`, los fixtures de paridad (`tests/Fixtures/paridad_*`) y `ExpedientesContratacionAisladosTest` no se modifican y deben pasar.
- **Pruebas existentes que cambian:**
  - **PHP:** `ContratosApiTest` gana claves nuevas y el texto de "no se elimina"; `ContratosBusquedaApiTest` gana claves nuevas; `InformesSupervisionApiTest` y `PagosContratoApiTest` cambian el texto de "no se elimina".
  - **JS:** `contratos.test.js` agrega a `contratoTrasCierre` y `contratoTrasSuspension` los avisos del contrato presentado.
- Commits autorizados solo en `feature/contratacion`. Sin push. Mensajes en inglés, terminados con la línea `Co-Authored-By` del modelo que comitea.
- Nomenclatura en español sin tildes para tablas, columnas, clases y métodos nuevos. Los textos para el usuario van en español con tuteo. Las migraciones, que son herramientas del operador, conservan el registro de usted.
- **"Hoy" en la zona `config('contratacion.zona')` (`America/Bogota`).** Una obligación que vence hoy todavía no está vencida.
- Pruebas: `php artisan test` sin definir `DB_DATABASE`, para que use SQLite en memoria, y `npm test`. Las pruebas de archivos usan una carpeta pública temporal. Si Vitest crea `resources/js/node_modules`, se borra.
- **Aplicar los bloques exactos.** Cada reemplazo aparece una sola vez en su archivo. Si no lo encuentras tal cual, detente y avisa. Se recomienda aplicarlos con un script que los lea del plan y exija una coincidencia por reemplazo.
- **No usar `git stash`, `git clean` ni `git checkout -- .`:** el usuario tiene stashes y cambios propios.
- El usuario suele tener `npm run watch` corriendo, que reescribe `public/`. Solo la tarea 4 comitea `public/`, después de `npm run production`. Nunca se comitea `public/obligaciones_contratos`.
- No tocar ni comitear `public/images/marca-completa.png` ni `public/images/marca-completa1.png`: son cambios del usuario.
- `.env` está versionado: nunca se agrega a un commit. Comitear siempre con rutas explícitas.
- `$TMP_DIR` es el directorio temporal de la sesión, fuera del repositorio. Hay que definirlo en cada comando, porque el estado de la terminal no se conserva.
- **MariaDB no hace transaccional el DDL.** Por eso la migración 28 lleva guardas por paso y se puede reintentar.
- **El prefijo de la API (`/GestPro`) es también la base del SPA.** `GET /contratos/{contrato}/obligaciones` no coincide con ninguna ruta del SPA. Las demás rutas son POST o DELETE.

## Decisiones de este plan

**Decisiones del usuario (2026-12-03)**
1. **La 8B son las obligaciones del contrato**, después de los pagos (8A).
2. **Con fecha y aviso:** cada obligación lleva descripción, tipo (general o específica), fecha límite opcional, estado (pendiente, cumplida o no aplica) y evidencia opcional. Las vencidas se avisan en el contrato y en las listas.

**Reglas**
- **Vencida:** obligación `pendiente` con `fecha_limite` anterior a hoy, en un contrato que no está `anulado` ni `liquidado`. Lo mismo vale para el campo `vencida`, para `resumen.vencidas`, para el aviso, para la pestaña y para los chips.
- **Validación (422, con tuteo):**
  - tipo y estado deben estar en la lista;
  - la obligación es obligatoria, de hasta 5000 caracteres ("Escribe la obligación.");
  - `cumplida` exige una fecha de cumplimiento que no sea posterior a hoy ("Escribe cuándo se cumplió.", "La fecha de cumplimiento no puede ser posterior a hoy."); con otro estado, esa fecha se borra;
  - `no_aplica` exige observación ("Explica por qué no aplica.");
  - la observación admite hasta 2000 caracteres;
  - el archivo sigue la lista blanca de 7C y 8A.
- **Contrato anulado:** no recibe obligaciones nuevas. Las que ya tiene se pueden editar y eliminar.
- **Editar:**
  - la edición es parcial: lo que no llega no cambia, y las reglas se comprueban sobre lo que quedaría guardado;
  - exige `actualizado`; si otra persona la cambió, 409 "Otra persona cambió esta obligación mientras la editabas…";
  - sin cambios, no guarda nada.
- **404:** "La obligación no existe." (también si se borró en paralelo) y "El contrato no existe." al crear en un contrato que se eliminó en paralelo.
- **El contrato no se toca:** una obligación no cambia su `updated_at`, ni su avance ni sus actividades.
- **Eliminar el contrato:** si tiene obligaciones, responde "Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.".
- **Orden de la lista:** primero las pendientes, por fecha límite (las que no tienen fecha, al final); después las cerradas, de la más reciente a la más antigua.

**Pantallas**
- **Pestaña "Obligaciones (N)":**
  - lleva un indicador "N vencidas" y un nombre accesible completo; mientras carga, muestra las pendientes;
  - filtros Todas, Pendientes, Vencidas, Cumplidas y No aplica;
  - la tabla muestra la obligación, el tipo, la fecha ("Venció el …", "Vence hoy", "Vence el …", "Cumplida el …"), el estado y la evidencia;
  - "Marcar cumplida" en las pendientes, y editar y eliminar, solo para quien puede editar;
  - la nota "Las obligaciones no tienen peso: no cambian el avance físico, que se mide con las actividades.".
- **Diálogo:**
  - campos: tipo, fecha límite, obligación y estado; la fecha de cumplimiento aparece solo con cumplida; la observación se vuelve obligatoria con no aplica; evidencia que se puede quitar o reemplazar;
  - los errores aparecen bajo cada campo;
  - un 409 o un 404 recargan la lista y actualizan el aviso;
  - un cerrojo evita el doble envío;
  - si lo guardado no pasa el filtro activo, el filtro vuelve a "Todas".
- **Franja en la información:** "2 obligaciones vencidas: la más antigua venció el …" o "1 obligación vencida: venció el …", con la ayuda en singular o plural.
- **Chip:** "N obligaciones vencidas" en el módulo Contratos, la lista de Parámetros y la ficha del proyecto.

## Fuera de esta etapa

- Cargar obligaciones en bloque (pegar una lista): se registran una por una.
- Plantillas de obligaciones por tipo de contrato.

## Lo que ya se ensayó

El plan se ensayó completo en un clon descartable fuera del repositorio, y este documento se generó con el código de ese ensayo. Un script comprobó que aplicar sus bloques sobre la rama reproduce el ensayo exactamente.

- **Pruebas:** con el código de las tareas 2 y 3 pasan 1555 pruebas PHP y 1090 JS. Cada tarea pasa también sus suites completas.
  - **Pruebas existentes que cambiaron:**
    - `ContratosApiTest`: claves nuevas y el texto de "no se elimina".
    - `ContratosBusquedaApiTest`: claves nuevas.
    - `InformesSupervisionApiTest` y `PagosContratoApiTest`: el texto de "no se elimina".
    - `contratos.test.js`: `contratoTrasCierre` y `contratoTrasSuspension` también toman los avisos de informe y de obligaciones.
  - No cambió ninguna prueba de viabilización ni ningún fixture de paridad.
- **Migración en una copia de `gest_pro` con los datos reales:** migrar, revertir y volver a migrar dio `SIN DIFERENCIAS` en las seis comparaciones, y la tabla nació vacía.
- **En el navegador, sobre esa copia,** con un Administrador y un usuario Consulta de prueba creados solo en la copia, el 2026-12-03, en C-TEST-001:
  - **Estado inicial:** la pestaña "Obligaciones (0)" decía "Este contrato aún no tiene obligaciones registradas." y mostraba la nota de que no tienen peso.
  - **Dos obligaciones nuevas:**
    - una general con fecha límite 20/11/2026: "Obligación agregada", y en la lista quedó "Venció el 20/11/2026" con el estado "Vencida";
    - una específica con fecha 31/01/2027 y un PDF de evidencia: "Vence el 31/01/2027", estado "Pendiente".
  - **Avisos:**
    - la pestaña dijo "Obligaciones (2)" con "1 vencida";
    - la franja decía "1 obligación vencida: venció el 20/11/2026";
    - en `/contratos` y en la ficha `/proyectos/1` apareció el chip "1 obligación vencida".
  - **Validaciones:**
    - "No aplica" sin observación mostró "Explica por qué no aplica.";
    - "Marcar cumplida" con fecha futura mostró "La fecha de cumplimiento no puede ser posterior a hoy.";
    - con la fecha de hoy salió "Obligación cumplida" y el indicador de vencidas desapareció.
  - **Conflicto (409):** con el diálogo abierto, otra persona editó por API. La pantalla dijo "No se guardó la obligación" y se conservó el cambio ajeno.
  - **Eliminar:**
    - eliminar el contrato respondió 422 "…informes, pagos u obligaciones: anúlalo en vez de eliminarlo.";
    - eliminar las dos obligaciones pidió confirmación, mencionó la evidencia y dejó la carpeta vacía.
  - **Consulta:** vio "Obligaciones (1)" con "1 vencida" y la fila, sin botones. Crear por API le respondió 403.
  - **Base:** estado, valor, fecha fin, avances y actividades sin cambios. El historial registró `obligacion_registrada`, `obligacion_editada` y `obligacion_eliminada`.
- **Las correcciones de la revisión** (abajo) se comprobaron con pruebas automáticas. La verificación en el navegador se hizo antes de ellas: la tarea 5 de este plan la repite con el código final.
- **Una revisión independiente** encontró 2 hallazgos medios y 6 bajos, sin altos. Todos quedaron corregidos en las tareas correspondientes.
  - **Medios:**
    - **Aviso tras cerrar el contrato:** la franja de vencidas seguía en el contrato abierto después de liquidarlo. Ahora terminar, liquidar, suspender y reiniciar actualizan los avisos de informes y obligaciones del contrato abierto.
    - **Contratos anulados o liquidados:** la pestaña marcaba obligaciones vencidas aunque el contrato no avisaba. Ahora, en esos contratos, ninguna obligación cuenta como vencida, ni en el servidor ni en pantalla.
  - **Bajos:**
    - tras un 409, un 404 o un error al eliminar, el aviso del contrato se actualiza con lo que trae la lista;
    - un contrato eliminado en paralelo responde 404 en español al crear una obligación;
    - el nombre accesible de la pestaña y los botones de cada fila dicen de qué obligación se trata;
    - mientras la lista carga, la pestaña muestra las pendientes;
    - el filtro vuelve a "Todas" si lo guardado no pasa el filtro activo;
    - la franja va en singular cuando hay una sola vencida.

---

### Tarea 1: Punto de partida y fotos con el código actual

Las fotos se toman **antes de cambiar código**. La copia `gestpro_verif_tmp` se conserva hasta la tarea 5.

- [ ] **Paso 1: Comprobar la rama, el estado y las pruebas**

Run: `git branch --show-current`
Expected: `feature/contratacion`

Run: `git status --short`
Expected: como mucho, `public/` (si corre `npm run watch`) y las dos imágenes del usuario.

Run: `php artisan test`
Expected: pasan todas, 1509. Si alguna falla, detenerse y avisar.

Run: `npm test`
Expected: pasan todas, 1049.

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
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c15_antes_$f.json" gestpro_verif_tmp; DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c15_tablas_antes_$f.json" gestpro_verif_tmp --solo-tablas; done
```

Expected: `Expedientes: 14, filas: 331, plantillas: 5, requisitos: 241` y `Contratos: 7, procesos: 3, actas: 2, expedientes: 14`, con las cifras actuales de `gest_pro`.

---

### Tarea 2: API de obligaciones del contrato (migración 28)

La migración 28 con la tabla `obligaciones_contrato`, el modelo `ObligacionContrato` y su relación; el servicio `ObligacionesContrato` y `ObligacionContratoController` con la lista y su resumen, crear, editar (con versión, evidencia nueva o `quitar_archivo`) y eliminar, con las reglas de estado (cumplida con fecha, no aplica con observación) y el historial; la evidencia en `public/obligaciones_contratos` con `ArchivosEnCarpeta`; `aviso_obligaciones` (vencidas) y `obligaciones_pendientes` en los listados, en lote; un contrato con obligaciones se anula en vez de eliminarse. Sin peso: el avance físico y el contrato no cambian.

**Files:**
- Create: `app/Http/Controllers/ObligacionContratoController.php`
- Create: `app/Models/ObligacionContrato.php`
- Create: `app/Services/Contratacion/ObligacionesContrato.php`
- Create: `database/migrations/2026_12_03_100027_create_obligaciones_contrato_table.php`
- Test (create): `tests/Feature/Contratacion/ObligacionesContratoApiTest.php`
- Modify: `.gitignore`
- Modify: `app/Http/Controllers/ProyectoController.php`
- Modify: `app/Models/Contrato.php`
- Modify: `app/Services/Contratacion/ContratosService.php`
- Modify: `routes/contratacion.php`
- Test: `tests/Feature/Contratacion/ContratosApiTest.php`
- Test: `tests/Feature/Contratacion/ContratosBusquedaApiTest.php`
- Test: `tests/Feature/Contratacion/InformesSupervisionApiTest.php`
- Test: `tests/Feature/Contratacion/PagosContratoApiTest.php`

- [ ] **Paso 1: Escribir las pruebas que fallan**

Crear `tests/Feature/Contratacion/ObligacionesContratoApiTest.php`:

```php
<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\Contrato;
use App\Models\ObligacionContrato;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Contratacion\ObligacionesContrato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 8B: obligaciones del contrato (GET/POST /contratos/{id}/obligaciones,
 * POST/DELETE /obligaciones-contrato/{id}), su archivo de evidencia en
 * public/obligaciones_contratos, el historial, el aviso `aviso_obligaciones` y
 * `obligaciones_pendientes` en los listados, y la migración 28. Hoy es el 3 de diciembre de 2026
 * (en Bogotá) salvo que la prueba diga otra cosa. La carpeta pública es una temporal: nada queda
 * en public/.
 */
class ObligacionesContratoApiTest extends TestCase
{
    use RefreshDatabase;

    private const HOY = '2026-12-03';

    private const CARPETA = 'obligaciones_contratos';

    private Proyecto $proyecto;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(self::HOY . ' 10:00:00');
        $this->proyecto = Proyecto::create(['nombre' => 'Acueducto veredal']);
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-obligaciones-' . uniqid();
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
            'tipo' => 'general',
            'descripcion' => 'Afiliar al personal a la seguridad social.',
            'fecha_limite' => '2026-12-20',
            ...$mas,
        ];
    }

    private function crear(Contrato $contrato, array $mas = [], Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->post("/GestPro/contratos/{$contrato->id}/obligaciones", $this->datos($mas), ['Accept' => 'application/json']);
    }

    private function editar(int $obligacion, array $datos, Rol|User $quien = Rol::Gestor, bool $conVersion = true)
    {
        if ($conVersion) {
            $datos = ['actualizado' => $this->version($obligacion), ...$datos];
        }

        return $this->como($quien)->post("/GestPro/obligaciones-contrato/{$obligacion}", $datos, ['Accept' => 'application/json']);
    }

    private function eliminar(int $obligacion, Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->deleteJson("/GestPro/obligaciones-contrato/{$obligacion}");
    }

    private function version(int $obligacion): ?string
    {
        return ObligacionContrato::find($obligacion)?->updated_at?->format('Y-m-d H:i:s');
    }

    private function pdf(string $nombre = 'evidencia.pdf', int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, $kb, 'application/pdf');
    }

    private function enDisco(?string $ruta): bool
    {
        return $ruta !== null && is_file($this->publico . DIRECTORY_SEPARATOR . $ruta);
    }

    /** Los archivos de la carpeta (como en InformesSupervisionApiTest: los de borrado pendiente no cuentan). */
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

    /** Lo que las obligaciones no deben tocar del contrato. */
    private function intocable(Contrato $contrato): array
    {
        $c = $contrato->fresh();

        return [
            $c->avance_fisico, $c->avance_financiero, (string) $c->valor, (string) $c->valor_inicial,
            $c->fecha_fin?->format('Y-m-d'), $c->fecha_fin_inicial?->format('Y-m-d'), $c->estado,
            $c->updated_at?->format('Y-m-d H:i:s'),
            DB::table('actividades_contrato')->where('contrato_id', $c->id)->count(),
        ];
    }

    private function resumen(int $total, int $pendientes, int $cumplidas, int $noAplica, int $vencidas): array
    {
        return ['total' => $total, 'pendientes' => $pendientes, 'cumplidas' => $cumplidas, 'no_aplica' => $noAplica, 'vencidas' => $vencidas];
    }

    // ------------------------------------------------------------------ permisos y 404

    public function test_sin_token_responde_401_y_consulta_lee_pero_no_escribe(): void
    {
        $c = $this->contrato();
        // Sin pasar por la API: así el pedido sin token no lleva el de otra prueba.
        $id = ObligacionContrato::create([...$this->datos(), 'contrato_id' => $c->id])->id;

        $this->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertUnauthorized();
        $this->postJson("/GestPro/contratos/{$c->id}/obligaciones", $this->datos())->assertUnauthorized();
        $this->postJson("/GestPro/obligaciones-contrato/{$id}", ['descripcion' => 'x'])->assertUnauthorized();
        $this->deleteJson("/GestPro/obligaciones-contrato/{$id}")->assertUnauthorized();

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk()
            ->assertJsonCount(1, 'obligaciones');
        $this->crear($c, [], Rol::Consulta)->assertForbidden();
        $this->editar($id, ['descripcion' => 'Otra'], Rol::Consulta)->assertForbidden();
        $this->eliminar($id, Rol::Consulta)->assertForbidden();

        $this->assertSame(1, ObligacionContrato::count());
        $this->assertSame('Afiliar al personal a la seguridad social.', ObligacionContrato::find($id)->descripcion);

        // El administrador sí escribe.
        $this->crear($c, [], Rol::Administrador)->assertCreated();
    }

    public function test_lo_que_no_existe_responde_404(): void
    {
        $this->como()->getJson('/GestPro/contratos/9999/obligaciones')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/contratos/9999/obligaciones', $this->datos())
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/obligaciones-contrato/9999', ['actualizado' => '2026-12-03 10:00:00'])
            ->assertNotFound()->assertExactJson(['mensaje' => 'La obligación no existe.']);
        $this->como()->deleteJson('/GestPro/obligaciones-contrato/9999')
            ->assertNotFound()->assertExactJson(['mensaje' => 'La obligación no existe.']);
        // Un id de más de 18 cifras tampoco existe (no revienta).
        $this->como()->getJson('/GestPro/contratos/12345678901234567890/obligaciones')->assertNotFound();
        $this->como()->deleteJson('/GestPro/obligaciones-contrato/12345678901234567890')->assertNotFound();
    }

    // ------------------------------------------------------------------ crear

    public function test_crea_una_obligacion_sin_archivo(): void
    {
        $c = $this->contrato();
        $usuario = User::factory()->create(['rol' => Rol::Gestor, 'name' => 'Ana Gestora']);
        $antes = $this->intocable($c);

        $r = $this->crear($c, ['descripcion' => '  Afiliar al personal a la seguridad social.  '], $usuario)->assertCreated();

        $id = $r->json('obligacion.id');
        $r->assertExactJson([
            'success' => true,
            'obligacion' => [
                'id' => $id,
                'tipo' => 'general',
                'descripcion' => 'Afiliar al personal a la seguridad social.',
                'fecha_limite' => '2026-12-20',
                'estado' => 'pendiente',
                'fecha_cumplimiento' => null,
                'observacion' => null,
                'nombre_archivo' => null,
                'ruta_archivo' => null,
                'vencida' => false,
                'usuario_creo' => 'Ana Gestora',
                'created_at' => '2026-12-03 10:00:00',
                'updated_at' => '2026-12-03 10:00:00',
            ],
            'resumen' => $this->resumen(1, 1, 0, 0, 0),
            'aviso_obligaciones' => null,
            'obligaciones_pendientes' => 1,
        ]);
        $fila = ObligacionContrato::find($id);
        $this->assertSame($c->id, (int) $fila->contrato_id);
        $this->assertSame($usuario->id, (int) $fila->usuario_creo_id);
        $this->assertSame([], $this->archivos());
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_crea_una_obligacion_con_archivo_en_su_carpeta(): void
    {
        $c = $this->contrato();

        $r = $this->crear($c, [
            'tipo' => 'especifica', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-01',
            'observacion' => 'Planillas de noviembre.', 'archivo' => $this->pdf('Planillas.PDF'),
        ])->assertCreated();

        $ruta = $r->json('obligacion.ruta_archivo');
        $this->assertMatchesRegularExpression('#^obligaciones_contratos/\d+_[0-9a-f]+\.pdf$#', $ruta);
        $this->assertTrue($this->enDisco($ruta));
        $this->assertSame('Planillas.PDF', $r->json('obligacion.nombre_archivo'));
        $this->assertSame('especifica', $r->json('obligacion.tipo'));
        $this->assertSame('cumplida', $r->json('obligacion.estado'));
        $this->assertSame('2026-12-01', $r->json('obligacion.fecha_cumplimiento'));
        $this->assertSame($this->resumen(1, 0, 1, 0, 0), $r->json('resumen'));
        $this->assertCount(1, $this->archivos());
    }

    public function test_sin_fecha_limite_y_con_fecha_limite_pasada(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['fecha_limite' => ''])->assertCreated()
            ->assertJsonPath('obligacion.fecha_limite', null)
            ->assertJsonPath('obligacion.vencida', false)
            ->assertJsonPath('aviso_obligaciones', null);
        $this->crear($c, ['fecha_limite' => '2026-11-15'])->assertCreated()
            ->assertJsonPath('obligacion.vencida', true)
            ->assertJsonPath('resumen', $this->resumen(2, 2, 0, 0, 1))
            ->assertJsonPath('aviso_obligaciones', ['vencidas' => 1, 'proxima_vencida' => '2026-11-15'])
            ->assertJsonPath('obligaciones_pendientes', 2);
    }

    public function test_un_contrato_anulado_no_recibe_obligaciones_pero_edita_y_elimina_las_suyas(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $c->update(['estado' => Contrato::ANULADO]);

        $this->crear($c, ['archivo' => $this->pdf()])->assertUnprocessable()
            ->assertExactJson(['mensaje' => 'El contrato está anulado.']);
        $this->assertSame(1, ObligacionContrato::count());
        $this->assertSame([], $this->archivos());

        $this->editar($id, ['descripcion' => 'Corregida.'])->assertOk();
        $this->eliminar($id)->assertOk();
        $this->assertSame(0, ObligacionContrato::count());
    }

    // ------------------------------------------------------------------ validaciones

    public static function invalidos(): array
    {
        return [
            'sin tipo' => [['tipo' => ''], 'tipo', 'Elige el tipo de obligación.'],
            'tipo fuera de la lista' => [['tipo' => 'legal'], 'tipo', 'Elige el tipo de obligación.'],
            'sin descripción' => [['descripcion' => '   '], 'descripcion', 'Escribe la obligación.'],
            'descripción muy larga' => [['descripcion' => str_repeat('a', 5001)], 'descripcion', 'La obligación admite hasta 5000 caracteres.'],
            'fecha límite sin formato' => [['fecha_limite' => '20/12/2026'], 'fecha_limite', 'Escribe la fecha límite como año-mes-día.'],
            'estado fuera de la lista' => [['estado' => 'vencida'], 'estado', 'Elige el estado de la obligación.'],
            'estado vacío' => [['estado' => ''], 'estado', 'Elige el estado de la obligación.'],
            'cumplida sin fecha' => [['estado' => 'cumplida'], 'fecha_cumplimiento', 'Escribe cuándo se cumplió.'],
            'cumplida con fecha futura' => [['estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-04'], 'fecha_cumplimiento', 'La fecha de cumplimiento no puede ser posterior a hoy.'],
            'fecha de cumplimiento sin formato' => [['estado' => 'cumplida', 'fecha_cumplimiento' => 'ayer'], 'fecha_cumplimiento', 'Escribe la fecha de cumplimiento como año-mes-día.'],
            'no aplica sin observación' => [['estado' => 'no_aplica', 'observacion' => '  '], 'observacion', 'Explica por qué no aplica.'],
            'observación muy larga' => [['observacion' => str_repeat('a', 2001)], 'observacion', 'La observación admite hasta 2000 caracteres.'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_valida_cada_campo_con_su_mensaje(array $datos, string $campo, string $mensaje): void
    {
        $c = $this->contrato();

        $this->crear($c, $datos)->assertUnprocessable()->assertJsonPath("errors.{$campo}.0", $mensaje);

        $this->assertSame(0, ObligacionContrato::count());
    }

    public function test_el_archivo_tiene_las_reglas_de_los_informes(): void
    {
        $c = $this->contrato();
        $tipo = 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.';

        $this->crear($c, ['archivo' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertUnprocessable()->assertJsonPath('errors.archivo.0', $tipo);
        // Un PDF llamado .html: el contenido pasa `mimes`, el nombre no pasa `extensions`.
        $this->crear($c, ['archivo' => UploadedFile::fake()->create('pagina.html', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonPath('errors.archivo.0', $tipo);
        $this->crear($c, ['archivo' => $this->pdf('grande.pdf', 10241)])
            ->assertUnprocessable()->assertJsonPath('errors.archivo.0', 'El archivo admite hasta 10 MB.');

        $this->assertSame(0, ObligacionContrato::count());
        $this->assertSame([], $this->archivos());
    }

    public function test_una_regla_del_servicio_no_deja_el_archivo_en_disco(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['estado' => 'no_aplica', 'archivo' => $this->pdf()])->assertUnprocessable()
            ->assertJsonPath('errors.observacion.0', 'Explica por qué no aplica.');

        $this->assertSame([], $this->archivos());
    }

    public function test_la_fecha_de_cumplimiento_no_es_posterior_a_hoy_en_bogota(): void
    {
        $c = $this->contrato();
        $datos = ['estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-04'];
        // 03:00 del 4 en UTC son las 22:00 del 3 en Bogotá: el 4 todavía es futuro.
        $this->travelTo('2026-12-04 03:00:00');
        $this->crear($c, $datos)->assertUnprocessable()
            ->assertJsonPath('errors.fecha_cumplimiento.0', 'La fecha de cumplimiento no puede ser posterior a hoy.');

        $this->travelTo('2026-12-04 05:00:00');
        $this->crear($c, $datos)->assertCreated()->assertJsonPath('obligacion.fecha_cumplimiento', '2026-12-04');
    }

    public function test_la_fecha_de_cumplimiento_se_descarta_si_no_esta_cumplida(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['fecha_cumplimiento' => '2026-12-01'])->assertCreated()
            ->assertJsonPath('obligacion.estado', 'pendiente')
            ->assertJsonPath('obligacion.fecha_cumplimiento', null);
        $this->crear($c, ['estado' => 'no_aplica', 'observacion' => 'El contrato no tiene personal.', 'fecha_cumplimiento' => '2026-12-01'])
            ->assertCreated()
            ->assertJsonPath('obligacion.estado', 'no_aplica')
            ->assertJsonPath('obligacion.fecha_cumplimiento', null)
            ->assertJsonPath('obligacion.observacion', 'El contrato no tiene personal.');

        $this->assertSame(0, ObligacionContrato::query()->whereNotNull('fecha_cumplimiento')->count());
    }

    // ------------------------------------------------------------------ editar

    public function test_edita_solo_lo_que_viene(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['observacion' => 'Con planillas.'])->json('obligacion.id');
        $antes = $this->intocable($c);
        $this->travelTo(self::HOY . ' 11:00:00');

        $r = $this->editar($id, ['descripcion' => 'Afiliar a todo el personal.'])->assertOk();

        $r->assertJsonPath('success', true)
            ->assertJsonPath('obligacion.descripcion', 'Afiliar a todo el personal.')
            ->assertJsonPath('obligacion.tipo', 'general')
            ->assertJsonPath('obligacion.fecha_limite', '2026-12-20')
            ->assertJsonPath('obligacion.observacion', 'Con planillas.')
            ->assertJsonPath('obligacion.updated_at', '2026-12-03 11:00:00')
            ->assertJsonPath('resumen', $this->resumen(1, 1, 0, 0, 0))
            ->assertJsonPath('aviso_obligaciones', null);
        $this->assertSame(['success', 'obligacion', 'resumen', 'aviso_obligaciones', 'obligaciones_pendientes'], array_keys($r->json()));
        $r->assertJsonPath('obligaciones_pendientes', 1);
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_cambiar_de_estado(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['fecha_limite' => '2026-11-01'])->json('obligacion.id');

        // A cumplida: valida lo que quedaría guardado (sin fecha de cumplimiento, no).
        $this->editar($id, ['estado' => 'cumplida'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_cumplimiento.0', 'Escribe cuándo se cumplió.');
        $this->editar($id, ['estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-05'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_cumplimiento.0', 'La fecha de cumplimiento no puede ser posterior a hoy.');
        $this->editar($id, ['estado' => 'cumplida', 'fecha_cumplimiento' => self::HOY])->assertOk()
            ->assertJsonPath('obligacion.estado', 'cumplida')
            ->assertJsonPath('obligacion.fecha_cumplimiento', self::HOY)
            ->assertJsonPath('obligacion.vencida', false)
            ->assertJsonPath('resumen', $this->resumen(1, 0, 1, 0, 0))
            ->assertJsonPath('aviso_obligaciones', null);

        // Otra descripción sin tocar el estado: la fecha de cumplimiento sigue.
        $this->editar($id, ['descripcion' => 'Otra.'])->assertOk()->assertJsonPath('obligacion.fecha_cumplimiento', self::HOY);

        // A no aplica: exige observación y suelta la fecha de cumplimiento.
        $this->editar($id, ['estado' => 'no_aplica'])->assertUnprocessable()
            ->assertJsonPath('errors.observacion.0', 'Explica por qué no aplica.');
        $this->editar($id, ['estado' => 'no_aplica', 'observacion' => 'Sin personal.'])->assertOk()
            ->assertJsonPath('obligacion.fecha_cumplimiento', null)
            ->assertJsonPath('resumen', $this->resumen(1, 0, 0, 1, 0));
        // No aplica no puede quedar sin observación.
        $this->editar($id, ['observacion' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.observacion.0', 'Explica por qué no aplica.');

        // De vuelta a pendiente: vencida otra vez.
        $this->editar($id, ['estado' => 'pendiente'])->assertOk()
            ->assertJsonPath('obligacion.vencida', true)
            ->assertJsonPath('aviso_obligaciones', ['vencidas' => 1, 'proxima_vencida' => '2026-11-01']);

        $this->editar($id, ['tipo' => 'otra'])->assertUnprocessable()->assertJsonPath('errors.tipo.0', 'Elige el tipo de obligación.');
        $this->editar($id, ['descripcion' => ''])->assertUnprocessable()->assertJsonPath('errors.descripcion.0', 'Escribe la obligación.');
        // Quitar la fecha límite.
        $this->editar($id, ['fecha_limite' => ''])->assertOk()
            ->assertJsonPath('obligacion.fecha_limite', null)
            ->assertJsonPath('aviso_obligaciones', null);
    }

    public function test_editar_sin_version_o_con_una_vieja(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $vieja = $this->version($id);
        $this->travelTo(self::HOY . ' 10:05:00');
        $this->editar($id, ['descripcion' => 'Primero.'])->assertOk();

        $this->editar($id, ['descripcion' => 'Segundo.', 'actualizado' => $vieja], Rol::Gestor, false)->assertStatus(409)
            ->assertExactJson(['mensaje' => 'Otra persona cambió esta obligación mientras la editabas. Ciérrala y vuelve a abrirla para ver lo último.']);
        $this->editar($id, ['descripcion' => 'Tercero.'], Rol::Gestor, false)->assertUnprocessable()
            ->assertJsonValidationErrors('actualizado');

        $this->assertSame('Primero.', ObligacionContrato::find($id)->descripcion);
    }

    public function test_dos_cambios_en_el_mismo_segundo_cambian_la_version(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $primera = $this->version($id);

        $this->editar($id, ['descripcion' => 'Uno.'])->assertOk();

        $this->assertNotSame($primera, $this->version($id));
        $this->editar($id, ['descripcion' => 'Dos.', 'actualizado' => $primera], Rol::Gestor, false)->assertStatus(409);
    }

    public function test_editar_sin_cambios_no_cambia_la_version_ni_el_historial(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $version = $this->version($id);
        $this->travelTo(self::HOY . ' 12:00:00');

        // La fecha de cumplimiento de una pendiente se descarta: no es un cambio.
        $this->editar($id, ['descripcion' => 'Afiliar al personal a la seguridad social.', 'tipo' => 'general', 'fecha_cumplimiento' => '2026-12-01'])->assertOk();

        $this->assertSame($version, $this->version($id));
        $this->assertSame(['obligacion_registrada'], array_column($this->eventos($c), 0));
    }

    public function test_reemplazar_y_quitar_el_archivo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('obligacion.id');
        $primera = ObligacionContrato::find($id)->ruta_archivo;

        $r = $this->editar($id, ['archivo' => UploadedFile::fake()->create('v2.docx', 5)])->assertOk();
        $segunda = $r->json('obligacion.ruta_archivo');
        $this->assertNotSame($primera, $segunda);
        $this->assertSame('v2.docx', $r->json('obligacion.nombre_archivo'));
        $this->assertFalse($this->enDisco($primera));
        $this->assertTrue($this->enDisco($segunda));
        $this->assertCount(1, $this->archivos());

        $this->editar($id, ['quitar_archivo' => '1'])->assertOk()
            ->assertJsonPath('obligacion.nombre_archivo', null)
            ->assertJsonPath('obligacion.ruta_archivo', null);
        $this->assertFalse($this->enDisco($segunda));
        $this->assertSame([], $this->archivos());

        // Quitar sin archivo no cambia nada.
        $version = $this->version($id);
        $this->editar($id, ['quitar_archivo' => '1'])->assertOk();
        $this->assertSame($version, $this->version($id));
    }

    public function test_un_error_al_editar_conserva_el_archivo_anterior_y_no_deja_el_nuevo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('obligacion.id');
        $anterior = ObligacionContrato::find($id)->ruta_archivo;

        $this->editar($id, ['archivo' => $this->pdf('v2.pdf'), 'estado' => 'no_aplica'])->assertUnprocessable();
        $this->editar($id, ['archivo' => $this->pdf('v3.pdf'), 'actualizado' => '2020-01-01 00:00:00'], Rol::Gestor, false)->assertStatus(409);

        $this->assertTrue($this->enDisco($anterior));
        $this->assertSame([basename($anterior)], $this->archivos());
    }

    // ------------------------------------------------------------------ eliminar

    public function test_elimina_la_obligacion_y_su_archivo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf(), 'fecha_limite' => '2026-11-01'])->json('obligacion.id');
        $otra = $this->crear($c, ['archivo' => $this->pdf()])->json('obligacion.id');
        $ruta = ObligacionContrato::find($id)->ruta_archivo;
        $antes = $this->intocable($c);

        $this->eliminar($id)->assertOk()->assertExactJson([
            'success' => true,
            'mensaje' => 'Obligación eliminada.',
            'resumen' => $this->resumen(1, 1, 0, 0, 0),
            'aviso_obligaciones' => null,
            'obligaciones_pendientes' => 1,
        ]);

        $this->assertNull(ObligacionContrato::find($id));
        $this->assertFalse($this->enDisco($ruta));
        $this->assertTrue($this->enDisco(ObligacionContrato::find($otra)->ruta_archivo));
        $this->assertSame($antes, $this->intocable($c));
    }

    /** Otra persona la eliminó entre la lectura del controlador y el bloqueo: 404 con el mensaje del controlador. */
    public function test_editar_o_eliminar_una_obligacion_que_ya_no_existe_responde_404(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $leida = ObligacionContrato::find($id);
        $version = $this->version($id);
        DB::table('obligaciones_contrato')->where('id', $id)->delete();
        $servicio = app(ObligacionesContrato::class);

        foreach ([
            fn () => $servicio->editar($leida, ['descripcion' => 'Otra.'], null, false, $version, null),
            fn () => $servicio->eliminar($leida, null),
        ] as $llamada) {
            try {
                $llamada();
                $this->fail('Debió responder 404.');
            } catch (HttpResponseException $e) {
                $this->assertSame(404, $e->getResponse()->getStatusCode());
                $this->assertSame(['mensaje' => 'La obligación no existe.'], $e->getResponse()->getData(true));
            }
        }
        $this->assertSame(['obligacion_registrada'], array_column($this->eventos($c), 0));
    }

    // ------------------------------------------------------------------ historial

    public function test_el_historial_registra_los_tres_eventos(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('planillas.pdf')])->json('obligacion.id');
        $this->travelTo(self::HOY . ' 11:00:00');
        $this->editar($id, ['descripcion' => 'Corregida.', 'archivo' => $this->pdf('planillas-v2.pdf')])->assertOk();
        $this->editar($id, ['estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-02'])->assertOk();
        $this->eliminar($id)->assertOk();

        $eventos = $this->eventos($c);
        $this->assertSame(['obligacion_registrada', 'obligacion_editada', 'obligacion_editada', 'obligacion_eliminada'], array_column($eventos, 0));

        $datos = [
            'obligacion_id' => $id,
            'tipo' => 'general',
            'descripcion' => 'Afiliar al personal a la seguridad social.',
            'fecha_limite' => '2026-12-20',
            'estado' => 'pendiente',
            'fecha_cumplimiento' => null,
            'observacion' => null,
            'archivo' => 'planillas.pdf',
        ];
        $this->assertSame([null, $datos], [$eventos[0][1], $eventos[0][2]]);
        // Solo lo que cambió (el archivo como nombre), con la obligación.
        $this->assertSame(
            [['obligacion_id' => $id, 'descripcion' => $datos['descripcion'], 'archivo' => 'planillas.pdf'], ['obligacion_id' => $id, 'descripcion' => 'Corregida.', 'archivo' => 'planillas-v2.pdf']],
            [$eventos[1][1], $eventos[1][2]],
        );
        // El estado antes y después.
        $this->assertSame(
            [['obligacion_id' => $id, 'estado' => 'pendiente', 'fecha_cumplimiento' => null], ['obligacion_id' => $id, 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-02']],
            [$eventos[2][1], $eventos[2][2]],
        );
        $this->assertSame(
            [[...$datos, 'descripcion' => 'Corregida.', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-02', 'archivo' => 'planillas-v2.pdf'], null],
            [$eventos[3][1], $eventos[3][2]],
        );
    }

    // ------------------------------------------------------------------ lista y resumen

    public function test_la_lista_va_de_pendientes_por_fecha_limite_a_cerradas_por_actualizacion(): void
    {
        $c = $this->contrato();
        $sinFecha = $this->crear($c, ['fecha_limite' => '', 'descripcion' => 'Sin fecha.'])->json('obligacion.id');
        $tarde = $this->crear($c, ['fecha_limite' => '2026-12-30', 'descripcion' => 'Tarde.'])->json('obligacion.id');
        $vencida = $this->crear($c, ['fecha_limite' => '2026-11-10', 'descripcion' => 'Vencida.'])->json('obligacion.id');
        $hoy = $this->crear($c, ['fecha_limite' => self::HOY, 'descripcion' => 'Hoy.'])->json('obligacion.id');
        $this->travelTo(self::HOY . ' 10:10:00');
        $cumplidaAntes = $this->crear($c, ['fecha_limite' => '2026-11-01', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-11-01', 'descripcion' => 'Cumplida antes.'])->json('obligacion.id');
        $this->travelTo(self::HOY . ' 10:20:00');
        $noAplica = $this->crear($c, ['fecha_limite' => '2026-11-01', 'estado' => 'no_aplica', 'observacion' => 'No hay personal.', 'descripcion' => 'No aplica.'])->json('obligacion.id');
        // Otro contrato: no aparece.
        $this->crear($this->contrato(['n_contrato' => 'Otro']));

        $r = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();

        $this->assertSame(['obligaciones', 'resumen', 'aviso_obligaciones', 'obligaciones_pendientes'], array_keys($r->json()));
        $this->assertSame(['vencidas' => 1, 'proxima_vencida' => '2026-11-10'], $r->json('aviso_obligaciones'));
        $this->assertSame(4, $r->json('obligaciones_pendientes'));
        $this->assertSame([$vencida, $hoy, $tarde, $sinFecha, $noAplica, $cumplidaAntes], array_column($r->json('obligaciones'), 'id'));
        $this->assertSame([true, false, false, false, false, false], array_column($r->json('obligaciones'), 'vencida'));
        $this->assertSame($this->resumen(6, 4, 1, 1, 1), $r->json('resumen'));
        $this->assertSame(
            ['id', 'tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion', 'nombre_archivo', 'ruta_archivo', 'vencida', 'usuario_creo', 'created_at', 'updated_at'],
            array_keys($r->json('obligaciones.0')),
        );

        // Al marcar cumplida la que vencía hoy, sube al principio de las cerradas.
        $this->travelTo(self::HOY . ' 10:30:00');
        $this->editar($hoy, ['estado' => 'cumplida', 'fecha_cumplimiento' => self::HOY])->assertOk();
        $this->assertSame(
            [$vencida, $tarde, $sinFecha, $hoy, $noAplica, $cumplidaAntes],
            array_column($this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->json('obligaciones'), 'id'),
        );
    }

    public function test_un_contrato_sin_obligaciones(): void
    {
        $c = $this->contrato();

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk()
            ->assertExactJson(['obligaciones' => [], 'resumen' => $this->resumen(0, 0, 0, 0, 0), 'aviso_obligaciones' => null, 'obligaciones_pendientes' => 0]);
    }

    public function test_la_lista_no_hace_consultas_por_obligacion(): void
    {
        $c = $this->contrato();
        $this->crear($c);
        DB::enableQueryLog();
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();
        $una = count(DB::getQueryLog());

        $this->crear($c, [], User::factory()->create(['rol' => Rol::Gestor]));
        $this->crear($c, ['estado' => 'cumplida', 'fecha_cumplimiento' => self::HOY], User::factory()->create(['rol' => Rol::Administrador]));
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();
        $this->assertSame($una, count(DB::getQueryLog()));
    }

    // ------------------------------------------------------------------ aviso_obligaciones

    public function test_el_aviso_y_las_pendientes_en_todos_los_listados(): void
    {
        $vencidas = $this->contrato(['n_contrato' => 'A']);
        $this->crear($vencidas, ['fecha_limite' => '2026-11-20']);
        $this->crear($vencidas, ['fecha_limite' => '2026-10-05']);
        $this->crear($vencidas, ['fecha_limite' => '2026-12-31']);
        $this->crear($vencidas, ['fecha_limite' => '']);
        // Cerradas y vencidas: no avisan ni cuentan como pendientes.
        $this->crear($vencidas, ['fecha_limite' => '2026-09-01', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-09-01']);
        $this->crear($vencidas, ['fecha_limite' => '2026-09-01', 'estado' => 'no_aplica', 'observacion' => 'No aplica.']);
        $cerradas = $this->contrato(['n_contrato' => 'B']);
        $this->crear($cerradas, ['fecha_limite' => '2026-09-01', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-09-02']);
        $this->crear($cerradas, ['fecha_limite' => '2026-09-01', 'estado' => 'no_aplica', 'observacion' => 'No aplica.']);
        $sinFecha = $this->contrato(['n_contrato' => 'C']);
        $this->crear($sinFecha, ['fecha_limite' => '']);
        $venceHoy = $this->contrato(['n_contrato' => 'D']);
        $this->crear($venceHoy, ['fecha_limite' => self::HOY]);
        $liquidado = $this->contrato(['n_contrato' => 'E']);
        $this->crear($liquidado, ['fecha_limite' => '2026-11-01']);
        $liquidado->update(['estado' => Contrato::LIQUIDADO]);
        $anulado = $this->contrato(['n_contrato' => 'F']);
        $this->crear($anulado, ['fecha_limite' => '2026-11-01']);
        $anulado->update(['estado' => Contrato::ANULADO]);
        $suspendido = $this->contrato(['n_contrato' => 'G', 'estado' => Contrato::SUSPENDIDO]);
        $this->crear($suspendido, ['fecha_limite' => '2026-12-02']);
        $ninguna = $this->contrato(['n_contrato' => 'H']);

        $esperado = [
            $vencidas->id => [['vencidas' => 2, 'proxima_vencida' => '2026-10-05'], 4],
            $cerradas->id => [null, 0],
            $sinFecha->id => [null, 1],
            // La fecha límite es hoy: todavía no vence.
            $venceHoy->id => [null, 1],
            $liquidado->id => [null, 1],
            $anulado->id => [null, 1],
            $suspendido->id => [['vencidas' => 1, 'proxima_vencida' => '2026-12-02'], 1],
            $ninguna->id => [null, 0],
        ];

        $busqueda = collect($this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk()->json())->keyBy('id');
        $listado = collect($this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk()->json())->keyBy('id');
        $proyectos = collect(collect($this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk()->json())
            ->firstWhere('id', $this->proyecto->id)['contratos'])->keyBy('id');
        $ficha = collect($this->como(Rol::Consulta)->getJson("/GestPro/proyectos/{$this->proyecto->id}/ficha")->assertOk()->json('contratos'))->keyBy('id');

        foreach ($esperado as $id => [$aviso, $pendientes]) {
            foreach (['búsqueda' => $busqueda, 'listado' => $listado, 'proyectos' => $proyectos, 'ficha' => $ficha] as $donde => $filas) {
                $this->assertSame($aviso, $filas[$id]['aviso_obligaciones'], "{$donde} #{$id}");
                $this->assertSame($pendientes, $filas[$id]['obligaciones_pendientes'], "{$donde} #{$id}");
            }
            $detalle = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$id}/detalle")->assertOk();
            $this->assertSame($aviso, $detalle->json('aviso_obligaciones'), "detalle #{$id}");
            $this->assertSame($pendientes, $detalle->json('obligaciones_pendientes'), "detalle #{$id}");
        }

        // Y en presentar(): la respuesta de guardar el contrato.
        $c = $vencidas->fresh();
        $this->como()->postJson('/GestPro/guardarContrato', ['formContrato' => [
            'id' => $c->id, 'actualizado' => $c->updated_at->format('Y-m-d H:i:s'), 'n_contrato' => $c->n_contrato,
            'objeto' => $c->objeto, 'valor_inicial' => $c->valor_inicial, 'estado' => $c->estado, 'proyecto' => $c->proyecto,
        ], 'anexos' => null])->assertOk()
            ->assertJsonPath('contrato.aviso_obligaciones', $esperado[$vencidas->id][0])
            ->assertJsonPath('contrato.obligaciones_pendientes', 4);
    }

    public function test_el_aviso_cuenta_los_dias_en_bogota(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['fecha_limite' => self::HOY]);
        // 03:00 del 4 en UTC son las 22:00 del 3 en Bogotá: vence hoy, todavía no está vencida.
        $this->travelTo('2026-12-04 03:00:00');
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->assertJsonPath('aviso_obligaciones', null);

        $this->travelTo('2026-12-04 05:00:00');
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()
            ->assertJsonPath('aviso_obligaciones', ['vencidas' => 1, 'proxima_vencida' => self::HOY]);
    }

    public function test_los_listados_no_hacen_consultas_por_fila(): void
    {
        $obligaciones = fn () => count(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'obligaciones_contrato')));
        DB::enableQueryLog();
        // Sin contratos: ninguna consulta de obligaciones.
        $this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk()->assertExactJson([]);
        $this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk();
        $this->assertSame(0, $obligaciones());

        $a = $this->contrato(['n_contrato' => 'A']);
        $this->crear($a, ['fecha_limite' => '2026-11-01']);
        $medir = function () use ($obligaciones) {
            $cuentas = [];
            foreach (['/GestPro/contratos/buscar', '/GestPro/proyectos', '/GestPro/listarContratos?proyecto=' . $this->proyecto->id] as $url) {
                DB::flushQueryLog();
                $this->como(Rol::Consulta)->getJson($url)->assertOk();
                $cuentas[$url] = [count(DB::getQueryLog()), $obligaciones()];
            }

            return $cuentas;
        };
        $uno = $medir();
        foreach ($uno as $url => [, $deObligaciones]) {
            $this->assertSame(1, $deObligaciones, $url);
        }

        // Dos contratos más, uno con varias obligaciones: las mismas consultas de obligaciones.
        $b = $this->contrato(['n_contrato' => 'B']);
        $this->crear($b, ['fecha_limite' => '2026-11-01']);
        $this->crear($b);
        $this->contrato(['n_contrato' => 'C']);
        $tres = $medir();
        foreach ($tres as $url => [, $deObligaciones]) {
            $this->assertSame(1, $deObligaciones, $url);
        }
        // La búsqueda no crece con las filas; GET /proyectos y listarContratos ya consultaban por
        // contrato (anexos, actas, actividades...): no crecen más que antes de la 8B.
        $this->assertSame($uno['/GestPro/contratos/buscar'][0], $tres['/GestPro/contratos/buscar'][0]);
        $this->assertSame($uno['/GestPro/proyectos'][0] + 2 * 3, $tres['/GestPro/proyectos'][0]);
        $this->assertSame(
            $uno['/GestPro/listarContratos?proyecto=' . $this->proyecto->id][0] + 2 * 4,
            $tres['/GestPro/listarContratos?proyecto=' . $this->proyecto->id][0],
        );
    }

    public function test_las_obligaciones_no_cambian_el_avance_ni_las_actividades(): void
    {
        $c = $this->contrato();
        DB::table('actividades_contrato')->insert([
            'contrato_id' => $c->id, 'nombre' => 'Excavación', 'peso' => 100,
        ]);
        $antes = $this->intocable($c);
        $historialAntes = count($this->eventos($c));

        $id = $this->crear($c, ['fecha_limite' => '2026-11-01'])->json('obligacion.id');
        $this->travelTo(self::HOY . ' 11:00:00');
        $this->editar($id, ['estado' => 'cumplida', 'fecha_cumplimiento' => self::HOY])->assertOk();
        $this->travelTo(self::HOY . ' 12:00:00');
        $this->eliminar($id)->assertOk();

        $this->assertSame($antes, $this->intocable($c));
        $this->assertSame($historialAntes + 3, count($this->eventos($c)));
    }

    // ------------------------------------------------------------------ eliminar el contrato

    public function test_no_se_elimina_un_contrato_con_obligaciones(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['archivo' => $this->pdf()]);

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, ObligacionContrato::count());
        $this->assertCount(1, $this->archivos());
    }

    /**
     * En un contrato anulado o liquidado nada está "vencido": ni las filas, ni el resumen, ni el
     * aviso (como aviso_obligaciones). Las pendientes sí se cuentan.
     */
    public function test_en_un_contrato_anulado_o_liquidado_ninguna_obligacion_esta_vencida(): void
    {
        foreach ([Contrato::LIQUIDADO, Contrato::ANULADO] as $i => $estado) {
            $c = $this->contrato(['n_contrato' => "Cerrado-{$i}"]);
            $id = $this->crear($c, ['fecha_limite' => '2026-11-01'])->assertCreated()
                ->assertJsonPath('obligacion.vencida', true)->json('obligacion.id');
            $otra = $this->crear($c, ['fecha_limite' => '2026-10-01'])->json('obligacion.id');
            $c->update(['estado' => $estado]);

            $r = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();
            $this->assertSame([false, false], array_column($r->json('obligaciones'), 'vencida'), $estado);
            $this->assertSame($this->resumen(2, 2, 0, 0, 0), $r->json('resumen'), $estado);
            $this->assertNull($r->json('aviso_obligaciones'), $estado);
            $this->assertSame(2, $r->json('obligaciones_pendientes'), $estado);

            // Al editar y al eliminar, igual.
            $this->editar($id, ['descripcion' => 'Corregida.'])->assertOk()
                ->assertJsonPath('obligacion.vencida', false)
                ->assertJsonPath('resumen', $this->resumen(2, 2, 0, 0, 0))
                ->assertJsonPath('aviso_obligaciones', null)
                ->assertJsonPath('obligaciones_pendientes', 2);
            $this->eliminar($otra)->assertOk()
                ->assertJsonPath('resumen', $this->resumen(1, 1, 0, 0, 0))
                ->assertJsonPath('aviso_obligaciones', null)
                ->assertJsonPath('obligaciones_pendientes', 1);
        }

        // Liquidado: todavía recibe obligaciones, que tampoco quedan vencidas.
        $liquidado = Contrato::where('estado', Contrato::LIQUIDADO)->firstOrFail();
        $this->crear($liquidado, ['fecha_limite' => '2026-09-01'])->assertCreated()
            ->assertJsonPath('obligacion.vencida', false)
            ->assertJsonPath('resumen', $this->resumen(2, 2, 0, 0, 0))
            ->assertJsonPath('aviso_obligaciones', null)
            ->assertJsonPath('obligaciones_pendientes', 2);
    }

    public function test_la_lista_trae_el_aviso_y_las_pendientes_del_contrato(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['fecha_limite' => '2026-11-20']);
        $this->crear($c, ['fecha_limite' => '2026-10-05']);
        $this->crear($c, ['fecha_limite' => '']);
        $this->crear($c, ['fecha_limite' => '2026-09-01', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-09-01']);

        $lista = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();
        $detalle = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk();

        $this->assertSame(['vencidas' => 2, 'proxima_vencida' => '2026-10-05'], $lista->json('aviso_obligaciones'));
        $this->assertSame(3, $lista->json('obligaciones_pendientes'));
        // Lo mismo que el detalle del contrato.
        $this->assertSame($detalle->json('aviso_obligaciones'), $lista->json('aviso_obligaciones'));
        $this->assertSame($detalle->json('obligaciones_pendientes'), $lista->json('obligaciones_pendientes'));
    }

    /** El contrato desaparece entre la lectura del controlador y el bloqueo: 404 en español. */
    public function test_crear_en_un_contrato_que_ya_no_existe_responde_404(): void
    {
        $c = $this->contrato();
        DB::table('contratos')->where('id', $c->id)->delete();

        try {
            app(ObligacionesContrato::class)->crear($c, $this->datos(), $this->pdf(), null);
            $this->fail('Debió responder 404.');
        } catch (HttpResponseException $e) {
            $this->assertSame(404, $e->getResponse()->getStatusCode());
            $this->assertSame(['mensaje' => 'El contrato no existe.'], $e->getResponse()->getData(true));
        }
        $this->assertSame(0, ObligacionContrato::count());
        $this->assertSame([], $this->archivos());
    }

    public function test_el_contrato_tiene_sus_obligaciones(): void
    {
        $c = $this->contrato();
        $this->crear($c);
        $this->crear($this->contrato(['n_contrato' => 'Otro']));

        $this->assertSame(1, $c->obligaciones()->count());
        $this->assertSame($c->id, (int) $c->obligaciones()->first()->contrato->id);
    }

    // ------------------------------------------------------------------ migración

    private function migracion(): object
    {
        return require database_path('migrations/2026_12_03_100027_create_obligaciones_contrato_table.php');
    }

    public function test_la_migracion_crea_la_tabla_y_su_rollback_se_detiene_con_obligaciones(): void
    {
        $columnas = collect(Schema::getColumns('obligaciones_contrato'))->keyBy('name');
        foreach (['fecha_limite', 'fecha_cumplimiento', 'observacion', 'nombre_archivo', 'ruta_archivo', 'usuario_creo_id'] as $columna) {
            $this->assertTrue($columnas[$columna]['nullable'], $columna);
        }
        foreach (['contrato_id', 'tipo', 'descripcion', 'estado'] as $columna) {
            $this->assertFalse($columnas[$columna]['nullable'], $columna);
        }
        $indices = collect(Schema::getIndexes('obligaciones_contrato'))->pluck('columns')->all();
        $this->assertContains(['contrato_id', 'estado'], $indices);
        $this->assertContains(['contrato_id', 'fecha_limite'], $indices);
        // El estado nace pendiente.
        $c = $this->contrato();
        $id = DB::table('obligaciones_contrato')->insertGetId(['contrato_id' => $c->id, 'tipo' => 'general', 'descripcion' => 'x']);
        $this->assertSame('pendiente', DB::table('obligaciones_contrato')->where('id', $id)->value('estado'));

        $migracion = $this->migracion();
        $migracion->up(); // ya migrada: no falla

        try {
            $migracion->down();
            $this->fail('El rollback debía detenerse.');
        } catch (RuntimeException $e) {
            $this->assertSame('No se puede revertir: hay obligaciones de contratos registradas, que se perderían. Restaure un respaldo.', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('obligaciones_contrato'));

        DB::table('obligaciones_contrato')->delete();
        $migracion->down();
        $migracion->down();
        $this->assertFalse(Schema::hasTable('obligaciones_contrato'));
        $migracion->up();
        $migracion->up();
        $this->assertTrue(Schema::hasTable('obligaciones_contrato'));
    }

    public function test_las_obligaciones_caen_con_el_contrato_y_el_usuario_queda_en_null(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $usuario = User::factory()->create(['rol' => Rol::Gestor]);
        $c = $this->contrato();
        $id = $this->crear($c, [], $usuario)->json('obligacion.id');

        $usuario->delete();
        $this->assertNull(ObligacionContrato::find($id)->usuario_creo_id);

        DB::table('contratos')->where('id', $c->id)->delete();
        $this->assertSame(0, ObligacionContrato::count());
    }
}
```

En `tests/Feature/Contratacion/ContratosApiTest.php`, reemplazar (1 de 2):

```php
                'aviso_suspension' => null,
                // Fase 7C.
                'aviso_informe' => null,
                'anticipo' => true,
                'porcentaje_anticipo' => 30,
                'avance_fisico' => 10,
```

por:

```php
                'aviso_suspension' => null,
                // Fase 7C.
                'aviso_informe' => null,
                // Fase 8B: sin obligaciones.
                'aviso_obligaciones' => null,
                'obligaciones_pendientes' => 0,
                'anticipo' => true,
                'porcentaje_anticipo' => 30,
                'avance_fisico' => 10,
```

En `tests/Feature/Contratacion/ContratosApiTest.php`, reemplazar (2 de 2):

```php
        $crearDependencia($contrato);

        $this->como()->postJson(self::ELIMINAR, ['id' => $contrato->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes o pagos: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($contrato->id));
        $this->assertSame(1, AnexoContrato::count());
```

por:

```php
        $crearDependencia($contrato);

        $this->como()->postJson(self::ELIMINAR, ['id' => $contrato->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($contrato->id));
        $this->assertSame(1, AnexoContrato::count());
```

En `tests/Feature/Contratacion/ContratosBusquedaApiTest.php`, reemplazar (1 de 1):

```php
                'pagado', 'porcentaje_pagado',
                'tipo_contrato', 'proyecto', 'proceso', 'aviso_proceso', 'aviso_cierre',
                // Fase 7B: aviso de suspensión; fase 7C: aviso de informe de supervisión.
                'aviso_suspension', 'aviso_informe', 'secop_id_contrato', 'updated_at'],
            array_keys($fila),
        );
        $this->assertSame($c->id, $fila['id']);
```

por:

```php
                'pagado', 'porcentaje_pagado',
                'tipo_contrato', 'proyecto', 'proceso', 'aviso_proceso', 'aviso_cierre',
                // Fase 7B: aviso de suspensión; fase 7C: aviso de informe de supervisión.
                'aviso_suspension', 'aviso_informe',
                // Fase 8B: obligaciones vencidas y pendientes.
                'aviso_obligaciones', 'obligaciones_pendientes',
                'secop_id_contrato', 'updated_at'],
            array_keys($fila),
        );
        $this->assertSame($c->id, $fila['id']);
```

En `tests/Feature/Contratacion/InformesSupervisionApiTest.php`, reemplazar (1 de 1):

```php
        $this->crear($c, ['archivo' => $this->pdf()]);

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes o pagos: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, InformeSupervision::count());
```

por:

```php
        $this->crear($c, ['archivo' => $this->pdf()]);

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, InformeSupervision::count());
```

En `tests/Feature/Contratacion/PagosContratoApiTest.php`, reemplazar (1 de 1):

```php
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '10'])->assertCreated();

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes o pagos: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, PagoContrato::count());
```

por:

```php
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '10'])->assertCreated();

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, PagoContrato::count());
```

- [ ] **Paso 2: Comprobar que fallan**

Run: `php artisan test tests/Feature/Contratacion/ObligacionesContratoApiTest.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php tests/Feature/Contratacion/InformesSupervisionApiTest.php tests/Feature/Contratacion/PagosContratoApiTest.php`
Expected: FALLAN 54 y pasan 201. En `ObligacionesContratoApiTest` fallan las 46: el modelo `ObligacionContrato`, las rutas y la tabla aún no existen ("Class ... ObligacionContrato not found", "Failed asserting that 500 is identical to 404." y similares). En `ContratosApiTest` fallan 5: la respuesta exacta (faltan `aviso_obligaciones` y `obligaciones_pendientes`) y los 4 casos de "no se elimina un contrato con actas…", que esperan el texto nuevo que menciona las obligaciones. En `ContratosBusquedaApiTest` falla 1, la de la forma exacta de la fila. En `InformesSupervisionApiTest` y `PagosContratoApiTest` falla 1 en cada una, la de eliminar un contrato con registros, por el texto nuevo.

- [ ] **Paso 3: Implementar**

Crear `app/Http/Controllers/ObligacionContratoController.php`:

```php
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
```

Crear `app/Models/ObligacionContrato.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Obligación de un contrato (fase 8B): sin peso, no toca el avance. La escribe ObligacionesContrato. */
class ObligacionContrato extends Model
{
    public const GENERAL = 'general';
    public const ESPECIFICA = 'especifica';
    public const TIPOS = [self::GENERAL, self::ESPECIFICA];

    public const PENDIENTE = 'pendiente';
    public const CUMPLIDA = 'cumplida';
    public const NO_APLICA = 'no_aplica';
    public const ESTADOS = [self::PENDIENTE, self::CUMPLIDA, self::NO_APLICA];

    protected $table = 'obligaciones_contrato';

    protected $fillable = [
        'contrato_id', 'tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion',
        'nombre_archivo', 'ruta_archivo', 'usuario_creo_id',
    ];

    protected $attributes = [
        'estado' => self::PENDIENTE,
    ];

    protected $casts = [
        'contrato_id' => 'integer',
        'fecha_limite' => 'date',
        'fecha_cumplimiento' => 'date',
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

Crear `app/Services/Contratacion/ObligacionesContrato.php`:

```php
<?php

namespace App\Services\Contratacion;

use App\Exceptions\ReglaNegocioException;
use App\Models\Contrato;
use App\Models\ObligacionContrato;
use App\Models\User;
use App\Services\Viabilizacion\HistorialChecklist;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Obligaciones de un contrato (fase 8B): registrar, editar, eliminar, listar con su resumen, y el
 * aviso de obligaciones vencidas en el contrato y en los listados.
 *
 * Reglas:
 * - Una obligación tiene tipo (ObligacionContrato::TIPOS), descripción, fecha límite opcional
 *   (pasada o futura), estado (ObligacionContrato::ESTADOS, pendiente si no viene), fecha de
 *   cumplimiento, observación y un archivo de evidencia opcional.
 * - Con estado cumplida, la fecha de cumplimiento es obligatoria y no posterior a hoy (en
 *   config('contratacion.zona')); con otro estado se guarda null (la que venga se descarta). Con
 *   no aplica, la observación es obligatoria. Al editar se valida con lo que quedaría guardado: los
 *   campos que no vienen no cambian.
 * - No tienen peso (R13): no tocan el contrato, ni su avance físico ni el financiero, ni las
 *   actividades, el valor, la fecha fin, el estado o su updated_at.
 * - Un contrato anulado no recibe obligaciones nuevas; las que tiene se editan y eliminan en
 *   cualquier estado.
 * - Editar trae `actualizado`, el updated_at de la obligación que tenía el formulario: si ya no es
 *   el de la fila, 409. Sin cambios no cambia la versión ni deja historial. Si otra persona la
 *   eliminó entretanto, editar y eliminar responden 404 (NO_EXISTE).
 * - El archivo va a public/obligaciones_contratos con las reglas de ArchivosEnCarpeta (las de la 7C
 *   y la 8A). Reemplazarlo o quitarlo (`quitar_archivo`) borra el anterior; eliminar la obligación
 *   borra el suyo; si la transacción falla, el nuevo se borra y el anterior se conserva.
 * - Historial (entidad contrato, registrarContrato): `obligacion_registrada` con sus datos,
 *   `obligacion_editada` con solo lo que cambió (el archivo como su nombre; el estado antes y
 *   después cuando cambia) y `obligacion_eliminada` con los datos que tenía. Cada uno lleva
 *   `obligacion_id`.
 * - Una obligación está vencida si está pendiente, su fecha límite es anterior a hoy (la de hoy
 *   todavía no vence) y su contrato no está anulado ni liquidado (SIN_AVISO): en esos contratos
 *   ninguna está vencida, ni en `vencida` de cada una, ni en `resumen.vencidas`, ni en el aviso;
 *   así la pestaña, las filas, la franja y los chips cuentan lo mismo. Las pendientes sí se cuentan.
 *   La lista va primero con las pendientes (por fecha límite, las que no tienen al final), luego
 *   las cumplidas y las que no aplican (de la última actualizada a la primera).
 * - aviso(): un contrato que no está anulado ni liquidado avisa cuando tiene obligaciones vencidas:
 *   cuántas y la fecha límite más antigua. Los listados traen `aviso_obligaciones` y
 *   `obligaciones_pendientes` con una sola consulta agrupada para todas las filas, ninguna sin filas.
 *   La lista de obligaciones (listar()) y las respuestas de crear, editar y eliminar también los
 *   traen, para que la pantalla los aplique al contrato abierto.
 * - Las obligaciones impiden eliminar el contrato (ContratosService::CON_REGISTROS).
 */
final class ObligacionesContrato
{
    use ControlDeVersion;

    public const CARPETA = 'obligaciones_contratos';

    public const NO_EXISTE = 'La obligación no existe.';

    public const CONTRATO_NO_EXISTE = 'El contrato no existe.';

    public const ANULADO = 'El contrato está anulado.';

    public const DESACTUALIZADO = 'Otra persona cambió esta obligación mientras la editabas. Ciérrala y vuelve a abrirla para ver lo último.';

    public const SIN_CUMPLIMIENTO = 'Escribe cuándo se cumplió.';

    public const CUMPLIMIENTO_FUTURO = 'La fecha de cumplimiento no puede ser posterior a hoy.';

    public const SIN_OBSERVACION = 'Explica por qué no aplica.';

    /** Campos de la obligación, en el orden del historial. */
    private const CAMPOS = ['tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion'];

    private const FECHAS = ['fecha_limite', 'fecha_cumplimiento'];

    /** Estados en los que el contrato no avisa obligaciones vencidas. */
    private const SIN_AVISO = [Contrato::ANULADO, Contrato::LIQUIDADO];

    public function __construct(
        private readonly HistorialChecklist $historial,
        private readonly AvisosContratacion $avisos,
    ) {
    }

    /**
     * Las obligaciones del contrato en el orden de la lista, el resumen, y el aviso y las pendientes
     * del contrato (los de datosDeContrato(), calculados con las mismas filas).
     *
     * @return array{obligaciones: list<array<string, mixed>>, resumen: array<string, int>, aviso_obligaciones: ?array, obligaciones_pendientes: int}
     */
    public function listar(Contrato $contrato): array
    {
        $hoy = $this->hoy();
        $estado = $contrato->estado;
        $obligaciones = $contrato->obligaciones()->with('usuarioCreo:id,name')->get();
        $pendientes = $obligaciones
            ->filter(fn (ObligacionContrato $o) => $o->estado === ObligacionContrato::PENDIENTE)
            ->sortBy([
                fn ($a, $b) => ($a->fecha_limite === null) <=> ($b->fecha_limite === null),
                fn ($a, $b) => $a->fecha_limite?->format('Y-m-d') <=> $b->fecha_limite?->format('Y-m-d'),
                fn ($a, $b) => $a->id <=> $b->id,
            ]);
        $cerradas = $obligaciones
            ->reject(fn (ObligacionContrato $o) => $o->estado === ObligacionContrato::PENDIENTE)
            ->sortBy([
                fn ($a, $b) => $b->updated_at?->getTimestamp() <=> $a->updated_at?->getTimestamp(),
                fn ($a, $b) => $b->id <=> $a->id,
            ]);

        $resumen = self::resumenDe($obligaciones->map(fn (ObligacionContrato $o) => [$o->estado, $o->fecha_limite?->format('Y-m-d')]), $hoy, $estado);
        $proxima = $pendientes
            ->map(fn (ObligacionContrato $o) => $o->fecha_limite?->format('Y-m-d'))
            ->filter(fn (?string $limite) => $limite !== null && $limite < $hoy)
            ->min();

        return [
            'obligaciones' => $pendientes->concat($cerradas)->map(fn (ObligacionContrato $o) => $this->presentar($o, $hoy, $estado))->values()->all(),
            'resumen' => $resumen,
            'aviso_obligaciones' => self::aviso($estado, ['vencidas' => $resumen['vencidas'], 'proxima_vencida' => $proxima]),
            'obligaciones_pendientes' => $resumen['pendientes'],
        ];
    }

    /** @param array<string, mixed> $datos campos de CAMPOS */
    public function crear(Contrato $contrato, array $datos, ?UploadedFile $archivo, ?User $usuario): ObligacionContrato
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            return DB::transaction(function () use ($contrato, $valores, $archivo, $usuario, &$nueva) {
                // Con el contrato bloqueado: así no se elimina ni se anula mientras se registra.
                $actual = Contrato::query()->whereKey($contrato->id)->lockForUpdate()->first();
                if ($actual === null) {
                    // Otra persona lo eliminó entre la lectura del controlador y el bloqueo.
                    throw new HttpResponseException(response()->json(['mensaje' => self::CONTRATO_NO_EXISTE], 404));
                }
                if ($actual->estado === Contrato::ANULADO) {
                    throw new ReglaNegocioException(self::ANULADO);
                }
                $guardados = $this->exigirReglas([
                    ...array_fill_keys(self::CAMPOS, null),
                    'estado' => ObligacionContrato::PENDIENTE,
                    ...$valores,
                ]);

                $nueva = $archivo !== null ? $this->archivos()->guardar($archivo) : null;
                $obligacion = ObligacionContrato::create([
                    ...$guardados,
                    'contrato_id' => $actual->id,
                    'nombre_archivo' => $nueva !== null ? ArchivosEnCarpeta::nombreOriginal($archivo) : null,
                    'ruta_archivo' => $nueva,
                    'usuario_creo_id' => $usuario?->id,
                ]);
                $this->historial->registrarContrato($actual, 'obligacion_registrada', [], $this->datosDe($obligacion), $usuario);

                return $obligacion;
            });
        } catch (Throwable $e) {
            $this->archivos()->borrar($nueva);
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
    public function editar(ObligacionContrato $obligacion, array $datos, ?UploadedFile $archivo, bool $quitarArchivo, ?string $actualizado, ?User $usuario): ObligacionContrato
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            [$actual, $anterior] = DB::transaction(function () use ($obligacion, $valores, $archivo, $quitarArchivo, $actualizado, $usuario, &$nueva) {
                $actual = $this->bloquear($obligacion);
                $this->exigirVersion($actual, $actualizado, self::DESACTUALIZADO);
                $antes = $this->datosDe($actual);
                $guardados = $this->exigirReglas([...array_intersect_key($antes, array_flip(self::CAMPOS)), ...$valores]);

                $cambios = array_filter($guardados, fn ($valor, string $campo) => $valor !== $antes[$campo], ARRAY_FILTER_USE_BOTH);
                $anterior = $actual->ruta_archivo;
                $columnas = $cambios;
                if ($archivo !== null) {
                    $nueva = $this->archivos()->guardar($archivo);
                    $columnas += ['nombre_archivo' => ArchivosEnCarpeta::nombreOriginal($archivo), 'ruta_archivo' => $nueva];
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
                $id = ['obligacion_id' => $actual->id];
                $this->historial->registrarContrato(
                    $contrato,
                    'obligacion_editada',
                    [...$id, ...array_intersect_key($antes, $cambios), ...($cambiaArchivo ? ['archivo' => $antes['archivo']] : [])],
                    [...$id, ...$cambios, ...($cambiaArchivo ? ['archivo' => $actual->nombre_archivo] : [])],
                    $usuario
                );

                return [$actual, $cambiaArchivo ? $anterior : null];
            });
        } catch (Throwable $e) {
            $this->archivos()->borrar($nueva);
            throw $e;
        }

        // El anterior, solo cuando la fila ya no lo nombra.
        $this->archivos()->borrar($anterior);

        return $actual;
    }

    public function eliminar(ObligacionContrato $obligacion, ?User $usuario): Contrato
    {
        [$contrato, $ruta] = DB::transaction(function () use ($obligacion, $usuario) {
            $actual = $this->bloquear($obligacion);
            $contrato = Contrato::query()->findOrFail($actual->contrato_id);
            $this->historial->registrarContrato($contrato, 'obligacion_eliminada', $this->datosDe($actual), [], $usuario);
            $ruta = $actual->ruta_archivo;
            $actual->delete();

            return [$contrato, $ruta];
        });
        $this->archivos()->borrar($ruta);

        return $contrato;
    }

    /**
     * La obligación como la devuelve la API. `$estadoContrato` es el estado de su contrato (si no
     * viene, se lee): en uno anulado o liquidado no está vencida.
     *
     * @return array<string, mixed>
     */
    public function presentar(ObligacionContrato $obligacion, ?string $hoy = null, ?string $estadoContrato = null): array
    {
        $obligacion->loadMissing('usuarioCreo:id,name');
        $estadoContrato ??= Contrato::query()->whereKey($obligacion->contrato_id)->value('estado');
        $momento = fn (?\DateTimeInterface $valor) => $valor?->format('Y-m-d H:i:s');
        $limite = $obligacion->fecha_limite?->format('Y-m-d');

        return [
            'id' => $obligacion->id,
            'tipo' => $obligacion->tipo,
            'descripcion' => $obligacion->descripcion,
            'fecha_limite' => $limite,
            'estado' => $obligacion->estado,
            'fecha_cumplimiento' => $obligacion->fecha_cumplimiento?->format('Y-m-d'),
            'observacion' => $obligacion->observacion,
            'nombre_archivo' => $obligacion->nombre_archivo,
            'ruta_archivo' => $obligacion->ruta_archivo,
            'vencida' => self::esVencida($obligacion->estado, $limite, $hoy ?? $this->hoy(), $estadoContrato),
            'usuario_creo' => $obligacion->usuarioCreo?->name,
            'created_at' => $momento($obligacion->created_at),
            'updated_at' => $momento($obligacion->updated_at),
        ];
    }

    /**
     * Cuántas obligaciones tiene el contrato por estado, y cuántas vencidas (ninguna si está anulado
     * o liquidado): una consulta.
     *
     * @return array{total: int, pendientes: int, cumplidas: int, no_aplica: int, vencidas: int}
     */
    public function resumen(Contrato $contrato): array
    {
        $filas = DB::table('obligaciones_contrato')->where('contrato_id', $contrato->id)->get(['estado', 'fecha_limite'])
            ->map(fn ($f) => [$f->estado, $f->fecha_limite !== null ? substr((string) $f->fecha_limite, 0, 10) : null]);

        return self::resumenDe($filas, $this->hoy(), $contrato->estado);
    }

    /**
     * `aviso_obligaciones` y `obligaciones_pendientes` de un contrato (ContratosService::presentar):
     * una consulta.
     *
     * @return array{aviso_obligaciones: ?array, obligaciones_pendientes: int}
     */
    public function datosDeContrato(int $id, ?string $estado): array
    {
        $conteo = self::conteosDe([$id], $this->hoy())[$id] ?? null;

        return [
            'aviso_obligaciones' => self::aviso($estado, $conteo),
            'obligaciones_pendientes' => $conteo['pendientes'] ?? 0,
        ];
    }

    /**
     * Completa filas de contratos (con id y estado) con `aviso_obligaciones` y
     * `obligaciones_pendientes`, con una sola consulta para todas, ninguna sin filas.
     *
     * @param iterable<object> $filas
     */
    public function agregarAviso(iterable $filas): void
    {
        $filas = Collection::make($filas);
        $conteos = self::conteosDe($filas->map(fn ($f) => (int) $f->id)->unique()->values()->all(), $this->hoy());
        foreach ($filas as $fila) {
            $conteo = $conteos[(int) $fila->id] ?? null;
            $fila->aviso_obligaciones = self::aviso($fila->estado ?? null, $conteo);
            $fila->obligaciones_pendientes = $conteo['pendientes'] ?? 0;
        }
    }

    /**
     * Las obligaciones pendientes de muchos contratos, cuántas vencidas y la fecha límite vencida
     * más antigua, en una sola consulta agrupada (ninguna sin contratos). Los que no tienen
     * pendientes no aparecen.
     *
     * @param list<int> $ids
     * @return array<int, array{pendientes: int, vencidas: int, proxima_vencida: ?string}>
     */
    public static function conteosDe(array $ids, string $hoy): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('obligaciones_contrato')
            ->whereIn('contrato_id', $ids)
            ->where('estado', ObligacionContrato::PENDIENTE)
            ->groupBy('contrato_id')
            ->selectRaw(
                'contrato_id, COUNT(*) as pendientes, '
                . 'SUM(CASE WHEN fecha_limite < ? THEN 1 ELSE 0 END) as vencidas, '
                . 'MIN(CASE WHEN fecha_limite < ? THEN fecha_limite END) as proxima',
                [$hoy, $hoy]
            )
            ->get()
            ->mapWithKeys(fn ($f) => [(int) $f->contrato_id => [
                'pendientes' => (int) $f->pendientes,
                'vencidas' => (int) $f->vencidas,
                'proxima_vencida' => $f->proxima !== null ? substr((string) $f->proxima, 0, 10) : null,
            ]])
            ->all();
    }

    /**
     * El aviso de obligaciones vencidas de un contrato, o null si está anulado o liquidado o no
     * tiene vencidas.
     *
     * @param ?array{vencidas: int, proxima_vencida: ?string} $conteo el de conteosDe()
     * @return ?array{vencidas: int, proxima_vencida: string}
     */
    public static function aviso(?string $estado, ?array $conteo): ?array
    {
        if (in_array($estado, self::SIN_AVISO, true) || $conteo === null || $conteo['vencidas'] === 0) {
            return null;
        }

        return ['vencidas' => $conteo['vencidas'], 'proxima_vencida' => $conteo['proxima_vencida']];
    }

    /**
     * Pendiente con fecha límite anterior a hoy (año-mes-día), en un contrato que no está anulado ni
     * liquidado (`$estadoContrato`: el estado del contrato).
     */
    public static function esVencida(?string $estado, ?string $fechaLimite, string $hoy, ?string $estadoContrato = null): bool
    {
        return $estado === ObligacionContrato::PENDIENTE && $fechaLimite !== null && $fechaLimite < $hoy
            && ! in_array($estadoContrato, self::SIN_AVISO, true);
    }

    /**
     * @param iterable<array{0: ?string, 1: ?string}> $filas [estado, fecha límite año-mes-día]
     * @param ?string $estadoContrato el del contrato: anulado o liquidado, ninguna vencida
     * @return array{total: int, pendientes: int, cumplidas: int, no_aplica: int, vencidas: int}
     */
    private static function resumenDe(iterable $filas, string $hoy, ?string $estadoContrato): array
    {
        $resumen = ['total' => 0, 'pendientes' => 0, 'cumplidas' => 0, 'no_aplica' => 0, 'vencidas' => 0];
        foreach ($filas as [$estado, $limite]) {
            $resumen['total']++;
            match ($estado) {
                ObligacionContrato::PENDIENTE => $resumen['pendientes']++,
                ObligacionContrato::CUMPLIDA => $resumen['cumplidas']++,
                ObligacionContrato::NO_APLICA => $resumen['no_aplica']++,
                default => null,
            };
            if (self::esVencida($estado, $limite, $hoy, $estadoContrato)) {
                $resumen['vencidas']++;
            }
        }

        return $resumen;
    }

    private function hoy(): string
    {
        return $this->avisos->hoy()->toDateString();
    }

    /** Valores del pedido como quedarían guardados: textos recortados; los vacíos como null. */
    private function valores(array $datos): array
    {
        $valores = array_intersect_key($datos, array_flip(self::CAMPOS));
        foreach ($valores as $campo => $valor) {
            $texto = trim((string) $valor);
            $valores[$campo] = $texto !== '' ? $texto : null;
        }

        return $valores;
    }

    /**
     * Comprueba las reglas que dependen de varios campos sobre lo que quedaría guardado y lo
     * devuelve en el orden de CAMPOS, con la fecha de cumplimiento en null si no está cumplida.
     *
     * @param array<string, ?string> $valores todos los CAMPOS
     * @return array<string, ?string>
     */
    private function exigirReglas(array $valores): array
    {
        $valores = array_replace(array_fill_keys(self::CAMPOS, null), $valores);
        $estado = $valores['estado'];
        if ($estado !== ObligacionContrato::CUMPLIDA) {
            $valores['fecha_cumplimiento'] = null;
        }
        if ($estado === ObligacionContrato::CUMPLIDA) {
            if ($valores['fecha_cumplimiento'] === null) {
                throw ValidationException::withMessages(['fecha_cumplimiento' => self::SIN_CUMPLIMIENTO]);
            }
            if ($valores['fecha_cumplimiento'] > $this->hoy()) {
                throw ValidationException::withMessages(['fecha_cumplimiento' => self::CUMPLIMIENTO_FUTURO]);
            }
        }
        if ($estado === ObligacionContrato::NO_APLICA && $valores['observacion'] === null) {
            throw ValidationException::withMessages(['observacion' => self::SIN_OBSERVACION]);
        }

        return $valores;
    }

    /** @return array<string, mixed> la obligación para el historial y para comparar: el id, los CAMPOS y el nombre del archivo */
    private function datosDe(ObligacionContrato $obligacion): array
    {
        $datos = ['obligacion_id' => $obligacion->id];
        foreach (self::CAMPOS as $campo) {
            $valor = $obligacion->{$campo};
            $datos[$campo] = in_array($campo, self::FECHAS, true) ? $valor?->format('Y-m-d') : $valor;
        }

        return [...$datos, 'archivo' => $obligacion->nombre_archivo];
    }

    /** La obligación bloqueada; si otra persona la eliminó entretanto, 404 como el controlador. */
    private function bloquear(ObligacionContrato $obligacion): ObligacionContrato
    {
        $actual = ObligacionContrato::query()->whereKey($obligacion->id)->lockForUpdate()->first();
        if ($actual === null) {
            throw new HttpResponseException(response()->json(['mensaje' => self::NO_EXISTE], 404));
        }

        return $actual;
    }

    private function archivos(): ArchivosEnCarpeta
    {
        return new ArchivosEnCarpeta(self::CARPETA);
    }
}
```

Crear `database/migrations/2026_12_03_100027_create_obligaciones_contrato_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Obligaciones de un contrato (fase 8B): cada una tiene su tipo (general o específica), la
 * descripción, una fecha límite opcional, el estado (pendiente, cumplida o no aplica), la fecha en
 * que se cumplió (solo con cumplida), una observación (la evidencia en texto o el porqué del "no
 * aplica") y un archivo de evidencia opcional en public/obligaciones_contratos (`ruta_archivo`,
 * relativa a public/; `nombre_archivo`, el original). No tienen peso: no tocan el avance físico ni
 * el financiero del contrato. Caen con el contrato; el usuario que la registró queda en null si se
 * elimina. Nace vacía.
 */
return new class extends Migration
{
    private const TABLA = 'obligaciones_contrato';

    /** Nombre => columnas. */
    private const INDICES = [
        'obligaciones_contrato_contrato_estado_index' => ['contrato_id', 'estado'],
        'obligaciones_contrato_contrato_fecha_index' => ['contrato_id', 'fecha_limite'],
    ];

    /** Columna => [tabla, acción al eliminar]. */
    private const FORANEAS = [
        'contrato_id' => ['contratos', 'cascade'],
        'usuario_creo_id' => ['users', 'set null'],
    ];

    public function up(): void
    {
        // En MariaDB el DDL no es transaccional y Laravel agrega los índices y las claves foráneas
        // con sentencias aparte: cada paso lleva su guarda, para poder reintentar sin dejar nada
        // a medias. Los índices van antes de las claves foráneas: la del contrato los usa.
        if (! Schema::hasTable(self::TABLA)) {
            Schema::create(self::TABLA, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contrato_id');
                $table->string('tipo', 20);
                $table->text('descripcion');
                $table->date('fecha_limite')->nullable();
                $table->string('estado', 20)->default('pendiente');
                $table->date('fecha_cumplimiento')->nullable();
                $table->text('observacion')->nullable();
                $table->string('nombre_archivo')->nullable();
                $table->string('ruta_archivo')->nullable();
                $table->unsignedBigInteger('usuario_creo_id')->nullable();
                $table->timestamps();
            });
        }
        foreach (self::INDICES as $nombre => $columnas) {
            if (! $this->indice($columnas)) {
                Schema::table(self::TABLA, function (Blueprint $table) use ($columnas, $nombre) {
                    $table->index($columnas, $nombre);
                });
            }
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
            throw new RuntimeException('No se puede revertir: hay obligaciones de contratos registradas, que se perderían. Restaure un respaldo.');
        }

        // La tabla cae con sus índices y sus claves foráneas. Los archivos de la carpeta no: sin
        // filas, no queda ninguno que sea de una obligación.
        Schema::drop(self::TABLA);
    }

    private function indice(array $columnas): ?array
    {
        return collect(Schema::getIndexes(self::TABLA))
            ->first(fn ($i) => ! $i['primary'] && $i['columns'] === $columnas);
    }

    private function foranea(string $columna): ?array
    {
        return collect(Schema::getForeignKeys(self::TABLA))->first(fn ($f) => $f['columns'] === [$columna]);
    }
};
```

En `.gitignore`, reemplazar (1 de 1):

```
/public/storage
/public/informes_supervision/
/public/pagos_contratos/
/storage/*.key
/storage/pail
/vendor
```

por:

```
/public/storage
/public/informes_supervision/
/public/pagos_contratos/
/public/obligaciones_contratos/
/storage/*.key
/storage/pail
/vendor
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (1 de 2):

```php
        app(ContratosService::class)->agregarAvisoSuspension($todos);
        // Fase 7C: días sin informe de supervisión (una consulta).
        app(ContratosService::class)->agregarAvisoInforme($todos);
        // Fase 8A: lo pagado de cada contrato y de cada acta (una consulta para cada cosa).
        app(ContratosService::class)->agregarPagado($todos);
        PagosContrato::agregarPagadoActas($todos);
```

por:

```php
        app(ContratosService::class)->agregarAvisoSuspension($todos);
        // Fase 7C: días sin informe de supervisión (una consulta).
        app(ContratosService::class)->agregarAvisoInforme($todos);
        // Fase 8B: obligaciones vencidas y pendientes (una consulta).
        app(ContratosService::class)->agregarAvisoObligaciones($todos);
        // Fase 8A: lo pagado de cada contrato y de cada acta (una consulta para cada cosa).
        app(ContratosService::class)->agregarPagado($todos);
        PagosContrato::agregarPagadoActas($todos);
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (2 de 2):

```php
        app(ContratosService::class)->agregarAvisoCierre($contratos);
        app(ContratosService::class)->agregarAvisoSuspension($contratos);
        app(ContratosService::class)->agregarAvisoInforme($contratos);
        app(ContratosService::class)->agregarPagado($contratos);
        app(ContratosService::class)->agregarDetalle($contratos);
```

por:

```php
        app(ContratosService::class)->agregarAvisoCierre($contratos);
        app(ContratosService::class)->agregarAvisoSuspension($contratos);
        app(ContratosService::class)->agregarAvisoInforme($contratos);
        app(ContratosService::class)->agregarAvisoObligaciones($contratos);
        app(ContratosService::class)->agregarPagado($contratos);
        app(ContratosService::class)->agregarDetalle($contratos);
```

En `app/Models/Contrato.php`, reemplazar (1 de 1):

```php
    {
        return $this->hasMany(PagoContrato::class, 'contrato_id');
    }
}
```

por:

```php
    {
        return $this->hasMany(PagoContrato::class, 'contrato_id');
    }

    /** Fase 8B: las obligaciones (sin peso: no cuentan en ningún avance). */
    public function obligaciones(): HasMany
    {
        return $this->hasMany(ObligacionContrato::class, 'contrato_id');
    }
}
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (1 de 9):

```php
 * - Fase 8A: los pagos también impiden eliminar el contrato. presentar(), la búsqueda, el detalle y
 *   los listados por proyecto traen `pagado` y `porcentaje_pagado` (PagosContrato): en los
 *   listados, con una sola consulta para todas las filas; las actas de agregarDetalle(), `pagado`.
 */
final class ContratosService
{
```

por:

```php
 * - Fase 8A: los pagos también impiden eliminar el contrato. presentar(), la búsqueda, el detalle y
 *   los listados por proyecto traen `pagado` y `porcentaje_pagado` (PagosContrato): en los
 *   listados, con una sola consulta para todas las filas; las actas de agregarDetalle(), `pagado`.
 * - Fase 8B: las obligaciones también impiden eliminar el contrato. presentar(), la búsqueda, el
 *   detalle y los listados por proyecto traen `aviso_obligaciones` y `obligaciones_pendientes`
 *   (ObligacionesContrato): en los listados, con una sola consulta para todas las filas.
 */
final class ContratosService
{
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (2 de 9):

```php

    public const DESACTUALIZADO = 'Otra persona cambió este contrato mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const CON_REGISTROS = 'Este contrato tiene actas, actividades, modificaciones, informes o pagos: anúlalo en vez de eliminarlo.';

    public const FIN_ANTERIOR = 'La fecha de fin no puede ser anterior a la de inicio.';
```

por:

```php

    public const DESACTUALIZADO = 'Otra persona cambió este contrato mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const CON_REGISTROS = 'Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.';

    public const FIN_ANTERIOR = 'La fecha de fin no puede ser anterior a la de inicio.';
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (3 de 9):

```php
        private readonly ExpedientesContratacion $expedientes,
        private readonly AvisosContratacion $avisosContratacion,
        private readonly InformesSupervision $informes,
    ) {
    }
```

por:

```php
        private readonly ExpedientesContratacion $expedientes,
        private readonly AvisosContratacion $avisosContratacion,
        private readonly InformesSupervision $informes,
        private readonly ObligacionesContrato $obligaciones,
    ) {
    }
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (4 de 9):

```php
                || $actual->actividades()->exists()
                || $actual->modificaciones()->exists()
                || $actual->informesSupervision()->exists()
                || $actual->pagos()->exists();
            if ($conRegistros) {
                throw new ReglaNegocioException(self::CON_REGISTROS);
            }
```

por:

```php
                || $actual->actividades()->exists()
                || $actual->modificaciones()->exists()
                || $actual->informesSupervision()->exists()
                || $actual->pagos()->exists()
                || $actual->obligaciones()->exists();
            if ($conRegistros) {
                throw new ReglaNegocioException(self::CON_REGISTROS);
            }
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (5 de 9):

```php
            ),
            // Fase 7C: días sin informe de supervisión (una consulta si está en ejecución).
            'aviso_informe' => $this->informes->avisoDe($contrato),
            'anticipo' => (bool) $contrato->anticipo,
            'porcentaje_anticipo' => $this->entero($contrato->porcentaje_anticipo),
            'avance_fisico' => $this->entero($contrato->avance_fisico),
```

por:

```php
            ),
            // Fase 7C: días sin informe de supervisión (una consulta si está en ejecución).
            'aviso_informe' => $this->informes->avisoDe($contrato),
            // Fase 8B: obligaciones vencidas y pendientes (una consulta).
            ...$this->obligaciones->datosDeContrato($contrato->id, $contrato->estado),
            'anticipo' => (bool) $contrato->anticipo,
            'porcentaje_anticipo' => $this->entero($contrato->porcentaje_anticipo),
            'avance_fisico' => $this->entero($contrato->avance_fisico),
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (6 de 9):

```php
        PagosContrato::agregarPagado($filas);
    }

    /**
     * Lo que avisa el proceso de un contrato en el módulo Contratos: null si no tiene etapas
     * vencidas, ni el cierre vencido, ni está sin actualización.
```

por:

```php
        PagosContrato::agregarPagado($filas);
    }

    /**
     * Completa las filas de contratos de los listados (consultas con DB::table que traen el id y el
     * estado) con `aviso_obligaciones` y `obligaciones_pendientes` (ObligacionesContrato): una sola
     * consulta para todas las filas, ninguna sin filas.
     *
     * @param iterable<object> $filas
     */
    public function agregarAvisoObligaciones(iterable $filas): void
    {
        $this->obligaciones->agregarAviso($filas);
    }

    /**
     * Lo que avisa el proceso de un contrato en el módulo Contratos: null si no tiene etapas
     * vencidas, ni el cierre vencido, ni está sin actualización.
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (7 de 9):

```php
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);
        $this->agregarPagado($filas);

        return $filas->map(fn ($f) => [
```

por:

```php
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);
        $this->agregarAvisoObligaciones($filas);
        $this->agregarPagado($filas);

        return $filas->map(fn ($f) => [
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (8 de 9):

```php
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

por:

```php
            'aviso_cierre' => $f->aviso_cierre,
            'aviso_suspension' => $f->aviso_suspension,
            'aviso_informe' => $f->aviso_informe,
            'aviso_obligaciones' => $f->aviso_obligaciones,
            'obligaciones_pendientes' => $f->obligaciones_pendientes,
            'secop_id_contrato' => $f->secop_id_contrato,
            'updated_at' => $f->updated_at,
        ])->all();
    }

    /**
     * El contrato con la misma forma que un elemento de GET /listarContratos (con `aviso_proceso`, `aviso_cierre`, `aviso_suspension`, `aviso_informe`, `aviso_obligaciones` y `obligaciones_pendientes`),
     * más `proyecto_nombre`, o null si no existe.
     */
    public function detalle(int $id): ?object
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (9 de 9):

```php
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);
        $this->agregarPagado($filas);
        $this->agregarDetalle($filas);
```

por:

```php
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);
        $this->agregarAvisoObligaciones($filas);
        $this->agregarPagado($filas);
        $this->agregarDetalle($filas);
```

En `routes/contratacion.php`, reemplazar (1 de 3):

```php

use App\Http\Controllers\ContratoController;
use App\Http\Controllers\InformeSupervisionController;
use App\Http\Controllers\PagoContratoController;
use App\Http\Controllers\ProcesoContratacionController;
use App\Http\Controllers\SecopController;
```

por:

```php

use App\Http\Controllers\ContratoController;
use App\Http\Controllers\InformeSupervisionController;
use App\Http\Controllers\ObligacionContratoController;
use App\Http\Controllers\PagoContratoController;
use App\Http\Controllers\ProcesoContratacionController;
use App\Http\Controllers\SecopController;
```

En `routes/contratacion.php`, reemplazar (2 de 3):

```php
Route::get('/contratos/{contrato}/pagos', [PagoContratoController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.pagos.index');

// Vista "Contratación" del tablero: todos los procesos, con filtros. El tablero del SPA es
// /dashboard?vista=contratacion: esta ruta no coincide con ninguna del SPA.
```

por:

```php
Route::get('/contratos/{contrato}/pagos', [PagoContratoController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.pagos.index');
// Obligaciones del contrato y su resumen (fase 8B). Ruta de API bajo /GestPro.
Route::get('/contratos/{contrato}/obligaciones', [ObligacionContratoController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.obligaciones.index');

// Vista "Contratación" del tablero: todos los procesos, con filtros. El tablero del SPA es
// /dashboard?vista=contratacion: esta ruta no coincide con ninguna del SPA.
```

En `routes/contratacion.php`, reemplazar (3 de 3):

```php
    Route::delete('/pagos-contrato/{pago}', [PagoContratoController::class, 'destroy'])
        ->whereNumber('pago')
        ->name('pagos-contrato.destroy');
});

// SECOP II (datos abiertos): consultar para importar contratos. Administrador o Gestor, con
```

por:

```php
    Route::delete('/pagos-contrato/{pago}', [PagoContratoController::class, 'destroy'])
        ->whereNumber('pago')
        ->name('pagos-contrato.destroy');

    // Obligaciones (fase 8B): registrar, editar (POST: puede traer el archivo) y eliminar.
    Route::post('/contratos/{contrato}/obligaciones', [ObligacionContratoController::class, 'store'])
        ->whereNumber('contrato')
        ->name('contratos.obligaciones.store');
    Route::post('/obligaciones-contrato/{obligacion}', [ObligacionContratoController::class, 'update'])
        ->whereNumber('obligacion')
        ->name('obligaciones-contrato.update');
    Route::delete('/obligaciones-contrato/{obligacion}', [ObligacionContratoController::class, 'destroy'])
        ->whereNumber('obligacion')
        ->name('obligaciones-contrato.destroy');
});

// SECOP II (datos abiertos): consultar para importar contratos. Administrador o Gestor, con
```

- [ ] **Paso 4: Comprobar que pasan**

Run: `php artisan test tests/Feature/Contratacion/ObligacionesContratoApiTest.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php tests/Feature/Contratacion/InformesSupervisionApiTest.php tests/Feature/Contratacion/PagosContratoApiTest.php`
Expected: pasan todas.

Run: `php artisan test`
Expected: 1555 passed.

- [ ] **Paso 5: Commit**

```bash
git add app/Http/Controllers/ObligacionContratoController.php app/Models/ObligacionContrato.php app/Services/Contratacion/ObligacionesContrato.php database/migrations/2026_12_03_100027_create_obligaciones_contrato_table.php tests/Feature/Contratacion/ObligacionesContratoApiTest.php .gitignore app/Http/Controllers/ProyectoController.php app/Models/Contrato.php app/Services/Contratacion/ContratosService.php routes/contratacion.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php tests/Feature/Contratacion/InformesSupervisionApiTest.php tests/Feature/Contratacion/PagosContratoApiTest.php
git commit -m "feat: contract obligations API (migration 28)"
```

---

### Tarea 3: Pestaña de obligaciones en el contrato

La pestaña "Obligaciones (N)" del editor (`ObligacionesContrato.jsx`) con la lista (pendientes primero, vencidas resaltadas), filtros por estado, "Agregar obligación", "Marcar cumplida", editar y eliminar, y su diálogo (errores por campo, 409 y 404, cerrojo contra doble envío); la franja de obligaciones vencidas en la información del contrato y el chip "N obligaciones vencidas" en el módulo Contratos, la lista de Parámetros y la ficha del proyecto; las franjas del contrato abierto se actualizan al terminar, liquidar, suspender o reiniciar. Las utilidades puras, en `utils/obligacionesContrato.js`, con pruebas Vitest.

**Files:**
- Create: `resources/js/components/contratos/ObligacionesContrato.jsx`
- Create: `resources/js/utils/obligacionesContrato.js`
- Test (create): `resources/js/utils/obligacionesContrato.test.js`
- Modify: `resources/css/Contratacion.css`
- Modify: `resources/js/components/FichaProyecto.jsx`
- Modify: `resources/js/components/contratos/ContratoEditor.jsx`
- Modify: `resources/js/components/contratos/ContratosModulo.jsx`
- Modify: `resources/js/components/contratos/ContratosProyecto.jsx`
- Modify: `resources/js/utils/contratos.js`
- Test: `resources/js/utils/contratos.test.js`

- [ ] **Paso 1: Escribir las pruebas que fallan**

Crear `resources/js/utils/obligacionesContrato.test.js`:

```js
import { readFileSync } from 'node:fs';
import { describe, it, expect } from 'vitest';
import {
    CAMPOS_OBLIGACION,
    ESTADOS_OBLIGACION,
    EXTENSIONES_ARCHIVO,
    FILTROS_OBLIGACIONES,
    MENSAJES_OBLIGACION,
    NOTA_SIN_PESO,
    TIPOS_OBLIGACION,
    ayudaFranjaObligaciones,
    cambianObligacionesContrato,
    cambiarEstadoObligacion,
    camposParaEnviar,
    contratoConObligaciones,
    contratoTrasObligacion,
    datosContratoDeObligaciones,
    datosObligacion,
    erroresObligacion,
    esObligacionInexistente,
    esVencida,
    etiquetaAccionObligacion,
    etiquetaEstadoObligacion,
    etiquetaPestanaObligaciones,
    etiquetaTipoObligacion,
    filtrarObligaciones,
    filtroTrasGuardar,
    formularioObligacion,
    obligacionVacia,
    ordenarObligaciones,
    resumenObligaciones,
    textoAvisoObligaciones,
    textoFechaObligacion,
    textoFiltroObligaciones,
    textoFranjaObligaciones,
    textoPestanaObligaciones,
    textoVencidasPestana,
} from './obligacionesContrato';

const HOY = '2026-12-03';
const leer = (ruta) => readFileSync(new URL(ruta, import.meta.url), 'utf8');

const OBLIGACION = {
    id: 4,
    tipo: 'especifica',
    descripcion: 'Entregar el plan de manejo de tráfico.',
    fecha_limite: '2026-11-20',
    estado: 'pendiente',
    fecha_cumplimiento: null,
    observacion: null,
    nombre_archivo: 'pmt.pdf',
    ruta_archivo: 'obligaciones_contratos/1764_abc.pdf',
    vencida: true,
    usuario_creo: 'Ana',
    created_at: '2026-11-01 09:00:00',
    updated_at: '2026-11-02 10:30:00',
};

const valido = (cambios = {}) => ({ ...formularioObligacion(OBLIGACION, HOY), ...cambios });
const archivo = (nombre, tamano = 1000) => ({ name: nombre, size: tamano });

describe('los tipos y los estados', () => {
    it('son los de ObligacionContrato, con sus etiquetas', () => {
        const modelo = leer('../../../app/Models/ObligacionContrato.php');
        const valor = (nombre) => modelo.match(new RegExp(`const ${nombre} = '([a-z_]+)'`))[1];
        expect(TIPOS_OBLIGACION.map(([v]) => v)).toEqual([valor('GENERAL'), valor('ESPECIFICA')]);
        expect(TIPOS_OBLIGACION.map(([, e]) => e)).toEqual(['General', 'Específica']);
        expect(ESTADOS_OBLIGACION.map(([v]) => v)).toEqual([valor('PENDIENTE'), valor('CUMPLIDA'), valor('NO_APLICA')]);
        expect(ESTADOS_OBLIGACION.map(([, e]) => e)).toEqual(['Pendiente', 'Cumplida', 'No aplica']);
    });

    it('dan la etiqueta, o una raya sin valor', () => {
        expect(etiquetaTipoObligacion('general')).toBe('General');
        expect(etiquetaTipoObligacion('especifica')).toBe('Específica');
        expect(etiquetaTipoObligacion(null)).toBe('—');
        expect(etiquetaEstadoObligacion('no_aplica')).toBe('No aplica');
        expect(etiquetaEstadoObligacion('cumplida')).toBe('Cumplida');
        expect(etiquetaEstadoObligacion('otro')).toBe('otro');
    });
});

describe('los mensajes', () => {
    it('son los del servicio y del controlador', () => {
        const servicio = leer('../../../app/Services/Contratacion/ObligacionesContrato.php');
        const controlador = leer('../../../app/Http/Controllers/ObligacionContratoController.php');
        const constante = (nombre) => servicio.match(new RegExp(`const ${nombre} = '([^']+)'`))[1];
        const regla = (clave) => controlador.match(new RegExp(`'${clave.replace('.', '\\.')}' => '([^']+)'`))[1];
        expect(MENSAJES_OBLIGACION.sinCumplimiento).toBe(constante('SIN_CUMPLIMIENTO'));
        expect(MENSAJES_OBLIGACION.cumplimientoFuturo).toBe(constante('CUMPLIMIENTO_FUTURO'));
        expect(MENSAJES_OBLIGACION.sinObservacion).toBe(constante('SIN_OBSERVACION'));
        expect(MENSAJES_OBLIGACION.sinTipo).toBe(regla('tipo.required'));
        expect(MENSAJES_OBLIGACION.sinTipo).toBe(regla('tipo.in'));
        expect(MENSAJES_OBLIGACION.sinDescripcion).toBe(regla('descripcion.required'));
        expect(MENSAJES_OBLIGACION.descripcionLarga).toBe(regla('descripcion.max'));
        expect(MENSAJES_OBLIGACION.sinEstado).toBe(regla('estado.in'));
        expect(MENSAJES_OBLIGACION.observacionLarga).toBe(regla('observacion.max'));
        expect(MENSAJES_OBLIGACION.archivoTipo).toBe(regla('archivo.mimes'));
        expect(MENSAJES_OBLIGACION.archivoGrande).toBe(regla('archivo.max'));
    });

    it('las extensiones del archivo son las del controlador', () => {
        const controlador = leer('../../../app/Http/Controllers/ObligacionContratoController.php');
        expect(controlador).toContain(`'extensions:${EXTENSIONES_ARCHIVO.join(',')}'`);
    });
});

describe('el formulario', () => {
    it('vacío: pendiente, sin tipo ni fechas', () => {
        expect(obligacionVacia()).toEqual({
            tipo: '', descripcion: '', fecha_limite: '', estado: 'pendiente', fecha_cumplimiento: '', observacion: '',
            archivo: null, quitar_archivo: false,
        });
        expect(formularioObligacion(null, HOY)).toEqual(obligacionVacia());
    });

    it('desde una obligación toma sus datos (fechas sin hora, nulos como texto vacío)', () => {
        expect(formularioObligacion({ ...OBLIGACION, fecha_limite: '2026-11-20 00:00:00' }, HOY)).toEqual({
            tipo: 'especifica', descripcion: 'Entregar el plan de manejo de tráfico.', fecha_limite: '2026-11-20', estado: 'pendiente',
            fecha_cumplimiento: '', observacion: '', archivo: null, quitar_archivo: false,
        });
    });

    it('"Marcar cumplida" abre con estado cumplida y la fecha de hoy', () => {
        expect(formularioObligacion(OBLIGACION, HOY, { marcarCumplida: true })).toMatchObject({ estado: 'cumplida', fecha_cumplimiento: HOY });
    });

    it('al pasar a cumplida propone hoy si no hay fecha; al salir la conserva (no se envía)', () => {
        const pendiente = valido();
        expect(cambiarEstadoObligacion(pendiente, 'cumplida', HOY)).toMatchObject({ estado: 'cumplida', fecha_cumplimiento: HOY });
        expect(cambiarEstadoObligacion({ ...pendiente, fecha_cumplimiento: '2026-11-30' }, 'cumplida', HOY).fecha_cumplimiento).toBe('2026-11-30');
        expect(cambiarEstadoObligacion({ ...pendiente, estado: 'cumplida', fecha_cumplimiento: HOY }, 'no_aplica', HOY))
            .toMatchObject({ estado: 'no_aplica', fecha_cumplimiento: HOY });
    });

    it('nombra los campos como la API', () => {
        expect(CAMPOS_OBLIGACION).toEqual(['tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion', 'archivo']);
    });
});

describe('los errores locales', () => {
    it('sin errores con un formulario válido (la fecha límite puede ser pasada o futura)', () => {
        expect(erroresObligacion(valido(), HOY)).toEqual({});
        expect(erroresObligacion(valido({ fecha_limite: '2027-06-30' }), HOY)).toEqual({});
        expect(erroresObligacion(valido({ fecha_limite: '' }), HOY)).toEqual({});
    });

    it('pide el tipo y la descripción', () => {
        expect(erroresObligacion({ ...obligacionVacia(), descripcion: '   ' }, HOY)).toEqual({
            tipo: MENSAJES_OBLIGACION.sinTipo,
            descripcion: MENSAJES_OBLIGACION.sinDescripcion,
        });
        expect(erroresObligacion(valido({ tipo: 'otro' }), HOY)).toEqual({ tipo: MENSAJES_OBLIGACION.sinTipo });
        expect(erroresObligacion(valido({ estado: 'otro' }), HOY)).toEqual({ estado: MENSAJES_OBLIGACION.sinEstado });
    });

    it('cumplida: pide la fecha de cumplimiento, no posterior a hoy', () => {
        expect(erroresObligacion(valido({ estado: 'cumplida', fecha_cumplimiento: '' }), HOY)).toEqual({ fecha_cumplimiento: MENSAJES_OBLIGACION.sinCumplimiento });
        expect(erroresObligacion(valido({ estado: 'cumplida', fecha_cumplimiento: '2026-12-04' }), HOY)).toEqual({ fecha_cumplimiento: MENSAJES_OBLIGACION.cumplimientoFuturo });
        expect(erroresObligacion(valido({ estado: 'cumplida', fecha_cumplimiento: HOY }), HOY)).toEqual({});
    });

    it('con otro estado no mira la fecha de cumplimiento (no se envía)', () => {
        expect(erroresObligacion(valido({ estado: 'pendiente', fecha_cumplimiento: '2027-01-01' }), HOY)).toEqual({});
    });

    it('no aplica: pide la observación', () => {
        expect(erroresObligacion(valido({ estado: 'no_aplica', observacion: '  ' }), HOY)).toEqual({ observacion: MENSAJES_OBLIGACION.sinObservacion });
        expect(erroresObligacion(valido({ estado: 'no_aplica', observacion: 'El contrato no incluye esa actividad.' }), HOY)).toEqual({});
    });

    it('limita la descripción y la observación (sin contar los espacios de los extremos)', () => {
        expect(erroresObligacion(valido({ descripcion: 'x'.repeat(5001) }), HOY)).toEqual({ descripcion: MENSAJES_OBLIGACION.descripcionLarga });
        expect(erroresObligacion(valido({ descripcion: ` ${'x'.repeat(5000)} ` }), HOY)).toEqual({});
        expect(erroresObligacion(valido({ observacion: 'x'.repeat(2001) }), HOY)).toEqual({ observacion: MENSAJES_OBLIGACION.observacionLarga });
        expect(erroresObligacion(valido({ observacion: 'x'.repeat(2000) }), HOY)).toEqual({});
    });

    it('revisa el tipo y el tamaño del archivo nuevo', () => {
        expect(erroresObligacion(valido({ archivo: archivo('acta.PDF') }), HOY)).toEqual({});
        expect(erroresObligacion(valido({ archivo: archivo('programa.exe') }), HOY)).toEqual({ archivo: MENSAJES_OBLIGACION.archivoTipo });
        expect(erroresObligacion(valido({ archivo: archivo('grande.pdf', 10 * 1024 * 1024 + 1) }), HOY)).toEqual({ archivo: MENSAJES_OBLIGACION.archivoGrande });
        expect(erroresObligacion(valido({ archivo: archivo('justo.pdf', 10 * 1024 * 1024) }), HOY)).toEqual({});
    });
});

describe('lo que se envía', () => {
    it('al registrar: los campos (textos recortados) y el archivo si hay uno; sin fecha de cumplimiento si no está cumplida', () => {
        const formulario = { ...obligacionVacia(), tipo: 'general', descripcion: '  Afiliar al personal. ', fecha_limite: '2026-12-15', fecha_cumplimiento: HOY };
        expect(camposParaEnviar(formulario)).toEqual({
            tipo: 'general', descripcion: 'Afiliar al personal.', fecha_limite: '2026-12-15', estado: 'pendiente', observacion: '',
        });
        const conArchivo = archivo('a.pdf');
        expect(camposParaEnviar({ ...formulario, archivo: conArchivo }).archivo).toBe(conArchivo);
    });

    it('con cumplida va la fecha de cumplimiento', () => {
        expect(camposParaEnviar(valido({ estado: 'cumplida', fecha_cumplimiento: HOY })).fecha_cumplimiento).toBe(HOY);
    });

    it('al editar: la versión y quitar_archivo; un archivo nuevo reemplaza sin pedir quitar', () => {
        expect(camposParaEnviar(valido(), OBLIGACION)).toEqual({
            tipo: 'especifica', descripcion: 'Entregar el plan de manejo de tráfico.', fecha_limite: '2026-11-20', estado: 'pendiente', observacion: '',
            quitar_archivo: '0', actualizado: '2026-11-02 10:30:00',
        });
        expect(camposParaEnviar(valido({ quitar_archivo: true }), OBLIGACION).quitar_archivo).toBe('1');
        const nuevo = archivo('nuevo.pdf');
        const datos = camposParaEnviar(valido({ archivo: nuevo, quitar_archivo: true }), OBLIGACION);
        expect(datos.archivo).toBe(nuevo);
        expect(datos.quitar_archivo).toBe('0');
    });

    it('datosObligacion arma el FormData con los mismos campos', () => {
        const nuevo = new Blob(['%PDF'], { type: 'application/pdf' });
        const datos = datosObligacion(valido({ archivo: nuevo, estado: 'cumplida', fecha_cumplimiento: HOY }), OBLIGACION);
        expect(datos).toBeInstanceOf(FormData);
        expect(datos.get('estado')).toBe('cumplida');
        expect(datos.get('fecha_cumplimiento')).toBe(HOY);
        expect(datos.get('actualizado')).toBe('2026-11-02 10:30:00');
        expect(datos.get('archivo')).toBeInstanceOf(Blob);
        expect(datosObligacion(valido(), OBLIGACION).has('archivo')).toBe(false);
        expect(datosObligacion(valido(), OBLIGACION).has('fecha_cumplimiento')).toBe(false);
    });
});

describe('vencidas, orden y resumen', () => {
    const lista = [
        { id: 1, estado: 'cumplida', fecha_limite: '2026-11-01', updated_at: '2026-11-10 08:00:00' },
        { id: 2, estado: 'pendiente', fecha_limite: null, updated_at: '2026-11-01 08:00:00' },
        { id: 3, estado: 'pendiente', fecha_limite: '2026-12-10', updated_at: '2026-11-01 08:00:00' },
        { id: 4, estado: 'pendiente', fecha_limite: '2026-11-20', updated_at: '2026-11-01 08:00:00' },
        { id: 5, estado: 'no_aplica', fecha_limite: '2026-10-01', updated_at: '2026-11-20 08:00:00' },
        { id: 6, estado: 'pendiente', fecha_limite: HOY, updated_at: '2026-11-01 08:00:00' },
    ];

    it('vencida: pendiente con fecha límite anterior a hoy (la de hoy todavía no)', () => {
        expect(esVencida({ estado: 'pendiente', fecha_limite: '2026-12-02' }, HOY)).toBe(true);
        expect(esVencida({ estado: 'pendiente', fecha_limite: HOY }, HOY)).toBe(false);
        expect(esVencida({ estado: 'pendiente', fecha_limite: null }, HOY)).toBe(false);
        expect(esVencida({ estado: 'cumplida', fecha_limite: '2026-01-01' }, HOY)).toBe(false);
        expect(esVencida({ estado: 'pendiente', fecha_limite: '2026-12-02 00:00:00' }, HOY)).toBe(true);
    });

    it('ordena como la API: pendientes por fecha límite (sin fecha al final), luego las cerradas de la última actualizada a la primera', () => {
        expect(ordenarObligaciones(lista).map((o) => o.id)).toEqual([4, 6, 3, 2, 5, 1]);
        expect(lista.map((o) => o.id)).toEqual([1, 2, 3, 4, 5, 6]);
    });

    it('resume como la API', () => {
        expect(resumenObligaciones(lista, HOY)).toEqual({ total: 6, pendientes: 4, cumplidas: 1, no_aplica: 1, vencidas: 1 });
        expect(resumenObligaciones([], HOY)).toEqual({ total: 0, pendientes: 0, cumplidas: 0, no_aplica: 0, vencidas: 0 });
    });

    it('en un contrato anulado o liquidado la API marca vencida: false: ni el resumen, ni el filtro, ni la fecha la cuentan', () => {
        const delLiquidado = lista.map((o) => ({ ...o, vencida: false }));
        expect(resumenObligaciones(delLiquidado, HOY).vencidas).toBe(0);
        expect(filtrarObligaciones(delLiquidado, 'vencidas', HOY)).toEqual([]);
        expect(textoFechaObligacion(delLiquidado.find((o) => o.id === 4), HOY)).toBe('Vence el 20/11/2026');
        // El resumen de la API (vencidas 0) y el aviso (null): sin indicador en la pestaña.
        expect(textoVencidasPestana({ total: 6, pendientes: 4, vencidas: 0 }, null)).toBeNull();
    });

    it('filtra por estado (las vencidas por la marca de la API o por la fecha)', () => {
        const conMarca = lista.map((o) => ({ ...o, vencida: esVencida(o, HOY) }));
        expect(filtrarObligaciones(conMarca, 'todas', HOY).map((o) => o.id)).toEqual([1, 2, 3, 4, 5, 6]);
        expect(filtrarObligaciones(conMarca, 'pendiente', HOY).map((o) => o.id)).toEqual([2, 3, 4, 6]);
        expect(filtrarObligaciones(conMarca, 'vencidas', HOY).map((o) => o.id)).toEqual([4]);
        expect(filtrarObligaciones(lista, 'vencidas', HOY).map((o) => o.id)).toEqual([4]);
        expect(filtrarObligaciones(conMarca, 'cumplida', HOY).map((o) => o.id)).toEqual([1]);
        expect(filtrarObligaciones(conMarca, 'no_aplica', HOY).map((o) => o.id)).toEqual([5]);
        expect(filtrarObligaciones(null, 'todas', HOY)).toEqual([]);
    });

    it('los filtros con su cantidad, desde el resumen', () => {
        expect(FILTROS_OBLIGACIONES.map(([v]) => v)).toEqual(['todas', 'pendiente', 'vencidas', 'cumplida', 'no_aplica']);
        const resumen = { total: 6, pendientes: 4, cumplidas: 1, no_aplica: 1, vencidas: 1 };
        expect(FILTROS_OBLIGACIONES.map(([v]) => textoFiltroObligaciones(v, resumen))).toEqual([
            'Todas (6)', 'Pendientes (4)', 'Vencidas (1)', 'Cumplidas (1)', 'No aplica (1)',
        ]);
        expect(textoFiltroObligaciones('todas', null)).toBe('Todas');
    });
});

describe('los textos', () => {
    it('la fecha de cada obligación: venció, vence, cumplida o sin fecha', () => {
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: '2026-11-20', vencida: true }, HOY)).toBe('Venció el 20/11/2026');
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: '2026-11-20' }, HOY)).toBe('Venció el 20/11/2026');
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: HOY }, HOY)).toBe('Vence hoy');
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: '2026-12-10' }, HOY)).toBe('Vence el 10/12/2026');
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: null }, HOY)).toBe('Sin fecha límite');
        expect(textoFechaObligacion({ estado: 'cumplida', fecha_limite: '2026-11-20', fecha_cumplimiento: '2026-11-25' }, HOY)).toBe('Cumplida el 25/11/2026');
        expect(textoFechaObligacion({ estado: 'no_aplica', fecha_limite: '2026-11-20' }, HOY)).toBe('Fecha límite: 20/11/2026');
        expect(textoFechaObligacion({ estado: 'no_aplica', fecha_limite: null }, HOY)).toBe('Sin fecha límite');
    });

    it('el chip de las listas: "N obligaciones vencidas"', () => {
        expect(textoAvisoObligaciones({ vencidas: 2, proxima_vencida: '2026-11-05' })).toBe('2 obligaciones vencidas');
        expect(textoAvisoObligaciones({ vencidas: 1, proxima_vencida: '2026-11-05' })).toBe('1 obligación vencida');
        expect(textoAvisoObligaciones({ vencidas: 0 })).toBeNull();
        expect(textoAvisoObligaciones(null)).toBeNull();
        expect(textoAvisoObligaciones({})).toBeNull();
    });

    it('la franja del contrato, con la más antigua', () => {
        expect(textoFranjaObligaciones({ vencidas: 2, proxima_vencida: '2026-11-05' })).toBe('2 obligaciones vencidas: la más antigua venció el 05/11/2026');
        expect(textoFranjaObligaciones({ vencidas: 1, proxima_vencida: '2026-11-05' })).toBe('1 obligación vencida: venció el 05/11/2026');
        expect(textoFranjaObligaciones({ vencidas: 3, proxima_vencida: null })).toBe('3 obligaciones vencidas');
        expect(textoFranjaObligaciones(null)).toBeNull();
    });

    it('la ayuda de la franja, en singular con una sola vencida', () => {
        expect(ayudaFranjaObligaciones({ vencidas: 1, proxima_vencida: '2026-11-05' }))
            .toBe('Revísala en la pestaña «Obligaciones»: márcala cumplida o explica por qué no aplica.');
        expect(ayudaFranjaObligaciones({ vencidas: 2, proxima_vencida: '2026-11-05' }))
            .toBe('Revísalas en la pestaña «Obligaciones»: márcalas cumplidas o explica por qué no aplican.');
        expect(ayudaFranjaObligaciones(null)).toBeNull();
        expect(ayudaFranjaObligaciones({ vencidas: 0 })).toBeNull();
    });

    it('la pestaña: el total y las vencidas', () => {
        expect(textoPestanaObligaciones({ total: 5, vencidas: 2 })).toBe('Obligaciones (5)');
        expect(textoPestanaObligaciones(null)).toBe('Obligaciones');
        // Mientras la lista no carga, las pendientes del contrato.
        expect(textoPestanaObligaciones(null, 3)).toBe('Obligaciones (3 pendientes)');
        expect(textoPestanaObligaciones(null, 1)).toBe('Obligaciones (1 pendiente)');
        expect(textoPestanaObligaciones(null, 0)).toBe('Obligaciones');
        expect(textoPestanaObligaciones(null, undefined)).toBe('Obligaciones');
        // Con la lista, el total (aunque el contrato traiga pendientes).
        expect(textoPestanaObligaciones({ total: 5, vencidas: 2 }, 3)).toBe('Obligaciones (5)');
        expect(textoVencidasPestana({ total: 5, vencidas: 2 })).toBe('2 vencidas');
        expect(textoVencidasPestana({ total: 5, vencidas: 1 })).toBe('1 vencida');
        expect(textoVencidasPestana({ total: 5, vencidas: 0 })).toBeNull();
        // Sin la lista todavía, por el aviso del contrato.
        expect(textoVencidasPestana(null, { vencidas: 3, proxima_vencida: '2026-11-01' })).toBe('3 vencidas');
        expect(textoVencidasPestana(null, null)).toBeNull();
    });

    it('el nombre accesible de la pestaña, con el número y el indicador separados', () => {
        expect(etiquetaPestanaObligaciones({ total: 3, vencidas: 2 })).toBe('Obligaciones, 3 en total, 2 vencidas');
        expect(etiquetaPestanaObligaciones({ total: 1, vencidas: 1 })).toBe('Obligaciones, 1 en total, 1 vencida');
        expect(etiquetaPestanaObligaciones({ total: 4, vencidas: 0 })).toBe('Obligaciones, 4 en total');
        expect(etiquetaPestanaObligaciones(null, 2, { vencidas: 1, proxima_vencida: '2026-11-05' })).toBe('Obligaciones, 2 pendientes, 1 vencida');
        expect(etiquetaPestanaObligaciones(null, 1, null)).toBe('Obligaciones, 1 pendiente');
        expect(etiquetaPestanaObligaciones(null, 0, null)).toBe('Obligaciones');
        // Con la lista, el aviso no cuenta: manda el resumen.
        expect(etiquetaPestanaObligaciones({ total: 2, vencidas: 0 }, 2, { vencidas: 1 })).toBe('Obligaciones, 2 en total');
    });

    it('el nombre accesible de las acciones de cada fila lleva la descripción recortada', () => {
        expect(etiquetaAccionObligacion('Marcar cumplida', OBLIGACION)).toBe('Marcar cumplida: «Entregar el plan de manejo de tráfico.»');
        expect(etiquetaAccionObligacion('Editar obligación', { descripcion: '  Afiliar  ' })).toBe('Editar obligación: «Afiliar»');
        const larga = { descripcion: `${'palabra '.repeat(20)}final` };
        const etiqueta = etiquetaAccionObligacion('Eliminar obligación', larga);
        expect(etiqueta.startsWith('Eliminar obligación: «palabra')).toBe(true);
        expect(etiqueta.endsWith('…»')).toBe(true);
        expect(etiqueta.length).toBeLessThan(90);
        expect(etiquetaAccionObligacion('Eliminar obligación', { descripcion: '' })).toBe('Eliminar obligación');
        expect(etiquetaAccionObligacion('Eliminar obligación', null)).toBe('Eliminar obligación');
    });

    it('la nota de que no tienen peso', () => {
        expect(NOTA_SIN_PESO).toBe('Las obligaciones no tienen peso: no cambian el avance físico, que se mide con las actividades.');
    });
});

describe('el contrato abierto tras un cambio', () => {
    it('toma el aviso y las pendientes de la respuesta; la versión no cambia', () => {
        const abierto = { id: 3, updated_at: 'v1', aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-05' }, obligaciones_pendientes: 2 };
        expect(contratoTrasObligacion(abierto, null, { total: 2, pendientes: 1, cumplidas: 1, no_aplica: 0, vencidas: 0 })).toEqual({
            id: 3, updated_at: 'v1', aviso_obligaciones: null, obligaciones_pendientes: 1,
        });
        expect(contratoTrasObligacion(abierto, undefined, undefined)).toEqual({
            id: 3, updated_at: 'v1', aviso_obligaciones: null, obligaciones_pendientes: 2,
        });
    });
});

describe('el contrato abierto tras recargar la lista', () => {
    const abierto = { id: 3, updated_at: 'v1', aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-05' }, obligaciones_pendientes: 2 };

    it('toma de la respuesta del GET el aviso y las pendientes', () => {
        expect(datosContratoDeObligaciones({ obligaciones: [], resumen: {}, aviso_obligaciones: null, obligaciones_pendientes: 0 }))
            .toEqual({ aviso_obligaciones: null, obligaciones_pendientes: 0 });
        expect(datosContratoDeObligaciones({ aviso_obligaciones: { vencidas: 2, proxima_vencida: '2026-10-01' }, obligaciones_pendientes: '3' }))
            .toEqual({ aviso_obligaciones: { vencidas: 2, proxima_vencida: '2026-10-01' }, obligaciones_pendientes: 3 });
        // Una respuesta sin esos campos no cambia nada.
        expect(datosContratoDeObligaciones({ obligaciones: [], resumen: {} })).toBeNull();
        expect(datosContratoDeObligaciones(null)).toBeNull();
    });

    it('los aplica sin tocar la versión, y dice si cambian', () => {
        const datos = { aviso_obligaciones: null, obligaciones_pendientes: 1 };
        expect(contratoConObligaciones(abierto, datos)).toEqual({ id: 3, updated_at: 'v1', aviso_obligaciones: null, obligaciones_pendientes: 1 });
        expect(contratoConObligaciones(abierto, null)).toBe(abierto);
        expect(cambianObligacionesContrato(abierto, datos)).toBe(true);
        expect(cambianObligacionesContrato(abierto, { aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-05' }, obligaciones_pendientes: 2 })).toBe(false);
        expect(cambianObligacionesContrato(abierto, { aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-04' }, obligaciones_pendientes: 2 })).toBe(true);
        expect(cambianObligacionesContrato({ id: 3 }, { aviso_obligaciones: null, obligaciones_pendientes: 0 })).toBe(false);
        expect(cambianObligacionesContrato(abierto, null)).toBe(false);
        expect(cambianObligacionesContrato(null, datos)).toBe(false);
    });
});

describe('el filtro tras guardar', () => {
    it('vuelve a "Todas" si la obligación guardada no pasa el filtro activo', () => {
        const cumplida = { ...OBLIGACION, estado: 'cumplida', fecha_cumplimiento: HOY, vencida: false };
        expect(filtroTrasGuardar('pendiente', cumplida, HOY)).toBe('todas');
        expect(filtroTrasGuardar('vencidas', cumplida, HOY)).toBe('todas');
        expect(filtroTrasGuardar('cumplida', cumplida, HOY)).toBe('cumplida');
        expect(filtroTrasGuardar('todas', cumplida, HOY)).toBe('todas');
        expect(filtroTrasGuardar('vencidas', OBLIGACION, HOY)).toBe('vencidas');
        expect(filtroTrasGuardar('pendiente', OBLIGACION, HOY)).toBe('pendiente');
        // Sin la obligación en la respuesta, el filtro no cambia.
        expect(filtroTrasGuardar('pendiente', null, HOY)).toBe('pendiente');
    });
});

describe('la obligación que ya no existe', () => {
    it('es un 404 (otra persona la eliminó): se trata como el 409', () => {
        expect(esObligacionInexistente({ response: { status: 404, data: { mensaje: 'La obligación no existe.' } } })).toBe(true);
        expect(esObligacionInexistente({ response: { status: 409 } })).toBe(false);
        expect(esObligacionInexistente(new Error('red'))).toBe(false);
        expect(esObligacionInexistente(undefined)).toBe(false);
    });
});
```

En `resources/js/utils/contratos.test.js`, reemplazar (1 de 2):

```js
        expect(contratoTrasCierre(abierto, respuesta)).toEqual({
            ...abierto, estado: 'liquidado', fecha_terminacion_real: '2026-10-31', fecha_liquidacion: '2026-11-15',
            valor_liquidado: '1250000.50', aviso_cierre: null, updated_at: '2026-11-19T15:00:00-05:00',
        });
    });
});

describe('avisoEstadoCierreSecop', () => {
```

por:

```js
        expect(contratoTrasCierre(abierto, respuesta)).toEqual({
            ...abierto, estado: 'liquidado', fecha_terminacion_real: '2026-10-31', fecha_liquidacion: '2026-11-15',
            valor_liquidado: '1250000.50', aviso_cierre: null, updated_at: '2026-11-19T15:00:00-05:00',
            aviso_informe: null, aviso_obligaciones: null, obligaciones_pendientes: 0,
        });
    });

    it('toma también el aviso de informe, el de obligaciones y las pendientes (las franjas del contrato abierto)', () => {
        const abierto = {
            ...listado, aviso_informe: { dias: 40 }, aviso_obligaciones: { vencidas: 2, proxima_vencida: '2026-11-01' }, obligaciones_pendientes: 3,
        };
        // Terminado: sigue avisando; liquidado: el servidor ya no avisa.
        expect(contratoTrasCierre(abierto, {
            ...presentado, estado: 'terminado', aviso_informe: null, aviso_obligaciones: { vencidas: 2, proxima_vencida: '2026-11-01' }, obligaciones_pendientes: 3,
        })).toMatchObject({ aviso_informe: null, aviso_obligaciones: { vencidas: 2, proxima_vencida: '2026-11-01' }, obligaciones_pendientes: 3 });
        expect(contratoTrasCierre(abierto, { ...presentado, estado: 'liquidado', aviso_informe: null, aviso_obligaciones: null, obligaciones_pendientes: 3 }))
            .toMatchObject({ aviso_informe: null, aviso_obligaciones: null, obligaciones_pendientes: 3 });
        // Si la respuesta no los trae: null y 0, no los del contrato abierto.
        const sinDatos = { ...presentado, estado: 'liquidado' };
        delete sinDatos.aviso_informe;
        delete sinDatos.aviso_obligaciones;
        delete sinDatos.obligaciones_pendientes;
        expect(contratoTrasCierre(abierto, sinDatos)).toMatchObject({ aviso_informe: null, aviso_obligaciones: null, obligaciones_pendientes: 0 });
    });
});

describe('avisoEstadoCierreSecop', () => {
```

En `resources/js/utils/contratos.test.js`, reemplazar (2 de 2):

```js
        };
        expect(contratoTrasSuspension(abierto, respuesta)).toEqual({
            ...abierto, estado: 'en_ejecucion', fecha_fin: '2026-07-14', aviso_suspension: null, aviso_cierre: null, updated_at: '2026-11-19T15:00:00-05:00',
        });
        expect(contratoTrasSuspension(abierto, { ...respuesta, aviso_suspension: undefined, aviso_cierre: undefined }))
            .toMatchObject({ aviso_suspension: null, aviso_cierre: null });
    });

    it('al reiniciar, cierra en local la suspensión abierta con la fecha de reinicio y sus días', () => {
```

por:

```js
        };
        expect(contratoTrasSuspension(abierto, respuesta)).toEqual({
            ...abierto, estado: 'en_ejecucion', fecha_fin: '2026-07-14', aviso_suspension: null, aviso_cierre: null, updated_at: '2026-11-19T15:00:00-05:00',
            aviso_informe: null, aviso_obligaciones: null, obligaciones_pendientes: 0,
        });
        expect(contratoTrasSuspension(abierto, {
            ...respuesta, aviso_suspension: undefined, aviso_cierre: undefined, aviso_informe: undefined, aviso_obligaciones: undefined, obligaciones_pendientes: undefined,
        })).toMatchObject({ aviso_suspension: null, aviso_cierre: null, aviso_informe: null, aviso_obligaciones: null, obligaciones_pendientes: 0 });
    });

    it('toma también el aviso de informe, el de obligaciones y las pendientes (las franjas del contrato abierto)', () => {
        const abierto = { ...presentado, aviso_informe: null, aviso_obligaciones: null, obligaciones_pendientes: 1 };
        const tras = contratoTrasSuspension(abierto, {
            ...presentado, estado: 'en_ejecucion', aviso_informe: { dias: 35 }, aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-20' },
            obligaciones_pendientes: 2, updated_at: 'v2',
        }, { fecha_reinicio: '2026-11-19' });
        expect(tras).toMatchObject({
            aviso_informe: { dias: 35 }, aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-20' }, obligaciones_pendientes: 2,
        });
    });

    it('al reiniciar, cierra en local la suspensión abierta con la fecha de reinicio y sus días', () => {
```

- [ ] **Paso 2: Comprobar que fallan**

Run: `npx vitest run resources/js/utils/obligacionesContrato.test.js resources/js/utils/contratos.test.js`
Expected: FALLAN los 2 archivos: `obligacionesContrato.test.js` no carga, porque `utils/obligacionesContrato.js` aún no existe ("Cannot find module './obligacionesContrato'"); en `contratos.test.js` fallan 4 y pasan 164: las de `contratoTrasCierre` y `contratoTrasSuspension`, que ahora esperan también `aviso_informe`, `aviso_obligaciones` y `obligaciones_pendientes` del contrato presentado ("expected { … } to deeply equal { … }").

- [ ] **Paso 3: Implementar**

Crear `resources/js/components/contratos/ObligacionesContrato.jsx`:

```jsx
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { faCheck, faEdit, faPlus, faTrash } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Swal from 'sweetalert2';
import axios from '../../axios';
import { esEdicionDesactualizada } from '../../utils/contratacion';
import { erroresCierre } from '../../utils/contratos';
import { fechaHoyBogota } from '../../utils/expedienteContratacion';
import {
    ACEPTA_ARCHIVO, CAMPOS_OBLIGACION, ESTADOS_OBLIGACION, FILTROS_OBLIGACIONES, NOTA_SIN_PESO, TIPOS_OBLIGACION, ayudaFranjaObligaciones,
    cambiarEstadoObligacion, datosObligacion, erroresObligacion, esObligacionInexistente, esVencida, etiquetaAccionObligacion,
    etiquetaEstadoObligacion, etiquetaTipoObligacion, filtrarObligaciones, filtroTrasGuardar, formularioObligacion, textoFechaObligacion,
    textoFiltroObligaciones, textoFranjaObligaciones,
} from '../../utils/obligacionesContrato';
import { resumenRecortado } from '../../utils/informesSupervision';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { DialogoSecop } from './SecopContrato';
import '../../../css/Plantillas.css';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';

// La evidencia se abre como los anexos: su ruta es relativa a public/.
const urlArchivo = (ruta) => `/${ruta}`;

// El tono del chip de estado de cada obligación (las vencidas, en coral).
const TONO_ESTADO = { pendiente: 'azul', cumplida: 'verde', no_aplica: 'neutro' };

/**
 * Las obligaciones del contrato `contratoId` (GET /contratos/{id}/obligaciones): `obligaciones` y
 * `resumen` son null mientras no cargan (o sin contrato guardado); `error`, el mensaje si fallaron.
 * `cargar()` las vuelve a pedir y resuelve true si llegaron; `aplicarResumen(resumen)` pone el
 * resumen que trae una respuesta de guardar o eliminar sin esperar la recarga. Al cambiar de
 * contrato, lo del anterior se borra y su respuesta pendiente se descarta. `alCargar(data)`
 * (opcional) recibe cada respuesta que llega, con el `aviso_obligaciones` y las
 * `obligaciones_pendientes` del contrato.
 */
export const useObligacionesContrato = (contratoId, alCargar = null) => {
    const [obligaciones, setObligaciones] = useState(null);
    const [resumen, setResumen] = useState(null);
    const [error, setError] = useState(null);
    const turno = useRef(0);
    // La de este render: cargar() no cambia por ella.
    const alCargarRef = useRef(alCargar);
    alCargarRef.current = alCargar;

    const cargar = useCallback(async () => {
        if (!contratoId) return false;
        const propio = ++turno.current;
        try {
            const { data } = await axios.get(`/contratos/${contratoId}/obligaciones`);
            if (propio !== turno.current) return false;
            setObligaciones(Array.isArray(data?.obligaciones) ? data.obligaciones : []);
            setResumen(data?.resumen ?? null);
            setError(null);
            alCargarRef.current?.(data);
            return true;
        } catch (e) {
            if (propio !== turno.current) return false;
            setError(mensajeApi(e));
            return false;
        }
    }, [contratoId]);

    // `cargar` cambia con el contrato: antes de pedir las del nuevo, fuera las del anterior.
    useEffect(() => {
        ++turno.current;
        setObligaciones(null);
        setResumen(null);
        setError(null);
        cargar();
    }, [cargar]);

    const aplicarResumen = useCallback((nuevo) => { if (nuevo) setResumen(nuevo); }, []);

    return { obligaciones, resumen, error, cargar, aplicarResumen };
};

/**
 * La franja de la información del contrato cuando tiene obligaciones vencidas
 * (`aviso_obligaciones`): "2 obligaciones vencidas: la más antigua venció el …". Nada sin aviso.
 */
export const FranjaObligaciones = ({ aviso }) => {
    const texto = textoFranjaObligaciones(aviso);
    if (!texto) return null;
    return (
        <div className="ct-suspension ct-suspension-vencida" role="status">
            <strong>{texto}</strong>
            <small>{ayudaFranjaObligaciones(aviso)} {NOTA_SIN_PESO}</small>
        </div>
    );
};

/**
 * El diálogo para registrar (sin `obligacion`) o editar una obligación: tipo, descripción, fecha
 * límite, estado, fecha de cumplimiento (solo cumplida), observación (obligatoria con no aplica) y
 * la evidencia en archivo (al editar, la actual se puede quitar o reemplazar). Con
 * `marcarCumplida` empieza en cumplida con la fecha de hoy. Valida como el servidor (hoy en
 * Bogotá) y muestra junto a cada campo los errores de un 422. Un cerrojo síncrono
 * (`enviandoRef`) evita un doble envío.
 *
 * - `onGuardado(data)`: la respuesta ({ obligacion, resumen, aviso_obligaciones }).
 * - `onDesactualizado(error)`: un 409 o, al editar, un 404; quien lo pinta cierra, avisa y recarga.
 * - `onCerrar()`: Cancelar, la "×", Escape o un clic en el fondo (no mientras se guarda).
 */
export const DialogoObligacion = ({ contrato, obligacion = null, marcarCumplida = false, onGuardado, onDesactualizado, onCerrar }) => {
    const hoy = fechaHoyBogota();
    const [formulario, setFormulario] = useState(() => formularioObligacion(obligacion, hoy, { marcarCumplida }));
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
        const campo = CAMPOS_OBLIGACION.find((c) => errores[c]);
        if (campo) cuerpo.current?.querySelector(`[name="${campo}"]`)?.focus();
    }, [foco]);

    const limpiarError = (nombre) => setErrores((prev) => (prev[nombre] ? { ...prev, [nombre]: undefined } : prev));

    const cambiar = (e) => {
        const { name, value } = e.target;
        limpiarError(name);
        if (name === 'estado') {
            // El estado decide qué se pide: la fecha de cumplimiento o la observación.
            limpiarError('fecha_cumplimiento');
            limpiarError('observacion');
            setFormulario((prev) => cambiarEstadoObligacion(prev, value, hoy));
            return;
        }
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
        const locales = erroresObligacion(formulario, hoy);
        setErrores(locales);
        setGeneral(null);
        if (Object.keys(locales).length) {
            setFoco((n) => n + 1);
            return;
        }
        enviandoRef.current = true;
        setEnviando(true);
        try {
            const ruta = obligacion ? `/obligaciones-contrato/${obligacion.id}` : `/contratos/${contrato.id}/obligaciones`;
            const { data } = await axios.post(ruta, datosObligacion(formulario, obligacion), {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            onGuardado(data);
        } catch (error) {
            enviandoRef.current = false;
            setEnviando(false);
            if (esEdicionDesactualizada(error) || (obligacion && esObligacionInexistente(error))) {
                onDesactualizado(error);
                return;
            }
            // Los 422 son por campo o un `mensaje` ("El contrato está anulado.").
            const delServidor = erroresCierre(error, CAMPOS_OBLIGACION);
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
        errores[nombre] ? `obligacion-${nombre}-error` : null, nota ? `obligacion-${nombre}-nota` : null,
    ].filter(Boolean).join(' ') || undefined;

    // Un campo con su etiqueta, su nota y su error.
    const campo = (nombre, etiqueta, control, { nota = null, ancho = false } = {}) => (
        <div className={`pl-campo${ancho ? ' ct-cierre-ancho' : ''}`}>
            <label htmlFor={`obligacion-${nombre}`}>{etiqueta}</label>
            {React.cloneElement(control, {
                id: `obligacion-${nombre}`,
                name: nombre,
                value: formulario[nombre] ?? '',
                onChange: cambiar,
                disabled: enviando,
                'aria-invalid': Boolean(errores[nombre]),
                'aria-describedby': describir(nombre, nota),
            })}
            {nota && <small id={`obligacion-${nombre}-nota`} className="ct-secop-nota">{nota}</small>}
            {errores[nombre] && <small id={`obligacion-${nombre}-error`} className="ct-error-campo" role="alert">{errores[nombre]}</small>}
        </div>
    );

    const cumplida = formulario.estado === 'cumplida';
    const noAplica = formulario.estado === 'no_aplica';
    const conArchivoActual = Boolean(obligacion?.ruta_archivo);
    const notaArchivo = 'PDF, Word, Excel o una imagen JPG o PNG, hasta 10 MB.';
    let titulo = 'Agregar una obligación';
    if (obligacion) titulo = marcarCumplida ? 'Marcar la obligación como cumplida' : 'Editar la obligación';

    return (
        <DialogoSecop titulo={titulo} etiqueta={`Contrato ${contrato?.n_contrato || 'sin número'}`} estrecho onCerrar={cerrar}>
            <form ref={cuerpo} className="ct-cierre-formulario" onSubmit={enviar} noValidate>
                <p className="contrato-nota ct-cierre-explicacion">
                    {NOTA_SIN_PESO} El cambio queda en el historial del contrato.
                </p>
                {general && <p className="pl-error ct-cierre-explicacion" role="alert">{general}</p>}
                {campo('tipo', 'Tipo *', (
                    <select>
                        <option value="">Elige…</option>
                        {TIPOS_OBLIGACION.map(([valor, etiqueta]) => <option key={valor} value={valor}>{etiqueta}</option>)}
                    </select>
                ))}
                {campo('fecha_limite', 'Fecha límite (opcional)', <input type="date" />, {
                    nota: 'Si pasa y sigue pendiente, el contrato avisa que está vencida.',
                })}
                {campo('descripcion', 'Obligación *', (
                    <textarea rows="3" maxLength={5000} placeholder="Qué debe hacer el contratista" />
                ), { ancho: true })}
                {campo('estado', 'Estado *', (
                    <select>
                        {ESTADOS_OBLIGACION.map(([valor, etiqueta]) => <option key={valor} value={valor}>{etiqueta}</option>)}
                    </select>
                ))}
                {cumplida && campo('fecha_cumplimiento', 'Fecha de cumplimiento *', <input type="date" max={hoy} />)}
                {campo('observacion', noAplica ? 'Por qué no aplica *' : 'Observación (opcional)', (
                    <textarea
                        rows="3"
                        maxLength={2000}
                        placeholder={noAplica ? 'Explica por qué esta obligación no aplica' : 'La evidencia del cumplimiento o una nota'}
                    />
                ), { ancho: true })}

                <div className="pl-campo ct-cierre-ancho">
                    <label htmlFor="obligacion-archivo">
                        {conArchivoActual && !formulario.quitar_archivo ? 'Reemplazar la evidencia (opcional)' : 'Evidencia en archivo (opcional)'}
                    </label>
                    {conArchivoActual && (
                        <div className="ct-informe-archivo-actual">
                            {formulario.quitar_archivo ? (
                                <span>Se quitará <strong>{obligacion.nombre_archivo || 'el archivo'}</strong> al guardar.</span>
                            ) : (
                                <span>
                                    Evidencia actual:{' '}
                                    <a href={urlArchivo(obligacion.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                        {obligacion.nombre_archivo || 'ver archivo'}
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
                        id="obligacion-archivo"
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
                    <small id="obligacion-archivo-nota" className="ct-secop-nota">{notaArchivo}</small>
                    {errores.archivo && <small id="obligacion-archivo-error" className="ct-error-campo" role="alert">{errores.archivo}</small>}
                </div>

                <div className="pl-formulario-acciones ct-cierre-ancho">
                    <button type="button" className="gp-boton" onClick={cerrar} disabled={enviando}>Cancelar</button>
                    <button type="submit" className="gp-boton gp-boton-primario" disabled={enviando}>
                        {enviando ? 'Guardando…' : (obligacion ? 'Guardar cambios' : 'Agregar obligación')}
                    </button>
                </div>
            </form>
        </DialogoSecop>
    );
};

// La descripción de una fila: recortada, con "Ver más" / "Ver menos" si no cabe.
const TextoLargo = ({ texto }) => {
    const [abierto, setAbierto] = useState(false);
    const corto = resumenRecortado(texto, 180);
    return (
        <span className="ct-informe-resumen">
            {abierto || !corto.recortado ? String(texto ?? '').trim() : corto.texto}
            {corto.recortado && (
                <button type="button" className="ct-informe-ver-mas" onClick={() => setAbierto((v) => !v)} aria-expanded={abierto}>
                    {abierto ? 'Ver menos' : 'Ver más'}
                </button>
            )}
        </span>
    );
};

/**
 * La pestaña «Obligaciones» de un contrato guardado: la nota de que no tienen peso, los filtros por
 * estado (con su cantidad), la lista (pendientes primero; las vencidas resaltadas con "Venció el
 * …") y, con `puedeEditar`, agregar (salvo un contrato anulado), editar, eliminar y "Marcar
 * cumplida" en las pendientes. Quien la pinta tiene la lista (useObligacionesContrato).
 *
 * - `obligaciones`, `resumen`, `error`, `onRecargar()`: la lista, su resumen, el error de su carga
 *   y volver a pedirla.
 * - `onCambio(aviso, resumen)`: tras registrar, editar o eliminar, el `aviso_obligaciones` y el
 *   resumen que trae la respuesta (quien la pinta los pone en el contrato abierto y recarga listas).
 *   Tras un 409, un 404 o un error al eliminar no hay respuesta: la lista se recarga y su GET trae
 *   el aviso y las pendientes del contrato (useObligacionesContrato, `alCargar`).
 */
const ObligacionesContrato = ({ contrato, obligaciones, resumen, error, puedeEditar, onRecargar, onCambio }) => {
    const hoy = fechaHoyBogota();
    const [filtro, setFiltro] = useState('todas');
    // El diálogo abierto: null, { obligacion: null } (agregar), { obligacion } (editar) o
    // { obligacion, marcarCumplida: true }.
    const [dialogo, setDialogo] = useState(null);
    const [eliminando, setEliminando] = useState(null);
    const eliminandoRef = useRef(false);
    const anulado = contrato?.estado === 'anulado';

    const trasCambio = async (data, titulo) => {
        onCambio(data?.aviso_obligaciones ?? null, data?.resumen ?? null);
        const recargada = await onRecargar();
        await Swal.fire(recargada
            ? { icon: 'success', title: titulo }
            : { icon: 'warning', titleText: titulo, text: 'No se pudo actualizar la lista de obligaciones: cierra el contrato y vuelve a abrirlo para ver lo último.' });
    };

    const alGuardar = async (data) => {
        const actual = dialogo;
        setDialogo(null);
        // Si lo guardado no pasa el filtro activo, se vuelve a "Todas" para que se vea.
        setFiltro((prev) => filtroTrasGuardar(prev, data?.obligacion, hoy));
        let titulo = 'Obligación agregada';
        if (actual?.obligacion) titulo = data?.obligacion?.estado === 'cumplida' && actual.marcarCumplida ? 'Obligación cumplida' : 'Obligación actualizada';
        await trasCambio(data, titulo);
    };

    // Otra persona cambió (409) o eliminó (404) la obligación: se recarga la lista y se avisa.
    const alDesactualizado = async (e) => {
        setDialogo(null);
        await Promise.all([
            onRecargar(),
            Swal.fire({ icon: 'warning', titleText: 'No se guardó la obligación', text: mensajeApi(e) }),
        ]);
    };

    const eliminar = async (obligacion) => {
        if (eliminandoRef.current) return;
        eliminandoRef.current = true;
        setEliminando(obligacion.id);
        try {
            await confirmarYEliminar(obligacion);
        } finally {
            eliminandoRef.current = false;
            setEliminando(null);
        }
    };

    const confirmarYEliminar = async (obligacion) => {
        const corta = resumenRecortado(obligacion.descripcion, 80).texto;
        const respuesta = await Swal.fire({
            icon: 'warning',
            title: '¿Eliminar la obligación?',
            text: `Se eliminará la obligación «${corta}»${obligacion.nombre_archivo ? ' y su evidencia en archivo' : ''}. Queda en el historial del contrato.`,
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
        });
        if (!respuesta.isConfirmed) return;
        let data;
        try {
            ({ data } = await axios.delete(`/obligaciones-contrato/${obligacion.id}`));
        } catch (e) {
            await Swal.fire({ icon: 'error', titleText: 'No se eliminó la obligación', text: mensajeApi(e) });
            onRecargar();
            return;
        }
        await trasCambio(data, 'Obligación eliminada');
    };

    const visibles = filtrarObligaciones(obligaciones, filtro, hoy);
    const ocupado = eliminando !== null;

    return (
        <div className="contratos-modal-section">
            <p className="contratos-info">
                Las obligaciones generales y específicas del contratista: primero las pendientes, por fecha límite.
            </p>
            <p className="contrato-nota ct-obligaciones-nota">{NOTA_SIN_PESO}</p>

            {puedeEditar && (
                <div className="ct-informes-acciones">
                    {anulado ? (
                        <small className="ct-cierre-nota">El contrato está anulado: no recibe obligaciones nuevas.</small>
                    ) : (
                        <button type="button" className="gp-boton gp-boton-primario" onClick={() => setDialogo({ obligacion: null })}>
                            <FontAwesomeIcon icon={faPlus} /> Agregar obligación
                        </button>
                    )}
                </div>
            )}

            {error && (
                <p className="pl-error" role="alert">
                    No se pudieron traer las obligaciones: {error}{' '}
                    <button type="button" className="gp-boton" onClick={() => onRecargar()}>Reintentar</button>
                </p>
            )}
            {obligaciones === null && !error && <p className="gp-vacio">Cargando obligaciones…</p>}
            {obligaciones !== null && obligaciones.length === 0 && <p className="gp-vacio">Este contrato aún no tiene obligaciones registradas.</p>}
            {obligaciones !== null && obligaciones.length > 0 && (
                <>
                    <div className="ct-obligaciones-filtros" role="group" aria-label="Mostrar obligaciones">
                        {FILTROS_OBLIGACIONES.map(([valor]) => (
                            <button
                                key={valor}
                                type="button"
                                className={`ct-obligaciones-filtro${filtro === valor ? ' activo' : ''}${valor === 'vencidas' && resumen?.vencidas ? ' ct-obligaciones-filtro-vencidas' : ''}`}
                                aria-pressed={filtro === valor}
                                onClick={() => setFiltro(valor)}
                            >
                                {textoFiltroObligaciones(valor, resumen)}
                            </button>
                        ))}
                    </div>
                    {visibles.length === 0 ? (
                        <p className="gp-vacio" role="status">No hay obligaciones con este filtro.</p>
                    ) : (
                        <div className="table-content ct-obligaciones">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Obligación</th>
                                        <th>Tipo</th>
                                        <th>Fecha</th>
                                        <th>Estado</th>
                                        <th>Evidencia</th>
                                        {puedeEditar && <th>Acciones</th>}
                                    </tr>
                                </thead>
                                <tbody>
                                    {visibles.map((o) => {
                                        const vencida = typeof o.vencida === 'boolean' ? o.vencida : esVencida(o, hoy);
                                        return (
                                            <tr key={o.id} className={vencida ? 'ct-obligacion-vencida' : undefined}>
                                                <td data-etiqueta="Obligación"><TextoLargo texto={o.descripcion} /></td>
                                                <td data-etiqueta="Tipo">{etiquetaTipoObligacion(o.tipo)}</td>
                                                <td data-etiqueta="Fecha" className={vencida ? 'ct-obligacion-fecha-vencida' : undefined}>
                                                    {vencida ? <strong>{textoFechaObligacion(o, hoy)}</strong> : textoFechaObligacion(o, hoy)}
                                                </td>
                                                <td data-etiqueta="Estado">
                                                    <span className={`ct-estado ct-estado-${vencida ? 'coral' : TONO_ESTADO[o.estado] ?? 'neutro'}`}>
                                                        {vencida ? 'Vencida' : etiquetaEstadoObligacion(o.estado)}
                                                    </span>
                                                </td>
                                                <td data-etiqueta="Evidencia">
                                                    {o.observacion && <span className="ct-obligacion-observacion"><TextoLargo texto={o.observacion} /></span>}
                                                    {o.ruta_archivo && (
                                                        <a href={urlArchivo(o.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                                            {o.nombre_archivo || 'Ver archivo'}
                                                        </a>
                                                    )}
                                                    {!o.observacion && !o.ruta_archivo && <span className="ct-sin-dato">Sin evidencia</span>}
                                                </td>
                                                {puedeEditar && (
                                                    <td data-etiqueta="Acciones">
                                                        <div className="anexo-actions">
                                                            {o.estado === 'pendiente' && (
                                                                <button
                                                                    type="button"
                                                                    className="gp-boton ct-obligacion-cumplida"
                                                                    onClick={() => setDialogo({ obligacion: o, marcarCumplida: true })}
                                                                    disabled={ocupado}
                                                                    aria-label={etiquetaAccionObligacion('Marcar cumplida', o)}
                                                                >
                                                                    <FontAwesomeIcon icon={faCheck} /> Marcar cumplida
                                                                </button>
                                                            )}
                                                            <button
                                                                type="button"
                                                                className="btn-view-anexo"
                                                                onClick={() => setDialogo({ obligacion: o })}
                                                                disabled={ocupado}
                                                                title="Editar obligación"
                                                                aria-label={etiquetaAccionObligacion('Editar obligación', o)}
                                                            >
                                                                <FontAwesomeIcon icon={faEdit} />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                className="btn-delete-anexo"
                                                                onClick={() => eliminar(o)}
                                                                disabled={ocupado}
                                                                aria-busy={eliminando === o.id || undefined}
                                                                title="Eliminar obligación"
                                                                aria-label={etiquetaAccionObligacion('Eliminar obligación', o)}
                                                            >
                                                                <FontAwesomeIcon icon={faTrash} />
                                                            </button>
                                                        </div>
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </>
            )}

            {dialogo && (
                <DialogoObligacion
                    contrato={contrato}
                    obligacion={dialogo.obligacion}
                    marcarCumplida={Boolean(dialogo.marcarCumplida)}
                    onGuardado={alGuardar}
                    onDesactualizado={alDesactualizado}
                    onCerrar={() => setDialogo(null)}
                />
            )}
        </div>
    );
};

export default ObligacionesContrato;
```

Crear `resources/js/utils/obligacionesContrato.js`:

```js
// Lógica de presentación de las obligaciones de un contrato (fase 8B): el formulario del diálogo,
// lo que se envía a POST /contratos/{id}/obligaciones y /obligaciones-contrato/{id}, los errores
// locales (los mismos mensajes que ObligacionContratoController y ObligacionesContrato), el orden,
// el resumen, los filtros de la lista y los textos del aviso `aviso_obligaciones`.
// Funciones puras, probadas en obligacionesContrato.test.js. Las obligaciones no tienen peso: nada
// de aquí toca el avance físico ni el financiero.

import { textoFecha } from './contratacion';
import { resumenRecortado } from './informesSupervision';

/** Los tipos de ObligacionContrato::TIPOS con sus etiquetas (el test lo comprueba). */
export const TIPOS_OBLIGACION = [
    ['general', 'General'],
    ['especifica', 'Específica'],
];

/** Los estados de ObligacionContrato::ESTADOS con sus etiquetas (el test lo comprueba). */
export const ESTADOS_OBLIGACION = [
    ['pendiente', 'Pendiente'],
    ['cumplida', 'Cumplida'],
    ['no_aplica', 'No aplica'],
];

const PENDIENTE = 'pendiente';
const CUMPLIDA = 'cumplida';
const NO_APLICA = 'no_aplica';

const etiqueta = (lista, valor) => lista.find(([v]) => v === valor)?.[1] ?? (valor || '—');
export const etiquetaTipoObligacion = (valor) => etiqueta(TIPOS_OBLIGACION, valor);
export const etiquetaEstadoObligacion = (valor) => etiqueta(ESTADOS_OBLIGACION, valor);

/** Los campos del diálogo, con los nombres de la API, en su orden (para el foco del primer error). */
export const CAMPOS_OBLIGACION = ['tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion', 'archivo'];

const MAXIMO_DESCRIPCION = 5000;
const MAXIMO_OBSERVACION = 2000;
// Como los informes y los pagos (ArchivosEnCarpeta): estas extensiones y hasta 10 MB.
export const EXTENSIONES_ARCHIVO = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];
export const ACEPTA_ARCHIVO = EXTENSIONES_ARCHIVO.map((e) => `.${e}`).join(',');
const MAXIMO_BYTES = 10 * 1024 * 1024;

/** Los mensajes de ObligacionContratoController y ObligacionesContrato (el test los compara). */
export const MENSAJES_OBLIGACION = {
    sinTipo: 'Elige el tipo de obligación.',
    sinDescripcion: 'Escribe la obligación.',
    descripcionLarga: `La obligación admite hasta ${MAXIMO_DESCRIPCION} caracteres.`,
    sinEstado: 'Elige el estado de la obligación.',
    sinCumplimiento: 'Escribe cuándo se cumplió.',
    cumplimientoFuturo: 'La fecha de cumplimiento no puede ser posterior a hoy.',
    sinObservacion: 'Explica por qué no aplica.',
    observacionLarga: `La observación admite hasta ${MAXIMO_OBSERVACION} caracteres.`,
    archivoTipo: 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
    archivoGrande: 'El archivo admite hasta 10 MB.',
};

/** La nota visible de la pestaña. */
export const NOTA_SIN_PESO = 'Las obligaciones no tienen peso: no cambian el avance físico, que se mide con las actividades.';

const vacio = (valor) => valor === null || valor === undefined || String(valor).trim() === '';
const texto = (valor) => (valor === null || valor === undefined ? '' : String(valor));
const recortado = (valor) => texto(valor).trim();
// Las fechas pueden traer la hora: el input date quiere el día.
const comoFecha = (valor) => (vacio(valor) ? '' : String(valor).slice(0, 10));

/** El formulario de una obligación nueva: pendiente, sin tipo elegido ni fechas. */
export const obligacionVacia = () => ({
    tipo: '',
    descripcion: '',
    fecha_limite: '',
    estado: PENDIENTE,
    fecha_cumplimiento: '',
    observacion: '',
    archivo: null,
    quitar_archivo: false,
});

/**
 * El formulario del diálogo: el de una obligación de la API para editarla, o uno vacío sin
 * `obligacion`. Con `marcarCumplida` (el botón rápido de la lista) empieza en cumplida y con la
 * fecha de cumplimiento de `hoy`.
 */
export const formularioObligacion = (obligacion, hoy, { marcarCumplida = false } = {}) => {
    if (!obligacion) return obligacionVacia();
    const formulario = {
        tipo: texto(obligacion.tipo),
        descripcion: texto(obligacion.descripcion),
        fecha_limite: comoFecha(obligacion.fecha_limite),
        estado: texto(obligacion.estado) || PENDIENTE,
        fecha_cumplimiento: comoFecha(obligacion.fecha_cumplimiento),
        observacion: texto(obligacion.observacion),
        archivo: null,
        quitar_archivo: false,
    };
    return marcarCumplida ? cambiarEstadoObligacion(formulario, CUMPLIDA, hoy) : formulario;
};

/**
 * Cambia el estado del formulario. Al pasar a cumplida sin fecha de cumplimiento, propone `hoy`;
 * con otro estado la fecha se conserva en el formulario (por si vuelve a cumplida) pero no se envía.
 */
export const cambiarEstadoObligacion = (formulario, estado, hoy) => ({
    ...formulario,
    estado,
    fecha_cumplimiento: estado === CUMPLIDA && vacio(formulario?.fecha_cumplimiento) ? comoFecha(hoy) : formulario?.fecha_cumplimiento ?? '',
});

const extension = (nombre) => {
    const partes = String(nombre ?? '').toLowerCase().split('.');
    return partes.length > 1 ? partes.pop() : '';
};

const sinNulos = (errores) => Object.fromEntries(Object.entries(errores).filter(([, mensaje]) => mensaje));

/**
 * Errores del diálogo por campo, con los mensajes del servidor; {} si se puede enviar. `hoy` es el
 * día (año-mes-día) en la zona de contratación. La fecha límite puede ser pasada o futura. La de
 * cumplimiento solo cuenta con estado cumplida (con otro no se envía).
 */
export const erroresObligacion = (formulario, hoy) => {
    const estado = formulario?.estado;
    const descripcion = recortado(formulario?.descripcion);
    let errorDescripcion = null;
    if (!descripcion) errorDescripcion = MENSAJES_OBLIGACION.sinDescripcion;
    else if (descripcion.length > MAXIMO_DESCRIPCION) errorDescripcion = MENSAJES_OBLIGACION.descripcionLarga;
    let errorCumplimiento = null;
    if (estado === CUMPLIDA) {
        const cumplimiento = comoFecha(formulario?.fecha_cumplimiento);
        if (!cumplimiento) errorCumplimiento = MENSAJES_OBLIGACION.sinCumplimiento;
        else if (cumplimiento > hoy) errorCumplimiento = MENSAJES_OBLIGACION.cumplimientoFuturo;
    }
    const observacion = recortado(formulario?.observacion);
    let errorObservacion = null;
    if (observacion.length > MAXIMO_OBSERVACION) errorObservacion = MENSAJES_OBLIGACION.observacionLarga;
    else if (estado === NO_APLICA && !observacion) errorObservacion = MENSAJES_OBLIGACION.sinObservacion;
    const archivo = formulario?.archivo;
    let errorArchivo = null;
    if (archivo) {
        if (!EXTENSIONES_ARCHIVO.includes(extension(archivo.name))) errorArchivo = MENSAJES_OBLIGACION.archivoTipo;
        else if (Number(archivo.size) > MAXIMO_BYTES) errorArchivo = MENSAJES_OBLIGACION.archivoGrande;
    }
    return sinNulos({
        tipo: TIPOS_OBLIGACION.some(([v]) => v === formulario?.tipo) ? null : MENSAJES_OBLIGACION.sinTipo,
        descripcion: errorDescripcion,
        estado: ESTADOS_OBLIGACION.some(([v]) => v === estado) ? null : MENSAJES_OBLIGACION.sinEstado,
        fecha_cumplimiento: errorCumplimiento,
        observacion: errorObservacion,
        archivo: errorArchivo,
    });
};

/**
 * Los campos que se envían, como objeto. La fecha de cumplimiento va solo con estado cumplida (con
 * otro el servidor la guarda null). Al editar (con `obligacion`): además la versión (`actualizado`,
 * su `updated_at`) y `quitar_archivo` ('1' solo si se quita sin elegir otro: uno nuevo ya
 * reemplaza al anterior). El archivo va solo si se eligió uno.
 */
export const camposParaEnviar = (formulario, obligacion = null) => {
    const campos = {
        tipo: texto(formulario?.tipo),
        descripcion: recortado(formulario?.descripcion),
        fecha_limite: comoFecha(formulario?.fecha_limite),
        estado: texto(formulario?.estado),
        observacion: recortado(formulario?.observacion),
    };
    if (campos.estado === CUMPLIDA) campos.fecha_cumplimiento = comoFecha(formulario?.fecha_cumplimiento);
    if (formulario?.archivo) campos.archivo = formulario.archivo;
    if (obligacion) {
        campos.quitar_archivo = formulario?.quitar_archivo && !formulario?.archivo ? '1' : '0';
        campos.actualizado = obligacion.updated_at ?? '';
    }
    return campos;
};

/** El FormData (multipart) de camposParaEnviar. */
export const datosObligacion = (formulario, obligacion = null) => {
    const datos = new FormData();
    Object.entries(camposParaEnviar(formulario, obligacion)).forEach(([campo, valor]) => datos.append(campo, valor));
    return datos;
};

/** Pendiente con fecha límite anterior a `hoy` (la de hoy todavía no vence), como ObligacionesContrato::esVencida. */
export const esVencida = (obligacion, hoy) => {
    const limite = comoFecha(obligacion?.fecha_limite);
    return obligacion?.estado === PENDIENTE && limite !== '' && limite < hoy;
};

// La marca de la API si la trae; si no, por la fecha.
const vencida = (obligacion, hoy) => (typeof obligacion?.vencida === 'boolean' ? obligacion.vencida : esVencida(obligacion, hoy));

const comparar = (a, b) => (a < b ? -1 : a > b ? 1 : 0);

/**
 * El orden de la lista, como la API: primero las pendientes por fecha límite (las que no tienen al
 * final; a igual fecha, por id), luego las cumplidas y las que no aplican, de la última actualizada
 * a la primera. No cambia la lista recibida.
 */
export const ordenarObligaciones = (lista) => {
    const todas = Array.isArray(lista) ? lista : [];
    const pendientes = todas.filter((o) => o.estado === PENDIENTE).sort((a, b) => {
        const fa = comoFecha(a.fecha_limite);
        const fb = comoFecha(b.fecha_limite);
        if (!fa !== !fb) return fa ? -1 : 1;
        return comparar(fa, fb) || comparar(a.id, b.id);
    });
    const cerradas = todas.filter((o) => o.estado !== PENDIENTE)
        .sort((a, b) => comparar(texto(b.updated_at), texto(a.updated_at)) || comparar(b.id, a.id));
    return [...pendientes, ...cerradas];
};

/**
 * El resumen de una lista, como el de la API: {total, pendientes, cumplidas, no_aplica, vencidas}.
 * Las vencidas, por la marca de la API si la trae (en un contrato anulado o liquidado, ninguna).
 */
export const resumenObligaciones = (lista, hoy) => {
    const resumen = { total: 0, pendientes: 0, cumplidas: 0, no_aplica: 0, vencidas: 0 };
    (Array.isArray(lista) ? lista : []).forEach((o) => {
        resumen.total += 1;
        if (o.estado === PENDIENTE) resumen.pendientes += 1;
        else if (o.estado === CUMPLIDA) resumen.cumplidas += 1;
        else if (o.estado === NO_APLICA) resumen.no_aplica += 1;
        if (vencida(o, hoy)) resumen.vencidas += 1;
    });
    return resumen;
};

/** Los filtros de la lista: el valor y su etiqueta. 'vencidas' es un subconjunto de las pendientes. */
export const FILTROS_OBLIGACIONES = [
    ['todas', 'Todas'],
    ['pendiente', 'Pendientes'],
    ['vencidas', 'Vencidas'],
    ['cumplida', 'Cumplidas'],
    ['no_aplica', 'No aplica'],
];

const CLAVE_RESUMEN = { todas: 'total', pendiente: 'pendientes', vencidas: 'vencidas', cumplida: 'cumplidas', no_aplica: 'no_aplica' };

/** La etiqueta de un filtro con su cantidad del resumen: "Pendientes (4)"; sin resumen, sin cantidad. */
export const textoFiltroObligaciones = (filtro, resumen) => {
    const nombre = etiqueta(FILTROS_OBLIGACIONES, filtro);
    const cantidad = resumen?.[CLAVE_RESUMEN[filtro]];
    return Number.isFinite(Number(cantidad)) && cantidad !== null && cantidad !== undefined ? `${nombre} (${Number(cantidad)})` : nombre;
};

/** Las obligaciones de la lista que pasan el filtro, en el mismo orden. */
export const filtrarObligaciones = (lista, filtro, hoy) => {
    const todas = Array.isArray(lista) ? lista : [];
    if (filtro === 'vencidas') return todas.filter((o) => vencida(o, hoy));
    if (!filtro || filtro === 'todas') return todas;
    return todas.filter((o) => o.estado === filtro);
};

/**
 * La fecha que se muestra en cada obligación: "Venció el 20/11/2026" (pendiente vencida), "Vence
 * hoy", "Vence el 10/12/2026", "Cumplida el 25/11/2026", "Fecha límite: 20/11/2026" (no aplica) o
 * "Sin fecha límite".
 */
export const textoFechaObligacion = (obligacion, hoy) => {
    const limite = comoFecha(obligacion?.fecha_limite);
    if (obligacion?.estado === CUMPLIDA && !vacio(obligacion.fecha_cumplimiento)) return `Cumplida el ${textoFecha(obligacion.fecha_cumplimiento)}`;
    if (!limite) return 'Sin fecha límite';
    if (obligacion?.estado !== PENDIENTE) return `Fecha límite: ${textoFecha(limite)}`;
    if (vencida(obligacion, hoy)) return `Venció el ${textoFecha(limite)}`;
    if (limite === hoy) return 'Vence hoy';
    return `Vence el ${textoFecha(limite)}`;
};

const cantidadVencidas = (aviso) => {
    const n = Number(aviso?.vencidas);
    return Number.isFinite(n) && n > 0 ? n : 0;
};
const obligacionesVencidas = (n) => (n === 1 ? '1 obligación vencida' : `${n} obligaciones vencidas`);

/** El chip de las listas (`aviso_obligaciones` de la API): "2 obligaciones vencidas"; null sin aviso. */
export const textoAvisoObligaciones = (aviso) => {
    const n = cantidadVencidas(aviso);
    return n ? obligacionesVencidas(n) : null;
};

/**
 * La franja de la información del contrato: "2 obligaciones vencidas: la más antigua venció el
 * 05/11/2026" ("1 obligación vencida: venció el …" con una sola); null sin aviso.
 */
export const textoFranjaObligaciones = (aviso) => {
    const n = cantidadVencidas(aviso);
    if (!n) return null;
    if (vacio(aviso.proxima_vencida)) return obligacionesVencidas(n);
    const cuando = `venció el ${textoFecha(aviso.proxima_vencida)}`;
    return `${obligacionesVencidas(n)}: ${n === 1 ? cuando : `la más antigua ${cuando}`}`;
};

const total = (resumen) => (resumen && Number.isFinite(Number(resumen.total)) ? Number(resumen.total) : null);
const cuantasPendientes = (pendientes) => {
    const n = Number(pendientes);
    return pendientes !== null && pendientes !== undefined && Number.isFinite(n) && n > 0 ? n : 0;
};
const pendientesTexto = (n) => (n === 1 ? '1 pendiente' : `${n} pendientes`);
const vencidasTexto = (n) => (n === 1 ? '1 vencida' : `${n} vencidas`);

/**
 * La etiqueta de la pestaña: "Obligaciones (5)" con el total del resumen; mientras la lista no
 * carga, "Obligaciones (2 pendientes)" con las `obligaciones_pendientes` del contrato; sin nada,
 * "Obligaciones".
 */
export const textoPestanaObligaciones = (resumen, pendientes = null) => {
    const n = total(resumen);
    if (n !== null) return `Obligaciones (${n})`;
    const p = cuantasPendientes(pendientes);
    return p ? `Obligaciones (${pendientesTexto(p)})` : 'Obligaciones';
};

/**
 * El indicador de vencidas junto a la pestaña: "2 vencidas" según el resumen de la lista o, si aún
 * no cargó, según el aviso del contrato; null sin vencidas.
 */
export const textoVencidasPestana = (resumen, aviso = null) => {
    const n = resumen ? cantidadVencidas(resumen) : cantidadVencidas(aviso);
    return n ? vencidasTexto(n) : null;
};

/**
 * El nombre accesible de la pestaña, con el número y el indicador separados: "Obligaciones, 3 en
 * total, 2 vencidas"; mientras la lista no carga, "Obligaciones, 2 pendientes, 1 vencida" (con las
 * pendientes y el aviso del contrato).
 */
export const etiquetaPestanaObligaciones = (resumen, pendientes = null, aviso = null) => {
    const partes = ['Obligaciones'];
    const n = total(resumen);
    if (n !== null) partes.push(`${n} en total`);
    else if (cuantasPendientes(pendientes)) partes.push(pendientesTexto(cuantasPendientes(pendientes)));
    const vencidas = textoVencidasPestana(resumen, aviso);
    if (vencidas) partes.push(vencidas);
    return partes.join(', ');
};

/** La ayuda de la franja, en singular con una sola vencida; null sin aviso. */
export const ayudaFranjaObligaciones = (aviso) => {
    const n = cantidadVencidas(aviso);
    if (!n) return null;
    return n === 1
        ? 'Revísala en la pestaña «Obligaciones»: márcala cumplida o explica por qué no aplica.'
        : 'Revísalas en la pestaña «Obligaciones»: márcalas cumplidas o explica por qué no aplican.';
};

/** El nombre accesible de una acción de la fila: "Editar obligación: «Afiliar al personal…»". */
export const etiquetaAccionObligacion = (accion, obligacion) => {
    const corta = resumenRecortado(obligacion?.descripcion ?? '', 60).texto;
    return corta ? `${accion}: «${corta}»` : accion;
};

/**
 * El filtro de la lista tras agregar o editar: el activo si la obligación guardada lo pasa; si no,
 * "todas", para que se vea lo que se acaba de guardar.
 */
export const filtroTrasGuardar = (filtro, obligacion, hoy) => {
    if (!obligacion || !filtro || filtro === 'todas') return filtro || 'todas';
    return filtrarObligaciones([obligacion], filtro, hoy).length ? filtro : 'todas';
};

/**
 * El contrato abierto tras registrar, editar o eliminar una obligación: toma el
 * `aviso_obligaciones` de la respuesta y las pendientes de su resumen. La versión no cambia (una
 * obligación no toca el `updated_at` del contrato).
 */
export const contratoTrasObligacion = (abierto, aviso, resumen) => ({
    ...abierto,
    aviso_obligaciones: aviso ?? null,
    obligaciones_pendientes: resumen && Number.isFinite(Number(resumen.pendientes)) ? Number(resumen.pendientes) : abierto?.obligaciones_pendientes,
});

/**
 * Lo que trae GET /contratos/{id}/obligaciones para el contrato abierto: `aviso_obligaciones` y
 * `obligaciones_pendientes`; null si la respuesta no los trae.
 */
export const datosContratoDeObligaciones = (data) => {
    if (!data || typeof data !== 'object' || !('aviso_obligaciones' in data || 'obligaciones_pendientes' in data)) return null;
    return {
        aviso_obligaciones: data.aviso_obligaciones ?? null,
        obligaciones_pendientes: Number(data.obligaciones_pendientes) || 0,
    };
};

const avisoComparable = (aviso) => (aviso ? `${cantidadVencidas(aviso)}|${aviso.proxima_vencida ?? ''}` : '');

/** Si `datos` (de datosContratoDeObligaciones) cambia el aviso o las pendientes del contrato abierto. */
export const cambianObligacionesContrato = (abierto, datos) => {
    if (!abierto || !datos) return false;
    return avisoComparable(abierto.aviso_obligaciones) !== avisoComparable(datos.aviso_obligaciones)
        || (Number(abierto.obligaciones_pendientes) || 0) !== datos.obligaciones_pendientes;
};

/** El contrato abierto con `datos` (de datosContratoDeObligaciones); la versión no cambia. */
export const contratoConObligaciones = (abierto, datos) => (datos ? { ...abierto, ...datos } : abierto);

/**
 * Editar una obligación que otra persona eliminó entretanto responde 404 ("La obligación no
 * existe."): el diálogo lo trata como el 409, se cierra, avisa y recarga la lista.
 */
export const esObligacionInexistente = (error) => error?.response?.status === 404;
```

En `resources/css/Contratacion.css`, reemplazar (1 de 1):

```css
    .ct-pagos-lista td[data-etiqueta="Fecha"], .ct-pagos-lista td[data-etiqueta="Valor"] { white-space: normal; }
    .ct-pagado-acta { white-space: normal; }
}
```

por:

```css
    .ct-pagos-lista td[data-etiqueta="Fecha"], .ct-pagos-lista td[data-etiqueta="Valor"] { white-space: normal; }
    .ct-pagado-acta { white-space: normal; }
}

/* Obligaciones del contrato (fase 8B): sin peso. Las vencidas llevan el texto "Vencida" y
   "Venció el …", además del color. */
.ct-pestana-vencidas { margin-left: .4rem; padding: .05rem .45rem; font-size: .72rem; font-weight: 650; color: var(--gp-coral); background: var(--gp-coral-suave); border-radius: 999px; white-space: nowrap; }
.ct-obligaciones-nota { margin: 0 0 .9rem; }
.ct-obligaciones-filtros { display: flex; flex-wrap: wrap; gap: .35rem; margin: 0 0 .8rem; }
.ct-obligaciones-filtro { padding: .25rem .7rem; font: inherit; font-size: .82rem; color: var(--gp-texto-2); background: var(--gp-superficie-2); border: 1px solid var(--gp-linea); border-radius: 999px; cursor: pointer; }
.ct-obligaciones-filtro:hover { color: var(--gp-texto); }
.ct-obligaciones-filtro:focus-visible { outline: 2px solid var(--gp-azul-texto); outline-offset: 2px; }
.ct-obligaciones-filtro.activo { font-weight: 650; color: var(--gp-azul-texto); background: var(--gp-azul-suave); border-color: var(--gp-azul-texto); }
.ct-obligaciones-filtro-vencidas:not(.activo) { color: var(--gp-coral); }
.ct-obligaciones td[data-etiqueta="Fecha"], .ct-obligaciones td[data-etiqueta="Tipo"] { white-space: nowrap; }
.ct-obligacion-vencida td { background: var(--gp-coral-suave); }
.ct-obligacion-vencida td:first-child { box-shadow: inset 3px 0 0 var(--gp-coral); }
.ct-obligacion-fecha-vencida { color: var(--gp-coral); }
.ct-obligacion-observacion { display: block; margin-bottom: .2rem; }
.ct-obligaciones .anexo-actions { flex-wrap: wrap; align-items: center; }
.ct-obligaciones .anexo-actions button:disabled { opacity: .5; cursor: not-allowed; }
.ct-obligacion-cumplida { padding: .2rem .55rem; font-size: .8rem; white-space: nowrap; }

@media (max-width: 720px) {
    .ct-obligaciones td[data-etiqueta="Fecha"], .ct-obligaciones td[data-etiqueta="Tipo"] { white-space: normal; }
    .ct-obligacion-vencida td:first-child { box-shadow: none; }
    .ct-obligacion-vencida { box-shadow: inset 3px 0 0 var(--gp-coral); }
    .ct-obligaciones-filtro { flex: 1 1 auto; }
}
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (1 de 3):

```jsx
import { estadoDesdeFicha, estadoNuevoContratoDeProyecto, filaContrato, puedeEditarContratos, rutaContrato } from '../utils/contratosModulo';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../utils/informesSupervision';
import { textoPorcentajePagado } from '../utils/pagosContrato';
import { RUTA_CONTRATOS } from '../utils/navegacion';
import ChipsAvisosProceso from './ChipsAvisosProceso';
```

por:

```jsx
import { estadoDesdeFicha, estadoNuevoContratoDeProyecto, filaContrato, puedeEditarContratos, rutaContrato } from '../utils/contratosModulo';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../utils/informesSupervision';
import { textoAvisoObligaciones, textoFranjaObligaciones } from '../utils/obligacionesContrato';
import { textoPorcentajePagado } from '../utils/pagosContrato';
import { RUTA_CONTRATOS } from '../utils/navegacion';
import ChipsAvisosProceso from './ChipsAvisosProceso';
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (2 de 3):

```jsx

const Contratos = ({ proyecto, contratos, edita }) => {
    // Como en la lista del módulo Contratos: con el aviso de datos de cierre que faltan, el de
    // suspensión y el de días sin informe de supervisión.
    const filas = contratos.map((c) => ({
        ...filaContrato(c), pagado: textoPorcentajePagado(c.porcentaje_pagado), avisoCierre: textoAvisoCierre(c.aviso_cierre),
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        avisoInforme: textoAvisoInforme(c.aviso_informe), detalleInforme: textoFranjaInforme(c.aviso_informe) ?? undefined,
    }));
    return (
        <Bloque
```

por:

```jsx

const Contratos = ({ proyecto, contratos, edita }) => {
    // Como en la lista del módulo Contratos: con el aviso de datos de cierre que faltan, el de
    // suspensión, el de días sin informe de supervisión y el de obligaciones vencidas.
    const filas = contratos.map((c) => ({
        ...filaContrato(c), pagado: textoPorcentajePagado(c.porcentaje_pagado), avisoCierre: textoAvisoCierre(c.aviso_cierre),
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        avisoInforme: textoAvisoInforme(c.aviso_informe), detalleInforme: textoFranjaInforme(c.aviso_informe) ?? undefined,
        avisoObligaciones: textoAvisoObligaciones(c.aviso_obligaciones), detalleObligaciones: textoFranjaObligaciones(c.aviso_obligaciones) ?? undefined,
    }));
    return (
        <Bloque
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (3 de 3):

```jsx
                                        {f.avisoCierre && <span className="ct-aviso-cierre ct-estado ct-estado-ambar">{f.avisoCierre}</span>}
                                        {f.chipSuspension && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.avisoSuspension}>{f.chipSuspension}</span>}
                                        {f.avisoInforme && <span className="ct-aviso-cierre ct-estado ct-estado-ambar" title={f.detalleInforme}>{f.avisoInforme}</span>}
                                    </td>
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
```

por:

```jsx
                                        {f.avisoCierre && <span className="ct-aviso-cierre ct-estado ct-estado-ambar">{f.avisoCierre}</span>}
                                        {f.chipSuspension && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.avisoSuspension}>{f.chipSuspension}</span>}
                                        {f.avisoInforme && <span className="ct-aviso-cierre ct-estado ct-estado-ambar" title={f.detalleInforme}>{f.avisoInforme}</span>}
                                        {f.avisoObligaciones && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.detalleObligaciones}>{f.avisoObligaciones}</span>}
                                    </td>
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (1 de 12):

```jsx
import React, { useEffect, useId, useRef, useState } from 'react';
import {
    faArrowUpRightFromSquare, faCalculator, faEye, faFile, faFileSignature, faFlagCheckered, faInfo, faLinkSlash, faMagnifyingGlass, faPause, faPlay, faPlus,
    faRotate, faSave, faTimes, faTrash,
} from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
```

por:

```jsx
import React, { useEffect, useId, useRef, useState } from 'react';
import {
    faArrowUpRightFromSquare, faCalculator, faEye, faFile, faFileSignature, faFlagCheckered, faInfo, faLinkSlash, faListCheck, faMagnifyingGlass, faPause, faPlay, faPlus,
    faRotate, faSave, faTimes, faTrash,
} from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (2 de 12):

```jsx
} from '../../utils/contratos';
import { opcionesProyecto } from '../../utils/contratosModulo';
import { contratoTrasInforme } from '../../utils/informesSupervision';
import { actasTrasPago, contratoTrasPago, textoPagadoActa } from '../../utils/pagosContrato';
import { formatoMoneda, limpiarMoneda, monedaEnEdicion, numeroDeMoneda } from '../../utils/moneda';
import { htmlErrores, mensajeApi } from '../../utils/plantillasChecklist';
```

por:

```jsx
} from '../../utils/contratos';
import { opcionesProyecto } from '../../utils/contratosModulo';
import { contratoTrasInforme } from '../../utils/informesSupervision';
import {
    cambianObligacionesContrato, contratoConObligaciones, contratoTrasObligacion, datosContratoDeObligaciones, etiquetaPestanaObligaciones,
    textoPestanaObligaciones, textoVencidasPestana,
} from '../../utils/obligacionesContrato';
import { actasTrasPago, contratoTrasPago, textoPagadoActa } from '../../utils/pagosContrato';
import { formatoMoneda, limpiarMoneda, monedaEnEdicion, numeroDeMoneda } from '../../utils/moneda';
import { htmlErrores, mensajeApi } from '../../utils/plantillasChecklist';
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (3 de 12):

```jsx
import { DialogoSuspension, FranjaSuspension } from './SuspensionContrato';
import InformesSupervision, { FranjaInforme, useInformesSupervision } from './InformesSupervision';
import PagosContrato, { usePagosContrato } from './PagosContrato';
import { BuscarSecop, DiferenciasSecop } from './SecopContrato';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';
```

por:

```jsx
import { DialogoSuspension, FranjaSuspension } from './SuspensionContrato';
import InformesSupervision, { FranjaInforme, useInformesSupervision } from './InformesSupervision';
import PagosContrato, { usePagosContrato } from './PagosContrato';
import ObligacionesContrato, { FranjaObligaciones, useObligacionesContrato } from './ObligacionesContrato';
import { BuscarSecop, DiferenciasSecop } from './SecopContrato';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (4 de 12):

```jsx

/**
 * Un contrato, nuevo o existente: su formulario y las pestañas de anexos, actas, actividades,
 * modificaciones e informes de supervisión (fase 7C), con el pie de Cancelar y Guardar. Se pinta
 * dentro de un `.contratos-modal` (pone su `.contratos-modal-body` y su `.modal-actions`) y se
 * monta de nuevo para cada contrato.
 *
 * - `proyecto`: el proyecto del contrato nuevo ({id, nombre}) o null; sus procesos llenan el select.
 * - `contrato`: el que se edita (un elemento de GET /listarContratos o de /contratos/{id}/detalle), o null para uno nuevo.
```

por:

```jsx

/**
 * Un contrato, nuevo o existente: su formulario y las pestañas de anexos, actas, actividades,
 * modificaciones, informes de supervisión (fase 7C) y obligaciones (fase 8B), con el pie de
 * Cancelar y Guardar. Se pinta dentro de un `.contratos-modal` (pone su `.contratos-modal-body` y
 * su `.modal-actions`) y se monta de nuevo para cada contrato.
 *
 * - `proyecto`: el proyecto del contrato nuevo ({id, nombre}) o null; sus procesos llenan el select.
 * - `contrato`: el que se edita (un elemento de GET /listarContratos o de /contratos/{id}/detalle), o null para uno nuevo.
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (5 de 12):

```jsx
 *   pinta a este) recargue lo suyo: el contrato tiene una versión nueva. También tras registrar,
 *   editar o eliminar un informe de supervisión: cambia su `aviso_informe` (no su versión). Y
 *   tras registrar, editar o eliminar un pago (fase 8A): cambian su `pagado` y su `porcentaje_pagado`.
 * - `onGuardado(contrato)`: tras guardar (con los avisos ya mostrados); quien lo pinta cierra el editor.
 * - `onCancelar()`: "Cancelar" o "Volver a la lista".
 * - `onOcupado(ocupado)` (opcional): true al empezar a guardar y false al terminar (tras `onGuardado`,
```

por:

```jsx
 *   pinta a este) recargue lo suyo: el contrato tiene una versión nueva. También tras registrar,
 *   editar o eliminar un informe de supervisión: cambia su `aviso_informe` (no su versión). Y
 *   tras registrar, editar o eliminar un pago (fase 8A): cambian su `pagado` y su `porcentaje_pagado`.
 *   Y tras registrar, editar o eliminar una obligación (fase 8B): cambian su `aviso_obligaciones` y
 *   sus `obligaciones_pendientes` (no su versión).
 * - `onGuardado(contrato)`: tras guardar (con los avisos ya mostrados); quien lo pinta cierra el editor.
 * - `onCancelar()`: "Cancelar" o "Volver a la lista".
 * - `onOcupado(ocupado)` (opcional): true al empezar a guardar y false al terminar (tras `onGuardado`,
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (6 de 12):

```jsx
    const {
        pagos, resumen: resumenPagos, error: errorPagos, cargar: cargarPagos, aplicarResumen: aplicarResumenPagos,
    } = usePagosContrato(editingContrato?.id);
    // El formulario del último render, para comparar con SECOP II cuando llega la respuesta.
    const formularioActual = useRef(formContrato);
    formularioActual.current = formContrato;
```

por:

```jsx
    const {
        pagos, resumen: resumenPagos, error: errorPagos, cargar: cargarPagos, aplicarResumen: aplicarResumenPagos,
    } = usePagosContrato(editingContrato?.id);
    // Obligaciones (fase 8B): la lista y el resumen (GET /contratos/{id}/obligaciones) dan el total
    // y las vencidas de la pestaña. Sin peso, y no cuentan como cambios sin guardar del formulario.
    // Cada carga trae también el aviso y las pendientes del contrato (alCargarObligaciones).
    const {
        obligaciones, resumen: resumenObligaciones, error: errorObligaciones, cargar: cargarObligaciones,
        aplicarResumen: aplicarResumenObligaciones,
    } = useObligacionesContrato(editingContrato?.id, (data) => alCargarObligaciones(data));
    // El formulario del último render, para comparar con SECOP II cuando llega la respuesta.
    const formularioActual = useRef(formContrato);
    formularioActual.current = formContrato;
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (7 de 12):

```jsx
        if (!presentado) return;
        setEditingContrato(prev => contratoTrasCierre(prev, presentado));
        setFormContrato(prev => ({ ...prev, estado: presentado.estado ?? prev.estado }));
        avisarCambio();
        const titulo = tipo === 'terminar' ? 'Contrato terminado' : 'Contrato liquidado';
        const recargado = await recargarTrasCierre(editingContrato.id);
```

por:

```jsx
        if (!presentado) return;
        setEditingContrato(prev => contratoTrasCierre(prev, presentado));
        setFormContrato(prev => ({ ...prev, estado: presentado.estado ?? prev.estado }));
        // Liquidado ya no tiene obligaciones vencidas: la pestaña vuelve a pedir su lista.
        cargarObligaciones();
        avisarCambio();
        const titulo = tipo === 'terminar' ? 'Contrato terminado' : 'Contrato liquidado';
        const recargado = await recargarTrasCierre(editingContrato.id);
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (8 de 12):

```jsx
        recargarTrasCierre(editingContrato?.id);
    };

    // ---------- Suspensión y reinicio del contrato (fase 7B) ----------

    // Tras suspender o reiniciar, como tras terminar o liquidar: el contrato abierto toma el estado,
```

por:

```jsx
        recargarTrasCierre(editingContrato?.id);
    };

    // Tras registrar, editar o eliminar una obligación (fase 8B): el resumen de la respuesta se
    // aplica ya; el contrato abierto toma su `aviso_obligaciones` y sus pendientes (la versión no
    // cambia: lo escrito en el formulario se sigue pudiendo guardar) y quien lo pinta recarga sus
    // listas, para que el chip "N obligaciones vencidas" se actualice. La pestaña recarga la lista.
    const alCambiarObligaciones = (aviso, resumen) => {
        aplicarResumenObligaciones(resumen);
        setEditingContrato(prev => contratoTrasObligacion(prev, aviso, resumen));
        avisarCambio();
        recargarTrasCierre(editingContrato?.id);
    };

    // Cada vez que llega la lista de obligaciones (al abrir, tras guardar o eliminar, y tras un 409,
    // un 404 o un error al eliminar): el contrato abierto toma el `aviso_obligaciones` y las
    // pendientes que trae (sin tocar su versión). Si cambian, quien lo pinta recarga sus listas,
    // como tras un cambio; si no, nada (abrir un contrato no recarga las listas).
    const alCargarObligaciones = (data) => {
        const datos = datosContratoDeObligaciones(data);
        if (!cambianObligacionesContrato(editingContrato, datos)) return;
        setEditingContrato(prev => contratoConObligaciones(prev, datos));
        avisarCambio();
        recargarTrasCierre(editingContrato?.id);
    };

    // ---------- Suspensión y reinicio del contrato (fase 7B) ----------

    // Tras suspender o reiniciar, como tras terminar o liquidar: el contrato abierto toma el estado,
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (9 de 12):

```jsx
        if (reinicio) setModificaciones(prev => contratoTrasSuspension({ modificaciones: prev }, presentado, reinicio).modificaciones ?? prev);
        setFormContrato(prev => ({ ...prev, estado: presentado.estado ?? prev.estado }));
        if (resumen) setResumenModificacion(resumen);
        avisarCambio();
        let recargado = null;
        let sinRecargar = [];
```

por:

```jsx
        if (reinicio) setModificaciones(prev => contratoTrasSuspension({ modificaciones: prev }, presentado, reinicio).modificaciones ?? prev);
        setFormContrato(prev => ({ ...prev, estado: presentado.estado ?? prev.estado }));
        if (resumen) setResumenModificacion(resumen);
        cargarObligaciones();
        avisarCambio();
        let recargado = null;
        let sinRecargar = [];
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (10 de 12):

```jsx
                            <FontAwesomeIcon icon={faFileSignature} /> Informes de supervisión{informes ? ` (${informes.length})` : ''}
                        </button>
                    )}
                </div>

                {/* Contenido de la pestaña de información */}
```

por:

```jsx
                            <FontAwesomeIcon icon={faFileSignature} /> Informes de supervisión{informes ? ` (${informes.length})` : ''}
                        </button>
                    )}
                    {editingContrato && (
                        <button
                            className={`contrato-tab ${contratoActiveTab === 'obligaciones' ? 'active' : ''}`}
                            onClick={() => setContratoActiveTab('obligaciones')}
                            aria-label={etiquetaPestanaObligaciones(resumenObligaciones, editingContrato.obligaciones_pendientes, editingContrato.aviso_obligaciones)}
                        >
                            <FontAwesomeIcon icon={faListCheck} /> {textoPestanaObligaciones(resumenObligaciones, editingContrato.obligaciones_pendientes)}
                            {textoVencidasPestana(resumenObligaciones, editingContrato.aviso_obligaciones) && (
                                <>
                                    {' '}
                                    <span className="ct-pestana-vencidas">{textoVencidasPestana(resumenObligaciones, editingContrato.aviso_obligaciones)}</span>
                                </>
                            )}
                        </button>
                    )}
                </div>

                {/* Contenido de la pestaña de información */}
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (11 de 12):

```jsx
                        </p>
                        {editingContrato && <FranjaSuspension aviso={editingContrato.aviso_suspension} />}
                        {editingContrato && <FranjaInforme aviso={editingContrato.aviso_informe} />}
                        {(puedeEditar || referenciaContratoSecop.id) && (
                            <section className="ct-secop" aria-labelledby="secop-titulo">
                                <div className="ct-secop-cabecera">
```

por:

```jsx
                        </p>
                        {editingContrato && <FranjaSuspension aviso={editingContrato.aviso_suspension} />}
                        {editingContrato && <FranjaInforme aviso={editingContrato.aviso_informe} />}
                        {editingContrato && <FranjaObligaciones aviso={editingContrato.aviso_obligaciones} />}
                        {(puedeEditar || referenciaContratoSecop.id) && (
                            <section className="ct-secop" aria-labelledby="secop-titulo">
                                <div className="ct-secop-cabecera">
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (12 de 12):

```jsx
                        onAviso={alCambiarInformes}
                    />
                )}
            </div>

            {dialogoSecop?.tipo === 'buscar' && (
```

por:

```jsx
                        onAviso={alCambiarInformes}
                    />
                )}

                {/* Contenido de la pestaña de obligaciones (fase 8B) */}
                {contratoActiveTab === 'obligaciones' && editingContrato && (
                    <ObligacionesContrato
                        contrato={editingContrato}
                        obligaciones={obligaciones}
                        resumen={resumenObligaciones}
                        error={errorObligaciones}
                        puedeEditar={puedeEditar}
                        onRecargar={cargarObligaciones}
                        onCambio={alCambiarObligaciones}
                    />
                )}
            </div>

            {dialogoSecop?.tipo === 'buscar' && (
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (1 de 3):

```jsx
import { avisoProcesoContrato } from '../../utils/avisosContratacion';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { textoPorcentajePagado } from '../../utils/pagosContrato';
import { RUTA_CONTRATOS } from '../../utils/navegacion';
import { mensajeApi } from '../../utils/plantillasChecklist';
```

por:

```jsx
import { avisoProcesoContrato } from '../../utils/avisosContratacion';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { textoAvisoObligaciones, textoFranjaObligaciones } from '../../utils/obligacionesContrato';
import { textoPorcentajePagado } from '../../utils/pagosContrato';
import { RUTA_CONTRATOS } from '../../utils/navegacion';
import { mensajeApi } from '../../utils/plantillasChecklist';
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (2 de 3):

```jsx
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        // Fase 7C: "Sin informe hace N días" (con el detalle como título).
        avisoInforme: textoAvisoInforme(c.aviso_informe), detalleInforme: textoFranjaInforme(c.aviso_informe) ?? undefined,
    })), [contratos]);
    // Al abrir un contrato se lleva la lista con sus filtros, para volver a ella.
    const estadoNavegacion = { lista: search };
```

por:

```jsx
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        // Fase 7C: "Sin informe hace N días" (con el detalle como título).
        avisoInforme: textoAvisoInforme(c.aviso_informe), detalleInforme: textoFranjaInforme(c.aviso_informe) ?? undefined,
        // Fase 8B: "N obligaciones vencidas" (con la más antigua como título).
        avisoObligaciones: textoAvisoObligaciones(c.aviso_obligaciones), detalleObligaciones: textoFranjaObligaciones(c.aviso_obligaciones) ?? undefined,
    })), [contratos]);
    // Al abrir un contrato se lleva la lista con sus filtros, para volver a ella.
    const estadoNavegacion = { lista: search };
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (3 de 3):

```jsx
                                        {f.avisoCierre && <span className="ct-aviso-cierre ct-estado ct-estado-ambar">{f.avisoCierre}</span>}
                                        {f.chipSuspension && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.avisoSuspension}>{f.chipSuspension}</span>}
                                        {f.avisoInforme && <span className="ct-aviso-cierre ct-estado ct-estado-ambar" title={f.detalleInforme}>{f.avisoInforme}</span>}
                                    </td>
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
```

por:

```jsx
                                        {f.avisoCierre && <span className="ct-aviso-cierre ct-estado ct-estado-ambar">{f.avisoCierre}</span>}
                                        {f.chipSuspension && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.avisoSuspension}>{f.chipSuspension}</span>}
                                        {f.avisoInforme && <span className="ct-aviso-cierre ct-estado ct-estado-ambar" title={f.detalleInforme}>{f.avisoInforme}</span>}
                                        {f.avisoObligaciones && <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={f.detalleObligaciones}>{f.avisoObligaciones}</span>}
                                    </td>
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
```

En `resources/js/components/contratos/ContratosProyecto.jsx`, reemplazar (1 de 2):

```jsx
import { avisarError } from '../../utils/avisosPlantillas';
import { chipAvisoSuspension, etiquetaEstadoContrato, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { formatoMoneda } from '../../utils/moneda';
import { textoPorcentajePagado } from '../../utils/pagosContrato';
import ContratoEditor, { pedirProcesosProyecto, pedirTiposContrato } from './ContratoEditor';
```

por:

```jsx
import { avisarError } from '../../utils/avisosPlantillas';
import { chipAvisoSuspension, etiquetaEstadoContrato, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { textoAvisoObligaciones, textoFranjaObligaciones } from '../../utils/obligacionesContrato';
import { formatoMoneda } from '../../utils/moneda';
import { textoPorcentajePagado } from '../../utils/pagosContrato';
import ContratoEditor, { pedirProcesosProyecto, pedirTiposContrato } from './ContratoEditor';
```

En `resources/js/components/contratos/ContratosProyecto.jsx`, reemplazar (2 de 2):

```jsx
                                                                    {textoAvisoInforme(contrato.aviso_informe)}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td>
                                                            <span className="anexos-count">
```

por:

```jsx
                                                                    {textoAvisoInforme(contrato.aviso_informe)}
                                                                </span>
                                                            )}
                                                            {textoAvisoObligaciones(contrato.aviso_obligaciones) && (
                                                                <span className="ct-aviso-cierre ct-estado ct-estado-coral" title={textoFranjaObligaciones(contrato.aviso_obligaciones)}>
                                                                    {textoAvisoObligaciones(contrato.aviso_obligaciones)}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td>
                                                            <span className="anexos-count">
```

En `resources/js/utils/contratos.js`, reemplazar (1 de 4):

```js
    return { campos: {}, general: typeof mensaje === 'string' && mensaje.trim() ? mensaje : null };
};

/**
 * El contrato abierto tras terminarlo o liquidarlo: del contrato presentado que responde la API
 * toma el estado, los datos de cierre, su aviso y la versión nueva; lo demás (anexos, actas…) se
 * conserva.
 */
export const contratoTrasCierre = (abierto, presentado) => ({
    ...abierto,
```

por:

```js
    return { campos: {}, general: typeof mensaje === 'string' && mensaje.trim() ? mensaje : null };
};

/**
 * Los avisos que dependen del estado del contrato y que pintan las franjas del contrato abierto:
 * el de informe de supervisión (fase 7C), el de obligaciones vencidas y las pendientes (fase 8B),
 * como los trae el contrato presentado (null y 0 si no los trae).
 */
const avisosDelPresentado = (presentado) => ({
    aviso_informe: presentado.aviso_informe ?? null,
    aviso_obligaciones: presentado.aviso_obligaciones ?? null,
    obligaciones_pendientes: Number(presentado.obligaciones_pendientes) || 0,
});

/**
 * El contrato abierto tras terminarlo o liquidarlo: del contrato presentado que responde la API
 * toma el estado, los datos de cierre, sus avisos (también el de informe y el de obligaciones, y
 * las pendientes: liquidado ya no avisa) y la versión nueva; lo demás (anexos, actas…) se conserva.
 */
export const contratoTrasCierre = (abierto, presentado) => ({
    ...abierto,
```

En `resources/js/utils/contratos.js`, reemplazar (2 de 4):

```js
    fecha_liquidacion: presentado.fecha_liquidacion,
    valor_liquidado: presentado.valor_liquidado,
    aviso_cierre: presentado.aviso_cierre ?? null,
    updated_at: presentado.updated_at,
});
```

por:

```js
    fecha_liquidacion: presentado.fecha_liquidacion,
    valor_liquidado: presentado.valor_liquidado,
    aviso_cierre: presentado.aviso_cierre ?? null,
    ...avisosDelPresentado(presentado),
    updated_at: presentado.updated_at,
});
```

En `resources/js/utils/contratos.js`, reemplazar (3 de 4):

```js

/**
 * El contrato abierto tras suspenderlo o reiniciarlo: del contrato presentado que responde la API
 * toma el estado, la fecha fin vigente (al reiniciar se corre), sus avisos y la versión nueva; lo
 * demás (anexos, actas…) se conserva hasta recargar. Al reiniciar (`reinicio.fecha_reinicio`, la
 * que se envió) y quedar fuera de suspendido, la suspensión abierta de sus modificaciones se cierra
 * en local con esa fecha y sus días (como los calcula el servidor): así, si la recarga falla, el
```

por:

```js

/**
 * El contrato abierto tras suspenderlo o reiniciarlo: del contrato presentado que responde la API
 * toma el estado, la fecha fin vigente (al reiniciar se corre), sus avisos (también el de informe y
 * el de obligaciones, y las pendientes) y la versión nueva; lo
 * demás (anexos, actas…) se conserva hasta recargar. Al reiniciar (`reinicio.fecha_reinicio`, la
 * que se envió) y quedar fuera de suspendido, la suspensión abierta de sus modificaciones se cierra
 * en local con esa fecha y sus días (como los calcula el servidor): así, si la recarga falla, el
```

En `resources/js/utils/contratos.js`, reemplazar (4 de 4):

```js
        fecha_fin: presentado.fecha_fin,
        aviso_suspension: presentado.aviso_suspension ?? null,
        aviso_cierre: presentado.aviso_cierre ?? null,
        updated_at: presentado.updated_at,
    };
    const fecha = comoFecha(reinicio?.fecha_reinicio);
```

por:

```js
        fecha_fin: presentado.fecha_fin,
        aviso_suspension: presentado.aviso_suspension ?? null,
        aviso_cierre: presentado.aviso_cierre ?? null,
        ...avisosDelPresentado(presentado),
        updated_at: presentado.updated_at,
    };
    const fecha = comoFecha(reinicio?.fecha_reinicio);
```

- [ ] **Paso 4: Comprobar que pasan**

Run: `npx vitest run resources/js/utils/obligacionesContrato.test.js resources/js/utils/contratos.test.js`
Expected: pasan todas.

Run: `php artisan test`
Expected: 1555 passed.

Run: `npm test`
Expected: 1090 passed.

- [ ] **Paso 5: Commit**

```bash
git add resources/js/components/contratos/ObligacionesContrato.jsx resources/js/utils/obligacionesContrato.js resources/js/utils/obligacionesContrato.test.js resources/css/Contratacion.css resources/js/components/FichaProyecto.jsx resources/js/components/contratos/ContratoEditor.jsx resources/js/components/contratos/ContratosModulo.jsx resources/js/components/contratos/ContratosProyecto.jsx resources/js/utils/contratos.js resources/js/utils/contratos.test.js
git commit -m "feat: contract obligations tab in the contract editor"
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
git commit -m "build: production bundle for procurement phase 8B"
```

Los archivos que no cambiaron se omiten. `public/css/app.css` no se comitea si no cambió.

---

### Tarea 5: Verificación en la copia descartable

Usa la copia y las fotos de la tarea 1. Nunca `gest_pro`.

- [ ] **Paso 1: Migrar, revertir y volver a migrar, comparando**

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate --force
```

Expected: se aplica `2026_12_03_100027_create_obligaciones_contrato_table`.

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c15_despues_$f.json" gestpro_verif_tmp && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c15_antes_$f.json" "$TMP_DIR/c15_despues_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces. El comparador admite claves nuevas; un valor distinto o algo que falta, no.

```bash
/c/xampp/mysql/bin/mysql -u root gestpro_verif_tmp -e "SELECT COUNT(*) FROM obligaciones_contrato;"
```

Expected: `0`.

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate:rollback --step=1 --force
```

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c15_rb_$f.json" gestpro_verif_tmp --solo-tablas && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c15_tablas_antes_$f.json" "$TMP_DIR/c15_rb_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces.

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate --force
```

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c15_re_$f.json" gestpro_verif_tmp && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c15_antes_$f.json" "$TMP_DIR/c15_re_$f.json"; done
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

Entrar por `http://127.0.0.1:8796/GestPro/` como el Administrador de prueba, borrando `localStorage` si hay una sesión anterior. Todo lo que sigue se hace **solo en la copia**.

Comprobar sobre `C-TEST-001` (id 6):

1. **La pestaña "Obligaciones (0)"** muestra la lista vacía, "Agregar obligación" y la nota de que las obligaciones no tienen peso.
2. **Agregar una obligación general** ("Afiliar al personal a la seguridad social") con una fecha límite pasada:
   - en la lista aparece resaltada con "Venció el …";
   - la información del contrato muestra la franja de obligaciones vencidas;
   - en `/contratos`, en la lista de contratos del proyecto en Parámetros y en la ficha `/proyectos/1` aparece el chip "1 obligación vencida".
3. **Agregar una obligación específica** con una fecha límite futura y un PDF de evidencia creado en `$TMP_DIR`. No cuenta como vencida, y el archivo queda en `public/obligaciones_contratos`.
4. **Validaciones:**
   - pasar la específica a "No aplica" sin observación muestra "Explica por qué no aplica." bajo el campo;
   - "Marcar cumplida" en la general, con fecha de cumplimiento futura, muestra "La fecha de cumplimiento no puede ser posterior a hoy.".
5. **"Marcar cumplida" con la fecha de hoy:** la obligación pasa a "Cumplida" y el chip y la franja desaparecen.
6. **409:** con el diálogo de edición abierto, editar la misma obligación por API con su `updated_at`. Al guardar en la pantalla, avisa que otra persona la cambió y se conserva el cambio ajeno.
7. **Eliminar el contrato con obligaciones** (desde la lista de Parámetros o por API) responde "…informes, pagos u obligaciones: anúlalo en vez de eliminarlo.".
8. **Eliminar las dos obligaciones:** piden confirmación y el archivo se borra del disco.
9. **El usuario Consulta de prueba:**
   - ve la pestaña y la lista sin botones;
   - `POST /contratos/6/obligaciones` con su token responde 403.
10. **Las cifras no cambian:**

```bash
/c/xampp/mysql/bin/mysql -u root gestpro_verif_tmp -e "SELECT id, estado, valor, fecha_fin, avance_fisico, avance_financiero FROM contratos WHERE id = 6; SELECT COUNT(*) FROM actividades_contrato WHERE contrato_id = 6; SELECT evento FROM checklist_historial WHERE entidad_tipo='contrato' AND entidad_id = 6 ORDER BY id;"
```

Expected:
- el estado, el valor, la fecha fin, los avances y las actividades quedan como en la foto de antes;
- el historial tiene `obligacion_registrada`, `obligacion_editada` y `obligacion_eliminada`.

La consola del navegador no muestra errores nuevos. Son esperados los 401 de una sesión vieja, los 422 y 409 provocados y el 403 del usuario Consulta.

- [ ] **Paso 3: Comprobar que revertir se detiene con obligaciones**

Registrar por API una obligación sin archivo en un contrato de la copia. Con ella todavía ahí:

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate:rollback --step=1 --force
```

Expected: se detiene con "No se puede revertir: hay obligaciones de contratos registradas, que se perderían. Restaure un respaldo." y la tabla sigue ahí.

Borrar los archivos de prueba que queden en `public/obligaciones_contratos`. La carpeta no se comitea.

- [ ] **Paso 4: Limpiar**

Detener el servidor, eliminar la copia y devolver `public/` a lo comiteado si se compiló en desarrollo:

```bash
/c/xampp/mysql/bin/mysql -u root -e "DROP DATABASE gestpro_verif_tmp;"
```

- [ ] **Paso 5: Ejecutar las suites una última vez**

Run: `php artisan test`
Expected: pasan todas, 1555.

Run: `npm test`
Expected: pasan todas, 1090.

---

### Tarea 6: Informar y pedir validación

- [ ] **Paso 1: Actualizar el estado de la propuesta**

En `docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md`, reemplazar:

```markdown
La fase 8A (pagos del contrato, migración 27) está validada y aplicada en `gest_pro` (2026-12-03).
```

por:

```markdown
La fase 8A (pagos del contrato, migración 27) está validada y aplicada en `gest_pro` (2026-12-03). La fase 8B (obligaciones del contrato, migración 28) está implementada y verificada en copia, pendiente de validar y aplicar en `gest_pro`.
```

```bash
git add docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md
git commit -m "docs: mark procurement phase 8B as implemented"
```

- [ ] **Paso 2: Informar**

Informar:
- los totales de pruebas;
- las comparaciones (migrar, revertir y volver a migrar) y que revertir se detiene con obligaciones;
- lo revisado en el navegador.

Pedir **dos** decisiones por separado:
1. si valida la fase 8B;
2. si autoriza aplicar la migración 28 en `gest_pro`.

Recordar que la tabla nace vacía y ninguna cifra cambia: ningún contrato tiene obligaciones, así que no aparece ningún aviso hasta que se registren.

---

### Tarea 7: Aplicar en `gest_pro` (solo con autorización)

No ejecutar esta tarea sin un sí explícito del usuario a este paso. Si la comparación muestra diferencias, restaurar el respaldo: no usar `migrate:rollback`.

- [ ] **Paso 1: Respaldar**

```bash
/c/xampp/mysql/bin/mysqldump -u root gest_pro > "$TMP_DIR/gest_pro_antes_contratacion_fase8b.sql"
```

Expected: el archivo existe y termina en `-- Dump completed`.

- [ ] **Paso 2: Tomar las fotos antes de migrar (solo tablas)**

```bash
for f in 2 3; do php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c15_real_antes_$f.json" gest_pro --solo-tablas; done
```

- [ ] **Paso 3: Migrar hacia adelante**

Run: `php artisan migrate --force`
Expected: se aplica `2026_12_03_100027_create_obligaciones_contrato_table`.

- [ ] **Paso 4: Comparar**

```bash
for f in 2 3; do php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c15_real_despues_$f.json" gest_pro && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c15_real_antes_$f.json" "$TMP_DIR/c15_real_despues_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces.

- [ ] **Paso 5: Informar**

Dar el resultado y la ruta completa del respaldo, y avisar que está en una carpeta temporal.

---

## Criterio de la fase

La fase está lista cuando:

- cada contrato tiene la pestaña "Obligaciones", donde se registran, editan, marcan como cumplidas o "no aplica" y eliminan obligaciones (tipo, descripción, fecha límite, estado, fecha de cumplimiento, observación y evidencia), por API y en pantalla;
- una obligación pendiente con la fecha límite pasada se marca como vencida, y el contrato (salvo anulado o liquidado) muestra "N obligaciones vencidas" en su información, el módulo Contratos, la lista de Parámetros y la ficha del proyecto;
- cada obligación registrada, editada y eliminada queda en el historial del contrato; un contrato con obligaciones se anula en vez de eliminarse;
- las obligaciones no tienen peso: el avance físico, las actividades, el avance financiero, el valor, la fecha fin y el estado no cambian;
- la viabilización no cambia: mismas respuestas, mismas cifras, y sus pruebas y la paridad del evaluador pasan;
- ningún dato cambia al migrar ni al revertir, y revertir se detiene si hay obligaciones.
