# Báo cáo kiểm tra an toàn trước migration production — SALES AI Mốc 2

**Thời điểm báo cáo:** 2026-12-18  
**Phạm vi:** chỉ clone kiểm thử. **Không** chạy ALTER/UPDATE/INSERT/DELETE/DROP trên `sales_ai_db`. **Không** chạy `01_migration_draft.sql` / `03_rollback_draft.sql` trên production. **Không** bắt đầu Mốc 3. **Không** đổi thuật toán AI. **Không** sửa mã nguồn đang vận hành.

**Kết luận tổng:** **CHƯA ĐỦ ĐIỀU KIỆN MIGRATION PRODUCTION**

Lý do: tầng SQL (migration, idempotent, verify, tồn kho từng `product_id`, JSON CHECK, rollback, dữ liệu DEMO forecasts) **đạt trên clone**. Tầng website **chưa** được chạy qua HTTP trên clone (ứng dụng đang trỏ mặc định `sales_ai_db`; không được đổi cấu hình live). Bán hàng / nhập hàng / kho / AI được kiểm ở **SQL + PHP CLI trên clone**, không thay thế kiểm tra giao diện.

---

## 1. Môi trường kiểm thử và phiên bản MariaDB

| Hạng mục | Giá trị |
|---|---|
| Máy | XAMPP Windows, `127.0.0.1:3306`, user `root` (không ghi production) |
| `SELECT VERSION()` | `10.11.16-MariaDB` |
| Client | `mysql` / `mysqldump` / `php.exe` XAMPP |

Bằng chứng:

```
SELECT DATABASE(); → (session không USE production khi ALTER)
SELECT VERSION(); → 10.11.16-MariaDB
SHOW DATABASES LIKE 'sales_ai%';
  sales_ai_db
  sales_ai_db_moc2_mig   (bản kiểm cũ, không dùng vòng này)
  sales_ai_db_moc2_rb
  sales_ai_db_moc2_final      (tạo vòng này)
  sales_ai_db_moc2_final_rb   (tạo vòng này)
```

---

## 2. Nguồn tạo clone và thời điểm tạo

| Hạng mục | Giá trị |
|---|---|
| Nguồn | `sales_ai_db` (production đang chạy), dump **chỉ đọc** `--single-transaction` |
| File dump | `docs/phase2_multi_industry/_final_check/sales_ai_db_2026-12-18_171711.sql` (~5.3M) |
| Thời điểm dump | **2026-12-18 17:17:11** (local) |
| Cảnh báo dump | `column statistics not supported by the server` (không ảnh hưởng dữ liệu) |

Không dùng dữ liệu giả. Không restore lên production.

---

## 3. Database nguồn và database clone

| Database | Vai trò | Ghi |
|---|---|---|
| `sales_ai_db` | Production | **Chỉ SELECT / mysqldump** |
| `sales_ai_db_moc2_final` | Clone chính: migration + verify + JSON + PHP CLI | Có 8 cột sau migration |
| `sales_ai_db_moc2_final_rb` | Clone độc lập rollback | Migration rồi DROP 8 cột |

Trước migration trên clone (COUNT thật, không dùng `table_rows` xấp xỉ):

| Bảng | Clone `moc2_final` | Production (SELECT cùng lúc dump) |
|---|---:|---:|
| BASE TABLE | 22 | 22 |
| products | 1051 | 1051 |
| sales_orders | 5131 | 5131 |
| sales_order_details | 15400 | 15400 |
| purchase_orders | 603 | 603 |
| purchase_order_details | 2403 | 2403 |
| inventory_transactions | 15786 | 15786 |
| forecasts | 15760 | 15760 |
| forecasts `DEMO Moving Average` | 4200 | 4200 |

Kho trước migration (clone = production snapshot):

| transaction_type | COUNT | SUM(quantity) |
|---|---:|---:|
| import | 2147 | 165058 |
| export | 12589 | 25082 |
| adjustment | 1050 | 231000 |

Production **chưa có** 8 cột Mốc 2 (`SELECT` `information_schema` → 0 hàng). `phpmyadmin` có 1 cột trùng tên không liên quan.

File tồn kho từng `product_id` (1051 dòng): `_final_check/stock_before.tsv`.

