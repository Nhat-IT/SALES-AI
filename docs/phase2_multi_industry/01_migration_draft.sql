-- SALES AI | Mốc 2 | DỰ THẢO MIGRATION — KHÔNG TỰ CHẠY
-- ============================================================================
-- DATABASE MỤC TIÊU: sales_ai_db
-- MÔI TRƯỜNG: PRODUCTION (chỉ chạy khi đã được phê duyệt)
-- MỤC ĐÍCH: ADD 8 cột mới. Không CREATE/DROP TABLE, không MODIFY INT, không UPDATE.
-- CẢNH BÁO: KHÔNG chạy file này trên database khác (kể cả clone kiểm thử).
--            Kiểm thử dùng docs/phase2_multi_industry/test/01_migration_test.sql
--            trên sales_ai_db_moc2_mig.
-- Ứng dụng PHP / cron / website KHÔNG được tự chạy file này.
-- ============================================================================
-- DDL InnoDB không rollback bằng transaction. Backup mysqldump trước khi thực thi.
-- Cú pháp ADD COLUMN IF NOT EXISTS: MariaDB >= 10.3 (đã xác minh 10.11.16).
-- IF NOT EXISTS chỉ bỏ qua khi cột đã có; KHÔNG kiểm tra kiểu/default/CHECK/vị trí.
-- Nếu cột đã tồn tại sai định nghĩa: dừng, báo cáo, không coi IF NOT EXISTS là đã đúng.
--
-- Người thực thi PHẢI đọc kết quả SELECT DATABASE() bên dưới trước khi chạy ALTER.
-- Câu SELECT chỉ nhận diện database; KHÔNG tự chặn các lệnh phía sau nếu nhầm schema.

USE `sales_ai_db`;

SELECT DATABASE() AS current_db, VERSION() AS mariadb_version;
-- BẮT BUỘC: current_db phải là sales_ai_db. Nếu khác → DỪNG, không chạy ALTER.

-- products: mặc định goods / recipe tắt → bán lẻ cũ không đổi hành vi.
-- Vị trí: sau `unit` (ordinal 12 trên live 2026-12-18).
ALTER TABLE `products`
  ADD COLUMN IF NOT EXISTS `item_type` VARCHAR(20) NOT NULL DEFAULT 'goods' AFTER `unit`,
  ADD COLUMN IF NOT EXISTS `recipe_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `item_type`,
  ADD COLUMN IF NOT EXISTS `recipe_data` LONGTEXT NULL DEFAULT NULL
    CHECK (`recipe_data` IS NULL OR JSON_VALID(`recipe_data`)) AFTER `recipe_enabled`;

-- sales_order_details: đơn cũ NULL; báo cáo/AI không đọc các cột này.
-- Vị trí: sau `product_name_snapshot`.
ALTER TABLE `sales_order_details`
  ADD COLUMN IF NOT EXISTS `variant_data` LONGTEXT NULL DEFAULT NULL
    CHECK (`variant_data` IS NULL OR JSON_VALID(`variant_data`)) AFTER `product_name_snapshot`,
  ADD COLUMN IF NOT EXISTS `recipe_snapshot` LONGTEXT NULL DEFAULT NULL
    CHECK (`recipe_snapshot` IS NULL OR JSON_VALID(`recipe_snapshot`)) AFTER `variant_data`;

-- purchase_order_details: NULL = phiếu cũ; ứng dụng hiểu conversion_factor NULL như 1,
-- base_quantity NULL như quantity. KHÔNG UPDATE hàng cũ.
-- Vị trí: sau `quantity`.
ALTER TABLE `purchase_order_details`
  ADD COLUMN IF NOT EXISTS `purchase_unit` VARCHAR(30) NULL DEFAULT NULL AFTER `quantity`,
  ADD COLUMN IF NOT EXISTS `conversion_factor` DECIMAL(18,6) NULL DEFAULT NULL AFTER `purchase_unit`,
  ADD COLUMN IF NOT EXISTS `base_quantity` INT NULL DEFAULT NULL AFTER `conversion_factor`;

-- inventory_transactions, forecasts, stores: không ALTER.
-- reference_type VARCHAR(30) đủ chứa 'sale_recipe'.
