<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ── Timezone ไทย (สำคัญมาก — ต้องตั้งก่อน require ทุกอย่าง) ──
date_default_timezone_set('Asia/Bangkok');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/locations.php';

function bot_log($msg) {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n";
    echo $line;
    file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

function get_today_post_count() {
    if (!file_exists(LOG_FILE)) return 0;
    $today = date('Y-m-d');
    $count = 0;
    $lines = file(LOG_FILE);
    foreach ($lines as $line) {
        if (strpos($line, $today) !== false && strpos($line, '[POST_OK]') !== false) {
            $count++;
        }
    }
    return $count;
}

function pick_category() {
    $hour = (int) date('H');
    // CAT: 1=รถติด 2=อุบัติเหตุ 3=ซ่อมถนน (ไม่ใช้ 4=flood)
    if (($hour >= 6 && $hour <= 9) || ($hour >= 16 && $hour <= 20)) {
        // เร่งด่วน: รถติด 60% อุบัติเหตุ 30% ซ่อม 10%
        $pool = array(1,1,1,1,1,1,2,2,2,3);
    } elseif ($hour >= 10 && $hour <= 15) {
        // กลางวัน: รถติด 50% อุบัติเหตุ 30% ซ่อม 20%
        $pool = array(1,1,1,1,1,2,2,2,3,3);
    } else {
        // กลางคืน: รถติด 40% อุบัติเหตุ 40% ซ่อม 20%
        $pool = array(1,1,1,1,2,2,2,2,3,3);
    }
    shuffle($pool);
    return $pool[0];
}

function pick_location() {
    $locations = BOT_LOCATIONS;
    $total = 0;
    foreach ($locations as $loc) { $total += $loc['weight']; }
    $rand = mt_rand(1, $total);
    $cum = 0;
    foreach ($locations as $loc) {
        $cum += $loc['weight'];
        if ($rand <= $cum) return $loc;
    }
    return $locations[array_rand($locations)];
}

function build_message($cat, $loc) {
    $templates = POST_MESSAGES[$cat];
    $tpl = $templates[array_rand($templates)];
    $from = FROM_LOCATIONS[array_rand(FROM_LOCATIONS)];
    $nearby = NEARBY_LOCATIONS[array_rand(NEARBY_LOCATIONS)];
    $msg = str_replace('{loc}', $loc['name'], $tpl);
    $msg = str_replace('{from}', $from, $msg);
    $msg = str_replace('{nearby}', $nearby, $msg);
    return $msg;
}

function build_title($cat, $loc) {
    $titles = array(
        CAT_TRAFFIC  => array('รถติด', 'จราจรหนาแน่น', 'รถหนาแน่น', 'ติดยาว', 'จราจรติดขัด'),
        CAT_ACCIDENT => array('อุบัติเหตุ', 'รถชน', 'เกิดเหตุ', 'อุบัติเหตุด่วน', 'รถล้ม'),
        CAT_ROADWORK => array('ซ่อมถนน', 'ปิดถนน', 'งานก่อสร้าง', 'ซ่อมสะพาน', 'ปิดเลน'),
        CAT_FUEL     => array('มีน้ำมันขาย', 'น้ำมันปกติ', 'ปั๊มเปิดบริการ'),
    );
    $prefix = $titles[$cat][array_rand($titles[$cat])];
    return mb_substr($prefix . ' ' . $loc['name'], 0, 100);
}

function jitter_coords($lat, $lng) {
    $jitter = 0.002;
    return array(
        'lat' => $lat + (mt_rand(-100, 100) / 100 * $jitter),
        'lng' => $lng + (mt_rand(-100, 100) / 100 * $jitter),
    );
}

function do_curl($url, $cookie, $post_data = null) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR,  $cookie);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    if ($post_data !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
    }
    $body = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return array('body' => $body, 'http_code' => $info['http_code']);
}

function create_post_via_api($username, $password, $data) {
    $base_url = SITE_URL;
    $cookie   = '/tmp/bot_' . md5($username) . '.txt';

    // ลบ cookie เก่าทิ้งก่อนทุกครั้ง เพื่อให้ได้ session ใหม่สะอาด
    if (file_exists($cookie)) unlink($cookie);

    // Step 1: GET หน้า login ก่อน เพื่อรับ session cookie เริ่มต้น
    do_curl($base_url . '/login.php', $cookie);

    // Step 2: POST login
    $res = do_curl($base_url . '/login.php', $cookie, array(
        'login'    => $username,
        'password' => $password,
        'remember' => '1',
    ));

    if ($res['http_code'] !== 200) {
        bot_log('[ERROR] Login HTTP ' . $res['http_code'] . ' for ' . $username);
        return false;
    }

    // Step 3: เช็คว่า login สำเร็จโดยดึงหน้า member/dashboard.php
    $check = do_curl($base_url . '/member/dashboard.php', $cookie);
    if (strpos($check['body'], 'logout') === false && strpos($check['body'], 'dashboard') === false) {
        bot_log('[ERROR] Login check failed for ' . $username . ' (body len=' . strlen($check['body']) . ')');
        return false;
    }

    // Step 4: POST สร้างโพส
    $res2 = do_curl($base_url . '/api/create_post.php', $cookie, array(
        'category_id' => $data['category_id'],
        'title'       => $data['title'],
        'description' => $data['description'],
        'lat'         => $data['lat'],
        'lng'         => $data['lng'],
        'place_name'  => $data['place_name'] ?? '',
    ));

    $json = json_decode($res2['body'], true);
    if (!empty($json['success'])) {
        bot_log('[POST_OK] ' . $username . ' | cat=' . $data['category_id'] . ' | ' . $data['description']);
        return true;
    } else {
        $err = isset($json['message']) ? $json['message'] : substr($res2['body'], 0, 150);
        bot_log('[POST_FAIL] ' . $username . ' | ' . $err);
        return false;
    }
}

// ── MAIN ──────────────────────────────────────────────────
bot_log('=== Bot started ===');

$today_count = get_today_post_count();
if ($today_count >= MAX_POSTS_PER_DAY) {
    bot_log('[SKIP] Daily limit (' . $today_count . '/' . MAX_POSTS_PER_DAY . ')');
    exit(0);
}

$to_post  = min(POSTS_PER_RUN, MAX_POSTS_PER_DAY - $today_count);
bot_log('Today: ' . $today_count . '/' . MAX_POSTS_PER_DAY . ' | Will post: ' . $to_post);

$accounts = BOT_ACCOUNTS;
shuffle($accounts);

$success = 0;
for ($i = 0; $i < $to_post; $i++) {
    $account  = $accounts[$i % count($accounts)];
    $cat      = pick_category();
    $location = pick_location();
    $coords   = jitter_coords($location['lat'], $location['lng']);
    $message  = build_message($cat, $location);

    bot_log('Posting [' . ($i+1) . '/' . $to_post . '] as ' . $account['username'] . ' | ' . $location['name']);

    $ok = create_post_via_api(
        $account['username'],
        $account['password'],
        array(
            'category_id' => $cat,
            'title'       => build_title($cat, $location),
            'description' => $message,
            'lat'         => round($coords['lat'], 6),
            'lng'         => round($coords['lng'], 6),
            'place_name'  => $location['name'],
        )
    );

    if ($ok) $success++;
    if ($i < $to_post - 1) sleep(2);
}

bot_log('=== Done: ' . $success . '/' . $to_post . ' posted ===');
exit(0);
