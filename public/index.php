<?php

declare(strict_types=1);

/**
 * Punto de entrada inicial — Verificación de Entorno Aislado (Paso 1)
 * Portal Operativo y de Producción — Grupo LG SRL
 */

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($requestPath !== '/' && $requestPath !== '/index.php') {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Acceso Restringido</title></head>';
    echo '<body style="font-family:sans-serif;background:#111111;color:#ffffff;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;">';
    echo '<div style="border:1px solid #3D332A;padding:2rem;border-radius:8px;max-width:460px;text-align:center;">';
    echo '<h1 style="color:#F8B133;margin-top:0;">Acceso bloqueado</h1>';
    echo '<p>Las rutas privadas requieren sesión iniciada. No existe registro público habilitado.</p>';
    echo '</div></body></html>';
    exit;
}

$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
);
$phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
$pdoMysqlOk = extension_loaded('pdo_mysql');
$envConfigured = file_exists(dirname(__DIR__) . '/.env');
$host = htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'localhost', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Operativo LG SRL — Verificación Paso 1</title>
    <style>
        :root {
            --lg-dark: #111111;
            --lg-brown: #3D332A;
            --lg-amber: #F8B133;
            --lg-white: #FFFFFF;
            --lg-muted: #C9C2BA;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: linear-gradient(145deg, var(--lg-dark) 0%, var(--lg-brown) 100%);
            color: var(--lg-white);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .card {
            width: 100%;
            max-width: 640px;
            background: rgba(17, 17, 17, 0.92);
            border: 1px solid rgba(248, 177, 51, 0.35);
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.45);
        }
        .badge {
            display: inline-block;
            background: rgba(248, 177, 51, 0.16);
            color: var(--lg-amber);
            border: 1px solid var(--lg-amber);
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            padding: 0.3rem 0.7rem;
            border-radius: 999px;
            margin-bottom: 1rem;
        }
        h1 {
            margin: 0 0 0.5rem 0;
            font-size: 1.65rem;
            color: var(--lg-white);
        }
        p.subtitle {
            margin: 0 0 1.5rem 0;
            color: var(--lg-muted);
            line-height: 1.5;
        }
        .checks {
            display: grid;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
        }
        .check-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.85rem 1rem;
            background: rgba(61, 51, 42, 0.45);
            border-radius: 8px;
            border-left: 4px solid var(--lg-amber);
        }
        .status-ok {
            color: #7CE38B;
            font-weight: 700;
        }
        .status-warn {
            color: var(--lg-amber);
            font-weight: 700;
        }
        .footer-note {
            font-size: 0.85rem;
            color: var(--lg-muted);
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            padding-top: 1rem;
            line-height: 1.45;
        }
    </style>
</head>
<body>
    <main class="card">
        <span class="badge">Grupo LG SRL · Entorno Aislado</span>
        <h1>Portal Operativo y de Producción</h1>
        <p class="subtitle">
            Página de verificación segura para <strong><?= $host ?></strong>. Este entorno opera separado del sitio principal y no incluye registro público.
        </p>

        <section class="checks" aria-label="Estado del entorno">
            <div class="check-item">
                <span>Transporte SSL / HTTPS</span>
                <span class="<?= $isHttps ? 'status-ok' : 'status-warn' ?>">
                    <?= $isHttps ? 'Activo (HTTPS)' : 'Local / HTTP' ?>
                </span>
            </div>
            <div class="check-item">
                <span>Motor PHP 8+</span>
                <span class="<?= $phpOk ? 'status-ok' : 'status-warn' ?>">
                    PHP <?= htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <div class="check-item">
                <span>Extensión PDO MySQL</span>
                <span class="<?= $pdoMysqlOk ? 'status-ok' : 'status-warn' ?>">
                    <?= $pdoMysqlOk ? 'Disponible' : 'No habilitada' ?>
                </span>
            </div>
            <div class="check-item">
                <span>Archivo de configuración (.env)</span>
                <span class="<?= $envConfigured ? 'status-ok' : 'status-warn' ?>">
                    <?= $envConfigured ? 'Detectado' : 'Pendiente' ?>
                </span>
            </div>
        </section>

        <div class="footer-note">
            Paso 1 listo para verificación en cPanel. En el Paso 2 se activará el módulo de inicio de sesión cerrado, control de roles (admin, supervisor/operador, visualizador) y conexión a las tablas operativas en MySQL.
        </div>
    </main>
</body>
</html>
