<?php

declare(strict_types=1);

use App\Support\Response;

ob_start();
?>
<main class="container">
    <section class="card" style="margin-bottom:1.5rem;">
        <h1 style="margin-bottom:0.35rem;">Bienvenido, <?= Response::e((string) $user['nombre_completo']) ?></h1>
        <p class="subtitle" style="margin-bottom:0;">
            Perfil activo: <strong><?= Response::e((string) $roleLabel) ?></strong>.
            Este portal muestra exclusivamente métricas operativas y de producción.
        </p>
    </section>

    <section class="grid-kpi" aria-label="Resumen operativo">
        <div class="kpi-card">
            <div class="kpi-label">Proyectos Activos</div>
            <div class="kpi-value"><?= (int) $stats['proyectos_activos'] ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Proyectos Totales</div>
            <div class="kpi-value"><?= (int) $stats['proyectos_totales'] ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Equipos Operativos</div>
            <div class="kpi-value"><?= (int) $stats['equipos_activos'] ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Reportes Registrados</div>
            <div class="kpi-value"><?= (int) $stats['reportes_totales'] ?></div>
        </div>
    </section>

    <section class="card">
        <h2>Permisos habilitados para tu rol</h2>
        <ul class="list-clean">
            <?php if ($isAdmin): ?>
                <li>Administración de usuarios y asignación de proyectos (<a href="/admin/usuarios">Ir a Usuarios</a>).</li>
                <li>Creación y cambio de estado de proyectos (<a href="/admin/proyectos">Ir a Proyectos</a>).</li>
                <li>Gestión del catálogo de equipos y maquinaria (<a href="/admin/equipos">Ir a Equipos</a>).</li>
            <?php endif; ?>
            <?php if ($canReport): ?>
                <li>Registro de reportes diarios manuales con carga opcional de telemetría .csv / .xlsx (<a href="/reportes/nuevo">Nuevo Reporte</a>).</li>
            <?php else: ?>
                <li>Consulta en modo solo lectura de indicadores operativos y comparativas por día, ciclo y mes.</li>
            <?php endif; ?>
        </ul>
    </section>
</main>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
