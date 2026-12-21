# Báo cáo chẩn đoán lỗi khởi động camera Quagga2

**Ngày:** 2026-12-21  
**Phạm vi:** Chẩn đoán Chromium headless, không sửa mã nguồn, không thay đổi database hoặc cấu hình hệ thống.

## 1. Môi trường kiểm tra

- Ứng dụng: SALES AI tại `http://localhost/sales_ai/`
- Trình duyệt: Chromium headless do browser automation cung cấp.
- Profile: profile tạm riêng của công cụ, không phải profile trình duyệt đang đăng nhập của người dùng.
- Phiên đăng nhập cá nhân: không truy cập và không sử dụng.
- Camera vật lý của người dùng: không truy cập.

## 2. Sao lưu trước chẩn đoán

Đã sao lưu trạng thái trước khi chẩn đoán tại:

```text
C:\xampp\tmp\sales_ai_nt\diagnosis_20261221_171453
```

Bản sao lưu gồm:

- `working-tree.diff`
- `status.txt`
- `head.txt`
- `barcode_scanner.js`
- `quagga2_experimental.js`
- `barcode_search_scanner.css`
- `quagga2_experimental.css`
- `products.php`
- `sales.php`
- `purchases.php`

Commit nền được ghi nhận:

```text
a5f60055addf99a66a9a4a638bda4e1275496242
```

## 3. Bằng chứng camera trong Chromium headless

### 3.1. API camera

Kết quả kiểm tra trên trang `login.php`:

```json
{
  "secure": true,
  "mediaDevices": true,
  "getUserMedia": true,
  "enumerateDevices": true,
  "permissions": true
}
```

**Đánh giá:** PASS — môi trường có API camera và đang chạy trong secure context vì dùng `localhost`.

### 3.2. Gọi `getUserMedia`

Đã gọi thử:

```js
navigator.mediaDevices.getUserMedia({
  video: { facingMode: { ideal: 'environment' } },
  audio: false
})
```

Kết quả thực tế:

```json
{
  "ok": false,
  "name": "NotAllowedError",
  "message": "Permission denied"
}
```

**Đánh giá:** FAIL — profile Chromium headless không được cấp quyền sử dụng camera.

### 3.3. Trạng thái quyền camera

Kết quả `navigator.permissions.query({ name: 'camera' })`:

```json
{
  "state": "prompt"
}
```

**Đánh giá:** NOT TESTED — profile đang ở trạng thái cần hỏi quyền, nhưng Chromium headless không hiển thị hoặc không chấp thuận prompt camera trong phiên kiểm tra này.

## 4. Đối chiếu luồng mã nguồn

Các file đã đọc và đối chiếu:

- `assets/js/barcode_scanner.js`
- `assets/js/quagga2_experimental.js`
- `assets/css/barcode_search_scanner.css`
- `assets/css/quagga2_experimental.css`
- `products.php`
- `sales.php`
- `purchases.php`

### 4.1. Điều kiện gọi camera

Trong `assets/js/barcode_scanner.js`, `start()` kiểm tra:

- `navigator.mediaDevices`
- `navigator.mediaDevices.getUserMedia`
- `window.isSecureContext`

Các điều kiện này đều đạt trong headless. Sau đó Quagga2 được khởi tạo bằng `Quagga.init()` với `type: 'LiveStream'`, `target: video.parentElement` và cấu hình video.

### 4.2. Xử lý lỗi

Khi Quagga2 không khởi tạo được, module gọi `cameraError(error)`. Với `NotAllowedError`, thông báo chi tiết dự kiến là:

```text
Không được cấp quyền sử dụng camera.
```

Ảnh chụp giao diện thực tế trước đó hiển thị:

```text
Không thể quét mã vạch.
```

Điều này cho thấy lỗi có thể phát sinh ở một lớp callback/đường khởi tạo không chuyển tiếp được tên lỗi cụ thể, hoặc ảnh được chụp từ một phiên/trạng thái khác. Tuy nhiên, bằng chứng trực tiếp từ headless xác nhận lỗi nền tảng là `NotAllowedError: Permission denied`.

### 4.3. Không phát hiện dấu hiệu API tra cứu gây dừng camera

Trong luồng hiện tại:

- Lookup sản phẩm chỉ được gọi sau khi có mã hợp lệ.
- Cache và `pendingLookups` chống request trùng mã.
- Timeout lookup trả về trạng thái lỗi tra cứu.
- Kết quả không tìm thấy chỉ cập nhật thông báo.
- Callback tra cứu không gọi `BarcodeScanner.stop()`.

