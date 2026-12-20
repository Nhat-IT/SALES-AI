# Báo cáo Mốc 2 — Thiết kế database đa ngành

**Phạm vi:** Thiết kế + SQL dự thảo. **Không** ALTER, không sửa PHP, không ghi dữ liệu.  
**Thư mục:** [docs/phase2_multi_industry/](docs/phase2_multi_industry/)  
**Báo cáo Mốc 1:** không ghi đè.

---

## 1. Đã kiểm tra (chỉ đọc)

- `SELECT DATABASE()`, `VERSION()`, `INFORMATION_SCHEMA` cột/engine/collation.
- `SHOW CREATE TABLE` cho `products`, `sales_order_details`, `purchase_order_details`, `inventory_transactions`, `forecasts`.
- `CHECK_CONSTRAINTS` (JSON_VALID trên `audit_events`, `restore_jobs`; CHECK role trên `users`).
- Tên cột đề xuất: **chưa có** trên live.
- PHP không tự glob/chạy migration khi mở site.
- Đọc lại checkout, purchase, inventory, products, AI, permissions (không sửa).

## 2. Phiên bản và schema thực tế

| Mục | Giá trị |
|---|---|
| Database | `sales_ai_db` |
| Server | **10.11.16-MariaDB** |
| Engine | InnoDB |
| Collation bảng nghiệp vụ | utf8mb4_unicode_ci |
| JSON native | Alias LONGTEXT + `json_valid` (đã dùng trên audit/restore) |
| `ADD COLUMN IF NOT EXISTS` | Có (MariaDB ≥ 10.3) |
| Khác Mốc 1 | Không |

Cột số lượng vẫn **INT**. `unit`, `business_type`, `product_name_snapshot`, `reference_type` VARCHAR(30) như Mốc 1.

## 3. Cột đề xuất và lý do

- `products.item_type` VARCHAR(20) NOT NULL DEFAULT `'goods'`
- `products.recipe_enabled` TINYINT(1) NOT NULL DEFAULT 0
- `products.recipe_data` LONGTEXT NULL + CHECK JSON_VALID
- `sales_order_details.variant_data` LONGTEXT NULL + CHECK JSON_VALID
- `sales_order_details.recipe_snapshot` LONGTEXT NULL + CHECK JSON_VALID
- `purchase_order_details.purchase_unit` VARCHAR(30) NULL
- `purchase_order_details.conversion_factor` DECIMAL(18,6) **NULL** (ứng dụng: NULL = 1)
- `purchase_order_details.base_quantity` INT **NULL** (ứng dụng: NULL = `quantity`)

Không UPDATE sản phẩm/phiếu cũ. Không CHECK danh sách `item_type` trên DB.

## 4. Cột / bảng không thêm

- Không `base_unit` (`products.unit` đủ).
- Không cột trên `inventory_transactions` (`sale_recipe` vừa VARCHAR(30)).
- Không đụng ENUM `transaction_type`.
- Không đụng `forecasts`, `stores`.
- Không CREATE TABLE.

## 5. JSON công thức và snapshot

Chi tiết và mẫu: [docs/phase2_multi_industry/02_RECIPE_JSON_SCHEMA.md](docs/phase2_multi_industry/02_RECIPE_JSON_SCHEMA.md).

- `consume` tách giá vs kho; đường/đá mặc định không trừ kho.
- Thay thế: chỉ trừ `to`.
- Snapshot chứa `qty_per_unit` × `line_quantity` = `qty_total` INT.
- Không ghi mẫu vào database.

## 6. Quy đổi và trừ kho

- Tồn luôn đơn vị cơ sở, INT.
- Phiếu cũ: ba cột quy đổi NULL → cộng kho bằng `quantity` như hiện tại.
- Prepared + `recipe_enabled=1`: không trừ món bán; trừ NL `consume=true`; log `export` + `sale_recipe`.
- Goods / `recipe_enabled=0`: giữ [api/sales_checkout.php](api/sales_checkout.php).
- Một luồng kho; token + FOR UPDATE + `stock_quantity>=?`.
- POS gộp `product_id` phải tách theo variant ở **mốc 5**.

## 7. File SQL dự thảo (chưa chạy)

| File | Vai trò |
|---|---|
| [docs/phase2_multi_industry/01_migration_draft.sql](docs/phase2_multi_industry/01_migration_draft.sql) | ADD COLUMN IF NOT EXISTS |
| [docs/phase2_multi_industry/02_verify_migration.sql](docs/phase2_multi_industry/02_verify_migration.sql) | SELECT kiểm tra |
| [docs/phase2_multi_industry/03_rollback_draft.sql](docs/phase2_multi_industry/03_rollback_draft.sql) | DROP COLUMN nếu chưa có dữ liệu mới |

Không đặt trong `database/install_fresh` hay `legacy_upgrades`.

## 8. Tương thích mã nguồn

INSERT hiện tại không liệt kê cột mới → DEFAULT `goods`/0/NULL.  
AI (`ai_daily_series`, RandomForest) không đổi.  
Rủi ro chính khi **bật** pha chế: `$qtyById` gộp giỏ; `product_search` hiện mọi `status=1`. Xem [04_SOURCE_COMPATIBILITY.md](docs/phase2_multi_industry/04_SOURCE_COMPATIBILITY.md).

## 9. Chưa xác minh

- Nguồn đơn `cancelled`/`pending` và phiếu `purchase_status='completed'` (3 dòng).
- Thời gian lock ALTER trên máy production (chỉ đo được khi chạy trên bản sao).
- Client MySQL vs MariaDB khác nếu triển khai không phải XAMPP local 10.11.16.

## 10. Tuyệt đối chưa thực hiện

- Không ALTER/CREATE/DROP/INSERT/UPDATE/DELETE.
- Không sửa PHP/JS/Python.
- Không chạy checkout/kho/train AI.
- Không phân loại SP cũ.
- Không copy SQL vào thư mục migration cài đặt.

## 11. Đề xuất phạm vi Mốc 3 (chờ duyệt)

Sau khi **người có thẩm quyền** chạy migration trên bản sao rồi production:

- UI/API gán `item_type` thủ công (không auto theo tên).
- Ẩn `ingredient`/`packaging` khỏi POS.
- Đơn vị cơ sở + form quy đổi nhập (`conversion_factor` / `base_quantity`) khi complete phiếu.
- Chưa editor công thức đầy đủ (mốc 4), chưa đổi checkout (mốc 5), chưa quy đổi AI (mốc 6).

**Dừng Mốc 2. Không chuyển Mốc 3 cho đến khi được phê duyệt.**
