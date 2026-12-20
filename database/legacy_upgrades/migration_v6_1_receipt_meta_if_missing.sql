-- SALES AI V6.1 - Chỉ bổ sung bảng snapshot hóa đơn nếu bản DB hiện tại còn thiếu.
-- KHÔNG import lại sales_ai_db.sql có dữ liệu mẫu/đã có giao dịch.
-- Sao lưu database trước khi chạy. Chỉ áp dụng trên DB đã có sales_orders(store_id,order_id),
-- checkout_token, sales_order_details.product_name_snapshot và các migration nhiều cửa hàng.
USE `sales_ai_db`;
CREATE TABLE IF NOT EXISTS `sales_receipt_meta` (
 `order_id` INT NOT NULL PRIMARY KEY,
 `store_id` INT NOT NULL,
 `store_name` VARCHAR(150) NOT NULL,
 `store_address` VARCHAR(255) NULL,
 `store_phone` VARCHAR(20) NULL,
 `cashier_name` VARCHAR(100) NOT NULL,
 `customer_name` VARCHAR(100) NULL,
 `cash_received` DECIMAL(15,2) NULL,
 `change_due` DECIMAL(15,2) NULL,
 `bank_bin` CHAR(6) NULL,
 `bank_account` VARCHAR(30) NULL,
 `bank_holder` VARCHAR(100) NULL,
 `transfer_note` VARCHAR(100) NULL,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY `uq_receipt_store_order` (`store_id`,`order_id`),
 CONSTRAINT `fk_receipt_order_tenant` FOREIGN KEY (`store_id`,`order_id`) REFERENCES `sales_orders`(`store_id`,`order_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
