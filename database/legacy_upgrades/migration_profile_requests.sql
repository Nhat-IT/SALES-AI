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
