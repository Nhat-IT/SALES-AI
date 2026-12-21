# BÁO CÁO KHẮC PHỤC CAMERA QUAGGA2 TỰ ĐỘNG TẮT

**Ngày:** 2026-12-21  
**Phạm vi:** Sửa vòng đời scanner Quagga2; không thay đổi database, nghiệp vụ bán hàng, nhập kho hoặc tồn kho.

## 1. Nguyên nhân gốc

Nguyên nhân mã nguồn được xác định là race condition trong vòng đời khởi tạo camera dùng chung:

- `Quagga.init()` chạy bất đồng bộ.
- `stop()` tăng `generation` nhưng callback `init` cũ vẫn có thể hoàn tất sau đó.
- Callback cũ có thể tiếp tục gọi `Quagga.start()` hoặc gọi `Quagga.stop()` khi một modal/scanner mới đã bắt đầu sử dụng Quagga singleton.
- Vì vậy camera có thể bị dừng ngay sau khi giao diện khởi động, đặc biệt khi đóng/mở nhanh, đổi camera hoặc có nhiều scanner trong các modal khác nhau.

Lookup sản phẩm không phải nguyên nhân: callback lookup chỉ cập nhật trạng thái giao diện, không gọi `BarcodeScanner.stop()`.

## 2. Bằng chứng

- Đã rà soát toàn bộ lời gọi `BarcodeScanner`, `Quagga.init`, `Quagga.start`, `Quagga.stop`, modal và `pagehide` trong các trang tích hợp.
- `assets/js/barcode_scanner.js` trước sửa đặt `pending = null` trong `stop()` trong khi lời gọi `Quagga.init()` cũ vẫn còn sống.
- Các scanner trong `products.php`, `sales.php`, `purchases.php` đều dùng cùng Quagga singleton.
- Báo cáo chẩn đoán trước đó xác nhận Chromium headless bị `NotAllowedError: Permission denied`; đó là giới hạn môi trường kiểm tra, không đủ để kết luận camera vật lý bị lỗi.

## 3. File đã sửa

- `assets/js/barcode_scanner.js`

Không sửa database hoặc logic giao dịch.

## 4. Nội dung sửa

- Thêm token phiên và cờ chờ khởi động lại để không tạo hai lần `Quagga.init()` đồng thời.
- Callback `init` cũ tự vô hiệu hóa khi token không còn hợp lệ.
- Callback cũ chỉ được dọn Quagga nếu vẫn thuộc scanner active; không được dừng modal mới.
- Giữ camera chạy độc lập với lookup và callback giao diện.
- Bổ sung log chẩn đoán an toàn, chỉ ghi timestamp, session ID, trạng thái và nguyên nhân; không ghi cookie, mật khẩu hoặc token.
- Bổ sung các mốc `START_REQUESTED`, `QUAGGA_INIT_STARTED`, `QUAGGA_INIT_COMPLETED`, `QUAGGA_START_REQUESTED`, `QUAGGA_START_COMPLETED`, `CAMERA_TRACK_STARTED`, `CAMERA_TRACK_ENDED`, `STOP_REQUESTED`, `STOP_EXECUTED`, `CAMERA_ERROR`.
- Track camera vẫn được theo dõi và giải phóng khi người dùng dừng, đóng modal, rời trang hoặc camera kết thúc.

## 5. Vị trí backup

Đã sao lưu toàn bộ working tree trước sửa tại:

`C:/xampp/tmp/sales_ai_camera_backup_20261221_175629`

Cách khôi phục được ghi trong `RESTORE.txt` và bản diff trạng thái nằm trong thư mục backup. Không sử dụng `git reset --hard` hoặc `git clean -fd`.

## 6. Kết quả kiểm thử

| Hạng mục | Kết quả | Bằng chứng |
|---|---|---|
| JavaScript syntax | PASS | `node --check assets/js/barcode_scanner.js` và `quagga2_experimental.js` |
| PHP syntax | PASS | `C:/xampp/php/php.exe -l` cho `products.php`, `sales.php`, `purchases.php`, `inventory.php` |
| Git whitespace check | PASS | `git diff --check` không báo lỗi |
| Trang ứng dụng tải được | PASS | Browser headless trả HTTP 200 tại `http://localhost/sales_ai/` |
| Console error khi tải trang đăng nhập | PASS | 0 console errors/warnings, 0 request failures |
| Camera chạy 60 giây | NOT TESTED | Headless không có quyền camera vật lý |
| Camera chạy 3 phút | NOT TESTED | Headless không có quyền camera vật lý |
| Không có mã vạch | NOT TESTED | Không có MediaStream thật |
| Mã không tồn tại | NOT TESTED | Không có camera/nhận diện thật |
| Mã hợp lệ | NOT TESTED | Không có camera/nhận diện thật |
| Đóng/mở modal 5 lần | NOT TESTED | Chưa có camera vật lý được cấp quyền |
| Dừng rồi mở lại | NOT TESTED | Chưa có MediaStream thật |
| Không có hai MediaStream | NOT TESTED | Chưa có camera vật lý được cấp quyền |
| Video/canvas không kéo giãn | NOT TESTED | Chưa có MediaStream thật |

## 7. Vấn đề còn tồn tại

- Chưa thể xác nhận nghiệm thu thực tế trên camera vật lý và trình duyệt chính của người dùng.
- Lỗi `NotAllowedError` trong Chromium headless vẫn tồn tại do profile kiểm thử chưa được cấp quyền camera.
- Cần kiểm tra thực tế trên các trang `products.php`, `sales.php`, `purchases.php` và `inventory.php` với quyền camera được cấp để chuyển các mục camera từ NOT TESTED sang PASS/FAIL.

## 8. Kết luận

Đã sửa đúng race condition trong callback khởi tạo Quagga2, là nguyên nhân mã nguồn có thể làm camera mới bị callback phiên cũ dừng nhầm. Các kiểm tra tĩnh và kiểm tra tải trang đều PASS. Các kiểm thử cần camera vật lý được ghi nhận trung thực là NOT TESTED, không đánh dấu PASS khi chưa có MediaStream thật.
