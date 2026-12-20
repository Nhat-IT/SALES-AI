# Báo cáo tích hợp chức năng đồ uống SALES AI

**Ngày thực hiện:** 19/12/2026  
**Production code:** `C:\xampp\htdocs\sales_ai`  
**Staging/clone:** `C:\xampp\htdocs\sales_ai_staging`  
**Database production:** `sales_ai_db`  
**Database staging:** `sales_ai_db_moc2_final`

## 1. Phạm vi và trạng thái

Đã tích hợp các thay đổi Mốc 3 đang có trong staging vào 9 file production nghiệp vụ. Không chạy migration, không sửa schema, không ghi giao dịch kiểm thử vào production, không sửa demo data và không thay đổi `api/transfer_confirm.php` vì file này đã giống staging.

Đây là **tích hợp mã nguồn**, chưa phải xác nhận nghiệm thu end-to-end đầy đủ. Các ca checkout authenticated tạo dữ liệu staging không được tự thực hiện vì phiên này không có thông tin xác thực hợp lệ và không được phép đoán hoặc tạo tài khoản.

## 2. Cô lập môi trường và an toàn dữ liệu

- Cấu hình staging Apache hợp lệ với `httpd.exe -t`.
- Staging lắng nghe tại `127.0.0.1:8081`.
- Document root staging là `C:/xampp/htdocs/sales_ai_staging`.
- Staging đặt `SALES_DB_NAME=sales_ai_db_moc2_final`.
- Production vẫn dùng database mặc định `sales_ai_db`.
- Hai database đều có đủ các cột Mốc 2:
  - `products.item_type`
  - `products.recipe_enabled`
  - `products.recipe_data`
  - `purchase_order_details.purchase_unit`
  - `purchase_order_details.conversion_factor`
  - `purchase_order_details.base_quantity`
  - `sales_order_details.variant_data`
  - `sales_order_details.recipe_snapshot`
- Các CHECK JSON và tenant-role constraint của hai database khớp nhau.
- So sánh số lượng trước/sau tích hợp không cho thấy ghi thêm:
  - `sales_ai_db.sales_orders`: 5.131
  - `sales_ai_db_moc2_final.sales_orders`: 5.131
  - `sales_ai_db.inventory_transactions`: 15.786
  - `sales_ai_db_moc2_final.inventory_transactions`: 15.786
- Không có production transaction, migration, INSERT, UPDATE, DELETE hoặc thay đổi demo data nào được chạy trong phiên tích hợp.

## 3. Backup production

Đã sao lưu trước khi thay đổi tại:

`C:\xampp\htdocs\sales_ai_backups\moc3_20261219_002315`

Backup đầy đủ 9 file được tích hợp:

- `products.php`
- `purchases.php`
- `sales.php`
- `receipt.php`
- `api/sales_checkout.php`
- `api/purchase_action.php`
- `api/product_search.php`
- `api/barcode_lookup.php`
- `api/ai_recommend.php`

## 4. File đã tích hợp

### 4.1 `products.php`

Đã tích hợp:

- Các loại sản phẩm `goods`, `ingredient`, `prepared`, `topping`, `packaging`.
- Bật/tắt recipe.
- Lưu và cập nhật `recipe_data` qua `SalesRecipeValidator`.
- Kiểm tra sản phẩm tham chiếu cùng store, active, đúng loại và đúng đơn vị.
- Không cho employee truy cập quản lý sản phẩm; giữ quyền `store_admin`/`manager`.
- Giữ recipe JSON khi tắt recipe.
- Giữ các helper barcode, ảnh sản phẩm, soft delete và tenant filter hiện có.

### 4.2 `purchases.php` và `api/purchase_action.php`

Đã tích hợp:

- Đơn vị mua.
- Hệ số quy đổi.
- `base_quantity` tính ở backend.
- Hiển thị quy đổi ở POS nhập hàng.
- Tương thích dòng nhập cũ có `base_quantity IS NULL`.
- Khóa order/detail/product trong hoàn tất phiếu.
- Chống ghi inventory trùng.
- Kiểm tra giới hạn INT và overflow.

### 4.3 `sales.php`

Đã tích hợp:

- Chỉ hiển thị trực tiếp `goods` và `prepared`.
- Giữ tìm kiếm, quét barcode, khách hàng, giảm giá, tiền mặt và chuyển khoản.
- Cart identity theo biến thể để khác size/options/topping không bị gộp sai.
- Gửi `variant_data` theo dòng checkout.
- Giá hiển thị trên trình duyệt chỉ phục vụ UX; backend vẫn tính lại.

### 4.4 `api/sales_checkout.php`

Đã tích hợp:

