# BÁO CÁO ĐIỀU CHỈNH VALIDATOR SAU ĐỢT 0

**Ngày thực hiện:** 2026-12-18  
**Phạm vi:** đồng bộ tối thiểu validator với schema công thức đã duyệt.  
**Không triển khai:** CRUD Đợt 1, POS, checkout, purchase, inventory, forecast hoặc migration.

## 1. File đã sửa

| File | Điều chỉnh |
|---|---|
| `includes/recipe_validator.php` | Cho phép qty thực dương, kiểm tra price topping/extras, thêm tính tiêu hao theo `round()` |
| `tools/test_recipe_validator.php` | Giữ test cũ và bổ sung test theo schema |

Không sửa file schema, database hoặc file nghiệp vụ production.

## 2. Những điểm đã điều chỉnh

### 2.1. Định lượng recipe

- `qty` trong các dòng công thức hiện chấp nhận số nguyên hoặc số thực dương.
- Từ chối `0`, số âm, giá trị không phải số, `NaN` và `INF`.
- Không làm tròn hoặc thay đổi `qty` khi validate/lưu recipe.
- Giữ nguyên kiểm tra product tồn tại, active, cùng store, item type, unit và self-reference.

### 2.2. Giá topping và extras

- `toppings[*].price` là trường bắt buộc.
- `extras_catalog[*].price` là trường bắt buộc.
- Giá phải là số hữu hạn; giá chuỗi, `NaN` và `INF` bị từ chối.
- Không thêm trường hoặc thay đổi cấu trúc JSON ngoài schema.

### 2.3. Tính lượng tiêu hao

Đã thêm `SalesRecipeValidator::calculateConsumption($qty, $lineQuantity)`:

- Nhân định lượng với số lượng bán.
- Dùng `round()` của PHP theo quy tắc schema.
- Trả về INT dương.
- Từ chối kết quả không hữu hạn hoặc vượt signed INT.
- Không thay đổi kiểu dữ liệu database.

Recipe snapshot hiện chấp nhận `qty_per_unit` thực dương và yêu cầu `qty_total` bằng kết quả `calculateConsumption()`.

## 3. Đối chiếu schema và validator

| Quy tắc schema | Trạng thái |
|---|---|
| `qty: number > 0` | Đã đồng bộ |
| Không tự làm tròn qty recipe | Đã đồng bộ |
| `qty_total` là INT sau phép nhân/làm tròn | Đã đồng bộ |
| Topping có `price` | Đã đồng bộ |
| Extras có `price` | Đã đồng bộ |
| Product cùng store, active, đúng item type | Giữ nguyên và đã kiểm tra |
| Unit khớp `products.unit` | Giữ nguyên và đã kiểm tra |
| Không self-reference/prepared lồng prepared | Giữ nguyên và đã kiểm tra |

## 4. Kết quả từng test

### Test giữ lại từ Đợt 0

| Test | Kết quả |
|---|---|
| Recipe tối giản | PASS |
| JSON lỗi | PASS – bị từ chối |
| Version không hợp lệ | PASS – bị từ chối |
| Cross-store reference | PASS – bị từ chối |
| Inactive reference | PASS – bị từ chối |
| Sai unit | PASS – bị từ chối |
| Self-reference | PASS – bị từ chối |
| Prepared nesting | PASS – bị từ chối |
| Substitution sai unit | PASS – bị từ chối |
| Conversion 5 × 1000 | PASS |
| Factor NULL/base NULL | PASS |
| Quantity mua phân số cho kết quả nguyên | PASS |
| Factor bằng 0 | PASS – bị từ chối |
| Factor âm | PASS – bị từ chối |
| Overflow INT | PASS – bị từ chối |
| Base quantity không nhất quán | PASS – bị từ chối |
| Variant hợp lệ | PASS |
| Snapshot hợp lệ | PASS |
| Snapshot sai tổng định lượng | PASS – bị từ chối |
| Snapshot trừ kép substitution | PASS – bị từ chối |

### Test mới

| Test | Kết quả |
|---|---|
| Qty nguyên dương | PASS |
| Qty phân số hợp lệ | PASS |
| Qty bằng 0 | PASS – bị từ chối |
| Qty âm | PASS – bị từ chối |
| Qty INF | PASS – bị từ chối |
| Qty NaN | PASS – bị từ chối |
| Topping thiếu price | PASS – bị từ chối |
| Extras thiếu price | PASS – bị từ chối |
| Topping price không phải số | PASS – bị từ chối |
| Extras price không hữu hạn | PASS – bị từ chối |
| Tính tiêu hao 2.5 × 2 = 5 | PASS |
| Tính tiêu hao 2.5 × 3 = 8 | PASS |
| Tính tiêu hao INF | PASS – bị từ chối |
| Tính tiêu hao NaN | PASS – bị từ chối |

**Tổng kết:**

```text
PASSED 33 recipe/conversion checks
```

## 5. PHP lint

Đã chạy bằng PHP XAMPP:

```text
C:\xampp\php\php.exe -l includes/recipe_validator.php
No syntax errors detected

C:\xampp\php\php.exe -l tools/test_recipe_validator.php
No syntax errors detected
```

## 6. An toàn dữ liệu

- Không kết nối production database.
- Không gọi `sales_db()` hoặc PDO.
- Không có truy vấn `INSERT`, `UPDATE`, `DELETE`, `REPLACE` hoặc `exec` trong hai file sửa.
- Unit tests chỉ dùng fixture và callback lookup trong bộ nhớ.
- Không sửa database, migration, schema, dữ liệu DEMO, tồn kho, đơn hàng, phiếu nhập hoặc forecast.

## 7. Nội dung chưa thực hiện

- Chưa triển khai CRUD loại sản phẩm/công thức.
- Chưa tích hợp validator vào `products.php` hoặc endpoint lưu sản phẩm.
- Chưa resolve recipe khi checkout.
- Chưa tạo snapshot trong bán hàng thực tế.
- Chưa thay đổi POS, purchase, inventory hoặc forecast.

**Trạng thái:** Hoàn tất điều chỉnh validator sau Đợt 0; dừng theo yêu cầu.
