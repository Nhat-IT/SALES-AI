-- SALES AI GD2: Duyệt yêu cầu đổi tên cửa hàng. CHẠY MỘT LẦN trên database đang chọn.
-- BẮT BUỘC backup và kiểm thử trên bản sao trước, không thực hiện lại migration cũ.
CREATE TABLE store_name_requests (
 request_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 store_id INT NOT NULL,
 requested_by INT NOT NULL,
 old_name VARCHAR(150) NOT NULL,
 proposed_name VARCHAR(150) NOT NULL,
 status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 reviewed_by INT NULL,
 review_note VARCHAR(500) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 reviewed_at DATETIME NULL,
 INDEX idx_store_name_pending (status,created_at),
 INDEX idx_store_name_store (store_id,status,created_at),
 CONSTRAINT fk_store_name_request_store FOREIGN KEY(store_id) REFERENCES stores(store_id) ON DELETE RESTRICT,
 CONSTRAINT fk_store_name_request_author FOREIGN KEY(requested_by) REFERENCES users(user_id) ON DELETE RESTRICT,
 CONSTRAINT fk_store_name_request_reviewer FOREIGN KEY(reviewed_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
