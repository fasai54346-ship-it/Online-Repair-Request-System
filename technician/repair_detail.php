<?php
session_start();
require_once "../db.php";

// ตรวจสอบสิทธิ์ช่าง
if (
    !isset($_SESSION['user_id']) ||
    $_SESSION['role'] !== 'technician'
) {
    header("Location: ../login.php");
    exit;
}

$technician_id = $_SESSION['user_id'];
$repair_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$message = "";

// ตรวจสอบว่างานนี้เป็นของช่างคนนี้
$sql = "
    SELECT r.id
    FROM repairs r
    JOIN assignments a ON a.repair_id = r.id
    WHERE r.id = ?
    AND a.technician_id = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);
$stmt->execute([$repair_id, $technician_id]);

if (!$stmt->fetch()) {
    die("ไม่พบงานซ่อม หรือคุณไม่มีสิทธิ์เข้าถึงงานนี้");
}

// จัดการคำสั่งจากปุ่ม
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        // เริ่มดำเนินการซ่อม
        if (isset($_POST['start_repair'])) {

            $conn->beginTransaction();

            $check = $conn->prepare("
                SELECT r.status
                FROM repairs r
                JOIN assignments a ON a.repair_id = r.id
                WHERE r.id = ? AND a.technician_id = ?
                FOR UPDATE
            ");

            $check->execute([$repair_id, $technician_id]);
            $current = $check->fetch(PDO::FETCH_ASSOC);

            if (!$current || $current['status'] !== 'assigned') {
                throw new Exception("ไม่สามารถเริ่มงานนี้ได้");
            }

            $update = $conn->prepare("
                UPDATE repairs
                SET status = 'in_progress'
                WHERE id = ?
            ");
            $update->execute([$repair_id]);

            $history = $conn->prepare("
                INSERT INTO repair_status_history
                (repair_id, status, note, changed_by)
                VALUES (?, 'in_progress', ?, ?)
            ");

            $history->execute([
                $repair_id,
                'ช่างเริ่มดำเนินการซ่อม',
                $technician_id
            ]);

            $conn->commit();

            header("Location: repair_detail.php?id=" . $repair_id);
            exit;
        }

        // บันทึกผลการซ่อม
        if (isset($_POST['complete_repair'])) {

            $repair_detail = trim($_POST['repair_detail'] ?? '');
            $spare_parts = trim($_POST['spare_parts'] ?? '');
            $expenses = $_POST['expenses'] ?? '';

            if ($repair_detail === '') {
                throw new Exception("กรุณากรอกรายละเอียดการซ่อม");
            }

            if ($expenses === '' || !is_numeric($expenses) || $expenses < 0) {
                throw new Exception("กรุณากรอกค่าใช้จ่ายให้ถูกต้อง");
            }

            $image_after = null;
            $pending_upload = null;

            // ตรวจสอบรูปภาพหลังซ่อม (ถ้ามี)
            if (
                isset($_FILES['image_after']) &&
                $_FILES['image_after']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES['image_after']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception("เกิดปัญหาในการอัปโหลดรูปภาพ");
                }

                if ($_FILES['image_after']['size'] > 5 * 1024 * 1024) {
                    throw new Exception("รูปภาพต้องมีขนาดไม่เกิน 5 MB");
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($_FILES['image_after']['tmp_name']);

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($allowed[$mime])) {
                    throw new Exception("รองรับเฉพาะไฟล์ JPG, PNG และ WEBP");
                }

                $pending_upload = [
                    'tmp'  => $_FILES['image_after']['tmp_name'],
                    'name' => "after_" . bin2hex(random_bytes(8)) . "." . $allowed[$mime],
                    'mime' => $mime,
                ];
            }

            $conn->beginTransaction();

            // ตรวจสอบสถานะและสิทธิ์อีกครั้ง
            $check = $conn->prepare("
                SELECT r.status
                FROM repairs r
                JOIN assignments a ON a.repair_id = r.id
                WHERE r.id = ? AND a.technician_id = ?
                FOR UPDATE
            ");

            $check->execute([$repair_id, $technician_id]);
            $current = $check->fetch(PDO::FETCH_ASSOC);

            if (!$current || $current['status'] !== 'in_progress') {
                throw new Exception("งานนี้ไม่ได้อยู่ในสถานะกำลังดำเนินการ");
            }

            // บันทึกไฟล์รูปภาพ (Supabase Storage หรือโฟลเดอร์ uploads/)
            if ($pending_upload !== null) {
                $image_after = storage_save(
                    $pending_upload['tmp'],
                    'results',
                    $pending_upload['name'],
                    $pending_upload['mime']
                );
            }

            // บันทึกผลการซ่อม
            $result = $conn->prepare("
                INSERT INTO repair_results
                (
                    repair_id,
                    repair_detail,
                    spare_parts,
                    expenses,
                    image_after,
                    completed_at
                )
                VALUES (?, ?, ?, ?, ?, public.th_now())
                ON CONFLICT (repair_id) DO UPDATE SET
                    repair_detail = EXCLUDED.repair_detail,
                    spare_parts   = EXCLUDED.spare_parts,
                    expenses      = EXCLUDED.expenses,
                    image_after   = COALESCE(EXCLUDED.image_after, repair_results.image_after),
                    completed_at  = EXCLUDED.completed_at
            ");

            $result->execute([
                $repair_id,
                $repair_detail,
                $spare_parts,
                $expenses,
                $image_after
            ]);

            // เปลี่ยนสถานะเป็นซ่อมเสร็จแล้ว
            $update = $conn->prepare("
                UPDATE repairs
                SET status = 'completed'
                WHERE id = ?
            ");

            $update->execute([$repair_id]);

            // บันทึกประวัติสถานะ
            $history = $conn->prepare("
                INSERT INTO repair_status_history
                (repair_id, status, note, changed_by)
                VALUES (?, 'completed', ?, ?)
            ");

            $history->execute([
                $repair_id,
                'ช่างบันทึกผลการซ่อมเรียบร้อยแล้ว',
                $technician_id
            ]);

            $conn->commit();

            header("Location: repair_detail.php?id=" . $repair_id);
            exit;
        }

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        if (!empty($image_after)) {
            storage_delete($image_after);
        }

        $message = $e->getMessage();
    }
}

// ดึงรายละเอียดงานซ่อม
$sql = "
    SELECT
        r.*,
        u.full_name AS customer_name,
        u.phone,
        e.type_name,
        a.appointment_date,
        a.appointment_time
    FROM assignments a
    JOIN repairs r ON a.repair_id = r.id
    JOIN users u ON r.user_id = u.id
    LEFT JOIN equipment_types e
        ON r.equipment_type_id = e.id
    WHERE r.id = ?
    AND a.technician_id = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);
$stmt->execute([$repair_id, $technician_id]);
$repair = $stmt->fetch(PDO::FETCH_ASSOC);

$status_names = [
    'pending' => 'รอดำเนินการ',
    'confirmed' => 'ยืนยันรับงาน',
    'assigned' => 'มอบหมายช่างแล้ว',
    'in_progress' => 'กำลังดำเนินการ',
    'completed' => 'ซ่อมเสร็จแล้ว',
    'cancelled' => 'ยกเลิก'
];

// ดึงผลการซ่อม หากบันทึกแล้ว
$result_stmt = $conn->prepare("
    SELECT *
    FROM repair_results
    WHERE repair_id = ?
");

$result_stmt->execute([$repair_id]);
$repair_result = $result_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>รายละเอียดงานซ่อม</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 25px;
    font-family: Tahoma, sans-serif;
    background: #F5F7F5;
    color: #333;
}

.container {
    max-width: 850px;
    margin: auto;
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.08);
}

h2, h3 {
    color: #176B3A;
}

.item {
    padding: 13px 0;
    border-bottom: 1px solid #eee;
}

.item strong {
    display: inline-block;
    width: 180px;
    color: #176B3A;
}

.status {
    display: inline-block;
    background: #EAF5ED;
    color: #176B3A;
    padding: 7px 13px;
    border-radius: 20px;
}

.problem {
    background: #F5F7F5;
    padding: 15px;
    border-radius: 8px;
    margin-top: 8px;
    white-space: pre-wrap;
}

.image {
    max-width: 300px;
    width: 100%;
    margin-top: 10px;
    border-radius: 8px;
}

input, textarea {
    width: 100%;
    padding: 12px;
    margin-top: 8px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-family: Tahoma, sans-serif;
}

textarea {
    min-height: 100px;
    resize: vertical;
}

label {
    display: block;
    margin-top: 18px;
    color: #176B3A;
    font-weight: bold;
}

button {
    margin-top: 22px;
    padding: 13px 22px;
    background: #176B3A;
    color: white;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 16px;
}

button:hover {
    background: #218B4B;
}

.back {
    display: inline-block;
    margin-top: 25px;
    padding: 11px 18px;
    background: #176B3A;
    color: white;
    text-decoration: none;
    border-radius: 7px;
}

.message {
    padding: 12px;
    background: #FFF1F0;
    color: #B42318;
    border-radius: 7px;
    margin-bottom: 15px;
}

.section {
    margin-top: 30px;
    padding-top: 20px;
    border-top: 2px solid #EAF5ED;
}

@media(max-width: 600px) {
    body {
        padding: 12px;
    }

    .container {
        padding: 18px;
    }

    .item strong {
        display: block;
        width: auto;
        margin-bottom: 5px;
    }
}
</style>
</head>

<body>

<div class="container">

    <h2>รายละเอียดงานซ่อม</h2>

    <?php if ($message !== ''): ?>
        <div class="message"><?= h($message) ?></div>
    <?php endif; ?>

    <div class="item">
        <strong>รหัสแจ้งซ่อม</strong>
        <?= h($repair['repair_code']) ?>
    </div>

    <div class="item">
        <strong>ชื่อผู้แจ้ง</strong>
        <?= h($repair['customer_name']) ?>
    </div>

    <div class="item">
        <strong>เบอร์โทรศัพท์</strong>
        <?= h($repair['phone']) ?>
    </div>

    <div class="item">
        <strong>ประเภทอุปกรณ์</strong>
        <?= h($repair['type_name']) ?>
    </div>

    <div class="item">
        <strong>ชื่ออุปกรณ์</strong>
        <?= h($repair['equipment_name']) ?>
    </div>

    <div class="item">
        <strong>สถานที่</strong>
        <?= h($repair['location']) ?>
    </div>

    <div class="item">
        <strong>วันที่สะดวกให้ซ่อม</strong>
        <?= h($repair['preferred_date']) ?>
    </div>

    <div class="item">
        <strong>วันนัดหมายช่าง</strong>
        <?= h($repair['appointment_date']) ?>
    </div>

    <div class="item">
        <strong>เวลานัดหมาย</strong>
        <?= h($repair['appointment_time']) ?>
    </div>

    <div class="item">
        <strong>สถานะ</strong>
        <span class="status">
            <?= h($status_names[$repair['status']] ?? $repair['status']) ?>
        </span>
    </div>

    <div class="item">
        <strong>รายละเอียดปัญหา</strong>
        <div class="problem">
            <?= h($repair['problem_detail']) ?>
        </div>
    </div>

    <?php if (!empty($repair['image_before'])): ?>
        <div class="item">
            <strong>รูปภาพก่อนซ่อม</strong><br>
            <img class="image"
                 src="<?= h(asset_url($repair['image_before'], '../')) ?>"
                 alt="รูปก่อนซ่อม">
        </div>
    <?php endif; ?>

    <?php if ($repair['status'] === 'assigned'): ?>

        <form method="POST">
            <button type="submit" name="start_repair">
                เริ่มดำเนินการซ่อม
            </button>
        </form>

    <?php elseif ($repair['status'] === 'in_progress'): ?>

        <div class="section">
            <h3>บันทึกผลการซ่อม</h3>

            <form method="POST" enctype="multipart/form-data">

                <label>รายละเอียดการซ่อม *</label>
                <textarea
                    name="repair_detail"
                    placeholder="กรอกรายละเอียดการซ่อม..."
                    required
                ></textarea>

                <label>อะไหล่ที่เปลี่ยน</label>
                <textarea
                    name="spare_parts"
                    placeholder="กรอกชื่ออะไหล่ หรือไม่มีให้เว้นว่าง"
                ></textarea>

                <label>ค่าใช้จ่าย (บาท) *</label>
                <input
                    type="number"
                    name="expenses"
                    min="0"
                    step="0.01"
                    value="0"
                    required
                >

                <label>รูปภาพหลังซ่อม</label>
                <input
                    type="file"
                    name="image_after"
                    accept="image/jpeg,image/png,image/webp"
                >

                <p style="color:#777;font-size:13px;">
                    รองรับ JPG, PNG และ WEBP ขนาดไม่เกิน 5 MB
                </p>

                <button
                    type="submit"
                    name="complete_repair"
                    onclick="return confirm('ยืนยันบันทึกผลและปิดงานซ่อมใช่หรือไม่?')"
                >
                    ยืนยันซ่อมเสร็จ
                </button>

            </form>
        </div>

    <?php elseif ($repair['status'] === 'completed'): ?>

        <div class="section">
            <h3>ผลการซ่อม</h3>

            <?php if ($repair_result): ?>

                <div class="item">
                    <strong>รายละเอียดการซ่อม</strong>
                    <div class="problem">
                        <?= h($repair_result['repair_detail']) ?>
                    </div>
                </div>

                <div class="item">
                    <strong>อะไหล่ที่เปลี่ยน</strong>
                    <?= h($repair_result['spare_parts'] ?: 'ไม่มี') ?>
                </div>

                <div class="item">
                    <strong>ค่าใช้จ่าย</strong>
                    <?= number_format((float)$repair_result['expenses'], 2) ?> บาท
                </div>

                <?php if (!empty($repair_result['image_after'])): ?>
                    <div class="item">
                        <strong>รูปภาพหลังซ่อม</strong><br>
                        <img class="image"
                             src="<?= h(asset_url($repair_result['image_after'], '../')) ?>"
                             alt="รูปหลังซ่อม">
                    </div>
                <?php endif; ?>

                <div class="item">
                    <strong>วันที่ซ่อมเสร็จ</strong>
                    <?= h($repair_result['completed_at']) ?>
                </div>

            <?php else: ?>
                <p>ไม่พบข้อมูลผลการซ่อม</p>
            <?php endif; ?>

        </div>

    <?php endif; ?>

    <a class="back" href="dashboard.php">
        กลับหน้ารายการงาน
    </a>

</div>

</body>
</html>