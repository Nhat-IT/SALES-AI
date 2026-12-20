-- SALES AI V6.1.1: CHI BO SUNG COT image_path CHO products; KHONG XOA DU LIEU.
-- Sao luu DB truoc khi chay; chay tren database dang su dung.
-- Chay duoc tren MySQL/MariaDB, lap lai khong tao cot trung.
SET @sales_image_column_exists := (
 SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='products' AND COLUMN_NAME='image_path'
);
SET @sales_image_migration := IF(
 @sales_image_column_exists=0,
 'ALTER TABLE `products` ADD COLUMN `image_path` VARCHAR(255) NULL AFTER `description`',
 'SELECT ''image_path da ton tai, khong can ALTER'' AS result'
);
PREPARE sales_image_stmt FROM @sales_image_migration;
EXECUTE sales_image_stmt;
DEALLOCATE PREPARE sales_image_stmt;
SELECT COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='products' AND COLUMN_NAME='image_path';
