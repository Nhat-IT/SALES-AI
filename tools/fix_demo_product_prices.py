#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""One-off demo price correction. Updates cost_price/selling_price only for products without real images."""
from __future__ import annotations

import csv
import re
from pathlib import Path

import pymysql

# (cost, sell) VNĐ — generic convenience-store SKU, same spec, Vietnam retail 2025–2026.
# Margin varies by category; sell > cost; profit >= 1000.
PRICES = {
    "nước suối 500ml": (5000, 7000, "Giá lẻ chai 500ml phổ biến siêu thị/tiện lợi VN (Aquafina/Lavie ~6–8k)"),
    "trà xanh chai 450ml": (8500, 11000, "Trà xanh/Olong chai 450ml (C2/Tea+ ~10–12k)"),
    "cà phê lon 250ml": (8500, 11000, "Cà phê lon 250ml (Wake-up/Birdy ~10–12k)"),
    "nước cam 330ml": (8500, 11000, "Nước cam chai ~320–330ml (Twister ~9–12k)"),
    "bánh quy bơ 120g": (18000, 25000, "Bánh quy bơ gói ~120g trung cấp ~22–28k"),
    "kẹo trái cây 200g": (16000, 22000, "Kẹo trái cây gói ~200g ~18–25k"),
    "socola thanh 40g": (12000, 16000, "Socola thanh ~40g phổ thông ~14–18k"),
    "bánh gạo 150g": (16000, 22000, "Bánh gạo nướng gói ~150g ~18–25k"),
    "mì gói tôm chua cay": (3800, 5000, "Mì gói tôm chua cay 70–75g (Hảo Hảo ~4.5–5.5k)"),
    "phở ăn liền bò": (7000, 10000, "Phở gói bò ăn liền ~9–12k"),
    "cháo ly thịt bằm": (9000, 13000, "Cháo ly thịt bằm ~12–15k"),
    "bún ăn liền": (6500, 9000, "Bún ăn liền gói ~8–10k"),
    "nước mắm 500ml": (28000, 38000, "Nước mắm chai 500ml phổ thông ~32–45k"),
    "dầu ăn 1l": (42000, 52000, "Dầu ăn chai 1L phổ thông ~48–58k"),
    "muối i-ốt 500g": (5000, 7000, "Muối i-ốt gói 500g ~6–8k"),
    "đường trắng 1kg": (24000, 30000, "Đường trắng 1kg ~28–33k"),
    "sữa tươi hộp 180ml": (7000, 10000, "Sữa tươi hộp ~180ml ~8–11k"),
    "sữa đặc 380g": (26000, 34000, "Sữa đặc hộp ~380g ~30–38k"),
    "sữa chua uống 200ml": (6500, 9000, "Sữa chua uống chai/hộp ~180–200ml ~8–10k"),
    "sữa hạt 1l": (32000, 42000, "Sữa hạt hộp 1L phổ thông ~38–48k"),
    "khăn giấy hộp": (18000, 25000, "Khăn giấy hộp rút ~20–28k"),
    "nước rửa chén 750ml": (22000, 30000, "Nước rửa chén chai ~750ml ~25–35k"),
    "bột giặt 800g": (38000, 48000, "Bột giặt gói ~800g ~42–55k"),
    "chổi vệ sinh": (28000, 39000, "Chổi vệ sinh gia dụng phổ thông ~30–45k"),
    "dầu gội 400ml": (55000, 75000, "Dầu gội chai ~400ml phân khúc phổ thông ~65–90k"),
    "kem đánh răng 180g": (25000, 35000, "Kem đánh răng tuýp ~180g ~28–40k"),
    "xà phòng 100g": (8000, 12000, "Xà phòng bánh ~90–100g ~9–15k"),
    "sữa tắm 500ml": (55000, 75000, "Sữa tắm chai ~500ml phổ thông ~65–90k"),
    "bút bi xanh": (3000, 5000, "Bút bi xanh phổ thông ~3–6k/cây"),
    "vở kẻ ngang 96 trang": (8000, 12000, "Vở kẻ ngang 96 trang ~8–14k"),
    "giấy a4 500 tờ": (55000, 72000, "Giấy A4 500 tờ định lượng phổ thông ~60–80k"),
    "bìa hồ sơ": (4000, 7000, "Bìa hồ sơ/bìa lá rời phổ thông ~3–8k"),
    "gạo thơm 2kg": (42000, 55000, "Gạo thơm túi 2kg phổ thông ~48–65k"),
    "đậu xanh 500g": (22000, 30000, "Đậu xanh hạt 500g ~25–35k"),
    "yến mạch 400g": (42000, 55000, "Yến mạch hộp/túi ~400g ~48–65k"),
    "hạt điều 200g": (55000, 75000, "Hạt điều rang muối ~200g ~60–90k"),
    "xúc xích đông lạnh": (42000, 58000, "Xúc xích đông lạnh gói gia đình ~50–70k"),
    "chả cá viên 500g": (38000, 52000, "Chả cá viên 500g ~45–65k"),
    "khoai tây chiên đông lạnh": (45000, 62000, "Khoai tây đông lạnh túi ~500g–1kg phổ thông ~50–70k"),
    "há cảo đông lạnh": (52000, 72000, "Há cảo đông lạnh gói gia đình ~60–85k"),
}

