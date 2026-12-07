# Convenciones de migración Laravel 13 (Nexora)

## 1. Estructura de carpetas y propiedad de archivos
- **Compartido (solo ejecutor):** `app/Models/`, `app/Enums/`, `app/Http/Middleware/`, `app/Services/Compartido/`, `bootstrap/app.php`, `config/*`, `database/migrations/`, `database/seeders/`.
- **Por módulo `<Modulo>` (propiedad exclusiva del subagente asignado):**
  - `app/Http/Controllers/Api/V1/<Modulo>/`
  - `app/Http/Requests/<Modulo>/`
  - `app/Http/Resources/<Modulo>/`
  - `app/Services/<Modulo>/`
  - `routes/api_v1/<modulo>.php` (se carga automáticamente en `routes/api.php`)
  - `tests/Feature/<Modulo>/`
- Si un módulo requiere un ajuste en código compartido, **no lo edites**: repórtalo en el informe final.

## 2. Contrato de errores y respuestas JSON
- `JsonResource::withoutWrapping()` está activo: **no** envolver respuestas en `data`.
- Errores de negocio: `abort(400|401|403|404|409, 'Mensaje exacto del Python')`. `bootstrap/app.php` devuelve `{"detail": "..."}`.
- Validación: usar `FormRequest` o `$request->validate(...)`; `bootstrap/app.php` formatea 422 como `{"detail": [{"loc": ["body", campo], "msg": ..., "type": "value_error"}]}`.
- Códigos HTTP: respetar `201` en creaciones y `response()->noContent()` (`204`) donde Python devuelve 204.
- Fechas: ISO 8601 (`->toIso8601String()` o `->toJSON()`). Decimales (`numeric`): verificar en `docs/migracion-laravel/contrato/golden/` si Python devuelve string o number e igualarlo.

## 3. Middlewares y rutas
- Rutas protegidas estándar: `Route::middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])`.
- Rutas de administrador: añadir `'admin'` (`SoloAdministrador`).
- Declarar rutas literales (`/solicitudes/vencer`) **antes** que rutas paramétricas (`/{solicitud_id}/...`) y usar `->whereUuid(...)` en parámetros UUID.

## 4. Servicios compartidos disponibles (`App\Services\Compartido`)
- `AuditoriaService::registrarEvento(...)`
- `CorreoService::enviar(...)`
- `ArchivosService::subirArchivo(...)` / `subirContenido(...)`
- `AvisosService`: `avisarSolicitudNueva`, `avisarCotizacion`, `avisarDenegar`, `avisarVencimiento`, `avisarCancelar`, `avisoMarca`
- `PerfilesHelper`: `exigirCliente`, `exigirProveedor`, `exigirLadoAdministrativo`, `exigirAdministrativoEmpresa`, `esProveedor`, `esEmpresa`, `puedeMoverServicio`
- `ConfianzaService` & `ClasificacionHelper`

## 5. Cómo correr tests y comparar contrato
- Tests del módulo: `cd api; php artisan test --filter=<Modulo>` (usa Postgres `nexora_api_test` con `RefreshDatabase`).
- Paridad contra golden (con `php artisan serve --port=8000` activo): `python docs/migracion-laravel/contrato/comparar.py http://127.0.0.1:8000 --filter <ruta>`

## 6. Alcance EXCLUIDO (NO migrar)
- Todo `/api/v1/aparato/*`, `/admin/dispositivos*`, `PATCH /admin/tarifas/alquiler`.
- Tablas/modelos: `dispositivo_esp32`, `comando_esp32`, `alquiler_esp32`, `tarifa_alquiler`.
- Servicios/lógica de ESP32, canal de voz, agente IA, tokens de IA o alquiler ESP32 en tableros/ingresos/tarifas/auditoría/casos/usuarios. Los campos exclusivos de ESP32/IA se omiten del JSON.
