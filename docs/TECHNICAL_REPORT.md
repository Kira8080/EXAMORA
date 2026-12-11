# EXAMORA — Technical Report
*Course: Web Engineering & Architecture · Team: TODO names · Date: TODO*

## 1. Introduction
EXAMORA is an online examination platform. Instructors create courses and timed exams; students take them and get instant grading; administrators manage users and monitor activity. The problem: paper/LMS exams give slow feedback and weak analytics; EXAMORA automates grading and surfaces performance insights.

## 2. Requirements
Summarised from `docs/SRS.md`: 3 roles, exam builder, timed attempts with auto-grading, analytics, notifications, reports, uploads, security and accessibility requirements.

## 3. System design
Architecture, ERD (12 tables), workflows and trade-offs: `docs/architecture.md`. API contract: `docs/openapi.yaml` (47 operations, 15 schemas under `/api/v1`). Wireframes: `docs/wireframes.md`.

## 4. Implementation
| Layer | Technology | Notes |
|---|---|---|
| Frontend | React 18, React Router 6, Recharts, Vite | lazy-loaded routes, protected route guards, live form validation, SSE client, responsive CSS, English/Arabic (RTL) |
| Backend | PHP 8.3 | front controller + route table; handlers per feature; pure grading logic in `lib/quiz.php` |
| Database | Supabase PostgreSQL | 12 tables, FKs, CHECKs, indexes, RLS, reversible migrations, seed, sessions table |
| Advanced features | SSE notifications · PostgreSQL job queue + worker · Supabase Storage uploads | each implemented end to end |
| DevOps | Docker, Render, GitHub Actions | CI runs 3 test suites, then deploys and smoke-tests |

## 5. Security
OWASP mapping in `docs/architecture.md` §5. Highlights: bcrypt hashes, HttpOnly session cookies, CSRF tokens, IP rate limiting, prepared statements, CSP and security headers, RLS, upload sniffing, server-side RBAC with ownership checks.

## 6. Testing
| Suite | Count | Scope |
|---|---|---|
| Unit (`tests/run.php`) | 45 | validation, grading, essay/shuffle logic, policies, schema + rollback checks |
| API integration (`tests/api_test.php`) | 110 | auth, RBAC, CRUD, pagination, grading flow, essay grading, enrolment approval, lockout, SSE, uploads, jobs, rate limiting — also run against Apache + mod_php |
| Storage integration (`tests/storage_test.php`) | 5 | Supabase Storage upload / signed URL / error handling against a local fake of the Storage API |
| Frontend (`vitest`) | 33 | route guards, forms, API client, full-app flows with mocked API (login, take exam, build exam, grade essay, Arabic/RTL) |
| Browser E2E (`e2e/`, Playwright + axe) | 13 | student & instructor journeys, WCAG 2.1 AA scans, 375/768/1440 px overflow checks, console-error check |
Defects found by testing (examples): non-standard HTTP status 419 was turned into HTTP 500 by Apache → replaced with 403 + `csrf_invalid` code; MySQL-specific SQL (`lastInsertId`, double-quoted literals, error code 1062) ported to PostgreSQL.

## 7. Deployment
Single Docker image (multi-stage: Node build → PHP/Apache). Render hosts it over HTTPS; Supabase hosts the database and storage. Pipeline: push → tests → deploy hook → health smoke test. Live URL and credentials: see README.

## 8. Challenges and lessons
* Moving from MySQL to PostgreSQL (SQL dialect, RLS, pooler/IPv6 constraints).
* Exactly-once grading under concurrent submit + worker auto-submit → row lock `FOR UPDATE`.
* Real-time updates without a WebSocket server → SSE with `Last-Event-ID`.
* Testing on the real Apache stack revealed behaviour that the PHP dev server hides.

## 9. Future work
Manual grading of essays, question banks and randomisation, proctoring signals, email delivery, session storage in Redis for horizontal scaling.

## 10. Individual contributions
| Member | Contribution |
|---|---|
| TODO | TODO |
