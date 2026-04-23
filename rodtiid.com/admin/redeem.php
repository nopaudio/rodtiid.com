<?php
/**
 * admin/redeem.php — จัดการคำขอแลกเงิน
 * อนุมัติ (approve) / ปฏิเสธ (reject) พร้อมส่ง note
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireAdmin();

// ===== AJAX =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $action    = $_POST['action']    ?? '';
    $redeem_id = (int)($_POST['redeem_id'] ?? 0);
    $note      = trim($_POST['note'] ?? '');

    if ($redeem_id < 1) { echo json_encode(['success'=>false,'message'=>'ไม่พบ ID']); exit; }

    try {
        // ดึงข้อมูลคำขอ
        $req_stmt = $pdo->prepare("SELECT * FROM redeem_requests WHERE id=:id AND status='pending'");
        $req_stmt->execute([':id'=>$redeem_id]);
        $req = $req_stmt->fetch(PDO::FETCH_ASSOC);

        if (!$req) { echo json_encode(['success'=>false,'message'=>'ไม่พบคำขอ หรืออนุมัติแล้ว']); exit; }

        if ($action === 'approve') {
            $pdo->prepare("
                UPDATE redeem_requests SET status='approved', admin_note=:note, updated_at=NOW()
                WHERE id=:id
            ")->execute([':note'=>$note, ':id'=>$redeem_id]);
            echo json_encode(['success'=>true,'message'=>'อนุมัติแล้ว ฿'.number_format($req['baht'],2)]);

        } elseif ($action === 'reject') {
            // คืนแต้มให้ user
            $pdo->prepare("UPDATE users SET points=points+:pts WHERE id=:uid")
                ->execute([':pts'=>$req['points'], ':uid'=>$req['user_id']]);
            addPoints($pdo, $req['user_id'], $req['points'], 'redeem_refund');
            updateRank($pdo, $req['user_id']);

            $pdo->prepare("
                UPDATE redeem_requests SET status='rejected', admin_note=:note, updated_at=NOW()
                WHERE id=:id
            ")->execute([':note'=>$note, ':id'=>$redeem_id]);
            echo json_encode(['success'=>true,'message'=>'ปฏิเสธแล้ว คืน '.$req['points'].' แต้มให้ผู้ใช้']);
        } else {
            echo json_encode(['success'=>false,'message'=>'action ไม่รู้จัก']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาด']);
    }
    exit;
}

// ===== Filter =====
$filter  = $_GET['status'] ?? 'pending';
$allowed = ['pending','approved','rejected'];
if (!in_array($filter,$allowed)) $filter = 'pending';

$per_page = 20;
$page     = max(1,(int)($_GET['page'] ?? 1));
$offset   = ($page-1)*$per_page;

$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM redeem_requests WHERE status=:s");
$cnt_stmt->execute([':s'=>$filter]);
$total = (int)$cnt_stmt->fetchColumn();
$total_pages = max(1,ceil($total/$per_page));
$page = min($page,$total_pages);

$list = $pdo->prepare("
    SELECT r.*, u.username, u.points AS user_points, u.follower_count
    FROM redeem_requests r JOIN users u ON r.user_id=u.id
    WHERE r.status=:s
    ORDER BY r.created_at ASC
    LIMIT $per_page OFFSET $offset
");
$list->execute([':s'=>$filter]);
$list = $list->fetchAll(PDO::FETCH_ASSOC);

// Summary counts
$count_pending  = (int)$pdo->query("SELECT COUNT(*) FROM redeem_requests WHERE status='pending'")->fetchColumn();
$count_approved = (int)$pdo->query("SELECT COUNT(*) FROM redeem_requests WHERE status='approved'")->fetchColumn();
$count_rejected = (int)$pdo->query("SELECT COUNT(*) FROM redeem_requests WHERE status='rejected'")->fetchColumn();
$total_paid     = $pdo->query("SELECT COALESCE(SUM(baht),0) FROM redeem_requests WHERE status='approved'")->fetchColumn();

function buildQuery($extra=[]) {
    $p = array_merge(['status'=>$_GET['status']??'pending','page'=>$_GET['page']??1],$extra);
    return '?'.http_build_query(array_filter($p,fn($v)=>$v!==''));
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>อนุมัติแลกเงิน — Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root{ --brand:#e53935; --sidebar:220px; }
  *{ font-family:'Sarabun',sans-serif; }
  body{ background:#f0f2f5; margin:0; }
  #sidebar{ width:var(--sidebar); min-height:100vh; background:#1a1a2e; position:fixed; left:0; top:0; z-index:100; display:flex; flex-direction:column; }
  .sidebar-brand{ padding:20px 18px; background:#e53935; color:#fff; font-weight:700; font-size:1rem; }
  .sidebar-brand small{ display:block; font-size:.72rem; opacity:.8; font-weight:400; }
  .nav-item-s{ display:flex; align-items:center; gap:10px; padding:11px 18px; color:rgba(255,255,255,.7); text-decoration:none; font-size:.9rem; border-left:3px solid transparent; transition:.12s; }
  .nav-item-s:hover,.nav-item-s.active{ background:rgba(255,255,255,.07); color:#fff; border-left-color:#e53935; }
  .nav-item-s i{ font-size:1rem; width:20px; text-align:center; }
  .sidebar-section{ padding:10px 18px 4px; font-size:.72rem; color:rgba(255,255,255,.35); text-transform:uppercase; letter-spacing:1px; margin-top:8px; }
  .badge-menu{ background:#e53935; color:#fff; border-radius:999px; padding:1px 8px; font-size:.72rem; margin-left:auto; }
  #main{ margin-left:var(--sidebar); padding:24px; }
  .topbar{ background:#fff; border-radius:12px; padding:12px 20px; display:flex; align-items:center; gap:12px; margin-bottom:20px; box-shadow:0 1px 6px rgba(0,0,0,.06); }

  /* Stat cards */
  .stat-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.06); padding:16px 18px; }
  .stat-num{ font-size:1.7rem; font-weight:700; line-height:1; }
  .stat-label{ font-size:.8rem; color:#888; margin-top:3px; }

  /* Tabs */
  .s-tabs{ display:flex; gap:6px; margin-bottom:16px; }
  .stab{ border:1px solid #ddd; background:#fff; border-radius:999px; padding:5px 16px; font-size:.85rem; text-decoration:none; color:#555; transition:.12s; }
  .stab:hover,.stab.active{ background:var(--brand); color:#fff; border-color:var(--brand); }
  .cnt-pill{ background:rgba(0,0,0,.1); border-radius:999px; padding:0 7px; font-size:.72rem; margin-left:4px; }
  .stab.active .cnt-pill{ background:rgba(255,255,255,.25); }

  /* Redeem cards */
  .r-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.06); margin-bottom:12px; overflow:hidden; }
  .r-header{ padding:14px 18px; display:flex; align-items:flex-start; gap:12px; }
  .r-avatar{ width:42px; height:42px; border-radius:50%; background:#e53935; color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:1.1rem; flex-shrink:0; }
  .r-amount{ font-size:1.4rem; font-weight:700; color:#2e7d32; }
  .r-pts{ font-size:.83rem; color:#888; }
  .r-bank{ background:#f5f5f5; border-radius:10px; padding:10px 14px; margin:0 18px 14px; font-size:.87rem; }
  .r-bank strong{ display:block; margin-bottom:2px; }
  .r-actions{ padding:12px 18px; border-top:1px solid #f0f0f0; display:flex; gap:8px; align-items:center; }
  .btn-approve{ background:#e8f5e9; color:#2e7d32; border:none; border-radius:999px; padding:6px 20px; font-size:.87rem; cursor:pointer; font-family:'Sarabun',sans-serif; transition:.15s; }
  .btn-approve:hover{ background:#2e7d32; color:#fff; }
  .btn-reject{ background:#ffebee; color:#c62828; border:none; border-radius:999px; padding:6px 20px; font-size:.87rem; cursor:pointer; font-family:'Sarabun',sans-serif; transition:.15s; }
  .btn-reject:hover{ background:#c62828; color:#fff; }
  .note-input{ flex:1; border:1px solid #e0e0e0; border-radius:8px; padding:5px 12px; font-family:'Sarabun',sans-serif; font-size:.85rem; }

  /* Status badge */
  .status-badge{ border-radius:999px; padding:3px 12px; font-size:.77rem; font-weight:600; display:inline-block; }

  /* Pagination */
  .page-btn{ display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; border-radius:8px; text-decoration:none; border:1px solid #ddd; color:#555; background:#fff; font-size:.85rem; transition:.12s; }
  .page-btn.active{ background:var(--brand); color:#fff; border-color:var(--brand); }
  .page-btn.disabled{ opacity:.4; pointer-events:none; }

  /* History table */
  .t-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.06); overflow:hidden; }
  .t-table{ width:100%; border-collapse:collapse; font-size:.86rem; }
  .t-table th{ padding:9px 14px; background:#fafafa; color:#666; font-weight:600; font-size:.77rem; text-align:left; border-bottom:1px solid #f0f0f0; }
  .t-table td{ padding:10px 14px; border-bottom:1px solid #f8f8f8; vertical-align:middle; }
  .t-table tr:last-child td{ border-bottom:none; }

  @media(max-width:900px){ #sidebar{ transform:translateX(-100%); } #main{ margin-left:0; padding:16px; } }
</style>
</head>
<body>

<div id="sidebar">
  <div class="sidebar-brand"><i class="bi bi-signpost-split-fill me-2"></i>ThaiRoadReport<small>Admin Panel</small></div>
  <div class="sidebar-section">ภาพรวม</div>
  <a href="/admin/index.php"    class="nav-item-s"><i class="bi bi-speedometer2"></i>Dashboard</a>
  <div class="sidebar-section">จัดการ</div>
  <a href="/admin/members.php"  class="nav-item-s"><i class="bi bi-people-fill"></i>สมาชิก</a>
  <a href="/admin/posts.php"    class="nav-item-s"><i class="bi bi-geo-alt-fill"></i>โพส</a>
  <a href="/admin/banners.php"  class="nav-item-s"><i class="bi bi-image-fill"></i>โฆษณา</a>
  <a href="/admin/redeem.php"   class="nav-item-s active"><i class="bi bi-cash-stack"></i>แลกเงิน
    <?php if($count_pending>0): ?><span class="badge-menu"><?= $count_pending ?></span><?php endif; ?>
  </a>
  <div class="sidebar-section">ระบบ</div>
  <a href="/admin/settings.php" class="nav-item-s"><i class="bi bi-gear-fill"></i>ตั้งค่า</a>
  <a href="/"                   class="nav-item-s"><i class="bi bi-house-fill"></i>กลับหน้าเว็บ</a>
  <a href="/logout.php"         class="nav-item-s"><i class="bi bi-box-arrow-right"></i>ออกจากระบบ</a>
</div>

<div id="main">
  <div class="topbar">
    <div style="font-size:1.1rem;font-weight:700;"><i class="bi bi-cash-coin me-2 text-success"></i>อนุมัติแลกเงิน</div>
  </div>

  <!-- Summary -->
  <div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
      <div class="stat-card text-center">
        <div class="stat-num text-warning"><?= number_format($count_pending) ?></div>
        <div class="stat-label">รอดำเนินการ</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-card text-center">
        <div class="stat-num text-success"><?= number_format($count_approved) ?></div>
        <div class="stat-label">โอนแล้ว</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-card text-center">
        <div class="stat-num text-danger"><?= number_format($count_rejected) ?></div>
        <div class="stat-label">ปฏิเสธ</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-card text-center">
        <div class="stat-num text-success">฿<?= number_format($total_paid, 2) ?></div>
        <div class="stat-label">ยอดโอนรวม</div>
      </div>
    </div>
  </div>

  <!-- Tabs -->
  <div class="s-tabs">
    <a href="?status=pending"  class="stab <?= $filter==='pending' ?'active':'' ?>">รอดำเนินการ <span class="cnt-pill"><?= $count_pending ?></span></a>
    <a href="?status=approved" class="stab <?= $filter==='approved'?'active':'' ?>">โอนแล้ว <span class="cnt-pill"><?= $count_approved ?></span></a>
    <a href="?status=rejected" class="stab <?= $filter==='rejected'?'active':'' ?>">ปฏิเสธ <span class="cnt-pill"><?= $count_rejected ?></span></a>
  </div>

  <?php if (empty($list)): ?>
    <div class="text-center text-muted py-5 bg-white rounded-3">ไม่มีรายการ</div>
  <?php endif; ?>

  <?php if ($filter === 'pending'): ?>
  <!-- Pending: card layout -->
  <?php foreach ($list as $r): ?>
  <div class="r-card" id="rcard-<?= $r['id'] ?>">
    <div class="r-header">
      <div class="r-avatar"><?= strtoupper(mb_substr($r['username'],0,1)) ?></div>
      <div style="flex:1;">
        <div class="fw-semibold"><?= htmlspecialchars($r['username']) ?></div>
        <div style="font-size:.78rem;color:#9e9e9e;">
          แต้มคงเหลือ <?= number_format($r['user_points']) ?> &nbsp;·&nbsp;
          ส่งคำขอ <?= timeAgo($r['created_at']) ?>
        </div>
      </div>
      <div class="text-end">
        <div class="r-amount">฿<?= number_format($r['baht'],2) ?></div>
        <div class="r-pts"><?= number_format($r['points']) ?> แต้ม</div>
      </div>
    </div>
    <div class="r-bank">
      <strong>ข้อมูลบัญชี</strong>
      🏦 <?= htmlspecialchars($r['bank_name']) ?> &nbsp;·&nbsp;
      <?= htmlspecialchars($r['bank_acc']) ?> &nbsp;·&nbsp;
      <code><?= htmlspecialchars($r['bank_num']) ?></code>
    </div>
    <div class="r-actions">
      <input type="text" class="note-input" id="note-<?= $r['id'] ?>" placeholder="หมายเหตุ (ไม่บังคับ)">
      <button class="btn-approve" onclick="doRedeem('approve',<?= $r['id'] ?>)">
        <i class="bi bi-check-lg me-1"></i>โอนแล้ว
      </button>
      <button class="btn-reject" onclick="doRedeem('reject',<?= $r['id'] ?>)">
        <i class="bi bi-x-lg me-1"></i>ปฏิเสธ
      </button>
    </div>
  </div>
  <?php endforeach; ?>

  <?php else: ?>
  <!-- History: table layout -->
  <div class="t-card">
    <table class="t-table">
      <thead><tr>
        <th>สมาชิก</th><th>จำนวนแต้ม</th><th>เงิน</th>
        <th>ธนาคาร</th><th>สถานะ</th><th>หมายเหตุ</th><th>วันที่</th>
      </tr></thead>
      <tbody>
      <?php foreach ($list as $r):
        $st = $r['status']==='approved'
          ? ['bg'=>'#e8f5e9','color'=>'#2e7d32','label'=>'✓ โอนแล้ว']
          : ['bg'=>'#ffebee','color'=>'#c62828','label'=>'✗ ปฏิเสธ'];
      ?>
      <tr>
        <td><strong><?= htmlspecialchars($r['username']) ?></strong></td>
        <td><?= number_format($r['points']) ?></td>
        <td class="fw-bold text-success">฿<?= number_format($r['baht'],2) ?></td>
        <td style="font-size:.82rem;">
          <?= htmlspecialchars($r['bank_name']) ?><br>
          <span style="color:#9e9e9e;"><?= htmlspecialchars($r['bank_acc']) ?></span>
        </td>
        <td>
          <span class="status-badge" style="background:<?= $st['bg'] ?>;color:<?= $st['color'] ?>;">
            <?= $st['label'] ?>
          </span>
        </td>
        <td style="font-size:.82rem;color:#888;"><?= htmlspecialchars($r['admin_note'] ?? '—') ?></td>
        <td style="font-size:.78rem;color:#9e9e9e;"><?= date('d/m/y H:i', strtotime($r['updated_at'] ?? $r['created_at'])) ?></td>
      </tr>
      <?php endforeach; ?>
      <?php if(empty($list)): ?>
        <tr><td colspan="7" class="text-center text-muted py-5">ไม่มีรายการ</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <div class="d-flex gap-1 justify-content-center mt-3 flex-wrap">
    <a href="<?= buildQuery(['page'=>$page-1]) ?>" class="page-btn <?= $page<=1?'disabled':'' ?>"><i class="bi bi-chevron-left"></i></a>
    <?php for($p=max(1,$page-2);$p<=min($total_pages,$page+2);$p++): ?>
      <a href="<?= buildQuery(['page'=>$p]) ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
    <?php endfor; ?>
    <a href="<?= buildQuery(['page'=>$page+1]) ?>" class="page-btn <?= $page>=$total_pages?'disabled':'' ?>"><i class="bi bi-chevron-right"></i></a>
  </div>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function doRedeem(action, id) {
  const labels = { approve:'ยืนยันการโอนเงินแล้ว?', reject:'ปฏิเสธและคืนแต้มให้ผู้ใช้?' };
  if (!confirm(labels[action])) return;
  const note = document.getElementById('note-'+id)?.value || '';
  fetch('/admin/redeem.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`action=${action}&redeem_id=${id}&note=${encodeURIComponent(note)}`,
  })
  .then(r=>r.json())
  .then(d=>{
    if (d.success) {
      alert(d.message);
      const card = document.getElementById('rcard-'+id);
      card.style.opacity='0'; card.style.transition='.3s';
      setTimeout(()=>{ card.remove(); location.reload(); }, 400);
    } else alert(d.message||'เกิดข้อผิดพลาด');
  });
}
</script>
</body>
</html>
