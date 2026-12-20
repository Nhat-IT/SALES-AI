# SALES AI V6.1 — tích hợp MySQL, phiên đăng nhập và quy trình thanh toán

**Nguồn:** `SALES_AI_V6_DU_BAO_NHAN_XET_DE_XUAT_FULL.zip` (giữ lại bản V6 gốc). Bản V6.1 không kèm dump SQL chứa dữ liệu cá nhân.

## Đã triển khai trong mã nguồn

- **Danh mục, Sản phẩm, Khách hàng, Nhà cung cấp:** thay các mảng giả lập bằng truy vấn MySQL `store_id` theo session. Có tạo/sửa/tìm kiếm, ngừng/kích hoạt danh mục–sản phẩm–NCC, xóa khách hàng **chưa từng phát sinh hóa đơn** (quản lý/chủ cửa hàng). Không xóa lịch sử có liên kết.
- **Tồn kho:** đọc trực tiếp `products.stock_quantity`; điều chỉnh kiểm kê trong transaction `FOR UPDATE`, có bản ghi `inventory_transactions` và `audit_events`. Tồn ban đầu khi tạo sản phẩm cũng được ghi lịch sử.
- **Nhập hàng:** tạo phiếu `pending` và dòng hàng MySQL; khi **hoàn tất** mới cộng tồn kho và ghi giao dịch nhập trong transaction; không thể hoàn tất hai lần; phiếu hủy không làm thay đổi tồn kho.
- **Bán hàng chuyển khoản:** tạo hóa đơn `unpaid/pending` trước, có mã QR chứa mã đơn riêng. Sau khi **đối chiếu tiền đã vào ngân hàng**, xác nhận tại hóa đơn để chuyển `paid/completed` và trừ kho đúng một lần. Có hủy đơn chờ. Tiền mặt vẫn thanh toán và trừ tồn ngay. Báo cáo chỉ cộng đơn `paid/completed`.
- **Phiên đăng nhập:** cookie chỉ cho phiên trình duyệt; khóa PIN sau 5 phút không hoạt động; **sau 20 phút không có hoạt động xác thực**, hoặc 12 giờ từ lúc đăng nhập, yêu cầu nhập lại mật khẩu thay vì giữ màn hình khóa. Không có API đáng tin cậy nào từ PHP để biết chính xác máy tính vừa tắt, nên trường hợp tắt và bật lại trong dưới 20 phút còn tùy chính sách khôi phục phiên của trình duyệt.
- **Dự báo toàn bộ:** nút dự báo theo lô 20 sản phẩm/lần, dùng MovingAverage7/WeeklySeasonal7 theo MAE trên dữ liệu bán `paid/completed` 180 ngày; không tạo dự báo cho sản phẩm không có đơn bán hợp lệ. Dự báo từng sản phẩm với Python/Random Forest của V6 vẫn được giữ nguyên.
- **Tìm kiếm nhanh:** thanh tìm kiếm toàn cục có thể tìm sản phẩm, khách hàng, hóa đơn và (theo quyền) nhà cung cấp, phiếu nhập từ MySQL; không trộn dữ liệu cửa hàng khác.
- **Thiết lập cửa hàng:** đường dẫn `setup.php` cũ không còn thông báo lưu thử, mà chuyển đến `store_settings.php` đang lưu thật.
- **Giao diện:** dùng hệ thống sidebar/header/footer và phong cách xanh–trắng hiện tại. Các trang nghiệp vụ được thay bằng bảng và biểu mẫu thực, do đó **bố cục chi tiết khác một phần so với V6**.

## Cài đặt trên XAMPP (không xóa dữ liệu)

