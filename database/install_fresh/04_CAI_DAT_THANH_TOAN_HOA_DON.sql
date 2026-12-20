-- 04 | Cau hinh, ten cua hang, hoa don. KHONG co seed.
USE `sales_ai_db`;

-- === migration_gd2_store_settings_bank ===
-- SALES AI GD2: cấu hình cửa hàng và thanh toán chuyển khoản (chạy MỘT LẦN).
-- Chạy trên bản sao DB thử nghiệm trước, sao lưu database chính trước khi cập nhật.
ALTER TABLE stores
  ADD COLUMN contact_phone VARCHAR(20) NULL,
  ADD COLUMN contact_email VARCHAR(150) NULL,
  ADD COLUMN address VARCHAR(255) NULL,
  ADD COLUMN business_type VARCHAR(30) NOT NULL DEFAULT 'other';

CREATE TABLE store_payment_settings (
  store_id INT NOT NULL PRIMARY KEY,
  bank_bin CHAR(6) NOT NULL,
  account_number VARCHAR(30) NOT NULL,
  account_holder VARCHAR(100) NOT NULL,
  transfer_note VARCHAR(100) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_store_payment_settings_store FOREIGN KEY (store_id)
    REFERENCES stores(store_id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- === migration_gd2_store_name_approval ===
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


-- === migration_gd2_invoices ===
-- SALES AI GD2: Hóa đơn MySQL thật (chỉ chạy MỘT LẦN trên DB đã chạy các migration trước).
-- Không xóa đơn hàng/dữ liệu seed; chạy trên bản sao và sao lưu DB trước.
ALTER TABLE sales_orders ADD COLUMN checkout_token CHAR(36) NULL, ADD UNIQUE KEY uq_sales_checkout_token (checkout_token);
ALTER TABLE sales_order_details ADD COLUMN product_name_snapshot VARCHAR(150) NULL;
CREATE TABLE sales_receipt_meta (
 order_id INT NOT NULL PRIMARY KEY,
 store_id INT NOT NULL,
 store_name VARCHAR(150) NOT NULL,
 store_address VARCHAR(255) NULL,
 store_phone VARCHAR(20) NULL,
 cashier_name VARCHAR(100) NOT NULL,
 customer_name VARCHAR(100) NULL,
 cash_received DECIMAL(15,2) NULL,
 change_due DECIMAL(15,2) NULL,
 bank_bin CHAR(6) NULL,
 bank_account VARCHAR(30) NULL,
 bank_holder VARCHAR(100) NULL,
 transfer_note VARCHAR(100) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_receipt_store_order(store_id,order_id),
 CONSTRAINT fk_receipt_order_tenant FOREIGN KEY(store_id,order_id) REFERENCES sales_orders(store_id,order_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

