<?php
declare(strict_types=1);

/**
 * Pure validators for Mốc 3 Đợt 0. They only inspect supplied data and never
 * open a database connection or write application data.
 */
require_once __DIR__ . '/decimal_unit_converter.php';

final class SalesRecipeValidator
{
    public const INT_MAX = 2147483647;
    public const DECIMAL_PRECISION = 18;
    public const DECIMAL_SCALE = 9;
    public const MAX_JSON_BYTES = 65536;
    public const MAX_SIZES = 8;
    public const MAX_INGREDIENTS_PER_SIZE = 40;
    public const MAX_TOPPINGS = 30;
    public const MAX_PACKAGING = 20;
    public const MAX_SUBSTITUTIONS = 20;

    /** @param callable(int): ?array $productLookup */
    public static function validateRecipe(string $json, int $storeId, int $productId, callable $productLookup): array
    {
        $data = self::decodeObject($json, 'recipe_data');
        self::requireKeys($data, ['version', 'base_size', 'sizes'], 'recipe_data');
        self::version($data['version'], 'recipe_data.version');
        self::stringValue($data['base_size'], 'recipe_data.base_size', 1, 40);
        self::object($data['sizes'], 'recipe_data.sizes');
        self::limit(count($data['sizes']), self::MAX_SIZES, 'recipe_data.sizes');
        if (!array_key_exists($data['base_size'], $data['sizes'])) {
            self::fail('recipe_data.base_size must reference sizes');
        }

        foreach ($data['sizes'] as $code => $size) {
            self::stringValue((string)$code, 'size code', 1, 40);
            self::object($size, "sizes[$code]");
            self::requireKeys($size, ['price_delta', 'ingredients'], "sizes[$code]");
            self::number($size['price_delta'], "sizes[$code].price_delta", false);
            self::listValue($size['ingredients'], "sizes[$code].ingredients");
            self::limit(count($size['ingredients']), self::MAX_INGREDIENTS_PER_SIZE, "sizes[$code].ingredients");
            foreach ($size['ingredients'] as $index => $line) {
                self::validateLine($line, "sizes[$code].ingredients[$index]", $storeId, $productId, $productLookup, ['ingredient', 'topping', 'packaging'], (int)$data['version'] >= 2);
            }
        }

        if (isset($data['options'])) {
            self::object($data['options'], 'recipe_data.options');
            foreach ($data['options'] as $code => $option) {
                self::object($option, "options[$code]");
                self::requireKeys($option, ['affects_stock', 'affects_price', 'choices'], "options[$code]");
                self::boolValue($option['affects_stock'], "options[$code].affects_stock");
                self::boolValue($option['affects_price'], "options[$code].affects_price");
                self::listValue($option['choices'], "options[$code].choices");
                self::limit(count($option['choices']), 50, "options[$code].choices");
                foreach ($option['choices'] as $choiceIndex => $choice) {
                    self::object($choice, "options[$code].choices[$choiceIndex]");
                    self::requireKeys($choice, ['code', 'label', 'price_delta', 'consume'], "options[$code].choices[$choiceIndex]");
                    self::stringValue($choice['code'], 'option choice code', 1, 40);
                    self::stringValue($choice['label'], 'option choice label', 1, 120);
                    self::number($choice['price_delta'], 'option choice price_delta', false);
                    self::boolValue($choice['consume'], 'option choice consume');
                    if (isset($choice['ingredients'])) {
                        self::listValue($choice['ingredients'], 'option choice ingredients');
                        self::limit(count($choice['ingredients']), self::MAX_INGREDIENTS_PER_SIZE, 'option choice ingredients');
                        foreach ($choice['ingredients'] as $i => $line) {
                            self::validateLine($line, "options[$code].choices[$choiceIndex].ingredients[$i]", $storeId, $productId, $productLookup, ['ingredient', 'topping', 'packaging'], (int)$data['version'] >= 2);
                        }
                    }
                }
            }
        }

        self::validateProductList($data, 'toppings', self::MAX_TOPPINGS, $storeId, $productId, $productLookup, true, (int)$data['version'] >= 2);
        self::validateProductList($data, 'packaging', self::MAX_PACKAGING, $storeId, $productId, $productLookup, false, (int)$data['version'] >= 2);
        if (isset($data['extras_catalog'])) {
            self::validateProductList($data, 'extras_catalog', self::MAX_TOPPINGS, $storeId, $productId, $productLookup, true, (int)$data['version'] >= 2);
        }
        if (isset($data['substitutions'])) {
            self::listValue($data['substitutions'], 'recipe_data.substitutions');
            self::limit(count($data['substitutions']), self::MAX_SUBSTITUTIONS, 'recipe_data.substitutions');
            foreach ($data['substitutions'] as $i => $sub) {
                self::object($sub, "substitutions[$i]");
                self::requireKeys($sub, ['from', 'to', 'factor', 'price_delta', 'same_unit'], "substitutions[$i]");
                $from = self::product($sub['from'], "substitutions[$i].from", $storeId, $productId, $productLookup, ['ingredient', 'topping', 'packaging']);
                $to = self::product($sub['to'], "substitutions[$i].to", $storeId, $productId, $productLookup, ['ingredient', 'topping', 'packaging']);
                if ($from['product_id'] === $to['product_id']) self::fail("substitutions[$i] cannot self-reference");
                self::number($sub['factor'], "substitutions[$i].factor", true);
                self::number($sub['price_delta'], "substitutions[$i].price_delta", false);
                self::boolValue($sub['same_unit'], "substitutions[$i].same_unit");
                if (trim((string)$from['unit']) !== trim((string)$to['unit'])) self::fail("substitutions[$i] units must match");
            }
        }
        return $data;
    }

