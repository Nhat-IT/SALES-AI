SALES AI - BO SQL DONG BO THEO DATABASE HIEN TAI

Nguon chuan: database/sales_ai_db.sql. Bo nay co 21 bang, khong co du lieu mau trong buoc 00-04.

A. Tao database rong
1. Chay 00_TAO_DATABASE.sql
2. Chay 01_NGHIEP_VU_11_BANG.sql
3. Chay 02_DA_CUA_HANG_VA_NHAT_KY.sql
4. Chay 03_HO_SO_BAO_MAT_THONG_BAO.sql
5. Chay 04_CAI_DAT_THANH_TOAN_HOA_DON.sql

B. Tao database co du lieu hien tai
1. Chay 00 den 04 theo thu tu tren
2. Chay 05_INSERT_DU_LIEU_HIEN_TAI.sql

Luu y:
- Khong chay cac migration cu trong database/legacy_upgrades.
- Khong chay tren database dang co du lieu.
- `user_notifications` thuoc dump chuan va da duoc tao trong buoc 03.
- `sales_receipt_meta` khong ton tai trong dump chuan hien tai nen khong duoc tao.
- KIEM_TRA_SO_BANG.sql dung de kiem tra 21 bang va so cot sau khi import 00-04.
