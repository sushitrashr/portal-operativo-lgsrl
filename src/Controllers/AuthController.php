<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthService;
use App\Support\Csrf;
use App\Support\Response;
use App\Support\Session;

/**
 * Controlador de inicio y cierre de sesión (registro público deshabilitado).
 */
final class AuthController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function showLogin(): Response
    {
        if ($this->auth->check()) {
            return Response::redirect('/dashboard');
        }

        $html = Response::render('auth/login', [
            'title' => 'Iniciar Sesión — Portal Operativo LG SRL',
            'error' => Session::pullFlash('error'),
            'info' => Session::pullFlash('info'),
        ]);

        return Response::html($html, 200);
    }

    /** @param array<string, mixed> $post */
    public function login(array $post): Response
    {
        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            Session::flash('error', 'Token de seguridad inválido o expirado. Intenta nuevamente.');
            return Response::redirect('/login');
        }

        $identifier = (string) ($post['usuario'] ?? '');
        $password = (string) ($post['password'] ?? '');

        $result = $this->auth->attempt($identifier, $password);
        if (!$result['ok']) {
            Session::flash('error', $result['message']);
            return Response::redirect('/login');
        }

        return Response::redirect('/dashboard');
    }

    /** @param array<string, mixed> $post */
    public function logout(array $post): Response
    {
        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            return Response::html('Token CSRF inválido.', 403);
        }

        $this->auth->logout();
        Session::flash('info', 'Sesión cerrada correctamente.');
        return Response::redirect('/login');
    }

    public function denyPublicRegistration(string $path): Response
    {
        if (str_starts_with($path, '/api/')) {
            return Response::json([
                'ok' => false,
                'error' => 'El registro público está deshabilitado. Solo el administrador crea cuentas.',
            ], 403);
        }

        $html = Response::render('errors/forbidden', [
            'title' => 'Registro deshabilitado',
            'user' => null,
            'message' => 'El registro público no está habilitado. Solicita tus credenciales al administrador del portal.',
        ]);

        return Response::html($html, 403);
    }
}
