
<?php
session_start();
require_once "../db.php";

// ตรวจสอบสิทธิ์แอดมิน
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {
    header("Location: ../login.php");
    exit;
}

// ป้องกัน CSRF
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// ค้นหาผู้ใช้งาน
$keyword = trim($_GET["q"] ?? "");
$users = [];

if ($keyword !== "") {
    $search = $conn->prepare("
        SELECT id, full_name, phone, role
        FROM users
        WHERE full_name ILIKE ?
           OR phone ILIKE ?
        ORDER BY full_name ASC
        LIMIT 50
    ");

    $search->execute([
        "%" . $keyword . "%",
        "%" . $keyword . "%"
    ]);

    $users = $search->fetchAll(PDO::FETCH_ASSOC);
}

// บันทึกรหัสผ่านใหม่
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $message = "คำขอไม่ถูกต้อง กรุณาลองใหม่";
        $message_type = "error";

    } else {

        $target_id = (int)($_POST["user_id"] ?? 0);
        $new_password = $_POST["new_password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        if ($target_id <= 0) {
            $message = "ไม่พบผู้ใช้งานที่ต้องการแก้ไข";
            $message_type = "error";

        } elseif (strlen($new_password) < 8) {
            $message = "รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร";
            $message_type = "error";

        } elseif ($new_password !== $confirm_password) {
            $message = "รหัสผ่านใหม่ไม่ตรงกัน";
            $message_type = "error";

        } else {

            $check = $conn->prepare("
                SELECT id, full_name, phone
                FROM users
                WHERE id = ?
            ");
            $check->execute([$target_id]);
            $target = $check->fetch(PDO::FETCH_ASSOC);

            if (!$target) {
                $message = "ไม่พบบัญชีผู้ใช้งานนี้";
                $message_type = "error";

            } else {

                try {
                    $hashed_password = password_hash(
                        $new_password,
                        PASSWORD_DEFAULT
                    );

                    $update = $conn->prepare("
                        UPDATE users
                        SET password = ?
                        WHERE id = ?
                    ");

                    $update->execute([
                        $hashed_password,
                        $target_id
                    ]);

                    $message = "ตั้งรหัสผ่านใหม่ให้ " .
                        $target["full_name"] .
                        " เรียบร้อยแล้ว";

                    $message_type = "success";

                } catch (PDOException $e) {
                    $message = "ไม่สามารถเปลี่ยนรหัสผ่านได้ กรุณาลองใหม่";
                    $message_type = "error";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>ตั้งรหัสผ่านใหม่ | ระบบแจ้งซ่อมออนไลน์</title>

<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --green: #198754;
    --green-dark: #146c43;
    --green-light: #d1f5df;
    --green-pale: #eaf8ef;
    --background: #f4f8f5;
    --white: #ffffff;
    --text: #263b30;
    --muted: #74847a;
    --border: #dce9df;
    --shadow: 0 4px 15px rgba(25, 135, 84, 0.08);
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Sarabun, Tahoma, sans-serif;
    background: var(--background);
    color: var(--text);
}

/* HEADER */
.header {
    background: linear-gradient(120deg, #198754, #239b63);
    color: white;
    padding: 18px 30px;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: var(--shadow);
}

.header-logo {
    width: 75px;
    height: 75px;
    object-fit: contain;
    background: white;
    border-radius: 50%;
    padding: 5px;
    flex-shrink: 0;
}

.header-text h2 {
    margin: 0;
    font-size: 22px;
}

.header-text p {
    margin: 5px 0 0;
    font-size: 14px;
    color: #e5f7eb;
}

/* CONTAINER */
.container {
    max-width: 850px;
    margin: 30px auto;
    padding: 0 20px;
}

/* CARD */
.card {
    background: white;
    padding: 28px;
    border-radius: 18px;
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    margin-bottom: 20px;
}

h2, h3 {
    color: var(--green-dark);
    margin-top: 0;
}

.subtitle {
    color: var(--muted);
    line-height: 1.7;
}

/* FORM */
label {
    display: block;
    margin: 16px 0 7px;
    font-weight: 700;
    color: var(--text);
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 10px;
    font-family: inherit;
    font-size: 15px;
    color: var(--text);
    background: white;
}

input:focus {
    outline: none;
    border-color: var(--green);
    box-shadow: 0 0 0 3px var(--green-light);
}

/* BUTTONS */
button, .back {
    display: inline-block;
    border: none;
    border-radius: 10px;
    padding: 12px 18px;
    font-family: inherit;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    transition: .2s;
}

.search-btn, .save-btn {
    background: var(--green);
    color: white;
    margin-top: 15px;
}

.search-btn:hover, .save-btn:hover {
    background: var(--green-dark);
}

.back {
    background: var(--green-light);
    color: var(--green-dark);
    margin-top: 15px;
}

.back:hover {
    background: #bceccb;
}

/* MESSAGE */
.message {
    padding: 13px;
    border-radius: 10px;
    margin-bottom: 18px;
    line-height: 1.6;
}

.success {
    background: #e1f5e8;
    color: #146c43;
    border: 1px solid #bceccb;
}

.error {
    background: #ffe8e8;
    color: #a21e1e;
    border: 1px solid #f5c6c6;
}

/* USER ITEM */
.user-item {
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 18px;
    margin-top: 12px;
    background: #fcfffd;
}

.user-item p {
    margin: 6px 0;
    line-height: 1.7;
}

.user-item strong {
    color: var(--green-dark);
}

/* PASSWORD */
.password-box {
    position: relative;
}

.password-box input {
    padding-right: 75px;
}

.toggle {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    background: transparent;
    color: var(--green);
    padding: 5px;
}

.toggle:hover {
    color: var(--green-dark);
}

/* FOOTER */
.footer {
    text-align: center;
    padding: 25px;
    color: var(--muted);
    font-size: 13px;
}

/* MOBILE */
@media(max-width: 600px) {

    .header {
        padding: 14px;
        gap: 12px;
    }

    .header-logo {
        width: 55px;
        height: 55px;
    }

    .header-text h2 {
        font-size: 17px;
    }

    .header-text p {
        font-size: 12px;
    }

    .container {
        margin: 20px auto;
        padding: 0 10px;
    }

    .card {
        padding: 20px 16px;
        border-radius: 14px;
    }

    .card h2 {
        font-size: 19px;
    }

    .user-item {
        padding: 14px;
    }

    button, .back {
        font-size: 13px;
    }

    .footer {
        padding: 18px 10px;
    }
}
</style>
</head>

<body>

<!-- HEADER พร้อมโลโก้วิทยาลัย -->
<header class="header">

    <img
        src="../assets/logo.jpeg"
        alt="โลโก้วิทยาลัยเทคนิคนางรอง"
        class="header-logo"
    >

    <div class="header-text">
        <h2>ระบบแจ้งซ่อมออนไลน์</h2>
        <p>วิทยาลัยเทคนิคนางรอง | ผู้ดูแลระบบ</p>
    </div>

</header>

<div class="container">

    <div class="card">

        <h2>🔐 ตั้งรหัสผ่านใหม่ให้ผู้ใช้งาน</h2>

        <p class="subtitle">
            ค้นหาบัญชีด้วยชื่อหรือเบอร์โทรศัพท์
            แล้วกำหนดรหัสผ่านใหม่ให้ผู้ใช้งาน
        </p>

        <?php if ($message !== ""): ?>
            <div class="message <?= h($message_type) ?>">
                <?= h($message) ?>
            </div>
        <?php endif; ?>

        <form method="GET">

            <label>ค้นหาผู้ใช้งาน</label>

            <input
                type="text"
                name="q"
                value="<?= h($keyword) ?>"
                placeholder="กรอกชื่อหรือเบอร์โทรศัพท์"
                required
            >

            <button type="submit" class="search-btn">
                🔍 ค้นหาบัญชี
            </button>

        </form>

    </div>

    <?php if ($keyword !== ""): ?>

        <div class="card">

            <h3>📋 ผลการค้นหา</h3>

            <?php if (count($users) > 0): ?>

                <?php foreach ($users as $item): ?>

                    <div class="user-item">

                        <p>
                            <strong>ชื่อ:</strong>
                            <?= h($item["full_name"]) ?>
                        </p>

                        <p>
                            <strong>เบอร์โทรศัพท์:</strong>
                            <?= h($item["phone"]) ?>
                        </p>

                        <p>
                            <strong>ประเภทบัญชี:</strong>
                            <?= h($item["role"]) ?>
                        </p>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= h($_SESSION["csrf_token"]) ?>"
                            >

                            <input
                                type="hidden"
                                name="user_id"
                                value="<?= (int)$item["id"] ?>"
                            >

                            <label>รหัสผ่านใหม่</label>

                            <div class="password-box">
                                <input
                                    type="password"
                                    name="new_password"
                                    id="new<?= (int)$item["id"] ?>"
                                    minlength="8"
                                    autocomplete="new-password"
                                    required
                                >

                                <button
                                    type="button"
                                    class="toggle"
                                    onclick="togglePassword('new<?= (int)$item["id"] ?>', this)"
                                >แสดง</button>
                            </div>

                            <label>ยืนยันรหัสผ่านใหม่</label>

                            <div class="password-box">
                                <input
                                    type="password"
                                    name="confirm_password"
                                    id="confirm<?= (int)$item["id"] ?>"
                                    minlength="8"
                                    autocomplete="new-password"
                                    required
                                >

                                <button
                                    type="button"
                                    class="toggle"
                                    onclick="togglePassword('confirm<?= (int)$item["id"] ?>', this)"
                                >แสดง</button>
                            </div>

                            <button type="submit" class="save-btn">
                                💾 บันทึกรหัสผ่านใหม่
                            </button>

                        </form>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <p>ไม่พบบัญชีผู้ใช้งานที่ค้นหา</p>

            <?php endif; ?>

        </div>

    <?php endif; ?>

    <a href="dashboard.php" class="back">
        ← กลับหน้าหลักแอดมิน
    </a>

</div>

<div class="footer">
    © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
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
