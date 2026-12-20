-- SALES AI | CSDL rong theo schema dump chuan | Khong co du lieu mau.
USE `sales_ai_db`;

-- Bang `stores`
CREATE TABLE `stores` (
  `store_id` int(11) NOT NULL,
  `store_name` varchar(150) NOT NULL,
  `status` enum('active','suspended','closed') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `contact_phone` varchar(20) DEFAULT NULL,
  `contact_email` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `business_type` varchar(30) NOT NULL DEFAULT 'other'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bang `login_events`
CREATE TABLE `login_events` (
  `event_id` bigint(20) NOT NULL,
  `store_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `username_attempt` varchar(50) DEFAULT NULL,
  `event_type` enum('login_success','login_failed','logout') NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `occurred_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bang `audit_events`
CREATE TABLE `audit_events` (
  `audit_id` bigint(20) NOT NULL,
  `store_id` int(11) DEFAULT NULL,
  `actor_user_id` int(11) DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `target_type` varchar(50) DEFAULT NULL,
  `target_id` int(11) DEFAULT NULL,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details_json`)),
  `occurred_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bang `backup_jobs`
CREATE TABLE `backup_jobs` (
  `backup_id` bigint(20) NOT NULL,
  `store_id` int(11) NOT NULL,
  `requested_by` int(11) NOT NULL,
  `scope_name` varchar(40) NOT NULL,
  `status` enum('pending','running','completed','failed') NOT NULL DEFAULT 'pending',
  `artifact_path` varchar(500) DEFAULT NULL,
  `sha256` char(64) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bang `restore_jobs`
CREATE TABLE `restore_jobs` (
  `restore_id` bigint(20) NOT NULL,
  `store_id` int(11) NOT NULL,
  `backup_id` bigint(20) NOT NULL,
  `requested_by` int(11) NOT NULL,
  `scope_name` varchar(40) NOT NULL,
  `status` enum('draft','previewed','approved','running','completed','failed') NOT NULL DEFAULT 'draft',
  `preview_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`preview_json`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

