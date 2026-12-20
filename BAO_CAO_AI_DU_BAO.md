# Báo cáo hoàn thiện AI dự báo nhu cầu (2026-12-18)

## 1. File đã sửa
- `tools/train_ai_forecasts.py`: MAE + WAPE holdout 14 ngày; Random Forest chỉ thắng nếu MAE **thấp hơn nghiêm ngặt** baseline; bỏ chuỗi toàn 0; ghi `rf_eligible`, `train_days`, `positive_days`.
- `tools/test_ai_model.py`: khớp API mới.
- `api/ai_run.php`: dùng helper Python chung; nếu Python/scikit-learn lỗi thì fallback baseline PHP, **không** gắn nhãn RandomForest.
- `api/forecast_all.php`: chế độ `auto` gọi cùng Python như dự báo đơn lẻ; lưu 30 ngày; không đụng bản ghi `DEMO Moving Average`.
- `api/forecast.php`: GET đọc đúng mô hình đã lưu hôm nay (không chỉ RF).
- `forecasts.php`: hiển thị tên mô hình thật, MAE, khoảng huấn luyện, trạng thái dữ liệu.

## 2. File mới
- `includes/ai_python.php`: gọi Python, kiểm tra JSON, ghi `forecasts`.
- `backups/2026-12-18_ai_forecast/`: sao lưu các file AI trước khi sửa.

## 3. Database
Không đổi schema. Chỉ xóa/ghi lại các dòng `forecasts` cùng `store_id`, `product_id`, `forecast_date` với `model_name` thuộc `RandomForestRegressor` | `MovingAverage7` | `WeeklySeasonal7`. Không biến dữ liệu DEMO thành AI.

## 4. Mô hình thực sự dùng trên dữ liệu cửa hàng 3
Xuất 180 ngày đơn `completed`+`paid` (không gồm hôm nay), holdout 14 ngày cuối.

| Mô hình | Số SP có điểm | MAE trung bình | Median MAE |
|---|---|---|---|
| MovingAverage7 | 199 | 0.0000 | 0.0000 |
| WeeklySeasonal7 | 199 | 0.0000 | 0.0000 |
| RandomForestRegressor | 3 (đủ điều kiện) | 0.2719 | 0.2808 |

- Sản phẩm đủ điều kiện RF (≥70 ngày train, ≥21 ngày dương): **3 / 210**.
- Sản phẩm được chọn RF: **0** (MAE RF kém hơn baseline).
- Sản phẩm dùng baseline: **199** (tất cả MovingAverage7).
- Bỏ qua (không bán / chuỗi không hợp lệ): **11**.

WAPE trên holdout = `None` vì 14 ngày kiểm tra thực tế = 0 với các SP đủ RF (không chia cho 0).

## 5. Kiểm thử đã chạy
- `php -l` các file PHP đã sửa: không lỗi cú pháp.
- `php tools/test_ai_baselines.php`: PASS.
- `python tools/test_ai_model.py`: PASS.
- `train_ai_forecasts.py` trên export MySQL store_id=3: chạy xong, không ghi DB ở bước đánh giá này.

Chưa bấm nút trên Apache/trình duyệt trong phiên này (cần Store Admin/Manager đăng nhập).

## 6. Giới hạn còn lại
- Dữ liệu thưa: hầu hết SP có ít ngày bán; holdout 14 ngày thường toàn 0 nên MAE baseline = 0 và RF không được chọn. Đây là kết quả thật, không hạ ngưỡng.
- Mô hình panel/global RF không triển khai vì RF từng SP đã kém baseline trên holdout thưa; không có bằng chứng lợi ích.
- Fallback PHP khi thiếu Python: đúng tên MovingAverage7/WeeklySeasonal7.
- Gợi ý nhập hàng vẫn là công thức tồn tối thiểu, chưa lead time/MOQ.

## 7. Chạy trên XAMPP
1. Python 3.10+; `py -m pip install -r requirements-ai.txt`
2. Apache: `proc_open` bật; tùy chọn `SALES_PYTHON_BIN`, `SALES_AI_PRIVATE_DIR` (ngoài htdocs), `SALES_AI_TIMEOUT_SECONDS` (hàng loạt nên 180).
3. Đăng nhập Store Admin/Manager cửa hàng đang `active`.
4. `forecasts.php` → chọn SP → Phân tích và dự báo (auto = Python) hoặc Dự báo tất cả mặt hàng.
5. Kết quả 30 ngày lưu bảng `forecasts`; mô hình trên UI phải khớp `model_name` trong DB.
