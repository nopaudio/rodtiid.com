<?php
// =============================================
// rodtiid.com — auth.php
// จัดการ Session และตรวจสอบสิทธิ์
// =============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// -----------------------------------------------
// เช็คว่า Login อยู่ไหม
// -----------------------------------------------
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0;
}

// -----------------------------------------------
// เช็คว่าเป็น Admin ไหม
// DB ใช้ users.role = 'admin'  ← แก้จาก is_admin
// -----------------------------------------------
function isAdmin(): bool {
    return isLoggedIn() && ($_SESSION['role'] ?? '') === 'admin';
}

// -----------------------------------------------
// เช็คว่า account ถูกแบนไหม
// -----------------------------------------------
function isBanned(): bool {
    return isLoggedIn() && ($_SESSION['status'] ?? 'active') === 'banned';
}

// -----------------------------------------------
// บังคับ Login
// -----------------------------------------------
function requireLogin(string $redirect = '/login.php'): void {
    if (!isLoggedIn()) {
        // จำ URL ปัจจุบันไว้ redirect กลับหลัง login
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '/';
        header("Location: $redirect");
        exit;
    }
    // ถ้าถูกแบน → kick ออก
    if (isBanned()) {
        session_destroy();
        header("Location: /login.php?banned=1");
        exit;
    }
}

// -----------------------------------------------
// บังคับ Admin
// -----------------------------------------------
function requireAdmin(string $redirect = '/'): void {  // ← แก้จาก /index.php → /
    requireLogin();
    if (!isAdmin()) {
        header("Location: $redirect");
        exit;
    }
}

// -----------------------------------------------
// ดึงข้อมูล User ปัจจุบันจาก Session
// -----------------------------------------------
function currentUser(): array {
    return [
        'id'           => (int)($_SESSION['user_id']  ?? 0),
        'username'     => $_SESSION['username']        ?? '',
        'display_name' => $_SESSION['display_name']   ?? '',
        'rank'         => $_SESSION['rank']            ?? 'beginner',
        'role'         => $_SESSION['role']            ?? 'user',   // ← แก้ is_admin → role
        'status'       => $_SESSION['status']          ?? 'active', // ← เพิ่ม
        'points'       => (int)($_SESSION['points']    ?? 0),
    ];
}

// -----------------------------------------------
// อัพเดท Session หลัง Login
// รับ array จาก DB (SELECT * FROM users WHERE ...)
// -----------------------------------------------
function setLoginSession(array $user): void {
    // regenerate session ID ป้องกัน session fixation
    session_regenerate_id(true);

    $_SESSION['user_id']      = (int)$user['id'];
    $_SESSION['username']     = $user['username'];
    $_SESSION['display_name'] = $user['display_name'] ?? $user['username'];
    $_SESSION['rank']         = $user['rank']         ?? 'beginner';
    $_SESSION['role']         = $user['role']         ?? 'user';   // ← แก้ is_admin → role
    $_SESSION['status']       = $user['status']       ?? 'active'; // ← เพิ่ม
    $_SESSION['points']       = (int)($user['points'] ?? 0);
}

// -----------------------------------------------
// Logout
// -----------------------------------------------
function logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']
        );
    }
    session_destroy();
    header('Location: /');
    exit;
}
