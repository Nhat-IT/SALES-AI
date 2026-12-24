# SALES AI – HƯỚNG DẪN CÀI ĐẶT VÀ CHẠY HỆ THỐNG

Tài liệu này áp dụng cho source hiện tại trong thư mục `sales_ai`, triển khai trên Windows với XAMPP, Apache và MySQL/MariaDB.

## 1. Yêu cầu hệ thống

- Windows và XAMPP.
- Apache và MySQL/MariaDB trong XAMPP.
- PHP 8.2 trở lên, có các extension `pdo_mysql`, `mbstring`, `openssl` và `zlib`.
- Trình duyệt hiện đại có bật JavaScript.
- Python 3.10 trở lên và `scikit-learn` nếu dùng mô hình AI Python.
- PHP phải bật `proc_open` nếu muốn chạy mô hình Python bằng nút **Dự báo**.

Source đã được xuất và kiểm tra trên môi trường có PHP 8.5.12 và MariaDB 10.11.16. Các phiên bản khác cần được kiểm tra lại trong môi trường triển khai thực tế.

## 2. Chuẩn bị source

1. Sao chép hoặc giải nén source vào đúng thư mục:

   ```text
   C:\xampp\htdocs\sales_ai
   ```

2. Kiểm tra một số file chính nằm trực tiếp trong thư mục dự án:

   ```text
   C:\xampp\htdocs\sales_ai\login.php
   C:\xampp\htdocs\sales_ai\sales.php
   C:\xampp\htdocs\sales_ai\includes\database.php
   ```

   Không để sai cấp như `C:\xampp\htdocs\sales_ai\sales_ai\login.php`.

3. Sao lưu database và thư mục `uploads/` trước khi thay source hoặc chạy SQL. Không chạy SQL cài mới trên database đang có dữ liệu cần giữ.

4. Mở XAMPP Control Panel và khởi động **Apache** cùng **MySQL**.

## 3. Cấu hình kết nối database

Mã nguồn dùng PDO trong `includes/database.php`. Các biến môi trường sau được đọc khi kết nối:

| Biến | Mặc định |
|---|---|
| `SALES_DB_HOST` | `127.0.0.1` |
| `SALES_DB_PORT` | `3306` |
| `SALES_DB_NAME` | `sales_ai_db` |
| `SALES_DB_USER` | `root` |
| `SALES_DB_PASSWORD` | Chuỗi rỗng |

Với XAMPP mặc định, chỉ cần bảo đảm MySQL đang chạy. Nếu máy có mật khẩu hoặc port khác, đặt các biến môi trường tương ứng rồi khởi động lại Apache. Không ghi mật khẩu thật vào source hoặc tài liệu.

## 4. Chọn một phương án cài database

Chỉ chọn **một** trong các phương án dưới đây. Không trộn dump đầy đủ với bộ SQL `00–05` trên cùng database.

### Phương án A – Khôi phục dump đầy đủ

Dùng khi cần khôi phục nhanh cấu trúc và dữ liệu đã xuất sẵn.

1. Mở `http://localhost/phpmyadmin/`.
2. Tạo hoặc chọn database `sales_ai_db`, dùng charset/collation `utf8mb4` / `utf8mb4_unicode_ci`.
3. Import file:

   ```text
   database/sales_ai_db.sql
   ```

4. Không import tiếp các file trong `database/install_fresh`.
5. Kiểm tra database có các bảng chính như `users`, `stores`, `products`, `sales_orders`, `purchase_orders`, `inventory_transactions` và `forecasts`.

Nếu phpMyAdmin giới hạn kích thước file, dùng Command Prompt:

```bat
C:\xampp\mysql\bin\mysql.exe -u root -p sales_ai_db < C:\duong-dan\sales_ai_db.sql
```

Với XAMPP không đặt mật khẩu cho `root`, chỉ bỏ `-p` khi đã xác nhận đúng cấu hình của máy.

> Dump đầy đủ có dữ liệu tại thời điểm xuất, gồm tài khoản và dữ liệu nghiệp vụ. Không công khai mật khẩu tài khoản dump; hãy đổi mật khẩu sau khi đăng nhập lần đầu.

### Phương án B – Cài database rỗng

Dùng khi muốn tạo hệ thống mới, không lấy cửa hàng, tài khoản, sản phẩm hoặc đơn hàng từ dữ liệu cũ.

Trong phpMyAdmin, chạy lần lượt các file sau:

| Thứ tự | File | Nội dung |
|---:|---|---|
| 1 | `database/install_fresh/00_TAO_DATABASE.sql` | Tạo và chọn `sales_ai_db` |
| 2 | `database/install_fresh/01_NGHIEP_VU_11_BANG.sql` | Tạo các bảng nghiệp vụ ban đầu |
| 3 | `database/install_fresh/02_DA_CUA_HANG_VA_NHAT_KY.sql` | Bổ sung cửa hàng, nhật ký và backup/restore |
| 4 | `database/install_fresh/03_HO_SO_BAO_MAT_THONG_BAO.sql` | Bổ sung hồ sơ, bảo mật và thông báo |
| 5 | `database/install_fresh/04_CAI_DAT_THANH_TOAN_HOA_DON.sql` | Bổ sung thanh toán và dữ liệu hóa đơn |

