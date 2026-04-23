<?php
// =============================================
// ThaiRoadReport — register.php
// =============================================
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

// ถ้า login อยู่แล้วไปหน้าหลัก
if (isLoggedIn()) redirect('/index.php');

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username     = trim($_POST['username'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $password     = $_POST['password'] ?? '';
    $passwordConf = $_POST['password_confirm'] ?? '';
    $displayName  = trim($_POST['display_name'] ?? '');

    // Validate
    if (empty($username) || empty($email) || empty($password) || empty($displayName)) {
        $error = 'กรุณากรอกข้อมูลให้ครบทุกช่อง';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
        $error = 'Username ใช้ได้เฉพาะ a-z, 0-9, _ และ 3-20 ตัวอักษร';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'รูปแบบ Email ไม่ถูกต้อง';
    } elseif (strlen($password) < 6) {
        $error = 'รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร';
    } elseif ($password !== $passwordConf) {
        $error = 'รหัสผ่านไม่ตรงกัน';
    } else {
        // เช็ค username/email ซ้ำ
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $error = 'Username หรือ Email นี้ถูกใช้แล้ว';
        } else {
            // สร้างบัญชี
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("
                INSERT INTO users (username, email, password, display_name)
                VALUES (?, ?, ?, ?)
            ")->execute([$username, $email, $hash, $displayName]);

            $success = 'สมัครสมาชิกสำเร็จ! <a href="/login.php">เข้าสู่ระบบได้เลย</a>';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>สมัครสมาชิก — ThaiRoadReport</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<style>
  body { background: #f0f2f5; font-family: 'Sarabun', sans-serif; }
  .card { border: none; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,.08); }
  .btn-primary { background: #e53935; border-color: #e53935; }
  .btn-primary:hover { background: #c62828; border-color: #c62828; }
  .brand { color: #e53935; font-weight: 700; font-size: 1.4rem; }
</style>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
</head>
<body>
<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-5">
      <div class="text-center mb-4">
        <div class="brand">🗺️ ThaiRoadReport</div>
        <p class="text-muted small">รายงานสถานการณ์ถนนทั่วไทย</p>
      </div>
      <div class="card p-4">
        <h5 class="mb-4 fw-bold">สมัครสมาชิก</h5>

        <?php if ($error): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
          <div class="alert alert-success"><?= $success ?></div>
        <?php else: ?>

        <form method="POST">
          <div class="mb-3">
            <label class="form-label">ชื่อที่แสดง <span class="text-danger">*</span></label>
            <input type="text" name="display_name" class="form-control"
                   value="<?= e($_POST['display_name'] ?? '') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Username <span class="text-danger">*</span></label>
            <input type="text" name="username" class="form-control"
                   value="<?= e($_POST['username'] ?? '') ?>"
                   placeholder="a-z, 0-9, _ เท่านั้น" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Email <span class="text-danger">*</span></label>
            <input type="email" name="email" class="form-control"
                   value="<?= e($_POST['email'] ?? '') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label">รหัสผ่าน <span class="text-danger">*</span></label>
            <input type="password" name="password" class="form-control"
                   placeholder="อย่างน้อย 6 ตัวอักษร" required>
          </div>
          <div class="mb-4">
            <label class="form-label">ยืนยันรหัสผ่าน <span class="text-danger">*</span></label>
            <input type="password" name="password_confirm" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-primary w-100">สมัครสมาชิก</button>
        </form>

        <?php endif; ?>

        <hr>
        <p class="text-center text-muted small mb-0">
          มีบัญชีแล้ว? <a href="/login.php">เข้าสู่ระบบ</a>
        </p>
      </div>
    </div>
  </div>
</div>
</body>
</html>
