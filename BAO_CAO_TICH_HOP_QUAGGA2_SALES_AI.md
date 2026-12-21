# BÁO CÁO TÍCH HỢP QUAGGA2 SALES AI — STAGING

**Ngày:** 21/12/2026  
**Phạm vi:** Chỉ môi trường staging `C:/xampp/htdocs/sales_ai_staging`  
**Trạng thái production/main:** Không tích hợp, không triển khai  
**Kết luận:** **STAGING ĐẠT KIỂM TRA TỰ ĐỘNG, CHƯA ĐỦ ĐIỀU KIỆN CHẤP NHẬN PRODUCTION**

## 1. Mục tiêu và giới hạn

Mục tiêu là thay thế camera scanner dùng chung trên staging của trang bán hàng và nhập hàng bằng kiến trúc Quagga2 singleton đã kiểm thử, nhưng giữ nguyên API `BarcodeScanner` và callback nghiệp vụ hiện tại.

Các giới hạn được giữ nguyên:

- Không thay đổi database, schema, dữ liệu thật hoặc giao dịch thật.
- Không sửa scanner production/main.
- Không tự động tạo sản phẩm, thêm giỏ hàng, checkout, tạo phiếu nhập, điều chỉnh tồn kho hoặc đổi giá trong scanner.
- Scanner chỉ quản lý vòng đời camera, nhận diện chuỗi mã và gọi callback.
- Tra cứu sản phẩm và nghiệp vụ bán hàng/nhập hàng vẫn nằm ngoài scanner.
- Không dùng ROI/polygon ROI.
- Không commit, push, reset hoặc clean Git.

## 2. Backup và rollback

Backup được tạo trước khi thay đổi staging tại:

```text
C:/xampp/tmp/sales_ai_staging_quagga2_backup_20261221_191006
```

Backup gồm các file staging liên quan, bản sao dependency scanner và thông tin Git state của repository chính. Staging không phải Git repository nên rollback dùng file-level backup.

Rollback staging:

1. Dừng Apache staging nếu cần.
2. Sao chép các file trong thư mục `files/` của backup trở lại:
   `C:/xampp/htdocs/sales_ai_staging/`.
3. Khởi động lại Apache staging.

Không sử dụng `git reset --hard` hoặc `git clean -fd`.

## 3. Thay đổi trong staging

### Đã thay đổi/thêm

- `C:/xampp/htdocs/sales_ai_staging/assets/js/barcode_scanner.js`
  - Dùng controller Quagga2 singleton có ownership, generation, desired state và lifecycle queue.
  - Chỉ cho một instance sở hữu Quagga tại một thời điểm.
  - Serialize các lần `Quagga.init()`.
  - Bỏ qua callback stale sau stop/start hoặc chuyển owner.
  - Cleanup listener, Quagga và camera track khi dừng.
  - Xử lý track `ended`.
  - Giữ adapter tương thích với `BarcodeScanner.create()` và `BarcodeScanner.listenWedge()`.
  - Mapping reader `ean_13` → `ean_reader`, `upc_a` → `upc_reader` để dùng reader chuẩn Quagga2.
  - Khôi phục xử lý độ phân giải và torch button được các trang truyền vào.
  - Cleanup khi `Quagga.init()` ném exception đồng bộ.
- `C:/xampp/htdocs/sales_ai_staging/assets/vendor/quagga2.min.js`
  - Bản vendor Quagga2 được sao chép từ phần thử nghiệm đã có trong repository chính.
- `sales.php`
  - Thêm script Quagga2 trước `barcode_scanner.js`.
  - Giữ nguyên ZXing script để rollback/đối chiếu.
  - Callback vẫn gọi `lookupSaleBarcode(code, true, saleCameraGeneration)`.
- `purchases.php`
  - Thêm script Quagga2 trước `barcode_scanner.js`.
  - Giữ nguyên ZXing script để rollback/đối chiếu.
  - Callback vẫn gọi `addProductByBarcode(code, true, purchaseFormGeneration, purchaseCameraGeneration)`.

### Không thay đổi cho Quagga2

- `products.php`: tiếp tục dùng flow `BarcodeDetector` riêng, không ép chuyển sang Quagga2.
- `inventory.php`: không có camera scanner để tích hợp.
- Database, API nghiệp vụ, cart, stock, pricing, promotion, checkout và transaction logic.
- Scanner production/main trong `C:/xampp/htdocs/sales_ai`.

## 4. Kiến trúc sau tích hợp

```text
sales.php / purchases.php
        |
        | BarcodeScanner.create() và callback nghiệp vụ
        v
staging/assets/js/barcode_scanner.js
        |
        | adapter BarcodeScanner
        v
Quagga2ExperimentalScanner singleton
        |
        | ownership + generation + desiredState + lifecycleQueue
        v
window.Quagga
        |
        v
MediaStream / camera track
```

