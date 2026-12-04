<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\App;
use App\Reports\ReportService;
use App\Support\Csrf;
use App\Support\Database;
use App\Telemetry\SimpleXlsxReader;
use App\Telemetry\TelemetryService;

$_SESSION = [];

function assertTrue3(bool $cond, string $message): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] $message\n");
        exit(1);
    }
    echo "[PASS] $message\n";
}

function createEtapa3Db(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('
        CREATE TABLE usuarios (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nombre_completo TEXT NOT NULL,
            usuario TEXT NOT NULL UNIQUE,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            rol TEXT NOT NULL,
            activo INTEGER NOT NULL DEFAULT 1,
            ultimo_acceso TEXT NULL,
            creado_por INTEGER NULL
        );
        CREATE TABLE proyectos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nombre TEXT NOT NULL,
            codigo TEXT NOT NULL UNIQUE,
            ubicacion TEXT NOT NULL,
            estado TEXT NOT NULL DEFAULT "pendiente",
            fecha_inicio TEXT NULL,
            fecha_fin_estimada TEXT NULL,
            creado_por INTEGER NULL
        );
        CREATE TABLE usuario_proyectos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            usuario_id INTEGER NOT NULL,
            proyecto_id INTEGER NOT NULL,
            asignado_por INTEGER NULL
        );
        CREATE TABLE equipos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            proyecto_id INTEGER NULL,
            codigo_interno TEXT NOT NULL UNIQUE,
            nombre_modelo TEXT NOT NULL,
            tipo_equipo TEXT NOT NULL,
            requiere_telemetria INTEGER NOT NULL DEFAULT 0,
            activo INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE cargas_telemetria (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            proyecto_id INTEGER NOT NULL,
            equipo_id INTEGER NOT NULL,
            nombre_archivo TEXT NOT NULL,
            extension_archivo TEXT NOT NULL,
            ruta_archivo TEXT NOT NULL,
            tamano_bytes INTEGER NOT NULL DEFAULT 0,
            fecha_carga TEXT DEFAULT CURRENT_TIMESTAMP,
            subido_por INTEGER NOT NULL,
            estado_procesamiento TEXT NOT NULL DEFAULT "pendiente",
            resumen_procesamiento TEXT NULL
        );
        CREATE TABLE telemetria_registros (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            carga_id INTEGER NOT NULL,
            fecha_hora TEXT NULL,
            variable_nombre TEXT NOT NULL,
            valor_numerico REAL NULL,
            valor_texto TEXT NULL
        );
        CREATE TABLE reportes_produccion (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            proyecto_id INTEGER NOT NULL,
            equipo_id INTEGER NOT NULL,
            fecha_reporte TEXT NOT NULL,
            turno TEXT NOT NULL DEFAULT "Dia",
            ciclo_semana TEXT NULL,
            horometro_inicial REAL NULL,
            horometro_final REAL NULL,
            horas_operacion REAL NULL,
            kilometraje_inicial REAL NULL,
            kilometraje_final REAL NULL,
            observaciones_operativas TEXT NULL,
            observaciones_mecanicas TEXT NULL,
            viajes INTEGER NULL,
            toneladas_abastecidas REAL NULL,
            unidad_produccion TEXT NOT NULL DEFAULT "toneladas",
            tipo_lumina TEXT NULL,
            porcentaje_humedad REAL NULL,
            campos_extra TEXT NULL,
            archivo_telemetria_id INTEGER NULL,
            registrado_por INTEGER NOT NULL
        );
    ');

    $hash = password_hash('ClaveTest2026!', PASSWORD_BCRYPT);
    $stmt = $pdo->prepare('INSERT INTO usuarios (nombre_completo, usuario, email, password_hash, rol, activo) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute(['Admin LG', 'admin', 'admin@grupolgsrl.com', $hash, 'admin', 1]);
    $stmt->execute(['Supervisor Pajonal', 'sup1', 'sup1@grupolgsrl.com', $hash, 'supervisor', 1]);
    $stmt->execute(['Gerencia Lectura', 'vis1', 'vis1@grupolgsrl.com', $hash, 'visualizador', 1]);

    $pdo->exec("
        INSERT INTO proyectos (nombre, codigo, ubicacion, estado, creado_por) VALUES
        ('Cantera El Pajonal', 'PRJ-PAJONAL', 'Rioja - San Martín', 'activo', 1),
        ('Rioja', 'PRJ-RIOJA', 'Rioja - San Martín', 'activo', 1),
        ('Goldfields', 'PRJ-GOLDFIELDS', 'Cajamarca', 'pendiente', 1);

        INSERT INTO usuario_proyectos (usuario_id, proyecto_id) VALUES (2, 1);

        INSERT INTO equipos (proyecto_id, codigo_interno, nombre_modelo, tipo_equipo, requiere_telemetria, activo) VALUES
        (1, 'EX-326-01', 'Excavadora 326', 'maquinaria_pesada', 0, 1),
        (2, 'VQ-ARC-01', 'Volquete Arocs', 'transporte', 0, 1);
    ");

    return $pdo;
}

/**
 * Construye un archivo ZIP/XLSX mínimo válido en memoria usando deflate puro.
 *
 * @param array<string, string> $entries
 */
function buildMinimalZipFile(string $path, array $entries): void
{
    $data = '';
    $cd = '';
    $offset = 0;

    foreach ($entries as $name => $content) {
        $crc = crc32($content) & 0xFFFFFFFF;
        $uncompSize = strlen($content);
        $comp = gzdeflate($content);
        if ($comp === false) {
            throw new RuntimeException('No se pudo comprimir entrada XLSX de prueba.');
        }
        $compSize = strlen($comp);
        $nameLen = strlen($name);

        $localHeader = "\x50\x4b\x03\x04"
            . pack('vvvvvVVVvv', 20, 0, 8, 0, 0, $crc, $compSize, $uncompSize, $nameLen, 0)
            . $name;
        $data .= $localHeader . $comp;

        $cd .= "\x50\x4b\x01\x02"
            . pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 8, 0, 0, $crc, $compSize, $uncompSize, $nameLen, 0, 0, 0, 0, 0, $offset)
            . $name;

        $offset += strlen($localHeader) + $compSize;
    }

    $cdOffset = strlen($data);
    $cdSize = strlen($cd);
    $count = count($entries);
    $eocd = "\x50\x4b\x05\x06" . pack('vvvvVVv', 0, 0, $count, $count, $cdSize, $cdOffset, 0);

    file_put_contents($path, $data . $cd . $eocd);
}

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lgsrl_test_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0750, true);
$uploadDir = $tmpDir . DIRECTORY_SEPARATOR . 'uploads';
mkdir($uploadDir, 0750, true);

