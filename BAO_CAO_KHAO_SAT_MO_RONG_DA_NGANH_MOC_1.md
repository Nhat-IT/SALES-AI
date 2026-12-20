# Báo cáo khảo sát mở rộng đa ngành — Mốc 1

**Dự án:** SALES AI — website quản lý bán hàng và dự báo nhu cầu.  
**Phạm vi:** Chỉ đọc mã nguồn và truy vấn chỉ đọc trên database thực tế. **Không sửa mã, không ALTER/INSERT/UPDATE/DELETE, không chạy checkout/kho.**  
**Database đã kết nối:** `sales_ai_db` (PDO mặc định trong [includes/database.php](includes/database.php), biến môi trường `SALES_DB_NAME` không ghi đè trong phiên khảo sát).  
**Thời điểm khảo sát:** 2026-12-18.

Chú thích mức tin cậy dùng xuyên suốt báo cáo:

| Ký hiệu | Ý nghĩa |
|---|---|
| **Đã xác minh** | Đọc schema live (`INFORMATION_SCHEMA` / `SHOW CREATE TABLE`) hoặc đếm dữ liệu SELECT |
| **Suy luận từ mã nguồn** | Luồng PHP/JS đã đọc, chưa thực thi nghiệp vụ ghi |
| **Đề xuất thiết kế** | Phương án mốc sau, chưa triển khai |
| **Chưa xác minh** | Không đủ bằng chứng từ mã hoặc DB |

---

## 1. Tổng quan kiến trúc hệ thống hiện tại

SALES AI là ứng dụng PHP (PDO, session, phân quyền theo cửa hàng) + MySQL/MariaDB + Python (RandomForest + baseline) cho dự báo.

**Luồng tổng quát (suy luận từ mã, đã đối chiếu schema):**

```
Giao diện PHP (products, sales, purchases, inventory, forecasts, …)
        │
        ├── API JSON (api/sales_checkout.php, api/purchase_action.php, …)
        │         └── sales_db() → sales_ai_db
        └── Python tools/train_ai_forecasts.py
                  (export JSON ← ai_export.php / import ← ai_import.php)
```

**Đặc điểm kiến trúc đã xác minh:**

- Một schema dùng chung, phân tách tenant bằng `store_id` trên hầu hết bảng nghiệp vụ.
- 22 bảng BASE TABLE trên `sales_ai_db`.
- Bán lẻ: sản phẩm có `stock_quantity` INT; bán 1 đơn vị thì trừ 1 đơn vị trên chính `products`.
- `stores.business_type` đã tồn tại (`coffee` = 2 cửa hàng, `other` = 6). **Không** điều khiển cách trừ kho; chỉ dùng cấu hình/UI danh mục mẫu ([store_settings.php](store_settings.php), [api/store_settings.php](api/store_settings.php) từ chối chủ cửa hàng đổi lĩnh vực).
- Không có bảng công thức, BOM, size, topping, nguyên liệu. Không có cột `item_type`, `recipe_data`, `variant_data`.

---

## 2. Danh sách file và module liên quan

### 2.1 Kết nối và tenant

| File | Vai trò |
|---|---|
| [includes/database.php](includes/database.php) | PDO; DB mặc định `sales_ai_db` |
| [includes/permissions.php](includes/permissions.php) | Session, `sales_store_id()`, `sales_audit()`, khóa cửa hàng |
| [includes/security.php](includes/security.php) | CSRF, session |
| [login.php](login.php) | Đăng nhập |

### 2.2 Sản phẩm, danh mục, nhà cung cấp, khách

| File | Vai trò |
|---|---|
| [products.php](products.php) | CRUD sản phẩm; INSERT có `stock_quantity`; UPDATE **không** ghi lại tồn |
| [categories.php](categories.php) | Danh mục theo `store_id` |
| [suppliers.php](suppliers.php) / [customers.php](customers.php) | NCC / khách |
| [includes/product_images.php](includes/product_images.php) | Ảnh sản phẩm |
| [api/product_search.php](api/product_search.php) | Tìm SP POS |

### 2.3 Bán hàng và thanh toán

| File | Vai trò |
|---|---|
| [sales.php](sales.php) | POS |
| [api/sales_checkout.php](api/sales_checkout.php) | **Điểm trừ kho bán hàng** |
| [api/transfer_confirm.php](api/transfer_confirm.php) | Xác nhận CK |
| [sales_history.php](sales_history.php) | Tra cứu hóa đơn (không hủy/hoàn) |
| [receipt.php](receipt.php) | In hóa đơn |
| [api/customer_search.php](api/customer_search.php), [api/customer_quick_create.php](api/customer_quick_create.php) | Khách POS |

