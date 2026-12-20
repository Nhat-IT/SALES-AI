# BÁO CÁO MIGRATION PRODUCTION MỐC 2 – SALES AI

**Ngày thực hiện:** 2026-12-18 18:56 local  
**Database đích:** `sales_ai_db`  
**Phạm vi:** Migration 8 cột Mốc 2 trên database production sau khi đã khóa website và xác nhận không có người dùng/giao dịch ứng dụng đang chạy.

## 1. Kiểm tra trước migration

| Kiểm tra | Kết quả |
|---|---|
| Database thực tế | `sales_ai_db` |
| Phiên bản | `10.11.16-MariaDB` |
| Kết nối `SELECT DATABASE(), VERSION()` | Đúng |
| Giao dịch InnoDB đang hoạt động | `0` |
| 8 cột mục tiêu đã tồn tại trước migration | `0` |
| Website / giao dịch ứng dụng | Đã khóa theo xác nhận của người có thẩm quyền |

Đã đọc lại các báo cáo:

- `BAO_CAO_XAC_MINH_BACKUP_SAN_SANG_MIGRATION.md`
- `BAO_CAO_MOC_2_THIET_KE_DATABASE_DA_NGANH.md`
- `BAO_CAO_RASOAT_SQL_MOC_2.md`

Đã sử dụng đúng các file:

- `docs/phase2_multi_industry/01_migration_draft.sql`
- `docs/phase2_multi_industry/02_verify_migration.sql`

## 2. Backup mới trước migration

| Hạng mục | Giá trị |
|---|---|
| Đường dẫn | `C:\xampp\tmp\sales_ai_db_pre_migration_20261218_185600.sql` |
| Kích thước | `5,461,850 bytes` |
| Thời điểm tạo | `2026-12-18 18:56 local` |
| Định dạng | SQL dump đầy đủ cấu trúc và dữ liệu |
| `CREATE TABLE` | 22 |
| `INSERT INTO` | 23 |
| Header database | `sales_ai_db` |
| Header server | `10.11.16-MariaDB` |
| Lưu trữ | Ngoài thư mục public web |

Backup tạo thành công, không ghi đè backup cũ. Công cụ `mysqldump` có cảnh báo `column statistics not supported by the server`; đây là cảnh báo tương thích công cụ, không phải lỗi dump. File vẫn được tạo và kiểm tra có cấu trúc cùng dữ liệu.

Snapshot dữ liệu trước migration:

`C:\xampp\tmp\sales_ai_moc2_pre_20261218_185600.tsv`

## 3. Thực hiện migration

Đã chạy duy nhất:

`docs/phase2_multi_industry/01_migration_draft.sql`

Kết quả:

- Exit code: `0`
- Database trả về trong file: `sales_ai_db`
- Phiên bản trả về: `10.11.16-MariaDB`
- Không chạy `03_rollback_draft.sql`.
- Không chạy SQL kiểm thử clone trên production.
- Không có `DROP`, `CREATE TABLE`, `INSERT`, `UPDATE` hoặc `DELETE` trong quá trình migration.

Tám cột được thêm:

- `products.item_type`
- `products.recipe_enabled`
- `products.recipe_data`
- `sales_order_details.variant_data`
- `sales_order_details.recipe_snapshot`
- `purchase_order_details.purchase_unit`
- `purchase_order_details.conversion_factor`
- `purchase_order_details.base_quantity`

## 4. Xác minh sau migration

Đã chạy đúng:

`docs/phase2_multi_industry/02_verify_migration.sql`

Log verify:

`C:\xampp\tmp\sales_ai_moc2_verify_20261218_185600.txt`

Kết quả:

| Kiểm tra | Kết quả |
|---|---|
| Đủ cột mới | 8/8 |
| Định nghĩa kiểu, NULL, default | Khớp thiết kế; truy vấn định nghĩa lệch không có dòng |
| JSON CHECK | 3/3 (`recipe_data`, `variant_data`, `recipe_snapshot`) |
| Số bảng | 22 |
| `products` ngay sau migration | Chỉ `item_type='goods'`, `recipe_enabled=0`; không NULL/khác mặc định |
| JSON dữ liệu đơn cũ | 0 dòng có dữ liệu |
| Quy đổi phiếu nhập cũ | 0 dòng có dữ liệu |
| Tồn kho | 1,051 product; tổng 370,770; min 2; max 779 |

