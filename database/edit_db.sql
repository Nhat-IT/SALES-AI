-- SALES AI – cập nhật dữ liệu đã rà soát (không sửa sales_ai_db.sql gốc).
-- Có thể chạy lại: các UPDATE có WHERE cụ thể; không DROP/TRUNCATE; không đụng bảng users.
-- Sao lưu database trước khi chạy trên môi trường nghiệm thu.

USE `sales_ai_db`;

-- ============================================================
-- 1. Gỡ nhãn dữ liệu mẫu trên ghi chú (giữ mã phiếu / mã đơn)
-- ============================================================
SELECT 'products_desc_before' AS k, COUNT(*) AS n FROM products
 WHERE description = 'Sản phẩm dữ liệu mẫu dùng để thử báo cáo và dự báo.';
SELECT 'po_note_before' AS k, COUNT(*) AS n FROM purchase_orders WHERE note LIKE '[DỮ LIỆU MẪU]%';
SELECT 'so_note_prefix_before' AS k, COUNT(*) AS n FROM sales_orders WHERE note LIKE '[DỮ LIỆU MẪU]%';
SELECT 'so_note_ai_before' AS k, COUNT(*) AS n FROM sales_orders WHERE note = 'Du lieu kiem thu du bao AI';
SELECT 'inv_note_before' AS k, COUNT(*) AS n FROM inventory_transactions WHERE note LIKE '[DỮ LIỆU MẪU]%';

START TRANSACTION;

UPDATE products
   SET description = NULL
 WHERE description = 'Sản phẩm dữ liệu mẫu dùng để thử báo cáo và dự báo.';

UPDATE purchase_orders
   SET note = TRIM(SUBSTRING(note, CHAR_LENGTH('[DỮ LIỆU MẪU] ') + 1))
 WHERE note LIKE '[DỮ LIỆU MẪU] %';

UPDATE sales_orders
   SET note = TRIM(SUBSTRING(note, CHAR_LENGTH('[DỮ LIỆU MẪU] ') + 1))
 WHERE note LIKE '[DỮ LIỆU MẪU] %';

UPDATE sales_orders
   SET note = NULL
 WHERE note = 'Du lieu kiem thu du bao AI';

UPDATE inventory_transactions
   SET note = TRIM(SUBSTRING(note, CHAR_LENGTH('[DỮ LIỆU MẪU] ') + 1))
 WHERE note LIKE '[DỮ LIỆU MẪU] %';

-- ============================================================
-- 2. Sửa category_id theo tên sản phẩm (cửa hàng có đủ 10 nhóm)
--    Không tạo danh mục mới. Chỉ JOIN khi cửa hàng có đúng tên nhóm.
-- ============================================================

-- Đồ uống
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Đồ uống'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Nước suối%'
    OR p.product_name LIKE 'Nước cam%'
    OR p.product_name LIKE 'Cà phê lon%'
    OR p.product_name LIKE 'Trà xanh chai%'
  );

-- Bánh kẹo
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Bánh kẹo'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Kẹo trái cây%'
    OR p.product_name LIKE 'Socola thanh%'
    OR p.product_name LIKE 'Bánh gạo%'
    OR p.product_name LIKE 'Bánh Gạo%'
    OR p.product_name LIKE 'Bánh quy%'
    OR p.product_name LIKE 'Bánh Quy%'
    OR p.product_name LIKE 'Bánh kem%'
  );

-- Mì & thực phẩm ăn liền
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Mì & thực phẩm ăn liền'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Mì gói%'
    OR p.product_name LIKE 'Phở ăn liền%'
    OR p.product_name LIKE 'Phở ViFon%'
    OR p.product_name LIKE 'Bún ăn liền%'
    OR p.product_name LIKE 'Cháo ly%'
  );

-- Gia vị
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Gia vị'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Dầu ăn%'
    OR p.product_name LIKE 'Nước mắm%'
    OR p.product_name LIKE 'Muối i-ốt%'
    OR p.product_name LIKE 'Đường trắng%'
  );

-- Sữa & dinh dưỡng
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Sữa & dinh dưỡng'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Sữa chua uống%'
    OR p.product_name LIKE 'Sữa đặc%'
    OR p.product_name LIKE 'Sữa hạt%'
    OR p.product_name LIKE 'Sữa tươi%'
    OR p.product_name LIKE 'Yến mạch%'
  );

-- Gia dụng
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Gia dụng'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Bột giặt%'
    OR p.product_name LIKE 'Nước rửa chén%'
    OR p.product_name LIKE 'Chổi vệ sinh%'
    OR p.product_name LIKE 'Khăn giấy%'
  );

-- Chăm sóc cá nhân
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Chăm sóc cá nhân'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Kem đánh răng%'
    OR p.product_name LIKE 'Dầu gội%'
    OR p.product_name LIKE 'Sữa tắm%'
    OR p.product_name LIKE 'Xà phòng%'
  );

-- Văn phòng phẩm
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Văn phòng phẩm'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Bìa hồ sơ%'
    OR p.product_name LIKE 'Bút bi%'
    OR p.product_name LIKE 'Giấy A4%'
    OR p.product_name LIKE 'Vở kẻ ngang%'
  );

-- Thực phẩm khô
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Thực phẩm khô'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Đậu xanh%'
    OR p.product_name LIKE 'Gạo thơm%'
    OR p.product_name LIKE 'Hạt điều%'
  );

-- Đồ đông lạnh
UPDATE products p
JOIN categories dest ON dest.store_id = p.store_id AND dest.category_name = 'Đồ đông lạnh'
SET p.category_id = dest.category_id
WHERE p.category_id <> dest.category_id
  AND (
    p.product_name LIKE 'Chả cá viên%'
    OR p.product_name LIKE 'Há cảo%'
    OR p.product_name LIKE 'Khoai tây chiên đông lạnh%'
    OR p.product_name LIKE 'Xúc xích đông lạnh%'
  );

COMMIT;

SELECT 'products_desc_after' AS k, COUNT(*) AS n FROM products
 WHERE description = 'Sản phẩm dữ liệu mẫu dùng để thử báo cáo và dự báo.';
SELECT 'po_note_after' AS k, COUNT(*) AS n FROM purchase_orders WHERE note LIKE '[DỮ LIỆU MẪU]%';
SELECT 'so_note_prefix_after' AS k, COUNT(*) AS n FROM sales_orders WHERE note LIKE '[DỮ LIỆU MẪU]%';
SELECT 'so_note_ai_after' AS k, COUNT(*) AS n FROM sales_orders WHERE note = 'Du lieu kiem thu du bao AI';
SELECT 'inv_note_after' AS k, COUNT(*) AS n FROM inventory_transactions WHERE note LIKE '[DỮ LIỆU MẪU]%';
SELECT 'users_untouched' AS k, COUNT(*) AS n FROM users;

SELECT TRIM(SUBSTRING_INDEX(p.product_name,' - Mã',1)) AS base_name, c.category_name, COUNT(*) n
FROM products p
JOIN categories c ON c.category_id = p.category_id AND c.store_id = p.store_id
WHERE p.store_id BETWEEN 3 AND 7
GROUP BY base_name, c.category_name
ORDER BY base_name;
