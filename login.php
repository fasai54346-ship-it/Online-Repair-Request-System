<?php
session_start();
require_once 'db.php';

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $phone = trim($_POST["phone"]);
    $password = $_POST["password"];

    $sql = "SELECT * FROM users WHERE phone = ?";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$phone]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user["password"])) {

        // ป้องกัน Session Fixation
        session_regenerate_id(true);

        $_SESSION["user_id"] = $user["id"];
        $_SESSION["full_name"] = $user["full_name"];
        $_SESSION["role"] = $user["role"];

        if ($user["role"] == "admin") {
            header("Location: admin/dashboard.php");
            exit;
        } elseif ($user["role"] == "technician") {
            header("Location: technician/dashboard.php");
            exit;
        } else {
            header("Location: user/dashboard.php");
            exit;
        }

    } else {
        $message = "เบอร์โทรศัพท์หรือรหัสผ่านไม่ถูกต้อง";
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>เข้าสู่ระบบ | ระบบแจ้งซ่อมออนไลน์</title>

<style>
* {
    box-sizing: border-box;
}

body {
    font-family: Tahoma, sans-serif;
    background: linear-gradient(135deg, #EAF5ED, #D5EBDD);
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 100vh;
    margin: 0;
    padding: 20px;
}

.container {
    background: #FFFFFF;
    width: 100%;
    max-width: 440px;
    padding: 35px;
    border-radius: 18px;
    border-top: 7px solid #176B3A;
    box-shadow: 0 8px 30px rgba(0,0,0,0.10);
}

.logo {
    text-align: center;
    margin-bottom: 15px;
}

.logo img {
    width: 115px;
    height: 115px;
    object-fit: contain;
}

h2 {
    text-align: center;
    color: #176B3A;
    margin: 5px 0 10px;
}

.subtitle {
    text-align: center;
    color: #777;
    margin-bottom: 25px;
    font-size: 14px;
    line-height: 1.8;
}

label {
    display: block;
    margin-top: 17px;
    margin-bottom: 7px;
    color: #245B38;
    font-weight: bold;
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid #C8DCCB;
    border-radius: 8px;
    font-size: 15px;
}

input:focus {
    outline: none;
    border-color: #218B4B;
    box-shadow: 0 0 5px rgba(33,139,75,0.2);
}

.password-box {
    position: relative;
}

.password-box input {
    padding-right: 65px;
}

.toggle-password {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    width: auto;
    margin: 0;
    padding: 5px;
    border: none;
    background: transparent;
    color: #176B3A;
    font-size: 13px;
    cursor: pointer;
}

.toggle-password:hover {
    background: transparent;
    color: #218B4B;
}

.login-btn {
    width: 100%;
    margin-top: 27px;
    padding: 14px;
    border: none;
    border-radius: 8px;
    background: #176B3A;
    color: white;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

.login-btn:hover {
    background: #218B4B;
}

.message {
    text-align: center;
    color: #D62828;
    margin-top: 18px;
}

.register {
    text-align: center;
    margin-top: 22px;
    color: #666;
}

a {
    color: #218B4B;
    font-weight: bold;
    text-decoration: none;
}

a:hover {
    text-decoration: underline;
}

.footer {
    text-align: center;
    font-size: 12px;
    color: #999;
    margin-top: 25px;
}
</style>
</head>

<body>

<div class="container">

    <div class="logo">
        <img src="assets/logo.jpeg" alt="ตราวิทยาลัย">
    </div>

    <h2>เข้าสู่ระบบ</h2>

    <div class="subtitle">
        ระบบแจ้งซ่อมออนไลน์<br>
        วิทยาลัยเทคนิคนางรอง
    </div>

    <form method="POST">

        <label>เบอร์โทรศัพท์</label>
        <input
            type="tel"
            name="phone"
            placeholder="กรอกเบอร์โทรศัพท์"
            required
        >

        <label>รหัสผ่าน</label>

        <div class="password-box">
            <input
                type="password"
                id="password"
                name="password"
                placeholder="กรอกรหัสผ่าน"
                required
            >

            <button
                type="button"
                class="toggle-password"
                onclick="togglePassword()"
                id="toggleText"
            >แสดง</button>
        </div>

        <button type="submit" class="login-btn">
            เข้าสู่ระบบ
        </button>

    </form>

    <?php if ($message != ""): ?>
        <div class="message">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="register">
        ยังไม่มีบัญชี?
        <a href="register.php">สมัครสมาชิก</a>
    </div>

    <div class="footer">
        © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
    </div>

</div>

<script>
function togglePassword() {
    const password = document.getElementById("password");
    const toggleText = document.getElementById("toggleText");

    if (password.type === "password") {
        password.type = "text";
        toggleText.textContent = "ซ่อน";
    } else {
        password.type = "password";
        toggleText.textContent = "แสดง";
    }
}
</script>

</body>
</html>