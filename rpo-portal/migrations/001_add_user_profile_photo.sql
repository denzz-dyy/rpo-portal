-- Run once for existing RPO Portal databases.
ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) NULL AFTER is_active;
