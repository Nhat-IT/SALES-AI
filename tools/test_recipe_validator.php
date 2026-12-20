<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__) . '/includes/recipe_validator.php';

$products = [
    10 => ['product_id' => 10, 'store_id' => 1, 'status' => 1, 'item_type' => 'prepared', 'unit' => 'cái'],
    11 => ['product_id' => 11, 'store_id' => 1, 'status' => 1, 'item_type' => 'ingredient', 'unit' => 'g'],
    12 => ['product_id' => 12, 'store_id' => 1, 'status' => 1, 'item_type' => 'topping', 'unit' => 'g'],
    13 => ['product_id' => 13, 'store_id' => 1, 'status' => 1, 'item_type' => 'packaging', 'unit' => 'cái'],
    14 => ['product_id' => 14, 'store_id' => 1, 'status' => 0, 'item_type' => 'ingredient', 'unit' => 'g'],
    21 => ['product_id' => 21, 'store_id' => 2, 'status' => 1, 'item_type' => 'ingredient', 'unit' => 'g'],
    22 => ['product_id' => 22, 'store_id' => 1, 'status' => 1, 'item_type' => 'prepared', 'unit' => 'g'],
    23 => ['product_id' => 23, 'store_id' => 1, 'status' => 1, 'item_type' => 'ingredient', 'unit' => 'ml'],
];
$lookup = static fn(int $id): ?array => $products[$id] ?? null;
$validRecipe = static fn(array $extra = []): string => json_encode(array_replace_recursive([
    'version' => 1, 'base_size' => 'M', 'sizes' => [
        'M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 11, 'qty' => 20, 'unit' => 'g', 'consume' => true]]],
    ],
], $extra), JSON_THROW_ON_ERROR);
$n = 0;
function pass(bool $condition, string $name): void { global $n; $n++; if (!$condition) throw new RuntimeException('FAIL ' . $name); echo 'PASS ' . $name . PHP_EOL; }
function rejects(callable $fn): bool { try { $fn(); return false; } catch (DomainException $e) { return true; } }

