-- Chạy sau sales_ai_db.sql, chỉ một lần. Không thay đổi 11 bảng gốc ngoài cột avatar.
USE `sales_ai_db`;
ALTER TABLE `users` ADD COLUMN `avatar_path` VARCHAR(255) NULL AFTER `phone`;
