# BÁO CÁO KIỂM TRA SAU KHI SỬA 3 LỖI

**Ngày kiểm tra:** 2026-12-19  
**Phạm vi:** xác nhận PHP lint và kiểm tra thực tế staging; chưa nghiệm thu toàn bộ Mốc 3.  
**Staging:** `http://127.0.0.1:8081`, document root `C:/xampp/htdocs/sales_ai_staging`  
**Production bị loại khỏi phạm vi ghi:** `sales_ai_db`

## 1. An toàn môi trường

| Kiểm tra | Kết quả | Bằng chứng |
|---|---|---|
| PHP executable XAMPP | PASS | `C:/xampp/php/php.exe`, PHP 8.5.12 |
| Apache staging | PASS | `httpd-staging.conf -t` trả `Syntax OK`; cấu hình dùng `127.0.0.1:8081` và document root staging |
| Database staging | PASS | Truy vấn chỉ đọc `SELECT DATABASE(), VERSION()` qua `includes/database.php` trả `sales_ai_db_moc2_final`, `10.11.16-MariaDB` |
| Không ghi production | PASS | Không chạy migration, INSERT, UPDATE, DELETE hoặc DROP trên `sales_ai_db`; không chạy thao tác ghi DB trong đợt này |
| Phiên đăng nhập hợp lệ | BLOCKED | Browser dùng profile mới, chỉ có cookie session chưa xác thực; `/products.php` chuyển HTTP 200 về trang `login.php` |

## 2. PHP lint

Lệnh dùng PHP của XAMPP: `C:/xampp/php/php.exe -l`.

### 2.1 Local workspace `C:/xampp/htdocs/sales_ai`

| File | Kết quả | Bằng chứng |
|---|---|---|
| `products.php` | **FAIL** | Parse error: `unexpected token ":"` tại dòng 19 |
| `dashboard.php` | PASS | `No syntax errors detected` |
| `inventory.php` | PASS | `No syntax errors detected` |
| `login.php` | PASS | `No syntax errors detected` |
| `setup.php` | PASS | `No syntax errors detected` |
| `includes/security.php` | PASS | `No syntax errors detected` |

Lỗi local nằm ở [products.php:19](products.php#L19), cụ thể nhánh `elseif($action==='generate_barcode'):` dùng dấu `:` thay vì cú pháp khối PHP hợp lệ. Vì vậy chưa thể xác nhận bản local đã sửa sẵn sàng chạy.

### 2.2 Staging `C:/xampp/htdocs/sales_ai_staging`

Các file tương ứng `products.php`, `dashboard.php`, `inventory.php`, `login.php`, `setup.php`, `includes/security.php` đều **PASS lint**.

Tuy nhiên staging không đồng nhất với local ở phần sửa lỗi sản phẩm: staging vẫn có logic cũ trong [products.php:16](../sales_ai_staging/products.php#L16), không phải bản sửa mới trong local.

## 3. Kiểm tra ba lỗi trên staging

### 3.1 Xóa sản phẩm phải soft-delete

**Kết quả: BLOCKED — chưa kiểm tra thực tế authenticated.**

- Endpoint đã được mở qua HTTP nhưng không có phiên đăng nhập hợp lệ.
- Không tự đăng nhập bằng tài khoản/mật khẩu ghi trong báo cáo cũ.
- Không tạo sản phẩm thử và không gửi POST thay đổi dữ liệu.
- Kiểm tra tĩnh staging cho thấy câu lệnh hiện tại là `UPDATE products SET status=0 WHERE store_id=? AND product_id=?`, không đủ bằng chứng để kết luận hành vi thực tế hoặc xác nhận không xóa vật lý.

### 3.2 Không cho ngừng kinh doanh nguyên liệu đang được recipe hoạt động tham chiếu

**Kết quả: BLOCKED — chưa kiểm tra thực tế authenticated.**

- Chưa thể chọn một nguyên liệu có recipe hoạt động và gửi POST hợp lệ vì thiếu phiên staging.
- Bản staging hiện không có hàm/guard `productRecipeReferences()` trong nhánh delete; kiểm tra tĩnh cho thấy logic mới có trong local nhưng local đang FAIL lint và chưa được triển khai vào staging.
- Không được tuyên bố PASS từ kiểm tra tĩnh.

### 3.3 Loại sản phẩm hiển thị tiếng Việt, giá trị lưu là mã tiếng Anh

**Kết quả: BLOCKED — chưa kiểm tra thực tế authenticated.**

- Chưa mở được trang quản lý sản phẩm bằng phiên có quyền.
- Không thể xác nhận DOM hiển thị nhãn tiếng Việt và dữ liệu POST/DB tương ứng (`goods`, `ingredient`, `prepared`, `topping`, `packaging`) trên staging.
- Kiểm tra tĩnh staging không đủ để thay thế kiểm tra UI và dữ liệu sau lưu.

### 3.4 Form recipe không chồng lấn ở desktop và viewport 390px

**Kết quả: BLOCKED — chưa kiểm tra thực tế authenticated.**

- Chưa vào được form recipe.
- Không có ảnh desktop/mobile hợp lệ cho form recipe.
- Không chụp ảnh giả định và không tuyên bố PASS dựa trên HTML/CSS tĩnh.

## 4. Console và failed requests

**Kết quả: PASS có giới hạn cho trang login chưa xác thực.**

Browser automation tải `http://127.0.0.1:8081/login.php` thành công, HTTP 200, trang render đầy đủ.

- Failed requests: `0`.
- Một console error do request favicon trả HTTP 404 (`/favicon.ico`). Đây là lỗi tài nguyên phụ trên trang login, chưa phải bằng chứng lỗi của ba ca nghiệp vụ.
- Chưa kiểm tra console/network của trang sản phẩm hoặc form recipe vì bị chặn ở bước xác thực.

Ảnh đã chụp cho trang login, không phải ảnh nghiệm thu form recipe:
`C:/xampp/tmp/staging-login.png`.

## 5. Kết luận

| Hạng mục | Kết quả cuối |
|---|---|
| Tìm và dùng PHP executable XAMPP | PASS |
| Lint các file PHP thay đổi local | FAIL do `products.php:19` |
| Xác nhận staging dùng `sales_ai_db_moc2_final` | PASS, bằng truy vấn chỉ đọc |
| Không ghi production | PASS |
| Kiểm thử authenticated ba lỗi trên staging | BLOCKED do chưa có phiên đăng nhập hợp lệ |
| Kiểm tra UI desktop/mobile form recipe | BLOCKED |
| Nghiệm thu toàn bộ Mốc 3 | Chưa thực hiện |

**Không đủ căn cứ để tuyên bố ba lỗi đã PASS trên staging.** Bản ghi hiện tại cho thấy local còn lỗi cú pháp và staging chưa nhận phần logic sửa lỗi tương ứng.
