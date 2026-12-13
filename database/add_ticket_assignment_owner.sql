USE ithelp_desk;

SET @assignment_owner_column_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tickets'
      AND COLUMN_NAME = 'assigned_by'
);

SET @assignment_owner_migration = IF(
    @assignment_owner_column_exists = 0,
    'ALTER TABLE tickets ADD COLUMN assigned_by INT NULL',
    'SELECT 1'
);

PREPARE assignment_owner_migration_stmt FROM @assignment_owner_migration;
EXECUTE assignment_owner_migration_stmt;
DEALLOCATE PREPARE assignment_owner_migration_stmt;
