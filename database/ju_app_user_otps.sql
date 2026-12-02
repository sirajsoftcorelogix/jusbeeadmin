CREATE TABLE IF NOT EXISTS ju_app_user_otps (
    identifier_type ENUM('email', 'phone') NOT NULL,
    identifier_value VARCHAR(190) NOT NULL,
    code_hash CHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (identifier_type, identifier_value),
    INDEX idx_app_user_otps_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
