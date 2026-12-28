ALTER TABLE mood_logs
    ADD COLUMN stage VARCHAR(20) NULL AFTER mood_id,
    ADD COLUMN suggested_activities JSON NULL AFTER tags;

CREATE TABLE IF NOT EXISTS mood_suggestion_occurrences (
    app_user_id BIGINT UNSIGNED NOT NULL,
    mood_id VARCHAR(32) NOT NULL,
    stage VARCHAR(20) NOT NULL,
    occurrence_count INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (app_user_id, mood_id, stage),
    CONSTRAINT fk_mood_suggestion_occurrences_user
        FOREIGN KEY (app_user_id) REFERENCES ju_app_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suggested_activity_sets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    set_id VARCHAR(64) NOT NULL,
    mood_id VARCHAR(32) NOT NULL,
    stage VARCHAR(20) NOT NULL,
    sequence INT UNSIGNED NOT NULL DEFAULT 0,
    activity1_id BIGINT UNSIGNED NOT NULL,
    activity2_id BIGINT UNSIGNED NOT NULL,
    activity3_id BIGINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    added_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_suggested_activity_sets_mood_stage_set (mood_id, stage, set_id),
    INDEX idx_suggested_activity_sets_mood_stage_sequence (mood_id, stage, sequence),
    CONSTRAINT fk_suggested_activity_sets_activity1
        FOREIGN KEY (activity1_id) REFERENCES activitie_suggessions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_suggested_activity_sets_activity2
        FOREIGN KEY (activity2_id) REFERENCES activitie_suggessions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_suggested_activity_sets_activity3
        FOREIGN KEY (activity3_id) REFERENCES activitie_suggessions (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
