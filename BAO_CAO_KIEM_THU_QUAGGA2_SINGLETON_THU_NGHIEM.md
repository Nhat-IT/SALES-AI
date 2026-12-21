# BÁO CÁO KIỂM THỬ QUAGGA2 SINGLETON — NÚT THỬ NGHIỆM

**Ngày:** 2026-12-21  
**Phạm vi:** Hoàn thiện singleton Quagga2 cho nút thử nghiệm trên trang sản phẩm. Chưa tích hợp vào scanner nghiệp vụ chính.

## 1. Hiện trạng trước khi sửa

Nút thử nghiệm được xác định là:

- Nút: `#openQuagga2Experimental`
- Trang: `products.php`
- Modal: `#quagga2ExperimentalModal`
- Controller giao diện: `assets/js/quagga2_experimental.js`
- Trước sửa, controller thử nghiệm gọi `BarcodeScanner.create()` từ `assets/js/barcode_scanner.js`, là scanner dùng chung với các luồng nghiệp vụ.

Working tree trước sửa có nhiều thay đổi chưa commit.

- HEAD: `a5f60055addf99a66a9a4a638bda4e1275496242`
- Không sử dụng `git reset --hard` hoặc `git clean -fd`.
- Không thay đổi database.
- Không commit hoặc push.

## 2. Ba lỗi race condition ban đầu

1. **Scanner cũ dừng scanner mới:** `stop()` của scanner cũ có thể gọi `Quagga.stop()` singleton sau khi scanner mới đã trở thành owner.
2. **STOP → START khi init pending:** yêu cầu START mới có thể bị mất nếu STOP xảy ra trong lúc `Quagga.init()` cũ chưa hoàn tất.
3. **Hai `Quagga.init()` đồng thời:** `pending` là biến cục bộ từng instance, không đủ để tuần tự hóa singleton Quagga ở cấp module.

Các lỗi trên đã được tái hiện trong báo cáo kiểm tra chéo trước đó.

## 3. Nguyên nhân kỹ thuật

- Ownership Quagga chỉ được kiểm soát một phần bằng `activeScanner` ở scanner dùng chung.
- `Quagga.init()` không thể bị hủy trực tiếp, nhưng code cũ vẫn cho phép phiên mới gọi init trước khi phiên cũ kết thúc.
- Trạng thái mong muốn STARTED/STOPPED chưa được tách khỏi trạng thái thực tế INITIALIZING/RUNNING.
- Callback cũ có thể hoàn tất sau khi modal hoặc scanner khác đã chuyển trạng thái.

## 4. Kiến trúc quản lý vòng đời mới

Chỉ áp dụng cho nút thử nghiệm, trong file riêng `assets/js/quagga2_experimental_scanner.js`:

- `activeOwner`: owner duy nhất ở cấp module.
- `lifecycleQueue`: Promise queue dùng chung để tuần tự hóa init/start/stop/cleanup.
- `desiredState`: trạng thái mong muốn `STARTED` hoặc `STOPPED`.
- `generation`: loại bỏ yêu cầu cũ khi có thao tác mới.
- Trạng thái thực tế: `IDLE`, `INITIALIZING`, `RUNNING`, `STOPPING`, `ERROR`.
- Token ownership/session dùng để bảo vệ callback init và track.
- Chỉ owner hiện tại được gọi `Quagga.stop()` và cleanup stream.
- Callback cũ không được chỉnh trạng thái hoặc stream của owner mới.
- Track `ended` kiểm tra ownership trước khi xử lý.
- Lookup sản phẩm chỉ cập nhật giao diện, không dừng camera.

## 5. File đã sửa

- `assets/js/quagga2_experimental.js`
  - Chuyển nút thử nghiệm sang `Quagga2ExperimentalScanner` riêng.
  - Không còn dùng `BarcodeScanner.create()` của scanner chính.
  - Giữ nguyên logic nhận diện, xác minh sản phẩm và lookup hiện tại.

- `products.php`
  - Chỉ thêm script scanner thử nghiệm riêng trước controller thử nghiệm:
    - `assets/js/quagga2_experimental_scanner.js`
    - `assets/js/quagga2_experimental.js`
  - Không thay đổi scanner camera sản phẩm nghiệp vụ.

## 6. File đã tạo

- `assets/js/quagga2_experimental_scanner.js`
- `tools/test_quagga2_experimental_singleton.js`
- `BAO_CAO_KIEM_THU_QUAGGA2_SINGLETON_THU_NGHIEM.md`

Không sửa hoặc thay thế scanner chính trong `assets/js/barcode_scanner.js`.

## 7. Backup và khôi phục

Backup được tạo trước khi sửa tại:

`C:/xampp/tmp/sales_ai_quagga2_experimental_backup_20261221_185327`

Backup gồm:

- `git_status.txt`
- `git_head.txt`
- `working_tree.diff`
- `index.diff`
- `files/assets/js/quagga2_experimental.js`
- `files/products.php`
- `files/assets/css/quagga2_experimental.css`
- `RESTORE.txt`

Cách khôi phục: copy các file trong thư mục `files/` về đúng vị trí trong working tree. Các file diff chỉ dùng để đối chiếu, không tự động áp dụng.

## 8. Bộ kiểm thử mock

Bộ test được chạy thực tế bằng:

`node tools/test_quagga2_experimental_singleton.js`

Quagga stub có:

- Callback `init()` trì hoãn.
- Đếm `init`, `start`, `stop`.
- Đo `activeInit` và `maxActiveInit`.
- Mock MediaStreamTrack với `readyState`, listener `ended` và `end()`.
- Kiểm tra owner, trạng thái chạy và ảnh hưởng giữa các instance.

### Kết quả 12 bài kiểm thử

