<?php
/** Assign a stable barcode without replacing one already stored. The caller owns transactions. */
function sales_assign_product_barcode(PDO $pdo, int $storeId, int $id): string
{
    $update = $pdo->prepare("UPDATE products SET barcode=? WHERE store_id=? AND product_id=? AND (barcode IS NULL OR TRIM(barcode)='')");
    $read = $pdo->prepare('SELECT barcode FROM products WHERE store_id=? AND product_id=? FOR UPDATE');
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $candidate = 'SP' . $id . ($attempt ? '-' . $attempt : '');
        try {
            $update->execute([$candidate, $storeId, $id]);
            if ($update->rowCount() === 1) return $candidate;
        } catch (PDOException $e) {
            if (($e->errorInfo[0] ?? '') !== '23000' || (int)($e->errorInfo[1] ?? 0) !== 1062) throw $e;
            continue;
        }
        $read->execute([$storeId, $id]);
        $row = $read->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('Không tìm thấy sản phẩm.');
        if ($row['barcode'] !== null && trim((string)$row['barcode']) !== '') return (string)$row['barcode'];
    }
    throw new RuntimeException('Không thể tạo mã vạch duy nhất.');
}