### 2.4 Nhập hàng và kho

| File | Vai trò |
|---|---|
| [purchases.php](purchases.php) | UI phiếu nhập |
| [api/purchase_action.php](api/purchase_action.php) | create / complete / delete |
| [inventory.php](inventory.php) | Tồn + lịch sử |
| [api/inventory_movement.php](api/inventory_movement.php) | Điều chỉnh import/export/adjustment |

### 2.5 Dự báo AI và đề xuất nhập

| File | Vai trò |
|---|---|
| [includes/ai_forecast.php](includes/ai_forecast.php) | Chuỗi ngày + MA7 / WeeklySeasonal7 |
| [includes/ai_python.php](includes/ai_python.php) / [api/ai_run.php](api/ai_run.php) | Gọi Python |
| [tools/train_ai_forecasts.py](tools/train_ai_forecasts.py) | RandomForest vs baseline |
| [api/forecast.php](api/forecast.php), [api/forecast_all.php](api/forecast_all.php) | API dự báo |
| [forecasts.php](forecasts.php) | UI dự báo |
| [purchase_recommendations.php](purchase_recommendations.php) | Đề xuất nhập = dự báo SP − tồn − phiếu chờ |
| [api/ai_recommend.php](api/ai_recommend.php) | Gợi ý bán kèm (không phải BOM) |

### 2.6 Cửa hàng, loại hình, phân quyền

| File | Vai trò |
|---|---|
| [store_settings.php](store_settings.php) | `business_type` (chỉ hiển thị) |
| [api/store_settings.php](api/store_settings.php) | `action=business` → 403 |
| [root_stores.php](root_stores.php) | Super admin tạo cửa hàng |
| [users.php](users.php) | User theo store |
| [setup.php](setup.php) | Setup |

**Không có** file quản lý công thức / nguyên liệu / size / topping.

---

## 3. Cấu trúc database thực tế

**Đã xác minh:** `SELECT DATABASE()` → `sales_ai_db`. 22 bảng.

### 3.1 Thống kê dữ liệu (SELECT COUNT)

| Bảng | Số dòng |
|---|---|
| stores | 8 |
| products | 1051 |
| categories | 56 |
| sales_orders | 5131 |
| sales_order_details | 15400 |
| purchase_orders | 603 |
| inventory_transactions | 15786 |
| forecasts | 15760 |

`stores.business_type`: `coffee` = 2, `other` = 6.  
`sales_orders`: `completed/paid` = 4366; `cancelled/unpaid` = 385; `pending/unpaid` = 380.  
`purchase_orders`: `received` = 536; `pending` = 64; `completed` = 3.  
`inventory_transactions`: `export/sale` = 12589; `import/purchase` = 2147; `adjustment/initial` = 1050.

`products.unit` (mã hóa UTF-8 terminal lệch, giá trị điển hình): cái, chai, gói, hộp, lon, thanh, xấp — **không** thấy g, kg, ml.

`products.stock_quantity`: MIN 2, MAX 779, SUM 370770 — toàn bộ INT dương.

### 3.2 Cột then chốt (đã xác minh live)

**products:** `product_id` PK; `category_id`, `supplier_id`; `product_name`; `barcode` UNIQUE toàn cục; `description` TEXT; `image_path`; `cost_price`/`selling_price` DECIMAL(15,2); **`stock_quantity` INT NOT NULL**; **`min_stock` INT**; **`unit` VARCHAR(30)**; `status` TINYINT; `store_id` NOT NULL. Không có `item_type` / `recipe_*`.

**sales_orders:** `order_status` VARCHAR(30) mặc định `pending`; `payment_status` VARCHAR(30); `checkout_token` CHAR(36) UNIQUE; `store_id`.

**sales_order_details:** `quantity` **INT**; `unit_price` DECIMAL; `product_name_snapshot` VARCHAR(150); không JSON biến thể.

**purchase_order_details:** `quantity` **INT**; không đơn vị mua / hệ số quy đổi.

**inventory_transactions:** `transaction_type` ENUM(`import`,`export`,`adjustment`); `quantity` **INT**; `reference_type` VARCHAR(30); `reference_id` INT.

**forecasts:** `predicted_quantity` DECIMAL(15,2); `actual_quantity` INT NULL; `store_id`; `model_name`.

**stores:** `business_type` VARCHAR(30) NOT NULL DEFAULT `other`.

JSON đã có trên bảng khác: `audit_events.details_json` LONGTEXT; `restore_jobs.preview_json` LONGTEXT — chứng tỏ MariaDB/MySQL hiện tại chấp nhận lưu JSON dạng text.

