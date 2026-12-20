# PROMPT CHỈNH SỬA GIAO DIỆN SALES AI

Tôi cần bạn chỉnh sửa giao diện cho 2 trang trong dự án SALES AI hiện tại. Hãy đọc đúng các file liên quan, phân tích cấu trúc HTML/CSS/JavaScript đang sử dụng và thực hiện các yêu cầu bên dưới.

**NGUYÊN TẮC BẮT BUỘC:**
- Chỉ chỉnh sửa những file thực sự cần thiết cho 2 trang được yêu cầu.
- Không đọc lại toàn bộ dự án, không tự ý refactor các module khác.
- Không thay đổi nghiệp vụ, câu truy vấn SQL, API, cấu trúc database hoặc chức năng đang hoạt động.
- Không xóa hoặc đổi tên các biến, ID, class, hàm JavaScript đang được chức năng hiện tại sử dụng nếu không thật sự cần thiết.
- Giữ nguyên Sidebar, Header, Footer và cơ chế phân quyền dùng chung.
- Không tạo Header hoặc Sidebar mới riêng cho từng trang.
- Không làm ảnh hưởng đến các trang khác trong hệ thống.

---

## 1. CHỈNH SỬA TRANG DỰ BÁO AI (`forecasts.php`)

### 1.1. Sắp xếp lại bố cục thành 2 hàng

Hiện tại, khu vực nội dung trang Dự báo AI đang có bố cục chưa hợp lý. Tôi muốn chia khu vực này thành **2 hàng rõ ràng**, dễ quan sát và có khoảng cách hợp lý.

**HÀNG 1:**
Đưa 3 khu vực sau lên cùng một hàng:

1. **Xu hướng bán hàng và nhu cầu dự kiến**
2. **Dự báo theo ngày**
3. **Các dự báo đã lưu trong ngày**

Yêu cầu:
- Ba khu vực phải được bố trí ngang trên cùng một hàng khi chiều rộng màn hình cho phép.
- Chia tỷ lệ chiều rộng hợp lý, không để một khu vực quá rộng hoặc quá hẹp.
- Tiêu đề, nội dung, biểu đồ và bảng dữ liệu phải hiển thị gọn gàng.
- Không để chữ, biểu đồ hoặc dữ liệu bị chồng lấn.
- Nếu màn hình nhỏ, tự động chuyển sang bố cục phù hợp, tránh tràn ngang.

**HÀNG 2:**
Đưa toàn bộ những nội dung còn lại của trang Dự báo AI xuống hàng tiếp theo.

Bao gồm:
- Khung lựa chọn sản phẩm.
- Khung lựa chọn khoảng thời gian dự báo.
- Các bộ lọc và tùy chọn dự báo.
- Các nút thao tác chạy dự báo.
- Các thông tin thống kê, đánh giá mô hình và nội dung liên quan khác đang nằm ngoài 3 khu vực được chỉ định ở hàng 1.

### 1.2. Khung lựa chọn dự báo

Khung lựa chọn dự báo phải được chia bố cục thành 2 hàng riêng biệt, trình bày khoa học và dễ thao tác.

- Các trường lựa chọn không được dồn vào một hàng gây chật chội.
- Nhãn trường và ô nhập liệu phải thẳng hàng, rõ ràng.
- Các nút thao tác phải có kích thước đồng đều.
- Giữ nguyên các giá trị lựa chọn, chức năng lọc và xử lý hiện tại.

### 1.3. Yêu cầu giao diện

- Thiết kế theo phong cách dashboard quản trị hiện đại.
- Các thẻ nội dung có khoảng cách đều nhau.
- Tiêu đề có phân cấp rõ ràng.
- Sử dụng màu sắc đồng bộ với SALES AI.
- Biểu đồ phải có chiều cao hợp lý, không bị co ép.
- Bảng dữ liệu cần có khả năng cuộn khi nội dung dài.
- Không để các thành phần giao diện bị lệch khi tải dữ liệu.
- Đảm bảo responsive trên desktop, tablet và mobile.

---

## 2. CẢI THIỆN GIAO DIỆN TRANG ĐỀ XUẤT NHẬP HÀNG (`purchase_recommendations.php`)

Tôi muốn thiết kế lại giao diện trang này theo hướng hiện đại, trực quan và dễ sử dụng hơn.

### 2.1. Bố cục tổng thể

