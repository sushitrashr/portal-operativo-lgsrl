<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Analytics\DashboardService;
use App\App;
use App\Support\Csrf;
use App\Support\Database;

$_SESSION = [];

function assertTrue4(bool $cond, string $message): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] $message\n");
        exit(1);
    }
    echo "[PASS] $message\n";
}

function createEtapa4Db(): PDO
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
            subido_por INTEGER NOT NULL
        );
        CREATE TABLE reportes_produccion (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            proyecto_id INTEGER NOT NULL,
            equipo_id INTEGER NOT NULL,
            fecha_reporte TEXT NOT NULL,
            turno TEXT NOT NULL DEFAULT "Dia",
            ciclo_semana TEXT NULL,
            horas_operacion REAL NULL,
            viajes INTEGER NULL,
            toneladas_abastecidas REAL NULL,
            porcentaje_humedad REAL NULL,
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

        INSERT INTO equipos (proyecto_id, codigo_interno, nombre_modelo, tipo_equipo, activo) VALUES
        (1, 'EX-326-01', 'Excavadora 326', 'maquinaria_pesada', 1),
        (2, 'VQ-ARC-01', 'Volquete Arocs', 'transporte', 1);

        INSERT INTO cargas_telemetria (proyecto_id, equipo_id, nombre_archivo, extension_archivo, ruta_archivo, tamano_bytes, subido_por)
        VALUES (1, 1, 'telemetria_dic.csv', 'csv', 'tel_1.csv', 512, 2);

        -- Reportes mes actual (2026-12): 1 manual (proyecto 1) + 1 telemetría (proyecto 1) + 1 manual (proyecto 2)
        INSERT INTO reportes_produccion
            (proyecto_id, equipo_id, fecha_reporte, ciclo_semana, horas_operacion, viajes, toneladas_abastecidas, porcentaje_humedad, archivo_telemetria_id, registrado_por)
        VALUES
            (1, 1, '2026-12-02', '2026-C24', 8.0, 10, 200.0, 6.0, NULL, 2),
            (1, 1, '2026-12-04', '2026-C24', 10.0, 15, 300.0, 8.0, 1, 2),
            (2, 2, '2026-12-04', '2026-C24', 6.0, 5, 100.0, 4.0, NULL, 1),
        -- Reportes mes anterior (2026-11)
            (1, 1, '2026-11-15', '2026-C22', 9.0, 12, 240.0, 5.0, NULL, 2),
            (2, 2, '2026-11-20', '2026-C23', 3.0, 8, 160.0, 5.0, NULL, 1);
    ");

    return $pdo;
}

$pdo = createEtapa4Db();
Database::setConnection($pdo);
$service = new DashboardService($pdo);
$app = new App();

$adminUser = ['id' => 1, 'rol' => 'admin'];
$supUser = ['id' => 2, 'rol' => 'supervisor'];

// 1. Comparativa intermensual (2026-12 vs 2026-11) incluyendo manual + telemetría
$monthData = $service->getAnalytics($adminUser, [
    'periodo' => 'mes',
    'desde' => '2026-12-01',
], '2026-12-04');

