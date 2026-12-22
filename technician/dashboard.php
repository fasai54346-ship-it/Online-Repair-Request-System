
<?php
session_start();
require_once "../db.php";

// ตรวจสอบสิทธิ์ช่างซ่อม
if (
    !isset($_SESSION['user_id']) ||
    $_SESSION['role'] !== 'technician'
) {
    header("Location: ../login.php");
    exit;
}

$technician_id = (int)$_SESSION['user_id'];

// ดึงข้อมูลช่าง
$profile_stmt = $conn->prepare(
    "SELECT full_name, profile_image FROM users WHERE id = ?"
);
$profile_stmt->execute([$technician_id]);
$profile = $profile_stmt->fetch(PDO::FETCH_ASSOC);

$technician_name = $profile['full_name'] ?? $_SESSION['full_name'] ?? 'ช่างซ่อม';
$profile_image = $profile['profile_image'] ?? null;

// จำนวนงานทั้งหมด
$count_stmt = $conn->prepare(
    "SELECT COUNT(*) FROM assignments WHERE technician_id = ?"
);
$count_stmt->execute([$technician_id]);
$total_jobs = (int)$count_stmt->fetchColumn();

// จำนวนงานที่กำลังดำเนินการ
$progress_stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM assignments a
    JOIN repairs r ON a.repair_id = r.id
    WHERE a.technician_id = ?
    AND r.status = 'in_progress'
");
$progress_stmt->execute([$technician_id]);
$progress_jobs = (int)$progress_stmt->fetchColumn();

// จำนวนงานที่ซ่อมเสร็จแล้ว
$completed_stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM assignments a
    JOIN repairs r ON a.repair_id = r.id
    WHERE a.technician_id = ?
    AND r.status = 'completed'
");
$completed_stmt->execute([$technician_id]);
$completed_jobs = (int)$completed_stmt->fetchColumn();

// ดึงรายการงานซ่อมทั้งหมด
$sql = "
    SELECT
        a.id AS assignment_id,
        a.appointment_date,
        a.appointment_time,
        r.id AS repair_id,
        r.repair_code,
        r.equipment_name,
        r.location,
        r.status,
        u.full_name AS customer_name,
        u.phone,
        e.type_name
    FROM assignments a
    JOIN repairs r ON a.repair_id = r.id
    JOIN users u ON r.user_id = u.id
    LEFT JOIN equipment_types e
        ON r.equipment_type_id = e.id
    WHERE a.technician_id = ?
    ORDER BY a.assigned_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute([$technician_id]);
$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// แยกงานที่กำลังดำเนินการและประวัติ
$active_jobs = [];
$history_jobs = [];

foreach ($jobs as $job) {
    if (in_array($job['status'], ['completed', 'cancelled'])) {
        $history_jobs[] = $job;
    } else {
        $active_jobs[] = $job;
    }
}

// ชื่อสถานะ
$status_names = [
    'pending' => 'รอดำเนินการ',
    'confirmed' => 'ยืนยันรับงาน',
    'assigned' => 'มอบหมายช่างแล้ว',
    'in_progress' => 'กำลังดำเนินการ',
    'completed' => 'เสร็จสิ้น',
    'cancelled' => 'ยกเลิก'
];

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function thaiDate($date) {
    if (empty($date)) return '-';

    $time = strtotime($date);
    if (!$time) return '-';

    return date('d/m/', $time) . (date('Y', $time) + 543);
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>แดชบอร์ดช่างซ่อม</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    box-sizing: border-box;
}

:root {
    --green: #198754;
    --green-dark: #146c43;
    --green-light: #d1f5df;
    --green-pale: #eaf8ef;
    --background: #f4f8f5;
    --text: #263b30;
    --muted: #74847a;
    --border: #dce9df;
}

body {
    margin: 0;
    font-family: 'Sarabun', Tahoma, sans-serif;
    background: var(--background);
    color: var(--text);
}

a {
    text-decoration: none;
}

.layout {
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    width: 245px;
    background: var(--green);
    padding: 22px 15px;
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
}

.brand {
    text-align: center;
    padding: 8px 5px 20px;
    border-bottom: 1px solid rgba(255,255,255,.2);
}

.brand img {
    width: 82px;
    height: 82px;
    object-fit: contain;
    background: white;
    border-radius: 50%;
    padding: 5px;
    margin-bottom: 10px;
}

.brand h3 {
    font-size: 17px;
    color: white;
    margin: 0;
}

.brand p {
    font-size: 12px;
    margin: 4px 0;
    color: #e4f5e9;
}

