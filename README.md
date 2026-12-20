# SALES AI

## Hệ thống website quản lý bán hàng và dự báo nhu cầu sản phẩm bằng trí tuệ nhân tạo

SALES AI là hệ thống web hỗ trợ quản lý hoạt động bán hàng theo cửa hàng, gồm sản phẩm, danh mục, khách hàng, nhà cung cấp, nhập hàng, tồn kho, hóa đơn, báo cáo doanh thu và dự báo nhu cầu sản phẩm. Hệ thống được xây dựng trong phạm vi đồ án tốt nghiệp, hướng đến các cửa hàng bán lẻ, cửa hàng đồ uống, quán ăn và các mô hình kinh doanh có quản lý hàng hóa.

Mục tiêu của hệ thống là tập trung dữ liệu bán hàng và tồn kho vào một nơi, hỗ trợ nhân viên thực hiện bán hàng, giúp quản lý theo dõi hoạt động kinh doanh và cung cấp dự báo ngắn hạn để tham khảo khi lập kế hoạch bổ sung hàng.

> **Lưu ý về dữ liệu bàn giao:** Các file SQL và file tài khoản có thể chứa dữ liệu, thông tin định danh hoặc thông tin xác thực dùng cho môi trường demo. Không đưa các file này lên môi trường công khai hoặc sử dụng cho hoạt động kinh doanh thật nếu chưa kiểm tra và bảo vệ lại.

---

## Mục lục

