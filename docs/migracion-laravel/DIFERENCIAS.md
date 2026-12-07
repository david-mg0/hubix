# Diferencias de contrato respecto a la API Python (FastAPI)

Todas las diferencias listadas a continuación son **intencionales**, derivadas de la exclusión de **ESP32 / Dispositivo / Agente IA**. En el resto de los 34 endpoints comparados con `docs/migracion-laravel/contrato/comparar.py` la paridad es 100 % idéntica (`34/37 [OK]`).

## Endpoints excluidos (no existen en Laravel)
- Todo `/api/v1/aparato/*` (`autorizar`, `latido`, `datos`, `comandos`, `comandos/{id}/ack`, `voz`, `estatus`).
- Todo `/api/v1/admin/dispositivos*` (`GET`, `POST`, `asignar`, `desasignar`, `estatus`).
- `PATCH /api/v1/admin/tarifas/alquiler`.

## Campos omitidos en endpoints migrados
1. `GET /api/v1/admin/tablero` (`comparar.py` diff):
   - Se omite `kpis.dispositivos_esp32`.
2. `GET /api/v1/admin/ingresos` (`comparar.py` diff):
   - Se omite el objeto `alquiler` (`total_mxn`, `dispositivos_asignados`, `detalle`).
3. `GET /api/v1/admin/tarifas` (`comparar.py` diff):
   - Se omite el objeto `alquiler` (`clave`, `porcentaje_n`, `actualizado_en`).
4. `GET /api/v1/admin/auditoria`:
   - Se omite la resolución de nombres para entidades `dispositivo_esp32` y `tarifa_alquiler`.

## Tablas, seeders y métricas omitidas
- Tablas no creadas en Laravel: `dispositivo_esp32`, `comando_esp32`, `alquiler_esp32`, `tarifa_alquiler`.
- `CasosDemoSeeder`: no siembra dispositivos, alquileres ni la métrica `alquiler_n_mxn` en los reportes de cierre (`FlujoServiciosService::aplicarCierre` tampoco la registra).
