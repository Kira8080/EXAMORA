# EXAMORA — Architecture

## 1. System overview
```mermaid
flowchart LR
  B[Browser<br/>React SPA] -- HTTPS, session cookie + CSRF --> A[Apache + PHP 8.3<br/>REST API /api/v1]
  B -. SSE /notifications/stream .-> A
  A -- PDO pgsql, SSL --> D[(Supabase PostgreSQL<br/>RLS enabled)]
  A -- service-role key, private bucket --> S[(Supabase Storage)]
  W[Background worker<br/>bin/worker.php] --> D
  GH[GitHub Actions<br/>tests + build] -- deploy hook --> R[Render<br/>Docker web service]
  R --- A
  R --- W
```
* **Frontend** (`frontend/`): React 18 + Vite, React Router (protected route guards), Recharts. Built into static files served by Apache from the same origin as the API (no CORS, cookies stay first-party).
* **API** (`api/`): PHP 8.3 front controller (`index.php`) with a route table, one handler file per feature (`handlers/`), pure business logic in `lib/quiz.php` (unit-tested), versioned under `/api/v1`.
* **Database**: Supabase PostgreSQL, versioned SQL migrations (`supabase/migrations`, applied by `bin/migrate.php`), seed script (`database/seed.php`).
* **Sessions**: stored in PostgreSQL (`sessions` table, custom `SessionHandlerInterface`) so they survive deploys/restarts and work with several instances; unchanged sessions are not rewritten, so parallel requests cannot overwrite a login.
* **Background processing**: PostgreSQL-backed job queue (`jobs` table, `FOR UPDATE SKIP LOCKED`) processed by `bin/worker.php`; the same worker auto-submits attempts whose deadline has passed.
* **Real time**: Server-Sent Events push notifications (a new result, a new submission, a published exam) to the browser instantly.
* **Files**: avatars and exam materials go to a private Supabase Storage bucket (signed URLs, 60 s) when `SUPABASE_URL`/`SUPABASE_SERVICE_KEY` are set; otherwise to local disk behind an authenticated download endpoint.

## 2. Entity-relationship diagram (12 tables)
```mermaid
erDiagram
  USERS ||--o{ COURSES : owns
  USERS ||--o{ ENROLLMENTS : "joins (student)"
  COURSES ||--o{ ENROLLMENTS : has
  COURSES ||--o{ EXAMS : assesses
  USERS ||--o{ EXAMS : creates
  EXAMS ||--o{ QUESTIONS : contains
  EXAMS ||--o{ SUBMISSIONS : receives
  USERS ||--o{ SUBMISSIONS : makes
  SUBMISSIONS ||--o{ ANSWERS : contains
  QUESTIONS ||--o{ ANSWERS : "answered by"
  USERS ||--o{ NOTIFICATIONS : receives
  USERS ||--o{ UPLOADS : owns
  EXAMS ||--o{ UPLOADS : "has materials"
  USERS ||--o{ JOBS : requests
  USERS { bigint id PK
    string email UK
    string password_hash
    enum role "admin|staff|student"
    enum status "active|inactive|pending"
    smallint failed_logins
    timestamptz locked_until
    bigint avatar_upload_id FK }
  COURSES { bigint id PK
    string code UK
    string title
    boolean requires_approval
    bigint owner_id FK }
  ENROLLMENTS { bigint student_id PK_FK
    bigint course_id PK_FK
    enum status "pending|approved" }
  EXAMS { bigint id PK
    bigint course_id FK
    bigint created_by FK
    timestamptz exam_date
    int duration_minutes
    enum status "draft|published|closed"
    numeric total_marks
    smallint passing_percent
    boolean shuffle_questions }
  QUESTIONS { bigint id PK
    bigint exam_id FK
    enum question_type "mcq|true_false|short_answer|essay"
    jsonb options_json
    string correct_answer
    numeric marks
    int position }
  SUBMISSIONS { bigint id PK
    bigint exam_id FK
    bigint student_id FK
    timestamptz deadline_at
    numeric score
    enum status "in_progress|submitted|graded" }
  ANSWERS { bigint id PK
    bigint submission_id FK
    bigint question_id FK
    boolean is_correct
    numeric awarded_marks
    text feedback }
  NOTIFICATIONS { bigint id PK
    bigint user_id FK
    string type
    boolean is_read }
  UPLOADS { bigint id PK
    bigint owner_id FK
    bigint exam_id FK
    enum kind "avatar|exam_material"
    enum storage "supabase|local"
    string path }
  JOBS { bigint id PK
    string type
    jsonb payload
    enum status "queued|running|done|failed"
    text result_text
    bigint requested_by FK }
  RATE_EVENTS { bigint id PK
    string bucket
    timestamptz created_at }
  SESSIONS { string id PK
    text data
    timestamptz updated_at }
```
Many-to-many: **users ⟷ courses** through `enrollments`. One-to-many: course→exams, exam→questions, exam→submissions, submission→answers, user→notifications/uploads/jobs. Integrity: foreign keys with explicit `ON DELETE` rules, `CHECK` constraints on enums/ranges, `UNIQUE (student_id, exam_id)` (one attempt per exam), `UNIQUE (submission_id, question_id)`. Indexes on every hot path (e.g. `exams(status, exam_date)`, `questions(exam_id, position)`, `notifications(user_id, is_read, created_at)`, `jobs(status, id)`).

