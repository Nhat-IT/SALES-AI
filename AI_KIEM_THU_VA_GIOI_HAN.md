# SALES AI – Kết quả rà soát AI và giới hạn nghiệm thu

## 1. Dự báo nhu cầu
- Dữ liệu huấn luyện: 180 ngày trước ngày hiện tại, chỉ lấy đơn `completed` và `paid`, tổng hợp số lượng theo ngày/sản phẩm. Ngày hiện tại bị loại để tránh dữ liệu chưa đủ ngày.
- Baseline 1: MovingAverage7 (trung bình 7 ngày gần nhất, dự báo đệ quy).
- Baseline 2: WeeklySeasonal7 (lặp lại nhu cầu của cùng thứ trong tuần trước).
- Đánh giá: holdout 14 ngày cuối; MAE = trung bình |dự báo - thực tế| trên 14 ngày. Chọn mô hình có MAE thấp nhất.
- RandomForestRegressor: chỉ thử khi tập huấn luyện có ít nhất 70 ngày và ít nhất 21 ngày có nhu cầu dương; dùng lag 1–7, lag 14, trung bình 7/28 ngày, thứ trong tuần và cờ cuối tuần. Random seed cố định 42.
- Nếu dữ liệu thưa hoặc thư viện scikit-learn không sẵn sàng, mô hình thống kê vẫn là phương án dự phòng. Không được gọi kết quả baseline là Random Forest.
- Kết quả tự động chạy trên website lưu 30 ngày dự báo. Trang xem có thể hiển thị 7/14/30 ngày và đề xuất lượng nhập theo: max(0, ceil(tổng nhu cầu dự báo + tồn tối thiểu - tồn hiện tại)). Đây là gợi ý đơn giản, chưa tính lead time, MOQ, lịch nhập đang về hay hạn sử dụng.

## 2. Gợi ý sản phẩm tại POS
`api/ai_recommend.php` hiện là hệ thống xếp hạng theo luật (rule-based), kết hợp lịch sử mua của khách, sản phẩm thường mua cùng, xu hướng 7/28 ngày và tín hiệu dự báo đã lưu. Đây chưa phải mô hình recommender học máy được huấn luyện. Giao diện nên mô tả đúng là “gợi ý thông minh dựa trên dữ liệu nội bộ”, không báo cáo là ML recommender.

## 3. Kiểm thử đã chạy trong môi trường phát triển
- `php tools/test_ai_baselines.php`: PASS – kiểm tra baseline tuần, tùy chọn moving average và MAE holdout.
- `python tools/test_ai_model.py`: PASS – kiểm tra weekly seasonality, lựa chọn theo MAE, fallback khi dữ liệu thưa, 30 ngày đầu ra và vector đặc trưng.
- Chạy `train_ai_forecasts.py` trên bộ dữ liệu tổng hợp 180 ngày có chu kỳ tuần: PASS – chọn WeeklySeasonal7 với MAE 0.0 và tạo 30 dự báo.
- `python -m py_compile`: PASS.

## 4. Chưa thể xác nhận thay cho nghiệm thu thực tế
Chưa có quyền kết nối MySQL/XAMPP đang chạy của người dùng trong lần kiểm tra này, nên chưa thể xác nhận số liệu lịch sử thực tế, transaction ghi bảng `forecasts`, độ chính xác trên dữ liệu cửa hàng, hay luồng Apache gọi Python trên máy triển khai. Kết quả trên là kiểm thử mã và dữ liệu tổng hợp, không phải bằng chứng mô hình đạt một ngưỡng độ chính xác trên dữ liệu thật.

Để nghiệm thu đồ án, cần xuất tập dữ liệu bán hàng đã ẩn thông tin cá nhân, chạy đánh giá holdout theo từng sản phẩm có đủ lịch sử, báo cáo MAE (nên bổ sung WAPE/SMAPE), so sánh Random Forest với hai baseline, và kiểm tra ít nhất một chu kỳ dự báo trên MySQL thử nghiệm. Cần kiểm tra thêm dữ liệu thiếu ngày, sản phẩm mới, sản phẩm bán gián đoạn, khuyến mãi/mùa vụ và ngoại lệ.
