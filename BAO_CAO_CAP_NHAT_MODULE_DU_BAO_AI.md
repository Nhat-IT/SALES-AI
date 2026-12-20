# Báo cáo cập nhật module dự báo AI

Ngày: 2026-12-18

## 1. Nguyên nhân giao diện và luồng cũ chưa đáp ứng

- Trang gộp chọn sản phẩm và chạy hàng loạt trong một khu vực; kết quả bulk ghi vào `#aiAllResult` ngay trong form chọn sản phẩm.
- Danh sách sản phẩm đã được truy vấn khi mở trang nhưng combobox chỉ tìm qua `api/product_search.php` khi người dùng gõ, không hiển thị sẵn tên / mã / tồn kho.
- Kết quả một sản phẩm không in rõ tên–mã; khi lỗi thiếu dữ liệu, khu vực kết quả bị ẩn nhưng bảng ngày/biểu đồ cũ có thể còn trong DOM nếu lần chạy trước thành công rồi lần sau fail giữa chừng.
- API `forecast_all.php` trả `success` / `skipped` / `failed` nhưng frontend chỉ vẽ bảng các sản phẩm thành công, không có kết luận/đề xuất đầy đủ, không có thẻ tổng quan và bộ lọc.

## 2. File đã sửa

- `forecasts.php` — bố cục hai khu vực, danh sách sản phẩm tải sẵn, JS chọn sản phẩm từ catalog, bảng hàng loạt + bộ lọc + thẻ tổng quan.
- `api/forecast_all.php` — gắn kết luận/đề xuất, đưa sản phẩm thiếu dữ liệu vào `rows`, thống kê lần chạy hiện tại.
- `api/forecast.php` — thêm `barcode` vào SELECT sản phẩm (không đổi thuật toán).
- Không sửa `includes/ai_forecast.php`, `includes/ai_python.php`, thuật toán MovingAverage7 / WeeklySeasonal7 / RandomForestRegressor, điều kiện huấn luyện, MAE, cache/lock.

## 3. Luồng dự báo một sản phẩm sau chỉnh sửa

1. Mở `forecasts.php`: truy vấn `products` theo `store_id` session, `status=1`; đổ `<select>` và JSON `CATALOG`.
2. Người dùng lọc theo tên / `#id` / barcode hoặc chọn dropdown.
3. Nút «Phân tích và dự báo» chỉ gửi `product_id` đã chọn tới `api/ai_run.php` (method auto) rồi `api/forecast.php`, hoặc POST `forecast.php` khi chọn baseline.
4. Trước khi vẽ kết quả mới: ẩn `#aiResult`, xóa bảng ngày và biểu đồ cũ.
5. Khi thành công: chỉ hiện khu vực A (tên, mã, tồn, mô hình, MAE, khoảng huấn luyện, trạng thái dữ liệu, biểu đồ, bảng 30 ngày, kết luận từ `sales_ai_business_advice`).
6. Khi thiếu dữ liệu / lỗi: `#aiResult` giữ ẩn; không giữ kết quả sản phẩm trước.

## 4. Luồng dự báo hàng loạt sau chỉnh sửa

1. Khu vực B độc lập; nút «Dự báo tất cả mặt hàng» POST `api/forecast_all.php` với CSRF header; `store_id` lấy từ session.
2. API chạy cùng pipeline cũ (Python auto hoặc baseline PHP), lưu forecast như trước.
3. Response lần chạy hiện tại: `success`, `skipped`, `failed`, `rows` (gộp), các `*_count`.
4. Frontend vẽ thẻ tổng quan từ số liệu response, bảng mọi sản phẩm (kể cả thiếu dữ liệu), lọc/tìm trên bản sao `bulkRows` trong bộ nhớ lần chạy.

## 5. Công thức / hàm đề xuất nhập hàng

Tái sử dụng `sales_ai_business_advice()` trong `includes/ai_advice.php`.

Công thức số lượng nên nhập (không âm), khớp logic cũ trên trang:

`suggested_order = max(0, ceil(tổng_nhu_cầu_kỳ + min_stock − stock_quantity))`

Phân loại bảng hàng loạt:

- `reorder` nếu `suggested_order > 0` → Cần nhập hàng.
- `watch` nếu nhu cầu kỳ = 0 hoặc tồn > `2 * nhu cầu + min_stock` → Cần theo dõi.
- `sufficient` các trường hợp còn lại có dự báo hợp lệ → Tồn kho đáp ứng nhu cầu.
- `insufficient` / `failed`: không gán model, MAE, total giả.

Không tạo phiếu nhập, không sửa tồn kho.

## 6. Sản phẩm thiếu dữ liệu

Điều kiện bỏ qua giữ nguyên: chuỗi &lt; 35 ngày hoặc tổng bán 180 ngày ≤ 0.

