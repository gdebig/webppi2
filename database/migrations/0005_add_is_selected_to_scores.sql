-- 0005_add_is_selected_to_scores.sql
ALTER TABLE item_scores
    ADD COLUMN is_selected TINYINT(1) NOT NULL DEFAULT 1 AFTER r;

ALTER TABLE direct_scores
    ADD COLUMN is_selected TINYINT(1) NOT NULL DEFAULT 1 AFTER t;
