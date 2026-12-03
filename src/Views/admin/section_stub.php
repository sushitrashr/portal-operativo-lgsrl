<?php

declare(strict_types=1);

use App\Support\Response;

ob_start();
?>
<main class="container">
    <section class="card">
        <h1><?= Response::e((string) $heading) ?></h1>
        <p class="subtitle"><?= Response::e((string) $description) ?></p>

        <?php if (!empty($items)): ?>
            <ul class="list-clean">
                <?php foreach ($items as $item): ?>
                    <li><?= Response::e((string) $item) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <p class="footer-note">
            <a href="/dashboard">← Volver al Dashboard</a>
        </p>
    </section>
</main>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
