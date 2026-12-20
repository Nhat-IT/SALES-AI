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
