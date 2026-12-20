# Báo cáo rà soát SQL — SALES AI Mốc 2

**Ngày kiểm thử:** 2026-12-18  
**MariaDB:** 10.11.16-MariaDB  
**Database thật:** `sales_ai_db` — **không** chạy migration/rollback/ALTER/UPDATE/INSERT/DELETE.  
**Bản sao kiểm thử:** `sales_ai_db_moc2_mig`, `sales_ai_db_moc2_rb` (mysqldump `--single-transaction` từ live, 22 bảng).

Kết thúc mốc rà soát SQL. Không triển khai Mốc 3. Không chạy SQL trên database thật.

---

## 1. Lỗi đã phát hiện

| # | Nguồn | Mô tả |
|---|---|---|
| 1 | `02_verify_migration.sql` (dự thảo cũ) | Mục CHECK: `WHERE constraint_schema = DATABASE() AND check_clause LIKE '%recipe%' OR check_clause LIKE '%variant%'` — `OR` không nằm trong ngoặc. Có thể kéo constraint schema khác (ví dụ `users.chk_user_tenant_role` không, nhưng bất kỳ `variant`/`recipe` ở schema khác sẽ lọt). |
| 2 | Cùng file | Chỉ SUM/MIN/MAX tồn kho, không so từng `product_id`. |
| 3 | Cùng file | Thiếu kiểm tra đủ 8 cột đúng định nghĩa; thiếu đếm 3 CHECK JSON; thiếu khẳng định `item_type`/`recipe_enabled` không NULL. |
| 4 | `03_rollback_draft.sql` (dự thảo cũ) | Điều kiện an toàn chỉ là comment. Chạy cả file sẽ DROP ngay. Comment không bảo vệ dữ liệu. |
| 5 | Verify (bản sửa lần 1) | So `column_default = 'goods'` sai: `information_schema` MariaDB trả `'goods'` (có dấu nháy). Sửa thành `TRIM(BOTH '''' FROM column_default) = 'goods'`. |

**Schema live vs thiết kế:** không khác biệt cần đổi thiết kế. 8 cột đề xuất **chưa có** trên `sales_ai_db`. `unit` vẫn `varchar(30)` nullable; `quantity`/`stock_quantity` vẫn `int(11)`. `forecasts`, `inventory_transactions`, `stores` không cần ALTER. `reference_type` varchar(30). JSON CHECK giống `audit_events.details_json` (`longtext` + `json_valid`).

---

## 2. Thay đổi đã thực hiện (chỉ 3 file SQL + báo cáo này)

### `01_migration_draft.sql`

- Giữ đúng 8 cột, kiểu, nullable, default, `AFTER`, CHECK `IS NULL OR JSON_VALID`.
- Ghi rõ: `IF NOT EXISTS` không chứng minh cột đúng định nghĩa; kiểm thử không trên `sales_ai_db`.
- Không UPDATE, không bảng mới, không đụng INT tồn kho.

### `02_verify_migration.sql`

- Mọi `information_schema` lọc `table_schema = DATABASE()`.
- CHECK: `AND ( ... OR ... )` trong ngoặc.
- Đủ 8 cột, truy vấn định nghĩa lệch (0 hàng = khớp).
- `item_type`/`recipe_enabled` không NULL / không ngoài mặc định.
- JSON đơn cũ NULL; cột quy đổi phiếu nhập cũ NULL.
- Số dòng 7 bảng nghiệp vụ; tồn kho từng `product_id` + SUM/MIN/MAX phụ.
- Đếm 3 CHECK JSON; đếm 22 bảng.

### `03_rollback_draft.sql`

- Cảnh báo: file không tự bảo vệ; comment không chạy.
- Cấm rollback tự động và cấm chạy trên `sales_ai_db` khi kiểm thử.
- 3 SELECT điều kiện an toàn **chạy thật**.
- Khối `ALTER ... DROP` **comment sẵn**; chỉ bỏ comment khi cả 3 COUNT = 0 và đã backup.

---

## 3. Kết quả kiểm thử từng file

Môi trường: bản sao độc lập, dữ liệu đại diện = dump full live (1051 SP, 5131 đơn, 15400 dòng bán, 603 phiếu nhập, 2403 dòng nhập, 15786 giao dịch kho, 15760 forecast).

### 3.1. `01_migration_draft.sql` trên `sales_ai_db_moc2_mig`

| Bước | Kết quả |
|---|---|
| Schema trước | 22 bảng; 8 cột mới chưa có |
| Lần 1 | Exit 0, không lỗi cú pháp |
| Lần 2 (idempotent `IF NOT EXISTS`) | Exit 0, không nhân cột |
| Live `sales_ai_db` sau test | Vẫn 0 cột mới trên `products` (`item_type`/`recipe_enabled`/`recipe_data`); `COUNT(products)=1051` |

JSON CHECK: `UPDATE products SET recipe_data='not-json'` → `ERROR 4025 CONSTRAINT products.recipe_data`; `recipe_data` của `product_id=1` vẫn NULL.

