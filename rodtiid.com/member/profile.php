<?php
/**
 * member/profile.php
 * โปรไฟล์ตัวเอง — แก้ไข username, email, password
 * ดูสถิติ + โพสสาธารณะ
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireLogin();
$uid = $_SESSION['user_id'];

$errors  = [];
$success = '';

// ดึง user
$user = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$user->execute([':id' => $uid]);
$user = $user->fetch(PDO::FETCH_ASSOC);

// ===== POST: บันทึก =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tab = $_POST['tab'] ?? 'info';

    if ($tab === 'info') {
        // แก้ไข username / email
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email']    ?? '');

        if (strlen($username) < 3) $errors[] = 'Username ต้องมีอย่างน้อย 3 ตัวอักษร';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'รูปแบบ Email ไม่ถูกต้อง';

        // ตรวจซ้ำ
        if (empty($errors)) {
            $dup = $pdo->prepare("SELECT id FROM users WHERE username=:u AND id!=:id");
            $dup->execute([':u'=>$username,':id'=>$uid]);
            if ($dup->fetchColumn()) $errors[] = 'Username นี้ถูกใช้แล้ว';

            $dup2 = $pdo->prepare("SELECT id FROM users WHERE email=:e AND id!=:id");
            $dup2->execute([':e'=>$email,':id'=>$uid]);
            if ($dup2->fetchColumn()) $errors[] = 'Email นี้ถูกใช้แล้ว';
        }

        if (empty($errors)) {
            $pdo->prepare("UPDATE users SET username=:u, email=:e WHERE id=:id")
                ->execute([':u'=>$username,':e'=>$email,':id'=>$uid]);
            $_SESSION['username'] = $username;
            $success = 'อัปเดตข้อมูลสำเร็จ';
            $user['username'] = $username;
            $user['email']    = $email;
        }

    } elseif ($tab === 'password') {
        // เปลี่ยนรหัสผ่าน
        $cur_pass  = $_POST['current_password']  ?? '';
        $new_pass  = $_POST['new_password']      ?? '';
        $conf_pass = $_POST['confirm_password']  ?? '';

        if (!password_verify($cur_pass, $user['password'])) $errors[] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
        if (strlen($new_pass) < 6) $errors[] = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร';
        if ($new_pass !== $conf_pass) $errors[] = 'รหัสผ่านใหม่ไม่ตรงกัน';

        if (empty($errors)) {
            $hash = password_hash($new_pass, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password=:p WHERE id=:id")
                ->execute([':p'=>$hash,':id'=>$uid]);
            $success = 'เปลี่ยนรหัสผ่านสำเร็จ';
        }
    }
}

// โพสล่าสุด 6 รายการ
$pub_posts = $pdo->prepare("
    SELECT p.id, p.title, p.views, p.created_at, p.expires_at, p.status,
           c.icon AS cat_icon, c.slug AS cat_slug
    FROM posts p JOIN categories c ON p.category_id=c.id
    WHERE p.user_id=:uid AND p.status='active' AND (p.expires_at IS NULL OR p.expires_at>NOW())
    ORDER BY p.created_at DESC LIMIT 6
");
$pub_posts->execute([':uid'=>$uid]);
$pub_posts = $pub_posts->fetchAll(PDO::FETCH_ASSOC);

// สถิติ
$stats = $pdo->prepare("SELECT COUNT(*) AS total, SUM(views) AS views FROM posts WHERE user_id=:uid AND status!='deleted'");
$stats->execute([':uid'=>$uid]);
$stats = $stats->fetch(PDO::FETCH_ASSOC);

$rank_icons = ['beginner'=>'🔵','reporter'=>'🟢','pro'=>'🟡','star'=>'🔴','verified'=>'⭐'];
$pin_colors = ['traffic'=>'#e53935','accident'=>'#6d4c41','roadwork'=>'#f57c00','flood'=>'#1565c0'];
$pts_to_baht = (float)getSetting($pdo, 'points_to_baht', 0.01);
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>โปรไฟล์ — ThaiRoadReport</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root{ --brand:#e53935; }
  *{ font-family:'Sarabun',sans-serif; }
  body{ background:#f5f5f5; }
  .navbar{ background:var(--brand); }
  .navbar-brand,.nav-link{ color:#fff!important; }

  /* Profile hero */
  .profile-hero{
    background:linear-gradient(135deg,#e53935,#b71c1c);
    border-radius:18px; padding:24px; color:#fff; margin-bottom:16px;
    display:flex; gap:18px; align-items:center; flex-wrap:wrap;
  }
  .avatar-big{
    width:72px; height:72px; border-radius:50%;
    background:rgba(255,255,255,.25); color:#fff;
    display:flex; align-items:center; justify-content:center;
    font-size:2rem; font-weight:700; flex-shrink:0;
    border:3px solid rgba(255,255,255,.4);
  }
  .profile-name{ font-size:1.3rem; font-weight:700; }
  .profile-rank{ font-size:.88rem; opacity:.85; margin-top:2px; }
  .profile-stats{ display:flex; gap:20px; margin-top:10px; flex-wrap:wrap; }
  .ps-item{ text-align:center; }
  .ps-num{ font-size:1.3rem; font-weight:700; }
  .ps-label{ font-size:.73rem; opacity:.8; }

  /* Tabs */
  .edit-tabs{ display:flex; border-bottom:2px solid #e0e0e0; margin-bottom:18px; }
  .etab{
    padding:8px 20px; font-size:.9rem; cursor:pointer;
    border:none; background:transparent; color:#888;
    border-bottom:3px solid transparent; margin-bottom:-2px;
    font-family:'Sarabun',sans-serif; transition:.12s;
  }
  .etab.active{ color:var(--brand); border-bottom-color:var(--brand); font-weight:600; }

  /* Card */
  .s-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.07); overflow:hidden; margin-bottom:16px; }
  .s-header{ padding:12px 18px; font-weight:600; font-size:.93rem; border-bottom:1px solid #f0f0f0; }
  .s-body{ padding:20px; }

  /* Post mini cards */
  .mini-posts{ display:grid; grid-template-columns:1fr 1fr; gap:8px; padding:14px; }
  .mini-post{
    border:1px solid #f0f0f0; border-radius:10px; padding:10px 12px;
    text-decoration:none; color:#333; transition:.12s; display:block;
  }
  .mini-post:hover{ border-color:var(--brand); background:#fff5f5; }
  .mini-post-title{ font-size:.85rem; font-weight:500; margin-bottom:3px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .mini-post-meta{ font-size:.73rem; color:#9e9e9e; }

  /* Password strength */
  .strength-bar{ height:4px; border-radius:999px; background:#e0e0e0; margin-top:6px; overflow:hidden; }
  .strength-fill{ height:100%; border-radius:999px; transition:.3s; }

  .btn-save{ background:var(--brand); color:#fff; border:none; border-radius:10px; padding:10px 28px; font-size:.95rem; font-weight:600; font-family:'Sarabun',sans-serif; cursor:pointer; transition:.15s; }
  .btn-save:hover{ background:#c62828; }
</style>
</head>
<body>

<nav class="navbar px-3 py-2 d-flex align-items-center">
  <a class="navbar-brand fw-bold" href="/"><i class="bi bi-signpost-split-fill me-1"></i>ThaiRoadReport</a>
  <div class="ms-auto d-flex gap-2">
    <a href="/member/dashboard.php" class="nav-link"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a>
    <a href="/logout.php" class="nav-link"><i class="bi bi-box-arrow-right"></i></a>
  </div>
</nav>

<div class="container py-3" style="max-width:680px;">

  <div class="mb-3 d-flex align-items-center gap-2">
    <a href="/member/dashboard.php" class="text-muted text-decoration-none">
      <i class="bi bi-arrow-left-circle-fill fs-5"></i>
    </a>
    <h5 class="mb-0 fw-bold">โปรไฟล์ของฉัน</h5>
  </div>

  <!-- Hero -->
  <div class="profile-hero">
    <div class="avatar-big"><?= strtoupper(mb_substr($user['username'],0,1)) ?></div>
    <div style="flex:1;">
      <div class="profile-name"><?= htmlspecialchars($user['username']) ?></div>
      <div class="profile-rank">
        <?= $rank_icons[$user['rank']] ?? '🔵' ?> <?= ucfirst($user['rank']) ?>
        &nbsp;·&nbsp; สมัครเมื่อ <?= date('d M Y', strtotime($user['created_at'])) ?>
      </div>
      <div class="profile-stats">
        <div class="ps-item">
          <div class="ps-num"><?= number_format($user['points']) ?></div>
          <div class="ps-label">แต้ม</div>
        </div>
        <div class="ps-item">
          <div class="ps-num">฿<?= number_format($user['points'] * $pts_to_baht, 2) ?></div>
          <div class="ps-label">มูลค่า</div>
        </div>
        <div class="ps-item">
          <div class="ps-num"><?= number_format($user['follower_count'] ?? 0) ?></div>
          <div class="ps-label">Followers</div>
        </div>
        <div class="ps-item">
          <div class="ps-num"><?= number_format($stats['total'] ?? 0) ?></div>
          <div class="ps-label">โพส</div>
        </div>
        <div class="ps-item">
          <div class="ps-num"><?= number_format($stats['views'] ?? 0) ?></div>
          <div class="ps-label">วิวรวม</div>
        </div>
      </div>
    </div>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger mb-3">
      <?php foreach ($errors as $e): ?>
        <div><i class="bi bi-x-circle-fill me-1"></i><?= htmlspecialchars($e) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>

  <!-- Edit card -->
  <div class="s-card">
    <div class="s-body">
      <div class="edit-tabs">
        <button class="etab active" onclick="switchTab('info',this)">ข้อมูลส่วนตัว</button>
        <button class="etab" onclick="switchTab('pass',this)">เปลี่ยนรหัสผ่าน</button>
      </div>

      <!-- Info tab -->
      <div id="tab-info">
        <form method="POST">
          <input type="hidden" name="tab" value="info">
          <div class="mb-3">
            <label class="form-label fw-semibold">Username</label>
            <input type="text" name="username" class="form-control"
                   value="<?= htmlspecialchars($user['username']) ?>" required minlength="3">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Email</label>
            <input type="email" name="email" class="form-control"
                   value="<?= htmlspecialchars($user['email']) ?>" required>
          </div>
          <button type="submit" class="btn-save">
            <i class="bi bi-save-fill me-1"></i>บันทึก
          </button>
        </form>
      </div>

      <!-- Password tab -->
      <div id="tab-pass" style="display:none;">
        <form method="POST">
          <input type="hidden" name="tab" value="password">
          <div class="mb-3">
            <label class="form-label fw-semibold">รหัสผ่านปัจจุบัน</label>
            <input type="password" name="current_password" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">รหัสผ่านใหม่</label>
            <input type="password" name="new_password" id="new-pass" class="form-control"
                   required minlength="6" oninput="checkStrength(this.value)">
            <div class="strength-bar"><div class="strength-fill" id="strength-fill"></div></div>
            <div id="strength-label" style="font-size:.75rem;color:#888;margin-top:3px;"></div>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">ยืนยันรหัสผ่านใหม่</label>
            <input type="password" name="confirm_password" class="form-control" required minlength="6">
          </div>
          <button type="submit" class="btn-save">
            <i class="bi bi-shield-lock-fill me-1"></i>เปลี่ยนรหัสผ่าน
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- Public posts -->
  <?php if (!empty($pub_posts)): ?>
  <div class="s-card">
    <div class="s-header"><i class="bi bi-geo-alt-fill text-danger me-2"></i>โพสที่กำลัง Active</div>
    <div class="mini-posts">
      <?php foreach ($pub_posts as $p):
        $color = $pin_colors[$p['cat_slug']] ?? '#999';
      ?>
      <a class="mini-post" href="/post_view.php?id=<?= $p['id'] ?>">
        <div class="mini-post-title">
          <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:<?= $color ?>;margin-right:4px;"></span>
          <?= $p['cat_icon'] ?> <?= htmlspecialchars(mb_substr($p['title'],0,30)) ?>
        </div>
        <div class="mini-post-meta">
          <i class="bi bi-eye-fill"></i> <?= number_format($p['views']) ?>
          &nbsp;·&nbsp; <?= timeAgo($p['created_at']) ?>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <div style="padding:0 14px 14px;">
      <a href="/member/history.php" style="font-size:.83rem;color:var(--brand);text-decoration:none;">
        ดูประวัติโพสทั้งหมด →
      </a>
    </div>
  </div>
  <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function switchTab(tab, btn) {
  document.querySelectorAll('.etab').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  document.getElementById('tab-info').style.display = tab==='info' ? '' : 'none';
  document.getElementById('tab-pass').style.display = tab==='pass' ? '' : 'none';
}
function checkStrength(v) {
  let score = 0;
  if (v.length >= 6)  score++;
  if (v.length >= 10) score++;
  if (/[A-Z]/.test(v)) score++;
  if (/[0-9]/.test(v)) score++;
  if (/[^A-Za-z0-9]/.test(v)) score++;
  const colors = ['#ef5350','#ff7043','#ffa726','#66bb6a','#43a047'];
  const labels = ['อ่อนมาก','อ่อน','พอใช้','ดี','แข็งแรง'];
  const pct = score * 20;
  document.getElementById('strength-fill').style.width  = pct+'%';
  document.getElementById('strength-fill').style.background = colors[score-1]||'#e0e0e0';
  document.getElementById('strength-label').textContent = labels[score-1]||'';
}

// ถ้า error เกิดจาก tab password ให้เปิด tab นั้น
<?php if (!empty($errors) && ($_POST['tab']??'') === 'password'): ?>
switchTab('pass', document.querySelectorAll('.etab')[1]);
<?php endif; ?>
</script>
</body>
</html>
