# Pharmacovigilance Alert System

The Pharmacovigilance Alert System helps an authenticated operator identify customers who purchased medication from a specified lot, review related orders and customer details, and issue safety notifications with an auditable delivery status.

The application was developed as part of the LifeFile Full Stack technical assessment. It is a demonstration system, not a certified clinical product or a production-ready pharmacovigilance platform.

## Table of Contents

- [Project Overview](#project-overview)
- [Features](#features)
- [Technology Stack](#technology-stack)
- [Architecture](#architecture)
- [Project Structure](#project-structure)
- [Database Design](#database-design)
- [Prerequisites](#prerequisites)
- [Local Installation](#local-installation)
- [Environment Configuration](#environment-configuration)
- [Demo Credentials](#demo-credentials)
- [Application Walkthrough](#application-walkthrough)
- [API Documentation](#api-documentation)
- [Alert Delivery and Audit Strategy](#alert-delivery-and-audit-strategy)
- [CSV Export](#csv-export)
- [Security](#security)
- [Automated Testing](#automated-testing)
- [Isolated Testing Database Setup](#isolated-testing-database-setup)
- [Technical Decisions](#technical-decisions)
- [Assumptions](#assumptions)
- [Known Limitations](#known-limitations)
- [Future Improvements](#future-improvements)
- [AI Assistance](#ai-assistance)

## Project Overview

The central workflow starts with a medication lot number. The backend finds orders purchased within a date range that contain one or more medications from that lot. An operator can then:

- Review matching orders without duplicating an order when it has multiple affected line items.
- Inspect complete order and customer details.
- Notify one customer about one affected order.
- Select multiple affected orders and send one grouped email per customer.
- Export the full filtered result set to CSV.
- Retain an audit record identifying the operator, recipient, order, lot, status, and confirmed transport timestamp.

The application uses fictional demonstration data. Email content provides general medication safety guidance and directs recipients to a pharmacy or healthcare professional; it does not provide individualized clinical advice.

## Features

### Core assessment functionality

- Username and password authentication.
- Stateful, session-based authentication with Laravel Sanctum.
- Protected API endpoints and Vue Router navigation guards.
- Exact medication-lot search.
- Default window covering today and the previous 29 calendar days.
- Custom inclusive date ranges.
- Paginated and stably ordered order results.
- Complete order and customer detail views.
- Individual medication safety emails.
- Persistent alert audit records.

### Additional functionality

- Bulk alerts grouped into one email per customer within the request.
- Duplicate prevention shared by individual and bulk delivery paths.
- Per-customer partial-failure reporting for bulk requests.
- Conservative `unconfirmed` handling when the mail transport cannot confirm acceptance.
- CSV export of all matching affected items, independent of UI pagination and selection.
- Spreadsheet formula-injection mitigation and sanitized filenames.
- Responsive Vue interface with reusable modals, tables, filters, pagination, selection, and export controls.
- Automated backend coverage for infrastructure, authentication, search, details, alerting, database constraints, and CSV export.
- Docker Compose infrastructure for MySQL and Mailpit.

The project does not implement SMS, asynchronous email workers, external email providers, or role-based permissions.

## Technology Stack

Versions in the “verified or locked” column were inspected in the development environment or lockfiles. Declared requirements come from package manifests or package engine constraints.

| Area | Technology | Verified or locked version | Declared baseline | Responsibility |
| --- | --- | --- | --- | --- |
| Backend | PHP | 8.4.24 | `^8.3` | Application runtime |
| Backend | Laravel Framework | 13.45.0 | `^13.17` | HTTP, validation, Eloquent, mail, resources, and services |
| Backend | Laravel Sanctum | 4.5.0 | `^4.0` | Stateful SPA authentication |
| Frontend | Vue | 3.5.46 | Vue 3 | Component-based interface |
| Frontend | TypeScript | 6.0.3 | `^6.0.3` | Frontend contracts and application logic |
| Frontend | Vue Router | 4.6.5 | `^4.6.5` | Client-side navigation and guards |
| Frontend | Axios | 1.22.0 | `^1.22.0` | Same-origin API client and XSRF handling |
| Frontend | Tailwind CSS | 4.3.5 | `^4.0.0` | Interface styling |
| Frontend | Vite | 8.4.1 | `^8.0.0` | Development server and asset build |
| Database | MySQL | 8.4 | Docker image `mysql:8.4` | Development and integration-test persistence |
| Infrastructure | Docker Compose | Current local installation | Compose specification | MySQL and Mailpit orchestration only |
| Infrastructure | Mailpit | `v1` image | `axllent/mailpit:v1` | Local SMTP capture |
| Testing | PHPUnit | 12.5.45 | `^12.5.12` | Unit and feature tests |

The inspected workstation used Composer 2.11.3, Node.js 22.21.0, and npm 10.9.4. Vite 8 requires Node.js `^20.19.0` or `>=22.12.0`.

## Architecture

The repository combines Laravel and a Vue single-page application. Laravel serves the Blade shell and Vite assets; Vue Router handles `/pharmacovigilance/*`; Axios calls same-origin Laravel endpoints under `/api`.

```mermaid
flowchart LR
    Browser[Browser]
    Vue[Vue SPA<br/>views and components]
    Client[Composables and Axios services]
    Routes[Laravel routes and middleware<br/>Sanctum, CSRF, throttling]
    Requests[Form Requests]
    Controllers[API Controllers]
    Services[Application Services]
    Resources[API Resources]
    Models[Eloquent Models]
    Mailables[Mailables and Blade templates]
    MySQL[(MySQL 8.4)]
    Mailpit[Mailpit SMTP capture]

    Browser --> Vue
    Vue --> Client
    Client --> Routes
    Routes --> Requests
    Requests --> Controllers
    Controllers --> Services
    Controllers --> Resources
    Services --> Models
    Resources --> Models
    Models --> MySQL
    Services --> Mailables
    Mailables --> Mailpit
    Resources --> Client

    subgraph Infra[Docker Compose infrastructure]
        MySQL
        Mailpit
    end
```

Docker does not run PHP, Laravel, Node.js, or Vite in this repository. Those processes run on the host; Compose supplies only MySQL and Mailpit.

### Backend responsibilities

- **Routes and middleware:** public/protected endpoints, route constraints, Sanctum, CSRF, and throttles.
- **Controllers:** coordinate validated input, services, route-model-bound records, and responses.
- **Form Requests:** authorize and validate credentials, filters, order IDs, lot numbers, pagination, and bulk limits.
- **Services:** order search, individual alerting, bulk alerting, and streamed CSV export.
- **Eloquent models:** persistence, casts, and relationships.
- **API Resources:** customer, order-detail, and search-result representations.
- **Mailables and Blade templates:** escaped HTML safety notifications.

### Frontend responsibilities

- **Views:** login and order-search screens.
- **Components:** filters, summaries, tables, pagination, selection, modals, bulk controls, and export.
- **Composables:** authentication, searches, selection, and asynchronous detail state.
- **API services:** Axios requests and response handling.
- **TypeScript contracts:** authentication, order, customer, alert, pagination, and bulk payloads.

### Authentication model

The SPA requests `/sanctum/csrf-cookie`, then posts credentials to `/api/login`. Laravel regenerates the session after login. Subsequent calls send the session cookie and XSRF token. Protected routes use `auth:sanctum`; logout invalidates the session and regenerates the CSRF token.

## Project Structure

```text
app/
├── Http/
│   ├── Controllers/Api/     # Authentication, orders, customers, alerts, export
│   ├── Requests/            # Authorization and validation
│   └── Resources/           # JSON representations
├── Mail/                    # Individual and bulk mailables
├── Models/                  # Eloquent domain models
└── Services/                # Search, alert, bulk, and CSV logic
database/
├── migrations/              # Application and framework schema
├── seeders/                 # Fictional demonstration data
└── factories/               # User test factory
resources/
├── css/app.css
├── js/
│   ├── components/          # Reusable Vue components
│   ├── composables/         # Composition API state and behavior
│   ├── router/              # Vue Router configuration
│   ├── services/            # Axios clients
│   ├── types/               # TypeScript contracts
│   └── views/               # Login and order views
└── views/
    ├── app.blade.php        # SPA host
    └── emails/              # Email templates
routes/
├── api.php
└── web.php
tests/
├── Feature/                 # HTTP, database, mail, and infrastructure behavior
├── Unit/                    # Grant validation and unit checks
└── TestCase.php             # Pre-RefreshDatabase safety barrier
compose.yaml                 # MySQL and Mailpit
phpunit.xml                  # Isolated test environment
vite.config.js               # Vue, Tailwind, and Laravel Vite integration
```

## Database Design

```mermaid
erDiagram
    USERS ||--o{ ALERTS : creates
    CUSTOMERS ||--o{ ORDERS : places
    CUSTOMERS ||--o{ ALERTS : receives
    ORDERS ||--o{ ORDER_ITEMS : contains
    MEDICATIONS ||--o{ ORDER_ITEMS : references
    ORDERS ||--o{ ALERTS : audited_for

    USERS {
        bigint id PK
        string username UK
        string email UK
        string password
    }
    CUSTOMERS {
        bigint id PK
        string name
        string email
        string phone "nullable"
    }
    MEDICATIONS {
        bigint id PK
        string name
        string lot_number
    }
    ORDERS {
        bigint id PK
        bigint customer_id FK
        date purchase_date
    }
    ORDER_ITEMS {
        bigint id PK
        bigint order_id FK
        bigint medication_id FK
        int quantity
    }
    ALERTS {
        bigint id PK
        bigint user_id FK
        bigint customer_id FK
        bigint order_id FK
        string lot_number
        string recipient_email
        string status
        timestamp sent_at "nullable"
    }
```

| Table | Responsibility and constraints |
| --- | --- |
| `users` | Operators. `username` and `email` are unique; passwords are hashed. |
| `customers` | Notification recipients and order owners; phone is nullable. |
| `medications` | Medication name and lot; `lot_number` has an index. |
| `orders` | Customer purchase; restricted customer foreign key and indexed `purchase_date`. |
| `order_items` | Order-to-medication lines; restricted foreign keys and `(medication_id, order_id)` composite index. |
| `alerts` | Delivery audit context and status; restricted foreign keys and unique `(order_id, lot_number)`. |

Search uses `whereHas()` to select an order once and constrained eager loading to return its matching line items. An order with multiple medications from the requested lot therefore appears once with multiple `affected_medications`.

## Prerequisites

- Git.
- PHP `^8.3`; PHP 8.4.24 was used for the latest verification.
- Composer 2.
- Node.js compatible with Vite 8 (`^20.19.0` or `>=22.12.0`).
- npm and the committed lockfile.
- Docker Engine or Docker Desktop.
- Docker Compose v2 (`docker compose`).
- PHP extensions required by Laravel and MySQL, including PDO with `pdo_mysql`, OpenSSL, Ctype, DOM/XML, Fileinfo, Filter, Hash, JSON, Mbstring, Session, and Tokenizer.

Confirm that `php -m` includes `PDO` and `pdo_mysql`.

## Local Installation

The configured remote is `https://github.com/JuanIcesi/pharmacovigilance-alert-system.git`. If access is restricted, an authorized GitHub account is required.

### Windows PowerShell

```powershell
git clone https://github.com/JuanIcesi/pharmacovigilance-alert-system.git
Set-Location pharmacovigilance-alert-system
composer install
npm.cmd ci
Copy-Item .env.example .env
docker compose up -d
docker compose ps
php artisan key:generate
php artisan migrate --seed --no-interaction
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8000
```

Use `npm.cmd` if PowerShell execution policy prevents `npm.ps1` from running. Otherwise, `npm ci` and `npm run build` are equivalent.

### Linux or macOS

```bash
git clone https://github.com/JuanIcesi/pharmacovigilance-alert-system.git
cd pharmacovigilance-alert-system
composer install
npm ci
cp .env.example .env
docker compose up -d
docker compose ps
php artisan key:generate
php artisan migrate --seed --no-interaction
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Open [http://localhost:8000/pharmacovigilance/login](http://localhost:8000/pharmacovigilance/login).

The initial MySQL volume creates the `pharmacovigilance` development schema and user defined in `compose.yaml`. `migrate --seed` applies pending migrations and inserts demonstration records; these instructions intentionally avoid `migrate:fresh`.

### Frontend development mode

The preceding path uses assets from `npm run build`. For hot module replacement, keep Laravel running and start Vite in another terminal with `npm.cmd run dev` on Windows or `npm run dev` on Linux/macOS. Both are not required simultaneously with a production-style build.

These commands were reviewed against the repository configuration. A clean installation in a new environment remains a final pre-delivery validation task.

## Environment Configuration

| Variable | `.env.example` value | Purpose |
| --- | --- | --- |
| `APP_NAME` | `Pharmacovigilance Alert System` | Application and sender name |
| `APP_ENV` | `local` | Local environment |
| `APP_URL` | `http://localhost:8000` | Laravel and SPA origin |
| `DB_CONNECTION` | `mysql` | Database driver |
| `DB_HOST` | `127.0.0.1` | Host-exposed MySQL |
| `DB_PORT` | `3307` | Host port mapped to container 3306 |
| `DB_DATABASE` | `pharmacovigilance` | Development schema |
| `DB_USERNAME` | `pharmacovigilance_user` | Development-only account |
| `DB_PASSWORD` | `pharmacovigilance_password` | Public development-only password |
| `SESSION_DRIVER` | `database` | Persistent local sessions |
| `SESSION_LIFETIME` | `120` | Lifetime in minutes |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:8000,127.0.0.1:8000` | Stateful SPA origins |
| `CACHE_STORE` | `database` | Local cache |
| `QUEUE_CONNECTION` | `database` | Local queue configuration; alert mail is synchronous |
| `MAIL_MAILER` | `smtp` | Local SMTP transport |
| `MAIL_HOST` | `127.0.0.1` | Mailpit SMTP host |
| `MAIL_PORT` | `1025` | Mailpit SMTP port |
| `MAIL_FROM_ADDRESS` | `alerts@example.test` | Fictional sender |
| `MAIL_FROM_NAME` | `${APP_NAME}` | Sender display name |

Generate `APP_KEY` with `php artisan key:generate`. These public local-development credentials are not appropriate for production; never publish real secrets, personal tokens, or production application keys.

## Demo Credentials

| Field | Value |
| --- | --- |
| Login | [http://localhost:8000/pharmacovigilance/login](http://localhost:8000/pharmacovigilance/login) |
| Username | `admin` |
| Password | `Admin123!` |
| Sample lot | `951357` |
| Mailpit | [http://localhost:8025](http://localhost:8025) |

These credentials are exclusively for local demonstration. Mailpit captures messages locally and does not deliver them to real customers.

## Application Walkthrough

1. Log in as `admin`.
2. Search for lot `951357` without dates to use the default 30-day window.
3. Review paginated results and affected line items.
4. Change the inclusive date range.
5. Open complete order details.
6. Open customer details.
7. Send an individual alert.
8. Inspect it in Mailpit.
9. Repeat the same order-and-lot request to observe duplicate prevention.
10. Select multiple orders, including at least one not already notified.
11. Send bulk notifications and inspect the per-customer summary.
12. Observe that historical alerts are skipped while eligible orders continue.
13. Export the current lot and dates to CSV.

Seeded dates are relative to the day each order is first created. Result counts depend on the seed date and previous seeder executions, so no fixed count is documented.

## API Documentation

### Endpoints

| Method | Endpoint | Purpose | Authentication |
| --- | --- | --- | --- |
| `GET` | `/sanctum/csrf-cookie` | Initialize stateful CSRF cookies | No |
| `POST` | `/api/login` | Create a session | No; 5 requests/minute |
| `GET` | `/api/user` | Return the authenticated operator | Required |
| `POST` | `/api/logout` | Invalidate the session | Required |
| `GET` | `/api/orders` | Search affected orders; primary frontend route | Required |
| `GET` | `/api/medications/search` | Equivalent alternate search route | Required |
| `GET` | `/api/orders/export` | Stream all matching items as CSV | Required; 10 requests/minute |
| `GET` | `/api/orders/{order}` | Return complete order details | Required |
| `GET` | `/api/customers/{customer}` | Return customer details | Required |
| `POST` | `/api/alerts/send` | Send one order-and-lot alert | Required; 20 requests/minute |
| `POST` | `/api/alerts/bulk` | Process up to 50 distinct orders | Required; 5 requests/minute |

The frontend uses `/api/orders`; `/api/medications/search` remains an equivalent search endpoint.

### Stateful authentication

Axios is configured with `withCredentials` and `withXSRFToken`. A non-browser client must first store cookies from:

```http
GET /sanctum/csrf-cookie HTTP/1.1
Host: localhost:8000
Origin: http://localhost:8000
Accept: application/json
```

For state-changing requests, send the cookies, an `Origin` or `Referer`, and the URL-decoded `XSRF-TOKEN` value as `X-XSRF-TOKEN`:

```http
POST /api/login HTTP/1.1
Host: localhost:8000
Origin: http://localhost:8000
Accept: application/json
Content-Type: application/json
Cookie: XSRF-TOKEN=...; pharmacovigilance-alert-system-session=...
X-XSRF-TOKEN: ...

{
  "username": "admin",
  "password": "Admin123!"
}
```

```json
{
  "message": "Login successful.",
  "user": {
    "id": 1,
    "name": "Pharmacovigilance Administrator",
    "username": "admin"
  }
}
```

This application uses session cookies, not Bearer tokens.

### Order search

```http
GET /api/orders?lot=951357&page=1&per_page=10 HTTP/1.1
Host: localhost:8000
Accept: application/json
Cookie: pharmacovigilance-alert-system-session=...
```

| Parameter | Rules | Behavior |
| --- | --- | --- |
| `lot` | Required string, maximum 50 characters | Exact lot |
| `start_date` | `YYYY-MM-DD`; required when either date is supplied | Inclusive lower boundary |
| `end_date` | `YYYY-MM-DD`, on or after `start_date` | Inclusive upper boundary |
| `page` | Optional integer, minimum 1 | Page number |
| `per_page` | Optional integer, 1–100; default 10 | Page size |

When both dates are omitted, `start_date` becomes today minus 29 days and `end_date` becomes today. Providing only one date returns `422`.

Representative response:

```json
{
  "data": [
    {
      "id": 1,
      "purchase_date": "2026-12-01",
      "customer": {
        "id": 1,
        "name": "James Miller",
        "email": "james@example.test",
        "phone": "+1-202-555-0101"
      },
      "affected_medications": [
        {
          "id": 1,
          "name": "Sample Medication A",
          "lot_number": "951357",
          "quantity": 2
        }
      ]
    }
  ],
  "links": {
    "first": "http://localhost:8000/api/orders?lot=951357&page=1",
    "last": "http://localhost:8000/api/orders?lot=951357&page=1",
    "prev": null,
    "next": null
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 1,
    "links": [
      {
        "url": null,
        "label": "&laquo; Previous",
        "page": null,
        "active": false
      },
      {
        "url": "http://localhost:8000/api/orders?lot=951357&page=1",
        "label": "1",
        "page": 1,
        "active": true
      },
      {
        "url": null,
        "label": "Next &raquo;",
        "page": null,
        "active": false
      }
    ],
    "path": "http://localhost:8000/api/orders",
    "per_page": 10,
    "to": 1,
    "total": 1
  },
  "filters": {
    "lot": "951357",
    "start_date": "2026-11-05",
    "end_date": "2026-12-04"
  }
}
```

Identifiers, dates, links, and counts are illustrative; the field structure matches the API Resource response.

### Order and customer details

`GET /api/orders/{order}` returns all order items, not only the searched lot:

```json
{
  "data": {
    "id": 1,
    "purchase_date": "2026-12-01",
    "customer": {
      "id": 1,
      "name": "James Miller",
      "email": "james@example.test",
      "phone": "+1-202-555-0101"
    },
    "items": [
      {
        "id": 1,
        "quantity": 2,
        "medication": {
          "id": 1,
          "name": "Sample Medication A",
          "lot_number": "951357"
        }
      }
    ]
  }
}
```

`GET /api/customers/{customer}` returns:

```json
{
  "data": {
    "id": 1,
    "name": "James Miller",
    "email": "james@example.test",
    "phone": "+1-202-555-0101"
  }
}
```

### Individual alert

```http
POST /api/alerts/send HTTP/1.1
Content-Type: application/json
Cookie: pharmacovigilance-alert-system-session=...
X-XSRF-TOKEN: ...

{
  "order_id": 1,
  "lot": "951357"
}
```

Successful response (`201 Created`):

```json
{
  "message": "Safety alert sent successfully.",
  "data": {
    "id": 1,
    "order_id": 1,
    "customer_id": 1,
    "lot_number": "951357",
    "recipient_email": "james@example.test",
    "status": "sent",
    "sent_at": "2026-12-04T14:30:00.000000Z"
  }
}
```

The server derives the recipient, customer, authenticated user, medication list, and audit status. Extra fields cannot override them.

### Bulk alert

`order_ids` must be a non-empty list of 1–50 distinct, existing positive integers. Every order must contain the requested lot.

```json
{
  "order_ids": [1, 2, 3],
  "lot": "951357"
}
```

Representative response:

```json
{
  "message": "Bulk safety alert processing completed.",
  "data": {
    "requested_orders": 3,
    "affected_customers": 2,
    "emails_sent": 1,
    "orders_sent": 2,
    "results": [
      {
        "customer_id": 1,
        "customer_name": "James Miller",
        "recipient_email": "james@example.test",
        "order_ids": [1, 2],
        "skipped_orders": [],
        "status": "sent"
      },
      {
        "customer_id": 3,
        "customer_name": "Michael Brown",
        "recipient_email": "michael@example.test",
        "order_ids": [],
        "skipped_orders": [{"order_id": 3, "status": "sent"}],
        "status": "skipped"
      }
    ]
  }
}
```

Bulk result statuses are `sent`, `skipped`, `unconfirmed`, `invalid_recipient`, and `conflict`. HTTP `200` means processing completed; individual customer results can still be skipped or unconfirmed.

### CSV export

```http
GET /api/orders/export?lot=951357&start_date=2026-11-01&end_date=2026-12-04 HTTP/1.1
Accept: text/csv
Cookie: pharmacovigilance-alert-system-session=...
```

The export applies the search rules for `lot`, `start_date`, and `end_date`. Pagination and selected IDs do not limit it.

### HTTP status codes

| Status | Meaning |
| --- | --- |
| `200` | Successful read, auth action, or completed bulk processing |
| `201` | Individual audit created and transport acceptance confirmed |
| `401` | Invalid credentials or unauthenticated request |
| `404` | Bound order or customer does not exist |
| `409` | Alert already exists for the order and lot |
| `419` | Session not initialized for a session-dependent auth action |
| `422` | Request or business validation failed |
| `429` | Endpoint throttle exceeded |
| `503` | Individual transport acceptance could not be confirmed |

Validation errors use Laravel's top-level `message` plus an `errors` object keyed by field.

## Alert Delivery and Audit Strategy

### Individual delivery

The service loads the order, customer, and only items from the requested lot; validates lot membership and recipient email; inserts a `pending` audit; sends synchronously; and changes the row to `sent` with `sent_at` only when the transport returns a `SentMessage`. An exception or null result is reported, persisted as `unconfirmed`, and returned as `503`.

### Bulk delivery

The complete selection is validated before mail is sent. Orders are grouped by customer. For each customer, a MySQL transaction locks existing matching alerts, skips historical rows, and reserves new `pending` rows. Mail is sent after the reservation commits. Reserved rows become `sent` or `unconfirmed`, and processing continues for other customers after a customer-level failure.

```mermaid
sequenceDiagram
    actor Operator
    participant API as Laravel API
    participant DB as MySQL
    participant Mail as Mail transport

    Operator->>API: Submit order IDs and lot
    API->>DB: Load and validate orders
    API->>API: Group by customer
    loop Each customer
        API->>DB: Begin reservation transaction
        DB-->>API: Lock and return existing alerts
        API->>DB: Insert pending alerts
        API->>DB: Commit reservation
        API->>Mail: Send one grouped email
        alt Transport confirms acceptance
            Mail-->>API: SentMessage
            API->>DB: Mark sent and set sent_at
        else Failure or uncertain result
            Mail-->>API: Exception or null
            API->>DB: Mark unconfirmed
        end
    end
    API-->>Operator: HTTP 200 with customer results
```

| Scope | Status | Meaning |
| --- | --- | --- |
| Database | `pending` | Audit reserved before the result is known |
| Database | `sent` | Transport returned confirmation; inbox delivery is not guaranteed |
| Database | `unconfirmed` | Transport acceptance is uncertain; manual review is required |
| Bulk result | `sent` | Customer email accepted and listed orders marked sent |
| Bulk result | `skipped` | All customer orders already had audit rows |
| Bulk result | `unconfirmed` | Delivery acceptance was uncertain |
| Bulk result | `invalid_recipient` | Customer email failed validation |
| Bulk result | `conflict` | Concurrent uniqueness conflict prevented reservation |

`pending` and `unconfirmed` rows are not automatically retried because the original message may have been delivered. The unique `(order_id, lot_number)` rule applies across both flows. SMTP and MySQL cannot form one atomic transaction, so exactly-once delivery is not claimed.

## CSV Export

Export reuses `OrderSearchService::query()`, preserving search lot/date semantics. It emits every matching item, independent of UI page and selection.

The 12 columns are:

1. `Order ID`
2. `Customer ID`
3. `Customer Name`
4. `Email`
5. `Phone`
6. `Purchase Date`
7. `Medication ID`
8. `Medication Name`
9. `Lot Number`
10. `Quantity`
11. `Alert Status`
12. `Alert Sent At`

Implementation details:

- UTF-8 BOM and CRLF rows generated with `fputcsv`.
- Chunks of 250 orders and one exact order/lot alert lookup per chunk.
- `not_alerted` when no audit exists.
- Leading apostrophe mitigation for formula-like customer and medication text.
- Transliteration and allow-listing for filenames.
- `Content-Type: text/csv; charset=UTF-8`.
- `Cache-Control: no-store, private`.
- `X-Content-Type-Options: nosniff`.

Mitigation reduces spreadsheet-execution risk but cannot guarantee identical behavior in every spreadsheet. Chunking bounds loaded orders; it does not create a global database snapshot.

## Security

- Hashed passwords and hidden password fields.
- Session regeneration after login and invalidation on logout.
- Sanctum protection and CSRF validation.
- Form Request validation and numeric route constraints.
- Rate limiting for login, export, and alert endpoints.
- Eloquent parameter binding.
- Escaped email templates.
- Server-side recipient and audit attribution.
- Foreign keys and database uniqueness constraints.
- CSV formula mitigation, filename sanitization, and download headers.
- Strictly isolated automated-test database.

Every authenticated operator currently has the same capabilities. There is no role-based authorization. No external audit, regulatory certification, or absolute security guarantee is claimed.

## Automated Testing

Latest verified backend result:

```text
156 tests passed
1,375 assertions
0 reported failures or errors
0 skipped tests
0 reported warnings or deprecations
```

The suite also passed in randomized order with seed `951357`. Coverage was not measured, so no percentage is reported.

Coverage includes infrastructure isolation, grant parsing, authentication, protected endpoints, search, dates, pagination, details, individual/bulk alerts, duplicates, mail failures, database constraints, rollback, CSV export, and formula mitigation.

Provision the dedicated test database below before any test command.

```powershell
.\vendor\bin\phpunit
.\vendor\bin\phpunit tests/Feature
.\vendor\bin\phpunit tests/Unit
.\vendor\bin\phpunit tests/Feature/Orders/OrderSearchTest.php
.\vendor\bin\phpunit --order-by=random --random-order-seed=951357
```

```bash
./vendor/bin/phpunit
./vendor/bin/phpunit tests/Feature
./vendor/bin/phpunit tests/Unit
./vendor/bin/phpunit tests/Feature/Orders/OrderSearchTest.php
./vendor/bin/phpunit --order-by=random --random-order-seed=951357
```

`composer test` also clears Laravel's configuration cache before invoking the runner. Repeated targeted runs are diagnostic, not additional tests. Frontend automated tests do not yet exist; `npm run build` verifies bundling, not frontend behavior.

## Isolated Testing Database Setup

| Setting | Required value |
| --- | --- |
| Schema | `pharmacovigilance_test` |
| Account | `pharmacovigilance_test_user`@`%` |
| Password | `pharmacovigilance_test_password` |
| Address | `127.0.0.1:3307` |
| `partial_revokes` | `0` / `OFF` |
| Mail, cache, session | `array` |
| Queue | `sync` |

These are committed test-only values, not production credentials.

Start MySQL and open a shell with an administrative local account:

```powershell
docker compose up -d mysql
docker compose exec mysql mysql -uroot -p
```

Enter the local root password from `compose.yaml`. Run this SQL once; the escaped underscore is mandatory:

```sql
SELECT @@GLOBAL.partial_revokes;

CREATE DATABASE IF NOT EXISTS `pharmacovigilance_test`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'pharmacovigilance_test_user'@'%'
    IDENTIFIED BY 'pharmacovigilance_test_password';

GRANT ALL PRIVILEGES ON `pharmacovigilance\_test`.*
    TO 'pharmacovigilance_test_user'@'%';

SHOW GRANTS FOR 'pharmacovigilance_test_user'@'%';
```

The supplied MySQL 8.4 service should report `partial_revokes=0`. If another local server reports `1`, an administrator may deliberately configure it to `OFF`, where local policy permits:

```sql
SET PERSIST partial_revokes = OFF;
```

Do not grant the test account administrative privileges, `WITH GRANT OPTION`, global data privileges, or access to development. Expected grants:

```text
GRANT USAGE ON *.* TO `pharmacovigilance_test_user`@`%`
GRANT ALL PRIVILEGES ON `pharmacovigilance\_test`.* TO `pharmacovigilance_test_user`@`%`
```

Before `RefreshDatabase`, [`tests/TestCase.php`](tests/TestCase.php) blocks execution unless environment, debug, URL, driver, host, port, schema, user, in-memory services, effective identity, `partial_revokes`, and exact grants are safe. [`phpunit.xml`](phpunit.xml) forces the test-only connection and in-memory services. The barrier also rejects cached configuration, `DB_URL`, `DB_SOCKET`, global privileges, unexpected schemas, and grant options.

Diagnose with the restricted account:

```powershell
docker compose exec mysql mysql -u pharmacovigilance_test_user -p pharmacovigilance_test
```

```sql
SELECT DATABASE(), CURRENT_USER(), @@GLOBAL.partial_revokes;
SHOW GRANTS;
```

Do not weaken the barrier. If configuration is cached, run `php artisan config:clear` and retry.

## Technical Decisions

| Decision | Benefit | Trade-off |
| --- | --- | --- |
| Laravel MVC plus services | Thin controllers and focused domain operations | `BulkAlertService` still merits internal refactoring |
| Vue Composition API | Reusable feature state | Requires explicit async lifecycle handling |
| TypeScript contracts | Visible frontend API expectations | Contracts are manually maintained |
| Same-origin sessions | Avoids application-managed bearer tokens | Requires correct cookies, origins, and CSRF |
| Form Requests and Resources | Central validation and stable JSON | Adds framework boundary classes |
| Shared search/export query | Consistent lot/date behavior | Export is not snapshot-consistent |
| Eager loading | Avoids N+1 customer/medication queries | Relationship callback types require care |
| Database uniqueness | Race-safe duplicate prevention | Also prevents automatic uncertain-delivery retries |
| Reserve before delivery | Preserves failure audit | MySQL and SMTP are not atomic |
| Synchronous mail | Immediate demonstration feedback | Higher latency and limited scalability |
| Group by customer | One bulk email per customer | One result can cover multiple orders |
| Conservative `unconfirmed` | Avoids false success | Requires reconciliation |
| MySQL integration tests | Exercises real constraints and grants | Requires dedicated infrastructure |
| Strict test barrier | Protects development data | Requires deliberate provisioning |

## Assumptions

- Default search includes today and the preceding 29 days; custom boundaries are inclusive.
- All authenticated operators have equal access.
- Duplicates are identified by order and lot.
- Bulk grouping applies within one request.
- One order can contain multiple affected items and appears once in search.
- Recipients are resolved server-side at send time and copied into the audit.
- Demonstration records are fictional and seeded order dates are relative.
- Email guidance is general, not individualized clinical advice.

## Known Limitations

- Synchronous email processing and no real inbox-delivery verification.
- No automatic reconciliation of `pending` or `unconfirmed` records.
- No complete browser-level CSRF or frontend automation yet.
- No independent multi-connection concurrency test.
- No exactly-once guarantee or atomic MySQL/SMTP transaction.
- CSV export has no global database snapshot and formula handling is spreadsheet-dependent.
- No granular role-based authorization.
- No measured coverage percentage or load-test benchmark.
- Frontend automated tests are pending.
- `BulkAlertService` refactoring and additional internal decision comments remain pending.
- The clean-install sequence has been reviewed but not yet run in a brand-new environment.

These are known scope or architectural limitations, not necessarily blocking defects for the assessment.

## Future Improvements

- Asynchronous idempotent mail jobs and operational monitoring.
- Reconciliation workflow for uncertain deliveries.
- Role-based access control.
- Independent-connection concurrency tests.
- Snapshot-consistent or keyset exports when concurrent writes require them.
- Browser end-to-end and frontend component tests.
- Explicit frontend type-checking in the verification pipeline.
- Configured PHP static analysis.
- Internal `BulkAlertService` refactoring without changing audit semantics.

## AI Assistance

AI-assisted tools supported development, implementation, test generation, debugging, code review, and documentation. Output was reviewed against the repository and validated where automated checks were available. Automated PHPUnit results are distinct from manual review; no percentage of AI-generated code is claimed.