- Chặn bán trực tiếp `ingredient`, `topping`, `packaging`.
- Xác thực recipe và variant phía server.
- Tính lại giá size/options/topping/extra phía server.
- Lưu `variant_data` và `recipe_snapshot`.
- Recipe-enabled prepared tiêu thụ nguyên liệu thay vì trừ tồn prepared.
- Gom tiêu thụ nguyên liệu theo product.
- Khóa nguyên liệu theo thứ tự `product_id`.
- Kiểm tra store, active status, loại sản phẩm và tồn kho.
- Ghi inventory recipe với `reference_type='sale_recipe'`.
- Giao dịch nguyên tử cho order, details, stock và inventory log.
- Kiểm tra lại checkout token trong transaction và trả lại order cũ khi request trùng.
- Giữ luồng goods bình thường với `reference_type='sale'`.

### 4.5 `receipt.php`

Đã tích hợp phần đọc dữ liệu snapshot lịch sử từ staging. Receipt giữ khả năng đọc invoice cũ có snapshot NULL và sử dụng product-name snapshot khi có.

### 4.6 API lọc sản phẩm

Đã tích hợp:

- `api/product_search.php`: sales search chỉ trả `goods`/`prepared`.
- `api/barcode_lookup.php`: sales barcode chỉ trả `goods`/`prepared`; purchase barcode vẫn tra sản phẩm theo luồng nhập.
- `api/ai_recommend.php`: recommendation chỉ trả loại bán trực tiếp.

### 4.7 File không đổi

- `api/transfer_confirm.php`: hash production và staging giống nhau.
- `includes/recipe_validator.php`: hash production và staging giống nhau.
- `includes/database.php`: helper production/staging giống nhau; isolation được xác định từ Apache environment staging.

## 5. Kết quả kiểm thử

| Kiểm thử | Kết quả | Ghi chú |
|---|---|---|
| Apache staging config | PASS | `httpd.exe -t` trả `Syntax OK` |
| PHP lint 9 file tích hợp | PASS | Không có syntax error |
| Validator recipe/conversion | PASS | `PASSED 33 recipe/conversion checks` |
| JavaScript standalone | PASS | Node 24 `--check` cho `main.js`, `barcode_scanner.js`, `barcode_search_scanner.js`, `money.js` |
| Inline JS `products.php` | PASS | 4 block, PHP template được loại khỏi bản tạm kiểm tra |
| Inline JS `purchases.php` | PASS | 4 block |
| Inline JS `sales.php` | PASS | 4 block |
| Production root unauthenticated | PASS | HTTP 303 về login |
| Staging root unauthenticated | PASS | HTTP 303 về login |
| Staging API unauthenticated | PASS | `product_search.php` trả HTTP 401 |
| Staging login page render | PASS | Browser thấy form login và không có HTTP 500 |
| Staging login screenshot | CAPTURED | `C:\xampp\htdocs\sales_ai_staging\qa_screenshots\staging-login.png` |
| Production/staging schema compare | PASS | Cột Mốc 2 và CHECK JSON khớp |
| Production write protection | PASS | Số order/inventory không tăng sau tích hợp |
| Authenticated product/recipe CRUD | NOT RUN IN THIS SESSION | Báo cáo staging Mốc 3 Đợt 1 đã ghi PASS cho Store 4 |
| Employee recipe-management denial | NOT RUN IN THIS SESSION | Báo cáo staging Mốc 3 Đợt 1 đã ghi PASS HTTP 403 |
| Cross-store recipe isolation | NOT RUN IN THIS SESSION | Báo cáo staging Mốc 3 Đợt 1 đã ghi PASS |
| Purchase 1 kg = 1,000 g | NOT RUN | Chưa có authenticated session để ghi clone |
| Bán 2 ly medium, trừ đúng 40 g | NOT RUN | Chưa có authenticated session để ghi clone |
| Recipe snapshot và receipt sau checkout | NOT RUN | Chưa có order recipe mới trong phiên này |
| Insufficient stock rollback | NOT RUN | Chưa chạy checkout authenticated |
| Duplicate checkout token | NOT RUN | Chưa chạy checkout authenticated |
| Normal goods regression transaction | NOT RUN | Chưa tạo test order mới; static path đã được giữ trong code |

## 6. Screenshot

Screenshot đã capture trang login staging:

![Staging login](C:/xampp/htdocs/sales_ai_staging/qa_screenshots/staging-login.png)

Browser console ghi nhận một request static HTTP 404 trong trang login; trang vẫn render đầy đủ, không có HTTP 500 và không có request API failed trong smoke test. Request này cần được kiểm tra riêng nếu yêu cầu báo cáo không còn cảnh báo console.

## 7. Chức năng còn thiếu hoặc chưa được chứng minh

