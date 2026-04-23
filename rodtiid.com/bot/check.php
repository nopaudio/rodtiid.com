<?php
// วางไฟล์นี้ที่ /public_html/bot/check.php
// เปิด browser ไปที่ https://rodtiid.com/bot/check.php
// แล้วลบทิ้งหลังใช้งาน!

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre>";
echo "=== PHP Version: " . PHP_VERSION . "\n";
echo "=== SAPI: " . php_sapi_name() . "\n";
echo "=== Current dir: " . __DIR__ . "\n\n";

echo "=== ลองโหลด config.php ===\n";
if (file_exists(__DIR__ . '/config.php')) {
    echo "config.php: พบไฟล์ ✓\n";
    require_once __DIR__ . '/config.php';
    echo "SITE_URL = " . SITE_URL . "\n";
    echo "BOT_ACCOUNTS count = " . count(BOT_ACCOUNTS) . "\n";
} else {
    echo "config.php: ไม่พบไฟล์ ✗\n";
}

echo "\n=== ลองโหลด locations.php ===\n";
if (file_exists(__DIR__ . '/locations.php')) {
    echo "locations.php: พบไฟล์ ✓\n";
    require_once __DIR__ . '/locations.php';
    echo "BOT_LOCATIONS count = " . count(BOT_LOCATIONS) . "\n";
} else {
    echo "locations.php: ไม่พบไฟล์ ✗\n";
}

echo "\n=== ลองโหลด traffic_bot.php ===\n";
if (file_exists(__DIR__ . '/traffic_bot.php')) {
    echo "traffic_bot.php: พบไฟล์ ✓\n";
} else {
    echo "traffic_bot.php: ไม่พบไฟล์ ✗\n";
}

echo "\n=== ทดสอบ curl (ต้องการโพสผ่าน API) ===\n";
echo "curl enabled: " . (function_exists('curl_init') ? "✓" : "✗ ไม่มี curl!") . "\n";

echo "\n=== ทดสอบ write log ===\n";
$log = __DIR__ . '/bot.log';
$ok = file_put_contents($log, "[test] " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
echo "เขียน log ได้: " . ($ok !== false ? "✓" : "✗ permission denied") . "\n";

echo "\n=== เสร็จ — ลบไฟล์นี้ทิ้งหลังใช้งาน! ===\n";
echo "</pre>";
