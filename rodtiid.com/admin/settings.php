<?php
/**
 * admin/settings.php — ตั้งค่าระบบทั้งหมด
 * บันทึกลง DB table: settings (key/value)
 */

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

requireAdmin();

$success = '';
$errors  = [];

// ===== Save =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fields = [
        'points_post','points_image','points_per_10views',
        'points_follow','points_verify','points_extend',
        'points_to_baht','redeem_min_points','redeem_min_followers',
        'site_name','site_description','contact_email',
        'auto_hide_threshold','daily_post_limit','ip_post_limit_per_hour',
    ];
    try {
        $upsert = $pdo->prepare("
            INSERT INTO settings (`key`,`value`) VALUES (:k,:v)
            ON DUPLICATE KEY UPDATE `value`=:v2
        ");
        foreach ($fields as $f) {
            $val = trim($_POST[$f] ?? '');
            $upsert->execute([':k'=>$f, ':v'=>$val, ':v2'=>$val]);
        }
        $success = 'บันทึกการตั้งค่าสำเร็จ';
    } catch (PDOException $e) {
        $errors[] = 'เกิดข้อผิดพลาดในการบันทึก';
    }
}

// ===== Load current settings =====
$settings = [];
try {
    $rows = $pdo->query("SELECT `key`,`value` FROM settings")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) $settings[$r['key']] = $r['value'];
} catch (PDOException $e) {}

