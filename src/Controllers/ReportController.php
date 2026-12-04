<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthService;
use App\Auth\Roles;
use App\Reports\ReportService;
use App\Support\Csrf;
use App\Support\Response;
use App\Support\Session;
use App\Telemetry\TelemetryService;
use PDO;

/**
 * Controlador de reportes diarios manuales, carga opcional CSV/XLSX e historial operativo.
 */
final class ReportController
{
    private ReportService $reports;
    private TelemetryService $telemetry;

    public function __construct(
        private readonly AuthService $auth,
        private readonly PDO $pdo
    ) {
        $this->telemetry = new TelemetryService($pdo);
        $this->reports = new ReportService($pdo, $this->telemetry);
    }

    /** @param array<string, mixed> $query */
    public function index(array $query = []): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $filters = [
            'proyecto_id' => $query['proyecto_id'] ?? '',
            'equipo_id' => $query['equipo_id'] ?? '',
            'desde' => $query['desde'] ?? '',
            'hasta' => $query['hasta'] ?? '',
            'origen' => $query['origen'] ?? '',
        ];

        $html = Response::render('reports/index', [
            'title' => 'Historial de Reportes — LG SRL',
            'user' => $user,
            'canReport' => in_array((string) $user['rol'], Roles::fieldReporters(), true),
            'projects' => $this->reports->accessibleProjectsForUser($user),
            'equipment' => $this->reports->activeEquipment(),
            'reports' => $this->reports->listReports($user, $filters),
            'filters' => $filters,
            'error' => Session::pullFlash('error'),
            'info' => Session::pullFlash('info'),
        ]);

        return Response::html($html, 200);
    }

    public function createForm(): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $html = Response::render('reports/create', [
            'title' => 'Nuevo Reporte Diario — LG SRL',
            'user' => $user,
            'projects' => $this->reports->activeProjectsForUser($user),
            'equipment' => $this->reports->activeEquipment(),
            'today' => date('Y-m-d'),
            'defaultCycle' => date('Y') . '-S' . date('W'),
            'error' => Session::pullFlash('error'),
            'info' => Session::pullFlash('info'),
        ]);

        return Response::html($html, 200);
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     */
    public function store(array $post, array $files = []): Response
    {
        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            Session::flash('error', 'Token de seguridad inválido.');
            return Response::redirect('/reportes/nuevo');
        }

        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $fileEntry = isset($files['archivo_telemetria']) && is_array($files['archivo_telemetria'])
            ? $files['archivo_telemetria']
            : null;

        $result = $this->reports->createDailyReport($post, $fileEntry, $user);

        Session::flash($result['ok'] ? 'info' : 'error', $result['message']);
        if ($result['ok']) {
            return Response::redirect('/reportes');
        }

        return Response::redirect('/reportes/nuevo');
    }

    /** @param array<string, mixed> $query */
    public function show(array $query = []): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $id = (int) ($query['id'] ?? 0);
        $report = $id > 0 ? $this->reports->findReportForUser($id, $user) : null;
        if ($report === null) {
            $html = Response::render('errors/forbidden', [
                'title' => 'Reporte no disponible',
                'user' => $user,
                'message' => 'El reporte solicitado no existe o no pertenece a tus proyectos asignados.',
            ]);
            return Response::html($html, 404);
        }

        $html = Response::render('reports/show', [
            'title' => 'Reporte Diario #' . $id . ' — LG SRL',
            'user' => $user,
            'report' => $report,
        ]);

        return Response::html($html, 200);
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     */
    public function previewTelemetry(array $post, array $files = []): Response
    {
        if (!Csrf::verify(isset($post['_csrf']) ? (string) $post['_csrf'] : null)) {
            return Response::json(['ok' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $fileEntry = isset($files['archivo_telemetria']) && is_array($files['archivo_telemetria'])
            ? $files['archivo_telemetria']
            : null;

        if ($fileEntry === null) {
            return Response::json(['ok' => false, 'message' => 'Selecciona un archivo .csv o .xlsx para analizar.'], 422);
        }

        $result = $this->telemetry->parseUploadedFile($fileEntry);
        return Response::json($result, $result['ok'] ? 200 : 422);
    }

    /** @param array<string, mixed> $query */
    public function apiList(array $query = []): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::json(['ok' => false, 'error' => 'Sesión requerida'], 401);
        }

        $rows = $this->reports->listReports($user, $query);
        return Response::json(['ok' => true, 'reportes' => $rows], 200);
    }
}
