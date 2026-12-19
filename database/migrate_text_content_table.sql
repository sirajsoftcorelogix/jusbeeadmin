RENAME TABLE test_content TO text_content;

ALTER TABLE category_content_map
    DROP FOREIGN KEY fk_category_content_map_content,
    ADD CONSTRAINT fk_category_content_map_content
        FOREIGN KEY (content_slug) REFERENCES text_content (slug)
        ON UPDATE CASCADE ON DELETE CASCADE;
