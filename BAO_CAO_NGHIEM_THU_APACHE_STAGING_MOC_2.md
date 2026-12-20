# BÁO CÁO NGHIỆM THU APACHE STAGING MỐC 2

**Thời điểm:** 2026-12-18 17:xx local  
**Phạm vi:** kiểm tra Apache staging độc lập trên clone `sales_ai_db_moc2_final`.  
**Kết luận:** **CHƯA ĐỦ ĐIỀU KIỆN ĐỀ XUẤT MIGRATION PRODUCTION**.

Lý do chính: đã xác nhận được môi trường Apache staging và kết nối đúng clone, nhưng chưa có thông tin xác thực staging được cấp để đăng nhập 3 vai trò và chưa thực hiện được giao dịch commit/UI/AI HTTP. Không sửa `sales_ai_db`, không chạy migration/rollback production, không bắt đầu Mốc 3.

---

## 1. Môi trường staging và cách cô lập

| Hạng mục | Giá trị / bằng chứng |
|---|---|
| Mã nguồn staging | `C:\xampp\htdocs\sales_ai_staging` |
| Nguồn sao chép | `C:\xampp\htdocs\sales_ai` |
| Apache staging | Instance riêng, cấu hình `sales_ai_staging\apache\httpd-staging.conf` |
| Địa chỉ | `http://127.0.0.1:8081/` |
| DocumentRoot | `C:/xampp/htdocs/sales_ai_staging` |
| Apache production | Không sửa `C:\xampp\apache\conf\httpd.conf`; không đổi vhost cổng 80 |
| Session | `C:/xampp/htdocs/sales_ai_staging/tmp_sessions` |
| Upload tạm | `C:/xampp/htdocs/sales_ai_staging/tmp_uploads` |
| Log staging | `C:/xampp/htdocs/sales_ai_staging/apache_logs` |
| Email/tích hợp ngoài | Không thực hiện; rà soát mã không thấy `mail()`/PHPMailer |
| Số tệp đã sao chép | 213 tệp; loại khỏi bản sao: `docs`, `backups`, `.git` |

Cấu hình staging đặt các biến môi trường:

```text
SALES_DB_HOST=127.0.0.1
SALES_DB_PORT=3306
SALES_DB_NAME=sales_ai_db_moc2_final
SALES_DB_USER=root
SALES_DB_PASSWORD=(rỗng theo XAMPP local)
```

Ban đầu cấu hình staging bị nạp `httpd-xampp.conf` hai lần và còn một `Listen 80`; cả hai lỗi chỉ được sửa trong file cấu hình staging. Sau sửa, Apache trả `Syntax OK` và lắng nghe `127.0.0.1:8081`.

---

## 2. Database thực tế của ứng dụng

Đã kiểm tra bằng PHP CLI qua cùng `includes/database.php`, với `SALES_DB_NAME=sales_ai_db_moc2_final`:

```text
SELECT DATABASE() = sales_ai_db_moc2_final
```

Số liệu read-only cuối đợt:

| Bảng / chỉ số | Kết quả |
|---|---:|
| `products` | 1051 |
| `sales_orders` | 5131 |
| `sales_order_details` | 15400 |
| `purchase_orders` | 603 |
| `purchase_order_details` | 2403 |
| `inventory_transactions` | 15786 |
| `forecasts` | 15760 |
| `forecasts` với `model_name='DEMO Moving Average'` | 4200 |
| Tổng `products.stock_quantity` | 370770 |
| inventory `import`: count / sum | 2147 / 165058 |
| inventory `export`: count / sum | 12589 / 25082 |
| inventory `adjustment`: count / sum | 1050 / 231000 |

Không có lệnh INSERT/UPDATE/DELETE/ALTER/DROP trong đợt kiểm tra Apache staging này.

---

## 3. Kiểm tra HTTP chưa đăng nhập

Đã chạy trên `http://127.0.0.1:8081`:

