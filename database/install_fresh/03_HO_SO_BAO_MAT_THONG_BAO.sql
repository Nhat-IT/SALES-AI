-- 03 | Ho so, PIN, quyen truy cap va thong bao. KHONG co seed.
USE `sales_ai_db`;

-- === migration_profile ===
-- Chạy sau sales_ai_db.sql, chỉ một lần. Không thay đổi 11 bảng gốc ngoài cột avatar.

ALTER TABLE `users` ADD COLUMN `avatar_path` VARCHAR(255) NULL AFTER `phone`;


-- === migration_password_first_login ===
-- Chạy MỘT LẦN sau migration_multistore_step.sql; sao lưu trước khi chạy.
ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password;
-- Tài khoản hiện hữu giữ trạng thái 0; tài khoản tạo/đặt lại sau bản vá sẽ có trạng thái 1.


-- === migration_store_closed ===
ALTER TABLE stores MODIFY COLUMN status ENUM('active','suspended','closed') NOT NULL DEFAULT 'active';


-- === migration_profile_requests ===
-- Chạy trên sales_ai_db sau migration đa cửa hàng. Không sửa bảng audit_events.
CREATE TABLE IF NOT EXISTS profile_requests (
 request_id BIGINT AUTO_INCREMENT PRIMARY KEY,
 store_id INT NOT NULL,
 user_id INT NOT NULL,
 full_name VARCHAR(100) NOT NULL,
 email VARCHAR(100) NULL,
 phone VARCHAR(15) NULL,
 base_fingerprint CHAR(64) NOT NULL,
 status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 decided_at DATETIME NULL,
 decided_by INT NULL,
 INDEX idx_profile_queue(store_id,status,request_id),
 INDEX idx_profile_user(store_id,user_id,request_id),
 CONSTRAINT fk_profile_request_user FOREIGN KEY (store_id,user_id) REFERENCES users(store_id,user_id) ON DELETE RESTRICT,
 CONSTRAINT fk_profile_request_reviewer FOREIGN KEY (store_id,decided_by) REFERENCES users(store_id,user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- === migration_session_notifications ===
-- SALES AI: chạy MỘT LẦN trên bản sao database sau tất cả migration GĐ1.
-- BẮT BUỘC sao lưu CSDL trước. Không chứa DROP/DELETE và không xóa lịch sử.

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


-- === migration_pre_gd2_final_adjustments ===
-- SALES AI | BẢN CHỈNH TRƯỚC GIAI ĐOẠN 2
-- Chạy MỘT LẦN trên bản sao sales_ai_db đã chạy hết các migration trước.
-- SAO LƯU SQL và uploads trước. Không chạy lại trên DB đã áp dụng.

CREATE TABLE `store_closure_accounts` (
 `store_id` INT NOT NULL,
 `user_id` INT NOT NULL,
 `previous_status` TINYINT NOT NULL,
 `closed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(`store_id`,`user_id`),
 CONSTRAINT `fk_closure_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT,
 CONSTRAINT `fk_closure_user` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`,`user_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Chuẩn hóa trạng thái ENUM lỗi rỗng từ bản cũ (nếu tồn tại).
-- Khong chuyen trang thai vi DB cai moi khong co ban ghi.
-- Đồng bộ các cửa hàng đã ở trạng thái đóng từ phiên bản trước.
-- Bo qua block chuyen du lieu cu: DB cai moi rong.

ALTER TABLE `profile_requests`
 ADD COLUMN `before_full_name` VARCHAR(100) NULL,
 ADD COLUMN `before_email` VARCHAR(100) NULL,
 ADD COLUMN `before_phone` VARCHAR(15) NULL;
-- Tài khoản xóa mềm status=2 được giữ nguyên khi đóng/mở.
-- Những đề xuất hồ sơ cũ không có ảnh chụp trước thay đổi: giao diện sẽ báo không khả dụng.

