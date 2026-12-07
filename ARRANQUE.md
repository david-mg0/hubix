# Arranque de Nexora

Tres piezas desacopladas: base de datos PostgreSQL, API REST en Laravel 13 (`api/`) y frontend React (`frontend/`). La carpeta `mobile/` queda reservada y vacía para el futuro cliente React Native (Expo), y `backend/` (Python/FastAPI) se conserva únicamente como referencia legacy.

## Requisitos
- Git, Podman (o Docker: cambia `podman` por `docker`)
- PHP ≥ 8.5 (con `pdo_pgsql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `curl`, `bcmath`, `argon2id`), Composer
- Node.js, pnpm

## 1. Base de datos

```powershell
podman compose -f backend/compose.yaml up -d
```

Si es la primera vez y no existe la base `nexora_api`:

```powershell
podman exec backend_db_1 psql -U nexora -d postgres -c "CREATE DATABASE nexora_api;"
podman exec backend_db_1 psql -U nexora -d postgres -c "CREATE DATABASE nexora_api_test;"
```

## 2. API Laravel (`api/`)

**Primera vez:**

```powershell
cd api
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
```

**Cada vez:**

```powershell
cd api
php artisan serve --port=8000
```

Comprobar: http://127.0.0.1:8000/salud

**Scheduler (opcional, ciclo 24 h de vencimientos):**

```powershell
cd api
php artisan schedule:work
```

### Datos de prueba

`php artisan migrate --seed` (o `php artisan db:seed`, idempotente) siembra 44 cuentas demo con contraseña `demo12345`:

| Lugar | Nombre | Correo | Contraseña |
|-------|--------|--------|------------|
| administrador | Héctor Rivas | `admin@example.com` | `demo12345` |
| cliente | Daniela Camacho | `cliente@example.com` | `demo12345` |
| empresa | Luis Armendáriz (Nortec) | `proveedor@example.com` | `demo12345` |
| técnico | Gerardo Núñez | `tecnico@example.com` | `demo12345` |
| negocio | Nora Espinoza | `negocio@example.com` | `demo12345` |

## 3. Frontend Web (`frontend/`)

En otra terminal (con `api/` corriendo en el puerto 8000):

**Primera vez:**

```powershell
cd frontend
Copy-Item .env.example .env
pnpm install
```

**Cada vez:**

```powershell
cd frontend
pnpm dev
```

Abrir: http://localhost:5173

## 4. App Móvil (`mobile/`)

Pendiente de implementación (React Native / Expo). Consumirá la misma API `/api/v1` mediante tokens Sanctum Bearer.

## Apagar

1. `Ctrl + C` en frontend y API.
2. Opcional — apagar la base:

```powershell
podman compose -f backend/compose.yaml down
```
