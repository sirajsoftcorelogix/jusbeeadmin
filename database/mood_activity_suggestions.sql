CREATE TABLE IF NOT EXISTS mood_activity_suggestions (
    mood_id VARCHAR(32) NOT NULL,
    category VARCHAR(50) NOT NULL,
    activity VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (mood_id, category, activity),
    INDEX idx_mood_activity_suggestions_mood (mood_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