### 3.3 Ảnh hưởng kiểu INT với gram/ml

**Đã xác minh:** mọi cột số lượng nghiệp vụ (`products.stock_quantity`, `min_stock`, `sales_order_details.quantity`, `purchase_order_details.quantity`, `inventory_transactions.quantity`) là **INT**.

- Bán lẻ hiện tại: 1 chai / 1 cái khớp INT.
- Pha chế: 20 g cà phê, 30 ml sữa **có thể** biểu diễn bằng INT **nếu đơn vị cơ sở là g hoặc ml** (không cần DECIMAL).
- Mua 5 kg (= 5000 g) cần **hệ số quy đổi lúc nhập**, không đổi kiểu tồn.
- Phân số dưới 1 đơn vị cơ sở (0,5 g) **không** lưu được nếu giữ INT.
- **Không đổi INT → DECIMAL trong mốc này** (đúng yêu cầu). Đổi kiểu sau này đụng PHP `(int)`, API quantity integer, POS `is_int`, đề xuất nhập `ceil`.

---

## 4. Phân tích luồng bán hàng và cập nhật kho hiện tại

### 4.1 Tạo sản phẩm

**File:** [products.php](products.php) POST `action=save`.

- INSERT: `stock_quantity`, `min_stock`, `unit` (chuỗi tự do).
- UPDATE: **không** cập nhật `stock_quantity` (dòng UPDATE ~35) — tồn chỉ đổi qua bán / nhập / điều chỉnh kho.
- Soft delete: `status=0`.

**Suy luận:** form vẫn gửi tồn khi sửa, nhưng server bỏ qua — tránh ghi đè kho ngoài luồng giao dịch.

### 4.2 Nhập hàng

**File:** [api/purchase_action.php](api/purchase_action.php)

1. `create`: phiếu `purchase_status='pending'`, chưa cộng kho.
2. `complete`: `FOR UPDATE`; chặn nếu đã `received`/`completed`; chặn nếu đã có `inventory_transactions` `reference_type='purchase'`; `stock_quantity = stock_quantity + qty`; log `import`; đổi status `received`.
3. `delete`: chỉ phiếu `pending`.

**Thời điểm cộng kho:** lúc complete, không lúc tạo phiếu.

### 4.3 Bán hàng / thanh toán / trừ kho

**File:** [api/sales_checkout.php](api/sales_checkout.php) — **suy luận từ mã, chưa chạy checkout.**

1. CSRF + `checkout_token` 32 hex.
2. Nếu token đã có đơn cùng `store_id` → trả đơn cũ (`duplicate: true`) — chống trừ hai lần do double-submit.
3. Transaction: khóa store, user, từng `products ... FOR UPDATE`.
4. Kiểm tra `(int)stock_quantity >= qty`.
5. INSERT `sales_orders` **ngay** `payment_status='paid'`, `order_status='completed'`.
6. Mỗi dòng: INSERT `sales_order_details`; `UPDATE products SET stock_quantity=stock_quantity-? ... AND stock_quantity>=?`; bắt buộc `rowCount()===1`; INSERT `inventory_transactions` type `export`, `reference_type='sale'`.
7. `sales_receipt_meta` + audit `sale.completed`.

**Thời điểm trừ kho:** cùng transaction với hoàn tất thanh toán. Không có trạng thái “đã bán chưa trừ kho”.

### 4.4 Hủy đơn / hoàn trả

- Trong PHP hiện tại, **chỉ** `sales_checkout.php` INSERT `sales_orders`.
- [sales_history.php](sales_history.php) chỉ xem/in.
- DB vẫn có 385 `cancelled` + 380 `pending` — **chưa xác minh nguồn** (khả năng cao seed/demo, không phải API hủy đang chạy).
- **Không có** luồng hoàn kho khi hủy/hoàn. Mở rộng pha chế không được giả định đã có refund.

### 4.5 Điều chỉnh kho thủ công

[api/inventory_movement.php](api/inventory_movement.php): `import`/`export`/`adjustment`; `export` dùng số dương rồi `delta = -qty`; cấm tồn âm.

### 4.6 Chống trừ kho hai lần (bán lẻ)

Đã thấy trong mã: unique `checkout_token`; `FOR UPDATE`; điều kiện `stock_quantity>=?`; `rowCount`; phiếu nhập kiểm tra inventory trùng `reference_id`.

### 4.7 `store_id`

Mọi SELECT/UPDATE nghiệp vụ khảo sát đều lọc `store_id` từ session. Super admin không có store. Cửa hàng `suspended` chỉ GET.

