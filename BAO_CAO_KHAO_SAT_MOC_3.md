# BÁO CÁO KHẢO SÁT MỐC 3 – SALES AI

**Ngày khảo sát:** 2026-12-18  
**Phạm vi:** đọc mã nguồn, tài liệu Mốc 2 và dump/schema đã có; không ghi dữ liệu.  
**Cơ sở dữ liệu tham chiếu:** `sales_ai_db`, MariaDB 10.11.16 theo báo cáo migration Mốc 2.  
**Trạng thái:** chỉ khảo sát và lập kế hoạch; chưa triển khai Mốc 3.

> Báo cáo này không chạy lại migration Mốc 2, không rollback, không tạo bảng/cột, không tạo đơn hàng/phiếu nhập và không thay đổi tồn kho, đơn hàng hoặc forecasts.

## 1. Tóm tắt điều hành

Mốc 2 đã hoàn tất trên production theo [BAO_CAO_MIGRATION_PRODUCTION_MOC_2.md](BAO_CAO_MIGRATION_PRODUCTION_MOC_2.md): đủ 8 cột, đúng kiểu/NULL/default, 3 JSON CHECK, không đổi số bảng, số dòng nghiệp vụ, tồn kho, giao dịch kho và forecasts. Dữ liệu nghiệp vụ mới vẫn chưa có: sản phẩm hiện ở trạng thái mặc định `item_type='goods'`, `recipe_enabled=0`; các cột JSON và quy đổi đều chưa có dữ liệu.

Mã nguồn hiện tại vẫn là mô hình bán hàng thông thường:

- POS tải sản phẩm theo cửa hàng, giỏ hàng định danh bằng `product_id`.
- Checkout khóa sản phẩm bằng `FOR UPDATE`, trừ `products.stock_quantity`, ghi chi tiết đơn và một giao dịch kho `reference_type='sale'` trong transaction.
- Phiếu nhập tạo ở trạng thái pending; khi hoàn tất mới cộng tồn và ghi giao dịch kho trong transaction.
- Quản lý kho có transaction riêng cho import/export/adjustment.
- Công thức, biến thể, snapshot và quy đổi đơn vị chưa được đọc/ghi ở PHP.

**Điểm cần xử lý trước khi bật prepared:** POS và checkout hiện vẫn gộp/trừ theo `product_id`; phải chuyển sang identity của dòng hàng gồm tùy chọn/công thức, resolve công thức phía server, lưu snapshot và chỉ trừ nguyên liệu đối với `prepared + recipe_enabled=1`. `api/transfer_confirm.php` cũng phải được rà soát: đây là endpoint legacy cho đơn `pending/unpaid`, không phải nhánh chính hiện tại vì `sales_checkout.php` đang hoàn tất chuyển khoản ngay trong checkout. Không được sửa nó theo giả định sai về flow; hoặc phải áp dụng cùng resolver nếu flow pending được kích hoạt, hoặc phải giữ nguyên và loại khỏi UI/đường đi thực tế.

## 2. Phân biệt trạng thái hiện tại

| Hạng mục | Đã có trong mã nguồn | Đã có trong database | Chưa triển khai | Cần chỉnh sửa |
|---|---|---|---|---|
| Sản phẩm goods | CRUD, giá, tồn, đơn vị, soft delete | `products` và dữ liệu hiện hữu | — | Giữ tương thích khi bổ sung loại sản phẩm |
| Loại sản phẩm | — | `products.item_type`, default `goods` | UI/API validation và lọc theo loại | `products.php`, các API/POS |
| Bật công thức | — | `products.recipe_enabled`, default `0` | CRUD công thức và validate | `products.php`/endpoint sản phẩm |
| Công thức hiện hành | — | `products.recipe_data` + JSON CHECK | Schema validation, cross-store, cycle/self-reference | CRUD sản phẩm/công thức |
| Biến thể dòng POS | Giỏ chỉ có `{id, quantity}` | `sales_order_details.variant_data` + JSON CHECK | UI chọn size/options/topping/substitution | `sales.php`, checkout APIs |
| Snapshot công thức | — | `sales_order_details.recipe_snapshot` + JSON CHECK | Resolve và lưu tại thanh toán | checkout APIs |
| Nhập theo đơn vị mua | Phiếu chỉ có quantity/cost | 3 cột quy đổi, dữ liệu cũ NULL | UI/API factor và base quantity | `purchases.php`, `api/purchase_action.php` |
| Trừ kho goods | Đã có transaction/lock | `inventory_transactions` | — | Giữ nguyên, chỉ bổ sung nhánh prepared |
| Trừ kho nguyên liệu | — | Có thể dùng cùng bảng giao dịch | `sale_recipe` và khóa nhiều nguyên liệu | checkout/transfer |
| AI forecast | Dự báo số lượng sản phẩm; recommendation nội bộ store | `forecasts` hiện hữu | Không cần đổi mô hình | Chỉ lọc loại sản phẩm nếu cần |
| Phân quyền/tenant | Session, role, CSRF, `store_id` | Các bảng đều có `store_id` liên quan | — | Kiểm tra xuyên suốt công thức và endpoint mới |

