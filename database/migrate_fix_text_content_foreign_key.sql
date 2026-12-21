SET @content_fk_name = (
    SELECT CONSTRAINT_NAME
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'category_content_map'
      AND COLUMN_NAME = 'content_slug'
      AND REFERENCED_TABLE_NAME IS NOT NULL
    ORDER BY CONSTRAINT_NAME
    LIMIT 1
);

SET @drop_content_fk = IF(
    @content_fk_name IS NULL,
    'SELECT 1',
    CONCAT(
        'ALTER TABLE `category_content_map` DROP FOREIGN KEY `',
        REPLACE(@content_fk_name, '`', '``'),
        '`'
    )
);
PREPARE drop_content_fk FROM @drop_content_fk;
EXECUTE drop_content_fk;
DEALLOCATE PREPARE drop_content_fk;

DELETE content_map
FROM category_content_map AS content_map
LEFT JOIN text_content AS content ON content.slug = content_map.content_slug
WHERE content.slug IS NULL;

ALTER TABLE category_content_map
    ADD CONSTRAINT fk_category_content_map_content
        FOREIGN KEY (content_slug) REFERENCES text_content (slug)
        ON UPDATE CASCADE ON DELETE CASCADE;