## 5. So sánh dữ liệu trước/sau

Snapshot sau migration:

`C:\xampp\tmp\sales_ai_moc2_post_20261218_185600.tsv`

So sánh toàn bộ snapshot trước/sau không có khác biệt (`diff` rỗng).

| Bảng / chỉ số | Trước | Sau | Kết quả |
|---|---:|---:|---|
| products | 1,051 | 1,051 | PASS |
| sales_orders | 5,131 | 5,131 | PASS |
| sales_order_details | 15,400 | 15,400 | PASS |
| purchase_orders | 603 | 603 | PASS |
| purchase_order_details | 2,403 | 2,403 | PASS |
| inventory_transactions | 15,786 | 15,786 | PASS |
| forecasts | 15,760 | 15,760 | PASS |

### 5.1. Inventory transactions

| Loại | COUNT trước | SUM(quantity) trước | COUNT sau | SUM(quantity) sau | Kết quả |
|---|---:|---:|---:|---:|---|
| import | 2,147 | 165,058 | 2,147 | 165,058 | PASS |
| export | 12,589 | 25,082 | 12,589 | 25,082 | PASS |
| adjustment | 1,050 | 231,000 | 1,050 | 231,000 | PASS |

### 5.2. Forecasts

| `model_name` | Trước | Sau | Kết quả |
|---|---:|---:|---|
| DEMO Moving Average | 4,200 | 4,200 | PASS |
| MovingAverage7 | 10,961 | 10,961 | PASS |
| RandomForestRegressor | 30 | 30 | PASS |
| WeeklySeasonal7 | 569 | 569 | PASS |
| **Tổng** | **15,760** | **15,760** | **PASS** |

Bản ghi `DEMO Moving Average` vẫn còn đầy đủ.

## 6. Kiểm tra website

Đã truy cập:

`http://localhost/sales_ai/`

Kết quả kiểm tra không ghi dữ liệu:

- HTTP `200`.
- Trang đăng nhập hiển thị đúng tiêu đề và biểu mẫu đăng nhập.
- Console errors/warnings: `0`.
- Requests failed: `0`.

Các trang nội bộ sau đăng nhập chưa được kiểm tra trong đợt này vì không có tài khoản kiểm thử được cung cấp:

- Dashboard
- Sản phẩm
- Bán hàng
- Nhập hàng
- Kho hàng
- Báo cáo
- Dự báo AI

Không tạo đơn hàng, không nhập hàng, không điều chỉnh tồn kho, không huấn luyện AI và không thay đổi dữ liệu nghiệp vụ trong kiểm tra website.

## 7. Lỗi và hạng mục chưa kiểm thử

- Lệnh migration đầu tiên không chạy do lỗi cú pháp shell khi dựng tham số kết nối; không có SQL nào được gửi đến MariaDB trong lần đó.
- Lần chạy thứ hai thành công, exit code `0`.
- `mysqldump` ghi cảnh báo `column statistics not supported by the server`; backup vẫn được tạo và xác minh có 22 `CREATE TABLE` cùng dữ liệu `INSERT`.
- Chưa kiểm tra các trang nội bộ sau đăng nhập do thiếu tài khoản kiểm thử.
- Không đo thời gian lock ALTER hoặc replication production.
- Không chạy rollback.

## 8. Kết luận

**PASS có giới hạn phạm vi website.** Migration Mốc 2 đã hoàn tất thành công trên đúng database production `sales_ai_db`. Đủ 8 cột, đúng định nghĩa, đủ 3 JSON CHECK; số bảng, số dòng nghiệp vụ, tồn kho từng `product_id`, giao dịch kho và forecasts khớp hoàn toàn trước/sau. Không có bản ghi `DEMO Moving Average` bị mất và không phát sinh bảng mới.

Việc kiểm tra các trang nội bộ sau đăng nhập chưa thực hiện do thiếu tài khoản kiểm thử; hạng mục này không được coi là đã PASS trong báo cáo.

Không triển khai Mốc 3 và không thực hiện rollback.
