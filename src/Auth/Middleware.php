<?php

declare(strict_types=1);

namespace App\Auth;

use App\Support\Response;

/**
 * Middleware de seguridad: bloqueo sin sesión y validación estricta de roles en backend.
 */
final class Middleware
{
    public static function requireAuth(AuthService $auth, string $path): ?Response
    {
        if ($auth->check()) {
            return null;
        }

        if (str_starts_with($path, '/api/')) {
            return Response::json([
                'ok' => false,
                'error' => 'Sesión no iniciada. Acceso bloqueado.',
            ], 401);
        }

        return Response::redirect('/login');
    }

    /** @param list<string> $allowedRoles */
    public static function requireRole(AuthService $auth, array $allowedRoles, string $path): ?Response
    {
        $authGuard = self::requireAuth($auth, $path);
        if ($authGuard !== null) {
            return $authGuard;
        }

        $user = $auth->user();
        $role = (string) ($user['rol'] ?? '');

        if (in_array($role, $allowedRoles, true)) {
            return null;
        }

        if (str_starts_with($path, '/api/')) {
            return Response::json([
                'ok' => false,
                'error' => 'Permisos insuficientes para ejecutar esta acción.',
            ], 403);
        }

        $html = Response::render('errors/forbidden', [
            'title' => 'Acceso denegado',
            'user' => $user,
            'message' => 'Tu rol (' . Roles::label($role) . ') no tiene permisos para acceder a esta sección.',
        ]);

        return Response::html($html, 403);
    }
}
