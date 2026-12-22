
<?php
require_once 'db.php';

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($full_name == "" || $phone == "" || $password == "" || $confirm_password == "") {
        $message = "กรุณากรอกข้อมูลให้ครบถ้วน";
        $message_type = "error";

    } elseif (strlen($password) < 6) {
        $message = "รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร";
        $message_type = "error";

    } elseif ($password !== $confirm_password) {
        $message = "รหัสผ่านทั้งสองช่องไม่ตรงกัน";
        $message_type = "error";

    } else {

        try {
            $check = $conn->prepare(
                "SELECT id FROM users WHERE phone = ? OR (email = ? AND ? <> '')"
            );
            $check->execute([$phone, $email, $email]);

            if ($check->rowCount() > 0) {
                $message = "เบอร์โทรศัพท์หรืออีเมลนี้ถูกใช้งานแล้ว";
                $message_type = "error";

            } else {

                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $sql = "INSERT INTO users
                (full_name, phone, email, password, role)
                VALUES (?, ?, ?, ?, 'user')";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $full_name,
                    $phone,
                    $email ?: null,
                    $hashed_password
                ]);

                $message = "สมัครสมาชิกสำเร็จ! สามารถเข้าสู่ระบบได้";
                $message_type = "success";
            }

        } catch (PDOException $e) {
            $message = "เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง";
            $message_type = "error";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>สมัครสมาชิก | ระบบแจ้งซ่อมออนไลน์</title>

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
    max-width: 450px;
    padding: 35px;
    border-radius: 18px;
    border-top: 7px solid #176B3A;
    box-shadow: 0 8px 30px rgba(0,0,0,0.10);
}

.logo {
    text-align: center;
    margin-bottom: 12px;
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
    margin-bottom: 22px;
    font-size: 14px;
    line-height: 1.8;
}

label {
    display: block;
    margin-top: 16px;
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

.register-btn {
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

.register-btn:hover {
    background: #218B4B;
}

.message {
    text-align: center;
    margin-top: 18px;
    font-weight: bold;
    line-height: 1.6;
}

.message.success {
    color: #176B3A;
}

.message.error {
    color: #D62828;
}

.login {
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

    <h2>สมัครสมาชิก</h2>

    <div class="subtitle">
        ระบบแจ้งซ่อมออนไลน์<br>
        วิทยาลัยเทคนิคนางรอง
    </div>

    <form method="POST">

        <label>ชื่อ-นามสกุล</label>
        <input
            type="text"
            name="full_name"
            placeholder="กรอกชื่อ-นามสกุล"
            required
        >

        <label>เบอร์โทรศัพท์</label>
        <input
            type="tel"
            name="phone"
            placeholder="กรอกเบอร์โทรศัพท์"
            required
        >

        <label>อีเมล (ถ้ามี)</label>
        <input
            type="email"
            name="email"
            placeholder="กรอกอีเมล"
        >

        <label>รหัสผ่าน</label>
        <div class="password-box">
            <input
                type="password"
                id="password"
                name="password"
                placeholder="กำหนดรหัสผ่านอย่างน้อย 6 ตัว"
                minlength="6"
                required
            >
            <button
                type="button"
                class="toggle-password"
                onclick="togglePassword('password', 'toggle1')"
                id="toggle1"
            >แสดง</button>
        </div>

        <label>ยืนยันรหัสผ่าน</label>
        <div class="password-box">
            <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                placeholder="กรอกรหัสผ่านอีกครั้ง"
                minlength="6"
                required
            >
            <button
                type="button"
                class="toggle-password"
                onclick="togglePassword('confirm_password', 'toggle2')"
                id="toggle2"
            >แสดง</button>
        </div>

        <button type="submit" class="register-btn">
            สมัครสมาชิก
        </button>

    </form>

    <?php if ($message != ""): ?>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="login">
        มีบัญชีแล้ว?
        <a href="login.php">เข้าสู่ระบบ</a>
    </div>

    <div class="footer">
        © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
    </div>

</div>

<script>
function togglePassword(inputId, buttonId) {
    const password = document.getElementById(inputId);
    const button = document.getElementById(buttonId);

    if (password.type === "password") {
        password.type = "text";
        button.textContent = "ซ่อน";
    } else {
        password.type = "password";
        button.textContent = "แสดง";
    }
}
</script>

</body>
</html>