try {
    $pdo = createEtapa3Db();
    Database::setConnection($pdo);
    $telemetryService = new TelemetryService($pdo, $uploadDir);
    $reportService = new ReportService($pdo, $telemetryService);
    $app = new App();

    // Crear CSV de prueba (con BOM y punto y coma)
    $csvPath = $tmpDir . DIRECTORY_SEPARATOR . 'telemetria_ex326.csv';
    file_put_contents(
        $csvPath,
        "\xEF\xBB\xBFfecha_hora;horometro;combustible;rpm;ubicacion\n" .
        "2026-12-03 08:00:00;1200.0;85;1550;Frente Norte\n" .
        "2026-12-03 16:30:00;1208.5;62;1620;Frente Norte\n"
    );

    // Crear XLSX de prueba válido sin depender de ZipArchive
    $xlsxPath = $tmpDir . DIRECTORY_SEPARATOR . 'telemetria_produccion.xlsx';
    buildMinimalZipFile($xlsxPath, [
        'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="4" uniqueCount="4">'
            . '<si><t>fecha_hora</t></si>'
            . '<si><t>horas_operacion</t></si>'
            . '<si><t>viajes</t></si>'
            . '<si><t>toneladas</t></si>'
            . '</sst>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>'
            . '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c></row>'
            . '<row r="2"><c r="A2" t="inlineStr"><is><t>2026-12-04 09:00:00</t></is></c><c r="B2"><v>4.5</v></c><c r="C2"><v>10</v></c><c r="D2"><v>225.5</v></c></row>'
            . '<row r="3"><c r="A3" t="inlineStr"><is><t>2026-12-04 14:00:00</t></is></c><c r="B3"><v>5.0</v></c><c r="C3"><v>12</v></c><c r="D3"><v>260.0</v></c></row>'
            . '</sheetData>'
            . '</worksheet>',
    ]);

    // 1. Verificar lector puro CSV y XLSX
    $csvParsed = SimpleXlsxReader::readFile($csvPath, 'csv');
    assertTrue3(count($csvParsed['rows']) === 2 && $csvParsed['rows'][1]['horometro'] === '1208.5', 'Lector CSV con BOM y ; parsea filas correctamente');

    $xlsxParsed = SimpleXlsxReader::readFile($xlsxPath, 'xlsx');
    assertTrue3(count($xlsxParsed['rows']) === 2 && $xlsxParsed['rows'][0]['toneladas'] === '225.5', 'Lector XLSX nativo parsea sharedStrings y celdas correctamente');

    // 2. Login supervisor (solo proyecto 1 activo)
    $csrf = Csrf::token();
    $app->handle('POST', '/login', ['usuario' => 'sup1', 'password' => 'ClaveTest2026!', '_csrf' => $csrf], [], $pdo);
    $supUser = ['id' => 2, 'rol' => 'supervisor'];

    // 3. Guardado 100% MANUAL sin archivo adjunto (Regla de no obligatoriedad)
    $manualRes = $reportService->createDailyReport([
        'proyecto_id' => 1,
        'equipo_id' => 1,
        'fecha_reporte' => '2026-12-03',
        'turno' => 'Dia',
        'ciclo_semana' => '2026-S49',
        'horometro_inicial' => '100.00',
        'horometro_final' => '108.50',
        'viajes' => '14',
        'toneladas_abastecidas' => '310.50',
        'unidad_produccion' => 'toneladas',
        'tipo_lumina' => 'Caliza',
        'porcentaje_humedad' => '5.80',
        'observaciones_operativas' => 'Operación continua sin demoras',
        'extra_key' => ['frente'],
        'extra_val' => ['Nivel 2'],
    ], null, $supUser);
    assertTrue3($manualRes['ok'] === true, 'Reporte diario 100% manual guardado sin adjuntar CSV/XLSX');

    $manualRow = $pdo->query('SELECT horas_operacion, archivo_telemetria_id, campos_extra FROM reportes_produccion WHERE id = ' . (int) $manualRes['id'])->fetch();
    assertTrue3(
        abs((float) $manualRow['horas_operacion'] - 8.5) < 0.01 && $manualRow['archivo_telemetria_id'] === null,
        'Reporte manual calcula horas_operacion desde horómetro y mantiene archivo_telemetria_id NULL'
    );

    // 4. Guardado con archivo CSV adjunto (prellena horas desde horómetro y conserva viajes manuales)
    $csvRes = $reportService->createDailyReport([
        'proyecto_id' => 1,
        'equipo_id' => 1,
        'fecha_reporte' => '2026-12-03',
        'turno' => 'Noche',
        'viajes' => '20',
        'toneladas_abastecidas' => '450.00',
        'tipo_lumina' => 'Caliza',
        'porcentaje_humedad' => '6.10',
    ], [
        'name' => 'telemetria_ex326.csv',
        'tmp_name' => $csvPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($csvPath),
    ], $supUser);
    assertTrue3($csvRes['ok'] === true, 'Reporte diario con CSV adjunto guardado correctamente');

    $csvRow = $pdo->query('SELECT horas_operacion, viajes, archivo_telemetria_id FROM reportes_produccion WHERE id = ' . (int) $csvRowId = (int) $csvRes['id'])->fetch();
    assertTrue3(
        abs((float) $csvRow['horas_operacion'] - 8.5) < 0.01 && (int) $csvRow['viajes'] === 20 && (int) $csvRow['archivo_telemetria_id'] > 0,
        'CSV prellena horas_operacion (8.5h) sin sobrescribir viajes manuales (20) y enlaza carga_id'
    );

    $telCount = (int) $pdo->query('SELECT COUNT(*) FROM telemetria_registros WHERE carga_id = ' . (int) $csvRow['archivo_telemetria_id'])->fetchColumn();
    assertTrue3($telCount === 8, 'Se persistieron las 8 lecturas en telemetria_registros para el CSV');

    // 5. Supervisor bloqueado en proyecto pendiente (id 3) o proyecto activo no asignado (id 2)
    $blockedPending = $reportService->createDailyReport([
        'proyecto_id' => 3,
        'equipo_id' => 1,
        'fecha_reporte' => '2026-12-03',
    ], null, $supUser);
    assertTrue3($blockedPending['ok'] === false, 'No se permite registrar reporte en proyecto pendiente');

    $blockedUnassigned = $reportService->createDailyReport([
        'proyecto_id' => 2,
        'equipo_id' => 2,
        'fecha_reporte' => '2026-12-03',
    ], null, $supUser);
    assertTrue3($blockedUnassigned['ok'] === false, 'Supervisor no puede registrar en proyecto activo no asignado');

    // 6. Admin guarda reporte con XLSX adjunto + prueba vista previa JSON
    $adminUser = ['id' => 1, 'rol' => 'admin'];
    $xlsxRes = $reportService->createDailyReport([
        'proyecto_id' => 2,
        'equipo_id' => 2,
        'fecha_reporte' => '2026-12-04',
        'tipo_lumina' => 'Agregado',
    ], [
        'name' => 'telemetria_produccion.xlsx',
        'tmp_name' => $xlsxPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($xlsxPath),
    ], $adminUser);
    assertTrue3($xlsxRes['ok'] === true, 'Reporte diario con XLSX adjunto guardado correctamente');

    $xlsxRow = $pdo->query('SELECT horas_operacion, viajes, toneladas_abastecidas FROM reportes_produccion WHERE id = ' . (int) $xlsxRes['id'])->fetch();
    assertTrue3(
        abs((float) $xlsxRow['horas_operacion'] - 9.5) < 0.01 && (int) $xlsxRow['viajes'] === 22 && abs((float) $xlsxRow['toneladas_abastecidas'] - 485.5) < 0.01,
        'XLSX calcula suma de horas (9.5), viajes (22) y toneladas (485.5) automáticamente'
    );

    // 7. Archivo con extensión prohibida rechazado con seguridad
    $badPath = $tmpDir . DIRECTORY_SEPARATOR . 'malicioso.php';
    file_put_contents($badPath, '<?php echo "hack";');
    $badRes = $reportService->createDailyReport([
        'proyecto_id' => 1,
        'equipo_id' => 1,
        'fecha_reporte' => '2026-12-04',
    ], [
        'name' => 'malicioso.php',
        'tmp_name' => $badPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($badPath),
    ], $supUser);
    assertTrue3($badRes['ok'] === false, 'Extensión no permitida (.php) rechazada sin guardar reporte');

    // 8. Pruebas HTTP router para rol visualizador (solo lectura en /reportes, 403 en /reportes/nuevo y preview)
    $_SESSION = [];
    $csrf = Csrf::token();
    $app->handle('POST', '/login', ['usuario' => 'vis1', 'password' => 'ClaveTest2026!', '_csrf' => $csrf], [], $pdo);
    assertTrue3($app->handle('GET', '/reportes', [], [], $pdo)->statusCode === 200, 'Visualizador consulta historial GET /reportes (200)');
    assertTrue3($app->handle('GET', '/reportes/ver', [], ['id' => (string) $manualRes['id']], $pdo)->statusCode === 200, 'Visualizador consulta detalle GET /reportes/ver (200)');
    assertTrue3($app->handle('GET', '/reportes/nuevo', [], [], $pdo)->statusCode === 403, 'Visualizador bloqueado en GET /reportes/nuevo (403)');
    $csrf = Csrf::token();
    assertTrue3($app->handle('POST', '/reportes/nuevo', ['_csrf' => $csrf], [], $pdo)->statusCode === 403, 'Visualizador bloqueado en POST /reportes/nuevo (403)');
    assertTrue3($app->handle('POST', '/api/telemetria/preview', ['_csrf' => $csrf], [], $pdo)->statusCode === 403, 'Visualizador bloqueado en POST /api/telemetria/preview (403)');

    // 9. Pruebas HTTP router para supervisor (200 en formulario e historial restringido)
    $_SESSION = [];
    $csrf = Csrf::token();
    $app->handle('POST', '/login', ['usuario' => 'sup1', 'password' => 'ClaveTest2026!', '_csrf' => $csrf], [], $pdo);
    assertTrue3($app->handle('GET', '/reportes/nuevo', [], [], $pdo)->statusCode === 200, 'Supervisor accede al formulario GET /reportes/nuevo (200)');
    $supApiList = json_decode($app->handle('GET', '/api/reportes', [], [], $pdo)->body, true);
    assertTrue3(is_array($supApiList) && count($supApiList['reportes']) === 2, 'Supervisor solo visualiza en /api/reportes los 2 reportes de su proyecto asignado');

    echo "\nTodas las verificaciones de Etapa 3 (Manual + CSV/XLSX opcional + Permisos) pasaron correctamente.\n";
} finally {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    @rmdir($tmpDir);
}
