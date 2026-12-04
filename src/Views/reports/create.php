<?php

declare(strict_types=1);

use App\Support\Csrf;
use App\Support\Response;

ob_start();
?>
<main class="container">
    <div class="page-header">
        <div>
            <h1>Registro de Reporte Diario</h1>
            <p class="subtitle">
                Registra operación y producción de forma manual. El archivo de telemetría (.csv / .xlsx) es completamente opcional.
            </p>
        </div>
        <div class="form-actions">
            <a href="/reportes" class="btn btn-outline">Ver Historial</a>
            <a href="/dashboard" class="btn btn-outline">← Dashboard</a>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= Response::e((string) $error) ?></div>
    <?php endif; ?>
    <?php if (!empty($info)): ?>
        <div class="alert alert-info"><?= Response::e((string) $info) ?></div>
    <?php endif; ?>

    <?php if (empty($projects)): ?>
        <section class="card">
            <h2 style="color:var(--lg-amber);">Sin proyectos activos disponibles</h2>
            <p class="subtitle">
                No tienes proyectos en estado <strong>activo</strong> asignados a tu cuenta. Solicita al administrador que active o te asigne un proyecto.
            </p>
        </section>
    <?php else: ?>
        <form method="post" action="/reportes/nuevo" enctype="multipart/form-data" id="report-form">
            <?= Csrf::field() ?>

            <section class="card" style="margin-bottom:1.25rem;">
                <h2>1. Proyecto, Equipo y Turno</h2>
                <div class="form-row-3">
                    <div class="form-group">
                        <label for="proyecto_id">Proyecto activo *</label>
                        <select id="proyecto_id" name="proyecto_id" required>
                            <option value="">-- Seleccionar proyecto --</option>
                            <?php foreach ($projects as $p): ?>
                                <option value="<?= (int) $p['id'] ?>">
                                    <?= Response::e((string) $p['nombre']) ?> (<?= Response::e((string) $p['codigo']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="equipo_id">Equipo / Maquinaria *</label>
                        <select id="equipo_id" name="equipo_id" required>
                            <option value="">-- Seleccionar equipo --</option>
                            <?php foreach ($equipment as $eq): ?>
                                <option value="<?= (int) $eq['id'] ?>"
                                        data-project="<?= $eq['proyecto_id'] !== null ? (int) $eq['proyecto_id'] : '' ?>">
                                    <?= Response::e((string) $eq['codigo_interno']) ?> — <?= Response::e((string) $eq['nombre_modelo']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="fecha_reporte">Fecha de reporte *</label>
                        <input type="date" id="fecha_reporte" name="fecha_reporte" required value="<?= Response::e((string) $today) ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="turno">Turno</label>
                        <select id="turno" name="turno">
                            <option value="Dia">Día</option>
                            <option value="Noche">Noche</option>
                            <option value="Guardia A">Guardia A</option>
                            <option value="Guardia B">Guardia B</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="ciclo_semana">Ciclo / Semana (para comparativas 2–3 semanas)</label>
                        <input type="text" id="ciclo_semana" name="ciclo_semana" value="<?= Response::e((string) $defaultCycle) ?>" placeholder="ej. 2026-C1 o 2026-S49">
                    </div>
                </div>
            </section>

            <section class="card telemetry-box" style="margin-bottom:1.25rem;">
                <div class="page-header" style="margin-bottom:0.65rem;">
                    <div>
                        <h2 style="margin-bottom:0.2rem;">2. Telemetría Opcional (.csv / .xlsx)</h2>
                        <p class="subtitle" style="margin-bottom:0;">
                            No es obligatorio. Si adjuntas un archivo, el sistema puede prellenar campos vacíos y guardar las lecturas sin bloquear el registro manual.
                        </p>
                    </div>
                    <span class="role-badge">Opcional</span>
                </div>

                <div class="form-row" style="align-items:end;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="archivo_telemetria">Archivo CSV o Excel (.csv / .xlsx)</label>
                        <input type="file" id="archivo_telemetria" name="archivo_telemetria" accept=".csv,.xlsx">
                    </div>
                    <div class="form-actions">
                        <button type="button" id="btn-preview-telemetry" class="btn btn-outline">
                            Analizar y Prellenar Campos
                        </button>
                    </div>
                </div>
                <div id="telemetry-preview-msg" class="footer-note" style="display:none;"></div>
            </section>

            <section class="card" style="margin-bottom:1.25rem;">
                <h2>3. Uso de Maquinaria y Campo (Manual o Telemetría)</h2>
                <div class="form-row-3">
                    <div class="form-group">
                        <label for="horometro_inicial">Horómetro inicial</label>
                        <input type="number" step="0.01" min="0" id="horometro_inicial" name="horometro_inicial" placeholder="ej. 4520.50">
                    </div>
                    <div class="form-group">
                        <label for="horometro_final">Horómetro final</label>
                        <input type="number" step="0.01" min="0" id="horometro_final" name="horometro_final" placeholder="ej. 4529.00">
                    </div>
                    <div class="form-group">
                        <label for="horas_operacion">Horas de operación</label>
                        <input type="number" step="0.01" min="0" id="horas_operacion" name="horas_operacion" placeholder="Calculable o manual">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="kilometraje_inicial">Kilometraje inicial</label>
                        <input type="number" step="0.01" min="0" id="kilometraje_inicial" name="kilometraje_inicial" placeholder="Opcional">
                    </div>
                    <div class="form-group">
                        <label for="kilometraje_final">Kilometraje final</label>
                        <input type="number" step="0.01" min="0" id="kilometraje_final" name="kilometraje_final" placeholder="Opcional">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="observaciones_operativas">Observaciones operativas</label>
                        <textarea id="observaciones_operativas" name="observaciones_operativas" rows="3" placeholder="Frente de trabajo, condiciones de ruta o abastecimiento..."></textarea>
                    </div>
                    <div class="form-group">
                        <label for="observaciones_mecanicas">Observaciones mecánicas</label>
                        <textarea id="observaciones_mecanicas" name="observaciones_mecanicas" rows="3" placeholder="Mantenimiento preventivo, novedades mecánicas..."></textarea>
                    </div>
                </div>
            </section>

            <section class="card" style="margin-bottom:1.25rem;">
                <h2>4. Métricas de Producción y Campos Adicionales</h2>
                <div class="form-row-3">
                    <div class="form-group">
                        <label for="viajes">Viajes</label>
                        <input type="number" step="1" min="0" id="viajes" name="viajes" placeholder="ej. 18">
                    </div>
                    <div class="form-group">
                        <label for="toneladas_abastecidas">Toneladas / Volumen abastecido</label>
                        <input type="number" step="0.001" min="0" id="toneladas_abastecidas" name="toneladas_abastecidas" placeholder="ej. 420.5">
                    </div>
                    <div class="form-group">
                        <label for="unidad_produccion">Unidad</label>
                        <select id="unidad_produccion" name="unidad_produccion">
                            <option value="toneladas">Toneladas (TM)</option>
                            <option value="m3">Metros cúbicos (m³)</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="tipo_lumina">Tipo de lumina / material / agregado</label>
                        <input type="text" id="tipo_lumina" name="tipo_lumina" placeholder="ej. Caliza, Afirmado, Mineral">
                    </div>
                    <div class="form-group">
                        <label for="porcentaje_humedad">Porcentaje de humedad (%)</label>
                        <input type="number" step="0.01" min="0" max="100" id="porcentaje_humedad" name="porcentaje_humedad" placeholder="ej. 6.45">
                    </div>
                </div>

                <div class="form-group">
                    <label>Campos extra de ficha de campo (JSON opcional)</label>
                    <div id="extra-fields-container" class="extra-fields-list">
                        <div class="extra-field-row">
                            <input type="text" name="extra_key[]" placeholder="Nombre campo (ej. operador_turno)">
                            <input type="text" name="extra_val[]" placeholder="Valor (ej. J. Pérez)">
                        </div>
                    </div>
                    <button type="button" id="btn-add-extra" class="btn btn-outline btn-sm" style="margin-top:0.5rem;">
                        + Agregar campo extra
                    </button>
                </div>
            </section>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary" style="max-width:320px;">
                    Guardar Reporte Diario
                </button>
            </div>
        </form>

        <script>
        (function () {
            const projectSel = document.getElementById('proyecto_id');
            const eqSel = document.getElementById('equipo_id');
            const hmIni = document.getElementById('horometro_inicial');
            const hmFin = document.getElementById('horometro_final');
            const horasOp = document.getElementById('horas_operacion');
            let horasTouched = false;

            horasOp.addEventListener('input', function () {
                horasTouched = horasOp.value.trim() !== '';
            });

            function syncHours() {
                if (horasTouched) return;
                const a = parseFloat(hmIni.value);
                const b = parseFloat(hmFin.value);
                if (!isNaN(a) && !isNaN(b) && b >= a) {
                    horasOp.value = (b - a).toFixed(2);
                }
            }
            hmIni.addEventListener('input', syncHours);
            hmFin.addEventListener('input', syncHours);

            projectSel.addEventListener('change', function () {
                const pid = projectSel.value;
                Array.from(eqSel.options).forEach(function (opt) {
                    if (!opt.value) return;
                    const eqProj = opt.getAttribute('data-project') || '';
                    const allowed = !pid || eqProj === '' || eqProj === pid;
                    opt.hidden = !allowed;
                });
                const selectedOpt = eqSel.options[eqSel.selectedIndex];
                if (selectedOpt && selectedOpt.hidden) {
                    eqSel.value = '';
                }
            });

            document.getElementById('btn-add-extra').addEventListener('click', function () {
                const wrap = document.getElementById('extra-fields-container');
                const row = document.createElement('div');
                row.className = 'extra-field-row';
                row.innerHTML = '<input type="text" name="extra_key[]" placeholder="Nombre campo">' +
                                '<input type="text" name="extra_val[]" placeholder="Valor">';
                wrap.appendChild(row);
            });

            const previewBtn = document.getElementById('btn-preview-telemetry');
            const previewMsg = document.getElementById('telemetry-preview-msg');
            previewBtn.addEventListener('click', async function () {
                const fileInput = document.getElementById('archivo_telemetria');
                if (!fileInput.files || !fileInput.files.length) {
                    previewMsg.style.display = 'block';
                    previewMsg.textContent = 'Selecciona primero un archivo .csv o .xlsx para prellenar.';
                    return;
                }

                const csrf = document.querySelector('input[name="_csrf"]').value;
                const fd = new FormData();
                fd.append('_csrf', csrf);
                fd.append('archivo_telemetria', fileInput.files[0]);

                previewBtn.disabled = true;
                previewMsg.style.display = 'block';
                previewMsg.textContent = 'Analizando archivo de telemetría...';

                try {
                    const res = await fetch('/api/telemetria/preview', { method: 'POST', body: fd });
                    const data = await res.json();
                    previewMsg.textContent = data.message || 'Análisis completado.';
                    if (data.ok && data.summary) {
                        const s = data.summary;
                        const fillIfEmpty = function (id, val) {
                            const el = document.getElementById(id);
                            if (el && el.value.trim() === '' && val !== null && val !== undefined) {
                                el.value = val;
                            }
                        };
                        fillIfEmpty('horometro_inicial', s.horometro_inicial);
                        fillIfEmpty('horometro_final', s.horometro_final);
                        fillIfEmpty('horas_operacion', s.horas_operacion);
                        fillIfEmpty('viajes', s.viajes);
                        fillIfEmpty('toneladas_abastecidas', s.toneladas_abastecidas);
                        fillIfEmpty('porcentaje_humedad', s.porcentaje_humedad);
                    }
                } catch (err) {
                    previewMsg.textContent = 'No se pudo analizar el archivo en este momento; aún puedes guardar manualmente.';
                } finally {
                    previewBtn.disabled = false;
                }
            });
        })();
        </script>
    <?php endif; ?>
</main>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
