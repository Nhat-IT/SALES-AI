-- SALES AI | CSDL rong theo schema dump chuan | Khong co du lieu mau.
USE `sales_ai_db`;

-- Bang `store_payment_settings`
CREATE TABLE `store_payment_settings` (
  `store_id` int(11) NOT NULL,
  `bank_bin` char(6) NOT NULL,
  `account_number` varchar(30) NOT NULL,
  `account_holder` varchar(100) NOT NULL,
  `transfer_note` varchar(100) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Chi muc theo dump chuan
ALTER TABLE `audit_events`
ADD PRIMARY KEY (`audit_id`),
  ADD KEY `idx_audit_store_time` (`store_id`,`occurred_at`),
  ADD KEY `actor_user_id` (`actor_user_id`);
ALTER TABLE `backup_jobs`
ADD PRIMARY KEY (`backup_id`),
  ADD KEY `requested_by` (`requested_by`),
  ADD KEY `idx_backup_store_time` (`store_id`,`created_at`);
ALTER TABLE `categories`
ADD PRIMARY KEY (`category_id`),
  ADD UNIQUE KEY `uq_categories_store_id` (`store_id`,`category_id`),
  ADD KEY `idx_categories_status_name` (`status`,`category_name`),
  ADD KEY `idx_categories_store` (`store_id`);
ALTER TABLE `customers`
ADD PRIMARY KEY (`customer_id`),
  ADD UNIQUE KEY `uq_customers_store_id` (`store_id`,`customer_id`),
  ADD KEY `idx_customers_name` (`customer_name`),
  ADD KEY `idx_customers_phone` (`phone`),
  ADD KEY `idx_customers_store` (`store_id`);
ALTER TABLE `forecasts`
ADD PRIMARY KEY (`forecast_id`),
  ADD KEY `idx_forecasts_product_period` (`product_id`,`period_start`,`period_end`),
  ADD KEY `idx_forecasts_date` (`forecast_date`),
  ADD KEY `idx_forecasts_store` (`store_id`),
  ADD KEY `idx_tenant_fk_12` (`store_id`,`product_id`);
ALTER TABLE `inventory_transactions`
ADD PRIMARY KEY (`transaction_id`),
  ADD KEY `idx_inventory_product_date` (`product_id`,`transaction_date`),
  ADD KEY `idx_inventory_user` (`user_id`),
  ADD KEY `idx_inventory_reference` (`reference_type`,`reference_id`),
  ADD KEY `idx_inventory_transactions_store` (`store_id`),
  ADD KEY `idx_tenant_fk_10` (`store_id`,`product_id`),
  ADD KEY `idx_tenant_fk_11` (`store_id`,`user_id`);
ALTER TABLE `login_events`
ADD PRIMARY KEY (`event_id`),
  ADD KEY `idx_login_store_time` (`store_id`,`occurred_at`),
  ADD KEY `idx_login_user_time` (`user_id`,`occurred_at`);
ALTER TABLE `products`
ADD PRIMARY KEY (`product_id`),
  ADD UNIQUE KEY `uq_products_store_id` (`store_id`,`product_id`),
  ADD UNIQUE KEY `barcode` (`barcode`),
  ADD KEY `idx_products_category` (`category_id`),
  ADD KEY `idx_products_supplier` (`supplier_id`),
  ADD KEY `idx_products_status_name` (`status`,`product_name`),
  ADD KEY `idx_products_store` (`store_id`),
  ADD KEY `idx_tenant_fk_0` (`store_id`,`category_id`),
  ADD KEY `idx_tenant_fk_1` (`store_id`,`supplier_id`);
ALTER TABLE `profile_requests`
ADD PRIMARY KEY (`request_id`),
  ADD KEY `idx_profile_queue` (`store_id`,`status`,`request_id`),
  ADD KEY `idx_profile_user` (`store_id`,`user_id`,`request_id`),
  ADD KEY `fk_profile_request_reviewer` (`store_id`,`decided_by`);
ALTER TABLE `purchase_orders`
ADD PRIMARY KEY (`purchase_id`),
  ADD UNIQUE KEY `purchase_code` (`purchase_code`),
  ADD UNIQUE KEY `uq_purchase_orders_store_id` (`store_id`,`purchase_id`),
  ADD KEY `idx_purchases_supplier` (`supplier_id`),
  ADD KEY `idx_purchases_user` (`user_id`),
  ADD KEY `idx_purchases_date_status` (`purchase_date`,`purchase_status`),
  ADD KEY `idx_purchase_orders_store` (`store_id`),
  ADD KEY `idx_tenant_fk_6` (`store_id`,`supplier_id`),
  ADD KEY `idx_tenant_fk_7` (`store_id`,`user_id`);
ALTER TABLE `purchase_order_details`
ADD PRIMARY KEY (`detail_id`),
  ADD KEY `idx_purchase_details_purchase` (`purchase_id`),
  ADD KEY `idx_purchase_details_product` (`product_id`),
  ADD KEY `idx_purchase_order_details_store` (`store_id`),
  ADD KEY `idx_tenant_fk_8` (`store_id`,`purchase_id`),
  ADD KEY `idx_tenant_fk_9` (`store_id`,`product_id`);
ALTER TABLE `restore_jobs`
ADD PRIMARY KEY (`restore_id`),
  ADD KEY `backup_id` (`backup_id`),
  ADD KEY `requested_by` (`requested_by`),
  ADD KEY `idx_restore_store_time` (`store_id`,`created_at`);
ALTER TABLE `sales_orders`
ADD PRIMARY KEY (`order_id`),
  ADD UNIQUE KEY `order_code` (`order_code`),
  ADD UNIQUE KEY `uq_sales_orders_store_id` (`store_id`,`order_id`),
  ADD UNIQUE KEY `uq_sales_checkout_token` (`checkout_token`),
  ADD KEY `idx_sales_customer` (`customer_id`),
  ADD KEY `idx_sales_user` (`user_id`),
  ADD KEY `idx_sales_date_status` (`order_date`,`order_status`),
  ADD KEY `idx_sales_payment_status` (`payment_status`),
  ADD KEY `idx_sales_orders_store` (`store_id`),
  ADD KEY `idx_tenant_fk_2` (`store_id`,`customer_id`),
  ADD KEY `idx_tenant_fk_3` (`store_id`,`user_id`);
ALTER TABLE `sales_order_details`
ADD PRIMARY KEY (`detail_id`),
  ADD KEY `idx_sales_details_order` (`order_id`),
  ADD KEY `idx_sales_details_product` (`product_id`),
  ADD KEY `idx_sales_order_details_store` (`store_id`),
  ADD KEY `idx_tenant_fk_4` (`store_id`,`order_id`),
  ADD KEY `idx_tenant_fk_5` (`store_id`,`product_id`);
ALTER TABLE `stores`
ADD PRIMARY KEY (`store_id`);
ALTER TABLE `store_closure_accounts`
ADD PRIMARY KEY (`store_id`,`user_id`);
ALTER TABLE `store_name_requests`
ADD PRIMARY KEY (`request_id`),
  ADD KEY `idx_store_name_pending` (`status`,`created_at`),
  ADD KEY `idx_store_name_store` (`store_id`,`status`,`created_at`),
  ADD KEY `fk_store_name_request_author` (`requested_by`),
  ADD KEY `fk_store_name_request_reviewer` (`reviewed_by`);
ALTER TABLE `store_payment_settings`
ADD PRIMARY KEY (`store_id`);
ALTER TABLE `suppliers`
ADD PRIMARY KEY (`supplier_id`),
  ADD UNIQUE KEY `uq_suppliers_store_id` (`store_id`,`supplier_id`),
  ADD KEY `idx_suppliers_status_name` (`status`,`supplier_name`),
  ADD KEY `idx_suppliers_store` (`store_id`);
ALTER TABLE `users`
ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `uq_users_store_id` (`store_id`,`user_id`),
  ADD KEY `idx_users_role_status` (`role`,`status`),
  ADD KEY `idx_users_store` (`store_id`);
ALTER TABLE `user_notifications`
ADD PRIMARY KEY (`notification_id`),
  ADD KEY `idx_notify_recipient` (`recipient_user_id`,`read_at`,`notification_id`),
  ADD KEY `idx_notify_store` (`store_id`,`created_at`);
-- AUTO_INCREMENT theo dump chuan
ALTER TABLE `audit_events`
MODIFY `audit_id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1982;
ALTER TABLE `backup_jobs`
MODIFY `backup_id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;
ALTER TABLE `categories`
MODIFY `category_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=66;
ALTER TABLE `customers`
MODIFY `customer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1001;
ALTER TABLE `forecasts`
MODIFY `forecast_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=71904;
ALTER TABLE `inventory_transactions`
MODIFY `transaction_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15844;
ALTER TABLE `login_events`
MODIFY `event_id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=217;
ALTER TABLE `products`
MODIFY `product_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1159;
ALTER TABLE `profile_requests`
MODIFY `request_id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;
ALTER TABLE `purchase_orders`
MODIFY `purchase_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=605;
ALTER TABLE `purchase_order_details`
MODIFY `detail_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2406;
ALTER TABLE `restore_jobs`
MODIFY `restore_id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;
ALTER TABLE `sales_orders`
MODIFY `order_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5140;
ALTER TABLE `sales_order_details`
MODIFY `detail_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15892;
ALTER TABLE `stores`
MODIFY `store_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;
ALTER TABLE `store_name_requests`
MODIFY `request_id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;
ALTER TABLE `suppliers`
MODIFY `supplier_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;
ALTER TABLE `users`
MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `user_notifications`
MODIFY `notification_id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=82;
-- Khoa ngoai theo dump chuan
ALTER TABLE `audit_events`
ADD CONSTRAINT `audit_events_ibfk_1` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `audit_events_ibfk_2` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;
ALTER TABLE `backup_jobs`
ADD CONSTRAINT `backup_jobs_ibfk_1` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `backup_jobs_ibfk_2` FOREIGN KEY (`requested_by`) REFERENCES `users` (`user_id`);
ALTER TABLE `categories`
ADD CONSTRAINT `fk_categories_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`);
ALTER TABLE `customers`
ADD CONSTRAINT `fk_customers_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`);
ALTER TABLE `forecasts`
ADD CONSTRAINT `fk_forecasts_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_forecasts_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `fk_tenant_12` FOREIGN KEY (`store_id`,`product_id`) REFERENCES `products` (`store_id`, `product_id`);
ALTER TABLE `inventory_transactions`
ADD CONSTRAINT `fk_inventory_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_inventory_transactions_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `fk_inventory_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tenant_10` FOREIGN KEY (`store_id`,`product_id`) REFERENCES `products` (`store_id`, `product_id`),
  ADD CONSTRAINT `fk_tenant_11` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`, `user_id`);
ALTER TABLE `login_events`
ADD CONSTRAINT `login_events_ibfk_1` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `login_events_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;
ALTER TABLE `products`
ADD CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_products_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `fk_products_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tenant_0` FOREIGN KEY (`store_id`,`category_id`) REFERENCES `categories` (`store_id`, `category_id`),
  ADD CONSTRAINT `fk_tenant_1` FOREIGN KEY (`store_id`,`supplier_id`) REFERENCES `suppliers` (`store_id`, `supplier_id`);
