-- SALES AI | Mốc 2 | KIỂM TRA SAU MIGRATION — chỉ SELECT
-- ============================================================================
-- DATABASE MỤC TIÊU: sales_ai_db
-- MÔI TRƯỜNG: PRODUCTION (sau khi 01_migration_draft.sql đã được duyệt và chạy)
-- MỤC ĐÍCH: Xác minh 8 cột, CHECK JSON, INT tồn kho, dữ liệu cũ không đổi.
-- CẢNH BÁO: KHÔNG chạy file này trên database khác khi đang verify production.
--            Kiểm thử clone dùng docs/phase2_multi_industry/test/02_verify_migration_test.sql
--            trên sales_ai_db_moc2_mig.
-- Ứng dụng PHP / cron / website KHÔNG được tự chạy file này.
-- ============================================================================
-- Mọi truy vấn information_schema lọc table_schema = DATABASE() (= schema vừa USE).
-- Kết quả mong đợi ghi trong comment. Không ghi PASS nếu chưa chạy thật.
--
-- Người thực thi PHẢI đọc kết quả SELECT DATABASE() bên dưới trước khi tin các SELECT sau.
-- Câu SELECT chỉ nhận diện database; KHÔNG tự chặn các lệnh phía sau nếu nhầm schema.

USE `sales_ai_db`;

SELECT DATABASE() AS current_db, VERSION() AS mariadb_version;
-- BẮT BUỘC: current_db phải là sales_ai_db. Nếu khác → DỪNG.

-- 1) Đủ 8 cột và đúng định nghĩa (kiểu, nullable, default)
SELECT table_name, column_name, column_type, is_nullable, column_default, column_key, extra, ordinal_position
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND (
    (table_name = 'products' AND column_name IN ('item_type','recipe_enabled','recipe_data'))
    OR (table_name = 'sales_order_details' AND column_name IN ('variant_data','recipe_snapshot'))
    OR (table_name = 'purchase_order_details' AND column_name IN ('purchase_unit','conversion_factor','base_quantity'))
  )
ORDER BY table_name, ordinal_position;
-- Mong đợi đúng 8 hàng:
-- products.item_type            varchar(20)     NO   goods        sau unit
-- products.recipe_enabled       tinyint(1)      NO   0
-- products.recipe_data          longtext        YES  NULL
-- sales_order_details.variant_data     longtext YES  NULL
-- sales_order_details.recipe_snapshot  longtext YES  NULL
-- purchase_order_details.purchase_unit      varchar(30)    YES NULL
-- purchase_order_details.conversion_factor  decimal(18,6)  YES NULL
-- purchase_order_details.base_quantity      int(11)        YES NULL

SELECT COUNT(*) AS new_column_count
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND (
    (table_name = 'products' AND column_name IN ('item_type','recipe_enabled','recipe_data'))
    OR (table_name = 'sales_order_details' AND column_name IN ('variant_data','recipe_snapshot'))
    OR (table_name = 'purchase_order_details' AND column_name IN ('purchase_unit','conversion_factor','base_quantity'))
  );
-- Mong đợi: 8