`USE` trong file gốc `docs/phase2_multi_industry/test/*.sql` vẫn là `sales_ai_db_moc2_mig` / `sales_ai_db_moc2_rb`. Vòng này chạy **bản sao đã `sed` tên DB** trong `_final_check/` (cùng nội dung ALTER/SELECT/DROP). File gốc **không** sửa.

Trước mỗi ALTER: `SELECT DATABASE()` = đúng clone mục tiêu.

---

## 4. Kết quả migration lần 1 và lần 2

**Lần 1** — `01_migration_test.sql` (USE `sales_ai_db_moc2_final`):

```
current_db              mariadb_version
sales_ai_db_moc2_final  10.11.16-MariaDB
```

stderr rỗng. ALTER hoàn tất.

**Lần 2** (idempotent, `ADD COLUMN IF NOT EXISTS`): cùng output, stderr rỗng, không lỗi.

**PASS** (clone).

---

## 5. Kết quả kiểm tra 8 cột

`02_verify_migration_test.sql` trên `sales_ai_db_moc2_final`. `SELECT DATABASE()` = `sales_ai_db_moc2_final`.

| table | column | column_type | nullable | default | ordinal |
|---|---|---|---|---|---:|
| products | item_type | varchar(20) | NO | 'goods' | 13 |
| products | recipe_enabled | tinyint(1) | NO | 0 | 14 |
| products | recipe_data | longtext | YES | NULL | 15 |
| sales_order_details | variant_data | longtext | YES | NULL | 10 |
| sales_order_details | recipe_snapshot | longtext | YES | NULL | 11 |
| purchase_order_details | purchase_unit | varchar(30) | YES | NULL | 5 |
| purchase_order_details | conversion_factor | decimal(18,6) | YES | NULL | 6 |
| purchase_order_details | base_quantity | int(11) | YES | NULL | 7 |

`new_column_count` = **8**. Truy vấn lệch định nghĩa: **0 hàng**.

INT nghiệp vụ không đổi: `products.stock_quantity`, `min_stock`, `quantity` trên sales/purchase/inventory = **int(11)**.

`item_type,recipe_enabled`: chỉ `goods,0` với n=1051. `products_null_or_non_default` = 0.  
`details_with_json` = 0. `purchase_lines_with_conversion` = 0.

**PASS**.

---

## 6. Kết quả kiểm tra JSON CHECK

3 constraint trên clone:

```
products.recipe_data: `recipe_data` is null or json_valid(`recipe_data`)
sales_order_details.variant_data: ... json_valid(`variant_data`)
sales_order_details.recipe_snapshot: ... json_valid(`recipe_snapshot`)
json_check_count = 3
```

| Thử | Kết quả |
|---|---|
| `UPDATE products SET recipe_data='{"items":[]}' WHERE product_id=1` trên clone | OK, lưu JSON |
| `UPDATE ... recipe_data='not-json'` | **ERROR 4025** CONSTRAINT `products.recipe_data` |
| Khôi phục `recipe_data=NULL` product_id=1 | OK |
| `UPDATE sales_order_details SET variant_data='{' WHERE detail_id=1` | **ERROR 4025** CONSTRAINT `sales_order_details.variant_data` |

**PASS**. Không để JSON giả trên dữ liệu clone sau khi restore NULL.

---

## 7. So sánh dữ liệu trước và sau migration

| Chỉ số | Trước | Sau | Khớp |
|---|---:|---:|---|
| Số bảng BASE | 22 | 22 | Có |
| products | 1051 | 1051 | Có |
| sales_orders | 5131 | 5131 | Có |
| sales_order_details | 15400 | 15400 | Có |
| purchase_orders | 603 | 603 | Có |
| purchase_order_details | 2403 | 2403 | Có |
| inventory_transactions | 15786 | 15786 | Có |
| forecasts | 15760 | 15760 | Có |
| DEMO Moving Average | 4200 | 4200 | Có |
| import/export/adjustment COUNT+SUM | như mục 3 | không đổi | Có |

Không bảng mới. Không bản ghi recipe/variant giả (mọi cột JSON/conversion NULL).

**PASS**.

---

## 8. So sánh tồn kho theo từng sản phẩm

`diff stock_before.tsv stock_after.tsv` → **exit 0** (1051 `product_id`).

