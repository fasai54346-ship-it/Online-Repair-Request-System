
<?php
session_start();
require_once "../db.php";

// ตรวจสอบสิทธิ์แอดมิน
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// รับ ID รายการแจ้งซ่อม
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    die("ไม่พบรหัสรายการแจ้งซ่อม");
}

// ฟังก์ชันป้องกันการแสดง HTML ที่ไม่ปลอดภัย
function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// รายชื่อสถานะ
$status_names = [
    'pending' => 'รอดำเนินการ',
    'confirmed' => 'ยืนยันรับงาน',
    'assigned' => 'มอบหมายช่างแล้ว',
    'in_progress' => 'กำลังดำเนินการ',
    'completed' => 'ซ่อมเสร็จแล้ว',
    'cancelled' => 'ยกเลิก'
];

$message = "";
$message_type = "success";

// บันทึกการเปลี่ยนสถานะ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $new_status = $_POST['status'] ?? '';
    $note = trim($_POST['note'] ?? '');

    if (!array_key_exists($new_status, $status_names)) {
        $message = "กรุณาเลือกสถานะให้ถูกต้อง";
        $message_type = "error";

    } else {
        try {
            $conn->beginTransaction();

            // ตรวจสอบว่ามีรายการแจ้งซ่อมนี้จริง
            $check = $conn->prepare(
                "SELECT id FROM repairs WHERE id = ?"
            );
            $check->execute([$id]);

            if (!$check->fetch()) {
                throw new Exception("ไม่พบรายการแจ้งซ่อม");
            }

            // เปลี่ยนสถานะ
            $update = $conn->prepare(
                "UPDATE repairs SET status = ? WHERE id = ?"
            );
            $update->execute([$new_status, $id]);

            // บันทึกประวัติสถานะ
            $history = $conn->prepare(
                "INSERT INTO repair_status_history
                (repair_id, status, note, changed_by)
                VALUES (?, ?, ?, ?)"
            );

            $history->execute([
                $id,
                $new_status,
                $note,
                $_SESSION['user_id']
            ]);

            $conn->commit();

            $message = "เปลี่ยนสถานะเรียบร้อยแล้ว";

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $message = "ไม่สามารถบันทึกสถานะได้: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

// ดึงข้อมูลการแจ้งซ่อม
$sql = "SELECT
            r.*,
            u.full_name,
            u.phone,
            e.type_name
        FROM repairs r
        JOIN users u ON r.user_id = u.id
        LEFT JOIN equipment_types e
            ON r.equipment_type_id = e.id
        WHERE r.id = ?";

$stmt = $conn->prepare($sql);
$stmt->execute([$id]);
$repair = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$repair) {
    die("ไม่พบข้อมูลการแจ้งซ่อม");
}

$status = $status_names[$repair['status']] ?? $repair['status'];

// ดึงประวัติการเปลี่ยนสถานะ
$history_sql = "SELECT
                    h.*,
                    u.full_name AS admin_name
                FROM repair_status_history h
                LEFT JOIN users u ON h.changed_by = u.id
                WHERE h.repair_id = ?
                ORDER BY h.changed_at DESC";

$history_stmt = $conn->prepare($history_sql);
$history_stmt->execute([$id]);
$histories = $history_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>รายละเอียดการแจ้งซ่อม</title>

<style>
* {
    box-sizing: border-box;
}

body {
    font-family: Tahoma, sans-serif;
    background: #F5F7F5;
    margin: 0;
    padding: 25px;
    color: #333;
}

.container {
    max-width: 900px;
    margin: auto;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

h2, h3 {
    color: #176B3A;
    margin-top: 0;
}

.detail {
    padding: 13px 5px;
    border-bottom: 1px solid #eee;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.label {
    font-weight: bold;
    color: #176B3A;
}

.status {
    display: inline-block;
    background: #EAF5ED;
    color: #176B3A;
    padding: 7px 14px;
    border-radius: 20px;
    font-weight: bold;
}

.message {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 15px;
}

.success {
    background: #EAF5ED;
    color: #176B3A;
}

.error {
    background: #FCE8E8;
    color: #B42318;
}

select, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 15px;
    margin-top: 8px;
}

button {
    background: #176B3A;
    color: white;
    padding: 12px 22px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 15px;
}

button:hover {
    background: #218B4B;
}

img {
    max-width: 100%;
    width: 350px;
    border-radius: 8px;
    margin-top: 10px;
}

.back {
    display: inline-block;
    background: #666;
    color: white;
    padding: 11px 18px;
    border-radius: 7px;
    text-decoration: none;
    margin-top: 10px;
}

.history-item {
    border-left: 4px solid #218B4B;
    padding: 10px 15px;
    margin: 15px 0;
    background: #F5F7F5;
    border-radius: 5px;
}

@media (max-width: 600px) {
    body {
        padding: 12px;
    }

    .card {
        padding: 18px;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="card">

        <h2>รายละเอียดการแจ้งซ่อม</h2>

        <?php if ($message !== ""): ?>
            <div class="message <?= h($message_type) ?>">
                <?= h($message) ?>
            </div>
        <?php endif; ?>

        <div class="detail">
            <span class="label">รหัสแจ้งซ่อม:</span>
            <?= h($repair['repair_code']) ?>
        </div>

        <div class="detail">
            <span class="label">ชื่อผู้แจ้ง:</span>
            <?= h($repair['full_name']) ?>
        </div>

        <div class="detail">
            <span class="label">เบอร์โทรศัพท์:</span>
            <?= h($repair['phone']) ?>
        </div>

        <div class="detail">
            <span class="label">ประเภทอุปกรณ์:</span>
            <?= h($repair['type_name']) ?>
        </div>

        <div class="detail">
            <span class="label">ชื่ออุปกรณ์:</span>
            <?= h($repair['equipment_name']) ?>
        </div>

        <div class="detail">
            <span class="label">รายละเอียดปัญหา:</span><br>
            <?= nl2br(h($repair['problem_detail'])) ?>
        </div>

        <div class="detail">
            <span class="label">สถานที่:</span>
            <?= h($repair['location']) ?>
        </div>

        <div class="detail">
            <span class="label">วันที่สะดวกให้เข้าซ่อม:</span>
            <?= h($repair['preferred_date']) ?>
        </div>

        <div class="detail">
            <span class="label">วันที่แจ้ง:</span>
            <?= h($repair['created_at']) ?>
        </div>

        <div class="detail">
            <span class="label">สถานะปัจจุบัน:</span>
            <span class="status"><?= h($status) ?></span>
        </div>

        <div class="detail">
            <span class="label">รูปภาพก่อนซ่อม:</span><br>

            <?php if (!empty($repair['image_before'])): ?>
                <img
                    src="<?= h(asset_url($repair['image_before'], '../')) ?>"
                    alt="รูปภาพก่อนซ่อม">
            <?php else: ?>
                ไม่มีรูปภาพแนบ
            <?php endif; ?>
        </div>

    </div>

    <!-- ส่วนเปลี่ยนสถานะ -->
    <div class="card">

        <h3>จัดการสถานะการแจ้งซ่อม</h3>

        <form method="POST">

            <label class="label">เลือกสถานะใหม่</label>

            <select name="status" required>

                <option value="pending"
                    <?= $repair['status'] === 'pending' ? 'selected' : '' ?>>
                    รอดำเนินการ
                </option>

                <option value="confirmed"
                    <?= $repair['status'] === 'confirmed' ? 'selected' : '' ?>>
                    ยืนยันรับงาน
                </option>

                <option value="assigned"
                    <?= $repair['status'] === 'assigned' ? 'selected' : '' ?>>
                    มอบหมายช่างแล้ว
                </option>

                <option value="in_progress"
                    <?= $repair['status'] === 'in_progress' ? 'selected' : '' ?>>
                    กำลังดำเนินการ
                </option>

                <option value="completed"
                    <?= $repair['status'] === 'completed' ? 'selected' : '' ?>>
                    ซ่อมเสร็จแล้ว
                </option>

                <option value="cancelled"
                    <?= $repair['status'] === 'cancelled' ? 'selected' : '' ?>>
                    ยกเลิก
                </option>

            </select>

            <br><br>

            <label class="label">หมายเหตุเพิ่มเติม</label>

            <textarea
                name="note"
                rows="4"
                placeholder="กรอกหมายเหตุ เช่น รับเรื่องแล้ว กำลังตรวจสอบอุปกรณ์"
            ></textarea>

            <br><br>

            <button type="submit">
                บันทึกสถานะ
            </button>

        </form>

    </div>

    <!-- ประวัติสถานะ -->
    <div class="card">

        <h3>ประวัติการเปลี่ยนสถานะ</h3>

        <?php if (count($histories) > 0): ?>

            <?php foreach ($histories as $item): ?>

                <div class="history-item">

                    <strong>
                        <?= h($status_names[$item['status']] ?? $item['status']) ?>
                    </strong>

                    <p>
                        หมายเหตุ:
                        <?= h($item['note'] ?: 'ไม่มีหมายเหตุ') ?>
                    </p>

                    <small>
                        ผู้บันทึก: <?= h($item['admin_name'] ?: 'ระบบ') ?>
                    </small>

                    <br>

                    <small>
                        วันที่:
                        <?= h($item['changed_at']) ?>
                    </small>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p>ยังไม่มีประวัติการเปลี่ยนสถานะ</p>

        <?php endif; ?>

    </div>

    <a class="back" href="repairs.php">
        กลับรายการแจ้งซ่อม
    </a>

</div>

</body>
</html>
