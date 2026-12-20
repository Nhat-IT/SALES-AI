-- SALES AI | BẢN CHỈNH TRƯỚC GIAI ĐOẠN 2
-- Chạy MỘT LẦN trên bản sao sales_ai_db đã chạy hết các migration trước.
-- SAO LƯU SQL và uploads trước. Không chạy lại trên DB đã áp dụng.
USE `sales_ai_db`;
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
UPDATE stores SET status='closed' WHERE status='';
-- Đồng bộ các cửa hàng đã ở trạng thái đóng từ phiên bản trước.
START TRANSACTION;
INSERT INTO store_closure_accounts(store_id,user_id,previous_status)
 SELECT u.store_id,u.user_id,u.status FROM users u INNER JOIN stores s ON s.store_id=u.store_id
 WHERE s.status='closed' AND u.status IN (0,1);
UPDATE users u JOIN stores s ON s.store_id=u.store_id
 SET u.status=2 WHERE s.status='closed' AND u.status IN (0,1);
COMMIT;
ALTER TABLE `profile_requests`
 ADD COLUMN `before_full_name` VARCHAR(100) NULL,
 ADD COLUMN `before_email` VARCHAR(100) NULL,
 ADD COLUMN `before_phone` VARCHAR(15) NULL;
-- Tài khoản xóa mềm status=2 được giữ nguyên khi đóng/mở.
-- Những đề xuất hồ sơ cũ không có ảnh chụp trước thay đổi: giao diện sẽ báo không khả dụng.