.user-profile {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 19px 5px;
    border-bottom: 1px solid rgba(255,255,255,.2);
}

.user-profile img,
.avatar {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    object-fit: cover;
    background: white;
}

.avatar {
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 22px;
}

.user-info {
    min-width: 0;
}

.user-info strong {
    display: block;
    font-size: 13px;
    color: white;
    overflow-wrap: anywhere;
}

.user-info small {
    display: inline-block;
    color: var(--green-dark);
    background: var(--green-light);
    padding: 3px 10px;
    border-radius: 15px;
    font-size: 11px;
    margin-top: 5px;
}

.menu {
    display: flex;
    flex-direction: column;
    gap: 7px;
    margin-top: 18px;
}

.menu a {
    padding: 12px 14px;
    color: white;
    font-size: 14px;
    font-weight: 600;
    border-radius: 10px;
    transition: .2s;
}

.menu a:hover,
.menu a.active {
    background: var(--green-light);
    color: var(--green-dark);
}

.menu-icon {
    display: inline-block;
    width: 28px;
    font-size: 17px;
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 25px;
}

.sidebar-bottom a {
    display: block;
    padding: 12px;
    color: white;
    font-weight: 600;
    border-radius: 9px;
}

.sidebar-bottom a:hover {
    background: rgba(255,255,255,.15);
}

/* MAIN */

.main {
    flex: 1;
    min-width: 0;
}

.topbar {
    min-height: 70px;
    background: white;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: flex-end;
    align-items: center;
    padding: 12px 30px;
    gap: 20px;
}

.topbar a {
    color: var(--green-dark);
    font-weight: 600;
}

.notification {
    font-size: 21px;
}

.content {
    max-width: 1450px;
    margin: auto;
    padding: 30px;
}

.page-title {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 23px;
}

.title-icon {
    width: 52px;
    height: 52px;
    background: var(--green-light);
    color: var(--green-dark);
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
}

.page-title h1 {
    font-size: 25px;
    margin: 0;
    color: var(--green-dark);
}

.page-title p {
    color: var(--muted);
    margin: 4px 0 0;
    font-size: 13px;
}

/* CHAT */

.chat-area {
    margin-bottom: 22px;
}

.chat-btn {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    background: var(--green);
    color: white;
    padding: 11px 20px;
    border-radius: 10px;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(25,135,84,.15);
    transition: .2s;
}

.chat-btn:hover {
    background: var(--green-dark);
    transform: translateY(-2px);
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 20px;
    border-radius: 16px;
    min-height: 115px;
    background: white;
    box-shadow: 0 4px 15px rgba(25,135,84,.07);
    border: 1px solid var(--border);
}

.stat-icon {
    width: 54px;
    height: 54px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 15px;
    background: var(--green-light);
    color: var(--green-dark);
    font-size: 27px;
    flex-shrink: 0;
}

.stat-card small {
    display: block;
    font-size: 14px;
    color: var(--muted);
}

.stat-card strong {
    display: block;
    font-size: 28px;
    margin-top: 2px;
    color: var(--green);
}

.stat-card strong span {
    font-size: 13px;
    font-weight: 500;
}

/* PANELS */

.dashboard-grid {
    display: grid;
    grid-template-columns: 1.1fr .9fr;
    gap: 18px;
}

.panel {
    background: white;
    padding: 22px;
    border-radius: 16px;
    border: 1px solid var(--border);
    box-shadow: 0 4px 15px rgba(25,135,84,.06);
    min-width: 0;
}

.panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 18px;
}

.panel-header h2 {
    font-size: 18px;
    color: var(--green-dark);
    margin: 0;
}

.panel-header a {
    font-size: 13px;
    color: var(--green);
    white-space: nowrap;
}

/* JOB CARD */

.job-card {
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 16px;
    margin-bottom: 13px;
    transition: .2s;
}

.job-card:hover {
    border-color: var(--green);
    box-shadow: 0 4px 12px rgba(25,135,84,.08);
}

.job-top {
    display: flex;
    gap: 13px;
    align-items: flex-start;
}

.job-icon {
    width: 50px;
    height: 50px;
    background: var(--green-pale);
    color: var(--green);
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 12px;
    font-size: 25px;
    flex-shrink: 0;
}

.job-detail {
    flex: 1;
    min-width: 0;
}

.job-detail h3 {
    margin: 0 0 6px;
    font-size: 15px;
    overflow-wrap: anywhere;
}

.job-detail p {
    margin: 4px 0;
    font-size: 13px;
    color: var(--muted);
}