    public static function validateVariant(string $json, int $storeId, callable $productLookup, ?int $soldProductId = null): array
    {
        $data = self::decodeObject($json, 'variant_data');
        self::requireKeys($data, ['size', 'options', 'toppings', 'substitutions', 'extras', 'removals', 'price_breakdown'], 'variant_data');
        self::stringValue($data['size'], 'variant_data.size', 1, 40);
        self::object($data['options'], 'variant_data.options');
        foreach (['toppings', 'extras', 'removals'] as $key) {
            self::listValue($data[$key], "variant_data.$key");
            self::limit(count($data[$key]), 100, "variant_data.$key");
            foreach ($data[$key] as $i => $id) self::product($id, "variant_data.$key[$i]", $storeId, $soldProductId ?? 0, $productLookup, ['topping', 'ingredient', 'packaging']);
        }
        self::listValue($data['substitutions'], 'variant_data.substitutions');
        self::limit(count($data['substitutions']), self::MAX_SUBSTITUTIONS, 'variant_data.substitutions');
        foreach ($data['substitutions'] as $i => $sub) {
            self::object($sub, "variant_data.substitutions[$i]");
            self::requireKeys($sub, ['from', 'to'], "variant_data.substitutions[$i]");
            $from = self::product($sub['from'], "variant_data.substitutions[$i].from", $storeId, $soldProductId ?? 0, $productLookup, ['ingredient', 'topping', 'packaging']);
            $to = self::product($sub['to'], "variant_data.substitutions[$i].to", $storeId, $soldProductId ?? 0, $productLookup, ['ingredient', 'topping', 'packaging']);
            if ($from['product_id'] === $to['product_id']) self::fail('variant substitution self-reference');
            if (trim((string)$from['unit']) !== trim((string)$to['unit'])) self::fail('variant substitution units must match');
        }
        self::priceBreakdown($data['price_breakdown']);
        return $data;
    }

