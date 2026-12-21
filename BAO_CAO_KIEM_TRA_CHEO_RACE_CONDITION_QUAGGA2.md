# BÁO CÁO KIỂM TRA CHÉO RACE CONDITION QUAGGA2

**Ngày:** 2026-12-21  
**Phạm vi:** Kiểm tra độc lập bản sửa race condition hiện tại. Không sửa mã nguồn, không thay đổi database, không commit, không xóa file.

## 1. Bảo toàn hiện trạng

- HEAD: `a5f60055addf99a66a9a4a638bda4e1275496242`
- Working tree có các thay đổi chưa commit từ trước lượt kiểm tra.
- Không có file nào bị sửa, xóa hoặc rollback trong lượt kiểm tra này.
- Các thay đổi hiện tại gồm scanner, CSS, các trang tích hợp và hai báo cáo camera trước đó.

## 2. Phương pháp kiểm tra

Đã thực hiện:

1. Đọc toàn bộ `assets/js/barcode_scanner.js`.
2. Rà soát các điểm tạo scanner và gọi `start()`/`stop()` trong:
   - `products.php`
   - `sales.php`
   - `purchases.php`
   - `inventory.php`
   - `assets/js/quagga2_experimental.js`
   - `assets/js/barcode_search_scanner.js`
3. Mô phỏng Quagga singleton bằng stub JavaScript, có callback `init()` trì hoãn.
4. Chạy các chuỗi phiên A/B và kiểm tra số lần gọi `init`, `start`, `stop`, trạng thái scanner.
5. Không sử dụng camera thật; không đánh dấu PASS cho các mục cần MediaStream vật lý.

## 3. Kết quả kiểm tra Quagga singleton

| Kịch bản | Kết quả | Phân loại | Bằng chứng |
|---|---|---|---|
| START A khi không có phiên khác | PASS | Đọc mã + mô phỏng | A chuyển `STARTING` và chỉ callback hợp lệ được phép gọi `Quagga.start()` |
| START A → STOP A → callback A | PASS một phần | Đọc mã + mô phỏng | Token A hết hạn, callback A không gọi `Quagga.start()` |
| START A → STOP A → START B bằng hai API scanner | PASS một phần | Mô phỏng | Callback A bị bỏ qua, callback B gọi `Quagga.start()` |
| Callback A gọi `Quagga.stop()` nhầm B | **FAIL** | Đọc mã + mô phỏng | `stop()` của API A luôn gọi `global.Quagga.stop()` dù A không còn là `activeScanner` |
| START → STOP → START trên cùng một API khi init pending | **FAIL** | Mô phỏng | `stop()` đặt `restartAfterPending = false`; lời gọi START thứ hai chỉ chờ promise rồi không gọi lại `start()` |
| Hai `Quagga.init()` cùng tồn tại | **FAIL** | Đọc mã + mô phỏng | API B có thể gọi `start()` trong khi init A vẫn pending; không có mutex singleton toàn cục |
| Callback A hoàn tất sau callback B | PASS một phần | Đọc mã | Token của A bị loại bỏ, nhưng việc dọn Quagga trong callback cũ vẫn phụ thuộc `activeScanner` hiện tại và không giải quyết mọi trạng thái singleton |
| INIT thất bại rồi START lại | NOT TESTED đầy đủ | Đọc mã | Có nhánh xử lý lỗi, nhưng chưa chứng minh được bằng camera/Quagga thật sau lỗi bất đồng bộ |
| Camera track ended bất ngờ | PASS một phần | Đọc mã | Track chuyển scanner sang `ERROR`, nhưng không gọi `Quagga.stop()`/giải phóng track tại handler ended |

## 4. Phân tích chi tiết các lỗi còn lại

### 4.1. `stop()` của scanner cũ có thể dừng scanner mới — FAIL

Trong `assets/js/barcode_scanner.js`, `stop()` có logic:

- Nếu API hiện tại là `activeScanner` thì đặt `activeScanner = null`.
- Nhưng sau đó luôn gọi `global.Quagga.stop()`.

Vì Quagga là singleton, chuỗi sau có thể xảy ra:

1. Scanner A đang chạy.
2. Scanner B trở thành `activeScanner` và bắt đầu camera.
3. Callback hoặc thao tác dừng muộn của A gọi `A.stop()`.
4. A không còn active nhưng vẫn gọi `Quagga.stop()`.
5. Camera của B bị dừng.

Mô phỏng stub ghi nhận số lần `Quagga.stop()` tăng từ 1 lên 2 sau khi gọi `a.stop()` trong lúc B đang chạy. Đây là lỗi trực tiếp liên quan đến hiện tượng camera vừa mở đã tự tắt.

**Đề xuất sửa, không thực hiện trong lượt này:** Chỉ scanner đang sở hữu singleton hoặc phiên đang hợp lệ mới được phép gọi `Quagga.stop()`. Cần có ownership token ở cấp module, không chỉ token riêng từng API.

### 4.2. Cùng một scanner không khởi động lại sau STOP khi init pending — FAIL

Chuỗi mô phỏng:

1. Gọi `scanner.start()` → `Quagga.init()` A pending.
2. Gọi `scanner.stop()`.
3. Gọi `scanner.start()` lần nữa trước callback A.
4. Callback A trả về.

Kết quả:

- `init` chỉ được gọi một lần.
- `Quagga.start` không được gọi.
- `scanner.isRunning()` là `false`.

Nguyên nhân: `start()` thấy `pending` và đặt `restartAfterPending = true`, nhưng `stop()` ngay sau đó đặt lại `restartAfterPending = false`. Promise cũ kết thúc mà không khởi động phiên mới.

**Đề xuất sửa, không thực hiện trong lượt này:** Tách yêu cầu dừng phiên cũ khỏi yêu cầu mở phiên mới; dùng request generation/desired state để sau khi init cũ kết thúc, phiên mới được khởi động nếu trạng thái mong muốn vẫn là STARTED.

### 4.3. Có thể tồn tại hai `Quagga.init()` — FAIL

`activeScanner` chỉ dùng để gọi `activeScanner.stop()` khi scanner khác bắt đầu. Tuy nhiên `stop()` không chờ `pending` cũ kết thúc và scanner B vẫn gọi `Quagga.init()` ngay lập tức.

Mô phỏng hai API cho thấy:

- `init: 2`
- Hai callback init tồn tại đồng thời.
- Callback A bị bỏ qua theo generation.
- Callback B gọi `Quagga.start()`.

Việc callback A bị bỏ qua là đúng, nhưng điều kiện “không có hai `Quagga.init()` cùng tồn tại” chưa đạt. Quagga singleton có thể không an toàn khi hai init bất đồng bộ chồng lấn, tùy hành vi nội bộ của phiên bản Quagga2.

**Đề xuất sửa, không thực hiện trong lượt này:** Đưa `pendingInit` và ownership vào phạm vi module dùng chung, bắt buộc mọi scanner chờ cùng một promise cleanup/init trước khi gọi init mới.

### 4.4. Track ended bất ngờ — PASS một phần

Handler track ended chỉ:

- Đổi state sang `ERROR`.
- Đặt `running = false`.
- Hiển thị thông báo.

Handler không gọi `Quagga.stop()` và không thực hiện cleanup chủ động. Track đã ended về mặt MediaStream nên không còn stream hoạt động, nhưng listener, canvas/DOM và trạng thái Quagga có thể vẫn tồn tại tùy implementation.

Đây chưa phải bằng chứng camera tự tắt do race condition, nhưng cần được kiểm tra khi có camera thật.

## 5. Kiểm tra giải phóng tài nguyên