- Sắp xếp lại các khu vực nội dung thành từng nhóm rõ ràng.
- Các thẻ thống kê cần có kích thước đồng đều và khoảng cách hợp lý.
- Tiêu đề trang và phần mô tả cần dễ nhận biết.
- Bảng danh sách sản phẩm cần được trình bày rõ ràng, dễ đọc.
- Các nút thao tác cần có vị trí nhất quán.
- Không để quá nhiều thông tin chen chúc trong cùng một khu vực.

### 2.2. Hiển thị thông tin đề xuất nhập hàng

Sắp xếp các thông tin quan trọng theo thứ tự dễ theo dõi:

- Tên sản phẩm.
- Mã sản phẩm.
- Tồn kho hiện tại.
- Mức tồn kho tối thiểu.
- Nhu cầu dự báo.
- Số lượng đề xuất nhập.
- Trạng thái/cảnh báo tồn kho.
- Nhà cung cấp nếu dữ liệu hiện tại có hỗ trợ.

Yêu cầu:
- Làm nổi bật số lượng đề xuất nhập hàng.
- Phân biệt trực quan các trạng thái như sắp hết hàng, thiếu hàng và đủ hàng.
- Các con số cần căn chỉnh thống nhất.
- Có thể sử dụng badge màu để nhận diện trạng thái.
- Bảng cần có khoảng cách giữa các dòng, không quá dày đặc.
- Có khả năng cuộn ngang trên màn hình nhỏ nếu cần.

### 2.3. Header dùng chung

Đây là yêu cầu đặc biệt quan trọng:

**Thanh Header dùng chung của toàn hệ thống phải hoạt động bình thường như trước.**

- Giữ nguyên cách include Header hiện tại.
- Không tạo Header mới.
- Không thay đổi cấu trúc hoặc chức năng của Header dùng chung.
- Các chức năng trên Header như thông tin người dùng, thông báo, menu tài khoản, nút thao tác và các sự kiện JavaScript phải hoạt động bình thường.
- Không để CSS của `purchase_recommendations.php` ghi đè hoặc ảnh hưởng đến Header.
- Không thay đổi chiều cao, vị trí hoặc responsive của Header dùng chung.
- Nếu cần CSS riêng, hãy đặt tên class có tiền tố riêng, ví dụ `purchase-rec-`, để tránh xung đột CSS với các trang khác.

### 2.4. Nguyên tắc giữ nguyên nghiệp vụ

- Không thay đổi công thức tính số lượng đề xuất nhập.
- Không thay đổi dữ liệu lấy từ AI.
- Không thay đổi cách truy vấn tồn kho.
- Không thay đổi chức năng tìm kiếm, lọc, sắp xếp hoặc thao tác hiện có.
- Không sửa API hoặc database nếu không có lỗi trực tiếp liên quan đến giao diện.
- Không tạo dữ liệu mẫu thay thế dữ liệu MySQL thực tế.

---

## 3. YÊU CẦU KỸ THUẬT VÀ KIỂM TRA

Trước khi chỉnh sửa:
1. Chỉ đọc `forecasts.php`, `purchase_recommendations.php` và những file CSS/JS/header được hai trang này trực tiếp sử dụng khi thật sự cần thiết.
2. Xác định rõ phần HTML nào tạo ra từng khu vực nội dung.
3. Kiểm tra các class CSS có khả năng bị trùng hoặc ghi đè.
4. Xác định cách Header dùng chung đang được include.

Sau khi chỉnh sửa:
1. Kiểm tra cú pháp PHP của hai file.
2. Kiểm tra lỗi JavaScript nếu có thay đổi JavaScript.
3. Kiểm tra bố cục 2 hàng của trang Dự báo AI.
4. Kiểm tra giao diện trang Đề xuất nhập hàng trên desktop và mobile.
5. Kiểm tra Header dùng chung vẫn hoạt động bình thường.
6. Kiểm tra các nút, bộ lọc, bảng và biểu đồ vẫn giữ nguyên chức năng.
7. Đảm bảo CSS mới không ảnh hưởng đến các trang khác.

## 4. BÁO CÁO SAU KHI HOÀN THÀNH

Sau khi chỉnh sửa, hãy báo cáo ngắn gọn:

- Những file đã chỉnh sửa.
- Những khu vực giao diện đã thay đổi.
- Các chức năng đã kiểm tra.
- Kết quả kiểm tra Header dùng chung.
- Những lỗi còn tồn tại nếu có.

**LƯU Ý CUỐI CÙNG:** Tôi chỉ yêu cầu cải thiện bố cục và giao diện của hai trang `forecasts.php` và `purchase_recommendations.php`. Hãy giữ nguyên toàn bộ nghiệp vụ đang hoạt động. Không tự ý sửa các chức năng khác hoặc thay đổi cấu trúc dự án.