### 3.2. `02_verify_migration.sql` trên bản đã migrate

| Kiểm tra | Kết quả |
|---|---|
| `DATABASE()` | `sales_ai_db_moc2_mig` / 10.11.16 |
| 8 cột | 8; kiểu/nullable/default/vị trí đúng (sau `unit`, sau `product_name_snapshot`, sau `quantity`) |
| Định nghĩa lệch | 0 hàng (sau sửa TRIM default) |
| INT | `stock_quantity`, `min_stock`, `quantity` = `int(11)` |
| `item_type`,`recipe_enabled` | chỉ `goods`/0, n=1051; null/non-default = 0 |
| JSON đơn | 0 |
| Quy đổi nhập | 0 |
| Số dòng | khớp snapshot trước ALTER |
| Tồn từng `product_id` | `diff` file trước/sau = 0 (1051 hàng; SUM 370770, MIN 2, MAX 779) |
| 3 CHECK | `recipe_data`, `variant_data`, `recipe_snapshot` — `is null or json_valid(...)` |
| Bảng | 22, danh sách không phát sinh |

### 3.3. `03_rollback_draft.sql` trên `sales_ai_db_moc2_rb` (bản sao riêng, đã migrate)

| Bước | Kết quả |
|---|---|
| Chạy file **như trong repo** (DROP còn comment) | 3 SELECT `unsafe_count=0`; **vẫn còn 8 cột** |
| Bỏ comment DROP, chạy | Exit 0; 8 cột = 0; bảng = 22 |
| Tồn kho / COUNT nghiệp vụ | khớp trước DROP |
| `DROP COLUMN IF EXISTS` cột còn / cột đã xóa | MariaDB 10.11.16 chấp nhận, không lỗi |

---

## 4. Schema trước / sau migration (bản sao)

**Trước (live và clone, rút):** `products` kết thúc `unit` → `status` → `created_at` → `updated_at` → `store_id`.  
`sales_order_details` kết thúc `product_name_snapshot`.  
`purchase_order_details`: `quantity` → `unit_price` → `subtotal` → `store_id`.

**Sau (clone):**

```
products: ... unit → item_type varchar(20) NOT NULL DEFAULT 'goods'
                 → recipe_enabled tinyint(1) NOT NULL DEFAULT 0
                 → recipe_data longtext NULL + CHECK JSON
                 → status ...
sales_order_details: ... product_name_snapshot → variant_data longtext NULL + CHECK
                                               → recipe_snapshot longtext NULL + CHECK
purchase_order_details: ... quantity → purchase_unit varchar(30) NULL
                                     → conversion_factor decimal(18,6) NULL
                                     → base_quantity int(11) NULL
                                     → unit_price ...
```

Không đổi `forecasts`, `inventory_transactions`, `stores`.

---

## 5. Bằng chứng dữ liệu không đổi

| Chỉ số | Trước ALTER (clone) | Sau ALTER (clone) |
|---|---|---|
| products | 1051 | 1051 |
| sales_orders | 5131 | 5131 |
| sales_order_details | 15400 | 15400 |
| purchase_orders | 603 | 603 |
| purchase_order_details | 2403 | 2403 |
| inventory_transactions | 15786 | 15786 |
| forecasts | 15760 | 15760 |
| SUM/MIN/MAX stock | 370770 / 2 / 779 | giống |
| Từng product_id,stock | file TSV | `diff` rỗng |
| SUM quantity + subtotal SOD | 31762 / 4805716100.00 | giống |
| SUM quantity + subtotal POD | 184896 / 21895625000.00 | giống |
| SUM quantity inventory_transactions | 421140 | giống |

Rollback clone: stock TSV khớp dump gốc; COUNT products / SOD / POD / inventory không đổi.

`sales_ai_db` thật: không có 8 cột mới.

---

## 6. Chưa kiểm thử được / giới hạn

- Không đo lock time / replication trên production.
- Không kiểm tra ứng dụng PHP đọc cột mới (cấm Mốc 3).
- `IF NOT EXISTS` khi cột đã tồn tại **sai kiểu**: không sửa cột; chưa tạo fixture cột sai (đúng với cảnh báo trong file migration).
- Dump có cảnh báo `column statistics not supported` (công cụ, không đổi dữ liệu).
- Bản sao `sales_ai_db_moc2_mig` sau test có `DROP recipe_data` để thử `IF EXISTS`; không dùng làm nguồn production.

---

## 7. Kết luận trình duyệt

**SQL dự thảo đã rà, sửa, và chạy thật trên bản sao MariaDB 10.11.16.** Cú pháp ADD/CHECK/DROP IF EXISTS đạt. Dữ liệu nghiệp vụ và tồn kho trên bản sao không đổi. Database thật không bị ALTER.

**Đủ điều kiện trình người có thẩm quyền duyệt việc chạy `01_migration_draft.sql` trên `sales_ai_db` — sau backup mysqldump và cửa sổ bảo trì.**  
Chưa được phép tự chạy trên thật. Chưa triển khai Mốc 3.

