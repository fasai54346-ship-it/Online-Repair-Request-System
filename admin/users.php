
<?php
session_start();
require_once "../db.php";

// ตรวจสอบสิทธิ์แอดมิน
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

$admin_id = (int)$_SESSION["user_id"];
$message = "";
$message_type = "";

// ฟังก์ชันป้องกัน XSS
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// ลบผู้ใช้
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_user"])) {
    $delete_id = (int)($_POST["user_id"] ?? 0);

    if ($delete_id <= 0) {
        $message = "ไม่พบผู้ใช้ที่ต้องการลบ";
        $message_type = "error";
    } elseif ($delete_id === $admin_id) {
        $message = "ไม่สามารถลบบัญชีของตัวเองได้";
        $message_type = "error";
    } else {
        try {
            $check = $conn->prepare("SELECT id FROM users WHERE id = ?");
            $check->execute([$delete_id]);

            if (!$check->fetch()) {
                $message = "ไม่พบข้อมูลผู้ใช้";
                $message_type = "error";
            } else {
                $delete = $conn->prepare("DELETE FROM users WHERE id = ?");
                $delete->execute([$delete_id]);

                $message = "ลบผู้ใช้เรียบร้อยแล้ว";
                $message_type = "success";
            }
        } catch (PDOException $e) {
            $message = "ไม่สามารถลบผู้ใช้นี้ได้ เนื่องจากมีข้อมูลที่เกี่ยวข้องกับระบบ";
            $message_type = "error";
        }
    }
}

// ค้นหาและกรองผู้ใช้
$search = trim($_GET["q"] ?? "");
$role_filter = trim($_GET["role"] ?? "");

$sql = "SELECT id, full_name, phone, role FROM users WHERE 1=1";
$params = [];

if ($search !== "") {
    $sql .= " AND (full_name ILIKE ? OR phone ILIKE ?)";
    $params[] = "%".$search."%";
    $params[] = "%".$search."%";
}

if (in_array($role_filter, ["admin", "user", "technician"], true)) {
    $sql .= " AND role = ?";
    $params[] = $role_filter;
}

$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// จำนวนผู้ใช้แต่ละประเภท
$count_stmt = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admins,
        SUM(CASE WHEN role = 'user' THEN 1 ELSE 0 END) AS users,
        SUM(CASE WHEN role = 'technician' THEN 1 ELSE 0 END) AS technicians
    FROM users
");
$counts = $count_stmt->fetch(PDO::FETCH_ASSOC);

$role_names = [
    "admin" => "ผู้ดูแลระบบ",
    "user" => "ผู้แจ้งซ่อม",
    "technician" => "ช่างซ่อม"
];
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>จัดการผู้ใช้ | ระบบแจ้งซ่อมออนไลน์</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: "Tahoma", sans-serif;
    background: #f4f8f5;
    color: #263b30;
}

.header {
    background: #198754;
    color: white;
    padding: 18px 30px;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: 0 3px 12px rgba(0,0,0,.08);
}

.header img {
    width: 55px;
    height: 55px;
    object-fit: contain;
    background: white;
    border-radius: 50%;
    padding: 4px;
}

.header h2 {
    font-size: 20px;
}

.header p {
    font-size: 13px;
    margin-top: 5px;
    opacity: .9;
}

.layout {
    display: flex;
    min-height: calc(100vh - 91px);
}

.sidebar {
    width: 235px;
    background: #198754;
    padding: 22px 14px;
    flex-shrink: 0;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 10px;
    margin-bottom: 7px;
    font-size: 14px;
    transition: .2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #d1f5df;
    color: #146c43;
}

.main {
    flex: 1;
    padding: 30px;
    min-width: 0;
}

.page-title {
    font-size: 25px;
    margin-bottom: 8px;
}

.subtitle {
    color: #74847a;
    margin-bottom: 25px;
    font-size: 14px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(25,135,84,.08);
}

.stat-card p {
    color: #74847a;
    font-size: 13px;
    margin-bottom: 10px;
}

.stat-card h3 {
    color: #198754;
    font-size: 27px;
}

.content-card {
    background: white;
    border-radius: 15px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(25,135,84,.08);
}

.search-form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.search-form input,
.search-form select {
    padding: 11px 13px;
    border: 1px solid #dce9df;
    border-radius: 9px;
    font-size: 14px;
    outline: none;
    background: white;
}

.search-form input {
    flex: 1;
    min-width: 180px;
}

.search-form input:focus,
.search-form select:focus {
    border-color: #198754;
}

.btn {
    border: none;
    padding: 11px 17px;
    border-radius: 9px;
    cursor: pointer;
    font-size: 14px;
    text-decoration: none;
    display: inline-block;
}

.btn-green {
    background: #198754;
    color: white;
}

.btn-green:hover {
    background: #146c43;
}

.btn-gray {
    background: #eaf8ef;
    color: #146c43;
}

.btn-red {
    background: #fee2e2;
    color: #b91c1c;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    background: #eaf8ef;
    color: #146c43;
    text-align: left;
    padding: 14px;
    font-size: 13px;
}

