CREATE TABLE IF NOT EXISTS mood_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    app_user_id BIGINT UNSIGNED NOT NULL,
    logged_on DATE NOT NULL,
    mood_id VARCHAR(32) NOT NULL,
    stage VARCHAR(20) NULL,
    score TINYINT UNSIGNED NOT NULL,
    note TEXT NULL,
    tags TEXT NOT NULL,
    suggested_activities JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mood_logs_user_date (app_user_id, logged_on),
    INDEX idx_mood_logs_user_mood_date (app_user_id, mood_id, logged_on),
    CONSTRAINT chk_mood_logs_score CHECK (score BETWEEN 1 AND 5),
    CONSTRAINT fk_mood_logs_app_user FOREIGN KEY (app_user_id) REFERENCES ju_app_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
