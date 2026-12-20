-- SALES AI | CSDL rong theo schema dump chuan | Khong co du lieu mau.
USE `sales_ai_db`;

-- Bang `profile_requests`
CREATE TABLE `profile_requests` (
  `request_id` bigint(20) NOT NULL,
  `store_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `base_fingerprint` char(64) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `decided_at` datetime DEFAULT NULL,
  `decided_by` int(11) DEFAULT NULL,
  `before_full_name` varchar(100) DEFAULT NULL,
  `before_email` varchar(100) DEFAULT NULL,
  `before_phone` varchar(15) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Bang `user_notifications`
CREATE TABLE `user_notifications` (
  `notification_id` bigint(20) UNSIGNED NOT NULL,
  `recipient_user_id` int(11) NOT NULL,
  `store_id` int(11) DEFAULT NULL,
  `event_key` varchar(80) NOT NULL,
  `message_vi` varchar(500) NOT NULL,
  `message_en` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `read_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Bang `store_closure_accounts`
CREATE TABLE `store_closure_accounts` (
  `store_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `previous_status` tinyint(4) NOT NULL,
  `closed_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Bang `store_name_requests`
CREATE TABLE `store_name_requests` (
  `request_id` bigint(20) UNSIGNED NOT NULL,
  `store_id` int(11) NOT NULL,
  `requested_by` int(11) NOT NULL,
  `old_name` varchar(150) NOT NULL,
  `proposed_name` varchar(150) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