## 3. Roles and permissions (enforced in the backend, never only in the UI)
| Capability | Admin | Staff (instructor) | Student |
|---|:-:|:-:|:-:|
| Self-register | – | ✔ | ✔ |
| Create / edit own exams and questions | ✔ (any) | ✔ (own) | – |
| Create courses, approve/remove students | ✔ | ✔ (own) | – |
| Grade essay answers | ✔ | ✔ (own exams) | – |
| Enrol in courses, take exams, see own results | – | – | ✔ |
| Analytics dashboard | ✔ (all) | ✔ (own) | personal stats |
| Queue / download reports | ✔ | ✔ (own exams) | – |
| Manage users (role, status, create) | ✔ | – | – |
| Upload avatar | ✔ | ✔ | ✔ |
| Upload exam materials | ✔ | ✔ (own exams) | – |

## 4. Key workflows
1. **Taking an exam**: `POST /exams/{id}/start` creates the attempt and the **server-side deadline**; the client shows a countdown aligned with the server clock, autosaves (`PUT /submissions/{id}/answers`), and submits. Grading runs in a transaction with a row lock so an attempt is graded exactly once. If the student disappears, the worker auto-submits after deadline + 30 s grace.
2. **Grading**: MCQ and true/false compare normalised answers; short answers accept several `|`-separated alternatives, case/space-insensitive. **Essay** answers are saved and the attempt becomes `submitted`; the instructor grades them (`PUT /submissions/{id}/grade`, marks ≤ question marks, optional feedback), which finalises the score and notifies the student. Correct answers are only returned to students after submission.
3. **Reports**: `POST /jobs/reports` enqueues a job → worker builds a CSV (formula-injection safe) → requester is notified → download.
4. **Real-time notifications**: events create `notifications` rows; the SSE endpoint streams new rows (`id > Last-Event-ID`) and the UI shows a toast + live unread badge.

## 5. Security measures (OWASP Top 10 mapping)
| Risk | Control |
|---|---|
| A01 Broken access control | Role + ownership checks in every handler (`requireRole`, `canEditExam`, `visibleExam`); user re-loaded from DB each request so deactivation/role changes apply immediately; students never receive correct answers before grading |
| A02 Cryptographic failures | `password_hash` (bcrypt via `PASSWORD_DEFAULT`), HTTPS + HSTS, secrets only in environment variables, `.env` git-ignored, Supabase service key server-side only |
| A03 Injection | PDO prepared statements everywhere (no string-built user input), `ILIKE` patterns escaped, input validation + `strip_tags`, React escapes output, strict CSP |
| A04 Insecure design | One attempt per exam (DB unique), server-side timer, locked questions once attempts exist, rate limits |
| A05 Misconfiguration | Security headers (CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy), internal folders denied by Apache, RLS on all Supabase tables (the public anon key can read nothing) |
| A07 Auth failures | Session ID regenerated on login, HttpOnly + SameSite=Lax (+Secure on HTTPS) cookie, CSRF token on every mutating request, login rate limit **and account lockout (5 failures → 15 min)**, password change/admin reset |
| A08 Integrity | Content-sniffed upload allow-list (PNG/JPEG/WebP/PDF), 2 MB cap, random storage names, CSV formula-injection neutralised |
| A09 Logging | Server errors logged, never leaked to clients |
| Rate limiting | IP-based (`rate_events` table, last `X-Forwarded-For` hop behind the proxy): 300 req/min global, 10 logins / 5 min, 5 registrations / hour |

## 6. Design decisions and trade-offs (useful in the defense)
* **Sessions instead of JWT**: the spec allows secure HttpOnly cookie sessions. Sessions can be revoked instantly (we re-read the user each request), are immune to XSS token theft, and need no refresh-token rotation logic. Trade-off: server-side state (single instance, file sessions) — for horizontal scaling move sessions to the database/Redis.
* **PHP + PostgreSQL rather than Node**: keeps the existing codebase; PDO gives prepared statements and transactions; Postgres gives `SKIP LOCKED`, `JSONB`, `CHECK`, `RETURNING`.
* **SSE instead of WebSockets**: notifications are one-way (server → client); SSE works over plain HTTP, reconnects automatically with `Last-Event-ID`, and runs on Apache/PHP without a separate socket server. Trade-off: each open stream holds a PHP worker (we cap a stream to 25 s).
* **Job queue in PostgreSQL** instead of Redis/RabbitMQ: no extra infrastructure on the free tier, transactional with the data, safe with multiple workers thanks to `FOR UPDATE SKIP LOCKED`.
* **Direct Postgres connection with RLS enabled and no policies**: the backend is the only data path; the Supabase REST API (anon key) is locked out.
* **Sessions in PostgreSQL instead of files**: survive deploys, allow several instances; trade-off is one extra query per request (we skip writes when nothing changed).
* **Manual grading only for essays**: objective types stay instant; essays make the attempt `submitted` until an instructor finishes grading, so analytics only count fully graded attempts.
* **Same-origin deployment** (SPA + API in one container): no CORS surface, first-party cookies, one HTTPS URL.