| STT | Tình huống | Kết quả | Bằng chứng |
|---:|---|---|---|
| 1 | A start, A stop, B start | **PASS** | B chạy sau lifecycle queue |
| 2 | A stop muộn khi B đang chạy | **PASS** | A không gọi stop lên owner B |
| 3 | Cùng instance STOP → START khi init pending | **PASS** | Phiên mới init và chạy lại |
| 4 | Hai instance START đồng thời | **PASS** | `maxActiveInit = 1` |
| 5 | Đóng modal khi init pending | **PASS** | Không còn scanner chạy hoặc camera mồ côi |
| 6 | Đổi camera khi init pending | **PASS** | Chỉ phiên mới hợp lệ hoạt động |
| 7 | Gọi stop nhiều lần | **PASS** | Không lỗi, không dừng nhầm owner khác |
| 8 | Init thất bại rồi khởi động lại | **PASS** | Init lần sau phục hồi được |
| 9 | Callback A sau khi B làm owner | **PASS** | Callback A không tác động B |
| 10 | Track A ended khi B hoạt động | **PASS** | B vẫn hoạt động |
| 11 | Cleanup stream cũ khi stream mới chạy | **PASS** | Track cũ ended, track mới được giữ |
| 12 | Kiểm tra toàn bộ init | **PASS** | Không có init đồng thời |

**Tổng:** 12 PASS, 0 FAIL.

## 9. Kiểm tra syntax và phạm vi

- `node --check assets/js/quagga2_experimental_scanner.js`: **PASS**
- `node --check assets/js/quagga2_experimental.js`: **PASS**
- `node --check tools/test_quagga2_experimental_singleton.js`: **PASS**
- `C:/xampp/php/php.exe -l products.php`: **PASS**
- Scanner chính không bị chỉnh thêm trong đợt này.
- Không sửa `sales.php`, `purchases.php`, `inventory.php` cho mục tiêu tích hợp Quagga2.
- Không thay đổi API nghiệp vụ, database, giao dịch hoặc tồn kho.

## 10. Kiểm tra giao diện và camera thật

Đã chạy browser headless tại `http://localhost/sales_ai/`:

- HTTP: 200
- Trang tải được: PASS
- Console errors/warnings: 0
- Request failures: 0

Tuy nhiên browser headless dừng ở trang đăng nhập vì không có phiên đăng nhập. Do đó:

| Hạng mục | Kết quả |
|---|---|
| Mở đúng modal nút thử nghiệm sau đăng nhập | NOT TESTED |
| Camera mở trên thiết bị thật | NOT TESTED |
| Quét liên tục không có mã | NOT TESTED |
| Quét mã không tồn tại | NOT TESTED |
| Lỗi lookup API không dừng camera | NOT TESTED trên camera thật; logic không gọi stop đã được đọc mã |
| Nhấn Dừng | NOT TESTED trên camera thật |
| Đóng/mở modal nhiều lần | NOT TESTED trên camera thật |
| Khung video/canvas không kéo giãn | NOT TESTED trên camera thật |
| Chạy camera 60 giây/3 phút | NOT TESTED |
| Số MediaStream thực tế | NOT TESTED |

Không đánh dấu camera thật PASS khi chỉ có mock hoặc headless.

## 11. Vấn đề còn tồn tại

- Chưa có quyền camera vật lý và phiên đăng nhập để nghiệm thu giao diện nút thử nghiệm trên trình duyệt chính.
- Mock đã PASS toàn bộ race condition, nhưng không thay thế kiểm thử driver, quyền camera, video/canvas và barcode thực tế.
- Các thay đổi cũ trong working tree của scanner chính vẫn được bảo toàn, chưa được tích hợp với kiến trúc thử nghiệm mới.

## 12. Kết luận nghiệm thu

### Race condition mock

**PASS — 12/12 bài kiểm thử.** Ba lỗi race condition ban đầu đều đã được tái hiện và kiểm tra lại trên scanner thử nghiệm riêng:

- Ownership singleton: PASS.
- STOP → START khi init pending: PASS.
- Không có hai `Quagga.init()` đồng thời: PASS.

### Camera thật và nghiệm thu toàn bộ

**CHƯA ĐẠT NGHIỆM THU TỔNG THỂ / NOT TESTED.**

Lý do bắt buộc:

- Camera thật chưa được kiểm tra.
- Nút thử nghiệm sau đăng nhập chưa được thao tác trong browser có quyền camera.
- Các tiêu chí 60 giây, 3 phút, barcode thật và MediaStream thật chưa có bằng chứng.

## 13. Đề xuất tích hợp

Chưa đề xuất tích hợp vào hệ thống chính trong đợt này. Theo yêu cầu, cần chờ kiểm tra và phê duyệt độc lập trên camera thật trước khi xem xét bất kỳ phương án tích hợp nào.

## 14. Tóm tắt kết thúc

- Nút thử nghiệm đã thao tác: `#openQuagga2Experimental` trên `products.php`.
- File sửa: `assets/js/quagga2_experimental.js`, `products.php`.
- File tạo: `assets/js/quagga2_experimental_scanner.js`, `tools/test_quagga2_experimental_singleton.js`, báo cáo này.
- Backup: `C:/xampp/tmp/sales_ai_quagga2_experimental_backup_20261221_185327`.
- Ba lỗi race condition: **PASS trên mock, 3/3**.
- 12 bài kiểm thử: **12/12 PASS**.
- Camera thật: **NOT TESTED**.
- Lỗi mới trong mock/scanner thử nghiệm: không còn sau lần chạy cuối; syntax và test đều PASS.
- Tác động hệ thống chính: không thay đổi scanner chính, không thay đổi database/nghiệp vụ; chỉ thêm module riêng cho nút thử nghiệm.
