
<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// โปรไฟล์แอดมิน
$stmt = $conn->prepare("SELECT full_name, profile_image FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

$admin_name = $profile['full_name'] ?? $_SESSION['full_name'] ?? 'ผู้ดูแลระบบ';
$profile_image = $profile['profile_image'] ?? null;

// สถิติ
$total = (int)$conn->query("SELECT COUNT(*) FROM repairs")->fetchColumn();
$pending = (int)$conn->query("SELECT COUNT(*) FROM repairs WHERE status = 'pending'")->fetchColumn();
$progress = (int)$conn->query("SELECT COUNT(*) FROM repairs WHERE status = 'in_progress'")->fetchColumn();
$completed = (int)$conn->query("SELECT COUNT(*) FROM repairs WHERE status = 'completed'")->fetchColumn();

// รายการล่าสุด
$stmt = $conn->query("
    SELECT r.*, e.type_name, u.full_name
    FROM repairs r
    LEFT JOIN equipment_types e ON r.equipment_type_id = e.id
    LEFT JOIN users u ON r.user_id = u.id
    ORDER BY r.created_at DESC
    LIMIT 5
");
$repairs = $stmt->fetchAll(PDO::FETCH_ASSOC);

function h($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function statusText($s) {
    $names = [
        'pending'=>'รอดำเนินการ',
        'confirmed'=>'ยืนยันรับงาน',
        'assigned'=>'มอบหมายช่างแล้ว',
        'in_progress'=>'กำลังดำเนินการ',
        'completed'=>'เสร็จสิ้น',
        'cancelled'=>'ยกเลิก'
    ];
    return $names[$s] ?? $s;
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>แดชบอร์ดผู้ดูแลระบบ</title>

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
    background: var(--background);
    color: var(--text);
    font-family: Sarabun, Tahoma, sans-serif;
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
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
    color: white;
}

.brand {
    text-align: center;
    padding-bottom: 18px;
    border-bottom: 1px solid rgba(255,255,255,.2);
}

.brand img {
    width: 85px;
    height: 85px;
    object-fit: contain;
    background: white;
    border-radius: 50%;
    padding: 5px;
}

.brand h3 {
    font-size: 18px;
    margin: 8px 0 3px;
    color: white;
}

.brand p {
    font-size: 13px;
    margin: 0;
    color: #e5f7eb;
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 18px 5px;
    color: white;
}

.profile img,
.avatar {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    object-fit: cover;
    flex-shrink: 0;
}

.avatar {
    display: grid;
    place-items: center;
    background: white;
    color: var(--green);
    font-size: 22px;
}

.profile strong {
    font-size: 13px;
}

.profile small {
    display: block;
    color: #d1f5df;
}

.menu {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.menu a {
    padding: 12px;
    border-radius: 10px;
    color: white;
    font-weight: 600;
    transition: .2s;
}

.menu a:hover,
.menu a.active {
    background: var(--green-light);
    color: var(--green-dark);
}

.logout {
    margin-top: auto;
    padding: 15px 10px;
    color: white;
    font-weight: bold;
    border-radius: 10px;
}

.logout:hover {
    background: rgba(255,255,255,.15);
}

/* MAIN */
.main {
    flex: 1;
    min-width: 0;
}

.topbar {
    height: 70px;
    background: white;
    display: flex;
    justify-content: flex-end;
    align-items: center;
    padding: 0 30px;
    border-bottom: 1px solid var(--border);
    gap: 20px;
}

.topbar a {
    color: var(--green);
    font-weight: 600;
}

.topbar a:hover {
    color: var(--green-dark);
}

.content {
    padding: 28px;
    max-width: 1500px;
    margin: auto;
}

.heading {
    margin-bottom: 22px;
}

.heading h1 {
    font-size: 25px;
    margin: 0;
    color: var(--green-dark);
}

.heading p {
    color: var(--muted);
    margin: 5px 0;
}

/* STATISTICS */
.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 22px;
}

.stat {
    padding: 20px;
    border-radius: 15px;
    display: flex;
    align-items: center;
    gap: 13px;
    background: white;
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    transition: .2s;
}

.stat:hover {
    transform: translateY(-3px);
}

.stat:nth-child(1),
.stat:nth-child(3) {
    background: var(--green-pale);
}

.stat:nth-child(2) {
    background: #eff8f2;
}

.stat:nth-child(4) {
    background: #f1f8f3;
}

.stat-icon {
    font-size: 27px;
    background: white;
    padding: 12px;
    border-radius: 12px;
}

.stat small {
    display: block;
    color: var(--muted);
}

.stat strong {
    font-size: 27px;
    color: var(--green-dark);
}

.stat strong small {
    display: inline;
    font-size: 12px;
    color: var(--muted);
}

/* PANELS */
.panels {
    display: grid;
    grid-template-columns: .8fr 1.2fr;
    gap: 18px;
}

.panel {
    background: white;
    padding: 20px;
    border-radius: 15px;
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
    min-width: 0;
}

.panel h2 {
    font-size: 18px;
    margin: 0 0 18px;
    color: var(--green-dark);
}

.chart-area {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 22px;
    flex-wrap: wrap;
    padding: 10px;
}

/* DONUT CHART */
.donut {
    width: 165px;
    height: 165px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    position: relative;

    background: conic-gradient(
        #198754 <?= $total ? ($completed/$total*100) : 0 ?>%,
        #55b98a 0 <?= $total ? (($completed+$progress)/$total*100) : 0 ?>%,
        #c7e9d3 0 100%
    );
}

.donut:before {
    content: "";
    position: absolute;
    width: 112px;
    height: 112px;
    background: white;
    border-radius: 50%;
}

.donut div {
    position: relative;
    text-align: center;
    font-size: 23px;
    font-weight: bold;
    color: var(--green-dark);
}

.donut small {
    display: block;
    font-size: 12px;
    font-weight: 400;
    color: var(--muted);
}

.legend p {
    font-size: 13px;
    margin: 12px 0;
}

.dot {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    margin-right: 7px;
}

.green {
    background: #198754;
}

.blue {
    background: #55b98a;
}

.orange {
    background: #c7e9d3;
}

/* TABLE */
.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 580px;
    font-size: 13px;
}

th {
    background: var(--green);
    color: white;
    text-align: left;
    padding: 12px;
    white-space: nowrap;
}

td {
    padding: 12px;
    border-bottom: 1px solid var(--border);
}

tbody tr:hover {
    background: var(--green-pale);
}

.status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    background: var(--green-light);
    color: var(--green-dark);
    white-space: nowrap;
    font-weight: 600;
}

.empty {
    text-align: center;
    padding: 30px;
    color: var(--muted);
}

/* QUICK MENU */
.quick {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    margin-top: 18px;
}

.quick a {
    padding: 18px 8px;
    text-align: center;
    border-radius: 13px;
    background: var(--green-pale);
    color: var(--green-dark);
    font-weight: bold;
    border: 1px solid var(--border);
    transition: .2s;
}

.quick a:hover {
    background: var(--green-light);
    transform: translateY(-3px);
}

.quick span {
    display: block;
    font-size: 25px;
    margin-bottom: 5px;
}

.footer {
    text-align: center;
    padding: 20px;
    color: var(--muted);
    font-size: 13px;
}

/* RESPONSIVE */
@media(max-width:1000px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .panels {
        grid-template-columns: 1fr;
    }
}

@media(max-width:650px) {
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
        gap: 10px;
    }

    .brand img {
        width: 50px;
        height: 50px;
    }

    .brand h3 {
        font-size: 15px;
    }

    .brand p {
        font-size: 12px;
    }

    .profile {
        padding: 10px;
    }

    .menu {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
    }

    .menu a {
        font-size: 13px;
        padding: 9px;
    }

    .logout {
        padding: 10px;
    }

    .topbar {
        height: 50px;
        padding: 0 15px;
    }

    .content {
        padding: 15px 12px;
    }

    .heading h1 {
        font-size: 21px;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }

    .stat {
        padding: 12px;
        gap: 7px;
    }

    .stat-icon {
        font-size: 20px;
        padding: 8px;
    }

    .stat strong {
        font-size: 22px;
    }

    .quick {
        grid-template-columns: repeat(2, 1fr);
    }

    .panel {
        padding: 14px;
    }
}
</style>
</head>

