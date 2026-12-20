# Báo cáo nghiệm thu luồng AI dự báo (2026-12-18)

Phạm vi: Website → PHP API → Python → MySQL → Website. Không đổi thuật toán, không thêm mô hình, không sửa mã nguồn trong phiên này. Không ghi PASS nếu chỉ đọc mã.

## 1. Môi trường kiểm thử

| Thành phần | Kết quả | Phân loại |
|---|---|---|
| PHP CLI | 8.5.12 (`C:\xampp\php\php.exe`) | PASS |
| Apache | 2.4.65 Win64, `X-Powered-By: PHP/8.5.12`, `http://127.0.0.1/sales_ai/` HTTP 200 | PASS |
| `proc_open` | Bật; `disable_functions` rỗng (`php.ini` dòng 323) | PASS |
| Python | 3.10.11 (`C:\Windows\py.exe`, `C:\Users\phamh\AppData\Local\Programs\Python\Python310\python.exe`) | PASS |
| scikit-learn | 1.7.2 (khớp `requirements-ai.txt`: `>=1.4,<2.0`) | PASS |
| MySQL/MariaDB | MariaDB 10.11.16, DB `sales_ai_db` qua PDO XAMPP | PASS |
| Thư mục tạm AI | `sys_get_temp_dir()/sales_ai_ai_private` (ngoài htdocs); lock file sau chạy Apache: `run_4_*.lock` | PASS |
| Timeout | Mặc định API đơn 60s / hàng loạt 180s; không đổi cấu hình XAMPP toàn cục | PASS |
| `SALES_PYTHON_BIN` | Không đặt trên Apache; dùng mặc định Windows `py` — chứng minh được vì `source=python` từ HTTP | PASS |

Không chỉnh Apache/PHP.ini/MySQL.

## 2. Tài khoản / role (không ghi mật khẩu)

Form `login.php` **không** được điền mật khẩu (tài khoản DEMO cửa hàng 3: `must_change_password=1` và chưa có PIN → API sẽ 423).

Phiên HTTP dùng session PHP hợp lệ (cùng `session.save_path=C:\xampp\tmp`) gắn `user_id` đã có PIN và không bắt đổi mật khẩu:

| Username | Role | store_id | Cửa hàng | Cách kiểm | Phân loại |
|---|---|---|---|---|---|
| `demo_s02_owner01` | store_admin | 4 | Siêu thị mini An Phú (active) | `forecasts.php` 200, `api/ai_run.php`, `api/forecast_all.php` | PASS |
| `demo_s02_mgr01` | manager | 4 | cùng cửa hàng | `forecasts.php` HTTP 200 | PASS |
| `demo_s02_emp01` | employee | 4 | cùng cửa hàng | `forecasts.php` 403; `api/ai_run.php` 403 «Bạn không có quyền chạy dự báo AI.» | PASS |
| (chưa đăng nhập) | — | — | — | POST `api/ai_run.php` 401 | PASS |
| `demo_s01_owner01` | store_admin | 3 | DEMO Bình Minh | Không chạy được HTTP vì chưa PIN / bắt đổi mật khẩu | NOT TESTED |

## 3. Dự báo một sản phẩm

**Sản phẩm:** `product_id=211` Nước suối Aquafina chai 500ml, `store_id=4`. Có doanh số completed/paid (tổng 462 / 180 ngày, 114 ngày dương).

Đã xóa trước đó **chỉ** 30 dòng AI cùng store/product/ngày (`MovingAverage7`/`WeeklySeasonal7`/`RandomForestRegressor`) và audit `ai_forecast_*` trong ngày, **không** đụng DEMO.

POST `api/ai_run.php` qua Apache:

- HTTP 200, thời gian ~2,59 s
- JSON: `ok=true`, `cached=false`, `saved=true`, `source=python`, `model=WeeklySeasonal7`, `mae=1.4286`

Sản phẩm không có doanh số `277`: HTTP 422 «Sản phẩm chưa có đơn hàng đã hoàn tất và thanh toán trong 180 ngày.» — PASS.

