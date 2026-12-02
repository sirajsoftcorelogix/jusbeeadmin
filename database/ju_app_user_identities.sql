CREATE TABLE IF NOT EXISTS ju_app_user_identities (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    provider ENUM('google', 'apple') NOT NULL,
    provider_subject VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_app_user_identity_provider_subject (provider, provider_subject),
    INDEX idx_app_user_identity_user (user_id),
    CONSTRAINT fk_app_user_identity_user FOREIGN KEY (user_id) REFERENCES ju_app_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
