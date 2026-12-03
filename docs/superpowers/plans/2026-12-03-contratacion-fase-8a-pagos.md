# Contratación, fase 8A: pagos reales del contrato. Plan de implementación

> **Para quien ejecute:** SUB-SKILL REQUERIDA: usar `subagent-driven-development` (recomendada) o `executing-plans` para seguir este plan tarea por tarea. Los pasos usan casillas (`- [ ]`).

**Objetivo:** que cada contrato registre sus **pagos reales**: pagos de sus actas de avance financiero, en una o varias partes, y del anticipo. Cada pago lleva fecha, valor, comprobante, observación y archivo opcional.
- **Topes:** ningún pago supera lo que el acta tiene por pagar ni el anticipo pactado.
- **Dónde se ve lo pagado:** por acta, en los totales del contrato, como "% pagado" en las listas y como eslabón "Pagado" en la cadena presupuestal.
- **Lo que no cambia:** el avance físico, el avance financiero, lo facturado ("Ejecutado"), el valor, la fecha fin y el estado. Lo pagado es una medida aparte.

Las obligaciones del contrato (8B) quedan para un plan aparte.

**Arquitectura:**
- **Migración 27:** `2026_12_03_100026_create_pagos_contrato_table` crea `pagos_contrato`, con guardas en la tabla, los índices y cada clave foránea. El `down()` se detiene si hay pagos. Columnas:
  - `contrato_id`, que se borra en cascada con el contrato;
  - `acta_id`, que apunta a `avance_financiero` con restricción (si es null, el pago es del anticipo);
  - `concepto` (`acta` | `anticipo`), `fecha_pago`, `valor`, `numero_comprobante`, `observacion`;
  - el archivo (`nombre_archivo`, `ruta_archivo`), `usuario_creo_id` y las marcas de tiempo;
  - índices por contrato y fecha, y por acta.
- **Modelos:** `PagoContrato`, `Contrato::pagos()` y `AvanceFinanciero::pagos()`.
- **API:** el servicio `App\Services\Contratacion\PagosContrato` y `PagoContratoController`, con la escritura bajo `can:editar-datos`:
  - `GET /contratos/{contrato}/pagos`, que devuelve la lista y el resumen;
  - `POST /contratos/{contrato}/pagos`, para crear (multipart);
  - `POST /pagos-contrato/{pago}`, para editar, con versión;
  - `DELETE /pagos-contrato/{pago}`.

  Los topes se calculan con `BigDecimal`, bajo el bloqueo del contrato. Cada pago deja historial en el contrato (`pago_registrado`, `pago_editado`, `pago_eliminado`).
- **Archivos:** la lógica de archivos de la 7C pasa a `ArchivosEnCarpeta`, compartida y sin cambiar la 7C. Los comprobantes van en `public/pagos_contratos`, carpeta ignorada por git.
- **Reglas en lo existente:**
  - un acta con pagos no se elimina;
  - un contrato con pagos no se elimina: se anula;
  - editar el contrato no deja el anticipo pactado por debajo de lo ya pagado del anticipo.
- **Listados:** `pagado` y `porcentaje_pagado` van en `presentar()`, la búsqueda, el detalle, `listarContratos` y GET /proyectos; `pagado` va por acta. Todo se calcula en lote.
- **Pantallas:**
  - la sección de pagos (`PagosContrato.jsx`) en la pestaña "Avance Financiero": columna "Pagado" por acta, totales, lista y diálogo;
  - la columna "% pagado" en el módulo Contratos, la lista de Parámetros y la ficha del proyecto;
  - el eslabón "Pagado" de la cadena presupuestal en Estadísticas;
  - las utilidades puras en `utils/pagosContrato.js` y `utils/cadenaPresupuestal.js`, con pruebas Vitest y el dinero en centavos.

**Tecnologías:** Laravel 12, PHP 8.2, MariaDB 10.4, React 18 con Laravel Mix y react-router, PHPUnit sobre SQLite en memoria, Vitest.

**Fuente:**
- La propuesta `docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md`, aprobada:
  - sección 3: "Pagos: después / con ajuste. Hoy hay facturado (actas), no pagado";
  - decisión abierta 5: pagos y obligaciones solo si se confirman;
  - reglas R13, R15 y R16.
- Las fases 7A–7C, aplicadas, cuyos patrones sigue.
- Decisiones del usuario (2026-12-03), abajo.

**Estado de partida:** rama `feature/contratacion`, igual a `main` (`4cae4a0`). La fase 7 está completa y aplicada en `gest_pro`. Pasan 1455 pruebas PHP y 997 JS.

**Datos reales comprobados en `gest_pro`:**
- **Actas:** 2.
  - Contrato 6: facturado 2.000.000.000 y valor presente 1.000.000.000.
  - Contrato 9: facturado 1.487.342.187,33 y valor presente 743.671.093,66.
- **Anticipos:** los contratos 6 y 9 tienen anticipo del 50 %. Los contratos 1 a 4 tienen anticipo sin porcentaje.
- **Pagos:** ninguno.

La tabla nace vacía y ninguna cifra existente cambia.

---

## Reglas de ejecución

- **Nada de esto se aplica a `gest_pro` sin autorización del usuario.** Allí nunca se usa `migrate:rollback`: si hay que volver atrás, se restaura el respaldo. La tarea 7 aplica la migración 27, y solo con un sí explícito.
- **La viabilización no cambia ni una respuesta ni una cifra.** Las pruebas existentes de `tests/Feature/Viabilizacion/**`, los fixtures de paridad (`tests/Fixtures/paridad_*`) y `ExpedientesContratacionAisladosTest` no se modifican y deben pasar.
- **Pruebas existentes que cambian:**
  - **PHP:**
    - `ContratosApiTest` gana `pagado` y `porcentaje_pagado` en la respuesta exacta, y el texto nuevo de "no se elimina";
    - `ContratosBusquedaApiTest` gana las claves en la fila;
    - `InformesSupervisionApiTest` cambia el texto de "no se elimina".
  - **JS:** `cadenaPresupuestal.test.js` gana casos y la prueba de la lista vacía gana las claves nuevas.
- Commits autorizados solo en `feature/contratacion`. Sin push. Mensajes en inglés, terminados con la línea `Co-Authored-By` del modelo que comitea.
- Nomenclatura en español sin tildes para tablas, columnas, clases y métodos nuevos. Los textos para el usuario van en español con tuteo. Las migraciones, que son herramientas del operador, conservan el registro de usted.
- **Dinero sin coma flotante:** `BigDecimal` en PHP y centavos enteros en JS. "Hoy" en la zona `config('contratacion.zona')` (`America/Bogota`).
- Pruebas: `php artisan test` sin definir `DB_DATABASE`, para que use SQLite en memoria, y `npm test`. Las pruebas de archivos usan una carpeta pública temporal. Si Vitest crea `resources/js/node_modules`, se borra.
- **Aplicar los bloques exactos.** Cada reemplazo aparece una sola vez en su archivo. Si no lo encuentras tal cual, detente y avisa. Se recomienda aplicarlos con un script que los lea del plan y exija una coincidencia por reemplazo.
- **No usar `git stash`, `git clean` ni `git checkout -- .`:** el usuario tiene stashes y cambios propios.
- El usuario suele tener `npm run watch` corriendo, que reescribe `public/`. Solo la tarea 4 comitea `public/`, después de `npm run production`. Nunca se comite `public/pagos_contratos`.
- No tocar ni comitear `public/images/marca-completa.png` ni `public/images/marca-completa1.png`: son cambios del usuario.
- `.env` está versionado: nunca se agrega a un commit. Comitear siempre con rutas explícitas.
- `$TMP_DIR` es el directorio temporal de la sesión, fuera del repositorio. Hay que definirlo en cada comando, porque el estado de la terminal no se conserva.
- **MariaDB no hace transaccional el DDL.** Por eso la migración 27 lleva guardas por paso y se puede reintentar.
- **El prefijo de la API (`/GestPro`) es también la base del SPA.** `GET /contratos/{contrato}/pagos` no coincide con ninguna ruta del SPA. Las demás rutas son POST o DELETE.

## Decisiones de este plan

**Decisiones del usuario (2026-12-03)**
1. **"Cierra" significa implementar pagos y obligaciones**, como fase 8: 8A pagos, este plan, y 8B obligaciones, después.
2. **Cada pago es de un acta o del anticipo.** Un acta puede pagarse en varias partes.
3. **El exceso se rechaza:** nada supera lo que el acta tiene por pagar ni el anticipo pactado.
4. **Dónde se ve lo pagado:** la pestaña Avance financiero, la cadena presupuestal y las listas de contratos ("% pagado").
5. **Cadena presupuestal:** "Pagado" incluye el anticipo y su porcentaje se calcula **sobre lo contratado**, igual que el "% pagado" de las listas. No se presenta como parte de "Ejecutado".

**Topes**
- **Acta:** lo que tiene por pagar es su `valor_presente_acta` (lo facturado menos la amortización del anticipo). Si no lo tiene, es su `valor_facturado`.
- **Anticipo:** es `valor_inicial` × `porcentaje_anticipo` / 100, redondeado a 2 decimales.
  - Sin anticipo: 422 "El contrato no tiene anticipo.".
  - Con anticipo y sin porcentaje: 422 "Escribe primero el porcentaje del anticipo del contrato.". En pantalla no se ofrece "Anticipo" y aparece esa nota.
- **Exceso:** 422 en `valor` con "El pago supera lo que queda por pagar: $X.". Al editar, el tope descuenta los demás pagos.
- **Editar el contrato:** si cambian el anticipo, el porcentaje o el valor inicial, el nuevo anticipo pactado no puede quedar por debajo de lo ya pagado del anticipo.
  - Si queda por debajo: 422 en el campo, "Ya se pagaron $X del anticipo: el anticipo pactado no puede quedar por debajo.".
  - Desmarcar el anticipo con pagos de anticipo: "… elimina esos pagos antes de quitar el anticipo.".

**API y reglas**
- **Validación (422):**
  - la fecha de pago es obligatoria y no es posterior a hoy ni anterior a la del acta;
  - el valor es mayor que cero, con hasta 2 decimales;
  - el concepto y el acta deben ser válidos; el acta debe ser del mismo contrato;
  - el comprobante admite hasta 50 caracteres y la observación hasta 2000;
  - el archivo cumple la lista blanca de la 7C.
- **Contrato anulado:** no recibe pagos nuevos.
- **Editar un pago:**
  - es parcial y exige `actualizado` (409 si otra persona lo cambió);
  - puede cambiar de acta o de concepto, con los topes del destino;
  - los topes se revisan solo si cambian el valor, el concepto o el acta.
- **Un pago no cambia el contrato:** ni su `updated_at` ni sus avances.
- **Resumen de `GET …/pagos`:** facturado, por pagar de las actas, pagado de las actas, anticipo pactado y pagado, pagado total, saldo por pagar, % pagado del valor vigente y el detalle por acta.

**Pantallas**
- **Pestaña "Avance Financiero":**
  - la columna "Pagado" en las actas ("$ X de $ Y");
  - tarjetas con Facturado, Pagado, Saldo por pagar, % pagado del valor vigente y, si hay anticipo, el anticipo pactado y el pagado;
  - la sección "Pagos (N)" con "Registrar pago", editar y eliminar (solo quien puede editar);
  - la nota "Lo pagado es una medida aparte: no cambia el avance financiero, que se mide con lo facturado en las actas.".
- **El diálogo:**
  - "A qué se paga" ofrece las actas con saldo y el anticipo;
  - muestra "Queda por pagar: $ X", con "Pagar todo";
  - el valor acepta el punto decimal cuando se pega ("2500000.50");
  - los errores salen bajo cada campo;
  - un 409 o un 404 lo cierran y avisan;
  - un cerrojo evita el doble envío.
- **"% pagado"** aparece en el módulo Contratos, la lista de Parámetros y la ficha del proyecto, con su significado accesible a los lectores de pantalla.
- **La cadena de Estadísticas** muestra "Pagado $X (N% de lo contratado)", con su propio color.

## Fuera de esta etapa

- **8B:** obligaciones del contrato.
- Pedir confirmación antes de eliminar un acta: hoy no se pide, y no cambia en esta fase.

## Lo que ya se ensayó

El plan se ensayó completo en un clon descartable fuera del repositorio, y este documento se generó con el código de ese ensayo. Un script comprobó que aplicar sus bloques sobre la rama reproduce el ensayo exactamente.

- **Pruebas:** con el código de las tareas 2 y 3 pasan 1509 pruebas PHP y 1049 JS. Cada tarea también pasa sus suites completas.
  - **Pruebas existentes que cambiaron:**
    - `ContratosApiTest`: claves nuevas y el texto de "no se elimina".
    - `ContratosBusquedaApiTest`: claves nuevas.
    - `InformesSupervisionApiTest`: el texto de "no se elimina".
    - `cadenaPresupuestal.test.js`: la prueba de la lista vacía gana las claves nuevas.
  - No cambió ninguna prueba de viabilización ni ningún fixture de paridad.
- **Migración en una copia de `gest_pro` con los datos reales:** migrar, revertir y volver a migrar dio `SIN DIFERENCIAS` en las seis comparaciones. La tabla nació vacía.
- **En el navegador, sobre esa copia,** con un Administrador y un usuario Consulta de prueba creados solo en la copia, el 2026-12-03:
  - **C-TEST-001, pestaña "Avance Financiero":**
    - la columna "Pagado" muestra "$ 0,00 de $ 1.000.000.000,00";
    - las tarjetas muestran Facturado $ 2.000.000.000,00, Pagado $ 0,00, Saldo por pagar $ 3.500.000.000,00 y Anticipo pactado $ 2.500.000.000,00;
    - aparece "Pagos (0)" con "Registrar pago".
  - **El diálogo:**
    - ofrece "acta n1 (15/07/2026)" y "Anticipo", con "Queda por pagar: $ 1.000.000.000,00";
    - rechaza la fecha futura y la anterior al acta bajo el campo;
    - $ 600.000.000 al acta guardó ("Pago registrado");
    - $ 500.000.000 más mostró "El pago supera lo que queda por pagar: $400.000.000,00.". Por API, 400.000.000,01 respondió 422 con el mismo mensaje.
  - **El anticipo** de $ 2.500.000.000, con un PDF, dejó Pagado $ 3.100.000.000,00, Saldo $ 400.000.000,00 y 62 % del valor vigente. El acta quedó en "$ 600.000.000,00 de $ 1.000.000.000,00".
  - **Listas y cadena:**
    - `/contratos` muestra la columna "% pagado" con 62 %;
    - la cadena de Estadísticas muestra el eslabón "Pagado".
  - **409:** con el diálogo abierto, otra persona editó por API. La pantalla dijo "No se guardó el pago".
  - **Eliminar:**
    - eliminar el acta con pagos dio "No se eliminó el acta / El acta tiene pagos registrados: elimínalos primero.", y el acta siguió;
    - eliminar los pagos dejó Pagado en $ 0,00 y la carpeta vacía.
  - **CT-2026-001** (anticipo sin porcentaje): por API, el pago de anticipo respondió "Escribe primero el porcentaje del anticipo del contrato.".
  - **Consulta:** vio los pagos sin "Registrar pago"; crear por API le respondió 403.
  - **Base:** el estado, el valor, la fecha fin, los avances y las actas no cambiaron. El historial registró `pago_registrado`, `pago_editado` y `pago_eliminado`.
- **Las correcciones de la revisión** (abajo) se comprobaron con pruebas automáticas. La verificación en el navegador se hizo antes de ellas: la tarea 5 de este plan la repite con el código final.
- **Una revisión independiente** encontró 1 hallazgo alto, 2 medios y 6 bajos. Todos se corrigieron en las tareas correspondientes, salvo dos bajos aceptados.
  - **Alto:** editar el contrato después de pagar el anticipo podía dejar el anticipo pactado por debajo de lo pagado y el saldo negativo, por bajar el porcentaje, el valor inicial o desmarcar el anticipo. Ahora se rechaza con lo ya pagado en el mensaje.
  - **Medios:**
    - en la cadena, "Pagado" incluye el anticipo y podía superar lo ejecutado; por decisión del usuario, su porcentaje ahora es sobre lo contratado;
    - la regla nueva corre bajo el mismo bloqueo del contrato que los pagos.
  - **Bajos corregidos:**
    - un valor con punto decimal ("2500000.50") ya no se lee cien veces más grande;
    - la lista de pagos (y la de informes) se limpia al cambiar de contrato;
    - "Pagar todo" sale de la descripción del campo, y el significado de "% pagado" y de la columna "Pagado" llega a los lectores de pantalla;
    - la barra "Pagado" ya no usa el color de aviso;
    - se corrigió el texto de la columna.
  - **Bajos aceptados:**
    - al cambiar un pago, la lista se pide dos veces;
    - eliminar un acta no pide confirmación (ya era así antes de esta fase).

---

### Tarea 1: Punto de partida y fotos con el código actual

Las fotos se toman **antes de cambiar código**. La copia `gestpro_verif_tmp` se conserva hasta la tarea 5.

- [ ] **Paso 1: Comprobar la rama, el estado y las pruebas**

Run: `git branch --show-current`
Expected: `feature/contratacion`

Run: `git status --short`
Expected: como mucho, `public/` (si corre `npm run watch`) y las dos imágenes del usuario.

Run: `php artisan test`
Expected: pasan todas, 1455. Si alguna falla, detenerse y avisar.

Run: `npm test`
Expected: pasan todas, 997.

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
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c14_antes_$f.json" gestpro_verif_tmp; DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c14_tablas_antes_$f.json" gestpro_verif_tmp --solo-tablas; done
```

Expected: `Expedientes: 14, filas: 331, plantillas: 5, requisitos: 241` y `Contratos: 7, procesos: 3, actas: 2, expedientes: 14`, con las cifras actuales de `gest_pro`.

---

### Tarea 2: API de pagos del contrato (migración 27)

La migración 27 con la tabla `pagos_contrato`, el modelo `PagoContrato` y sus relaciones; el servicio `PagosContrato` y `PagoContratoController` con la lista y su resumen, crear, editar (con versión, archivo nuevo o `quitar_archivo`) y eliminar, con los topes del acta y del anticipo calculados con `BigDecimal` bajo el bloqueo del contrato, y el historial; la lógica de archivos de la 7C pasa a `ArchivosEnCarpeta`; los comprobantes en `public/pagos_contratos`; `pagado` y `porcentaje_pagado` en los listados y `pagado` por acta; un acta con pagos no se elimina, un contrato con pagos se anula, y editar el contrato no deja el anticipo pactado por debajo de lo pagado. El contrato no cambia.

**Files:**
- Create: `app/Http/Controllers/PagoContratoController.php`
- Create: `app/Models/PagoContrato.php`
- Create: `app/Services/Contratacion/ArchivosEnCarpeta.php`
- Create: `app/Services/Contratacion/PagosContrato.php`
- Create: `database/migrations/2026_12_03_100026_create_pagos_contrato_table.php`
- Test (create): `tests/Feature/Contratacion/PagosContratoApiTest.php`
- Modify: `.gitignore`
- Modify: `app/Http/Controllers/ProyectoController.php`
- Modify: `app/Models/AvanceFinanciero.php`
- Modify: `app/Models/Contrato.php`
- Modify: `app/Services/Contratacion/ContratosService.php`
- Modify: `app/Services/Contratacion/InformesSupervision.php`
- Modify: `routes/contratacion.php`
- Test: `tests/Feature/Contratacion/ContratosApiTest.php`
- Test: `tests/Feature/Contratacion/ContratosBusquedaApiTest.php`
- Test: `tests/Feature/Contratacion/InformesSupervisionApiTest.php`

- [ ] **Paso 1: Escribir las pruebas que fallan**

Crear `tests/Feature/Contratacion/PagosContratoApiTest.php`:

```php
<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\Contrato;
use App\Models\PagoContrato;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Contratacion\ArchivosEnCarpeta;
use App\Services\Contratacion\InformesSupervision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 8A: pagos reales del contrato (GET/POST /contratos/{id}/pagos, POST/DELETE
 * /pagos-contrato/{id}): los topes por acta y del anticipo, el archivo del comprobante en
 * public/pagos_contratos, el historial, `pagado` y `porcentaje_pagado` en los listados, `pagado` por
 * acta y la migración 27. Hoy es el 3 de diciembre de 2026 (en Bogotá) salvo que la prueba diga
 * otra cosa. Los números son los del contrato 6 de gest_pro: valor 5.000.000.000, anticipo del
 * 50 % y un acta con valor presente 1.000.000.000. La carpeta pública es una temporal: nada queda
 * en public/.
 */
class PagosContratoApiTest extends TestCase
{
    use RefreshDatabase;

    private const HOY = '2026-12-03';

    private const CARPETA = 'pagos_contratos';

    private Proyecto $proyecto;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(self::HOY . ' 10:00:00');
        $this->proyecto = Proyecto::create(['nombre' => 'Vía terciaria']);
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-pagos-' . uniqid();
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

    /** Como el contrato 6: 5.000.000.000 con anticipo del 50 %. */
    private function contrato(array $mas = []): Contrato
    {
        return Contrato::create([
            'proyecto' => $this->proyecto->id,
            'n_contrato' => 'C-006-2026',
            'objeto' => 'Mejoramiento de la vía terciaria',
            'valor_inicial' => 5000000000,
            'valor' => 5000000000,
            'fecha_inicio' => '2026-06-01',
            'fecha_fin_inicial' => '2027-05-31',
            'fecha_fin' => '2027-05-31',
            'avance_fisico' => 45,
            'avance_financiero' => 40,
            'anticipo' => true,
            'porcentaje_anticipo' => 50,
            'estado' => Contrato::EN_EJECUCION,
            ...$mas,
        ]);
    }

    /** Como el acta del contrato 6: facturado 2.000.000.000, amortización 1.000.000.000, presente 1.000.000.000. */
    private function acta(Contrato $contrato, array $mas = []): int
    {
        return DB::table('avance_financiero')->insertGetId([
            'contrato_id' => $contrato->id,
            'descripcion' => 'Acta parcial 1',
            'fecha_acta' => '2026-11-15',
            'valor_facturado' => 2000000000,
            'amortizacion_50' => 1000000000,
            'valor_presente_acta' => 1000000000,
            'porcentaje_ejecutado' => 40,
            ...$mas,
        ]);
    }

    private function datos(array $mas = []): array
    {
        return [
            'concepto' => 'acta',
            'fecha_pago' => '2026-11-20',
            'valor' => '600000000',
            'numero_comprobante' => 'OP-123',
            'observacion' => 'Primer pago del acta.',
            ...$mas,
        ];
    }

    private function crear(Contrato $contrato, array $mas = [], Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->post("/GestPro/contratos/{$contrato->id}/pagos", $this->datos($mas), ['Accept' => 'application/json']);
    }

    private function editar(int $pago, array $datos, Rol|User $quien = Rol::Gestor, bool $conVersion = true)
    {
        if ($conVersion) {
            $datos = ['actualizado' => $this->version($pago), ...$datos];
        }

        return $this->como($quien)->post("/GestPro/pagos-contrato/{$pago}", $datos, ['Accept' => 'application/json']);
    }

    private function eliminar(int $pago, Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->deleteJson("/GestPro/pagos-contrato/{$pago}");
    }

    private function version(int $pago): ?string
    {
        return PagoContrato::find($pago)?->updated_at?->format('Y-m-d H:i:s');
    }