<body>
<div class="layout">

<aside class="sidebar">

    <div class="brand">
        <img src="../assets/logo.jpeg" alt="โลโก้วิทยาลัย">
        <div>
            <h3>ระบบแจ้งซ่อมออนไลน์</h3>
            <p>วิทยาลัยเทคนิคนางรอง</p>
        </div>
    </div>

    <a href="../profile.php" class="profile">
        <?php if($profile_image): ?>
            <img src="<?=h(asset_url($profile_image, '../'))?>" alt="โปรไฟล์">
        <?php else: ?>
            <div class="avatar">👤</div>
        <?php endif; ?>

        <div>
            <strong><?=h($admin_name)?></strong>
            <small>ผู้ดูแลระบบ</small>
        </div>
    </a>

    <nav class="menu">
        <a href="dashboard.php" class="active">📊 แดชบอร์ด</a>
        <a href="users.php">👥 จัดการผู้ใช้</a>
        <a href="repairs.php">🔧 จัดการการแจ้งซ่อม</a>
        <a href="reports.php">📈 รายงานสถิติ</a>
        <a href="settings.php">⚙️ ตั้งค่าระบบ</a>
        <a href="../chat/index.php">💬 แชทออนไลน์</a>
    </nav>

    <a class="logout" href="../logout.php">⇥ ออกจากระบบ</a>

