# SALES AI – Cài đặt nhanh cho GVHD (bản AI / Giai đoạn 2)

## A. Dựng hệ thống mới, cơ sở dữ liệu RỖNG

**Yêu cầu:** XAMPP/PHP 8.2+, MySQL 8.0+ hoặc MariaDB tương thích, bật `pdo_mysql`, `mbstring`, `openssl`, `zlib`, JavaScript trình duyệt. Để sử dụng huấn luyện AI Python cần Python 3.10+ và `scikit-learn`.

1. Giải nén thư mục `sales_ai` vào `C:\xampp\htdocs\sales_ai`.
2. Khởi động Apache và MySQL, vào `http://localhost/phpmyadmin`.
3. Import **đúng một lần**, theo thứ tự các file trong `database/install_fresh`:
   - **00_TAO_DATABASE.sql** – tạo `sales_ai_db`.
   - **01_NGHIEP_VU_11_BANG.sql** – 11 bảng nghiệp vụ ban đầu.
   - **02_DA_CUA_HANG_VA_NHAT_KY.sql** – `store_id`, khóa liên cửa hàng, nhật ký, sao lưu.
   - **03_HO_SO_BAO_MAT_THONG_BAO.sql** – hồ sơ, đăng nhập PIN, thông báo.
   - **04_CAI_DAT_THANH_TOAN_HOA_DON.sql** – thông tin cửa hàng, ngân hàng, đổi tên và hóa đơn.
4. SQL cài mới **không có INSERT**, không tạo sẵn cửa hàng, tài khoản, đơn hàng hoặc dữ liệu mẫu.
5. Tạo **Super Admin** bằng Command Prompt/PowerShell (không có mật khẩu mặc định):

```bat
cd C:\xampp\htdocs\sales_ai
C:\xampp\php\php.exe tools\create_super_admin.php rootadmin "Quản trị hệ thống"
```

Lệnh sẽ hỏi mật khẩu mạnh tại terminal. Đăng nhập `http://localhost/sales_ai/login.php`, thiết lập PIN, rồi tạo cửa hàng/chủ cửa hàng trong **Quản lý cửa hàng**. Lĩnh vực kinh doanh được chọn khi tạo cửa hàng.

Nếu MySQL khác mặc định XAMPP, đặt các biến môi trường `SALES_DB_HOST`, `SALES_DB_PORT`, `SALES_DB_NAME`, `SALES_DB_USER`, `SALES_DB_PASSWORD` trước khi khởi động Apache/CLI. **Không ghi mật khẩu trong file PHP để nộp đồ án.**

## B. Đã có DB từ Giai đoạn 2 V5 và dữ liệu mẫu

- **KHÔNG import** các file trong `database/install_fresh` lên DB đang dùng, **KHÔNG import lại seed**; mã nguồn mới đọc lại cùng cấu trúc hiện hữu.
- Sao lưu DB/MySQL và `uploads/avatars` trước khi thay source. Thay thư mục website và giữ ảnh upload, cập nhật bằng Ctrl+F5.
- AI trong bản này dùng bảng `forecasts` hiện hữu, **không cần migration MySQL mới**.
- Các migration nâng cấp cũ được giữ tại `database/legacy_upgrades` chỉ phục vụ đối chiếu lịch sử; **không chạy khi dựng mới**.

## C. Huấn luyện và tích hợp AI (cửa hàng có dữ liệu)

Các kết quả trên màn hình Dự báo: chọn sản phẩm → chạy dự báo theo MAE 14 ngày → có thể lưu MySQL. Để chạy mô hình học máy Python (không bắt buộc với từng lần dùng giao diện):

```bat
cd C:\xampp\htdocs\sales_ai
py -m pip install -r requirements-ai.txt
mkdir C:\xampp\sales_ai_private
C:\xampp\php\php.exe tools\ai_export.php 1 > C:\xampp\sales_ai_private\sales_history.json
py tools\train_ai_forecasts.py C:\xampp\sales_ai_private\sales_history.json C:\xampp\sales_ai_private\ai_result.json --limit 150
C:\xampp\php\php.exe tools\ai_import.php 1 C:\xampp\sales_ai_private\ai_result.json
```

Thay **`1` bằng `store_id` thật**. Tập tin `sales_history.json` / `ai_result.json` phải được lưu **ngoài htdocs trong triển khai thật** (ví dụ thư mục riêng của quản trị viên), và chỉnh đường dẫn trong lệnh. Không chia sẻ các tập tin này vì có dữ liệu giao dịch. Có thể chọn `--limit 0` để thử tất cả sản phẩm, nhưng xử lý lâu hơn. Kết quả chỉ hợp lệ khi huấn luyện và nhập trong cùng ngày.

Mở `forecasts.php` để xem dự báo, hoặc `sales.php` để xem các gợi ý sản phẩm (lịch sử khách hàng, hay mua cùng, xu hướng bán 7/28 ngày và tín hiệu dự báo đã lưu nếu có).

## D. Phạm vi và an toàn

- Các thống kê và AI dùng dữ liệu `sales_orders` **completed + paid**, lọc bằng `store_id`. Dữ liệu sinh mẫu dùng cho đồ án vẫn là **dữ liệu mô phỏng**, không đại diện cho xu hướng thị trường ngoài hệ thống.
- Sao lưu/khôi phục Root Admin vẫn là **khôi phục chọn lọc bản ghi danh mục/sản phẩm/khách hàng/nhà cung cấp bị mất**, không ghi đè giao dịch đang có.
- In hóa đơn 80 mm trong `receipt.php`, đã có cột **Đơn giá**, **Thành tiền**, **Tổng cộng**, số tiền bằng chữ, thông tin cửa hàng/thu ngân; không in thông tin bàn khi chưa quản lý bàn.
- Module CRUD sản phẩm, nhập hàng, kho và một số trang cũ vẫn còn phần giao diện minh họa. Đừng xác nhận toàn hệ thống đã có CRUD thực nếu chưa kiểm tra luồng ghi MySQL.
- Nhớ nghiệm thu toàn bộ các thay đổi tích lũy **một lần khi người dùng yêu cầu**, có ô ghi chú có thể kéo giãn.

Thông tin thuật toán và đánh giá nằm trong `THUAT_TOAN_AI.md`.
