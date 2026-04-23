<?php
/**
 * member/points.php
 * ประวัติแต้มทั้งหมดแบบแบ่งหน้า + สรุปยอด
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireLogin();
$uid = $_SESSION['user_id'];

// Pagination
$per_page = 20;
$page     = max(1, (int)($_GET['page'] ?? 1));
$offset   = ($page - 1) * $per_page;

// Filter
$filter = $_GET['filter'] ?? 'all';
$allowed_filters = ['all','earn','spend'];

$where = "WHERE user_id = :uid";
if ($filter === 'earn')  $where .= " AND points > 0";
if ($filter === 'spend') $where .= " AND points < 0";

// Total count
$total = (int)$pdo->prepare("SELECT COUNT(*) FROM points_log $where")
    ->execute([':uid' => $uid]) ? 0 : 0;
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM points_log $where");
$cnt_stmt->execute([':uid' => $uid]);
$total = (int)$cnt_stmt->fetchColumn();

$total_pages = max(1, ceil($total / $per_page));
$page = min($page, $total_pages);

// Logs
$logs_stmt = $pdo->prepare("
    SELECT points, reason, reference_id, created_at
    FROM points_log $where
    ORDER BY created_at DESC
    LIMIT $per_page OFFSET $offset
");
$logs_stmt->execute([':uid' => $uid]);
$logs = $logs_stmt->fetchAll(PDO::FETCH_ASSOC);

// User summary
$user = $pdo->prepare("SELECT points, rank FROM users WHERE id = :id");
$user->execute([':id' => $uid]);
$user = $user->fetch(PDO::FETCH_ASSOC);

// รวมได้/เสีย
$sum_stmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN points>0 THEN points ELSE 0 END) AS earned,
        SUM(CASE WHEN points<0 THEN points ELSE 0 END) AS spent
    FROM points_log WHERE user_id = :uid
");
$sum_stmt->execute([':uid' => $uid]);
$sums = $sum_stmt->fetch(PDO::FETCH_ASSOC);

$pts_to_baht = (float)getSetting($pdo, 'points_to_baht', 0.01);

$reason_labels = [
    'post'        => ['icon'=>'📍','label'=>'โพสใหม่'],
    'image_bonus' => ['icon'=>'🖼','label'=>'โบนัสมีรูป'],
    'view_bonus'  => ['icon'=>'👁','label'=>'แต้มจาก Views'],
    'follow'      => ['icon'=>'👤','label'=>'มีคนติดตาม'],
    'verify'      => ['icon'=>'✅','label'=>'ยืนยันตัวตน'],
    'extend'      => ['icon'=>'🔄','label'=>'ต่ออายุโพส'],
    'redeem'      => ['icon'=>'💸','label'=>'แลกเงิน'],
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ประวัติแต้ม — ThaiRoadReport</title>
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

  /* Summary strip */
  .summary-strip{
    background:linear-gradient(135deg,#e53935,#b71c1c);
    color:#fff; border-radius:18px; padding:20px 22px;
    display:flex; gap:20px; margin-bottom:16px; flex-wrap:wrap;
  }
  .summary-item{ flex:1; min-width:120px; }
  .summary-num{ font-size:1.7rem; font-weight:700; line-height:1; }
  .summary-label{ font-size:.8rem; opacity:.8; margin-top:2px; }

  /* Filter tabs */
  .filter-tabs{ display:flex; gap:8px; margin-bottom:12px; }
  .ftab{
    border:1px solid #ddd; background:#fff;
    border-radius:999px; padding:5px 18px;
    font-size:.87rem; cursor:pointer;
    font-family:'Sarabun',sans-serif; text-decoration:none; color:#555;
    transition:.12s;
  }
  .ftab.active,.ftab:hover{ background:var(--brand); color:#fff; border-color:var(--brand); }

  /* Log list */
  .log-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.07); overflow:hidden; }
  .log-row{
    display:flex; align-items:center; gap:12px;
    padding:12px 18px; border-bottom:1px solid #f0f0f0;
  }
  .log-row:last-child{ border-bottom:none; }
  .log-icon{
    width:38px; height:38px; border-radius:50%;
    display:flex; align-items:center; justify-content:center;
    font-size:1.1rem; flex-shrink:0;
  }
  .log-icon.earn{ background:#e8f5e9; }
  .log-icon.spend{ background:#ffebee; }
  .log-label{ font-weight:500; font-size:.9rem; }
  .log-date{ font-size:.77rem; color:#9e9e9e; margin-top:2px; }
  .pts-earn{ color:#43a047; font-weight:700; font-size:1rem; }
  .pts-spend{ color:#e53935; font-weight:700; font-size:1rem; }
  .pts-ref{ font-size:.75rem; color:#bbb; }

  /* Pagination */
  .page-btn{
    display:inline-flex; align-items:center; justify-content:center;
    width:36px; height:36px; border-radius:8px; text-decoration:none;
    border:1px solid #ddd; color:#555; background:#fff; font-size:.88rem;
    transition:.12s;
  }
  .page-btn.active{ background:var(--brand); color:#fff; border-color:var(--brand); }
  .page-btn:hover:not(.active){ border-color:var(--brand); color:var(--brand); }
  .page-btn.disabled{ opacity:.4; pointer-events:none; }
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

<div class="container py-3" style="max-width:640px;">

  <div class="mb-3 d-flex align-items-center gap-2">
    <a href="/member/dashboard.php" class="text-muted text-decoration-none">
      <i class="bi bi-arrow-left-circle-fill fs-5"></i>
    </a>
    <h5 class="mb-0 fw-bold">ประวัติแต้ม</h5>
  </div>

  <!-- Summary -->
  <div class="summary-strip">
    <div class="summary-item">
      <div class="summary-num"><?= number_format($user['points']) ?></div>
      <div class="summary-label">แต้มคงเหลือ</div>
    </div>
    <div class="summary-item">
      <div class="summary-num">+<?= number_format($sums['earned'] ?? 0) ?></div>
      <div class="summary-label">แต้มที่ได้รับ</div>
    </div>
    <div class="summary-item">
      <div class="summary-num"><?= number_format($sums['spent'] ?? 0) ?></div>
      <div class="summary-label">แต้มที่ใช้ไป</div>
    </div>
    <div class="summary-item">
      <div class="summary-num">฿<?= number_format($user['points'] * $pts_to_baht, 2) ?></div>
      <div class="summary-label">มูลค่า</div>
    </div>
  </div>

  <!-- Filters -->
  <div class="filter-tabs">
    <a href="?filter=all"   class="ftab <?= $filter==='all'   ? 'active':'' ?>">ทั้งหมด (<?= $total ?>)</a>
    <a href="?filter=earn"  class="ftab <?= $filter==='earn'  ? 'active':'' ?>">แต้มที่ได้</a>
    <a href="?filter=spend" class="ftab <?= $filter==='spend' ? 'active':'' ?>">แต้มที่ใช้</a>
  </div>

  <!-- Log list -->
  <div class="log-card mb-3">
    <?php if (empty($logs)): ?>
      <div class="text-center text-muted py-5">ไม่มีประวัติ</div>
    <?php endif; ?>
    <?php foreach ($logs as $l):
      $is_earn = $l['points'] > 0;
      $info = $reason_labels[$l['reason']] ?? ['icon'=>'⭐','label'=>$l['reason']];
    ?>
    <div class="log-row">
      <div class="log-icon <?= $is_earn ? 'earn' : 'spend' ?>">
        <?= $info['icon'] ?>
      </div>
      <div style="flex:1;min-width:0;">
        <div class="log-label"><?= $info['label'] ?></div>
        <div class="log-date">
          <?= date('d M Y, H:i', strtotime($l['created_at'])) ?>
          <?php if ($l['reference_id']): ?>
            <span class="log-ref">&nbsp;·&nbsp; #<?= $l['reference_id'] ?></span>
          <?php endif; ?>
        </div>
      </div>
      <div class="<?= $is_earn ? 'pts-earn' : 'pts-spend' ?>">
        <?= $is_earn ? '+' : '' ?><?= $l['points'] ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <div class="d-flex gap-1 justify-content-center flex-wrap">
    <a href="?filter=<?= $filter ?>&page=<?= $page-1 ?>"
       class="page-btn <?= $page <= 1 ? 'disabled':'' ?>">
      <i class="bi bi-chevron-left"></i>
    </a>
    <?php
      $start = max(1, $page - 2);
      $end   = min($total_pages, $page + 2);
      for ($p = $start; $p <= $end; $p++):
    ?>
    <a href="?filter=<?= $filter ?>&page=<?= $p ?>"
       class="page-btn <?= $p === $page ? 'active':'' ?>">
      <?= $p ?>
    </a>
    <?php endfor; ?>
    <a href="?filter=<?= $filter ?>&page=<?= $page+1 ?>"
       class="page-btn <?= $page >= $total_pages ? 'disabled':'' ?>">
      <i class="bi bi-chevron-right"></i>
    </a>
  </div>
  <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
