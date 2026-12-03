# Modelo Relacional MySQL — Portal Operativo LG SRL

```mermaid
erDiagram
    usuarios ||--o{ usuario_proyectos : "asignado_a"
    proyectos ||--o{ usuario_proyectos : "tiene"
    proyectos ||--o{ equipos : "opera"
    proyectos ||--o{ reportes_produccion : "registra"
    equipos ||--o{ reportes_produccion : "produce"
    proyectos ||--o{ cargas_telemetria : "recibe"
    equipos ||--o{ cargas_telemetria : "genera"
    cargas_telemetria ||--o{ telemetria_registros : "contiene"
    cargas_telemetria ||--o{ reportes_produccion : "respalda_opcional"
    usuarios ||--o{ reportes_produccion : "registra"
    usuarios ||--o{ cargas_telemetria : "sube"
```

## Reglas Clave de Integridad

1. **`reportes_produccion.archivo_telemetria_id` es `NULLABLE`:** Garantiza que cualquier reporte diario pueda validarse y guardarse únicamente con datos manuales.
2. **Solo proyectos en estado `activo`:** La capa de backend restringirá el registro de nuevos reportes diarios a proyectos `activo` asignados al `supervisor`/`operador`.
3. **Cero información financiera:** No existen columnas de montos, costos, tarifas ni facturación.
4. **Flexibilidad de ficha de campo:** `reportes_produccion.campos_extra` (`JSON`) permite capturar atributos operativos adicionales sin romper consultas estructuradas.
