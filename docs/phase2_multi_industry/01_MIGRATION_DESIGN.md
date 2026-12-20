# Thiết kế database — Mốc 2

**Căn cứ live (chỉ đọc, 2026-12-18):** `SELECT DATABASE()` = `sales_ai_db`; `VERSION()` = `10.11.16-MariaDB`.  
Engine InnoDB, collation `utf8mb4_unicode_ci` trên `products`, `sales_order_details`, `purchase_order_details`, `inventory_transactions`, `forecasts`, `stores`.  
Khác biệt so với báo cáo Mốc 1: **không có**. Cột đề xuất **chưa tồn tại**.

MariaDB 10.11: kiểu `JSON` là alias `LONGTEXT` + `CHECK (json_valid(...))` (đã thấy trên `audit_events.details_json`, `restore_jobs.preview_json`).  
`ADD COLUMN IF NOT EXISTS` được hỗ trợ (MariaDB ≥ 10.3).  
`CHECK` trên bảng `users` đã dùng. **Không** thêm CHECK `item_type` ENUM-like (validation ở PHP mốc 3) để tránh kẹt giá trị khi mở rộng.

Không có cơ chế PHP tự chạy SQL khi mở website (đã rà `glob`/`migration` trong PHP). File dự thảo đặt tại `docs/phase2_multi_industry/`, **không** đặt vào `database/install_fresh/` hay `legacy_upgrades/`.

---

## Cột thêm

### products

| Cột | Định nghĩa | Lý do |
|---|---|---|
| `item_type` | `VARCHAR(20) NOT NULL DEFAULT 'goods'` | goods / ingredient / prepared / topping / packaging. Hàng cũ = goods. |
| `recipe_enabled` | `TINYINT(1) NOT NULL DEFAULT 0` | 0 = checkout trừ đúng SP (luồng hiện tại). |
| `recipe_data` | `LONGTEXT NULL` + `CHECK (col IS NULL OR JSON_VALID(col))` | Công thức hiện hành. NULL khi không dùng. |

Không thêm `base_unit`: `products.unit` VARCHAR(30) đã có.

Không CHECK danh sách `item_type` trên DB.

### sales_order_details

| Cột | Định nghĩa | Lý do |
|---|---|---|
| `variant_data` | LONGTEXT NULL + JSON_VALID | Size, đường, đá, topping, phụ thu. |
| `recipe_snapshot` | LONGTEXT NULL + JSON_VALID | BOM đã resolve lúc bán. |

Đơn cũ: cả hai NULL. `product_name_snapshot` giữ nguyên.

### purchase_order_details

| Cột | Định nghĩa | Lý do |
|---|---|---|
| `purchase_unit` | VARCHAR(30) NULL | Đơn vị trên hóa đơn NCC. |
| `conversion_factor` | DECIMAL(18,6) NULL | Hệ số → đơn vị cơ sở. **NULL = ứng dụng coi = 1.** Không UPDATE hàng cũ. |
| `base_quantity` | INT NULL | Số cộng kho. **NULL = dùng `quantity`.** |

Giữ `quantity` INT. Giới hạn factor: PHP `> 0` và `<= 1000000`; `base_quantity` trong `[1, 2147483647]`; `round(qty * factor)` phải khớp `base_quantity` khi ghi phiếu mới.

### Không thêm

| Bảng | Lý do |
|---|---|
| `inventory_transactions` | `reference_type` VARCHAR(30) chứa `sale`, `purchase`, và `sale_recipe` (11 ký tự). ENUM `transaction_type` không đổi. |
| `forecasts` | Vẫn dự báo số món bán ra. |
| `stores` | `business_type` đã có. |
| Bảng mới | Cấm mốc này. |

Giá trị `reference_type` đề xuất (chỉ convention PHP, không ALTER): `sale`, `sale_recipe`, `purchase`, `initial` (đã có trong dữ liệu).

---

## JSON CHECK vs không CHECK

Dùng `JSON_VALID` giống `audit_events` để chặn chuỗi không phải JSON. Draft công thức không hợp lệ không được ghi DB; validate schema chi tiết ở PHP (mốc 4).