## 3. Kiến trúc và luồng xử lý hiện tại

### 3.1. Xác thực và tenant

[includes/permissions.php](includes/permissions.php) làm nguồn xác thực chung:

- `sales_authorized()` đọc lại user/store từ DB, cập nhật session và kiểm tra user active.
- User cửa hàng hợp lệ có role `store_admin`, `manager` hoặc `employee`; `store_id` lấy từ session.
- `require_roles()` chặn trang quản trị; employee bị chặn trang sản phẩm, nhập hàng, kho, forecast.
- Các API nghiệp vụ kiểm tra session, role, trạng thái khóa/PIN, trạng thái cửa hàng và CSRF.

Các truy vấn chính đều dùng điều kiện `store_id=?`. Mốc 3 phải giữ nguyên quy tắc này và bổ sung `store_id` cho mọi nguyên liệu, topping, bao bì, sản phẩm thay thế và khách hàng được tham chiếu.

### 3.2. Quản lý sản phẩm

[products.php](products.php):

- GET tải sản phẩm bằng JOIN danh mục cùng `store_id`.
- POST yêu cầu CSRF và role `store_admin`/`manager`.
- Tạo mới dùng transaction, lưu sản phẩm và tạo barcode; các cột Mốc 2 không liệt kê nên DB dùng default.
- Sửa sản phẩm không sửa tồn kho; xóa là soft delete `status=0`.
- Form hiện có tên, danh mục, NCC, giá, đơn vị, tồn ban đầu, min stock, status, ảnh; chưa có `item_type`, `recipe_enabled`, `recipe_data`.

Nguyên liệu/bao bì hiện vẫn có thể xuất hiện trong các danh sách sản phẩm/POS vì các truy vấn chỉ lọc `status=1`, chưa lọc `item_type`.

### 3.3. POS và checkout tiền mặt

[sales.php](sales.php):

1. GET tải tối đa 2.000 sản phẩm active thuộc cửa hàng.
2. Giỏ lưu ở trình duyệt, mỗi dòng chỉ `{id, quantity}`.
3. Cùng `product_id` luôn gộp thành một dòng.
4. Frontend tính giá/discount để hiển thị, nhưng backend xác minh lại.
5. POST JSON tới `api/sales_checkout.php` với CSRF, `checkout_token`, items, discount, customer, payment method.

[api/sales_checkout.php](api/sales_checkout.php):

1. Xác thực request, token, kiểu dữ liệu, role và store.
2. Kiểm tra duplicate theo `checkout_token` + `store_id`.
3. Mở transaction, khóa store và cashier.
4. Với từng `product_id`, SELECT sản phẩm `FOR UPDATE`, kiểm tra tồn, lấy giá server.
5. Insert `sales_orders`, insert `sales_order_details`.
6. `UPDATE products SET stock_quantity=stock_quantity-?` với điều kiện tồn đủ.
7. Insert `inventory_transactions` với `transaction_type='export'`, `reference_type='sale'`.
8. Insert receipt metadata, audit, commit; lỗi thì rollback.

Hiện endpoint không SELECT hoặc phân nhánh theo `item_type`, `recipe_enabled`, `recipe_data`; chưa ghi `variant_data`/`recipe_snapshot`.

### 3.4. Chuyển khoản

Flow hiện tại của POS xác minh chuyển khoản trước khi gửi checkout; [api/sales_checkout.php](api/sales_checkout.php) tạo đơn `paid/completed` và trừ kho ngay trong cùng transaction. Vì vậy, [api/transfer_confirm.php](api/transfer_confirm.php) không nằm trên đường đi chính hiện tại. Endpoint này chỉ xử lý đơn `pending/unpaid`, nhưng vẫn là một đường ghi/trừ kho có thể được gọi trực tiếp và cần được phân loại rõ trước khi triển khai.

`api/transfer_confirm.php` hiện:

- khóa cửa hàng và đơn bằng `FOR UPDATE`;
- đọc các dòng theo `product_id`;
- khóa sản phẩm và trừ `stock_quantity`;
- ghi `inventory_transactions` loại `sale`;
- cập nhật đơn paid/completed trong transaction;
- có nhánh idempotent cho đơn đã hoàn tất và rollback khi lỗi.

Trước khi sửa phải chọn một mô hình duy nhất:

1. Giữ flow hiện tại: transfer được xác minh trước checkout; khi đó không đưa `transfer_confirm.php` vào UI/flow mới, chỉ audit để bảo đảm không có caller thực tế.
2. Chuyển sang flow pending: checkout tạo `unpaid/pending` và chưa trừ kho; `transfer_confirm.php` trở thành nơi resolve recipe, trừ kho và hoàn tất đơn.

Không triển khai song song hai mô hình. Nếu chọn mô hình pending, endpoint này phải dùng cùng resolver/lock/snapshot với checkout; nếu giữ mô hình hiện tại, không được coi đây là “pipeline thứ hai” đang chạy thực tế.

