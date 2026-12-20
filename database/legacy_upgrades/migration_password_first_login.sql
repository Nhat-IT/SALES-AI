-- Chạy MỘT LẦN sau migration_multistore_step.sql; sao lưu trước khi chạy.
ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password;
-- Tài khoản hiện hữu giữ trạng thái 0; tài khoản tạo/đặt lại sau bản vá sẽ có trạng thái 1.
