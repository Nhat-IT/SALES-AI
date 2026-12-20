# JSON công thức và snapshot — Mốc 2

Giới hạn payload đề xuất (PHP mốc 4, không ghi DB mốc 2): tối đa 64 KiB/cột; tối đa 8 size; 40 dòng nguyên liệu/size; 30 topping; 20 packaging; 20 substitutions.

Mọi `product_id` trong JSON phải cùng `store_id` với món, `status=1`, và `item_type` ∈ {ingredient, topping, packaging} (topping có thể vừa bán lẻ vừa consume). Không trỏ món `prepared` làm NL (tránh BOM đệ quy mốc đầu).

`consume: true` → trừ kho. `consume: false` → chỉ giá hoặc ghi chú. Đường/đá mặc định `consume: false`.

Thay thế: khi khách chọn `to`, **chỉ trừ `to`**, không trừ `from`.

Đơn vị dòng công thức phải trùng `products.unit` của nguyên liệu (so khớp chuỗi sau trim, mốc 4).

---

## Schema `recipe_data` (logic)

```
version: int >= 1
base_size: string (một khóa trong sizes)
sizes: map size_code -> { price_delta: number, ingredients: [Line] }
options: map option_code -> { affects_stock: bool, affects_price: bool, choices: [ {code, label, price_delta, consume, ingredients?} ] }
toppings: [ { product_id, qty, unit, price, consume } ]
packaging: [ { product_id, qty, unit, consume } ]
substitutions: [ { from, to, factor, price_delta, same_unit: bool } ]
extras_catalog: [ { product_id, qty, unit, price, consume } ]  // thêm NL
Line: { product_id, qty: number>0, unit: string, consume: bool }
```

`qty` trong JSON là số trên **một đơn vị món** (một ly). Tổng tiêu hao = `round(qty_line * order_line_quantity)` ra INT (làm tròn nửa lên, chặn 0 khi consume).

---

## Mẫu đầy đủ (không INSERT)

```json
{
  "version": 1,
  "base_size": "M",
  "sizes": {
    "S": {"price_delta": -5000, "ingredients": [
      {"product_id": 101, "qty": 15, "unit": "g", "consume": true},
      {"product_id": 102, "qty": 20, "unit": "ml", "consume": true}
    ]},
    "M": {"price_delta": 0, "ingredients": [
      {"product_id": 101, "qty": 20, "unit": "g", "consume": true},
      {"product_id": 102, "qty": 30, "unit": "ml", "consume": true}
    ]},
    "L": {"price_delta": 8000, "ingredients": [
      {"product_id": 101, "qty": 25, "unit": "g", "consume": true},
      {"product_id": 102, "qty": 40, "unit": "ml", "consume": true}
    ]}
  },
  "options": {
    "sugar": {"affects_stock": false, "affects_price": false, "choices": [
      {"code": "0", "label": "0%", "price_delta": 0, "consume": false},
      {"code": "50", "label": "50%", "price_delta": 0, "consume": false},
      {"code": "100", "label": "100%", "price_delta": 0, "consume": false}
    ]},
    "ice": {"affects_stock": false, "affects_price": false, "choices": [
      {"code": "it", "label": "ít", "price_delta": 0, "consume": false},
      {"code": "vua", "label": "vừa", "price_delta": 0, "consume": false}
    ]}
  },
  "toppings": [
    {"product_id": 201, "qty": 30, "unit": "g", "price": 5000, "consume": true}
  ],
  "packaging": [
    {"product_id": 301, "qty": 1, "unit": "cái", "consume": true}
  ],
  "substitutions": [
    {"from": 102, "to": 103, "factor": 1, "price_delta": 3000, "same_unit": true}
  ],
  "extras_catalog": [
    {"product_id": 101, "qty": 5, "unit": "g", "price": 2000, "consume": true}
  ]
}
```

## Mẫu tối giản

```json
{
  "version": 1,
  "base_size": "M",
  "sizes": {
    "M": {"price_delta": 0, "ingredients": [
      {"product_id": 101, "qty": 20, "unit": "g", "consume": true}
    ]}
  }
}
```

## Mẫu size + topping

```json
{
  "version": 1,
  "base_size": "M",
  "sizes": {
    "S": {"price_delta": -3000, "ingredients": [{"product_id": 101, "qty": 15, "unit": "g", "consume": true}]},
    "M": {"price_delta": 0, "ingredients": [{"product_id": 101, "qty": 20, "unit": "g", "consume": true}]},
    "L": {"price_delta": 5000, "ingredients": [{"product_id": 101, "qty": 25, "unit": "g", "consume": true}]}
  },
  "toppings": [
    {"product_id": 201, "qty": 20, "unit": "g", "price": 4000, "consume": true}
  ]
}
```

## Mẫu thay thế nguyên liệu

```json
{
  "version": 1,
  "base_size": "M",
  "sizes": {
    "M": {"price_delta": 0, "ingredients": [
      {"product_id": 102, "qty": 30, "unit": "ml", "consume": true}
    ]}
  },
  "substitutions": [
    {"from": 102, "to": 103, "factor": 1, "price_delta": 3000, "same_unit": true}
  ]
}
```

Khi chọn thay thế: dòng resolve `{product_id: 103, qty: 30, consume: true, substituted_from: 102}`. Không trừ 102.

## Mẫu không hợp lệ

```json
{
  "version": 1,
  "sizes": {
    "M": {"ingredients": [{"product_id": 99999, "qty": -1, "consume": true}]}
  }
}
```

Lý do: thiếu `base_size`; `qty` âm; `product_id` không cùng store / không tồn tại; thiếu `unit`.

---

## `variant_data` (một dòng POS)

```json
{
  "size": "M",
  "options": {"sugar": "50", "ice": "vua"},
  "toppings": [201],
  "substitutions": [{"from": 102, "to": 103}],
  "extras": [],
  "removals": [],
  "price_breakdown": {"base": 25000, "size_delta": 0, "toppings": 5000, "subs": 3000, "unit_price": 33000}
}
```

Hai ly khác `variant_data` **không gộp** (mốc 5). Hàng `goods`: `variant_data` NULL.

---

## `recipe_snapshot`

Tối thiểu:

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
    },
    {
      "product_id": 201,
      "name_snapshot": "Trân châu",
      "unit": "g",
      "qty_per_unit": 30,
      "qty_total": 60,
      "consume": true,
      "source": "topping"
    },
    {
      "product_id": 301,
      "name_snapshot": "Ly giấy",
      "unit": "cái",
      "qty_per_unit": 1,
      "qty_total": 2,
      "consume": true,
      "source": "packaging"
    }
  ]
}
```

`qty_total = qty_per_unit * line_quantity` (INT). Bán 2 ly cùng biến thể: một dòng `sales_order_details.quantity=2`, snapshot `line_quantity=2`, `qty_total` đã nhân.  
Không lưu mật khẩu, PII khách, token, giá vốn NCC nếu không cần đối chiếu kho.

Lịch sử kho đối chiếu `recipe_snapshot.consumed[]` với `inventory_transactions` `reference_type='sale_recipe'` và `reference_id=order_id`. Không đọc lại `products.recipe_data` hiện tại.
