
<?php
session_start();
require_once '../db.php';

// ตรวจสอบสิทธิ์ผู้ใช้งาน
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "user") {
    header("Location: ../login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

// ดึงข้อมูลโปรไฟล์
$profile_stmt = $conn->prepare("
    SELECT full_name, profile_image
    FROM users
    WHERE id = ?
");
$profile_stmt->execute([$user_id]);
$profile = $profile_stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$full_name = $profile["full_name"] ?? ($_SESSION["full_name"] ?? "ผู้ใช้งาน");
$profile_image = $profile["profile_image"] ?? "";

$profile_src = "";
if (!empty($profile_image)) {
    $profile_src = asset_url($profile_image, "../");
}

// นับจำนวนงานแจ้งซ่อม
$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending,
        COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) AS repairing,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) AS completed
    FROM repairs
    WHERE user_id = ?
");
$stmt->execute([$user_id]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

// ดึงรายการแจ้งซ่อมล่าสุด
$recent_stmt = $conn->prepare("
    SELECT repair_code, equipment_name, status, created_at
    FROM repairs
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 5
");
$recent_stmt->execute([$user_id]);
$recent_repairs = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);

// แปลสถานะ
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
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>หน้าหลักผู้แจ้งซ่อม | ระบบแจ้งซ่อมออนไลน์</title>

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
    font-family: Tahoma, sans-serif;
    background: var(--background);
    color: var(--text);
}

/* SIDEBAR */
.sidebar {
    width: 260px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: var(--green);
    color: white;
    padding: 22px 16px;
    display: flex;
    flex-direction: column;
    z-index: 1000;
    transition: 0.3s;
    box-shadow: 2px 0 15px rgba(0,0,0,0.08);
    overflow-y: auto;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 5px 8px 25px;
    border-bottom: 1px solid rgba(255,255,255,0.2);
}

.brand img {
    width: 52px;
    height: 52px;
    object-fit: contain;
    background: white;
    border-radius: 50%;
    padding: 4px;
}

.brand-text h3 {
    margin: 0;
    font-size: 16px;
    color: white;
}

.brand-text p {
    margin: 5px 0 0;
    font-size: 11px;
    color: #e4f6ea;
}

.side-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 20px 8px;
    border-bottom: 1px solid rgba(255,255,255,0.2);
}

.side-profile img,
.avatar-placeholder {
    width: 43px;
    height: 43px;
    border-radius: 50%;
    object-fit: cover;
    background: white;
    border: 2px solid rgba(255,255,255,0.7);
}

.avatar-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--green);
    font-size: 22px;
}

.side-profile strong {
    display: block;
    font-size: 13px;
    color: white;
}

.side-profile small {
    display: block;
    margin-top: 5px;
    font-size: 11px;
    color: #e4f6ea;
}

.menu-label {
    font-size: 11px;
    color: #d9f1e1;
    padding: 22px 10px 10px;
}

.side-menu {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.side-menu a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 14px;
    border-radius: 10px;
    color: white;
    text-decoration: none;
    font-size: 14px;
    transition: 0.2s;
}

.side-menu a:hover,
.side-menu a.active {
    background: var(--green-light);
    color: var(--green-dark);
}

.side-menu a.active {
    font-weight: bold;
}

.menu-icon {
    width: 23px;
    text-align: center;
    font-size: 19px;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid rgba(255,255,255,0.2);
    padding-top: 15px;
}

.sidebar-bottom a {
    display: block;
    padding: 12px;
    color: white;
    text-decoration: none;
    border-radius: 9px;
    font-size: 14px;
}

.sidebar-bottom a:hover {
    background: #fce9e7;
    color: #c65e56;
}

/* MAIN */
.main-content {
    margin-left: 260px;
    min-height: 100vh;
    background: var(--background);
}

.topbar {
    background: white;
    height: 75px;
    padding: 0 35px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04);
    border-bottom: 1px solid var(--border);
}

.topbar h2 {
    margin: 0;
    color: var(--green-dark);
    font-size: 19px;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--text);
    font-size: 13px;
}

.topbar-right img,
.topbar-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    object-fit: cover;
    background: var(--green-light);
}

.topbar-avatar {
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 20px;
}

.content {
    max-width: 1350px;
    margin: auto;
    padding: 30px 35px;
}

/* MOBILE TOPBAR */
.mobile-topbar {
    display: none;
    background: white;
    padding: 13px 18px;
    align-items: center;
    gap: 13px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04);
}

