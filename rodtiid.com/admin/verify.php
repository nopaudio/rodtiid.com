<?php
/**
 * admin/verify.php
 * จัดการคำขอยืนยันตัวตน — อนุมัติ / ปฏิเสธ
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireLogin();
// ตรวจว่าเป็น admin
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: /');
    exit;
}

$msg = '';
$msg_type = 'success';

// ===== ACTION: อนุมัติ =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $target_uid = (int)($_POST['uid'] ?? 0);
    $action     = $_POST['action'];
    $req_key    = 'verify_request_' . $target_uid;

    // ดึง request ก่อน
    $req_stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :k");
    $req_stmt->execute([':k' => $req_key]);
    $req_json = $req_stmt->fetchColumn();

    if ($req_json && $target_uid > 0) {
        if ($action === 'approve') {
            $pts_verify = (int)getSetting($pdo, 'points_verify', 20);

            // *** แก้ไขหลัก: ต้อง set is_verified=1 พร้อมกับ rank='verified' ***
            // ถ้าไม่ set is_verified=1 → verify.php จะไม่แสดงว่า "ยืนยันแล้ว"
            // และ updateRank() จะ override rank กลับเป็น pro/reporter ทันที
            $pdo->prepare("UPDATE users SET rank = 'verified', is_verified = 1 WHERE id = :id")
                ->execute([':id' => $target_uid]);

            // ให้แต้มโบนัส (เช็คว่ายังไม่เคยได้รับไปก่อนหน้า)
            $already_got = $pdo->prepare("SELECT COUNT(*) FROM points_log WHERE user_id=? AND reason='verified_bonus'");
            $already_got->execute([$target_uid]);
            if ((int)$already_got->fetchColumn() === 0) {
                addPoints($pdo, $target_uid, $pts_verify, 'verified_bonus', 'Admin อนุมัติ verified');
            }

            // *** ลบ updateRank() ออก เพราะมันจะ override rank='verified' กลับ ***
            // (updateRank ใช้ is_verified เป็นเงื่อนไข star rank เท่านั้น ไม่รู้จัก verified rank)

            // ลบ request ออกจาก settings
            $pdo->prepare("DELETE FROM settings WHERE `key` = :k")
                ->execute([':k' => $req_key]);

            // เก็บประวัติว่า approved
            $pdo->prepare("
                INSERT INTO settings (`key`, `value`)
                VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE `value` = :v2
            ")->execute([
                ':k'  => 'verify_approved_' . $target_uid,
                ':v'  => date('Y-m-d H:i:s'),
                ':v2' => date('Y-m-d H:i:s'),
            ]);

            // redirect ป้องกัน resubmit และ 500 หลัง output
            header('Location: /admin/verify.php?msg=approved');
            exit;

        } elseif ($action === 'reject') {
            $reject_reason = trim($_POST['reject_reason'] ?? 'ข้อมูลไม่ครบถ้วน');

            // ลบ request ออก (ให้ user ส่งใหม่ได้)
            $pdo->prepare("DELETE FROM settings WHERE `key` = :k")
                ->execute([':k' => $req_key]);

            // เก็บเหตุผลปฏิเสธ ให้ user ดูได้
            $pdo->prepare("
                INSERT INTO settings (`key`, `value`)
                VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE `value` = :v2
            ")->execute([
                ':k'  => 'verify_rejected_' . $target_uid,
                ':v'  => $reject_reason,
                ':v2' => $reject_reason,
            ]);

            header('Location: /admin/verify.php?msg=rejected');
            exit;
        }
    }
}

// แสดง flash message จาก redirect
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'approved') {
        $msg      = '✅ อนุมัติยืนยันตัวตนสำเร็จ';
        $msg_type = 'success';
    } elseif ($_GET['msg'] === 'rejected') {
        $msg      = '❌ ปฏิเสธคำขอแล้ว';
        $msg_type = 'danger';
    }
}

// ===== ดึงคำขอทั้งหมดจาก settings =====
$all_reqs_stmt = $pdo->query("SELECT `key`, `value` FROM settings WHERE `key` LIKE 'verify_request_%'");
$all_reqs_raw  = $all_reqs_stmt->fetchAll(PDO::FETCH_ASSOC);

// แปลงเป็น array พร้อม user info
$requests = [];
foreach ($all_reqs_raw as $row) {
    $uid_from_key = (int)str_replace('verify_request_', '', $row['key']);
    $data = json_decode($row['value'], true);
    if (!$data || !$uid_from_key) continue;

    // ดึงข้อมูล user
    $u = $pdo->prepare("SELECT id, username, email, rank, points, created_at FROM users WHERE id = :id");
    $u->execute([':id' => $uid_from_key]);
    $user_row = $u->fetch(PDO::FETCH_ASSOC);
    if (!$user_row) continue;

    $requests[] = [
        'uid'       => $uid_from_key,
        'user'      => $user_row,
        'req'       => $data,
    ];
}

// เรียงตาม submitted ล่าสุดก่อน
usort($requests, fn($a, $b) =>
    strtotime($b['req']['submitted'] ?? '0') - strtotime($a['req']['submitted'] ?? '0')
);

$total = count($requests);
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>จัดการยืนยันตัวตน — Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root { --brand:#e53935; --admin:#1a237e; }
  * { font-family: 'Sarabun', sans-serif; }
  body { background: #f0f2f5; }

  /* Navbar */
  .navbar { background: var(--admin); }
  .navbar-brand, .nav-link { color: #fff !important; }

  /* Page header */
  .page-header {
    background: #fff;
    border-radius: 16px;
    padding: 20px 24px;
    margin-bottom: 20px;
    box-shadow: 0 1px 8px rgba(0,0,0,.07);
    display: flex;
    align-items: center;
    gap: 16px;
  }
  .page-icon {
    width: 52px; height: 52px;
    background: linear-gradient(135deg, #e53935, #b71c1c);
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.5rem; flex-shrink: 0;
  }
  .badge-count {
    background: var(--brand);
    color: #fff;
    border-radius: 999px;
    padding: 3px 12px;
    font-size: .82rem;
    font-weight: 600;
  }

  /* Request card */
  .req-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 1px 8px rgba(0,0,0,.07);
    overflow: hidden;
    margin-bottom: 16px;
    border-left: 4px solid #e53935;
    transition: box-shadow .15s;
  }
  .req-card:hover { box-shadow: 0 4px 20px rgba(0,0,0,.12); }

  .req-header {
    padding: 14px 20px;
    background: #fafafa;
    border-bottom: 1px solid #f0f0f0;
    display: flex;
    align-items: center;
    gap: 12px;
  }
  .user-avatar {
    width: 42px; height: 42px;
    background: linear-gradient(135deg, #e53935, #ff7043);
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    color: #fff; font-weight: 700; font-size: 1.1rem; flex-shrink: 0;
  }
  .user-name { font-weight: 600; font-size: .97rem; }
  .user-meta { font-size: .78rem; color: #888; }

  .req-body { padding: 18px 20px; }

  /* Info grid */
  .info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 14px;
  }
  .info-item {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 10px 14px;
  }
  .info-label { font-size: .73rem; color: #888; margin-bottom: 3px; text-transform: uppercase; letter-spacing: .5px; }
  .info-value { font-size: .9rem; font-weight: 500; color: #333; }

  /* Reason box */
  .reason-box {
    background: #fff8e1;
    border-radius: 10px;
    padding: 12px 16px;
    font-size: .88rem;
    color: #5d4037;
    margin-bottom: 14px;
    border-left: 3px solid #f9a825;
  }

  /* Doc preview */
  .doc-preview {
    background: #e3f2fd;
    border-radius: 10px;
    padding: 10px 14px;
    font-size: .85rem;
    color: #1565c0;
    margin-bottom: 14px;
    display: flex;
    align-items: center;
    gap: 8px;
  }

  /* Action area */
  .req-actions {
    padding: 14px 20px;
    border-top: 1px solid #f0f0f0;
    background: #fafafa;
    display: flex;
    gap: 10px;
    align-items: flex-start;
    flex-wrap: wrap;
  }

  .btn-approve {
    background: #2e7d32; color: #fff; border: none;
    border-radius: 10px; padding: 9px 22px;
    font-size: .9rem; font-weight: 600;
    font-family: 'Sarabun', sans-serif;
    cursor: pointer; transition: .15s;
    display: flex; align-items: center; gap: 6px;
  }
  .btn-approve:hover { background: #1b5e20; }

  .btn-reject {
    background: #fff; color: #e53935;
    border: 2px solid #e53935;
    border-radius: 10px; padding: 8px 20px;
    font-size: .9rem; font-weight: 600;
    font-family: 'Sarabun', sans-serif;
    cursor: pointer; transition: .15s;
    display: flex; align-items: center; gap: 6px;
  }
  .btn-reject:hover { background: #fff5f5; }

  /* Reject form */
  .reject-form {
    display: none;
    width: 100%;
    margin-top: 8px;
  }
  .reject-form.show { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }

  /* Empty state */
  .empty-state {
    background: #fff;
    border-radius: 16px;
    padding: 48px 24px;
    text-align: center;
    box-shadow: 0 1px 8px rgba(0,0,0,.07);
  }

  /* Rank badge */
  .rank-pill {
    display: inline-block;
    border-radius: 999px;
    padding: 2px 10px;
    font-size: .75rem;
    font-weight: 600;
  }
  .rank-beginner { background: #e3f2fd; color: #1565c0; }
  .rank-reporter { background: #e8f5e9; color: #2e7d32; }
  .rank-pro      { background: #fff8e1; color: #f57c00; }
  .rank-star     { background: #fce4ec; color: #c62828; }

  /* Submitted time */
  .submitted-badge {
    margin-left: auto;
    font-size: .78rem;
    color: #aaa;
    white-space: nowrap;
  }

  /* Alert flash */
  .flash-msg {
    border-radius: 12px;
    padding: 12px 18px;
    margin-bottom: 16px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 10px;
  }
</style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar px-3 py-2 d-flex align-items-center">
  <a class="navbar-brand fw-bold" href="/admin/">
    <i class="bi bi-shield-fill me-1"></i>Admin Panel
  </a>
  <div class="ms-auto d-flex gap-3">
    <a href="/admin/members.php" class="nav-link"><i class="bi bi-people-fill me-1"></i>สมาชิก</a>
    <a href="/admin/posts.php" class="nav-link"><i class="bi bi-geo-alt-fill me-1"></i>โพส</a>
    <a href="/admin/verify.php" class="nav-link fw-bold" style="border-bottom:2px solid #fff;">
      <i class="bi bi-patch-check-fill me-1"></i>Verify
      <?php if ($total > 0): ?>
        <span class="badge bg-warning text-dark ms-1"><?= $total ?></span>
      <?php endif; ?>
    </a>
    <a href="/" class="nav-link"><i class="bi bi-house-fill"></i></a>
  </div>
</nav>

<div class="container py-4" style="max-width: 780px;">

  <!-- Flash message -->
  <?php if ($msg): ?>
  <div class="flash-msg alert-<?= $msg_type ?> alert">
    <?= $msg ?>
  </div>
  <?php endif; ?>

  <!-- Page Header -->
  <div class="page-header">
    <div class="page-icon">⭐</div>
    <div>
      <div class="fw-bold" style="font-size: 1.1rem;">คำขอยืนยันตัวตน</div>
      <div style="font-size: .85rem; color: #888; margin-top: 2px;">ตรวจสอบเอกสารและอนุมัติ / ปฏิเสธ</div>
    </div>
    <?php if ($total > 0): ?>
    <span class="badge-count ms-auto"><?= $total ?> รายการรอดำเนินการ</span>
    <?php endif; ?>
  </div>

  <!-- Request list -->
  <?php if (empty($requests)): ?>
  <div class="empty-state">
    <div style="font-size: 3.5rem; margin-bottom: 12px;">✅</div>
    <div class="fw-bold" style="font-size: 1.05rem; color: #333;">ไม่มีคำขอรอดำเนินการ</div>
    <div style="color: #aaa; font-size: .88rem; margin-top: 6px;">คำขอยืนยันตัวตนทั้งหมดได้รับการดำเนินการแล้ว</div>
  </div>

  <?php else: ?>
  <?php foreach ($requests as $item):
    $u   = $item['user'];
    $req = $item['req'];
    $rank_class = 'rank-' . ($u['rank'] ?? 'beginner');
    $avatar_char = mb_strtoupper(mb_substr($u['username'], 0, 1));
    $submitted_th = date('d/m/Y H:i', strtotime($req['submitted'] ?? 'now'));
  ?>

  <div class="req-card">
    <!-- Header: user info -->
    <div class="req-header">
      <div class="user-avatar"><?= $avatar_char ?></div>
      <div>
        <div class="user-name">
          <?= htmlspecialchars($u['username']) ?>
          <span class="rank-pill <?= $rank_class ?> ms-1"><?= ucfirst($u['rank'] ?? 'beginner') ?></span>
        </div>
        <div class="user-meta">
          <i class="bi bi-envelope-fill me-1"></i><?= htmlspecialchars($u['email']) ?>
          &nbsp;·&nbsp;
          <i class="bi bi-star-fill me-1"></i><?= number_format($u['points']) ?> แต้ม
          &nbsp;·&nbsp;
          ID: <?= $u['id'] ?>
        </div>
      </div>
      <div class="submitted-badge">
        <i class="bi bi-clock me-1"></i><?= $submitted_th ?>
      </div>
    </div>

    <!-- Body: request details -->
    <div class="req-body">
      <div class="info-grid">
        <div class="info-item">
          <div class="info-label">ชื่อ-นามสกุลจริง</div>
          <div class="info-value"><?= htmlspecialchars($req['real_name'] ?? '-') ?></div>
        </div>
        <div class="info-item">
          <div class="info-label">เลขบัตรประชาชน / นิติบุคคล</div>
          <div class="info-value">
            <?php
              // แสดงแค่ 4 ตัวท้าย เพื่อความปลอดภัย
              $id_num = $req['id_number'] ?? '-';
              echo strlen($id_num) > 4
                ? str_repeat('•', strlen($id_num) - 4) . substr($id_num, -4)
                : $id_num;
            ?>
          </div>
        </div>
      </div>

      <!-- เหตุผล -->
      <div class="reason-box">
        <strong>เหตุผล:</strong> <?= htmlspecialchars($req['reason'] ?? '-') ?>
      </div>

      <!-- เอกสาร -->
      <?php if (!empty($req['doc_path'])): ?>
      <div class="doc-preview">
        <i class="bi bi-file-earmark-image-fill" style="font-size: 1.2rem;"></i>
        <div>
          <strong>แนบเอกสาร:</strong> <?= htmlspecialchars($req['doc_path']) ?>
        </div>
        <a href="/uploads/verify/<?= htmlspecialchars($req['doc_path']) ?>"
           target="_blank"
           class="btn btn-sm ms-auto"
           style="background:#1565c0; color:#fff; border-radius:8px; font-size:.8rem;">
          <i class="bi bi-eye-fill me-1"></i>ดูไฟล์
        </a>
      </div>
      <?php else: ?>
      <div style="font-size:.82rem; color:#bbb; margin-bottom:10px;">
        <i class="bi bi-file-earmark-x me-1"></i>ไม่ได้แนบเอกสาร
      </div>
      <?php endif; ?>
    </div>

    <!-- Actions -->
    <div class="req-actions">
      <!-- Approve -->
      <form method="POST" onsubmit="return confirm('อนุมัติยืนยันตัวตนให้ <?= htmlspecialchars($u['username']) ?> ?')">
        <input type="hidden" name="uid" value="<?= $u['id'] ?>">
        <input type="hidden" name="action" value="approve">
        <button type="submit" class="btn-approve">
          <i class="bi bi-check-circle-fill"></i> อนุมัติ
        </button>
      </form>

      <!-- Reject toggle -->
      <button class="btn-reject" type="button"
              onclick="toggleReject(<?= $u['id'] ?>)">
        <i class="bi bi-x-circle-fill"></i> ปฏิเสธ
      </button>

      <!-- Reject form (hidden) -->
      <form method="POST" class="reject-form" id="reject-form-<?= $u['id'] ?>"
            onsubmit="return confirm('ปฏิเสธคำขอของ <?= htmlspecialchars($u['username']) ?> ?')">
        <input type="hidden" name="uid" value="<?= $u['id'] ?>">
        <input type="hidden" name="action" value="reject">
        <input type="text" name="reject_reason"
               class="form-control form-control-sm"
               placeholder="ระบุเหตุผล เช่น เอกสารไม่ครบ"
               style="border-radius:8px; font-family:'Sarabun',sans-serif; min-width:220px;"
               value="ข้อมูลไม่ครบถ้วน">
        <button type="submit"
                style="background:#e53935;color:#fff;border:none;border-radius:8px;padding:6px 16px;font-family:'Sarabun',sans-serif;font-weight:600;cursor:pointer;white-space:nowrap;">
          ยืนยันปฏิเสธ
        </button>
        <button type="button" onclick="toggleReject(<?= $u['id'] ?>)"
                style="background:#f5f5f5;color:#666;border:none;border-radius:8px;padding:6px 14px;font-family:'Sarabun',sans-serif;cursor:pointer;">
          ยกเลิก
        </button>
      </form>
    </div>
  </div>

  <?php endforeach; ?>
  <?php endif; ?>

</div>

<script>
function toggleReject(uid) {
  const form = document.getElementById('reject-form-' + uid);
  form.classList.toggle('show');
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>