USE ithelp_desk;

INSERT IGNORE INTO roles (role_name) VALUES ('engineer');

CREATE TABLE IF NOT EXISTS comments (
    comment_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id    INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    comment_text TEXT NOT NULL,
    is_internal  TINYINT(1) NOT NULL DEFAULT 0,
    comment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comments_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE,
    CONSTRAINT fk_comments_user   FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