### 3.5. Nhập hàng

[purchases.php](purchases.php):

- Chỉ store admin/manager.
- Tạo phiếu pending; mỗi dòng có product, quantity nguyên dương và cost.
- Dữ liệu form hiện gửi `product_id`, `quantity`, `cost`; chưa có `purchase_unit`, `conversion_factor`, `base_quantity`.

[api/purchase_action.php](api/purchase_action.php):

- `create`: transaction, khóa supplier và sản phẩm cùng store, tính subtotal, insert header/detail.
- `complete`: khóa phiếu pending, kiểm tra chưa có inventory transaction purchase, đọc `quantity`, khóa từng sản phẩm, cộng đúng `quantity`, ghi import transaction, chuyển trạng thái received.
- `delete`: chỉ xóa phiếu pending và detail trong transaction.

Mã hiện tại chưa đọc `base_quantity`; theo Mốc 2, phiếu cũ có các cột mới NULL và tiếp tục cộng `quantity`, nhưng phiếu mới Mốc 3 phải cộng giá trị cơ sở đã xác minh.

### 3.6. Kho và lịch sử

[inventory.php](inventory.php) hiển thị tồn sản phẩm, cảnh báo, giá trị tồn và 300 giao dịch gần nhất. [api/inventory_movement.php](api/inventory_movement.php) dùng transaction, khóa sản phẩm `FOR UPDATE`, chặn tồn âm và ghi adjustment/import/export.

Luồng này phù hợp cho hàng hóa và điều chỉnh thủ công. Không dùng inventory movement để mô phỏng việc bán prepared; bán prepared phải đi qua pipeline checkout/transfer để snapshot và chống trừ kép. Lịch sử cần hiển thị/tra cứu được `reference_type='sale_recipe'`.

### 3.7. AI và dự báo

[includes/ai_forecast.php](includes/ai_forecast.php) và các endpoint forecast hiện dự báo số lượng sản phẩm bán ra từ `sales_order_details.quantity`. Mốc 2 quy định không sửa logic dự báo AI. Nhu cầu nguyên liệu phải là phép tính nghiệp vụ từ forecast sản phẩm và công thức hiện hành, không biến thành mô hình AI mới.

[api/ai_recommend.php](api/ai_recommend.php) đọc sản phẩm active, tồn, lịch sử bán/mua cùng và forecast theo `store_id`; hiện chưa lọc `item_type`, nên nguyên liệu có thể bị gợi ý như món bán. Cần quyết định lọc trong lớp recommendation/POS, nhưng không sửa thuật toán dự báo hiện tại.

Rà soát bổ sung cho [api/forecast.php](api/forecast.php): nhánh đọc forecast đã lưu lấy các dòng theo thời gian nhưng chưa lọc một `model_name` trước khi dựng kết quả. Nếu cùng sản phẩm có nhiều model, `$savedRows` có thể trộn các model trong cùng response. Đây là vấn đề tính nhất quán của endpoint forecast, không phải lý do để thay đổi mô hình AI; nếu chỉnh trong Mốc 3 thì chỉ chọn một model hợp lệ theo `model_name`/MAE và kiểm tra chuỗi ngày liên tục, giữ nguyên dữ liệu đầu vào và thuật toán forecast.

## 4. Danh sách file cần sửa

### Bắt buộc

| File | Chức năng cần chỉnh |
|---|---|
| [products.php](products.php) | Form/list loại sản phẩm, bật công thức, nhập/sửa JSON; validate role/store; không cho cấu hình recipe sai |
| [sales.php](sales.php) | Hiển thị món bán được; UI size/options/topping/substitution/extras; identity giỏ theo biến thể; không gộp hai cấu hình khác nhau |
| [api/sales_checkout.php](api/sales_checkout.php) | Validate payload; đọc công thức server; resolve biến thể; snapshot; tách nhánh goods/prepared; khóa và trừ kho nguyên liệu; overflow/rollback |
| [api/transfer_confirm.php](api/transfer_confirm.php) | Rà soát caller và chọn mô hình; chỉ áp dụng pipeline prepared nếu chuyển sang flow pending/unpaid |
| [purchases.php](purchases.php) | Nhập đơn vị mua, hệ số, base quantity; hiển thị số lượng mua và số lượng cơ sở |
| [api/purchase_action.php](api/purchase_action.php) | Validate conversion; dùng `COALESCE(base_quantity, quantity)` khi hoàn tất; chặn overflow và duplicate |
| [inventory.php](inventory.php) | Hiển thị unit/base quantity và giao dịch recipe; phân biệt sản phẩm bán với nguyên liệu |
| [api/ai_recommend.php](api/ai_recommend.php) | Không gợi ý ingredient/packaging như món POS; giữ store isolation |
| [api/product_search.php](api/product_search.php) | Lọc loại sản phẩm theo mục đích tìm kiếm; không đưa nguyên liệu vào POS thông thường |
| [api/barcode_lookup.php](api/barcode_lookup.php) | Lọc/đánh dấu loại sản phẩm theo `mode`; không để barcode nguyên liệu được chọn như món bán nếu không hợp lệ |