    private function pdf(string $nombre = 'comprobante.pdf', int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, $kb, 'application/pdf');
    }

    private function enDisco(?string $ruta): bool
    {
        return $ruta !== null && is_file($this->publico . DIRECTORY_SEPARATOR . $ruta);
    }

    /** Los archivos de la carpeta de pagos (ver InformesSupervisionApiTest::archivos()). */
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

    /** Lo que los pagos no deben tocar del contrato. */
    private function intocable(Contrato $contrato): array
    {
        $c = $contrato->fresh();

        return [
            $c->avance_fisico, $c->avance_financiero, (string) $c->valor, (string) $c->valor_inicial,
            $c->fecha_fin?->format('Y-m-d'), $c->estado, $c->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function resumen(Contrato $contrato): array
    {
        return $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$contrato->id}/pagos")->assertOk()->json('resumen');
    }

    // ------------------------------------------------------------------ permisos y 404

    public function test_sin_token_responde_401_y_consulta_lee_pero_no_escribe(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = PagoContrato::create([
            'contrato_id' => $c->id, 'acta_id' => $acta, 'concepto' => 'acta', 'fecha_pago' => '2026-11-20', 'valor' => 100,
        ])->id;

        $this->getJson("/GestPro/contratos/{$c->id}/pagos")->assertUnauthorized();
        $this->postJson("/GestPro/contratos/{$c->id}/pagos", $this->datos(['acta_id' => $acta]))->assertUnauthorized();
        $this->postJson("/GestPro/pagos-contrato/{$id}", ['valor' => '5'])->assertUnauthorized();
        $this->deleteJson("/GestPro/pagos-contrato/{$id}")->assertUnauthorized();

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/pagos")->assertOk()->assertJsonCount(1, 'pagos');
        $this->crear($c, ['acta_id' => $acta], Rol::Consulta)->assertForbidden();
        $this->editar($id, ['valor' => '5'], Rol::Consulta)->assertForbidden();
        $this->eliminar($id, Rol::Consulta)->assertForbidden();

        $this->assertSame(1, PagoContrato::count());
        $this->assertSame('100.00', PagoContrato::find($id)->valor);

        $this->crear($c, ['acta_id' => $acta], Rol::Administrador)->assertCreated();
    }

    public function test_lo_que_no_existe_responde_404(): void
    {
        $this->como()->getJson('/GestPro/contratos/9999/pagos')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/contratos/9999/pagos', $this->datos())
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/pagos-contrato/9999', ['actualizado' => '2026-12-03 10:00:00'])
            ->assertNotFound()->assertExactJson(['mensaje' => 'El pago no existe.']);
        $this->como()->deleteJson('/GestPro/pagos-contrato/9999')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El pago no existe.']);
        $this->como()->getJson('/GestPro/contratos/12345678901234567890/pagos')->assertNotFound();
    }

    // ------------------------------------------------------------------ crear

    public function test_crea_un_pago_de_acta_sin_archivo(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $usuario = User::factory()->create(['rol' => Rol::Gestor, 'name' => 'Ana Gestora']);
        $antes = $this->intocable($c);

        $r = $this->crear($c, ['acta_id' => $acta, 'numero_comprobante' => '  OP-123  '], $usuario)->assertCreated();

        $id = $r->json('pago.id');
        $r->assertExactJson([
            'success' => true,
            'pago' => [
                'id' => $id,
                'concepto' => 'acta',
                'acta_id' => $acta,
                'acta' => ['id' => $acta, 'descripcion' => 'Acta parcial 1', 'fecha_acta' => '2026-11-15'],
                'fecha_pago' => '2026-11-20',
                'valor' => '600000000.00',
                'numero_comprobante' => 'OP-123',
                'observacion' => 'Primer pago del acta.',
                'nombre_archivo' => null,
                'ruta_archivo' => null,
                'usuario_creo' => 'Ana Gestora',
                'created_at' => '2026-12-03 10:00:00',
                'updated_at' => '2026-12-03 10:00:00',
            ],
            'resumen' => [
                'facturado' => '2000000000.00',
                'por_pagar_actas' => '1000000000.00',
                'pagado_actas' => '600000000.00',
                'anticipo_pactado' => '2500000000.00',
                'pagado_anticipo' => '0.00',
                'pagado' => '600000000.00',
                'saldo_por_pagar' => '2900000000.00',
                'porcentaje_pagado' => 12,
                'por_acta' => [
                    (string) $acta => ['tope' => '1000000000.00', 'pagado' => '600000000.00', 'saldo' => '400000000.00'],
                ],
            ],
        ]);
        $fila = PagoContrato::find($id);
        $this->assertSame($c->id, (int) $fila->contrato_id);
        $this->assertSame($usuario->id, (int) $fila->usuario_creo_id);
        $this->assertSame([], $this->archivos());
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_crea_el_pago_del_anticipo_con_archivo(): void
    {
        $c = $this->contrato();

        $r = $this->crear($c, [
            'concepto' => 'anticipo', 'valor' => '2500000000', 'numero_comprobante' => '', 'observacion' => '',
            'archivo' => $this->pdf('Comprobante anticipo.PDF'),
        ])->assertCreated();

        $r->assertJsonPath('pago.concepto', 'anticipo')
            ->assertJsonPath('pago.acta_id', null)
            ->assertJsonPath('pago.acta', null)
            ->assertJsonPath('pago.numero_comprobante', null)
            ->assertJsonPath('pago.observacion', null)
            ->assertJsonPath('pago.nombre_archivo', 'Comprobante anticipo.PDF')
            ->assertJsonPath('resumen.pagado_anticipo', '2500000000.00')
            ->assertJsonPath('resumen.pagado', '2500000000.00')
            ->assertJsonPath('resumen.porcentaje_pagado', 50);
        $this->assertMatchesRegularExpression('#^pagos_contratos/\d+_[0-9a-f]+\.pdf$#', $r->json('pago.ruta_archivo'));
        $this->assertTrue($this->enDisco($r->json('pago.ruta_archivo')));
        $this->assertCount(1, $this->archivos());
    }

    public function test_el_anticipo_ignora_el_acta_que_venga(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);

        $this->crear($c, ['concepto' => 'anticipo', 'acta_id' => $acta, 'valor' => '100'])->assertCreated()
            ->assertJsonPath('pago.acta_id', null);
    }

    // ------------------------------------------------------------------ topes

    public function test_el_pago_exacto_al_tope_se_acepta_y_un_centavo_mas_no(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);

        $this->crear($c, ['acta_id' => $acta, 'valor' => '1000000000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $1.000.000.000,00.');
        $this->crear($c, ['acta_id' => $acta, 'valor' => '1000000000.00'])->assertCreated();
        $this->crear($c, ['acta_id' => $acta, 'valor' => '0.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $0,00.');

        $this->assertSame(1, PagoContrato::count());
    }

    public function test_varios_pagos_parciales_de_un_acta(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);

        $this->crear($c, ['acta_id' => $acta, 'valor' => '600000000'])->assertCreated();
        $this->crear($c, ['acta_id' => $acta, 'valor' => '500000000'])->assertUnprocessable()
            ->assertJsonPath('message', 'El pago supera lo que queda por pagar: $400.000.000,00.')
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $400.000.000,00.');
        $this->crear($c, ['acta_id' => $acta, 'valor' => '150000000.25'])->assertCreated();
        $this->crear($c, ['acta_id' => $acta, 'valor' => '249999999.76'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $249.999.999,75.');
        $this->crear($c, ['acta_id' => $acta, 'valor' => '249999999.75'])->assertCreated()
            ->assertJsonPath("resumen.por_acta.{$acta}", ['tope' => '1000000000.00', 'pagado' => '1000000000.00', 'saldo' => '0.00']);
    }

    public function test_el_tope_del_acta_sin_valor_presente_es_lo_facturado_y_sin_nada_es_cero(): void
    {
        $c = $this->contrato();
        $sinPresente = $this->acta($c, ['valor_presente_acta' => null, 'valor_facturado' => 300.5]);
        $vacia = $this->acta($c, ['descripcion' => 'Vacía', 'valor_presente_acta' => null, 'valor_facturado' => null]);

        $this->crear($c, ['acta_id' => $sinPresente, 'valor' => '300.51'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $300,50.');
        $this->crear($c, ['acta_id' => $sinPresente, 'valor' => '300.50'])->assertCreated();
        $this->crear($c, ['acta_id' => $vacia, 'valor' => '1'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $0,00.');
    }

    public function test_el_tope_del_anticipo(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2500000000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $2.500.000.000,00.');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1000000000'])->assertCreated();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1500000000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $1.500.000.000,00.');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1500000000'])->assertCreated();
    }

    public function test_el_anticipo_se_redondea_a_dos_decimales(): void
    {
        // 1.000.000,01 × 33 % = 330.000,0033 → 330.000,00
        $c = $this->contrato(['valor_inicial' => '1000000.01', 'valor' => '1000000.01', 'porcentaje_anticipo' => 33]);

        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '330000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $330.000,00.');
        $this->assertSame('330000.00', $this->resumen($c)['anticipo_pactado']);
    }

    public function test_sin_anticipo_o_sin_porcentaje_no_se_paga_anticipo(): void
    {
        $sin = $this->contrato(['n_contrato' => 'SIN', 'anticipo' => false, 'porcentaje_anticipo' => null]);
        $sinPorcentaje = $this->contrato(['n_contrato' => 'C-001', 'anticipo' => true, 'porcentaje_anticipo' => null]);

        $this->crear($sin, ['concepto' => 'anticipo', 'valor' => '1'])->assertUnprocessable()
            ->assertJsonPath('message', 'El contrato no tiene anticipo.')
            ->assertJsonPath('errors.concepto.0', 'El contrato no tiene anticipo.');
        $this->crear($sinPorcentaje, ['concepto' => 'anticipo', 'valor' => '1'])->assertUnprocessable()
            ->assertJsonPath('errors.concepto.0', 'Escribe primero el porcentaje del anticipo del contrato.');

        $this->assertSame(0, PagoContrato::count());
        $this->assertNull($this->resumen($sin)['anticipo_pactado']);
        $this->assertNull($this->resumen($sinPorcentaje)['anticipo_pactado']);
    }

    public function test_editar_descuenta_el_propio_pago(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta, 'valor' => '600000000'])->json('pago.id');

        $this->editar($id, ['valor' => '1000000000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $1.000.000.000,00.');
        $this->editar($id, ['valor' => '1000000000'])->assertOk()
            ->assertJsonPath('pago.valor', '1000000000.00')
            ->assertJsonPath('resumen.pagado_actas', '1000000000.00');
    }

    public function test_cambiar_de_acta_o_de_concepto_usa_el_tope_del_destino(): void
    {
        $c = $this->contrato();
        $acta1 = $this->acta($c);
        $acta2 = $this->acta($c, ['descripcion' => 'Acta parcial 2', 'fecha_acta' => '2026-11-25']);
        $this->crear($c, ['acta_id' => $acta1, 'valor' => '1000000000'])->assertCreated();
        $id = $this->crear($c, ['acta_id' => $acta2, 'valor' => '500000000', 'fecha_pago' => '2026-11-26'])->json('pago.id');

        $this->editar($id, ['acta_id' => $acta1])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $0,00.');
        $this->editar($id, ['concepto' => 'anticipo'])->assertOk()
            ->assertJsonPath('pago.concepto', 'anticipo')
            ->assertJsonPath('pago.acta_id', null)
            ->assertJsonPath("resumen.por_acta.{$acta2}.pagado", '0.00')
            ->assertJsonPath('resumen.pagado_anticipo', '500000000.00');
        // Volver a un acta exige elegirla.
        $this->editar($id, ['concepto' => 'acta'])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige el acta que se paga.');
        $this->editar($id, ['concepto' => 'acta', 'acta_id' => $acta2])->assertOk()
            ->assertJsonPath('pago.acta_id', $acta2);
    }

    public function test_el_acta_debe_ser_del_contrato(): void
    {
        $c = $this->contrato();
        $otro = $this->contrato(['n_contrato' => 'OTRO']);
        $ajena = $this->acta($otro);

        $this->crear($c, ['acta_id' => $ajena])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige un acta de este contrato.');
        $this->crear($c, ['acta_id' => 99999])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige un acta de este contrato.');
        $this->crear($c, ['acta_id' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige el acta que se paga.');

        $propia = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $propia])->json('pago.id');
        $this->editar($id, ['acta_id' => $ajena])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige un acta de este contrato.');
        $this->assertSame(1, PagoContrato::count());
    }

    // ------------------------------------------------------------------ validaciones

    public static function invalidos(): array
    {
        return [
            'sin concepto' => [['concepto' => ''], 'concepto', 'Elige qué se paga: un acta o el anticipo.'],
            'concepto fuera de la lista' => [['concepto' => 'otro'], 'concepto', 'Elige qué se paga: un acta o el anticipo.'],
            'sin fecha' => [['fecha_pago' => ''], 'fecha_pago', 'Escribe la fecha de pago.'],
            'fecha sin formato' => [['fecha_pago' => '20/11/2026'], 'fecha_pago', 'Escribe la fecha de pago como año-mes-día.'],
            'fecha futura' => [['fecha_pago' => '2026-12-04'], 'fecha_pago', 'La fecha de pago no puede ser posterior a hoy.'],
            'fecha anterior al acta' => [['fecha_pago' => '2026-11-14'], 'fecha_pago', 'La fecha de pago no puede ser anterior a la del acta.'],
            'sin valor' => [['valor' => ''], 'valor', 'Escribe el valor del pago.'],
            'valor no numérico' => [['valor' => 'mil'], 'valor', 'Escribe el valor del pago como un número.'],
            'valor cero' => [['valor' => '0'], 'valor', 'El valor del pago debe ser mayor que cero.'],
            'valor negativo' => [['valor' => '-5'], 'valor', 'El valor del pago debe ser mayor que cero.'],
            'valor con tres decimales' => [['valor' => '100.005'], 'valor', 'El valor del pago admite hasta dos decimales.'],
            'valor enorme' => [['valor' => '10000000000000'], 'valor', 'El valor del pago es demasiado grande.'],
            'comprobante muy largo' => [['numero_comprobante' => str_repeat('1', 51)], 'numero_comprobante', 'El número del comprobante admite hasta 50 caracteres.'],
            'observación muy larga' => [['observacion' => str_repeat('a', 2001)], 'observacion', 'La observación admite hasta 2000 caracteres.'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_valida_cada_campo_con_su_mensaje(array $datos, string $campo, string $mensaje): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);

        $this->crear($c, ['acta_id' => $acta, ...$datos])->assertUnprocessable()->assertJsonPath("errors.{$campo}.0", $mensaje);

        $this->assertSame(0, PagoContrato::count());
    }

    public function test_la_fecha_de_pago_no_es_posterior_a_hoy_en_bogota(): void
    {
        // 03:00 del 4 en UTC son las 22:00 del 3 en Bogotá: hoy es el 3.
        $this->travelTo('2026-12-04 03:00:00');
        $c = $this->contrato();

        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1', 'fecha_pago' => '2026-12-04'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_pago.0', 'La fecha de pago no puede ser posterior a hoy.');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1', 'fecha_pago' => '2026-12-03'])->assertCreated();

        // 05:00 del 4 en UTC ya es el 4 en Bogotá.
        $this->travelTo('2026-12-04 05:00:00');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1', 'fecha_pago' => '2026-12-04'])->assertCreated();
    }

    public function test_el_pago_el_mismo_dia_del_acta_se_acepta_y_editar_valida_las_fechas(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta, 'fecha_pago' => '2026-11-15'])->assertCreated()->json('pago.id');

        $this->editar($id, ['fecha_pago' => '2026-11-14'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_pago.0', 'La fecha de pago no puede ser anterior a la del acta.');
        $this->editar($id, ['fecha_pago' => '2026-12-31'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_pago.0', 'La fecha de pago no puede ser posterior a hoy.');
        // Pasar a un acta posterior a la fecha guardada.
        $tarde = $this->acta($c, ['descripcion' => 'Acta 2', 'fecha_acta' => '2026-11-30']);
        $this->editar($id, ['acta_id' => $tarde])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_pago.0', 'La fecha de pago no puede ser anterior a la del acta.');
        $this->editar($id, ['valor' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'Escribe el valor del pago.');

        $this->assertSame('2026-11-15', PagoContrato::find($id)->fecha_pago->format('Y-m-d'));
    }

    public function test_el_archivo_tiene_las_reglas_de_los_informes(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['concepto' => 'anticipo', 'archivo' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.');
        $this->crear($c, ['concepto' => 'anticipo', 'archivo' => $this->pdf('x.html')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.');
        $this->crear($c, ['concepto' => 'anticipo', 'archivo' => $this->pdf('grande.pdf', 10241)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo admite hasta 10 MB.');
        // Un pago que excede no deja su archivo.
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2500000000.01', 'archivo' => $this->pdf()])->assertUnprocessable();

        $this->assertSame(0, PagoContrato::count());
        $this->assertSame([], $this->archivos());
        // La lista blanca es la misma de los informes de supervisión.
        $this->assertSame(InformesSupervision::EXTENSIONES, ArchivosEnCarpeta::EXTENSIONES);
        $this->assertSame(InformesSupervision::TIPO_DE_ARCHIVO, ArchivosEnCarpeta::TIPO_DE_ARCHIVO);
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
            $this->crear($c, ['concepto' => 'anticipo', 'valor' => '10', 'archivo' => $this->pdf()]);
            $this->fail('Debía fallar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Falla simulada del historial.', $e->getMessage());
        }

        $this->assertSame(0, PagoContrato::count());
        $this->assertSame([], $this->archivos());
    }

    // ------------------------------------------------------------------ estado del contrato

    public function test_un_contrato_anulado_no_recibe_pagos_pero_se_editan_y_eliminan_los_suyos(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta])->json('pago.id');
        DB::table('contratos')->where('id', $c->id)->update(['estado' => Contrato::ANULADO]);

        $this->crear($c, ['acta_id' => $acta, 'valor' => '1', 'archivo' => $this->pdf()])->assertUnprocessable()
            ->assertExactJson(['mensaje' => 'El contrato está anulado.']);
        $this->assertSame([], $this->archivos());

        $this->editar($id, ['valor' => '500000000'])->assertOk();
        $this->eliminar($id)->assertOk();
        $this->assertSame(0, PagoContrato::count());
    }

    // ------------------------------------------------------------------ lista y resumen

    public function test_la_lista_va_de_la_fecha_de_pago_mas_reciente_a_la_mas_antigua(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $viejo = $this->crear($c, ['acta_id' => $acta, 'valor' => '1', 'fecha_pago' => '2026-11-16'])->json('pago.id');
        $mismoDia1 = $this->crear($c, ['acta_id' => $acta, 'valor' => '2'])->json('pago.id');
        $mismoDia2 = $this->crear($c, ['concepto' => 'anticipo', 'valor' => '3'])->json('pago.id');
        $this->crear($this->contrato(['n_contrato' => 'OTRO']), ['concepto' => 'anticipo', 'valor' => '4']);

        $lista = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/pagos")->assertOk()->json();

        $this->assertSame(['pagos', 'resumen'], array_keys($lista));
        $this->assertSame([$mismoDia2, $mismoDia1, $viejo], array_column($lista['pagos'], 'id'));
        $this->assertSame(
            ['id', 'concepto', 'acta_id', 'acta', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion',
                'nombre_archivo', 'ruta_archivo', 'usuario_creo', 'created_at', 'updated_at'],
            array_keys($lista['pagos'][0]),
        );
        $this->assertSame('6.00', $lista['resumen']['pagado']);

        $vacio = $this->contrato(['n_contrato' => 'V', 'valor' => 0, 'valor_inicial' => 0]);
        $this->assertSame([
            'pagos' => [],
            'resumen' => [
                'facturado' => '0.00', 'por_pagar_actas' => '0.00', 'pagado_actas' => '0.00', 'anticipo_pactado' => '0.00',
                'pagado_anticipo' => '0.00', 'pagado' => '0.00', 'saldo_por_pagar' => '0.00', 'porcentaje_pagado' => null, 'por_acta' => [],
            ],
        ], $this->como()->getJson("/GestPro/contratos/{$vacio->id}/pagos")->assertOk()->json());
    }

    public function test_el_resumen_con_los_numeros_del_contrato_6(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $this->crear($c, ['acta_id' => $acta, 'valor' => '600000000'])->assertCreated();
        $this->crear($c, ['acta_id' => $acta, 'valor' => '500000000'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $400.000.000,00.');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2500000000', 'fecha_pago' => '2026-06-15'])->assertCreated();

        $this->assertSame([
            'facturado' => '2000000000.00',
            'por_pagar_actas' => '1000000000.00',
            'pagado_actas' => '600000000.00',
            'anticipo_pactado' => '2500000000.00',
            'pagado_anticipo' => '2500000000.00',
            'pagado' => '3100000000.00',
            'saldo_por_pagar' => '400000000.00',
            'porcentaje_pagado' => 62, // en JSON, un número sin decimales
            'por_acta' => [$acta => ['tope' => '1000000000.00', 'pagado' => '600000000.00', 'saldo' => '400000000.00']],
        ], $this->resumen($c));
    }

    public function test_el_porcentaje_pagado_es_sobre_el_valor_vigente_con_dos_decimales(): void
    {
        $c = $this->contrato(['valor' => 3000000000]);
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1000000000'])->assertCreated();

        $this->assertSame(33.33, $this->resumen($c)['porcentaje_pagado']);
    }

    // ------------------------------------------------------------------ editar y eliminar

    public function test_editar_sin_version_o_con_una_vieja(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta])->json('pago.id');
        $vieja = $this->version($id);
        $this->travelTo(self::HOY . ' 10:05:00');
        $this->editar($id, ['observacion' => 'Primero.'])->assertOk();

        $this->editar($id, ['observacion' => 'Segundo.', 'actualizado' => $vieja], Rol::Gestor, false)->assertStatus(409)
            ->assertExactJson(['mensaje' => 'Otra persona cambió este pago mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.']);
        $this->editar($id, ['observacion' => 'Tercero.'], Rol::Gestor, false)->assertUnprocessable()
            ->assertJsonValidationErrors('actualizado');

        $this->assertSame('Primero.', PagoContrato::find($id)->observacion);
    }

    public function test_editar_sin_cambios_no_cambia_la_version_ni_el_historial(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta])->json('pago.id');
        $version = $this->version($id);
        $this->travelTo(self::HOY . ' 12:00:00');

        $this->editar($id, ['valor' => '600000000.00', 'numero_comprobante' => 'OP-123'])->assertOk();

        $this->assertSame($version, $this->version($id));
        $this->assertSame(['pago_registrado'], array_column($this->eventos($c), 0));
    }

    public function test_reemplazar_y_quitar_el_archivo_y_eliminar_el_pago_lo_borran(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['concepto' => 'anticipo', 'valor' => '10', 'archivo' => $this->pdf('v1.pdf')])->json('pago.id');
        $v1 = PagoContrato::find($id)->ruta_archivo;

        $v2 = $this->editar($id, ['archivo' => UploadedFile::fake()->create('v2.docx', 5)])->assertOk()->json('pago.ruta_archivo');
        $this->assertFalse($this->enDisco($v1));
        $this->assertTrue($this->enDisco($v2));

        $this->editar($id, ['quitar_archivo' => '1'])->assertOk()->assertJsonPath('pago.ruta_archivo', null);
        $this->assertSame([], $this->archivos());

        $this->editar($id, ['archivo' => $this->pdf('v3.pdf')])->assertOk();
        $this->assertCount(1, $this->archivos());
        $antes = $this->intocable($c);
        $this->eliminar($id)->assertOk()->assertJsonPath('success', true)->assertJsonPath('mensaje', 'Pago eliminado.')
            ->assertJsonPath('resumen.pagado', '0.00');
        $this->assertSame([], $this->archivos());
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_el_historial_registra_los_tres_eventos(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta, 'archivo' => $this->pdf('op.pdf')])->json('pago.id');
        $this->travelTo(self::HOY . ' 11:00:00');
        $this->editar($id, ['valor' => '700000000', 'numero_comprobante' => 'OP-123'])->assertOk();
        $this->eliminar($id)->assertOk();

        $eventos = $this->eventos($c);
        $this->assertSame(['pago_registrado', 'pago_editado', 'pago_eliminado'], array_column($eventos, 0));
        $datos = [
            'pago_id' => $id,
            'concepto' => 'acta',
            'acta_id' => $acta,
            'fecha_pago' => '2026-11-20',
            'valor' => '600000000.00',
            'numero_comprobante' => 'OP-123',
            'observacion' => 'Primer pago del acta.',
            'archivo' => 'op.pdf',
        ];
        $this->assertSame([null, $datos], [$eventos[0][1], $eventos[0][2]]);
        $this->assertSame(
            [['pago_id' => $id, 'valor' => '600000000.00'], ['pago_id' => $id, 'valor' => '700000000.00']],
            [$eventos[1][1], $eventos[1][2]],
        );
        $this->assertSame([[...$datos, 'valor' => '700000000.00'], null], [$eventos[2][1], $eventos[2][2]]);
    }

    public function test_los_pagos_no_tocan_el_contrato(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $antes = $this->intocable($c);
        $this->travelTo(self::HOY . ' 11:00:00');

        $id = $this->crear($c, ['acta_id' => $acta])->json('pago.id');
        $this->editar($id, ['valor' => '1000000000'])->assertOk();
        $this->eliminar($id)->assertOk();

        $this->assertSame($antes, $this->intocable($c));
    }

    // ------------------------------------------------------------------ actas y contratos con pagos

    public function test_no_se_elimina_un_acta_con_pagos(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c, ['anexo' => 'actas_avance/acta.pdf']);
        File::ensureDirectoryExists($this->publico . '/actas_avance');
        file_put_contents($this->publico . '/actas_avance/acta.pdf', 'x');
        $this->crear($c, ['acta_id' => $acta])->assertCreated();

        $this->como()->postJson('/GestPro/eliminarActaFinanciera', ['id' => $acta])->assertUnprocessable()
            ->assertExactJson(['success' => false, 'mensaje' => 'El acta tiene pagos registrados: elimínalos primero.']);

        $this->assertTrue(DB::table('avance_financiero')->where('id', $acta)->exists());
        $this->assertFileExists($this->publico . '/actas_avance/acta.pdf');

        // Sin pagos, sí.
        $this->eliminar(PagoContrato::first()->id)->assertOk();
        $this->como()->postJson('/GestPro/eliminarActaFinanciera', ['id' => $acta])->assertOk()->assertJsonPath('success', true);
        $this->assertFalse(DB::table('avance_financiero')->where('id', $acta)->exists());
    }

    // ------------------------------------------------------------------ editar el contrato con el anticipo pagado

    /** Edita el contrato por /guardarContrato con solo los obligatorios y `$mas`. */
    private function editarContrato(Contrato $contrato, array $mas)
    {
        $contrato = $contrato->fresh();
        $form = [
            'id' => $contrato->id,
            'actualizado' => $contrato->updated_at?->format('Y-m-d H:i:s'),
            'n_contrato' => $contrato->n_contrato,
            'objeto' => $contrato->objeto,
            'valor_inicial' => $contrato->valor_inicial,
            'estado' => $contrato->estado,
            ...$mas,
        ];

        return $this->como()->postJson('/GestPro/guardarContrato', ['formContrato' => $form]);
    }

    /** Las columnas del anticipo, tal como quedaron. */
    private function anticipoDe(Contrato $contrato): array
    {
        $fila = DB::table('contratos')->where('id', $contrato->id)->first(['anticipo', 'porcentaje_anticipo', 'valor_inicial']);

        return [(bool) $fila->anticipo, $fila->porcentaje_anticipo === null ? null : (int) $fila->porcentaje_anticipo, sprintf('%.2f', $fila->valor_inicial)];
    }

    private const POR_DEBAJO = 'Ya se pagaron $2.000.000.000,00 del anticipo: el anticipo pactado no puede quedar por debajo.';

    public function test_no_se_baja_el_porcentaje_del_anticipo_por_debajo_de_lo_pagado(): void
    {
        // 50 % de 5.000.000.000 = 2.500.000.000; se pagan 2.000.000.000.
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1500000000'])->assertCreated();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '500000000'])->assertCreated();
        $antes = $this->anticipoDe($c);

        // 30 % = 1.500.000.000 < 2.000.000.000.
        $this->editarContrato($c, ['porcentaje_anticipo' => 30])->assertUnprocessable()
            ->assertJsonPath('errors.porcentaje_anticipo.0', self::POR_DEBAJO)
            ->assertJsonMissingValidationErrors(['anticipo', 'valor_inicial']);
        // Sin porcentaje, el anticipo pactado queda en nada.
        $this->editarContrato($c, ['porcentaje_anticipo' => null])->assertUnprocessable()
            ->assertJsonPath('errors.porcentaje_anticipo.0', self::POR_DEBAJO);

        $this->assertSame($antes, $this->anticipoDe($c));
        $this->assertSame('2000000000.00', $this->resumen($c)['pagado_anticipo']);
    }

    public function test_no_se_baja_el_valor_inicial_por_debajo_de_lo_pagado_del_anticipo(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2000000000'])->assertCreated();
        $antes = $this->anticipoDe($c);

        // 50 % de 3.999.999.998 = 1.999.999.999 < 2.000.000.000.
        $this->editarContrato($c, ['valor_inicial' => '3999999998'])->assertUnprocessable()
            ->assertJsonPath('errors.valor_inicial.0', self::POR_DEBAJO)
            ->assertJsonMissingValidationErrors(['anticipo', 'porcentaje_anticipo']);

        $this->assertSame($antes, $this->anticipoDe($c));
    }

    public function test_no_se_quita_el_anticipo_con_pagos_del_anticipo(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2000000000'])->assertCreated();
        $antes = $this->anticipoDe($c);

        $this->editarContrato($c, ['anticipo' => false])->assertUnprocessable()
            ->assertJsonPath('errors.anticipo.0', 'Ya se pagaron $2.000.000.000,00 del anticipo: elimina esos pagos antes de quitar el anticipo.')
            ->assertJsonMissingValidationErrors(['porcentaje_anticipo', 'valor_inicial']);
        // Con los tres cambios, el error es el del primero: el anticipo.
        $this->editarContrato($c, ['anticipo' => false, 'porcentaje_anticipo' => 10, 'valor_inicial' => '1000'])->assertUnprocessable()
            ->assertJsonPath('errors.anticipo.0', 'Ya se pagaron $2.000.000.000,00 del anticipo: elimina esos pagos antes de quitar el anticipo.')
            ->assertJsonMissingValidationErrors(['porcentaje_anticipo', 'valor_inicial']);

        $this->assertSame($antes, $this->anticipoDe($c));

        // Sin los pagos del anticipo, sí.
        $this->eliminar(PagoContrato::first()->id)->assertOk();
        $this->editarContrato($c, ['anticipo' => false])->assertOk();
        $this->assertSame([false, 50, '5000000000.00'], $this->anticipoDe($c));
    }

    public function test_si_cambian_el_porcentaje_y_el_valor_el_error_va_en_el_porcentaje(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2000000000'])->assertCreated();

        $this->editarContrato($c, ['porcentaje_anticipo' => 30, 'valor_inicial' => '3000000000'])->assertUnprocessable()
            ->assertJsonPath('errors.porcentaje_anticipo.0', self::POR_DEBAJO)
            ->assertJsonMissingValidationErrors(['anticipo', 'valor_inicial']);
    }

    public function test_se_permite_subir_el_anticipo_o_bajarlo_sin_quedar_por_debajo_de_lo_pagado(): void
    {
        $c = $this->contrato(['porcentaje_anticipo' => 30]);
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1500000000'])->assertCreated();

        // Subir el porcentaje: 50 % = 2.500.000.000.
        $this->editarContrato($c, ['porcentaje_anticipo' => 50])->assertOk();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '500000000'])->assertCreated();
        // Bajarlo justo a lo pagado: 40 % = 2.000.000.000.
        $this->editarContrato($c, ['porcentaje_anticipo' => 40])->assertOk();
        // Bajar el valor inicial sin quedar por debajo: 40 % de 5.000.000.000 sigue = 2.000.000.000; subirlo también.
        $this->editarContrato($c, ['valor_inicial' => '6000000000'])->assertOk();
        $this->editarContrato($c, ['valor_inicial' => '5000000000', 'porcentaje_anticipo' => 40])->assertOk();
        // Cambiar otros campos no mira el anticipo.
        $this->editarContrato($c, ['objeto' => 'Otro objeto'])->assertOk();

        $this->assertSame([true, 40, '5000000000.00'], $this->anticipoDe($c));
        $r = $this->resumen($c);
        $this->assertSame(['2000000000.00', '2000000000.00'], [$r['anticipo_pactado'], $r['pagado_anticipo']]);
    }

    public function test_sin_pagos_del_anticipo_editar_el_anticipo_sigue_igual(): void
    {
        // Pagos de actas no cuentan.
        $c = $this->contrato();
        $acta = $this->acta($c);
        $this->crear($c, ['acta_id' => $acta])->assertCreated();

        $this->editarContrato($c, ['porcentaje_anticipo' => 0])->assertOk();
        $this->editarContrato($c, ['porcentaje_anticipo' => null, 'valor_inicial' => '1000'])->assertOk();
        $this->editarContrato($c, ['anticipo' => false])->assertOk();

        $this->assertSame([false, null, '1000.00'], $this->anticipoDe($c));
    }

    public function test_no_se_elimina_un_contrato_con_pagos(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '10'])->assertCreated();

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes o pagos: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, PagoContrato::count());
    }

    public function test_las_relaciones(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $this->crear($c, ['acta_id' => $acta])->assertCreated();
        $this->crear($this->contrato(['n_contrato' => 'Otro']), ['concepto' => 'anticipo', 'valor' => '1'])->assertCreated();

        $this->assertSame(1, $c->pagos()->count());
        $this->assertSame(1, \App\Models\AvanceFinanciero::find($acta)->pagos()->count());
        $this->assertSame($acta, PagoContrato::first()->acta->id);
        $this->assertSame($c->id, PagoContrato::first()->contrato->id);
    }

    // ------------------------------------------------------------------ listados

    public function test_pagado_y_porcentaje_pagado_en_los_listados_y_pagado_por_acta(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $otraActa = $this->acta($c, ['descripcion' => 'Acta parcial 2']);
        $this->crear($c, ['acta_id' => $acta, 'valor' => '600000000'])->assertCreated();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2500000000'])->assertCreated();
        $sinPagos = $this->contrato(['n_contrato' => 'SIN']);
        $sinValor = $this->contrato(['n_contrato' => 'CERO', 'valor' => null]);

        $esperado = [
            $c->id => ['3100000000.00', 62],
            $sinPagos->id => ['0.00', 0],
            $sinValor->id => ['0.00', null],
        ];

        $busqueda = collect($this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk()->json())->keyBy('id');
        $listado = collect($this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk()->json())->keyBy('id');
        $proyectos = collect(collect($this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk()->json())
            ->firstWhere('id', $this->proyecto->id)['contratos'])->keyBy('id');
        $ficha = collect($this->como(Rol::Consulta)->getJson("/GestPro/proyectos/{$this->proyecto->id}/ficha")->assertOk()->json('contratos'))->keyBy('id');

        foreach ($esperado as $id => [$pagado, $porcentaje]) {
            foreach (['búsqueda' => $busqueda, 'listado' => $listado, 'proyectos' => $proyectos, 'ficha' => $ficha] as $donde => $filas) {
                $this->assertSame($pagado, $filas[$id]['pagado'], "{$donde} #{$id}");
                $this->assertSame($porcentaje, $filas[$id]['porcentaje_pagado'], "{$donde} #{$id}");
            }
            $detalle = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$id}/detalle")->assertOk()->json();
            $this->assertSame($pagado, $detalle['pagado'], "detalle #{$id}");
            $this->assertSame($porcentaje, $detalle['porcentaje_pagado'], "detalle #{$id}");
        }

        // `pagado` por acta en las actas que viajan al front.
        $porActa = [$acta => '600000000.00', $otraActa => '0.00'];
        $detalle = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->json('avancesFinancieros');
        foreach (['detalle' => $detalle, 'listado' => $listado[$c->id]['avancesFinancieros'], 'proyectos' => $proyectos[$c->id]['avancesFinancieros']] as $donde => $actas) {
            $this->assertSame($porActa, collect($actas)->mapWithKeys(fn ($a) => [$a['id'] => $a['pagado']])->all(), $donde);
        }

        // Y en presentar(): la respuesta de guardar el contrato.
        $fresco = $c->fresh();
        $this->como()->postJson('/GestPro/guardarContrato', ['formContrato' => [
            'id' => $fresco->id, 'actualizado' => $fresco->updated_at->format('Y-m-d H:i:s'), 'n_contrato' => $fresco->n_contrato,
            'objeto' => $fresco->objeto, 'valor_inicial' => $fresco->valor_inicial, 'estado' => $fresco->estado, 'proyecto' => $fresco->proyecto,
        ], 'anexos' => null])->assertOk()
            ->assertJsonPath('contrato.pagado', '3100000000.00')
            ->assertJsonPath('contrato.porcentaje_pagado', 62);
    }

    /** @return list<string> las consultas registradas que leen pagos_contrato */
    private function consultasDePagos(): array
    {
        return array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'pagos_contrato')));
    }

    public function test_los_listados_no_hacen_consultas_de_pagos_por_fila(): void
    {
        $rutas = [
            'búsqueda' => '/GestPro/contratos/buscar',
            'proyectos' => '/GestPro/proyectos',
            'listado' => '/GestPro/listarContratos?proyecto=' . $this->proyecto->id,
        ];
        // Sin contratos: ninguna consulta de pagos.
        DB::enableQueryLog();
        foreach ($rutas as $ruta) {
            $this->como(Rol::Consulta)->getJson($ruta)->assertOk();
        }
        $this->assertSame([], $this->consultasDePagos());

        // Contratos sin actas: una consulta (la de los contratos).
        $a = $this->contrato(['n_contrato' => 'A']);
        $b = $this->contrato(['n_contrato' => 'B']);
        $this->crear($a, ['concepto' => 'anticipo', 'valor' => '1'])->assertCreated();
        foreach ($rutas as $donde => $ruta) {
            DB::flushQueryLog();
            $this->como(Rol::Consulta)->getJson($ruta)->assertOk();
            $this->assertCount(1, $this->consultasDePagos(), $donde);
        }

        // Muchas actas y pagos: la de los contratos y una de las actas (en las rutas que traen actas).
        foreach ([$a, $b] as $c) {
            foreach ([1, 2] as $n) {
                $acta = $this->acta($c, ['descripcion' => "Acta {$n}"]);
                $this->crear($c, ['acta_id' => $acta, 'valor' => '5'])->assertCreated();
            }
        }
        $this->contrato(['n_contrato' => 'C']);
        foreach (['búsqueda' => 1, 'proyectos' => 2, 'listado' => 2] as $donde => $consultas) {
            DB::flushQueryLog();
            $this->como(Rol::Consulta)->getJson($rutas[$donde])->assertOk();
            $this->assertCount($consultas, $this->consultasDePagos(), $donde);
        }
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$a->id}/detalle")->assertOk();
        $this->assertCount(2, $this->consultasDePagos(), 'detalle');
    }

    // ------------------------------------------------------------------ migración

    private function migracion(): object
    {
        return require database_path('migrations/2026_12_03_100026_create_pagos_contrato_table.php');
    }

    public function test_la_migracion_crea_la_tabla_y_su_rollback_se_detiene_con_pagos(): void
    {
        $columnas = collect(Schema::getColumns('pagos_contrato'))->keyBy('name');
        foreach (['acta_id', 'numero_comprobante', 'observacion', 'nombre_archivo', 'ruta_archivo', 'usuario_creo_id'] as $columna) {
            $this->assertTrue($columnas[$columna]['nullable'], $columna);
        }
        foreach (['contrato_id', 'concepto', 'fecha_pago', 'valor'] as $columna) {
            $this->assertFalse($columnas[$columna]['nullable'], $columna);
        }
        $indices = collect(Schema::getIndexes('pagos_contrato'));
        $this->assertNotNull($indices->first(fn ($i) => $i['columns'] === ['contrato_id', 'fecha_pago']));
        $this->assertNotNull($indices->first(fn ($i) => $i['columns'] === ['acta_id']));

        $migracion = $this->migracion();
        $migracion->up(); // ya migrada: no falla
        $this->crear($this->contrato(), ['concepto' => 'anticipo', 'valor' => '1'])->assertCreated();

        try {
            $migracion->down();
            $this->fail('El rollback debía detenerse.');
        } catch (RuntimeException $e) {
            $this->assertSame('No se puede revertir: hay pagos de contratos registrados, que se perderían. Restaure un respaldo.', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('pagos_contrato'));

        DB::table('pagos_contrato')->delete();
        $migracion->down();
        $migracion->down();
        $this->assertFalse(Schema::hasTable('pagos_contrato'));
        $migracion->up();
        $migracion->up();
        $this->assertTrue(Schema::hasTable('pagos_contrato'));
    }

    public function test_las_claves_foraneas(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $usuario = User::factory()->create(['rol' => Rol::Gestor]);
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta], $usuario)->json('pago.id');

        $usuario->delete();
        $this->assertNull(PagoContrato::find($id)->usuario_creo_id);

        // El acta con pagos no se borra (restrict).
        try {
            DB::table('avance_financiero')->where('id', $acta)->delete();
            $this->fail('Debió impedirlo la clave foránea.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertTrue(DB::table('avance_financiero')->where('id', $acta)->exists());
        }

        DB::table('pagos_contrato')->where('id', $id)->update(['acta_id' => null, 'concepto' => 'anticipo']);
        DB::table('contratos')->where('id', $c->id)->delete();
        $this->assertSame(0, PagoContrato::count());
    }
}
```

En `tests/Feature/Contratacion/ContratosApiTest.php`, reemplazar (1 de 2):

```php
                'porcentaje_anticipo' => 30,
                'avance_fisico' => 10,
                'avance_financiero' => 5,
                'proceso_id' => null,
                'proceso' => null,
                'secop_id_contrato' => null,
