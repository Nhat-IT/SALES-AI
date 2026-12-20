-- Chi doc, khong sua du lieu.
SELECT DATABASE() AS db_dang_chon;
SELECT COUNT(*) AS so_bang_sau FROM information_schema.tables
  WHERE table_schema=DATABASE() AND table_type='BASE TABLE';
SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.columns
  WHERE TABLE_SCHEMA=DATABASE()
    AND ((TABLE_NAME='sales_orders' AND COLUMN_NAME='checkout_token')
      OR (TABLE_NAME='sales_order_details' AND COLUMN_NAME='product_name_snapshot'));
SELECT TABLE_NAME FROM information_schema.tables
  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales_receipt_meta';
SELECT COUNT(*) AS so_don_hien_co FROM sales_orders;
SELECT COUNT(*) AS so_chi_tiet_hien_co FROM sales_order_details;
