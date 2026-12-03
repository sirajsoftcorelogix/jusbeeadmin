ALTER TABLE Media_Categories
    ADD COLUMN sort_order INT UNSIGNED NOT NULL DEFAULT 0 AFTER parent_id,
    ADD COLUMN thumbnail VARCHAR(500) NULL AFTER sort_order,
    ADD INDEX idx_media_categories_sort_order (sort_order);
