
<?php
session_start();
require_once '../db.php';

// ตรวจสอบสิทธิ์ผู้ใช้งาน
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "user") {
    header("Location: ../login.php");
    exit;
}

$user_id = (int)$_SESSION["user_id"];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// สถานะ
$status_labels = [
    "pending" => "รอดำเนินการ",
    "confirmed" => "ยืนยันรับงาน",
    "assigned" => "มอบหมายช่างแล้ว",
    "in_progress" => "กำลังดำเนินการ",
    "completed" => "ซ่อมเสร็จแล้ว",
    "cancelled" => "ยกเลิก"
];

$status_classes = [
    "pending" => "pending",
    "confirmed" => "confirmed",
    "assigned" => "assigned",
    "in_progress" => "working",
    "completed" => "completed",
    "cancelled" => "cancelled"
];

$repair = null;
$history = [];
$error = "";

// รับรหัสแจ้งซ่อมจากฟอร์ม หรือ URL
$repair_code = trim($_POST["repair_code"] ?? $_GET["code"] ?? "");

if ($repair_code !== "") {

    // ค้นหารายการแจ้งซ่อมของผู้ใช้งานคนนี้เท่านั้น
    $stmt = $conn->prepare("
        SELECT
            r.*,
            et.type_name AS equipment_type_name,
            u.full_name AS technician_name,
            a.appointment_date,
            a.appointment_time
        FROM repairs r
        LEFT JOIN equipment_types et
            ON r.equipment_type_id = et.id
        LEFT JOIN assignments a
            ON r.id = a.repair_id
        LEFT JOIN users u
            ON a.technician_id = u.id
        WHERE r.repair_code = ?
        AND r.user_id = ?
        LIMIT 1
    ");

    $stmt->execute([$repair_code, $user_id]);
    $repair = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($repair) {

        // ดึงประวัติการเปลี่ยนสถานะ
        $history_stmt = $conn->prepare("
            SELECT
                h.*,
                u.full_name AS changed_by_name
            FROM repair_status_history h
            LEFT JOIN users u
                ON h.changed_by = u.id
            WHERE h.repair_id = ?
            ORDER BY h.changed_at ASC, h.id ASC
        ");

        $history_stmt->execute([$repair["id"]]);
        $history = $history_stmt->fetchAll(PDO::FETCH_ASSOC);

    } else {
        $error = "ไม่พบข้อมูลการแจ้งซ่อม กรุณาตรวจสอบรหัสแจ้งซ่อมอีกครั้ง";
    }
}

$status = $repair["status"] ?? "";
$status_text = $status_labels[$status] ?? "ไม่ระบุสถานะ";
$status_class = $status_classes[$status] ?? "status-default";

?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>ติดตามสถานะ | ระบบแจ้งซ่อมออนไลน์</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Tahoma, sans-serif;
    background: #f5faf6;
    color: #333;
}

/* HEADER */
.header {
    background: linear-gradient(135deg, #176B3A, #218B4B);
    padding: 20px 35px;
    color: white;
    box-shadow: 0 3px 12px rgba(0,0,0,0.08);
}

.header-inner {
    max-width: 1200px;
    margin: auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.header-brand {
    display: flex;
    align-items: center;
    gap: 15px;
}

.header-brand img {
    width: 65px;
    height: 65px;
    object-fit: contain;
    background: white;
    border-radius: 50%;
    padding: 5px;
}

.header-text h2 {
    margin: 0;
    font-size: 21px;
}

.header-text p {
    margin: 6px 0 0;
    font-size: 13px;
    opacity: 0.9;
}

.back-btn {
    color: white;
    text-decoration: none;
    background: rgba(255,255,255,0.16);
    padding: 11px 17px;
    border-radius: 9px;
    font-size: 13px;
    white-space: nowrap;
}

.back-btn:hover {
    background: rgba(255,255,255,0.28);
}

/* MAIN */
.container {
    max-width: 1100px;
    margin: auto;
    padding: 30px 20px;
}

.page-title {
    color: #176B3A;
    font-size: 24px;
    margin: 0 0 8px;
}

.page-description {
    color: #888;
    font-size: 13px;
    margin-bottom: 25px;
}

/* SEARCH */
.search-box {
    background: white;
    padding: 25px;
    border-radius: 16px;
    box-shadow: 0 3px 14px rgba(0,0,0,0.04);
    border: 1px solid #edf3ee;
    margin-bottom: 25px;
}

.search-box h3 {
    margin: 0 0 17px;
    color: #176B3A;
    font-size: 17px;
}

.search-form {
    display: flex;
    gap: 12px;
}

.search-form input {
    flex: 1;
    min-width: 0;
    padding: 13px 15px;
    border: 1px solid #dce8df;
    border-radius: 9px;
    font-size: 14px;
    outline: none;
}

.search-form input:focus {
    border-color: #218B4B;
    box-shadow: 0 0 0 3px rgba(33,139,75,0.08);
}

.search-form button {
    border: none;
    background: #218B4B;
    color: white;
    padding: 0 25px;
    border-radius: 9px;
    font-size: 14px;
    cursor: pointer;
}

.search-form button:hover {
    background: #176B3A;
}

/* ERROR */
.error {
    background: #fff0f0;
    color: #c04444;
    border: 1px solid #ffdada;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
}

/* DETAIL BOX */
.detail-box {
    background: white;
    border-radius: 16px;
    padding: 25px;
    margin-bottom: 22px;
    border: 1px solid #edf3ee;
    box-shadow: 0 3px 14px rgba(0,0,0,0.04);
}

.detail-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding-bottom: 18px;
    border-bottom: 1px solid #edf1ed;
    margin-bottom: 20px;
}

.detail-heading h3 {
    color: #176B3A;
    font-size: 18px;
    margin: 0;
}

.repair-code {
    color: #888;
    font-size: 12px;
    margin-top: 7px;
}

.status {
    display: inline-block;
    padding: 9px 15px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: bold;
    white-space: nowrap;
}

.status.pending {
    background: #fff1d9;
    color: #a66a00;
}

.status.confirmed,
.status.assigned {
    background: #e5f0ff;
    color: #2865a5;
}

.status.working {
    background: #e8e4ff;
    color: #6550a5;
}

.status.completed {
    background: #e1f5e6;
    color: #218044;
}

.status.cancelled {
    background: #ffe7e7;
    color: #c04444;
}

.status-default {
    background: #eee;
    color: #666;
}

/* INFORMATION */
.info-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.info-item {
    background: #f8fbf8;
    padding: 15px;
    border-radius: 10px;
}

.info-item label {
    display: block;
    font-size: 12px;
    color: #888;
    margin-bottom: 8px;
}

.info-item strong {
    font-size: 14px;
    color: #176B3A;
    overflow-wrap: anywhere;
}

/* PROBLEM */
.problem-box {
    margin-top: 20px;
    background: #f8fbf8;
    border-radius: 10px;
    padding: 18px;
}

.problem-box h4 {
    color: #176B3A;
    margin: 0 0 10px;
    font-size: 14px;
}

.problem-box p {
    font-size: 13px;
    color: #666;
    line-height: 1.8;
    white-space: pre-line;
    margin: 0;
}

.repair-image {
    margin-top: 18px;
}

.repair-image img {
    max-width: 100%;
    max-height: 350px;
    object-fit: contain;
    border-radius: 10px;
}

/* HISTORY */
.history-box {
    background: white;
    border-radius: 16px;
    padding: 25px;
    border: 1px solid #edf3ee;
    box-shadow: 0 3px 14px rgba(0,0,0,0.04);
}

.history-box h3 {
    color: #176B3A;
    font-size: 18px;
    margin: 0 0 25px;
}

.timeline {
    position: relative;
    padding-left: 28px;
}

.timeline::before {
    content: "";
    position: absolute;
    left: 7px;
    top: 5px;
    bottom: 5px;
    width: 2px;
    background: #dcecdf;
}

.timeline-item {
    position: relative;
    margin-bottom: 25px;
}

.timeline-item:last-child {
    margin-bottom: 0;
}

.timeline-dot {
    position: absolute;
    left: -28px;
    top: 3px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #218B4B;
    border: 3px solid #dff1e3;
}

.timeline-content {
    background: #f8fbf8;
    padding: 15px;
    border-radius: 10px;
}

.timeline-content strong {
    display: block;
    color: #176B3A;
    font-size: 14px;
    margin-bottom: 7px;
}

.timeline-content p {
    font-size: 13px;
    color: #666;
    margin: 5px 0;
    line-height: 1.6;
}

.timeline-content small {
    color: #999;
    font-size: 11px;
}

/* EMPTY */
.empty {
    text-align: center;
    padding: 30px 10px;
    color: #999;
    font-size: 13px;
}

/* FOOTER */
.footer {
    text-align: center;
    padding: 25px;
    color: #999;
    font-size: 12px;
}

/* MOBILE */
@media (max-width: 600px) {

    .header {
        padding: 15px;
    }

    .header-inner {
        flex-wrap: wrap;
    }

    .header-brand {
        gap: 10px;
    }

    .header-brand img {
        width: 52px;
        height: 52px;
    }

    .header-text h2 {
        font-size: 16px;
    }

    .header-text p {
        font-size: 11px;
    }

    .back-btn {
        padding: 9px 12px;
    }

    .container {
        padding: 20px 13px;
    }

    .page-title {
        font-size: 20px;
    }

    .search-box,
    .detail-box,
    .history-box {
        padding: 17px;
    }

    .search-form {
        flex-direction: column;
    }

    .search-form input {
        width: 100%;
    }

    .search-form button {
        padding: 13px;
    }

    .info-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .detail-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
</head>

<body>

<!-- HEADER -->
<header class="header">
    <div class="header-inner">

        <div class="header-brand">
            <img src="../assets/logo.jpeg" alt="ตราวิทยาลัย">

            <div class="header-text">
                <h2>ระบบแจ้งซ่อมออนไลน์</h2>
                <p>วิทยาลัยเทคนิคนางรอง</p>
            </div>
        </div>

        <a href="dashboard.php" class="back-btn">
            ← กลับหน้าหลัก
        </a>

    </div>
</header>

<main class="container">

    <h1 class="page-title">ติดตามสถานะการแจ้งซ่อม</h1>

    <p class="page-description">
        ตรวจสอบสถานะและความคืบหน้าของรายการแจ้งซ่อมของคุณ
    </p>

    <!-- SEARCH -->
    <section class="search-box">

        <h3>🔎 ค้นหารายการแจ้งซ่อม</h3>

        <form method="POST" action="track.php" class="search-form">

            <input
                type="text"
                name="repair_code"
                placeholder="กรอกรหัสแจ้งซ่อม เช่น REP-20261107-142499"
                value="<?= h($repair_code) ?>"
                required
            >

            <button type="submit">ค้นหา</button>

        </form>

    </section>

    <!-- ERROR -->
    <?php if ($error !== ""): ?>
        <div class="error">
            ⚠️ <?= h($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($repair): ?>

        <!-- REPAIR DETAILS -->
        <section class="detail-box">

            <div class="detail-heading">

                <div>
                    <h3>รายละเอียดการแจ้งซ่อม</h3>

                    <div class="repair-code">
                        รหัสแจ้งซ่อม: <?= h($repair["repair_code"]) ?>
                    </div>
                </div>

                <span class="status <?= h($status_class) ?>">
                    <?= h($status_text) ?>
                </span>

            </div>

            <div class="info-grid">

                <div class="info-item">
                    <label>ประเภทอุปกรณ์</label>
                    <strong>
                        <?= h($repair["equipment_type_name"] ?? "-") ?>
                    </strong>
                </div>

                <div class="info-item">
                    <label>ชื่ออุปกรณ์</label>
                    <strong>
                        <?= h($repair["equipment_name"] ?? "-") ?>
                    </strong>
                </div>

                <div class="info-item">
                    <label>วันที่แจ้งซ่อม</label>
                    <strong>
                        <?= !empty($repair["created_at"])
                            ? h(date("d/m/Y H:i", strtotime($repair["created_at"])))
                            : "-" ?>
                    </strong>
                </div>

                <div class="info-item">
                    <label>สถานที่แจ้งซ่อม</label>
                    <strong>
                        <?= h($repair["location"] ?? "-") ?>
                    </strong>
                </div>

                <div class="info-item">
                    <label>วันที่สะดวกให้เข้าซ่อม</label>
                    <strong>
                        <?= !empty($repair["preferred_date"])
                            ? h(date("d/m/Y", strtotime($repair["preferred_date"])))
                            : "-" ?>
                    </strong>
                </div>

                <div class="info-item">
                    <label>ช่างผู้รับผิดชอบ</label>
                    <strong>
                        <?= h($repair["technician_name"] ?? "ยังไม่ได้มอบหมาย") ?>
                    </strong>
                </div>

                <div class="info-item">
                    <label>วันนัดหมาย</label>
                    <strong>
                        <?= !empty($repair["appointment_date"])
                            ? h(date("d/m/Y", strtotime($repair["appointment_date"])))
                            : "-" ?>
                    </strong>
                </div>

                <div class="info-item">
                    <label>เวลานัดหมาย</label>
                    <strong>
                        <?= !empty($repair["appointment_time"])
                            ? h(date("H:i", strtotime($repair["appointment_time"]))) . " น."
                            : "-" ?>
                    </strong>
                </div>

            </div>

            <div class="problem-box">

                <h4>รายละเอียดปัญหาที่แจ้ง</h4>

                <p><?= h($repair["problem_detail"] ?? "-") ?></p>

            </div>

            <?php if (!empty($repair["image"])): ?>
                <div class="repair-image">

                    <h4>รูปภาพอุปกรณ์ที่แจ้งซ่อม</h4>

                    <img
                        src="../<?= h(ltrim($repair["image"], "/")) ?>"
                        alt="รูปอุปกรณ์ที่แจ้งซ่อม"
                    >

                </div>
            <?php endif; ?>

        </section>

        <!-- HISTORY -->
        <section class="history-box">

            <h3>📋 ประวัติความคืบหน้าการซ่อม</h3>

            <?php if (count($history) > 0): ?>

                <div class="timeline">

                    <?php foreach ($history as $item): ?>

                        <?php
                            $history_status = $item["status"] ?? "";
                            $history_text = $status_labels[$history_status] ?? "อัปเดตสถานะ";
                        ?>

                        <div class="timeline-item">

                            <div class="timeline-dot"></div>

                            <div class="timeline-content">

                                <strong>
                                    <?= h($history_text) ?>
                                </strong>

                                <?php if (!empty($item["note"])): ?>
                                    <p><?= h($item["note"]) ?></p>
                                <?php endif; ?>

                                <?php if (!empty($item["changed_by_name"])): ?>
                                    <p>
                                        ผู้ดำเนินการ: <?= h($item["changed_by_name"]) ?>
                                    </p>
                                <?php endif; ?>

                                <small>
                                    <?= !empty($item["changed_at"])
                                        ? h(date("d/m/Y H:i:s", strtotime($item["changed_at"])))
                                        : "-" ?>
                                </small>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty">
                    ยังไม่มีประวัติการเปลี่ยนแปลงสถานะ
                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</main>

<footer class="footer">
    © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
</footer>

</body>
</html>
