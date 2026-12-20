-- SALES AI V6 | Delta CHINH XAC tu sales_ai_db.sql nguoi dung gui 25/11/2026.
-- Chi chay MOT LAN tren BAN SAO DATABASE da sao luu.
-- Khong tao lai DB, khong DROP, khong TRUNCATE, khong chen tai khoan/du lieu.
-- Database: hay chon sales_ai_db_test (ban sao) trong phpMyAdmin truoc.
-- Nguoi dung MariaDB 10.11; MySQL 8 can doc huong dan.

ALTER TABLE `sales_orders`
  ADD COLUMN `checkout_token` CHAR(36) NULL,
  ADD UNIQUE KEY `uq_sales_checkout_token` (`checkout_token`);

ALTER TABLE `sales_order_details`
  ADD COLUMN `product_name_snapshot` VARCHAR(150) NULL;

CREATE TABLE `sales_receipt_meta` (
  `order_id` INT NOT NULL,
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
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `uq_receipt_store_order` (`store_id`,`order_id`),
  CONSTRAINT `fk_receipt_order_tenant` FOREIGN KEY (`store_id`,`order_id`)
    REFERENCES `sales_orders` (`store_id`,`order_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
