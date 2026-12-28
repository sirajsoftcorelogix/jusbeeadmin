CREATE TABLE IF NOT EXISTS content_categories (
    category_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(255) NOT NULL,
    slug VARCHAR(160) NOT NULL UNIQUE,
    parent_id BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    added_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_content_categories_parent (parent_id),
    INDEX idx_content_categories_updated_by (updated_by),
    CONSTRAINT fk_content_categories_parent FOREIGN KEY (parent_id) REFERENCES Content_Categories (category_id) ON DELETE SET NULL,
    CONSTRAINT fk_content_categories_updated_by FOREIGN KEY (updated_by) REFERENCES ju_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS activitie_suggessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(50) NOT NULL,
    activity VARCHAR(120) NOT NULL,
    target_url VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_activitie_suggessions_category_activity (category, activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO activitie_suggessions (category, activity, target_url) VALUES
    ('Write', 'Daily journal', '/api/journal-log?type=journal'),
    ('Write', 'Gratitude journal', '/api/journal-log?type=graditude'),
    ('Write', 'Reframe thoughts', '/api/reframe-thoughts'),
    ('Write', 'Worry tree', '/api/journal-log?type=worry_tree'),
    ('Write', 'Dream diary', '/api/journal-log?type=dialy_dream'),
    ('Breathe', 'Calm breathing', '/api/media-categories'),
    ('Breathe', 'Pranayama', '/api/media-categories'),
    ('Breathe', 'Meditate', '/api/media-categories'),
    ('Move', 'Yoga', '/api/media-categories'),
    ('Move', 'Riyaz', '/api/media-categories/riyaz/media'),
    ('Listen', 'Sound of India track', '/api/media-categories'),
    ('Listen', 'Nature sound', '/api/media-categories'),
    ('Listen', 'Music', '/api/media-categories'),
    ('Listen', 'Noise generator', '/api/media-categories'),
    ('Listen', 'Poetry', '/api/media-categories'),
    ('Listen', 'Story', '/api/media-categories')
ON DUPLICATE KEY UPDATE category = VALUES(category), target_url = VALUES(target_url);

CREATE TABLE IF NOT EXISTS text_content (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(160) NOT NULL UNIQUE,
    title VARCHAR(255) NOT NULL,
    short_test VARCHAR(1000) NULL,
    full_text LONGTEXT NOT NULL,
    thumb_nail VARCHAR(500) NULL,
    activitie_suggessions_id BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    added_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_text_content_activitie_suggessions (activitie_suggessions_id),
    INDEX idx_text_content_updated_by (updated_by),
    CONSTRAINT fk_text_content_activitie_suggessions FOREIGN KEY (activitie_suggessions_id) REFERENCES activitie_suggessions (id) ON DELETE SET NULL,
    CONSTRAINT fk_text_content_updated_by FOREIGN KEY (updated_by) REFERENCES ju_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS category_content_map (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_slug VARCHAR(160) NOT NULL,
    content_slug VARCHAR(160) NOT NULL,
    updated_by BIGINT UNSIGNED NULL,
    added_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_date_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_category_content_map_category_content (category_slug, content_slug),
    INDEX idx_category_content_map_content (content_slug),
    INDEX idx_category_content_map_updated_by (updated_by),
    CONSTRAINT fk_category_content_map_category FOREIGN KEY (category_slug) REFERENCES Content_Categories (slug) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_category_content_map_content FOREIGN KEY (content_slug) REFERENCES text_content (slug) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_category_content_map_updated_by FOREIGN KEY (updated_by) REFERENCES ju_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
