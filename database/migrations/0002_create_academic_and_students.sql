-- 0002_create_academic_and_students.sql
CREATE TABLE academic_periods (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year VARCHAR(16) NOT NULL,
    semester ENUM('gasal','genap') NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    active_guard TINYINT GENERATED ALWAYS AS (IF(is_active = 1, 1, NULL)) STORED,
    is_closed TINYINT(1) NOT NULL DEFAULT 0,
    reopened_reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_period_year_sem (academic_year, semester),
    UNIQUE KEY uq_period_single_active (active_guard)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE registration_windows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_period_id BIGINT UNSIGNED NOT NULL,
    track ENUM('rpl','reguler') NOT NULL DEFAULT 'rpl',
    opens_at DATETIME NOT NULL,
    closes_at DATETIME NOT NULL,
    quota INT UNSIGNED NULL,
    message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_reg_windows_period_dates (academic_period_id, opens_at, closes_at),
    CONSTRAINT fk_reg_windows_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE students (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    cohort_year SMALLINT UNSIGNED NOT NULL,
    track ENUM('rpl','reguler') NOT NULL DEFAULT 'rpl',
    admitted_period_id BIGINT UNSIGNED NULL,
    fair_status ENUM('draft','submitted','revision') NOT NULL DEFAULT 'draft',
    submitted_at DATETIME NULL,
    revision_note TEXT NULL,
    faip_id VARCHAR(80) NULL,
    faip_cert_type ENUM('IPP','IPM','IPU') NOT NULL DEFAULT 'IPP',
    faip_sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    UNIQUE KEY uq_students_user (user_id),
    KEY idx_students_cohort (cohort_year),
    KEY idx_students_period (admitted_period_id),
    KEY idx_students_track_status (track, fair_status),
    CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_students_period FOREIGN KEY (admitted_period_id) REFERENCES academic_periods(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE student_imports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    stored_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    imported_by BIGINT UNSIGNED NOT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    new_rows INT UNSIGNED NOT NULL DEFAULT 0,
    updated_rows INT UNSIGNED NOT NULL DEFAULT 0,
    failed_rows INT UNSIGNED NOT NULL DEFAULT 0,
    succeeded_rows INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('preview','queued','processing','completed','failed') NOT NULL DEFAULT 'preview',
    error_report_path VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_student_imports_user FOREIGN KEY (imported_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE student_import_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_id BIGINT UNSIGNED NOT NULL,
    line_number INT UNSIGNED NOT NULL,
    action_type ENUM('new','update','error') NOT NULL,
    payload_json JSON NOT NULL,
    errors_json JSON NULL,
    processed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_import_rows_import_action (import_id, action_type),
    CONSTRAINT fk_import_rows_import FOREIGN KEY (import_id) REFERENCES student_imports(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_period_id BIGINT UNSIGNED NOT NULL,
    dosen_id BIGINT UNSIGNED NOT NULL,
    role ENUM('pembimbing','penilai') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    active_role_guard VARCHAR(80) GENERATED ALWAYS AS (
        IF(is_active = 1, CONCAT(student_id, ':', academic_period_id, ':', role), NULL)
    ) STORED,
    active_pair_guard VARCHAR(80) GENERATED ALWAYS AS (
        IF(is_active = 1, CONCAT(student_id, ':', academic_period_id, ':', dosen_id), NULL)
    ) STORED,
    replaced_reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assignment_active_role (active_role_guard),
    UNIQUE KEY uq_assignment_distinct_dosen (active_pair_guard),
    KEY idx_assignments_dosen_period (dosen_id, academic_period_id, is_active),
    KEY idx_assignments_student_period (student_id, academic_period_id, is_active),
    CONSTRAINT fk_assignments_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT,
    CONSTRAINT fk_assignments_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id) ON DELETE RESTRICT,
    CONSTRAINT fk_assignments_dosen FOREIGN KEY (dosen_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
