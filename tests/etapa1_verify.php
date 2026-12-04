<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\App;
use App\Support\Csrf;
use App\Support\Database;

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    // Asegurar array de sesión limpio en modo CLI
    $_SESSION = [];
}

function assertTrue(bool $cond, string $message): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] $message\n");
        exit(1);
    }
    echo "[PASS] $message\n";
}

function createTestDatabase(): PDO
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

    $hash = password_hash('ClaveSegura123!', PASSWORD_BCRYPT);
    $stmt = $pdo->prepare('INSERT INTO usuarios (nombre_completo, usuario, email, password_hash, rol, activo) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute(['Admin LG', 'admin', 'admin@grupolgsrl.com', $hash, 'admin', 1]);
    $stmt->execute(['Supervisor Pajonal', 'sup1', 'sup1@grupolgsrl.com', $hash, 'supervisor', 1]);
    $stmt->execute(['Operador Campo', 'op1', 'op1@grupolgsrl.com', $hash, 'operador', 1]);
    $stmt->execute(['Gerencia Lectura', 'vis1', 'vis1@grupolgsrl.com', $hash, 'visualizador', 1]);
    $stmt->execute(['Usuario Inactivo', 'inactivo', 'inactivo@grupolgsrl.com', $hash, 'supervisor', 0]);

    $pdo->exec("
        INSERT INTO proyectos (nombre, codigo, ubicacion, estado) VALUES
        ('Cantera El Pajonal', 'PRJ-PAJONAL', 'Rioja - San Martín', 'activo'),
        ('Goldfields', 'PRJ-GOLDFIELDS', 'Cajamarca', 'pendiente');

        INSERT INTO usuario_proyectos (usuario_id, proyecto_id) VALUES (2, 1);

        INSERT INTO equipos (proyecto_id, codigo_interno, nombre_modelo, tipo_equipo, activo) VALUES
        (1, 'TR-D8T-01', 'Tractor D8T', 'maquinaria_pesada', 1);
    ");

    return $pdo;
}

$pdo = createTestDatabase();
Database::setConnection($pdo);
$app = new App();

// 1. Usuario sin sesión bloqueado en todas las rutas privadas
$_SESSION = [];
$resRoot = $app->handle('GET', '/', [], [], $pdo);
assertTrue($resRoot->statusCode === 302 && $resRoot->header('Location') === '/login', 'GET / sin sesión redirige a /login');

$resDash = $app->handle('GET', '/dashboard', [], [], $pdo);
assertTrue($resDash->statusCode === 302 && $resDash->header('Location') === '/login', 'GET /dashboard sin sesión bloqueado');

$resAdmin = $app->handle('GET', '/admin/usuarios', [], [], $pdo);
assertTrue($resAdmin->statusCode === 302 && $resAdmin->header('Location') === '/login', 'GET /admin/usuarios sin sesión bloqueado');

$resApiPriv = $app->handle('GET', '/api/proyectos', [], [], $pdo);
assertTrue($resApiPriv->statusCode === 401, 'GET /api/proyectos sin sesión devuelve 401');

$resApiAdmin = $app->handle('POST', '/api/admin/proyectos/estado', [], [], $pdo);
assertTrue($resApiAdmin->statusCode === 401, 'POST /api/admin/proyectos/estado sin sesión devuelve 401');

// 2. Registro público deshabilitado
$resReg = $app->handle('GET', '/register', [], [], $pdo);
assertTrue($resReg->statusCode === 403, 'GET /register bloqueado (403)');
$resRegApi = $app->handle('POST', '/api/register', [], [], $pdo);
assertTrue($resRegApi->statusCode === 403, 'POST /api/register bloqueado (403)');

$resLoginView = $app->handle('GET', '/login', [], [], $pdo);
assertTrue($resLoginView->statusCode === 200 && !str_contains($resLoginView->body, '/register'), 'GET /login carga sin enlace de registro público');

// 3. CSRF y credenciales inválidas / usuario inactivo
$resBadCsrf = $app->handle('POST', '/login', ['usuario' => 'admin', 'password' => 'ClaveSegura123!', '_csrf' => 'invalido'], [], $pdo);
assertTrue($resBadCsrf->statusCode === 302 && empty($_SESSION['auth_user']), 'POST /login con CSRF inválido rechazado');

$csrf = Csrf::token();
$resBadPass = $app->handle('POST', '/login', ['usuario' => 'admin', 'password' => 'WrongPass', '_csrf' => $csrf], [], $pdo);
assertTrue($resBadPass->statusCode === 302 && empty($_SESSION['auth_user']), 'POST /login con contraseña incorrecta rechazado');

$csrf = Csrf::token();
$resInactive = $app->handle('POST', '/login', ['usuario' => 'inactivo', 'password' => 'ClaveSegura123!', '_csrf' => $csrf], [], $pdo);
assertTrue($resInactive->statusCode === 302 && empty($_SESSION['auth_user']), 'POST /login con usuario inactivo rechazado');

// 4. Login válido como admin y acceso completo
$csrf = Csrf::token();
$resAdminLogin = $app->handle('POST', '/login', ['usuario' => 'admin', 'password' => 'ClaveSegura123!', '_csrf' => $csrf], [], $pdo);
assertTrue($resAdminLogin->statusCode === 302 && $resAdminLogin->header('Location') === '/dashboard', 'Login válido como admin redirige a /dashboard');
assertTrue($app->handle('GET', '/dashboard', [], [], $pdo)->statusCode === 200, 'Admin accede a /dashboard (200)');
assertTrue($app->handle('GET', '/admin/usuarios', [], [], $pdo)->statusCode === 200, 'Admin accede a /admin/usuarios (200)');
assertTrue($app->handle('GET', '/admin/proyectos', [], [], $pdo)->statusCode === 200, 'Admin accede a /admin/proyectos (200)');
$csrfAdminApi = Csrf::token();
assertTrue($app->handle('POST', '/api/admin/proyectos/estado', ['proyecto_id' => 1, 'estado' => 'activo', '_csrf' => $csrfAdminApi], [], $pdo)->statusCode === 200, 'Admin puede invocar cambio de estado de proyecto (200)');

// Logout
$csrf = Csrf::token();
$resLogout = $app->handle('POST', '/logout', ['_csrf' => $csrf], [], $pdo);
assertTrue($resLogout->statusCode === 302 && empty($_SESSION['auth_user']), 'Logout limpia la sesión');

// 5. Rol supervisor: accede a dashboard, reportes y solo sus proyectos asignados; bloqueado en /admin/*
$csrf = Csrf::token();
$app->handle('POST', '/login', ['usuario' => 'sup1', 'password' => 'ClaveSegura123!', '_csrf' => $csrf], [], $pdo);
assertTrue($app->handle('GET', '/dashboard', [], [], $pdo)->statusCode === 200, 'Supervisor accede a /dashboard (200)');
assertTrue($app->handle('GET', '/reportes/nuevo', [], [], $pdo)->statusCode === 200, 'Supervisor accede a /reportes/nuevo (200)');
assertTrue($app->handle('GET', '/admin/usuarios', [], [], $pdo)->statusCode === 403, 'Supervisor bloqueado en /admin/usuarios (403)');
assertTrue($app->handle('POST', '/api/admin/proyectos/estado', [], [], $pdo)->statusCode === 403, 'Supervisor bloqueado al intentar cambiar estado de proyecto (403)');

$resSupProjects = $app->handle('GET', '/api/proyectos', [], [], $pdo);
$supPayload = json_decode($resSupProjects->body, true);
assertTrue(is_array($supPayload) && count($supPayload['proyectos']) === 1 && $supPayload['proyectos'][0]['codigo'] === 'PRJ-PAJONAL', 'Supervisor solo ve su proyecto asignado (PRJ-PAJONAL)');

// 6. Rol visualizador: solo lectura; bloqueado en /reportes/nuevo y /admin/*
$_SESSION = [];
$csrf = Csrf::token();
$app->handle('POST', '/login', ['usuario' => 'vis1', 'password' => 'ClaveSegura123!', '_csrf' => $csrf], [], $pdo);
assertTrue($app->handle('GET', '/dashboard', [], [], $pdo)->statusCode === 200, 'Visualizador accede a /dashboard (200)');
assertTrue($app->handle('GET', '/reportes/nuevo', [], [], $pdo)->statusCode === 403, 'Visualizador bloqueado en /reportes/nuevo (403)');
assertTrue($app->handle('GET', '/admin/usuarios', [], [], $pdo)->statusCode === 403, 'Visualizador bloqueado en /admin/usuarios (403)');
assertTrue($app->handle('GET', '/api/admin/usuarios', [], [], $pdo)->statusCode === 403, 'Visualizador bloqueado en /api/admin/usuarios (403)');

// 7. Desactivar usuario en caliente invalida su sesión existente
$pdo->exec("UPDATE usuarios SET activo = 0 WHERE usuario = 'vis1'");
$resAfterDeactivate = $app->handle('GET', '/dashboard', [], [], $pdo);
assertTrue($resAfterDeactivate->statusCode === 302 && $resAfterDeactivate->header('Location') === '/login', 'Usuario desactivado en caliente queda bloqueado en su siguiente petición');

echo "\nTodas las verificaciones de Etapa 1 (Autenticación + RBAC) pasaron correctamente.\n";
