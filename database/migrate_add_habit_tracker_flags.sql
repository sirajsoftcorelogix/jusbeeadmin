ALTER TABLE habit_trackers
    ADD COLUMN is_completed TINYINT(1) NOT NULL DEFAULT 0 AFTER category_id,
    ADD COLUMN do_not_repeat TINYINT(1) NOT NULL DEFAULT 0 AFTER is_completed,
    ADD INDEX idx_habit_trackers_user_completed (app_user_id, is_completed, added_date_time);
