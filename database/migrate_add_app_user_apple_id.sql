ALTER TABLE ju_app_users
    ADD COLUMN apple_id VARCHAR(255) NULL UNIQUE AFTER email;

UPDATE ju_app_users users
INNER JOIN ju_app_user_identities identities
    ON identities.user_id = users.id
SET users.apple_id = identities.provider_subject
WHERE identities.provider = 'apple'
  AND users.apple_id IS NULL;
