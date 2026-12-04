ALTER TABLE ju_app_user_tokens
    MODIFY expires_at TIMESTAMP NULL DEFAULT NULL;

UPDATE ju_app_user_tokens
SET expires_at = NULL;
