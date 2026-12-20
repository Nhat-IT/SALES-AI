-- Chạy để đối chiếu cấu trúc trên database hiện có. Chỉ SELECT/SHOW, không ghi dữ liệu.
USE `sales_ai_db`;
SHOW TABLES LIKE 'sales_receipt_meta';
SHOW COLUMNS FROM sales_orders LIKE 'checkout_token';
SHOW COLUMNS FROM sales_order_details LIKE 'product_name_snapshot';
SHOW COLUMNS FROM products LIKE 'store_id';
SHOW COLUMNS FROM inventory_transactions LIKE 'store_id';
SELECT COUNT(*) AS so_cua_hang FROM stores;
SELECT COUNT(*) AS so_san_pham FROM products;
SELECT COUNT(*) AS so_don_ban FROM sales_orders;
SELECT COUNT(*) AS so_phieu_nhap FROM purchase_orders;
