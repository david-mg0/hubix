# Plan: migrar Nexora a Laravel 13 (API REST) + frontends desacoplados (React web + React Native vacío)

## Contexto
- Backend legacy: `backend/` FastAPI + SQLModel (async) + Alembic. PostgreSQL 16 se levanta con `compose.yaml` en la raíz (antes `backend/compose.yaml`, Podman; usuario/clave/BD `nexora`). Prefijo `/api/v1`, `/salud` → `{"estado":"ok"}`, estáticos en `/uploads` (`backend/var/uploads`).
- Auth: JWT HS256 Bearer (`sub` = UUID del usuario, 60 min), hash argon2id (pwdlib). `usuario_actual` (`backend/app/api/deps.py`): sin token → 401 `"Falta el token"`; token malo o `baja_procesada_en` no nulo → 401 `"Token inválido"`; perfil cliente/proveedor `bloqueado` → 403 `"El perfil está bloqueado. Contacta a Nexora"`; admin: `tipo_cuenta == administrador` si no → 403.
- Errores esperados por el frontend (`web/src/api.ts` `leerError`): `{"detail": "texto"}` o, en 422, `{"detail":[{"loc":["body","campo"],"msg":"..."}]}`.
- Frontend: `web/` Vite 7 + React 19 + TS + Tailwind 4 + shadcn, proxy Vite `/api`, `/salud`, `/uploads` → `http://127.0.0.1:8000`.

## Alcance EXCLUIDO (ESP32 / Dispositivo / Agente IA)
No portar a Laravel:
- Endpoints: todo `/api/v1/aparato/*`; `/admin/dispositivos*`; `PATCH /admin/tarifas/alquiler`.
- Servicios: `aparato.py`, `dispositivos.py`, `canal_voz.py`; las partes ESP32/alquiler/tokens IA dentro de `ingresos.py`, `tarifas.py`, `tablero.py`, `casos.py`, `auditoria.py`, `usuarios.py`.
- Tablas: `dispositivo_esp32`, `comando_esp32`, `alquiler_esp32`, `tarifa_alquiler` (y FKs/columnas que solo existan para ellas).
- Config: `APARATO_STT_URL`, `APARATO_TTS_URL`, `APARATO_CLAVE_MAESTRA`, `ESP32_ONLINE_SEGUNDOS`. Schemas `aparato.py`, `dispositivos.py`.
- Campos de respuesta en otros endpoints que solo describen dispositivos/alquiler/tokens IA: se eliminan de la respuesta Laravel y se retira su UI en React.
- `firmware/` no se toca.

## Decisiones de arquitectura
- Estructura monorepo: `api/` (Laravel 13), `web/` (React), `mobile/` (vacío: `README.md` + `.gitkeep`). El código `backend/` es legacy y no se necesita para ejecutar esta versión; su Compose de PostgreSQL vive en la raíz.
- BD: contenedor PostgreSQL 16 actual con bases `nexora_api` y `nexora_api_test`.
- Esquema: migraciones Laravel que reproducen el esquema final de `esquema_python.sql` sin tablas excluidas. PK `uuid`, enums como `string` + PHP backed enums con casts, `timestampTz`, `decimal(12,2)`, coordenadas `decimal(9,6)`/`decimal(10,6)`.
- Auth: Laravel Sanctum tokens Bearer (`personal_access_tokens` con `uuidMorphs('tokenable')`), `HASH_DRIVER=argon2id`, expiración `ACCESS_TOKEN_EXPIRE_MINUTES`.
- Contrato JSON idéntico: `JsonResource::withoutWrapping()`, snake_case, errores `{"detail": ...}` / 422 Pydantic-like, locale `es`.
- Rutas: `routes/api.php` carga `routes/api_v1/*.php`; `/salud` en `routes/web.php`.
- Archivos: disco `uploads` en `public_path('uploads')` + adaptador Cloudinary con fallback local.
- Job 24 h: `php artisan nexora:vencer` + schedule diario.

## Fases
- Fase 0: Preparación y contrato — **COMPLETADA** (`esquema_python.sql`, `catalogo.json`, 37 endpoints golden).
- Fase 1: Esqueleto Laravel 13, migraciones (23 tablas) y modelos Eloquent (21 enums, 23 modelos) — **COMPLETADA**.
- Fase 2: Base transversal (auth Sanctum, middlewares, servicios compartidos, `CONVENCIONES.md`, seeders idempotentes) — **COMPLETADA**.
- Fase 3+: Migración por módulos (Cuentas, Catálogo y geo, Mercado, Servicios y expediente, Tableros y métricas) — **COMPLETADA** (74 rutas API).
- Fase 5: Paridad global (`comparar.py`: 34/37 `[OK]`, 3 diferencias esperadas por exclusión ESP32 en `DIFERENCIAS.md`) — **COMPLETADA**.
- Fase 6: Frontends (`web/`, adaptado con `VITE_API_URL` y sin UI ESP32/IA, `pnpm build` OK; `mobile/` vacío con `README.md` y `.gitkeep`; proxy Vite verificado con las 5 cuentas demo, smoke visual en Chrome omitido por falta de `DevToolsActivePort`) — **COMPLETADA**.
- Fase 7: Documentación (`ARRANQUE.md`) y cierre — **COMPLETADA**.