Sản phẩm vẫn có trong `rows` / bảng: model = null, mae = null, total = null; kết luận «Chưa đủ dữ liệu dự báo»; đề xuất yêu cầu bổ sung dữ liệu bán. Nếu `stock ≤ min_stock` thêm câu cảnh báo tồn kho (không phải kết luận AI).

## 7. Kết quả kiểm thử

| Hạng mục | Loại | Kết quả |
|---|---|---|
| `php -l forecasts.php` | cú pháp | PASS |
| `php -l api/forecast_all.php` | cú pháp | PASS |
| `php -l api/forecast.php` | cú pháp | PASS |
| `store_id` từ `sales_store_id()` trên API | đọc mã | PASS — không lấy store từ body |
| CSRF `X-CSRF-Token` trên forecast_all; CSRF body trên forecast POST / ai_run | đọc mã | PASS |
| Role chỉ `store_admin`,`manager` | đọc mã | PASS |
| Thuật toán forecast / MAE / cache lock | không đụng file | giữ nguyên |
| Mở trang, chọn SP, chạy AI, bulk trên trình duyệt | vận hành thực tế | **CHƯA CHẠY** (không có phiên đăng nhập cửa hàng trong môi trường CLI) |
| Employee không có quyền | vận hành | **CHƯA CHẠY** |
| Cross-store product_id | vận hành | **CHƯA CHẠY** (logic 404 khi `store_id` session ≠ sản phẩm) |
| Dashboard / bán hàng / kho / báo cáo hồi quy | vận hành | **CHƯA CHẠY**; các file đó không sửa |

Không ghi PASS vận hành khi chỉ đọc mã.

## 8. Nội dung chưa kiểm thử được

- Chạy Python `train_ai_forecasts.py` end-to-end trên dữ liệu DEMO.
- Bộ lọc/tìm kiếm trên bảng bulk với dữ liệu thật.
- Ảnh chụp trước/sau trên UI (môi trường CLI không chụp được màn hình đã đăng nhập).
- Tài khoản Employee và cửa hàng thứ hai.

## 9. Xác nhận chức năng khác

Không sửa `sales.php`, nhập hàng, kho, khách hàng, sản phẩm, báo cáo, phân quyền, dashboard. Query forecast luôn `WHERE store_id=?`. Không xóa dữ liệu DEMO, không tạo doanh số giả.

## 10. Ảnh chụp

Không có. Môi trường thực thi là CLI, không có phiên browser đã đăng nhập để chụp UI trước/sau.

## 11. Bổ sung giao diện (2026-12-18, lượt 2)

### File đã sửa thêm
- `forecasts.php` — A nằm trên B trong DOM (kết quả một sản phẩm nằm trong A); nút thu gọn/mở rộng; sticky thead; ô tìm B rộng; nút xem lại đã lưu; bỏ câu «Sản phẩm thiếu dữ liệu vẫn xuất hiện…».
- `api/forecast.php` — GET `view=saved` chỉ đọc `forecasts.forecast_date` (không dùng `period_start` làm ngày tạo), không gọi baseline/Python.
- `api/forecast_all.php` — GET đọc dự báo đã lưu trong ngày theo `store_id` session + `forecast_date=today`, không CSRF vì chỉ đọc, không chạy Python.

### Thu gọn/mở rộng
Nút chevron góc phải tiêu đề, `aria-expanded`, title «Thu gọn khu vực» / «Mở rộng khu vực». Ẩn nội dung bằng `grid-template-rows` 1fr→0fr. Trạng thái lưu `localStorage` (`sales_ai_aiZoneA_collapsed`, `sales_ai_aiZoneB_collapsed`). Độc lập A/B; không xóa kết quả khi thu gọn.

### Cố định tiêu đề bảng
`.ai-tablewrap { overflow:auto; max-height:420px }` và `thead th { position:sticky; top:0; z-index:3; background }` (nền dark theme riêng).

### Xem lại dự báo đã lưu
- Ngày tạo = cột `forecast_date` (ngày chạy), không phải `period_start` (ngày trong horizon).
- A và B ghi cùng bảng `forecasts`; không có cột phân biệt nguồn. Xem lại theo cửa hàng + ngày, chọn mô hình MAE thấp nhất nếu một sản phẩm có nhiều model. Không đổi schema.
- A: «Xem dự báo đã lưu» → GET `api/forecast.php?...&view=saved`.
- B: «Xem dự báo đã lưu trong ngày» → GET `api/forecast_all.php?days=`.

### Kiểm thử lượt 2
| Hạng mục | Loại | Kết quả |
|---|---|---|
| `php -l` forecasts.php, forecast.php, forecast_all.php | cú pháp | PASS |
| A trên B trong DOM; kết quả A nằm trong `#aiZoneA` | đọc mã | đã sắp xếp; **chưa** chạy trên trình duyệt |
| Thu gọn, sticky, search rộng, xem lại đã lưu | vận hành | **CHƯA CHẠY** (không có session đăng nhập CLI) |