Do headless không cấp được camera, các nhánh nhận diện và tra cứu không thể được kiểm chứng thực tế trong phiên này.

## 5. Phân biệt môi trường headless và lỗi mã nguồn

### Đã xác định

1. Chromium headless có `navigator.mediaDevices`.
2. Chromium headless có `getUserMedia`.
3. Context là secure (`isSecureContext === true`).
4. Lời gọi camera bị từ chối với `NotAllowedError: Permission denied`.
5. Quyền camera ở trạng thái `prompt`.

### Chưa thể kết luận

1. Camera vật lý trên trình duyệt chính có hoạt động hay không.
2. Quagga2 có nhận diện liên tục trên camera thật hay không.
3. Video/canvas có đồng bộ đúng khi có MediaStream thật hay không.
4. Có lỗi riêng của driver camera hoặc thiết bị thật hay không.
5. Lỗi `Không thể quét mã vạch.` trên ảnh người dùng có cùng nguyên nhân `NotAllowedError` hay phát sinh từ một lỗi khác.

Kết quả headless **không được dùng làm kết luận rằng camera trên trình duyệt chính của người dùng bị lỗi**.

## 6. Kết quả theo trạng thái nghiệm thu

| Hạng mục | Trạng thái | Bằng chứng |
|---|---|---|
| API `navigator.mediaDevices` tồn tại | PASS | Headless trả về `true` |
| `getUserMedia` tồn tại | PASS | Headless trả về `true` |
| Secure context | PASS | `isSecureContext === true` |
| Quyền camera được cấp | FAIL | `NotAllowedError: Permission denied` |
| Camera vật lý mở được | NOT TESTED | Không truy cập camera vật lý |
| Quagga2 `init/start` trên camera thật | NOT TESTED | Không có MediaStream |
| Quét liên tục 60 giây | NOT TESTED | Không có camera |
| Quét liên tục 3 phút | NOT TESTED | Không có camera |
| Quét mã hợp lệ/không tồn tại | NOT TESTED | Không có camera |
| Tra cứu API khi camera chạy | NOT TESTED | Không có mã nhận diện thực tế |
| Video/canvas trên modal thật | NOT TESTED | Không có MediaStream và chưa đăng nhập |
| Giải phóng stream khi dừng | NOT TESTED | Không tạo được stream |
| Không có hai stream đồng thời | NOT TESTED | Không tạo được stream |

## 7. Các bước xác nhận trên trình duyệt thật

Trên trình duyệt chính đang đăng nhập, cần kiểm tra trực tiếp:

1. Mở `products.php`, `sales.php`, `purchases.php` và `inventory.php`.
2. Cho phép quyền camera khi trình duyệt hỏi.
3. Mở DevTools Console và ghi nhận `error.name`, `error.message` nếu khởi động thất bại; không ghi cookie hoặc token.
4. Kiểm tra `navigator.mediaDevices.enumerateDevices()` và số lượng `videoinput`.
5. Mở scanner, kiểm tra `video.readyState`, `video.videoWidth`, `video.videoHeight`.
6. Kiểm tra các phần tử `video`, `canvas` và `canvas.drawingBuffer` không vượt container.
7. Để camera chạy 60 giây không có mã, sau đó tối thiểu 3 phút.
8. Kiểm tra mã không tồn tại, mã hợp lệ và nhiều mã liên tiếp.
9. Đóng modal hoặc nhấn Dừng, sau đó kiểm tra các track đã ở `readyState === 'ended'`.
10. Chỉ khi có lỗi lặp lại trên trình duyệt thật mới kết luận cần sửa mã nguồn.

## 8. Kết luận

- **Nguyên nhân đã xác định trong môi trường headless:** profile Chromium không được cấp quyền camera; `getUserMedia` trả `NotAllowedError: Permission denied`.
- **Nguyên nhân mã nguồn:** chưa đủ bằng chứng để kết luận scanner Quagga2 có lỗi khởi động trên camera thật.
- **Mức nghiệm thu tổng thể:** NOT TESTED cho chức năng camera thực tế.
- **Không đánh dấu PASS** cho quét camera, nhận diện mã, căn chỉnh video/canvas hoặc giải phóng stream vì các mục này chưa chạy được với MediaStream thật.
- Không chỉnh sửa mã nguồn, database, tài khoản hoặc cấu hình hệ thống trong đợt chẩn đoán này.