---

## 5. Phân tích khả năng hỗ trợ nhiều loại hình kinh doanh

| Nhu cầu | Hiện trạng | Kết luận |
|---|---|---|
| Nhiều cửa hàng | `store_id` đầy đủ | Đủ |
| Nhãn loại hình | `stores.business_type` | Đủ để **gợi ý UI**, không đủ nghiệp vụ kho |
| Bán lẻ 1-1 | Checkout trừ đúng SP | Đủ, phải giữ nguyên mặc định |
| Nguyên liệu / BOM | Không có | Thiếu — cần cột + logic |
| Size S/M/L, topping | Chi tiết đơn chỉ `product_id` + `quantity` INT | Thiếu JSON biến thể |
| Đơn vị g/ml vs kg | `unit` VARCHAR tự do, tồn INT | Quy đổi lúc nhập, không đổi kiểu ngay |
| Snapshot tên SP | `product_name_snapshot` | Có tiền lệ snapshot; chưa snapshot công thức |

Hai cửa hàng `coffee` **vẫn trừ kho như tạp hóa** nếu bán “Cà phê sữa” như một `products` có tồn riêng.

Nguyên tắc tương thích: sản phẩm cũ = `item_type=goods` (mặc định), `recipe_enabled=0` → checkout cũ không đổi.

---

## 6. Phương án quản lý nguyên liệu và công thức pha chế nâng cao

**Đề xuất thiết kế** — không tạo bảng mới.

### 6.1 Phân loại trên `products.item_type`

| Giá trị | Ý nghĩa | Bán POS? | Có tồn thật? |
|---|---|---|---|
| `goods` | Hàng bán trực tiếp (mặc định dữ liệu cũ) | Có | Có, trừ đúng SP |
| `ingredient` | Nguyên liệu | Không (hoặc hạn chế) | Có |
| `prepared` | Món pha chế | Có | Tồn “thành phẩm” = 0 hoặc không dùng; trừ nguyên liệu |
| `topping` | Topping | Có thể bán kèm | Có, trừ khi `consume=true` |
| `packaging` | Ly, nắp, ống hút | Không bán lẻ | Có, trừ theo công thức nếu `consume=true` |

Không tự phân loại sản phẩm cũ theo tên.

### 6.2 Công thức JSON trên `products.recipe_data`

`recipe_enabled` TINYINT: 0 = luồng cũ.

Ví dụ (đề xuất, chưa lưu DB):

```json
{
  "version": 1,
  "base_size": "M",
  "sizes": {
    "S": {"price_delta": -5000, "ingredients": [{"product_id": 101, "qty": 15, "unit": "g", "consume": true}]},
    "M": {"price_delta": 0, "ingredients": [{"product_id": 101, "qty": 20, "unit": "g", "consume": true}, {"product_id": 102, "qty": 30, "unit": "ml", "consume": true}]},
    "L": {"price_delta": 8000, "ingredients": [{"product_id": 101, "qty": 25, "unit": "g", "consume": true}]}
  },
  "options": {
    "sugar": {"affects_stock": false, "choices": ["0%","50%","100%"]},
    "ice": {"affects_stock": false, "choices": ["ít","vừa","nhiều"]}
  },
  "toppings": [
    {"product_id": 201, "qty": 30, "unit": "g", "price": 5000, "consume": true}
  ],
  "packaging": [
    {"product_id": 301, "qty": 1, "consume": true}
  ],
  "substitutions": [
    {"from": 102, "to": 103, "factor": 1, "price_delta": 3000}
  ]
}
```

**Bắt buộc:** `consume` / `affects_stock` tách tùy chọn giá (đường/đá) khỏi trừ kho.

### 6.3 Bán 1 ly — trừ nguyên liệu (đề xuất)

Trong **cùng** transaction checkout hiện có:

1. Nếu `recipe_enabled=0` hoặc `item_type=goods`: giữ nguyên (trừ SP bán).
2. Nếu `prepared` + recipe: **không** trừ tồn món bán (hoặc trừ 0); với mỗi dòng `consume=true` (size + topping + packaging + thay thế): trừ `products` nguyên liệu; ghi `inventory_transactions` `export`, `reference_type` ví dụ `sale_recipe`, `reference_id=order_id`.
3. `sales_order_details.quantity` = số ly (vẫn INT, AI/báo cáo không gãy).
4. `variant_data` = size, đường, đá, topping, giá.
5. `recipe_snapshot` = bản chụp BOM đã resolve tại lúc bán.

Một chỗ trừ kho: chỉ [api/sales_checkout.php](api/sales_checkout.php) (+ complete nhập + inventory_movement). Không trừ thêm ở UI.