    public static function validateSnapshot(string $json, int $storeId, callable $productLookup, ?int $soldProductId = null): array
    {
        $data = self::decodeObject($json, 'recipe_snapshot');
        self::requireKeys($data, ['version', 'sold_product_id', 'sold_product_name', 'line_quantity', 'size', 'options', 'unit_price', 'consumed'], 'recipe_snapshot');
        self::version($data['version'], 'recipe_snapshot.version');
        $sold = self::product($data['sold_product_id'], 'recipe_snapshot.sold_product_id', $storeId, $soldProductId ?? 0, $productLookup, ['goods', 'prepared', 'topping']);
        self::stringValue($data['sold_product_name'], 'recipe_snapshot.sold_product_name', 1, 150);
        self::integerPositive($data['line_quantity'], 'recipe_snapshot.line_quantity');
        self::stringValue($data['size'], 'recipe_snapshot.size', 1, 40);
        self::object($data['options'], 'recipe_snapshot.options');
        self::number($data['unit_price'], 'recipe_snapshot.unit_price', false);
        self::listValue($data['consumed'], 'recipe_snapshot.consumed');
        $consumedIds = [];
        $substitutedFromIds = [];
        foreach ($data['consumed'] as $i => $line) {
            self::object($line, "recipe_snapshot.consumed[$i]");
            self::requireKeys($line, ['product_id', 'name_snapshot', 'unit', 'qty_per_unit', 'qty_total', 'consume', 'source'], "recipe_snapshot.consumed[$i]");
            $p = self::product($line['product_id'], "recipe_snapshot.consumed[$i].product_id", $storeId, $sold['product_id'], $productLookup, ['ingredient', 'topping', 'packaging']);
            self::stringValue($line['name_snapshot'], 'snapshot name_snapshot', 1, 150);
            if (trim((string)$line['unit']) !== trim((string)$p['unit'])) self::fail("snapshot consumed[$i] unit mismatch");
            self::number($line['qty_per_unit'], "snapshot consumed[$i].qty_per_unit", true);
            self::integerPositive($line['qty_total'], "snapshot consumed[$i].qty_total");
            if ($line['qty_total'] !== self::calculateConsumption($line['qty_per_unit'], $data['line_quantity'])) self::fail("snapshot consumed[$i] quantity mismatch");
            self::boolValue($line['consume'], "snapshot consumed[$i].consume");
            self::stringValue($line['source'], 'snapshot source', 1, 40);
            if ($line['consume'] !== true) self::fail("snapshot consumed[$i] must have consume=true");
            $consumedIds[(int)$line['product_id']] = true;
            if (isset($line['substituted_from'])) {
                self::product($line['substituted_from'], "snapshot consumed[$i].substituted_from", $storeId, $sold['product_id'], $productLookup, ['ingredient', 'topping', 'packaging']);
                $substitutedFromIds[(int)$line['substituted_from']] = true;
            }
        }
        foreach ($substitutedFromIds as $sourceId => $_) {
            if (isset($consumedIds[$sourceId])) self::fail('snapshot cannot consume both substitution source and replacement');
        }
        return $data;
    }

    public static function calculateConsumption($qty, $lineQuantity): int
    {
        self::number($qty, 'consumption qty', true);
        self::integerPositive($lineQuantity, 'consumption line quantity');
        $raw = (float)$qty * (int)$lineQuantity;
        if (!is_finite($raw) || $raw > self::INT_MAX + 0.5) self::fail('consumption quantity overflows INT');
        $rounded = (int)round($raw);
        if ($rounded < 1 || $rounded > self::INT_MAX) self::fail('consumption quantity overflows INT');
        return $rounded;
    }

    public static function validatePurchaseConversion($quantity, $factor, $baseQuantity): int
    {
        self::number($quantity, 'purchase quantity', true);
        if ($factor === null) $factor = 1;
        self::number($factor, 'conversion_factor', true);
        if ($baseQuantity === null) {
            $baseQuantity = self::roundHalfUp($quantity * $factor, 'base_quantity');
        } else {
            self::integerPositive($baseQuantity, 'base_quantity');
            $expected = self::roundHalfUp($quantity * $factor, 'base_quantity');
            if ($baseQuantity !== $expected) self::fail('base_quantity does not match quantity * conversion_factor');
        }
        return self::integerPositive($baseQuantity, 'base_quantity');
    }