File thực thi khi duyệt: `docs/phase2_multi_industry/01_migration_draft.sql`  
Verify: `02_verify_migration.sql`  
Rollback (chỉ khi 3 COUNT an toàn = 0 và đã backup): `03_rollback_draft.sql`

---

## 8. Hai vấn đề cuối (bổ sung 2026-12-18, sau rà soát)

Không đổi thiết kế 8 cột, CHECK JSON, INT tồn kho, `forecasts` / `inventory_transactions` / `stores`. Không Mốc 3. Không ALTER trên `sales_ai_db`.

### 8.1. Phân biệt database production và clone

| File | Môi trường | `USE` |
|---|---|---|
| `01_migration_draft.sql` | PRODUCTION | `sales_ai_db` |
| `02_verify_migration.sql` | PRODUCTION | `sales_ai_db` |
| `03_rollback_draft.sql` | PRODUCTION | `sales_ai_db` |
| `test/01_migration_test.sql` | TEST CLONE | `sales_ai_db_moc2_mig` |
| `test/02_verify_migration_test.sql` | TEST CLONE | `sales_ai_db_moc2_mig` |
| `test/03_rollback_test.sql` | TEST CLONE | `sales_ai_db_moc2_rb` |

Mỗi file: banner database / môi trường / mục đích / cấm chạy nhầm schema; `SELECT DATABASE(), VERSION()` ngay sau `USE`. Câu SELECT **không** tự chặn lệnh phía sau.

### 8.2. Kết quả `USE` và `SELECT DATABASE()` (chạy thật trên clone)

| File | `USE` trong file | `DATABASE()` khi execute | MariaDB |
|---|---|---|---|
| `test/01_migration_test.sql` | `sales_ai_db_moc2_mig` | `sales_ai_db_moc2_mig` | 10.11.16-MariaDB |
| `test/02_verify_migration_test.sql` | `sales_ai_db_moc2_mig` | `sales_ai_db_moc2_mig` | 10.11.16-MariaDB |
| `test/03_rollback_test.sql` | `sales_ai_db_moc2_rb` | `sales_ai_db_moc2_rb` | 10.11.16-MariaDB |

File production **không** được execute (tránh `USE sales_ai_db` + ALTER). Nội dung `USE` đã grep: cả ba file chính thức = `sales_ai_db`.

### 8.3. Điều kiện NULL trong rollback

`03_rollback_draft.sql` và `test/03_rollback_test.sql` dùng:

```sql
WHERE recipe_data IS NOT NULL
   OR item_type IS NULL
   OR recipe_enabled IS NULL
   OR item_type <> 'goods'
   OR recipe_enabled <> 0;
```

Hai SELECT kia giữ nguyên (SOD JSON; POD conversion). Khối `ALTER DROP` vẫn comment. Không tự DROP theo kết quả SELECT.

Chạy 3 SELECT (cùng WHERE, **không DROP**) trên `sales_ai_db_moc2_mig` sau khi đã đủ 8 cột: cả ba `unsafe_count = 0`.

Chạy nguyên `test/03_rollback_test.sql` trên `sales_ai_db_moc2_rb`: `DATABASE()` đúng `sales_ai_db_moc2_rb`; SELECT an toàn **lỗi** `Unknown column 'recipe_data'` vì clone này **đã DROP 8 cột** ở lần kiểm thử trước. Sau file: vẫn 0 cột mới (DROP còn comment → không DROP thêm).

**Không** tạo clone mới để DROP lại.

### 8.4. Verify trên clone đã migrate

`sales_ai_db_moc2_mig` trước lần này còn **7/8** cột (`recipe_data` đã DROP khi thử `IF EXISTS` ở rà soát trước). Đã chạy `test/01_migration_test.sql` trên **đúng clone mig** (`ADD COLUMN IF NOT EXISTS`) → `recipe_data` trở lại; `new_column_count = 8`; `json_check_count = 3`.

Verify SELECT: `item_type`/`recipe_enabled` chỉ `goods`/0, n=1051; JSON đơn = 0; quy đổi nhập = 0; số dòng 7 bảng khớp snapshot cũ.

### 8.5. Production

| Kiểm tra | Kết quả |
|---|---|
| 8 cột mới trên `sales_ai_db` | **0** |
| `COUNT(products)` trên `sales_ai_db` | 1051 (không đổi) |
| ALTER/UPDATE/INSERT/DELETE trên `sales_ai_db` trong đợt này | **không chạy** |

### 8.6. Chưa kiểm thử được (đợt này)

- Không execute 3 file production (cố ý).
- Không DROP lại trên `sales_ai_db_moc2_rb` (giữ bằng chứng DROP lần trước).
- 3 SELECT an toàn **có cột** không chạy được trên `moc2_rb` hiện tại; đã chạy cùng SQL trên `moc2_mig`.
- `SELECT DATABASE()` không phải khóa tự động chống nhầm schema.
- Không đo lock/replication production; không PHP Mốc 3.
