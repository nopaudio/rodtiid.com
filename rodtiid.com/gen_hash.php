<?php
/**
 * gen_hash.php
 * ======================================================
 * รันไฟล์นี้ 1 ครั้ง เพื่อสร้าง Admin + User ทดสอบ
 * แล้ว ** ลบไฟล์นี้ทิ้งทันที ** หลังใช้งาน!
 *
 * วิธีใช้:
 *   https://yourdomain.com/gen_hash.php
 * ======================================================
 */

// ป้องกัน รันซ้ำ — เปลี่ยน false → true หลังรันครั้งแรก
define('ALREADY_RUN', false);

if (ALREADY_RUN) {
    die('<h2 style="color:red">⚠ ลบไฟล์นี้ออกจาก server แล้วครับ!</h2>');
}

require_once 'includes/db.php';

// ======================================================
// ตั้งค่า accounts ที่ต้องการสร้าง
// ======================================================
$accounts = [
    [
        'username' => 'admin',
        'email'    => 'admin@thairoadreport.com',
        'password' => 'Admin@1234',          // ← เปลี่ยนได้
        'role'     => 'admin',
        'rank'     => 'verified',
        'points'   => 0,
    ],
    [
        'username' => 'testuser',
        'email'    => 'test@thairoadreport.com',
        'password' => 'Test@1234',           // ← เปลี่ยนได้
        'role'     => 'user',
        'rank'     => 'reporter',
        'points'   => 100,
    ],
];

$results = [];

foreach ($accounts as $acc) {
    $hash = password_hash($acc['password'], PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("
            INSERT INTO users (username, email, password, role, rank, status, points, follower_count, created_at)
            VALUES (:u, :e, :p, :role, :rank, 'active', :pts, 0, NOW())
            ON DUPLICATE KEY UPDATE
                password = VALUES(password),
                role     = VALUES(role),
                rank     = VALUES(rank),
                status   = 'active'
        ");
        $stmt->execute([
            ':u'    => $acc['username'],
            ':e'    => $acc['email'],
            ':p'    => $hash,
            ':role' => $acc['role'],
            ':rank' => $acc['rank'],
            ':pts'  => $acc['points'],
        ]);

        $results[] = [
            'status'   => 'success',
            'username' => $acc['username'],
            'password' => $acc['password'],
            'role'     => $acc['role'],
            'hash'     => $hash,
        ];
    } catch (PDOException $e) {
        $results[] = [
            'status'   => 'error',
            'username' => $acc['username'],
            'error'    => $e->getMessage(),
        ];
    }
}

// ======================================================
// แสดงผล
// ======================================================
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>Setup Accounts</title>
<style>
  body{ font-family:sans-serif; max-width:700px; margin:40px auto; background:#f5f5f5; }
  .card{ background:#fff; border-radius:12px; padding:24px; margin-bottom:16px; box-shadow:0 2px 8px rgba(0,0,0,.1); }
  .ok{ border-left:4px solid #43a047; }
  .err{ border-left:4px solid #e53935; }
  code{ background:#f0f0f0; padding:2px 8px; border-radius:4px; font-size:.9rem; }
  .warn{ background:#fff3e0; border:1px solid #f57c00; border-radius:10px; padding:14px 18px; margin-bottom:20px; }
  table{ width:100%; border-collapse:collapse; }
  td,th{ padding:8px 12px; text-align:left; border-bottom:1px solid #eee; font-size:.9rem; }
  th{ background:#fafafa; font-weight:600; }
</style>
</head>
<body>

<h2>🔧 ThaiRoadReport — Account Setup</h2>

<div class="warn">
  ⚠ <strong>สำคัญมาก:</strong> ลบไฟล์ <code>gen_hash.php</code> ออกจาก server ทันทีหลังใช้งาน!
</div>

<?php foreach ($results as $r): ?>
<div class="card <?= $r['status']==='success'?'ok':'err' ?>">
  <?php if ($r['status'] === 'success'): ?>
    <h3 style="margin:0 0 12px;">✅ <?= htmlspecialchars($r['username']) ?> (<?= $r['role'] ?>)</h3>
    <table>
      <tr><th>Username</th><td><code><?= htmlspecialchars($r['username']) ?></code></td></tr>
      <tr><th>Password</th><td><code><?= htmlspecialchars($r['password']) ?></code></td></tr>
      <tr><th>Role</th><td><code><?= $r['role'] ?></code></td></tr>
      <tr><th>Hash (bcrypt)</th><td style="word-break:break-all;font-size:.78rem;color:#666;"><?= $r['hash'] ?></td></tr>
    </table>
  <?php else: ?>
    <h3 style="color:#e53935;margin:0 0 8px;">❌ <?= htmlspecialchars($r['username']) ?></h3>
    <code><?= htmlspecialchars($r['error']) ?></code>
  <?php endif; ?>
</div>
<?php endforeach; ?>

<div class="card" style="background:#e8f5e9;border-left:4px solid #2e7d32;">
  <h3 style="margin:0 0 10px;">🔗 ลิงก์สำคัญ</h3>
  <table>
    <tr><th>หน้าเว็บหลัก</th><td><a href="/">/</a></td></tr>
    <tr><th>Login</th><td><a href="/login.php">/login.php</a></td></tr>
    <tr><th>Admin Dashboard</th><td><a href="/admin/">/admin/</a></td></tr>
    <tr><th>Member Dashboard</th><td><a href="/member/dashboard.php">/member/dashboard.php</a></td></tr>
  </table>
</div>

<div class="warn">
  🗑 <strong>ลบไฟล์นี้ทันที:</strong><br>
  <code>rm /public_html/gen_hash.php</code><br>
  หรือลบผ่าน File Manager ใน cPanel
</div>

</body>
</html>