```

por:

```php
                'porcentaje_anticipo' => 30,
                'avance_fisico' => 10,
                'avance_financiero' => 5,
                // Fase 8A: sin pagos.
                'pagado' => '0.00',
                'porcentaje_pagado' => 0,
                'proceso_id' => null,
                'proceso' => null,
                'secop_id_contrato' => null,
```

En `tests/Feature/Contratacion/ContratosApiTest.php`, reemplazar (2 de 2):

```php
        $crearDependencia($contrato);

        $this->como()->postJson(self::ELIMINAR, ['id' => $contrato->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones o informes: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($contrato->id));
        $this->assertSame(1, AnexoContrato::count());
```

por:

```php
        $crearDependencia($contrato);

        $this->como()->postJson(self::ELIMINAR, ['id' => $contrato->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes o pagos: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($contrato->id));
        $this->assertSame(1, AnexoContrato::count());
```

En `tests/Feature/Contratacion/ContratosBusquedaApiTest.php`, reemplazar (1 de 1):

```php
            ['id', 'n_contrato', 'objeto', 'contratista', 'contratante', 'estado', 'valor', 'valor_inicial', 'fecha_inicio', 'fecha_fin',
                // Fase 7A: datos de cierre y su aviso.
                'fecha_terminacion_real', 'fecha_liquidacion', 'valor_liquidado',
                'avance_fisico', 'avance_financiero', 'tipo_contrato', 'proyecto', 'proceso', 'aviso_proceso', 'aviso_cierre',
                // Fase 7B: aviso de suspensión; fase 7C: aviso de informe de supervisión.
                'aviso_suspension', 'aviso_informe', 'secop_id_contrato', 'updated_at'],
            array_keys($fila),
```

por:

```php
            ['id', 'n_contrato', 'objeto', 'contratista', 'contratante', 'estado', 'valor', 'valor_inicial', 'fecha_inicio', 'fecha_fin',
                // Fase 7A: datos de cierre y su aviso.
                'fecha_terminacion_real', 'fecha_liquidacion', 'valor_liquidado',
                'avance_fisico', 'avance_financiero',
                // Fase 8A: lo pagado, aparte del avance financiero.
                'pagado', 'porcentaje_pagado',
                'tipo_contrato', 'proyecto', 'proceso', 'aviso_proceso', 'aviso_cierre',
                // Fase 7B: aviso de suspensión; fase 7C: aviso de informe de supervisión.
                'aviso_suspension', 'aviso_informe', 'secop_id_contrato', 'updated_at'],
            array_keys($fila),
```

En `tests/Feature/Contratacion/InformesSupervisionApiTest.php`, reemplazar (1 de 1):

```php
        $this->crear($c, ['archivo' => $this->pdf()]);

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones o informes: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, InformeSupervision::count());
```

por:

```php
        $this->crear($c, ['archivo' => $this->pdf()]);

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes o pagos: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, InformeSupervision::count());
```

- [ ] **Paso 2: Comprobar que fallan**

Run: `php artisan test tests/Feature/Contratacion/PagosContratoApiTest.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php tests/Feature/Contratacion/InformesSupervisionApiTest.php`
Expected: FALLAN 61 y pasan 148. En `PagosContratoApiTest` fallan las 54, porque el modelo `PagoContrato`, las rutas y la tabla aún no existen ("Class ... PagoContrato not found", "Failed asserting that 500 is identical to 404." y similares). En `ContratosApiTest` fallan 5: la de la respuesta exacta, porque faltan `pagado` y `porcentaje_pagado`, y los 4 casos de "no se elimina un contrato con actas…", que esperan el texto nuevo que menciona los pagos. En `ContratosBusquedaApiTest` falla 1, la de la forma exacta de la fila. En `InformesSupervisionApiTest` falla 1, la de eliminar un contrato con informes, por el texto nuevo.

- [ ] **Paso 3: Implementar**

Crear `app/Http/Controllers/PagoContratoController.php`:

```php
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
```

Crear `app/Models/PagoContrato.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pago real de un contrato (fase 8A): de un acta o del anticipo. Lo escribe PagosContrato. */
class PagoContrato extends Model
{
    public const ACTA = 'acta';
    public const ANTICIPO = 'anticipo';
    public const CONCEPTOS = [self::ACTA, self::ANTICIPO];

    protected $table = 'pagos_contrato';

    protected $fillable = [
        'contrato_id', 'acta_id', 'concepto', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion',
        'nombre_archivo', 'ruta_archivo', 'usuario_creo_id',
    ];

    protected $casts = [
        'contrato_id' => 'integer',
        'acta_id' => 'integer',
        'fecha_pago' => 'date',
        'valor' => 'decimal:2',
        'usuario_creo_id' => 'integer',
    ];

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    /** El acta de avance financiero que se paga; null en el pago del anticipo. */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(AvanceFinanciero::class, 'acta_id');
    }

    public function usuarioCreo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_creo_id');
    }
}
```

Crear `app/Services/Contratacion/ArchivosEnCarpeta.php`:

```php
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
```

Crear `app/Services/Contratacion/PagosContrato.php`:

```php
<?php

namespace App\Services\Contratacion;

use App\Exceptions\ReglaNegocioException;
use App\Models\Contrato;
use App\Models\PagoContrato;
use App\Models\User;
use App\Services\Viabilizacion\HistorialChecklist;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

/**
 * Pagos reales de un contrato (fase 8A): registrar, editar, eliminar, listar con su resumen y lo
 * pagado en los listados de contratos.
 *
 * Reglas:
 * - Cada pago es de un acta de avance financiero del mismo contrato (`concepto` = acta, con
 *   `acta_id`) o del anticipo (`concepto` = anticipo, sin acta: un `acta_id` que venga se ignora).
 *   Un acta se puede pagar en varias partes.
 * - Lo pagado es una medida aparte (R13): no cambia el avance financiero ni el físico del contrato,
 *   ni su valor, su fecha fin, su estado o su updated_at. "Facturado" sigue siendo lo de las actas.
 * - Topes (el exceso se rechaza en `valor`, con lo que queda por pagar en pesos):
 *   - Un acta: por pagar = valor_presente_acta; si es null, valor_facturado; si también, 0. La
 *     suma de los pagos del acta no lo supera.
 *   - El anticipo: solo si el contrato tiene anticipo (si no: "El contrato no tiene anticipo.") y
 *     porcentaje (si no: "Escribe primero el porcentaje…"); tope = valor_inicial × porcentaje / 100,
 *     a 2 decimales (HALF_UP). La suma de los pagos del anticipo no lo supera.
 *   - Al editar, el tope descuenta los demás pagos (no el propio); cambiar de acta o de concepto usa
 *     el tope del destino. Se comprueba solo si cambia el valor, el concepto o el acta.
 *   - Todo con BigDecimal y con la fila del contrato bloqueada (y la del acta): dos pagos a la vez
 *     no superan el tope.
 * - Fechas: la de pago no es posterior a hoy (en config('contratacion.zona')) ni anterior a la del
 *   acta que paga, si la tiene. Al editar se comprueban si cambia la fecha, el concepto o el acta.
 * - Un contrato anulado no recibe pagos nuevos; los que tiene se editan y eliminan.
 * - Editar trae `actualizado`, el updated_at del pago que tenía el formulario: si ya no es el de la
 *   fila, 409. Sin cambios no cambia la versión ni deja historial. Si otro lo eliminó entretanto,
 *   editar y eliminar responden 404.
 * - El archivo del comprobante va a public/pagos_contratos con las reglas de ArchivosEnCarpeta
 *   (las de la 7C). Reemplazarlo o quitarlo (`quitar_archivo`) borra el anterior; eliminar el pago
 *   borra el suyo; si la transacción falla, el nuevo se borra y el anterior se conserva.
 * - Historial (entidad contrato, registrarContrato): `pago_registrado` con sus datos,
 *   `pago_editado` con solo lo que cambió (el archivo como su nombre) y `pago_eliminado` con los
 *   datos que tenía. Cada uno lleva `pago_id`.
 * - Un acta con pagos no se elimina (ProyectoController::eliminarActaFinanciera) y los pagos
 *   impiden eliminar el contrato (ContratosService::CON_REGISTROS).
 * - Los listados traen `pagado` (texto, 2 decimales) y `porcentaje_pagado` (pagado / valor vigente
 *   × 100, 2 decimales; null si el valor es 0 o null) con una consulta para todas las filas
 *   (ninguna sin filas), y `pagado` por acta con otra (ninguna sin actas).
 */
final class PagosContrato
{
    use ControlDeVersion;

    public const CARPETA = 'pagos_contratos';

    public const NO_EXISTE = 'El pago no existe.';

    public const ANULADO = 'El contrato está anulado.';

    public const DESACTUALIZADO = 'Otra persona cambió este pago mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const SIN_ANTICIPO = 'El contrato no tiene anticipo.';

    public const SIN_PORCENTAJE = 'Escribe primero el porcentaje del anticipo del contrato.';

    public const SIN_ACTA = 'Elige el acta que se paga.';

    public const ACTA_AJENA = 'Elige un acta de este contrato.';

    public const FECHA_FUTURA = 'La fecha de pago no puede ser posterior a hoy.';

    public const ANTES_DEL_ACTA = 'La fecha de pago no puede ser anterior a la del acta.';

    /** Con lo que queda por pagar ($1.234,56). */
    public const EXCEDE = 'El pago supera lo que queda por pagar: %s.';

