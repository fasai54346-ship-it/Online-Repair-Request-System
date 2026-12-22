
<?php
session_start();
require_once '../db.php';

// ตรวจสอบสิทธิ์ผู้ใช้งาน
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] != "user") {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION["user_id"];
$message = "";
$repair_code = "";

// ดึงข้อมูลสมาชิก
$stmt = $conn->prepare("SELECT full_name, phone FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    die("ไม่พบข้อมูลสมาชิก");
}

// เพิ่มประเภทอุปกรณ์เริ่มต้น หากยังไม่มีข้อมูล
$count = $conn->query("SELECT COUNT(*) FROM equipment_types")->fetchColumn();

if ($count == 0) {
    $default_types = [
        "คอมพิวเตอร์",
        "โน้ตบุ๊ก",
        "เครื่องพิมพ์",
        "อุปกรณ์เครือข่าย",
        "โปรเจคเตอร์",
        "อุปกรณ์อื่น ๆ"
    ];

    $insert_type = $conn->prepare(
        "INSERT INTO equipment_types (type_name) VALUES (?)"
    );

    foreach ($default_types as $type) {
        $insert_type->execute([$type]);
    }
}

// ดึงประเภทอุปกรณ์
$types = $conn->query(
    "SELECT * FROM equipment_types ORDER BY id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

// เมื่อกดส่งแบบฟอร์ม
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $equipment_type_id = $_POST["equipment_type_id"] ?? "";
    $equipment_name = trim($_POST["equipment_name"] ?? "");
    $problem_detail = trim($_POST["problem_detail"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $preferred_date = $_POST["preferred_date"] ?? "";

    $image_path = null;

    if (
        $equipment_type_id == "" ||
        $equipment_name == "" ||
        $problem_detail == "" ||
        $location == "" ||
        $preferred_date == ""
    ) {
        $message = "กรุณากรอกข้อมูลให้ครบถ้วน";

    } elseif ($preferred_date < date("Y-m-d")) {
        $message = "กรุณาเลือกวันที่ตั้งแต่วันนี้เป็นต้นไป";

    } else {

        try {

            // ตรวจสอบประเภทอุปกรณ์
            $check_type = $conn->prepare(
                "SELECT id FROM equipment_types WHERE id = ?"
            );
            $check_type->execute([$equipment_type_id]);

            if (!$check_type->fetch()) {
                throw new Exception("กรุณาเลือกประเภทอุปกรณ์ให้ถูกต้อง");
            }

            // ตรวจสอบรูปภาพ (ถ้ามี)
            if (
                isset($_FILES["image_before"]) &&
                $_FILES["image_before"]["error"] != UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES["image_before"]["error"] != UPLOAD_ERR_OK) {
                    throw new Exception("เกิดข้อผิดพลาดในการอัปโหลดรูปภาพ");
                }

                if ($_FILES["image_before"]["size"] > 5 * 1024 * 1024) {
                    throw new Exception("รูปภาพต้องมีขนาดไม่เกิน 5 MB");
                }

                $image_info = getimagesize(
                    $_FILES["image_before"]["tmp_name"]
                );

                if ($image_info === false) {
                    throw new Exception("ไฟล์ที่แนบไม่ใช่รูปภาพ");
                }

                $allowed_types = [
                    IMAGETYPE_JPEG => "jpg",
                    IMAGETYPE_PNG => "png",
                    IMAGETYPE_GIF => "gif",
                    IMAGETYPE_WEBP => "webp"
                ];

                $image_type = $image_info[2];

                if (!isset($allowed_types[$image_type])) {
                    throw new Exception("รองรับเฉพาะ JPG, PNG, GIF และ WEBP");
                }

                $extension = $allowed_types[$image_type];

                $file_name = "repair_" . bin2hex(random_bytes(8)) . "." . $extension;

                // บันทึกที่ Supabase Storage (หรือโฟลเดอร์ uploads/ หากไม่ได้ตั้งค่า)
                $image_path = storage_save(
                    $_FILES["image_before"]["tmp_name"],
                    "repairs",
                    $file_name,
                    $image_info["mime"]
                );
            }

            // สร้างรหัสแจ้งซ่อมอัตโนมัติ
            $repair_code = "REP-" . date("Ymd") . "-" .
                           random_int(100000, 999999);

            $conn->beginTransaction();

            // บันทึกข้อมูลแจ้งซ่อม
            $sql = "INSERT INTO repairs
            (
                repair_code,
                user_id,
                equipment_type_id,
                equipment_name,
                problem_detail,
                image_before,
                location,
                preferred_date,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                $repair_code,
                $user_id,
                $equipment_type_id,
                $equipment_name,
                $problem_detail,
                $image_path,
                $location,
                $preferred_date
            ]);

            $repair_id = $conn->lastInsertId();

            // บันทึกประวัติสถานะ
            $history = $conn->prepare(
                "INSERT INTO repair_status_history
                (repair_id, status, note, changed_by)
                VALUES (?, 'pending', ?, ?)"
            );

            $history->execute([
                $repair_id,
                "รับคำขอแจ้งซ่อมเรียบร้อยแล้ว",
                $user_id
            ]);

            $conn->commit();

            $message = "ส่งคำขอแจ้งซ่อมสำเร็จ!";

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            // ลบรูปภาพหากบันทึกข้อมูลไม่สำเร็จ
            if ($image_path) {
                storage_delete($image_path);
            }

            if ($e instanceof PDOException) {
                $message = "ไม่สามารถบันทึกข้อมูลได้ กรุณาตรวจสอบข้อมูลอีกครั้ง";
            } else {
                $message = $e->getMessage();
            }

            $repair_code = "";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>แจ้งซ่อมอุปกรณ์ | ระบบแจ้งซ่อมออนไลน์</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Tahoma, sans-serif;
    background: #F3F8F4;
    color: #333;
}

/* ส่วนหัวพร้อมตราวิทยาลัย */
.header {
    background: linear-gradient(135deg, #FFFFFF, #EAF5ED);
    padding: 18px 30px;
    border-bottom: 1px solid #DCEBDD;
    box-shadow: 0 3px 12px rgba(0,0,0,0.04);
}

.header-content {
    max-width: 1100px;
    margin: auto;
    display: flex;
    align-items: center;
    gap: 15px;
}

.logo {
    width: 65px;
    height: 65px;
    object-fit: contain;
    background: white;
    border-radius: 50%;
    padding: 5px;
    border: 1px solid #DCEBDD;
}

.header-text h2 {
    margin: 0 0 6px;
    color: #176B3A;
    font-size: 21px;
}

.header-text p {
    margin: 0;
    color: #6B806F;
    font-size: 14px;
}

/* เนื้อหาหลัก */
.container {
    max-width: 800px;
    margin: 30px auto;
    padding: 0 20px;
}

.back {
    display: inline-block;
    margin-bottom: 20px;
    color: #176B3A;
    text-decoration: none;
    font-weight: bold;
}

.back:hover {
    color: #218B4B;
}

/* กล่องแบบฟอร์ม */
.form-box {
    background: white;
    padding: 30px;
    border-radius: 15px;
    border: 1px solid #E1EDE3;
    box-shadow: 0 5px 18px rgba(0,0,0,0.05);
}

.form-box h2 {
    color: #176B3A;
    margin-top: 0;
    margin-bottom: 10px;
}

.subtitle {
    color: #777;
    margin-bottom: 25px;
    line-height: 1.6;
}

label {
    display: block;
    margin-top: 18px;
    margin-bottom: 8px;
    color: #245B38;
    font-weight: bold;
}

input, select, textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #C8DCCB;
    border-radius: 8px;
    font-size: 15px;
    font-family: Tahoma, sans-serif;
    background: #FFFFFF;
}

textarea {
    resize: vertical;
    min-height: 110px;
}

input:focus, select:focus, textarea:focus {
    outline: none;
    border-color: #218B4B;
    box-shadow: 0 0 0 3px rgba(33,139,75,0.10);
}

.readonly {
    background: #F1F5F1;
    color: #666;
}

input[type="file"] {
    background: #F8FBF8;
    padding: 10px;
}

small {
    display: block;
    margin-top: 7px;
    color: #888;
}

/* ปุ่มส่งข้อมูล */
button {
    width: 100%;
    margin-top: 25px;
    padding: 15px;
    background: #218B4B;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    transition: 0.2s;
}

button:hover {
    background: #176B3A;
    transform: translateY(-1px);
}

/* ข้อความแจ้งเตือน */
.message {
    padding: 15px;
    background: #EAF5ED;
    color: #176B3A;
    border: 1px solid #DCEBDD;
    border-radius: 8px;
    margin-bottom: 20px;
    text-align: center;
    line-height: 1.7;
}

.success {
    border: 1px solid #218B4B;
}

.repair-code {
    font-size: 21px;
    font-weight: bold;
    margin-top: 10px;
    overflow-wrap: anywhere;
}

.message a {
    display: inline-block;
    margin-top: 10px;
    color: #176B3A;
    font-weight: bold;
    text-decoration: none;
}

.footer {
    text-align: center;
    padding: 25px;
    color: #819084;
    font-size: 13px;
}

/* รองรับโทรศัพท์ */
@media (max-width: 600px) {
    .header {
        padding: 15px;
    }

    .header-content {
        gap: 10px;
    }

    .logo {
        width: 53px;
        height: 53px;
    }

    .header-text h2 {
        font-size: 17px;
    }

    .header-text p {
        font-size: 12px;
    }

    .container {
        margin: 20px auto;
        padding: 0 12px;
    }

    .form-box {
        padding: 19px;
    }

    .form-box h2 {
        font-size: 19px;
    }

    input, select, textarea {
        font-size: 14px;
    }
}
</style>
</head>

<body>

<!-- ส่วนหัวพร้อมตราวิทยาลัย -->
<div class="header">
    <div class="header-content">

        <img
            src="../assets/logo.jpeg"
            alt="ตราวิทยาลัยเทคนิคนางรอง"
            class="logo"
        >

        <div class="header-text">
            <h2>ระบบแจ้งซ่อมออนไลน์</h2>
            <p>วิทยาลัยเทคนิคนางรอง</p>
        </div>

    </div>
</div>

<div class="container">

    <a href="dashboard.php" class="back">
        ← กลับหน้าหลัก
    </a>

    <div class="form-box">

        <h2>🔧 แจ้งซ่อมอุปกรณ์</h2>

        <div class="subtitle">
            กรุณากรอกข้อมูลให้ครบถ้วน เพื่อส่งคำขอแจ้งซ่อม
        </div>

        <?php if ($message != ""): ?>

            <div class="message <?= $repair_code ? 'success' : '' ?>">
                <?= htmlspecialchars($message) ?>

                <?php if ($repair_code != ""): ?>
                    <div class="repair-code">
                        รหัสแจ้งซ่อม: <?= htmlspecialchars($repair_code) ?>
                    </div>
                    <p>กรุณาเก็บรหัสนี้ไว้ใช้ติดตามสถานะการซ่อม</p>
                    <a href="dashboard.php">กลับหน้าหลัก</a>
                <?php endif; ?>
            </div>

        <?php endif; ?>

        <?php if ($repair_code == ""): ?>

        <form method="POST" enctype="multipart/form-data">

            <label>ชื่อผู้แจ้งซ่อม</label>
            <input type="text"
                   value="<?= htmlspecialchars($user['full_name']) ?>"
                   class="readonly" readonly>

            <label>เบอร์โทรศัพท์</label>
            <input type="text"
                   value="<?= htmlspecialchars($user['phone']) ?>"
                   class="readonly" readonly>

            <label>ประเภทอุปกรณ์</label>
            <select name="equipment_type_id" required>
                <option value="">-- เลือกประเภทอุปกรณ์ --</option>

                <?php foreach ($types as $type): ?>
                    <option value="<?= $type['id'] ?>"
                        <?= (($_POST['equipment_type_id'] ?? '') == $type['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($type['type_name']) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <label>ชื่ออุปกรณ์</label>
            <input type="text"
                   name="equipment_name"
                   value="<?= htmlspecialchars($_POST['equipment_name'] ?? '') ?>"
                   placeholder="เช่น คอมพิวเตอร์ห้อง 301"
                   required>

            <label>รายละเอียดอาการเสีย</label>
            <textarea name="problem_detail"
                      placeholder="อธิบายปัญหาที่พบ เช่น เปิดเครื่องไม่ติด หน้าจอไม่แสดงผล"
                      required><?= htmlspecialchars($_POST['problem_detail'] ?? '') ?></textarea>

            <label>รูปภาพอุปกรณ์ที่เสีย (ถ้ามี)</label>
            <input type="file"
                   name="image_before"
                   accept="image/jpeg,image/png,image/gif,image/webp">

            <small>รองรับ JPG, PNG, GIF, WEBP ขนาดไม่เกิน 5 MB</small>

            <label>สถานที่ที่ต้องการให้เข้าซ่อม</label>
            <input type="text"
                   name="location"
                   value="<?= htmlspecialchars($_POST['location'] ?? '') ?>"
                   placeholder="เช่น อาคาร 2 ห้อง 301"
                   required>

            <label>วันที่สะดวกให้เข้าซ่อม</label>
            <input type="date"
                   name="preferred_date"
                   min="<?= date('Y-m-d') ?>"
                   value="<?= htmlspecialchars($_POST['preferred_date'] ?? '') ?>"
                   required>

            <button type="submit">
                ส่งคำขอแจ้งซ่อม
            </button>

        </form>

        <?php endif; ?>

    </div>

</div>

<div class="footer">
    © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
</div>

</body>
</html>
