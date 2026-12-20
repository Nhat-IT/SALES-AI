-- TUY CHON, KHONG PHAI MIGRATION CAU TRUC. KHONG TU CHAY.
-- Chi sua TEN GAN NHAN cu do bo du lieu sinh ra su dung DEMO.
-- KHONG bien du lieu sinh ra thanh du lieu giao dich ngoai doi.
-- Chu cua hang/admin xem lai ten truoc khi chay; sao luu DB truoc.
-- Khong sua dia chi/email/ma so thue hay lich su hoa don.
SELECT store_id,store_name FROM stores WHERE store_name LIKE 'DEMO W8 2026 - %';
SELECT category_id,category_name FROM categories WHERE category_name LIKE '[DEMO] %' LIMIT 30;
SELECT product_id,product_name FROM products WHERE product_name LIKE '[DEMO] %' LIMIT 30;
SELECT supplier_id,supplier_name FROM suppliers WHERE supplier_name LIKE '[DEMO] %' LIMIT 30;

-- Neu ban dong y chuan hoa ten: bo comment 4 lenh sau va chay RIENG tren ban sao.
-- UPDATE stores SET store_name=SUBSTRING(store_name, LENGTH('DEMO W8 2026 - ')+1) WHERE store_name LIKE 'DEMO W8 2026 - %';
-- UPDATE categories SET category_name=SUBSTRING(category_name, LENGTH('[DEMO] ')+1) WHERE category_name LIKE '[DEMO] %';
-- UPDATE products SET product_name=SUBSTRING(product_name, LENGTH('[DEMO] ')+1) WHERE product_name LIKE '[DEMO] %';
-- UPDATE suppliers SET supplier_name=SUBSTRING(supplier_name, LENGTH('[DEMO] ')+1) WHERE supplier_name LIKE '[DEMO] %';
