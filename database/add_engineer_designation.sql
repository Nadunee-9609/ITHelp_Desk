USE ithelp_desk;

SET @designation_column_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'designation'
);

SET @designation_migration = IF(
    @designation_column_exists = 0,
    'ALTER TABLE users ADD COLUMN designation VARCHAR(80) NULL AFTER role_id',
    'SELECT 1'
);

PREPARE designation_migration_stmt FROM @designation_migration;
EXECUTE designation_migration_stmt;
DEALLOCATE PREPARE designation_migration_stmt;