| URL | Phương thức | HTTP | Kết quả |
|---|---|---:|---|
| `/login.php` | GET | 200 | Trang đăng nhập trả nội dung HTML |
| `/api/forecast.php` | GET | 401 | Từ chối khi chưa đăng nhập |
| `/api/forecast_all.php` | GET | 401 | Từ chối khi chưa đăng nhập |
| `/api/sales_checkout.php` | GET | 405 | Từ chối đúng phương thức; API chỉ POST |
| `/api/purchase_action.php` | GET | 405 | Từ chối đúng phương thức; API chỉ POST |
| `/api/inventory_movement.php` | GET | 405 | Từ chối đúng phương thức; API chỉ POST |
| `/products.php` | GET | 303 | Chuyển về đăng nhập khi chưa có session |
| `/purchases.php` | GET | 303 | Chuyển về đăng nhập khi chưa có session |
| `/inventory.php` | GET | 303 | Chuyển về đăng nhập khi chưa có session |
| `/forecasts.php` | GET | 303 | Chuyển về đăng nhập khi chưa có session |

Cookie quan sát được trên staging: `PHPSESSID`, `HttpOnly`, `SameSite=Lax`. Tên cookie chưa được đổi riêng cho staging; tuy nhiên trình duyệt kiểm thử dùng profile throwaway và session save path đã tách. Đây là điểm cần xử lý/xác nhận thêm trước khi coi staging hoàn toàn cô lập cookie với production.

---

## 4. Kiểm tra giao diện và nghiệp vụ

| Chức năng | Kết quả | Bằng chứng / lý do |
|---|---|---|
| Mở trang đăng nhập | Đã kiểm tra HTTP 200 | HTML trả 8.9 KB |
| Đăng nhập | **Chưa thực hiện** | Không có mật khẩu staging được cấp trong báo cáo hoặc mã nguồn |
| Đăng xuất | **Chưa thực hiện** | Phụ thuộc session đăng nhập |
| Store Admin | **Chưa thực hiện** | Chưa có credential hợp lệ |
| Manager | **Chưa thực hiện** | Chưa có credential hợp lệ |
| Employee | **Chưa thực hiện** | Chưa có credential hợp lệ |
| Quản lý sản phẩm | **Chưa thực hiện qua UI** | Chưa có session |
| Bán hàng / thanh toán | **Chưa thực hiện** | Không tạo giao dịch khi chưa có credential và chưa có phê duyệt test data |
| Nhập hàng / hoàn tất phiếu | **Chưa thực hiện** | Không tạo giao dịch |
| Quản lý kho / lịch sử | **Chưa thực hiện qua UI** | Chưa có session |
| Trang dự báo AI | **Chưa thực hiện qua UI** | Chưa có session |
| API nghiệp vụ có xác thực | **Chưa thực hiện** | Chưa có session/CSRF hợp lệ |

Không ghi PASS cho các mục trên.

---

## 5. Giao dịch commit trên clone

**Chưa thực hiện.**

Không có tài khoản/mật khẩu staging được cung cấp, vì vậy không tạo:

- Đơn bán hàng kiểm thử;
- Phiếu nhập kiểm thử;
- Giao dịch kho commit;
- Bản ghi test trong `sales_orders`, `purchase_orders` hoặc `inventory_transactions`.

Do đó chưa thể đối chiếu sau giao dịch:

- tồn kho giảm sau bán hàng;
- giao dịch `export` tương ứng;
- tồn kho tăng sau nhập hàng;
- giao dịch `import` tương ứng;
- khả năng chống cộng/trừ kho hai lần.

Số liệu ở mục 2 là số liệu snapshot clone trước giao dịch, không phải bằng chứng của giao dịch HTTP commit.

---

## 6. Kiểm thử AI qua HTTP

| Kiểm tra | Kết quả |
|---|---|
| Dự báo một sản phẩm qua POST | **Chưa thực hiện**, thiếu session/CSRF |
| Dự báo hàng loạt qua POST | **Chưa thực hiện**, thiếu session/CSRF |
| HTTP status API khi đã đăng nhập | **Chưa thực hiện** |
| Đối chiếu bản ghi `forecasts` sau POST | **Chưa thực hiện** |
| Đối chiếu model, MAE, ngày dự báo, `store_id` sau POST | **Chưa thực hiện** |
| Sản phẩm thiếu dữ liệu | **Chưa thực hiện qua HTTP** |
| Xác nhận không tạo kết quả AI giả | Chưa có POST HTTP để kiểm tra |
| DEMO cũ không bị xóa | **Đã kiểm tra read-only:** 4200 bản ghi `DEMO Moving Average` còn tồn tại |
| Không truy cập forecast cửa hàng khác | **Chưa thực hiện bằng session HTTP**; mã API có điều kiện `store_id` từ session |

