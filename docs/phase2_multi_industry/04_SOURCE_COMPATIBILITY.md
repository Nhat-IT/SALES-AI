# Tương thích mã nguồn — Mốc 2 (chỉ phân tích)

SELECT `*` sẽ nhận cột mới sau ALTER; INSERT không liệt kê cột mới thì DEFAULT/NULL áp dụng → **bán lẻ không gãy** nếu không đọc `item_type`.

| File | Ảnh hưởng cột mới | Đổi ở mốc | Nguy cơ | Kiểm thử |
|---|---|---|---|---|
| [products.php](../../products.php) | INSERT/UPDATE không ghi `item_type` → DEFAULT goods | 3 | Form sửa tồn vẫn bị bỏ qua (cố ý) | Thêm SP sau ALTER vẫn goods |
| [api/sales_checkout.php](../../api/sales_checkout.php) | SELECT không lấy item_type; trừ 1-1; `is_int` qty; `$qtyById` gộp | 5 | Gộp 2 ly khác size; prepared bị trừ như hộp | Checkout goods sau ALTER |
| [sales.php](../../sales.php) | Giỏ theo product_id | 5 | Không gửi variant | POS tạp hóa |
| [api/purchase_action.php](../../api/purchase_action.php) | Cộng `quantity` | 3 | Bỏ qua factor nếu ghi sớm | Complete phiếu cũ |
| [purchases.php](../../purchases.php) | Form SL INT | 3 | — | Tạo phiếu pending |
| [api/inventory_movement.php](../../api/inventory_movement.php) | qty INT, type ENUM | sau 5 (tùy) | reference_type NULL như cũ | Điều chỉnh |
| [inventory.php](../../inventory.php) | Hiển thị type/qty INT | 5 | `sale_recipe` hiện như export | Lịch sử |
| [includes/ai_forecast.php](../../includes/ai_forecast.php) | SUM(d.quantity) completed/paid | không đổi AI | Prepared = số ly — đúng | Series không đổi |
| [tools/train_ai_forecasts.py](../../tools/train_ai_forecasts.py) | Không đọc schema products mới | không | — | Train như cũ |
| [api/forecast.php](../../api/forecast.php) / [forecasts.php](../../forecasts.php) | stock INT | không | — | GET forecast |
| [purchase_recommendations.php](../../purchase_recommendations.php) | demand trên SP | 6 | Đề xuất hạt cà phê theo series ly nếu gán nhầm type | Hàng goods |
| [includes/permissions.php](../../includes/permissions.php) | store_id | mọi mốc | BOM cross-store | Query NL cùng store |
| [reports.php](../../reports.php) | qty dòng bán | không | Doanh thu không đụng JSON | Báo cáo kỳ |
| [api/product_search.php](../../api/product_search.php) | Mọi status=1 | 3 | Ingredient hiện trên POS nếu không lọc | Ẩn ingredient mốc 3 |
| [api/ai_recommend.php](../../api/ai_recommend.php) | stock>0 | 3 | Gợi ý NL | Lọc item_type |

Điểm kỹ thuật giữ nguyên đến mốc 5: `(int)` tồn, `is_int` giỏ, `FOR UPDATE`, `checkout_token`, `rowCount()`, `stock_quantity>=?`, filter `store_id`.
