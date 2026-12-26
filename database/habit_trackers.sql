CREATE TABLE IF NOT EXISTS habit_trackers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    app_user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    added_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_habit_trackers_user_added (app_user_id, added_date_time),
    INDEX idx_habit_trackers_category (category_id),
    CONSTRAINT fk_habit_trackers_app_user
        FOREIGN KEY (app_user_id) REFERENCES ju_app_users (id) ON DELETE CASCADE,
    CONSTRAINT fk_habit_trackers_category
        FOREIGN KEY (category_id) REFERENCES Media_Categories (category_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
