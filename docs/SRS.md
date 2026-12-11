# Software Requirements Specification — EXAMORA

## 1. Purpose and scope
EXAMORA is a multi-user web platform where instructors build and publish timed exams, students take them online and receive automatic grading, and administrators monitor the system. It targets university courses that need secure, timed, auto-graded assessments with analytics.

## 2. Users and roles
| Role | Description |
|---|---|
| **Admin** | Manages users and sees system-wide analytics; can manage any exam |
| **Staff (Instructor)** | Creates courses, exams and questions; views results and analytics for own exams; requests reports |
| **Student** | Enrols in courses, takes published exams, reviews results |

## 3. Functional requirements
**Authentication & accounts**
* FR-1 Register (student/instructor), sign in, sign out; passwords ≥ 8 chars with letters and digits, stored hashed.
* FR-2 Admin creates users, changes roles, activates/deactivates accounts; deactivation takes effect immediately.
* FR-3 Users upload a profile photo (PNG/JPEG/WebP ≤ 2 MB).

**Courses**
* FR-4 Instructors create courses; students enrol/leave; instructors see the roster.

**Exams & questions**
* FR-5 Create/edit/delete exams (title, course, opening time, duration, pass mark, status draft/published/closed).
* FR-6 Questions: multiple choice, true/false, short answer; marks per question; total marks computed.
* FR-7 An exam cannot be published without questions; questions/duration are locked once students have started.
* FR-8 Instructors attach study materials (PDF/image) to exams.

**Taking exams**
* FR-9 Students see only published exams of their courses and start only after the opening time.
* FR-10 One attempt per exam with a server-enforced deadline; autosave; countdown timer; confirmation before submit.
* FR-11 Automatic grading on submit; overdue attempts are auto-submitted by a background worker.
* FR-12 After grading students review every question with the correct answer and marks.

**Results, analytics, reports**
* FR-13 Staff see paginated results per exam; students see their history.
* FR-14 Dashboard with aggregated metrics and charts (score distribution, monthly trend, per-exam averages, pass rate).
* FR-15 Staff queue CSV reports processed in the background and download them when ready.

**Notifications**
* FR-16 Users receive real-time notifications (exam published, result ready, new submission, report ready) with an unread counter.

**Extended features**
* FR-18 Essay questions graded manually by the instructor with optional feedback; students are notified when grading completes.
* FR-19 Courses may require instructor approval for enrolment; pending requests are approved or rejected from the roster.
* FR-20 Optional per-attempt question shuffling; instructors can import questions from their other exams (simple question bank).
* FR-21 Users change their own password; admins reset passwords (which also unlocks the account); accounts lock for 15 minutes after 5 failed sign-ins.
* FR-22 The interface is available in English and Arabic (right-to-left layout), switchable at any time.

**Lists**
* FR-17 All lists use server-side pagination; exams and users support multi-criteria filtering and search.

## 4. Non-functional requirements
* **Security**: OWASP Top 10 controls, RBAC enforced server-side, CSRF protection, rate limiting, HTTPS only, no secrets in Git (see `architecture.md` §5).
* **Performance**: indexed queries; list endpoints paginated (≤ 100 rows); dashboards computed in SQL aggregates.
* **Usability & accessibility**: responsive at 375 / 768 / 1440 px; WCAG 2.1 AA contrast; keyboard navigation, visible focus, labelled form controls, live regions for toasts/timer, skip link, reduced-motion support.
* **Reliability**: health endpoint (`/api/v1/health`), graded-once guarantee via row locks, migrations tracked in `schema_migrations`.
* **Maintainability**: layered backend, ≈ 190 automated tests (+ browser E2E/accessibility suite), CI on every push, reversible migrations.
* **Portability**: Dockerised; any Postgres works, Supabase recommended.

## 5. Use cases (summary)
| ID | Actor | Use case | Main flow |
|---|---|---|---|
| UC-1 | Instructor | Publish an exam | New exam → add questions → publish → enrolled students are notified |
| UC-2 | Student | Take an exam | Dashboard → Start → answer (autosave) → submit → instant result + review |
| UC-3 | Instructor | Analyse performance | Dashboard charts → exam results table → generate CSV report |
| UC-4 | Admin | Suspend an account | Users → Deactivate → user's session is rejected on the next request |

## 6. Constraints & assumptions
Single-region deployment; one attempt per student per exam; short answers are graded by text match and essays manually; no e-mail delivery (password recovery is admin-assisted).