### Cần rà soát hoặc có thể cần chỉnh

| File | Lý do |
|---|---|
| [receipt.php](receipt.php) | In size/options/topping và snapshot cần thiết; không đọc lại recipe hiện hành |
| [sales_history.php](sales_history.php) | Hiển thị variant/snapshot của đơn cũ và đơn mới |
| [api/inventory_movement.php](api/inventory_movement.php) | Giữ điều chỉnh thủ công; cân nhắc hiển thị/kiểm tra loại sản phẩm, không dùng thay checkout |
| [purchase_recommendations.php](purchase_recommendations.php) | Nếu đề xuất nguyên liệu, phải ghi rõ phép tính từ forecast + recipe; không sửa AI model |
| [reports.php](reports.php) | Giữ doanh thu theo dòng; chỉ bổ sung thông tin biến thể nếu yêu cầu báo cáo |
| [includes/ai_forecast.php], [api/forecast.php], [api/forecast_all.php], [forecasts.php] | Không đổi thuật toán; chỉ rà soát filter loại sản phẩm/đầu vào nếu cần |
| [includes/permissions.php](includes/permissions.php) | Giữ nguyên tenant/role; bổ sung helper chỉ khi thật sự cần, không nới quyền |

### Không cần sửa ở đợt đầu

- Các bảng database: Mốc 3 dùng đúng 8 cột đã có, không tạo bảng/cột.
- `tools/train_ai_forecasts.py`: không cần biết recipe trong đợt đầu.
- Mã migration Mốc 2 và rollback: không chạy lại, không chỉnh để phục vụ Mốc 3.

## 5. Nguy cơ trừ kho sai hoặc mất dữ liệu

| Mã | Nguy cơ | Hiện trạng/bối cảnh | Biện pháp bắt buộc |
|---|---|---|---|
| R1 | Prepared bị trừ thành phẩm thay vì nguyên liệu | Checkout hiện trừ `products.stock_quantity` của dòng bán; endpoint transfer legacy cũng có logic này nếu được gọi | Nhánh `prepared + recipe_enabled=1` chỉ trừ `consumed[]`; phải chốt một flow thanh toán trước khi sửa |
| R2 | Trừ kho hai lần | Có checkout trực tiếp và transfer confirm; topping có thể vừa nằm BOM vừa là dòng POS | Một resolver/pipeline dùng chung; xác định rõ dòng riêng và consumed |
| R3 | Hai size/topping bị gộp | `saleCart` và `$qtyById` chỉ khóa theo product_id | Cart key gồm canonical variant; backend không tự gộp khác snapshot |
| R4 | Snapshot không bảo toàn lịch sử | Chưa ghi `recipe_snapshot`; recipe hiện hành có thể bị sửa sau bán | Resolve tại thanh toán, ghi tên/unit/qty/source và variant vào snapshot |
| R5 | Công thức cross-store | JSON chỉ là text, DB không có FK tới từng product trong JSON | Validate từng product cùng store, active, item_type và unit |
| R6 | Tự tham chiếu/vòng công thức | JSON không tự ngăn BOM đệ quy | Mốc đầu từ chối prepared làm nguyên liệu và self-reference; kiểm tra cycle nếu mở rộng |
| R7 | Thiếu nguyên liệu hoặc cạnh tranh đồng thời | Chưa có lock nhiều nguyên liệu | Chuẩn hóa danh sách product_id, lock nhất quán, kiểm tra tồn rồi update có điều kiện; rollback toàn bộ |
| R8 | Tràn số/rounding sai | `INT` là giới hạn signed 2,147,483,647; qty recipe có thể nhân line quantity | Kiểm tra số hữu hạn, giới hạn từng phép nhân/tổng; round half-up theo thiết kế; từ chối nếu vượt INT |
| R9 | Nhập sai đơn vị | Hiện chỉ lưu quantity, bỏ qua factor | `factor > 0`, `base_quantity=round(quantity*factor)`, chặn overflow; NULL cũ = 1 |
| R10 | Cộng tồn phiếu nhập hai lần | Đã có khóa phiếu và kiểm tra inventory transaction | Giữ lock/status/idempotency khi chuyển sang base_quantity |
| R11 | Ingredient xuất hiện trên POS | Truy vấn POS chỉ lọc status | Lọc `item_type`; chỉ prepared/goods/topping phù hợp được bán trực tiếp |
| R12 | AI gợi ý nguyên liệu | Recommendation chưa lọc item_type | Lọc ở recommendation; forecast sản phẩm giữ nguyên |
| R13 | Mất dữ liệu do sửa recipe | Recipe hiện hành không có version trong bảng riêng | Snapshot đầy đủ; không backfill đơn cũ; không xóa JSON cũ khi update lỗi |
| R14 | Đơn cũ bị diễn giải lại | Đơn cũ có JSON NULL | `NULL` nghĩa là legacy/goods; không đọc recipe hiện tại để tái dựng |
| R15 | Thay đổi tồn ngoài transaction | UI có thể hiển thị tồn cũ | Backend luôn xác minh và khóa; frontend chỉ hỗ trợ UX |
| R16 | Audit không phản ánh tiêu hao | Audit hiện ghi product_lines, inventory ghi từng sản phẩm | Ghi `sale_recipe` cho nguyên liệu và metadata đủ truy vết, không làm lộ PII |
| R17 | Nhập nguyên liệu inactive | Create/complete hiện yêu cầu product active | Quy định rõ phiếu pending khi nguyên liệu bị inactive: không hoàn tất hoặc chính sách được duyệt; không âm kho |

