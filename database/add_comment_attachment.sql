USE ithelp_desk;

SET @comment_attachment_column_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'comments'
      AND COLUMN_NAME = 'attachment'
);

SET @comment_attachment_migration = IF(
    @comment_attachment_column_exists = 0,
    'ALTER TABLE comments ADD COLUMN attachment VARCHAR(255) NULL AFTER comment_text',
    'SELECT 1'
);

PREPARE comment_attachment_migration_stmt FROM @comment_attachment_migration;
EXECUTE comment_attachment_migration_stmt;
DEALLOCATE PREPARE comment_attachment_migration_stmt;