.mobile-topbar h3 {
    margin: 0;
    color: var(--green-dark);
    font-size: 16px;
}

.menu-toggle {
    border: none;
    background: var(--green-light);
    color: var(--green-dark);
    font-size: 24px;
    width: 40px;
    height: 40px;
    border-radius: 10px;
    cursor: pointer;
}

.overlay {
    display: none;
}

/* WELCOME */
.welcome {
    background: linear-gradient(120deg, #198754, #239b63);
    border-radius: 16px;
    padding: 32px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    box-shadow: var(--shadow);
}

.welcome h1 {
    color: white;
    font-size: 25px;
    margin: 0 0 12px;
}

.welcome p {
    color: #e4f6ea;
    margin: 7px 0;
    font-size: 14px;
    line-height: 1.7;
}

.welcome-icon {
    font-size: 65px;
    padding: 10px;
}

/* SECTION */
.section-title {
    color: var(--green-dark);
    font-size: 19px;
    margin: 28px 0 17px;
}

/* STATISTICS */
.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
}

.stat-card {
    background: white;
    border-radius: 14px;
    padding: 21px;
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
    transition: 0.2s;
}

.stat-card:hover {
    transform: translateY(-3px);
    border-color: #a8d8b9;
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.stat-card h3 {
    font-size: 13px;
    color: var(--muted);
    font-weight: normal;
    margin: 0;
}

.stat-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

.icon-green {
    background: #d1f5df;
}

.icon-orange {
    background: #fff2d9;
}

.icon-blue {
    background: #e0f0f8;
}

.icon-purple {
    background: #eee7f8;
}

.stat-number {
    font-size: 30px;
    font-weight: bold;
    color: var(--green);
    margin-top: 14px;
}

/* QUICK MENU */
.quick-menu {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 17px;
}

.quick-card {
    background: white;
    border-radius: 14px;
    padding: 23px;
    text-decoration: none;
    color: var(--text);
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    transition: 0.2s;
}

.quick-card:hover {
    transform: translateY(-4px);
    border-color: var(--green);
    box-shadow: 0 8px 20px rgba(25,135,84,0.12);
}

.quick-icon {
    width: 48px;
    height: 48px;
    background: var(--green-light);
    color: var(--green-dark);
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
    margin-bottom: 15px;
}

.quick-card h3 {
    margin: 0 0 9px;
    color: var(--green-dark);
    font-size: 16px;
}

.quick-card p {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
}

/* RECENT REPAIRS */
.recent-box {
    background: white;
    border-radius: 14px;
    padding: 22px;
    margin-top: 28px;
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
}

.recent-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 17px;
}

.recent-heading h2 {
    color: var(--green-dark);
    font-size: 18px;
    margin: 0;
}

.view-all {
    color: var(--green);
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
}

.view-all:hover {
    text-decoration: underline;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 550px;
}

th {
    background: var(--green);
    color: white;
    font-size: 13px;
    text-align: left;
    padding: 14px;
}

td {
    padding: 14px 13px;
    background: white;
    border-bottom: 1px solid var(--border);
    font-size: 13px;
}

tr:hover td {
    background: #f0faf3;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    white-space: nowrap;
}

.status.pending {
    background: #fff2d9;
    color: #a66a00;
}

.status.confirmed,
.status.assigned {
    background: #e6f0f8;
    color: #386d9e;
}

.status.working {
    background: #eee7f8;
    color: #7057a5;
}

.status.completed {
    background: #d1f5df;
    color: #146c43;
}

.status.cancelled {
    background: #fce9e7;
    color: #b44e48;
}

.status-default {
    background: #eeeeee;
    color: #666666;
}

.empty {
    text-align: center;
    color: var(--muted);
    padding: 35px 10px;
    font-size: 14px;
}

.footer {
    text-align: center;
    padding: 25px 10px;
    color: var(--muted);
    font-size: 12px;
}

