
<?php
session_start();
require_once "db.php";

// ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$user_id = (int)$_SESSION["user_id"];
$message = "";
$message_type = "";

$uploaded_new_image = null;

// กำหนดหน้าหลักตามประเภทบัญชี
$role = $_SESSION["role"] ?? "user";

if ($role === "admin") {
    $dashboard_url = "admin/dashboard.php";
} elseif ($role === "technician") {
    $dashboard_url = "technician/dashboard.php";
} else {
    $dashboard_url = "user/dashboard.php";
}

// ดึงข้อมูลผู้ใช้งาน
$stmt = $conn->prepare("
    SELECT id, full_name, phone, email, password, profile_image
    FROM users
    WHERE id = ?
");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    die("ไม่พบข้อมูลผู้ใช้งาน");
}

// เมื่อกดบันทึก
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $email = trim($_POST["email"] ?? "");

    $old_password = $_POST["old_password"] ?? "";
    $new_password = $_POST["new_password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    $profile_image = $user["profile_image"];

    // ตรวจสอบข้อมูลส่วนตัว
    if ($full_name === "" || $phone === "") {

        $message = "กรุณากรอกชื่อและเบอร์โทรศัพท์";
        $message_type = "error";

    } elseif (!preg_match('/^[0-9]{9,10}$/', $phone)) {

        $message = "กรุณากรอกเบอร์โทรศัพท์ให้ถูกต้อง";
        $message_type = "error";

    } else {

        // ตรวจสอบเบอร์โทรศัพท์ซ้ำ
        $check = $conn->prepare("
            SELECT id
            FROM users
            WHERE phone = ? AND id != ?
        ");
        $check->execute([$phone, $user_id]);

        if ($check->fetch()) {

            $message = "เบอร์โทรศัพท์นี้มีผู้ใช้งานแล้ว";
            $message_type = "error";

        } elseif (
            $new_password !== "" &&
            !password_verify($old_password, $user["password"])
        ) {

            $message = "รหัสผ่านเดิมไม่ถูกต้อง";
            $message_type = "error";

        } elseif (
            $new_password !== "" &&
            strlen($new_password) < 6
        ) {

            $message = "รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร";
            $message_type = "error";

        } elseif (
            $new_password !== "" &&
            $new_password !== $confirm_password
        ) {

            $message = "รหัสผ่านใหม่ไม่ตรงกัน";
            $message_type = "error";

        } else {

            // ตรวจสอบรูปภาพ
            if (
                isset($_FILES["profile_image"]) &&
                $_FILES["profile_image"]["error"] !== UPLOAD_ERR_NO_FILE
            ) {

                $file = $_FILES["profile_image"];

                if ($file["error"] !== UPLOAD_ERR_OK) {

                    $message = "อัปโหลดรูปไม่สำเร็จ";
                    $message_type = "error";

                } elseif ($file["size"] > 3 * 1024 * 1024) {

                    $message = "รูปภาพต้องมีขนาดไม่เกิน 3 MB";
                    $message_type = "error";

                } else {

                    $image_info = getimagesize($file["tmp_name"]);

                    $allowed_types = [
                        IMAGETYPE_JPEG => "jpg",
                        IMAGETYPE_PNG => "png",
                        IMAGETYPE_WEBP => "webp"
                    ];

                    if (
                        !$image_info ||
                        !isset($allowed_types[$image_info[2]])
                    ) {

                        $message = "รองรับเฉพาะ JPG, PNG และ WEBP";
                        $message_type = "error";

                    } else {

                        $extension = $allowed_types[$image_info[2]];

                        $new_file_name = "profile_" . $user_id . "_" .
                            bin2hex(random_bytes(8)) . "." . $extension;

                        try {

                            $uploaded_new_image = storage_save(
                                $file["tmp_name"],
                                "profiles",
                                $new_file_name,
                                $image_info["mime"]
                            );

                            $profile_image = $uploaded_new_image;

                        } catch (Exception $e) {

                            $message = $e->getMessage();
                            $message_type = "error";
                        }
                    }
                }
            }

            // บันทึกข้อมูลเมื่อไม่มีข้อผิดพลาด
            if ($message === "") {

                try {

                    if ($new_password !== "") {

                        $hashed_password = password_hash(
                            $new_password,
                            PASSWORD_DEFAULT
                        );

                        $update = $conn->prepare("
                            UPDATE users
                            SET full_name = ?,
                                phone = ?,
                                email = ?,
                                password = ?,
                                profile_image = ?
                            WHERE id = ?
                        ");

                        $update->execute([
                            $full_name,
                            $phone,
                            $email !== "" ? $email : null,
                            $hashed_password,
                            $profile_image,
                            $user_id
                        ]);

                    } else {

                        // ไม่เปลี่ยนรหัสผ่าน
                        // บันทึกเฉพาะข้อมูลส่วนตัว
                        $update = $conn->prepare("
                            UPDATE users
                            SET full_name = ?,
                                phone = ?,
                                email = ?,
                                profile_image = ?
                            WHERE id = ?
                        ");

                        $update->execute([
                            $full_name,
                            $phone,
                            $email !== "" ? $email : null,
                            $profile_image,
                            $user_id
                        ]);
                    }

                    // ลบรูปโปรไฟล์เดิมเมื่อเปลี่ยนรูปใหม่สำเร็จ
                    if ($uploaded_new_image !== null && !empty($user["profile_image"])) {
                        storage_delete($user["profile_image"]);
                    }

                    // อัปเดตชื่อใน Session
                    $_SESSION["full_name"] = $full_name;

                    // กลับหน้า Dashboard
                    header("Location: " . $dashboard_url);
                    exit;

                } catch (PDOException $e) {

                    if ($uploaded_new_image !== null) {
                        storage_delete($uploaded_new_image);
                    }

                    $message = "เกิดข้อผิดพลาดในการบันทึกข้อมูล กรุณาลองใหม่";
                    $message_type = "error";
                }
            }
        }
    }

    // โหลดข้อมูลล่าสุด
    $stmt = $conn->prepare("
        SELECT id, full_name, phone, email, password, profile_image
        FROM users
        WHERE id = ?
    ");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
}

$display_image = $user["profile_image"] ?? "";

?>

<!DOCTYPE html>
<html lang="th">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>แก้ไขข้อมูลส่วนตัว | ระบบแจ้งซ่อมออนไลน์</title>

<style>
* {
    box-sizing: border-box;
}

:root {
    --green: #527D68;
    --green-dark: #315B47;
    --green-light: #E5F0E8;
    --background: #F3F8F4;
    --text: #34483B;
    --border: #DCE8DE;
}

body {
    margin: 0;
    font-family: Tahoma, sans-serif;
    background: var(--background);
    color: var(--text);
    padding: 20px;
}

.container {
    max-width: 820px;
    margin: 25px auto;
    padding: 35px;
    background: white;
    border-radius: 24px;
    box-shadow: 0 12px 35px rgba(66, 105, 79, 0.09);
}

h2 {
    text-align: center;
    color: var(--green-dark);
    margin-top: 0;
    margin-bottom: 25px;
    font-size: 25px;
}

h3 {
    color: var(--green-dark);
    margin-top: 25px;
}

.profile-area {
    text-align: center;
    margin: 25px 0;
}

.avatar {
    width: 130px;
    height: 130px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid var(--green-light);
    background: #EDF5EF;
}

.avatar-placeholder {
    width: 130px;
    height: 130px;
    border-radius: 50%;
    background: var(--green-light);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 55px;
    color: var(--green);
    border: 4px solid #D8EFDF;
}

label {
    display: block;
    margin: 18px 0 8px;
    font-weight: bold;
    color: var(--text);
}

input {
    width: 100%;
    padding: 14px;
    border: 1px solid var(--border);
    border-radius: 12px;
    font-size: 15px;
    outline: none;
    background: #FAFCFA;
    color: var(--text);
}

input:focus {
    border-color: #8DB69B;
    box-shadow: 0 0 0 4px rgba(141, 182, 155, 0.13);
    background: white;
}

input[type=file] {
    background: #F8FBF8;
}

.password-wrapper {
    position: relative;
    width: 100%;
}

.password-wrapper input {
    padding-right: 75px;
}

.show-password {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: var(--green);
    font-size: 13px;
    font-weight: bold;
    cursor: pointer;
    padding: 5px;
}

.show-password:hover {
    color: var(--green-dark);
}

.button-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 22px;
}

.save-btn,
.back {
    display: inline-block;
    padding: 14px 22px;
    border: none;
    border-radius: 11px;
    background: var(--green);
    color: white;
    font-size: 15px;
    text-decoration: none;
    cursor: pointer;
    font-weight: bold;
    transition: 0.2s;
}

.save-btn:hover {
    background: var(--green-dark);
    transform: translateY(-2px);
}

.back {
    background: #78877D;
}

.back:hover {
    background: #5E6E63;
}

.message {
    padding: 13px;
    border-radius: 10px;
    margin: 15px 0;
    text-align: center;
}

.error {
    background: #FFE8E8;
    color: #A21E1E;
}

.note {
    color: #89968D;
    font-size: 13px;
    line-height: 1.7;
}

hr {
    margin-top: 28px;
    border: 0;
    border-top: 1px solid #E0EAE2;
}

@media(max-width: 600px) {
    body {
        padding: 10px;
    }

    .container {
        margin: 10px auto;
        padding: 23px 18px;
        border-radius: 18px;
    }

    h2 {
        font-size: 21px;
    }

    .save-btn,
    .back {
        padding: 13px 16px;
        font-size: 14px;
    }
}
</style>
</head>

<body>

<div class="container">

    <h2>👤 แก้ไขข้อมูลส่วนตัว</h2>

    <?php if ($message !== ""): ?>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <!-- รูปโปรไฟล์ -->
        <div class="profile-area">

            <?php if (!empty($display_image)): ?>

                <img
                    src="<?= htmlspecialchars(asset_url($display_image)) ?>"
                    class="avatar"
                    alt="รูปโปรไฟล์"
                >

            <?php else: ?>

                <div class="avatar-placeholder">👤</div>

            <?php endif; ?>

            <label>เปลี่ยนรูปโปรไฟล์</label>

            <input
                type="file"
                name="profile_image"
                accept=".jpg,.jpeg,.png,.webp"
            >

            <p class="note">
                รองรับ JPG, PNG, WEBP ขนาดไม่เกิน 3 MB
            </p>

        </div>

        <!-- ข้อมูลส่วนตัว -->
        <label>ชื่อ-นามสกุล</label>

        <input
            type="text"
            name="full_name"
            value="<?= htmlspecialchars($user["full_name"] ?? "") ?>"
            required
        >

        <label>เบอร์โทรศัพท์</label>

        <input
            type="text"
            name="phone"
            value="<?= htmlspecialchars($user["phone"] ?? "") ?>"
            pattern="[0-9]{9,10}"
            required
        >

        <label>อีเมล</label>

        <input
            type="email"
            name="email"
            value="<?= htmlspecialchars($user["email"] ?? "") ?>"
        >

        <hr>

        <h3>🔐 เปลี่ยนรหัสผ่าน</h3>

        <p class="note">
            หากไม่ต้องการเปลี่ยนรหัสผ่าน ให้เว้นว่างทั้ง 3 ช่อง
        </p>

        <!-- รหัสผ่านเดิม -->
        <label>รหัสผ่านเดิม</label>

        <div class="password-wrapper">

            <input
                type="password"
                name="old_password"
                id="old_password"
                autocomplete="off"
            >

            <button
                type="button"
                class="show-password"
                onclick="togglePassword('old_password', this)"
            >แสดง</button>

        </div>

        <!-- รหัสผ่านใหม่ -->
        <label>รหัสผ่านใหม่</label>

        <div class="password-wrapper">

            <input
                type="password"
                name="new_password"
                id="new_password"
                autocomplete="new-password"
            >

            <button
                type="button"
                class="show-password"
                onclick="togglePassword('new_password', this)"
            >แสดง</button>

        </div>

        <!-- ยืนยันรหัสผ่านใหม่ -->
        <label>ยืนยันรหัสผ่านใหม่</label>

        <div class="password-wrapper">

            <input
                type="password"
                name="confirm_password"
                id="confirm_password"
                autocomplete="new-password"
            >

            <button
                type="button"
                class="show-password"
                onclick="togglePassword('confirm_password', this)"
            >แสดง</button>

        </div>

        <!-- ปุ่ม -->
        <div class="button-row">

            <button type="submit" class="save-btn">
                บันทึกข้อมูล
            </button>

            <a href="<?= htmlspecialchars($dashboard_url) ?>" class="back">
                ย้อนกลับ
            </a>

        </div>

    </form>

</div>

<script>
function togglePassword(inputId, button) {

    const input = document.getElementById(inputId);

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