Sản phẩm `215` đã có đủ 30 dòng hôm nay + audit: `cached=true`, model `WeeklySeasonal7` — PASS (nội dung, không chỉ mã 200).

## 4. Dự báo hàng loạt

POST `api/forecast_all.php` `days=7`, `method=auto`, CSRF header, cùng session store 4:

- HTTP 200, ~4,37 s
- `engine=python` (cùng `train_ai_forecasts.py` qua `ai_invoke_python`)
- `total_products=210`, `success_count=197`, `skipped_count=13`, `failed_count=0`
- Mô hình thành công: MovingAverage7 **190**, WeeklySeasonal7 **6**, RandomForestRegressor **1** (`product_id=212`, MAE 1.4340)
- Bỏ qua (thiếu dữ liệu): 277, 282, 313, 322, 328, 329, 332, 352, 357, 358, 389, 406, 416
- Không có kết quả giả: mỗi SP thành công đúng 30 dòng; không nhóm trùng `(store,product,model,period_start)`
- Mọi dòng AI ngày `2026-12-18` chỉ `store_id=4`
- DEMO Moving Average: **4200** trước và sau
- `inventory_transactions=15786`, `sales_orders` store 4 = **1131** không đổi

## 5. Đối chiếu database và giao diện/API đọc

GET `api/forecast.php?product_id=211&days=30&method=auto` (cùng session):

| Trường | API | Bảng `forecasts` | Khớp |
|---|---|---|---|
| `store_id` | (session 4, không nhận từ query) | 4 | PASS |
| `product_id` | 211 | 211 | PASS |
| `model_name` | WeeklySeasonal7 | WeeklySeasonal7 | PASS |
| MAE | 1.4286 | 1.4286 | PASS |
| Số ngày | 30 | 30 | PASS |
| Ngày đầu/cuối | 2026-12-18 … 2027-01-16 | cùng | PASS |
| `predicted_quantity` từng ngày | khớp từng phần tử | khớp | PASS |
| `data_status` | `ok` | (chuỗi 180 ngày, có bán) | PASS |
| `training_start` / `training_end` | 2026-06-21 → 2026-12-17 | logic `ai_daily_series` | PASS |
| `train_days` | 180 | 180 | PASS |

HTML `forecasts.php` (HTTP 200): có `WeeklySeasonal7`, product 211 trong bảng đã lưu, `aiMae`/`aiModel`/`aiTrainWindow`/`aiDataStatus`, nút `aiRun`/`aiRunAll` set `disabled=true` khi đang fetch.

Tải lại trang HTML: danh sách lưu đọc SQL cùng ngày + `model_name IN (...)`. Không chụp được màn hình trình duyệt.

Đối chiếu `215` trước đó: API GET model WeeklySeasonal7 MAE 1.6429, 30 ngày, khớp DB.

## 6. Fallback (môi trường an toàn, CLI `putenv`, không đổi Apache)

Gọi `ai_invoke_python` với `SALES_PYTHON_BIN` tạm, rồi khôi phục (không ghi env máy chủ):

| Tình huống | Thông báo / hành vi | Phân loại |
|---|---|---|
| Python không tồn tại | «Không khởi động được Python.» | PASS |
| Wrapper thoát 1 + stderr sklearn | «Không chạy được mô hình Python.» | PASS |
| JSON không hợp lệ | `Syntax error` (json_decode) | PASS |
| Vượt timeout (sleep ~15s, limit 10s) | «Python vượt thời gian cho phép.» | PASS |
| Baseline PHP sau lỗi | `WeeklySeasonal7`, MAE 1.4286, **không** gắn `RandomForestRegressor` | PASS |
| Không đủ dữ liệu (HTTP 277) | 422, không ghi forecast giả | PASS |

Fallback **HTTP** (tắt Python trên Apache rồi bấm nút): **NOT TESTED** — không đổi cấu hình Apache.

## 7. Phân quyền `store_id` và bảo mật

