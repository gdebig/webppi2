-- 0004_create_scoring_courses_and_recap.sql
CREATE TABLE rubric_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    effective_from DATE NOT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_rubric_versions_current (is_current)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE rubric_rules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rubric_version_id INT UNSIGNED NOT NULL,
    form_code VARCHAR(20) NOT NULL,
    factor ENUM('P','Q','R','T') NOT NULL,
    source_field VARCHAR(80) NOT NULL,
    match_value VARCHAR(80) NULL,
    range_min DECIMAL(10,2) NULL,
    range_max DECIMAL(10,2) NULL,
    score TINYINT UNSIGNED NOT NULL,
    explanation VARCHAR(300) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_rubric_lookup (rubric_version_id, form_code, factor),
    CONSTRAINT fk_rubric_rules_version FOREIGN KEY (rubric_version_id) REFERENCES rubric_versions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE courses (
    id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(16) NOT NULL,
    name VARCHAR(150) NOT NULL,
    sks TINYINT UNSIGNED NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    min_items TINYINT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_courses_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE course_mappings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id SMALLINT UNSIGNED NOT NULL,
    form_code VARCHAR(20) NOT NULL,
    competency_patterns JSON NULL,
    all_entries TINYINT(1) NOT NULL DEFAULT 0,
    extra_condition JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_course_mappings_course (course_id, is_active),
    CONSTRAINT fk_course_mappings_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE item_scores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    course_id SMALLINT UNSIGNED NOT NULL,
    entry_type VARCHAR(40) NOT NULL,
    entry_id BIGINT UNSIGNED NOT NULL,
    p TINYINT UNSIGNED NOT NULL,
    q TINYINT UNSIGNED NOT NULL,
    r TINYINT UNSIGNED NOT NULL,
    t TINYINT UNSIGNED GENERATED ALWAYS AS (p * q * r) STORED,
    suggested_p TINYINT UNSIGNED NOT NULL DEFAULT 1,
    suggested_q TINYINT UNSIGNED NOT NULL DEFAULT 1,
    suggested_r TINYINT UNSIGNED NOT NULL DEFAULT 1,
    deviation_reason VARCHAR(500) NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_item_scores_unique (assignment_id, course_id, entry_type, entry_id),
    KEY idx_item_scores_assignment_course (assignment_id, course_id),
    CONSTRAINT chk_item_scores_p CHECK (p BETWEEN 1 AND 4),
    CONSTRAINT chk_item_scores_q CHECK (q BETWEEN 1 AND 4),
    CONSTRAINT chk_item_scores_r CHECK (r BETWEEN 1 AND 4),
    CONSTRAINT fk_item_scores_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
    CONSTRAINT fk_item_scores_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_item_scores_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE direct_scores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    course_id SMALLINT UNSIGNED NOT NULL,
    entry_type VARCHAR(40) NOT NULL,
    entry_id BIGINT UNSIGNED NOT NULL,
    level ENUM('sangat_baik','baik','sedang','kurang') NOT NULL,
    t TINYINT UNSIGNED NOT NULL,
    deviation_reason VARCHAR(500) NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_direct_scores_unique (assignment_id, course_id, entry_type, entry_id),
    CONSTRAINT chk_direct_scores_t CHECK (t BETWEEN 1 AND 64),
    CONSTRAINT fk_direct_scores_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
    CONSTRAINT fk_direct_scores_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_direct_scores_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE assessment_submissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    status ENUM('draft','submitted','reopened') NOT NULL DEFAULT 'draft',
    submitted_at DATETIME NULL,
    rubric_version_id INT UNSIGNED NULL,
    reopened_by BIGINT UNSIGNED NULL,
    reopened_at DATETIME NULL,
    reopen_reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assessment_submissions_assignment (assignment_id),
    CONSTRAINT fk_assmt_sub_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
    CONSTRAINT fk_assmt_sub_rubric FOREIGN KEY (rubric_version_id) REFERENCES rubric_versions(id) ON DELETE SET NULL,
    CONSTRAINT fk_assmt_sub_reopener FOREIGN KEY (reopened_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE pk_grades (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_period_id BIGINT UNSIGNED NOT NULL,
    score DECIMAL(6,2) NOT NULL,
    letter VARCHAR(5) NULL,
    assessor_notes VARCHAR(500) NULL,
    recorded_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pk_grades_student_period (student_id, academic_period_id),
    CONSTRAINT fk_pk_grades_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_pk_grades_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pk_grades_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE recap_decisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_period_id BIGINT UNSIGNED NOT NULL,
    course_id SMALLINT UNSIGNED NOT NULL,
    action ENUM('reopen','override') NOT NULL,
    override_value DECIMAL(6,2) NULL,
    reason VARCHAR(500) NOT NULL,
    decided_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_recap_decisions_lookup (student_id, academic_period_id, course_id),
    CONSTRAINT fk_recap_dec_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_recap_dec_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id) ON DELETE RESTRICT,
    CONSTRAINT fk_recap_dec_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_recap_dec_actor FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE final_grades (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_period_id BIGINT UNSIGNED NOT NULL,
    course_id SMALLINT UNSIGNED NOT NULL,
    avg_pembimbing DECIMAL(6,2) NULL,
    avg_penilai DECIMAL(6,2) NULL,
    difference DECIMAL(6,2) NULL,
    final_value DECIMAL(6,2) NOT NULL,
    letter VARCHAR(5) NOT NULL,
    source ENUM('average','admin_decision','pk_module','legacy') NOT NULL DEFAULT 'average',
    reason VARCHAR(500) NULL,
    confirmed_by BIGINT UNSIGNED NULL,
    confirmed_at DATETIME NOT NULL,
    rubric_version_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_final_grades_unique (student_id, academic_period_id, course_id),
    KEY idx_final_grades_period_course (academic_period_id, course_id),
    CONSTRAINT fk_final_grades_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_final_grades_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id) ON DELETE RESTRICT,
    CONSTRAINT fk_final_grades_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_final_grades_confirmer FOREIGN KEY (confirmed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_final_grades_rubric FOREIGN KEY (rubric_version_id) REFERENCES rubric_versions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE final_grade_histories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_period_id BIGINT UNSIGNED NOT NULL,
    course_id SMALLINT UNSIGNED NOT NULL,
    snapshot_json JSON NOT NULL,
    reason VARCHAR(500) NOT NULL,
    archived_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_fg_hist_student_period (student_id, academic_period_id),
    CONSTRAINT fk_fg_hist_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_fg_hist_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id) ON DELETE RESTRICT,
    CONSTRAINT fk_fg_hist_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_fg_hist_actor FOREIGN KEY (archived_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE grade_scales (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_period_id BIGINT UNSIGNED NULL,
    letter VARCHAR(5) NOT NULL,
    upper_bound DECIMAL(6,2) NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_grade_scales_period (academic_period_id, sort_order),
    CONSTRAINT fk_grade_scales_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL,
    setting_group VARCHAR(60) NOT NULL,
    label VARCHAR(150) NOT NULL,
    description VARCHAR(500) NULL,
    value_json JSON NOT NULL,
    is_pending_decision TINYINT(1) NOT NULL DEFAULT 0,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_settings_key (setting_key),
    CONSTRAINT fk_settings_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