1. **Sao lưu thư mục `C:\xampp\htdocs\sales_ai` và export MySQL `sales_ai_db` trước.** Giữ riêng `uploads/avatars` và cấu hình biến môi trường.
2. Kiểm tra cấu trúc bằng `database/V6_1_KIEM_TRA.sql` trong phpMyAdmin. **Nếu thiếu `sales_receipt_meta`**, chạy `database/legacy_upgrades/migration_v6_1_receipt_meta_if_missing.sql`. Không chạy lại migration GD2 cũ nếu cột `checkout_token` đã tồn tại.
3. Nếu muốn xóa nhãn `[DEMO]` trên dữ liệu hiện có, sau khi backup chạy **`database/legacy_upgrades/migration_v6_1_remove_demo_labels.sql`**. File chỉ đổi tên hiển thị tại bốn bảng; không sửa số tiền, số lượng, mã giao dịch hoặc nhật ký.
4. Giải nén ZIP V6.1 vào `C:\xampp\htdocs\`, bảo đảm đường dẫn là `C:\xampp\htdocs\sales_ai\` và ghi đè file mã nguồn sau khi đã backup. Không nhập lại dump V6; không xóa bảng MySQL đang có.
5. Khởi động Apache và MySQL, kiểm tra `includes/database.php` và biến môi trường `SALES_DB_*`; bật `pdo_mysql` trong PHP XAMPP.
6. Truy cập `http://localhost/sales_ai/login.php` và đăng nhập bằng tài khoản thật.
7. Chạy checklist `NGHIEM_THU_V6_1.md` trên bản sao dữ liệu trước, rồi nghiệm thu lại với người dùng.

## Dữ liệu thử nghiệm không tự trở thành giao dịch thật

Bản dump người dùng cung cấp có **1.134 nhãn `[DEMO]`** ở danh mục (50), sản phẩm (1.050), nhà cung cấp (30) và snapshot tên hàng trong hóa đơn (4). Bỏ nhãn không xác minh nguồn gốc các giao dịch hoặc làm doanh số mẫu thành doanh thu kinh doanh thực. Khi nghiệm thu, nên dùng database thử nghiệm tách biệt hoặc đánh dấu rõ giai đoạn dữ liệu thật bắt đầu.

## Giới hạn trước nghiệm thu

- Đã kiểm tra cú pháp PHP/JS và kiểm thử hàm độc lập, **chưa chạy tích hợp trên Apache–MySQL–Python thực tế** trong môi trường này vì không có driver `pdo_mysql` và máy chủ MySQL.
- Phiếu chuyển khoản `pending` **không giữ trước tồn kho**. Nếu hàng được bán trong lúc chờ đối chiếu, bước xác nhận có thể báo thiếu tồn; không tự đánh dấu đã thanh toán. Cần quy trình xử lý thủ công với khách hàng.
- Màn hình quản trị Root, biểu đồ, nhật ký, gợi ý AI cá nhân và xuất báo cáo giữ chức năng V6 vốn đã đọc MySQL; cần kiểm tra hồi quy trên XAMPP.
- Danh sách nghiệp vụ giới hạn 300–500 dòng/lượt để tránh tải quá nhiều dữ liệu. Tìm kiếm theo từ khóa vẫn lấy trực tiếp từ MySQL; phân trang phía giao diện cho bảng lớn.
- Chưa có xác nhận nghiệm thu V6.1; chỉ bàn giao bản ứng viên để kiểm thử.

## Xuất dữ liệu

Trang Sản phẩm và Danh mục hỗ trợ **Xuất CSV (mở bằng Excel)** từ dữ liệu MySQL đã lọc (tối đa 5.000 bản ghi), có BOM UTF-8 và xử lý giá trị bắt đầu bằng ký tự công thức để hạn chế CSV injection.

## Bản cập nhật V6.1 ngày 03/12/2026

Đã bổ sung ảnh sản phẩm, quét mã vạch bằng camera hỗ trợ, chỉnh form/AI/báo cáo/phiếu nhập/danh mục gợi ý và toast 3 giây. **Đọc `README_V6_1_1_CAP_NHAT_03_12.md` và chạy SQL bổ sung `products.image_path` trước khi triển khai**. Các thay đổi chưa được nghiệm thu thực tế trên XAMPP/MySQL.