pass(SalesRecipeValidator::validateRecipe($validRecipe(), 1, 10, $lookup)['version'] === 1, 'minimal recipe');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe('{bad', 1, 10, $lookup)), 'invalid JSON');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['version' => 0]), 1, 10, $lookup)), 'invalid version');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['sizes' => ['M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 21, 'qty' => 20, 'unit' => 'g', 'consume' => true]]]]]), 1, 10, $lookup)), 'cross-store reference');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['sizes' => ['M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 14, 'qty' => 20, 'unit' => 'g', 'consume' => true]]]]]), 1, 10, $lookup)), 'inactive reference');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['sizes' => ['M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 11, 'qty' => 20, 'unit' => 'ml', 'consume' => true]]]]]), 1, 10, $lookup)), 'wrong unit');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['sizes' => ['M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 10, 'qty' => 20, 'unit' => 'cái', 'consume' => true]]]]]), 1, 10, $lookup)), 'self reference');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['sizes' => ['M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 22, 'qty' => 20, 'unit' => 'g', 'consume' => true]]]]]), 1, 10, $lookup)), 'prepared nesting');
pass((float)SalesRecipeValidator::validateRecipe($validRecipe(['sizes' => ['M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 11, 'qty' => 0.5, 'unit' => 'g', 'consume' => true]]]]]), 1, 10, $lookup)['sizes']['M']['ingredients'][0]['qty'] === 0.5, 'fractional stock quantity accepted');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['sizes' => ['M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 11, 'qty' => 0, 'unit' => 'g', 'consume' => true]]]]]), 1, 10, $lookup)), 'zero recipe quantity rejected');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['sizes' => ['M' => ['price_delta' => 0, 'ingredients' => [['product_id' => 11, 'qty' => -1, 'unit' => 'g', 'consume' => true]]]]]), 1, 10, $lookup)), 'negative recipe quantity rejected');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe(str_replace('"qty":20', '"qty":1e999', $validRecipe()), 1, 10, $lookup)), 'infinite recipe quantity rejected');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe(str_replace('"qty":20', '"qty":NaN', $validRecipe()), 1, 10, $lookup)), 'NaN recipe quantity rejected');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['toppings' => [['product_id' => 12, 'qty' => 1, 'unit' => 'g', 'consume' => true]]]), 1, 10, $lookup)), 'topping price required');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['extras_catalog' => [['product_id' => 12, 'qty' => 1, 'unit' => 'g', 'consume' => true]]]), 1, 10, $lookup)), 'extras price required');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['toppings' => [['product_id' => 12, 'qty' => 1, 'unit' => 'g', 'consume' => true, 'price' => 'bad']]]), 1, 10, $lookup)), 'topping price must be numeric');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe(str_replace('"consume":true]]}', '"consume":true,"price":1e999]]}', $validRecipe(['extras_catalog' => [['product_id' => 12, 'qty' => 1, 'unit' => 'g', 'consume' => true]]])), 1, 10, $lookup)), 'extras price must be finite');
pass(SalesRecipeValidator::calculateConsumption(2.5, 2) === 5, 'fractional consumption rounds to 5');
pass(SalesRecipeValidator::calculateConsumption(2.5, 3) === 8, 'half-up consumption rounds to 8');
pass(rejects(fn() => SalesRecipeValidator::calculateConsumption(INF, 1)), 'infinite consumption rejected');
pass(rejects(fn() => SalesRecipeValidator::calculateConsumption(NAN, 1)), 'NaN consumption rejected');
pass(rejects(fn() => SalesRecipeValidator::validateRecipe($validRecipe(['substitutions' => [['from' => 11, 'to' => 23, 'factor' => 1, 'price_delta' => 0, 'same_unit' => false]]]), 1, 10, $lookup)), 'substitution unit mismatch');
pass(SalesRecipeValidator::validatePurchaseConversion(5, 1000, null) === 5000, 'conversion 5 kg to 5000 base units');
pass(SalesRecipeValidator::validatePurchaseConversion(5, null, null) === 5, 'NULL factor and base default');
pass(SalesRecipeValidator::validatePurchaseConversion(2.5, 2, null) === 5, 'conversion exact fractional purchase quantity');
pass(rejects(fn() => SalesRecipeValidator::validatePurchaseConversion(5, 0, null)), 'zero factor rejected');
pass(rejects(fn() => SalesRecipeValidator::validatePurchaseConversion(5, -1, null)), 'negative factor rejected');
pass(rejects(fn() => SalesRecipeValidator::validatePurchaseConversion(2147483647, 2, null)), 'conversion overflow rejected');
pass(rejects(fn() => SalesRecipeValidator::validatePurchaseConversion(5, 1.5, 7)), 'inconsistent base quantity rejected');
$variant = json_encode(['size' => 'M', 'options' => [], 'toppings' => [12], 'substitutions' => [], 'extras' => [], 'removals' => [], 'price_breakdown' => ['base' => 100, 'size_delta' => 0, 'toppings' => 10, 'subs' => 0, 'unit_price' => 110]], JSON_THROW_ON_ERROR);
pass(SalesRecipeValidator::validateVariant($variant, 1, $lookup, 10)['size'] === 'M', 'valid variant');
$snapshot = json_encode(['version' => 1, 'sold_product_id' => 10, 'sold_product_name' => 'Prepared', 'line_quantity' => 2, 'size' => 'M', 'options' => [], 'unit_price' => 110, 'consumed' => [['product_id' => 11, 'name_snapshot' => 'Ingredient', 'unit' => 'g', 'qty_per_unit' => 20, 'qty_total' => 40, 'consume' => true, 'source' => 'size']]], JSON_THROW_ON_ERROR);
pass(SalesRecipeValidator::validateSnapshot($snapshot, 1, $lookup)['consumed'][0]['qty_total'] === 40, 'valid recipe snapshot');
pass(rejects(fn() => SalesRecipeValidator::validateSnapshot(str_replace('40', '41', $snapshot), 1, $lookup)), 'snapshot quantity mismatch');
$doubleConsume = json_encode(['version' => 1, 'sold_product_id' => 10, 'sold_product_name' => 'Prepared', 'line_quantity' => 1, 'size' => 'M', 'options' => [], 'unit_price' => 110, 'consumed' => [
    ['product_id' => 11, 'name_snapshot' => 'Ingredient', 'unit' => 'g', 'qty_per_unit' => 20, 'qty_total' => 20, 'consume' => true, 'source' => 'size'],
    ['product_id' => 23, 'name_snapshot' => 'Replacement', 'unit' => 'ml', 'qty_per_unit' => 20, 'qty_total' => 20, 'consume' => true, 'source' => 'substitution', 'substituted_from' => 11],
]], JSON_THROW_ON_ERROR);
pass(rejects(fn() => SalesRecipeValidator::validateSnapshot($doubleConsume, 1, $lookup)), 'substitution source and replacement cannot both be consumed');
echo 'PASSED ' . $n . ' recipe/conversion checks' . PHP_EOL;