ALTER TABLE `profile_requests`
ADD CONSTRAINT `fk_profile_request_reviewer` FOREIGN KEY (`store_id`,`decided_by`) REFERENCES `users` (`store_id`, `user_id`),
  ADD CONSTRAINT `fk_profile_request_user` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`, `user_id`);
ALTER TABLE `purchase_orders`
ADD CONSTRAINT `fk_purchase_orders_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `fk_purchases_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_purchases_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tenant_6` FOREIGN KEY (`store_id`,`supplier_id`) REFERENCES `suppliers` (`store_id`, `supplier_id`),
  ADD CONSTRAINT `fk_tenant_7` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`, `user_id`);
ALTER TABLE `purchase_order_details`
ADD CONSTRAINT `fk_purchase_details_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_purchase_details_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchase_orders` (`purchase_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_purchase_order_details_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `fk_tenant_8` FOREIGN KEY (`store_id`,`purchase_id`) REFERENCES `purchase_orders` (`store_id`, `purchase_id`),
  ADD CONSTRAINT `fk_tenant_9` FOREIGN KEY (`store_id`,`product_id`) REFERENCES `products` (`store_id`, `product_id`);
ALTER TABLE `restore_jobs`
ADD CONSTRAINT `restore_jobs_ibfk_1` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `restore_jobs_ibfk_2` FOREIGN KEY (`backup_id`) REFERENCES `backup_jobs` (`backup_id`),
  ADD CONSTRAINT `restore_jobs_ibfk_3` FOREIGN KEY (`requested_by`) REFERENCES `users` (`user_id`);
