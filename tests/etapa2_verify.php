<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\App;
use App\Support\Csrf;
use App\Support\Database;

$_SESSION = [];

function assertTrue2(bool $cond, string $message): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] $message\n");
        exit(1);
    }
    echo "[PASS] $message\n";
}

function createEtapa2Db(): PDO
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
        CREATE TABLE reportes_produccion (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            proyecto_id INTEGER NOT NULL,
            equipo_id INTEGER NOT NULL,
            fecha_reporte TEXT NOT NULL,
            ciclo_semana TEXT NULL,
            horas_operacion REAL NULL,
            viajes INTEGER NULL,
            toneladas_abastecidas REAL NULL,
            porcentaje_humedad REAL NULL,
            archivo_telemetria_id INTEGER NULL
        );
    ');

    $hash = password_hash('AdminPass2026!', PASSWORD_BCRYPT);
    $stmt = $pdo->prepare('INSERT INTO usuarios (nombre_completo, usuario, email, password_hash, rol, activo) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute(['Admin LG', 'admin', 'admin@grupolgsrl.com', $hash, 'admin', 1]);
    $stmt->execute(['Operador Base', 'opbase', 'op@grupolgsrl.com', $hash, 'operador', 1]);

    $pdo->exec("
        INSERT INTO proyectos (nombre, codigo, ubicacion, estado, creado_por) VALUES
        ('Cantera El Pajonal', 'PRJ-PAJONAL', 'Rioja - San Martín', 'activo', 1),
        ('Rioja', 'PRJ-RIOJA', 'Rioja - San Martín', 'pendiente', 1);
    ");

    return $pdo;
}

$pdo = createEtapa2Db();
Database::setConnection($pdo);
$app = new App();

// Login admin
$csrf = Csrf::token();
$app->handle('POST', '/login', ['usuario' => 'admin', 'password' => 'AdminPass2026!', '_csrf' => $csrf], [], $pdo);

// 1. Admin crea nuevo usuario supervisor asignado solo a proyecto 1
$csrf = Csrf::token();
$resCreateUser = $app->handle('POST', '/admin/usuarios', [
    '_csrf' => $csrf,
    'nombre_completo' => 'Supervisor Rioja',
    'usuario' => 'sup_rioja',
    'email' => 'sup_rioja@grupolgsrl.com',
    'rol' => 'supervisor',
    'password' => 'SuperPass2026!',
    'proyecto_ids' => ['1'],
    'activo' => '1',
], [], $pdo);
assertTrue2($resCreateUser->statusCode === 302, 'Admin crea usuario supervisor correctamente');

$newUserId = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'sup_rioja'")->fetchColumn();
assertTrue2($newUserId > 0, 'Usuario sup_rioja persistido en BD');

$assignedCount = (int) $pdo->query("SELECT COUNT(*) FROM usuario_proyectos WHERE usuario_id = $newUserId")->fetchColumn();
assertTrue2($assignedCount === 1, 'Asignación en usuario_proyectos persistida');

// Admin no puede desactivarse ni quitarse rol admin a sí mismo
$csrf = Csrf::token();
$app->handle('POST', '/admin/usuarios', [
    '_csrf' => $csrf,
    'id' => '1',
    'nombre_completo' => 'Admin LG',
    'usuario' => 'admin',
    'email' => 'admin@grupolgsrl.com',
    'rol' => 'visualizador',
    'activo' => '0',
], [], $pdo);
$adminStillActive = $pdo->query("SELECT rol, activo FROM usuarios WHERE id = 1")->fetch();
assertTrue2($adminStillActive['rol'] === 'admin' && (int) $adminStillActive['activo'] === 1, 'Admin no puede quitarse rol ni desactivarse a sí mismo');

// 2. Admin crea y edita proyecto + cambia estado
$csrf = Csrf::token();
$app->handle('POST', '/admin/proyectos', [
    '_csrf' => $csrf,
    'nombre' => 'Goldfields Fase 2',
    'codigo' => 'prj-gf2',
    'ubicacion' => 'Cajamarca',
    'estado' => 'pendiente',
    'fecha_inicio' => '2026-03-01',
    'fecha_fin_estimada' => '2026-09-30',
], [], $pdo);
$prjRow = $pdo->query("SELECT id, codigo, estado FROM proyectos WHERE codigo = 'PRJ-GF2'")->fetch();
assertTrue2($prjRow !== false && $prjRow['estado'] === 'pendiente', 'Proyecto PRJ-GF2 creado en estado pendiente');

$csrf = Csrf::token();
$app->handle('POST', '/admin/proyectos/estado', [
    '_csrf' => $csrf,
    'proyecto_id' => (string) $prjRow['id'],
    'estado' => 'activo',
], [], $pdo);
$newState = $pdo->query("SELECT estado FROM proyectos WHERE id = " . (int) $prjRow['id'])->fetchColumn();
assertTrue2($newState === 'activo', 'Estado del proyecto cambiado a activo por admin');

// 3. Admin crea y edita equipo del catálogo
$csrf = Csrf::token();
$app->handle('POST', '/admin/equipos', [
    '_csrf' => $csrf,
    'codigo_interno' => 'rt-014',
    'nombre_modelo' => 'Excavadora 326',
    'tipo_equipo' => 'maquinaria_pesada',
    'proyecto_id' => (string) $prjRow['id'],
    'requiere_telemetria' => '1',
    'activo' => '1',
], [], $pdo);
$eqRow = $pdo->query("SELECT id, codigo_interno, activo FROM equipos WHERE codigo_interno = 'RT-014'")->fetch();
assertTrue2($eqRow !== false && (int) $eqRow['activo'] === 1, 'Equipo RT-014 creado correctamente');

$csrf = Csrf::token();
$app->handle('POST', '/admin/equipos', [
    '_csrf' => $csrf,
    'id' => (string) $eqRow['id'],
    'codigo_interno' => 'RT-014',
    'nombre_modelo' => 'Excavadora 326D',
    'tipo_equipo' => 'maquinaria_pesada',
    'proyecto_id' => '',
], [], $pdo);
$eqUpdated = $pdo->query("SELECT nombre_modelo, proyecto_id, activo FROM equipos WHERE id = " . (int) $eqRow['id'])->fetch();
assertTrue2($eqUpdated['nombre_modelo'] === 'Excavadora 326D' && $eqUpdated['proyecto_id'] === null && (int) $eqUpdated['activo'] === 0, 'Equipo RT-014 actualizado correctamente');

// 4. Nuevo supervisor inicia sesión: solo ve proyecto 1 y está bloqueado en todo POST /admin/*
$_SESSION = [];
$csrf = Csrf::token();
$app->handle('POST', '/login', ['usuario' => 'sup_rioja', 'password' => 'SuperPass2026!', '_csrf' => $csrf], [], $pdo);
assertTrue2($app->handle('GET', '/dashboard', [], [], $pdo)->statusCode === 200, 'Nuevo supervisor inicia sesión correctamente');

$csrf = Csrf::token();
assertTrue2($app->handle('POST', '/admin/usuarios', ['_csrf' => $csrf, 'nombre_completo' => 'Hack'], [], $pdo)->statusCode === 403, 'Supervisor bloqueado en POST /admin/usuarios (403)');
assertTrue2($app->handle('POST', '/admin/proyectos', ['_csrf' => $csrf, 'nombre' => 'Hack'], [], $pdo)->statusCode === 403, 'Supervisor bloqueado en POST /admin/proyectos (403)');
assertTrue2($app->handle('POST', '/admin/proyectos/estado', ['_csrf' => $csrf, 'proyecto_id' => '1', 'estado' => 'cerrado'], [], $pdo)->statusCode === 403, 'Supervisor bloqueado en POST /admin/proyectos/estado (403)');
assertTrue2($app->handle('POST', '/admin/equipos', ['_csrf' => $csrf, 'codigo_interno' => 'HACK'], [], $pdo)->statusCode === 403, 'Supervisor bloqueado en POST /admin/equipos (403)');

echo "\nTodas las verificaciones de Etapa 2 (Módulos Admin) pasaron correctamente.\n";
