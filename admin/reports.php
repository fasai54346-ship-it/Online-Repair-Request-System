
<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$statusNames = [
    "pending" => "รอดำเนินการ",
    "confirmed" => "ยืนยันรับงาน",
    "assigned" => "มอบหมายช่างแล้ว",
    "in_progress" => "กำลังดำเนินการ",
    "completed" => "ซ่อมเสร็จแล้ว",
    "cancelled" => "ยกเลิก"
];

$statusColors = [
    "pending" => "#fff3cd",
    "confirmed" => "#dbeafe",
    "assigned" => "#e0e7ff",
    "in_progress" => "#cffafe",
    "completed" => "#d1f5df",
    "cancelled" => "#fee2e2"
];

// กรองวันที่
$dateFrom = $_GET["from"] ?? "";
$dateTo = $_GET["to"] ?? "";

if ($dateFrom !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = "";
}
if ($dateTo !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = "";
}

$where = [];
$params = [];

if ($dateFrom !== "") {
    $where[] = "r.created_at >= ?";
    $params[] = $dateFrom . " 00:00:00";
}

if ($dateTo !== "") {
    $where[] = "r.created_at <= ?";
    $params[] = $dateTo . " 23:59:59";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

// สรุปจำนวนตามสถานะ
$summarySql = "
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN r.status = 'pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN r.status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed,
        SUM(CASE WHEN r.status = 'assigned' THEN 1 ELSE 0 END) AS assigned,
        SUM(CASE WHEN r.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
        SUM(CASE WHEN r.status = 'completed' THEN 1 ELSE 0 END) AS completed,
        SUM(CASE WHEN r.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled
    FROM repairs r
    $whereSql
";

$stmt = $conn->prepare($summarySql);
$stmt->execute($params);
$summary = $stmt->fetch(PDO::FETCH_ASSOC);

// รายการแจ้งซ่อม
$listSql = "
    SELECT
        r.id,
        r.repair_code,
        r.equipment_name,
        r.location,
        r.status,
        r.created_at,
        u.full_name,
        e.type_name
    FROM repairs r
    LEFT JOIN users u ON r.user_id = u.id
    LEFT JOIN equipment_types e ON r.equipment_type_id = e.id
    $whereSql
    ORDER BY r.created_at DESC
    LIMIT 200
";

$stmt = $conn->prepare($listSql);
$stmt->execute($params);
$repairs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>รายงานการแจ้งซ่อม</title>

<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Tahoma,sans-serif;background:#f4f8f5;color:#263b30}
.header{background:#198754;color:white;padding:16px 25px;display:flex;align-items:center;gap:14px}
.header img{width:55px;height:55px;object-fit:contain;background:white;border-radius:50%;padding:4px}
.header h2{font-size:20px}
.header p{font-size:13px;margin-top:5px}
.layout{display:flex;min-height:calc(100vh - 87px)}
.sidebar{width:235px;background:#198754;padding:20px 14px;flex-shrink:0}
.sidebar a{display:block;color:white;text-decoration:none;padding:13px 14px;border-radius:9px;margin-bottom:7px;font-size:14px}
.sidebar a:hover,.sidebar a.active{background:#d1f5df;color:#146c43}
.main{flex:1;padding:28px;min-width:0}
h1{font-size:25px;margin-bottom:8px}
.subtitle{color:#74847a;font-size:14px;margin-bottom:22px}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:22px}
.card{background:white;padding:19px;border-radius:14px;box-shadow:0 4px 15px rgba(25,135,84,.08)}
.card p{font-size:13px;color:#74847a;margin-bottom:10px}
.card strong{font-size:27px;color:#198754}
.panel{background:white;padding:22px;border-radius:14px;box-shadow:0 4px 15px rgba(25,135,84,.08);margin-bottom:20px}
.filter{display:flex;gap:10px;flex-wrap:wrap;margin:16px 0}
input{padding:11px;border:1px solid #dce9df;border-radius:8px}
button,.btn{border:0;padding:11px 17px;border-radius:8px;background:#198754;color:white;cursor:pointer;text-decoration:none;font-size:14px}
.btn-light{background:#eaf8ef;color:#146c43}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:720px}
th{background:#eaf8ef;color:#146c43;text-align:left;padding:13px;font-size:13px}
td{padding:13px;border-bottom:1px solid #edf2ee;font-size:13px}
.status{display:inline-block;padding:6px 10px;border-radius:20px;font-size:12px;color:#263b30}
.empty{text-align:center;padding:25px;color:#74847a}
@media(max-width:900px){.cards{grid-template-columns:repeat(2,1fr)}}
@media(max-width:650px){
.layout{display:block}.sidebar{width:100%;display:flex;overflow-x:auto;padding:9px;gap:5px}
.sidebar a{white-space:nowrap;margin:0;padding:10px}
.main{padding:18px 12px}.header{padding:13px}.header h2{font-size:16px}
.cards{gap:9px}.card{padding:14px}.card strong{font-size:23px}.panel{padding:15px}
}
</style>
</head>

<body>
<header class="header">
    <img src="../assets/logo.jpeg" alt="โลโก้วิทยาลัย">
    <div>
        <h2>ระบบแจ้งซ่อมออนไลน์</h2>
        <p>วิทยาลัยเทคนิคนางรอง</p>
    </div>
</header>

<div class="layout">
<aside class="sidebar">
    <a href="dashboard.php">หน้าหลัก</a>
    <a href="users.php">จัดการผู้ใช้</a>
    <a href="repairs.php">รายการแจ้งซ่อม</a>
    <a href="reports.php" class="active">ดูรายงาน</a>
    <a href="settings.php">ตั้งค่าระบบ</a>
    <a href="../chat/index.php">แชท</a>
    <a href="../profile.php">โปรไฟล์</a>
    <a href="../logout.php">ออกจากระบบ</a>
</aside>

<main class="main">
    <h1>รายงานการแจ้งซ่อม</h1>
    <p class="subtitle">สรุปข้อมูลและติดตามสถานะการแจ้งซ่อม</p>

    <section class="cards">
        <div class="card"><p>รายการทั้งหมด</p><strong><?= (int)($summary["total"] ?? 0) ?></strong></div>
        <div class="card"><p>รอดำเนินการ</p><strong><?= (int)($summary["pending"] ?? 0) ?></strong></div>
        <div class="card"><p>กำลังดำเนินการ</p><strong><?= (int)($summary["in_progress"] ?? 0) ?></strong></div>
        <div class="card"><p>ซ่อมเสร็จแล้ว</p><strong><?= (int)($summary["completed"] ?? 0) ?></strong></div>
    </section>

    <section class="panel">
        <h3>สรุปสถานะทั้งหมด</h3>
        <div class="cards" style="margin:15px 0 0">
            <?php foreach ($statusNames as $key => $name): ?>
                <div class="card">
                    <p><?= h($name) ?></p>
                    <strong><?= (int)($summary[$key] ?? 0) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="panel">
        <h3>ค้นหารายงานตามวันที่</h3>
        <form method="GET" class="filter">
            <label>ตั้งแต่วันที่
                <input type="date" name="from" value="<?= h($dateFrom) ?>">
            </label>
            <label>ถึงวันที่
                <input type="date" name="to" value="<?= h($dateTo) ?>">
            </label>
            <button type="submit">ค้นหา</button>
            <a href="reports.php" class="btn btn-light">ล้างค่า</a>
        </form>

        <h3 style="margin:18px 0">รายการแจ้งซ่อม (แสดงสูงสุด 200 รายการ)</h3>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>รหัสแจ้งซ่อม</th>
                        <th>ผู้แจ้ง</th>
                        <th>ประเภท</th>
                        <th>อุปกรณ์</th>
                        <th>สถานที่</th>
                        <th>สถานะ</th>
                        <th>วันที่แจ้ง</th>
                        <th>รายละเอียด</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($repairs): ?>
                    <?php foreach ($repairs as $repair): ?>
                        <tr>
                            <td><?= h($repair["repair_code"]) ?></td>
                            <td><?= h($repair["full_name"] ?? "-") ?></td>
                            <td><?= h($repair["type_name"] ?? "-") ?></td>
                            <td><?= h($repair["equipment_name"] ?? "-") ?></td>
                            <td><?= h($repair["location"] ?? "-") ?></td>
                            <td>
                                <?php
                                $status = $repair["status"];
                                $color = $statusColors[$status] ?? "#eeeeee";
                                ?>
                                <span class="status" style="background:<?= h($color) ?>">
                                    <?= h($statusNames[$status] ?? $status) ?>
                                </span>
                            </td>
                            <td><?= h($repair["created_at"]) ?></td>
                            <td>
                                <a class="btn btn-light" href="repair_detail.php?id=<?= (int)$repair["id"] ?>">ดู</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="8" class="empty">ไม่พบรายการแจ้งซ่อม</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</div>
</body>
</html>
