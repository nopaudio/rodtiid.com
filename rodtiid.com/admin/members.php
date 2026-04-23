<?php
/**
 * admin/members.php — จัดการสมาชิก
 * ค้นหา, กรองยศ, แบน/ปลดแบน, ปรับยศ, ดูแต้ม
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireAdmin();

// ===== Quick actions (POST) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $action  = $_POST['action']  ?? '';
    $user_id = (int)($_POST['user_id'] ?? 0);

    if ($user_id < 1) { echo json_encode(['success'=>false,'message'=>'ไม่พบ user_id']); exit; }

    try {
        switch ($action) {
            case 'ban':
                $pdo->prepare("UPDATE users SET status='banned' WHERE id=:id")->execute([':id'=>$user_id]);
                echo json_encode(['success'=>true,'message'=>'แบนแล้ว']);
                break;
            case 'unban':
                $pdo->prepare("UPDATE users SET status='active' WHERE id=:id")->execute([':id'=>$user_id]);
                echo json_encode(['success'=>true,'message'=>'ปลดแบนแล้ว']);
                break;
            case 'set_rank':
                $rank = $_POST['rank'] ?? '';
                $allowed = ['beginner','reporter','pro','star','verified'];
                if (!in_array($rank,$allowed)) { echo json_encode(['success'=>false,'message'=>'ยศไม่ถูกต้อง']); exit; }
                // ถ้าตั้งเป็น verified → ต้อง set is_verified=1 ด้วย
                // ถ้าลดยศกลับ → ต้อง set is_verified=0 ด้วย
                $is_verified = ($rank === 'verified') ? 1 : 0;
                $pdo->prepare("UPDATE users SET rank=:r, is_verified=:v WHERE id=:id")
                    ->execute([':r'=>$rank, ':v'=>$is_verified, ':id'=>$user_id]);
                // ให้แต้มโบนัสเมื่อ verified ครั้งแรก
                if ($rank === 'verified') {
                    $pts_verify = (int)getSetting($pdo, 'points_verify', 20);
                    // เช็คว่าเคยได้แต้ม verify ไปแล้วหรือยัง
                    $already = $pdo->prepare("SELECT COUNT(*) FROM points_log WHERE user_id=? AND reason='verified_bonus'");
                    $already->execute([$user_id]);
                    if ((int)$already->fetchColumn() === 0) {
                        addPoints($pdo, $user_id, $pts_verify, 'verified_bonus', 'Admin อนุมัติ verified');
                    }
                    // ลบ pending request ออกจาก settings
                    $pdo->prepare("DELETE FROM settings WHERE `key`=?")->execute(["verify_request_{$user_id}"]);
                }
                echo json_encode(['success'=>true,'message'=>"ตั้งยศเป็น $rank แล้ว"]);
                break;
            case 'add_points':
                $pts = (int)($_POST['points'] ?? 0);
                if ($pts == 0) { echo json_encode(['success'=>false,'message'=>'จำนวนแต้มต้องไม่เป็น 0']); exit; }
                addPoints($pdo, $user_id, $pts, 'admin_adjust');
                updateRank($pdo, $user_id);
                echo json_encode(['success'=>true,'message'=>($pts>0?"+$pts":$pts).' แต้มแล้ว']);
                break;
            default:
                echo json_encode(['success'=>false,'message'=>'action ไม่รู้จัก']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success'=>false,'message'=>'เกิดข้อผิดพลาด']);
    }
    exit;
}

// ===== Query =====
$search     = trim($_GET['q']      ?? '');
$filter_rank= trim($_GET['rank']   ?? '');
$filter_stat= trim($_GET['status'] ?? '');
$per_page   = 20;
$page       = max(1,(int)($_GET['page'] ?? 1));
$offset     = ($page-1)*$per_page;

$where = ['1=1'];
$params= [];
if ($search !== '') {
    $where[] = "(username LIKE :q OR email LIKE :q)";
    $params[':q'] = "%$search%";
}
if ($filter_rank !== '') { $where[] = "rank = :rank"; $params[':rank'] = $filter_rank; }
if ($filter_stat !== '') { $where[] = "status = :stat"; $params[':stat'] = $filter_stat; }

$where_sql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $where_sql");
$cnt->execute($params); $total = (int)$cnt->fetchColumn();
$total_pages = max(1,ceil($total/$per_page));
$page = min($page,$total_pages);

$stmt = $pdo->prepare("
    SELECT id,username,email,rank,points,follower_count,status,created_at
    FROM users WHERE $where_sql
    ORDER BY created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

$rank_colors = [
    'beginner'=>'#90a4ae','reporter'=>'#66bb6a',
    'pro'=>'#ffa726','star'=>'#ef5350','verified'=>'#42a5f5',
];
$rank_icons = ['beginner'=>'🔵','reporter'=>'🟢','pro'=>'🟡','star'=>'🔴','verified'=>'⭐'];

function buildQuery($extra=[]) {
    $p = array_merge(['q'=>$_GET['q']??'','rank'=>$_GET['rank']??'','status'=>$_GET['status']??'','page'=>$_GET['page']??1], $extra);
    return '?'.http_build_query(array_filter($p,fn($v)=>$v!==''));
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>จัดการสมาชิก — Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root{ --brand:#e53935; --sidebar:220px; }
  *{ font-family:'Sarabun',sans-serif; }
  body{ background:#f0f2f5; margin:0; }
  #sidebar{
    width:var(--sidebar); min-height:100vh; background:#1a1a2e;
    position:fixed; left:0; top:0; z-index:100; display:flex; flex-direction:column;
  }
  .sidebar-brand{ padding:20px 18px; background:#e53935; color:#fff; font-weight:700; font-size:1rem; }
  .sidebar-brand small{ display:block; font-size:.72rem; opacity:.8; font-weight:400; }
  .nav-item-s{
    display:flex; align-items:center; gap:10px; padding:11px 18px;
    color:rgba(255,255,255,.7); text-decoration:none; font-size:.9rem;
    border-left:3px solid transparent; transition:.12s;
  }
  .nav-item-s:hover,.nav-item-s.active{ background:rgba(255,255,255,.07); color:#fff; border-left-color:#e53935; }
  .nav-item-s i{ font-size:1rem; width:20px; text-align:center; }
  .sidebar-section{ padding:10px 18px 4px; font-size:.72rem; color:rgba(255,255,255,.35); text-transform:uppercase; letter-spacing:1px; margin-top:8px; }
  #main{ margin-left:var(--sidebar); padding:24px; }

  .topbar{ background:#fff; border-radius:12px; padding:12px 20px; display:flex; align-items:center; gap:12px; margin-bottom:20px; box-shadow:0 1px 6px rgba(0,0,0,.06); }

  /* Table card */
  .t-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.06); overflow:hidden; }
  .t-toolbar{ padding:14px 18px; border-bottom:1px solid #f0f0f0; display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
  .t-table{ width:100%; border-collapse:collapse; font-size:.87rem; }
  .t-table th{ padding:10px 14px; background:#fafafa; color:#666; font-weight:600; font-size:.78rem; text-align:left; border-bottom:1px solid #f0f0f0; }
  .t-table td{ padding:10px 14px; border-bottom:1px solid #f8f8f8; vertical-align:middle; }
  .t-table tr:last-child td{ border-bottom:none; }
  .t-table tr:hover td{ background:#fff8f8; }

  .rank-pill{
    border-radius:999px; padding:2px 10px; font-size:.75rem; font-weight:600; display:inline-block;
  }
  .status-pill{ border-radius:999px; padding:2px 10px; font-size:.75rem; font-weight:600; }
  .btn-act{ border:none; border-radius:999px; padding:3px 12px; font-size:.78rem; cursor:pointer; font-family:'Sarabun',sans-serif; margin:1px; }
  .btn-ban{ background:#ffebee; color:#c62828; }
  .btn-ban:hover{ background:#c62828; color:#fff; }
  .btn-unban{ background:#e8f5e9; color:#2e7d32; }
  .btn-unban:hover{ background:#2e7d32; color:#fff; }
  .btn-pts{ background:#e3f2fd; color:#1565c0; }
  .btn-pts:hover{ background:#1565c0; color:#fff; }
  .btn-rank{ background:#f3e5f5; color:#6a1b9a; }
  .btn-rank:hover{ background:#6a1b9a; color:#fff; }

  /* Search */
  .search-input{ border:1px solid #e0e0e0; border-radius:8px; padding:6px 14px; font-family:'Sarabun',sans-serif; font-size:.88rem; }
  .filter-select{ border:1px solid #e0e0e0; border-radius:8px; padding:6px 10px; font-family:'Sarabun',sans-serif; font-size:.85rem; }

  /* Pagination */
  .page-btn{ display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; border-radius:8px; text-decoration:none; border:1px solid #ddd; color:#555; background:#fff; font-size:.85rem; transition:.12s; }
  .page-btn.active{ background:var(--brand); color:#fff; border-color:var(--brand); }
  .page-btn.disabled{ opacity:.4; pointer-events:none; }

  /* Modal */
  .modal-content{ border-radius:16px; font-family:'Sarabun',sans-serif; }

  @media(max-width:900px){ #sidebar{ transform:translateX(-100%); } #main{ margin-left:0; padding:16px; } }
</style>
</head>
<body>

<!-- Sidebar -->
<div id="sidebar">
  <div class="sidebar-brand"><i class="bi bi-signpost-split-fill me-2"></i>ThaiRoadReport<small>Admin Panel</small></div>
  <div class="sidebar-section">ภาพรวม</div>
  <a href="/admin/index.php"    class="nav-item-s"><i class="bi bi-speedometer2"></i>Dashboard</a>
  <div class="sidebar-section">จัดการ</div>
  <a href="/admin/members.php"  class="nav-item-s active"><i class="bi bi-people-fill"></i>สมาชิก</a>
  <a href="/admin/posts.php"    class="nav-item-s"><i class="bi bi-geo-alt-fill"></i>โพส</a>
  <a href="/admin/banners.php"  class="nav-item-s"><i class="bi bi-image-fill"></i>โฆษณา</a>
  <a href="/admin/redeem.php"   class="nav-item-s"><i class="bi bi-cash-stack"></i>แลกเงิน</a>
  <div class="sidebar-section">ระบบ</div>
  <a href="/admin/settings.php" class="nav-item-s"><i class="bi bi-gear-fill"></i>ตั้งค่า</a>
  <a href="/"                   class="nav-item-s"><i class="bi bi-house-fill"></i>กลับหน้าเว็บ</a>
  <a href="/logout.php"         class="nav-item-s"><i class="bi bi-box-arrow-right"></i>ออกจากระบบ</a>
</div>

<!-- Main -->
<div id="main">
  <div class="topbar">
    <div style="font-size:1.1rem;font-weight:700;"><i class="bi bi-people-fill me-2 text-danger"></i>จัดการสมาชิก</div>
    <div class="ms-auto" style="font-size:.85rem;color:#888;">ทั้งหมด <?= number_format($total) ?> คน</div>
  </div>

  <div class="t-card">
    <!-- Toolbar -->
    <div class="t-toolbar">
      <form method="GET" style="display:contents;">
        <input type="text" name="q" class="search-input" placeholder="🔍 ค้นหาชื่อ / อีเมล"
               value="<?= htmlspecialchars($search) ?>" style="width:200px;">
        <select name="rank" class="filter-select">
          <option value="">ยศทั้งหมด</option>
          <?php foreach(['beginner','reporter','pro','star','verified'] as $r): ?>
            <option value="<?= $r ?>" <?= $filter_rank===$r?'selected':'' ?>>
              <?= $rank_icons[$r] ?> <?= ucfirst($r) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <select name="status" class="filter-select">
          <option value="">สถานะทั้งหมด</option>
          <option value="active"  <?= $filter_stat==='active' ?'selected':'' ?>>Active</option>
          <option value="banned"  <?= $filter_stat==='banned' ?'selected':'' ?>>Banned</option>
        </select>
        <button type="submit" class="btn btn-sm btn-danger px-3">ค้นหา</button>
        <?php if ($search||$filter_rank||$filter_stat): ?>
          <a href="/admin/members.php" class="btn btn-sm btn-outline-secondary">ล้าง</a>
        <?php endif; ?>
      </form>
    </div>

    <!-- Table -->
    <div style="overflow-x:auto;">
    <table class="t-table">
      <thead><tr>
        <th>#</th><th>สมาชิก</th><th>ยศ</th><th>แต้ม</th>
        <th>Followers</th><th>สถานะ</th><th>สมัคร</th><th>จัดการ</th>
      </tr></thead>
      <tbody>
      <?php foreach ($members as $m):
        $rc = $rank_colors[$m['rank']] ?? '#999';
        $ri = $rank_icons[$m['rank']] ?? '🔵';
      ?>
      <tr id="row-<?= $m['id'] ?>">
        <td style="color:#bbb;font-size:.78rem;"><?= $m['id'] ?></td>
        <td>
          <div style="font-weight:500;"><?= htmlspecialchars($m['username']) ?></div>
          <div style="font-size:.75rem;color:#9e9e9e;"><?= htmlspecialchars($m['email']) ?></div>
        </td>
        <td>
          <span class="rank-pill" style="background:<?= $rc ?>22;color:<?= $rc ?>;">
            <?= $ri ?> <?= $m['rank'] ?>
          </span>
        </td>
        <td><strong><?= number_format($m['points']) ?></strong></td>
        <td><?= number_format($m['follower_count'] ?? 0) ?></td>
        <td>
          <span class="status-pill" style="
            background:<?= $m['status']==='active'?'#e8f5e9':'#ffebee' ?>;
            color:<?= $m['status']==='active'?'#2e7d32':'#c62828' ?>;">
            <?= $m['status'] === 'active' ? '● Active' : '✕ Banned' ?>
          </span>
        </td>
        <td style="font-size:.78rem;color:#9e9e9e;"><?= date('d/m/y', strtotime($m['created_at'])) ?></td>
        <td>
          <?php if ($m['status']==='active'): ?>
            <button class="btn-act btn-ban" onclick="doAction('ban',<?= $m['id'] ?>)">แบน</button>
          <?php else: ?>
            <button class="btn-act btn-unban" onclick="doAction('unban',<?= $m['id'] ?>)">ปลดแบน</button>
          <?php endif; ?>
          <button class="btn-act btn-rank" onclick="openRankModal(<?= $m['id'] ?>,'<?= $m['rank'] ?>')">ยศ</button>
          <button class="btn-act btn-pts"  onclick="openPtsModal(<?= $m['id'] ?>,'<?= htmlspecialchars($m['username']) ?>')">แต้ม</button>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (empty($members)): ?>
        <tr><td colspan="8" class="text-center text-muted py-5">ไม่พบสมาชิก</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="d-flex gap-1 justify-content-center py-3 flex-wrap">
      <a href="<?= buildQuery(['page'=>$page-1]) ?>" class="page-btn <?= $page<=1?'disabled':'' ?>"><i class="bi bi-chevron-left"></i></a>
      <?php for($p=max(1,$page-2);$p<=min($total_pages,$page+2);$p++): ?>
        <a href="<?= buildQuery(['page'=>$p]) ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
      <?php endfor; ?>
      <a href="<?= buildQuery(['page'=>$page+1]) ?>" class="page-btn <?= $page>=$total_pages?'disabled':'' ?>"><i class="bi bi-chevron-right"></i></a>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal: ปรับยศ -->
<div class="modal fade" id="rankModal" tabindex="-1">
  <div class="modal-dialog modal-sm modal-dialog-centered">
    <div class="modal-content p-3">
      <h6 class="fw-bold mb-3"><i class="bi bi-award-fill text-danger me-2"></i>ปรับยศ</h6>
      <input type="hidden" id="rank-uid">
      <select id="rank-select" class="form-select mb-3">
        <?php foreach(['beginner','reporter','pro','star','verified'] as $r): ?>
          <option value="<?= $r ?>"><?= $rank_icons[$r] ?> <?= ucfirst($r) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="d-flex gap-2">
        <button class="btn btn-danger btn-sm flex-fill" onclick="submitRank()">บันทึก</button>
        <button class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal: ปรับแต้ม -->
<div class="modal fade" id="ptsModal" tabindex="-1">
  <div class="modal-dialog modal-sm modal-dialog-centered">
    <div class="modal-content p-3">
      <h6 class="fw-bold mb-1"><i class="bi bi-star-fill text-warning me-2"></i>ปรับแต้ม</h6>
      <p class="text-muted mb-3" style="font-size:.83rem;" id="pts-username"></p>
      <input type="hidden" id="pts-uid">
      <input type="number" id="pts-val" class="form-control mb-1" placeholder="จำนวน (ติดลบได้)">
      <div style="font-size:.78rem;color:#888;" class="mb-3">ใส่ตัวเลขบวกเพื่อเพิ่ม / ลบเพื่อหัก</div>
      <div class="d-flex gap-2">
        <button class="btn btn-warning btn-sm flex-fill" onclick="submitPts()">บันทึก</button>
        <button class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function doAction(action, uid) {
  const labels = { ban:'แบนสมาชิกนี้?', unban:'ปลดแบนสมาชิกนี้?' };
  if (!confirm(labels[action]||'ยืนยัน?')) return;
  post({ action, user_id:uid });
}
function openRankModal(uid, curRank) {
  document.getElementById('rank-uid').value = uid;
  document.getElementById('rank-select').value = curRank;
  new bootstrap.Modal(document.getElementById('rankModal')).show();
}
function submitRank() {
  const uid  = document.getElementById('rank-uid').value;
  const rank = document.getElementById('rank-select').value;
  post({ action:'set_rank', user_id:uid, rank }, ()=>{
    bootstrap.Modal.getInstance(document.getElementById('rankModal')).hide();
  });
}
function openPtsModal(uid, username) {
  document.getElementById('pts-uid').value = uid;
  document.getElementById('pts-username').textContent = username;
  document.getElementById('pts-val').value = '';
  new bootstrap.Modal(document.getElementById('ptsModal')).show();
}
function submitPts() {
  const uid = document.getElementById('pts-uid').value;
  const pts = document.getElementById('pts-val').value;
  if (!pts) return alert('กรุณากรอกจำนวนแต้ม');
  post({ action:'add_points', user_id:uid, points:pts }, ()=>{
    bootstrap.Modal.getInstance(document.getElementById('ptsModal')).hide();
  });
}
function post(data, cb) {
  fetch('/admin/members.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams(data).toString(),
  })
  .then(r=>r.json())
  .then(d=>{
    if (d.success) { alert(d.message); if(cb) cb(); location.reload(); }
    else alert(d.message||'เกิดข้อผิดพลาด');
  });
}
</script>
</body>
</html>