    /** Campos del pago, en el orden del historial. */
    private const CAMPOS = ['concepto', 'acta_id', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion'];

    public function __construct(
        private readonly HistorialChecklist $historial,
        private readonly AvisosContratacion $avisos,
    ) {
    }

    /**
     * Los pagos del contrato, del más reciente al más antiguo (fecha de pago, luego id), y el resumen.
     *
     * @return array{pagos: list<array<string, mixed>>, resumen: array<string, mixed>}
     */
    public function listar(Contrato $contrato): array
    {
        $pagos = $contrato->pagos()
            ->with(['usuarioCreo:id,name', 'acta:id,descripcion,fecha_acta'])
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->get();

        return [
            'pagos' => $pagos->map(fn (PagoContrato $p) => $this->presentar($p))->all(),
            'resumen' => $this->resumen($contrato->id),
        ];
    }

    /** @param array<string, mixed> $datos campos de CAMPOS */
    public function crear(Contrato $contrato, array $datos, ?UploadedFile $archivo, ?User $usuario): PagoContrato
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            return DB::transaction(function () use ($contrato, $valores, $archivo, $usuario, &$nueva) {
                // Con el contrato bloqueado: dos pagos a la vez no superan el tope, y no se elimina
                // ni se anula mientras se registra.
                $actual = Contrato::query()->whereKey($contrato->id)->lockForUpdate()->firstOrFail();
                if ($actual->estado === Contrato::ANULADO) {
                    throw new ReglaNegocioException(self::ANULADO);
                }
                $acta = $this->exigirDestino($actual, $valores);
                $this->exigirFechas($valores, $acta, true);
                $this->exigirTope($actual, $valores, $acta, null);

                $nueva = $archivo !== null ? $this->archivos()->guardar($archivo) : null;
                $pago = PagoContrato::create([
                    ...$valores,
                    'contrato_id' => $actual->id,
                    'nombre_archivo' => $nueva !== null ? ArchivosEnCarpeta::nombreOriginal($archivo) : null,
                    'ruta_archivo' => $nueva,
                    'usuario_creo_id' => $usuario?->id,
                ]);
                $this->historial->registrarContrato($actual, 'pago_registrado', [], $this->datosDe($pago), $usuario);

                return $pago;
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
    public function editar(PagoContrato $pago, array $datos, ?UploadedFile $archivo, bool $quitarArchivo, ?string $actualizado, ?User $usuario): PagoContrato
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            [$actual, $anterior] = DB::transaction(function () use ($pago, $valores, $archivo, $quitarArchivo, $actualizado, $usuario, &$nueva) {
                // Primero el contrato, luego el pago: el mismo orden que al registrar.
                $contrato = Contrato::query()->whereKey($pago->contrato_id)->lockForUpdate()->first();
                $actual = $this->bloquear($pago);
                $this->exigirVersion($actual, $actualizado, self::DESACTUALIZADO);
                $antes = $this->datosDe($actual);
                $quedaria = [...array_intersect_key($antes, array_flip(self::CAMPOS)), ...$valores];
                // El anticipo no tiene acta, aunque el pedido traiga una o el pago la tuviera.
                if ($quedaria['concepto'] === PagoContrato::ANTICIPO) {
                    $quedaria['acta_id'] = null;
                }

                $cambios = array_filter(
                    array_intersect_key($quedaria, array_flip(self::CAMPOS)),
                    fn ($valor, string $campo) => $valor !== $antes[$campo],
                    ARRAY_FILTER_USE_BOTH
                );
                $cambia = fn (string ...$campos) => array_intersect_key($cambios, array_flip($campos)) !== [];
                if ($cambia('concepto', 'acta_id', 'valor', 'fecha_pago')) {
                    $acta = $this->exigirDestino($contrato, $quedaria);
                    if ($cambia('concepto', 'acta_id', 'fecha_pago')) {
                        $this->exigirFechas($quedaria, $acta, $cambia('fecha_pago'));
                    }
                    if ($cambia('concepto', 'acta_id', 'valor')) {
                        $this->exigirTope($contrato, $quedaria, $acta, $actual->id);
                    }
                }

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
                $id = ['pago_id' => $actual->id];
                $this->historial->registrarContrato(
                    $contrato,
                    'pago_editado',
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

    public function eliminar(PagoContrato $pago, ?User $usuario): Contrato
    {
        [$contrato, $ruta] = DB::transaction(function () use ($pago, $usuario) {
            $contrato = Contrato::query()->whereKey($pago->contrato_id)->lockForUpdate()->first();
            $actual = $this->bloquear($pago);
            $this->historial->registrarContrato($contrato, 'pago_eliminado', $this->datosDe($actual), [], $usuario);
            $ruta = $actual->ruta_archivo;
            $actual->delete();

            return [$contrato, $ruta];
        });
        $this->archivos()->borrar($ruta);

        return $contrato;
    }

    /** @return array<string, mixed> el pago como lo devuelve la API */
    public function presentar(PagoContrato $pago): array
    {
        $pago->loadMissing(['usuarioCreo:id,name', 'acta:id,descripcion,fecha_acta']);
        $momento = fn (?\DateTimeInterface $valor) => $valor?->format('Y-m-d H:i:s');
        $acta = $pago->acta;

        return [
            'id' => $pago->id,
            'concepto' => $pago->concepto,
            'acta_id' => $pago->acta_id,
            'acta' => $acta !== null
                ? ['id' => $acta->id, 'descripcion' => $acta->descripcion, 'fecha_acta' => $acta->fecha_acta?->format('Y-m-d')]
                : null,
            'fecha_pago' => $pago->fecha_pago?->format('Y-m-d'),
            'valor' => self::texto(self::dinero($pago->valor)),
            'numero_comprobante' => $pago->numero_comprobante,
            'observacion' => $pago->observacion,
            'nombre_archivo' => $pago->nombre_archivo,
            'ruta_archivo' => $pago->ruta_archivo,
            'usuario_creo' => $pago->usuarioCreo?->name,
            'created_at' => $momento($pago->created_at),
            'updated_at' => $momento($pago->updated_at),
        ];
    }

    /**
     * Lo facturado, lo que se puede pagar y lo pagado del contrato. Dinero como texto con 2
     * decimales; `por_acta` por id de acta.
     *
     * @return array{facturado: string, por_pagar_actas: string, pagado_actas: string, anticipo_pactado: ?string, pagado_anticipo: string, pagado: string, saldo_por_pagar: string, porcentaje_pagado: ?float, por_acta: array<int, array{tope: string, pagado: string, saldo: string}>|stdClass}
     */
    public function resumen(int $contratoId): array
    {
        $contrato = DB::table('contratos')->where('id', $contratoId)->first(['id', 'valor', 'valor_inicial', 'anticipo', 'porcentaje_anticipo']);
        $actas = DB::table('avance_financiero')->where('contrato_id', $contratoId)->orderBy('id')
            ->get(['id', 'valor_facturado', 'valor_presente_acta']);
        $pagos = DB::table('pagos_contrato')->where('contrato_id', $contratoId)->get(['acta_id', 'concepto', 'valor']);

        $cero = BigDecimal::zero()->toScale(2);
        $pagadoPorActa = [];
        $pagadoAnticipo = $cero;
        foreach ($pagos as $p) {
            $valor = self::dinero($p->valor);
            if ($p->concepto === PagoContrato::ANTICIPO) {
                $pagadoAnticipo = $pagadoAnticipo->plus($valor);
            } else {
                $pagadoPorActa[(int) $p->acta_id] = ($pagadoPorActa[(int) $p->acta_id] ?? $cero)->plus($valor);
            }
        }

        $facturado = $cero;
        $porPagar = $cero;
        $pagadoActas = $cero;
        $porActa = [];
        foreach ($actas as $acta) {
            $tope = self::topeDeActa($acta);
            $pagado = $pagadoPorActa[(int) $acta->id] ?? $cero;
            $facturado = $facturado->plus(self::dinero($acta->valor_facturado));
            $porPagar = $porPagar->plus($tope);
            $pagadoActas = $pagadoActas->plus($pagado);
            $porActa[(int) $acta->id] = ['tope' => self::texto($tope), 'pagado' => self::texto($pagado), 'saldo' => self::texto($tope->minus($pagado))];
        }
        $anticipo = self::anticipoPactado($contrato->anticipo, $contrato->porcentaje_anticipo, $contrato->valor_inicial);
        $pagado = $pagadoActas->plus($pagadoAnticipo);

        return [
            'facturado' => self::texto($facturado),
            'por_pagar_actas' => self::texto($porPagar),
            'pagado_actas' => self::texto($pagadoActas),
            'anticipo_pactado' => $anticipo !== null ? self::texto($anticipo) : null,
            'pagado_anticipo' => self::texto($pagadoAnticipo),
            'pagado' => self::texto($pagado),
            'saldo_por_pagar' => self::texto($porPagar->minus($pagadoActas)->plus($anticipo ?? $cero)->minus($pagadoAnticipo)),
            'porcentaje_pagado' => self::porcentaje($pagado, $contrato->valor),
            // Un objeto aunque no haya actas: en JSON, {} y no [].
            'por_acta' => $porActa === [] ? new stdClass() : $porActa,
        ];
    }

    /**
     * Lo pagado de cada contrato, con una sola consulta (ninguna sin contratos). Los que no tienen
     * pagos no aparecen.
     *
     * @param list<int> $ids
     * @return array<int, BigDecimal> contrato_id => pagado
     */
    public static function pagadoDe(array $ids): array
    {
        return self::sumas('contrato_id', $ids);
    }

    /**
     * Completa filas de contratos (con id y valor) con `pagado` y `porcentaje_pagado`, con una sola
     * consulta para todas, ninguna sin filas.
     *
     * @param iterable<object> $filas
     */
    public static function agregarPagado(iterable $filas): void
    {
        $filas = Collection::make($filas);
        $pagados = self::pagadoDe($filas->map(fn ($f) => (int) $f->id)->unique()->values()->all());
        foreach ($filas as $fila) {
            $pagado = $pagados[(int) $fila->id] ?? BigDecimal::zero()->toScale(2);
            $fila->pagado = self::texto($pagado);
            $fila->porcentaje_pagado = self::porcentaje($pagado, $fila->valor ?? null);
        }
    }

    /**
     * Completa las actas (`avancesFinancieros`) de filas de contratos con `pagado` (texto, 2
     * decimales), con una sola consulta para todas, ninguna sin actas.
     *
     * @param iterable<object> $filas contratos con `avancesFinancieros`
     */
    public static function agregarPagadoActas(iterable $filas): void
    {
        $actas = Collection::make($filas)->flatMap(fn ($f) => Collection::make($f->avancesFinancieros ?? []));
        $pagados = self::sumas('acta_id', $actas->map(fn ($a) => (int) $a->id)->unique()->values()->all());
        foreach ($actas as $acta) {
            $acta->pagado = self::texto($pagados[(int) $acta->id] ?? BigDecimal::zero()->toScale(2));
        }
    }

    /** Lo pagado y el porcentaje de un contrato (presentar()): una consulta. */
    public static function pagadoDeContrato(int $id, mixed $valor): array
    {
        $pagado = self::pagadoDe([$id])[$id] ?? BigDecimal::zero()->toScale(2);

        return ['pagado' => self::texto($pagado), 'porcentaje_pagado' => self::porcentaje($pagado, $valor)];
    }

    /** @return array<int, BigDecimal> */
    private static function sumas(string $columna, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('pagos_contrato')
            ->whereIn($columna, $ids)
            ->groupBy($columna)
            ->selectRaw("{$columna} as clave, SUM(valor) as pagado")
            ->get()
            ->mapWithKeys(fn ($f) => [(int) $f->clave => self::dinero($f->pagado)])
            ->all();
    }

    /** pagado / valor × 100 con 2 decimales, o null si el valor es 0 o null. */
    private static function porcentaje(BigDecimal $pagado, mixed $valor): ?float
    {
        $valor = self::dinero($valor);
        if ($valor->isZero()) {
            return null;
        }

        return $pagado->multipliedBy(100)->dividedBy($valor, 2, RoundingMode::HALF_UP)->toFloat();
    }

    /** Lo que se puede pagar de un acta: el valor presente; sin él, lo facturado; sin nada, 0. */
    private static function topeDeActa(object $acta): BigDecimal
    {
        return self::dinero($acta->valor_presente_acta ?? $acta->valor_facturado ?? null);
    }

    /**
     * Lo pagado del anticipo de un contrato (2 decimales; 0 sin pagos del anticipo). Con el
     * contrato bloqueado, para que no cambie mientras se decide.
     */
    public static function pagadoDelAnticipo(int $contratoId): BigDecimal
    {
        return DB::table('pagos_contrato')
            ->where('contrato_id', $contratoId)
            ->where('concepto', PagoContrato::ANTICIPO)
            ->pluck('valor')
            ->reduce(fn (BigDecimal $suma, $valor) => $suma->plus(self::dinero($valor)), BigDecimal::zero()->toScale(2));
    }

    /**
     * valor_inicial × porcentaje / 100 a 2 decimales; null sin anticipo o sin porcentaje. Público:
     * ContratosService lo usa para no dejar el anticipo pactado por debajo de lo pagado.
     */
    public static function anticipoPactado(mixed $anticipo, mixed $porcentaje, mixed $valorInicial): ?BigDecimal
    {
        if (! $anticipo || $porcentaje === null) {
            return null;
        }

        return self::dinero($valorInicial)->multipliedBy((int) $porcentaje)->dividedBy(100, 2, RoundingMode::HALF_UP);
    }

    /**
     * Un valor de dinero de la base como BigDecimal con 2 decimales. SQLite (las pruebas) puede
     * devolver un float; MariaDB, texto exacto.
     */
    private static function dinero(mixed $valor): BigDecimal
    {
        if ($valor === null || $valor === '') {
            return BigDecimal::zero()->toScale(2);
        }
        $texto = is_float($valor) ? sprintf('%.2f', $valor) : (string) $valor;

        return BigDecimal::of($texto)->toScale(2, RoundingMode::HALF_UP);
    }

    private static function texto(BigDecimal $valor): string
    {
        return (string) $valor->toScale(2, RoundingMode::HALF_UP);
    }

    /** $1.234.567,89 (el formato de los mensajes de ContratosService). */
    private static function pesos(BigDecimal $valor): string
    {
        $valor = $valor->toScale(2, RoundingMode::HALF_UP);
        $signo = $valor->isNegative() ? '-' : '';
        [$entero, $decimales] = explode('.', (string) $valor->abs());

        return $signo . '$' . number_format((int) $entero, 0, ',', '.') . ',' . $decimales;
    }

    /**
     * Valores del pedido como quedarían guardados: textos recortados y vacíos como null, el valor
     * con 2 decimales y el acta como entero. Un obligatorio vacío ya lo rechazó el controlador.
     */
    private function valores(array $datos): array
    {
        $valores = array_intersect_key($datos, array_flip(self::CAMPOS));
        foreach ($valores as $campo => $valor) {
            $texto = trim((string) $valor);
            $valores[$campo] = match (true) {
                $texto === '' => null,
                $campo === 'valor' => (string) BigDecimal::of($texto)->toScale(2),
                $campo === 'acta_id' => (int) $texto,
                default => $texto,
            };
        }
        if (($valores['concepto'] ?? null) === PagoContrato::ANTICIPO) {
            $valores['acta_id'] = null;
        }

        return array_replace(array_intersect_key(array_flip(self::CAMPOS), $valores), $valores);
    }

    /**
     * Qué se paga: el acta (bloqueada) si el concepto es acta, que debe ser del contrato; null si es
     * el anticipo, que el contrato debe tener con su porcentaje.
     *
     * @param array<string, mixed> $valores el pago como quedaría
     */
    private function exigirDestino(Contrato $contrato, array $valores): ?object
    {
        if ($valores['concepto'] === PagoContrato::ANTICIPO) {
            if (! $contrato->anticipo) {
                throw ValidationException::withMessages(['concepto' => self::SIN_ANTICIPO]);
            }
            if ($contrato->porcentaje_anticipo === null) {
                throw ValidationException::withMessages(['concepto' => self::SIN_PORCENTAJE]);
            }

            return null;
        }
        if (($valores['acta_id'] ?? null) === null) {
            throw ValidationException::withMessages(['acta_id' => self::SIN_ACTA]);
        }
        $acta = DB::table('avance_financiero')->where('id', $valores['acta_id'])->lockForUpdate()->first();
        if ($acta === null || (int) $acta->contrato_id !== $contrato->id) {
            throw ValidationException::withMessages(['acta_id' => self::ACTA_AJENA]);
        }

        return $acta;
    }

    /** @param bool $futura si se comprueba que no sea posterior a hoy (al crear, o si cambia la fecha) */
    private function exigirFechas(array $valores, ?object $acta, bool $futura): void
    {
        $fecha = $valores['fecha_pago'];
        if ($futura && $fecha > $this->avisos->hoy()->toDateString()) {
            throw ValidationException::withMessages(['fecha_pago' => self::FECHA_FUTURA]);
        }
        $fechaActa = $acta?->fecha_acta !== null ? substr((string) $acta->fecha_acta, 0, 10) : null;
        if ($fechaActa !== null && $fecha < $fechaActa) {
            throw ValidationException::withMessages(['fecha_pago' => self::ANTES_DEL_ACTA]);
        }
    }

    /**
     * El valor no supera lo que queda por pagar del destino: su tope menos los demás pagos (sin
     * `$excepto`, el que se edita). Se llama con el contrato bloqueado.
     */
    private function exigirTope(Contrato $contrato, array $valores, ?object $acta, ?int $excepto): void
    {
        $tope = $acta !== null
            ? self::topeDeActa($acta)
            : self::anticipoPactado($contrato->anticipo, $contrato->porcentaje_anticipo, $contrato->getRawOriginal('valor_inicial'));
        $otros = DB::table('pagos_contrato')
            ->where('contrato_id', $contrato->id)
            ->when(
                $acta !== null,
                fn ($q) => $q->where('acta_id', $acta->id),
                fn ($q) => $q->where('concepto', PagoContrato::ANTICIPO)
            )
            ->when($excepto !== null, fn ($q) => $q->where('id', '<>', $excepto))
            ->pluck('valor')
            ->reduce(fn (BigDecimal $suma, $valor) => $suma->plus(self::dinero($valor)), BigDecimal::zero()->toScale(2));
        $saldo = $tope->minus($otros);
        if (BigDecimal::of($valores['valor'])->isGreaterThan($saldo)) {
            $disponible = $saldo->isNegative() ? BigDecimal::zero() : $saldo;
            throw ValidationException::withMessages(['valor' => sprintf(self::EXCEDE, self::pesos($disponible))]);
        }
    }

    /** @return array<string, mixed> el pago para el historial y para comparar: los CAMPOS, el id y el nombre del archivo */
    private function datosDe(PagoContrato $pago): array
    {
        return [
            'pago_id' => $pago->id,
            'concepto' => $pago->concepto,
            'acta_id' => $pago->acta_id,
            'fecha_pago' => $pago->fecha_pago?->format('Y-m-d'),
            'valor' => self::texto(self::dinero($pago->valor)),
            'numero_comprobante' => $pago->numero_comprobante,
            'observacion' => $pago->observacion,
            'archivo' => $pago->nombre_archivo,
        ];
    }

    /** El pago bloqueado; si otro lo eliminó entretanto, 404 como el controlador. */
    private function bloquear(PagoContrato $pago): PagoContrato
    {
        $actual = PagoContrato::query()->whereKey($pago->id)->lockForUpdate()->first();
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

Crear `database/migrations/2026_12_03_100026_create_pagos_contrato_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Pagos reales de un contrato (fase 8A): cada pago es de un acta de avance financiero (`acta_id`)
 * o del anticipo (`acta_id` null), con su fecha, su valor, el número de la orden o comprobante de
 * pago, una observación y un archivo opcional en public/pagos_contratos (`ruta_archivo`, relativa a
 * public/; `nombre_archivo`, el original). Cae con el contrato; un acta con pagos no se puede
 * eliminar (restrict); el usuario que lo registró queda en null si se elimina. No toca el avance
 * financiero ni el físico del contrato. Nace vacía.
 */
return new class extends Migration
{
    private const TABLA = 'pagos_contrato';

    /** Nombre => columnas. */
    private const INDICES = [
        'pagos_contrato_contrato_fecha_index' => ['contrato_id', 'fecha_pago'],
        'pagos_contrato_acta_index' => ['acta_id'],
    ];

    /** Columna => [tabla, acción al eliminar]. */
    private const FORANEAS = [
        'contrato_id' => ['contratos', 'cascade'],
        'acta_id' => ['avance_financiero', 'restrict'],
        'usuario_creo_id' => ['users', 'set null'],
    ];

    public function up(): void
    {
        // En MariaDB el DDL no es transaccional y Laravel agrega los índices y las claves foráneas
        // con sentencias aparte: cada paso lleva su guarda, para poder reintentar sin dejar nada
        // a medias. Los índices van antes de las claves foráneas: las del contrato y del acta los usan.
        if (! Schema::hasTable(self::TABLA)) {
            Schema::create(self::TABLA, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contrato_id');
                $table->unsignedBigInteger('acta_id')->nullable();
                $table->string('concepto', 20);
                $table->date('fecha_pago');
                $table->decimal('valor', 15, 2);
                $table->string('numero_comprobante', 50)->nullable();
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
            throw new RuntimeException('No se puede revertir: hay pagos de contratos registrados, que se perderían. Restaure un respaldo.');
        }

        // La tabla cae con sus índices y sus claves foráneas. Los archivos de la carpeta no: sin
        // filas, no queda ninguno que sea de un pago.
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
/public/hot
/public/storage
/public/informes_supervision/
/storage/*.key
/storage/pail
/vendor
```

por:

```
/public/hot
/public/storage
/public/informes_supervision/
/public/pagos_contratos/
/storage/*.key
/storage/pail
/vendor
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (1 de 4):

```php
use App\Models\Proyecto;
use App\Services\Contratacion\ContratosService;
use App\Services\Contratacion\ExpedientesContratacion;
use App\Services\Contratacion\ProcesosContratacion;
use App\Services\Contratacion\SuspensionContratos;
use App\Services\Financiacion\FuentesProyecto;
```

por:

```php
use App\Models\Proyecto;
use App\Services\Contratacion\ContratosService;
use App\Services\Contratacion\ExpedientesContratacion;
use App\Services\Contratacion\PagosContrato;
use App\Services\Contratacion\ProcesosContratacion;
use App\Services\Contratacion\SuspensionContratos;
use App\Services\Financiacion\FuentesProyecto;
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (2 de 4):

```php
        app(ContratosService::class)->agregarAvisoSuspension($todos);
        // Fase 7C: días sin informe de supervisión (una consulta).
        app(ContratosService::class)->agregarAvisoInforme($todos);

        return response()->json($proyectos);
    }
```

por:

```php
        app(ContratosService::class)->agregarAvisoSuspension($todos);
        // Fase 7C: días sin informe de supervisión (una consulta).
        app(ContratosService::class)->agregarAvisoInforme($todos);
        // Fase 8A: lo pagado de cada contrato y de cada acta (una consulta para cada cosa).
        app(ContratosService::class)->agregarPagado($todos);
        PagosContrato::agregarPagadoActas($todos);

        return response()->json($proyectos);
    }
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (3 de 4):

```php
    {
        try {
            $actaId = $request->input('id');
            $acta = DB::table('avance_financiero')->where('id', $actaId)->first();

            if (!$acta) {
                return response()->json(['success' => false, 'mensaje' => 'Acta no encontrada'], 404);
            }

            if ($acta->anexo) {
                $rutaCompleta = public_path($acta->anexo);
                if (file_exists($rutaCompleta)) {
                    unlink($rutaCompleta);
                }
            }

            DB::table('avance_financiero')->where('id', $actaId)->delete();

            return response()->json(['success' => true, 'mensaje' => 'Acta eliminada correctamente']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'mensaje' => 'Error al eliminar el acta: ' . $e->getMessage()], 500);
```

por:

```php
    {
        try {
            $actaId = $request->input('id');
            // Con el acta bloqueada: un pago que se registre a la vez espera y luego no la encuentra,
            // o termina antes y aquí se cuenta (fase 8A: un acta con pagos no se elimina).
            $resultado = DB::transaction(function () use ($actaId) {
                $acta = DB::table('avance_financiero')->where('id', $actaId)->lockForUpdate()->first();
                if (!$acta) {
                    return 'no_existe';
                }
                if (DB::table('pagos_contrato')->where('acta_id', $acta->id)->exists()) {
                    return 'con_pagos';
                }
                DB::table('avance_financiero')->where('id', $acta->id)->delete();

                return $acta;
            });

            if ($resultado === 'no_existe') {
                return response()->json(['success' => false, 'mensaje' => 'Acta no encontrada'], 404);
            }
            if ($resultado === 'con_pagos') {
                return response()->json(['success' => false, 'mensaje' => 'El acta tiene pagos registrados: elimínalos primero.'], 422);
            }

            // El archivo, solo cuando la fila ya no está.
            if ($resultado->anexo) {
                $rutaCompleta = public_path($resultado->anexo);
                if (file_exists($rutaCompleta)) {
                    unlink($rutaCompleta);
                }
            }

            return response()->json(['success' => true, 'mensaje' => 'Acta eliminada correctamente']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'mensaje' => 'Error al eliminar el acta: ' . $e->getMessage()], 500);
```

En `app/Http/Controllers/ProyectoController.php`, reemplazar (4 de 4):

```php
        app(ContratosService::class)->agregarAvisoCierre($contratos);
        app(ContratosService::class)->agregarAvisoSuspension($contratos);
        app(ContratosService::class)->agregarAvisoInforme($contratos);
        app(ContratosService::class)->agregarDetalle($contratos);

        return response()->json($contratos);
```

por:

```php
        app(ContratosService::class)->agregarAvisoCierre($contratos);
        app(ContratosService::class)->agregarAvisoSuspension($contratos);
        app(ContratosService::class)->agregarAvisoInforme($contratos);
        app(ContratosService::class)->agregarPagado($contratos);
        app(ContratosService::class)->agregarDetalle($contratos);

        return response()->json($contratos);
```

En `app/Models/AvanceFinanciero.php`, reemplazar (1 de 2):

```php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvanceFinanciero extends Model
{
```

por:

```php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AvanceFinanciero extends Model
{
```

En `app/Models/AvanceFinanciero.php`, reemplazar (2 de 2):

```php
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }
}
```

por:

```php
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    /** Fase 8A: los pagos de esta acta. */
    public function pagos(): HasMany
    {
        return $this->hasMany(PagoContrato::class, 'acta_id');
    }
}
```

En `app/Models/Contrato.php`, reemplazar (1 de 1):

```php
    {
        return $this->hasMany(InformeSupervision::class, 'contrato_id');
    }
}
```

por:

```php
    {
        return $this->hasMany(InformeSupervision::class, 'contrato_id');
    }

    /** Fase 8A: los pagos reales (de actas y del anticipo). */
    public function pagos(): HasMany
    {
        return $this->hasMany(PagoContrato::class, 'contrato_id');
    }
}
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (1 de 12):

```php
 * - Fase 7C: los informes de supervisión también impiden eliminar el contrato. presentar(), la
 *   búsqueda, el detalle y los listados por proyecto traen `aviso_informe`
 *   (InformesSupervision::aviso): en los listados, con una sola consulta para todas las filas.
 */
final class ContratosService
{
```

por:

```php
 * - Fase 7C: los informes de supervisión también impiden eliminar el contrato. presentar(), la
 *   búsqueda, el detalle y los listados por proyecto traen `aviso_informe`
 *   (InformesSupervision::aviso): en los listados, con una sola consulta para todas las filas.
 * - Fase 8A: los pagos también impiden eliminar el contrato. presentar(), la búsqueda, el detalle y
 *   los listados por proyecto traen `pagado` y `porcentaje_pagado` (PagosContrato): en los
 *   listados, con una sola consulta para todas las filas; las actas de agregarDetalle(), `pagado`.
 */
final class ContratosService
{
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (2 de 12):

```php

    public const DESACTUALIZADO = 'Otra persona cambió este contrato mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const CON_REGISTROS = 'Este contrato tiene actas, actividades, modificaciones o informes: anúlalo en vez de eliminarlo.';

    public const FIN_ANTERIOR = 'La fecha de fin no puede ser anterior a la de inicio.';
```

por:

```php

    public const DESACTUALIZADO = 'Otra persona cambió este contrato mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const CON_REGISTROS = 'Este contrato tiene actas, actividades, modificaciones, informes o pagos: anúlalo en vez de eliminarlo.';

    public const FIN_ANTERIOR = 'La fecha de fin no puede ser anterior a la de inicio.';
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (3 de 12):

```php

    public const REINICIAR_POR_FORMULARIO = 'Para reanudar el contrato usa «Reiniciar».';

    // Estados a los que solo se llega con su acción (CierreContratos), no con el formulario.
    private const ESTADOS_DE_CIERRE = [Contrato::TERMINADO, Contrato::LIQUIDADO];
```

por:

```php

    public const REINICIAR_POR_FORMULARIO = 'Para reanudar el contrato usa «Reiniciar».';

    // Fase 8A: el anticipo pactado no queda por debajo de lo pagado del anticipo.
    public const ANTICIPO_POR_DEBAJO = 'Ya se pagaron %s del anticipo: el anticipo pactado no puede quedar por debajo.';

    public const ANTICIPO_CON_PAGOS = 'Ya se pagaron %s del anticipo: elimina esos pagos antes de quitar el anticipo.';

    // Los campos de los que sale el anticipo pactado, en el orden en que se elige dónde va el error.
    private const CAMPOS_DEL_ANTICIPO = ['anticipo', 'porcentaje_anticipo', 'valor_inicial'];

    // Estados a los que solo se llega con su acción (CierreContratos), no con el formulario.
    private const ESTADOS_DE_CIERRE = [Contrato::TERMINADO, Contrato::LIQUIDADO];
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (4 de 12):

```php
            $this->exigirFechas([...$antes, ...$valores], $actual->fecha_terminacion_real?->format('Y-m-d'));

            $cambios = array_filter($valores, fn ($valor, string $campo) => $valor !== $antes[$campo], ARRAY_FILTER_USE_BOTH);
            $anexosAntes = $this->anexosDe($actual);
            $anexosDespues = $anexos === null ? $anexosAntes : array_map(fn (array $a) => [
                'descripcion' => $a['descripcion'],
```

por:

```php
            $this->exigirFechas([...$antes, ...$valores], $actual->fecha_terminacion_real?->format('Y-m-d'));

            $cambios = array_filter($valores, fn ($valor, string $campo) => $valor !== $antes[$campo], ARRAY_FILTER_USE_BOTH);
            $this->exigirAnticipoPagado($actual, $antes, $cambios);
            $anexosAntes = $this->anexosDe($actual);
            $anexosDespues = $anexos === null ? $anexosAntes : array_map(fn (array $a) => [
                'descripcion' => $a['descripcion'],
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (5 de 12):

```php
                || AvanceFisico::query()->where('contrato_id', $actual->id)->exists()
                || $actual->actividades()->exists()
                || $actual->modificaciones()->exists()
                || $actual->informesSupervision()->exists();
            if ($conRegistros) {
                throw new ReglaNegocioException(self::CON_REGISTROS);
            }
```

por:

```php
                || AvanceFisico::query()->where('contrato_id', $actual->id)->exists()
                || $actual->actividades()->exists()
                || $actual->modificaciones()->exists()
                || $actual->informesSupervision()->exists()
                || $actual->pagos()->exists();
            if ($conRegistros) {
                throw new ReglaNegocioException(self::CON_REGISTROS);
            }
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (6 de 12):

```php
            'porcentaje_anticipo' => $this->entero($contrato->porcentaje_anticipo),
            'avance_fisico' => $this->entero($contrato->avance_fisico),
            'avance_financiero' => $this->entero($contrato->avance_financiero),
            'proceso_id' => $this->entero($contrato->proceso_licitacion),
            'proceso' => $contrato->procesoLicitacion ? $this->resumenProceso($contrato->procesoLicitacion) : null,
            'secop_id_contrato' => $contrato->secop_id_contrato,
```

por:

```php
            'porcentaje_anticipo' => $this->entero($contrato->porcentaje_anticipo),
            'avance_fisico' => $this->entero($contrato->avance_fisico),
            'avance_financiero' => $this->entero($contrato->avance_financiero),
            // Fase 8A: lo pagado, una medida aparte del avance financiero (una consulta).
            ...PagosContrato::pagadoDeContrato($contrato->id, $contrato->valor),
            'proceso_id' => $this->entero($contrato->proceso_licitacion),
            'proceso' => $contrato->procesoLicitacion ? $this->resumenProceso($contrato->procesoLicitacion) : null,
            'secop_id_contrato' => $contrato->secop_id_contrato,
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (7 de 12):

```php
        $this->informes->agregarAviso($filas);
    }

    /**
     * Lo que avisa el proceso de un contrato en el módulo Contratos: null si no tiene etapas
     * vencidas, ni el cierre vencido, ni está sin actualización.
```

por:

```php
        $this->informes->agregarAviso($filas);
    }

    /**
     * Completa las filas de contratos de los listados (consultas con DB::table que traen el id y el
     * valor) con `pagado` y `porcentaje_pagado` (PagosContrato::agregarPagado): una sola consulta
     * para todas las filas, ninguna sin filas.
     *
     * @param iterable<object> $filas
     */
    public function agregarPagado(iterable $filas): void
    {
        PagosContrato::agregarPagado($filas);
    }

    /**
     * Lo que avisa el proceso de un contrato en el módulo Contratos: null si no tiene etapas
     * vencidas, ni el cierre vencido, ni está sin actualización.
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (8 de 12):

```php
            }
            $contrato->actividades = $actividades;
        }
    }

    /**
```

por:

```php
            }
            $contrato->actividades = $actividades;
        }

        // Fase 8A: lo pagado de cada acta, con una sola consulta para todas.
        PagosContrato::agregarPagadoActas($filas);
    }

    /**
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (9 de 12):

```php
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);

        return $filas->map(fn ($f) => [
            'id' => (int) $f->id,
```

por:

```php
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);
        $this->agregarPagado($filas);

        return $filas->map(fn ($f) => [
            'id' => (int) $f->id,
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (10 de 12):

```php
            'valor_liquidado' => $f->valor_liquidado,
            'avance_fisico' => $this->entero($f->avance_fisico),
            'avance_financiero' => $this->entero($f->avance_financiero),
            'tipo_contrato' => $f->tipo_contrato_id !== null ? ['id' => (int) $f->tipo_contrato_id, 'nombre' => $f->tipo_nombre] : null,
            'proyecto' => $f->proyecto_id !== null ? ['id' => (int) $f->proyecto_id, 'nombre' => $f->proyecto_nombre] : null,
            'proceso' => $f->proceso,
```

por:

```php
            'valor_liquidado' => $f->valor_liquidado,
            'avance_fisico' => $this->entero($f->avance_fisico),
            'avance_financiero' => $this->entero($f->avance_financiero),
            'pagado' => $f->pagado,
            'porcentaje_pagado' => $f->porcentaje_pagado,
            'tipo_contrato' => $f->tipo_contrato_id !== null ? ['id' => (int) $f->tipo_contrato_id, 'nombre' => $f->tipo_nombre] : null,
            'proyecto' => $f->proyecto_id !== null ? ['id' => (int) $f->proyecto_id, 'nombre' => $f->proyecto_nombre] : null,
            'proceso' => $f->proceso,
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (11 de 12):

```php
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);
        $this->agregarDetalle($filas);

        return $fila;
```

por:

```php
        $this->agregarAvisoCierre($filas);
        $this->agregarAvisoSuspension($filas);
        $this->agregarAvisoInforme($filas);
        $this->agregarPagado($filas);
        $this->agregarDetalle($filas);

        return $fila;
```

En `app/Services/Contratacion/ContratosService.php`, reemplazar (12 de 12):

```php
        return '$' . number_format((int) $entero, 0, ',', '.') . ',' . $decimales;
    }

    private function bloquear(Contrato $contrato): Contrato
    {
        return Contrato::query()->whereKey($contrato->id)->lockForUpdate()->firstOrFail();
```

por:

```php
        return '$' . number_format((int) $entero, 0, ',', '.') . ',' . $decimales;
    }

    /**
     * Si cambia el anticipo, su porcentaje o el valor inicial y el contrato tiene pagos del
     * anticipo, el nuevo anticipo pactado no queda por debajo de lo pagado (ni se quita el
     * anticipo). Se llama con el contrato bloqueado: el mismo cerrojo que toman los pagos.
     */
    private function exigirAnticipoPagado(Contrato $actual, array $antes, array $cambios): void
    {
        $campos = array_values(array_filter(self::CAMPOS_DEL_ANTICIPO, fn (string $c) => array_key_exists($c, $cambios)));
        if ($campos === []) {
            return;
        }
        $pagado = PagosContrato::pagadoDelAnticipo($actual->id);
        if (! $pagado->isPositive()) {
            return;
        }
        $despues = [...$antes, ...$cambios];
        if (! $despues['anticipo']) {
            throw ValidationException::withMessages([$campos[0] => sprintf(
                $campos[0] === 'anticipo' ? self::ANTICIPO_CON_PAGOS : self::ANTICIPO_POR_DEBAJO,
                $this->pesos($pagado)
            )]);
        }
        $pactado = PagosContrato::anticipoPactado(true, $despues['porcentaje_anticipo'], $despues['valor_inicial'])
            ?? BigDecimal::zero();
        if ($pactado->isLessThan($pagado)) {
            throw ValidationException::withMessages([$campos[0] => sprintf(self::ANTICIPO_POR_DEBAJO, $this->pesos($pagado))]);
        }
    }

    private function bloquear(Contrato $contrato): Contrato
    {
        return Contrato::query()->whereKey($contrato->id)->lockForUpdate()->firstOrFail();
```

En `app/Services/Contratacion/InformesSupervision.php`, reemplazar (1 de 2):

```php

    public const CARPETA = 'informes_supervision';

    /** Extensiones con que se guarda un archivo (las mismas de la regla `mimes`). */
    public const EXTENSIONES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];

    public const TIPO_DE_ARCHIVO = 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.';

    public const NO_EXISTE = 'El informe no existe.';
```

por:

```php

    public const CARPETA = 'informes_supervision';

    /**
     * Extensiones con que se guarda un archivo (las mismas de la regla `mimes`). Escrita aquí y no
     * como ArchivosEnCarpeta::EXTENSIONES: la prueba de informesSupervision.js la lee de este archivo.
     * Son iguales (PagosContratoApiTest lo comprueba).
     */
    public const EXTENSIONES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];

    public const TIPO_DE_ARCHIVO = ArchivosEnCarpeta::TIPO_DE_ARCHIVO;

    public const NO_EXISTE = 'El informe no existe.';
```

En `app/Services/Contratacion/InformesSupervision.php`, reemplazar (2 de 2):

```php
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

por:

```php
    /** El nombre original, recortado al largo de la columna (varchar 255). */
    private static function nombreOriginal(UploadedFile $archivo): string
    {
        return ArchivosEnCarpeta::nombreOriginal($archivo);
    }

    /** La extensión con que se guarda (ArchivosEnCarpeta::extensionPermitida). */
    public static function extensionPermitida(UploadedFile $archivo): ?string
    {
        return ArchivosEnCarpeta::extensionPermitida($archivo);
    }

    /** Mueve el archivo a public/informes_supervision y devuelve su ruta relativa a public/. */
    private function guardarArchivo(UploadedFile $archivo): string
    {
        return (new ArchivosEnCarpeta(self::CARPETA))->guardar($archivo);
    }

    /** Borra el archivo de un informe si existe y está dentro de public/informes_supervision. */
    private function borrarArchivo(?string $ruta): void
    {
        (new ArchivosEnCarpeta(self::CARPETA))->borrar($ruta);
    }
}
```

En `routes/contratacion.php`, reemplazar (1 de 3):

```php

use App\Http\Controllers\ContratoController;
use App\Http\Controllers\InformeSupervisionController;
use App\Http\Controllers\ProcesoContratacionController;
use App\Http\Controllers\SecopController;
use App\Http\Controllers\TableroContratacionController;
```

por:

```php

use App\Http\Controllers\ContratoController;
use App\Http\Controllers\InformeSupervisionController;
use App\Http\Controllers\PagoContratoController;
use App\Http\Controllers\ProcesoContratacionController;
use App\Http\Controllers\SecopController;
use App\Http\Controllers\TableroContratacionController;
```

En `routes/contratacion.php`, reemplazar (2 de 3):

```php
Route::get('/contratos/{contrato}/informes', [InformeSupervisionController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.informes.index');

// Vista "Contratación" del tablero: todos los procesos, con filtros. El tablero del SPA es
// /dashboard?vista=contratacion: esta ruta no coincide con ninguna del SPA.
```

por:

```php
Route::get('/contratos/{contrato}/informes', [InformeSupervisionController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.informes.index');
// Pagos reales del contrato y su resumen (fase 8A). Ruta de API bajo /GestPro.
Route::get('/contratos/{contrato}/pagos', [PagoContratoController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.pagos.index');

// Vista "Contratación" del tablero: todos los procesos, con filtros. El tablero del SPA es
// /dashboard?vista=contratacion: esta ruta no coincide con ninguna del SPA.
```

En `routes/contratacion.php`, reemplazar (3 de 3):

```php
    Route::delete('/informes-supervision/{informe}', [InformeSupervisionController::class, 'destroy'])
        ->whereNumber('informe')
        ->name('informes-supervision.destroy');
});

// SECOP II (datos abiertos): consultar para importar contratos. Administrador o Gestor, con
```

por:

```php
    Route::delete('/informes-supervision/{informe}', [InformeSupervisionController::class, 'destroy'])
        ->whereNumber('informe')
        ->name('informes-supervision.destroy');

    // Pagos (fase 8A): registrar, editar (POST: puede traer el archivo) y eliminar.
    Route::post('/contratos/{contrato}/pagos', [PagoContratoController::class, 'store'])
        ->whereNumber('contrato')
        ->name('contratos.pagos.store');
    Route::post('/pagos-contrato/{pago}', [PagoContratoController::class, 'update'])
        ->whereNumber('pago')
        ->name('pagos-contrato.update');
    Route::delete('/pagos-contrato/{pago}', [PagoContratoController::class, 'destroy'])
        ->whereNumber('pago')
        ->name('pagos-contrato.destroy');
});

// SECOP II (datos abiertos): consultar para importar contratos. Administrador o Gestor, con
```

- [ ] **Paso 4: Comprobar que pasan**

Run: `php artisan test tests/Feature/Contratacion/PagosContratoApiTest.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php tests/Feature/Contratacion/InformesSupervisionApiTest.php`
Expected: pasan todas.

Run: `php artisan test`
Expected: 1509 passed.

- [ ] **Paso 5: Commit**

```bash
git add app/Http/Controllers/PagoContratoController.php app/Models/PagoContrato.php app/Services/Contratacion/ArchivosEnCarpeta.php app/Services/Contratacion/PagosContrato.php database/migrations/2026_12_03_100026_create_pagos_contrato_table.php tests/Feature/Contratacion/PagosContratoApiTest.php .gitignore app/Http/Controllers/ProyectoController.php app/Models/AvanceFinanciero.php app/Models/Contrato.php app/Services/Contratacion/ContratosService.php app/Services/Contratacion/InformesSupervision.php routes/contratacion.php tests/Feature/Contratacion/ContratosApiTest.php tests/Feature/Contratacion/ContratosBusquedaApiTest.php tests/Feature/Contratacion/InformesSupervisionApiTest.php
git commit -m "feat: contract payments API (migration 27)"
```

---

### Tarea 3: Pagos en la pestaña Avance financiero y en la cadena presupuestal

La sección de pagos (`PagosContrato.jsx`) en la pestaña "Avance Financiero" del editor: la columna "Pagado" por acta, los totales, la lista y el diálogo (a qué se paga, saldo disponible, "Pagar todo", punto decimal, errores por campo, 409 y 404, cerrojo contra doble envío); la columna "% pagado" en el módulo Contratos, la lista de Parámetros y la ficha del proyecto; y el eslabón "Pagado" (porcentaje sobre lo contratado) en la cadena presupuestal de Estadísticas. Las utilidades puras, en `utils/pagosContrato.js` y `utils/cadenaPresupuestal.js`, con pruebas Vitest y el dinero en centavos.

**Files:**
- Create: `resources/js/components/contratos/PagosContrato.jsx`
- Create: `resources/js/utils/pagosContrato.js`
- Test (create): `resources/js/utils/pagosContrato.test.js`
- Modify: `resources/css/Contratacion.css`
- Modify: `resources/css/Tablero.css`
- Modify: `resources/js/components/Estadisticas.jsx`
- Modify: `resources/js/components/FichaProyecto.jsx`
- Modify: `resources/js/components/contratos/ContratoEditor.jsx`
- Modify: `resources/js/components/contratos/ContratosModulo.jsx`
- Modify: `resources/js/components/contratos/ContratosProyecto.jsx`
- Modify: `resources/js/components/contratos/InformesSupervision.jsx`
- Modify: `resources/js/utils/cadenaPresupuestal.js`
- Test: `resources/js/utils/cadenaPresupuestal.test.js`

- [ ] **Paso 1: Escribir las pruebas que fallan**

Crear `resources/js/utils/pagosContrato.test.js`:

```js
import { readFileSync } from 'node:fs';
import { describe, it, expect } from 'vitest';
import {
    ANTICIPO,
    CAMPOS_PAGO,
    EXTENSIONES_ARCHIVO,
    MENSAJES_PAGO,
    actasTrasPago,
    camposParaEnviar,
    centavos,
    centavosEnFormulario,
    contratoTrasPago,
    datosPago,
    destinoDePago,
    erroresPago,
    erroresServidorPago,
    esPagoInexistente,
    formularioPago,
    limpiarValorPago,
    notaAnticipo,
    opcionesDestino,
    pagoVacio,
    pesosComoServidor,
    saldoDisponible,
    textoActa,
    textoCentavos,
    textoConcepto,
    textoPagadoActa,
    textoPesos,
    textoPorcentajePagado,
    textoSaldoDisponible,
    totalesPago,
} from './pagosContrato';

const HOY = '2026-12-03';
const leer = (ruta) => readFileSync(new URL(ruta, import.meta.url), 'utf8');
// Intl separa el símbolo con un espacio duro: se compara con espacios normales.
const normal = (texto) => texto.replace(/\s/g, ' ');

const ACTAS = [
    { id: 5, descripcion: 'Acta parcial 1', fecha_acta: '2026-10-15', valor_facturado: '2000000000.00', valor_presente_acta: '1000000000.00', pagado: '600000000.00' },
    { id: 6, descripcion: 'Acta parcial 2', fecha_acta: '2026-11-20', valor_facturado: '500000000.00', valor_presente_acta: '250000000.00', pagado: '250000000.00' },
    { id: 7, descripcion: '', fecha_acta: '2026-11-25', valor_facturado: '100000000.00', valor_presente_acta: null, pagado: '0.00' },
];

const RESUMEN = {
    facturado: '2600000000.00',
    por_pagar_actas: '1350000000.00',
    pagado_actas: '850000000.00',
    anticipo_pactado: '2500000000.00',
    pagado_anticipo: '0.00',
    pagado: '850000000.00',
    saldo_por_pagar: '3000000000.00',
    porcentaje_pagado: 17,
    por_acta: {
        5: { tope: '1000000000.00', pagado: '600000000.00', saldo: '400000000.00' },
        6: { tope: '250000000.00', pagado: '250000000.00', saldo: '0.00' },
        7: { tope: '100000000.00', pagado: '0.00', saldo: '100000000.00' },
    },
};

const PAGO_ACTA = {
    id: 31,
    concepto: 'acta',
    acta_id: 5,
    acta: { id: 5, descripcion: 'Acta parcial 1', fecha_acta: '2026-10-15' },
    fecha_pago: '2026-11-02',
    valor: '600000000.00',
    numero_comprobante: 'OP-118',
    observacion: 'Primer giro',
    nombre_archivo: 'op-118.pdf',
    ruta_archivo: 'pagos_contratos/1764_abc.pdf',
    usuario_creo: 'Ana',
    created_at: '2026-11-02 09:00:00',
    updated_at: '2026-11-02 09:00:00',
};

const PAGO_ANTICIPO = { ...PAGO_ACTA, id: 32, concepto: 'anticipo', acta_id: null, acta: null, valor: '1000000000.00' };

const contexto = (cambios = {}) => ({ actas: ACTAS, resumen: RESUMEN, pago: null, ...cambios });
const valido = (cambios = {}) => ({ ...pagoVacio(HOY), destino: 'acta:5', valor: '400000000', ...cambios });
const archivo = (nombre, tamano = 1000) => ({ name: nombre, size: tamano });

describe('los mensajes', () => {
    it('son los del servicio y del controlador', () => {
        const servicio = leer('../../../app/Services/Contratacion/PagosContrato.php');
        const controlador = leer('../../../app/Http/Controllers/PagoContratoController.php');
        const constante = (nombre) => servicio.match(new RegExp(`const ${nombre} = '([^']+)'`))[1];
        const regla = (clave) => controlador.match(new RegExp(`'${clave.replace('.', '\\.')}' => '([^']+)'`))[1];
        expect(MENSAJES_PAGO.fechaFutura).toBe(constante('FECHA_FUTURA'));
        expect(MENSAJES_PAGO.antesDelActa).toBe(constante('ANTES_DEL_ACTA'));
        expect(MENSAJES_PAGO.sinActa).toBe(constante('SIN_ACTA'));
        expect(MENSAJES_PAGO.excede).toBe(constante('EXCEDE'));
        expect(MENSAJES_PAGO.sinConcepto).toBe(regla('concepto.required'));
        expect(MENSAJES_PAGO.sinFecha).toBe(regla('fecha_pago.required'));
        expect(MENSAJES_PAGO.sinValor).toBe(regla('valor.required'));
        expect(MENSAJES_PAGO.valorNoNumero).toBe(regla('valor.numeric'));
        expect(MENSAJES_PAGO.valorCero).toBe(regla('valor.gt'));
        expect(MENSAJES_PAGO.valorDecimales).toBe(regla('valor.decimal'));
        expect(MENSAJES_PAGO.valorGrande).toBe(regla('valor.max'));
        expect(MENSAJES_PAGO.comprobanteLargo).toBe(regla('numero_comprobante.max'));
        expect(MENSAJES_PAGO.observacionLarga).toBe(regla('observacion.max'));
        expect(MENSAJES_PAGO.archivoTipo).toBe(regla('archivo.mimes'));
        expect(MENSAJES_PAGO.archivoGrande).toBe(regla('archivo.max'));
    });

    it('las extensiones del archivo son las del controlador', () => {
        const controlador = leer('../../../app/Http/Controllers/PagoContratoController.php');
        expect(controlador).toContain(`'extensions:${EXTENSIONES_ARCHIVO.join(',')}'`);
    });

    it('los conceptos son los de PagoContrato', () => {
        const modelo = leer('../../../app/Models/PagoContrato.php');
        expect(modelo).toContain(`const ANTICIPO = '${ANTICIPO}'`);
        expect(modelo).toContain("const ACTA = 'acta'");
    });
});

describe('centavos', () => {
    it('lee el dinero de la API y el del formulario sin coma flotante', () => {
        expect(centavos('600000000.00')).toBe(60000000000);
        expect(centavos('1487342187.33')).toBe(148734218733);
        expect(centavos('1487342187,33')).toBe(148734218733);
        expect(centavos('0.1')).toBe(10);
        expect(centavos('5,')).toBe(500);
        expect(centavos('9999999999999.99')).toBe(999999999999999);
        expect(centavos('-12.50')).toBe(-1250);
    });

    it('acepta números', () => {
        expect(centavos(1250.5)).toBe(125050);
        expect(centavos(0)).toBe(0);
    });

    it('null si está vacío, no es un número o trae más de dos decimales', () => {
        expect(centavos('')).toBeNull();
        expect(centavos(null)).toBeNull();
        expect(centavos(undefined)).toBeNull();
        expect(centavos('abc')).toBeNull();
        expect(centavos('1.234.567')).toBeNull();
        expect(centavos('10.123')).toBeNull();
    });

    it('textoCentavos lo devuelve como texto con dos decimales', () => {
        expect(textoCentavos(60000000050)).toBe('600000000.50');
        expect(textoCentavos(7)).toBe('0.07');
        expect(textoCentavos(-1250)).toBe('-12.50');
    });

    it('centavosEnFormulario y textoPesos', () => {
        expect(centavosEnFormulario(60000000000)).toBe('600000000');
        expect(centavosEnFormulario(133)).toBe('1,33');
        expect(normal(textoPesos('1487342187.33'))).toBe('$ 1.487.342.187,33');
        expect(textoPesos(null)).toBe('—');
    });

    it('pesosComoServidor usa el formato de los mensajes del servidor', () => {
        expect(pesosComoServidor(40000000000)).toBe('$400.000.000,00');
        expect(pesosComoServidor(123)).toBe('$1,23');
        expect(pesosComoServidor(0)).toBe('$0,00');
    });
});

describe('el formulario', () => {
    it('uno nuevo empieza hoy y sin destino', () => {
        expect(pagoVacio(HOY)).toEqual({
            destino: '', fecha_pago: HOY, valor: '', numero_comprobante: '', observacion: '', archivo: null, quitar_archivo: false,
        });
        expect(formularioPago(null, HOY)).toEqual(pagoVacio(HOY));
    });

    it('desde un pago de un acta y del anticipo', () => {
        expect(formularioPago(PAGO_ACTA, HOY)).toEqual({
            destino: 'acta:5', fecha_pago: '2026-11-02', valor: '600000000', numero_comprobante: 'OP-118', observacion: 'Primer giro',
            archivo: null, quitar_archivo: false,
        });
        expect(formularioPago(PAGO_ANTICIPO, HOY).destino).toBe('anticipo');
        expect(formularioPago({ ...PAGO_ACTA, valor: '1487342187.33', numero_comprobante: null, observacion: null }, HOY))
            .toMatchObject({ valor: '1487342187,33', numero_comprobante: '', observacion: '' });
    });

    it('destinoDePago', () => {
        expect(destinoDePago(PAGO_ACTA)).toBe('acta:5');
        expect(destinoDePago(PAGO_ANTICIPO)).toBe('anticipo');
        expect(destinoDePago(null)).toBe('');
    });
});

describe('lo escrito en el campo del valor', () => {
    it('un solo punto con 1 o 2 cifras al final y sin coma es la coma decimal', () => {
        expect(limpiarValorPago('2500000.50')).toBe('2500000,50');
        expect(limpiarValorPago('1.5')).toBe('1,5');
        expect(limpiarValorPago(' 2500000.5 ')).toBe('2500000,5');
        expect(centavos(limpiarValorPago('2500000.50'))).toBe(250000050);
        expect(centavos(limpiarValorPago('1.5'))).toBe(150);
    });

    it('los demás puntos separan miles y la coma es la decimal', () => {
        expect(limpiarValorPago('2.500.000')).toBe('2500000');
        expect(limpiarValorPago('1.500')).toBe('1500');
        expect(limpiarValorPago('2.500.000,50')).toBe('2500000,50');
        expect(limpiarValorPago('2500000,5')).toBe('2500000,5');
        expect(limpiarValorPago('1.5,2')).toBe('15,2');
        expect(limpiarValorPago('2.500.00')).toBe('250000');
        expect(centavos(limpiarValorPago('2.500.000'))).toBe(250000000);
        expect(centavos(limpiarValorPago('2.500.000,50'))).toBe(250000050);
        expect(centavos(limpiarValorPago('1.500'))).toBe(150000);
    });

    it('lo que muestra el campo ("$ 1.234") se lee con sus puntos de miles, aunque se borre una cifra', () => {
        // Borrar la última cifra de "$ 1.234" deja "$ 1.23": son 123 pesos, no 1,23.
        expect(limpiarValorPago('$ 1.23')).toBe('123');
        expect(limpiarValorPago('$ 12.345')).toBe('12345');
        expect(limpiarValorPago('$ 2.500.000,5')).toBe('2500000,5');
    });

    it('limpia lo que no es cifra y deja máximo 2 decimales', () => {
        expect(limpiarValorPago('')).toBe('');
        expect(limpiarValorPago('abc')).toBe('');
        expect(limpiarValorPago('2.500.000,555')).toBe('2500000,55');
        expect(limpiarValorPago('COP 1.000')).toBe('1000');
    });
});

describe('lo que se envía', () => {
    it('al registrar el pago de un acta', () => {
        expect(camposParaEnviar(valido({ valor: '400000000,5', numero_comprobante: '  OP-9 ', observacion: ' Giro ' }))).toEqual({
            concepto: 'acta', acta_id: '5', fecha_pago: HOY, valor: '400000000.50', numero_comprobante: 'OP-9', observacion: 'Giro',
        });
    });

    it('al registrar el anticipo no va acta', () => {
        const campos = camposParaEnviar(valido({ destino: 'anticipo' }));
        expect(campos.concepto).toBe('anticipo');
        expect(campos).not.toHaveProperty('acta_id');
    });

    it('al editar: la versión, quitar el archivo y el archivo solo si cambia', () => {
        const formulario = formularioPago(PAGO_ACTA, HOY);
        expect(camposParaEnviar(formulario, PAGO_ACTA)).toMatchObject({ quitar_archivo: '0', actualizado: '2026-11-02 09:00:00' });
        expect(camposParaEnviar(formulario, PAGO_ACTA)).not.toHaveProperty('archivo');
        expect(camposParaEnviar({ ...formulario, quitar_archivo: true }, PAGO_ACTA).quitar_archivo).toBe('1');
        const nuevo = archivo('op.pdf');
        const conNuevo = camposParaEnviar({ ...formulario, quitar_archivo: true, archivo: nuevo }, PAGO_ACTA);
        expect(conNuevo.quitar_archivo).toBe('0');
        expect(conNuevo.archivo).toBe(nuevo);
    });

    it('datosPago arma el FormData', () => {
        const datos = datosPago(valido(), null);
        expect(datos).toBeInstanceOf(FormData);
        expect(datos.get('concepto')).toBe('acta');
        expect(datos.get('valor')).toBe('400000000.00');
        expect(datos.has('actualizado')).toBe(false);
        expect(datosPago(formularioPago(PAGO_ACTA, HOY), PAGO_ACTA).get('actualizado')).toBe('2026-11-02 09:00:00');
    });
});

describe('a qué se paga', () => {
    it('las actas con saldo y el anticipo si queda', () => {
        expect(opcionesDestino(ACTAS, RESUMEN)).toEqual([
            { valor: 'acta:5', etiqueta: 'Acta parcial 1 (15/10/2026)' },
            { valor: 'acta:7', etiqueta: 'Acta sin descripción (25/11/2026)' },
            { valor: 'anticipo', etiqueta: 'Anticipo' },
        ]);
    });

    it('al editar incluye el acta del pago aunque ya no tenga saldo', () => {
        const pago = { ...PAGO_ACTA, acta_id: 6, acta: { id: 6, descripcion: 'Acta parcial 2', fecha_acta: '2026-11-20' } };
        expect(opcionesDestino(ACTAS, RESUMEN, pago).map((o) => o.valor)).toEqual(['acta:5', 'acta:6', 'acta:7', 'anticipo']);
    });

    it('sin anticipo pactado no ofrece el anticipo; pagado del todo, tampoco (salvo al editar uno)', () => {
        expect(opcionesDestino(ACTAS, { ...RESUMEN, anticipo_pactado: null }).map((o) => o.valor)).not.toContain('anticipo');
        const pagado = { ...RESUMEN, pagado_anticipo: '2500000000.00' };
        expect(opcionesDestino(ACTAS, pagado).map((o) => o.valor)).not.toContain('anticipo');
        expect(opcionesDestino(ACTAS, pagado, PAGO_ANTICIPO).map((o) => o.valor)).toContain('anticipo');
    });

    it('notaAnticipo: un contrato con anticipo sin porcentaje no lo puede pagar', () => {
        const sinPactar = { ...RESUMEN, anticipo_pactado: null };
        expect(notaAnticipo({ anticipo: 1, porcentaje_anticipo: null }, sinPactar)).toBe('Anticipo: escribe primero el porcentaje del anticipo del contrato.');
        expect(notaAnticipo({ anticipo: true, porcentaje_anticipo: '' }, sinPactar)).not.toBeNull();
        expect(notaAnticipo({ anticipo: 0, porcentaje_anticipo: null }, sinPactar)).toBeNull();
        expect(notaAnticipo({ anticipo: '0', porcentaje_anticipo: null }, sinPactar)).toBeNull();
        expect(notaAnticipo({ anticipo: 1, porcentaje_anticipo: 50 }, RESUMEN)).toBeNull();
        expect(notaAnticipo(null, null)).toBeNull();
    });

    it('sin resumen no ofrece nada', () => {
        expect(opcionesDestino(ACTAS, null)).toEqual([]);
    });

    it('textoActa y textoConcepto', () => {
        expect(textoActa({ descripcion: 'Acta 1', fecha_acta: '2026-10-15' })).toBe('Acta 1 (15/10/2026)');
        expect(textoActa({ descripcion: '  ', fecha_acta: '2026-10-15' })).toBe('Acta sin descripción (15/10/2026)');
        expect(textoActa({ descripcion: 'Acta 1', fecha_acta: null })).toBe('Acta 1');
        expect(textoConcepto(PAGO_ACTA)).toBe('Acta: Acta parcial 1 (15/10/2026)');
        expect(textoConcepto(PAGO_ANTICIPO)).toBe('Anticipo');
        expect(textoConcepto({ concepto: 'acta', acta: null })).toBe('Acta');
    });
});

describe('el saldo disponible', () => {
    it('de un acta y del anticipo', () => {
        expect(saldoDisponible('acta:5', RESUMEN)).toBe(40000000000);
        expect(saldoDisponible('anticipo', RESUMEN)).toBe(250000000000);
        expect(saldoDisponible('anticipo', { ...RESUMEN, anticipo_pactado: null })).toBeNull();
        expect(saldoDisponible('', RESUMEN)).toBeNull();
        expect(saldoDisponible('acta:99', RESUMEN)).toBeNull();
    });

    it('al editar descuenta el propio pago (si es del mismo destino)', () => {
        expect(saldoDisponible('acta:5', RESUMEN, PAGO_ACTA)).toBe(100000000000);
        expect(saldoDisponible('acta:7', RESUMEN, PAGO_ACTA)).toBe(10000000000);
        const resumen = { ...RESUMEN, pagado_anticipo: '1000000000.00' };
        expect(saldoDisponible('anticipo', resumen, PAGO_ANTICIPO)).toBe(250000000000);
    });

    it('nunca negativo', () => {
        const resumen = { ...RESUMEN, por_acta: { 5: { tope: '100.00', pagado: '200.00', saldo: '-100.00' } } };
        expect(saldoDisponible('acta:5', resumen)).toBe(0);
    });

    it('el texto del diálogo', () => {
        expect(normal(textoSaldoDisponible(40000000000))).toBe('Queda por pagar: $ 400.000.000,00');
        expect(textoSaldoDisponible(null)).toBeNull();
    });
});

describe('errores locales', () => {
    it('un pago válido no tiene errores', () => {
        expect(erroresPago(valido(), HOY, contexto())).toEqual({});
    });

    it('obligatorios', () => {
        expect(erroresPago({ ...pagoVacio(''), valor: '' }, HOY, contexto())).toEqual({
            destino: MENSAJES_PAGO.sinConcepto, fecha_pago: MENSAJES_PAGO.sinFecha, valor: MENSAJES_PAGO.sinValor,
        });
    });

    it('la fecha: no posterior a hoy ni anterior al acta', () => {
        expect(erroresPago(valido({ fecha_pago: '2026-12-04' }), HOY, contexto()).fecha_pago).toBe(MENSAJES_PAGO.fechaFutura);
        expect(erroresPago(valido({ fecha_pago: '2026-10-14' }), HOY, contexto()).fecha_pago).toBe(MENSAJES_PAGO.antesDelActa);
        expect(erroresPago(valido({ fecha_pago: '2026-10-15' }), HOY, contexto()).fecha_pago).toBeUndefined();
        // El anticipo no tiene acta.
        expect(erroresPago(valido({ destino: 'anticipo', fecha_pago: '2020-01-01' }), HOY, contexto()).fecha_pago).toBeUndefined();
    });

    it('el valor: número, mayor que cero, dos decimales, no demasiado grande', () => {
        expect(erroresPago(valido({ valor: 'x' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorNoNumero);
        expect(erroresPago(valido({ valor: '0' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorCero);
        expect(erroresPago(valido({ valor: '0,00' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorCero);
        expect(erroresPago(valido({ valor: '10,123' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorDecimales);
        expect(erroresPago(valido({ valor: '10000000000000' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorGrande);
    });

    it('el valor no supera el saldo del destino, comparado en centavos', () => {
        expect(erroresPago(valido({ valor: '400000000,00' }), HOY, contexto()).valor).toBeUndefined();
        expect(erroresPago(valido({ valor: '400000000,01' }), HOY, contexto()).valor)
            .toBe('El pago supera lo que queda por pagar: $400.000.000,00.');
        expect(erroresPago(valido({ destino: 'anticipo', valor: '2500000000,01' }), HOY, contexto()).valor)
            .toBe('El pago supera lo que queda por pagar: $2.500.000.000,00.');
    });

    it('al editar cuenta el propio pago y no compara si no cambian ni el valor ni el destino', () => {
        const formulario = { ...formularioPago(PAGO_ACTA, HOY), valor: '1000000000' };
        expect(erroresPago(formulario, HOY, contexto({ pago: PAGO_ACTA }))).toEqual({});
        expect(erroresPago({ ...formulario, valor: '1000000000,01' }, HOY, contexto({ pago: PAGO_ACTA })).valor)
            .toBe('El pago supera lo que queda por pagar: $1.000.000.000,00.');
        // Sin cambios de valor ni de destino, aunque el resumen diga otra cosa.
        const agotado = { ...RESUMEN, por_acta: { ...RESUMEN.por_acta, 5: { tope: '1.00', pagado: '600000000.00', saldo: '-599999999.00' } } };
        expect(erroresPago(formularioPago(PAGO_ACTA, HOY), HOY, contexto({ pago: PAGO_ACTA, resumen: agotado }))).toEqual({});
    });

    it('textos largos y archivo', () => {
        const errores = erroresPago(valido({ numero_comprobante: 'x'.repeat(51), observacion: 'y'.repeat(2001), archivo: archivo('op.exe') }), HOY, contexto());
        expect(errores).toEqual({
            numero_comprobante: MENSAJES_PAGO.comprobanteLargo, observacion: MENSAJES_PAGO.observacionLarga, archivo: MENSAJES_PAGO.archivoTipo,
        });
        expect(erroresPago(valido({ archivo: archivo('OP.PDF', 11 * 1024 * 1024) }), HOY, contexto()).archivo).toBe(MENSAJES_PAGO.archivoGrande);
        expect(erroresPago(valido({ archivo: archivo('op.jpeg') }), HOY, contexto())).toEqual({});
    });

    it('los campos del diálogo, en orden', () => {
        expect(CAMPOS_PAGO).toEqual(['destino', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion', 'archivo']);
    });
});

describe('errores del servidor', () => {
    const conError = (status, data) => ({ response: { status, data } });

    it('concepto y acta_id van a «A qué se paga»', () => {
        expect(erroresServidorPago(conError(422, { message: 'x', errors: { concepto: ['El contrato no tiene anticipo.'] } }))).toEqual({
            campos: { destino: 'El contrato no tiene anticipo.' }, general: null,
        });
        expect(erroresServidorPago(conError(422, { errors: { acta_id: ['Elige un acta de este contrato.'], valor: ['El pago supera…'] } }))).toEqual({
            campos: { destino: 'Elige un acta de este contrato.', valor: 'El pago supera…' }, general: null,
        });
    });

    it('un `mensaje` es general; otros estados, null', () => {
        expect(erroresServidorPago(conError(422, { mensaje: 'El contrato está anulado.' }))).toEqual({ campos: {}, general: 'El contrato está anulado.' });
        expect(erroresServidorPago(conError(500, {}))).toBeNull();
    });

    it('esPagoInexistente', () => {
        expect(esPagoInexistente(conError(404, { mensaje: 'El pago no existe.' }))).toBe(true);
        expect(esPagoInexistente(conError(409, {}))).toBe(false);
    });
});

describe('totales y porcentajes', () => {
    it('textoPorcentajePagado', () => {
        expect(textoPorcentajePagado(62)).toBe('62%');
        expect(textoPorcentajePagado(33.33)).toBe('33,33%');
        expect(textoPorcentajePagado(0)).toBe('0%');
        expect(textoPorcentajePagado(null)).toBe('—');
        expect(textoPorcentajePagado(undefined)).toBe('—');
    });

    it('totalesPago con anticipo', () => {
        const totales = totalesPago(RESUMEN).map(([etiqueta, valor]) => [etiqueta, normal(valor)]);
        expect(totales).toEqual([
            ['Facturado', '$ 2.600.000.000,00'],
            ['Pagado', '$ 850.000.000,00'],
            ['Saldo por pagar', '$ 3.000.000.000,00'],
            ['% pagado del valor vigente', '17%'],
            ['Anticipo pactado', '$ 2.500.000.000,00'],
            ['Anticipo pagado', '$ 0,00'],
        ]);
    });

    it('totalesPago sin anticipo y sin resumen', () => {
        expect(totalesPago({ ...RESUMEN, anticipo_pactado: null }).map(([e]) => e)).toEqual(['Facturado', 'Pagado', 'Saldo por pagar', '% pagado del valor vigente']);
        expect(totalesPago(null)).toEqual([]);
    });

    it('textoPagadoActa: lo pagado de lo que hay por pagar', () => {
        expect(normal(textoPagadoActa(ACTAS[0], RESUMEN))).toBe('$ 600.000.000,00 de $ 1.000.000.000,00');
        // Sin resumen (o un acta recién agregada): lo pagado del acta, o una raya.
        expect(normal(textoPagadoActa(ACTAS[0], null))).toBe('$ 600.000.000,00');
        expect(textoPagadoActa({ id: 99 }, RESUMEN)).toBe('—');
    });
});

describe('tras un cambio', () => {
    it('el contrato abierto toma lo pagado y el porcentaje, y nada más', () => {
        const abierto = { id: 6, valor: '5000000000.00', pagado: '0.00', porcentaje_pagado: 0, updated_at: 'v1' };
        expect(contratoTrasPago(abierto, { ...RESUMEN, pagado: '3100000000.00', porcentaje_pagado: 62 })).toEqual({
            ...abierto, pagado: '3100000000.00', porcentaje_pagado: 62,
        });
        expect(contratoTrasPago(abierto, null)).toBe(abierto);
    });

    it('las actas toman su pagado del resumen', () => {
        const resumen = { ...RESUMEN, por_acta: { 5: { tope: '1000000000.00', pagado: '1000000000.00', saldo: '0.00' } } };
        const actas = actasTrasPago(ACTAS, resumen);
        expect(actas[0].pagado).toBe('1000000000.00');
        expect(actas[1]).toBe(ACTAS[1]);
        expect(actasTrasPago(ACTAS, null)).toBe(ACTAS);
    });
});
```

En `resources/js/utils/cadenaPresupuestal.test.js`, reemplazar (1 de 2):

```js
        expect(r.pctContratado).toBeNull();
        expect(r.pctEjecutado).toBeNull();
        expect(r.excedente).toBe(0);
    });

    it('tolera entradas nulas o mal formadas sin romperse', () => {
```

por:

```js
        expect(r.pctContratado).toBeNull();
        expect(r.pctEjecutado).toBeNull();
        expect(r.excedente).toBe(0);
        expect(r.pagado).toBe(0);
        expect(r.pctPagado).toBeNull();
    });

    it('tolera entradas nulas o mal formadas sin romperse', () => {
```

En `resources/js/utils/cadenaPresupuestal.test.js`, reemplazar (2 de 2):

```js
        const raros = [{ id: 8, presupuesto: null, contratos: null }];
        expect(calcularCadenaPresupuestal(raros).planeado).toBe(0);
    });
});
```

por:

```js
        const raros = [{ id: 8, presupuesto: null, contratos: null }];
        expect(calcularCadenaPresupuestal(raros).planeado).toBe(0);
    });

    // Fase 8A: lo pagado es un eslabón aparte; no cambia "Ejecutado" (que sigue siendo lo facturado).
    describe('pagado (fase 8A)', () => {
        const conPagos = [{
            id: 20, presupuesto: '6000000000.00',
            contratos: [
                {
                    id: 6, estado: 'en_ejecucion', valor: '5000000000.00', pagado: '3100000000.00',
                    avancesFinancieros: [{ valor_facturado: '2000000000.00', pagado: '600000000.00' }],
                },
                { id: 9, estado: 'en_ejecucion', valor: '1000000000.00', pagado: '0.10', avancesFinancieros: [{ valor_facturado: '1000000000.00' }] },
                { id: 10, estado: 'anulado', valor: '500000000.00', pagado: '200000000.00', avancesFinancieros: [] },
            ],
        }];

        it('suma lo pagado de los contratos no anulados, sin errores de coma flotante', () => {
            expect(calcularCadenaPresupuestal(conPagos).pagado).toBe(3100000000.1);
            expect(calcularCadenaPresupuestal([{ id: 1, presupuesto: '0', contratos: [{ valor: '1', pagado: '0.10' }, { valor: '1', pagado: '0.20' }] }]).pagado).toBe(0.3);
        });

        it('calcula el porcentaje pagado sobre lo contratado, redondeado', () => {
            // 3.100.000.000,10 / 6.000.000.000 = 51,67 % -> 52 (sobre lo ejecutado serían 103)
            expect(calcularCadenaPresupuestal(conPagos).pctPagado).toBe(52);
        });

        it('con un anticipo pagado mayor que lo facturado, lo pagado supera lo ejecutado sin pasar del 100 % de lo contratado', () => {
            // Contrato 6: facturado 2.000.000.000; pagados el anticipo (2.500.000.000) y 600.000.000 del acta.
            const r = calcularCadenaPresupuestal([{
                id: 20, presupuesto: '5000000000.00',
                contratos: [{
                    id: 6, estado: 'en_ejecucion', valor: '5000000000.00', pagado: '3100000000.00',
                    avancesFinancieros: [{ valor_facturado: '2000000000.00' }],
                }],
            }]);
            expect(r.pagado).toBe(3100000000);
            expect(r.ejecutado).toBe(2000000000);
            expect(r.pagado).toBeGreaterThan(r.ejecutado);
            expect(r.pctEjecutado).toBe(40);
            // 3.100.000.000 / 5.000.000.000 = 62 %
            expect(r.pctPagado).toBe(62);
        });

        it('lo pagado no cambia los otros niveles', () => {
            const r = calcularCadenaPresupuestal(conPagos);
            expect(r.contratado).toBe(6000000000);
            expect(r.ejecutado).toBe(3000000000);
            expect(r.pctEjecutado).toBe(50);
        });

        it('sin `pagado` en los contratos es 0; pctPagado es null sin contratado', () => {
            const r = calcularCadenaPresupuestal(proyectos);
            expect(r.pagado).toBe(0);
            expect(r.pctPagado).toBe(0);
            expect(calcularCadenaPresupuestal([]).pagado).toBe(0);
            expect(calcularCadenaPresupuestal([]).pctPagado).toBeNull();
            // Con lo ejecutado en 0 pero algo contratado, sí hay porcentaje.
            const sinActas = calcularCadenaPresupuestal([{ id: 1, presupuesto: '0', contratos: [{ valor: '1000.00', pagado: '250.00', avancesFinancieros: [] }] }]);
            expect(sinActas.ejecutado).toBe(0);
            expect(sinActas.pctPagado).toBe(25);
        });
    });
});
```

- [ ] **Paso 2: Comprobar que fallan**

Run: `npx vitest run resources/js/utils/pagosContrato.test.js resources/js/utils/cadenaPresupuestal.test.js`
Expected: FALLAN los 2 archivos: `pagosContrato.test.js` no carga, porque `utils/pagosContrato.js` aún no existe ("Cannot find module './pagosContrato'"). En `cadenaPresupuestal.test.js` fallan las 5 pruebas nuevas de `pagado` y `pctPagado` ("expected undefined to be +0" y similares), y pasan las 14 existentes.

- [ ] **Paso 3: Implementar**

Crear `resources/js/components/contratos/PagosContrato.jsx`:

```jsx
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { faEdit, faPlus, faTrash } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Swal from 'sweetalert2';
import axios from '../../axios';
import { esEdicionDesactualizada, textoFecha } from '../../utils/contratacion';
import { fechaHoyBogota } from '../../utils/expedienteContratacion';
import { monedaEnEdicion } from '../../utils/moneda';
import {
    ACEPTA_ARCHIVO, CAMPOS_PAGO, centavosEnFormulario, datosPago, erroresPago, erroresServidorPago, esPagoInexistente, formularioPago, limpiarValorPago, notaAnticipo,
    opcionesDestino, saldoDisponible, textoConcepto, textoPesos, textoSaldoDisponible, totalesPago,
} from '../../utils/pagosContrato';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { DialogoSecop } from './SecopContrato';
import '../../../css/Plantillas.css';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';

// El comprobante se abre como los anexos: su ruta es relativa a public/.
const urlArchivo = (ruta) => `/${ruta}`;

/**
 * Los pagos del contrato `contratoId` (GET /contratos/{id}/pagos): `pagos` y `resumen` son null
 * mientras no cargan (o sin contrato guardado); `error`, el mensaje si fallaron. `cargar()` los
 * vuelve a pedir y resuelve true si llegaron; `aplicarResumen(resumen)` pone el resumen que trae
 * una respuesta de guardar o eliminar, sin esperar la recarga. Una respuesta atrasada se descarta.
 * Al cambiar de contrato, lo del anterior se borra (vuelve a null) y su respuesta pendiente se
 * descarta.
 */
export const usePagosContrato = (contratoId) => {
    const [pagos, setPagos] = useState(null);
    const [resumen, setResumen] = useState(null);
    const [error, setError] = useState(null);
    const turno = useRef(0);

    const cargar = useCallback(async () => {
        if (!contratoId) return false;
        const propio = ++turno.current;
        try {
            const { data } = await axios.get(`/contratos/${contratoId}/pagos`);
            if (propio !== turno.current) return false;
            setPagos(Array.isArray(data?.pagos) ? data.pagos : []);
            setResumen(data?.resumen ?? null);
            setError(null);
            return true;
        } catch (e) {
            if (propio !== turno.current) return false;
            setError(mensajeApi(e));
            return false;
        }
    }, [contratoId]);

    // `cargar` cambia con el contrato: antes de pedir los del nuevo, fuera los del anterior.
    useEffect(() => {
        ++turno.current;
        setPagos(null);
        setResumen(null);
        setError(null);
        cargar();
    }, [cargar]);

    const aplicarResumen = useCallback((nuevo) => { if (nuevo) setResumen(nuevo); }, []);

    return { pagos, resumen, error, cargar, aplicarResumen };
};

/**
 * El diálogo para registrar (sin `pago`) o editar un pago: a qué se paga (un acta con saldo o el
 * anticipo), la fecha, el valor (con lo que queda por pagar a la vista), el comprobante, una
 * observación y el archivo opcional. Valida como el servidor (con hoy en Bogotá y el saldo en
 * centavos) y muestra junto a cada campo los errores de un 422. Un cerrojo síncrono
 * (`enviandoRef`) evita un doble envío.
 *
 * - `actas`, `resumen`: las actas del contrato y el resumen de la API (topes y saldos).
 * - `onGuardado(data)`: la respuesta ({ pago, resumen }); quien lo pinta cierra el diálogo.
 * - `onDesactualizado(error)`: un 409 o, al editar, un 404; quien lo pinta cierra, avisa y recarga.
 * - `onCerrar()`: Cancelar, la "×", Escape o un clic en el fondo (no mientras se guarda).
 */
export const DialogoPago = ({ contrato, pago = null, actas, resumen, onGuardado, onDesactualizado, onCerrar }) => {
    const hoy = fechaHoyBogota();
    const [formulario, setFormulario] = useState(() => formularioPago(pago, hoy));
    const [errores, setErrores] = useState({});
    const [general, setGeneral] = useState(null);
    const [enviando, setEnviando] = useState(false);
    const enviandoRef = useRef(false);
    const [foco, setFoco] = useState(0);
    const cuerpo = useRef(null);
    const entradaArchivo = useRef(null);

    const opciones = opcionesDestino(actas, resumen, pago);
    const saldo = saldoDisponible(formulario.destino, resumen, pago);
    const nota = notaAnticipo(contrato, resumen);

    useEffect(() => {
        if (!foco) return;
        const campo = CAMPOS_PAGO.find((c) => errores[c]);
        if (campo) cuerpo.current?.querySelector(`[name="${campo}"]`)?.focus();
    }, [foco]);

    const limpiarError = (nombre) => setErrores((prev) => (prev[nombre] ? { ...prev, [nombre]: undefined } : prev));

    const cambiar = (e) => {
        const { name, value } = e.target;
        limpiarError(name);
        // Cambiar de destino cambia el tope: el error del valor ya no aplica.
        if (name === 'destino') limpiarError('valor');
        setFormulario((prev) => ({ ...prev, [name]: value }));
    };

    const cambiarValor = (e) => {
        limpiarError('valor');
        const limpio = limpiarValorPago(e.target.value);
        setFormulario((prev) => ({ ...prev, valor: limpio }));
    };

    const pagarSaldo = () => {
        if (saldo === null || saldo <= 0) return;
        limpiarError('valor');
        setFormulario((prev) => ({ ...prev, valor: centavosEnFormulario(saldo) }));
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
        const locales = erroresPago(formulario, hoy, { actas, resumen, pago });
        setErrores(locales);
        setGeneral(null);
        if (Object.keys(locales).length) {
            setFoco((n) => n + 1);
            return;
        }
        enviandoRef.current = true;
        setEnviando(true);
        try {
            const ruta = pago ? `/pagos-contrato/${pago.id}` : `/contratos/${contrato.id}/pagos`;
            const { data } = await axios.post(ruta, datosPago(formulario, pago), {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            onGuardado(data);
        } catch (error) {
            enviandoRef.current = false;
            setEnviando(false);
            if (esEdicionDesactualizada(error) || (pago && esPagoInexistente(error))) {
                onDesactualizado(error);
                return;
            }
            // Los 422 son por campo (concepto y acta_id van a "A qué se paga") o un `mensaje`.
            const delServidor = erroresServidorPago(error);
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

    const describir = (nombre, conNota) => [
        errores[nombre] ? `pago-${nombre}-error` : null, conNota ? `pago-${nombre}-nota` : null,
    ].filter(Boolean).join(' ') || undefined;

    const error = (nombre) => errores[nombre] && <small id={`pago-${nombre}-error`} className="ct-error-campo" role="alert">{errores[nombre]}</small>;

    // Un campo simple con su etiqueta, su nota y su error.
    const campo = (nombre, etiqueta, control, { nota: notaCampo = null, ancho = false } = {}) => (
        <div className={`pl-campo${ancho ? ' ct-cierre-ancho' : ''}`}>
            <label htmlFor={`pago-${nombre}`}>{etiqueta}</label>
            {React.cloneElement(control, {
                id: `pago-${nombre}`,
                name: nombre,
                value: formulario[nombre] ?? '',
                onChange: cambiar,
                disabled: enviando,
                'aria-invalid': Boolean(errores[nombre]),
                'aria-describedby': describir(nombre, notaCampo),
            })}
            {notaCampo && <small id={`pago-${nombre}-nota`} className="ct-secop-nota">{notaCampo}</small>}
            {error(nombre)}
        </div>
    );

    const textoSaldo = textoSaldoDisponible(saldo);
    const conArchivoActual = Boolean(pago?.ruta_archivo);
    const notaArchivo = 'PDF, Word, Excel o una imagen JPG o PNG, hasta 10 MB.';
    const sinOpciones = opciones.length === 0;

    return (
        <DialogoSecop
            titulo={pago ? 'Editar el pago' : 'Registrar un pago'}
            etiqueta={`Contrato ${contrato?.n_contrato || 'sin número'}`}
            estrecho
            onCerrar={cerrar}
        >
            <form ref={cuerpo} className="ct-cierre-formulario" onSubmit={enviar} noValidate>
                <p className="contrato-nota ct-cierre-explicacion">
                    Registra lo que se pagó de un acta de avance financiero o del anticipo. Un acta se puede pagar en varias partes, sin pasar de lo que tiene por pagar. Lo pagado no cambia el avance financiero del contrato. El cambio queda en el historial del contrato.
                </p>
                {general && <p className="pl-error ct-cierre-explicacion" role="alert">{general}</p>}
                {sinOpciones && (
                    <p className="ct-cierre-nota ct-cierre-explicacion" role="status">
                        No queda nada por pagar: ninguna acta tiene saldo y no hay anticipo pendiente.
                    </p>
                )}

                <div className="pl-campo ct-cierre-ancho">
                    <label htmlFor="pago-destino">A qué se paga *</label>
                    <select
                        id="pago-destino"
                        name="destino"
                        value={formulario.destino}
                        onChange={cambiar}
                        disabled={enviando}
                        aria-invalid={Boolean(errores.destino)}
                        aria-describedby={describir('destino', nota)}
                    >
                        <option value="">Elige…</option>
                        {opciones.map((o) => <option key={o.valor} value={o.valor}>{o.etiqueta}</option>)}
                    </select>
                    {nota && <small id="pago-destino-nota" className="ct-secop-nota">{nota}</small>}
                    {error('destino')}
                </div>

                {campo('fecha_pago', 'Fecha de pago *', <input type="date" max={hoy} />)}

                <div className="pl-campo">
                    <label htmlFor="pago-valor">Valor *</label>
                    <input
                        type="text"
                        id="pago-valor"
                        name="valor"
                        inputMode="decimal"
                        placeholder="$ 0"
                        value={formulario.valor ? monedaEnEdicion(formulario.valor) : ''}
                        onChange={cambiarValor}
                        disabled={enviando}
                        aria-invalid={Boolean(errores.valor)}
                        aria-describedby={describir('valor', true)}
                    />
                    {/* La nota describe el campo (aria-describedby); el botón va aparte para no leerse con ella. */}
                    <div className="ct-pago-saldo">
                        <small id="pago-valor-nota" className="ct-secop-nota">
                            {textoSaldo ?? 'Elige a qué se paga para ver cuánto queda.'}
                        </small>
                        {saldo !== null && saldo > 0 && (
                            <button type="button" className="ct-informe-ver-mas" onClick={pagarSaldo} disabled={enviando}>Pagar todo</button>
                        )}
                    </div>
                    {error('valor')}
                </div>

                {campo('numero_comprobante', 'Comprobante u orden de pago (opcional)', <input type="text" maxLength={50} placeholder="Por ejemplo, OP-118" />)}
                {campo('observacion', 'Observación (opcional)', <textarea rows="3" maxLength={2000} />, { ancho: true })}

                <div className="pl-campo ct-cierre-ancho">
                    <label htmlFor="pago-archivo">
                        {conArchivoActual && !formulario.quitar_archivo ? 'Reemplazar el comprobante (opcional)' : 'Comprobante (opcional)'}
                    </label>
                    {conArchivoActual && (
                        <div className="ct-informe-archivo-actual">
                            {formulario.quitar_archivo ? (
                                <span>Se quitará <strong>{pago.nombre_archivo || 'el archivo'}</strong> al guardar.</span>
                            ) : (
                                <span>
                                    Archivo actual:{' '}
                                    <a href={urlArchivo(pago.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                        {pago.nombre_archivo || 'ver archivo'}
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
                        id="pago-archivo"
                        name="archivo"
                        accept={ACEPTA_ARCHIVO}
                        onChange={elegirArchivo}
                        disabled={enviando}
                        aria-invalid={Boolean(errores.archivo)}
                        aria-describedby={describir('archivo', true)}
                    />
                    {formulario.archivo && (
                        <div className="ct-informe-archivo-actual">
                            <span>{conArchivoActual ? 'Reemplaza al actual: ' : 'Se subirá: '}<strong>{formulario.archivo.name}</strong></span>
                            <button type="button" className="gp-boton" onClick={descartarArchivo} disabled={enviando}>No subirlo</button>
                        </div>
                    )}
                    <small id="pago-archivo-nota" className="ct-secop-nota">{notaArchivo}</small>
                    {error('archivo')}
                </div>

                <div className="pl-formulario-acciones ct-cierre-ancho">
                    <button type="button" className="gp-boton" onClick={cerrar} disabled={enviando}>Cancelar</button>
                    <button type="submit" className="gp-boton gp-boton-primario" disabled={enviando}>
                        {enviando ? 'Guardando…' : (pago ? 'Guardar cambios' : 'Registrar pago')}
                    </button>
                </div>
            </form>
        </DialogoSecop>
    );
};

/**
 * Los totales y la sección «Pagos» de la pestaña Avance financiero de un contrato guardado: lo
 * facturado, lo pagado, el saldo, el % pagado del valor vigente y el anticipo; la lista de pagos y,
 * con `puedeEditar`, registrar (salvo un contrato anulado), editar y eliminar. Quien la pinta tiene
 * los pagos (usePagosContrato).
 *
 * - `actas`: las actas del contrato (para "A qué se paga").
 * - `pagos`, `resumen`, `error`, `onRecargar()`: la lista, el resumen, el error de su carga y volver a pedirlos.
 * - `onResumen(resumen)`: tras registrar, editar o eliminar, el resumen que trae la respuesta
 *   (quien la pinta actualiza lo pagado del contrato y de las actas, y recarga las listas).
 */
const PagosContrato = ({ contrato, actas, pagos, resumen, error, puedeEditar, onRecargar, onResumen }) => {
    // El diálogo abierto: null, { pago: null } (registrar) o { pago } (editar).
    const [dialogo, setDialogo] = useState(null);
    const [eliminando, setEliminando] = useState(null);
    const eliminandoRef = useRef(false);
    const anulado = contrato?.estado === 'anulado';
    const totales = totalesPago(resumen);

    const trasCambio = async (nuevoResumen, titulo) => {
        onResumen(nuevoResumen ?? null);
        const recargada = await onRecargar();
        await Swal.fire(recargada
            ? { icon: 'success', title: titulo }
            : { icon: 'warning', titleText: titulo, text: 'No se pudo actualizar la lista de pagos: cierra el contrato y vuelve a abrirlo para ver lo último.' });
    };

    const alGuardar = async (data) => {
        const editado = Boolean(dialogo?.pago);
        setDialogo(null);
        await trasCambio(data?.resumen, editado ? 'Pago actualizado' : 'Pago registrado');
    };

    // Otra persona cambió (409) o eliminó (404) el pago: se recarga la lista y se avisa.
    const alDesactualizado = async (e) => {
        setDialogo(null);
        await Promise.all([
            onRecargar(),
            Swal.fire({ icon: 'warning', titleText: 'No se guardó el pago', text: mensajeApi(e) }),
        ]);
    };

    const eliminar = async (pago) => {
        if (eliminandoRef.current) return;
        eliminandoRef.current = true;
        setEliminando(pago.id);
        try {
            await confirmarYEliminar(pago);
        } finally {
            eliminandoRef.current = false;
            setEliminando(null);
        }
    };

    const confirmarYEliminar = async (pago) => {
        const respuesta = await Swal.fire({
            icon: 'warning',
            title: '¿Eliminar el pago?',
            text: `Se eliminará el pago de ${textoPesos(pago.valor)} (${textoConcepto(pago)}) del ${textoFecha(pago.fecha_pago)}${pago.nombre_archivo ? ' y su archivo' : ''}. Queda en el historial del contrato.`,
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
        });
        if (!respuesta.isConfirmed) return;
        let data;
        try {
            ({ data } = await axios.delete(`/pagos-contrato/${pago.id}`));
        } catch (e) {
            await Swal.fire({ icon: 'error', titleText: 'No se eliminó el pago', text: mensajeApi(e) });
            onRecargar();
            return;
        }
        await trasCambio(data?.resumen, 'Pago eliminado');
    };

    return (
        <div className="anexos-list ct-pagos">
            {totales.length > 0 && (
                <dl className="ct-pagos-totales" aria-label="Totales de pagos">
                    {totales.map(([etiqueta, valor]) => (
                        <div key={etiqueta} className="ct-pagos-total">
                            <dt>{etiqueta}</dt>
                            <dd>{valor}</dd>
                        </div>
                    ))}
                </dl>
            )}

            <div className="ct-pagos-cabecera">
                <h4>Pagos{pagos ? ` (${pagos.length})` : ''}</h4>
                {puedeEditar && (anulado ? (
                    <small className="ct-cierre-nota">El contrato está anulado: no recibe pagos nuevos.</small>
                ) : (
                    <button type="button" className="gp-boton gp-boton-primario" onClick={() => setDialogo({ pago: null })} disabled={!resumen}>
                        <FontAwesomeIcon icon={faPlus} /> Registrar pago
                    </button>
                ))}
            </div>
            <p className="contrato-nota">Lo pagado es una medida aparte: no cambia el avance financiero, que se mide con lo facturado en las actas.</p>

            {error && (
                <p className="pl-error" role="alert">
                    No se pudieron traer los pagos: {error}{' '}
                    <button type="button" className="gp-boton" onClick={() => onRecargar()}>Reintentar</button>
                </p>
            )}
            {pagos === null && !error && <p className="gp-vacio">Cargando pagos…</p>}
            {pagos !== null && pagos.length === 0 && <p className="gp-vacio">Este contrato aún no tiene pagos registrados.</p>}
            {pagos !== null && pagos.length > 0 && (
                <div className="table-content ct-informes ct-pagos-lista">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>A qué se paga</th>
                                <th>Valor</th>
                                <th>Comprobante</th>
                                <th>Observación</th>
                                <th>Archivo</th>
                                {puedeEditar && <th>Acciones</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {pagos.map((pago) => (
                                <tr key={pago.id}>
                                    <td data-etiqueta="Fecha">{textoFecha(pago.fecha_pago)}</td>
                                    <td data-etiqueta="A qué se paga">{textoConcepto(pago)}</td>
                                    <td data-etiqueta="Valor" className="numero">{textoPesos(pago.valor)}</td>
                                    <td data-etiqueta="Comprobante" className={pago.numero_comprobante ? undefined : 'ct-sin-dato'}>{pago.numero_comprobante || 'Sin número'}</td>
                                    <td data-etiqueta="Observación">
                                        {pago.observacion ? <span className="ct-informe-resumen">{pago.observacion}</span> : <span className="ct-sin-dato">—</span>}
                                    </td>
                                    <td data-etiqueta="Archivo">
                                        {pago.ruta_archivo ? (
                                            <a href={urlArchivo(pago.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                                {pago.nombre_archivo || 'Ver archivo'}
                                            </a>
                                        ) : <span className="ct-sin-dato">Sin archivo</span>}
                                    </td>
                                    {puedeEditar && (
                                        <td data-etiqueta="Acciones">
                                            <div className="anexo-actions">
                                                <button
                                                    type="button"
                                                    className="btn-view-anexo"
                                                    onClick={() => setDialogo({ pago })}
                                                    disabled={eliminando !== null || !resumen}
                                                    title="Editar pago"
                                                    aria-label="Editar pago"
                                                >
                                                    <FontAwesomeIcon icon={faEdit} />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn-delete-anexo"
                                                    onClick={() => eliminar(pago)}
                                                    disabled={eliminando !== null}
                                                    aria-busy={eliminando === pago.id || undefined}
                                                    title="Eliminar pago"
                                                    aria-label="Eliminar pago"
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
                <DialogoPago
                    contrato={contrato}
                    pago={dialogo.pago}
                    actas={actas}
                    resumen={resumen}
                    onGuardado={alGuardar}
                    onDesactualizado={alDesactualizado}
                    onCerrar={() => setDialogo(null)}
                />
            )}
        </div>
    );
};

export default PagosContrato;
```

Crear `resources/js/utils/pagosContrato.js`:

```js
// Lógica de presentación de los pagos reales de un contrato (fase 8A): el dinero en centavos, el
// formulario del diálogo, lo que se envía a POST /contratos/{id}/pagos y /pagos-contrato/{id}, los
// errores locales (los mismos mensajes que PagoContratoController y PagosContrato), las opciones de
// "A qué se paga", el saldo disponible y los textos de la pestaña Avance financiero.
// Lo pagado es una medida aparte (R13): no cambia el avance financiero del contrato.
// Funciones puras, probadas en pagosContrato.test.js.

import { textoFecha } from './contratacion';
import { erroresCierre } from './contratos';
import { formatoMoneda, limpiarMoneda } from './moneda';

/** Los conceptos de PagoContrato::CONCEPTOS (el test lo comprueba). */
export const ACTA = 'acta';
export const ANTICIPO = 'anticipo';

/**
 * Los campos del diálogo, en su orden (para el foco del primer error). `destino` es "A qué se
 * paga": 'acta:{id}' o 'anticipo'; se envía como `concepto` y `acta_id`.
 */
export const CAMPOS_PAGO = ['destino', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion', 'archivo'];

const MAXIMO_COMPROBANTE = 50;
const MAXIMO_OBSERVACION = 2000;
// decimal(15,2): hasta 9.999.999.999.999,99.
const MAXIMO_CENTAVOS = 999999999999999;
// Como los informes de supervisión (7C): estas extensiones y hasta 10 MB.
export const EXTENSIONES_ARCHIVO = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];
export const ACEPTA_ARCHIVO = EXTENSIONES_ARCHIVO.map((e) => `.${e}`).join(',');
const MAXIMO_BYTES = 10 * 1024 * 1024;

/** Los mensajes de PagoContratoController y PagosContrato (el test los compara). */
export const MENSAJES_PAGO = {
    sinConcepto: 'Elige qué se paga: un acta o el anticipo.',
    sinActa: 'Elige el acta que se paga.',
    sinFecha: 'Escribe la fecha de pago.',
    fechaFutura: 'La fecha de pago no puede ser posterior a hoy.',
    antesDelActa: 'La fecha de pago no puede ser anterior a la del acta.',
    sinValor: 'Escribe el valor del pago.',
    valorNoNumero: 'Escribe el valor del pago como un número.',
    valorCero: 'El valor del pago debe ser mayor que cero.',
    valorDecimales: 'El valor del pago admite hasta dos decimales.',
    valorGrande: 'El valor del pago es demasiado grande.',
    // Con lo que queda por pagar, en el formato de pesosComoServidor.
    excede: 'El pago supera lo que queda por pagar: %s.',
    comprobanteLargo: `El número del comprobante admite hasta ${MAXIMO_COMPROBANTE} caracteres.`,
    observacionLarga: `La observación admite hasta ${MAXIMO_OBSERVACION} caracteres.`,
    archivoTipo: 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
    archivoGrande: 'El archivo admite hasta 10 MB.',
};

const vacio = (valor) => valor === null || valor === undefined || String(valor).trim() === '';
const texto = (valor) => (valor === null || valor === undefined ? '' : String(valor));
const recortado = (valor) => texto(valor).trim();
const comoFecha = (valor) => (vacio(valor) ? '' : String(valor).slice(0, 10));

// ---------- Dinero en centavos ----------

// Un monto escrito: dígitos con un punto o una coma decimal opcional (el de la API trae punto; el
// del formulario, coma). `decimales`: cuántos trae.
const analizar = (valor) => {
    if (typeof valor === 'number') {
        return Number.isFinite(valor) ? analizar(valor.toFixed(2)) : null;
    }
    const partes = /^(-?)(\d+)(?:[.,](\d*))?$/.exec(recortado(valor));
    if (!partes) return null;
    return { signo: partes[1] === '-' ? -1 : 1, enteros: partes[2], decimales: partes[3] ?? '' };
};

/**
 * Un monto en centavos (entero, sin coma flotante): "600000000.00" (API), "1487342187,33"
 * (formulario) o un número. null si está vacío, no es un número o trae más de dos decimales.
 * Los montos de decimal(15,2) caben de sobra en un entero exacto de JavaScript.
 */
export const centavos = (valor) => {
    const monto = analizar(valor);
    if (!monto || monto.decimales.length > 2) return null;
    return monto.signo * (Number(monto.enteros) * 100 + Number(monto.decimales.padEnd(2, '0')));
};

const partesDe = (centavosMonto) => {
    const absoluto = Math.abs(centavosMonto);
    return {
        signo: centavosMonto < 0 ? '-' : '',
        enteros: String(Math.floor(absoluto / 100)),
        decimales: String(absoluto % 100).padStart(2, '0'),
    };
};

/** Centavos como texto con 2 decimales, el que espera la API: 60000000050 → "600000000.50". */
export const textoCentavos = (centavosMonto) => {
    const { signo, enteros, decimales } = partesDe(centavosMonto);
    return `${signo}${enteros}.${decimales}`;
};

/** El formato de los mensajes del servidor (PagosContrato::pesos): "$400.000.000,00". */
export const pesosComoServidor = (centavosMonto) => {
    const { signo, enteros, decimales } = partesDe(centavosMonto);
    return `${signo}$${enteros.replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${decimales}`;
};

/** Un monto de la API para mostrar ("$ 1.234,56", con formatoMoneda); sin monto, una raya. */
export const textoPesos = (valor) => {
    const c = centavos(valor);
    return c === null ? '—' : formatoMoneda(Number(textoCentavos(c)));
};

// ---------- El formulario ----------

/** "A qué se paga" de un pago de la API: 'acta:{id}', 'anticipo' o ''. */
export const destinoDePago = (pago) => {
    if (!pago) return '';
    if (pago.concepto === ANTICIPO) return ANTICIPO;
    return vacio(pago.acta_id) ? '' : `${ACTA}:${pago.acta_id}`;
};

const actaDeDestino = (destino) => {
    const partes = /^acta:(\d+)$/.exec(String(destino ?? ''));
    return partes ? Number(partes[1]) : null;
};

/** Centavos como se escriben en el campo de moneda: 60000000000 → "600000000"; 133 → "1,33". */
export const centavosEnFormulario = (centavosMonto) => {
    const { signo, enteros, decimales } = partesDe(centavosMonto);
    return decimales === '00' ? `${signo}${enteros}` : `${signo}${enteros},${decimales}`;
};

/**
 * Lo escrito en el campo del valor, limpio como lo guarda el formulario (cifras y coma decimal,
 * máximo 2 decimales): como limpiarMoneda (los puntos separan miles), salvo un valor pegado o
 * escrito sin formato con un solo punto seguido de 1 o 2 cifras al final y sin coma
 * ("2500000.50", "1.5"): ese punto es la coma decimal. Lo que pinta el campo (monedaEnEdicion)
 * empieza con "$" y sus puntos son de miles aunque se borre una cifra ("$ 1.23" son 123).
 */
export const limpiarValorPago = (valor) => {
    const escrito = String(valor ?? '').trim();
    if (!escrito.startsWith('$')) {
        const partes = /^([^.,]*)\.(\d{1,2})$/.exec(escrito);
        if (partes) return `${partes[1].replace(/\D/g, '') || '0'},${partes[2]}`;
    }
    return limpiarMoneda(escrito);
};

// El valor de la API como se escribe en el campo de moneda.
const valorEnFormulario = (valor) => {
    const c = centavos(valor);
    return c === null ? '' : centavosEnFormulario(c);
};

/**
 * El formulario de un pago nuevo: la fecha empieza en `hoy` (año-mes-día en la zona de
 * contratación). `valor` es lo escrito en el campo de moneda, limpio (dígitos y coma decimal).
 */
export const pagoVacio = (hoy) => ({
    destino: '',
    fecha_pago: comoFecha(hoy),
    valor: '',
    numero_comprobante: '',
    observacion: '',
    archivo: null,
    quitar_archivo: false,
});

/** El formulario del diálogo: el de un pago de la API para editarlo, o uno vacío sin `pago`. */
export const formularioPago = (pago, hoy) => {
    if (!pago) return pagoVacio(hoy);
    return {
        destino: destinoDePago(pago),
        fecha_pago: comoFecha(pago.fecha_pago),
        valor: valorEnFormulario(pago.valor),
        numero_comprobante: texto(pago.numero_comprobante),
        observacion: texto(pago.observacion),
        archivo: null,
        quitar_archivo: false,
    };
};

/**
 * Los campos que se envían, como objeto: `concepto` y, si es un acta, `acta_id`; la fecha; el valor
 * con 2 decimales y punto; el comprobante y la observación recortados; el archivo si se eligió.
 * Al editar, además `quitar_archivo` ('1' solo si se quita sin elegir otro) y `actualizado` (el
 * updated_at del pago).
 */
export const camposParaEnviar = (formulario, pago = null) => {
    const acta = actaDeDestino(formulario?.destino);
    const valor = centavos(formulario?.valor);
    const campos = {
        concepto: formulario?.destino === ANTICIPO ? ANTICIPO : ACTA,
        ...(acta !== null && formulario?.destino !== ANTICIPO ? { acta_id: String(acta) } : {}),
        fecha_pago: comoFecha(formulario?.fecha_pago),
        valor: valor === null ? recortado(formulario?.valor) : textoCentavos(valor),
        numero_comprobante: recortado(formulario?.numero_comprobante),
        observacion: recortado(formulario?.observacion),
    };
    if (formulario?.archivo) campos.archivo = formulario.archivo;
    if (pago) {
        campos.quitar_archivo = formulario?.quitar_archivo && !formulario?.archivo ? '1' : '0';
        campos.actualizado = pago.updated_at ?? '';
    }
    return campos;
};

/** El FormData (multipart) de camposParaEnviar, para POST /contratos/{id}/pagos o /pagos-contrato/{id}. */
export const datosPago = (formulario, pago = null) => {
    const datos = new FormData();
    Object.entries(camposParaEnviar(formulario, pago)).forEach(([campo, valor]) => datos.append(campo, valor));
    return datos;
};

// ---------- A qué se paga y el saldo ----------

/** Un acta como se nombra: "Acta parcial 1 (15/10/2026)"; sin descripción, "Acta sin descripción (…)". */
export const textoActa = (acta) => {
    const nombre = recortado(acta?.descripcion) || 'Acta sin descripción';
    return vacio(acta?.fecha_acta) ? nombre : `${nombre} (${textoFecha(acta.fecha_acta)})`;
};

/** El concepto de un pago en la lista: "Acta: Acta parcial 1 (15/10/2026)" o "Anticipo". */
export const textoConcepto = (pago) => {
    if (pago?.concepto === ANTICIPO) return 'Anticipo';
    return pago?.acta ? `Acta: ${textoActa(pago.acta)}` : 'Acta';
};

// Lo que queda del anticipo en centavos (pactado − pagado); null sin anticipo pactado.
const saldoAnticipo = (resumen) => {
    const pactado = centavos(resumen?.anticipo_pactado);
    if (pactado === null) return null;
    return pactado - (centavos(resumen?.pagado_anticipo) ?? 0);
};

const saldoActa = (resumen, id) => {
    const fila = resumen?.por_acta?.[id];
    return fila ? centavos(fila.saldo) : null;
};

/**
 * Lo que se puede pagar al `destino` elegido, en centavos (nunca negativo): el saldo del acta o
 * del anticipo según `resumen`; al editar `pago`, más su propio valor si es del mismo destino
 * (el servidor descuenta los demás pagos, no el propio). null si no hay destino o no se conoce.
 */
export const saldoDisponible = (destino, resumen, pago = null) => {
    if (!resumen) return null;
    const propio = pago && destinoDePago(pago) === destino ? (centavos(pago.valor) ?? 0) : 0;
    let saldo = null;
    if (destino === ANTICIPO) saldo = saldoAnticipo(resumen);
    else {
        const acta = actaDeDestino(destino);
        if (acta !== null) saldo = saldoActa(resumen, acta);
    }
    return saldo === null ? null : Math.max(0, saldo + propio);
};

/** La línea del diálogo: "Queda por pagar: $ 400.000.000,00"; null sin saldo conocido. */
export const textoSaldoDisponible = (centavosSaldo) => (
    centavosSaldo === null || centavosSaldo === undefined ? null : `Queda por pagar: ${formatoMoneda(Number(textoCentavos(centavosSaldo)))}`
);

/**
 * Las opciones de "A qué se paga": las actas con saldo por pagar (y, al editar, la del pago aunque
 * ya no tenga) y "Anticipo" si el contrato lo tiene pactado y queda por pagar (o se edita un pago
 * del anticipo). `actas` son las del contrato (con descripción y fecha); `resumen`, el de la API.
 */
export const opcionesDestino = (actas, resumen, pago = null) => {
    if (!resumen) return [];
    const propio = destinoDePago(pago);
    const opciones = (Array.isArray(actas) ? actas : [])
        .filter((acta) => {
            const valor = `${ACTA}:${acta.id}`;
            return valor === propio || (saldoActa(resumen, acta.id) ?? 0) > 0;
        })
        .map((acta) => ({ valor: `${ACTA}:${acta.id}`, etiqueta: textoActa(acta) }));
    // Un acta del pago que no está en la lista (no debería pasar): se ofrece con los datos del pago.
    if (propio.startsWith(`${ACTA}:`) && !opciones.some((o) => o.valor === propio)) {
        opciones.push({ valor: propio, etiqueta: pago.acta ? textoActa(pago.acta) : 'Acta del pago' });
    }
    const anticipo = saldoAnticipo(resumen);
    if (propio === ANTICIPO || (anticipo !== null && anticipo > 0)) opciones.push({ valor: ANTICIPO, etiqueta: 'Anticipo' });
    return opciones;
};

const conAnticipo = (valor) => Boolean(valor) && valor !== '0' && valor !== 'false';

/**
 * La nota del diálogo cuando el contrato tiene anticipo pero no su porcentaje (no hay anticipo
 * pactado y el servidor rechazaría su pago); null si no aplica.
 */
export const notaAnticipo = (contrato, resumen) => {
    if (!contrato || !conAnticipo(contrato.anticipo)) return null;
    if (resumen && resumen.anticipo_pactado !== null && resumen.anticipo_pactado !== undefined) return null;
    return vacio(contrato.porcentaje_anticipo) ? 'Anticipo: escribe primero el porcentaje del anticipo del contrato.' : null;
};

// ---------- Errores ----------

const extension = (nombre) => {
    const partes = String(nombre ?? '').toLowerCase().split('.');
    return partes.length > 1 ? partes.pop() : '';
};

const sinNulos = (errores) => Object.fromEntries(Object.entries(errores).filter(([, mensaje]) => mensaje));

const errorValor = (formulario, contexto) => {
    if (vacio(formulario?.valor)) return MENSAJES_PAGO.sinValor;
    const monto = analizar(formulario.valor);
    if (!monto) return MENSAJES_PAGO.valorNoNumero;
    if (monto.decimales.length > 2) return MENSAJES_PAGO.valorDecimales;
    const valor = centavos(formulario.valor);
    if (valor <= 0) return MENSAJES_PAGO.valorCero;
    if (valor > MAXIMO_CENTAVOS) return MENSAJES_PAGO.valorGrande;
    // Como el servidor: al editar, el tope se comprueba solo si cambia el valor o el destino.
    const pago = contexto?.pago ?? null;
    if (pago && centavos(pago.valor) === valor && destinoDePago(pago) === formulario.destino) return null;
    const saldo = saldoDisponible(formulario.destino, contexto?.resumen, pago);
    if (saldo !== null && valor > saldo) return MENSAJES_PAGO.excede.replace('%s', pesosComoServidor(saldo));
    return null;
};

/**
 * Errores del diálogo por campo, con los mensajes del servidor; {} si se puede enviar. `hoy` es el
 * día (año-mes-día) en la zona de contratación; `contexto` = { actas, resumen, pago } (`pago`, el
 * que se edita, o null). El valor se compara en centavos con el saldo disponible del destino.
 */
export const erroresPago = (formulario, hoy, contexto = {}) => {
    const destino = formulario?.destino ?? '';
    const idActa = actaDeDestino(destino);
    const acta = idActa === null ? null : (contexto?.actas ?? []).find((a) => Number(a.id) === idActa) ?? contexto?.pago?.acta ?? null;
    const fecha = comoFecha(formulario?.fecha_pago);
    let errorFecha = null;
    if (!fecha) errorFecha = MENSAJES_PAGO.sinFecha;
    else if (fecha > hoy) errorFecha = MENSAJES_PAGO.fechaFutura;
    else if (acta && !vacio(acta.fecha_acta) && fecha < comoFecha(acta.fecha_acta)) errorFecha = MENSAJES_PAGO.antesDelActa;
    const archivo = formulario?.archivo;
    let errorArchivo = null;
    if (archivo) {
        if (!EXTENSIONES_ARCHIVO.includes(extension(archivo.name))) errorArchivo = MENSAJES_PAGO.archivoTipo;
        else if (Number(archivo.size) > MAXIMO_BYTES) errorArchivo = MENSAJES_PAGO.archivoGrande;
    }
    return sinNulos({
        destino: destino === ANTICIPO || idActa !== null ? null : MENSAJES_PAGO.sinConcepto,
        fecha_pago: errorFecha,
        valor: errorValor(formulario, contexto),
        numero_comprobante: recortado(formulario?.numero_comprobante).length > MAXIMO_COMPROBANTE ? MENSAJES_PAGO.comprobanteLargo : null,
        observacion: recortado(formulario?.observacion).length > MAXIMO_OBSERVACION ? MENSAJES_PAGO.observacionLarga : null,
        archivo: errorArchivo,
    });
};

/**
 * Los errores de un 422 del servidor para el diálogo: { campos, general }. `concepto` y `acta_id`
 * van a `destino` ("A qué se paga"); un `mensaje` (p. ej. "El contrato está anulado.") es general.
 * null si no es un 422.
 */
export const erroresServidorPago = (error) => {
    const resultado = erroresCierre(error, ['concepto', 'acta_id', ...CAMPOS_PAGO]);
    if (!resultado) return null;
    const { concepto, acta_id: acta, ...campos } = resultado.campos;
    const destino = concepto ?? acta;
    return { campos: destino ? { destino, ...campos } : campos, general: resultado.general };
};

/**
 * Editar o eliminar un pago que otra persona eliminó entretanto responde 404 ("El pago no existe."):
 * el diálogo lo trata como el 409, se cierra, avisa y recarga la lista.
 */
export const esPagoInexistente = (error) => error?.response?.status === 404;

// ---------- Totales y porcentajes ----------

const PORCENTAJE = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 2 });

/** El % pagado de la API (número con hasta 2 decimales o null): "62%", "33,33%" o una raya. */
export const textoPorcentajePagado = (porcentaje) => {
    if (porcentaje === null || porcentaje === undefined || porcentaje === '') return '—';
    const numero = Number(porcentaje);
    return Number.isFinite(numero) ? `${PORCENTAJE.format(numero)}%` : '—';
};

/**
 * El bloque de totales de la pestaña, como pares [etiqueta, texto]: facturado, pagado, saldo por
 * pagar, % pagado del valor vigente y, si hay anticipo pactado, el anticipo pactado y el pagado.
 */
export const totalesPago = (resumen) => {
    if (!resumen) return [];
    const totales = [
        ['Facturado', textoPesos(resumen.facturado)],
        ['Pagado', textoPesos(resumen.pagado)],
        ['Saldo por pagar', textoPesos(resumen.saldo_por_pagar)],
        ['% pagado del valor vigente', textoPorcentajePagado(resumen.porcentaje_pagado)],
    ];
    if (resumen.anticipo_pactado !== null && resumen.anticipo_pactado !== undefined) {
        totales.push(['Anticipo pactado', textoPesos(resumen.anticipo_pactado)], ['Anticipo pagado', textoPesos(resumen.pagado_anticipo)]);
    }
    return totales;
};

/**
 * La columna "Pagado" de la tabla de actas: "$ 600.000.000,00 de $ 1.000.000.000,00" (lo pagado
 * de lo que el acta tiene por pagar, según el resumen); sin resumen del acta, lo pagado que trae
 * el acta, o una raya.
 */
export const textoPagadoActa = (acta, resumen) => {
    const fila = resumen?.por_acta?.[acta?.id];
    if (fila) return `${textoPesos(fila.pagado)} de ${textoPesos(fila.tope)}`;
    return vacio(acta?.pagado) ? '—' : textoPesos(acta.pagado);
};

// ---------- Tras un cambio ----------

/** El contrato abierto tras registrar, editar o eliminar un pago: toma `pagado` y `porcentaje_pagado` del resumen (la versión no cambia). */
export const contratoTrasPago = (abierto, resumen) => (
    resumen ? { ...abierto, pagado: resumen.pagado, porcentaje_pagado: resumen.porcentaje_pagado ?? null } : abierto
);

/** Las actas mostradas tras un cambio: cada una toma su `pagado` del resumen (las demás no cambian). */
export const actasTrasPago = (actas, resumen) => {
    if (!resumen?.por_acta) return actas;
    return actas.map((acta) => {
        const fila = resumen.por_acta[acta.id];
        return fila && fila.pagado !== acta.pagado ? { ...acta, pagado: fila.pagado } : acta;
    });
};
```

En `resources/css/Contratacion.css`, reemplazar (1 de 1):

```css
    .ct-informes td[data-etiqueta="Periodo"], .ct-informes td[data-etiqueta="Presentado"] { white-space: normal; }
    .ct-informe-resumen { max-width: none; text-align: right; }
}
```

por:

```css
    .ct-informes td[data-etiqueta="Periodo"], .ct-informes td[data-etiqueta="Presentado"] { white-space: normal; }
    .ct-informe-resumen { max-width: none; text-align: right; }
}

/* ---------- Pagos del contrato (fase 8A) ---------- */

.ct-pagos { margin-top: 1.25rem; }
/* Los totales: tarjetas pequeñas que se acomodan al ancho. */
.ct-pagos-totales { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .6rem; margin: 0 0 1rem; }
.ct-pagos-total { padding: .55rem .75rem; background: var(--gp-superficie-2); border: 1px solid var(--gp-linea); border-radius: 6px; }
.ct-pagos-total dt { font-size: .76rem; color: var(--gp-texto-3); }
.ct-pagos-total dd { margin: .1rem 0 0; font-family: var(--gp-fuente-datos); font-weight: 600; color: var(--gp-texto); overflow-wrap: anywhere; }
.ct-pagos-cabecera { display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between; }
.ct-pagos-cabecera h4 { margin: 0; }
.ct-pagos-lista td[data-etiqueta="Fecha"], .ct-pagos-lista td[data-etiqueta="Valor"] { white-space: nowrap; }
/* Lo que queda por pagar, bajo el valor del diálogo, con "Pagar todo". */
.ct-pago-saldo { display: flex; flex-wrap: wrap; gap: .2rem .5rem; align-items: baseline; }
/* Texto solo para lectores de pantalla: el significado de "% pagado" y del "Pagado" de las actas. */
.sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
.ct-pagado-acta, .ct-porcentaje-pagado { white-space: nowrap; }

@media (max-width: 720px) {
    .ct-pagos-cabecera .gp-boton { flex: 1 1 auto; justify-content: center; }
    .ct-pagos-lista td[data-etiqueta="Fecha"], .ct-pagos-lista td[data-etiqueta="Valor"] { white-space: normal; }
    .ct-pagado-acta { white-space: normal; }
}
```

En `resources/css/Tablero.css`, reemplazar (1 de 1):

```css
.planeado .tb-cadena-pista span { background: var(--gp-texto-3); }
.contratado .tb-cadena-pista span { background: var(--gp-azul); }
.ejecutado .tb-cadena-pista span { background: var(--gp-verde); }
.tb-aviso-linea { padding: .5rem .75rem; font-size: .84rem; color: var(--gp-ambar); background: var(--gp-ambar-suave); border-left: 3px solid var(--gp-ambar); }

/* ---------- Ventana de proyecto ---------- */
```

por:

```css
.planeado .tb-cadena-pista span { background: var(--gp-texto-3); }
.contratado .tb-cadena-pista span { background: var(--gp-azul); }
.ejecutado .tb-cadena-pista span { background: var(--gp-verde); }
.pagado .tb-cadena-pista span { background: var(--gp-azul-texto); }
.tb-aviso-linea { padding: .5rem .75rem; font-size: .84rem; color: var(--gp-ambar); background: var(--gp-ambar-suave); border-left: 3px solid var(--gp-ambar); }

/* ---------- Ventana de proyecto ---------- */
```

En `resources/js/components/Estadisticas.jsx`, reemplazar (1 de 2):

```jsx
    });

    const cadena = calcularCadenaPresupuestal(proyectosFiltrados);
    // La barra más larga define la escala visual; las otras dos se leen en proporción.
    const maxCadena = Math.max(cadena.planeado, cadena.contratado, cadena.ejecutado);
    const anchoBarra = (valor) => (maxCadena > 0 ? `${(valor / maxCadena) * 100}%` : '0%');
    const hayFiltroActivo = Boolean(filtro.municipio || filtro.fase || filtro.estado || filtro.fechaDesde || filtro.fechaHasta);
```

por:

```jsx
    });

    const cadena = calcularCadenaPresupuestal(proyectosFiltrados);
    // La barra más larga define la escala visual; las otras se leen en proporción.
    const maxCadena = Math.max(cadena.planeado, cadena.contratado, cadena.ejecutado, cadena.pagado);
    const anchoBarra = (valor) => (maxCadena > 0 ? `${(valor / maxCadena) * 100}%` : '0%');
    const hayFiltroActivo = Boolean(filtro.municipio || filtro.fase || filtro.estado || filtro.fechaDesde || filtro.fechaHasta);
```

En `resources/js/components/Estadisticas.jsx`, reemplazar (2 de 2):

```jsx
                            ancho={anchoBarra(cadena.ejecutado)}
                            clase="ejecutado"
                        />
                        {cadena.excedente > 0 && (
                            <p className="tb-aviso-linea">
                                Lo contratado supera lo planeado en <strong>{formatearMillones(cadena.excedente)}</strong>.
```

por:

```jsx
                            ancho={anchoBarra(cadena.ejecutado)}
                            clase="ejecutado"
                        />
                        {/* Fase 8A: los pagos reales, una medida aparte de lo facturado (R13): no es una
                            parte del eslabón Ejecutado (el anticipo se paga antes de facturar), así que su
                            porcentaje es sobre lo contratado y su barra usa la misma escala que las demás. */}
                        <BarraCadena
                            titulo="Pagado"
                            valor={cadena.pagado}
                            detalle={cadena.pctPagado !== null ? `(${cadena.pctPagado}% de lo contratado)` : null}
                            ancho={anchoBarra(cadena.pagado)}
                            clase="pagado"
                        />
                        {cadena.excedente > 0 && (
                            <p className="tb-aviso-linea">
                                Lo contratado supera lo planeado en <strong>{formatearMillones(cadena.excedente)}</strong>.
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (1 de 4):

```jsx
import { estadoDesdeFicha, estadoNuevoContratoDeProyecto, filaContrato, puedeEditarContratos, rutaContrato } from '../utils/contratosModulo';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../utils/informesSupervision';
import { RUTA_CONTRATOS } from '../utils/navegacion';
import ChipsAvisosProceso from './ChipsAvisosProceso';
import ProcesosProyecto from './ProcesosProyecto';
```

por:

```jsx
import { estadoDesdeFicha, estadoNuevoContratoDeProyecto, filaContrato, puedeEditarContratos, rutaContrato } from '../utils/contratosModulo';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../utils/informesSupervision';
import { textoPorcentajePagado } from '../utils/pagosContrato';
import { RUTA_CONTRATOS } from '../utils/navegacion';
import ChipsAvisosProceso from './ChipsAvisosProceso';
import ProcesosProyecto from './ProcesosProyecto';
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (2 de 4):

```jsx
    // Como en la lista del módulo Contratos: con el aviso de datos de cierre que faltan, el de
    // suspensión y el de días sin informe de supervisión.
    const filas = contratos.map((c) => ({
        ...filaContrato(c), avisoCierre: textoAvisoCierre(c.aviso_cierre),
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        avisoInforme: textoAvisoInforme(c.aviso_informe), detalleInforme: textoFranjaInforme(c.aviso_informe) ?? undefined,
    }));
```

por:

```jsx
    // Como en la lista del módulo Contratos: con el aviso de datos de cierre que faltan, el de
    // suspensión y el de días sin informe de supervisión.
    const filas = contratos.map((c) => ({
        ...filaContrato(c), pagado: textoPorcentajePagado(c.porcentaje_pagado), avisoCierre: textoAvisoCierre(c.aviso_cierre),
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        avisoInforme: textoAvisoInforme(c.aviso_informe), detalleInforme: textoFranjaInforme(c.aviso_informe) ?? undefined,
    }));
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (3 de 4):

```jsx
                                <th>Valor vigente</th>
                                <th>Físico</th>
                                <th>Financiero</th>
                            </tr>
                        </thead>
                        <tbody>
```

por:

```jsx
                                <th>Valor vigente</th>
                                <th>Físico</th>
                                <th>Financiero</th>
                                <th title="Lo pagado sobre el valor vigente">% pagado<span className="sr-only"> (lo pagado sobre el valor vigente)</span></th>
                            </tr>
                        </thead>
                        <tbody>
```

En `resources/js/components/FichaProyecto.jsx`, reemplazar (4 de 4):

```jsx
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
                                    <td data-etiqueta="Financiero" className="numero">{f.avanceFinanciero}</td>
                                </tr>
                            ))}
                        </tbody>
```

por:

```jsx
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
                                    <td data-etiqueta="Financiero" className="numero">{f.avanceFinanciero}</td>
                                    <td data-etiqueta="% pagado" className="numero">{f.pagado}</td>
                                </tr>
                            ))}
                        </tbody>
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (1 de 9):

```jsx
    etiquetaTipoModificacion, formularioContrato, muestraBloqueCierre, notaProceso, notaSinEstadoCierre, opcionesEstadoContrato, opcionesProceso,
    opcionesTipoContrato, primerCampoConError, procesoDelContrato, procesoElegido, sumaPesos, validarContrato, valorVigente, vigentesDistintos,
} from '../../utils/contratos';
import { opcionesProyecto } from '../../utils/contratosModulo';
import { contratoTrasInforme } from '../../utils/informesSupervision';
import { formatoMoneda, limpiarMoneda, monedaEnEdicion, numeroDeMoneda } from '../../utils/moneda';
import { htmlErrores, mensajeApi } from '../../utils/plantillasChecklist';
import {
    TEXTO_REEMPLAZAR_CON_SECOP, aplicarDiferencias, avisosSecop, camposCambiados, desvincularSecop, diferenciasSecop, formularioTieneDatos, importarSecop,
    mensajeSecop, referenciaSecop, vincularSecop,
} from '../../utils/secop';
import { BloqueCierre, DialogoCierre } from './CierreContrato';
import { DialogoSuspension, FranjaSuspension } from './SuspensionContrato';
import InformesSupervision, { FranjaInforme, useInformesSupervision } from './InformesSupervision';
import { BuscarSecop, DiferenciasSecop } from './SecopContrato';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';

const MENSAJE_IMPORTADO_SECOP = 'Formulario lleno con los datos de SECOP II: revísalos y guarda el contrato.';
```

por:

```jsx
    etiquetaTipoModificacion, formularioContrato, muestraBloqueCierre, notaProceso, notaSinEstadoCierre, opcionesEstadoContrato, opcionesProceso,
    opcionesTipoContrato, primerCampoConError, procesoDelContrato, procesoElegido, sumaPesos, validarContrato, valorVigente, vigentesDistintos,
} from '../../utils/contratos';
import { opcionesProyecto } from '../../utils/contratosModulo';
import { contratoTrasInforme } from '../../utils/informesSupervision';
import { actasTrasPago, contratoTrasPago, textoPagadoActa } from '../../utils/pagosContrato';
import { formatoMoneda, limpiarMoneda, monedaEnEdicion, numeroDeMoneda } from '../../utils/moneda';
import { htmlErrores, mensajeApi } from '../../utils/plantillasChecklist';
import {
    TEXTO_REEMPLAZAR_CON_SECOP, aplicarDiferencias, avisosSecop, camposCambiados, desvincularSecop, diferenciasSecop, formularioTieneDatos, importarSecop,
    mensajeSecop, referenciaSecop, vincularSecop,
} from '../../utils/secop';
import { BloqueCierre, DialogoCierre } from './CierreContrato';
import { DialogoSuspension, FranjaSuspension } from './SuspensionContrato';
import InformesSupervision, { FranjaInforme, useInformesSupervision } from './InformesSupervision';
import PagosContrato, { usePagosContrato } from './PagosContrato';
import { BuscarSecop, DiferenciasSecop } from './SecopContrato';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';

const MENSAJE_IMPORTADO_SECOP = 'Formulario lleno con los datos de SECOP II: revísalos y guarda el contrato.';
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (2 de 9):

```jsx
 *   SECOP II) y "Actualizar desde SECOP II" (con ID). Lo que se copia de SECOP II se guarda con el contrato.
 * - `recargar(id)`: vuelve a traer los contratos tras un cambio en las pestañas; resuelve el contrato `id` recargado o null.
 * - `onCambio()` (opcional): tras terminar, liquidar, suspender o reiniciar el contrato (o eliminar
 *   una suspensión), para que quien lo pinta (y quien
 *   pinta a este) recargue lo suyo: el contrato tiene una versión nueva. También tras registrar,
 *   editar o eliminar un informe de supervisión: cambia su `aviso_informe` (no su versión).
 * - `onGuardado(contrato)`: tras guardar (con los avisos ya mostrados); quien lo pinta cierra el editor.
 * - `onCancelar()`: "Cancelar" o "Volver a la lista".
 * - `onOcupado(ocupado)` (opcional): true al empezar a guardar y false al terminar (tras `onGuardado`,
 *   si se guardó), para que quien lo pinta no lo cierre a medias.
 */
```

por:

```jsx
 *   SECOP II) y "Actualizar desde SECOP II" (con ID). Lo que se copia de SECOP II se guarda con el contrato.
 * - `recargar(id)`: vuelve a traer los contratos tras un cambio en las pestañas; resuelve el contrato `id` recargado o null.
 * - `onCambio()` (opcional): tras terminar, liquidar, suspender o reiniciar el contrato (o eliminar
 *   una suspensión), para que quien lo pinta (y quien
 *   pinta a este) recargue lo suyo: el contrato tiene una versión nueva. También tras registrar,
 *   editar o eliminar un informe de supervisión: cambia su `aviso_informe` (no su versión). Y
 *   tras registrar, editar o eliminar un pago (fase 8A): cambian su `pagado` y su `porcentaje_pagado`.
 * - `onGuardado(contrato)`: tras guardar (con los avisos ya mostrados); quien lo pinta cierra el editor.
 * - `onCancelar()`: "Cancelar" o "Volver a la lista".
 * - `onOcupado(ocupado)` (opcional): true al empezar a guardar y false al terminar (tras `onGuardado`,
 *   si se guardó), para que quien lo pinta no lo cierre a medias.
 */
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (3 de 9):

```jsx
    const [dialogoSuspension, setDialogoSuspension] = useState(null);
    const idNotaCierre = useId();
    // Informes de supervisión (fase 7C): su lista (GET /contratos/{id}/informes; null mientras
    // carga) da la cantidad de la pestaña. No cuentan como cambios sin guardar del formulario.
    const { informes, error: errorInformes, cargar: cargarInformes } = useInformesSupervision(editingContrato?.id);
    // El formulario del último render, para comparar con SECOP II cuando llega la respuesta.
    const formularioActual = useRef(formContrato);
    formularioActual.current = formContrato;

    useEffect(() => {
```

por:

```jsx
    const [dialogoSuspension, setDialogoSuspension] = useState(null);
    const idNotaCierre = useId();
    // Informes de supervisión (fase 7C): su lista (GET /contratos/{id}/informes; null mientras
    // carga) da la cantidad de la pestaña. No cuentan como cambios sin guardar del formulario.
    const { informes, error: errorInformes, cargar: cargarInformes } = useInformesSupervision(editingContrato?.id);
    // Pagos reales (fase 8A): la lista y el resumen (GET /contratos/{id}/pagos) dan la columna
    // "Pagado" de las actas, los totales y la sección «Pagos» de la pestaña Avance Financiero.
    const {
        pagos, resumen: resumenPagos, error: errorPagos, cargar: cargarPagos, aplicarResumen: aplicarResumenPagos,
    } = usePagosContrato(editingContrato?.id);
    // El formulario del último render, para comparar con SECOP II cuando llega la respuesta.
    const formularioActual = useRef(formContrato);
    formularioActual.current = formContrato;

    useEffect(() => {
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (4 de 9):

```jsx
                    },
                    ...prev
                ]);
                setFormActaFinanciera(ACTA_VACIA);
                recargar(editingContrato.id);
                Swal.fire({ icon: 'success', title: 'Acta agregada correctamente' });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error al guardar el acta',
```

por:

```jsx
                    },
                    ...prev
                ]);
                setFormActaFinanciera(ACTA_VACIA);
                recargar(editingContrato.id);
                cargarPagos();
                Swal.fire({ icon: 'success', title: 'Acta agregada correctamente' });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error al guardar el acta',
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (5 de 9):

```jsx
        try {
            const response = await axios.post('/eliminarActaFinanciera', { id });
            if (response.data.success) {
                setActasFinancieras(prev => prev.filter(acta => acta.id !== id));
                recargar(editingContrato.id);
                Swal.fire({ icon: 'success', title: 'Acta eliminada correctamente' });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error al eliminar el acta',
                    text: response.data.mensaje
                });
            }
        } catch (error) {
            console.error('Error al eliminar acta financiera:', error);
            Swal.fire({ icon: 'error', title: 'Error al eliminar el acta', text: error.response?.data?.mensaje || 'Error interno del servidor' });
        }
    };

    // Manejar cambios en el formulario de nueva actividad
    const handleActividadChange = (e) => {
```

por:

```jsx
        try {
            const response = await axios.post('/eliminarActaFinanciera', { id });
            if (response.data.success) {
                setActasFinancieras(prev => prev.filter(acta => acta.id !== id));
                recargar(editingContrato.id);
                cargarPagos();
                Swal.fire({ icon: 'success', title: 'Acta eliminada correctamente' });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error al eliminar el acta',
                    text: response.data.mensaje
                });
            }
        } catch (error) {
            // Un acta con pagos responde 422 con `mensaje` ("El acta tiene pagos registrados: elimínalos primero.").
            Swal.fire({ icon: 'error', title: 'No se eliminó el acta', text: error.response?.data?.mensaje || mensajeApi(error) });
        }
    };

    // Manejar cambios en el formulario de nueva actividad
    const handleActividadChange = (e) => {
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (6 de 9):

```jsx
        setEditingContrato(prev => contratoTrasInforme(prev, aviso));
        avisarCambio();
        recargarTrasCierre(editingContrato?.id);
    };

    // ---------- Suspensión y reinicio del contrato (fase 7B) ----------

    // Tras suspender o reiniciar, como tras terminar o liquidar: el contrato abierto toma el estado,
    // la fecha fin (al reiniciar se corre), los avisos y la versión nueva; el select de estado lo
    // sigue; la lista se recarga y, con ella, la pestaña Modificaciones (la suspensión es una fila).
```

por:

```jsx
        setEditingContrato(prev => contratoTrasInforme(prev, aviso));
        avisarCambio();
        recargarTrasCierre(editingContrato?.id);
    };

    // Tras registrar, editar o eliminar un pago (fase 8A): el resumen de la respuesta se aplica ya;
    // el contrato abierto toma lo pagado y el % pagado (su versión no cambia) y las actas, su
    // pagado; quien lo pinta recarga sus listas. La sección recarga los pagos.
    const alCambiarPagos = (resumen) => {
        aplicarResumenPagos(resumen);
        setEditingContrato(prev => contratoTrasPago(prev, resumen));
        setActasFinancieras(prev => actasTrasPago(prev, resumen));
        avisarCambio();
        recargarTrasCierre(editingContrato?.id);
    };

    // ---------- Suspensión y reinicio del contrato (fase 7B) ----------

    // Tras suspender o reiniciar, como tras terminar o liquidar: el contrato abierto toma el estado,
    // la fecha fin (al reiniciar se corre), los avisos y la versión nueva; el select de estado lo
    // sigue; la lista se recarga y, con ella, la pestaña Modificaciones (la suspensión es una fila).
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (7 de 9):

```jsx
                                            <tr>
                                                <th>Fecha</th>
                                                <th>Valor Facturado</th>
                                                <th>Valor Presente</th>
                                                <th>% Ejecutado</th>
                                                <th>Archivo</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
```

por:

```jsx
                                            <tr>
                                                <th>Fecha</th>
                                                <th>Valor Facturado</th>
                                                <th>Valor Presente</th>
                                                <th>% Ejecutado</th>
                                                <th title="Lo pagado de lo que el acta tiene por pagar">Pagado<span className="sr-only"> (lo pagado de lo que el acta tiene por pagar)</span></th>
                                                <th>Archivo</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (8 de 9):

```jsx
                                                <tr key={acta.id}>
                                                    <td>{acta.fecha_acta}</td>
                                                    <td>{formatoMoneda(Number(acta.valor_facturado || 0))}</td>
                                                    <td>{formatoMoneda(Number(acta.valor_presente_acta || 0))}</td>
                                                    <td>{acta.porcentaje_ejecutado ? `${acta.porcentaje_ejecutado}%` : '-'}</td>
                                                    <td>
                                                        {acta.anexo ? (
                                                            <button type="button" onClick={() => window.open('/' + acta.anexo, '_blank')} className="btn-view-anexo" title="Ver archivo">
                                                                <FontAwesomeIcon icon={faEye} />
                                                            </button>
```

por:

```jsx
                                                <tr key={acta.id}>
                                                    <td>{acta.fecha_acta}</td>
                                                    <td>{formatoMoneda(Number(acta.valor_facturado || 0))}</td>
                                                    <td>{formatoMoneda(Number(acta.valor_presente_acta || 0))}</td>
                                                    <td>{acta.porcentaje_ejecutado ? `${acta.porcentaje_ejecutado}%` : '-'}</td>
                                                    <td className="ct-pagado-acta">{textoPagadoActa(acta, resumenPagos)}</td>
                                                    <td>
                                                        {acta.anexo ? (
                                                            <button type="button" onClick={() => window.open('/' + acta.anexo, '_blank')} className="btn-view-anexo" title="Ver archivo">
                                                                <FontAwesomeIcon icon={faEye} />
                                                            </button>
```

En `resources/js/components/contratos/ContratoEditor.jsx`, reemplazar (9 de 9):

```jsx
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* Contenido de la pestaña de avance físico */}
                {contratoActiveTab === 'avance_fisico' && (
```

por:

```jsx
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        {/* Pagos reales del contrato (fase 8A) */}
                        <PagosContrato
                            contrato={editingContrato}
                            actas={actasFinancieras}
                            pagos={pagos}
                            resumen={resumenPagos}
                            error={errorPagos}
                            puedeEditar={puedeEditar}
                            onRecargar={cargarPagos}
                            onResumen={alCambiarPagos}
                        />
                    </div>
                )}

                {/* Contenido de la pestaña de avance físico */}
                {contratoActiveTab === 'avance_fisico' && (
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (1 de 4):

```jsx
import { avisoProcesoContrato } from '../../utils/avisosContratacion';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { RUTA_CONTRATOS } from '../../utils/navegacion';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { mensajeSecop } from '../../utils/secop';
```

por:

```jsx
import { avisoProcesoContrato } from '../../utils/avisosContratacion';
import { chipAvisoSuspension, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { textoPorcentajePagado } from '../../utils/pagosContrato';
import { RUTA_CONTRATOS } from '../../utils/navegacion';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { mensajeSecop } from '../../utils/secop';
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (2 de 4):

```jsx
    useEffect(() => { cargar(); }, [cargar]);

    const filas = useMemo(() => (contratos ?? []).map((c) => ({
        ...filaContrato(c), avisoProceso: c.aviso_proceso, avisoCierre: textoAvisoCierre(c.aviso_cierre),
        // Fase 7B: desde cuándo está suspendido (como título) y el chip si su reinicio previsto venció.
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        // Fase 7C: "Sin informe hace N días" (con el detalle como título).
```

por:

```jsx
    useEffect(() => { cargar(); }, [cargar]);

    const filas = useMemo(() => (contratos ?? []).map((c) => ({
        ...filaContrato(c), pagado: textoPorcentajePagado(c.porcentaje_pagado), avisoProceso: c.aviso_proceso, avisoCierre: textoAvisoCierre(c.aviso_cierre),
        // Fase 7B: desde cuándo está suspendido (como título) y el chip si su reinicio previsto venció.
        avisoSuspension: textoAvisoSuspension(c.aviso_suspension), chipSuspension: chipAvisoSuspension(c.aviso_suspension),
        // Fase 7C: "Sin informe hace N días" (con el detalle como título).
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (3 de 4):

```jsx
                                <th>Valor vigente</th>
                                <th>Físico</th>
                                <th>Financiero</th>
                            </tr>
                        </thead>
                        <tbody>
```

por:

```jsx
                                <th>Valor vigente</th>
                                <th>Físico</th>
                                <th>Financiero</th>
                                <th title="Lo pagado sobre el valor vigente">% pagado<span className="sr-only"> (lo pagado sobre el valor vigente)</span></th>
                            </tr>
                        </thead>
                        <tbody>
```

En `resources/js/components/contratos/ContratosModulo.jsx`, reemplazar (4 de 4):

```jsx
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
                                    <td data-etiqueta="Financiero" className="numero">{f.avanceFinanciero}</td>
                                </tr>
                            ))}
                        </tbody>
```

por:

```jsx
                                    <td data-etiqueta="Valor vigente" className="numero">{f.valor}</td>
                                    <td data-etiqueta="Físico" className="numero">{f.avanceFisico}</td>
                                    <td data-etiqueta="Financiero" className="numero">{f.avanceFinanciero}</td>
                                    <td data-etiqueta="% pagado" className="numero">{f.pagado}</td>
                                </tr>
                            ))}
                        </tbody>
```

En `resources/js/components/contratos/ContratosProyecto.jsx`, reemplazar (1 de 3):

```jsx
import { chipAvisoSuspension, etiquetaEstadoContrato, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { formatoMoneda } from '../../utils/moneda';
import ContratoEditor, { pedirProcesosProyecto, pedirTiposContrato } from './ContratoEditor';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';
```

por:

```jsx
import { chipAvisoSuspension, etiquetaEstadoContrato, textoAvisoCierre, textoAvisoSuspension } from '../../utils/contratos';
import { textoAvisoInforme, textoFranjaInforme } from '../../utils/informesSupervision';
import { formatoMoneda } from '../../utils/moneda';
import { textoPorcentajePagado } from '../../utils/pagosContrato';
import ContratoEditor, { pedirProcesosProyecto, pedirTiposContrato } from './ContratoEditor';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';
```

En `resources/js/components/contratos/ContratosProyecto.jsx`, reemplazar (2 de 3):

```jsx
                                                    <th>N° Contrato</th>
                                                    <th>Objeto</th>
                                                    <th>Valor</th>
                                                    <th>Estado</th>
                                                    <th>Anexos</th>
                                                    <th>Acciones</th>
```

por:

```jsx
                                                    <th>N° Contrato</th>
                                                    <th>Objeto</th>
                                                    <th>Valor</th>
                                                    <th title="Lo pagado sobre el valor vigente">% pagado<span className="sr-only"> (lo pagado sobre el valor vigente)</span></th>
                                                    <th>Estado</th>
                                                    <th>Anexos</th>
                                                    <th>Acciones</th>
```

En `resources/js/components/contratos/ContratosProyecto.jsx`, reemplazar (3 de 3):

```jsx
                                                        <td>{contrato.n_contrato}</td>
                                                        <td>{contrato.objeto}</td>
                                                        <td>{formatoMoneda(Number(contrato.valor))}</td>
                                                        <td>
                                                            <span title={textoAvisoSuspension(contrato.aviso_suspension) ?? undefined}>{etiquetaEstadoContrato(contrato.estado)}</span>
                                                            {textoAvisoCierre(contrato.aviso_cierre) && (
```

por:

```jsx
                                                        <td>{contrato.n_contrato}</td>
                                                        <td>{contrato.objeto}</td>
                                                        <td>{formatoMoneda(Number(contrato.valor))}</td>
                                                        <td className="ct-porcentaje-pagado">{textoPorcentajePagado(contrato.porcentaje_pagado)}</td>
                                                        <td>
                                                            <span title={textoAvisoSuspension(contrato.aviso_suspension) ?? undefined}>{etiquetaEstadoContrato(contrato.estado)}</span>
                                                            {textoAvisoCierre(contrato.aviso_cierre) && (
```

En `resources/js/components/contratos/InformesSupervision.jsx`, reemplazar (1 de 1):

```jsx
        }
    }, [contratoId]);

    useEffect(() => { cargar(); }, [cargar]);

    return { informes, error, cargar };
};
```

por:

```jsx
        }
    }, [contratoId]);

    // `cargar` cambia con el contrato: antes de pedir los del nuevo, fuera los del anterior y su
    // respuesta pendiente se descarta.
    useEffect(() => {
        ++turno.current;
        setInformes(null);
        setError(null);
        cargar();
    }, [cargar]);

    return { informes, error, cargar };
};
```

En `resources/js/utils/cadenaPresupuestal.js`, reemplazar (1 de 5):

```js
// Cálculo de la cadena presupuestal: Planeado → Contratado → Ejecutado.
// Función pura, probada en cadenaPresupuestal.test.js.

const numero = (valor) => {
    const n = parseFloat(valor);
    return Number.isFinite(n) ? n : 0;
```

por:

```js
// Cálculo de la cadena presupuestal: Planeado → Contratado → Ejecutado → Pagado (fase 8A).
// Función pura, probada en cadenaPresupuestal.test.js.

import { centavos } from './pagosContrato';

const numero = (valor) => {
    const n = parseFloat(valor);
    return Number.isFinite(n) ? n : 0;
```

En `resources/js/utils/cadenaPresupuestal.js`, reemplazar (2 de 5):

```js
 * - planeado:   suma de proyectos.presupuesto
 * - contratado: suma de contratos.valor (valor vigente, ya incluye adiciones), sin los anulados
 * - ejecutado:  suma de avancesFinancieros.valor_facturado de esos mismos contratos
 *
 * Devuelve además los porcentajes de avance de la cadena y el excedente de
 * contratación sobre lo planeado (0 si no hay excedente).
```

por:

```js
 * - planeado:   suma de proyectos.presupuesto
 * - contratado: suma de contratos.valor (valor vigente, ya incluye adiciones), sin los anulados
 * - ejecutado:  suma de avancesFinancieros.valor_facturado de esos mismos contratos
 * - pagado:     suma de contratos.pagado (pagos reales, fase 8A) de esos mismos contratos, sumada
 *               en centavos. Es una medida aparte (R13): no cambia "Ejecutado", que sigue siendo
 *               lo facturado. Su porcentaje (pctPagado) es sobre lo contratado.
 *
 * Devuelve además los porcentajes de avance de la cadena y el excedente de
 * contratación sobre lo planeado (0 si no hay excedente).
```

En `resources/js/utils/cadenaPresupuestal.js`, reemplazar (3 de 5):

```js
    let planeado = 0;
    let contratado = 0;
    let ejecutado = 0;

    for (const proyecto of lista) {
        planeado += numero(proyecto?.presupuesto);
```

por:

```js
    let planeado = 0;
    let contratado = 0;
    let ejecutado = 0;
    let pagadoCentavos = 0;

    for (const proyecto of lista) {
        planeado += numero(proyecto?.presupuesto);
```

En `resources/js/utils/cadenaPresupuestal.js`, reemplazar (4 de 5):

```js
            // R16: un contrato anulado no cuenta, ni su valor ni lo facturado.
            if (contrato?.estado === 'anulado') continue;
            contratado += numero(contrato?.valor);

            for (const acta of (contrato?.avancesFinancieros || [])) {
                ejecutado += numero(acta?.valor_facturado);
```

por:

```js
            // R16: un contrato anulado no cuenta, ni su valor ni lo facturado.
            if (contrato?.estado === 'anulado') continue;
            contratado += numero(contrato?.valor);
            pagadoCentavos += centavos(contrato?.pagado) ?? 0;

            for (const acta of (contrato?.avancesFinancieros || [])) {
                ejecutado += numero(acta?.valor_facturado);
```

En `resources/js/utils/cadenaPresupuestal.js`, reemplazar (5 de 5):

```js
        }
    }

    return {
        planeado,
        contratado,
        ejecutado,
        pctContratado: porcentaje(contratado, planeado),
        pctEjecutado: porcentaje(ejecutado, contratado),
        excedente: Math.max(0, contratado - planeado),
    };
};
```

por:

```js
        }
    }

    const pagado = pagadoCentavos / 100;

    return {
        planeado,
        contratado,
        ejecutado,
        pagado,
        pctContratado: porcentaje(contratado, planeado),
        pctEjecutado: porcentaje(ejecutado, contratado),
        // Sobre lo contratado: el anticipo se paga antes de facturar, así que lo pagado puede
        // superar lo ejecutado y no es una parte de él.
        pctPagado: porcentaje(pagado, contratado),
        excedente: Math.max(0, contratado - planeado),
    };
};
```

- [ ] **Paso 4: Comprobar que pasan**

Run: `npx vitest run resources/js/utils/pagosContrato.test.js resources/js/utils/cadenaPresupuestal.test.js`
Expected: pasan todas.

Run: `php artisan test`
Expected: 1509 passed.

Run: `npm test`
Expected: 1049 passed.

- [ ] **Paso 5: Commit**

```bash
git add resources/js/components/contratos/PagosContrato.jsx resources/js/utils/pagosContrato.js resources/js/utils/pagosContrato.test.js resources/css/Contratacion.css resources/css/Tablero.css resources/js/components/Estadisticas.jsx resources/js/components/FichaProyecto.jsx resources/js/components/contratos/ContratoEditor.jsx resources/js/components/contratos/ContratosModulo.jsx resources/js/components/contratos/ContratosProyecto.jsx resources/js/components/contratos/InformesSupervision.jsx resources/js/utils/cadenaPresupuestal.js resources/js/utils/cadenaPresupuestal.test.js
git commit -m "feat: contract payments in the financial progress tab and the budget chain"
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
git commit -m "build: production bundle for procurement phase 8A"
```

Los archivos que no cambiaron se omiten. `public/css/app.css` no se comitea si no cambió.

---

### Tarea 5: Verificación en la copia descartable

Usa la copia y las fotos de la tarea 1. Nunca `gest_pro`.

- [ ] **Paso 1: Migrar, revertir y volver a migrar, comparando**

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate --force
```

Expected: se aplica `2026_12_03_100026_create_pagos_contrato_table`.

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c14_despues_$f.json" gestpro_verif_tmp && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c14_antes_$f.json" "$TMP_DIR/c14_despues_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces. El comparador admite claves nuevas; un valor distinto o algo que falta, no.

```bash
/c/xampp/mysql/bin/mysql -u root gestpro_verif_tmp -e "SELECT COUNT(*) FROM pagos_contrato;"
```

Expected: `0`.

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate:rollback --step=1 --force
```

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c14_rb_$f.json" gestpro_verif_tmp --solo-tablas && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c14_tablas_antes_$f.json" "$TMP_DIR/c14_rb_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces.

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate --force
```

```bash
for f in 2 3; do DB_DATABASE=gestpro_verif_tmp php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c14_re_$f.json" gestpro_verif_tmp && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c14_antes_$f.json" "$TMP_DIR/c14_re_$f.json"; done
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

Comprobar, sobre `C-TEST-001` (id 6), cuyo valor vigente es 5.000.000.000, con un anticipo del 50 % (2.500.000.000) y un acta "acta n1" con valor presente 1.000.000.000:

1. **La pestaña "Avance Financiero"**:
   - la tabla de actas tiene la columna "Pagado" en $ 0;
   - los totales muestran Facturado $ 2.000.000.000, Pagado $ 0 y el anticipo pactado $ 2.500.000.000;
   - la sección "Pagos" está vacía, con "Registrar pago".
2. **Pagar el acta:**
   - con fecha futura, o con fecha anterior a la del acta (15/07/2026), el diálogo muestra el error bajo el campo;
   - $ 600.000.000 al acta n1, con un número de comprobante, guarda;
   - el acta queda con Pagado $ 600.000.000 y un saldo de $ 400.000.000.
3. **El tope:** intentar $ 500.000.000 más al mismo acta muestra el error con el saldo disponible ($ 400.000.000) y no guarda.
4. **Pagar el anticipo** de $ 2.500.000.000 con un PDF de prueba creado en `$TMP_DIR`:
   - Pagado total $ 3.100.000.000 y % pagado 62 % del valor vigente;
   - el archivo queda en `public/pagos_contratos`.
5. **Listas:** en `/contratos`, en la lista de contratos del proyecto en Parámetros y en la ficha `/proyectos/1`, C-TEST-001 muestra 62 % pagado.
6. **La cadena presupuestal** de Estadísticas (`/dashboard?vista=estadisticas`) muestra el eslabón "Pagado" con "(N% de lo contratado)"; no dice "de lo ejecutado".
7. **409:** con el diálogo de edición abierto, editar el mismo pago por API con su `updated_at`. Al guardar en la pantalla, avisa que otra persona lo cambió y se conserva el cambio ajeno.
8. **Eliminar el acta n1:** con pagos, la pantalla muestra "El acta tiene pagos registrados: elimínalos primero." y el acta sigue.
9. **Eliminar los dos pagos:**
   - piden confirmación y el archivo se borra del disco;
   - los totales vuelven a $ 0.
10. **En `CT-2026-001` (id 1),** que tiene anticipo sin porcentaje, el diálogo no ofrece "Anticipo" y muestra "Anticipo: escribe primero el porcentaje del anticipo del contrato."; por API, un pago de anticipo responde 422 "Escribe primero el porcentaje del anticipo del contrato.".
11. **El anticipo pagado no se puede dejar por debajo:** con el anticipo de C-TEST-001 pagado, cambiar en el formulario del contrato el porcentaje del anticipo a 10 y guardar muestra "Ya se pagaron $2.500.000.000,00 del anticipo: el anticipo pactado no puede quedar por debajo." y no guarda (hacerlo antes del paso 9).
12. **El usuario Consulta de prueba** ve los pagos y los totales sin botones. `POST /contratos/6/pagos` con su token responde 403.
13. **Las cifras no cambian:**

```bash
/c/xampp/mysql/bin/mysql -u root gestpro_verif_tmp -e "SELECT id, estado, valor, fecha_fin, avance_fisico, avance_financiero FROM contratos WHERE id IN (1,6); SELECT id, valor_facturado, valor_presente_acta FROM avance_financiero; SELECT evento FROM checklist_historial WHERE entidad_tipo='contrato' AND entidad_id = 6 ORDER BY id;"
```

Expected:
- el estado, el valor, la fecha fin, los avances y las actas quedan como en la foto de antes;
- el historial tiene `pago_registrado`, `pago_editado` y `pago_eliminado`.

En la consola del navegador no hay errores nuevos. Solo se esperan los 401 de una sesión vieja, los 422 y 409 provocados y el 403 del usuario Consulta.

- [ ] **Paso 3: Comprobar que revertir se detiene con pagos**

Registrar por API un pago sin archivo en un contrato de la copia. Con ese pago todavía ahí:

```bash
DB_DATABASE=gestpro_verif_tmp php artisan migrate:rollback --step=1 --force
```

Expected: se detiene con "No se puede revertir: hay pagos de contratos registrados, que se perderían. Restaure un respaldo." y la tabla sigue ahí.

Borrar los archivos de prueba que queden en `public/pagos_contratos`. La carpeta no se comitea.

- [ ] **Paso 4: Limpiar**

Detener el servidor, eliminar la copia y devolver `public/` a lo comiteado si se compiló en desarrollo:

```bash
/c/xampp/mysql/bin/mysql -u root -e "DROP DATABASE gestpro_verif_tmp;"
```

- [ ] **Paso 5: Ejecutar las suites una última vez**

Run: `php artisan test`
Expected: pasan todas, 1509.

Run: `npm test`
Expected: pasan todas, 1049.

---

### Tarea 6: Informar y pedir validación

- [ ] **Paso 1: Actualizar el estado de la propuesta**

En `docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md`, reemplazar:

```markdown
La fase 7C (informes de supervisión, migración 26) está validada y aplicada en `gest_pro` (2026-12-01). La fase 7 queda completa.
```

por:

```markdown
La fase 7C (informes de supervisión, migración 26) está validada y aplicada en `gest_pro` (2026-12-01). La fase 7 queda completa. La fase 8A (pagos del contrato, migración 27) está implementada y verificada en copia, pendiente de validar y aplicar en `gest_pro`.
```

```bash
git add docs/superpowers/specs/2026-11-18-procesos-y-contratos-propuesta.md
git commit -m "docs: mark procurement phase 8A as implemented"
```

- [ ] **Paso 2: Informar**

Informar:
- los totales de pruebas;
- las comparaciones (migrar, revertir y volver a migrar) y que revertir se detiene con pagos;
- lo revisado en el navegador.

Pedir **dos** decisiones por separado:
1. si valida la fase 8A;
2. si autoriza aplicar la migración 27 en `gest_pro`.

Recordar que la tabla nace vacía y ninguna cifra cambia: lo pagado empieza en $ 0 en todos los contratos y la cadena presupuestal muestra "Pagado" en 0 hasta que se registren pagos.

---

### Tarea 7: Aplicar en `gest_pro` (solo con autorización)

No ejecutar esta tarea sin un sí explícito del usuario a este paso. Si la comparación muestra diferencias, restaurar el respaldo: no usar `migrate:rollback`.

- [ ] **Paso 1: Respaldar**

```bash
/c/xampp/mysql/bin/mysqldump -u root gest_pro > "$TMP_DIR/gest_pro_antes_contratacion_fase8a.sql"
```

Expected: el archivo existe y termina en `-- Dump completed`.

- [ ] **Paso 2: Tomar las fotos antes de migrar (solo tablas)**

```bash
for f in 2 3; do php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c14_real_antes_$f.json" gest_pro --solo-tablas; done
```

- [ ] **Paso 3: Migrar hacia adelante**

Run: `php artisan migrate --force`
Expected: se aplica `2026_12_03_100026_create_pagos_contrato_table`.

- [ ] **Paso 4: Comparar**

```bash
for f in 2 3; do php "$TMP_DIR/gestpro_foto_contratacion$f.php" "$TMP_DIR/c14_real_despues_$f.json" gest_pro && php "$TMP_DIR/gestpro_comparar_contratacion3.php" "$TMP_DIR/c14_real_antes_$f.json" "$TMP_DIR/c14_real_despues_$f.json"; done
```

Expected: `SIN DIFERENCIAS` dos veces.

- [ ] **Paso 5: Informar**

Dar el resultado y la ruta completa del respaldo, y avisar que está en una carpeta temporal.

---

## Criterio de la fase

La fase está lista cuando:

- cada contrato registra pagos de sus actas (en una o varias partes) y del anticipo, con fecha, valor, comprobante, observación y archivo opcional, por API y en la pestaña "Avance financiero";
- ningún pago supera lo que el acta tiene por pagar (su valor presente) ni el anticipo pactado, aun con dos pagos a la vez;
- lo pagado se ve por acta, en los totales del contrato, como "% pagado" en el módulo Contratos, la lista de Parámetros y la ficha del proyecto, y como eslabón "Pagado" en la cadena presupuestal;
- cada pago registrado, editado y eliminado queda en el historial del contrato; un acta con pagos no se elimina, y un contrato con pagos se anula en vez de eliminarse;
- el avance físico, el avance financiero, lo facturado ("Ejecutado"), el valor, la fecha fin y el estado no cambian;
- la viabilización no cambia: mismas respuestas, mismas cifras, y sus pruebas y la paridad del evaluador pasan;
- ningún dato cambia al migrar ni al revertir, y revertir se detiene si hay pagos.
