# Mốc 2 — Thiết kế database đa ngành (không thực thi)

Đọc theo thứ tự:

1. `01_MIGRATION_DESIGN.md` — cột, kiểu, những gì không thêm.
2. `02_RECIPE_JSON_SCHEMA.md` — `recipe_data`, `variant_data`, `recipe_snapshot`.
3. `03_STOCK_AND_UNIT_RULES.md` — INT, quy đổi, trừ kho một luồng.
4. `04_SOURCE_COMPATIBILITY.md` — PHP/AI không sửa ở mốc này.
5. `05_RISKS_AND_DECISIONS.md` — rủi ro DDL và 10 quyết định mở.
6. `01_migration_draft.sql` — dự thảo ADD COLUMN (MariaDB 10.11).
7. `02_verify_migration.sql` — SELECT sau khi (nếu) chạy migration.
8. `03_rollback_draft.sql` — DROP COLUMN khi chưa có dữ liệu mới.

Báo cáo tổng: `../../BAO_CAO_MOC_2_THIET_KE_DATABASE_DA_NGANH.md`.

**Không** chạy SQL trên `sales_ai_db` cho đến khi được duyệt. **Không** copy vào `database/install_fresh` hay `legacy_upgrades`.
