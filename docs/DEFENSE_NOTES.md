# Oral defense cheat-sheet (every member must be able to explain and modify any line)

**Walk-through order (20 min):** problem → architecture diagram → ERD → live demo as student → instructor → admin → code tour (grading, SSE, worker) → tests/CI → security → trade-offs.

## Likely questions and short answers
* **How do you prevent cheating on the timer?** The deadline is computed on the server at `start` (`deadline_at`). The client countdown is only display; saves/submits after deadline+30 s are rejected and the worker auto-submits.
* **What if two requests grade the same attempt?** `gradeSubmission()` locks the row (`SELECT … FOR UPDATE`) inside a transaction and returns early if status ≠ `in_progress`.
* **Why sessions, not JWT?** Instant revocation (user re-read per request), HttpOnly cookie not reachable by XSS, no refresh-token logic; trade-off is server state.
* **How is CSRF handled?** Token per session, required in `X-CSRF-Token` for every non-GET; `SameSite=Lax` cookie as second layer.
* **How do you stop a student reading correct answers?** `questionRow(..., $withAnswer)` is false for attempts in progress and for student exam views; they appear only after grading.
* **SQL injection?** PDO prepared statements; dynamic parts (ORDER BY) come from a whitelist map; LIKE input is escaped.
* **How does the job queue work with several workers?** `UPDATE … WHERE id=(SELECT … FOR UPDATE SKIP LOCKED LIMIT 1)` claims a job atomically.
* **Why SSE over WebSockets?** One-way events, plain HTTP, auto-reconnect (`Last-Event-ID`), no socket server. Cost: one PHP worker per open stream (25 s cap).
* **Why RLS with no policies?** Supabase exposes tables via REST with the anon key; RLS-on/no-policy blocks that path while the backend’s owner connection bypasses RLS.
* **Rate limiting design?** `rate_events` table keyed by `bucket|ip`, count within window; last `X-Forwarded-For` hop behind the proxy so clients cannot spoof it.
* **What would you change to scale?** Sessions to Redis/DB, move SSE to a dedicated service or WebSockets, read replicas for analytics, Supabase pooler transaction mode (already compatible: emulated prepares).
* **How do essays work with auto-grading?** `gradeSubmission()` auto-grades objective questions and leaves essay answers with NULL marks; if any essay has text the attempt becomes `submitted` (score NULL). `PUT /submissions/{id}/grade` validates 0 ≤ marks ≤ question marks, and when no essay is pending it computes the score, sets `graded` and notifies the student.
* **Why sessions in PostgreSQL?** File sessions are lost on every container deploy and break with 2+ instances. The handler skips writes when the data is unchanged to avoid read-only requests overwriting a concurrent login.
* **How does account lockout avoid user enumeration/DoS?** Lock applies per account after 5 wrong passwords for 15 minutes (plus the per-IP limit); an admin reset unlocks immediately. Trade-off: an attacker can lock a known email — acceptable for this scope, mitigated by the IP limit.
* **Biggest bug you found?** HTTP 419 → Apache 500 (found by running the same tests against Apache).

## Files to know by heart
`api/index.php` (routing) · `api/handlers/attempts.php` (start/save/grade) · `api/lib/quiz.php` (grading) · `api/lib/jobs.php` + `bin/worker.php` · `api/handlers/notifications.php` (SSE) · `frontend/src/pages/TakeExam.jsx` · `frontend/src/auth.jsx` (guards) · `supabase/migrations/*`.
