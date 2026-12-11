-- EXAMORA schema for Supabase (PostgreSQL). Run in Supabase > SQL Editor.
-- Safe to re-run.

CREATE TABLE IF NOT EXISTS users (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          TEXT NOT NULL DEFAULT 'student' CHECK (role IN ('admin','staff','student')),
  status        TEXT NOT NULL DEFAULT 'active'  CHECK (status IN ('active','inactive','pending')),
  created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
  last_login_at TIMESTAMPTZ NULL
);
CREATE INDEX IF NOT EXISTS idx_users_role_status ON users(role, status);
CREATE INDEX IF NOT EXISTS idx_users_created ON users(created_at);

CREATE TABLE IF NOT EXISTS courses (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  code        VARCHAR(30) NOT NULL UNIQUE,
  title       VARCHAR(160) NOT NULL,
  description TEXT NULL,
  owner_id    BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS enrollments (
  student_id  BIGINT NOT NULL REFERENCES users(id)   ON DELETE CASCADE,
  course_id   BIGINT NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  enrolled_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (student_id, course_id)
);
CREATE INDEX IF NOT EXISTS idx_enroll_course ON enrollments(course_id);

CREATE TABLE IF NOT EXISTS exams (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  course_id        BIGINT NULL REFERENCES courses(id) ON DELETE SET NULL,
  created_by       BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  title            VARCHAR(180) NOT NULL,
  exam_date        TIMESTAMPTZ NULL,
  duration_minutes INTEGER NOT NULL DEFAULT 60 CHECK (duration_minutes > 0),
  status           TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published','closed')),
  total_marks      NUMERIC(8,2) NOT NULL DEFAULT 0,
  created_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
  updated_at       TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_exam_status_date ON exams(status, exam_date);
CREATE INDEX IF NOT EXISTS idx_exam_course ON exams(course_id);

CREATE OR REPLACE FUNCTION set_updated_at() RETURNS trigger AS $$
BEGIN NEW.updated_at = now(); RETURN NEW; END; $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS trg_exams_updated ON exams;
CREATE TRIGGER trg_exams_updated BEFORE UPDATE ON exams
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE IF NOT EXISTS questions (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  exam_id        BIGINT NOT NULL REFERENCES exams(id) ON DELETE CASCADE,
  question_type  TEXT NOT NULL DEFAULT 'mcq' CHECK (question_type IN ('mcq','true_false','short_answer')),
  prompt         TEXT NOT NULL,
  options_json   JSONB NULL,
  correct_answer TEXT NULL,
  marks          NUMERIC(7,2) NOT NULL DEFAULT 1,
  position       INTEGER NOT NULL DEFAULT 1
);
CREATE INDEX IF NOT EXISTS idx_questions_exam_position ON questions(exam_id, position);

CREATE TABLE IF NOT EXISTS submissions (
  id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  exam_id      BIGINT NOT NULL REFERENCES exams(id) ON DELETE CASCADE,
  student_id   BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  started_at   TIMESTAMPTZ NOT NULL DEFAULT now(),
  submitted_at TIMESTAMPTZ NULL,
  score        NUMERIC(8,2) NULL,
  status       TEXT NOT NULL DEFAULT 'in_progress' CHECK (status IN ('in_progress','submitted','graded')),
  CONSTRAINT uq_submission_student_exam UNIQUE (student_id, exam_id)
);
CREATE INDEX IF NOT EXISTS idx_submission_status ON submissions(status, submitted_at);

CREATE TABLE IF NOT EXISTS answers (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  submission_id  BIGINT NOT NULL REFERENCES submissions(id) ON DELETE CASCADE,
  question_id    BIGINT NOT NULL REFERENCES questions(id)   ON DELETE CASCADE,
  answer_text    TEXT NULL,
  is_correct     BOOLEAN NULL,
  awarded_marks  NUMERIC(8,2) NULL,
  CONSTRAINT uq_answer_submission_question UNIQUE (submission_id, question_id)
);

CREATE TABLE IF NOT EXISTS notifications (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  user_id    BIGINT NULL REFERENCES users(id) ON DELETE CASCADE,
  title      VARCHAR(180) NOT NULL,
  body       TEXT NOT NULL,
  type       VARCHAR(40) NOT NULL DEFAULT 'general',
  is_read    BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_notification_user_read ON notifications(user_id, is_read, created_at);

-- SECURITY: Supabase exposes every public table through its REST API (anon key).
-- The PHP backend connects directly as the database owner, which bypasses RLS,
-- so enabling RLS with NO policies blocks all public API access to your data.
ALTER TABLE users         ENABLE ROW LEVEL SECURITY;
ALTER TABLE courses       ENABLE ROW LEVEL SECURITY;
ALTER TABLE enrollments   ENABLE ROW LEVEL SECURITY;
ALTER TABLE exams         ENABLE ROW LEVEL SECURITY;
ALTER TABLE questions     ENABLE ROW LEVEL SECURITY;
ALTER TABLE submissions   ENABLE ROW LEVEL SECURITY;
ALTER TABLE answers       ENABLE ROW LEVEL SECURITY;
ALTER TABLE notifications ENABLE ROW LEVEL SECURITY;