td {
    padding: 14px;
    border-bottom: 1px solid #edf2ee;
    font-size: 14px;
}

tr:hover td {
    background: #f8fcf9;
}

.role {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    background: #eaf8ef;
    color: #146c43;
}

.role-admin {
    background: #ede9fe;
    color: #6d28d9;
}

.role-technician {
    background: #dbeafe;
    color: #1d4ed8;
}

.role-user {
    background: #d1f5df;
    color: #146c43;
}

.message {
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 14px;
}

.success {
    background: #d1f5df;
    color: #146c43;
}

.error {
    background: #fee2e2;
    color: #b91c1c;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #74847a;
}

.action-form {
    display: inline;
}

@media(max-width: 900px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .header {
        padding: 14px;
    }

    .header h2 {
        font-size: 16px;
    }

    .header img {
        width: 45px;
        height: 45px;
    }

    .layout {
        display: block;
    }

    .sidebar {
        width: 100%;
        display: flex;
        overflow-x: auto;
        padding: 10px;
        gap: 5px;
    }

    .sidebar a {
        white-space: nowrap;
        margin: 0;
        padding: 10px 12px;
    }

    .main {
        padding: 18px 12px;
    }

    .stats {
        gap: 10px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-card h3 {
        font-size: 23px;
    }

    .content-card {
        padding: 15px;
    }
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
    <a href="users.php" class="active">จัดการผู้ใช้</a>
    <a href="repairs.php">รายการแจ้งซ่อม</a>
    <a href="reports.php">ดูรายงาน</a>
    <a href="settings.php">ตั้งค่าระบบ</a>
    <a href="../chat/index.php">แชท</a>
    <a href="../profile.php">โปรไฟล์</a>
    <a href="../logout.php">ออกจากระบบ</a>
</aside>

<main class="main">

    <h1 class="page-title">จัดการผู้ใช้</h1>
    <p class="subtitle">จัดการข้อมูลสมาชิกและบัญชีผู้ใช้งานในระบบ</p>

    <?php if ($message !== ""): ?>
        <div class="message <?= h($message_type) ?>">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat-card">
            <p>ผู้ใช้ทั้งหมด</p>
            <h3><?= (int)($counts["total"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <p>ผู้ดูแลระบบ</p>
            <h3><?= (int)($counts["admins"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <p>ผู้แจ้งซ่อม</p>
            <h3><?= (int)($counts["users"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <p>ช่างซ่อม</p>
            <h3><?= (int)($counts["technicians"] ?? 0) ?></h3>
        </div>

    </section>

    <section class="content-card">

        <h3 style="margin-bottom:18px;">รายชื่อผู้ใช้งาน</h3>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="q"
                placeholder="ค้นหาชื่อหรือเบอร์โทรศัพท์"
                value="<?= h($search) ?>"
            >

            <select name="role">
                <option value="">ผู้ใช้ทุกประเภท</option>
                <option value="admin" <?= $role_filter === "admin" ? "selected" : "" ?>>
                    ผู้ดูแลระบบ
                </option>
                <option value="user" <?= $role_filter === "user" ? "selected" : "" ?>>
                    ผู้แจ้งซ่อม
                </option>
                <option value="technician" <?= $role_filter === "technician" ? "selected" : "" ?>>
                    ช่างซ่อม
                </option>
            </select>

            <button type="submit" class="btn btn-green">ค้นหา</button>
            <a href="users.php" class="btn btn-gray">ล้างค่า</a>

        </form>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>ลำดับ</th>
                        <th>ชื่อ-นามสกุล</th>
                        <th>เบอร์โทรศัพท์</th>
                        <th>ประเภทบัญชี</th>
                        <th>จัดการ</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($users) > 0): ?>

                    <?php foreach ($users as $index => $user): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>

                            <td><?= h($user["full_name"]) ?></td>

                            <td><?= h($user["phone"]) ?></td>

                            <td>
                                <?php
                                $role = $user["role"];
                                $role_class = "role-user";

                                if ($role === "admin") {
                                    $role_class = "role-admin";
                                } elseif ($role === "technician") {
                                    $role_class = "role-technician";
                                }
                                ?>
                                <span class="role <?= $role_class ?>">
                                    <?= h($role_names[$role] ?? $role) ?>
                                </span>
                            </td>

                            <td>
                                <?php if ((int)$user["id"] !== $admin_id): ?>
                                    <form method="POST" class="action-form"
                                        onsubmit="return confirm('ต้องการลบผู้ใช้ <?= h($user['full_name']) ?> ใช่หรือไม่?');">

                                        <input type="hidden" name="user_id"
                                            value="<?= (int)$user["id"] ?>">

                                        <button type="submit"
                                            name="delete_user"
                                            value="1"
                                            class="btn btn-red">
                                            ลบผู้ใช้
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span style="color:#74847a;">บัญชีของคุณ</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty">
                            ไม่พบข้อมูลผู้ใช้งาน
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

        <p style="margin-top:15px;color:#74847a;font-size:13px;">
            พบผู้ใช้งาน <?= count($users) ?> รายการ
        </p>

    </section>

</main>
</div>

</body>
</html>
