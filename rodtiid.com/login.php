<?php
// =============================================
// rodtiid.com — login.php
// =============================================
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

// ถ้า login อยู่แล้ว → ไปหน้าแรก
if (isLoggedIn()) {
    header('Location: /');
    exit;
}

$error = '';
$login_val = ''; // เก็บค่าที่กรอกไว้แสดงคืน

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login    = trim($_POST['login']    ?? '');
    $password =      $_POST['password'] ?? '';

    if (empty($login) || empty($password)) {
        $error = 'กรุณากรอก Username/Email และรหัสผ่าน';
    } else {
        // ✅ แก้: WHERE status != 'banned'  (ไม่มี is_banned ใน DB)
        $stmt = $pdo->prepare("
            SELECT * FROM users
            WHERE (username = :l OR email = :l2)
              AND status = 'active'
            LIMIT 1
        ");
        $stmt->execute([':l' => $login, ':l2' => $login]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            // ✅ setLoginSession ใช้ role/status แล้ว (ตาม auth.php ใหม่)
            setLoginSession($user);

            // อัพเดท last_seen
            $pdo->prepare("UPDATE users SET last_seen = NOW() WHERE id = :id")
                ->execute([':id' => $user['id']]);

            // ✅ แก้: เช็ค role = 'admin'  (ไม่มี is_admin ใน DB)
            if ($user['role'] === 'admin') {
                header('Location: /admin/index.php');
            } else {
                // ✅ เพิ่ม: redirect กลับหน้าที่มาก่อน login (ถ้ามี)
                $back = $_SESSION['redirect_after_login'] ?? '/';
                unset($_SESSION['redirect_after_login']);
                header('Location: ' . $back);
            }
            exit;

        } elseif ($user && $user['status'] === 'banned') {
            $error = 'บัญชีนี้ถูกระงับการใช้งาน กรุณาติดต่อ admin@rodtiid.com';
        } else {
            $error = 'Username/Email หรือรหัสผ่านไม่ถูกต้อง';
        }
    }

    $login_val = htmlspecialchars($login);
}

// ข้อความจาก URL (เช่น ?banned=1)
if (isset($_GET['banned'])) {
    $error = 'บัญชีนี้ถูกระงับการใช้งาน';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>เข้าสู่ระบบ — rodtiid.com</title>
<meta name="robots" content="noindex, nofollow">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  :root { --brand: #e53935; }
  body  { background: #f0f2f5; font-family: 'Sarabun', sans-serif; }
  .login-card {
    border: none; border-radius: 18px;
    box-shadow: 0 4px 24px rgba(0,0,0,.09);
  }
  .brand-logo {
    font-size: 1.5rem; font-weight: 700; color: var(--brand);
    display: flex; align-items: center; justify-content: center; gap: 8px;
  }
  .brand-sub { font-size: .82rem; color: #888; margin-top: 2px; }
  .btn-login {
    background: var(--brand); border: none; border-radius: 10px;
    padding: 11px; font-size: 1rem; font-weight: 600;
    font-family: 'Sarabun', sans-serif; transition: .15s;
  }
  .btn-login:hover { background: #c62828; }
  .form-control:focus { border-color: var(--brand); box-shadow: 0 0 0 .2rem rgba(229,57,53,.2); }
  .divider { border-color: #e0e0e0; }

  /* Password toggle */
  .pass-wrap { position: relative; }
  .pass-toggle {
    position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
    background: none; border: none; color: #aaa; cursor: pointer; padding: 0;
  }
  .pass-toggle:hover { color: var(--brand); }
</style>
</head>
<body>

<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-sm-10 col-md-6 col-lg-5">

      <!-- Brand -->
      <div class="text-center mb-4">
        <div class="brand-logo">
          <i class="bi bi-car-front-fill"></i> รถติด.com
        </div>
        <div class="brand-sub">rodtiid.com — รายงานรถติดสดทั่วไทย</div>
      </div>

      <!-- Card -->
      <div class="card login-card p-4">
        <h5 class="fw-bold mb-4">เข้าสู่ระบบ</h5>

        <?php if ($error): ?>
          <div class="alert alert-danger py-2" style="font-size:.9rem;">
            <i class="bi bi-exclamation-circle-fill me-1"></i>
            <?= htmlspecialchars($error) ?>
          </div>
        <?php endif; ?>

        <form method="POST" autocomplete="on">

          <div class="mb-3">
            <label class="form-label fw-semibold">Username หรือ Email</label>
            <input type="text" name="login" class="form-control"
                   value="<?= $login_val ?>"
                   autocomplete="username"
                   placeholder="กรอก username หรือ email"
                   autofocus required>
          </div>

          <div class="mb-4">
            <label class="form-label fw-semibold">รหัสผ่าน</label>
            <div class="pass-wrap">
              <input type="password" name="password" id="password-input"
                     class="form-control pe-5"
                     autocomplete="current-password"
                     placeholder="รหัสผ่าน" required>
              <button type="button" class="pass-toggle" onclick="togglePass()" tabindex="-1">
                <i class="bi bi-eye-fill" id="pass-icon"></i>
              </button>
            </div>
          </div>

          <button type="submit" class="btn btn-login btn-primary w-100 text-white">
            <i class="bi bi-box-arrow-in-right me-1"></i>เข้าสู่ระบบ
          </button>

        </form>

        <hr class="divider my-3">

        <p class="text-center mb-0" style="font-size:.88rem;">
          ยังไม่มีบัญชี?
          <a href="/register.php" style="color:var(--brand);font-weight:600;">สมัครสมาชิก</a>
        </p>
      </div>

      <p class="text-center mt-3 text-muted" style="font-size:.8rem;">
        <a href="/" style="color:#aaa;"><i class="bi bi-arrow-left me-1"></i>กลับหน้าแผนที่</a>
      </p>

    </div>
  </div>
</div>

<script>
function togglePass() {
  const inp  = document.getElementById('password-input');
  const icon = document.getElementById('pass-icon');
  if (inp.type === 'password') {
    inp.type = 'text';
    icon.className = 'bi bi-eye-slash-fill';
  } else {
    inp.type = 'password';
    icon.className = 'bi bi-eye-fill';
  }
}
</script>
</body>
</html>