PLACEHOLDER_RE = re.compile(r"placeholder|default.?img|no[-_]?image|no[-_]?photo", re.I)
MA_RE = re.compile(r"\s*-\s*mã\s*\d+\s*$", re.I)


def normalize(name: str) -> str:
    n = name.strip()
    n = MA_RE.sub("", n)
    n = re.sub(r"\s+", " ", n).strip().lower()
    n = n.replace("1l", "1l")
    return n


def has_real_image(path: str | None) -> bool:
    if path is None:
        return False
    p = path.strip()
    if p == "" or PLACEHOLDER_RE.search(p):
        return False
    return True


def main() -> None:
    conn = pymysql.connect(
        host="127.0.0.1",
        user="root",
        password="",
        database="sales_ai_db",
        charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor,
        autocommit=False,
    )
    cur = conn.cursor()
    cur.execute(
        """
        SELECT p.product_id, p.store_id, s.store_name, p.product_name,
               p.cost_price, p.selling_price, p.image_path, p.stock_quantity
        FROM products p
        LEFT JOIN stores s ON s.store_id = p.store_id
        """
    )
    rows = cur.fetchall()

    before_stock = {r["product_id"]: int(r["stock_quantity"]) for r in rows}
    cur.execute("SELECT COUNT(*) AS n FROM sales_order_details")
    so_n = cur.fetchone()["n"]
    cur.execute("SELECT COUNT(*) AS n FROM inventory_transactions")
    inv_n = cur.fetchone()["n"]
    cur.execute("SELECT COUNT(*) AS n FROM purchase_order_details")
    po_n = cur.fetchone()["n"]

    skip_image = []
    skip_info = []
    to_update = []
    for r in rows:
        if has_real_image(r["image_path"]):
            skip_image.append(r)
            continue
        key = normalize(r["product_name"])
        if key not in PRICES:
            skip_info.append((r, key))
            continue
        cost, sell, src = PRICES[key]
        assert sell > cost and (sell - cost) >= 1000
        to_update.append((r, cost, sell, src))

    out_dir = Path(__file__).resolve().parents[1] / "backups" / "2026-12-18_product_prices"
    out_dir.mkdir(parents=True, exist_ok=True)

    plan_path = out_dir / "bang_gia_du_kien.csv"
    with plan_path.open("w", encoding="utf-8-sig", newline="") as f:
        w = csv.writer(f)
        w.writerow(
            [
                "ID",
                "Cửa hàng",
                "Tên sản phẩm",
                "Giá nhập cũ",
                "Giá bán cũ",
                "Giá nhập mới",
                "Giá bán mới",
                "Lợi nhuận",
                "Nguồn tham khảo",
            ]
        )
        for r, cost, sell, src in to_update:
            w.writerow(
                [
                    r["product_id"],
                    r["store_name"] or r["store_id"],
                    r["product_name"],
                    int(r["cost_price"]),
                    int(r["selling_price"]),
                    cost,
                    sell,
                    sell - cost,
                    src,
                ]
            )

    skip_path = out_dir / "chua_du_thong_tin.csv"
    with skip_path.open("w", encoding="utf-8-sig", newline="") as f:
        w = csv.writer(f)
        w.writerow(["ID", "Cửa hàng", "Tên sản phẩm", "Khóa chuẩn hóa", "Lý do"])
        for r, key in skip_info:
            w.writerow(
                [
                    r["product_id"],
                    r["store_name"] or r["store_id"],
                    r["product_name"],
                    key,
                    "Không khớp bảng giá loại hàng đã rà soát",
                ]
            )

    conn.begin()
    try:
        cur.executemany(
            """
            UPDATE products
            SET cost_price = %s, selling_price = %s
            WHERE product_id = %s
              AND (image_path IS NULL OR TRIM(image_path) = '' OR image_path LIKE %s)
            """,
            [(cost, sell, r["product_id"], "%placeholder%") for r, cost, sell, _ in to_update],
        )
        affected = cur.rowcount
        conn.commit()
    except Exception:
        conn.rollback()
        raise

    cur.execute(
        """
        SELECT COUNT(*) total,
               SUM(CASE WHEN image_path IS NOT NULL AND TRIM(image_path)<>'' THEN 1 ELSE 0 END) has_img,
               SUM(CASE WHEN selling_price > cost_price THEN 1 ELSE 0 END) sell_gt_cost,
               SUM(CASE WHEN (selling_price - cost_price) < 1000 THEN 1 ELSE 0 END) profit_lt_1k
        FROM products
        """
    )
    stats = cur.fetchone()
    cur.execute(
        """
        SELECT p.product_id, p.cost_price, p.selling_price, p.stock_quantity, p.image_path
        FROM products p
        """
    )
    after = {x["product_id"]: x for x in cur.fetchall()}

    img_changed = 0
    stock_changed = 0
    for r in skip_image:
        a = after[r["product_id"]]
        if float(a["cost_price"]) != float(r["cost_price"]) or float(a["selling_price"]) != float(r["selling_price"]):
            img_changed += 1
        if int(a["stock_quantity"]) != before_stock[r["product_id"]]:
            stock_changed += 1
    for pid, qty in before_stock.items():
        if int(after[pid]["stock_quantity"]) != qty:
            stock_changed += 1

    cur.execute("SELECT COUNT(*) AS n FROM sales_order_details")
    so_n2 = cur.fetchone()["n"]
    cur.execute("SELECT COUNT(*) AS n FROM inventory_transactions")
    inv_n2 = cur.fetchone()["n"]
    cur.execute("SELECT COUNT(*) AS n FROM purchase_order_details")
    po_n2 = cur.fetchone()["n"]
    cur.execute("SELECT COUNT(DISTINCT store_id) AS n FROM products")
    stores = cur.fetchone()["n"]

    report = out_dir / "bao_cao_sau_cap_nhat.txt"
    lines = [
        f"Tổng sản phẩm: {stats['total']}",
        f"Sản phẩm có ảnh (không đổi giá): {len(skip_image)} ; giá bị đổi nhầm: {img_changed}",
        f"Sản phẩm không ảnh đã điều chỉnh: {len(to_update)} (rowcount={affected})",
        f"Thiếu thông tin không điều chỉnh: {len(skip_info)}",
        f"Giá bán > giá nhập: {stats['sell_gt_cost']}",
        f"Lợi nhuận < 1000: {stats['profit_lt_1k']}",
        f"Tồn kho bị đổi: {stock_changed}",
        f"sales_order_details: {so_n} -> {so_n2}",
        f"inventory_transactions: {inv_n} -> {inv_n2}",
        f"purchase_order_details: {po_n} -> {po_n2}",
        f"Số cửa hàng: {stores}",
        f"Plan CSV: {plan_path}",
        f"Skip CSV: {skip_path}",
    ]
    report.write_text("\n".join(lines), encoding="utf-8")
    print("\n".join(lines))
    cur.close()
    conn.close()


if __name__ == "__main__":
    main()