- [1. Thông tin dự án](#1-thông-tin-dự-án)
- [2. Công nghệ sử dụng](#2-công-nghệ-sử-dụng)
- [3. Chức năng chính](#3-chức-năng-chính)
- [4. Yêu cầu môi trường](#4-yêu-cầu-môi-trường)
- [5. Cài đặt trên Windows bằng XAMPP](#5-cài-đặt-trên-windows-bằng-xampp)
  - [Phương án 1: Khôi phục nhanh bằng dump](#phương-án-1--khôi-phục-nhanh-bằng-dump-khuyến-nghị)
  - [Phương án 2: Tạo database trống](#phương-án-2--tạo-database-trống)
  - [Phương án 3: Tạo cấu trúc và khôi phục dữ liệu theo từng bước](#phương-án-3--tạo-cấu-trúc-và-khôi-phục-dữ-liệu-theo-từng-bước)
- [6. Đăng nhập và sử dụng](#6-đăng-nhập-và-sử-dụng)
- [7. Cấu trúc thư mục](#7-cấu-trúc-thư-mục)
- [8. Cách hoạt động của AI](#8-cách-hoạt-động-của-ai)
- [9. Khắc phục lỗi thường gặp](#9-khắc-phục-lỗi-thường-gặp)
- [10. Bảo mật, sao lưu và vận hành](#10-bảo-mật-sao-lưu-và-vận-hành)
- [11. Thông tin chưa thể xác minh](#11-thông-tin-chưa-thể-xác-minh)

---

## 1. Thông tin dự án

- **Tên hệ thống:** SALES AI
- **Tên đề tài:** Xây dựng hệ thống website quản lý bán hàng và dự báo nhu cầu sản phẩm bằng trí tuệ nhân tạo
- **Tác giả/maintainer ghi trong source:** Phạm Huỳnh Nhật Ý
- **MSSV ghi trong README trước:** 22050004
- **Mục đích:** Đồ án tốt nghiệp
- **URL chạy cục bộ:** `http://localhost/sales_ai/`
- **Trang đăng nhập:** `http://localhost/sales_ai/login.php`

Hệ thống phân tách dữ liệu theo `store_id`. Tài khoản cửa hàng chỉ được thao tác trong phạm vi cửa hàng được gán; tài khoản `super_admin` dùng cho các chức năng quản trị gốc.

---

## 2. Công nghệ sử dụng

Các công nghệ được xác minh trực tiếp từ mã nguồn và tài liệu trong repository:

- **Backend:** PHP, sử dụng PDO và `pdo_mysql` để kết nối MariaDB/MySQL.
- **Frontend:** HTML, CSS, JavaScript thuần và các thư viện JavaScript được lưu trong `assets/`.
- **Cơ sở dữ liệu:** MySQL hoặc MariaDB, database mặc định là `sales_ai_db`.
- **Định dạng dữ liệu:** JSON được sử dụng cho dữ liệu công thức và trao đổi dữ liệu với chương trình AI.
- **AI và xử lý dữ liệu:** Python với `scikit-learn`; mô hình ứng viên gồm `RandomForestRegressor`, `MovingAverage7` và `WeeklySeasonal7`.
- **Mã vạch:** ZXing và JsBarcode được tích hợp trong `assets/vendor/`.
- **Môi trường triển khai được hướng dẫn:** Windows, XAMPP, Apache và MariaDB/MySQL.

File `package.json` hiện chỉ khai báo SDK JavaScript của Anthropic; SDK này không phải thành phần được dùng trong luồng dự báo nhu cầu hiện tại. Không nên hiểu hệ thống dự báo là gọi một dịch vụ AI bên ngoài.

---

## 3. Chức năng chính

### 3.1. Tài khoản và phân quyền

- Đăng nhập, đăng xuất và kiểm soát phiên làm việc.
- Vai trò `super_admin`, `store_admin`, `manager` và `employee`.
- Quản lý người dùng theo cửa hàng.
- Đổi mật khẩu và thiết lập PIN khóa phiên.
- Khóa màn hình phiên, ghi nhận sự kiện đăng nhập và hoạt động quản trị.
- Quản lý hồ sơ, thông báo và yêu cầu cập nhật hồ sơ.

### 3.2. Quản lý cửa hàng

- Tạo và quản lý cửa hàng bằng tài khoản quản trị gốc.
- Chọn lĩnh vực kinh doanh như cà phê/đồ uống, nhà hàng, quán ăn, tạp hóa, vật liệu xây dựng hoặc lĩnh vực khác.
- Cấu hình thông tin cửa hàng và thiết lập thanh toán chuyển khoản.
- Phân tách dữ liệu giữa các cửa hàng bằng `store_id`.

### 3.3. Quản lý hàng hóa

- Quản lý danh mục.
- Quản lý sản phẩm, giá bán, đơn vị, tồn kho tối thiểu và trạng thái kinh doanh.
- Hỗ trợ các loại hàng như hàng hóa, nguyên liệu, sản phẩm pha chế, topping và bao bì.
- Quản lý mã vạch và tìm kiếm/quét mã vạch.
- Tải ảnh sản phẩm và ảnh đại diện.
- Khai báo công thức cho sản phẩm pha chế thông qua dữ liệu JSON đã được kiểm tra.

### 3.4. Bán hàng và thanh toán

- Bán hàng tại POS.
- Tìm kiếm sản phẩm, lọc theo danh mục và quản lý giỏ hàng.
- Thêm khách hàng nhanh trong quá trình bán hàng.
- Thanh toán tiền mặt hoặc chuyển khoản theo cấu hình cửa hàng.
- Ghi nhận đơn hàng, trạng thái thanh toán và trạng thái hoàn tất.
- Xem lịch sử hóa đơn, xem chi tiết và in lại hóa đơn.
- Hỗ trợ mã vạch trong quy trình tìm sản phẩm/bán hàng.

### 3.5. Nhập hàng và kho

- Quản lý nhà cung cấp.
- Tạo và theo dõi phiếu nhập hàng.
- Theo dõi tồn kho theo cửa hàng.
- Điều chỉnh tồn kho theo quyền được cấp.
- Xem lịch sử giao dịch kho.
- Hiển thị sản phẩm đạt hoặc thấp hơn mức tồn tối thiểu.
- Xem đề xuất bổ sung hàng dựa trên dữ liệu bán hàng và dự báo đã lưu.

### 3.6. Dashboard, báo cáo và đề xuất

- Dashboard tổng quan doanh thu, số đơn, số lượng đã bán và tồn kho.
- Thống kê doanh thu theo khoảng ngày.
- Xem sản phẩm bán chạy.
- Xuất báo cáo doanh thu dạng CSV.
- Hiển thị nhận xét và đề xuất nghiệp vụ dựa trên số liệu đơn hàng, doanh thu và tồn kho.
- Gợi ý sản phẩm trong màn hình bán hàng dựa trên xu hướng bán, lịch sử mua của khách, sản phẩm mua cùng và dự báo đã lưu.

### 3.7. Dự báo nhu cầu

Trang `forecasts.php` cho phép tài khoản `store_admin` hoặc `manager` chọn sản phẩm và chạy dự báo. Kết quả là dự báo ngắn hạn để tham khảo, không phải cam kết về nhu cầu thị trường hoặc độ chính xác thương mại.

---

## 4. Yêu cầu môi trường

### 4.1. Môi trường đã được xác định từ dump

Phần đầu file [`database/sales_ai_db.sql`](database/sales_ai_db.sql) ghi nhận môi trường tạo dump:

- PHP: `8.5.12`
- MariaDB: `10.11.16`
- Máy chủ database trong dump: `127.0.0.1`
- Charset kết nối trong dump: `utf8mb4`

Đây là thông tin của môi trường đã xuất dump, không phải kết quả kiểm thử mọi phiên bản khác. Source có tài liệu cài đặt tham chiếu PHP 8.2+, MySQL 8.0+ hoặc MariaDB tương thích, nhưng README này không tuyên bố một phiên bản tối thiểu đã được kiểm thử toàn diện.

### 4.2. Thành phần cần có

- Windows và XAMPP.
- Apache.
- MySQL/MariaDB.
- PHP có PDO, `pdo_mysql`, `mbstring`, `openssl` và các extension chuẩn cần cho ứng dụng.
- Trình duyệt hiện đại có JavaScript.
- Python và `scikit-learn` chỉ cần khi chạy luồng dự báo Python.
- PHP phải cho phép `proc_open` nếu sử dụng nút chạy AI Python tự động.

---

## 5. Cài đặt trên Windows bằng XAMPP

### Quy tắc chung trước khi cài

- Sao lưu database và thư mục `uploads/` trước khi thay source hoặc chạy SQL.
- Không import SQL vào database đang có dữ liệu cần giữ lại.
- Chỉ chọn **một** trong ba phương án dưới đây.
- Không import `database/sales_ai_db.sql` rồi tiếp tục import lại bộ `00–05` trên cùng database.
- Không chạy các migration lịch sử trong `database/legacy_upgrades/` khi cài mới. Đây là tài liệu nâng cấp cũ để đối chiếu, không phải quy trình cài đặt mới.

### Phương án 1 – Khôi phục nhanh bằng dump (khuyến nghị)

> **Khuyến nghị cho người cần xem hệ thống nhanh**, với điều kiện đã có file dump và chấp nhận sử dụng dữ liệu được xuất sẵn.

#### Bước 1: Cài và khởi động XAMPP

1. Cài XAMPP trên Windows.
2. Mở XAMPP Control Panel.
3. Khởi động **Apache** và **MySQL**.
4. Kiểm tra:

   ```text
   http://localhost/
   http://localhost/phpmyadmin/
   ```

#### Bước 2: Đặt source vào htdocs

Giải nén source vào:

```text
C:\xampp\htdocs\sales_ai
```

Sau khi giải nén, file chính phải nằm trực tiếp trong thư mục dự án, ví dụ:

```text
C:\xampp\htdocs\sales_ai\sales.php
C:\xampp\htdocs\sales_ai\login.php
C:\xampp\htdocs\sales_ai\includes\database.php
```

Không để sai cấp như `C:\xampp\htdocs\sales_ai\sales_ai\sales.php`.

#### Bước 3: Tạo database

1. Mở `http://localhost/phpmyadmin/`.
2. Tạo database có tên:

   ```text
   sales_ai_db
   ```

3. Chọn charset/collation:

   ```text
   utf8mb4 / utf8mb4_unicode_ci
   ```

File `database/install_fresh/00_TAO_DATABASE.sql` cũng tạo database với đúng tên và cấu hình trên.

#### Bước 4: Import dump đầy đủ

1. Chọn database `sales_ai_db` trong phpMyAdmin.
2. Chọn **Import**.
3. Chọn file:

   ```text
   database/sales_ai_db.sql
   ```

4. Thực hiện import và chờ thông báo thành công.
5. Kiểm tra database có các bảng như `users`, `stores`, `products`, `sales_orders`, `purchase_orders`, `inventory_transactions`, `forecasts` và các bảng hỗ trợ khác.

Đây là file dump đầy đủ gồm cấu trúc bảng và dữ liệu được xuất tại thời điểm tạo dump. Không import thêm bộ SQL `00–05` sau bước này.

Nếu phpMyAdmin báo file quá lớn, có thể dùng MySQL/MariaDB command line:

```bat
C:\xampp\mysql\bin\mysql.exe -u root -p sales_ai_db < C:\duong-dan\sales_ai_db.sql
```

Với cấu hình XAMPP mặc định không đặt mật khẩu cho `root`, có thể bỏ `-p`; chỉ thực hiện khi chính máy cài đặt đang dùng đúng cấu hình đó. Không dùng lệnh này trên database chứa dữ liệu cần giữ lại.

#### Bước 5: Kiểm tra cấu hình kết nối

Mã nguồn đọc cấu hình trong [`includes/database.php`](includes/database.php) theo thứ tự:

| Biến môi trường | Giá trị mặc định |
|---|---|
| `SALES_DB_HOST` | `127.0.0.1` |
| `SALES_DB_PORT` | `3306` |
| `SALES_DB_NAME` | `sales_ai_db` |
| `SALES_DB_USER` | `root` |
| `SALES_DB_PASSWORD` | Chuỗi rỗng nếu chưa đặt biến |

Nếu dùng cấu hình XAMPP mặc định, thường chỉ cần bảo đảm MySQL đang chạy. Nếu database có mật khẩu hoặc port khác, đặt các biến môi trường tương ứng trước khi khởi động Apache. Không ghi mật khẩu thật vào source hoặc README.

#### Bước 6: Tài khoản đăng nhập

Với file dump `database/sales_ai_db.sql`, tài khoản quản trị được cung cấp là:

```text
Tên đăng nhập: rootadmin
Mật khẩu: Admin123456@
Khóa pin: 2707
Vai trò: super_admin
```

File tài khoản mẫu bổ sung hiện có tại:

```text
database/TAI_KHOAN_MAU_SALES_AI_GD2.txt
```

File TXT tự ghi chỉ dùng với `database/seed_demo_phase2.sql`. File seed này không có trong source hiện tại, vì vậy các tài khoản trong TXT chỉ sử dụng khi đã có đúng bản seed đi kèm.

#### Bước 7: Truy cập hệ thống

Mở:

```text
http://localhost/sales_ai/
```

Hoặc mở trực tiếp:

```text
http://localhost/sales_ai/login.php
```

Đăng nhập bằng tài khoản đã được xác nhận phù hợp với bản database đang import.

#### Bước 8: Kiểm tra sau cài đặt

Kiểm tra theo thứ tự:

1. Đăng nhập thành công.
2. Dashboard hiển thị dữ liệu từ database.
3. Danh sách sản phẩm và danh mục hiển thị.
4. Danh sách khách hàng và nhà cung cấp hiển thị.
5. Màn hình bán hàng mở được.
6. Tồn kho và lịch sử giao dịch kho hiển thị.
7. Báo cáo doanh thu mở được.
8. Trang dự báo mở được.
9. Nếu chạy AI Python, kiểm tra Python và `scikit-learn` theo [mục 8](#8-cách-hoạt-động-của-ai).

Không tạo đơn hàng hoặc sửa tồn kho chỉ để kiểm tra trên database bàn giao nếu dữ liệu đó cần được giữ nguyên.

### Phương án 2 – Tạo database trống

Phương án này tạo cấu trúc mới, **không có cửa hàng, tài khoản, sản phẩm, đơn hàng hoặc dữ liệu mẫu**.

1. Mở phpMyAdmin hoặc công cụ MySQL/MariaDB.
2. Chạy lần lượt các file sau:

   | Thứ tự | File | Nội dung |
   |---:|---|---|
   | 1 | [`00_TAO_DATABASE.sql`](database/install_fresh/00_TAO_DATABASE.sql) | Tạo và chọn `sales_ai_db` |
   | 2 | [`01_NGHIEP_VU_11_BANG.sql`](database/install_fresh/01_NGHIEP_VU_11_BANG.sql) | Tạo các bảng nghiệp vụ ban đầu |
   | 3 | [`02_DA_CUA_HANG_VA_NHAT_KY.sql`](database/install_fresh/02_DA_CUA_HANG_VA_NHAT_KY.sql) | Bổ sung cửa hàng, nhật ký và tác vụ sao lưu/khôi phục |
   | 4 | [`03_HO_SO_BAO_MAT_THONG_BAO.sql`](database/install_fresh/03_HO_SO_BAO_MAT_THONG_BAO.sql) | Bổ sung hồ sơ, bảo mật và thông báo |
   | 5 | [`04_CAI_DAT_THANH_TOAN_HOA_DON.sql`](database/install_fresh/04_CAI_DAT_THANH_TOAN_HOA_DON.sql) | Bổ sung thanh toán cửa hàng và cấu trúc hóa đơn |

3. Chạy [`KIEM_TRA_SO_BANG.sql`](database/install_fresh/KIEM_TRA_SO_BANG.sql) để xem số bảng, số cột và danh sách bảng.
4. Tạo tài khoản `super_admin` bằng terminal; lệnh sẽ yêu cầu nhập mật khẩu, không có mật khẩu mặc định:

   ```bat
   cd C:\xampp\htdocs\sales_ai
   C:\xampp\php\php.exe tools\create_super_admin.php rootadmin "Quản trị hệ thống"
   ```

5. Truy cập `http://localhost/sales_ai/login.php`, đăng nhập, thiết lập PIN và tạo cửa hàng/tài khoản theo giao diện quản trị.

Không chạy file `05_INSERT_DU_LIEU_HIEN_TAI.sql` trong phương án database trống.

### Phương án 3 – Tạo cấu trúc và khôi phục dữ liệu theo từng bước

Phương án này tách riêng việc tạo cấu trúc và nạp dữ liệu hiện tại.

1. Chạy lần lượt `00`, `01`, `02`, `03`, `04` như trong phương án 2.
2. Chạy tiếp [`05_INSERT_DU_LIEU_HIEN_TAI.sql`](database/install_fresh/05_INSERT_DU_LIEU_HIEN_TAI.sql).
3. Chạy `KIEM_TRA_SO_BANG.sql`.
4. Kiểm tra các bảng và dữ liệu sau khi import.

File `05_INSERT_DU_LIEU_HIEN_TAI.sql` chỉ chứa các lệnh `INSERT` cho dữ liệu hiện tại; file này không thay thế các bước tạo cấu trúc. Không chạy file 05 trước khi tạo đủ bảng và không chạy đồng thời với `database/sales_ai_db.sql`.

Bộ file nén [`database/sales_ai_sql_rong_theo_thu_tu_00_05.zip`](database/sales_ai_sql_rong_theo_thu_tu_00_05.zip) chứa các file SQL theo bộ tách bước. Có thể dùng ZIP để bàn giao, nhưng vẫn phải giữ đúng thứ tự import.

### So sánh ba phương án

| Phương án | Kết quả | Có dữ liệu sẵn | Dùng khi |
|---|---|---:|---|
| 1. Dump đầy đủ | Khôi phục trực tiếp cấu trúc và dữ liệu từ một file | Có | Muốn cài nhanh, trải nghiệm bản đã xuất |
| 2. Database trống | Chỉ tạo cấu trúc | Không | Muốn tự tạo cửa hàng và tài khoản mới |
| 3. SQL tách bước | Tạo cấu trúc rồi nạp dữ liệu bằng file 05 | Có | Muốn kiểm soát riêng bước cấu trúc và dữ liệu |

---

## 6. Đăng nhập và sử dụng

### 6.1. Đăng nhập lần đầu

1. Mở `http://localhost/sales_ai/login.php`.
2. Nhập tên đăng nhập và mật khẩu đã được cấp cho đúng database.
3. Nếu hệ thống yêu cầu, đổi mật khẩu tạm thời.
4. Thiết lập PIN để khóa/mở khóa phiên làm việc.
5. Sau khi đăng nhập, tài khoản cửa hàng đi đến Dashboard; tài khoản `super_admin` đi đến khu vực quản trị gốc.

### 6.2. Quy trình sử dụng cơ bản

1. **Thiết lập cửa hàng và tài khoản:** `super_admin` tạo cửa hàng, chọn lĩnh vực và tạo tài khoản có vai trò phù hợp.
2. **Thiết lập danh mục:** chủ cửa hàng chọn hoặc thêm danh mục trước khi đưa sản phẩm vào bán.
3. **Khai báo sản phẩm:** nhập tên, danh mục, loại hàng, đơn vị, giá, tồn kho tối thiểu, mã vạch và ảnh nếu cần.
4. **Khai báo nguyên liệu/công thức:** với sản phẩm pha chế, khai báo thành phần theo công thức JSON được hệ thống kiểm tra.
5. **Khai báo nhà cung cấp:** thêm thông tin nhà cung cấp để sử dụng trong phiếu nhập.
6. **Nhập hàng:** tạo phiếu nhập, chọn nhà cung cấp và sản phẩm, sau đó kiểm tra tồn kho.
7. **Bán hàng tại POS:** chọn sản phẩm, thêm vào giỏ, chọn khách hàng nếu có và thực hiện thanh toán.
8. **Theo dõi hóa đơn:** mở lịch sử bán hàng để tra cứu hoặc in lại hóa đơn.
9. **Theo dõi kho:** xem số lượng tồn, giao dịch kho và các sản phẩm đạt mức tồn tối thiểu.
10. **Xem báo cáo:** chọn khoảng ngày trong báo cáo doanh thu, xem số đơn, doanh thu, sản phẩm bán chạy và xuất CSV.
11. **Chạy dự báo:** vào `forecasts.php`, chọn sản phẩm và chạy phương pháp dự báo phù hợp.
12. **Xem đề xuất:** tham khảo số lượng bổ sung và các nhận xét từ báo cáo/dự báo trước khi quyết định nhập hàng.

Các số liệu Dashboard, báo cáo và đề xuất được truy vấn từ MySQL; hệ thống không tạo số liệu giả khi không có kết nối database.

---

## 7. Cấu trúc thư mục

| Thư mục/file | Vai trò |
|---|---|
| `api/` | API xử lý bán hàng, tìm kiếm, người dùng, kho, thanh toán, dự báo và gợi ý |
| `assets/` | CSS, JavaScript, hình ảnh và thư viện frontend/vendor |
| `database/` | Dump database, bộ SQL cài mới, file tài khoản và tài liệu import |
| `includes/` | Kết nối database, phân quyền, session, bảo mật, AI, tiền tệ, ảnh và thành phần dùng chung |
| `tools/` | Công cụ tạo tài khoản, kiểm tra hệ thống, xuất/nhập dữ liệu và chạy AI thủ công |
| `uploads/avatars/` | Ảnh đại diện người dùng; cần quyền ghi khi tải ảnh mới |
| `uploads/products/` | Ảnh sản phẩm theo từng cửa hàng; cần quyền ghi khi tải ảnh mới |
| `backups/` và `backup/` | Các bản lưu/tài liệu backup có trong source; không dùng thay cho quy trình sao lưu vận hành |
| `login.php` | Trang đăng nhập |
| `dashboard.php` | Dashboard tổng quan |
| `sales.php` | Màn hình POS/bán hàng |
| `products.php` | Quản lý sản phẩm |
| `purchases.php` | Quản lý nhập hàng |
| `inventory.php` | Tồn kho và lịch sử giao dịch kho |
| `reports.php` | Báo cáo doanh thu và đề xuất |
| `forecasts.php` | Dự báo nhu cầu |
| `includes/database.php` | Cấu hình và tạo kết nối PDO tới `sales_ai_db` |
| `.htaccess` | Chặn truy cập trực tiếp đến một số thư mục/file nhạy cảm và xử lý lỗi 404 |

Không mở quyền ghi cho toàn bộ `htdocs`. Chỉ cấp quyền cần thiết cho thư mục upload và thư mục tạm AI ngoài web root.

---

## 8. Cách hoạt động của AI

### 8.1. Dữ liệu đầu vào

Luồng dự báo sử dụng dữ liệu bán hàng của đúng cửa hàng và sản phẩm. Các đơn được dùng để tổng hợp là đơn có:

- `order_status = completed`
- `payment_status = paid`
- Dữ liệu lịch sử 180 ngày đến hết ngày hôm qua
- Ngày không phát sinh bán được tính là số lượng 0

Dữ liệu được lọc theo `store_id` ở backend; không nhập `store_id` tùy ý từ trình duyệt để dự báo cho cửa hàng khác.

### 8.2. Các phương pháp thực tế

- **MovingAverage7:** dự báo bằng trung bình của 7 giá trị gần nhất.
- **WeeklySeasonal7:** dùng lượng bán của cùng thứ trong tuần trước.
- **RandomForestRegressor:** mô hình `scikit-learn` sử dụng các đặc trưng trễ 1–7 ngày, trễ 14 ngày, trung bình 7/28 ngày, thứ trong tuần và chỉ báo cuối tuần.

14 ngày cuối được dùng làm tập kiểm tra. Hệ thống chọn mô hình có MAE thấp nhất cho từng sản phẩm; Random Forest chỉ được chọn khi tốt hơn nghiêm ngặt các baseline và đủ điều kiện dữ liệu. Sau khi chọn, hệ thống lưu dự báo 30 ngày vào bảng `forecasts`.

Đây là kết hợp giữa mô hình học máy và phương pháp thống kê nền. Các nhận xét/đề xuất trong báo cáo là quy tắc nghiệp vụ dựa trên doanh thu, tồn kho và xu hướng; không nên gọi toàn bộ các nhận xét đó là kết quả của mô hình học máy.

### 8.3. Chạy AI tự động bằng giao diện

Khi dùng nút dự báo trong `forecasts.php`:

1. PHP lấy cửa hàng từ session đã xác thực.
2. Hệ thống tổng hợp lịch sử 180 ngày cho sản phẩm được chọn.
3. PHP gọi `tools/train_ai_forecasts.py` qua `proc_open`.
4. Kết quả JSON được kiểm tra schema và giới hạn giá trị.
5. Dự báo 30 ngày được lưu trong bảng `forecasts`.

Python mặc định được gọi bằng `py` trên Windows. Nếu Apache không tìm thấy Python, đặt biến `SALES_PYTHON_BIN` tới `python.exe` phù hợp, sau đó khởi động lại Apache.

Cài thư viện:

```bat
cd C:\xampp\htdocs\sales_ai
py -m pip install -r requirements-ai.txt
```

PHP cần `proc_open`. Thư mục tạm AI mặc định nằm ngoài web root trong thư mục tạm hệ điều hành. Có thể đặt `SALES_AI_PRIVATE_DIR` tới một thư mục riêng ngoài `htdocs`; thư mục đó phải có quyền ghi cho tài khoản chạy Apache.

### 8.4. Giới hạn

- Không sử dụng dữ liệu thị trường bên ngoài, thời tiết, khuyến mại hoặc biến cố bất thường.
- Không phải LSTM và không được tuyên bố là hệ thống dự báo chính xác tuyệt đối.
- Dữ liệu demo có thể làm kết quả đánh giá lệch so với hoạt động thật.
- Nếu không có đủ lịch sử bán hợp lệ, hệ thống báo chưa đủ dữ liệu thay vì tự tạo dự báo 0.
- Kết quả chỉ nên dùng để tham khảo và cần được đối chiếu với tồn kho, kế hoạch kinh doanh và tình hình thực tế.

Tài liệu chi tiết về thuật toán: [`THUAT_TOAN_AI.md`](THUAT_TOAN_AI.md). Tài liệu về chạy tự động một nút: [`HUONG_DAN_AI_TU_DONG_MOT_NUT.md`](HUONG_DAN_AI_TU_DONG_MOT_NUT.md).

---

## 9. Khắc phục lỗi thường gặp

### Apache không khởi động

- **Dấu hiệu:** XAMPP báo lỗi khi Start Apache hoặc cổng bị chiếm.
- **Kiểm tra:** xem log Apache trong XAMPP; kiểm tra cổng 80/443 có bị IIS, Skype hoặc dịch vụ khác dùng không.
- **Xử lý:** dừng dịch vụ đang chiếm cổng hoặc cấu hình lại Apache và dùng đúng URL/cổng sau khi thay đổi.

### MySQL/MariaDB không khởi động

- **Dấu hiệu:** không mở được phpMyAdmin hoặc trạng thái MySQL trong XAMPP không chạy.
- **Kiểm tra:** xem log MySQL/MariaDB trong XAMPP và kiểm tra cổng 3306.
- **Xử lý:** giải phóng cổng, khởi động lại dịch vụ theo log. Không tự xóa thư mục dữ liệu để sửa lỗi vì có thể làm mất database.

### Không truy cập được `localhost`

- **Dấu hiệu:** trình duyệt báo không kết nối được.
- **Kiểm tra:** Apache đã chạy chưa; source có nằm trực tiếp trong `C:\xampp\htdocs\sales_ai` chưa.
- **Xử lý:** sửa lại vị trí source và mở `http://localhost/sales_ai/`.

### Lỗi kết nối database

- **Dấu hiệu:** thông báo không thể kết nối cơ sở dữ liệu SALES AI.
- **Kiểm tra:** MySQL đang chạy, database có tên `sales_ai_db`, host/port/user/password có khớp `includes/database.php` và các biến môi trường không.
- **Xử lý:** sửa biến môi trường `SALES_DB_HOST`, `SALES_DB_PORT`, `SALES_DB_NAME`, `SALES_DB_USER`, `SALES_DB_PASSWORD`; khởi động lại Apache sau khi sửa.

### Sai tên database hoặc thiếu bảng/cột

- **Dấu hiệu:** lỗi SQL về database, bảng hoặc cột không tồn tại.
- **Nguyên nhân:** import nhầm database, import thiếu thứ tự, hoặc trộn dump với bộ SQL cài mới.
- **Xử lý:** dùng một phương án cài đặt duy nhất; với database thử nghiệm có thể tạo lại theo đúng thứ tự `00–04`, sau đó chạy kiểm tra bảng. Không làm lại trên database chứa dữ liệu cần giữ.

### Import SQL vượt giới hạn phpMyAdmin

- **Dấu hiệu:** upload bị giới hạn kích thước hoặc timeout.
- **Xử lý:** dùng `C:\xampp\mysql\bin\mysql.exe` như hướng dẫn ở phương án 1, hoặc điều chỉnh giới hạn PHP/phpMyAdmin rồi khởi động lại Apache. Không cắt file SQL tùy tiện.

### Không tải được ảnh sản phẩm/ảnh đại diện

- **Dấu hiệu:** lưu sản phẩm hoặc hồ sơ báo lỗi quyền ghi.
- **Kiểm tra:** `uploads/products/` và `uploads/avatars/` có tồn tại và tài khoản chạy Apache có quyền ghi không.
- **Xử lý:** cấp quyền ghi tối thiểu cho đúng thư mục upload. Ảnh sản phẩm bị giới hạn tối đa 5 MB theo mã nguồn.

### Không đăng nhập được

- **Dấu hiệu:** tên đăng nhập hoặc mật khẩu không chính xác, tài khoản bị vô hiệu hóa hoặc cửa hàng không hợp lệ.
- **Kiểm tra:** tài khoản có tồn tại trong bảng `users`, `status` có hoạt động, `store_id` có trỏ tới cửa hàng hợp lệ và tài khoản có đúng với bản database đã import không.
- **Xử lý:** dùng đúng file tài khoản của đúng bộ dữ liệu; không lấy mật khẩu từ file TXT nếu chưa xác nhận file seed tương ứng. Liên hệ `super_admin` để cấp lại tài khoản khi cần.

### Python hoặc thư viện AI lỗi

- **Dấu hiệu:** không khởi động được Python, không tìm thấy `scikit-learn` hoặc không tạo được file tạm.
- **Kiểm tra:** chạy `py --version`, `py -m pip show scikit-learn`, kiểm tra `proc_open`, `SALES_PYTHON_BIN` và `SALES_AI_PRIVATE_DIR`.
- **Xử lý:** cài thư viện bằng `py -m pip install -r requirements-ai.txt`; dùng đúng Python mà Apache gọi; đặt thư mục tạm ngoài `htdocs` và cấp quyền ghi.

### Dự báo báo chưa đủ dữ liệu

- **Dấu hiệu:** hệ thống không sinh dự báo cho sản phẩm.
- **Nguyên nhân:** không có đủ đơn `completed` và `paid` trong lịch sử 180 ngày hoặc tổng số lượng bán hợp lệ bằng 0.
- **Xử lý:** kiểm tra dữ liệu đơn hàng, sản phẩm và cửa hàng; không tự thay thế bằng số 0 để che giấu thiếu dữ liệu.

---

## 10. Bảo mật, sao lưu và vận hành

- Sao lưu database, source và `uploads/` trước khi nâng cấp hoặc chạy script.
- Không chạy lại bộ cài `00–05` trên database đang hoạt động.
- Không import dump vào database có dữ liệu cần giữ.
- Không trộn `sales_ai_db.sql` với `05_INSERT_DU_LIEU_HIEN_TAI.sql` trong cùng một lần phục hồi.
- Không công khai file SQL chứa dữ liệu người dùng, giao dịch, hash tài khoản hoặc dữ liệu cửa hàng.
- Không công khai [`database/TAI_KHOAN_MAU_SALES_AI_GD2.txt`](database/TAI_KHOAN_MAU_SALES_AI_GD2.txt); file này chứa mật khẩu tạm và cần được quản lý như thông tin nhạy cảm.
- Không đưa mật khẩu database thật, biến môi trường thật hoặc khóa bí mật vào GitHub. Mật khẩu `rootadmin` trong dump là thông tin đăng nhập demo, cần đổi ngay sau lần đăng nhập đầu tiên.
- Không đặt thư mục tạm AI trong `htdocs`.
- Chỉ cấp quyền ghi cho các thư mục cần thiết như `uploads/` và thư mục tạm riêng.
- Không chạy các script trong `tools/` trên dữ liệu thật nếu chưa đọc mục đích và kiểm tra bản sao lưu.
- Không tùy tiện sửa/xóa dữ liệu trực tiếp trong database.
- Dữ liệu demo chỉ phục vụ trình diễn/kiểm thử, không đại diện cho dữ liệu kinh doanh thật.

---

## 11. Thông tin chưa thể xác minh

Các điểm sau chưa thể xác nhận hoàn toàn chỉ từ source hiện tại:

1. Chưa có kiểm thử toàn bộ hành trình thực tế `trình duyệt → Apache → PHP → Python → MySQL` trên một máy XAMPP sạch.
2. File `database/TAI_KHOAN_MAU_SALES_AI_GD2.txt` tham chiếu `database/seed_demo_phase2.sql`, nhưng file seed này không có trong repository hiện tại. Vì vậy không ghi mật khẩu cụ thể vào README và không cam kết mọi tài khoản trong TXT đăng nhập được với `database/sales_ai_db.sql`.
3. Chưa có một phiên bản XAMPP tối thiểu được kiểm thử toàn diện; PHP `8.5.12` và MariaDB `10.11.16` là thông tin được ghi trong header của dump.
4. Độ chính xác dự báo chưa được chứng minh trên dữ liệu kinh doanh dài hạn hoặc dữ liệu ngoài bộ demo.
5. Các file trong `database/legacy_upgrades/` là lịch sử migration; không dùng chúng làm quy trình cài đặt mới nếu chưa có kế hoạch nâng cấp riêng.

Các tài liệu liên quan:

- [`HUONG_DAN_CAI_DAT.md`](HUONG_DAN_CAI_DAT.md)
- [`THUAT_TOAN_AI.md`](THUAT_TOAN_AI.md)
- [`HUONG_DAN_AI_TU_DONG_MOT_NUT.md`](HUONG_DAN_AI_TU_DONG_MOT_NUT.md)
- [`AI_KIEM_THU_VA_GIOI_HAN.md`](AI_KIEM_THU_VA_GIOI_HAN.md)
- [`database/install_fresh/README_IMPORT_TRONG.txt`](database/install_fresh/README_IMPORT_TRONG.txt)