.job-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 15px;
}

.status {
    display: inline-block;
    padding: 5px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.status.assigned,
.status.pending,
.status.confirmed {
    background: #fff3cd;
    color: #8a6500;
}

.status.in_progress {
    background: #dbeafe;
    color: #1d4ed8;
}

.status.completed {
    background: var(--green-light);
    color: var(--green-dark);
}

.status.cancelled {
    background: #fee2e2;
    color: #b91c1c;
}

.detail-btn {
    display: inline-block;
    background: var(--green);
    color: white;
    padding: 8px 15px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
}

.detail-btn:hover {
    background: var(--green-dark);
}

/* HISTORY */

.history-item {
    display: flex;
    gap: 12px;
    align-items: center;
    padding: 14px 0;
    border-bottom: 1px solid #edf2ee;
}

.history-item:last-child {
    border-bottom: none;
}

.history-icon {
    width: 43px;
    height: 43px;
    border-radius: 12px;
    background: var(--green-pale);
    color: var(--green);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
    flex-shrink: 0;
}

.history-info {
    flex: 1;
    min-width: 0;
}

.history-info strong {
    display: block;
    font-size: 13px;
    overflow-wrap: anywhere;
}

.history-info small {
    display: block;
    color: var(--muted);
    font-size: 12px;
    margin-top: 4px;
}

.history-status {
    text-align: right;
}

/* EMPTY */

.empty {
    text-align: center;
    padding: 35px 10px;
    color: var(--muted);
}

.empty-icon {
    font-size: 40px;
    margin-bottom: 8px;
}

.empty h3 {
    color: var(--green-dark);
    margin: 5px;
    font-size: 16px;
}

/* FOOTER */

.footer {
    text-align: center;
    padding: 25px;
    color: var(--muted);
    font-size: 13px;
}

/* RESPONSIVE */

@media(max-width:1050px) {
    .sidebar {
        width: 220px;
    }

    .dashboard-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width:700px) {
    .layout {
        display: block;
    }

    .sidebar {
        width: 100%;
        padding: 12px;
    }

    .brand {
        display: flex;
        align-items: center;
        text-align: left;
        gap: 12px;
        padding: 5px 5px 12px;
    }

    .brand img {
        width: 55px;
        height: 55px;
        margin: 0;
    }

    .brand h3 {
        font-size: 16px;
    }

    .user-profile {
        padding: 12px 5px;
    }

    .menu {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 6px;
        margin-top: 10px;
    }

    .menu a {
        font-size: 13px;
        padding: 10px;
    }

    .sidebar-bottom {
        padding-top: 5px;
    }

    .topbar {
        min-height: 55px;
        padding: 10px 15px;
    }

    .content {
        padding: 18px 12px;
    }

    .page-title h1 {
        font-size: 20px;
    }

    .stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .stat-card {
        min-height: 90px;
        padding: 14px;
    }

    .panel {
        padding: 15px;
    }

    .panel-header h2 {
        font-size: 16px;
    }

    .job-card {
        padding: 12px;
    }

    .job-footer {
        align-items: flex-start;
    }
}
</style>
</head>

<body>

<div class="layout">

    <aside class="sidebar">

        <div class="brand">
            <img src="../assets/logo.jpeg" alt="ตราวิทยาลัย">
            <div>
                <h3>ระบบแจ้งซ่อมออนไลน์</h3>
                <p>วิทยาลัยเทคนิคนางรอง</p>
            </div>
        </div>

        <a href="../profile.php" class="user-profile">

            <?php if (!empty($profile_image)): ?>

                <img src="<?= h(asset_url($profile_image, '../')) ?>" alt="รูปโปรไฟล์">

            <?php else: ?>

                <div class="avatar">👤</div>

            <?php endif; ?>

            <div class="user-info">
                <strong><?= h($technician_name) ?></strong>
                <small>ช่างซ่อม</small>
            </div>

        </a>

        <nav class="menu">

            <a href="dashboard.php" class="active">
                <span class="menu-icon">⌂</span> แดชบอร์ด
            </a>

            <a href="#jobs">
                <span class="menu-icon">🔧</span> งานที่ได้รับมอบหมาย
            </a>

            <a href="#history">
                <span class="menu-icon">◷</span> ประวัติการซ่อม
            </a>

            <a href="../chat/index.php">
                <span class="menu-icon">💬</span> ติดต่อผู้แจ้ง
            </a>

        </nav>

        <div class="sidebar-bottom">
            <a href="../logout.php">
                <span class="menu-icon">⇥</span> ออกจากระบบ
            </a>
        </div>

    </aside>

    <main class="main">

        <div class="topbar">
            <a href="../chat/index.php" class="notification">🔔</a>
            <a href="../profile.php">
                <?= h($technician_name) ?> ▾
            </a>
        </div>

        <div class="content">

            <div class="page-title">
                <div class="title-icon">🔧</div>
                <div>
                    <h1>แดชบอร์ดช่างซ่อม</h1>
                    <p>ยินดีต้อนรับ <?= h($technician_name) ?> เข้าสู่ระบบจัดการงานซ่อม</p>
                </div>
            </div>

            <div class="chat-area">
                <a href="../chat/index.php" class="chat-btn">
                    💬 แชทออนไลน์
                </a>
            </div>

            <div class="stats">

                <div class="stat-card">
                    <div class="stat-icon">📋</div>
                    <div>
                        <small>งานที่ได้รับ</small>
                        <strong><?= $total_jobs ?> <span>รายการ</span></strong>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">🔧</div>
                    <div>
                        <small>กำลังดำเนินการ</small>
                        <strong><?= $progress_jobs ?> <span>รายการ</span></strong>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">✓</div>
                    <div>
                        <small>เสร็จสิ้น</small>
                        <strong><?= $completed_jobs ?> <span>รายการ</span></strong>
                    </div>
                </div>

            </div>

            <div class="dashboard-grid">

                <section class="panel" id="jobs">

                    <div class="panel-header">
                        <h2>📋 งานที่ต้องดำเนินการ</h2>
                        <a href="#jobs">ดูทั้งหมด →</a>
                    </div>

                    <?php if (count($active_jobs) > 0): ?>

                        <?php foreach ($active_jobs as $job): ?>

                            <div class="job-card">

                                <div class="job-top">

                                    <div class="job-icon">🖥️</div>

                                    <div class="job-detail">

                                        <h3><?= h($job['repair_code']) ?></h3>

                                        <p>🔧 <?= h($job['equipment_name']) ?></p>

                                        <p>📍 <?= h($job['location']) ?></p>

                                        <p>📅 <?= thaiDate($job['appointment_date']) ?></p>

                                        <p>👤 ผู้แจ้ง: <?= h($job['customer_name']) ?></p>

                                    </div>

                                </div>

                                <div class="job-footer">

                                    <span class="status <?= h($job['status']) ?>">
                                        <?= h($status_names[$job['status']] ?? $job['status']) ?>
                                    </span>

                                    <a
                                        href="repair_detail.php?id=<?= (int)$job['repair_id'] ?>"
                                        class="detail-btn"
                                    >
                                        ดูรายละเอียด / ดำเนินการ
                                    </a>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty">
                            <div class="empty-icon">📭</div>
                            <h3>ยังไม่มีงานที่ต้องดำเนินการ</h3>
                            <p>เมื่อมีงานที่ได้รับมอบหมาย จะแสดงที่นี่</p>
                        </div>

                    <?php endif; ?>

                </section>

                <section class="panel" id="history">

                    <div class="panel-header">
                        <h2>📚 ประวัติการซ่อมของฉัน</h2>
                        <a href="#history">ดูทั้งหมด →</a>
                    </div>

                    <?php if (count($history_jobs) > 0): ?>

                        <?php foreach ($history_jobs as $job): ?>

                            <div class="history-item">

                                <div class="history-icon">🖥️</div>

                                <div class="history-info">

                                    <strong><?= h($job['repair_code']) ?></strong>

                                    <small><?= h($job['equipment_name']) ?></small>

                                    <small>📅 <?= thaiDate($job['appointment_date']) ?></small>

                                    <small>📍 <?= h($job['location']) ?></small>

                                </div>

                                <div class="history-status">

                                    <span class="status <?= h($job['status']) ?>">
                                        <?= h($status_names[$job['status']] ?? $job['status']) ?>
                                    </span>

                                    <br><br>

                                    <a
                                        href="repair_detail.php?id=<?= (int)$job['repair_id'] ?>"
                                        class="detail-btn"
                                    >
                                        ดู
                                    </a>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty">
                            <div class="empty-icon">📂</div>
                            <h3>ยังไม่มีประวัติการซ่อม</h3>
                            <p>งานที่ซ่อมเสร็จแล้วจะแสดงที่นี่</p>
                        </div>

                    <?php endif; ?>

                </section>

            </div>

        </div>

        <div class="footer">
            © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
        </div>

    </main>

</div>

</body>
</html>