Tổng phụ: `product_rows=1051`, `sum_stock=370770`, `min_stock=2`, `max_stock=779`.

Sau PHP CLI (toàn bộ giao dịch thử **ROLLBACK**): `diff` với `stock_before.tsv` vẫn **0**.

**PASS**.

---

## 9. Kết quả rollback

Clone `sales_ai_db_moc2_final_rb` (dump cùng file, không dùng clone chính).

1. `SELECT DATABASE()` = `sales_ai_db_moc2_final_rb`.
2. Chạy migration (8 cột có mặt).
3. Điều kiện an toàn file `03_rollback_test.sql`:

```
products_new_col_data          unsafe_count=0
sales_details_new_col_data     0
purchase_details_new_col_data  0
```

4. Bỏ comment khối DROP **chỉ trên file copy** `_final_check/03_rollback_drop.sql`. File gốc test vẫn comment DROP.
5. Sau DROP: `remaining_8=0`, 22 bảng, COUNT nghiệp vụ và SUM kho giống snapshot.
6. `diff stock_before.tsv stock_after_rb.tsv` → **0**.

Production sau toàn bộ vòng: 0 cột Mốc 2; products 1051; DEMO forecasts 4200.

**PASS** (rollback clone).

---

## 10. Kết quả kiểm tra tương thích website

**Không** đổi `includes/database.php`, **không** trỏ Apache sang clone (tránh ghi nhầm production).

### 10.1 Rà soát mã (không chạy HTTP)

| Module | Quan sát | Ảnh hưởng 8 cột |
|---|---|---|
| [products.php](products.php) | INSERT liệt kê cột cũ; UPDATE không đụng `stock_quantity` khi sửa | DEFAULT `goods` / `recipe_enabled=0` |
| [api/sales_checkout.php](api/sales_checkout.php) | SELECT không lấy `item_type`; trừ `quantity` 1-1; `reference_type='sale'` | Không đọc recipe; không trừ NL |
| [api/purchase_action.php](api/purchase_action.php) | Cộng `quantity`, không đọc `conversion_factor`/`base_quantity` | Phiếu cũ NULL → hành vi cũ |
| [api/inventory_movement.php](api/inventory_movement.php) | qty INT, type ENUM | Không dùng cột mới |
| [includes/ai_forecast.php](includes/ai_forecast.php) | `SUM(d.quantity)` đơn completed/paid | Không đọc 8 cột |
| [api/forecast.php](api/forecast.php) | SELECT products không gồm item_type | Tồn INT như cũ |
| [includes/permissions.php](includes/permissions.php) | Mọi query nghiệp vụ gắn `store_id` session | Không đổi |

Không có `SELECT * FROM products` trong PHP. Employee bị chặn products/purchases/inventory/forecasts (403). Checkout/purchase/inventory đều `store_id=?`.

### 10.2 PHP CLI trên clone (`SALES_DB_NAME=sales_ai_db_moc2_final`)

Script: `_final_check/clone_app_compat.php` → `clone_app_compat.json`. `SELECT DATABASE()` = clone.

| Kiểm | Kết quả |
|---|---|
| Đọc product_id=1 | item_type=goods, recipe_enabled=0, recipe_data NULL, stock=253 |
| INSERT products không liệt kê cột mới (rồi ROLLBACK) | DEFAULT goods/0/NULL; không còn dòng test |
| Mô phỏng checkout trừ 2, INSERT detail | stock 253→251; variant_data/recipe_snapshot NULL; rowCount=1; ROLLBACK → 253 |
| Mô phỏng phiếu nhập + cộng kho | 3 cột conversion NULL; stock 253→256; ROLLBACK |
| product_id=1 không thuộc store 4 | COUNT=0 |
| Cảnh báo tồn store 3 | 0 SP `stock<=min_stock` đang bán |

### 10.3 Chưa thực hiện (HTTP/UI)

Không mở: danh sách/thêm/sửa SP trên trình duyệt; POS thanh toán; hoàn tất phiếu nhập trên UI; trang kho; trang dự báo; đăng nhập Store Admin / Manager / Employee.

**Không ghi PASS cho kiểm tra giao diện website.**

---

## 11. Kết quả kiểm tra AI

