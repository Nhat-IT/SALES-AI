# Đơn vị, nhập hàng, trừ kho — Mốc 2

## Đơn vị cơ sở

`products.unit` = đơn vị tồn và đơn vị trong công thức. Không thêm `base_unit`.

Khuyến nghị (quyết định mở — xem `05_RISKS_AND_DECISIONS.md`): NL pha chế dùng `g`, `ml`, hoặc `cái`. Không bắt buộc CHECK trên DB.

Tồn, `min_stock`, xuất công thức, `inventory_transactions.quantity` luôn INT theo đơn vị cơ sở.

## Phiếu nhập

| Tình huống | `quantity` | `purchase_unit` | `conversion_factor` | `base_quantity` | Cộng kho |
|---|---|---|---|---|---|
| Phiếu cũ (sau ADD COLUMN) | như cũ | NULL | NULL | NULL | `quantity` (PHP hiện tại) |
| Hàng lẻ không quy đổi | SL mua | NULL hoặc = `products.unit` | NULL hoặc 1 | NULL hoặc = quantity | `COALESCE(base_quantity, quantity)` |
| 5 kg → g | 5 | kg | 1000 | 5000 | 5000 |

Không UPDATE hàng cũ để điền 1.

PHP mốc 3 (chưa viết): từ chối `conversion_factor <= 0`; `base_quantity` phải bằng `round(quantity * factor)` khi factor không NULL; chặn overflow INT.

`api/purchase_action.php` hiện cộng `quantity` INT — mốc 5/3 mới đọc `base_quantity`.

## Trừ kho bán

**Một pipeline:** chỉ `api/sales_checkout.php` (cộng `purchase complete` và `inventory_movement`).

| `item_type` / cờ | Trừ SP bán | Trừ NL |
|---|---|---|
| goods hoặc `recipe_enabled=0` | Có, như hiện tại | Không |
| prepared + `recipe_enabled=1` | Không | Các dòng snapshot `consume=true` |
| topping bán lẻ (POS chọn topping như SP) | Có nếu bán như goods | — |
| topping trong công thức | Không trừ topping như “món” | Trừ nếu consume |

Chống trừ kép: prepared không trừ chính `stock_quantity` món; topping đã trừ trong BOM thì không trừ lần hai như dòng hàng rời trừ khi POS tạo dòng bán topping riêng (`item_type=topping` bán kèm, không nằm `consumed`).

Giữ `checkout_token`, `FOR UPDATE`, `stock_quantity>=?`, `rowCount()===1` cho **từng** nguyên liệu.

`reference_type`: `sale` (goods); `sale_recipe` (NL). `transaction_type` vẫn `export`.

Tồn âm: **không** (giữ rule hiện tại).

## INT

`INT` signed max 2_147_483_647. 5 kg → 5000 g an toàn. Không đổi DECIMAL.