### 6.4 Size, đường, đá, topping, thay thế

| Tùy chọn | Giá | Kho |
|---|---|---|
| Size | `price_delta` | Định lượng khác nhau, `consume=true` |
| Đường / đá | Có thể 0đ | Mặc định `affects_stock=false` trừ khi quán khai báo syrup/đá là nguyên liệu |
| Topping | `price` | `consume` theo từng topping |
| Thêm/bớt NL | Có thể | Chỉ dòng `consume` |
| Thay thế | `price_delta` | Trừ `to`, không trừ `from` |

Giỏ POS hiện gộp theo `product_id` ([api/sales_checkout.php](api/sales_checkout.php) `$qtyById`). **Pha chế không được gộp** hai ly khác size/topping thành một dòng — cần đổi khóa dòng (đề xuất mốc 5).

---

## 7. Đề xuất các cột cần bổ sung

### Bảng so sánh

| Bảng hiện tại | Cột hiện có có thể tận dụng | Cột đề xuất bổ sung | Mục đích | Rủi ro |
|---|---|---|---|---|
| `products` | `unit` (đơn vị cơ sở dạng chữ); `description` **không** dùng làm recipe; `status` | `item_type` VARCHAR(20) NOT NULL DEFAULT `'goods'` | Phân biệt goods/ingredient/prepared/topping/packaging | Thấp nếu DEFAULT `goods` |
| `products` | — | `recipe_enabled` TINYINT NOT NULL DEFAULT 0 | Cờ tách luồng trừ kho | Thấp |
| `products` | — | `recipe_data` JSON hoặc LONGTEXT NULL | Công thức hiện hành | Trung bình: JSON hỏng / thiếu product_id |
| `products` | `stock_quantity` INT, `min_stock` INT | **Không đổi kiểu** | Tồn theo đơn vị cơ sở | Cao nếu ALTER DECIMAL |
| `sales_order_details` | `product_name_snapshot`; `quantity` = số ly | `variant_data` JSON/LONGTEXT NULL | Size, topping, giá dòng | Thấp nếu NULL với đơn cũ |
| `sales_order_details` | — | `recipe_snapshot` JSON/LONGTEXT NULL | BOM lúc bán | Trung bình dung lượng |
| `purchase_order_details` | `quantity` INT = số đơn vị **mua** hiện tại | `purchase_unit` VARCHAR(30) NULL | Đơn vị trên hóa đơn NCC (kg, thùng) | Thấp; NULL = như cũ |
| `purchase_order_details` | — | `conversion_factor` DECIMAL(18,6) NULL DEFAULT 1 | Mua → đơn vị cơ sở | Sai hệ số → sai tồn |
| `purchase_order_details` | — | `base_quantity` INT NULL | Số lượng sau quy đổi ghi kho | Lệch nếu không đồng bộ `quantity` |
| `inventory_transactions` | `transaction_type` ENUM đủ import/export/adjustment; `reference_type` VARCHAR(30) ghi `sale_recipe` / `purchase` / `sale` | **Không bắt buộc cột mới** | Phân biệt xuất nguyên liệu vs xuất bán | Nhầm `reference_type` |
| `inventory_transactions` | `quantity` INT | **Không đổi kiểu** | Số đơn vị cơ sở | Giống tồn |
| `forecasts` | `predicted_quantity` DECIMAL(15,2) = nhu cầu **SP bán ra** | **Không thêm cột AI** | Giữ pipeline | Nhân công thức ngoài bảng forecasts |
| `stores` | `business_type` | **Không thêm** | Đã có | — |
| `categories` | Tên danh mục | **Không** dùng để suy ra nguyên liệu | Tránh auto-classify | — |

**Cột gợi ý ban đầu đã tồn tại — không bổ sung trùng:** `unit`, `business_type`, `product_name_snapshot`, `reference_type`, `store_id`.

**Cột chỉ đổi cách dùng:** `products.unit` = đơn vị cơ sở (g, ml, cái); `inventory_transactions.reference_type` thêm giá trị `sale_recipe` (không ALTER ENUM vì đây là VARCHAR).

**Không đề xuất:** bảng `recipes`, `recipe_lines`, `product_variants` (vi phạm “không bảng mới”); không `base_unit` riêng nếu `unit` đã mang nghĩa đó — tránh hai cột đơn vị.

`base_unit` trong brief **không cần** nếu quy ước `products.unit` là đơn vị cơ sở.

---

## 8. Phân tích đơn vị tính và quy đổi

