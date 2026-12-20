-- SALES AI | Mốc 2 | DỰ THẢO ROLLBACK — KHÔNG TỰ CHẠY
-- ============================================================================
-- DATABASE MỤC TIÊU: sales_ai_db
-- MÔI TRƯỜNG: PRODUCTION (chỉ khi được phê duyệt rollback)
-- MỤC ĐÍCH: Kiểm tra điều kiện an toàn; DROP 8 cột CHỈ khi bỏ comment khối ALTER.
-- CẢNH BÁO: KHÔNG chạy file này trên database khác khi rollback production.
--            Kiểm thử clone dùng docs/phase2_multi_industry/test/03_rollback_test.sql
--            trên sales_ai_db_moc2_rb.
-- Ứng dụng PHP / cron / website KHÔNG được tự chạy file này.
-- ============================================================================
--
-- FILE NÀY KHÔNG TỰ BẢO VỆ DỮ LIỆU.
-- Comment SQL không chạy. DROP COLUMN không nằm trong transaction InnoDB.
-- Chạy cả file khi đã bỏ comment khối ALTER sẽ XÓA CỘT và MẤT DỮ LIỆU trong các cột đó.
-- SELECT DATABASE() chỉ nhận diện schema; KHÔNG tự chặn ALTER phía sau nếu nhầm database.
--
-- CẤM:
-- - Không rollback tự động (không cron, không PHP, không hook).
-- - Không chạy rollback trên database thật sales_ai_db trong quá trình kiểm thử.
-- - Kiểm thử DROP chỉ trên database bản sao riêng (không dùng bản đã verify migration làm bản duy nhất).
--
-- CHỈ rollback khi ĐỒNG THỜI:
-- (1) Đã mysqldump backup đầy đủ và xác minh restore được.
-- (2) Đã chạy 01_migration_draft.sql trước đó.
-- (3) CHƯA triển khai ghi recipe/variant (mốc 3–5 chưa ghi dữ liệu nghiệp vụ cần giữ).
-- (4) Ba câu SELECT điều kiện an toàn bên dưới đều trả về 0.
--
-- Nếu BẤT KỲ unsafe_count > 0: DỪNG. Không DROP. Xuất JSON/cột mới ra file rồi mới xem xét.
-- Nếu chưa xác minh backup: KHÔNG DROP.
-- Nếu đã có dữ liệu nghiệp vụ cần giữ: KHÔNG DROP.
--
-- Thứ tự bắt buộc:
--   Bước A — backup.
--   Bước B — chạy 3 SELECT (khối đang mở, sẽ chạy nếu execute file).
--   Bước C — đọc kết quả bằng mắt. Chỉ khi cả ba = 0 mới bỏ comment khối ALTER.
--   Bước D — chạy khối ALTER đã bỏ comment trên ĐÚNG database được duyệt.
--
-- Người thực thi PHẢI đọc kết quả SELECT DATABASE() trước khi tin các SELECT sau.

USE `sales_ai_db`;

SELECT DATABASE() AS current_db, VERSION() AS mariadb_version;
-- BẮT BUỘC: current_db phải là sales_ai_db. Nếu khác → DỪNG.

-- ===== BƯỚC B: ĐIỀU KIỆN AN TOÀN (chạy thật; phải = 0) =====
SELECT 'products_new_col_data' AS check_name, COUNT(*) AS unsafe_count
FROM products
WHERE recipe_data IS NOT NULL
   OR item_type IS NULL
   OR recipe_enabled IS NULL
   OR item_type <> 'goods'
   OR recipe_enabled <> 0;

SELECT 'sales_details_new_col_data' AS check_name, COUNT(*) AS unsafe_count
FROM sales_order_details
WHERE variant_data IS NOT NULL OR recipe_snapshot IS NOT NULL;

SELECT 'purchase_details_new_col_data' AS check_name, COUNT(*) AS unsafe_count
FROM purchase_order_details
WHERE purchase_unit IS NOT NULL OR conversion_factor IS NOT NULL OR base_quantity IS NOT NULL;

-- ===== BƯỚC D: DROP — mặc định TẮT. Bỏ comment sau khi Bước B = 0 =====
-- ALTER TABLE `products`
--   DROP COLUMN IF EXISTS `recipe_data`,
--   DROP COLUMN IF EXISTS `recipe_enabled`,
--   DROP COLUMN IF EXISTS `item_type`;
--
-- ALTER TABLE `sales_order_details`
--   DROP COLUMN IF EXISTS `recipe_snapshot`,
--   DROP COLUMN IF EXISTS `variant_data`;
--
-- ALTER TABLE `purchase_order_details`
--   DROP COLUMN IF EXISTS `base_quantity`,
--   DROP COLUMN IF EXISTS `conversion_factor`,
--   DROP COLUMN IF EXISTS `purchase_unit`;

-- Không đụng inventory_transactions, forecasts, stores, index/FK hiện có.
-- DROP COLUMN IF EXISTS: MariaDB >= 10.3; đã thử trên 10.11.16 bản sao (xem báo cáo rà soát).