function s($key, $default='') {
    global $settings;
    return htmlspecialchars($settings[$key] ?? $default);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ตั้งค่าระบบ — Admin</title>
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
  #main{ margin-left:var(--sidebar); padding:24px; }
  .topbar{ background:#fff; border-radius:12px; padding:12px 20px; display:flex; align-items:center; gap:12px; margin-bottom:20px; box-shadow:0 1px 6px rgba(0,0,0,.06); }

  /* Section card */
  .s-card{ background:#fff; border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,.06); overflow:hidden; margin-bottom:20px; }
  .s-header{ padding:13px 20px; font-weight:600; font-size:.95rem; border-bottom:1px solid #f0f0f0; display:flex; align-items:center; gap:8px; }
  .s-body{ padding:20px; }

  /* Setting row */
  .setting-row{ display:flex; align-items:center; gap:16px; padding:10px 0; border-bottom:1px solid #f5f5f5; }
  .setting-row:last-child{ border-bottom:none; }
  .setting-label{ flex:1; }
  .setting-label strong{ display:block; font-size:.9rem; }
  .setting-label small{ color:#888; font-size:.78rem; }
  .setting-input{ width:140px; }
  .setting-input input{ text-align:right; }

  /* Tabs */
  .s-tabs{ display:flex; gap:4px; border-bottom:2px solid #f0f0f0; margin-bottom:20px; }
  .s-tab{ padding:8px 18px; border-radius:10px 10px 0 0; cursor:pointer; font-size:.9rem; border:none; background:transparent; color:#888; transition:.12s; }
  .s-tab.active{ background:#e53935; color:#fff; }

  /* Submit */
  .btn-save{ background:#e53935; color:#fff; border:none; border-radius:10px; padding:10px 32px; font-size:.95rem; font-weight:600; font-family:'Sarabun',sans-serif; cursor:pointer; transition:.15s; }
  .btn-save:hover{ background:#c62828; }

  /* Preview calculator */
  .calc-box{ background:#f8f9fa; border-radius:10px; padding:14px 18px; font-size:.87rem; }
  .calc-box table{ width:100%; }
  .calc-box td{ padding:3px 0; }
  .calc-box td:last-child{ text-align:right; font-weight:600; color:#e53935; }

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
  <a href="/admin/redeem.php"   class="nav-item-s"><i class="bi bi-cash-stack"></i>แลกเงิน</a>
  <div class="sidebar-section">ระบบ</div>
  <a href="/admin/settings.php" class="nav-item-s active"><i class="bi bi-gear-fill"></i>ตั้งค่า</a>
  <a href="/"                   class="nav-item-s"><i class="bi bi-house-fill"></i>กลับหน้าเว็บ</a>
  <a href="/logout.php"         class="nav-item-s"><i class="bi bi-box-arrow-right"></i>ออกจากระบบ</a>
</div>

<div id="main">
  <div class="topbar">
    <div style="font-size:1.1rem;font-weight:700;"><i class="bi bi-gear-fill me-2 text-danger"></i>ตั้งค่าระบบ</div>
  </div>

  <?php if ($success): ?>
    <div class="alert alert-success mb-3"><i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($success) ?></div>
  <?php endif; ?>
  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger mb-3"><?= implode('<br>', array_map('htmlspecialchars',$errors)) ?></div>
  <?php endif; ?>

  <form method="POST">
  <div class="row g-3">

    <!-- Left col -->
    <div class="col-12 col-xl-8">

      <!-- Points -->
      <div class="s-card">
        <div class="s-header"><i class="bi bi-star-fill text-warning"></i>ระบบแต้ม</div>
        <div class="s-body">
          <?php
          $pt_fields = [
            'points_post'          => ['โพสใหม่',                   '10', 'แต้มที่ได้รับเมื่อสร้างโพส'],
            'points_image'         => ['โบนัสมีรูป',                 '3',  'แต้มพิเศษเมื่อโพสมีรูปภาพ'],
            'points_per_10views'   => ['ต่อ 10 views',               '1',  'แต้มที่ได้เมื่อโพสมี views ครบ 10'],
            'points_follow'        => ['มีคนติดตาม',                 '2',  'แต้มที่ได้เมื่อมีคน follow'],
            'points_verify'        => ['ยืนยันตัวตน',                '20', 'แต้มโบนัสเมื่อ Admin verify'],
            'points_extend'        => ['ต่ออายุโพส (ค่าใช้)',        '3',  'แต้มที่ถูกหักเมื่อต่ออายุโพส'],
          ];
          foreach ($pt_fields as $key=>[$label,$default,$desc]): ?>
          <div class="setting-row">
            <div class="setting-label">
              <strong><?= $label ?></strong>
              <small><?= $desc ?></small>
            </div>
            <div class="setting-input">
              <input type="number" name="<?= $key ?>" class="form-control form-control-sm"
                     value="<?= s($key,$default) ?>" min="0" step="1">
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Redeem -->
      <div class="s-card">
        <div class="s-header"><i class="bi bi-cash-coin text-success"></i>การแลกเงิน</div>
        <div class="s-body">
          <div class="setting-row">
            <div class="setting-label">
              <strong>อัตราแลก (1 แต้ม = ? บาท)</strong>
              <small>เช่น 0.01 หมายถึง 100 แต้ม = 1 บาท</small>
            </div>
            <div class="setting-input">
              <input type="number" name="points_to_baht" class="form-control form-control-sm"
                     value="<?= s('points_to_baht','0.01') ?>" min="0" step="0.001">
            </div>
          </div>
          <div class="setting-row">
            <div class="setting-label">
              <strong>แต้มขั้นต่ำในการแลก</strong>
              <small>ต้องสะสมถึงจำนวนนี้จึงแลกได้</small>
            </div>
            <div class="setting-input">
              <input type="number" name="redeem_min_points" class="form-control form-control-sm"
                     value="<?= s('redeem_min_points','500') ?>" min="1">
            </div>
          </div>
          <div class="setting-row">
            <div class="setting-label">
              <strong>Follower ขั้นต่ำในการแลก</strong>
              <small>ต้องมี follower ถึงจำนวนนี้จึงแลกได้</small>
            </div>
            <div class="setting-input">
              <input type="number" name="redeem_min_followers" class="form-control form-control-sm"
                     value="<?= s('redeem_min_followers','100') ?>" min="0">
            </div>
          </div>
        </div>
      </div>

      <!-- Spam control -->
      <div class="s-card">
        <div class="s-header"><i class="bi bi-shield-fill text-danger"></i>ป้องกันสแปม</div>
        <div class="s-body">
          <div class="setting-row">
            <div class="setting-label">
              <strong>รายงานสูงสุดก่อนซ่อนอัตโนมัติ</strong>
              <small>ถูกรายงานกี่ครั้งแล้วซ่อนโพสรอตรวจ</small>
            </div>
            <div class="setting-input">
              <input type="number" name="auto_hide_threshold" class="form-control form-control-sm"
                     value="<?= s('auto_hide_threshold','3') ?>" min="1">
            </div>
          </div>
          <div class="setting-row">
            <div class="setting-label">
              <strong>โพสสูงสุด/วัน (ไม่ verified)</strong>
              <small>จำกัดสำหรับสมาชิกที่ยังไม่ยืนยันตัวตน</small>
            </div>
            <div class="setting-input">
              <input type="number" name="daily_post_limit" class="form-control form-control-sm"
                     value="<?= s('daily_post_limit','3') ?>" min="1">
            </div>
          </div>
          <div class="setting-row">
            <div class="setting-label">
              <strong>โพสสูงสุด/ชั่วโมง ต่อ IP</strong>
              <small>บล็อก IP ที่โพสเกินกำหนด</small>
            </div>
            <div class="setting-input">
              <input type="number" name="ip_post_limit_per_hour" class="form-control form-control-sm"
                     value="<?= s('ip_post_limit_per_hour','10') ?>" min="1">
            </div>
          </div>
        </div>
      </div>

      <!-- Site info -->
      <div class="s-card">
        <div class="s-header"><i class="bi bi-info-circle-fill text-primary"></i>ข้อมูลเว็บไซต์</div>
        <div class="s-body">
          <div class="mb-3">
            <label class="form-label fw-semibold">ชื่อเว็บไซต์</label>
            <input type="text" name="site_name" class="form-control"
                   value="<?= s('site_name','ThaiRoadReport') ?>">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">คำอธิบาย</label>
            <input type="text" name="site_description" class="form-control"
                   value="<?= s('site_description','รายงานสภาพถนนแบบเรียลไทม์') ?>">
          </div>
          <div class="mb-0">
            <label class="form-label fw-semibold">อีเมลติดต่อ</label>
            <input type="email" name="contact_email" class="form-control"
                   value="<?= s('contact_email','admin@thairoadreport.com') ?>">
          </div>
        </div>
      </div>

      <button type="submit" class="btn-save">
        <i class="bi bi-save-fill me-2"></i>บันทึกการตั้งค่าทั้งหมด
      </button>
    </div>

    <!-- Right col: Calculator preview -->
    <div class="col-12 col-xl-4">
      <div class="s-card" style="position:sticky;top:20px;">
        <div class="s-header"><i class="bi bi-calculator-fill text-success"></i>ตัวอย่างการคำนวณ</div>
        <div class="s-body">
          <div class="calc-box mb-3">
            <div class="fw-semibold mb-2" style="font-size:.88rem;">สมาชิกโพส 1 ครั้ง (มีรูป + 50 views)</div>
            <table>
              <tr><td>โพส</td><td id="c-post">+<?= s('points_post','10') ?></td></tr>
              <tr><td>รูปภาพ</td><td id="c-img">+<?= s('points_image','3') ?></td></tr>
              <tr><td>50 views</td><td id="c-view">+<?= floor(50/10) * (int)s('points_per_10views','1') ?></td></tr>
              <tr style="border-top:1px solid #ddd;"><td><strong>รวม</strong></td>
                <td id="c-total" style="color:#2e7d32;"><strong><?= (int)s('points_post','10') + (int)s('points_image','3') + floor(50/10) * (int)s('points_per_10views','1') ?></strong> แต้ม</td>
              </tr>
            </table>
          </div>
          <div class="calc-box mb-3">
            <div class="fw-semibold mb-2" style="font-size:.88rem;">มูลค่า 500 แต้ม</div>
            <table>
              <tr><td>500 × <?= s('points_to_baht','0.01') ?></td>
                <td id="c-baht">฿<?= number_format(500 * (float)($settings['points_to_baht'] ?? 0.01), 2) ?></td>
              </tr>
            </table>
          </div>
          <div style="font-size:.78rem;color:#9e9e9e;">
            💡 ตัวอย่างนี้อัปเดตทันทีเมื่อบันทึก
          </div>
        </div>
      </div>
    </div>

  </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
