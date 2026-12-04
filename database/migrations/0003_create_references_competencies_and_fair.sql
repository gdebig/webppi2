-- 0003_create_references_competencies_and_fair.sql
CREATE TABLE ref_options (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    option_group VARCHAR(60) NOT NULL,
    code VARCHAR(40) NOT NULL,
    label VARCHAR(150) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ref_group_code (option_group, code),
    KEY idx_ref_group_sort (option_group, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE competencies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL,
    description VARCHAR(500) NOT NULL,
    parent_id INT UNSIGNED NULL,
    unit ENUM('W1','W2','W3','W4','P') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_competencies_code (code),
    KEY idx_competencies_unit (unit),
    CONSTRAINT fk_competencies_parent FOREIGN KEY (parent_id) REFERENCES competencies(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE student_profiles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    birth_place VARCHAR(100) NULL,
    birth_date DATE NULL,
    gender VARCHAR(20) NULL,
    nik VARCHAR(40) NULL,
    address TEXT NULL,
    city VARCHAR(100) NULL,
    province VARCHAR(100) NULL,
    postal_code VARCHAR(20) NULL,
    work_institution VARCHAR(190) NULL,
    work_position VARCHAR(150) NULL,
    work_address TEXT NULL,
    phone VARCHAR(40) NULL,
    bio_html MEDIUMTEXT NULL,
    bio_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_profiles_student (student_id),
    CONSTRAINT fk_student_profiles_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_educations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    degree_code VARCHAR(40) NOT NULL,
    institution VARCHAR(190) NOT NULL,
    faculty VARCHAR(150) NULL,
    major VARCHAR(150) NOT NULL,
    city VARCHAR(100) NULL,
    country VARCHAR(100) NOT NULL DEFAULT 'Indonesia',
    graduation_year SMALLINT UNSIGNED NOT NULL,
    degree_title VARCHAR(50) NULL,
    thesis_title VARCHAR(300) NULL,
    gpa DECIMAL(4,2) NOT NULL,
    honors VARCHAR(100) NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_edu_student (student_id, deleted_at),
    CONSTRAINT fk_fair_edu_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_organizations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    org_type_code VARCHAR(40) NOT NULL,
    city VARCHAR(100) NULL,
    country VARCHAR(100) NOT NULL DEFAULT 'Indonesia',
    start_year SMALLINT UNSIGNED NOT NULL,
    end_year SMALLINT UNSIGNED NULL,
    duration_code VARCHAR(40) NOT NULL,
    position_code VARCHAR(40) NOT NULL,
    org_level_code VARCHAR(40) NOT NULL,
    scope_code VARCHAR(40) NOT NULL,
    activity_html MEDIUMTEXT NULL,
    activity_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_org_student (student_id, deleted_at),
    CONSTRAINT fk_fair_org_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_awards (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    award_year SMALLINT UNSIGNED NOT NULL,
    award_month TINYINT UNSIGNED NULL,
    name VARCHAR(200) NOT NULL,
    institution VARCHAR(190) NOT NULL,
    city VARCHAR(100) NULL,
    country VARCHAR(100) NOT NULL DEFAULT 'Indonesia',
    award_level_code VARCHAR(40) NOT NULL,
    institute_level_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_awards_student (student_id, deleted_at),
    CONSTRAINT fk_fair_awards_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_trainings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(200) NOT NULL,
    organizer VARCHAR(190) NOT NULL,
    city VARCHAR(100) NULL,
    country VARCHAR(100) NOT NULL DEFAULT 'Indonesia',
    training_year SMALLINT UNSIGNED NOT NULL,
    training_month TINYINT UNSIGNED NULL,
    hours_code VARCHAR(40) NOT NULL,
    level_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_trainings_student (student_id, deleted_at),
    CONSTRAINT fk_fair_trainings_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_certificates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(200) NOT NULL,
    organizer VARCHAR(190) NOT NULL,
    city VARCHAR(100) NULL,
    country VARCHAR(100) NOT NULL DEFAULT 'Indonesia',
    cert_year SMALLINT UNSIGNED NOT NULL,
    cert_month TINYINT UNSIGNED NULL,
    hours_code VARCHAR(40) NOT NULL,
    level_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_certs_student (student_id, deleted_at),
    CONSTRAINT fk_fair_certs_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_ethics_references (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    address VARCHAR(300) NOT NULL,
    city VARCHAR(100) NULL,
    province VARCHAR(100) NULL,
    country VARCHAR(100) NOT NULL DEFAULT 'Indonesia',
    phone VARCHAR(40) NOT NULL,
    email VARCHAR(190) NOT NULL,
    relationship VARCHAR(150) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_ethref_student (student_id, deleted_at),
    CONSTRAINT fk_fair_ethref_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_ethics_opinions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    opinion_html MEDIUMTEXT NOT NULL,
    opinion_text MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_ethop_student (student_id, deleted_at),
    CONSTRAINT fk_fair_ethop_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_qualifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    duration_code VARCHAR(40) NOT NULL,
    institution VARCHAR(190) NOT NULL,
    position_title VARCHAR(150) NOT NULL,
    position_code VARCHAR(40) NOT NULL,
    project_name VARCHAR(200) NOT NULL,
    client_name VARCHAR(190) NULL,
    location VARCHAR(150) NULL,
    project_value_code VARCHAR(40) NOT NULL,
    responsibility_value_code VARCHAR(40) NOT NULL,
    hr_code VARCHAR(40) NOT NULL,
    difficulty_code VARCHAR(40) NOT NULL,
    scale_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_qual_student (student_id, deleted_at),
    CONSTRAINT fk_fair_qual_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_teachings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    start_year SMALLINT UNSIGNED NOT NULL,
    end_year SMALLINT UNSIGNED NULL,
    period_code VARCHAR(40) NOT NULL,
    institution VARCHAR(190) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    location VARCHAR(150) NULL,
    position_code VARCHAR(40) NOT NULL,
    sks_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_teach_student (student_id, deleted_at),
    CONSTRAINT fk_fair_teach_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_publications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(300) NOT NULL,
    media_name VARCHAR(190) NOT NULL,
    media_level_code VARCHAR(40) NOT NULL,
    pub_year SMALLINT UNSIGNED NOT NULL,
    pub_month TINYINT UNSIGNED NULL,
    difficulty_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_pub_student (student_id, deleted_at),
    CONSTRAINT fk_fair_pub_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_papers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(300) NOT NULL,
    seminar_name VARCHAR(200) NOT NULL,
    organizer VARCHAR(190) NOT NULL,
    location VARCHAR(150) NULL,
    paper_year SMALLINT UNSIGNED NOT NULL,
    paper_month TINYINT UNSIGNED NULL,
    level_code VARCHAR(40) NOT NULL,
    difficulty_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_papers_student (student_id, deleted_at),
    CONSTRAINT fk_fair_papers_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_seminars (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    seminar_name VARCHAR(200) NOT NULL,
    organizer VARCHAR(190) NOT NULL,
    location VARCHAR(150) NULL,
    seminar_year SMALLINT UNSIGNED NOT NULL,
    seminar_month TINYINT UNSIGNED NULL,
    role_code VARCHAR(40) NOT NULL DEFAULT 'peserta',
    level_code VARCHAR(40) NOT NULL,
    difficulty_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_sem_student (student_id, deleted_at),
    KEY idx_fair_sem_role (role_code),
    CONSTRAINT fk_fair_sem_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_innovations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(300) NOT NULL,
    pub_year SMALLINT UNSIGNED NOT NULL,
    pub_month TINYINT UNSIGNED NULL,
    media_name VARCHAR(190) NULL,
    pub_level_code VARCHAR(40) NOT NULL,
    difficulty_code VARCHAR(40) NOT NULL,
    description_html MEDIUMTEXT NULL,
    description_text MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_innov_student (student_id, deleted_at),
    CONSTRAINT fk_fair_innov_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_languages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    language_name VARCHAR(100) NOT NULL,
    lang_type_code VARCHAR(40) NOT NULL,
    verbal_skill_code VARCHAR(40) NOT NULL,
    writing_type VARCHAR(100) NULL,
    test_score VARCHAR(80) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    KEY idx_fair_lang_student (student_id, deleted_at),
    CONSTRAINT fk_fair_lang_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_competencies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entry_type VARCHAR(40) NOT NULL,
    entry_id BIGINT UNSIGNED NOT NULL,
    competency_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fair_comp_entry (entry_type, entry_id, competency_id),
    KEY idx_fair_comp_comp (competency_id),
    CONSTRAINT fk_fair_comp_competency FOREIGN KEY (competency_id) REFERENCES competencies(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE fair_revision_notes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    entry_type VARCHAR(40) NOT NULL,
    entry_id BIGINT UNSIGNED NULL,
    dosen_id BIGINT UNSIGNED NOT NULL,
    note TEXT NOT NULL,
    resolved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_rev_notes_student (student_id, entry_type, entry_id),
    CONSTRAINT fk_rev_notes_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_notes_dosen FOREIGN KEY (dosen_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_id CHAR(36) NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    entry_type VARCHAR(40) NOT NULL,
    entry_id BIGINT UNSIGNED NOT NULL,
    stored_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    size INT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_files_public_id (public_id),
    KEY idx_files_entry (student_id, entry_type, entry_id),
    CONSTRAINT fk_files_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_files_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
