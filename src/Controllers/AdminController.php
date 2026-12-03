<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Admin\AdminService;
use App\Auth\AuthService;
use App\Auth\Roles;
use App\Support\Csrf;
use App\Support\Response;
use App\Support\Session;
use PDO;

/**
 * Controlador de administración exclusiva para rol admin:
 * usuarios/asignaciones, proyectos/estados y catálogo de equipos.
 */
final class AdminController
{
    private AdminService $service;

    public function __construct(
        private readonly AuthService $auth,
        private readonly PDO $pdo
    ) {
        $this->service = new AdminService($pdo);
    }

    /** @param array<string, mixed> $query */
    public function listUsers(array $query = []): Response
    {
        $editId = (int) ($query['edit'] ?? 0);
        $editUser = $editId > 0 ? $this->service->findUser($editId) : null;

        $html = Response::render('admin/usuarios', [
            'title' => 'Gestión de Usuarios — Admin LG SRL',
            'user' => $this->auth->user(),
            'users' => $this->service->listUsers(),
            'projects' => $this->service->listProjects(),
            'roles' => Roles::all(),
            'editUser' => $editUser,
            'error' => Session::pullFlash('error'),
            'info' => Session::pullFlash('info'),
        ]);

        return Response::html($html, 200);
    }

    /** @param array<string, mixed> $post */
    public function saveUser(array $post): Response
    {
        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            Session::flash('error', 'Token de seguridad inválido.');
            return Response::redirect('/admin/usuarios');
        }

        $currentUser = $this->auth->user();
        $adminId = (int) ($currentUser['id'] ?? 0);
        $editId = (int) ($post['id'] ?? 0);

        $result = $editId > 0
            ? $this->service->updateUser($editId, $post, $adminId)
            : $this->service->createUser($post, $adminId);

        Session::flash($result['ok'] ? 'info' : 'error', $result['message']);
        return Response::redirect('/admin/usuarios' . (!$result['ok'] && $editId > 0 ? '?edit=' . $editId : ''));
    }

    /** @param array<string, mixed> $query */
    public function listProjects(array $query = []): Response
    {
        $editId = (int) ($query['edit'] ?? 0);
        $editProject = $editId > 0 ? $this->service->findProject($editId) : null;

        $html = Response::render('admin/proyectos', [
            'title' => 'Gestión de Proyectos — Admin LG SRL',
            'user' => $this->auth->user(),
            'projects' => $this->service->listProjects(),
            'states' => AdminService::PROJECT_STATES,
            'editProject' => $editProject,
            'error' => Session::pullFlash('error'),
            'info' => Session::pullFlash('info'),
        ]);

        return Response::html($html, 200);
    }

    /** @param array<string, mixed> $post */
    public function saveProject(array $post): Response
    {
        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            Session::flash('error', 'Token de seguridad inválido.');
            return Response::redirect('/admin/proyectos');
        }

        $currentUser = $this->auth->user();
        $adminId = (int) ($currentUser['id'] ?? 0);
        $editId = (int) ($post['id'] ?? 0);

        $result = $editId > 0
            ? $this->service->updateProject($editId, $post)
            : $this->service->createProject($post, $adminId);

        Session::flash($result['ok'] ? 'info' : 'error', $result['message']);
        return Response::redirect('/admin/proyectos' . (!$result['ok'] && $editId > 0 ? '?edit=' . $editId : ''));
    }

    /** @param array<string, mixed> $post */
    public function changeProjectState(array $post): Response
    {
        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            Session::flash('error', 'Token de seguridad inválido.');
            return Response::redirect('/admin/proyectos');
        }

        $projectId = (int) ($post['proyecto_id'] ?? 0);
        $estado = (string) ($post['estado'] ?? '');
        $result = $this->service->changeProjectState($projectId, $estado);

        Session::flash($result['ok'] ? 'info' : 'error', $result['message']);
        return Response::redirect('/admin/proyectos');
    }

    /** @param array<string, mixed> $query */
    public function listEquipment(array $query = []): Response
    {
        $editId = (int) ($query['edit'] ?? 0);
        $editEquipment = $editId > 0 ? $this->service->findEquipment($editId) : null;

        $html = Response::render('admin/equipos', [
            'title' => 'Catálogo de Equipos — Admin LG SRL',
            'user' => $this->auth->user(),
            'equipment' => $this->service->listEquipment(),
            'projects' => $this->service->listProjects(),
            'types' => AdminService::EQUIPMENT_TYPES,
            'editEquipment' => $editEquipment,
            'error' => Session::pullFlash('error'),
            'info' => Session::pullFlash('info'),
        ]);

        return Response::html($html, 200);
    }

    /** @param array<string, mixed> $post */
    public function saveEquipment(array $post): Response
    {
        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            Session::flash('error', 'Token de seguridad inválido.');
            return Response::redirect('/admin/equipos');
        }

        $editId = (int) ($post['id'] ?? 0);
        $result = $editId > 0
            ? $this->service->updateEquipment($editId, $post)
            : $this->service->createEquipment($post);

        Session::flash($result['ok'] ? 'info' : 'error', $result['message']);
        return Response::redirect('/admin/equipos' . (!$result['ok'] && $editId > 0 ? '?edit=' . $editId : ''));
    }

    public function apiProjects(): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::json(['ok' => false, 'error' => 'Sesión requerida'], 401);
        }

        if ($user['rol'] === Roles::ADMIN || $user['rol'] === Roles::VISUALIZADOR) {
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

    /** @param array<string, mixed> $post */
    public function apiAdminChangeProjectState(array $post): Response
    {
        $projectId = (int) ($post['proyecto_id'] ?? 0);
        $estado = (string) ($post['estado'] ?? '');

        if ($projectId <= 0 || $estado === '') {
            return Response::json([
                'ok' => false,
                'error' => 'Indica proyecto_id y estado válido.',
            ], 422);
        }

        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            return Response::json(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
        }

        $result = $this->service->changeProjectState($projectId, $estado);
        return Response::json($result, $result['ok'] ? 200 : 422);
    }
}
