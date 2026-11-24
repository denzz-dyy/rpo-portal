CREATE TABLE notifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,       -- who receives it (e.g. the student)
    title       VARCHAR(160) NOT NULL,
    message     VARCHAR(500) NOT NULL,
    link        VARCHAR(255) NULL,           -- where "View" should take them
    is_read     TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_notif_user_unread (user_id, is_read)
);
