# Arranque de Nexora

Los comandos de contenedores usan Podman. Si utilizas Docker, sustituye `podman compose` por `docker compose`.

Necesitas Git, Podman o Docker, PHP 8.5 o superior, Composer, Node.js y pnpm.

Los comandos de esta guía funcionan en CMD y PowerShell. Ejecuta los comandos desde la carpeta del proyecto, salvo que se indique lo contrario.

## Primera configuración

### 1. Iniciar la base de datos

```text
podman compose up -d
```

Crea las bases de datos de la API y las pruebas una sola vez. Si ya existen, omite estos comandos:

```text
podman compose exec -T db psql -U nexora -d postgres -c "CREATE DATABASE nexora_api;"
podman compose exec -T db psql -U nexora -d postgres -c "CREATE DATABASE nexora_api_test;"
```

### 2. Preparar la API

```text
cd api
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
```

### 3. Preparar el frontend

En una terminal nueva, desde la carpeta del proyecto:

```text
cd web
copy .env.example .env
pnpm install
```

## Arranque habitual

1. Inicia la base de datos desde la carpeta del proyecto:

   ```text
   podman compose up -d
   ```

2. En una terminal, inicia la API:

   ```text
   cd api
   php artisan serve --port=8000
   ```

   La API estará disponible en http://127.0.0.1:8000. Puedes comprobarla en http://127.0.0.1:8000/salud.

3. En otra terminal, inicia el frontend:

   ```text
   cd web
   pnpm dev
   ```

   Abre http://localhost:5173.

Para ejecutar el scheduler de vencimientos, abre otra terminal y ejecuta:

```text
cd api
php artisan schedule:work
```

## Apagar

Detén la API y el frontend con `Ctrl + C`. Para apagar también la base de datos:

```text
podman compose down
```