Hiện `unit` là nhãn tự do, không có bảng đơn vị chuẩn, không có hệ số.

**Đề xuất (mốc 3):**

- Mỗi `ingredient`/`packaging` chọn **một** đơn vị cơ sở (g, ml, cái) lưu ở `products.unit`.
- Tồn và xuất công thức luôn theo đơn vị cơ sở, INT.
- Khi nhập: `base_quantity = round(purchase_qty * conversion_factor)` (ví dụ 5 kg × 1000 = 5000 g). Cộng kho bằng `base_quantity`.
- Phiếu cũ: `conversion_factor` NULL/1, `base_quantity` = `quantity` → hành vi cũ.
- Đường/đá nếu không quản kho thì không cần đơn vị.

Rủi ro: làm tròn INT khi factor không nguyên; cần chặn factor ≤ 0.

---

## 9. Phương án tích hợp với dự báo AI

**Giữ nguyên pipeline mốc khảo sát:**

- Chuỗi ngày từ đơn `completed` + `paid` ([includes/ai_forecast.php](includes/ai_forecast.php) `ai_daily_series`).
- Baseline MA7 / WeeklySeasonal7; RF khi MAE holdout tốt hơn ([tools/train_ai_forecasts.py](tools/train_ai_forecasts.py)).
- Ghi `forecasts.predicted_quantity` theo **sản phẩm bán ra** (số ly / số món).

**Lớp quy đổi (không phải mô hình AI):**

```
Nhu cầu NL = Σ (dự báo số ly size X × định lượng NL trong snapshot hoặc công thức hiện tại)
Đề xuất nhập NL = max(0, nhu cầu_NL + min_stock_NL − tồn_NL − phiếu_chờ_NL_đã_quy_đổi)
```

Ví dụ: 100 ly M × 20 g cà phê = 2000 g — phép nhân, ghi rõ trên UI “quy đổi công thức”, không ghi `model_name` mới.

**Vấn đề:**

| Tình huống | Ảnh hưởng | Hướng xử lý (đề xuất) |
|---|---|---|
| SP mới / không đủ 35 ngày | [purchase_recommendations.php](purchase_recommendations.php) “Chưa đủ dữ liệu” | Giữ; NL chỉ tính từ SP `prepared` đủ dữ liệu |
| Sửa công thức | Dự báo tương lai lệch lịch sử | Dùng recipe hiện tại cho **kế hoạch**; lịch sử kho dùng snapshot |
| Nhiều size/topping | Forecast gộp mọi biến thể cùng `product_id` | Giai đoạn 1: phân bổ theo tỷ lệ bán gần đây trong `variant_data`; nếu chưa có dữ liệu thì size mặc định |
| NL dùng chung | Cộng nhu cầu từ nhiều món | Group by `ingredient_id` |
| Hủy/hoàn | Series AI đã lọc completed/paid | Khi có hoàn: phải loại khỏi series (chưa có luồng) |
| Thiếu công thức | Không quy đổi được | Cờ “thiếu BOM”; không đề xuất NL ảo |
| Forecast `prepared` rồi lại forecast `ingredient` nếu quán từng bán NL | Trùng nhu cầu | Chỉ quy đổi từ `prepared`; `ingredient` không chạy đề xuất theo series bán lẻ trừ khi `item_type=goods` |

Đề xuất nhập hiện tại ([purchase_recommendations.php](purchase_recommendations.php) ~34): `qty = ceil(demand + min − stock − pending)` trên **chính sản phẩm**. Với quán cà phê, áp dụng công thức này cho **cà phê hạt (ingredient)**, còn `demand` của hạt = tổng quy đổi, không phải RF trên hạt (trừ khi bán hạt mang đi).

---

## 10. Phân tích ảnh hưởng đến dữ liệu và chức năng hiện tại

| Thành phần | Nếu DEFAULT đúng | Nếu trừ kho prepared nhầm |
|---|---|---|
| 1051 SP cũ | Vẫn `goods`, bán như cũ | Tồn SP thành phẩm về 0 sai |
| 4366 đơn completed | Chi tiết cũ `variant_data` NULL | Báo cáo số ly không đổi nếu không đụng `quantity` |
| AI / forecasts 15760 dòng | Cùng series `product_id` | Không được đổi `model_name` hay đơn vị predicted |
| Báo cáo [reports.php](reports.php) | Doanh thu + qty theo dòng bán | Vẫn đếm ly, không đếm gram |
| POS gộp `product_id` | Goods OK | Prepared sai tồn và giá |

Sửa `products.php` UPDATE không đụng `stock_quantity` là **hành vi hiện tại có lợi** cho kho; mở rộng không nên cho sửa tồn trên form SP.