    private static function validateProductList(array $data, string $key, int $max, int $storeId, int $ownerId, callable $lookup, bool $allowTopping, bool $decimalConversion = false): void
    {
        if (!isset($data[$key])) return;
        self::listValue($data[$key], "recipe_data.$key"); self::limit(count($data[$key]), $max, "recipe_data.$key");
        foreach ($data[$key] as $i => $line) {
            self::validateLine($line, "$key[$i]", $storeId, $ownerId, $lookup, $allowTopping ? ['ingredient', 'topping'] : ['packaging'], $decimalConversion);
            if ($allowTopping) {
                if (!array_key_exists('price', $line)) self::fail("$key[$i].price is required");
                self::number($line['price'], "$key[$i].price", false);
            }
        }
    }

    private static function validateLine($line, string $path, int $storeId, int $ownerId, callable $lookup, array $types, bool $decimalConversion = false): void
    {
        self::object($line, $path);
        self::requireKeys($line, ['product_id', 'qty', 'unit', 'consume'], $path);
        self::product($line['product_id'], "$path.product_id", $storeId, $ownerId, $lookup, $types);
        if ($decimalConversion) {
            self::validateDecimalLine($line, $path, $lookup);
        } else {
            self::number($line['qty'], "$path.qty", true);
            self::stringValue($line['unit'], "$path.unit", 1, 30);
            $p = $lookup((int)$line['product_id']);
            if (trim((string)$line['unit']) !== trim((string)$p['unit'])) self::fail("$path.unit does not match product unit");
        }
        self::boolValue($line['consume'], "$path.consume");
    }

    private static function validateDecimalLine(array $line, string $path, callable $lookup): void
    {
        if (!is_string($line['qty']) && !is_int($line['qty'])) self::fail("$path.qty phải là chuỗi decimal hoặc số nguyên");
        self::stringValue($line['unit'], "$path.unit", 1, 30);
        self::requireKeys($line, ['conversion'], $path);
        self::object($line['conversion'], "$path.conversion");
        self::requireKeys($line['conversion'], ['source_unit', 'stock_unit', 'dimension', 'factor', 'conversion_type'], "$path.conversion");
        self::stringValue($line['conversion']['source_unit'], "$path.conversion.source_unit", 1, 30);
        self::stringValue($line['conversion']['stock_unit'], "$path.conversion.stock_unit", 1, 30);
        self::stringValue($line['conversion']['dimension'], "$path.conversion.dimension", 1, 20);
        if (!is_string($line['conversion']['factor']) && !is_int($line['conversion']['factor'])) self::fail("$path.conversion.factor phải là chuỗi decimal hoặc số nguyên");
        self::stringValue($line['conversion']['conversion_type'], "$path.conversion.conversion_type", 1, 20);

        $product = $lookup((int)$line['product_id']);
        $sourceUnit = SalesUnitConverter::normalizeUnit($line['conversion']['source_unit']);
        $stockUnit = SalesUnitConverter::normalizeUnit($line['conversion']['stock_unit']);
        if (SalesUnitConverter::normalizeUnit((string)($product['unit'] ?? '')) !== $stockUnit) {
            self::fail("$path.conversion.stock_unit does not match current product unit");
        }
        if (SalesUnitConverter::normalizeUnit((string)$line['unit']) !== $sourceUnit) {
            self::fail("$path.unit does not match conversion source_unit");
        }
        try {
            $verified = SalesDecimalUnitConverter::convert($line['qty'], $sourceUnit, $stockUnit, (string)$line['conversion']['factor']);
        } catch (Throwable $e) {
            self::fail("$path conversion invalid: " . $e->getMessage());
        }
        if ($verified['dimension'] !== $line['conversion']['dimension']) self::fail("$path.conversion.dimension does not match server");
        foreach (['source_unit', 'stock_unit', 'conversion_factor'] as $key) {
            $clientKey = $key === 'conversion_factor' ? 'factor' : $key;
            $clientValue = (string)$line['conversion'][$clientKey];
            if ($key !== 'conversion_factor') $clientValue = SalesUnitConverter::normalizeUnit($clientValue);
            if ($clientValue !== (string)$verified[$key]) self::fail("$path.conversion.$clientKey does not match server");
        }
        if ((string)$line['conversion']['conversion_type'] !== $verified['conversion_type']) self::fail("$path.conversion.conversion_type does not match server");
    }