-- Định nghĩa lệch (0 hàng = khớp thiết kế)
SELECT table_name, column_name, column_type, is_nullable, column_default
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND (
    (table_name = 'products' AND column_name = 'item_type'
      AND NOT (column_type = 'varchar(20)' AND is_nullable = 'NO'
               AND TRIM(BOTH '''' FROM column_default) = 'goods'))
    OR (table_name = 'products' AND column_name = 'recipe_enabled'
      AND NOT (column_type = 'tinyint(1)' AND is_nullable = 'NO' AND column_default = '0'))
    OR (table_name = 'products' AND column_name = 'recipe_data'
      AND NOT (column_type = 'longtext' AND is_nullable = 'YES' AND (column_default IS NULL OR column_default = 'NULL')))
    OR (table_name = 'sales_order_details' AND column_name = 'variant_data'
      AND NOT (column_type = 'longtext' AND is_nullable = 'YES' AND (column_default IS NULL OR column_default = 'NULL')))
    OR (table_name = 'sales_order_details' AND column_name = 'recipe_snapshot'
      AND NOT (column_type = 'longtext' AND is_nullable = 'YES' AND (column_default IS NULL OR column_default = 'NULL')))
    OR (table_name = 'purchase_order_details' AND column_name = 'purchase_unit'
      AND NOT (column_type = 'varchar(30)' AND is_nullable = 'YES' AND (column_default IS NULL OR column_default = 'NULL')))
    OR (table_name = 'purchase_order_details' AND column_name = 'conversion_factor'
      AND NOT (column_type = 'decimal(18,6)' AND is_nullable = 'YES' AND (column_default IS NULL OR column_default = 'NULL')))
    OR (table_name = 'purchase_order_details' AND column_name = 'base_quantity'
      AND NOT (column_type LIKE 'int%' AND is_nullable = 'YES' AND (column_default IS NULL OR column_default = 'NULL')))
  );
-- Mong đợi: 0 hàng.

-- 2) Kiểu INT số lượng / tồn kho không đổi
SELECT table_name, column_name, column_type, is_nullable, column_default
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND (
    (table_name = 'products' AND column_name IN ('stock_quantity','min_stock'))
    OR (table_name IN ('sales_order_details','purchase_order_details','inventory_transactions') AND column_name = 'quantity')
  )
ORDER BY table_name, column_name;
-- Mong đợi: int(11)

-- 3) item_type / recipe_enabled: không NULL, không ngoài mặc định ngay sau migration
SELECT item_type, recipe_enabled, COUNT(*) AS n
FROM products
GROUP BY item_type, recipe_enabled;
-- Mong đợi: chỉ ('goods', 0) với n = tổng products nếu chưa cấu hình thủ công.

SELECT COUNT(*) AS products_null_or_non_default
FROM products
WHERE item_type IS NULL
   OR recipe_enabled IS NULL
   OR item_type <> 'goods'
   OR recipe_enabled <> 0;
-- Mong đợi: 0 ngay sau migration, trước mốc 3.

-- 4) JSON đơn hàng cũ vẫn NULL
SELECT COUNT(*) AS details_with_json
FROM sales_order_details
WHERE variant_data IS NOT NULL OR recipe_snapshot IS NOT NULL;
-- Mong đợi: 0 trước mốc 5.

-- 5) Cột chuyển đổi đơn vị phiếu nhập cũ vẫn NULL
SELECT COUNT(*) AS purchase_lines_with_conversion
FROM purchase_order_details
WHERE purchase_unit IS NOT NULL OR conversion_factor IS NOT NULL OR base_quantity IS NOT NULL;
-- Mong đợi: 0 ngay sau migration.

-- 6) Số dòng nghiệp vụ (so với snapshot ngay trước ALTER trên cùng bản)
SELECT 'products' AS t, COUNT(*) AS n FROM products
UNION ALL SELECT 'sales_orders', COUNT(*) FROM sales_orders
UNION ALL SELECT 'sales_order_details', COUNT(*) FROM sales_order_details
UNION ALL SELECT 'purchase_orders', COUNT(*) FROM purchase_orders
UNION ALL SELECT 'purchase_order_details', COUNT(*) FROM purchase_order_details
UNION ALL SELECT 'inventory_transactions', COUNT(*) FROM inventory_transactions
UNION ALL SELECT 'forecasts', COUNT(*) FROM forecasts;
-- Mong đợi: không đổi so với backup ngay trước ALTER. Migration không INSERT/DELETE.

-- 7) Tồn kho từng product_id (không chỉ SUM/MIN/MAX)
SELECT product_id, stock_quantity
FROM products
ORDER BY product_id;
-- So khớp từng hàng với file/snapshot trước ALTER.

SELECT COUNT(*) AS product_rows,
       SUM(stock_quantity) AS sum_stock,
       MIN(stock_quantity) AS min_stock,
       MAX(stock_quantity) AS max_stock
FROM products;
-- SUM/MIN/MAX chỉ bổ trợ; điều kiện đạt là khớp từng product_id.

-- 8) Đủ 3 CHECK JSON_VALID — nhóm OR trong ngoặc, chỉ schema hiện tại
SELECT constraint_schema, table_name, constraint_name, check_clause
FROM information_schema.check_constraints
WHERE constraint_schema = DATABASE()
  AND (
    check_clause LIKE '%recipe_data%'
    OR check_clause LIKE '%variant_data%'
    OR check_clause LIKE '%recipe_snapshot%'
  )
ORDER BY table_name, constraint_name;
-- Mong đợi: đúng 3 constraint; mỗi cột JSON một CHECK (IS NULL OR json_valid(...)).

SELECT COUNT(*) AS json_check_count
FROM information_schema.check_constraints
WHERE constraint_schema = DATABASE()
  AND (
    check_clause LIKE '%recipe_data%'
    OR check_clause LIKE '%variant_data%'
    OR check_clause LIKE '%recipe_snapshot%'
  );
-- Mong đợi: 3

-- 9) Không phát sinh bảng mới
SELECT table_name
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
ORDER BY table_name;

SELECT COUNT(*) AS table_count
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE';
-- Mong đợi: 22 (như live mốc 2). Không bảng ngoài danh sách đã có.
