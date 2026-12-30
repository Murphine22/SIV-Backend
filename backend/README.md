# SIV REST API (Laravel 13 / PHP 8.3)

This Laravel service is the SIV backend: API routing, authentication, authorization, validation, business workflows, and PostgreSQL/Redis access belong here. The existing .NET/Blazor starter is left unchanged and is not the SIV request-processing backend. Frontends call this service at `/api/v1`.

The approved system design is documented in [ARCHITECTURE.md](../ARCHITECTURE.md): Laravel 13 / PHP 8.3, React + TypeScript, PostgreSQL 16, and Redis 7. The React app is a separate consumer and is not present in this repository. Core workflows use versioned routes, Form Requests, policies, domain actions/services, Eloquent models, API resources, and a common JSON response envelope. Registration is the reference end-to-end modular workflow; several existing endpoints still validate inline and should migrate as they are next changed.

## Local setup

Use Linux/WSL with PHP 8.3 and `openssl`, `pdo_pgsql`, `redis`, `mbstring`, `pcntl`, `posix`, and Composer. Horizon requires Linux process-control extensions not supplied by Windows PHP. From this directory:

```bash
cp .env.example .env
# Set DB_PASSWORD and separate SIV_PII_KEY/SIV_BLIND_INDEX_KEY values in .env.
docker compose up -d
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

Set `SIV_PII_KEY` and `SIV_BLIND_INDEX_KEY` to separate base64-encoded 32-byte random keys in a secret manager. Never reuse `APP_KEY` for data encryption or blind indexes. To seed the first admin, set `SIV_BOOTSTRAP_ADMIN_EMAIL` and a one-time `SIV_BOOTSTRAP_ADMIN_PASSWORD` (16+ characters) in the secret store, seed once, then remove the password secret. The local Compose file supplies PostgreSQL 16 and Redis 7 on loopback only; configure SMTP, production secrets and supervised queue workers separately before staging. Start workers with `php artisan horizon` after setting `QUEUE_CONNECTION=redis`.

## Postman and API documentation

- Import [`openapi.yaml`](openapi.yaml) into Postman using **Import → File**. Postman also supports importing the running document from `http://localhost:8000/api/openapi.yaml` after `php artisan serve` starts.
- Import [`postman/SIV-Backend.postman_collection.json`](postman/SIV-Backend.postman_collection.json) for runnable requests grouped by module. Set `baseUrl` to the origin only (for example `http://localhost:8000`) and set `frontendOrigin` to a trusted Sanctum stateful origin (default `http://localhost:5173`).
- For local Postman testing, run `php artisan db:seed --class="Database\\Seeders\\PostmanTestUserSeeder"` after migrations. The local/testing-only credentials are `postman.admin@example.test` / `Siv-Postman-Test-2026!`; never use them outside a disposable local/test database. The seeder refuses to run in other environments.
- Run **Get CSRF Cookie** before **Login**; Postman keeps cookies and the collection script forwards the CSRF token. Authenticated requests require the session established by Login and the relevant role/scope.
- Run the geography and taxonomy creation requests first; the collection captures their IDs and uses them in later calls. Registration returns `registrationId`; receive the real OTP using the configured SMS provider, then set `otp` and run **Verify phone OTP**. Without `TERMII_API_KEY` and a functioning queue worker, OTP delivery cannot complete. Other create requests save generated IDs for their matching read/update/close requests.
- The collection includes example write requests. Run **Cleanup** only after dependent requests finish. Use a disposable local/test database and unique test values; do not run sample mutations against production without authorization.

## React SPA authentication contract

Use Sanctum stateful cookie authentication: request `GET /sanctum/csrf-cookie` with credentials enabled, then `POST /api/v1/auth/login`; send cookies and the `X-XSRF-TOKEN` header on state-changing requests. `POST /api/v1/auth/logout` invalidates the session. `GET /api/v1/auth/me` returns the current user. Password reset uses `POST /api/v1/auth/password/forgot` and `POST /api/v1/auth/password/reset`; reset email links target `FRONTEND_URL`. Set `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN`, HTTPS secure cookies, exact CORS origins, and `TRUSTED_PROXIES` to only the actual proxy IPs/CIDRs per environment. Do not store long-lived bearer tokens in browser local storage. MFA is not yet exposed.

