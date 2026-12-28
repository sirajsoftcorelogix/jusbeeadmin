ALTER TABLE activitie_suggessions
    ADD COLUMN target_url VARCHAR(500) NULL AFTER activity;

UPDATE activitie_suggessions SET target_url = CASE activity
    WHEN 'Daily journal' THEN '/api/journal-log?type=journal'
    WHEN 'Gratitude journal' THEN '/api/journal-log?type=graditude'
    WHEN 'Reframe thoughts' THEN '/api/reframe-thoughts'
    WHEN 'Worry tree' THEN '/api/journal-log?type=worry_tree'
    WHEN 'Dream diary' THEN '/api/journal-log?type=dialy_dream'
    WHEN 'Calm breathing' THEN '/api/media-categories'
    WHEN 'Pranayama' THEN '/api/media-categories'
    WHEN 'Meditate' THEN '/api/media-categories'
    WHEN 'Yoga' THEN '/api/media-categories'
    WHEN 'Riyaz' THEN '/api/media-categories/riyaz/media'
    WHEN 'Sound of India track' THEN '/api/media-categories'
    WHEN 'Nature sound' THEN '/api/media-categories'
    WHEN 'Music' THEN '/api/media-categories'
    WHEN 'Noise generator' THEN '/api/media-categories'
    WHEN 'Poetry' THEN '/api/media-categories'
    WHEN 'Story' THEN '/api/media-categories'
    ELSE target_url
END;
