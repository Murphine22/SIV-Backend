# SIV Digital Platform Architecture

**Architecture:** Modular, API-driven application architecture  
**Core stack:** Laravel 13 / PHP 8.3, React + TypeScript, PostgreSQL 16, Redis 7  
**API:** Versioned HTTPS JSON REST API at `/api/v1`

This document is the implementation baseline for the SIV platform. Product-specific tables, fields, roles, numbering rules, external providers, infrastructure vendors, and compliance controls remain subject to SIV approval. The Laravel code in `backend/` implements the API and domain workflows; the existing .NET/Blazor starter is not the SIV request-processing backend. A React application is a separate API consumer and is not currently present in this repository.

## 1. Architecture overview

The system is decoupled. React owns presentation and browser interaction. Laravel is the trusted application boundary for identity, authorization, validation, business rules, integrations, and orchestration. PostgreSQL is the authoritative persistent store. Redis provides disposable cache and asynchronous queue support. Files belong in private storage, with metadata and ownership recorded in PostgreSQL.

```text
USERS / BROWSER
	  |
DNS / CDN-WAF (if approved) / HTTPS / NGINX
	  |
REACT + TYPESCRIPT PRESENTATION
	  | HTTPS JSON REST (/api/v1)
LARAVEL 13 / PHP 8.3 APPLICATION
	  |-- Sanctum authentication, policies, permissions and validation
	  |-- Domain actions and services
	  |-- PostgreSQL 16: authoritative records and audit history
	  |-- Redis 7 -> Horizon workers -> email / SMS / approved providers
	  |-- Private file storage (backend-mediated access)
	  |-- Logs, health, monitoring and scheduled tasks
	  |
OPERATIONS: CI/CD, backups, restore tests, monitoring and incident response
```

### Interaction rules

- React must never connect directly to PostgreSQL or Redis.
- Browser-to-backend requests use HTTPS and documented JSON APIs; Laravel revalidates and authorizes every protected operation.
- PostgreSQL is the source of truth. Cache entries are disposable and must be regenerable.
- Provider credentials and service secrets stay in server-side secret configuration, never in React bundles or source control.
- Queue work is dispatched only after the database transaction has committed; jobs must use bounded timeouts, retry policies, and safe handling of duplicate delivery.
- SIV owns production accounts, repositories, domains, recovery access, and data. Contributors receive named, least-privilege access.

## 2. Presentation boundary

The approved frontend stack is React, TypeScript, Tailwind CSS, React Router, Axios or Fetch, React Hook Form, Zod, and Vite on a supported Node.js LTS. The frontend is responsible for public content, registration and participant experiences, SIV ID display, staff dashboards, form feedback, responsive layout, and API error/processing states. Client-side checks improve usability only; they are not security controls. The frontend may hold short-lived UI state, but no database credentials, provider secrets, or privileged business rules.

Suggested future application layout:

```text
frontend/src/
  assets/ components/ layouts/ pages/ modules/
  services/ hooks/ types/ utils/ App.tsx
```

The repository currently contains no React frontend. The backend publishes its contract in `backend/openapi.yaml` so a separately delivered React application can integrate against it.

## 3. Laravel application architecture

Laravel 13 / PHP 8.3 is the API processing layer. It authenticates users with Sanctum, enforces role and record-level access, validates untrusted input, coordinates domain operations, persists through Eloquent/query services, dispatches jobs, and returns a stable response envelope.

### Responsibilities and components

| Concern | Implementation | Responsibility |
|---|---|---|
| Routing | `backend/routes/api.php` | Versioned REST endpoints and middleware boundaries |
| Authentication | Sanctum | First-party SPA sessions; token clients only where explicitly approved |
| Authorization | Policies, role middleware, geographic scope service | Role, action, and record scope checks on the server |
| Validation | `app/Http/Requests/` | Request shape, input constraints, and request-level authorization |
| Controllers | `app/Http/Controllers/Api/V1/` | Coordinate HTTP input/output; keep domain work out of controllers |
| Domain operations | `app/Actions/`, `app/Services/` | Reusable business rules, transactions, integrations and protected-value handling |
| Persistence | `app/Models/`, migrations | Relational records, relationships, and schema evolution |
| API formatting | `app/Http/Resources/`, `app/Support/ApiResponse.php` | Explicit public response shapes and common success/error envelopes |
| Async work | `app/Jobs/`, Redis queues, Horizon | Retryable provider calls and long-running operations |
| Audit | append-only `audit_events` | Trace administrative and sensitive data access |
| Tests | `backend/tests/` | Feature-level API contracts and domain behavior |

### Request pipeline

1. The route selects the endpoint and applies throttling/authentication middleware.
2. Sanctum authenticates the session or configured client token.
3. Form Request authorization and Laravel policies check permission and record scope.
4. The Form Request validates input; frontend validation is never trusted.
5. A controller delegates the operation to an action or service.
6. The action applies domain rules and commits related records in a PostgreSQL transaction.
7. After commit, Laravel dispatches asynchronous work to Redis where appropriate.
8. An API Resource shapes the response and `ApiResponse` supplies the common JSON envelope.