- Chưa có bằng chứng authenticated E2E mới cho toàn bộ workflow đồ uống sau khi tích hợp production code.
- Chưa xác nhận thực tế bằng giao diện cho purchase conversion 1 kg → 1.000 g.
- Chưa xác nhận thực tế bán hai ly medium và trừ đúng 40 g.
- Chưa xác nhận thực tế rollback khi thiếu nguyên liệu.
- Chưa xác nhận thực tế duplicate checkout token không tạo order thứ hai.
- Chưa capture screenshot các bước product/recipe, purchase, POS, receipt và rollback vì không có phiên đăng nhập hợp lệ trong phiên này.
- Báo cáo staging trước đó có authenticated acceptance cho Đợt 1, nhưng các báo cáo Đợt 2–5 vẫn ghi checkout/purchase authenticated là chưa chạy; không dùng các báo cáo đó để tuyên bố E2E đầy đủ.

## 8. Rủi ro còn lại

1. Staging và production dùng cùng PHP database helper mặc định; an toàn staging phụ thuộc `SetEnv` trong Apache staging. Cấu hình hiện tại đã được kiểm tra hợp lệ và trỏ sang clone.
2. Tích hợp được lấy theo file staging đã đối chiếu, nhưng chưa có regression test authenticated mới cho transfer settlement sau khi checkout recipe được bật. `api/transfer_confirm.php` không khác staging và production, nên chưa chỉnh sửa file này.
3. Receipt rendering đã tích hợp từ staging, nhưng cần một order recipe thật để xác nhận hình thức hiển thị snapshot trên trình duyệt.
4. Có một HTTP 404 static resource khi mở login staging; không gây lỗi chức năng trong smoke test nhưng chưa truy nguyên file thiếu.

## 9. Cập nhật xử lý 3 lỗi sau tích hợp

### 9.1 Xóa sản phẩm

- **Nguyên nhân:** `products.php` đã có POST soft-delete với CSRF, quyền `store_admin`/`manager`, prepared statement và lọc `store_id`; nhưng `assets/js/main.js` có hai hàm `confirmProductDelete`, trong đó hàm demo khai báo sau đã ghi đè hàm gửi POST thật.
- **Đã sửa:** Xóa hàm demo bị ghi đè. Giữ POST hiện tại; bổ sung điều kiện chỉ cập nhật sản phẩm đang hoạt động thuộc đúng store và từ chối sản phẩm đang được recipe hoạt động tham chiếu.
- **Bảo toàn dữ liệu:** Không xóa vật lý; lịch sử đơn hàng, nhập hàng, kho và forecast được giữ nguyên.
- **Kiểm thử:** PASS kiểm tra tĩnh: còn đúng một `confirmProductDelete`, JavaScript `node --check` PASS. BLOCKED kiểm thử authenticated trên staging: chưa có phiên xác thực được cấp; không ghi dữ liệu production.

### 9.2 Dịch loại sản phẩm

- **Nguyên nhân:** Select biểu mẫu hiển thị trực tiếp các mã lưu trữ tiếng Anh.
- **Đã sửa:** Hiển thị `Hàng hóa`, `Nguyên liệu`, `Món pha chế`, `Topping`, `Bao bì` ở biểu mẫu và thêm cột loại sản phẩm trong danh sách. Giá trị `goods`, `ingredient`, `prepared`, `topping`, `packaging` vẫn được POST/lưu nguyên vẹn.
- **Kiểm thử:** PASS kiểm tra tĩnh không còn option hiển thị mã tiếng Anh; BLOCKED xác nhận ghi/đọc database qua UI vì chưa có authenticated staging session.

### 9.3 Giao diện bị chồng lấn

- **Nguyên nhân:** Form recipe nhiều trường inline nhưng chưa có layout riêng cho modal sản phẩm và màn hình hẹp.
- **Đã sửa:** Thêm CSS chỉ phạm vi `#productModal`, grid có `minmax(0,1fr)`, hàng recipe tự wrap và breakpoint mobile cho màn hình hẹp; không thêm CSS global mới.
- **Kiểm thử:** PASS kiểm tra JavaScript; BLOCKED chụp screenshot desktop/390px và kiểm tra console/failed requests vì chưa chạy browser authenticated.

### 9.4 Phạm vi và an toàn dữ liệu

- Đã sao lưu file trước sửa tại `C:\xampp\htdocs\sales_ai_backups\product-fixes_20261219`.
- Không chạy migration, không thay đổi schema, không chạy POST/ghi dữ liệu production.
- PHP lint chưa chạy được trong phiên này vì executable `php` không có trong PATH; đây là BLOCKED, không ghi nhận PASS giả.

## 10. Kết luận

Ba lỗi đã được xử lý ở mức mã nguồn và kiểm tra tĩnh. Chưa được tuyên bố nghiệm thu thực tế: các ca authenticated staging, xác nhận trạng thái database sau xóa, ảnh desktop/390px và kiểm tra console vẫn BLOCKED trong phiên này. Production không bị ghi dữ liệu thử trong quá trình sửa.