ALTER TABLE `sales_orders`
ADD CONSTRAINT `fk_sales_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sales_orders_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `fk_sales_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tenant_2` FOREIGN KEY (`store_id`,`customer_id`) REFERENCES `customers` (`store_id`, `customer_id`),
  ADD CONSTRAINT `fk_tenant_3` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`, `user_id`);
ALTER TABLE `sales_order_details`
ADD CONSTRAINT `fk_sales_details_order` FOREIGN KEY (`order_id`) REFERENCES `sales_orders` (`order_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sales_details_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sales_order_details_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `fk_tenant_4` FOREIGN KEY (`store_id`,`order_id`) REFERENCES `sales_orders` (`store_id`, `order_id`),
  ADD CONSTRAINT `fk_tenant_5` FOREIGN KEY (`store_id`,`product_id`) REFERENCES `products` (`store_id`, `product_id`);
ALTER TABLE `store_closure_accounts`
ADD CONSTRAINT `fk_closure_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`),
  ADD CONSTRAINT `fk_closure_user` FOREIGN KEY (`store_id`,`user_id`) REFERENCES `users` (`store_id`, `user_id`);
ALTER TABLE `store_name_requests`
ADD CONSTRAINT `fk_store_name_request_author` FOREIGN KEY (`requested_by`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `fk_store_name_request_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `fk_store_name_request_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`);
ALTER TABLE `store_payment_settings`
ADD CONSTRAINT `fk_store_payment_settings_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`);
ALTER TABLE `suppliers`
ADD CONSTRAINT `fk_suppliers_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`);
ALTER TABLE `users`
ADD CONSTRAINT `fk_users_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`);
ALTER TABLE `user_notifications`
ADD CONSTRAINT `fk_notify_recipient` FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `fk_notify_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`store_id`);


-- Snapshot hóa đơn (bắt buộc cho thanh toán)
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
