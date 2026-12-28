-- ============================================================
-- ithelp_desk — Full Database Setup Script
-- ============================================================
CREATE DATABASE IF NOT EXISTS ithelp_desk CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ithelp_desk;

-- ── Roles ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS roles (
    role_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO roles (role_name) VALUES ('admin'), ('it_staff'), ('user'), ('engineer');

-- ── Users ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    user_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name  VARCHAR(120) NOT NULL,
    email      VARCHAR(180) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    role_id    INT UNSIGNED NOT NULL DEFAULT 3,
    designation VARCHAR(80) NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Tickets ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS tickets (
    ticket_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    title       VARCHAR(200) NOT NULL,
    description TEXT         NOT NULL,
    category    VARCHAR(80)  NOT NULL DEFAULT 'General',
    priority    ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
    status      ENUM('Open','In Progress','Resolved','Closed') NOT NULL DEFAULT 'Open',
    assigned_to INT UNSIGNED NULL,
    assigned_by INT UNSIGNED NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ticket_user     FOREIGN KEY (user_id)     REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_assignee FOREIGN KEY (assigned_to) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Ticket Comments ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS ticket_comments (
    comment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id  INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    message    TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comment_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_user   FOREIGN KEY (user_id)   REFERENCES users(user_id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Comments used by the ticket conversation UI ──────────────
CREATE TABLE IF NOT EXISTS comments (
    comment_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id    INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    comment_text TEXT NOT NULL,
    attachment   VARCHAR(255) NULL,
    is_internal  TINYINT(1) NOT NULL DEFAULT 0,
    comment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comments_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE,
    CONSTRAINT fk_comments_user   FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── User notifications ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    ticket_id       INT UNSIGNED NOT NULL,
    message         VARCHAR(255) NOT NULL,
    is_read         TINYINT(1) NOT NULL DEFAULT 0,
    created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notifications_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Seed admin user (password: Admin@1234) ───────────────────
INSERT IGNORE INTO users (full_name, email, password, role_id)
VALUES ('System Admin', 'admin@helpdesk.com',
        '$2y$12$QmY4/9WoVqMEq3rAWbZ.dO5w/zJVkFdEEbOj.WpzrPJSJVJ7TpIH6', 1);
-- password hash for: Admin@1234
