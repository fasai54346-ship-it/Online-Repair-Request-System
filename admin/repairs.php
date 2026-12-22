
<?php
session_start();
require_once '../db.php';

// ตรวจสอบสิทธิ์ Admin
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] != "admin") {
    header("Location: ../login.php");
    exit;
}

// ดึงข้อมูลโปรไฟล์แอดมิน
$profile_stmt = $conn->prepare("
    SELECT full_name, profile_image
    FROM users
    WHERE id = ?
");
$profile_stmt->execute([$_SESSION["user_id"]]);
$profile = $profile_stmt->fetch(PDO::FETCH_ASSOC);

$admin_name = $profile['full_name'] ?? $_SESSION['full_name'] ?? 'ผู้ดูแลระบบ';

// ดึงรายการแจ้งซ่อมทั้งหมด
$stmt = $conn->query("
    SELECT
        r.*,
        e.type_name,
        u.full_name,
        u.phone
    FROM repairs r
    LEFT JOIN equipment_types e
        ON r.equipment_type_id = e.id
    LEFT JOIN users u
        ON r.user_id = u.id
    ORDER BY r.created_at DESC
");

$repairs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// แปลงสถานะเป็นภาษาไทย
function statusText($status) {
    $statuses = [
        "pending" => "รอดำเนินการ",
        "confirmed" => "ยืนยันคำขอแล้ว",
        "assigned" => "มอบหมายช่างแล้ว",
        "in_progress" => "กำลังดำเนินการ",
        "completed" => "ซ่อมเสร็จแล้ว",
        "cancelled" => "ยกเลิกการซ่อม"
    ];

    return $statuses[$status] ?? $status;
}

function statusColor($status) {
    if ($status == "completed") return "#198754";
    if ($status == "cancelled") return "#dc3545";
    if ($status == "in_progress") return "#d69e26";
    if ($status == "confirmed") return "#239b63";
    if ($status == "assigned") return "#239b63";
    return "#74847a";
}

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>จัดการรายการแจ้งซ่อม</title>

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
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
    gap: 15px;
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

/* CONTENT */
.container {
    max-width: 1400px;
    margin: 30px auto;
    padding: 0 20px;
}

.back {
    display: inline-block;
    margin-bottom: 20px;
    color: var(--green-dark);
    text-decoration: none;
    font-weight: 700;
    background: white;
    padding: 10px 16px;
    border-radius: 10px;
    border: 1px solid var(--border);
    transition: .2s;
}

.back:hover {
    background: var(--green-light);
}

/* PANEL */
.panel {
    background: white;
    padding: 25px;
    border-radius: 16px;
    border: 1px solid var(--border);
    border-top: 5px solid var(--green);
    box-shadow: var(--shadow);
}

.panel h2 {
    color: var(--green-dark);
    font-size: 22px;
    margin: 0 0 8px;
}

.panel > p {
    color: var(--muted);
    margin: 0;
}

/* COUNT */
.count {
    background: var(--green-pale);
    padding: 15px;
    border-radius: 10px;
    color: var(--green-dark);
    font-weight: 700;
    margin: 20px 0;
    border: 1px solid var(--border);
}

/* TABLE */
.table-wrapper {
    overflow-x: auto;
    border-radius: 10px;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
    background: white;
}

th {
    background: var(--green);
    color: white;
    padding: 14px;
    text-align: left;
    white-space: nowrap;
    font-weight: 600;
}

td {
    padding: 13px;
    border-bottom: 1px solid var(--border);
    font-size: 14px;
    vertical-align: middle;
}

tbody tr:hover td {
    background: var(--green-pale);
}

td small {
    color: var(--muted);
}

/* STATUS */
.status {
    display: inline-block;
    padding: 7px 11px;
    color: white;
    border-radius: 20px;
    font-size: 12px;
    white-space: nowrap;
    font-weight: 600;
}

/* DETAIL BUTTON */
.detail-button {
    display: inline-block;
    padding: 9px 14px;
    background: var(--green);
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 13px;
    white-space: nowrap;
    transition: .2s;
}

.detail-button:hover {
    background: var(--green-dark);
    transform: translateY(-1px);
}

/* EMPTY */
.empty {
    text-align: center;
    padding: 40px 20px;
    color: var(--muted);
}

.empty h3 {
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
@media(max-width: 650px) {

    .header {
        padding: 15px;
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
        padding: 0 12px;
    }

    .panel {
        padding: 15px;
        border-radius: 12px;
    }

    .panel h2 {
        font-size: 19px;
    }

    .count {
        font-size: 13px;
    }

    .back {
        font-size: 13px;
    }

    td, th {
        padding: 11px;
    }

    .footer {
        padding: 18px 10px;
    }
}
</style>
</head>

<body>

<!-- HEADER พร้อมโลโก้วิทยาลัย -->
<div class="header">

    <img
        src="../assets/logo.jpeg"
        alt="โลโก้วิทยาลัยเทคนิคนางรอง"
        class="header-logo"
    >

    <div class="header-text">
        <h2>ระบบแจ้งซ่อมออนไลน์</h2>
        <p>วิทยาลัยเทคนิคนางรอง | ผู้ดูแลระบบ</p>
    </div>

</div>

<div class="container">

    <a href="dashboard.php" class="back">
        ← กลับหน้า Dashboard
    </a>

    <div class="panel">

        <h2>🔧 รายการแจ้งซ่อมทั้งหมด</h2>

        <p>ตรวจสอบคำขอแจ้งซ่อมจากสมาชิกในระบบ</p>

        <div class="count">
            📋 จำนวนรายการแจ้งซ่อมทั้งหมด:
            <?= count($repairs) ?> รายการ
        </div>

        <?php if (count($repairs) > 0): ?>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ลำดับ</th>
                        <th>รหัสแจ้งซ่อม</th>
                        <th>ผู้แจ้งซ่อม</th>
                        <th>เบอร์โทรศัพท์</th>
                        <th>อุปกรณ์</th>
                        <th>วันที่แจ้ง</th>
                        <th>สถานะ</th>
                        <th>รายละเอียด</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($repairs as $index => $repair): ?>

                    <tr>

                        <td><?= $index + 1 ?></td>

                        <td>
                            <?= h($repair["repair_code"]) ?>
                        </td>

                        <td>
                            <?= h($repair["full_name"] ?? "-") ?>
                        </td>

                        <td>
                            <?= h($repair["phone"] ?? "-") ?>
                        </td>

                        <td>
                            <?= h($repair["equipment_name"]) ?>
                            <br>
                            <small>
                                <?= h($repair["type_name"] ?? "-") ?>
                            </small>
                        </td>

                        <td>
                            <?= h($repair["created_at"]) ?>
                        </td>

                        <td>
                            <span
                                class="status"
                                style="background:<?= h(statusColor($repair["status"])) ?>"
                            >
                                <?= h(statusText($repair["status"])) ?>
                            </span>
                        </td>

                        <td>
                            <a
                                href="repair_detail.php?id=<?= (int)$repair["id"] ?>"
                                class="detail-button"
                            >
                                ดูรายละเอียด
                            </a>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <?php else: ?>

            <div class="empty">
                <h3>📭 ยังไม่มีรายการแจ้งซ่อม</h3>
                <p>เมื่อมีสมาชิกส่งคำขอแจ้งซ่อม รายการจะแสดงที่หน้านี้</p>
            </div>

        <?php endif; ?>

    </div>

</div>

<div class="footer">
    © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
</div>

</body>
</html>