Trên clone, `ai_daily_series` + `ai_baseline_best` product_id=1, store_id=3:

```
history_days=180  sum_qty=16  model=MovingAverage7  mae=0  horizon=7
```

SQL AI không đụng 8 cột. Forecasts DEMO **4200** không bị xóa. Tổng forecasts **15760**.

Không chạy `tools/train_ai_forecasts.py`, không POST `api/forecast.php` / `api/forecast_all.php` (cần session CSRF trên HTTP).

**PASS ở tầng hàm PHP + COUNT forecasts. Chưa PASS API HTTP.**

---

## 12. Lỗi phát hiện và cách xử lý

| Mục | Xử lý |
|---|---|
| File test gốc USE `sales_ai_db_moc2_mig` / `_rb` | Chạy bản copy đã đổi tên DB; không sửa file gốc; không chạy trên production |
| `information_schema.tables.table_rows` lệch COUNT | Dùng COUNT(*) |
| JSON invalid | CHECK 4025 đúng thiết kế; khôi phục NULL |
| `php: command not found` (Git Bash PATH) | Dùng `C:\xampp\php\php.exe` |

Không có lệch tồn kho hay mất bản ghi trên clone.

---

## 13. Những kiểm tra chưa thực hiện được

1. HTTP UI website gắn clone (POS, phiếu nhập hoàn tất, kho, forecasts page).
2. Đăng nhập thật 3 vai trò trên UI; thử truy cập store khác qua cookie.
3. Chạy dự báo một SP / hàng loạt qua API HTTP và đối chiếu file train Python.
4. Ảnh chụp màn hình (chỉ có log SQL/JSON).
5. Không tạo giao dịch **commit** trên clone (chỉ transaction ROLLBACK) — cố ý để giữ snapshot tồn kho; hệ quả: chưa có hóa đơn/phiếu nhập “thật” trên clone sau migration.

---

## 14. Đánh giá rủi ro còn lại

| Rủi ro | Mức | Ghi chú |
|---|---|---|
| DDL production không rollback transaction | Trung bình | Đã chứng minh DROP trên clone độc lập khi 3 SELECT an toàn = 0 |
| App live vẫn `sales_ai_db` không có 8 cột | Thấp | SELECT không liệt kê cột mới → sau ALTER DEFAULT áp dụng; chưa chứng minh bằng HTTP |
| Người vận hành chạy nhầm file draft lên production | Cao nếu bỏ qua checklist | File draft USE `sales_ai_db`; `SELECT DATABASE()` không chặn lệnh sau |
| Mốc 3 ghi recipe sớm | Ngoài phạm vi | Rollback DROP sẽ mất dữ liệu cột mới |

---

## Điều kiện kết luận (mục 10 prompt)

| Điều kiện | Trạng thái |
|---|---|
| Migration đạt | Đạt (clone) |
| Verify đạt | Đạt |
| Dữ liệu không đổi ngoài dự kiến | Đạt |
| Tồn kho từng sản phẩm không đổi | Đạt |
| Rollback đạt | Đạt (clone `_rb`) |
| Website không lỗi nghiêm trọng | **Chưa kiểm HTTP** |
| Bán hàng, nhập hàng, kho, AI hoạt động | **CLI/SQL đạt; UI chưa** |
| Không lỗi bảo mật / sai store | **Code + 1 query isolation; chưa pentest session** |

**CHƯA ĐỦ ĐIỀU KIỆN MIGRATION PRODUCTION**

Việc còn thiếu trước khi đề xuất production:

1. Trỏ **môi trường staging/Apache riêng** (không phải vhost đang phục vụ production) sang `sales_ai_db_moc2_final`, rồi chạy POS / nhập hàng / kho / forecasts / 3 vai trò trên UI.
2. Commit (không chỉ ROLLBACK) vài giao dịch thử trên clone và đối chiếu tồn kho + `inventory_transactions`.
3. POST dự báo 1 SP và hàng loạt trên clone, đối chiếu MAE/model với bản ghi `forecasts`.
4. Người có thẩm quyền đọc báo cáo này rồi **mới** cho phép chạy `01_migration_draft.sql` trên `sales_ai_db`.

**Dừng tại đây.** Không migration production. Không đổi `sales_ai_db`. Không Mốc 3.
