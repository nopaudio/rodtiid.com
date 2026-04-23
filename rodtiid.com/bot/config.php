<?php
// ============================================================
//  bot/config.php  —  ตั้งค่าบอทโพสอัตโนมัติ rodtiid.com
// ============================================================

// --- URL เว็บ ---
define('SITE_URL', 'https://rodtiid.com');   // ← เปลี่ยนตามจริง

// --- account บอท (สร้างใน DB ก่อน แล้วใส่ username/password ที่นี่) ---
// แนะนำ: สมัครผ่าน register.php แล้วอนุมัติ verified ใน admin ให้บอท
define('BOT_ACCOUNTS', [
    ['username' => 'trafficbot_bkk',   'password' => 'B0t!Bkk@2025'],
    ['username' => 'trafficbot_north', 'password' => 'B0t!N0rth@2025'],
    ['username' => 'trafficbot_south', 'password' => 'B0t!S0uth@2025'],
    ['username' => 'trafficbot_east',  'password' => 'B0t!3ast@2025'],
    ['username' => 'trafficbot_ne',    'password' => 'B0t!NE@2025'],
]);

// --- category ID ใน DB (ตรวจสอบจากตาราง categories) ---
define('CAT_TRAFFIC',   1);   // รถติด
define('CAT_ACCIDENT',  2);   // อุบัติเหตุ
define('CAT_ROADWORK',  3);   // ซ่อมถนน
define('CAT_FUEL',      4); // flood/น้ำท่วม (ไม่มี fuel ใน DB)   // จุดมีน้ำมันขาย

// --- จำนวนโพสต่อรอบ ---
define('POSTS_PER_RUN',    3);   // รันครั้งนึงโพสกี่อัน
define('MAX_POSTS_PER_DAY', 80); // บอทรวมกันโพสสูงสุดกี่อันต่อวัน

// --- log file ---
define('LOG_FILE', __DIR__ . '/bot.log');
