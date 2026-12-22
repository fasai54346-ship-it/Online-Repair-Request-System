
<?php
session_start();

// ล้างข้อมูล Session
$_SESSION = [];

// ลบ Cookie ของ Session
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// ทำลาย Session
session_destroy();

// กลับไปหน้าเข้าสู่ระบบ
header("Location: login.php?logout=success");
exit;
