<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/includes/money.php';
require_once dirname(__DIR__).'/includes/v61.php';
$n = 0;
function ok(bool $pass, string $name): void { global $n; $n++; if (!$pass) throw new RuntimeException('FAIL '.$name); echo "PASS $name\n"; }
ok(sales_format_money(50000) === '50.000', '50000');
ok(sales_format_money(1500000) === '1.500.000', '1.5m');
ok(sales_format_money(25000.5) === '25.000,5', 'one decimal');
ok(sales_format_money(25000.75) === '25.000,75', 'two decimals');
ok(sales_format_money(100000.00) === '100.000', 'strip zeros');
ok(sales_format_money(50000, true) === '50.000 đ', 'suffix');
ok(sales_parse_money('50.000') === 50000.0, 'parse grouped');
ok(sales_parse_money('25.000,5') === 25000.5, 'parse vn decimal');
ok(sales_parse_money('25000,5') === 25000.5, 'parse comma');
ok(sales_parse_money('25000.75') === 25000.75, 'parse western decimal');
ok(sales_parse_money('1,500,000.5') === 1500000.5, 'parse western grouped');
ok(v61_amount('25.000') === 25000, 'v61 grouped integer');
ok(v61_amount('25000') === 25000, 'v61 plain');
$threw = false; try { v61_amount('12.5'); } catch (DomainException $e) { $threw = true; }
ok($threw, 'v61 reject fraction');
echo "PASSED $n money checks\n";