## 6. Thiết kế JSON áp dụng

Thiết kế dưới đây kế thừa [02_RECIPE_JSON_SCHEMA.md](docs/phase2_multi_industry/02_RECIPE_JSON_SCHEMA.md), không đặt lại cấu trúc Mốc 2.

### 6.1. `products.recipe_data`

```json
{
  "version": 1,
  "base_size": "M",
  "sizes": {
    "S": {"price_delta": -5000, "ingredients": []},
    "M": {"price_delta": 0, "ingredients": []},
    "L": {"price_delta": 8000, "ingredients": []}
  },
  "options": {
    "sugar": {
      "affects_stock": false,
      "affects_price": false,
      "choices": [{"code": "50", "label": "50%", "price_delta": 0, "consume": false}]
    },
    "ice": {
      "affects_stock": false,
      "affects_price": false,
      "choices": [{"code": "vua", "label": "Vừa", "price_delta": 0, "consume": false}]
    }
  },
  "toppings": [{"product_id": 201, "qty": 30, "unit": "g", "price": 5000, "consume": true}],
  "packaging": [{"product_id": 301, "qty": 1, "unit": "cái", "consume": true}],
  "substitutions": [{"from": 102, "to": 103, "factor": 1, "price_delta": 3000, "same_unit": true}],
  "extras_catalog": []
}
```

Quy tắc validate:

- `version >= 1`, có `base_size` nằm trong `sizes`.
- Giới hạn payload theo Mốc 2: tối đa 64 KiB/cột, 8 size, 40 dòng nguyên liệu/size, 30 topping, 20 packaging, 20 substitutions.
- Mỗi `product_id` phải cùng `store_id`, active, thuộc `ingredient|topping|packaging`; không tham chiếu `prepared` ở đợt đầu.
- `unit` sau trim phải đúng `products.unit` của nguyên liệu.
- `qty > 0`, số hữu hạn; sản phẩm `prepared` phải có `recipe_enabled=1` mới dùng công thức.
- `consume=false` không trừ kho; đường/đá mặc định không consume.
- Substitution chỉ trừ `to`, không trừ `from`; Mốc 2 khuyến nghị `same_unit=true`.
- Không tự tham chiếu; không cho BOM prepared lồng prepared ở đợt đầu.

### 6.2. `sales_order_details.variant_data`

```json
{
  "size": "M",
  "options": {"sugar": "50", "ice": "vua"},
  "toppings": [201],
  "substitutions": [{"from": 102, "to": 103}],
  "extras": [],
  "removals": [],
  "price_breakdown": {
    "base": 25000,
    "size_delta": 0,
    "toppings": 5000,
    "subs": 3000,
    "unit_price": 33000
  }
}
```

Với `goods` không có biến thể, để `NULL`. Hai dòng có cùng `product_id` nhưng `variant_data` khác nhau không được gộp. Giá phải được resolve lại từ recipe server-side; không tin `price_breakdown` do trình duyệt gửi.

### 6.3. `sales_order_details.recipe_snapshot`

```json
{
  "version": 1,
  "sold_product_id": 50,
  "sold_product_name": "Cà phê sữa",
  "line_quantity": 2,
  "size": "M",
  "options": {"sugar": "50", "ice": "vua"},
  "unit_price": 33000,
  "consumed": [
    {
      "product_id": 101,
      "name_snapshot": "Cà phê hạt",
      "unit": "g",
      "qty_per_unit": 20,
      "qty_total": 40,
      "consume": true,
      "source": "size"
    },
    {
      "product_id": 103,
      "name_snapshot": "Sữa yến mạch",
      "unit": "ml",
      "qty_per_unit": 30,
      "qty_total": 60,
      "consume": true,
      "source": "substitution",
      "substituted_from": 102
    }
  ]
}
```

`qty_total` là số nguyên đã nhân số lượng dòng và làm tròn nửa lên theo Mốc 2. Snapshot phải chứa tên/unit tại thời điểm bán, không chứa mật khẩu, PII khách hoặc giá vốn NCC không cần thiết. Đối chiếu lịch sử dùng snapshot và `inventory_transactions.reference_type='sale_recipe'`, không đọc lại `products.recipe_data` hiện tại.

