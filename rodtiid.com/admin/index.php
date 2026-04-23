<?php
/**
 * admin/index.php — Admin Dashboard
 * ภาพรวมระบบ: สถิติ, กราฟ 7 วัน, โพสรอตรวจ, คำขอแลกเงิน
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireAdmin();

// ===== Stats =====
$total_users   = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_posts   = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status != 'deleted'")->fetchColumn();
$active_posts  = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status='active' AND (expires_at IS NULL OR expires_at > NOW())")->fetchColumn();
$hidden_posts  = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status='hidden'")->fetchColumn();
$pending_redeem= (int)$pdo->query("SELECT COUNT(*) FROM redeem_requests WHERE status='pending'")->fetchColumn();
$online_count  = (int)$pdo->query("SELECT COUNT(*) FROM online_log WHERE last_seen > DATE_SUB(NOW(), INTERVAL 5 MINUTE)")->fetchColumn();
$today_posts   = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE DATE(created_at)=CURDATE()")->fetchColumn();
$today_users   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE DATE(created_at)=CURDATE()")->fetchColumn();

// โพสรอตรวจ (hidden)
$hidden_list = $pdo->query("
    SELECT p.id, p.title, p.created_at,
           c.name AS cat_name, c.icon AS cat_icon,
           u.username,
           (SELECT COUNT(*) FROM post_reports WHERE post_id=p.id) AS report_count
    FROM posts p
    JOIN categories c ON p.category_id=c.id
    JOIN users u ON p.user_id=u.id
    WHERE p.status='hidden'
    ORDER BY p.created_at DESC LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

// คำขอแลกเงินล่าสุด
$redeem_list = $pdo->query("
    SELECT r.*, u.username
    FROM redeem_requests r JOIN users u ON r.user_id=u.id
    WHERE r.status='pending'
    ORDER BY r.created_at ASC LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// กราฟ 7 วัน (โพส + สมาชิกใหม่)
$chart_data = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $label= date('d/m', strtotime("-$i days"));
    $ps = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE DATE(created_at)=:d");
    $ps->execute([':d'=>$date]); $p = (int)$ps->fetchColumn();
    $us = $pdo->prepare("SELECT COUNT(*) FROM users WHERE DATE(created_at)=:d");
    $us->execute([':d'=>$date]); $u = (int)$us->fetchColumn();
    $chart_data[] = ['label'=>$label,'posts'=>$p,'users'=>$u];
}

// สมาชิกล่าสุด
$new_users = $pdo->query("
    SELECT id,username,rank,points,created_at FROM users ORDER BY created_at DESC LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$rank_badge = [
    'beginner'=>['🔵','secondary'],
    'reporter'=>['🟢','success'],
    'pro'     =>['🟡','warning'],
    'star'    =>['🔴','danger'],
    'verified'=>['⭐','primary'],
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Dashboard — ThaiRoadReport</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<style>
  :root{ --brand:#e53935; --sidebar:220px; }
  *{ font-family:'Sarabun',sans-serif; }
  body{ background:#f0f2f5; margin:0; }

  /* Sidebar */
  #sidebar{
    width:var(--sidebar); min-height:100vh; background:#1a1a2e;
    position:fixed; left:0; top:0; z-index:100;
    display:flex; flex-direction:column;
  }
  .sidebar-brand{
    padding:20px 18px; background:#e53935; color:#fff;
    font-weight:700; font-size:1rem; letter-spacing:.3px;
  }
  .sidebar-brand small{ display:block; font-size:.72rem; opacity:.8; font-weight:400; }
  .nav-item-s{
    display:flex; align-items:center; gap:10px;
    padding:11px 18px; color:rgba(255,255,255,.7);
    text-decoration:none; font-size:.9rem; transition:.12s;
    border-left:3px solid transparent;
  }
  .nav-item-s:hover,.nav-item-s.active{
    background:rgba(255,255,255,.07); color:#fff;
    border-left-color:#e53935;
  }
  .nav-item-s i{ font-size:1rem; width:20px; text-align:center; }
  .sidebar-section{
    padding:10px 18px 4px; font-size:.72rem; color:rgba(255,255,255,.35);
    text-transform:uppercase; letter-spacing:1px; margin-top:8px;
  }
  .badge-menu{
    background:#e53935; color:#fff; border-radius:999px;
    padding:1px 8px; font-size:.72rem; margin-left:auto;
  }

  /* Main */
  #main{ margin-left:var(--sidebar); padding:24px; min-height:100vh; }

  /* Topbar */
  .topbar{
    background:#fff; border-radius:12px; padding:12px 20px;
    display:flex; align-items:center; gap:12px; margin-bottom:20px;
    box-shadow:0 1px 6px rgba(0,0,0,.06);
  }
  .topbar-title{ font-size:1.1rem; font-weight:700; }
  .online-pill{
    background:#e8f5e9; color:#2e7d32; border-radius:999px;
    padding:3px 12px; font-size:.8rem; margin-left:auto;
  }

  /* Stat cards */
  .stat-card{
    background:#fff; border-radius:14px;
    box-shadow:0 1px 8px rgba(0,0,0,.06);
    padding:18px 20px; position:relative; overflow:hidden;
  }
  .stat-card .icon{
    position:absolute; right:16px; top:16px;
    font-size:2rem; opacity:.12;
  }
  .stat-num{ font-size:2rem; font-weight:700; line-height:1; }
  .stat-label{ font-size:.8rem; color:#888; margin-top:4px; }
  .stat-sub{ font-size:.78rem; margin-top:6px; }

  /* Section card */
  .s-card{
    background:#fff; border-radius:14px;
    box-shadow:0 1px 8px rgba(0,0,0,.06);
    overflow:hidden; margin-bottom:20px;
  }
  .s-header{
    padding:13px 18px; font-weight:600; font-size:.93rem;
    border-bottom:1px solid #f0f0f0;
    display:flex; align-items:center; gap:8px;
  }
  .s-header a{ margin-left:auto; font-size:.8rem; font-weight:400; color:#e53935; text-decoration:none; }

  /* Hidden posts table */
  .mini-table{ width:100%; border-collapse:collapse; font-size:.87rem; }
  .mini-table th{
    padding:8px 14px; background:#fafafa; color:#888;
    font-weight:600; font-size:.78rem; text-align:left;
    border-bottom:1px solid #f0f0f0;
  }
  .mini-table td{ padding:9px 14px; border-bottom:1px solid #f8f8f8; vertical-align:middle; }
  .mini-table tr:last-child td{ border-bottom:none; }
  .mini-table tr:hover td{ background:#fff8f8; }

  /* Action buttons */
  .btn-xs{
    padding:3px 12px; font-size:.78rem; border-radius:999px;
    border:none; cursor:pointer; font-family:'Sarabun',sans-serif;
  }
  .btn-approve{ background:#e8f5e9; color:#2e7d32; }
  .btn-approve:hover{ background:#2e7d32; color:#fff; }
  .btn-reject{ background:#ffebee; color:#c62828; }
  .btn-reject:hover{ background:#c62828; color:#fff; }

  /* Chart */
  #chart-wrap{ padding:16px; height:200px; }

  @media(max-width:900px){
    #sidebar{ transform:translateX(-100%); }
    #main{ margin-left:0; padding:16px; }
  }
</style>
</head>
<body>

<!-- Sidebar -->
<div id="sidebar">
  <div class="sidebar-brand">
    <i class="bi bi-signpost-split-fill me-2"></i>ThaiRoadReport
    <small>Admin Panel</small>
  </div>
  <div class="sidebar-section">ภาพรวม</div>
  <a href="/admin/index.php"   class="nav-item-s active"><i class="bi bi-speedometer2"></i>Dashboard</a>
  <div class="sidebar-section">จัดการ</div>
  <a href="/admin/members.php" class="nav-item-s"><i class="bi bi-people-fill"></i>สมาชิก</a>
  <a href="/admin/posts.php"   class="nav-item-s">
    <i class="bi bi-geo-alt-fill"></i>โพส
    <?php if ($hidden_posts > 0): ?>
      <span class="badge-menu"><?= $hidden_posts ?></span>
    <?php endif; ?>
  </a>
  <?php
    $pending_verify = (int)$pdo->query("SELECT COUNT(*) FROM settings WHERE `key` LIKE 'verify_request_%'")->fetchColumn();
  ?>
  <a href="/admin/verify.php" class="nav-item-s">
    <i class="bi bi-patch-check-fill"></i>ยืนยันตัวตน
    <?php if ($pending_verify > 0): ?>
      <span class="badge-menu"><?= $pending_verify ?></span>
    <?php endif; ?>
  </a>
  <a href="/admin/banners.php" class="nav-item-s"><i class="bi bi-image-fill"></i>โฆษณา</a>
  <a href="/admin/redeem.php"  class="nav-item-s">
    <i class="bi bi-cash-stack"></i>แลกเงิน
    <?php if ($pending_redeem > 0): ?>
      <span class="badge-menu"><?= $pending_redeem ?></span>
    <?php endif; ?>
  </a>
  <div class="sidebar-section">ระบบ</div>
  <a href="/admin/settings.php" class="nav-item-s"><i class="bi bi-gear-fill"></i>ตั้งค่า</a>
  <a href="/" class="nav-item-s"><i class="bi bi-house-fill"></i>กลับหน้าเว็บ</a>
  <a href="/logout.php" class="nav-item-s mt-auto"><i class="bi bi-box-arrow-right"></i>ออกจากระบบ</a>
</div>

<!-- Main -->
<div id="main">

  <!-- Topbar -->
  <div class="topbar">
    <div class="topbar-title"><i class="bi bi-speedometer2 me-2 text-danger"></i>Dashboard</div>
    <div style="font-size:.83rem;color:#888;"><?= date('l, d F Y') ?></div>
    <div class="online-pill">
      <i class="bi bi-circle-fill" style="font-size:.5rem;"></i>
      ออนไลน์ <?= $online_count ?> คน
    </div>
  </div>

  <!-- Stat cards row 1 -->
  <div class="row g-3 mb-3">
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="icon"><i class="bi bi-people-fill"></i></div>
        <div class="stat-num"><?= number_format($total_users) ?></div>
        <div class="stat-label">สมาชิกทั้งหมด</div>
        <div class="stat-sub text-success">+<?= $today_users ?> วันนี้</div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="icon"><i class="bi bi-geo-alt-fill"></i></div>
        <div class="stat-num"><?= number_format($total_posts) ?></div>
        <div class="stat-label">โพสทั้งหมด</div>
        <div class="stat-sub text-success">+<?= $today_posts ?> วันนี้</div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="icon"><i class="bi bi-pin-map-fill"></i></div>
        <div class="stat-num text-success"><?= number_format($active_posts) ?></div>
        <div class="stat-label">โพส Active</div>
        <div class="stat-sub <?= $hidden_posts>0?'text-danger':'' ?>">
          <?= $hidden_posts ?> รอตรวจ
        </div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="icon"><i class="bi bi-cash-stack"></i></div>
        <div class="stat-num text-warning"><?= number_format($pending_redeem) ?></div>
        <div class="stat-label">คำขอแลกเงินรอดำเนินการ</div>
        <?php if($pending_redeem>0): ?>
        <div class="stat-sub"><a href="/admin/redeem.php" style="color:#e53935;">จัดการ →</a></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="icon"><i class="bi bi-patch-check-fill"></i></div>
        <div class="stat-num text-primary"><?= number_format($pending_verify) ?></div>
        <div class="stat-label">คำขอ Verify รอดำเนินการ</div>
        <?php if($pending_verify>0): ?>
        <div class="stat-sub"><a href="/admin/verify.php" style="color:#e53935;">จัดการ →</a></div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="row g-3">

    <!-- Chart -->
    <div class="col-12 col-xl-7">
      <div class="s-card">
        <div class="s-header"><i class="bi bi-bar-chart-fill text-danger"></i>สถิติ 7 วัน</div>
        <div id="chart-wrap"><canvas id="myChart"></canvas></div>
      </div>

      <!-- Hidden posts -->
      <div class="s-card">
        <div class="s-header">
          <i class="bi bi-eye-slash-fill text-warning"></i>
          โพสรอตรวจ (<?= count($hidden_list) ?>)
          <a href="/admin/posts.php?status=hidden">ดูทั้งหมด →</a>
        </div>
        <?php if (empty($hidden_list)): ?>
          <div class="text-center text-muted py-4" style="font-size:.9rem;">ไม่มีโพสรอตรวจ ✅</div>
        <?php else: ?>
        <table class="mini-table">
          <thead><tr>
            <th>โพส</th><th>โดย</th><th>รายงาน</th><th>จัดการ</th>
          </tr></thead>
          <tbody>
          <?php foreach ($hidden_list as $h): ?>
          <tr>
            <td>
              <div><?= $h['cat_icon'] ?> <a href="/post_view.php?id=<?= $h['id'] ?>" target="_blank"
                   style="color:#333;text-decoration:none;font-weight:500;">
                <?= htmlspecialchars(mb_substr($h['title'],0,40)) ?>
              </a></div>
              <div style="font-size:.75rem;color:#9e9e9e;"><?= timeAgo($h['created_at']) ?></div>
            </td>
            <td><?= htmlspecialchars($h['username']) ?></td>
            <td><span class="badge bg-danger"><?= $h['report_count'] ?></span></td>
            <td>
              <button class="btn-xs btn-approve me-1" onclick="moderatePost(<?= $h['id'] ?>,'active',this)">✓ อนุมัติ</button>
              <button class="btn-xs btn-reject" onclick="moderatePost(<?= $h['id'] ?>,'deleted',this)">✗ ลบ</button>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

    <!-- Right col -->
    <div class="col-12 col-xl-5">

      <!-- Pending redeem -->
      <div class="s-card mb-3">
        <div class="s-header">
          <i class="bi bi-cash-coin text-success"></i>
          คำขอแลกเงิน (<?= $pending_redeem ?>)
          <a href="/admin/redeem.php">ดูทั้งหมด →</a>
        </div>
        <?php if (empty($redeem_list)): ?>
          <div class="text-center text-muted py-4" style="font-size:.9rem;">ไม่มีคำขอรอดำเนินการ ✅</div>
        <?php endif; ?>
        <?php foreach ($redeem_list as $r): ?>
        <div style="padding:10px 16px;border-bottom:1px solid #f5f5f5;">
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <div>
              <span class="fw-semibold" style="font-size:.9rem;"><?= htmlspecialchars($r['username']) ?></span>
              <span class="text-muted ms-2" style="font-size:.8rem;"><?= number_format($r['points']) ?> แต้ม</span>
            </div>
            <span class="fw-bold text-success">฿<?= number_format($r['baht'],2) ?></span>
          </div>
          <div style="font-size:.78rem;color:#9e9e9e;margin-top:2px;">
            <?= $r['bank_name'] ?> — <?= htmlspecialchars($r['bank_acc']) ?>
            &nbsp;·&nbsp; <?= timeAgo($r['created_at']) ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- New users -->
      <div class="s-card">
        <div class="s-header">
          <i class="bi bi-person-plus-fill text-primary"></i>สมาชิกใหม่
          <a href="/admin/members.php">ดูทั้งหมด →</a>
        </div>
        <?php foreach ($new_users as $u):
          $rb = $rank_badge[$u['rank']] ?? ['🔵','secondary'];
        ?>
        <div style="display:flex;align-items:center;gap:10px;padding:9px 16px;border-bottom:1px solid #f5f5f5;">
          <div style="width:34px;height:34px;border-radius:50%;background:#e53935;color:#fff;
                      display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.95rem;flex-shrink:0;">
            <?= strtoupper(mb_substr($u['username'],0,1)) ?>
          </div>
          <div style="flex:1;min-width:0;">
            <div style="font-weight:500;font-size:.9rem;"><?= htmlspecialchars($u['username']) ?></div>
            <div style="font-size:.75rem;color:#9e9e9e;"><?= $rb[0] ?> <?= $u['rank'] ?> &nbsp;·&nbsp; <?= $u['points'] ?> แต้ม</div>
          </div>
          <div style="font-size:.75rem;color:#bbb;"><?= timeAgo($u['created_at']) ?></div>
        </div>
        <?php endforeach; ?>
      </div>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// --- Chart ---
const chartData = <?= json_encode($chart_data) ?>;
new Chart(document.getElementById('myChart'), {
  type: 'bar',
  data: {
    labels: chartData.map(d => d.label),
    datasets: [
      {
        label: 'โพส',
        data: chartData.map(d => d.posts),
        backgroundColor: 'rgba(229,57,53,.75)',
        borderRadius: 6,
      },
      {
        label: 'สมาชิกใหม่',
        data: chartData.map(d => d.users),
        backgroundColor: 'rgba(66,165,245,.65)',
        borderRadius: 6,
      },
    ],
  },
  options: {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { labels: { font: { family:'Sarabun' } } } },
    scales: {
      x: { ticks: { font:{family:'Sarabun'} } },
      y: { beginAtZero:true, ticks:{ font:{family:'Sarabun'}, stepSize:1 } },
    },
  },
});

// --- Moderate post (อนุมัติ/ลบ) ---
function moderatePost(postId, newStatus, btn) {
  if (!confirm(newStatus==='deleted' ? 'ลบโพสนี้?' : 'อนุมัติโพสนี้?')) return;
  fetch('/admin/ajax/moderate_post.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`post_id=${postId}&status=${newStatus}`,
  })
  .then(r=>r.json())
  .then(d=>{
    if (d.success) {
      btn.closest('tr').style.opacity='0';
      setTimeout(()=>btn.closest('tr').remove(), 300);
    } else alert(d.message||'เกิดข้อผิดพลาด');
  });
}
</script>
</body>
</html>