<?php
/**
 * member/verify.php
 * ยื่นคำขอยืนยันตัวตน — Admin อนุมัติให้ยศ verified + แต้มโบนัส
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireLogin();
$uid = $_SESSION['user_id'];

$user = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$user->execute([':id' => $uid]);
$user = $user->fetch(PDO::FETCH_ASSOC);

// เช็ค is_verified จาก field จริง ไม่ใช่จาก rank
// (rank='verified' ถูก Admin ตั้งได้ แต่ is_verified=1 คือสถานะที่ถูกต้อง)
$already_verified = (bool)$user['is_verified'];

// ตรวจคำขอที่รอดำเนินการ
$req_key    = 'verify_request_' . $uid;
$req_stmt   = $pdo->prepare("SELECT `value` FROM settings WHERE `key`=:k");
$req_stmt->execute([':k' => $req_key]);
$pending_req = $req_stmt->fetchColumn(); // JSON string หรือ false

// ถ้า is_verified=1 แล้ว แต่ pending_req ยังค้างอยู่ใน DB → ลบทิ้งทันที
// (กรณี Admin อนุมัติผ่านช่องทางเก่าที่ไม่ได้ลบ key)
if ($already_verified && $pending_req) {
    $pdo->prepare("DELETE FROM settings WHERE `key`=?")->execute([$req_key]);
    $pending_req = false;
}

$errors  = [];
$success = '';

$pts_verify = (int)getSetting($pdo, 'points_verify', 20);

// ===== POST: ส่งคำขอ =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$already_verified && !$pending_req) {
    $real_name = trim($_POST['real_name'] ?? '');
    $id_number = trim($_POST['id_number'] ?? '');
    $reason    = trim($_POST['reason']    ?? '');

    if (strlen($real_name) < 3) $errors[] = 'กรุณากรอกชื่อ-นามสกุลจริง';
    if (strlen($id_number) < 4) $errors[] = 'กรุณากรอกเลขบัตรประชาชน / เลขนิติบุคคล';
    if (strlen($reason) < 10)   $errors[] = 'กรุณาอธิบายเหตุผลอย่างน้อย 10 ตัวอักษร';

    // อัพโหลดรูปยืนยัน (optional)
    $doc_path = null;
    if (!empty($_FILES['id_doc']['name'])) {
        $dir = '../uploads/verify/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $ext = strtolower(pathinfo($_FILES['id_doc']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','pdf'])) {
            $errors[] = 'ไฟล์ต้องเป็น jpg/png/pdf';
        } else {
            $fname = 'verify_'.$uid.'_'.time().'.'.$ext;
            if (move_uploaded_file($_FILES['id_doc']['tmp_name'], $dir.$fname)) {
                $doc_path = $fname;
            } else {
                $errors[] = 'อัพโหลดไฟล์ไม่สำเร็จ';
            }
        }
    }

    if (empty($errors)) {
        $payload = json_encode([
            'real_name' => $real_name,
            'id_number' => $id_number,
            'reason'    => $reason,
            'doc_path'  => $doc_path,
            'submitted' => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE);

        $pdo->prepare("
            INSERT INTO settings (`key`,`value`) VALUES (:k,:v)
            ON DUPLICATE KEY UPDATE `value`=:v2
        ")->execute([':k'=>$req_key, ':v'=>$payload, ':v2'=>$payload]);

        $pending_req = $payload;
        $success = 'ส่งคำขอยืนยันตัวตนสำเร็จ! Admin จะตรวจสอบและแจ้งผลภายใน 24-48 ชั่วโมง';
    }
}

$pending_data = $pending_req ? json_decode($pending_req, true) : null;

$rank_benefits = [
    'reporter' => ['🟢 Reporter','โพสได้ไม่จำกัด','แสดงผลในแผนที่ปกติ'],
    'pro'      => ['🟡 Pro','ปลดล็อกโพสทุกประเภท','ไอคอนพิเศษบนแผนที่'],
    'star'     => ['🔴 Star','แลกเงินได้','แสดงผลพิเศษ','ชื่อเด่นในฟีด'],
    'verified' => ['⭐ Verified','ยืนยันตัวตนแล้ว','ได้รับแต้มโบนัส '.$pts_verify.' แต้ม','ไอคอน ⭐ ในโปรไฟล์','ปลดล็อกโควตาโพส'],
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ยืนยันตัวตน — ThaiRoadReport</title>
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

  /* Already verified */
  .verified-banner{
    background:linear-gradient(135deg,#1565c0,#0d47a1);
    color:#fff; border-radius:18px; padding:28px 24px; text-align:center;
    margin-bottom:16px;
  }

  /* Pending card */
  .pending-card{
    background:#e3f2fd; border-radius:14px; padding:20px 22px;
    border-left:4px solid #1976d2; margin-bottom:16px;
  }

  /* Benefits */
  .benefits-grid{ display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:16px; }
  .benefit-card{
    background:#fff; border-radius:12px; padding:14px 16px;
    box-shadow:0 1px 6px rgba(0,0,0,.06);
  }
  .benefit-title{ font-weight:600; font-size:.9rem; margin-bottom:6px; }
  .benefit-item{ font-size:.8rem; color:#555; margin-bottom:3px; }
  .benefit-item::before{ content:'✓ '; color:#43a047; }

  /* Form card */
  .form-card{
    background:#fff; border-radius:16px;
    box-shadow:0 1px 8px rgba(0,0,0,.07);
    overflow:hidden; margin-bottom:16px;
  }
  .form-header{ background:var(--brand); color:#fff; padding:14px 20px; font-weight:600; }
  .form-body{ padding:22px; }

  /* Privacy note */
  .privacy-note{
    background:#f5f5f5; border-radius:10px; padding:12px 16px;
    font-size:.82rem; color:#666; margin-bottom:16px;
  }

  .btn-submit{
    background:var(--brand); color:#fff; border:none;
    border-radius:12px; padding:11px 32px;
    font-size:.95rem; font-weight:600;
    font-family:'Sarabun',sans-serif; cursor:pointer; transition:.15s;
  }
  .btn-submit:hover{ background:#c62828; }

  /* Steps */
  .steps{ display:flex; gap:0; margin-bottom:20px; }
  .step{
    flex:1; text-align:center; padding:10px;
    font-size:.8rem; color:#bbb; position:relative;
  }
  .step.done{ color:#43a047; }
  .step.current{ color:var(--brand); font-weight:600; }
  .step-num{
    width:28px; height:28px; border-radius:50%;
    background:#e0e0e0; color:#888;
    display:flex; align-items:center; justify-content:center;
    margin:0 auto 4px; font-size:.85rem; font-weight:700;
  }
  .step.done .step-num{ background:#43a047; color:#fff; }
  .step.current .step-num{ background:var(--brand); color:#fff; }
  .step::after{
    content:''; position:absolute; top:24px; left:50%; width:100%;
    height:2px; background:#e0e0e0;
  }
  .step:last-child::after{ display:none; }
  .step.done::after{ background:#43a047; }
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

<div class="container py-3" style="max-width:620px;">

  <div class="mb-3 d-flex align-items-center gap-2">
    <a href="/member/dashboard.php" class="text-muted text-decoration-none">
      <i class="bi bi-arrow-left-circle-fill fs-5"></i>
    </a>
    <h5 class="mb-0 fw-bold">ยืนยันตัวตน</h5>
  </div>

  <?php if ($already_verified): ?>
  <!-- Already verified -->
  <div class="verified-banner">
    <div style="font-size:3rem;">⭐</div>
    <div class="fw-bold mt-2" style="font-size:1.2rem;">บัญชีนี้ได้รับการยืนยันแล้ว!</div>
    <div style="opacity:.85; margin-top:6px; font-size:.9rem;">ยศปัจจุบัน: <?= ucfirst($user['rank']) ?></div>
    <a href="/member/dashboard.php" class="btn btn-sm mt-3" style="background:rgba(255,255,255,.2);color:#fff;border-radius:999px;">
      กลับ Dashboard
    </a>
  </div>

  <?php elseif ($pending_data): ?>
  <!-- Pending -->
  <div class="pending-card">
    <div class="fw-semibold mb-2" style="color:#1565c0; font-size:.95rem;">
      <i class="bi bi-hourglass-split me-1"></i>คำขอของคุณอยู่ระหว่างการตรวจสอบ
    </div>
    <div style="font-size:.87rem; color:#333;">
      ส่งคำขอเมื่อ <?= date('d/m/Y H:i', strtotime($pending_data['submitted'])) ?>
    </div>
    <div style="font-size:.83rem; color:#555; margin-top:4px;">
      Admin จะตรวจสอบและแจ้งผลภายใน 24-48 ชั่วโมง
    </div>
    <div class="mt-3" style="font-size:.8rem; color:#1976d2;">
      <i class="bi bi-info-circle-fill me-1"></i>
      เมื่อได้รับการอนุมัติ คุณจะได้รับโบนัส <strong><?= $pts_verify ?> แต้ม</strong>
    </div>
  </div>

  <!-- Steps -->
  <div class="steps">
    <div class="step done"><div class="step-num">✓</div>กรอกข้อมูล</div>
    <div class="step current"><div class="step-num">2</div>รอตรวจสอบ</div>
    <div class="step"><div class="step-num">3</div>ได้รับยืนยัน</div>
  </div>

  <?php else: ?>

  <?php if ($success): ?>
    <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>
  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
      <?php foreach ($errors as $e): ?>
        <div><i class="bi bi-x-circle-fill me-1"></i><?= htmlspecialchars($e) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <!-- Benefits -->
  <div class="benefits-grid">
    <?php foreach ($rank_benefits as $rank => $perks): ?>
    <div class="benefit-card <?= $rank==='verified'?'border border-warning':'' ?>">
      <div class="benefit-title"><?= $perks[0] ?></div>
      <?php for ($i=1; $i<count($perks); $i++): ?>
        <div class="benefit-item"><?= $perks[$i] ?></div>
      <?php endfor; ?>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Form -->
  <div class="form-card">
    <div class="form-header">
      <i class="bi bi-shield-check me-2"></i>กรอกข้อมูลยืนยันตัวตน
    </div>
    <div class="form-body">

      <div class="privacy-note">
        <i class="bi bi-lock-fill me-1"></i>
        ข้อมูลของคุณจะถูกเก็บเป็นความลับและใช้เพื่อยืนยันตัวตนเท่านั้น
        ไม่มีการเปิดเผยต่อสาธารณะ
      </div>

      <form method="POST" enctype="multipart/form-data">
        <div class="mb-3">
          <label class="form-label fw-semibold">ชื่อ-นามสกุลจริง <span class="text-danger">*</span></label>
          <input type="text" name="real_name" class="form-control"
                 placeholder="ชื่อ-นามสกุล ตามบัตรประชาชน" required>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">เลขบัตรประชาชน / เลขนิติบุคคล <span class="text-danger">*</span></label>
          <input type="text" name="id_number" class="form-control"
                 placeholder="xxxxxxxxxxxxxx" maxlength="20" required>
          <div class="form-text">ใช้เพื่อตรวจสอบตัวตนเท่านั้น ไม่เปิดเผยสาธารณะ</div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">เหตุผลที่ต้องการยืนยัน <span class="text-danger">*</span></label>
          <textarea name="reason" class="form-control" rows="3"
                    placeholder="เช่น เป็นนักข่าว / ผู้ใช้ถนนประจำ / ต้องการปลดโควตาโพส..."
                    required minlength="10"></textarea>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">เอกสารประกอบ (ไม่บังคับ)</label>
          <input type="file" name="id_doc" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
          <div class="form-text">รูปถ่ายบัตรประชาชน / เอกสารยืนยัน (jpg/png/pdf)</div>
        </div>

        <button type="submit" class="btn-submit">
          <i class="bi bi-send-fill me-2"></i>ส่งคำขอยืนยันตัวตน
        </button>
      </form>
    </div>
  </div>

  <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
