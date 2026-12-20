# Rủi ro và quyết định còn mở — Mốc 2

## Rủi ro DDL

| Rủi ro | Ghi chú |
|---|---|
| DDL không transaction | Backup trước; rollback = DROP COLUMN |
| JSON CHECK | Chuỗi không JSON bị từ chối INSERT |
| Lock ALTER trên bảng lớn | ~15k chi tiết đơn, ~1k SP — cửa sổ ngắn trên MariaDB 10.11 |
| IF NOT EXISTS chạy 2 lần | An toàn; không nhân cột |

## Quyết định mở — khuyến nghị kỹ thuật (không triển khai)

1. **Đơn vị bắt buộc g/ml/cái?** Khuyến nghị: bắt buộc với `ingredient`/`packaging` ở PHP; không CHECK SQL. `goods` giữ cái/chai/hộp.

2. **Tồn âm?** Không. Giữ chặn hiện tại.

3. **Tồn thành phẩm prepared?** Mốc 5: không quản lý batch pha sẵn (`recipe_enabled=1` không trừ/ cộng thành phẩm). Pre-batch để mốc sau (sẽ đụng trừ kép).

4. **Đường/đá trừ kho?** Mặc định không (`consume: false`).

5. **Topping vừa bán riêng vừa trong BOM?** Cho phép `item_type=topping`. POS: nếu chọn trong biến thể món thì chỉ BOM; nếu bán ly topping riêng thì trừ như goods/topping một lần.

6. **Thay thế cùng đơn vị?** Khuyến nghị `same_unit: true` bắt buộc mốc 4; `factor` chỉ đổi lượng cùng đơn vị.

7. **Topping cùng dòng hay dòng riêng?** Cùng dòng `variant_data` + một `recipe_snapshot` (đơn giản snapshot). Dòng riêng làm phức tạp gộp giỏ và thuế/giảm giá đơn.

8. **Phân biệt đơn cũ?** `recipe_snapshot IS NULL` = bán lẻ/lịch sử cũ. Không backfill.

9. **Forecast NL dùng công thức nào?** **Hiện tại** cho kế hoạch nhập; **snapshot** cho đối chiếu lịch sử tiêu hao. Không sửa `forecasts`.

10. **Hủy/hoàn kho?** Nên có mốc sau (hiện không có API hủy; DB có đơn cancelled seed). Hoàn theo `recipe_snapshot`, không theo recipe hiện tại.

Không tự triển khai các quyết định trên.
