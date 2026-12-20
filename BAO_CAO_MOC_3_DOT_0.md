# BÁO CÁO MỐC 3 – ĐỢT 0

**Ngày thực hiện:** 2026-12-18  
**Phạm vi:** validator PHP dùng chung và unit tests thuần, chưa bật nghiệp vụ prepared.  
**Môi trường kiểm thử:** PHP CLI tại `C:\xampp\php\php.exe`; fixture trong bộ nhớ, không kết nối database.

## 1. Kết quả tổng quan

- Đã tạo validator dùng chung cho:
  - `products.recipe_data`
  - `sales_order_details.variant_data`
  - `sales_order_details.recipe_snapshot`
  - `purchase_unit` / `conversion_factor` / `base_quantity`
- Không sửa flow checkout, POS, nhập hàng, inventory hoặc forecast.
- Không chạy SQL migration.
- Không tạo bảng/cột mới.
- Không ghi, sửa, xóa dữ liệu production, DEMO, đơn hàng, phiếu nhập hoặc tồn kho.
- Không mở kết nối DB trong validator hoặc test.

## 2. File đã tạo

| File | Nội dung |
|---|---|
| `includes/recipe_validator.php` | `SalesRecipeValidator`, validator thuần, không có side effect DB |
| `tools/test_recipe_validator.php` | Unit tests CLI dùng fixture sản phẩm trong bộ nhớ |
| `BAO_CAO_MOC_3_DOT_0.md` | Báo cáo kết quả Đợt 0 |

Không có file nghiệp vụ production nào bị sửa.

## 3. Quy tắc đã triển khai

### 3.1. Recipe

Validator kiểm tra:

- JSON hợp lệ, object gốc, kích thước tối đa 64 KiB.
- `version >= 1`, `base_size` phải tồn tại trong `sizes`.
- Giới hạn tối đa 8 size, 40 dòng nguyên liệu/size, 30 topping, 20 packaging, 20 substitution.
- Cấu trúc `sizes`, `ingredients`, `options`, `toppings`, `packaging`, `substitutions`, `extras_catalog`.
- `product_id` tồn tại, active, cùng `store_id`.
- `item_type` đúng ngữ cảnh; không cho prepared làm nguyên liệu/BOM lồng prepared.
- Không self-reference.
- `unit` của dòng phải khớp `products.unit` sau trim.
- `qty` phải là số nguyên dương, hữu hạn; không tự làm tròn định lượng recipe.
- Substitution phải khác nhau, cùng unit; snapshot không được đồng thời tiêu hao nguồn và sản phẩm thay thế.

### 3.2. Variant

Validator kiểm tra:

- Đúng cấu trúc size/options/toppings/substitutions/extras/removals/price breakdown.
- Product tham chiếu tồn tại, active, đúng store và đúng loại.
- Các trường giá là số hữu hạn.
- Substitution không self-reference và không lệch unit.

Validator chỉ kiểm tra dữ liệu cấu trúc; chưa resolve giá hoặc trừ kho vì đó thuộc Đợt 1/3/4.

### 3.3. Recipe snapshot

Validator kiểm tra:

- Version, sản phẩm bán, tên snapshot, line quantity, size, options, unit price.
- `sold_product_id` có thể là `prepared`; prepared chỉ bị cấm khi xuất hiện ở vai trò nguyên liệu.
- Mỗi dòng consumed có product active/cùng store/đúng unit.
- `qty_per_unit` và `qty_total` là số nguyên dương trong INT signed.
- `qty_total = qty_per_unit * line_quantity`.
- Dòng consumed phải có `consume=true`.
- Không tiêu hao đồng thời nguyên liệu gốc và nguyên liệu thay thế.

### 3.4. Quy đổi nhập hàng

- `conversion_factor = NULL` được hiểu là `1`.
- `base_quantity = NULL` được tính từ `quantity * factor`.
- Factor phải hữu hạn và lớn hơn 0.
- Kết quả làm tròn half-up phải là số nguyên dương trong INT signed.
- Nếu caller cung cấp `base_quantity`, validator bắt buộc khớp kết quả tính lại.
- Chặn overflow trước khi trả kết quả.
- Không thay đổi dữ liệu phiếu cũ; validator chỉ trả giá trị đã xác minh.

## 4. Kết quả từng unit test

| # | Test | Kết quả |
|---:|---|---|
| 1 | Recipe tối giản hợp lệ | PASS |
| 2 | JSON lỗi | PASS – bị từ chối |
| 3 | Version không hợp lệ | PASS – bị từ chối |
| 4 | Tham chiếu cross-store | PASS – bị từ chối |
| 5 | Tham chiếu inactive | PASS – bị từ chối |
| 6 | Sai unit | PASS – bị từ chối |
| 7 | Self-reference | PASS – bị từ chối |
| 8 | Prepared lồng prepared | PASS – bị từ chối |
| 9 | Qty recipe phân số | PASS – bị từ chối |
| 10 | Substitution sai unit | PASS – bị từ chối |
| 11 | 5 × 1000 = 5000 đơn vị cơ sở | PASS |
| 12 | Factor NULL và base NULL mặc định | PASS |
| 13 | Quy đổi quantity phân số cho kết quả nguyên | PASS |
| 14 | Factor bằng 0 | PASS – bị từ chối |
| 15 | Factor âm | PASS – bị từ chối |
| 16 | Overflow INT | PASS – bị từ chối |
| 17 | Base quantity không nhất quán | PASS – bị từ chối |
| 18 | Variant hợp lệ | PASS |
| 19 | Snapshot hợp lệ | PASS |
| 20 | Snapshot sai tổng định lượng | PASS – bị từ chối |
| 21 | Snapshot trừ kép substitution | PASS – bị từ chối |

**Tổng:** `PASSED 21 recipe/conversion checks`

## 5. PHP lint

Đã chạy bằng PHP XAMPP:

```text
C:\xampp\php\php.exe -l includes/recipe_validator.php
No syntax errors detected

C:\xampp\php\php.exe -l tools/test_recipe_validator.php
No syntax errors detected
```

Lệnh `php` không có trong PATH shell; đã dùng trực tiếp binary PHP của XAMPP. Đây là khác biệt môi trường, không phải lỗi mã nguồn.

## 6. Kiểm tra truy vấn ghi production

Đã rà soát `includes/recipe_validator.php` và `tools/test_recipe_validator.php` với các mẫu `INSERT`, `UPDATE`, `DELETE`, `REPLACE`, `PDO`, `sales_db`, `exec`:

- Không có kết quả.
- Validator không gọi `sales_db()` và không tự kết nối database.
- Unit tests chỉ dùng fixture array và callback lookup trong bộ nhớ.

## 7. Giới hạn và trạng thái dừng

Đợt 0 chưa tích hợp validator vào các endpoint hiện hữu. Vì vậy chưa có thay đổi hành vi runtime đối với goods, POS, checkout hoặc nhập hàng; các flow production được giữ nguyên.

Chưa thực hiện:

- CRUD loại sản phẩm/công thức.
- Resolve variant server-side.
- Checkout prepared hoặc snapshot khi bán thật.
- Trừ kho nguyên liệu và chống trừ kép trong transaction.
- Quy đổi nhập hàng trong `api/purchase_action.php`.
- Migration hoặc cập nhật dữ liệu cũ.
- Kiểm thử authenticated HTTP trên staging.

**Trạng thái:** Đã hoàn tất Đợt 0 và dừng trước Đợt 1 theo giới hạn đã duyệt.
