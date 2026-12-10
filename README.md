# ASVP · Backend (Laravel 13 + Inertia + PostgreSQL 18)

Monolito modular Laravel que sirve el documento Blade/Inertia, persiste corridas y cola en PostgreSQL 18, y ejecuta el worker (`queue:work database`) usando la misma imagen PHP 8.5.13 (`docker/php/Dockerfile`) que la web.

## Alcance actual (I1-03)

- `GET /healthz`: verificación de salud HTTP + PostgreSQL.
- `GET /`: pantalla Inertia `Home` con props de runtime desde Laravel.
- `GET /smoke-runs`, `POST /smoke-runs`, `GET /smoke-runs/{id}`: listado, despacho transaccional (`afterCommit`) e inspección de integridad de evidencia en el disco `evidence`.
- `php artisan asvp:smoke:run`: crea y encola una corrida técnica contra el fixture local, espera al worker con timeout acotado y diagnóstico, y evalúa determinísticamente el criterio.
- `php artisan asvp:smoke:verify {id}`: verifica existencia y SHA-256 de la evidencia persistida por ID sin reejecutar ni regenerar.

## Ejecución en contenedores (sin PHP/Composer en el host)

Desde la raíz del proyecto:

```powershell
docker compose run --rm --no-deps web composer validate --strict
docker compose run --rm --no-deps web composer check-platform-reqs
docker compose run --rm --no-deps web vendor/bin/pint --test
docker compose run --rm --no-deps web vendor/bin/phpstan analyse
docker compose run --rm --no-deps -e XDEBUG_MODE=coverage web vendor/bin/pest --coverage
docker compose run --rm --no-deps web composer audit --locked
```

Ver `.env.example` para las variables de configuración (`DB_*`, `ASVP_*`, `VITE_*`).
