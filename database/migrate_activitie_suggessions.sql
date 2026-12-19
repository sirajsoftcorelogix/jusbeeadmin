CREATE TABLE IF NOT EXISTS activitie_suggessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(50) NOT NULL,
    activity VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_activitie_suggessions_category_activity (category, activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO activitie_suggessions (category, activity) VALUES
    ('Write', 'Daily journal'),
    ('Write', 'Gratitude journal'),
    ('Write', 'Reframe thoughts'),
    ('Write', 'Worry tree'),
    ('Write', 'Dream diary'),
    ('Breathe', 'Calm breathing'),
    ('Breathe', 'Pranayama'),
    ('Breathe', 'Meditate'),
    ('Move', 'Yoga'),
    ('Move', 'Riyaz'),
    ('Listen', 'Sound of India track'),
    ('Listen', 'Nature sound'),
    ('Listen', 'Music'),
    ('Listen', 'Noise generator'),
    ('Listen', 'Poetry'),
    ('Listen', 'Story')
ON DUPLICATE KEY UPDATE category = VALUES(category);

ALTER TABLE text_content
    ADD COLUMN activitie_suggessions_id BIGINT UNSIGNED NULL AFTER thumb_nail,
    ADD INDEX idx_text_content_activitie_suggessions (activitie_suggessions_id),
    ADD CONSTRAINT fk_text_content_activitie_suggessions FOREIGN KEY (activitie_suggessions_id) REFERENCES activitie_suggessions (id) ON DELETE SET NULL;

ALTER TABLE `activitie_suggessions` ADD `time` VARCHAR(100) NULL AFTER `activity`;