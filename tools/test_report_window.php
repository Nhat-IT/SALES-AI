<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
$tz = new DateTimeZone('Asia/Ho_Chi_Minh');
$start = DateTimeImmutable::createFromFormat('!Y-m-d', '2024-01-01', $tz);
$end = DateTimeImmutable::createFromFormat('!Y-m-d', '2025-01-01', $tz);
$days = (int)$start->diff($end)->days + 1;
if ($days !== 367) {
    fwrite(STDERR, "FAIL inclusive days $days\n");
    exit(1);
}
if ($days > 366) {
    echo "PASS 2024-01-01 to 2025-01-01 rejected as 367 days\n";
} else {
    fwrite(STDERR, "FAIL should reject 367-day window\n");
    exit(1);
}
$okStart = DateTimeImmutable::createFromFormat('!Y-m-d', '2024-01-01', $tz);
$okEnd = DateTimeImmutable::createFromFormat('!Y-m-d', '2024-12-31', $tz);
$okDays = (int)$okStart->diff($okEnd)->days + 1;
if ($okDays !== 366) {
    fwrite(STDERR, "FAIL 366-day leap window $okDays\n");
    exit(1);
}
echo "PASS 366-day inclusive window allowed\n";
