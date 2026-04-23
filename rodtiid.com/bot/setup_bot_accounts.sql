-- ============================================================
--  bot/setup_bot_accounts.sql
--  รันครั้งเดียวเพื่อสร้าง account บอท + ให้ verified ทันที
--  แก้ password_hash ก่อน: php -r "echo password_hash('B0t!Bkk@2025', PASSWORD_DEFAULT);"
-- ============================================================

-- ⚠️  ก่อนใช้ให้ generate password_hash ใหม่ด้วยคำสั่งด้านล่าง แล้วแทนที่ '$2y$...'
-- php -r "echo password_hash('B0t!Bkk@2025',   PASSWORD_DEFAULT); echo PHP_EOL;"
-- php -r "echo password_hash('B0t!N0rth@2025', PASSWORD_DEFAULT); echo PHP_EOL;"
-- php -r "echo password_hash('B0t!S0uth@2025', PASSWORD_DEFAULT); echo PHP_EOL;"
-- php -r "echo password_hash('B0t!3ast@2025',  PASSWORD_DEFAULT); echo PHP_EOL;"
-- php -r "echo password_hash('B0t!NE@2025',    PASSWORD_DEFAULT); echo PHP_EOL;"

INSERT INTO users
    (username, email, password, role, status, is_verified, points, rank)
VALUES
    ('trafficbot_bkk',   'bot_bkk@rodtiid.internal',   '$2y$REPLACE_HASH_BKK$',   'bot', 'active', 1, 100, 'Pro'),
    ('trafficbot_north', 'bot_north@rodtiid.internal',  '$2y$REPLACE_HASH_NORTH$', 'bot', 'active', 1, 100, 'Pro'),
    ('trafficbot_south', 'bot_south@rodtiid.internal',  '$2y$REPLACE_HASH_SOUTH$', 'bot', 'active', 1, 100, 'Pro'),
    ('trafficbot_east',  'bot_east@rodtiid.internal',   '$2y$REPLACE_HASH_EAST$',  'bot', 'active', 1, 100, 'Pro'),
    ('trafficbot_ne',    'bot_ne@rodtiid.internal',     '$2y$REPLACE_HASH_NE$',    'bot', 'active', 1, 100, 'Pro');

-- ให้แต้มเริ่มต้น 100 แต้ม เพื่อป้องกัน quota ต่ออายุโพส
-- is_verified = 1 เพื่อให้โพสได้ไม่จำกัด (ไม่ติด 3 โพส/วัน)
-- role = 'bot' (optional ถ้า DB รองรับ ใช้ 'user' ก็ได้)
