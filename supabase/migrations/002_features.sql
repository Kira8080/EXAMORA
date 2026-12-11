-- Feature tables: uploads (cloud storage), jobs (background queue), rate limiting.

CREATE TABLE IF NOT EXISTS uploads (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  owner_id      BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  exam_id       BIGINT NULL REFERENCES exams(id) ON DELETE CASCADE,
  kind          TEXT NOT NULL CHECK (kind IN ('avatar','exam_material')),
  original_name VARCHAR(255) NOT NULL,
  mime          VARCHAR(100) NOT NULL,
  size_bytes    INTEGER NOT NULL CHECK (size_bytes > 0),
  storage       TEXT NOT NULL CHECK (storage IN ('supabase','local')),
  path          VARCHAR(255) NOT NULL,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_uploads_owner ON uploads(owner_id, kind);
CREATE INDEX IF NOT EXISTS idx_uploads_exam ON uploads(exam_id);

ALTER TABLE users ADD COLUMN IF NOT EXISTS avatar_upload_id BIGINT NULL REFERENCES uploads(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS jobs (
  id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  type         VARCHAR(40) NOT NULL,
  payload      JSONB NOT NULL DEFAULT '{}'::jsonb,
  status       TEXT NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','running','done','failed')),
  result_text  TEXT NULL,
  error        TEXT NULL,
  attempts     SMALLINT NOT NULL DEFAULT 0,
  requested_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at   TIMESTAMPTZ NOT NULL DEFAULT now(),
  started_at   TIMESTAMPTZ NULL,
  finished_at  TIMESTAMPTZ NULL
);
CREATE INDEX IF NOT EXISTS idx_jobs_queue ON jobs(status, id);
CREATE INDEX IF NOT EXISTS idx_jobs_requester ON jobs(requested_by, created_at);

CREATE TABLE IF NOT EXISTS rate_events (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  bucket     VARCHAR(120) NOT NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_rate_bucket ON rate_events(bucket, created_at);

ALTER TABLE exams ADD COLUMN IF NOT EXISTS passing_percent SMALLINT NOT NULL DEFAULT 50 CHECK (passing_percent BETWEEN 0 AND 100);
ALTER TABLE submissions ADD COLUMN IF NOT EXISTS deadline_at TIMESTAMPTZ NULL;
CREATE INDEX IF NOT EXISTS idx_submissions_exam ON submissions(exam_id);
CREATE INDEX IF NOT EXISTS idx_answers_question ON answers(question_id);

ALTER TABLE uploads     ENABLE ROW LEVEL SECURITY;
ALTER TABLE jobs        ENABLE ROW LEVEL SECURITY;
ALTER TABLE rate_events ENABLE ROW LEVEL SECURITY;