Scanner trả mã qua `onResult(value, format)`. Scanner không gọi API tra cứu và không quyết định thêm sản phẩm hay thay đổi dữ liệu.

## 5. Các lỗi phát hiện và đã khắc phục

Cross-review độc lập phát hiện:

1. Mapping `ean_13_reader`/`upc_a_reader` không chắc tương thích Quagga2.
2. Adapter bỏ qua `resolutionSelect` và `torchButton`.
3. `Quagga.init()` có thể kẹt ở trạng thái `INITIALIZING` nếu ném exception đồng bộ.

Đã sửa trong staging bằng cách:

- Dùng alias reader chuẩn `ean_reader` và `upc_reader`.
- Truyền độ phân giải vào constraints và nối lại torch button với camera track.
- Bao `Quagga.init()` bằng `try/catch`, gọi cleanup và kết thúc Promise khi có exception.

## 6. Kết quả kiểm thử

### 6.1 Syntax

- `assets/js/barcode_scanner.js`: **PASS** với `node --check`.
- `sales.php`: **PASS** với PHP lint.
- `purchases.php`: **PASS** với PHP lint.
- `products.php`: **PASS** với PHP lint.
- `inventory.php`: **PASS** với PHP lint.

### 6.2 Singleton/race-condition mock test

Chạy bộ 12 test singleton trên **chính file scanner staging**:

- A start → A stop → B start: PASS
- A stop muộn không dừng B: PASS
- STOP → START khi init pending: PASS
- Hai instance start đồng thời không init chồng lấn: PASS
- Đóng modal khi init pending: PASS
- Đổi camera khi init pending: PASS
- Stop nhiều lần idempotent: PASS
- Init lỗi rồi khởi động lại: PASS
- Callback stale của A không tác động B: PASS
- Track A ended không ảnh hưởng B: PASS
- Cleanup stream cũ giữ stream mới: PASS
- Toàn bộ init được tuần tự hóa: PASS

**Tổng:** 12 PASS, 0 FAIL.

### 6.3 Apache/HTTP staging

- Cấu hình Apache staging: **PASS** (`httpd.exe -t` báo `Syntax OK`).
- Staging chạy tại `http://127.0.0.1:8081`.
- Asset `assets/vendor/quagga2.min.js`: HTTP 200.
- Asset `assets/js/barcode_scanner.js`: HTTP 200.
- Trang login staging: HTTP 200.
- Các trang nghiệp vụ khi chưa có session: chuyển hướng HTTP 303 về login như thiết kế hiện tại.

### 6.4 Cross-review độc lập

Cross-review chỉ đọc đã xác nhận PASS cho:

- Load order Quagga2 trước scanner.
- Singleton ownership.
- Pending init và lifecycle queue.
- Stale callback isolation.
- Stop/start và track cleanup.
- Tách callback nghiệp vụ khỏi scanner.
- `products.php` và `inventory.php` không bị tác động trực tiếp.

Các vấn đề cross-review đã nêu đều đã được sửa và kiểm thử tự động lại thành công.

## 7. NOT TESTED

Các mục sau **chưa được kiểm thử**, không được đánh dấu PASS:

- Camera vật lý thật.
- Quyền truy cập camera trên trình duyệt thật.
- Decode mã EAN/UPC/Code 128/QR từ hình ảnh thật.
- Nút torch trên thiết bị có đèn flash.
- Thay đổi độ phân giải trên thiết bị camera thật.
- Camera bị ngắt track thật.
- Nhiều camera thật và chuyển camera thật.
- Flow bán hàng và nhập hàng sau đăng nhập bằng browser automation.
- Callback lookup với dữ liệu staging thực tế.
- Giao dịch, tồn kho và database thật.

Môi trường hiện tại không có camera vật lý được cấp cho headless browser. Việc staging chuyển hướng về login cũng không cho phép kiểm tra các modal scanner sau xác thực mà không sử dụng credentials. Không ghi hoặc log credentials.

## 8. Trạng thái repository chính

Repository chính vẫn ở:

```text
HEAD: a5f60055addf99a66a9a4a638bda4e1275496242
Branch: main
```

Các thay đổi chưa commit trước đó vẫn được giữ nguyên. Không có commit, push, reset, clean hoặc thay đổi dữ liệu thật.

## 9. Kết luận an toàn

Tích hợp staging hiện đã đạt các kiểm tra tĩnh, HTTP asset, syntax và mock race-condition. Kiến trúc singleton đã ngăn nhiều `Quagga.init()` chồng lấn, cô lập callback stale và cleanup camera theo ownership.

Tuy nhiên, vì chưa có kiểm thử camera vật lý và chưa kiểm thử flow đã xác thực, **không tuyên bố tích hợp đã được chấp nhận cho production**. Production/main không bị thay đổi trong bước này. Việc chuyển tiếp sang production cần một phiên kiểm thử có camera thật và session staging được cấp quyền, sau đó phải được xem xét/cho phép riêng.