    private static function product($id, string $path, int $storeId, int $ownerId, callable $lookup, array $types): array
    {
        if (filter_var($id, FILTER_VALIDATE_INT) === false || (int)$id <= 0) self::fail("$path must be a positive product_id");
        $id = (int)$id; if ($id === $ownerId) self::fail("$path self-reference");
        $p = $lookup($id); if (!is_array($p)) self::fail("$path product does not exist");
        if ((int)($p['store_id'] ?? 0) !== $storeId) self::fail("$path product belongs to another store");
        if ((int)($p['status'] ?? 0) !== 1) self::fail("$path product is inactive");
        if (!in_array((string)($p['item_type'] ?? 'goods'), $types, true)) self::fail("$path item_type is not allowed");
        if ((string)($p['item_type'] ?? '') === 'prepared' && !in_array('prepared', $types, true)) self::fail("$path cannot reference prepared product");
        return $p + ['product_id' => $id];
    }

    private static function priceBreakdown($value): void { self::object($value, 'variant_data.price_breakdown'); foreach (['base', 'size_delta', 'toppings', 'subs', 'unit_price'] as $key) { if (!array_key_exists($key, $value)) self::fail("price_breakdown.$key missing"); self::number($value[$key], "price_breakdown.$key", false); } }
    private static function decodeObject(string $json, string $name): array { if (strlen($json) > self::MAX_JSON_BYTES) self::fail("$name exceeds 64 KiB"); try { $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR); } catch (JsonException $e) { self::fail("$name contains invalid JSON"); } self::object($data, $name); return $data; }
    private static function object($v, string $path): void { if (!is_array($v) || (count($v) > 0 && array_is_list($v))) self::fail("$path must be an object"); }
    private static function listValue($v, string $path): void { if (!is_array($v) || (count($v) > 0 && !array_is_list($v))) self::fail("$path must be an array"); }
    private static function requireKeys(array $a, array $keys, string $path): void { foreach ($keys as $key) if (!array_key_exists($key, $a)) self::fail("$path.$key is required"); }
    private static function version($v, string $path): void { if (filter_var($v, FILTER_VALIDATE_INT) === false || (int)$v < 1) self::fail("$path must be an integer >= 1"); }
    private static function stringValue($v, string $path, int $min, int $max): void { if (!is_string($v) || strlen(trim($v)) < $min || strlen($v) > $max) self::fail("$path has invalid length"); }
    private static function boolValue($v, string $path): void { if (!is_bool($v)) self::fail("$path must be boolean"); }
    private static function number($v, string $path, bool $positive): void { if (!is_int($v) && !is_float($v) || !is_finite((float)$v)) self::fail("$path must be finite"); if ($positive && (float)$v <= 0) self::fail("$path must be greater than zero"); }
    private static function integerPositive($v, string $path): int { if (filter_var($v, FILTER_VALIDATE_INT) === false || (int)$v <= 0 || (int)$v > self::INT_MAX) self::fail("$path must be a positive INT"); return (int)$v; }
    private static function limit(int $count, int $max, string $path): void { if ($count > $max) self::fail("$path exceeds maximum of $max items"); }
    private static function roundHalfUp(float $value, string $path): int { if (!is_finite($value) || $value < 1 || $value > self::INT_MAX + 0.5) self::fail("$path overflows INT"); $rounded = (int)floor($value + 0.5); if ($rounded < 1 || $rounded > self::INT_MAX) self::fail("$path overflows INT"); return $rounded; }
    private static function fail(string $message): void { throw new DomainException($message); }
}
