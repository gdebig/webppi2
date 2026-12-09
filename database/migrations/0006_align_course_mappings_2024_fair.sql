-- 0006_align_course_mappings_2024_fair.sql
-- Menyelaraskan kompetensi dan pemetaan MK dengan dokumen resmi
-- "2024 - Mapping Mata Kuliah (2) FAIR.txt" secara aman (baik DB baru maupun DB eksisting).

-- 1. Pastikan kompetensi P.9.4.6 dan P.11.3 tersedia di master competencies
INSERT INTO competencies (code, description, unit, is_active)
VALUES
    ('P.9.4.6', 'Mengelola keselamatan pengangkutan, penyimpanan, dan pembuangan bahan berbahaya (B3)', 'P', 1),
    ('P.11.3', 'Melaksanakan kajian dampak lingkungan dan pengelolaan K3LL berkelanjutan', 'P', 1)
ON DUPLICATE KEY UPDATE
    description = VALUES(description),
    unit = VALUES(unit),
    is_active = 1;

-- 2. Jika tabel courses & course_mappings sudah terisi (DB eksisting), sinkronkan pemetaan 5 MK baku
DELETE cm FROM course_mappings cm
INNER JOIN courses c ON c.id = cm.course_id
WHERE c.code IN ('ETIK', 'PROF', 'K3LL', 'SEM', 'SK');

-- ETIK (W1.2): II.1, II.2 (all), I.3, I.4, I.6
INSERT INTO course_mappings (course_id, form_code, competency_patterns, all_entries, extra_condition, is_active)
SELECT c.id, m.form_code, m.patterns, m.all_entries, m.extra_cond, 1
FROM courses c
INNER JOIN (
    SELECT 'ETIK' AS course_code, '2.1' AS form_code, NULL AS patterns, 1 AS all_entries, NULL AS extra_cond
    UNION ALL SELECT 'ETIK', '2.2', NULL, 1, NULL
    UNION ALL SELECT 'ETIK', '1.3', '["W.1.2%"]', 0, NULL
    UNION ALL SELECT 'ETIK', '1.4', '["W.1.2%"]', 0, NULL
    UNION ALL SELECT 'ETIK', '1.6', '["W.1.2%"]', 0, NULL

    -- PROF (W1.1; W.2.2): I.2, I.3, I.4, I.5, I.6, III, IV, V.3
    UNION ALL SELECT 'PROF', '1.2', '["W.1.1%","W.2.2%"]', 0, NULL
    UNION ALL SELECT 'PROF', '1.3', '["W.1.1%","W.2.2%"]', 0, NULL
    UNION ALL SELECT 'PROF', '1.4', '["W.1.1%","W.2.2%"]', 0, NULL
    UNION ALL SELECT 'PROF', '1.5', '["W.1.1%","W.2.2%"]', 0, NULL
    UNION ALL SELECT 'PROF', '1.6', '["W.1.1%","W.2.2%"]', 0, NULL
    UNION ALL SELECT 'PROF', '3',   '["W.1.1%","W.2.2%"]', 0, NULL
    UNION ALL SELECT 'PROF', '4',   '["W.1.1%","W.2.2%"]', 0, NULL
    UNION ALL SELECT 'PROF', '5.3', '["W.1.1%","W.2.2%"]', 0, NULL

    -- K3LL (W1.3; W1.4 + kode spesifik K3LL): I.3, I.4, I.6, III
    UNION ALL SELECT 'K3LL', '1.3', '["W.1.3%","W.1.4%","W.2%","W.3.1.5","W.4.5.8","W.4.5.9","P.8.3.6","P.9.1.4","P.9.1.5","P.9.4.1","P.9.4.2","P.9.4.6","P.10.2.1","P.11.1.2","P.11.3%"]', 0, NULL
    UNION ALL SELECT 'K3LL', '1.4', '["W.1.3%","W.1.4%","W.2%","W.3.1.5","W.4.5.8","W.4.5.9","P.8.3.6","P.9.1.4","P.9.1.5","P.9.4.1","P.9.4.2","P.9.4.6","P.10.2.1","P.11.1.2","P.11.3%"]', 0, NULL
    UNION ALL SELECT 'K3LL', '1.6', '["W.1.3%","W.1.4%","W.2%","W.3.1.5","W.4.5.8","W.4.5.9","P.8.3.6","P.9.1.4","P.9.1.5","P.9.4.1","P.9.4.2","P.9.4.6","P.10.2.1","P.11.1.2","P.11.3%"]', 0, NULL
    UNION ALL SELECT 'K3LL', '3',   '["W.1.3%","W.1.4%","W.2%","W.3.1.5","W.4.5.8","W.4.5.9","P.8.3.6","P.9.1.4","P.9.1.5","P.9.4.1","P.9.4.2","P.9.4.6","P.10.2.1","P.11.1.2","P.11.3%"]', 0, NULL

    -- SEM (W4.4; W4.5): I.5, I.6, III, IV, V.1, V.2, V.3 (pemateri), VI
    UNION ALL SELECT 'SEM', '1.5', '["W.4.4%","W.4.5%"]', 0, NULL
    UNION ALL SELECT 'SEM', '1.6', '["W.4.4%","W.4.5%"]', 0, NULL
    UNION ALL SELECT 'SEM', '3',   '["W.4.4%","W.4.5%"]', 0, NULL
    UNION ALL SELECT 'SEM', '4',   '["W.4.4%","W.4.5%"]', 0, NULL
    UNION ALL SELECT 'SEM', '5.1', '["W.4.4%","W.4.5%"]', 0, NULL
    UNION ALL SELECT 'SEM', '5.2', '["W.4.4%","W.4.5%"]', 0, NULL
    UNION ALL SELECT 'SEM', '5.3', '["W.4.4%","W.4.5%"]', 0, '{"role_code":"pemateri"}'
    UNION ALL SELECT 'SEM', '6',   '["W.4.4%","W.4.5%"]', 0, NULL

    -- SK (W2.1; W2.3-6; W3.1-6; W4.1-3): I.2, I.5, I.6, III, IV, V.1, V.2, V.3, V.4 (all), VI
    UNION ALL SELECT 'SK', '1.2', '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
    UNION ALL SELECT 'SK', '1.5', '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
    UNION ALL SELECT 'SK', '1.6', '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
    UNION ALL SELECT 'SK', '3',   '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
    UNION ALL SELECT 'SK', '4',   '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
    UNION ALL SELECT 'SK', '5.1', '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
    UNION ALL SELECT 'SK', '5.2', '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
    UNION ALL SELECT 'SK', '5.3', '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
    UNION ALL SELECT 'SK', '5.4', NULL, 1, NULL
    UNION ALL SELECT 'SK', '6',   '["W.2.1%","W.2.3%","W.2.4%","W.2.5%","W.2.6%","W.3.%","W.4.1%","W.4.2%","W.4.3%"]', 0, NULL
) m ON m.course_code = c.code;