Mã nguồn đã rà soát cho thấy các API dự báo dùng `store_id` từ session và yêu cầu vai trò `store_admin`/`manager`, nhưng rà soát mã không thay thế kiểm thử HTTP thực tế.

---

## 7. Phân quyền và bảo mật

### Đã kiểm tra / quan sát

- API dự báo khi chưa đăng nhập trả 401.
- API POST gọi bằng GET trả 405.
- Các trang nghiệp vụ khi chưa đăng nhập chuyển 303 về login.
- `sales_checkout.php`, `purchase_action.php`, `inventory_movement.php` có kiểm tra session, vai trò, CSRF và store từ session trong mã nguồn.
- `api/forecast.php` và `api/forecast_all.php` lọc sản phẩm/dữ liệu theo `store_id` từ session trong mã nguồn.
- Session dùng `HttpOnly`, `SameSite=Lax`; xác nhận chưa đặt cookie `Secure` vì staging HTTP.

### Chưa thực hiện

- Employee truy cập trực tiếp trang/API vượt quyền bằng session thật.
- Store Admin/Manager thử query hoặc POST `store_id` của cửa hàng khác.
- Kiểm tra CSRF với token sai/thiếu trong session hợp lệ.
- Kiểm tra truy cập dữ liệu sản phẩm/forecast khác store qua HTTP.
- Đăng nhập và đăng xuất thật cho 3 vai trò.

Danh sách tài khoản trên clone có các vai trò `store_admin`, `manager`, `employee`, nhưng không sử dụng vì không có mật khẩu được cấp và không tự ý reset/tạo mật khẩu trong dữ liệu clone.

---

## 8. Lỗi và cảnh báo còn tồn tại

1. **Thiếu credential staging:** không thể nghiệm thu authenticated UI/API hoặc giao dịch commit.
2. **Cookie name chưa tách riêng:** session save path đã tách, nhưng mã dùng tên mặc định `PHPSESSID`; cần xác nhận Apache/vhost hoặc cấu hình `session.name` riêng nếu staging và production cùng được truy cập từ cùng host/browser.
3. **Apache/PHP warning môi trường:** log Apache production hiện có cảnh báo PHP không nạp được extension `curl`; cảnh báo này là của runtime XAMPP và cần đánh giá riêng nếu AI/integration cần cURL. Không sửa production trong đợt này.
4. **Không có bằng chứng HTTP cho giao dịch, CSRF, tenant isolation và AI POST:** không được kết luận PASS từ rà soát mã.

---

## 9. Kiểm tra chưa thực hiện được

- Đăng nhập/đăng xuất thật 3 vai trò.
- Store Admin, Manager, Employee qua trình duyệt.
- POS thanh toán commit trên clone.
- Tạo và hoàn tất phiếu nhập commit trên clone.
- Đối chiếu tồn kho và `inventory_transactions` sau các giao dịch commit.
- Dự báo một sản phẩm và hàng loạt qua HTTP.
- Đối chiếu `forecasts` sau POST AI.
- Kiểm thử truy cập chéo store bằng query/POST/session.
- Kiểm thử CSRF hợp lệ và không hợp lệ qua session.
- Ảnh chụp màn hình các trạng thái authenticated.

---

## 10. Kết luận

| Điều kiện | Trạng thái |
|---|---|
| Staging Apache độc lập | Đã tạo và chạy trên cổng 8081 |
| Kết nối đúng `sales_ai_db_moc2_final` | Đã xác nhận bằng `SELECT DATABASE()` |
| Không ghi `sales_ai_db` production | Đã tuân thủ trong đợt này |
| HTTP unauthenticated baseline | Đã kiểm tra một phần |
| UI authenticated | Chưa thực hiện |
| Giao dịch commit trên clone | Chưa thực hiện |
| AI HTTP | Chưa thực hiện |
| Phân quyền/CSRF/tenant isolation qua session thật | Chưa thực hiện |
| Website không lỗi nghiêm trọng qua HTTP đầy đủ | Chưa đủ bằng chứng |

**KẾT LUẬN CUỐI: CHƯA ĐỦ ĐIỀU KIỆN ĐỀ XUẤT MIGRATION PRODUCTION.**

Dừng tại đây theo yêu cầu. Không chạy migration production, không thay đổi `sales_ai_db`, không bắt đầu Mốc 3.
