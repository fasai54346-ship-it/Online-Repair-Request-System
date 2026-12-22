
<?php
session_start();
require_once '../db.php';

// ตรวจสอบสิทธิ์ผู้ใช้งาน
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] != "user") {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// ดึงประวัติการแจ้งซ่อมของผู้ใช้
$stmt = $conn->prepare("
    SELECT
        r.*,
        e.type_name
    FROM repairs r
    LEFT JOIN equipment_types e
        ON r.equipment_type_id = e.id
    WHERE r.user_id = ?
    ORDER BY r.created_at DESC
");

$stmt->execute([$user_id]);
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
    if ($status == "completed") return "#218B4B";
    if ($status == "cancelled") return "#D62828";
    if ($status == "in_progress") return "#D18B00";
    return "#176B3A";
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>ประวัติการแจ้งซ่อม</title>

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

/* ส่วนหัว */
.header {
    background: linear-gradient(135deg, #ffffff, #EAF5ED);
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

.container {
    max-width: 1100px;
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

.box {
    background: white;
    padding: 25px;
    border-radius: 15px;
    border: 1px solid #E1EDE3;
    box-shadow: 0 5px 18px rgba(0,0,0,0.05);
}

.box h2 {
    color: #176B3A;
    margin-top: 0;
}

.description {
    color: #777;
    margin-bottom: 20px;
}

.count {
    background: #EAF5ED;
    color: #176B3A;
    padding: 14px 17px;
    border-radius: 9px;
    margin: 15px 0 22px;
    font-weight: bold;
    border: 1px solid #DCEBDD;
}

.table-wrapper {
    overflow-x: auto;
    border-radius: 9px;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    background: #176B3A;
    color: white;
    padding: 14px;
    text-align: left;
    font-size: 14px;
}

td {
    padding: 14px;
    border-bottom: 1px solid #E5EDE6;
    font-size: 14px;
}

tr:hover td {
    background: #F5FAF6;
}

.status {
    display: inline-block;
    padding: 7px 12px;
    color: white;
    border-radius: 20px;
    font-size: 13px;
    white-space: nowrap;
}

.view-button {
    display: inline-block;
    padding: 9px 14px;
    background: #218B4B;
    color: white;
    text-decoration: none;
    border-radius: 7px;
    font-size: 13px;
    transition: 0.2s;
    white-space: nowrap;
}

.view-button:hover {
    background: #176B3A;
    transform: translateY(-1px);
}

.empty {
    text-align: center;
    padding: 40px 10px;
    color: #777;
}

.empty h3 {
    color: #176B3A;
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

    .box {
        padding: 17px;
    }

    .box h2 {
        font-size: 19px;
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

    <div class="box">

        <h2>📋 ประวัติการแจ้งซ่อม</h2>

        <p class="description">
            รายการแจ้งซ่อมทั้งหมดที่คุณเคยส่งเข้าระบบ
        </p>

        <div class="count">
            จำนวนรายการแจ้งซ่อมทั้งหมด: <?= count($repairs) ?> รายการ
        </div>

        <?php if (count($repairs) > 0): ?>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ลำดับ</th>
                        <th>รหัสแจ้งซ่อม</th>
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
                            <?= htmlspecialchars($repair["repair_code"]) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($repair["equipment_name"]) ?>
                            <br>
                            <small>
                                <?= htmlspecialchars($repair["type_name"] ?? "-") ?>
                            </small>
                        </td>

                        <td>
                            <?= htmlspecialchars($repair["created_at"]) ?>
                        </td>

                        <td>
                            <span class="status"
                                style="background:<?= statusColor($repair["status"]) ?>">
                                <?= htmlspecialchars(statusText($repair["status"])) ?>
                            </span>
                        </td>

                        <td>
                            <a
                                class="view-button"
                                href="track.php?code=<?= urlencode($repair["repair_code"]) ?>"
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
                <h3>ยังไม่มีประวัติการแจ้งซ่อม</h3>
                <p>เมื่อคุณส่งคำขอแจ้งซ่อม รายการจะแสดงที่หน้านี้</p>

                <a href="repair.php" class="view-button">
                    แจ้งซ่อมอุปกรณ์
                </a>
            </div>

        <?php endif; ?>

    </div>

</div>

<div class="footer">
    © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
</div>

</body>
</html>