Sau đó chạy file chỉ đọc để kiểm tra:

```text
database/install_fresh/KIEM_TRA_SO_BANG.sql
```

Không chạy `05_INSERT_DU_LIEU_HIEN_TAI.sql` trong phương án này.

Tạo tài khoản quản trị gốc bằng Command Prompt hoặc PowerShell:

```bat
cd C:\xampp\htdocs\sales_ai
C:\xampp\php\php.exe tools\create_super_admin.php rootadmin "Quản trị hệ thống"
```

Lệnh sẽ yêu cầu nhập mật khẩu tại terminal, không có mật khẩu mặc định. Sau đó truy cập `http://localhost/sales_ai/login.php`, đăng nhập, thiết lập PIN và dùng khu vực quản trị để tạo cửa hàng cùng tài khoản.

### Phương án C – Tạo cấu trúc rồi nạp dữ liệu tách bước

Dùng khi cần kiểm soát riêng bước tạo cấu trúc và bước nạp dữ liệu hiện tại.

1. Chạy các file `00`, `01`, `02`, `03`, `04` theo đúng thứ tự của Phương án B.
2. Chạy tiếp:

   ```text
   database/install_fresh/05_INSERT_DU_LIEU_HIEN_TAI.sql
   ```

3. Chạy `KIEM_TRA_SO_BANG.sql` để kiểm tra.
4. Không chạy đồng thời `database/sales_ai_db.sql` và file `05` vì dump đầy đủ đã chứa dữ liệu.

File `05_INSERT_DU_LIEU_HIEN_TAI.sql` chỉ chứa dữ liệu `INSERT`, không thay thế các file tạo cấu trúc.

## 5. Kiểm tra sau khi cài

Truy cập:

```text
http://localhost/sales_ai/
```

Hoặc:

```text
http://localhost/sales_ai/login.php
```

Kiểm tra theo thứ tự:

1. Đăng nhập thành công.
2. Dashboard đọc được dữ liệu từ database.
3. Mở được sản phẩm, khách hàng, nhà cung cấp và danh mục.
4. Mở được màn hình bán hàng.
5. Tồn kho và lịch sử giao dịch hiển thị.
6. Báo cáo doanh thu mở được.
7. Trang dự báo `forecasts.php` mở được.
8. Ảnh đại diện và ảnh sản phẩm có thể lưu nếu cần dùng chức năng tải ảnh.

Có thể kiểm tra schema bằng công cụ chỉ đọc:

```bat
cd C:\xampp\htdocs\sales_ai
C:\xampp\php\php.exe tools\check_db_schema.php
```

Kết quả đạt phải cho biết PDO kết nối được, đủ 22 bảng cần thiết và có các cột hóa đơn được kiểm tra.

Không tạo đơn hàng hoặc sửa tồn kho trên database bàn giao chỉ để kiểm tra nếu dữ liệu đó cần được giữ nguyên.

## 6. Cấu hình và sử dụng AI dự báo

### 6.1. Dự báo bằng giao diện

Trang `forecasts.php` cho phép tài khoản `store_admin` hoặc `manager` chọn sản phẩm và chạy dự báo.

- Chế độ **Trung bình trượt** và **Chu kỳ tuần** chạy trực tiếp bằng PHP.
- Chế độ **Tốt nhất theo MAE 14 ngày** gọi `api/ai_run.php`.
- `store_id` được lấy từ session đã xác thực, không nhập `store_id` trên trình duyệt.
- Dữ liệu dùng để dự báo là các đơn `completed` và `paid` của đúng cửa hàng trong 180 ngày trước hôm nay.
- Hệ thống lưu dự báo 30 ngày vào bảng `forecasts`.
- Nếu Python không chạy được, hệ thống có thể dùng baseline PHP làm phương án dự phòng khi đủ dữ liệu.

### 6.2. Cài Python cho mô hình Random Forest

Tại Command Prompt:

```bat
cd C:\xampp\htdocs\sales_ai
py -m pip install -r requirements-ai.txt
```

File huấn luyện hiện có là:

```text
tools/train_ai_forecasts.py
```

Nếu Apache không tìm thấy Python, đặt biến môi trường `SALES_PYTHON_BIN` tới `python.exe`, ví dụ:

```text
C:\Python312\python.exe
```

Sau khi đổi biến môi trường, khởi động lại Apache.

PHP cần bật `proc_open`. Thư mục tạm AI mặc định nằm ngoài thư mục website. Có thể chỉ định thư mục riêng bằng `SALES_AI_PRIVATE_DIR`, ví dụ:

```text
C:\xampp\sales_ai_private
```

