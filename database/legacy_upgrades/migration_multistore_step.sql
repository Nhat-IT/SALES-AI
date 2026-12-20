-- SALES AI | migration ONE TIME | backup database and uploads BEFORE execution.
-- Requires existing schema from MySQL Step 2 and migration_profile.sql already applied if profile used.
-- Run on a COPY of production database first. DDL is not transactional in MySQL.
USE `sales_ai_db`;
CREATE TABLE `stores` (
 `store_id` INT AUTO_INCREMENT PRIMARY KEY,
 `store_name` VARCHAR(150) NOT NULL,
 `status` ENUM('active','suspended') NOT NULL DEFAULT 'active',
 `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT INTO stores(store_id,store_name,status) VALUES(1,'Cửa hàng ban đầu','active');
ALTER TABLE users MODIFY role ENUM('super_admin','store_admin','manager','employee','admin') NOT NULL DEFAULT 'employee';
UPDATE users SET role='store_admin' WHERE role='admin';
ALTER TABLE `users` ADD COLUMN `store_id` INT NULL;
UPDATE `users` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `categories` ADD COLUMN `store_id` INT NULL;
UPDATE `categories` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `customers` ADD COLUMN `store_id` INT NULL;
UPDATE `customers` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `suppliers` ADD COLUMN `store_id` INT NULL;
UPDATE `suppliers` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `products` ADD COLUMN `store_id` INT NULL;
UPDATE `products` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `sales_orders` ADD COLUMN `store_id` INT NULL;
UPDATE `sales_orders` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `sales_order_details` ADD COLUMN `store_id` INT NULL;
UPDATE `sales_order_details` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `purchase_orders` ADD COLUMN `store_id` INT NULL;
UPDATE `purchase_orders` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `purchase_order_details` ADD COLUMN `store_id` INT NULL;
UPDATE `purchase_order_details` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `inventory_transactions` ADD COLUMN `store_id` INT NULL;
UPDATE `inventory_transactions` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `forecasts` ADD COLUMN `store_id` INT NULL;
UPDATE `forecasts` SET `store_id`=1 WHERE `store_id` IS NULL;
ALTER TABLE `users` ADD INDEX `idx_users_store` (`store_id`);
ALTER TABLE `categories` ADD INDEX `idx_categories_store` (`store_id`);
ALTER TABLE `customers` ADD INDEX `idx_customers_store` (`store_id`);
ALTER TABLE `suppliers` ADD INDEX `idx_suppliers_store` (`store_id`);
ALTER TABLE `products` ADD INDEX `idx_products_store` (`store_id`);
ALTER TABLE `sales_orders` ADD INDEX `idx_sales_orders_store` (`store_id`);
ALTER TABLE `sales_order_details` ADD INDEX `idx_sales_order_details_store` (`store_id`);
ALTER TABLE `purchase_orders` ADD INDEX `idx_purchase_orders_store` (`store_id`);
ALTER TABLE `purchase_order_details` ADD INDEX `idx_purchase_order_details_store` (`store_id`);
ALTER TABLE `inventory_transactions` ADD INDEX `idx_inventory_transactions_store` (`store_id`);
ALTER TABLE `forecasts` ADD INDEX `idx_forecasts_store` (`store_id`);
ALTER TABLE `users` ADD UNIQUE KEY `uq_users_store_id` (`store_id`,`user_id`);
ALTER TABLE `categories` ADD UNIQUE KEY `uq_categories_store_id` (`store_id`,`category_id`);
ALTER TABLE `customers` ADD UNIQUE KEY `uq_customers_store_id` (`store_id`,`customer_id`);
ALTER TABLE `suppliers` ADD UNIQUE KEY `uq_suppliers_store_id` (`store_id`,`supplier_id`);
ALTER TABLE `products` ADD UNIQUE KEY `uq_products_store_id` (`store_id`,`product_id`);
ALTER TABLE `sales_orders` ADD UNIQUE KEY `uq_sales_orders_store_id` (`store_id`,`order_id`);
ALTER TABLE `purchase_orders` ADD UNIQUE KEY `uq_purchase_orders_store_id` (`store_id`,`purchase_id`);
ALTER TABLE `products` ADD INDEX `idx_tenant_fk_0` (`store_id`,`category_id`), ADD CONSTRAINT `fk_tenant_0` FOREIGN KEY (`store_id`,`category_id`) REFERENCES `categories` (`store_id`,`category_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `products` ADD INDEX `idx_tenant_fk_1` (`store_id`,`supplier_id`), ADD CONSTRAINT `fk_tenant_1` FOREIGN KEY (`store_id`,`supplier_id`) REFERENCES `suppliers` (`store_id`,`supplier_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `sales_orders` ADD INDEX `idx_tenant_fk_2` (`store_id`,`customer_id`), ADD CONSTRAINT `fk_tenant_2` FOREIGN KEY (`store_id`,`customer_id`) REFERENCES `customers` (`store_id`,`customer_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `sales_orders` ADD INDEX `idx_tenant_fk_3` (`store_id`,`user_id`), ADD CONSTRAINT `fk_tenant_3` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`,`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `sales_order_details` ADD INDEX `idx_tenant_fk_4` (`store_id`,`order_id`), ADD CONSTRAINT `fk_tenant_4` FOREIGN KEY (`store_id`,`order_id`) REFERENCES `sales_orders` (`store_id`,`order_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `sales_order_details` ADD INDEX `idx_tenant_fk_5` (`store_id`,`product_id`), ADD CONSTRAINT `fk_tenant_5` FOREIGN KEY (`store_id`,`product_id`) REFERENCES `products` (`store_id`,`product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `purchase_orders` ADD INDEX `idx_tenant_fk_6` (`store_id`,`supplier_id`), ADD CONSTRAINT `fk_tenant_6` FOREIGN KEY (`store_id`,`supplier_id`) REFERENCES `suppliers` (`store_id`,`supplier_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `purchase_orders` ADD INDEX `idx_tenant_fk_7` (`store_id`,`user_id`), ADD CONSTRAINT `fk_tenant_7` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`,`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `purchase_order_details` ADD INDEX `idx_tenant_fk_8` (`store_id`,`purchase_id`), ADD CONSTRAINT `fk_tenant_8` FOREIGN KEY (`store_id`,`purchase_id`) REFERENCES `purchase_orders` (`store_id`,`purchase_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `purchase_order_details` ADD INDEX `idx_tenant_fk_9` (`store_id`,`product_id`), ADD CONSTRAINT `fk_tenant_9` FOREIGN KEY (`store_id`,`product_id`) REFERENCES `products` (`store_id`,`product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `inventory_transactions` ADD INDEX `idx_tenant_fk_10` (`store_id`,`product_id`), ADD CONSTRAINT `fk_tenant_10` FOREIGN KEY (`store_id`,`product_id`) REFERENCES `products` (`store_id`,`product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `inventory_transactions` ADD INDEX `idx_tenant_fk_11` (`store_id`,`user_id`), ADD CONSTRAINT `fk_tenant_11` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`,`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `forecasts` ADD INDEX `idx_tenant_fk_12` (`store_id`,`product_id`), ADD CONSTRAINT `fk_tenant_12` FOREIGN KEY (`store_id`,`product_id`) REFERENCES `products` (`store_id`,`product_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `categories` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_categories_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `customers` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_customers_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `suppliers` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_suppliers_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `products` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_products_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `sales_orders` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_sales_orders_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `sales_order_details` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_sales_order_details_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `purchase_orders` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_purchase_orders_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `purchase_order_details` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_purchase_order_details_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `inventory_transactions` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_inventory_transactions_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE `forecasts` MODIFY `store_id` INT NOT NULL, ADD CONSTRAINT `fk_forecasts_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
ALTER TABLE users ADD CONSTRAINT `fk_users_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`) ON DELETE RESTRICT;
-- User store_id stays nullable ONLY for super_admin; checked by server and (on MySQL 8.0.16+) CHECK.
ALTER TABLE users ADD CONSTRAINT `chk_user_tenant_role` CHECK ((role='super_admin' AND store_id IS NULL) OR (role IN ('store_admin','manager','employee') AND store_id IS NOT NULL));
-- Keep globally unique usernames, barcodes and order codes for backwards compatibility.
CREATE TABLE login_events (
 event_id BIGINT AUTO_INCREMENT PRIMARY KEY, store_id INT NULL, user_id INT NULL,
 username_attempt VARCHAR(50) NULL, event_type ENUM('login_success','login_failed','logout') NOT NULL,
 ip_address VARCHAR(45) NULL, user_agent VARCHAR(255) NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_login_store_time(store_id,occurred_at), INDEX idx_login_user_time(user_id,occurred_at),
 FOREIGN KEY(store_id) REFERENCES stores(store_id) ON DELETE RESTRICT,
 FOREIGN KEY(user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE audit_events (
 audit_id BIGINT AUTO_INCREMENT PRIMARY KEY, store_id INT NULL, actor_user_id INT NULL,
 action VARCHAR(80) NOT NULL, target_type VARCHAR(50) NULL, target_id INT NULL,
 details_json JSON NULL, occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_audit_store_time(store_id,occurred_at),
 FOREIGN KEY(store_id) REFERENCES stores(store_id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE backup_jobs (
 backup_id BIGINT AUTO_INCREMENT PRIMARY KEY, store_id INT NOT NULL, requested_by INT NOT NULL,
 scope_name VARCHAR(40) NOT NULL, status ENUM('pending','running','completed','failed') NOT NULL DEFAULT 'pending',
 artifact_path VARCHAR(500) NULL, sha256 CHAR(64) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(store_id) REFERENCES stores(store_id), FOREIGN KEY(requested_by) REFERENCES users(user_id),
 INDEX idx_backup_store_time(store_id,created_at)
) ENGINE=InnoDB;
CREATE TABLE restore_jobs (
 restore_id BIGINT AUTO_INCREMENT PRIMARY KEY, store_id INT NOT NULL, backup_id BIGINT NOT NULL, requested_by INT NOT NULL,
 scope_name VARCHAR(40) NOT NULL, status ENUM('draft','previewed','approved','running','completed','failed') NOT NULL DEFAULT 'draft',
 preview_json JSON NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(store_id) REFERENCES stores(store_id), FOREIGN KEY(backup_id) REFERENCES backup_jobs(backup_id),
 FOREIGN KEY(requested_by) REFERENCES users(user_id), INDEX idx_restore_store_time(store_id,created_at)
) ENGINE=InnoDB;
-- NOTE: backup/restore tables are tracking only; no restore execution endpoint is installed.