</aside>

<main class="main">

    <div class="topbar">
        <a href="../chat/index.php">🔔</a>
        <a href="../profile.php"><?=h($admin_name)?> ▾</a>
    </div>

    <div class="content">

        <div class="heading">
            <h1>📊 แดชบอร์ดผู้ดูแลระบบ</h1>
            <p>ภาพรวมการแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง</p>
        </div>

        <div class="stats">

            <div class="stat">
                <div class="stat-icon">🔧</div>
                <div>
                    <small>คำร้องทั้งหมด</small>
                    <strong><?= $total ?> <small>รายการ</small></strong>
                </div>
            </div>

            <div class="stat">
                <div class="stat-icon">🕒</div>
                <div>
                    <small>กำลังดำเนินการ</small>
                    <strong><?= $progress ?> <small>รายการ</small></strong>
                </div>
            </div>

            <div class="stat">
                <div class="stat-icon">✔</div>
                <div>
                    <small>เสร็จสิ้น</small>
                    <strong><?= $completed ?> <small>รายการ</small></strong>
                </div>
            </div>

            <div class="stat">
                <div class="stat-icon">⏳</div>
                <div>
                    <small>รอดำเนินการ</small>
                    <strong><?= $pending ?> <small>รายการ</small></strong>
                </div>
            </div>

        </div>

        <div class="panels">

            <section class="panel">
                <h2>📊 สถิติการแจ้งซ่อม</h2>

                <div class="chart-area">

                    <div class="donut">
                        <div>
                            <?= $total ?>
                            <small>รายการ</small>
                        </div>
                    </div>

                    <div class="legend">
                        <p><i class="dot orange"></i>รอดำเนินการ <?= $pending ?></p>
                        <p><i class="dot blue"></i>กำลังดำเนินการ <?= $progress ?></p>
                        <p><i class="dot green"></i>เสร็จสิ้น <?= $completed ?></p>
                    </div>

                </div>
            </section>

            <section class="panel">
                <h2>📋 รายการล่าสุด</h2>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>เลขที่คำร้อง</th>
                                <th>ผู้แจ้ง</th>
                                <th>ประเภท</th>
                                <th>สถานะ</th>
                                <th>วันที่แจ้ง</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if($repairs): foreach($repairs as $r): ?>
                            <tr>
                                <td><?=h($r['repair_code'])?></td>
                                <td><?=h($r['full_name'] ?? '-')?></td>
                                <td><?=h($r['type_name'] ?? '-')?></td>
                                <td>
                                    <span class="status">
                                        <?=h(statusText($r['status']))?>
                                    </span>
                                </td>
                                <td><?=h($r['created_at'])?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr>
                                <td colspan="5" class="empty">
                                    ยังไม่มีรายการแจ้งซ่อม
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>

                    </table>
                </div>
            </section>

        </div>

        <div class="quick">
            <a href="users.php">
                <span>👥</span>
                จัดการผู้ใช้
            </a>

            <a href="repairs.php">
                <span>🔧</span>
                จัดการงานซ่อม
            </a>

            <a href="reports.php">
                <span>📈</span>
                ดูรายงาน
            </a>

            <a href="settings.php">
                <span>⚙️</span>
                ตั้งค่าระบบ
            </a>
        </div>

    </div>

    <div class="footer">
        © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
    </div>

</main>
</div>
</body>
</html>
