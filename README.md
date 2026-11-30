# Schedulify API

[![CI](https://github.com/brunovhk/schedulify-api/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/brunovhk/schedulify-api/actions/workflows/ci.yml)
[![Coverage](https://img.shields.io/badge/coverage-100%25-brightgreen)](#testing--quality)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%208-brightgreen)](phpstan.neon)
[![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

A REST API for booking appointments between clients and service providers (clinics, studios, consultancies). It computes open time slots from each provider's working hours, prevents double-booking even under concurrent requests, and enforces the full appointment lifecycle.

**Highlights**

- **Availability engine:** open slots on a 15-minute grid that respect working hours, lunch breaks, and existing bookings, cached in Redis with versioned invalidation.
- **Concurrency-safe booking:** bookings for the same provider are serialized with a row lock, so a slot can never be taken twice.
- **Domain rules in a service layer:** no past bookings, no inactive providers or services, no client in two places at once, valid status transitions only.
- **Thin controllers:** FormRequests for validation, Policies for authorization, Services for business logic, API Resources for every response.
- **Quality gates:** PHPStan level 8, Pint, 386 tests at 100% coverage on SQLite and MySQL, concurrency proven against real row locks, OpenAPI docs verified against the routes in CI.

---

## Table of contents

- [Quickstart (2 minutes)](#quickstart-2-minutes)
- [Demo credentials](#demo-credentials)
- [API documentation](#api-documentation)
- [Endpoints](#endpoints)
- [Business rules](#business-rules)
- [Architecture](#architecture)
- [Data model](#data-model)
- [Testing & quality](#testing--quality)
- [Configuration](#configuration)
- [License](#license)

---

## Quickstart (2 minutes)

Requirements: **Docker** with **Docker Compose**. Nothing else needs to be installed on the host.

```bash
git clone https://github.com/brunovhk/schedulify-api.git
cd schedulify-api

cp .env.example .env
docker compose up -d --build

docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

That's it:

| What | Where |
|---|---|
| API | http://localhost:8000/api |
| Interactive docs (Swagger UI) | http://localhost:8000/api/documentation |
| Health check | http://localhost:8000/up |

Try it from the terminal (the examples use [`jq`](https://jqlang.org/) to read JSON):

```bash
TOKEN=$(curl -s -X POST http://localhost:8000/api/auth/login \
  -H "Accept: application/json" \
  -d email=admin@schedulify.test -d password=password | jq -r .data.access_token)

curl -s -H "Authorization: Bearer $TOKEN" \
  "http://localhost:8000/api/providers/2/availability?date=$(date -d 'next monday' +%F)&service_id=3" | jq
```

> Ports 8000, 3306, and 6379 are used by default. Change `APP_PORT`, `FORWARD_DB_PORT`, or `FORWARD_REDIS_PORT` in `.env` if any of them is taken.

## Demo credentials

The seeder creates a complete clinic: 5 providers (one inactive), 7 services (one discontinued), 30 clients, and about 550 appointments spread over two weeks back and two weeks ahead, with no overlaps.

| Role | Email | Password | Can do |
|---|---|---|---|
| Admin | `admin@schedulify.test` | `password` | Everything |
| Staff | `staff@schedulify.test` | `password` | Read the catalog, register and update clients, book appointments and change their status (except marking no-shows) |

Log in as staff to see role-based `403` responses.

## API documentation

- **Swagger UI:** http://localhost:8000/api/documentation. Click **Authorize**, paste the token from `POST /api/auth/login`, and use **Try it out**. The raw OpenAPI 3.0 spec is committed at [`storage/api-docs/api-docs.json`](storage/api-docs/api-docs.json).
- **Postman:** import [`docs/postman/schedulify-api.postman_collection.json`](docs/postman/schedulify-api.postman_collection.json) and [`docs/postman/schedulify-api.postman_environment.json`](docs/postman/schedulify-api.postman_environment.json), then select the **Schedulify (local)** environment. A token is obtained automatically, and the **Scheduling** folder runs end to end: it finds next Monday's first open slot, books it, confirms it, reschedules it to the last open slot of the day, and cancels it.

The spec is generated from PHP attributes on the controllers, FormRequests, and Resources. After changing an endpoint, run `php artisan l5-swagger:generate`; CI fails if the committed spec is stale.

## Endpoints

All endpoints except login require `Authorization: Bearer <token>`.

| Method | Endpoint | Description | Access |
|---|---|---|---|
| `POST` | `/api/auth/login` | Issue a token with its `expires_at` (5 attempts/min per email + IP) | Public |
| `POST` | `/api/auth/logout` | Revoke the current token | Any user |
| `GET` | `/api/auth/me` | Current user | Any user |
| `GET` | `/api/providers` | List, filter by `search`, `is_active`, `service_id` | Any user |
| `POST` | `/api/providers` | Create, with offered `service_ids` | Admin |
| `GET` | `/api/providers/{id}` | Show with services | Any user |
| `PATCH` | `/api/providers/{id}` | Partial update | Admin |
| `DELETE` | `/api/providers/{id}` | Delete (409 if it has appointments) | Admin |
| `GET` | `/api/providers/{id}/schedules` | Weekly working hours | Any user |
| `PUT` | `/api/providers/{id}/schedules` | Replace the whole week atomically | Admin |
| `GET` | `/api/providers/{id}/availability` | Open slots for `date` and `service_id` | Any user |
| `GET` | `/api/services` | List, filter by `search`, `is_active`, `provider_id` | Any user |
| `POST` | `/api/services` | Create | Admin |
| `GET` | `/api/services/{id}` | Show | Any user |
| `PATCH` | `/api/services/{id}` | Partial update | Admin |
| `DELETE` | `/api/services/{id}` | Delete (409 if it has appointments) | Admin |
| `GET` | `/api/clients` | List, `search` by name, email, or phone | Any user |
| `POST` | `/api/clients` | Register | Any user |
| `GET` | `/api/clients/{id}` | Show | Any user |
| `PATCH` | `/api/clients/{id}` | Partial update | Any user |
| `DELETE` | `/api/clients/{id}` | Delete (409 if it has appointments) | Admin |
| `GET` | `/api/appointments` | List, filter by `date`, `provider_id`, `client_id`, `status` | Any user |
| `POST` | `/api/appointments` | Book | Any user |
| `GET` | `/api/appointments/{id}` | Show with provider, service, and client | Any user |
| `PATCH` | `/api/appointments/{id}/reschedule` | Move to a new start time (same provider, service, and client) | Any user |
| `PATCH` | `/api/appointments/{id}/status` | Change status (`no_show` is admin-only) | Any user |

List endpoints are paginated (`page`, `per_page` up to 100) and return `data`, `links`, and `meta`.

## Business rules

**Availability** (`AvailabilityService`)

- Candidate slots start every 15 minutes from the opening time and last exactly the service duration.
- A slot is offered only if it fits entirely inside working hours, does not touch the break, and does not overlap a `scheduled` or `confirmed` appointment. Intervals are half-open, so back-to-back bookings are allowed.
- Slots that already started are never returned. They are filtered after the cache read, so a cached day stays correct as time passes.
- Results are cached in Redis per provider, day, and duration. Every booking, status change, or schedule change bumps a per-provider version number that is part of the cache key, so stale entries become unreachable immediately without scanning Redis.

**Booking** (`AppointmentService`)

| Rule | Response |
|---|---|
| Start time in the past | `422 appointment_in_past` |
| Outside working hours, during the break, or on a day off | `422 outside_working_hours` |
| Inactive provider / inactive service | `422 provider_inactive` / `422 service_inactive` |
| Provider does not offer the service | `422 service_not_offered` |
| Provider already booked at that time | `409 slot_unavailable` |
| Client already booked at that time (any provider) | `409 client_unavailable` |

The provider row is locked (`SELECT ... FOR UPDATE`) for the whole check-and-insert transaction, which serializes concurrent bookings for the same provider while bookings for other providers proceed in parallel. This is verified on MySQL by racing six separate processes for the same slot: exactly one wins (see [Testing & quality](#testing--quality)).

**Status lifecycle** (`AppointmentStatus` enum)

```mermaid
stateDiagram-v2
    [*] --> scheduled
    scheduled --> confirmed
    scheduled --> cancelled
    confirmed --> completed
    confirmed --> cancelled
    confirmed --> no_show
    completed --> [*]
    cancelled --> [*]
    no_show --> [*]
```

`completed` and `no_show` can only be recorded after the appointment starts. Invalid transitions return `422 invalid_status_transition`.

**Rescheduling.** `scheduled` and `confirmed` appointments can move to a new start time with the same provider, service, and client. The new slot goes through every booking rule above (the appointment never conflicts with its own current slot), under the same provider lock. A confirmed appointment returns to `scheduled`, since the new time must be confirmed again. Finished appointments return `422 appointment_not_reschedulable`.

**Data integrity**

- Providers, services, and clients with appointment history cannot be deleted (`409 resource_in_use`); deactivation is the supported path.
- Replacing a provider's schedule is rejected with `409 schedule_conflict` if upcoming appointments would fall outside the new hours.

**Error format.** Every error shares one envelope:

```json
{ "message": "The provider already has an appointment at the requested time.", "code": "slot_unavailable" }
```

Validation errors add an `errors` object keyed by field. Missing records return `404 {"message": "Provider not found.", "code": "not_found"}`.

## Architecture

```mermaid
flowchart LR
    Client([HTTP client]) --> MW[Middleware<br/>auth:sanctum, throttle,<br/>ForceJsonResponse]
    MW --> FR[FormRequest<br/>validation]
    FR --> C[Controller<br/>orchestration only]
    C --> P[Policy<br/>authorization]
    C --> S[Service<br/>business rules]
    S --> M[(Eloquent models<br/>MySQL)]
    S --> R[(Redis<br/>availability cache)]
    C --> JR[JsonResource<br/>response shape]
    S -. throws .-> E[DomainException<br/>409 / 422 JSON]
```

Controllers never query the database or hold business logic. A typical action receives a FormRequest, calls `$this->authorize()`, delegates to a service, and returns a Resource:

```php
public function store(StoreAppointmentRequest $request): JsonResponse
{
    $this->authorize('create', Appointment::class);

    $appointment = $this->appointmentService->book($request->newAppointment());

    return (new AppointmentResource($appointment))->response()->setStatusCode(201);
}
```

```
app/
├── Data/            Immutable value objects (TimeSlot, WorkingDay, NewAppointment, ...)
├── Enums/           AppointmentStatus (lifecycle rules), UserRole, Weekday
├── Exceptions/      DomainException base + scheduling exceptions rendered as JSON
├── Filters/         Typed query filters for index endpoints
├── Http/
│   ├── Controllers/ Thin controllers
│   ├── Middleware/  ForceJsonResponse
│   ├── Requests/    One FormRequest per write endpoint
│   └── Resources/   API Resources (every response goes through one)
├── Models/          Eloquent models with typed properties and query scopes
├── OpenApi/         Global OpenAPI definitions (info, security, shared schemas)
├── Policies/        One policy per exposed model
└── Services/        AvailabilityService, AppointmentService, AuthService, ...
```

Every PHP file declares `strict_types=1`, and every property, parameter, and return value is typed.

## Data model

```mermaid
erDiagram
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : "authenticates with"
    PROVIDERS ||--o{ PROVIDER_SCHEDULES : "works"
    PROVIDERS ||--o{ PROVIDER_SERVICE : "offers"
    SERVICES ||--o{ PROVIDER_SERVICE : "offered by"
    PROVIDERS ||--o{ APPOINTMENTS : "attends"
    SERVICES ||--o{ APPOINTMENTS : "booked as"
    CLIENTS ||--o{ APPOINTMENTS : "books"

    USERS {
        bigint id PK
        string name
        string email UK
        string password
        string role "admin | staff"
    }
    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
        string name "device name"
        string token UK
    }
    PROVIDERS {
        bigint id PK
        string name
        string email UK
        string phone
        string specialty
        boolean is_active
    }
    SERVICES {
        bigint id PK
        string name
        text description
        smallint duration_minutes
        int price_cents
        boolean is_active
    }
    PROVIDER_SERVICE {
        bigint provider_id PK, FK
        bigint service_id PK, FK
    }
    PROVIDER_SCHEDULES {
        bigint id PK
        bigint provider_id FK
        tinyint day_of_week "1 Mon .. 7 Sun, unique per provider"
        time start_time
        time end_time
        time break_start "nullable"
        time break_end "nullable"
    }
    CLIENTS {
        bigint id PK
        string name
        string email UK
        string phone
        text notes
    }
    APPOINTMENTS {
        bigint id PK
        bigint provider_id FK
        bigint service_id FK
        bigint client_id FK
        datetime starts_at
        datetime ends_at
        string status
        text notes
    }
```

Appointments use `ON DELETE RESTRICT` foreign keys so history is never orphaned, and an index on `(provider_id, starts_at, ends_at)` backs the overlap queries.

## Testing & quality

```bash
docker compose exec app composer lint            # Pint (Laravel preset + strict types)
docker compose exec app composer analyse         # PHPStan level 8 (Larastan)
docker compose exec app composer test:coverage   # PHPUnit with PCOV, fails below 80%
docker compose exec app composer test:mysql      # whole suite on MySQL, including concurrency tests
docker compose exec app composer quality         # lint + analyse + test:coverage
```

- **386 tests, 100% line coverage**, run in random order. The default run uses in-memory SQLite; `test:mysql` runs the same suite against the `schedulify_testing` MySQL database.
- **Unit tests** cover every public method in `app/Services` and `app/Enums`, plus the value objects, with time travel for deterministic boundaries: exactly now, opening and closing times, break edges, back-to-back and enveloping overlaps, cache invalidation.
- **Feature tests** cover every route for `200/201/204`, `401`, `403`, `404`, `409`, and `422`.
- **Documentation tests** fail if a route is undocumented, a `$ref` is broken, or the Postman collection targets an endpoint that does not exist.
- **Concurrency tests** (MySQL only, skipped on SQLite) prove the booking lock: a competing transaction holding the provider row makes a booking wait instead of proceeding, a lock on one provider never blocks another, and six processes racing for the same slot produce exactly one appointment. Removing the lock makes them fail.

> The `schedulify_testing` database is created automatically when the MySQL volume is first initialized. On an older volume, create it once with:
> `docker compose exec mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" < /docker-entrypoint-initdb.d/01-create-testing-database.sql'`

**Continuous integration** ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) runs on every pull request and push to `main`: Pint, PHPStan, PHPUnit with the 80% coverage gate, the full suite on a MySQL 8.0 service container, and a check that the committed OpenAPI spec matches the code.

## Configuration

Behavior is configurable in `.env` (see [`config/scheduling.php`](config/scheduling.php) and [`config/sanctum.php`](config/sanctum.php)):

| Variable | Default | Description |
|---|---|---|
| `SANCTUM_TOKEN_EXPIRATION` | `10080` | API token lifetime in minutes (7 days); `null` issues tokens that never expire |
| `SCHEDULING_SLOT_INTERVAL` | `15` | Minutes between candidate slot start times |
| `SCHEDULING_AVAILABILITY_CACHE_TTL` | `600` | Seconds an availability result stays cached |
| `SCHEDULING_BOOKING_HORIZON_DAYS` | `90` | How far ahead availability can be queried |

All dates and times are stored and returned in UTC (ISO 8601). Bookings accept any UTC offset and normalize it.

Expired tokens are rejected immediately. The `scheduler` container runs Laravel's scheduler, which deletes them from the database once a day (`sanctum:prune-expired`).

## License

Released under the [MIT License](LICENSE).
