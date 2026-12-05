# Acta de Constitución, Alcance y Gestión de Riesgos — Portal Operativo LG SRL

## 1. Información General del Proyecto

| Campo | Detalle |
| --- | --- |
| **Nombre del proyecto** | Portal Operativo y de Producción — Grupo LG SRL |
| **Versión inicial de entrega** | `1.0.0` (lista para despliegue en subdominio aislado de cPanel) |
| **Entorno objetivo** | Subdominio aislado en cPanel (ej. `dev-portal.grupolgsrl.com`) con PHP 8.x y MySQL/MariaDB |
| **Repositorio Git** | `https://github.com/sushitrashr/portal-operativo-lgsrl.git` (rama `main`) |
| **Sitio principal preservado** | `grupolgsrl.com` (publicado en SiteJet Builder, sin modificaciones ni acoplamiento) |

---

## 2. Objetivos del Proyecto

### Objetivo General
Implementar una plataforma web privada y aislada para **Grupo LG SRL** que centralice el control operativo de proyectos, catálogo de maquinaria, registro diario de producción/operación (manual y con soporte opcional de telemetría `.csv`/`.xlsx`) y tableros comparativos por día, ciclo (2–3 semanas) y mes.

### Objetivos Específicos
1. Garantizar aislamiento completo respecto al sitio corporativo (`grupolgsrl.com`) utilizando subdominio, carpeta y base de datos MySQL dedicados.
2. Proteger toda la información operativa mediante autenticación cerrada (sin registro público), transporte HTTPS y control de acceso basado en roles (`admin`, `supervisor`, `operador`, `visualizador`).
3. Permitir el registro diario **100% manual** sin depender de archivos de telemetría, habilitando la carga y parseo opcional de `.csv` y `.xlsx` para agilizar el llenado.
4. Proveer visibilidad comparativa de viajes, toneladas/m³, porcentaje de humedad y horas de uso por equipo entre días, ciclos de 2–3 semanas y meses consecutivos.

---

## 3. Alcance Incluido y Exclusiones

### Incluido en el Alcance
- Gestión de usuarios, roles y asignación de proyectos por usuario (`admin`).
- Gestión de proyectos operativos y transición de estados: `activo`, `pendiente`, `pausado`, `cerrado` (`admin`).
- Catálogo de equipos (`maquinaria_pesada`, `transporte`, `chancado`, `auxiliar`).
- Registro diario operativo: horómetros, horas de operación, kilometraje, observaciones operativas/mecánicas, viajes, toneladas o m³, tipo de lumina, porcentaje de humedad y campos extra JSON.
- Carga opcional, análisis previo y almacenamiento de telemetría `.csv` / `.xlsx`.
- Dashboards con filtros por proyecto, estado, equipo y periodo comparativo (`ciclo_21`, `ciclo_14`, `mes`, `personalizado`).

### Exclusiones Explícitas
- **Cero información contable o financiera:** no almacena costos, montos, presupuestos, valorizaciones, facturas ni planillas económicas.
- **Sin registro público ni recuperación abierta sin intervención administrativa:** solo el rol `admin` crea, edita o restablece cuentas.
- **Sin intervención sobre SiteJet Builder:** el dominio principal `grupolgsrl.com` permanece intacto.

---

## 4. Estructura de Entregables por Etapas (WBS)

| Etapa | Entregable Principal | Estado | Criterio de Aceptación |
| --- | --- | --- | --- |
| **Etapa 0** | Estructura del repo Git, `.htaccess`, `.env.example`, guía cPanel y esquema SQL base | **Completado** | Repositorio limpio en GitHub y guía de subdominio/BD lista para cPanel. |
| **Etapa 1** | Conexión PDO, sesiones seguras, CSRF, login cerrado y middleware RBAC | **Completado** | Rutas privadas bloqueadas sin sesión; registro público bloqueado (`403`). |
| **Etapa 2** | Módulos `admin`: CRUD usuarios/asignaciones, proyectos/estados y catálogo de equipos | **Completado** | Solo `admin` crea cuentas, cambia estados y administra equipos. |
| **Etapa 3** | Reporte diario manual, cargador opcional `.csv`/`.xlsx`, historial y detalle | **Completado** | Guardado manual funciona sin archivo; CSV/XLSX prellena sin bloquear envío manual. |
| **Etapa 4** | Dashboard operativo LG SRL, 4 gráficos Canvas y comparativas por día/ciclo/mes | **Completado** | Reportes manuales y con telemetría se reflejan juntos en gráficas y comparativas. |
| **Etapa 5** | Documentación integral, endurecimiento de entrega y despliegue en cPanel | **Docs listas / Despliegue pendiente de cPanel** | Clonado en subdominio cPanel, SSL activo, `.env` productivo y cambio de clave inicial. |

---

## 5. Matriz de Riesgos y Mitigaciones

| Riesgo | Impacto | Probabilidad | Mitigación Implementada |
| --- | --- | --- | --- |
| Afectar el sitio principal en SiteJet Builder | Alto | Baja | Subdominio y carpeta propia; base de datos MySQL exclusiva en cPanel. |
| Acceso no autorizado o creación de cuentas externas | Alto | Media | Sin registro público (`/register` → `403`), bloqueo de rutas privadas en `Middleware`, validación de usuario activo en cada petición. |
| Bloqueo operativo en campo por falta de archivo de telemetría | Alto | Alta | `archivo_telemetria_id` nullable; validación y guardado manual siempre habilitados. |
| Servidor cPanel o local sin extensión PHP `ext-zip` para `.xlsx` | Medio | Media | `SimpleXlsxReader` usa `ZipArchive` si existe y cuenta con lector PKZIP nativo sobre `zlib`. |
| Exposición de `.env`, código fuente o archivos CSV/XLSX por URL | Alto | Media | `.gitignore` excluye `.env` y `storage/uploads/*`; `.htaccess` raíz y `storage/uploads/.htaccess` deniegan acceso HTTP. |
| Uso en producción con contraseña inicial por defecto | Alto | Media | Documentación destacada de cambio obligatorio de contraseña de `admin` tras el primer inicio de sesión. |
