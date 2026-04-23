# 🤖 rodtiid.com — Traffic Bot

บอทโพสข้อมูลจราจรอัตโนมัติ ทำให้เว็บดูมีชีวิตชีวาก่อนที่จะมีสมาชิกจริง

---

## 📁 ไฟล์ในโฟลเดอร์นี้

| ไฟล์ | หน้าที่ |
|---|---|
| `config.php` | ตั้งค่า URL / account บอท / จำนวนโพส |
| `locations.php` | จุดถนนสำคัญ 70+ จุดทั่วไทย + ข้อความโพส |
| `traffic_bot.php` | script หลัก (รันด้วย PHP CLI) |
| `setup_bot_accounts.sql` | SQL สร้าง account บอทใน DB |

---

## 🚀 ขั้นตอนติดตั้ง

### 1. วางไฟล์บนเซิร์ฟเวอร์
```
/public_html/bot/
    ├── config.php
    ├── locations.php
    ├── traffic_bot.php
    └── setup_bot_accounts.sql
```

### 2. ป้องกันการเข้าถึงจาก browser
เพิ่มใน `/public_html/bot/.htaccess`:
```apache
Deny from all
```

### 3. สร้าง account บอทใน DB

**Generate password hash ก่อน:**
```bash
php -r "echo password_hash('B0t!Bkk@2025',   PASSWORD_DEFAULT); echo PHP_EOL;"
php -r "echo password_hash('B0t!N0rth@2025', PASSWORD_DEFAULT); echo PHP_EOL;"
php -r "echo password_hash('B0t!S0uth@2025', PASSWORD_DEFAULT); echo PHP_EOL;"
php -r "echo password_hash('B0t!3ast@2025',  PASSWORD_DEFAULT); echo PHP_EOL;"
php -r "echo password_hash('B0t!NE@2025',    PASSWORD_DEFAULT); echo PHP_EOL;"
```

แทนที่ `$2y$REPLACE_HASH_XXX$` ใน `setup_bot_accounts.sql` แล้วรัน SQL ใน phpMyAdmin

### 4. แก้ config.php
```php
define('SITE_URL', 'https://rodtiid.com');  // ← ใส่ URL จริง
```

### 5. ทดสอบรัน
```bash
cd /public_html
php bot/traffic_bot.php
```
ดู log ที่ `bot/bot.log`

### 6. ตั้ง Cron Job (cPanel → Cron Jobs)
```
# โพสทุก 30 นาที (เหมาะสม)
*/30 * * * * php /home/username/public_html/bot/traffic_bot.php >> /dev/null 2>&1

# หรือทุกชั่วโมง (conservative)
0 * * * * php /home/username/public_html/bot/traffic_bot.php >> /dev/null 2>&1
```

---

## ⚙️ ปรับแต่งความถี่

แก้ใน `config.php`:
```php
define('POSTS_PER_RUN',     3);   // โพสกี่อันต่อรอบ
define('MAX_POSTS_PER_DAY', 40);  // สูงสุดต่อวัน
```

| Cron | POSTS_PER_RUN | ผลลัพธ์ |
|---|---|---|
| ทุก 30 นาที | 3 | ~144 โพส/วัน (ลด MAX ด้วย) |
| ทุก 1 ชั่วโมง | 3 | ~72 โพส/วัน |
| ทุก 1 ชั่วโมง | 2 | ~48 โพส/วัน ✅ แนะนำ |

---

## 🧠 Logic สมจริง

| เวลา | ประเภทโพสที่เน้น |
|---|---|
| 06:00–09:00 น. | รถติด 57% / อุบัติเหตุ 29% / ซ่อมถนน 14% |
| 10:00–15:00 น. | รถติด 33% / ซ่อมถนน 33% / น้ำมัน 17% |
| 16:00–20:00 น. | รถติด 57% / อุบัติเหตุ 29% / ซ่อมถนน 14% |
| 21:00–05:00 น. | อุบัติเหตุ 50% / รถติด 25% / ซ่อมถนน 25% |

- พิกัดมี **jitter ±200 ม.** ทำให้หมุดไม่ซ้อนกันเป๊ะ
- **สลับ account** ทุกรอบ ดูเป็นธรรมชาติ
- delay **1–4 วินาที** ระหว่างโพส
- **70+ จุด** ทั่วไทย มี weight ตามความหนาแน่น (กทม.สูงกว่า)

---

## 📋 ดู Log
```bash
tail -f bot/bot.log
# หรือนับโพสวันนี้
grep "$(date +%Y-%m-%d)" bot/bot.log | grep POST_OK | wc -l
```