## Implemented endpoints

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/api/v1/health` | Public | Liveness |
| GET | `/api/v1/ready` | Public | PostgreSQL and Redis readiness |
| GET | `/api/v1/geography?level=state&parent_id=...` | Public | Active State/LGA/Ward/Community lookup, paginated |
| POST | `/api/v1/geography` | Admin | Add a location with parent-level validation and audit record |
| GET | `/api/v1/taxonomies` | Public | Active interest and skill taxonomies |
| GET | `/api/v1/siv-ids/{id}` | Public, 60/min | Verify SIV ID status without participant PII |
| POST | `/api/v1/registrations` | Public, 10/min | Create deduplicated registration and record consent |
| POST | `/api/v1/registrations/{id}/resend-otp` | Public, 3/hour per phone | Resend phone verification code |
| POST | `/api/v1/registrations/{id}/verify-phone` | Public, 10/min | Verify phone and issue SIV ID |
| POST | `/api/v1/investors` | Public, 10/min | Investor expression of interest |
| POST | `/api/v1/housing-eois` | Public or authenticated | Housing expression of interest |
| POST | `/api/v1/auth/login` | Public, 5/min | Session login |
| POST | `/api/v1/auth/password/forgot` | Public, 3/min | Request generic password-reset email |
| POST | `/api/v1/auth/password/reset` | Public, 5/min | Validate token and set new password |
| POST | `/api/v1/auth/logout` | Authenticated | Session logout |
| GET | `/api/v1/auth/me` | Authenticated | Current account |
| GET | `/api/v1/participants` | Role and geography scoped | Filtered participant summaries |
| GET | `/api/v1/participants/{id}` | Role and geography scoped | Audited participant summary |
| PATCH | `/api/v1/participants/{id}` | Admin/coordinator in scope | Update editable profile fields and taxonomy links; protected values remain encrypted |
| DELETE | `/api/v1/participants/{id}` | Admin/coordinator in scope | Withdraw the participant without deleting retained records |
| GET | `/api/v1/participants/{id}/identity?reason=...` | Admin/coordinator in scope | Restricted identity details; reason is required and access is audited |
| PATCH | `/api/v1/participants/{id}/review` | Admin/coordinator in scope | Approve/reject phone-verified registration; approval requires identity-review acknowledgment |
| GET/POST | `/api/v1/users` | Admin | List users or create a role/scoped user |
| GET/PATCH/DELETE | `/api/v1/users/{user}` | Admin | Read or update a user; delete revokes tokens and protects the last administrator |
| GET | `/api/v1/geography/{location}` | Admin | Read a location and its parent hierarchy |
| PATCH | `/api/v1/geography/{location}` | Admin | Update a location with parent-level and cycle validation |
| DELETE | `/api/v1/geography/{location}` | Admin | Deactivate a location without deleting history |
| POST | `/api/v1/admin/taxonomies` | Admin | Create an interest or skill taxonomy |
| PATCH/DELETE | `/api/v1/admin/taxonomies/{taxonomy}` | Admin | Update or deactivate a taxonomy; existing participant links are retained |
| GET | `/api/v1/audit-events` | Admin | Filtered, paginated append-only activity log |
| GET | `/api/v1/geography/proposals` | Admin | List submitted geography proposals |
| GET | `/api/v1/geography/proposals/{id}/contact?reason=...` | Admin | Restricted proposer contact; reason is required and access is audited |
| POST | `/api/v1/geography/proposals/{id}/review` | Admin | Approve/reject a proposal |
| GET | `/api/v1/clusters` | Authenticated | Active clusters |
| POST | `/api/v1/clusters` | Admin | Create a productive cluster |
| PATCH/DELETE | `/api/v1/clusters/{cluster}` | Admin | Update or deactivate a cluster |
| GET | `/api/v1/clusters/{id}/memberships` | Manager/coordinator/admin in scope | Scoped membership review queue |
| POST | `/api/v1/clusters/{id}/join` | Authenticated | Submit own linked participant's join request |
| DELETE | `/api/v1/clusters/{id}/membership` | Authenticated | Leave own cluster |
| PATCH | `/api/v1/clusters/{id}/memberships/{membership}` | Manager/coordinator/admin | Approve or reject a request |
| GET/POST | `/api/v1/clusters/{id}/needs-resources` | Authenticated; write is manager/coordinator/admin scoped | Read or add cluster needs/resources |
| PATCH/DELETE | `/api/v1/clusters/{id}/needs-resources/{resource}` | Manager/coordinator/admin in scope | Update or remove a cluster need/resource |
| GET | `/api/v1/investors` | Admin | Paginated investor EOI summaries without contact PII |
| GET/DELETE | `/api/v1/investors/{id}` | Admin | Read a PII-safe EOI summary or close it without deleting history |
| GET | `/api/v1/investors/{id}/contact?reason=...` | Admin | Restricted investor contact; reason is required and access is audited |
| PATCH | `/api/v1/investors/{id}/status` | Admin | Audited follow-up status |
| GET/PATCH | `/api/v1/housing-eois` and `/api/v1/housing-eois/{id}/status` | Admin (list additionally supports scoped reporting roles) | Filter or update EOI status |
| GET/DELETE | `/api/v1/housing-eois/{id}` | Admin | Read or close an EOI without deleting history |
| GET | `/api/v1/dashboard?from=...&to=...` | Admin or assigned report roles | Scoped registration, interest, skill, cluster, investor, and housing aggregates |

Responses use `{ "success": true, "message": "...", "data": ..., "meta": { "request_id": "..." } }`. Validation uses HTTP 422 with field errors; list endpoints expose `X-Total-Count` and `X-Current-Page`. Registration/investor/housing consent must be explicit. Registration returns a 202 status, queues Termii OTP delivery, verifies phone codes with expiry and per-phone attempt limits, then assigns a random SIV ID and pending-review status. Set `TERMII_API_KEY` before enabling OTP delivery.

## Data and access

Migrations define PostgreSQL-oriented normalized tables, unique phone and identity blind indexes, AES-256-GCM encrypted participant identity/contact fields, consent version/timestamp, skills/interests taxonomies, education/employment profiles, geographic hierarchy, clusters/membership/needs/resources, investor and housing EOI records, geographic reporting assignments, role/permission pivots, and append-only audit events. Audit event update/delete is blocked by a PostgreSQL trigger. Participant/investor PII keys must be generated and managed outside source control. Seed only synthetic data. Apply geographic scope assignments through `user_location_scopes`; national reports require the `admin` role. Configure production credentials as least-privilege database roles and validate RLS policies before production access. This MVP code does not yet install RLS policies.

The static OpenAPI contract is in `openapi.yaml` and is also served at `/api/openapi.yaml` for direct Postman import. The Postman collection is in `postman/SIV-Backend.postman_collection.json`. This is a functional Laravel API foundation, not a production-complete deployment: PostgreSQL RLS policies, MFA, identity-provider integration, participant account-linking/invitation, background export jobs, CI and production deployment configuration, and performance/load testing remain outstanding. Geographic permissions are enforced in the application today; do not treat that as a substitute for the planned database RLS. The stated throughput/availability goals are targets, not tested results.