## 7. Quy trình thanh toán và trừ kho mới

### 7.1. Chuẩn hóa trước transaction

1. Nhận cart lines; mỗi line gồm `product_id`, `quantity`, tùy chọn/variant.
2. Validate giới hạn số dòng, số lượng nguyên dương, JSON shape và kích thước payload.
3. Canonicalize variant để nhận diện chính xác; không gộp khác variant.
4. Trong transaction, đọc và khóa sản phẩm bán cùng store, active.
5. Xác định nhánh:
   - `goods` hoặc `recipe_enabled=0`: giữ luồng cũ, trừ chính sản phẩm.
   - `prepared` + `recipe_enabled=1`: không trừ chính sản phẩm; resolve recipe.
   - `topping` bán như dòng riêng: trừ một lần như hàng bán thông thường.
6. Với prepared, đọc `recipe_data` hiện tại và kiểm tra lại toàn bộ product references cùng store/active/unit/type.
7. Resolve size, options, toppings, substitutions, extras; tính unit price từ server.
8. Tạo snapshot và tổng hợp `consumed[]` theo `product_id`; substitution thay thế hoàn toàn nguồn cũ.

### 7.2. Khóa và cập nhật

1. Khóa tất cả sản phẩm nguyên liệu theo thứ tự `product_id` tăng dần để giảm deadlock.
2. Tính `qty_total` cho từng nguyên liệu, kiểm tra `INT` và tồn đủ.
3. Insert order/detail với `variant_data` và `recipe_snapshot`.
4. Với goods/topping dòng riêng: update sản phẩm bán và ghi `reference_type='sale'`.
5. Với prepared: update từng nguyên liệu và ghi `reference_type='sale_recipe'`, note có order code.
6. Ghi receipt meta/audit; commit một lần.
7. Mọi lỗi thiếu nguyên liệu, sai đơn vị, inactive, overflow, lock/update thất bại đều rollback toàn bộ.
8. Duplicate `checkout_token` tiếp tục trả đơn đã có, không lặp trừ kho.
9. Áp dụng cùng hàm/logic cho `api/transfer_confirm.php`; trạng thái paid/completed chỉ cập nhật sau khi trừ kho thành công.

Không trừ thành phẩm prepared dù `stock_quantity` có giá trị; Mốc 2 đã chọn không quản lý pre-batch ở Mốc 3.

## 8. Quy trình nhập hàng và quy đổi đơn vị

### 8.1. Mapping dữ liệu

| Trường hợp | `quantity` | `purchase_unit` | `conversion_factor` | `base_quantity` | Cộng kho |
|---|---:|---|---:|---:|---:|
| Phiếu cũ | số cũ | NULL | NULL | NULL | `quantity` |
| Không quy đổi | SL mua | NULL hoặc bằng unit cơ sở | NULL hoặc 1 | NULL hoặc = quantity | `COALESCE(base_quantity, quantity)` |
| 5 kg → g | 5 | kg | 1000 | 5000 | 5000 |

Không backfill dữ liệu cũ.

### 8.2. Tạo phiếu

- UI cho phép nhập `quantity` theo đơn vị mua, `purchase_unit`, `conversion_factor`; hiển thị preview `base_quantity`.
- Backend không tin preview; kiểm tra product cùng store/active, unit cơ sở, factor finite và `>0`, giới hạn factor theo thiết kế (`<=1,000,000`).
- Tính `round(quantity * factor)` bằng quy tắc đã thống nhất, phải là số nguyên từ 1 đến 2,147,483,647.
- Lưu cả giá mua theo đơn vị mua và ba trường quy đổi; không đổi `quantity` thành base quantity vì cần giữ lịch sử phiếu.
- Giữ phiếu pending không cộng tồn.

### 8.3. Hoàn tất phiếu

- Khóa purchase order `FOR UPDATE`, chỉ nhận pending.
- Kiểm tra idempotency như hiện tại.
- Đọc `COALESCE(base_quantity, quantity)` và khóa sản phẩm theo product_id.
- Kiểm tra cộng kho không overflow; update và yêu cầu `rowCount()===1`.
- Ghi `inventory_transactions` import với quantity là base quantity.
- Đổi trạng thái received và commit; lỗi rollback toàn bộ.

## 9. Kế hoạch triển khai theo đợt nhỏ

### Đợt 0 – Chuẩn bị và khóa tương thích

- Chốt các quyết định mở ở mục 12.
- Không thay đổi DDL Mốc 2.
- Viết validator PHP thuần cho recipe/variant/conversion và test unit, chưa bật POS prepared.
- Xác định helper dùng chung cho checkout trực tiếp và transfer confirm.

**Điều kiện PASS:** goods hiện tại vẫn tạo/bán/nhập/điều chỉnh như cũ; không có query ghi ngoài test clone.

### Đợt 1 – Loại sản phẩm và CRUD công thức

- Bổ sung form/API cho `item_type`, `recipe_enabled`, `recipe_data`.
- Validate cùng store, active, type, unit, giới hạn JSON, self/cycle.
- Lọc ingredient/packaging khỏi POS thông thường.