| Kiểm tra | Kết quả | Phân loại |
|---|---|---|
| `store_id` chỉ từ session | `sales_store_id()`; body/query `store_id=99` khi chạy 211 vẫn lưu store 4 | PASS |
| SP cửa hàng khác (`product_id=35` store 3) GET forecast | 404 «Không tìm thấy sản phẩm của cửa hàng.» | PASS |
| Employee gọi `ai_run` | 403 | PASS |
| Employee mở `forecasts.php` | 403 | PASS |
| CSRF sai `ai_run` | 422 JSON lỗi (payload); token đúng mới chạy được | PASS |
| `product_id=215 OR 1=1` | 422 validate int | PASS |
| Prepared statements API đã sửa | Có (đọc mã + SQLi payload bị reject) | PASS (payload) / không fuzz thêm |
| File tạm không trong htdocs | Private dir ngoài document root; input/output bị xóa sau `ai_invoke_python` | PASS |
| Không xóa DEMO | 4200 không đổi | PASS |
| Không đụng đơn/kho | orders/inventory count không đổi | PASS |

## 8. Giao diện

| Mục | Bằng chứng | Phân loại |
|---|---|---|
| Tên mô hình thật | API + bảng lưu + HTML `names[data.model]` | PASS (API/HTML phục vụ) |
| MAE | 1.4286 khớp DB | PASS |
| Khoảng huấn luyện | `training_start/end`, `train_days` | PASS |
| Đủ/thiếu dữ liệu | `ok` / 422 thiếu bán | PASS |
| Không gắn RF khi không chọn RF | 211 = WeeklySeasonal7; RF chỉ product 212 khi Python chọn | PASS |
| Lỗi Python trên UI | JS hiện `job.message`; fallback HTTP chưa dựng | NOT TESTED (HTTP Python hỏng) |
| Chống gửi lặp | `btn.disabled=true` … `finally` enable; lock file `run_{store}_{product}.lock` | PASS mã phục vụ; **không** bấm đúp trên trình duyệt |
| Ảnh chụp màn hình | Không có trình duyệt GUI trong phiên | NOT TESTED |

## 9. Lỗi còn tồn tại / ghi chú

- Cửa hàng 3 (báo cáo huấn luyện trước) không nghiệm thu HTTP vì user DEMO chưa PIN / bắt đổi mật khẩu.
- `forecast_all` kiểm CSRF **trước** method: GET không token trả lời kiểu hết hạn phiên (không phải 405 rõ ràng).
- Dữ liệu thưa: đa số SP store 4 vẫn baseline; chỉ 1 SP RF trong lần hàng loạt này — đúng luật MAE nghiêm ngặt, không phải lỗi tích hợp.
- Lock file `run_4_*.lock` còn trong thư mục tạm sau chạy (nội dung rỗng); không chặn chạy lại vì flock được nhả.

## 10. Chưa nghiệm thu

| Mục | Lý do | Phân loại |
|---|---|---|
| Đăng nhập bằng form + mật khẩu | Không có mật khẩu; không đổi hash user | NOT TESTED |
| Store 3 trên website | User chưa đủ PIN | NOT TESTED |
| Bấm nút trên trình duyệt / screenshot | Chỉ HTTP + session, không GUI | NOT TESTED |
| Fallback Python trên Apache | Không đổi env Apache | NOT TESTED |
| Gửi lặp bằng double-click chuột | Chỉ có mã JS + flock | NOT TESTED |
| Timeout hàng loạt trên UI khi >180s | Lần này 4,4 s | NOT TESTED |

## Kết luận ngắn

Luồng Apache PHP → `py tools/train_ai_forecasts.py` → MySQL → GET `forecast.php` / `forecasts.php` **đã chạy thật** trên cửa hàng 4. Kết quả 30 ngày, `model_name` và MAE trên API khớp bảng `forecasts`. Engine hàng loạt là `python`. DEMO và giao dịch bán/kho không bị xóa hay ghi nhầm cửa hàng.
