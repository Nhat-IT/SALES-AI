<?php
declare(strict_types=1);

/** Display-only money format. Database values stay numeric. vi: 50.000,5 đ · en: 50,000.5 VND */
function sales_format_money(mixed $value, bool $suffix = false): string
{
    $en = function_exists('sales_locale') && sales_locale() === 'en';
    $dec = $en ? '.' : ',';
    $thou = $en ? ',' : '.';
    $unit = $en ? ' VND' : ' đ';
    if ($value === null || $value === '') {
        $formatted = '0';
        return $suffix ? $formatted.$unit : $formatted;
    }
    $n = (float)$value;
    if (!is_finite($n)) {
        $formatted = '0';
        return $suffix ? $formatted.$unit : $formatted;
    }
    $rounded = round($n, 4);
    if (abs($rounded - round($rounded)) < 0.0000001) {
        $formatted = number_format((float)round($rounded), 0, $dec, $thou);
    } else {
        $formatted = rtrim(rtrim(number_format($rounded, 4, $dec, $thou), '0'), $dec);
    }
    return $suffix ? $formatted.$unit : $formatted;
}

/**
 * Parse user/API money text to float. Accepts 50.000, 25000,5, 25000.5, 25,000.75.
 * Returns null for empty input. Throws DomainException when invalid.
 */
function sales_parse_money(mixed $value, float $max = 1000000000000.0): ?float
{
    if ($value === null) return null;
    if (is_int($value) || is_float($value)) {
        if (!is_finite((float)$value) || (float)$value < 0 || (float)$value > $max) {
            throw new DomainException('Số tiền không hợp lệ.');
        }
        return (float)$value;
    }
    if (!is_scalar($value)) throw new DomainException('Số tiền không hợp lệ.');
    $s = trim((string)$value);
    $s = str_replace(["\xc2\xa0", ' ', 'đ', 'Đ', '₫'], '', $s);
    if ($s === '') return null;
    if (!preg_match('/^[0-9.,]+$/D', $s)) throw new DomainException('Số tiền không hợp lệ.');
    $lastComma = strrpos($s, ',');
    $lastDot = strrpos($s, '.');
    if ($lastComma !== false && $lastDot !== false) {
        if ($lastComma > $lastDot) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }
    } elseif ($lastComma !== false) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    } elseif ($lastDot !== false) {
        if (preg_match('/^\d{1,3}(\.\d{3})+$/D', $s)) {
            $s = str_replace('.', '', $s);
        } elseif (!preg_match('/^\d+\.\d{1,4}$/D', $s)) {
            throw new DomainException('Số tiền không hợp lệ.');
        }
    }
    if (!is_numeric($s)) throw new DomainException('Số tiền không hợp lệ.');
    $n = (float)$s;
    if ($n < 0 || $n > $max) throw new DomainException('Số tiền vượt giới hạn.');
    return $n;
}
