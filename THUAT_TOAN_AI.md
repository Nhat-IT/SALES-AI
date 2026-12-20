# SALES AI – Dự báo và gợi ý sản phẩm

**Cơ sở được giữ nguyên:** tài liệu Báo cáo tuần 5–6 sử dụng **trung bình trượt 7 ngày** và **chu kỳ tuần 7 ngày**, chọn theo **MAE trên 14 ngày cuối**. Đề cương cho phép học máy phù hợp với dữ liệu; bản này bổ sung **RandomForestRegressor** bằng Python/scikit-learn như một ứng viên học máy, **không giả nhận đây là LSTM**.

## Dự báo nhu cầu

- Đầu vào: cửa hàng, sản phẩm, các đơn `completed` và `paid`, ngày bán và số lượng, tổng hợp thành chuỗi theo ngày; **ngày không có bán = 0**; sử dụng 180 ngày lịch sử tới hết hôm qua.
- Chia theo thời gian: **14 ngày cuối dùng kiểm tra**, các ngày trước dùng huấn luyện; không xáo trộn ngẫu nhiên, tránh dùng dữ liệu tương lai để dự báo quá khứ.
- Baseline 1: **MovingAverage7** – dự báo từng bước bằng trung bình 7 giá trị gần nhất (dự báo nhiều bước đệ quy).
- Baseline 2: **WeeklySeasonal7** – dùng lượng bán cùng thứ ở tuần trước (đệ quy).
- Ứng viên ML: **RandomForestRegressor**, các đặc trưng trễ 1–7 ngày, trễ 14 ngày, trung bình 7/28 ngày, thứ trong tuần và cuối tuần; chỉ xét nếu lịch sử có đủ quan sát (ít nhất 21 ngày bán khác 0 trong tập train).
- Dự báo 14 ngày trên *holdout* và chọn mô hình có **MAE nhỏ nhất**; sau đó (nếu RF được chọn) fit lại bằng toàn bộ quá khứ và dự báo 30 ngày; lưu `model_name`, `evaluation_metric` và `predicted_quantity` trong bảng `forecasts`.
- Các mô hình được chọn **cho từng sản phẩm**, không đảm bảo Random Forest thắng mọi sản phẩm. Nếu chỉ dùng `forecasts.php`, hai baseline đã hoạt động bằng PHP; muốn đánh giá ứng viên Python và dùng trên website phải chạy chuỗi xuất → train → import.
- Số lượng đề xuất nhập: `max(0, ceil(tổng dự báo + min_stock - stock_quantity))`.

**Giới hạn:** dự báo ngắn hạn không dùng dữ liệu thị trường bên ngoài, không xử lý hàng đang vận chuyển/khuyến mại/biến cố bất thường. Dữ liệu demo có thể làm đánh giá MAE lạc quan hoặc méo mó; không coi là kiểm định thương mại.

## Gợi ý sản phẩm trong bán hàng

- API `api/ai_recommend.php` kiểm tra phiên, vai trò, cửa hàng và khách thuộc cửa hàng.
- Tín hiệu: lượng bán 7 ngày, 28 ngày; tần suất mua của khách trong 180 ngày; các sản phẩm thường được mua chung giỏ; dự báo nhu cầu 7 ngày đã được lưu từ `forecasts` (nếu có).
- Tính điểm kết hợp có trọng số và loại trừ sản phẩm đã ở trong giỏ, hết hàng hoặc ngừng bán. Trả tối đa 6 gợi ý cùng lý do minh bạch.
- Đây là **recommendation scoring** kết hợp xu hướng nội bộ và dữ liệu khách; **chưa phải collaborative filtering được huấn luyện hay xu hướng thị trường ngoài hệ thống**. Mọi truy vấn đều lọc `store_id` ở backend.

## Kiểm thử không cần database

```bat
C:\xampp\php\php.exe tools\test_ai_baselines.php
```

Nếu có Python/scikit-learn, dùng tập dữ liệu JSON xuất từ MySQL để thử train; không đưa mật khẩu database vào Python.
