# Changelog

All notable changes to OpenChildRisk OS are documented here.

Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Versioning follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## Unreleased

### District assessment evidence

- Withhold unsupported compound scores and recommendations, distinguish observed zeros from missing inputs and report incomplete command runs with a nonzero exit code.
- Record component coverage separately from uncalibrated confidence. A new migration permits unknown results and removes the previous automatic full coverage and confidence defaults. Existing rows are preserved.

### Maps

- Use the standard OpenStreetMap tile endpoint and send the site origin for map tiles on both dashboards and the pilot map. Other staging requests retain their existing referrer policy.

### Staging security

- Removed pip, setuptools and ensurepip from the staging Python runtime. The worker runs without Linux capabilities on a read-only filesystem with a 128-process limit.
- Updated selected Debian and Alpine packages, rebuilt gosu from pinned source with Go 1.27.5 and added a staging Redis build. The default Python development target remains available.
- Verified all five scanned images together over local HTTPS. The operator reopened the saved Mora simulation after signing back in. All 14 Nigerian pilot locations remained ineligible for scoring. See the [image review](docs/STAGING.md#image-review) before hosting.

### Documentation and release checks

- Reorganized the project introduction around the two pilots, current evidence and scientific limits. Clarified that the Cameroon count and snapshot include both Far North and East.
- Updated Nginx, pinned the staging Redis digest and built PostGIS on PostgreSQL 16.16. Refreshed the Composer lock and Python web dependencies after advisory review. Verified an encrypted restore on a separate cluster against all 62 public tables. The scoring code and thresholds are unchanged.

### Dashboard presentation

- Aligned the Cameroon snapshot with the map, including unavailable assessments. Labelled district population and sample severity, with orange for High and yellow for Medium. Adjusted mobile popups to clear the map controls.

- Aligned the Cameroon and Northern Nigeria summaries, map frames and responsive panels. Nigeria now links map selection, state-grouped LGA buttons and GRID3 details without scoring or alerts.
- Labelled Cameroon sample panels and removed placeholder account and deployment status labels from both dashboards.

### Private staging preparation

- Disabled automatic password rehashing on staging login to prevent denied user updates from logging password hashes. Password upgrades require maintenance.

- Added a standalone five-service staging configuration, PHP-FPM and TLS edge images, role bootstrap and runtime grants, and a [rehearsal checklist](docs/STAGING.md). Local HTTPS checks covered the dashboard, saved alert and recovery flow.
- Made Python sources readable by the unprivileged staging worker and granted the backup role read access to the PostGIS extension data required for a full dump.
- Separated explicit local user fixtures from staging-only operator provisioning, removed credential printing and added a staging warning. Local walkthroughs now require fixture opt-in.
- Restricted build contexts and updated the production rehearsal Redis startup and health probe.
- Updated the frontend lockfile within existing major versions to address two critical and four high development dependency findings.
- Blocked conflict-provider administration in Laravel staging and restricted it to active global platform super admins elsewhere.

### Phase 1

- Integrated operational district eligibility and Nigeria geography-only enforcement (`cb31173`, `f3af974`). Upstream PR #6 includes both original commits. Four state groups share 14 GRID3 pilot locations. The demo flag gates access without enabling Nigerian operational writes.
- Preserved Cameroon organization-scoped Mora simulations and historical records. Added eligibility, browser and HTTPS regression evidence. Documented outstanding scientific limitations and UUID token provisioning.

### Added

- Dashboard alert demo with operator sign-in, risk scoring through the Python service, and saved alerts.
- Local verification for PostgreSQL/PostGIS migrations and seeding, demo backup and restore, production Compose, and Laravel image rollback.

### Changed

- Production Compose routes public traffic through Nginx with HTTPS and keeps the Python API on the internal network.
- The README and contributor guide use the default Compose dashboard and health URLs. The architecture guide documents service DNS, Redis checks, and how to reconnect a detached PostgreSQL container.

### Security

- API alert generation requires Sanctum authentication and permission in the user's organization.

---

## 0.2.0-alpha · Historical development notes

Earlier milestones below describe work at the time. See the [current scope](README.md#current-status) for verified behavior and the [roadmap](docs/ROADMAP.md) for planned features.

### 🌍 Multilingual Support

#### Added
- `languages` table — registry of all supported languages
- `district_translations` — EN + FR for all Cameroon districts
- `facility_translations` — ready for facility names
- `hazard_type_translations` — EN + FR + AR verified UTF8
- `program_translations` — FR translations for all 5 programs
- `organization_translations` — ready for org names
- `get_district_name()` — DB function with EN fallback
- `get_hazard_label()` — DB function with EN fallback
- Language JSON files: `lang/en/`, `lang/fr/`, `lang/ar/`
- Stub files for ES, PT, NL, DE with EN fallback
- `Translator` class in Python risk engine
- Language registration and translation scaffolding

#### Fixed
- UTF8 encoding for French accented characters
- UTF8 encoding for Arabic script
- Root cause: Windows PowerShell pipe corrupts
  non-ASCII characters — fixed by direct psql input

#### Languages
| Code | Language | Status |
|------|----------|--------|
| en | English | Complete |
| fr | Français | Complete |
| ar | العربية | Complete |
| es | Español | Pending |
| pt | Português | Pending |
| nl | Nederlands | Pending |
| de | Deutsch | Pending |

### Added
- Python FastAPI demonstration service
- Versioned API routing (/api/v1/)
- GET /api/v1/health — returns service status
- POST /api/v1/risk/evaluate — cholera risk scoring
- CholeraRiskEngine — WASH vulnerability methodology
- Earlier Mora scoring example. The current synthetic regression scenario produces 8.4/10 and an illustrative 420. Scientific validation is pending.
- Multilingual database layer (7 languages)
- Entity-specific translation tables
- UTF8 encoding verified for FR and AR

### Fixed
- VS Code replaces Notepad for all file creation
- __init__.py files added to Python packages
- Versioned router correctly mounted at /api/v1/

## 0.1.0 — 2026-05-04

### 🎉 First Release — Infrastructure + Schema + Seed Data

This release establishes the complete foundation of
OpenChildRisk OS — infrastructure, database schema,
seed data, and project documentation.

### Added

#### Infrastructure
- Docker Compose stack with PostgreSQL/PostGIS, Redis, MinIO
- PostGIS 3.4 geospatial extensions enabled
- UUID and spatial reference systems configured
- All services networked on `ocr-network`

#### Database Schema
- `countries` — country registry with ISO codes
- `districts` — geospatial child vulnerability profiles
- `facilities` — clinics, schools, WASH points with geometry
- `hazard_types` — dynamic hazard type registry (replaces hardcoded constraints)
- `organizations` — UN agencies, governments, NGOs, donors
- `programs` — humanitarian programme definitions
- `program_deployments` — operational field deployments
- `risk_scores` — climate risk calculations per district
- `alerts` — child protection alerts with full lifecycle
- `alert_actions` — accountability and response logging

#### Data Integrity
- `updated_at` auto-trigger on all tables
- `CHECK` constraints on all enumerated fields
- `NOT NULL` enforcement on critical foreign keys
- `ON DELETE CASCADE` / `ON DELETE SET NULL` where appropriate
- Duplicate prevention via `UNIQUE` constraints
- Temporal consistency (`resolved_at >= triggered_at`)

#### Historical fixture counts · Cameroon Far North pilot
- 1 country (Cameroon)
- 10 districts (Far North region)
- 5 organizations (UNICEF, WHO, WFP, MINSANTE, MINEDUB)
- 5 humanitarian programmes
- 8 program deployments (conflict-affected districts)
- 10 hazard types (climate, disease, conflict, compound)

#### Documentation
- `README.md` — full project overview with architecture diagrams
- `CONTRIBUTING.md` — contributor onboarding guide
- `docs/ARCHITECTURE.md` — system architecture (stub)
- `docs/ROADMAP.md` — development roadmap (stub)
- `docs/DATA-SOURCES.md` — data source registry (stub)
- `docs/UNICEF-ALIGNMENT.md` — UNICEF framework alignment (stub)
- `docs/PILOT-CAMEROON.md` — Cameroon pilot documentation (stub)

#### Risk Engine (Scaffold)
- Python FastAPI service structure
- Versioned API routing (`/api/v1/`)
- `CholeraRiskEngine` — WASH vulnerability methodology
- Health check endpoint
- Dockerfile for containerized deployment

### Technical Notes
- Database: PostgreSQL 16 + PostGIS 3.4
- Schema designed for multi-country, multi-agency operations
- All tables support soft delete via `deleted_at`
- Priority score, access level, capacity status fields
  added as placeholders for Phase 2 intelligence layer

### Framework context

UNICEF publications informed the project vision. [References and limits](docs/UNICEF-ALIGNMENT.md). Organization fixtures do not imply partnerships.
