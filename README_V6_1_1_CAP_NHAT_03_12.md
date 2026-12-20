# SALES AI V6.1 – Cập nhật giao diện và nghiệp vụ theo phản hồi 03/12/2026

Bản nguồn này kế thừa toàn bộ V6.1. Không tự xóa dữ liệu, không nạp lại database, không tự xóa nhãn [DEMO].

## Các điểm đã sửa

- `products.php`: đổi nút thành **Lưu sản phẩm**; biểu mẫu đồng đều; mã vạch có ô nhập thủ công/máy quét USB và nút **Quét mã bằng camera** (native BarcodeDetector); tải ảnh JPG/PNG/WebP tối đa 5 MB, xem trước, thay hoặc xóa ảnh; ảnh được lưu vào `uploads/products/<store_id>/` và đường dẫn lưu MySQL; có ảnh thu nhỏ trong danh sách.
- `suppliers.php`: dấu * đỏ tại trường tên nhà cung cấp bắt buộc; đổi nút thành **Lưu nhà cung cấp**. Các trang Danh mục/Khách hàng cũng có nhãn nút đúng nghiệp vụ.
- `sales.php`: giữ nguyên ô tìm kiếm và bộ lọc; chỉ phần lưới sản phẩm cuộn dọc với tối đa **4 hàng ô sản phẩm hiển thị**; hỗ trợ hiển thị ảnh sản phẩm đã tải lên.
- `forecasts.php`: khắc phục trùng class `.ai-panel` với Dashboard gây bố cục ngang, các ô bị dồn; làm lại khung cài đặt, khung chạy toàn bộ, bảng và màn hình nhỏ.
- `reports.php`: nền bảng, ô số liệu, khu vực biểu đồ sáng hơn trong chế độ sáng, không làm mất chế độ tối.
- `purchases.php`: hiển thị **tất cả phiếu chờ xử lý** ở bảng riêng có trạng thái màu vàng và liên kết xử lý; lịch sử đã xử lý riêng. Cho nhập mã NCC/tên nhà cung cấp và mã SP/tên/mã vạch sản phẩm, gợi ý từ MySQL; nhiều dòng hàng vẫn được hỗ trợ. Máy chủ kiểm tra mã, trùng sản phẩm và quyền cửa hàng.
- `inventory.php`: khung chọn/nhập đồng đều, không chồng lấn.
- `store_settings.php`: bấm vào tên danh mục gợi ý ở phần Danh mục gợi ý để thêm trực tiếp vào danh mục thực; tránh tạo trùng, có thể kích hoạt lại danh mục đang ẩn.
- Thông báo cập nhật dạng toast và thông báo lưu thành công ở các trang V6.1 tự ẩn sau **3 giây**; lỗi nhập liệu cần sửa vẫn giữ trên màn hình.

## BẮT BUỘC: nâng cấp cơ sở dữ liệu hiện tại (không xóa dữ liệu)

1. Sao lưu **database** và thư mục mã nguồn hiện tại, đặc biệt `uploads/` và cấu hình riêng.
2. Trong phpMyAdmin, chọn đúng database mà website đang dùng (thường là `sales_ai_db`).
3. Chạy đúng tệp `database/V6_1_1_THEM_ANH_SAN_PHAM.sql` **một lần** (có thể chạy lại vì SQL kiểm tra cột trước khi ALTER). SQL chỉ thêm `products.image_path VARCHAR(255) NULL`; không DROP/TRUNCATE/DELETE/UPDATE dữ liệu.
4. Kiểm tra `SHOW COLUMNS FROM products LIKE 'image_path';` thấy cột vừa thêm.
5. Cập nhật toàn bộ mã nguồn V6.1 trong ZIP vào `C:\xampp\htdocs\sales_ai\`, giữ dữ liệu cũ và thư mục uploads. Cần cho Apache/PHP quyền ghi `uploads/products/`.
6. Nếu muốn tải ảnh đến 5 MB, cấu hình `upload_max_filesize` và `post_max_size` trong php.ini tối thiểu tương ứng **5M và 6M** (khuyến nghị 6M/8M), sau đó khởi động lại Apache.
7. Đăng nhập bằng tài khoản chủ cửa hàng hoặc quản lý và thử tạo/sửa một sản phẩm có ảnh. Ảnh sẽ hiện ở danh sách sản phẩm và màn hình Bán hàng.

**Lưu ý:** Không import `database/install_fresh` hoặc `database/legacy_upgrades/sales_ai_db.sql` vào DB đã có dữ liệu. Không chạy SQL xóa nhãn [DEMO] nếu đã thực hiện ở đợt trước; SQL thêm ảnh hoàn toàn độc lập.

## Lưu ý camera mã vạch

- Máy quét USB hoạt động như bàn phím: đặt con trỏ vào ô Mã vạch / SKU rồi quét.
- Camera yêu cầu người dùng cấp quyền, chạy trên **HTTPS hoặc localhost**; sử dụng trình duyệt hỗ trợ `BarcodeDetector` và định dạng mã vạch. Trình duyệt không hỗ trợ sẽ hiển thị hướng dẫn nhập tay/USB, không tự động gửi ảnh lên máy chủ.
- Mã được quét chỉ điền vào biểu mẫu; phải bấm **Lưu sản phẩm** để ghi MySQL.

## Tình trạng kiểm tra

Đã kiểm tra cú pháp PHP/JavaScript và các bài kiểm tra hàm độc lập có sẵn. **Chưa xác nhận end-to-end trên Apache + MySQL của máy bạn**. Cần nghiệm thu thực tế sau khi triển khai, đặc biệt ảnh sản phẩm, quyền camera, tìm NCC/SP và hoàn tất phiếu nhập.