**PASS:** tạo goods không có recipe vẫn có hành vi cũ; recipe invalid bị từ chối; không ghi công thức cross-store.

### Đợt 2 – Quy đổi nhập hàng

- Thêm UI/API ba trường quy đổi.
- Hoàn tất phiếu dùng base quantity; giữ hành vi phiếu cũ NULL.
- Bổ sung hiển thị/đối chiếu inventory.

**PASS:** 5 kg → 5.000 g; factor 0/âm/overflow bị từ chối; complete lặp không cộng lần hai.

### Đợt 3 – POS variant và snapshot trên clone

- Mở UI size/options/topping/substitution/extras.
- Cart identity theo variant, không gộp khác lựa chọn.
- Backend resolve giá và snapshot, nhưng chỉ bật với sản phẩm test `prepared` trên clone.

**PASS:** snapshot không đổi sau sửa recipe; goods cũ vẫn để JSON NULL.

### Đợt 4 – Trừ kho prepared và transfer

- Một pipeline resolver/update cho cash và transfer confirm.
- Lock nguyên liệu theo thứ tự; ghi `sale_recipe`; không trừ thành phẩm.
- Kiểm tra thiếu nguyên liệu, đồng thời, duplicate token, rollback.

**PASS:** tồn nguyên liệu giảm đúng một lần; thành phẩm không giảm; mọi lỗi không để lại order/stock/log dở dang.

### Đợt 5 – Kho, receipt, reports, recommendation

- Hiển thị snapshot/variant và giao dịch recipe.
- Lọc recommendation/POS theo loại sản phẩm.
- Thêm phép tính nhu cầu nguyên liệu từ forecast hiện tại nếu được duyệt; không sửa AI forecast.

**PASS:** lịch sử đơn cũ vẫn đọc được; recommendation không đưa nguyên liệu; forecast hiện hữu không đổi.

### Đợt 6 – Staging và phát hành có kiểm soát

- Clone production, không dùng production cho test.
- Test authenticated với ba vai trò, CSRF, tenant isolation, concurrency.
- So sánh stock/order/inventory/forecast trước-sau; review diff và kế hoạch rollback mã nguồn.
- Chỉ production rollout sau phê duyệt riêng.

## 10. Danh sách kiểm thử và tiêu chí PASS/FAIL

### 10.1. Schema/JSON/validation

| Test | PASS khi | FAIL khi |
|---|---|---|
| Goods không recipe | Tạo/sửa/bán như luồng cũ, JSON NULL | Bị buộc nhập recipe hoặc thay đổi cách trừ |
| Recipe tối giản | Validator chấp nhận đúng schema | JSON hợp lệ bị từ chối hoặc sai resolve |
| JSON invalid | Bị từ chối trước ghi | Ghi chuỗi invalid hoặc lỗi 500 không rõ |
| Cross-store reference | Bị từ chối | Đọc được product store khác |
| Inactive reference | Bị từ chối | Recipe dùng sản phẩm inactive |
| Wrong unit | Bị từ chối | Công thức ghi unit lệch products.unit |
| Self/cycle | Bị từ chối | Có BOM đệ quy ở Mốc 3 |
| Payload limits | Vượt giới hạn bị từ chối | Payload quá lớn gây timeout/tràn |

### 10.2. POS/checkout/kho

| Test | PASS khi | FAIL khi |
|---|---|---|
| Goods cash | Trừ sản phẩm đúng một lần, `sale` log | Trừ thiếu/thừa hoặc không rollback |
| Prepared cash | Không trừ thành phẩm; trừ đúng consumed | Trừ thành phẩm hoặc không trừ NL |
| Size khác nhau | Hai dòng detail riêng, giá/snapshot đúng | Bị gộp theo product_id |
| Topping trong recipe | Chỉ trừ theo snapshot | Trừ topping hai lần |
| Topping dòng riêng | Trừ một lần như dòng bán riêng | Bị coi là BOM lần nữa |
| Substitution | Chỉ trừ `to`, không trừ `from` | Trừ cả hai |
| `consume=false` | Không tạo stock export | Vẫn trừ kho |
| Thiếu nguyên liệu | Không tạo order/detail/log, stock không đổi | Order hoặc stock dở dang |
| Đồng thời | Một giao dịch thành công đúng tồn; giao dịch kia lỗi rõ | Tồn âm hoặc ghi log sai |
| Checkout duplicate | Trả cùng order, không trừ lần hai | Tạo order/trừ kho lần hai |
| Transfer confirm | Kết quả giống cash theo recipe | Transfer dùng logic cũ |
| Sửa recipe sau bán | Đơn cũ vẫn hiển thị snapshot cũ | Đơn cũ đổi theo recipe mới |
| Đơn legacy | JSON NULL, không tái dựng recipe | Đơn cũ bị trừ lại theo recipe |

### 10.3. Nhập hàng

