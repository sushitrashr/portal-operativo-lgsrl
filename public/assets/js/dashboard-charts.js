(function () {
    'use strict';

    const PALETTE = {
        amber: '#F8B133',
        amberSoft: 'rgba(248, 177, 51, 0.22)',
        brown: '#3D332A',
        brownLight: '#8C7A6B',
        white: '#FFFFFF',
        muted: '#C9C2BA',
        grid: 'rgba(255, 255, 255, 0.09)',
        surface: '#1A1715',
        green: '#7CE38B',
    };

    function setupCanvas(canvas) {
        const dpr = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        const width = Math.max(300, Math.floor(rect.width || 520));
        const height = Math.max(220, Math.floor(rect.height || 260));
        canvas.width = width * dpr;
        canvas.height = height * dpr;
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, width, height);
        return { ctx, width, height };
    }

    function drawEmpty(ctx, width, height, message) {
        ctx.fillStyle = PALETTE.muted;
        ctx.font = '13px Segoe UI, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(message, width / 2, height / 2);
    }

    function shortDate(iso) {
        if (!iso || iso.length < 10) return iso;
        return iso.slice(8, 10) + '/' + iso.slice(5, 7);
    }

    function drawGridLines(ctx, padLeft, padTop, plotW, plotH, steps) {
        ctx.strokeStyle = PALETTE.grid;
        ctx.lineWidth = 1;
        for (let i = 0; i <= steps; i++) {
            const y = padTop + (plotH / steps) * i;
            ctx.beginPath();
            ctx.moveTo(padLeft, y);
            ctx.lineTo(padLeft + plotW, y);
            ctx.stroke();
        }
    }

    function renderDailyProduction(canvasId, series) {
        const canvas = document.getElementById(canvasId);
        if (!canvas) return;
        const { ctx, width, height } = setupCanvas(canvas);

        if (!Array.isArray(series) || series.length === 0) {
            drawEmpty(ctx, width, height, 'Sin reportes registrados en el rango seleccionado.');
            return;
        }

        const hasData = series.some((d) => d.toneladas > 0 || d.viajes > 0);
        if (!hasData) {
            drawEmpty(ctx, width, height, 'Sin viajes ni toneladas registradas en este periodo.');
            return;
        }

        const pad = { top: 28, right: 48, bottom: 38, left: 52 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;

        const maxTon = Math.max(1, ...series.map((d) => Number(d.toneladas) || 0));
        const maxViajes = Math.max(1, ...series.map((d) => Number(d.viajes) || 0));

        drawGridLines(ctx, pad.left, pad.top, plotW, plotH, 4);

        // Ejes numéricos izquierdo (Toneladas) y derecho (Viajes)
        ctx.fillStyle = PALETTE.muted;
        ctx.font = '11px Segoe UI, sans-serif';
        for (let i = 0; i <= 4; i++) {
            const y = pad.top + (plotH / 4) * i;
            const tonVal = Math.round(maxTon * (1 - i / 4));
            const viajesVal = Math.round(maxViajes * (1 - i / 4));
            ctx.textAlign = 'right';
            ctx.fillText(String(tonVal), pad.left - 6, y + 4);
            ctx.textAlign = 'left';
            ctx.fillStyle = PALETTE.green;
            ctx.fillText(String(viajesVal), pad.left + plotW + 6, y + 4);
            ctx.fillStyle = PALETTE.muted;
        }

        const n = series.length;
        const slotW = plotW / n;
        const barW = Math.max(4, Math.min(24, slotW * 0.56));
        const labelEvery = n > 16 ? Math.ceil(n / 10) : 1;

        // Barras: Toneladas
        series.forEach((d, idx) => {
            const cx = pad.left + slotW * idx + slotW / 2;
            const val = Number(d.toneladas) || 0;
            const barH = (val / maxTon) * plotH;
            const x = cx - barW / 2;
            const y = pad.top + plotH - barH;

            ctx.fillStyle = PALETTE.amber;
            ctx.fillRect(x, y, barW, barH);

            if (idx % labelEvery === 0 || idx === n - 1) {
                ctx.fillStyle = PALETTE.muted;
                ctx.font = '10px Segoe UI, sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(shortDate(d.fecha), cx, height - 14);
            }
        });

        // Línea: Viajes
        ctx.strokeStyle = PALETTE.green;
        ctx.lineWidth = 2.2;
        ctx.beginPath();
        series.forEach((d, idx) => {
            const cx = pad.left + slotW * idx + slotW / 2;
            const val = Number(d.viajes) || 0;
            const y = pad.top + plotH - (val / maxViajes) * plotH;
            if (idx === 0) ctx.moveTo(cx, y);
            else ctx.lineTo(cx, y);
        });
        ctx.stroke();

        series.forEach((d, idx) => {
            const cx = pad.left + slotW * idx + slotW / 2;
            const val = Number(d.viajes) || 0;
            const y = pad.top + plotH - (val / maxViajes) * plotH;
            ctx.fillStyle = PALETTE.green;
            ctx.beginPath();
            ctx.arc(cx, y, 3, 0, Math.PI * 2);
            ctx.fill();
        });

        // Leyenda superior
        ctx.font = '11px Segoe UI, sans-serif';
        ctx.textAlign = 'left';
        ctx.fillStyle = PALETTE.amber;
        ctx.fillRect(pad.left, 8, 10, 10);
        ctx.fillStyle = PALETTE.white;
        ctx.fillText('Toneladas / m³', pad.left + 15, 17);

        ctx.fillStyle = PALETTE.green;
        ctx.fillRect(pad.left + 125, 8, 10, 10);
        ctx.fillStyle = PALETTE.white;
        ctx.fillText('Viajes', pad.left + 140, 17);
    }

    function renderDailyHumidity(canvasId, series) {
        const canvas = document.getElementById(canvasId);
        if (!canvas) return;
        const { ctx, width, height } = setupCanvas(canvas);

        const points = Array.isArray(series)
            ? series.filter((d) => d.humedad_promedio !== null && d.humedad_promedio !== undefined)
            : [];

        if (points.length === 0) {
            drawEmpty(ctx, width, height, 'Sin lecturas de porcentaje de humedad en este periodo.');
            return;
        }

        const pad = { top: 26, right: 20, bottom: 38, left: 46 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;

        const maxHum = Math.max(10, Math.ceil(Math.max(...points.map((d) => Number(d.humedad_promedio))) * 1.15));
        drawGridLines(ctx, pad.left, pad.top, plotW, plotH, 4);

        ctx.fillStyle = PALETTE.muted;
        ctx.font = '11px Segoe UI, sans-serif';
        for (let i = 0; i <= 4; i++) {
            const y = pad.top + (plotH / 4) * i;
            const val = (maxHum * (1 - i / 4)).toFixed(1) + '%';
            ctx.textAlign = 'right';
            ctx.fillText(val, pad.left - 6, y + 4);
        }

        const n = series.length;
        const slotW = plotW / Math.max(1, n);
        const labelEvery = n > 16 ? Math.ceil(n / 10) : 1;

        const coords = [];
        series.forEach((d, idx) => {
            const cx = pad.left + slotW * idx + slotW / 2;
            if (idx % labelEvery === 0 || idx === n - 1) {
                ctx.fillStyle = PALETTE.muted;
                ctx.font = '10px Segoe UI, sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(shortDate(d.fecha), cx, height - 14);
            }
            if (d.humedad_promedio !== null && d.humedad_promedio !== undefined) {
                const y = pad.top + plotH - (Number(d.humedad_promedio) / maxHum) * plotH;
                coords.push({ x: cx, y, val: Number(d.humedad_promedio) });
            }
        });

        ctx.strokeStyle = PALETTE.amber;
        ctx.lineWidth = 2.4;
        ctx.beginPath();
        coords.forEach((pt, i) => {
            if (i === 0) ctx.moveTo(pt.x, pt.y);
            else ctx.lineTo(pt.x, pt.y);
        });
        ctx.stroke();

        coords.forEach((pt) => {
            ctx.fillStyle = PALETTE.white;
            ctx.beginPath();
            ctx.arc(pt.x, pt.y, 3.6, 0, Math.PI * 2);
            ctx.fill();
            ctx.strokeStyle = PALETTE.amber;
            ctx.lineWidth = 1.5;
            ctx.stroke();
        });
    }

    function renderEquipmentHours(canvasId, equipmentBreakdown) {
        const canvas = document.getElementById(canvasId);
        if (!canvas) return;
        const { ctx, width, height } = setupCanvas(canvas);

        if (!Array.isArray(equipmentBreakdown) || equipmentBreakdown.length === 0) {
            drawEmpty(ctx, width, height, 'Sin horas de uso registradas por equipo en este periodo.');
            return;
        }

        const top = equipmentBreakdown.slice(0, 7);
        const maxHrs = Math.max(1, ...top.map((e) => Number(e.horas) || 0));
        const pad = { top: 18, right: 54, bottom: 16, left: 130 };
        const plotW = Math.max(80, width - pad.left - pad.right);
        const rowH = (height - pad.top - pad.bottom) / top.length;
        const barH = Math.max(12, Math.min(24, rowH * 0.62));

        top.forEach((eq, idx) => {
            const cy = pad.top + rowH * idx + rowH / 2;
            const hrs = Number(eq.horas) || 0;
            const w = (hrs / maxHrs) * plotW;

            ctx.fillStyle = PALETTE.white;
            ctx.font = '11px Segoe UI, sans-serif';
            ctx.textAlign = 'right';
            ctx.fillText(String(eq.codigo_interno), pad.left - 10, cy + 4);

            ctx.fillStyle = 'rgba(255,255,255,0.06)';
            ctx.fillRect(pad.left, cy - barH / 2, plotW, barH);

            ctx.fillStyle = PALETTE.amber;
            ctx.fillRect(pad.left, cy - barH / 2, w, barH);

            ctx.fillStyle = PALETTE.muted;
            ctx.textAlign = 'left';
            ctx.fillText(hrs.toFixed(1) + ' h', pad.left + w + 6, cy + 4);
        });
    }

    function renderPeriodComparison(canvasId, currentTotals, previousTotals, currentLabel, prevLabel) {
        const canvas = document.getElementById(canvasId);
        if (!canvas) return;
        const { ctx, width, height } = setupCanvas(canvas);

        const groups = [
            { name: 'Viajes', cur: Number(currentTotals.viajes_total) || 0, prev: Number(previousTotals.viajes_total) || 0 },
            { name: 'Toneladas / m³', cur: Number(currentTotals.toneladas_total) || 0, prev: Number(previousTotals.toneladas_total) || 0 },
            { name: 'Horas Op.', cur: Number(currentTotals.horas_total) || 0, prev: Number(previousTotals.horas_total) || 0 },
        ];

        const hasAny = groups.some((g) => g.cur > 0 || g.prev > 0);
        if (!hasAny) {
            drawEmpty(ctx, width, height, 'Sin datos acumulados para comparar entre periodos.');
            return;
        }

        const pad = { top: 32, right: 16, bottom: 36, left: 16 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;
        const groupW = plotW / groups.length;
        const barW = Math.min(44, groupW * 0.28);

        // Leyenda superior
        ctx.font = '11px Segoe UI, sans-serif';
        ctx.textAlign = 'left';
        ctx.fillStyle = PALETTE.amber;
        ctx.fillRect(pad.left, 8, 10, 10);
        ctx.fillStyle = PALETTE.white;
        ctx.fillText(currentLabel || 'Periodo actual', pad.left + 15, 17);

        ctx.fillStyle = PALETTE.brownLight;
        ctx.fillRect(pad.left + 155, 8, 10, 10);
        ctx.fillStyle = PALETTE.muted;
        ctx.fillText(prevLabel || 'Periodo anterior', pad.left + 170, 17);

        groups.forEach((g, idx) => {
            const cx = pad.left + groupW * idx + groupW / 2;
            const localMax = Math.max(1, g.cur, g.prev);

            const hPrev = (g.prev / localMax) * (plotH - 18);
            const hCur = (g.cur / localMax) * (plotH - 18);

            const xPrev = cx - barW - 4;
            const xCur = cx + 4;
            const baseLine = pad.top + plotH;

            ctx.fillStyle = PALETTE.brownLight;
            ctx.fillRect(xPrev, baseLine - hPrev, barW, hPrev);

            ctx.fillStyle = PALETTE.amber;
            ctx.fillRect(xCur, baseLine - hCur, barW, hCur);

            ctx.font = '11px Segoe UI, sans-serif';
            ctx.textAlign = 'center';
            ctx.fillStyle = PALETTE.muted;
            ctx.fillText(g.prev.toFixed(0), xPrev + barW / 2, baseLine - hPrev - 5);

            ctx.fillStyle = PALETTE.amber;
            ctx.fillText(g.cur.toFixed(0), xCur + barW / 2, baseLine - hCur - 5);

            ctx.fillStyle = PALETTE.white;
            ctx.font = '12px Segoe UI, sans-serif';
            ctx.fillText(g.name, cx, height - 12);
        });
    }

    window.LGSRLCharts = {
        init: function (payload) {
            if (!payload) return;
            const renderAll = function () {
                renderDailyProduction('chart-daily-production', payload.daily_series || []);
                renderDailyHumidity('chart-daily-humidity', payload.daily_series || []);
                renderEquipmentHours('chart-equipment-hours', payload.equipment_breakdown || []);
                renderPeriodComparison(
                    'chart-period-comparison',
                    payload.current_totals || {},
                    payload.previous_totals || {},
                    payload.period ? payload.period.label : 'Actual',
                    payload.period ? payload.period.prev_label : 'Anterior'
                );
            };
            renderAll();
            window.addEventListener('resize', renderAll);
        },
    };
})();