/* RESPONSIVE */
@media (max-width: 1100px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .quick-menu {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 760px) {
    .sidebar {
        transform: translateX(-100%);
    }

    .sidebar.show {
        transform: translateX(0);
    }

    .main-content {
        margin-left: 0;
    }

    .mobile-topbar {
        display: flex;
    }

    .topbar {
        display: none;
    }

    .overlay.show {
        display: block;
        position: fixed;
        inset: 0;
        background: rgba(0,0,0,0.35);
        z-index: 999;
    }

    .content {
        padding: 20px 15px;
    }

    .welcome {
        padding: 22px;
    }

    .welcome h1 {
        font-size: 20px;
    }

    .welcome-icon {
        font-size: 45px;
    }
}

@media (max-width: 480px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
        gap: 10px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-card h3 {
        font-size: 11px;
    }

    .stat-number {
        font-size: 25px;
    }

    .stat-icon {
        width: 34px;
        height: 34px;
        font-size: 17px;
    }

    .quick-menu {
        grid-template-columns: 1fr;
    }

    .welcome-icon {
        display: none;
    }

    .recent-box {
        padding: 15px;
    }
}
</style>
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">

    <div class="brand">
        <img src="../assets/logo.jpeg" alt="ตราวิทยาลัย">

        <div class="brand-text">
            <h3>ระบบแจ้งซ่อมออนไลน์</h3>
            <p>วิทยาลัยเทคนิคนางรอง</p>
        </div>
    </div>

    <div class="side-profile">

        <?php if (!empty($profile_src)): ?>
            <img src="<?= htmlspecialchars($profile_src, ENT_QUOTES, 'UTF-8') ?>" alt="รูปโปรไฟล์">
        <?php else: ?>
            <div class="avatar-placeholder">👤</div>
        <?php endif; ?>

        <div>
            <strong><?= htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') ?></strong>
            <small>ผู้แจ้งซ่อม</small>
        </div>

    </div>

    <div class="menu-label">เมนูหลัก</div>

    <nav class="side-menu">

        <a href="dashboard.php" class="active">
            <span class="menu-icon">🏠</span>
            หน้าหลัก
        </a>

        <a href="repair.php">
            <span class="menu-icon">🔧</span>
            แจ้งซ่อมอุปกรณ์
        </a>

        <a href="track.php">
            <span class="menu-icon">📋</span>
            ติดตามสถานะ
        </a>

        <a href="history.php">
            <span class="menu-icon">📁</span>
            ประวัติการแจ้งซ่อม
        </a>

        <a href="../chat/index.php">
            <span class="menu-icon">💬</span>
            แชทออนไลน์
        </a>

    </nav>

    <div class="menu-label">บัญชีผู้ใช้งาน</div>

    <nav class="side-menu">
        <a href="../profile.php">
            <span class="menu-icon">👤</span>
            ข้อมูลส่วนตัว
        </a>
    </nav>

    <div class="sidebar-bottom">
        <a href="../logout.php" onclick="return confirm('ต้องการออกจากระบบหรือไม่?')">
            🚪 ออกจากระบบ
        </a>
    </div>

</aside>

<div class="overlay" id="overlay" onclick="closeSidebar()"></div>

<!-- MAIN CONTENT -->
<div class="main-content">

    <div class="topbar">
        <h2>หน้าหลักผู้แจ้งซ่อม</h2>

        <div class="topbar-right">

            <?php if (!empty($profile_src)): ?>
                <img src="<?= htmlspecialchars($profile_src, ENT_QUOTES, 'UTF-8') ?>" alt="โปรไฟล์">
            <?php else: ?>
                <div class="topbar-avatar">👤</div>
            <?php endif; ?>

            <span><?= htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') ?></span>

        </div>
    </div>

    <div class="mobile-topbar">
        <button class="menu-toggle" id="menuToggle" type="button">☰</button>
        <h3>ระบบแจ้งซ่อมออนไลน์</h3>
    </div>

    <main class="content">

        <!-- ยินดีต้อนรับ -->
        <section class="welcome">

            <div>
                <h1>ยินดีต้อนรับ คุณ<?= htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') ?> 👋</h1>

                <p>เข้าสู่ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง</p>

                <p>คุณสามารถแจ้งซ่อมอุปกรณ์และติดตามสถานะการซ่อมได้จากหน้านี้</p>
            </div>

            <div class="welcome-icon">🛠️</div>

        </section>

        <!-- สถิติ -->
        <h2 class="section-title">ภาพรวมการแจ้งซ่อม</h2>

        <section class="stats">

            <div class="stat-card">
                <div class="stat-top">
                    <h3>รายการทั้งหมด</h3>
                    <div class="stat-icon icon-green">📋</div>
                </div>

                <div class="stat-number">
                    <?= (int)($stats["total"] ?? 0) ?>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <h3>รอดำเนินการ</h3>
                    <div class="stat-icon icon-orange">⏳</div>
                </div>

                <div class="stat-number">
                    <?= (int)($stats["pending"] ?? 0) ?>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <h3>กำลังดำเนินการ</h3>
                    <div class="stat-icon icon-blue">🔧</div>
                </div>

                <div class="stat-number">
                    <?= (int)($stats["repairing"] ?? 0) ?>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <h3>ซ่อมเสร็จแล้ว</h3>
                    <div class="stat-icon icon-purple">✅</div>
                </div>

                <div class="stat-number">
                    <?= (int)($stats["completed"] ?? 0) ?>
                </div>
            </div>

        </section>

        <!-- เมนูใช้งานด่วน -->
        <h2 class="section-title">เมนูการใช้งาน</h2>

        <section class="quick-menu">

            <a href="repair.php" class="quick-card">
                <div class="quick-icon">🔧</div>
                <h3>แจ้งซ่อมอุปกรณ์</h3>
                <p>กรอกข้อมูลอุปกรณ์และรายละเอียดปัญหาที่ต้องการแจ้งซ่อม</p>
            </a>

            <a href="track.php" class="quick-card">
                <div class="quick-icon">📋</div>
                <h3>ติดตามสถานะ</h3>
                <p>ตรวจสอบสถานะและความคืบหน้าของรายการแจ้งซ่อม</p>
            </a>

            <a href="history.php" class="quick-card">
                <div class="quick-icon">📁</div>
                <h3>ประวัติการแจ้งซ่อม</h3>
                <p>ดูรายการแจ้งซ่อมที่เคยส่งเข้าระบบทั้งหมด</p>
            </a>

        </section>

        <!-- รายการล่าสุด -->
        <section class="recent-box">

            <div class="recent-heading">
                <h2>รายการแจ้งซ่อมล่าสุด</h2>
                <a href="history.php" class="view-all">ดูประวัติทั้งหมด →</a>
            </div>

            <?php if (count($recent_repairs) > 0): ?>

                <div class="table-wrap">

                    <table>
                        <thead>
                            <tr>
                                <th>รหัสแจ้งซ่อม</th>
                                <th>อุปกรณ์</th>
                                <th>วันที่แจ้ง</th>
                                <th>สถานะ</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($recent_repairs as $repair): ?>

                                <?php
                                    $status = $repair["status"] ?? "";
                                    $status_text = $status_labels[$status] ?? "ไม่ระบุสถานะ";
                                    $status_class = $status_classes[$status] ?? "status-default";
                                ?>

                                <tr>
                                    <td>
                                        <?= htmlspecialchars($repair["repair_code"] ?? "-", ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($repair["equipment_name"] ?? "-", ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?php
                                        if (!empty($repair["created_at"])) {
                                            echo date("d/m/Y H:i", strtotime($repair["created_at"]));
                                        } else {
                                            echo "-";
                                        }
                                        ?>
                                    </td>

                                    <td>
                                        <span class="status <?= htmlspecialchars($status_class, ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars($status_text, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

            <?php else: ?>

                <div class="empty">
                    ยังไม่มีรายการแจ้งซ่อม
                    <br><br>
                    <a href="repair.php" class="view-all">
                        คลิกที่นี่เพื่อแจ้งซ่อมรายการแรก
                    </a>
                </div>

            <?php endif; ?>

        </section>

    </main>

    <footer class="footer">
        © ระบบแจ้งซ่อมออนไลน์ วิทยาลัยเทคนิคนางรอง
    </footer>

</div>

<script>
const sidebar = document.getElementById("sidebar");
const overlay = document.getElementById("overlay");
const menuToggle = document.getElementById("menuToggle");

function openSidebar() {
    sidebar.classList.add("show");
    overlay.classList.add("show");
}

function closeSidebar() {
    sidebar.classList.remove("show");
    overlay.classList.remove("show");
}

menuToggle.addEventListener("click", openSidebar);

// กดเมนูแล้วปิด Sidebar บนมือถือ
document.querySelectorAll(".side-menu a").forEach(function(link) {
    link.addEventListener("click", function() {
        if (window.innerWidth <= 760) {
            closeSidebar();
        }
    });
});

// กด ESC เพื่อปิด Sidebar
document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        closeSidebar();
    }
});
</script>

</body>
</html>
