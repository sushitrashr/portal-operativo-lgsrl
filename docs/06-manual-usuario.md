# Manual de Usuario Operativo — Portal Grupo LG SRL

Esta guía describe el funcionamiento diario del portal según cada perfil autorizado.

---

## 1. Ingreso al Portal

1. Accede a la URL del portal (en producción: `https://dev-portal.grupolgsrl.com`; en local XAMPP: `http://127.0.0.1:8080`).
2. Ingresa tu **usuario** o **correo corporativo** y **contraseña** asignados por el administrador.
3. No existe registro público de cuentas. Si olvidas tu clave o necesitas acceso, solicita el cambio al usuario `admin`.

> [!IMPORTANT]
> Tras el primer ingreso con la cuenta inicial (`admin` / `AdminLGSRL2026!`), entra inmediatamente a **Usuarios → Editar** y actualiza la contraseña.

---

## 2. Guía para Administrador (`admin`)

El administrador tiene acceso completo a configuración y supervisión:

### Gestión de Usuarios (`/admin/usuarios`)
- **Crear cuenta:** completa nombre completo, usuario único, correo corporativo, rol (`Administrador`, `Supervisor`, `Operador` o `Visualizador`) y contraseña (mínimo 8 caracteres).
- **Asignar proyectos:** marca las casillas de proyectos permitidos. Esta asignación restringe qué proyectos verá un `supervisor` u `operador` al registrar reportes y consultar el dashboard.
- **Activar/desactivar:** desmarca *Usuario activo en el portal* para bloquear inmediatamente el acceso de una cuenta sin borrar su historial. *(El sistema impide que te desactives o quites el rol `admin` a ti mismo).*

### Gestión de Proyectos (`/admin/proyectos`)
- **Crear/editar proyecto:** registra nombre (ej. *Cantera El Pajonal*), código único (ej. `PRJ-PAJONAL`), ubicación, estado inicial y fechas estimadas.
- **Cambio de estado rápido:** desde la tabla puedes cambiar entre `activo`, `pendiente`, `pausado` y `cerrado`.
  - Solo los proyectos en estado **`activo`** aceptan nuevos reportes diarios.

### Catálogo de Equipos (`/admin/equipos`)
- Registra código interno o placa (ej. `RT-014`, `TR-D8T-01`), nombre/modelo (ej. *Tractor D8T*, *Excavadora 326*, *Chancadora METSO / LT106*, *Volquete Arocs*), tipo (`maquinaria_pesada`, `transporte`, `chancado`, `auxiliar`) y proyecto asignado (o déjalo como *Catálogo general*).

---

## 3. Guía para Supervisor y Operador (`supervisor` / `operador`)

### Registrar un Reporte Diario (`/reportes/nuevo`)
1. **Proyecto, Equipo y Turno:**
   - Selecciona un proyecto **activo** asignado a tu cuenta, el equipo utilizado, la fecha del reporte, el turno y el identificador de **Ciclo / Semana** (ej. `2026-S49`).
2. **Telemetría Opcional (`.csv` / `.xlsx`):**
   - **No es obligatorio adjuntar archivo.** Puedes ir directo a la sección 3 y guardar el reporte de forma manual.
   - Si cuentas con un archivo `.csv` o `.xlsx` del equipo:
     - Selecciónalo en el campo de archivo y opcionalmente pulsa **Analizar y Prellenar Campos** para cargar automáticamente campos vacíos (horómetros, horas, viajes, toneladas, humedad) sin sobrescribir lo que ya escribiste.
     - Al pulsar **Guardar Reporte Diario**, el archivo se procesa y guarda vinculado al reporte.
3. **Uso de Maquinaria:**
   - Ingresa `horometro_inicial`, `horometro_final` (el sistema calcula sugerencia automática de `horas_operacion` si está vacío), `kilometraje_inicial`, `kilometraje_final` y observaciones operativas/mecánicas.
4. **Métricas de Producción y Campos Extra:**
   - Completa `viajes`, `toneladas_abastecidas` (en `toneladas` o `m3`), `tipo_lumina` (material/agregado) y `porcentaje_humedad` (0–100%).
   - Si tu ficha de campo requiere datos adicionales, usa **+ Agregar campo extra** para guardar pares clave/valor.

#### Columnas reconocidas automáticamente en `.csv` y `.xlsx`
El lector soporta `.csv` (separado por `,`, `;` o tabulador) y `.xlsx` (primera hoja):

| Variable del sistema | Nombres de columna reconocidos (insensible a mayúsculas/tildes) |
| --- | --- |
| Marca temporal | `fecha_hora`, `timestamp`, `fecha`, `datetime`, `hora` |
| Horómetro | `horometro`, `hourmeter`, `hours_meter`, `hm` |
| Horas de operación | `horas_operacion`, `horas`, `horas_uso`, `operating_hours`, `runtime` |
| Combustible | `combustible`, `fuel`, `galones`, `litros`, `diesel` |
| Temperatura | `temperatura`, `temp`, `coolant_temp` |
| RPM | `rpm`, `engine_rpm` |
| Ubicación | `ubicacion`, `location`, `gps`, `coordenadas` |
| Viajes | `viajes`, `trips`, `vueltas` |
| Toneladas / Volumen | `toneladas`, `toneladas_abastecidas`, `tons`, `tm`, `volumen` |
| Humedad (%) | `humedad`, `porcentaje_humedad`, `moisture` |

### Consultar Historial (`/reportes` y `/reportes/ver`)
- Filtra reportes por proyecto, equipo, rango de fechas y origen (`Solo Manual` o `Con Telemetría`).
- Haz clic en **Ver** para inspeccionar observaciones, campos extra y las lecturas de telemetría almacenadas.

---

## 4. Guía para Visualizador (`visualizador`) y Uso del Dashboard (`/dashboard`)

El perfil `visualizador` consulta en modo **solo lectura** (no ve formularios de creación ni administración):

- **Filtros superiores:** combina estado de proyecto (`activo`, `pendiente`, `pausado`, `cerrado`), proyecto específico, equipo y **Periodo comparativo**:
  - **Ciclo 3 semanas (21 días):** últimos 21 días comparados contra los 21 días previos.
  - **Ciclo 2 semanas (14 días):** últimos 14 días comparados contra los 14 días previos.
  - **Mes vs. Mes anterior:** compara el mes del campo *Desde* contra el mes calendario inmediatamente anterior.
  - **Rango personalizado:** permite comparar cualquier rango *Desde – Hasta* contra la ventana previa equivalente.
- **Indicadores y Gráficos:**
  - Tarjetas KPI con totales acumulados, promedios diarios y variación (`%` o puntos de humedad).
  - 4 gráficos interactivos: *Viajes y Toneladas diarias*, *Porcentaje de Humedad diario*, *Horas de uso por Equipo* y *Comparativa Periodo Actual vs. Previo*.
  - Tablas de resumen por **Ciclo / Semana** y **Rendimiento por Equipo**.
