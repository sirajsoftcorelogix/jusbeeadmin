CREATE TABLE IF NOT EXISTS reframe_thoughts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    app_user_id BIGINT UNSIGNED NOT NULL,
    negative_thought TEXT NULL,
    support_evidence TEXT NULL,
    against_evidence TEXT NULL,
    realistic_thought TEXT NULL,
    added_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_reframe_thoughts_user_added (app_user_id, added_date_time),
    CONSTRAINT fk_reframe_thoughts_app_user
        FOREIGN KEY (app_user_id) REFERENCES ju_app_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