Registration demonstrates this pipeline with `RegistrationRequest`, `RegisterParticipant`, and `RegistrationResource`. Participant reads and reviews use `ParticipantPolicy`, `IdentityAccessRequest`, `ReviewParticipantRequest`, and `ParticipantSummaryResource`. Some existing endpoints still validate inline in controllers; migrate those endpoints to Form Requests and Resources as they are next changed rather than claiming the entire API has already been converted.

### Domain modules

Business domains stay isolated beneath the same Laravel structure rather than being grouped into a monolithic controller. Existing modules cover registration, participants and SIV IDs, geography, productive clusters, investor EOIs, housing EOIs, and administration. Add domain Actions, Form Requests, Resources, Models, and Policies beside the relevant module as those features are approved. Do not invent programme/application or identity-provider schemas without approved requirements.

## 4. Data architecture

PostgreSQL 16 is the authoritative relational store. Laravel is the only application data-access boundary; foreign keys, unique constraints, transactions, and indexes protect invariants. The current schema is an MVP logical model, not final product approval.

Implemented table groups include users and scopes, locations, participants and profiles, identity documents, consents, taxonomies, registration OTP state, productive clusters and memberships, investor/housing expressions of interest, geography proposals, role/permission pivots, and append-only audit events. PII fields use application encryption and searchable identifiers use keyed blind indexes. Credentials and encryption keys are supplied from protected runtime configuration.

Database access must use private networking, encrypted connections where supported, restricted database roles, automated encrypted backups, retention controls, and tested restore procedures. PostgreSQL Row-Level Security is a planned defense-in-depth control and is not yet installed by current migrations; application-level policies do not replace RLS.

Proposed domains such as programmes, applications, documents, and communication delivery logs require approved product schemas before migrations are added. Production records must never be copied into development fixtures; seeders are for controlled bootstrap and synthetic taxonomy data.

## 5. Redis, queues, and files

Redis 7 is supporting infrastructure only: queue transport, rate limits, cache, or sessions where configured. It is not authoritative. Queue workers are managed by Horizon on supported Linux hosts and supervised by an approved process manager. The registration notification job uses bounded HTTP timeouts, retry/backoff, and is dispatched after the registration transaction. Provider failures are reported through the job failure/monitoring path; they must not be converted into success responses.

File bytes are not stored in PostgreSQL. When document upload is approved, use a private S3-compatible store or SIV-approved private storage, persist ownership/category/storage metadata in PostgreSQL, validate size and MIME type, authorize every download, use short-lived signed links or backend streaming, log sensitive access, and add malware scanning where available. No public object ACLs or browser-held storage secrets are permitted. Document upload endpoints are not implemented in the current MVP.

## 6. API contract

The contract is OpenAPI 3.x at `backend/openapi.yaml`. Endpoint changes must update the contract and feature tests in the same change. The API uses `/api/v1`, JSON, standard HTTP status codes, field-level 422 validation errors, request IDs, and pagination headers where applicable. Breaking changes require an agreed versioning or compatibility plan.

First-party React sessions use Sanctum's CSRF-protected stateful cookie flow. Configure exact CORS origins, stateful domains, secure HTTPS cookies, session policy, and trusted proxy addresses per environment. Do not persist long-lived tokens in browser local storage. MFA for privileged accounts and identity-provider integrations remain unimplemented and are production readiness requirements if approved.

## 7. Security and access

Laravel validates and authorizes every protected operation. Policies scope participant access by assigned State/LGA/Ward/Community or cluster locations. Sensitive contact and identity reads require a purpose and produce audit events. Audit rows are append-only in PostgreSQL. Public entry points are rate-limited; secrets are environment/secret-manager only; error responses do not disclose exception details.

Before production, add and verify PostgreSQL RLS policies, MFA for privileged roles, security/dependency scanning, operational alerting and incident procedures, restore tests, and an access review. Apply SIV privacy, retention, consent, and incident-response policies once approved.

## 8. Operations and deployment

The approved baseline is Ubuntu Server 24.04 LTS (or SIV-approved supported Linux), Nginx, TLS, PHP-FPM 8.3, Laravel 13, PostgreSQL 16, Redis 7, Horizon workers, and the Laravel scheduler. Local `backend/compose.yaml` supplies PostgreSQL and Redis only; production hosting, object storage, CDN/WAF, email/SMS, monitoring, and paid providers require SIV approval. PostgreSQL and Redis must not be publicly exposed.

Development, staging/UAT, and production are separate environments with separate credentials and data. CI should run formatting/static checks, PHPUnit/Pest feature tests, dependency/security checks, and migration checks before a protected staging deployment; production promotion requires approval and rollback information. Monitor API/webserver, exceptions, database, Redis/queue delay and failures, disk/storage, TLS expiry, and backup status. RTO/RPO and backup retention are SIV decisions. CI/CD, production deployment automation, monitoring, and demonstrated performance targets are not yet present in this repository.

## 9. Current implementation boundary

Implemented Laravel backend flows are listed in [backend/README.md](backend/README.md). Current code is a functional MVP foundation, not a production-ready claim. In addition to the items called out above, remaining work includes MFA, participant-account linking/invitations, async exports, private document storage endpoints, PostgreSQL RLS, CI/CD and deployment hardening, monitoring/backup restore exercises, and integration/load testing. The React frontend remains a separate deliverable.