Barcode UNIQUE toàn cục: nguyên liệu cũng chiếm barcode — không đổi.

---

## 11. Bảng rủi ro và biện pháp phòng tránh

| Rủi ro | Nguyên nhân | Ảnh hưởng | Phương án phòng tránh |
|---|---|---|---|
| Trừ kho hai lần | Trừ món + trừ BOM | Tồn âm / sai | Một hàm trừ kho; `prepared` không trừ chính nó |
| Trừ kho hai lần (retry) | Double click | Đã có token | Giữ `checkout_token` |
| Sai đơn vị | Mua kg, dùng g | Sai định lượng | `conversion_factor` + `base_quantity`; UI hiện cả hai |
| Sai lịch sử | Sửa `recipe_data` | Audit kho/giá cũ sai | `recipe_snapshot` bắt buộc lúc bán |
| Mất dữ liệu cũ | Migration không DEFAULT | Hỏng bán lẻ | DEFAULT `goods` / 0 / NULL; backup; rollback file SQL |
| Lộ dữ liệu cửa hàng | Thiếu `store_id` | Truy cập chéo | Mọi SELECT nguyên liệu cùng store; cấm BOM trỏ SP store khác |
| Sai dự báo NL | Thiếu/sai công thức | Đề xuất nhập sai | Không quy đổi nếu BOM không hợp lệ |
| Gộp dòng POS | `$qtyById` | Sai size/topping | Khóa dòng = product+variant hash (mốc 5) |
| INT overflow / làm tròn | Factor lớn | Sai gram | Giới hạn factor và `base_quantity` |
| ENUM inventory | Thêm type mới cần ALTER | Migration ENUM | Dùng `reference_type` VARCHAR |
| Đổi DECIMAL tồn | Cast `(int)` khắp PHP | Vỡ POS/API | **Không đổi kiểu mốc 2** trừ khi khảo sát lại |
| Auto-classify theo tên | Cấm trong brief | Gán nhầm SP tạp hóa | Chỉ thủ công / mặc định goods |
| JSON injection / JSON lớn | `recipe_data` không validate | Checkout lỗi giữa chừng | Schema validate; giới hạn size; rollback transaction |
| Topping `consume=false` nhưng vẫn trừ | Bug map option | Sai kho | Cờ `consume` bắt buộc, mặc định false với sugar/ice |
| Phiếu nhập `completed` vs `received` | 3 phiếu `completed` lạ | complete() coi completed là đã nhập | Làm rõ enum status trước khi đụng purchase (chưa xác minh nguồn 3 phiếu) |
| `barcode` UNIQUE global | NL trùng mã | INSERT fail | Giữ; không bắt barcode NL |

---

## 12. Kế hoạch migration và rollback dự kiến

**Chưa chạy.** Định hướng mốc 2:

1. Backup `mysqldump` + artifact [includes/phase2_backup.php](includes/phase2_backup.php) nếu dùng.
2. DDL trên bản sao: `ADD COLUMN` nullable/default an toàn, **không** `MODIFY` INT.
3. Kiểm tra: `COUNT(*)` products/orders không đổi; mọi `item_type` = `goods`; `recipe_enabled` = 0.
4. Rollback: `ALTER DROP COLUMN` các cột mới (MariaDB DDL không transaction) — chỉ an toàn khi chưa ghi JSON nghiệp vụ; vì vậy mốc 2 không bật UI.

Không `UPDATE products SET item_type=... WHERE name LIKE '%cà phê%'`.

---

## 13. Lộ trình triển khai các mốc tiếp theo

| Mốc | Nội dung | Điều kiện vào |
|---|---|---|
| **1** | Khảo sát + phương án (báo cáo này) | Xong; **dừng chờ duyệt** |
| **2** | DDL cột + script kiểm tra/rollback | Duyệt cột mục 7 |
| **3** | `item_type`, đơn vị cơ sở, quy đổi nhập | DDL xong |
| **4** | Editor công thức JSON, size/topping, validate `consume` | Có loại SP |
| **5** | POS + checkout trừ NL, snapshot, không gộp variant | Công thức ổn định |
| **6** | Quy đổi nhu cầu NL từ `forecasts` + đề xuất nhập | Checkout snapshot đã có |
| **7** | Hồi quy bán lẻ + kịch bản cà phê | Toàn bộ trên bản sao |

Không tự triển khai mốc 2.

---

## 14. Vấn đề chưa thể xác minh hoặc cần quyết định thêm

