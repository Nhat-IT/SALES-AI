-- SALES AI V6.1 – chuẩn hóa nhãn [DEMO] trên tên danh mục/sản phẩm/NCC và snapshot tên hàng.
-- BẮT BUỘC SAO LƯU database trước khi chạy; chạy trên bản sao thử nghiệm trước.
-- Chỉ sửa tên hiển thị. KHÔNG tạo dữ liệu mới, KHÔNG xóa lịch sử giao dịch,
-- KHÔNG chuyển doanh thu thử nghiệm thành doanh thu thực tế.
-- Có thể chạy lại: nếu đã bỏ nhãn thì câu lệnh UPDATE không ảnh hưởng bản ghi.
USE `sales_ai_db`;
SELECT 'categories' AS bang, COUNT(*) AS so_nhan FROM categories WHERE category_name LIKE '%[DEMO]%'
UNION ALL SELECT 'products',COUNT(*) FROM products WHERE product_name LIKE '%[DEMO]%'
UNION ALL SELECT 'suppliers',COUNT(*) FROM suppliers WHERE supplier_name LIKE '%[DEMO]%'
UNION ALL SELECT 'sales_order_details',COUNT(*) FROM sales_order_details WHERE product_name_snapshot LIKE '%[DEMO]%';
START TRANSACTION;
UPDATE categories SET category_name=TRIM(REPLACE(category_name,'[DEMO] ','')) WHERE category_name LIKE '%[DEMO] %';
UPDATE products SET product_name=TRIM(REPLACE(product_name,'[DEMO] ','')) WHERE product_name LIKE '%[DEMO] %';
UPDATE suppliers SET supplier_name=TRIM(REPLACE(supplier_name,'[DEMO] ','')) WHERE supplier_name LIKE '%[DEMO] %';
UPDATE sales_order_details SET product_name_snapshot=TRIM(REPLACE(product_name_snapshot,'[DEMO] ','')) WHERE product_name_snapshot LIKE '%[DEMO] %';
COMMIT;
SELECT 'categories' AS bang, COUNT(*) AS nhan_con_lai FROM categories WHERE category_name LIKE '%[DEMO]%'
UNION ALL SELECT 'products',COUNT(*) FROM products WHERE product_name LIKE '%[DEMO]%'
UNION ALL SELECT 'suppliers',COUNT(*) FROM suppliers WHERE supplier_name LIKE '%[DEMO]%'
UNION ALL SELECT 'sales_order_details',COUNT(*) FROM sales_order_details WHERE product_name_snapshot LIKE '%[DEMO]%';
