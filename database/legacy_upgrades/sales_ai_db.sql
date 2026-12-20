-- SALES AI | MySQL 8.0+ / MariaDB 10.4+ | schema theo Chi tiet database.docx
-- Import vào phpMyAdmin; không tạo tài khoản mặc định và không xóa dữ liệu hiện có.
CREATE DATABASE IF NOT EXISTS `sales_ai_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `sales_ai_db`;

CREATE TABLE IF NOT EXISTS `users` (
 `user_id` INT AUTO_INCREMENT PRIMARY KEY,
 `full_name` VARCHAR(100) NOT NULL,
 `username` VARCHAR(50) NOT NULL UNIQUE,
 `password` VARCHAR(255) NOT NULL,
 `email` VARCHAR(100) NULL,
 `phone` VARCHAR(15) NULL,
 `role` ENUM('admin','manager','employee') NOT NULL DEFAULT 'employee',
 `status` TINYINT NOT NULL DEFAULT 1,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX `idx_users_role_status` (`role`,`status`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `categories` (
 `category_id` INT AUTO_INCREMENT PRIMARY KEY,
 `category_name` VARCHAR(100) NOT NULL,
 `description` TEXT NULL,
 `status` TINYINT NOT NULL DEFAULT 1,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX `idx_categories_status_name` (`status`,`category_name`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `customers` (
 `customer_id` INT AUTO_INCREMENT PRIMARY KEY,
 `customer_name` VARCHAR(100) NOT NULL,
 `phone` VARCHAR(15) NULL,
 `email` VARCHAR(100) NULL,
 `address` VARCHAR(255) NULL,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX `idx_customers_name` (`customer_name`),
 INDEX `idx_customers_phone` (`phone`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `suppliers` (
 `supplier_id` INT AUTO_INCREMENT PRIMARY KEY,
 `supplier_name` VARCHAR(150) NOT NULL,
 `phone` VARCHAR(15) NULL,
 `email` VARCHAR(100) NULL,
 `address` VARCHAR(255) NULL,
 `tax_code` VARCHAR(30) NULL,
 `status` TINYINT NOT NULL DEFAULT 1,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX `idx_suppliers_status_name` (`status`,`supplier_name`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `products` (
 `product_id` INT AUTO_INCREMENT PRIMARY KEY,
 `category_id` INT NOT NULL,
 `supplier_id` INT NULL,
 `product_name` VARCHAR(150) NOT NULL,
 `barcode` VARCHAR(100) NULL UNIQUE,
 `description` TEXT NULL,
 `cost_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 `selling_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 `stock_quantity` INT NOT NULL DEFAULT 0,
 `min_stock` INT NOT NULL DEFAULT 0,
 `unit` VARCHAR(30) NULL,
 `status` TINYINT NOT NULL DEFAULT 1,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX `idx_products_category` (`category_id`),
 INDEX `idx_products_supplier` (`supplier_id`),
 INDEX `idx_products_status_name` (`status`,`product_name`),
 CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT `fk_products_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `sales_orders` (
 `order_id` INT AUTO_INCREMENT PRIMARY KEY,
 `order_code` VARCHAR(30) NOT NULL UNIQUE,
 `customer_id` INT NULL,
 `user_id` INT NOT NULL,
 `order_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 `total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 `discount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 `final_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 `payment_method` VARCHAR(30) NULL,
 `payment_status` VARCHAR(30) NOT NULL DEFAULT 'unpaid',
 `order_status` VARCHAR(30) NOT NULL DEFAULT 'pending',
 `note` TEXT NULL,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX `idx_sales_customer` (`customer_id`),
 INDEX `idx_sales_user` (`user_id`),
 INDEX `idx_sales_date_status` (`order_date`,`order_status`),
 INDEX `idx_sales_payment_status` (`payment_status`),
 CONSTRAINT `fk_sales_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT `fk_sales_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `sales_order_details` (
 `detail_id` INT AUTO_INCREMENT PRIMARY KEY,
 `order_id` INT NOT NULL,
 `product_id` INT NOT NULL,
 `quantity` INT NOT NULL,
 `unit_price` DECIMAL(15,2) NOT NULL,
 `discount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 `subtotal` DECIMAL(15,2) NOT NULL,
 INDEX `idx_sales_details_order` (`order_id`),
 INDEX `idx_sales_details_product` (`product_id`),
 CONSTRAINT `fk_sales_details_order` FOREIGN KEY (`order_id`) REFERENCES `sales_orders` (`order_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT `fk_sales_details_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `purchase_orders` (
 `purchase_id` INT AUTO_INCREMENT PRIMARY KEY,
 `purchase_code` VARCHAR(30) NOT NULL UNIQUE,
 `supplier_id` INT NOT NULL,
 `user_id` INT NOT NULL,
 `purchase_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 `total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 `purchase_status` VARCHAR(30) NOT NULL DEFAULT 'pending',
 `note` TEXT NULL,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX `idx_purchases_supplier` (`supplier_id`),
 INDEX `idx_purchases_user` (`user_id`),
 INDEX `idx_purchases_date_status` (`purchase_date`,`purchase_status`),
 CONSTRAINT `fk_purchases_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT `fk_purchases_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `purchase_order_details` (
 `detail_id` INT AUTO_INCREMENT PRIMARY KEY,
 `purchase_id` INT NOT NULL,
 `product_id` INT NOT NULL,
 `quantity` INT NOT NULL,
 `unit_price` DECIMAL(15,2) NOT NULL,
 `subtotal` DECIMAL(15,2) NOT NULL,
 INDEX `idx_purchase_details_purchase` (`purchase_id`),
 INDEX `idx_purchase_details_product` (`product_id`),
 CONSTRAINT `fk_purchase_details_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchase_orders` (`purchase_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT `fk_purchase_details_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `inventory_transactions` (
 `transaction_id` INT AUTO_INCREMENT PRIMARY KEY,
 `product_id` INT NOT NULL,
 `user_id` INT NOT NULL,
 `transaction_type` ENUM('import','export','adjustment') NOT NULL,
 `quantity` INT NOT NULL,
 `reference_type` VARCHAR(30) NULL,
 `reference_id` INT NULL,
 `transaction_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 `note` TEXT NULL,
 INDEX `idx_inventory_product_date` (`product_id`,`transaction_date`),
 INDEX `idx_inventory_user` (`user_id`),
 INDEX `idx_inventory_reference` (`reference_type`,`reference_id`),
 CONSTRAINT `fk_inventory_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
 CONSTRAINT `fk_inventory_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `forecasts` (
 `forecast_id` INT AUTO_INCREMENT PRIMARY KEY,
 `product_id` INT NOT NULL,
 `forecast_date` DATE NOT NULL,
 `period_start` DATE NOT NULL,
 `period_end` DATE NOT NULL,
 `predicted_quantity` DECIMAL(15,2) NOT NULL,
 `actual_quantity` INT NULL,
 `model_name` VARCHAR(100) NULL,
 `evaluation_metric` DECIMAL(10,4) NULL,
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX `idx_forecasts_product_period` (`product_id`,`period_start`,`period_end`),
 INDEX `idx_forecasts_date` (`forecast_date`),
 CONSTRAINT `fk_forecasts_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
