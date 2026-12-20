-- SALES AI | CSDL rong theo schema dump chuan | Khong co du lieu mau.
USE `sales_ai_db`;

-- Bang `users`
CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `lock_pin_hash` varchar(255) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `avatar_path` varchar(255) DEFAULT NULL,
  `role` enum('super_admin','store_admin','manager','employee','admin') NOT NULL DEFAULT 'employee',
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `store_id` int(11) DEFAULT NULL,
  `ui_locale` varchar(8) NOT NULL DEFAULT 'vi'
) ;

-- Bang `categories`
CREATE TABLE `categories` (
  `category_id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `store_id` int(11) NOT NULL
);

-- Bang `customers`
CREATE TABLE `customers` (
  `customer_id` int(11) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `store_id` int(11) NOT NULL
);

-- Bang `suppliers`
CREATE TABLE `suppliers` (
  `supplier_id` int(11) NOT NULL,
  `supplier_name` varchar(150) NOT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `tax_code` varchar(30) DEFAULT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `store_id` int(11) NOT NULL
);

-- Bang `products`
CREATE TABLE `products` (
  `product_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `supplier_id` int(11) DEFAULT NULL,
  `product_name` varchar(150) NOT NULL,
  `barcode` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `cost_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `selling_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `stock_quantity` int(11) NOT NULL DEFAULT 0,
  `min_stock` int(11) NOT NULL DEFAULT 0,
  `unit` varchar(30) DEFAULT NULL,
  `item_type` varchar(20) NOT NULL DEFAULT 'goods',
  `recipe_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `recipe_data` longtext DEFAULT NULL CHECK (`recipe_data` is null or json_valid(`recipe_data`)),
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `store_id` int(11) NOT NULL
);

-- Bang `sales_orders`
CREATE TABLE `sales_orders` (
  `order_id` int(11) NOT NULL,
  `order_code` varchar(30) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `order_date` datetime NOT NULL DEFAULT current_timestamp(),
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `discount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `final_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(30) DEFAULT NULL,
  `payment_status` varchar(30) NOT NULL DEFAULT 'unpaid',
  `order_status` varchar(30) NOT NULL DEFAULT 'pending',
  `note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `store_id` int(11) NOT NULL,
  `checkout_token` char(36) DEFAULT NULL
);

-- Bang `sales_order_details`
CREATE TABLE `sales_order_details` (
  `detail_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_price` decimal(15,2) NOT NULL,
  `discount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(15,2) NOT NULL,
  `store_id` int(11) NOT NULL,
  `product_name_snapshot` varchar(150) DEFAULT NULL,
  `variant_data` longtext DEFAULT NULL CHECK (`variant_data` is null or json_valid(`variant_data`)),
  `recipe_snapshot` longtext DEFAULT NULL CHECK (`recipe_snapshot` is null or json_valid(`recipe_snapshot`))
);

-- Bang `purchase_orders`
CREATE TABLE `purchase_orders` (
  `purchase_id` int(11) NOT NULL,
  `purchase_code` varchar(30) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `purchase_date` datetime NOT NULL DEFAULT current_timestamp(),
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `purchase_status` varchar(30) NOT NULL DEFAULT 'pending',
  `note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `store_id` int(11) NOT NULL
);

-- Bang `purchase_order_details`
CREATE TABLE `purchase_order_details` (
  `detail_id` int(11) NOT NULL,
  `purchase_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `purchase_unit` varchar(30) DEFAULT NULL,
  `conversion_factor` decimal(18,6) DEFAULT NULL,
  `base_quantity` int(11) DEFAULT NULL,
  `unit_price` decimal(15,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  `store_id` int(11) NOT NULL
);

-- Bang `inventory_transactions`
CREATE TABLE `inventory_transactions` (
  `transaction_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `transaction_type` enum('import','export','adjustment') NOT NULL,
  `quantity` int(11) NOT NULL,
  `reference_type` varchar(30) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `transaction_date` datetime NOT NULL DEFAULT current_timestamp(),
  `note` text DEFAULT NULL,
  `store_id` int(11) NOT NULL
);

-- Bang `forecasts`
CREATE TABLE `forecasts` (
  `forecast_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `forecast_date` date NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `predicted_quantity` decimal(15,2) NOT NULL,
  `actual_quantity` int(11) DEFAULT NULL,
  `model_name` varchar(100) DEFAULT NULL,
  `evaluation_metric` decimal(10,4) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `store_id` int(11) NOT NULL
)