Thư mục này phải nằm ngoài `htdocs` và tài khoản chạy Apache phải có quyền ghi. Thời gian chạy tối đa có thể cấu hình bằng `SALES_AI_TIMEOUT_SECONDS`, mặc định 60 giây.

### 6.3. Chạy xuất/huấn luyện/nhập thủ công

Các công cụ CLI hiện có hỗ trợ xử lý toàn bộ sản phẩm của một cửa hàng. Tập tin trung gian phải lưu ngoài `htdocs` vì có dữ liệu giao dịch:

```bat
cd C:\xampp\htdocs\sales_ai
mkdir C:\xampp\sales_ai_private
C:\xampp\php\php.exe tools\ai_export.php 1 > C:\xampp\sales_ai_private\sales_history.json
py tools\train_ai_forecasts.py C:\xampp\sales_ai_private\sales_history.json C:\xampp\sales_ai_private\ai_result.json --limit 0
C:\xampp\php\php.exe tools\ai_import.php 1 C:\xampp\sales_ai_private\ai_result.json
```

Thay `1` bằng `store_id` thực tế. Việc xuất và nhập phải thực hiện trong cùng ngày; file kết quả cũ sẽ bị từ chối. Không chia sẻ các file JSON này.

## 7. Các thư mục và file quan trọng

| Đường dẫn | Vai trò |
|---|---|
| `api/` | API bán hàng, thanh toán, kho, người dùng và dự báo |
| `assets/` | CSS, JavaScript và thư viện frontend |
| `database/` | Dump, bộ SQL cài mới và tài liệu cập nhật |
| `includes/` | Kết nối database, session, phân quyền, bảo mật và AI |
| `tools/` | Tạo tài khoản, kiểm tra schema, xuất/nhập và chạy AI |
| `uploads/avatars/` | Ảnh đại diện |
| `uploads/products/` | Ảnh sản phẩm theo cửa hàng |
| `login.php` | Đăng nhập |
| `dashboard.php` | Dashboard |
| `sales.php` | Màn hình POS |
| `products.php` | Quản lý sản phẩm |
| `purchases.php` | Quản lý nhập hàng |
| `inventory.php` | Tồn kho |
| `reports.php` | Báo cáo |
| `forecasts.php` | Dự báo |

Chỉ cấp quyền ghi cần thiết cho `uploads/` và thư mục tạm AI. Không mở quyền ghi cho toàn bộ `htdocs`.

## 8. Xử lý lỗi thường gặp

### Không mở được `localhost`

Kiểm tra Apache đã chạy và source có nằm trực tiếp trong `C:\xampp\htdocs\sales_ai` hay chưa. Nếu Apache dùng port khác, mở URL kèm port tương ứng.

### Không kết nối được database

Kiểm tra MySQL đang chạy, database có tên `sales_ai_db`, rồi đối chiếu `SALES_DB_HOST`, `SALES_DB_PORT`, `SALES_DB_NAME`, `SALES_DB_USER` và `SALES_DB_PASSWORD`. Khởi động lại Apache sau khi đổi biến môi trường.

### Thiếu bảng hoặc cột

Nguyên nhân thường là import sai thứ tự, import thiếu file hoặc trộn dump với bộ SQL cài mới. Với database thử nghiệm có thể tạo lại theo đúng một phương án; không tạo lại database đang chứa dữ liệu cần giữ.

### Import SQL bị giới hạn kích thước

Dùng `C:\xampp\mysql\bin\mysql.exe` thay cho phpMyAdmin. Không cắt file SQL tùy tiện.

### Không tải được ảnh

Kiểm tra `uploads/products/` và `uploads/avatars/` tồn tại, đồng thời tài khoản chạy Apache có quyền ghi tối thiểu vào hai thư mục này.

### AI Python không chạy

Kiểm tra Python, `scikit-learn`, `SALES_PYTHON_BIN`, `proc_open` và quyền ghi của `SALES_AI_PRIVATE_DIR`. Nếu không đủ điều kiện, chế độ dự báo baseline PHP có thể được dùng khi lịch sử bán hàng đáp ứng yêu cầu.

### Báo chưa đủ dữ liệu dự báo

Sản phẩm cần có giao dịch thuộc đơn `completed` và `paid` trong 180 ngày trước hôm nay. Không có đủ lịch sử hợp lệ thì hệ thống không tự tạo dự báo giả.

## 9. Lưu ý an toàn và phạm vi

- Không chạy migration trong `database/legacy_upgrades/` khi cài mới. Đây là các file nâng cấp lịch sử.
- Không tự ý đổi tên database, tên bảng hoặc cấu trúc SQL hiện có.
- Không dùng dữ liệu mẫu để khẳng định xu hướng thị trường thực tế.
- Dự báo chỉ mang tính tham khảo; cần đối chiếu với tồn kho và tình hình kinh doanh.
- Sao lưu database và `uploads/` trước khi nâng cấp hoặc khôi phục.
- Các file JSON xuất/nhập AI và file backup có thể chứa dữ liệu giao dịch, phải bảo vệ như dữ liệu nội bộ.
