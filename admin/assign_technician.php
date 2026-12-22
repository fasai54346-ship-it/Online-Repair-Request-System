
<?php
session_start();
require_once "../db.php";

// ตรวจสอบสิทธิ์ผู้ดูแลระบบ
if (
    !isset($_SESSION['user_id']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../login.php");
    exit;
}

$message = "";
$message_type = "success";

// บันทึกการมอบหมายงาน
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $repair_id = (int)($_POST['repair_id'] ?? 0);
    $technician_id = (int)($_POST['technician_id'] ?? 0);
    $appointment_date = $_POST['appointment_date'] ?? '';
    $appointment_time = $_POST['appointment_time'] ?? '';

    try {
        if (
            $repair_id <= 0 ||
            $technician_id <= 0 ||
            $appointment_date === '' ||
            $appointment_time === ''
        ) {
            throw new Exception("กรุณากรอกข้อมูลให้ครบถ้วน");
        }

        $conn->beginTransaction();

        // ตรวจสอบรายการแจ้งซ่อมและผู้แจ้ง
        $check_repair = $conn->prepare("
            SELECT id, user_id, status
            FROM repairs
            WHERE id = ?
            FOR UPDATE
        ");
        $check_repair->execute([$repair_id]);
        $repair = $check_repair->fetch(PDO::FETCH_ASSOC);

        if (!$repair) {
            throw new Exception("ไม่พบรายการแจ้งซ่อม");
        }

        if (
            $repair['status'] === 'completed' ||
            $repair['status'] === 'cancelled'
        ) {
            throw new Exception("รายการนี้ไม่สามารถมอบหมายงานได้");
        }

        $requester_id = (int)$repair['user_id'];

        // ตรวจสอบว่าผู้ใช้เป็นช่างจริง
        $check_tech = $conn->prepare("
            SELECT id
            FROM users
            WHERE id = ? AND role = 'technician'
        ");
        $check_tech->execute([$technician_id]);

        if (!$check_tech->fetch()) {
            throw new Exception("ไม่พบข้อมูลช่างซ่อม");
        }

        // ตรวจสอบว่ามีการมอบหมายงานนี้แล้วหรือไม่
        $check_assignment = $conn->prepare("
            SELECT id
            FROM assignments
            WHERE repair_id = ?
            LIMIT 1
        ");
        $check_assignment->execute([$repair_id]);
        $existing = $check_assignment->fetch(PDO::FETCH_ASSOC);

        if ($existing) {

            // เปลี่ยนช่างหรือวันนัดหมายของรายการเดิม
            $update = $conn->prepare("
                UPDATE assignments
                SET technician_id = ?,
                    appointment_date = ?,
                    appointment_time = ?,
                    assigned_at = public.th_now()
                WHERE repair_id = ?
            ");

            $update->execute([
                $technician_id,
                $appointment_date,
                $appointment_time,
                $repair_id
            ]);

        } else {

            // เพิ่มรายการมอบหมายใหม่
            $insert = $conn->prepare("
                INSERT INTO assignments
                (
                    repair_id,
                    technician_id,
                    appointment_date,
                    appointment_time,
                    assigned_at
                )
                VALUES (?, ?, ?, ?, public.th_now())
            ");

            $insert->execute([
                $repair_id,
                $technician_id,
                $appointment_date,
                $appointment_time
            ]);
        }

        // เปลี่ยนสถานะเป็นมอบหมายช่างแล้ว
        $update_status = $conn->prepare("
            UPDATE repairs
            SET status = 'assigned'
            WHERE id = ?
        ");
        $update_status->execute([$repair_id]);

        // บันทึกประวัติสถานะ
        $history = $conn->prepare("
            INSERT INTO repair_status_history
            (repair_id, status, note, changed_by)
            VALUES (?, 'assigned', ?, ?)
        ");

        $history->execute([
            $repair_id,
            "แอดมินมอบหมายงานให้ช่างเรียบร้อยแล้ว",
            $_SESSION['user_id']
        ]);

        // ==================================
        // สร้างห้องแชทตามงานแจ้งซ่อม
        // ==================================

        // ตรวจสอบว่ามีห้องแชทของงานนี้อยู่แล้วหรือไม่
        $check_room = $conn->prepare("
            SELECT id
            FROM chat_rooms
            WHERE room_type = 'repair'
            AND repair_id = ?
            LIMIT 1
            FOR UPDATE
        ");

        $check_room->execute([$repair_id]);
        $chat_room = $check_room->fetch(PDO::FETCH_ASSOC);

        if ($chat_room) {

            // ใช้ห้องเดิมเพื่อเก็บประวัติข้อความไว้
            $room_id = (int)$chat_room['id'];

        } else {

            // สร้างห้องแชทใหม่
            $create_room = $conn->prepare("
                INSERT INTO chat_rooms
                (room_type, repair_id, created_by)
                VALUES ('repair', ?, ?)
            ");

            $create_room->execute([
                $repair_id,
                $_SESSION['user_id']
            ]);

            $room_id = (int)$conn->lastInsertId();
        }

        // ปรับสมาชิกห้องให้เป็นผู้แจ้งซ่อมและช่างปัจจุบัน
        // ข้อความเก่าในห้องยังคงอยู่
        $delete_members = $conn->prepare("
            DELETE FROM chat_room_members
            WHERE room_id = ?
        ");
        $delete_members->execute([$room_id]);

        // เพิ่มผู้แจ้งซ่อมและช่างเป็นสมาชิก
        $add_members = $conn->prepare("
            INSERT INTO chat_room_members
            (room_id, user_id)
            VALUES (?, ?), (?, ?)
            ON CONFLICT (room_id, user_id) DO NOTHING
        ");

        $add_members->execute([
            $room_id,
            $requester_id,
            $room_id,
            $technician_id
        ]);

        // บันทึกทุกอย่างพร้อมกัน
        $conn->commit();

        $message = "มอบหมายงานสำเร็จ และสร้างห้องแชทตามงานเรียบร้อยแล้ว";

    } catch (Exception $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $message = $e->getMessage();
        $message_type = "error";
    }
}

// ดึงรายการแจ้งซ่อมที่ยังไม่เสร็จและยังไม่ถูกยกเลิก
$repair_sql = "
    SELECT
        r.id,
        r.repair_code,
        r.equipment_name,
        r.status,
        u.full_name
    FROM repairs r
    JOIN users u ON r.user_id = u.id
    WHERE r.status NOT IN ('completed', 'cancelled')
    ORDER BY r.created_at DESC
";

$repair_stmt = $conn->query($repair_sql);
$repairs = $repair_stmt->fetchAll(PDO::FETCH_ASSOC);

// ดึงรายชื่อช่าง
$tech_sql = "
    SELECT id, full_name, phone
    FROM users
    WHERE role = 'technician'
    ORDER BY full_name ASC
";

$tech_stmt = $conn->query($tech_sql);
$technicians = $tech_stmt->fetchAll(PDO::FETCH_ASSOC);

// ดึงรายการมอบหมายงานทั้งหมด
$list_sql = "
    SELECT
        a.appointment_date,
        a.appointment_time,
        r.repair_code,
        r.equipment_name,
        t.full_name AS technician_name
    FROM assignments a
    JOIN repairs r ON a.repair_id = r.id
    JOIN users t ON a.technician_id = t.id
    ORDER BY a.assigned_at DESC
";

$list_stmt = $conn->query($list_sql);
$assignments = $list_stmt->fetchAll(PDO::FETCH_ASSOC);

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>มอบหมายงานให้ช่าง</title>

<style>
* {
    box-sizing: border-box;
}

body {
    font-family: Tahoma, sans-serif;
    background: #F5F7F5;
    margin: 0;
    padding: 20px;
    color: #333;
}

.container {
    max-width: 1000px;
    margin: auto;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

h2, h3 {
    color: #176B3A;
    margin-top: 0;
}

label {
    display: block;
    color: #176B3A;
    font-weight: bold;
    margin-top: 15px;
}

select, input {
    width: 100%;
    padding: 12px;
    margin-top: 7px;
    border: 1px solid #ccc;
    border-radius: 7px;
    font-size: 15px;
}

button {
    background: #176B3A;
    color: white;
    padding: 13px 22px;
    border: none;
    border-radius: 7px;
    margin-top: 20px;
    cursor: pointer;
    font-size: 15px;
}

button:hover {
    background: #218B4B;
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

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

th, td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

th {
    background: #EAF5ED;
    color: #176B3A;
}

.back {
    display: inline-block;
    background: #666;
    color: white;
    padding: 10px 18px;
    text-decoration: none;
    border-radius: 7px;
}

@media (max-width: 600px) {
    body {
        padding: 10px;
    }

    .card {
        padding: 17px;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="card">

        <h2>มอบหมายงานซ่อมให้ช่าง</h2>
        <p>เลือกงานแจ้งซ่อมและกำหนดช่างผู้รับผิดชอบ</p>

        <?php if ($message !== ""): ?>
            <div class="message <?= h($message_type) ?>">
                <?= h($message) ?>
            </div>
        <?php endif; ?>

        <?php if (count($repairs) > 0 && count($technicians) > 0): ?>

        <form method="POST">

            <label>เลือกรายการแจ้งซ่อม</label>

            <select name="repair_id" required>
                <option value="">-- เลือกรายการแจ้งซ่อม --</option>

                <?php foreach ($repairs as $repair): ?>
                    <option value="<?= (int)$repair['id'] ?>">
                        <?= h($repair['repair_code']) ?>
                        - <?= h($repair['equipment_name']) ?>
                        (<?= h($repair['full_name']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label>เลือกช่างผู้รับผิดชอบ</label>

            <select name="technician_id" required>
                <option value="">-- เลือกช่าง --</option>

                <?php foreach ($technicians as $tech): ?>
                    <option value="<?= (int)$tech['id'] ?>">
                        <?= h($tech['full_name']) ?>
                        - <?= h($tech['phone']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>วันที่นัดหมาย</label>

            <input
                type="date"
                name="appointment_date"
                min="<?= date('Y-m-d') ?>"
                required
            >

            <label>เวลานัดหมาย</label>

            <input
                type="time"
                name="appointment_time"
                required
            >

            <button type="submit">
                บันทึกการมอบหมายงาน
            </button>

        </form>

        <?php else: ?>

            <p>
                <?php if (count($repairs) === 0): ?>
                    ไม่มีรายการแจ้งซ่อมที่รอมอบหมาย
                <?php endif; ?>

                <?php if (count($technicians) === 0): ?>
                    ยังไม่มีบัญชีช่างซ่อม กรุณาสร้างบัญชีช่างก่อน
                <?php endif; ?>
            </p>

        <?php endif; ?>

    </div>

    <div class="card">

        <h3>รายการงานที่มอบหมายแล้ว</h3>

        <div class="table-wrap">

        <table>
            <thead>
                <tr>
                    <th>ลำดับ</th>
                    <th>รหัสแจ้งซ่อม</th>
                    <th>อุปกรณ์</th>
                    <th>ช่างผู้รับผิดชอบ</th>
                    <th>วันที่นัดหมาย</th>
                    <th>เวลา</th>
                </tr>
            </thead>

            <tbody>

                <?php if (count($assignments) > 0): ?>

                    <?php foreach ($assignments as $index => $item): ?>
                    <tr>
                        <td><?= $index + 1 ?></td>
                        <td><?= h($item['repair_code']) ?></td>
                        <td><?= h($item['equipment_name']) ?></td>
                        <td><?= h($item['technician_name']) ?></td>
                        <td><?= h($item['appointment_date']) ?></td>
                        <td><?= h($item['appointment_time']) ?></td>
                    </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" style="text-align:center;">
                            ยังไม่มีการมอบหมายงาน
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>
        </table>

        </div>

    </div>

    <a class="back" href="dashboard.php">
        กลับหน้าหลักแอดมิน
    </a>

</div>

</body>
</html>
