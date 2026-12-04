<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Analytics\DashboardService;
use App\Auth\AuthService;
use App\Auth\Roles;
use App\Support\Response;
use PDO;

/**
 * Panel principal operativo y comparativo por día, ciclo (2–3 semanas) y mes.
 */
final class DashboardController
{
    private DashboardService $analytics;

    public function __construct(
        private readonly AuthService $auth,
        private readonly PDO $pdo
    ) {
        $this->analytics = new DashboardService($pdo);
    }

    /** @param array<string, mixed> $query */
    public function index(array $query = []): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $data = $this->analytics->getAnalytics($user, $query);

        $html = Response::render('dashboard/index', [
            'title' => 'Dashboard Operativo — Grupo LG SRL',
            'user' => $user,
            'roleLabel' => Roles::label((string) $user['rol']),
            'isAdmin' => $user['rol'] === Roles::ADMIN,
            'canReport' => in_array((string) $user['rol'], Roles::fieldReporters(), true),
            'analytics' => $data,
        ]);

        return Response::html($html, 200);
    }

    /** @param array<string, mixed> $query */
    public function apiAnalytics(array $query = []): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::json(['ok' => false, 'error' => 'Sesión requerida'], 401);
        }

        $data = $this->analytics->getAnalytics($user, $query);
        return Response::json(['ok' => true, 'data' => $data], 200);
    }
}
