-- Student Exam System | MySQL 8 / MariaDB 10+
-- Compatible with shared hosting: no triggers, procedures, events or foreign keys required.
SET NAMES utf8mb4;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role ENUM('admin','teacher','student') NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  mobile VARCHAR(20) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  national_code VARCHAR(20) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_users_role (role),
  INDEX idx_users_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE classes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  grade_level VARCHAR(30) NULL,
  field_name VARCHAR(150) NULL,
  section_name VARCHAR(50) NULL,
  school_year VARCHAR(30) NULL,
  description TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_classes_creator (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE class_students (
  class_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  enrolled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (class_id, student_id),
  INDEX idx_class_students_student (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subjects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  code VARCHAR(50) NULL,
  description TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_subjects_creator (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE class_subjects (
  class_id INT UNSIGNED NOT NULL,
  subject_id INT UNSIGNED NOT NULL,
  teacher_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (class_id, subject_id),
  INDEX idx_class_subjects_teacher (teacher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE teacher_classes (
  teacher_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (teacher_id, class_id),
  INDEX idx_teacher_classes_class (class_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE exams (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subject_id INT UNSIGNED NOT NULL,
  chapter VARCHAR(150) NULL,
  random_per_student TINYINT(1) NOT NULL DEFAULT 0,
  random_easy_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  random_medium_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  random_hard_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  class_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  instructions TEXT NULL,
  duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  total_score DECIMAL(6,2) NOT NULL DEFAULT 20,
  max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 1,
  score_policy ENUM('latest','best') NOT NULL DEFAULT 'latest',
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  status ENUM('draft','published','closed') NOT NULL DEFAULT 'draft',
  archived_at DATETIME NULL DEFAULT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_exams_class_subject (class_id, subject_id),
  INDEX idx_exams_subject_chapter (subject_id, chapter),
  INDEX idx_exams_status (status),
  INDEX idx_exams_archived_status (archived_at, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  exam_id INT UNSIGNED NOT NULL,
  bank_question_id INT UNSIGNED NULL,
  question_text TEXT NOT NULL,
  chapter VARCHAR(150) NULL,
  image_path VARCHAR(500) NULL,
  question_type ENUM('mcq','true_false','short') NOT NULL DEFAULT 'mcq',
  score DECIMAL(6,2) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  difficulty ENUM('easy','medium','hard') NOT NULL DEFAULT 'medium',
  tags TEXT NULL,
  feedback TEXT NULL,
  reference_answer TEXT NULL,
  rubric TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_questions_exam (exam_id, sort_order),
  INDEX idx_questions_bank_question (bank_question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE question_options (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id INT UNSIGNED NOT NULL,
  option_text VARCHAR(500) NOT NULL,
  image_path VARCHAR(500) NULL,
  option_key CHAR(1) NOT NULL,
  is_correct TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_options_question (question_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  exam_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  attempt_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  revoked_at DATETIME NULL,
  revoked_by INT UNSIGNED NULL,
  started_at DATETIME NOT NULL,
  deadline_at DATETIME NULL,
  submitted_at DATETIME NULL,
  status ENUM('in_progress','submitted','reviewed') NOT NULL DEFAULT 'in_progress',
  active_slot TINYINT GENERATED ALWAYS AS (CASE WHEN status = 'in_progress' AND revoked_at IS NULL THEN 1 ELSE NULL END) STORED,
  score DECIMAL(6,2) NULL,
  percentage DECIMAL(6,2) NULL,
  teacher_feedback TEXT NULL,
  UNIQUE KEY uq_attempt_active_student_exam (exam_id, student_id, active_slot),
  INDEX idx_attempt_exam_student_no (exam_id, student_id, attempt_no),
  INDEX idx_attempt_student (student_id, status),
  INDEX idx_attempt_exam (exam_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attempt_questions (
  attempt_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (attempt_id, question_id),
  INDEX idx_attempt_questions_question (question_id),
  INDEX idx_attempt_questions_order (attempt_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attempt_drafts (
  attempt_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  answer_value TEXT NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (attempt_id, question_id),
  INDEX idx_attempt_drafts_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE answers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attempt_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  answer_text TEXT NULL,
  selected_option_id INT UNSIGNED NULL,
  is_correct TINYINT(1) NULL,
  awarded_score DECIMAL(6,2) NULL,
  teacher_comment TEXT NULL,
  UNIQUE KEY uq_answer_attempt_question (attempt_id, question_id),
  INDEX idx_answers_question (question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exam_retake_grants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  exam_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  granted_by INT UNSIGNED NOT NULL,
  reason VARCHAR(500) NOT NULL,
  granted_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  used_attempt_id INT UNSIGNED NULL,
  INDEX idx_retake_grants_student_exam (student_id, exam_id, used_at),
  INDEX idx_retake_grants_exam (exam_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exam_retake_limits (
  exam_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (exam_id, student_id),
  INDEX idx_retake_limits_student (student_id, exam_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE report_shares (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attempt_id INT UNSIGNED NOT NULL,
  token CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_shares_attempt (attempt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(50) NULL,
  entity_id INT UNSIGNED NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_user_time (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Initial admin: replace the hash with a value generated by password_hash() before import.
-- INSERT INTO users (role, full_name, mobile, password_hash) VALUES ('admin', 'مدیر سامانه', '09120000000', '$2y$10$REPLACE_WITH_PASSWORD_HASH');