| Test | PASS khi | FAIL khi |
|---|---|---|
| Phiếu cũ NULL | Complete cộng quantity cũ | Phiếu cũ bị nhân factor ngầm |
| NULL factor/base | Hiểu là factor 1/base=quantity | Bỏ qua hoặc cộng 0 |
| 5 kg → g | Cộng 5.000 unit cơ sở | Cộng 5 hoặc sai đơn vị |
| Factor 0/âm | Bị từ chối | Ghi phiếu |
| Rounding | Theo đúng quy tắc, kết quả INT | Sai nửa lên hoặc số lẻ |
| Overflow | Bị từ chối và rollback | Wrap/tràn hoặc tồn âm |
| Complete lặp | Không cộng lần hai | Có thêm inventory log |
| Product inactive/cross-store | Bị từ chối | Ghi phiếu sai tenant |

### 10.4. Phân quyền và an toàn

- Employee không truy cập CRUD recipe, nhập hàng, kho; vẫn bán được goods theo quyền hiện có.
- Manager/store admin chỉ thao tác trong `store_id` của session.
- Thiếu/sai CSRF, session khóa, store suspended/closed đều bị từ chối và không ghi dữ liệu.
- Không tin `store_id`, giá, tồn, unit, recipe hoặc total do trình duyệt gửi.
- Không log token, mật khẩu, PII khách hoặc JSON nhạy cảm không cần thiết.

### 10.5. AI và báo cáo

- Forecast sản phẩm hiện tại giữ cùng kết quả với cùng dữ liệu đầu vào.
- Recommendation không trả ingredient/packaging như món POS.
- Nếu có báo cáo nhu cầu nguyên liệu, chứng minh đó là phép tính từ forecast sản phẩm + recipe hiện tại và ghi rõ không phải model AI độc lập.
- Các forecast DEMO và dữ liệu cũ không bị xóa/backfill.

## 11. Các điểm cần hỏi lại trước khi code

1. **Quyền sửa công thức:** employee chỉ bán; manager được sửa recipe hay chỉ store admin?
2. **Danh sách unit hợp lệ:** có bắt buộc ingredient/packaging chỉ `g`, `ml`, `cái` như khuyến nghị Mốc 2 không, hay cho phép unit khác?
3. **Quy tắc làm tròn:** xác nhận “round nửa lên” cho từng dòng sau nhân số lượng; có cần chặn tối thiểu 1 khi qty nhỏ nhưng consume không?
4. **Giá recipe:** `selling_price` là giá base, size/topping/substitution cộng delta; có cần cho phép override giá theo từng size không?
5. **Topping bán riêng:** topping có được chọn như một dòng POS độc lập ở mọi cửa hàng không?
6. **Xử lý recipe khi nguyên liệu bị inactive:** cấm lưu recipe mới, hay cho phép lưu nhưng cấm bán/complete?
7. **Chính sách phiếu pending:** nếu product bị inactive hoặc recipe/unit thay đổi sau khi tạo phiếu, complete theo snapshot phiếu hay từ chối?
8. **Hủy/hoàn đơn:** Mốc 3 có bao gồm hoàn kho không? Mốc 2 khuyến nghị để mốc sau và hoàn theo snapshot.
9. **Transfer flow:** xác nhận thanh toán chuyển khoản hiện được dùng ở môi trường nào; có cần giữ trạng thái pending trước khi trừ kho không?
10. **Nhu cầu nguyên liệu:** có triển khai phép tính nghiệp vụ từ forecast ngay Mốc 3, hay chỉ chuẩn bị dữ liệu để mốc sau?
11. **Số lượng dòng recipe:** có cần hỗ trợ decimal `qty` như schema Mốc 2 rồi mới chuyển `qty_total` về INT, hay giới hạn qty cơ sở là số nguyên?
12. **BOM lồng nhau:** xác nhận Mốc 3 cấm mọi prepared làm nguyên liệu, không chỉ cấm vòng.
13. **Tài khoản staging:** cần credential test cho store admin/manager/employee để nghiệm thu HTTP; báo cáo Mốc 2 hiện chưa có bằng chứng authenticated UI/API.

## 12. Kết luận và điều kiện dừng

Mốc 3 có thể triển khai mà không thay đổi database: 8 cột đã có đủ cho loại sản phẩm, JSON, snapshot và quy đổi. Tuy nhiên chưa được phép bật nghiệp vụ prepared ngay vì POS/checkout/transfer/purchase chưa đọc các cột mới và chưa có validator/resolver dùng chung.

Ưu tiên an toàn là triển khai từng đợt trên clone/staging, bắt đầu từ validator và goods regression, sau đó mới bật recipe cho dữ liệu thử. Giữ nguyên quy tắc transaction, `FOR UPDATE`, `checkout_token`, `stock_quantity>=?`, `rowCount()===1`, `store_id` và không rollback/backfill Mốc 2.

**Báo cáo dừng tại đây để chờ duyệt kế hoạch. Chưa sửa mã nguồn và chưa thực hiện giao dịch.**