assertTrue4($monthData['period']['desde'] === '2026-12-01' && $monthData['period']['hasta'] === '2026-12-31', 'Periodo mes resuelve rango completo de diciembre');
assertTrue4($monthData['period']['prev_desde'] === '2026-11-01' && $monthData['period']['prev_hasta'] === '2026-11-30', 'Periodo previo resuelve noviembre completo');
assertTrue4(
    $monthData['current_totals']['reportes_count'] === 3
    && $monthData['current_totals']['reportes_manuales'] === 2
    && $monthData['current_totals']['reportes_telemetria'] === 1,
    'Dashboard refleja reportes manuales (2) y con CSV/XLSX (1) juntos'
);
assertTrue4(
    $monthData['current_totals']['viajes_total'] === 30
    && abs((float) $monthData['current_totals']['toneladas_total'] - 600.0) < 0.01
    && abs((float) $monthData['current_totals']['horas_total'] - 24.0) < 0.01
    && abs((float) $monthData['current_totals']['humedad_promedio'] - 6.0) < 0.01,
    'Totales actuales (30 viajes, 600 t, 24 h, 6.0% humedad) exactos'
);
assertTrue4(
    $monthData['previous_totals']['viajes_total'] === 20
    && abs((float) $monthData['previous_totals']['toneladas_total'] - 400.0) < 0.01
    && abs((float) $monthData['deltas']['viajes_pct'] - 50.0) < 0.1
    && abs((float) $monthData['deltas']['toneladas_pct'] - 50.0) < 0.1
    && abs((float) $monthData['deltas']['humedad_diff_pts'] - 1.0) < 0.01,
    'Comparativa intermensual calcula variaciones exactas (+50.0% viajes/toneladas, +1.0 pts humedad)'
);
assertTrue4(count($monthData['daily_series']) === 31, 'Serie diaria genera los 31 días del mes');
assertTrue4(count($monthData['equipment_breakdown']) === 2 && $monthData['equipment_breakdown'][0]['codigo_interno'] === 'EX-326-01', 'Desglose por equipo ordenado por horas de uso');

// 2. Ciclo de 21 días (3 semanas) vs 21 días previos
$cycleData = $service->getAnalytics($adminUser, ['periodo' => 'ciclo_21'], '2026-12-04');
assertTrue4(
    $cycleData['period']['desde'] === '2026-11-14'
    && $cycleData['period']['hasta'] === '2026-12-04'
    && $cycleData['period']['prev_desde'] === '2026-10-24'
    && $cycleData['period']['prev_hasta'] === '2026-11-13',
    'Ciclo 21 días compara ventana exacta de 21 días contra los 21 días previos'
);
assertTrue4($cycleData['current_totals']['viajes_total'] === 50, 'Ciclo 21 días suma los 5 reportes del 14/11 al 04/12 (50 viajes)');

// 3. Rango personalizado y filtro por estado/equipo
$customData = $service->getAnalytics($adminUser, [
    'periodo' => 'personalizado',
    'desde' => '2026-12-02',
    'hasta' => '2026-12-04',
    'estado' => 'pendiente',
]);
assertTrue4($customData['current_totals']['reportes_count'] === 0 && count($customData['projects']) === 1, 'Filtro por estado pendiente muestra solo proyecto Goldfields sin reportes');

// 4. Alcance por rol: supervisor solo ve proyecto 1
$supData = $service->getAnalytics($supUser, ['periodo' => 'mes', 'desde' => '2026-12-01'], '2026-12-04');
assertTrue4(
    $supData['current_totals']['viajes_total'] === 25
    && count($supData['projects']) === 1
    && $supData['projects'][0]['codigo'] === 'PRJ-PAJONAL',
    'Supervisor solo visualiza métricas de su proyecto asignado (25 viajes)'
);

// 5. Rutas HTTP del dashboard y API analytics
$_SESSION = [];
assertTrue4($app->handle('GET', '/api/dashboard/analytics', [], [], $pdo)->statusCode === 401, 'API analytics bloqueada sin sesión (401)');

$csrf = Csrf::token();
$app->handle('POST', '/login', ['usuario' => 'vis1', 'password' => 'ClaveTest2026!', '_csrf' => $csrf], [], $pdo);
$visDash = $app->handle('GET', '/dashboard', [], ['periodo' => 'mes', 'desde' => '2026-12-01'], $pdo);
assertTrue4($visDash->statusCode === 200 && str_contains($visDash->body, 'chart-daily-production') && !str_contains($visDash->body, '/reportes/nuevo'), 'Visualizador ve dashboard con gráficos en modo solo lectura');

$visApi = $app->handle('GET', '/api/dashboard/analytics', [], ['periodo' => 'mes', 'desde' => '2026-12-01'], $pdo);
$visJson = json_decode($visApi->body, true);
assertTrue4($visApi->statusCode === 200 && ($visJson['data']['current_totals']['viajes_total'] ?? 0) === 30, 'API analytics responde JSON correcto para visualizador');

echo "\nTodas las verificaciones de Etapa 4 (Dashboards y Comparativas) pasaron correctamente.\n";
