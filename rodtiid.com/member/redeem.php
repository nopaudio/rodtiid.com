<?php
/**
 * member/redeem.php
 * แลกแต้มเป็นเงิน — ตรวจเงื่อนไข + ส่งคำขอ
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireLogin();
$uid = $_SESSION['user_id'];

// Settings
$redeem_min_pts = (int)getSetting($pdo, 'redeem_min_points', 500);
$redeem_min_flw = (int)getSetting($pdo, 'redeem_min_followers', 100);
$pts_to_baht    = (float)getSetting($pdo, 'points_to_baht', 0.01);

// User
$user = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$user->execute([':id' => $uid]);
$user = $user->fetch(PDO::FETCH_ASSOC);

$can_redeem = $user['points'] >= $redeem_min_pts
           && ($user['follower_count'] ?? 0) >= $redeem_min_flw;

// คำขอที่รอดำเนินการ
$pending = $pdo->prepare("
    SELECT * FROM redeem_requests WHERE user_id = :uid AND status = 'pending'
");
$pending->execute([':uid' => $uid]);
$pending = $pending->fetch(PDO::FETCH_ASSOC);

// ประวัติคำขอ 5 ล่าสุด
$history = $pdo->prepare("
    SELECT * FROM redeem_requests WHERE user_id = :uid
    ORDER BY created_at DESC LIMIT 5
");
$history->execute([':uid' => $uid]);
$history = $history->fetchAll(PDO::FETCH_ASSOC);

$errors  = [];
$success = false;
$msg     = '';

// ===== POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_redeem && !$pending) {

    $points_req = (int)($_POST['points'] ?? 0);
    $bank_name  = trim($_POST['bank_name'] ?? '');
    $bank_acc   = trim($_POST['bank_acc']  ?? '');
    $bank_num   = trim($_POST['bank_num']  ?? '');

    // Validate
    if ($points_req < $redeem_min_pts)
        $errors[] = "แต้มขั้นต่ำที่แลกได้ $redeem_min_pts แต้ม";
    if ($points_req > $user['points'])
        $errors[] = 'แต้มไม่พอ';
    if (strlen($bank_name) < 3)
        $errors[] = 'กรุณากรอกชื่อธนาคาร';
    if (strlen($bank_acc) < 3)
        $errors[] = 'กรุณากรอกชื่อบัญชี';
    if (!preg_match('/^\d{10,13}$/', $bank_num))
        $errors[] = 'เลขบัญชีต้องเป็นตัวเลข 10-13 หลัก';

    if (empty($errors)) {
        $baht = $points_req * $pts_to_baht;

        // หักแต้ม
        $pdo->prepare("UPDATE users SET points = points - :pts WHERE id = :id")
            ->execute([':pts' => $points_req, ':id' => $uid]);

        addPoints($pdo, $uid, -$points_req, 'redeem');

        // สร้างคำขอ
        $pdo->prepare("
            INSERT INTO redeem_requests (user_id, points, baht, bank_name, bank_acc, bank_num, status, created_at)
            VALUES (:uid, :pts, :baht, :bname, :bacc, :bnum, 'pending', NOW())
        ")->execute([
            ':uid'   => $uid,
            ':pts'   => $points_req,
            ':baht'  => $baht,
            ':bname' => $bank_name,
            ':bacc'  => $bank_acc,
            ':bnum'  => $bank_num,
        ]);

        $success = true;
        $msg = "ส่งคำขอแลก $points_req แต้ม = ฿" . number_format($baht, 2) . " สำเร็จ!";

        // Reload user
        $user_stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
        $user_stmt->execute([':id' => $uid]);
        $user = $user_stmt->fetch(PDO::FETCH_ASSOC);

        // Reload pending
        $pend2 = $pdo->prepare("SELECT * FROM redeem_requests WHERE user_id = :uid AND status = 'pending'");
        $pend2->execute([':uid' => $uid]);
        $pending = $pend2->fetch(PDO::FETCH_ASSOC);
    }
}

$status_map = [
    'pending'  => ['label'=>'รอดำเนินการ', 'color'=>'#f57c00', 'bg'=>'#fff8e1'],
    'approved' => ['label'=>'โอนแล้ว',     'color'=>'#2e7d32', 'bg'=>'#e8f5e9'],
    'rejected' => ['label'=>'ปฏิเสธ',      'color'=>'#c62828', 'bg'=>'#ffebee'],
];

$banks = ['กสิกรไทย','ไทยพาณิชย์','กรุงเทพ','กรุงไทย','กรุงศรี','ทหารไทยธนชาต','ออมสิน','ธ.ก.ส.'];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>แลกเงิน — ThaiRoadReport</title>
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

  /* Balance card */
  .balance-card{
    background:linear-gradient(135deg,#e53935,#b71c1c);
    color:#fff; border-radius:18px; padding:22px;
    margin-bottom:16px; position:relative; overflow:hidden;
  }
  .balance-card::before{
    content:'💰'; position:absolute; right:20px; top:50%;
    transform:translateY(-50%); font-size:4rem; opacity:.15;
  }
  .balance-pts{ font-size:2.4rem; font-weight:700; line-height:1; }
  .balance-baht{ font-size:1rem; opacity:.8; margin-top:4px; }

  /* Condition pills */
  .cond-pill{
    display:inline-flex; align-items:center; gap:6px;
    border-radius:999px; padding:5px 14px; font-size:.83rem;
    margin:3px 4px 3px 0;
  }
  .cond-ok{ background:#e8f5e9; color:#2e7d32; }
  .cond-fail{ background:#ffebee; color:#c62828; }

  /* Form card */
  .form-card{
    background:#fff; border-radius:16px;
    box-shadow:0 1px 8px rgba(0,0,0,.07);
    overflow:hidden; margin-bottom:16px;
  }
  .form-header{
    background:#f5f5f5; padding:12px 20px;
    font-weight:600; font-size:.95rem; border-bottom:1px solid #eee;
  }
  .form-body{ padding:20px; }

  /* Slider */
  input[type=range]{
    width:100%; accent-color:var(--brand);
  }
  .pts-calc{
    background:#f5f5f5; border-radius:10px;
    padding:10px 16px; margin-top:8px;
    display:flex; justify-content:space-between;
    font-size:.9rem;
  }
  .calc-baht{ font-weight:700; color:#2e7d32; font-size:1.1rem; }

  /* Submit */
  .btn-redeem{
    width:100%; background:var(--brand); color:#fff;
    border:none; border-radius:12px; padding:12px;
    font-size:1rem; font-weight:600; cursor:pointer;
    transition:.15s; font-family:'Sarabun',sans-serif;
  }
  .btn-redeem:hover{ background:#c62828; }
  .btn-redeem:disabled{ opacity:.5; cursor:not-allowed; }

  /* Locked banner */
  .locked-banner{
    background:#fff8e1; border-radius:14px; padding:20px;
    border:2px dashed #f9a825; text-align:center;
    margin-bottom:16px;
  }

  /* Pending card */
  .pending-card{
    background:#e3f2fd; border-radius:14px; padding:18px 20px;
    border-left:4px solid #1976d2; margin-bottom:16px;
  }

  /* History */
  .hist-row{
    display:flex; align-items:center; gap:10px;
    padding:10px 20px; border-bottom:1px solid #f0f0f0;
  }
  .hist-row:last-child{ border-bottom:none; }
  .hist-status{
    border-radius:999px; padding:3px 12px; font-size:.78rem; font-weight:600;
  }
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

<div class="container py-3" style="max-width:600px;">

  <div class="mb-3 d-flex align-items-center gap-2">
    <a href="/member/dashboard.php" class="text-muted text-decoration-none">
      <i class="bi bi-arrow-left-circle-fill fs-5"></i>
    </a>
    <h5 class="mb-0 fw-bold">แลกแต้มเป็นเงิน</h5>
  </div>

  <!-- Success -->
  <?php if ($success): ?>
  <div class="alert alert-success mb-3">
    <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($msg) ?>
    <br><small>Admin จะโอนเงินภายใน 3-7 วันทำการ</small>
  </div>
  <?php endif; ?>

  <!-- Errors -->
  <?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-3">
    <?php foreach ($errors as $e): ?>
      <div><i class="bi bi-x-circle-fill me-1"></i><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Balance -->
  <div class="balance-card">
    <div style="opacity:.85;font-size:.9rem;">แต้มคงเหลือ</div>
    <div class="balance-pts"><?= number_format($user['points']) ?> <span style="font-size:1rem;">แต้ม</span></div>
    <div class="balance-baht">≈ ฿<?= number_format($user['points'] * $pts_to_baht, 2) ?></div>
  </div>

  <!-- Conditions -->
  <div class="form-card mb-3">
    <div class="form-header"><i class="bi bi-shield-check me-2"></i>เงื่อนไขการแลก</div>
    <div class="form-body">
      <div>
        <span class="cond-pill <?= $user['points'] >= $redeem_min_pts ? 'cond-ok':'cond-fail' ?>">
          <?= $user['points'] >= $redeem_min_pts ? '✓':'✗' ?>
          <?= number_format($user['points']) ?>/<?= number_format($redeem_min_pts) ?> แต้ม
        </span>
        <span class="cond-pill <?= ($user['follower_count']??0) >= $redeem_min_flw ? 'cond-ok':'cond-fail' ?>">
          <?= ($user['follower_count']??0) >= $redeem_min_flw ? '✓':'✗' ?>
          <?= $user['follower_count']??0 ?>/<?= $redeem_min_flw ?> ผู้ติดตาม
        </span>
        <span class="cond-pill <?= !$pending ? 'cond-ok':'cond-fail' ?>">
          <?= !$pending ? '✓':'✗' ?>
          <?= $pending ? 'มีคำขอรอดำเนินการ' : 'ไม่มีคำขอค้างอยู่' ?>
        </span>
      </div>
      <div class="mt-2" style="font-size:.82rem; color:#757575;">
        อัตราแลก: 1 แต้ม = ฿<?= $pts_to_baht ?> &nbsp;|&nbsp;
        แลกขั้นต่ำ <?= number_format($redeem_min_pts) ?> แต้ม
      </div>
    </div>
  </div>

  <!-- Pending -->
  <?php if ($pending): ?>
  <div class="pending-card">
    <div class="fw-semibold" style="color:#1565c0; margin-bottom:4px;">
      <i class="bi bi-hourglass-split me-1"></i>มีคำขอรอดำเนินการอยู่
    </div>
    <div style="font-size:.88rem;">
      <?= number_format($pending['points']) ?> แต้ม = <strong>฿<?= number_format($pending['baht'],2) ?></strong>
      &nbsp;·&nbsp; ส่งเมื่อ <?= timeAgo($pending['created_at']) ?>
    </div>
    <div style="font-size:.82rem; color:#555; margin-top:4px;">
      <?= $pending['bank_name'] ?> — <?= $pending['bank_acc'] ?>
      (<?= substr($pending['bank_num'],0,3).'xxx'.substr($pending['bank_num'],-3) ?>)
    </div>
  </div>
  <?php endif; ?>

  <!-- Form -->
  <?php if ($can_redeem && !$pending): ?>
  <div class="form-card">
    <div class="form-header"><i class="bi bi-cash-stack me-2"></i>ยื่นคำขอแลกเงิน</div>
    <div class="form-body">
      <form method="POST">

        <div class="mb-3">
          <label class="form-label fw-semibold">จำนวนแต้มที่ต้องการแลก</label>
          <input type="range" id="pts-range" name="points"
                 min="<?= $redeem_min_pts ?>"
                 max="<?= $user['points'] ?>"
                 step="<?= max(1, (int)($redeem_min_pts/10)) ?>"
                 value="<?= $redeem_min_pts ?>">
          <div class="pts-calc">
            <span><b id="pts-val"><?= $redeem_min_pts ?></b> แต้ม</span>
            <span class="calc-baht">฿<span id="baht-val"><?= number_format($redeem_min_pts * $pts_to_baht, 2) ?></span></span>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">ธนาคาร</label>
          <select name="bank_name" class="form-select" required>
            <option value="">-- เลือกธนาคาร --</option>
            <?php foreach ($banks as $b): ?>
              <option value="<?= $b ?>"><?= $b ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">ชื่อบัญชี</label>
          <input type="text" name="bank_acc" class="form-control"
                 placeholder="ชื่อ-นามสกุล ตามสมุดบัญชี" required>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">เลขบัญชี</label>
          <input type="text" name="bank_num" class="form-control"
                 placeholder="เลขบัญชี 10-13 หลัก" inputmode="numeric"
                 pattern="\d{10,13}" maxlength="13" required>
        </div>

        <div class="alert alert-warning py-2" style="font-size:.83rem;">
          <i class="bi bi-exclamation-triangle-fill me-1"></i>
          กรุณาตรวจสอบข้อมูลให้ถูกต้อง เมื่อส่งคำขอแล้วจะหักแต้มทันที
        </div>

        <button type="submit" class="btn-redeem">
          <i class="bi bi-send-fill me-2"></i>ส่งคำขอแลกเงิน
        </button>

      </form>
    </div>
  </div>

  <?php elseif (!$can_redeem): ?>
  <div class="locked-banner">
    <div style="font-size:2.5rem;">🔒</div>
    <div class="fw-semibold mt-2">ยังไม่ถึงเงื่อนไขการแลก</div>
    <div class="text-muted mt-1" style="font-size:.88rem;">
      ต้องมีแต้มอย่างน้อย <?= number_format($redeem_min_pts) ?> แต้ม
      และผู้ติดตาม <?= number_format($redeem_min_flw) ?> คน
    </div>
    <a href="/member/post_create.php" class="btn btn-sm mt-3"
       style="background:var(--brand);color:#fff;border-radius:999px;">
      <i class="bi bi-plus-circle me-1"></i>ไปรายงานเพิ่มเพื่อสะสมแต้ม
    </a>
  </div>
  <?php endif; ?>

  <!-- History -->
  <?php if (!empty($history)): ?>
  <div class="form-card">
    <div class="form-header"><i class="bi bi-clock-history me-2"></i>ประวัติการแลกเงิน</div>
    <?php foreach ($history as $h):
      $st = $status_map[$h['status']] ?? ['label'=>$h['status'],'color'=>'#555','bg'=>'#f5f5f5'];
    ?>
    <div class="hist-row">
      <div style="flex:1;">
        <div class="fw-500" style="font-size:.9rem;">
          <?= number_format($h['points']) ?> แต้ม = <strong>฿<?= number_format($h['baht'],2) ?></strong>
        </div>
        <div style="font-size:.78rem; color:#9e9e9e;">
          <?= $h['bank_name'] ?> &nbsp;·&nbsp; <?= timeAgo($h['created_at']) ?>
        </div>
      </div>
      <span class="hist-status" style="background:<?= $st['bg'] ?>;color:<?= $st['color'] ?>;">
        <?= $st['label'] ?>
      </span>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const ptsTobaht = <?= $pts_to_baht ?>;
const slider = document.getElementById('pts-range');
if (slider) {
  slider.addEventListener('input', () => {
    document.getElementById('pts-val').textContent  = parseInt(slider.value).toLocaleString();
    document.getElementById('baht-val').textContent =
      (parseInt(slider.value) * ptsTobaht).toLocaleString('th-TH', {minimumFractionDigits:2});
  });
}
</script>
</body>
</html>
