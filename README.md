# EXAMORA — Online Exam Platform

Full-stack capstone project: React SPA + PHP REST API (`/api/v1`) + **Supabase PostgreSQL**, deployed with Docker on Render.

* **Live URL:** `TODO https://your-app.onrender.com`
* **Health check:** `/api/v1/health`
* **Repository:** `TODO`

## Demo credentials (created by `php database/seed.php`)
| Role | Email | Password |
|---|---|---|
| Admin | admin@examora.local | Admin12345 |
| Staff (instructor) | doctor@examora.local | Doctor12345 |
| Student | student@examora.local | Student12345 |

(Extra demo students `omar|nada|youssef|mariam|karim@examora.local`, password `Student12345`.)

## Features
React SPA with protected routes · 3 roles with server-side RBAC · exam builder (MCQ / true-false / short answer / **essay with manual grading**) · timed attempts with autosave + auto-grading · optional question shuffling and question import · course enrolment approval · analytics dashboards (charts) · server-side pagination + multi-criteria filters · **real-time notifications (SSE)** · **background job queue** (CSV reports, auto-submit of overdue attempts) · **cloud file uploads** (Supabase Storage) · account lockout, password change/reset · sessions in PostgreSQL · English/Arabic (RTL) · reversible migrations + seed · CI/CD · ≈190 automated tests + browser E2E/accessibility suite.

## Architecture
See [`docs/architecture.md`](docs/architecture.md) (diagram, ERD, security, trade-offs), [`docs/SRS.md`](docs/SRS.md), [`docs/openapi.yaml`](docs/openapi.yaml), [`docs/wireframes.md`](docs/wireframes.md), [`docs/TECHNICAL_REPORT.md`](docs/TECHNICAL_REPORT.md).

```
frontend/   React + Vite source (builds into dist/)
api/        index.php (router) · handlers/ · lib/ (quiz logic, storage, jobs) · db.php · helpers.php
bin/        migrate.php · worker.php
supabase/   migrations/*.sql
database/   seed.php
tests/      run.php (unit) · api_test.php (integration)
docker/     start.sh        Dockerfile · render.yaml · .github/workflows/ci.yml
```

## Run locally
Requirements: PHP 8.1+ (`pdo_pgsql`, `mbstring`, `curl`, `fileinfo`), Node 20+, a Supabase project (or any PostgreSQL).
```bash
cp .env.example .env              # then export the variables, or:
export DATABASE_URL="postgresql://postgres.<ref>:<password>@aws-0-<region>.pooler.supabase.com:5432/postgres"
php bin/migrate.php               # creates all tables (tracked in schema_migrations)
# php bin/migrate.php status | down   # list / roll back the last migration
php database/seed.php             # demo data
cd frontend && npm ci && npm run build && cd ..
php -S localhost:8000 router.php  # http://localhost:8000
php bin/worker.php                # (optional, 2nd terminal) background worker
```
Frontend dev with hot reload: `php -S localhost:8000 router.php` + `cd frontend && npm run dev` (proxies `/api`).

### Supabase setup
1. Create a project → **Connect → Session pooler** → copy the URI into `DATABASE_URL` (the direct host is IPv6-only).
2. Optional uploads: **Storage → New bucket `examora-uploads` (private)**; set `SUPABASE_URL` and `SUPABASE_SERVICE_KEY` (Project Settings → API → *service_role*, server only). Without them files are stored on local disk.
3. `bin/migrate.php` enables Row Level Security on every table, so the public anon key cannot read your data.

## Deploy (Render + GitHub Actions)
1. Push the repo to GitHub. 2. Render → **New → Blueprint** → select the repo (`render.yaml`). 3. Set `DATABASE_URL` (+ optional Supabase storage vars). 4. Render service → *Settings → Deploy Hook*: copy the URL. 5. GitHub → *Settings → Secrets*: `RENDER_DEPLOY_HOOK` and `LIVE_URL`. 6. Run the seed once (Render Shell: `php database/seed.php`). Every push to `main` runs tests, then deploys and smoke-tests `/api/v1/health`. The container runs migrations and the background worker on start.

## Tests
```bash
php tests/run.php                                                   # 45 unit tests
PHP_CLI_SERVER_WORKERS=4 TRUST_PROXY=1 php -S 127.0.0.1:8099 router.php &
BASE_URL=http://127.0.0.1:8099 php tests/api_test.php               # 110 API integration tests
php tests/storage_test.php                                          # 5 Supabase Storage tests (local fake of the API)
cd frontend && npm test                                             # 33 frontend tests
# Browser E2E + accessibility + responsive (needs the built frontend, API and seeded DB running on :8000):
cd e2e && npm ci && npx playwright install chromium && BASE_URL=http://localhost:8000 npx playwright test
```

## Configuration
| Variable | Purpose |
|---|---|
| `DATABASE_URL` | Postgres connection string (required) |
| `DB_SSLMODE` | `require` (default) · `disable` for local Postgres |
| `SUPABASE_URL`, `SUPABASE_SERVICE_KEY`, `SUPABASE_BUCKET` | Supabase Storage for uploads (optional) |
| `TRUST_PROXY=1` | Use the last `X-Forwarded-For` hop as client IP (behind Render) |
| `RATE_LIMIT_API/LOGIN/REGISTER` | Override rate limits |
| `VITE_SHOW_DEMO=1` (build time) | Show the demo-account shortcuts on the login page (always on in `npm run dev`, off in production builds) |
