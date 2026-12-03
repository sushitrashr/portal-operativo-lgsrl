<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthService;
use App\Support\Response;
use PDO;

/**
 * Rutas base administrativas y APIs protegidas por RBAC (se completan en Etapa 2 y Etapa 3).
 */
final class AdminController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly PDO $pdo
    ) {
    }

    public function listUsers(): Response
    {
        $users = $this->pdo->query(
            'SELECT id, nombre_completo, usuario, email, rol, activo, ultimo_acceso
             FROM usuarios
             ORDER BY id ASC'
        )->fetchAll();

        $html = Response::render('admin/section_stub', [
            'title' => 'Gestión de Usuarios — Admin',
            'user' => $this->auth->user(),
            'heading' => 'Gestión de Usuarios (Solo Admin)',
            'description' => 'Acceso autorizado como administrador. En la Etapa 2 se habilitará el alta, edición y asignación de proyectos.',
            'items' => array_map(static fn (array $u): string => sprintf(
                '%s (@%s) — Rol: %s [%s]',
                $u['nombre_completo'],
                $u['usuario'],
                $u['rol'],
                ((int) $u['activo'] === 1) ? 'Activo' : 'Inactivo'
            ), $users),
        ]);

        return Response::html($html, 200);
    }

    public function listProjects(): Response
    {
        $projects = $this->pdo->query(
            'SELECT id, codigo, nombre, ubicacion, estado
             FROM proyectos
             ORDER BY id ASC'
        )->fetchAll();

        $html = Response::render('admin/section_stub', [
            'title' => 'Gestión de Proyectos — Admin',
            'user' => $this->auth->user(),
            'heading' => 'Proyectos y Estados (Solo Admin)',
            'description' => 'Solo el rol admin puede crear proyectos o cambiar su estado (activo, pendiente, pausado, cerrado).',
            'items' => array_map(static fn (array $p): string => sprintf(
                '[%s] %s (%s) — Estado: %s',
                $p['codigo'],
                $p['nombre'],
                $p['ubicacion'],
                $p['estado']
            ), $projects),
        ]);

        return Response::html($html, 200);
    }

    public function listEquipment(): Response
    {
        $equipment = $this->pdo->query(
            'SELECT codigo_interno, nombre_modelo, tipo_equipo, activo
             FROM equipos
             ORDER BY id ASC'
        )->fetchAll();

        $html = Response::render('admin/section_stub', [
            'title' => 'Catálogo de Equipos — Admin',
            'user' => $this->auth->user(),
            'heading' => 'Catálogo de Equipos (Solo Admin)',
            'description' => 'Catálogo operativo de maquinaria pesada, transporte, chancado y equipos auxiliares.',
            'items' => array_map(static fn (array $e): string => sprintf(
                '%s — %s (%s)',
                $e['codigo_interno'],
                $e['nombre_modelo'],
                $e['tipo_equipo']
            ), $equipment),
        ]);

        return Response::html($html, 200);
    }

    public function apiProjects(): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::json(['ok' => false, 'error' => 'Sesión requerida'], 401);
        }

        if ($user['rol'] === 'admin' || $user['rol'] === 'visualizador') {
            $rows = $this->pdo->query(
                'SELECT id, codigo, nombre, ubicacion, estado FROM proyectos ORDER BY id ASC'
            )->fetchAll();
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT p.id, p.codigo, p.nombre, p.ubicacion, p.estado
                 FROM proyectos p
                 INNER JOIN usuario_proyectos up ON up.proyecto_id = p.id
                 WHERE up.usuario_id = :uid
                 ORDER BY p.id ASC'
            );
            $stmt->execute([':uid' => (int) $user['id']]);
            $rows = $stmt->fetchAll();
        }

        return Response::json(['ok' => true, 'proyectos' => $rows], 200);
    }

    public function apiAdminUsers(): Response
    {
        $rows = $this->pdo->query(
            'SELECT id, nombre_completo, usuario, email, rol, activo FROM usuarios ORDER BY id ASC'
        )->fetchAll();

        return Response::json(['ok' => true, 'usuarios' => $rows], 200);
    }

    public function apiAdminChangeProjectState(): Response
    {
        return Response::json([
            'ok' => true,
            'message' => 'Autorización de cambio de estado validada para rol admin.',
        ], 200);
    }
}
