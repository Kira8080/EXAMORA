ALTER TABLE users DROP COLUMN IF EXISTS avatar_upload_id;
ALTER TABLE submissions DROP COLUMN IF EXISTS deadline_at;
ALTER TABLE exams DROP COLUMN IF EXISTS passing_percent;
DROP INDEX IF EXISTS idx_submissions_exam;
DROP INDEX IF EXISTS idx_answers_question;
DROP TABLE IF EXISTS rate_events;
DROP TABLE IF EXISTS jobs;
DROP TABLE IF EXISTS uploads;
