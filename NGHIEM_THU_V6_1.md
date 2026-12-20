# SALES AI V6.1 — CHECKLIST NGHIỆM THU LẦN 2

**Trạng thái:** CHỜ KIỂM THỬ TRÊN XAMPP, chưa được đánh dấu ĐẠT. Ghi người thử, ngày, dữ liệu thử và kết quả cho từng trường hợp.

## A. Cài đặt và phiên đăng nhập

- [ ] Đăng nhập đúng với Root Admin / Chủ cửa hàng / Manager / Employee; vai trò truy cập đúng trang.
- [ ] Đăng xuất rồi truy cập URL cũ: chuyển đến đăng nhập, không xem được dữ liệu.
- [ ] Không thao tác trong 5 phút: khóa PIN; nhập đúng PIN mở khóa.
- [ ] Không thao tác trong 20 phút: phiên hết hạn, đăng nhập bằng mật khẩu, **không** quay về màn hình khóa.
- [ ] Đóng trình duyệt, tắt/bật máy qua đêm, mở lại: yêu cầu đăng nhập.
- [ ] Mở lại trình duyệt trong dưới 20 phút: kiểm tra thực tế tùy cơ chế khôi phục cookie của trình duyệt.
- [ ] Nhập sai PIN 5 lần: kết thúc phiên; yêu cầu đăng nhập.

## B. Dữ liệu thật và CRUD

- [ ] Chạy SQL kiểm tra, xác nhận bảng `sales_receipt_meta` tồn tại; nếu thiếu, chạy migration bổ sung trên bản sao.
- [ ] Sao lưu DB, chạy migration bỏ `[DEMO]`, xác nhận bốn nhóm còn 0 nhãn, số lượng bản ghi không đổi.
- [ ] Thêm/sửa/ngừng/kích hoạt danh mục; tải lại trang vẫn giữ giá trị.
- [ ] Thêm/sửa/ngừng/kích hoạt sản phẩm; thay đổi giá xuất hiện trong Bán hàng sau khi tải lại.
- [ ] Thêm/sửa khách hàng; tạo hóa đơn gắn khách hàng; tổng chi tiêu chỉ tính đơn đã thanh toán.
- [ ] Không xóa được khách hàng đã có hóa đơn; xóa được khách hàng chưa có hóa đơn khi có quyền.
- [ ] Thêm/sửa/ngừng/kích hoạt NCC; số phiếu nhập hoàn tất và giá trị nhập hiển thị từ DB.
- [ ] Tìm kiếm nhanh sản phẩm, khách hàng, hóa đơn, NCC, phiếu nhập; không rò dữ liệu giữa 2 cửa hàng.
- [ ] Thử sửa bản ghi của cửa hàng B bằng ID trên cửa hàng A: bị từ chối.

## C. Kho và nhập hàng

- [ ] Tạo sản phẩm có tồn đầu 10: tồn=10, có một dòng `inventory_transactions`.
- [ ] Kiểm kê +3, -2: tồn tăng/giảm đúng, có nhật ký; từ chối giảm quá tồn.
- [ ] Tạo phiếu nhập chờ: chưa cộng tồn.
- [ ] Hoàn tất phiếu: cộng tồn một lần, có dòng giao dịch `import`; hoàn tất lại bị từ chối.
- [ ] Hủy phiếu chờ: không thay đổi tồn.
- [ ] Bán tiền mặt: trừ tồn một lần; không thể bán vượt tồn, không tạo hóa đơn lỗi.

## D. Chuyển khoản / hóa đơn

- [ ] Chọn chuyển khoản, tạo hóa đơn chờ trước khi xác nhận nhận tiền.
- [ ] Hóa đơn chờ có QR với **mã đơn duy nhất**, trạng thái chưa thanh toán; chưa tính doanh thu/chưa trừ tồn.
- [ ] Không tích checkbox đối chiếu: không thể xác nhận thanh toán.
- [ ] Đã nhận tiền và tích checkbox: đơn thành paid/completed, tồn giảm một lần, báo cáo tăng doanh thu.
- [ ] Xác nhận lại đơn đã thanh toán: không trừ tồn lần 2.
- [ ] Hủy đơn chờ: trạng thái cancelled, không trừ tồn; không thể xác nhận lại.
- [ ] Trường hợp hàng hết trong lúc chờ: không tự đánh dấu paid; hiện lỗi và xử lý thủ công.
- [ ] Xem/in lại hóa đơn lịch sử và hóa đơn đang chờ đúng trạng thái.

## E. AI, báo cáo và Root Admin

- [ ] Dự báo một sản phẩm (7/14/30 ngày), hiện MAE, kết luận và số lượng đề xuất.
- [ ] Dự báo toàn bộ: xử lý lần lượt 20 sản phẩm/lô, lưu MySQL; bỏ qua sản phẩm chưa có lịch sử bán hợp lệ.
- [ ] AI gợi ý sản phẩm trên POS, lọc theo cửa hàng, không gợi ý sản phẩm đã hết hàng.
- [ ] Báo cáo chỉ tính đơn paid/completed, lọc ngày và xuất CSV.
- [ ] Root Admin: biểu đồ, cửa hàng, chủ cửa hàng, nhật ký, backup và khôi phục không bị hồi quy.
- [ ] Bật giao diện tối, thay đổi ngôn ngữ, thu gọn sidebar, mobile và phân trang không bị lỗi.

## F. Bảo mật và khôi phục

- [ ] POST thiếu/sai CSRF bị từ chối; employee không có quyền sửa sản phẩm/nhập kho.
- [ ] Store suspended không được tạo/sửa giao dịch.
- [ ] Thử 2 tab hoàn tất cùng phiếu nhập/đơn chuyển khoản: không nhân đôi tồn.
- [ ] Sao lưu DB trước và sau test; xác nhận có thể phục hồi khi cần.

**Quy tắc nghiệm thu:** Không đánh dấu ĐẠT chỉ vì giao diện hiển thị; phải đối chiếu dữ liệu MySQL, nhật ký, quyền và số tồn thực tế sau thao tác.
