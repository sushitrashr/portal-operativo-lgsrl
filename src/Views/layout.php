<?php

declare(strict_types=1);

use App\Auth\Roles;
use App\Support\Csrf;
use App\Support\Response;

$user = $user ?? null;
$title = $title ?? 'Portal Operativo LG SRL';
$content = $content ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Response::e((string) $title) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<?php if (is_array($user)): ?>
    <header class="topbar">
        <div class="brand">
            <span class="brand-mark">LG</span>
            <span>Portal Operativo — Grupo LG SRL</span>
        </div>

        <nav class="nav-links" aria-label="Navegación principal">
            <a href="/dashboard">Dashboard</a>
            <a href="/reportes">Reportes</a>
            <?php if (in_array((string) $user['rol'], Roles::fieldReporters(), true)): ?>
                <a href="/reportes/nuevo">Nuevo Reporte</a>
            <?php endif; ?>
            <?php if ($user['rol'] === Roles::ADMIN): ?>
                <a href="/admin/usuarios">Usuarios</a>
                <a href="/admin/proyectos">Proyectos</a>
                <a href="/admin/equipos">Equipos</a>
            <?php endif; ?>
        </nav>

        <div class="user-pill">
            <span><?= Response::e((string) $user['nombre_completo']) ?></span>
            <span class="role-badge"><?= Response::e(Roles::label((string) $user['rol'])) ?></span>
            <form method="post" action="/logout" style="margin:0;">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-outline">Salir</button>
            </form>
        </div>
    </header>
<?php endif; ?>

<?= $content ?>
</body>
</html>
