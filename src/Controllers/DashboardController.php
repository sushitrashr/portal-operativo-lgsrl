<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthService;
use App\Auth\Roles;
use App\Support\Response;
use PDO;

/**
 * Panel principal operativo autenticado (Etapa 1: resumen de roles y estado de base de datos).
 */
final class DashboardController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly PDO $pdo
    ) {
    }

    public function index(): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $stats = [
            'proyectos_activos' => 0,
            'proyectos_totales' => 0,
            'equipos_activos' => 0,
            'reportes_totales' => 0,
        ];

        $stats['proyectos_totales'] = (int) $this->pdo->query('SELECT COUNT(*) FROM proyectos')->fetchColumn();
        $stats['proyectos_activos'] = (int) $this->pdo->query("SELECT COUNT(*) FROM proyectos WHERE estado = 'activo'")->fetchColumn();
        $stats['equipos_activos'] = (int) $this->pdo->query('SELECT COUNT(*) FROM equipos WHERE activo = 1')->fetchColumn();
        $stats['reportes_totales'] = (int) $this->pdo->query('SELECT COUNT(*) FROM reportes_produccion')->fetchColumn();

        $html = Response::render('dashboard/index', [
            'title' => 'Dashboard Operativo — Grupo LG SRL',
            'user' => $user,
            'roleLabel' => Roles::label((string) $user['rol']),
            'isAdmin' => $user['rol'] === Roles::ADMIN,
            'canReport' => in_array((string) $user['rol'], Roles::fieldReporters(), true),
            'stats' => $stats,
        ]);

        return Response::html($html, 200);
    }
}
