# SALES AI – TỰ ĐỘNG DỰ BÁO THEO CỬA HÀNG BẰNG MỘT NÚT

## 1. Những gì đã thay đổi trong bản cập nhật

- `forecasts.php`: Khi **Store Admin** hoặc **Manager** chọn sản phẩm và nhấn **Dự báo** ở chế độ **Tốt nhất theo MAE 14 ngày**, trình duyệt gọi `api/ai_run.php` để chạy Python, sau đó gọi `api/forecast.php` để lấy kết quả hiển thị. **Không cần nhập `store_id`** và **không cần chạy CMD cho mỗi lần dự báo**.
- `api/ai_run.php` (mới): lấy `store_id` từ session đã xác thực, kiểm tra sản phẩm thuộc cửa hàng đó, tổng hợp số lượng bán trong 180 ngày từ đơn hàng `completed` + `paid`, chạy chương trình `tools/train_ai_forecasts.py` có sẵn, kiểm tra JSON đầu ra rồi lưu 30 dự báo vào bảng `forecasts` của đúng cửa hàng trong một transaction.
- **Chỉ xử lý một sản phẩm đang chọn**, tránh huấn luyện mọi sản phẩm của nhiều cửa hàng trên một lượt bấm.
- Chống chạy trùng bằng khóa theo `(store_id, product_id)`; khi đã có kết quả hợp lệ được tạo bởi nút AI cùng ngày, hệ thống dùng kết quả đã lưu. Dữ liệu huấn luyện **không tính giao dịch của ngày đang diễn ra**.
- Nếu dữ liệu chưa đủ điều kiện dùng Random Forest, chương trình hiện có có thể chọn `MovingAverage7` hoặc `WeeklySeasonal7` theo MAE; kết quả vẫn được lưu. Nếu không có lịch sử bán hợp lệ trong 180 ngày, hệ thống báo chưa đủ dữ liệu thay vì phát ra dự báo 0 không có căn cứ.
- Khi chọn riêng **Trung bình trượt** hoặc **Chu kỳ tuần**, website tính và tự lưu phương pháp tương ứng qua `api/forecast.php` (không khởi động Python).

## 2. Cài đặt một lần trên máy chủ Windows + XAMPP

1. Sao lưu mã nguồn website và cơ sở dữ liệu hiện đang dùng.
2. Chép đè **hai tệp** từ ZIP cập nhật vào vị trí tương ứng:
   - `sales_ai/forecasts.php`
   - `sales_ai/api/ai_run.php` (tệp mới)
   Các file còn lại trong bản V6 giữ nguyên. **Không cần import SQL hoặc sửa `store_id`.**
3. Cài Python (khuyến nghị 3.10+). Mở CMD **một lần** để cài thư viện:

   ```bat
   cd C:\xampp\htdocs\sales_ai
   py -m pip install -r requirements-ai.txt
   ```

4. Bảo đảm Apache/PHP **có quyền chạy Python**. Mặc định PHP thử gọi `py` trên Windows. Nếu Apache được chạy như dịch vụ hoặc không tìm được `py`, cấu hình biến môi trường máy chủ **`SALES_PYTHON_BIN`** trỏ tới đường dẫn đầy đủ của `python.exe`, ví dụ (chỉ là ví dụ, điều chỉnh theo máy): `C:\Python312\python.exe`. Khởi động lại Apache sau khi đổi biến môi trường.
5. PHP phải cho phép `proc_open` và truy cập được thư mục tạm của hệ điều hành. Nếu cần dùng vị trí riêng, đặt `SALES_AI_PRIVATE_DIR` tới đường dẫn **ngoài `htdocs`**, ví dụ `C:\xampp\sales_ai_private`; thư mục phải được cấp quyền cho tài khoản chạy Apache. `SALES_AI_TIMEOUT_SECONDS` mặc định 60 giây, giới hạn cấu hình 10–120 giây.
6. Mở `http://localhost/sales_ai/forecasts.php`, đăng nhập cửa hàng (Store Admin/Manager), chọn sản phẩm và nhấn **Dự báo**. Kết quả tự hiển thị. Không nhập mã cửa hàng.

## 3. Kiểm tra và các tình huống thường gặp

- **Có dữ liệu nhưng không thấy Random Forest:** chương trình đã kiểm thử MAE trên 14 ngày và có thể chọn thống kê làm mô hình tốt nhất; nếu có dưới 21 ngày bán dương trong tập huấn luyện thì Random Forest chưa được dùng. Không đồng nghĩa lỗi chạy AI.
- **Báo chưa đủ dữ liệu:** cần đơn hàng `completed` và `paid` có sản phẩm đó trong 180 ngày trước hôm nay.
- **Báo không chạy được Python:** kiểm tra `SALES_PYTHON_BIN`, `scikit-learn` đã cài trong đúng môi trường của Python được Apache gọi, và `proc_open` trong cấu hình PHP của Apache.
- **Báo không tạo file tạm:** cấu hình thư mục `SALES_AI_PRIVATE_DIR` ngoài `htdocs` và cấp quyền ghi.
- **Cửa hàng A và B:** dùng `store_id` riêng của phiên đăng nhập, không nhận `store_id` từ client; không thể truyền URL hay JSON để yêu cầu chạy cho cửa hàng khác.
- **Bấm nhiều lần trong ngày:** dự báo hoàn chỉnh đã lưu được dùng lại. Muốn dự báo phản ánh số bán mới trong ngày thì cần thay đổi quy ước dữ liệu lấy ngày hiện tại; phiên bản này dùng dữ liệu tới hết **hôm qua** theo phương pháp huấn luyện V6.

## 4. Ranh giới kiểm thử

Đã kiểm tra cú pháp PHP, JavaScript và chạy chương trình Python trên bộ dữ liệu tổng hợp. Chưa kiểm thử toàn bộ hành trình nút bấm → Apache → Python → MySQL trên máy XAMPP thực tế của người dùng. Cần nghiệm thu trong môi trường đang triển khai trước khi sử dụng với dữ liệu quan trọng. Với nhiều cửa hàng/số lượng yêu cầu lớn, nên chuyển sang hàng đợi tác vụ ở máy chủ thay cho chạy Python đồng bộ trong từng HTTP request.
