# Auditoría Técnica y Especificación Base — Portal Operativo LG SRL

Este documento conserva de forma íntegra las directrices técnicas, de seguridad, modelo de datos y verificación que rigen el proyecto.

---

## 1. Plataforma y Entorno en cPanel

- **Dominio y aislamiento:** Subdominio propio (ej. `dev-portal.grupolgsrl.com`, `pruebas.grupolgsrl.com` o `portal-test.grupolgsrl.com`) con su carpeta dedicada y su propia base de datos MySQL en cPanel, dejando intacto el dominio principal (`grupolgsrl.com`) publicado en SiteJet Builder. Si hay que reiniciar o borrar el prototipo, se elimina solo esa carpeta y base de datos de prueba.
- **Seguridad de transporte y acceso:** Activar SSL/HTTPS en el subdominio; el portal debe bloquear cualquier ruta privada si no hay sesión iniciada y **no debe incluir formulario de registro público**. Solo el rol `admin` crea o edita usuarios y asigna roles (`admin`, `supervisor` / `operador`, `visualizador`).

## 2. Roles y Permisos en Backend

- **`admin`:** Crea/gestiona usuarios, crea o cambia el estado de proyectos (`activo`, `pendiente`, `pausado`, `cerrado`) y catálogos de equipos (como Tractor D8T, Excavadora 326/336, Rodillo 18T, Cargador Frontal 966L, Chancadora METSO/LT106, Cisterna Volvo, Volquete Arocs/Mercedes, Camionetas Hilux, Grupo Electrógeno, Compresora, Motoniveladora 12M).
- **`supervisor` / `operador`:** Registra reportes diarios en proyectos activos asignados, carga archivos `.csv` o `.xlsx` de telemetría de forma opcional o llena los datos manualmente, y consulta resúmenes permitidos.
- **`visualizador`:** Consulta dashboards operativos y comparativas en modo solo lectura.

## 3. Alcance e Identidad Visual

- **Alcance de datos:** Exclusivamente operativo y de producción (proyectos, uso de maquinaria, telemetría opcional, métricas de extracción/transporte y comparativas por días/meses), **sin información contable ni financiera**.
- **Identidad visual:** Paleta corporativa de LG SRL (tonos carbón/marrón oscuro `#3D332A` y `#111111`, acentos ámbar/dorado `#F8B133` y blanco `#FFFFFF`) y gráficos comparativos por día, ciclo de 2 a 3 semanas y mes (personalizable entre fechas y rango de fechas).

## 4. Diseño Relacional Recomendado (MySQL)

1. **`proyectos`:** `id`, `nombre` (ej. Cantera El Pajonal, Rioja, Goldfields, Minera Coimolache), `codigo`, `ubicacion` (ej. Rioja - San Martín, Cajamarca), `estado` (`activo`, `pendiente`, `pausado`, `cerrado` — solo modificable por `admin`), `fecha_inicio`, `fecha_fin_estimada`, `creado_por`.
2. **`equipos`:** `id`, `proyecto_id`, `codigo_interno` (ej. `RT-014` o placa), `nombre_modelo` (ej. Excavadora 326, Tractor D8T, Cisterna Volvo, Volquete Mercedes), `tipo_equipo` (`maquinaria_pesada`, `transporte`, `chancado`, `auxiliar`), `requiere_telemetria`, `activo`.
3. **`reportes_produccion`:**
   - `id`, `proyecto_id`, `equipo_id`, `fecha_reporte`, `turno`, `ciclo_semana` (para agrupar ciclos de 2.5 a 3 semanas y comparar meses).
   - Uso de maquinaria (manual o derivado de telemetría): `horometro_inicial`, `horometro_final`, `horas_operacion`, `kilometraje_inicial`, `kilometraje_final`, `observaciones_operativas`, `observaciones_mecanicas`.
   - Métricas de producción (configurables o nulas si no aplican): `viajes`, `toneladas_abastecidas` (o volumen/m³), `tipo_lumina`, `porcentaje_humedad`, `campos_extra` (JSON).
   - `archivo_telemetria_id` (nullable / opcional) y `registrado_por`.
4. **`cargas_telemetria` y `telemetria_registros`:**
   - `cargas_telemetria`: `id`, `proyecto_id`, `equipo_id`, `nombre_archivo` (`.csv` / `.xlsx`), `fecha_carga`, `subido_por`, `estado_procesamiento`.
   - `telemetria_registros` (opcional al parsear filas): `id`, `carga_id`, `fecha_hora`, `variable_nombre` (`horometro`, `combustible`, `temperatura`, `rpm`, `ubicacion`), `valor_numerico`, `valor_texto`.

**Regla de no obligatoriedad:** El formulario de reporte diario debe validarse y guardarse con éxito sin adjuntar CSV/Excel, permitiendo escribir manualmente horas, viajes, toneladas, tipo de lumina, porcentaje de humedad y demás variables; si se sube un CSV/Excel, el sistema puede prellenar o anexar datos telemétricos sin bloquear el envío manual.

## 5. Comparativas Esperadas en el Dashboard

- **Por proyecto y estado:** Filtrar por proyecto activo/pendiente (solo `admin` crea o cambia estados).
- **Por días y ciclos de 2 a 3 semanas:** Evolución diaria de viajes, toneladas abastecidas, porcentaje de humedad y horas de uso por equipo.
- **Comparativa intermensual:** Mes actual vs. mes anterior (o periodo de 2–3 semanas contra el periodo previo) en totales y promedios diarios para detectar variaciones de rendimiento o humedad.

## 6. Hitos y Verificaciones Oficiales

1. **Paso 1 — Entorno aislado:** Subdominio de pruebas en cPanel (`dev-portal.grupolgsrl.com`), SSL activo y base de datos MySQL exclusiva sin tocar `grupolgsrl.com` ni SiteJet Builder.
   - *Verificación:* Al abrir `https://dev-portal.grupolgsrl.com` carga una página de prueba segura y en phpMyAdmin existe la base vacía dedicada.
2. **Paso 2 — Esquema y roles:** Autenticación sin registro público, gestión de usuarios y proyectos/estados solo para `admin`, y tablas de reportes diarios con telemetría en CSV/Excel opcional.
   - *Verificación:* Un usuario sin sesión no puede ver rutas ni datos del dashboard, y un usuario no administrador no puede crear cuentas ni cambiar estados de proyectos.
3. **Paso 3 — Carga y dashboards:** Formulario de reporte diario más cargador opcional de `.csv`/`.xlsx` y vistas comparativas por días y meses.
   - *Verificación:* Se guarda un reporte diario solo de forma manual y otro con archivo CSV/Excel adjunto, y ambos se reflejan en las gráficas diarias y comparativas mensuales.