1. **Nguồn 385 cancelled / 380 pending / 3 purchase `completed`:** không có API hủy trong PHP hiện tại. Cần biết có tool seed không.
2. **Engine MySQL vs MariaDB chính xác:** client kết nối được; JSON native vs LONGTEXT — chọn kiểu cột lúc mốc 2 theo `SELECT VERSION()`.
3. **Đơn vị cơ sở bắt buộc:** g/ml cho toàn bộ NL, hay cho phép quán giữ “cái”?
4. **Tồn thành phẩm `prepared`:** luôn 0 hay cho pre-batch (pha sẵn 20 ly)? Ảnh hưởng trừ kho.
5. **Đường/đá có trừ syrup/đá không?** Mặc định đề xuất: không.
6. **Hoàn trả:** chưa có; mốc 5–7 có làm hoàn kho theo snapshot không?
7. **Gộp forecast theo size:** chưa có dữ liệu `variant_data`; giai đoạn 1 dùng size mặc định?
8. **Checkout quantity API** đang `is_int` 1–9999: topping tính tiền trên cùng dòng hay dòng riêng?
9. **Sửa tồn trên form sản phẩm** bị bỏ qua khi UPDATE — có phải chủ đích? (suy luận: có.)
10. **Hai store `coffee`:** dữ liệu SP có phải đồ uống hay vẫn hàng đóng gói? Không phân loại theo tên nên chưa kết luận.

---

## Trả lời 10 câu hỏi kết thúc mốc 1

1. **Tận dụng bảng nào?** `products` (hàng + NL + món + topping + bao bì), `sales_order_details` (dòng bán + snapshot), `purchase_order_details` (quy đổi nhập), `inventory_transactions` (xuất NL qua `reference_type`), `forecasts` (nhu cầu món bán), `stores.business_type` (nhãn ngành). Không bảng mới.

2. **Cột bổ sung:** `products.item_type`, `products.recipe_enabled`, `products.recipe_data`; `sales_order_details.variant_data`, `sales_order_details.recipe_snapshot`; `purchase_order_details.purchase_unit`, `conversion_factor`, `base_quantity`. Không thêm trên `forecasts`/`stores`/`inventory_transactions` trừ khi sau này ENUM không đủ (hiện VARCHAR `reference_type` đủ).

3. **JSON công thức trong bảng hiện tại?** Có. MariaDB/MySQL đang lưu JSON text (`audit_events.details_json`). `recipe_data` + hai cột chi tiết đơn là đủ cho size/topping/snapshot.

4. **Bán 1 ly trừ đúng NL?** Checkout: món `prepared` không trừ chính nó; trừ các `product_id` trong snapshot có `consume=true`; log `export` + `sale_recipe`.

5. **Size, đường, đá, topping, thay thế?** JSON `sizes` / `options` / `toppings` / `substitutions`; giá trên `variant_data`; kho chỉ khi `consume`.

6. **Không trừ hai lần?** Một pipeline kho; cờ `recipe_enabled`; giữ token + `FOR UPDATE`; không trừ goods bằng BOM.

7. **Giữ bán lẻ cũ?** DEFAULT `goods` + `recipe_enabled=0`; không đụng kiểu INT; không migrate tên SP; AI cùng filter `completed/paid`.

8. **Nhu cầu NL từ AI?** RF/baseline → số ly; **nhân** định lượng công thức (không phải model mới); cộng NL dùng chung; trừ tồn + phiếu chờ đã quy đổi.

9. **Rủi ro cao nhất?** Trừ kho kép; đổi INT→DECIMAL; sai `conversion_factor`; POS gộp variant; JSON BOM trỏ nhầm store/product; sửa recipe làm lệch lịch sử nếu thiếu snapshot.

10. **Trình tự an toàn?** Mốc 1 (xong) → duyệt → 2 DDL đảo được → 3 loại SP/đơn vị → 4 editor BOM → 5 checkout → 6 quy đổi AI → 7 hồi quy. Không song song 5 với 2.

---

## Xác nhận phạm vi mốc 1

- Đã khảo sát mã nguồn PHP/API/Python nêu trên và schema live `sales_ai_db`.
- Truy vấn chỉ đọc: `SHOW TABLES`, `INFORMATION_SCHEMA.COLUMNS`, `SHOW CREATE TABLE`, `COUNT`/`GROUP BY`.
- **Chưa sửa** file PHP, JS, CSS, HTML, Python, SQL.
- **Chưa** ALTER/CREATE/DROP/INSERT/UPDATE/DELETE.
- **Chưa** chạy checkout, nhập hàng, điều chỉnh kho, train AI.
- **Dừng sau mốc 1 — chờ duyệt trước mốc 2.**
