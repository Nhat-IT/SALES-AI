-- Chi doc; chon database trong phpMyAdmin truoc khi chay.
SELECT DATABASE() AS db_dang_chon;
SELECT COUNT(*) AS so_bang_hien_co FROM information_schema.tables
  WHERE table_schema=DATABASE() AND table_type='BASE TABLE';
SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.columns
  WHERE TABLE_SCHEMA=DATABASE()
    AND ((TABLE_NAME='sales_orders' AND COLUMN_NAME='checkout_token')
      OR (TABLE_NAME='sales_order_details' AND COLUMN_NAME='product_name_snapshot'));
SELECT TABLE_NAME FROM information_schema.tables
  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales_receipt_meta';
