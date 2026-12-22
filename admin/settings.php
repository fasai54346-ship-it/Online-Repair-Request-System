
<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

$user_id = (int)$_SESSION["user_id"];
$message = "";
$message_type = "";

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// สร้าง CSRF token
if (empty($_SESSION["settings_csrf"])) {
    $_SESSION["settings_csrf"] = bin2hex(random_bytes(32));
}

// บันทึกการตั้งค่าบัญชี
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["settings_csrf"], $token)) {
        $message = "คำขอไม่ถูกต้อง กรุณาลองใหม่";
        $message_type = "error";
    } else {
        $full_name = trim($_POST["full_name"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $current_password = $_POST["current_password"] ?? "";
        $new_password = $_POST["new_password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        if ($full_name === "" || $phone === "" || $current_password === "") {
            $message = "กรุณากรอกข้อมูลให้ครบ รวมถึงรหัสผ่านปัจจุบัน";
            $message_type = "error";
        } elseif (!preg_match('/^[0-9]{9,15}$/', $phone)) {
            $message = "กรุณากรอกเบอร์โทรศัพท์เป็นตัวเลข 9-15 หลัก";
            $message_type = "error";
        } elseif ($new_password !== "" && strlen($new_password) < 8) {
            $message = "รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร";
            $message_type = "error";
        } elseif ($new_password !== $confirm_password) {
            $message = "รหัสผ่านใหม่และการยืนยันไม่ตรงกัน";
            $message_type = "error";
        } else {
            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$admin || !password_verify($current_password, $admin["password"])) {
                $message = "รหัสผ่านปัจจุบันไม่ถูกต้อง";
                $message_type = "error";
            } else {
                $check = $conn->prepare(
                    "SELECT id FROM users WHERE phone = ? AND id <> ?"
                );
                $check->execute([$phone, $user_id]);

                if ($check->fetch()) {
                    $message = "เบอร์โทรศัพท์นี้มีผู้ใช้งานแล้ว";
                    $message_type = "error";
                } else {
                    if ($new_password !== "") {
                        $hashed_password = password_hash(
                            $new_password,
                            PASSWORD_DEFAULT
                        );

                        $update = $conn->prepare("
                            UPDATE users
                            SET full_name = ?, phone = ?, password = ?
                            WHERE id = ?
                        ");
                        $update->execute([
                            $full_name,
                            $phone,
                            $hashed_password,
                            $user_id
                        ]);
                    } else {
                        $update = $conn->prepare("
                            UPDATE users
                            SET full_name = ?, phone = ?
                            WHERE id = ?
                        ");
                        $update->execute([
                            $full_name,
                            $phone,
                            $user_id
                        ]);
                    }

                    $_SESSION["full_name"] = $full_name;

                    $message = "บันทึกการตั้งค่าเรียบร้อยแล้ว";
                    $message_type = "success";
                }
            }
        }
    }
}

// ดึงข้อมูลแอดมินล่าสุด
$stmt = $conn->prepare("
    SELECT full_name, phone
    FROM users
    WHERE id = ?
");
$stmt->execute([$user_id]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    exit("ไม่พบข้อมูลบัญชีผู้ดูแลระบบ");
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ตั้งค่าระบบ | ระบบแจ้งซ่อมออนไลน์</title>

<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Tahoma,sans-serif;background:#f4f8f5;color:#263b30}
.header{background:#198754;color:white;padding:16px 25px;display:flex;align-items:center;gap:14px}
.header img{width:55px;height:55px;object-fit:contain;background:white;border-radius:50%;padding:4px}
.header h2{font-size:20px}
.header p{font-size:13px;margin-top:5px}
.layout{display:flex;min-height:calc(100vh - 87px)}
.sidebar{width:235px;background:#198754;padding:20px 14px;flex-shrink:0}
.sidebar a{display:block;color:white;text-decoration:none;padding:13px 14px;border-radius:9px;margin-bottom:7px;font-size:14px}
.sidebar a:hover,.sidebar a.active{background:#d1f5df;color:#146c43}
.main{flex:1;padding:28px;min-width:0}
h1{font-size:25px;margin-bottom:8px}
.subtitle{color:#74847a;font-size:14px;margin-bottom:22px}
.panel{background:white;padding:25px;border-radius:15px;max-width:750px;box-shadow:0 4px 15px rgba(25,135,84,.08)}
.panel h3{margin-bottom:20px;color:#146c43}
.form-group{margin-bottom:17px}
label{display:block;font-size:14px;margin-bottom:8px}
input{width:100%;padding:12px;border:1px solid #dce9df;border-radius:9px;font-size:14px;outline:none}
input:focus{border-color:#198754}
.help{font-size:12px;color:#74847a;margin-top:6px}
button{border:0;background:#198754;color:white;padding:12px 22px;border-radius:9px;cursor:pointer;font-size:14px}
button:hover{background:#146c43}
.message{padding:13px 16px;border-radius:9px;margin-bottom:18px;font-size:14px}
.success{background:#d1f5df;color:#146c43}
.error{background:#fee2e2;color:#b91c1c}
.info{background:#eaf8ef;padding:15px;border-radius:10px;margin-bottom:20px;color:#146c43;font-size:13px;line-height:1.7}
.password-wrap{position:relative}
.password-wrap input{padding-right:75px}
.show-btn{position:absolute;right:8px;top:7px;background:#eaf8ef;color:#146c43;padding:6px 9px;font-size:12px}
.show-btn:hover{background:#d1f5df}
hr{border:0;border-top:1px solid #edf2ee;margin:23px 0}
@media(max-width:650px){
.layout{display:block}
.sidebar{width:100%;display:flex;overflow-x:auto;padding:9px;gap:5px}
.sidebar a{white-space:nowrap;margin:0;padding:10px}
.main{padding:18px 12px}
.header{padding:13px}
.header h2{font-size:16px}
.panel{padding:17px}
}
</style>
</head>

<body>

<header class="header">
    <img src="../assets/logo.jpeg" alt="โลโก้วิทยาลัย">
    <div>
        <h2>ระบบแจ้งซ่อมออนไลน์</h2>
        <p>วิทยาลัยเทคนิคนางรอง</p>
    </div>
</header>

<div class="layout">

<aside class="sidebar">
    <a href="dashboard.php">หน้าหลัก</a>
    <a href="users.php">จัดการผู้ใช้</a>
    <a href="repairs.php">รายการแจ้งซ่อม</a>
    <a href="reports.php">ดูรายงาน</a>
    <a href="settings.php" class="active">ตั้งค่าระบบ</a>
    <a href="../chat/index.php">แชท</a>
    <a href="../profile.php">โปรไฟล์</a>
    <a href="../logout.php">ออกจากระบบ</a>
</aside>

<main class="main">

    <h1>ตั้งค่าระบบ</h1>
    <p class="subtitle">จัดการข้อมูลบัญชีผู้ดูแลระบบ</p>

    <?php if ($message !== ""): ?>
        <div class="message <?= h($message_type) ?>">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <section class="panel">

        <h3>ข้อมูลบัญชีผู้ดูแลระบบ</h3>

        <div class="info">
            คุณสามารถแก้ไขชื่อ เบอร์โทรศัพท์ และเปลี่ยนรหัสผ่านได้
            เพื่อความปลอดภัย ระบบจะให้ยืนยันรหัสผ่านปัจจุบันก่อนบันทึก
        </div>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                value="<?= h($_SESSION["settings_csrf"]) ?>">

            <div class="form-group">
                <label>ชื่อ-นามสกุล</label>
                <input type="text" name="full_name"
                    value="<?= h($profile["full_name"]) ?>"
                    maxlength="150" required>
            </div>

            <div class="form-group">
                <label>เบอร์โทรศัพท์</label>
                <input type="tel" name="phone"
                    value="<?= h($profile["phone"]) ?>"
                    maxlength="15" required>
            </div>

            <hr>

            <h3>เปลี่ยนรหัสผ่าน</h3>

            <div class="form-group">
                <label>รหัสผ่านปัจจุบัน</label>
                <div class="password-wrap">
                    <input type="password" name="current_password"
                        id="current_password" required>
                    <button type="button" class="show-btn"
                        onclick="togglePassword('current_password', this)">แสดง</button>
                </div>
            </div>

            <div class="form-group">
                <label>รหัสผ่านใหม่ (เว้นว่างหากไม่ต้องการเปลี่ยน)</label>
                <div class="password-wrap">
                    <input type="password" name="new_password"
                        id="new_password">
                    <button type="button" class="show-btn"
                        onclick="togglePassword('new_password', this)">แสดง</button>
                </div>
                <p class="help">ต้องมีอย่างน้อย 8 ตัวอักษร</p>
            </div>

            <div class="form-group">
                <label>ยืนยันรหัสผ่านใหม่</label>
                <div class="password-wrap">
                    <input type="password" name="confirm_password"
                        id="confirm_password">
                    <button type="button" class="show-btn"
                        onclick="togglePassword('confirm_password', this)">แสดง</button>
                </div>
            </div>

            <button type="submit">บันทึกการตั้งค่า</button>

        </form>

    </section>

</main>
</div>

<script>
function togglePassword(id, button) {
    const input = document.getElementById(id);

    if (input.type === "password") {
        input.type = "text";
        button.textContent = "ซ่อน";
    } else {
        input.type = "password";
        button.textContent = "แสดง";
    }
}
</script>

</body>
</html>
