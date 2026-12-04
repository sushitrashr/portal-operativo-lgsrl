<?php

declare(strict_types=1);

namespace App;

use App\Auth\AuthService;
use App\Auth\Middleware;
use App\Auth\Roles;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\ReportController;
use App\Support\Database;
use App\Support\Env;
use App\Support\Response;
use App\Support\Session;
use PDO;
use Throwable;

/**
 * Enrutador central de la aplicación.
 * Bloquea rutas privadas sin sesión y aplica RBAC estricto en backend.
 */
final class App
{
    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $query
     * @param array<string, mixed> $files
     */
    public function handle(string $method, string $uriPath, array $post = [], array $query = [], ?PDO $pdoOverride = null, array $files = []): Response
    {
        Env::load();
        date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Lima') ?: 'America/Lima');
        Session::start();

        $path = $this->normalizePath($uriPath);
        $httpMethod = strtoupper($method);

        if ($path === '/health' && $httpMethod === 'GET') {
            return $this->healthCheck();
        }

        if (in_array($path, ['/register', '/registro', '/signup', '/api/register'], true)) {
            return Response::json(['ok' => false, 'error' => 'Registro público deshabilitado.'], 403);
        }

        try {
            $pdo = $pdoOverride ?? Database::connection();
        } catch (Throwable) {
            if ($path === '/' || $path === '/login') {
                return Response::html(Response::render('errors/setup_pending', [
                    'title' => 'Portal Operativo LG SRL — Base de datos pendiente',
                ]), 503);
            }

            return Response::json(['ok' => false, 'error' => 'Servicio temporalmente no disponible.'], 503);
        }

        $auth = new AuthService($pdo);
        $authController = new AuthController($auth);

        // Rutas públicas permitidas (únicamente Login y bloqueo explícito de registro)
        if ($path === '/' && $httpMethod === 'GET') {
            return $auth->check() ? Response::redirect('/dashboard') : Response::redirect('/login');
        }
        if ($path === '/login' && $httpMethod === 'GET') {
            return $authController->showLogin();
        }
        if ($path === '/login' && $httpMethod === 'POST') {
            return $authController->login($post);
        }
        if ($path === '/logout' && $httpMethod === 'POST') {
            if ($guard = Middleware::requireAuth($auth, $path)) {
                return $guard;
            }
            return $authController->logout($post);
        }

        // Rutas privadas autenticadas
        if ($guard = Middleware::requireAuth($auth, $path)) {
            return $guard;
        }

        $dashboardController = new DashboardController($auth, $pdo);
        $adminController = new AdminController($auth, $pdo);
        $reportController = new ReportController($auth, $pdo);

        return match (true) {
            $path === '/dashboard' && $httpMethod === 'GET' => $dashboardController->index($query),
            $path === '/api/dashboard/analytics' && $httpMethod === 'GET' => $dashboardController->apiAnalytics($query),
            $path === '/api/proyectos' && $httpMethod === 'GET' => $adminController->apiProjects(),

            // Rutas exclusivas del rol admin
            $path === '/admin/usuarios' && $httpMethod === 'GET' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->listUsers($query),
            $path === '/admin/usuarios' && $httpMethod === 'POST' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->saveUser($post),
            $path === '/admin/proyectos' && $httpMethod === 'GET' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->listProjects($query),
            $path === '/admin/proyectos' && $httpMethod === 'POST' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->saveProject($post),
            $path === '/admin/proyectos/estado' && $httpMethod === 'POST' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->changeProjectState($post),
            $path === '/admin/equipos' && $httpMethod === 'GET' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->listEquipment($query),
            $path === '/admin/equipos' && $httpMethod === 'POST' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->saveEquipment($post),
            $path === '/api/admin/usuarios' && $httpMethod === 'GET' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->apiAdminUsers(),
            $path === '/api/admin/proyectos/estado' && $httpMethod === 'POST' => Middleware::requireRole($auth, [Roles::ADMIN], $path) ?? $adminController->apiAdminChangeProjectState($post),

            // Reportes diarios e historial operativo
            $path === '/reportes' && $httpMethod === 'GET' => $reportController->index($query),
            $path === '/reportes/ver' && $httpMethod === 'GET' => $reportController->show($query),
            $path === '/api/reportes' && $httpMethod === 'GET' => $reportController->apiList($query),
            $path === '/reportes/nuevo' && $httpMethod === 'GET' => Middleware::requireRole($auth, Roles::fieldReporters(), $path) ?? $reportController->createForm(),
            $path === '/reportes/nuevo' && $httpMethod === 'POST' => Middleware::requireRole($auth, Roles::fieldReporters(), $path) ?? $reportController->store($post, $files),
            $path === '/api/telemetria/preview' && $httpMethod === 'POST' => Middleware::requireRole($auth, Roles::fieldReporters(), $path) ?? $reportController->previewTelemetry($post, $files),

            default => str_starts_with($path, '/api/')
                ? Response::json(['ok' => false, 'error' => 'Ruta API no encontrada.'], 404)
                : Response::html(Response::render('errors/forbidden', [
                    'title' => 'Página no encontrada',
                    'user' => $auth->user(),
                    'message' => 'La ruta solicitada no existe en el portal.',
                ]), 404),
        };
    }

    private function normalizePath(string $uriPath): string
    {
        $parsed = parse_url($uriPath, PHP_URL_PATH);
        $clean = is_string($parsed) ? $parsed : '/';
        if ($clean === '' || $clean === '/index.php') {
            return '/';
        }
        $clean = '/' . ltrim($clean, '/');
        if ($clean !== '/') {
            $clean = rtrim($clean, '/');
        }
        return $clean;
    }

    private function healthCheck(): Response
    {
        $isHttps = (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
            (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        );

        return Response::json([
            'ok' => true,
            'app' => 'Portal Operativo LG SRL',
            'php_version' => PHP_VERSION,
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'https' => $isHttps,
        ], 200);
    }
}
