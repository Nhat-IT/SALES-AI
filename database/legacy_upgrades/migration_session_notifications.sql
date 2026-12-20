-- SALES AI: chạy MỘT LẦN trên bản sao database sau tất cả migration GĐ1.
-- BẮT BUỘC sao lưu CSDL trước. Không chứa DROP/DELETE và không xóa lịch sử.
USE `sales_ai_db`;
ALTER TABLE users ADD COLUMN lock_pin_hash VARCHAR(255) NULL AFTER must_change_password;
CREATE TABLE user_notifications (
 notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 recipient_user_id INT NOT NULL,
 store_id INT NULL,
 event_key VARCHAR(80) NOT NULL,
 message_vi VARCHAR(500) NOT NULL,
 message_en VARCHAR(500) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 read_at DATETIME NULL,
 INDEX idx_notify_recipient (recipient_user_id,read_at,notification_id),
 INDEX idx_notify_store (store_id,created_at),
 CONSTRAINT fk_notify_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
 CONSTRAINT fk_notify_store FOREIGN KEY (store_id) REFERENCES stores(store_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