| Hạng mục | Kết quả | Phân loại | Nhận xét |
|---|---|---|---|
| Stop lặp lại nhiều lần không ném lỗi | PASS một phần | Đọc mã | Có `try/catch`, nhưng vẫn có thể gọi singleton stop lặp lại |
| Stream cũ được dừng khi stop | NOT TESTED | Không có MediaStream thật | Mã gọi `Quagga.stop()` và xóa `video.srcObject`, chưa kiểm tra track thật |
| Stream mới không bị stop nhầm | **FAIL** | Mô phỏng | Scanner cũ có thể gọi `Quagga.stop()` lên singleton mới |
| Callback cũ không sửa UI mới | PASS một phần | Đọc mã | `populateCameras` có token; callback init không gọi status khi token cũ, nhưng `stop()` cũ vẫn tác động global Quagga |
| Không có hai MediaStream đồng thời | **FAIL** | Đọc mã + mô phỏng | Có thể có hai `Quagga.init()` pending; chưa có mutex singleton |
| Camera khởi động lại sau dừng bình thường | PASS một phần | Đọc mã | Có thể hoạt động khi init đã hoàn tất; FAIL trong chuỗi stop-start khi init còn pending |
| Không có listener track cũ còn hoạt động | PASS | Đọc mã | `stop()` gỡ listener nếu track và handler tồn tại |

## 6. Kiểm tra các tình huống cạnh tranh

| Tình huống | Kết quả |
|---|---|
| START → STOP → START | **FAIL khi START thứ hai xảy ra trong lúc init đầu pending** |
| START A → STOP A → START B → INIT A callback | PASS về việc A không gọi start; FAIL về ownership stop singleton tổng thể |
| START → đóng modal → mở lại ngay | **FAIL có thể xảy ra** nếu mở lại trước callback init cũ |
| Đổi camera trong lúc init | **FAIL có thể xảy ra** vì listener gọi stop rồi start trong lúc pending, dễ tạo init chồng lấn và không đảm bảo restart |
| STOP nhiều lần liên tiếp | PASS một phần; idempotent ở cấp lỗi nhưng vẫn gọi Quagga singleton nhiều lần |
| INIT thất bại rồi START lại | NOT TESTED đầy đủ |
| Callback cũ trả về sau khi trang chuyển trạng thái | PASS một phần; generation chặn callback, nhưng cleanup global chưa có ownership chắc chắn |
| Camera track ended bất ngờ | PASS một phần; có thông báo và đổi state, chưa cleanup đầy đủ |

## 7. Phân biệt nguồn bằng chứng

### Kiểm tra bằng đọc mã

- Xác nhận token generation được dùng để loại callback cũ.
- Xác nhận `stop()` hiện gọi `Quagga.stop()` vô điều kiện.
- Xác nhận `pending` là biến cục bộ từng scanner, không phải mutex singleton toàn module.
- Xác nhận `restartAfterPending` bị reset bởi `stop()`.
- Xác nhận handler track ended chỉ đổi trạng thái và thông báo.

### Kiểm thử mô phỏng

Stub Quagga đã mô phỏng callback init trì hoãn và ghi số lần gọi `init`, `start`, `stop`:

- Hai scanner A/B: callback A bị loại, B được start.
- A stop muộn sau khi B active: vẫn phát sinh thêm một `Quagga.stop()`.
- Cùng scanner stop-start trong lúc init pending: không phát sinh `Quagga.start()` cho phiên mới.
- Hai scanner có thể tạo hai callback init tồn tại đồng thời.

### Kiểm thử camera thật

**NOT TESTED**:

- Không có quyền camera vật lý trong Chromium headless.
- Chưa đo `MediaStreamTrack.readyState` trên thiết bị thật.
- Chưa kiểm tra video/canvas, số lượng stream, thời gian chạy 60 giây/3 phút hoặc mã vạch thật.

## 8. Kết luận an toàn

Bản sửa hiện tại **CHƯA ĐỦ AN TOÀN để chuyển sang kiểm thử camera thật như một bản đã đạt**.

Lý do chính:

1. Scanner cũ vẫn có thể gọi `Quagga.stop()` và dừng camera của scanner mới.
2. Chuỗi stop-start khi `Quagga.init()` còn pending có thể không mở lại camera.
3. Chưa có mutex/ownership singleton ở cấp module để ngăn hai `Quagga.init()` cùng tồn tại.

Các kiểm tra tĩnh và mô phỏng đã phát hiện lỗi mà kiểm thử headless không thể phát hiện do thiếu camera. Không sửa mã nguồn theo đúng yêu cầu của lượt kiểm tra chéo này.
