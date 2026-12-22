
<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

$user_id = (int)$_SESSION["user_id"];
$full_name = $_SESSION["full_name"] ?? "ผู้ใช้งาน";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $target_id = (int)($_POST["target_id"] ?? 0);

    if ($target_id <= 0 || $target_id === $user_id) {
        $error = "กรุณาเลือกผู้ใช้งานที่ต้องการสนทนา";
    } else {

        $check = $conn->prepare("
            SELECT id FROM users
            WHERE id = ? LIMIT 1
        ");
        $check->execute([$target_id]);

        if (!$check->fetch()) {
            $error = "ไม่พบผู้ใช้งานนี้";
        } else {

            try {
                $conn->beginTransaction();

                $find = $conn->prepare("
                    SELECT cr.id
                    FROM chat_rooms cr
                    INNER JOIN chat_room_members m1
                        ON cr.id = m1.room_id
                    INNER JOIN chat_room_members m2
                        ON cr.id = m2.room_id
                    WHERE cr.room_type = 'private'
                    AND m1.user_id = ?
                    AND m2.user_id = ?
                    AND (
                        SELECT COUNT(*)
                        FROM chat_room_members mx
                        WHERE mx.room_id = cr.id
                    ) = 2
                    LIMIT 1
                ");

                $find->execute([$user_id, $target_id]);
                $existing_room = $find->fetch(PDO::FETCH_ASSOC);

                if ($existing_room) {

                    $room_id = (int)$existing_room["id"];

                } else {

                    $create = $conn->prepare("
                        INSERT INTO chat_rooms
                            (room_type, repair_id, created_by)
                        VALUES ('private', NULL, ?)
                    ");

                    $create->execute([$user_id]);
                    $room_id = (int)$conn->lastInsertId();

                    $add_member = $conn->prepare("
                        INSERT INTO chat_room_members
                            (room_id, user_id)
                        VALUES (?, ?)
                    ");

                    $add_member->execute([$room_id, $user_id]);
                    $add_member->execute([$room_id, $target_id]);
                }

                $conn->commit();

                header("Location: room.php?id=" . $room_id);
                exit;

            } catch (Exception $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $error = "ไม่สามารถสร้างห้องแชทได้ กรุณาลองใหม่";
            }
        }
    }
}

// รายชื่อผู้ใช้งาน
$stmt = $conn->prepare("
    SELECT id, full_name, role
    FROM users
    WHERE id != ?
    ORDER BY
        CASE
            WHEN role = 'admin' THEN 1
            WHEN role = 'technician' THEN 2
            ELSE 3
        END,
        full_name ASC
");

$stmt->execute([$user_id]);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

function roleName($role) {
    switch ($role) {
        case "admin":
            return "ผู้ดูแลระบบ";
        case "technician":
            return "ช่างซ่อม";
        case "user":
            return "ผู้ใช้งาน";
        default:
            return "สมาชิก";
    }
}

function roleIcon($role) {
    switch ($role) {
        case "admin":
            return "🛡️";
        case "technician":
            return "🔧";
        default:
            return "👤";
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>เริ่มแชทใหม่ | วิทยาลัยเทคนิคนางรอง</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Tahoma, Arial, sans-serif;
    background: #f4faf5;
    color: #263b2d;
}

/* HEADER */
.header {
    background: linear-gradient(135deg, #16a34a, #22c55e);
    padding: 22px 18px;
    color: white;
    box-shadow: 0 4px 15px rgba(22,163,74,.15);
}

.header-content {
    max-width: 900px;
    margin: auto;
    display: flex;
    align-items: center;
    gap: 14px;
}

.logo {
    width: 60px;
    height: 60px;
    object-fit: contain;
    background: white;
    padding: 5px;
    border-radius: 15px;
}

.header h2 {
    margin: 0 0 7px;
    font-size: 22px;
}

.header p {
    margin: 0;
    font-size: 14px;
}

/* MAIN */
.container {
    max-width: 900px;
    margin: 30px auto;
    padding: 0 17px;
}

.top-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
}

.top-bar h3 {
    margin: 0;
    font-size: 20px;
    color: #166534;
}

.back-btn {
    display: inline-block;
    text-decoration: none;
    background: white;
    color: #16a34a;
    border: 1px solid #bbebc9;
    padding: 10px 15px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: bold;
    transition: .2s;
}

.back-btn:hover {
    background: #dcfce7;
}

/* USER LIST */
.user-list {
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.user-card {
    display: flex;
    align-items: center;
    gap: 14px;
    background: white;
    padding: 16px;
    border: 1px solid #e4f3e7;
    border-radius: 17px;
    box-shadow: 0 3px 12px rgba(0,0,0,.035);
    transition: .2s;
}

.user-card:hover {
    background: #f0fdf4;
    border-color: #86efac;
    transform: translateY(-2px);
}

.avatar {
    width: 52px;
    height: 52px;
    min-width: 52px;
    border-radius: 17px;
    background: #dcfce7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

.user-info {
    flex: 1;
    min-width: 0;
}

.user-info h4 {
    margin: 0 0 6px;
    color: #15803d;
    font-size: 16px;
}

.user-info p {
    margin: 0;
    color: #7b8c80;
    font-size: 13px;
}

.chat-btn {
    border: none;
    background: #16a34a;
    color: white;
    padding: 11px 19px;
    border-radius: 12px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    transition: .2s;
}

.chat-btn:hover {
    background: #15803d;
    transform: translateY(-2px);
}

.error {
    background: #fee2e2;
    color: #b91c1c;
    padding: 13px 16px;
    border-radius: 12px;
    margin-bottom: 18px;
}

.empty {
    text-align: center;
    background: white;
    padding: 50px 20px;
    border-radius: 18px;
    color: #829087;
    border: 1px solid #e4f3e7;
}

.empty-icon {
    font-size: 50px;
    margin-bottom: 12px;
}

.footer {
    text-align: center;
    color: #9aaa9f;
    font-size: 12px;
    padding: 25px 15px;
}

@media(max-width:550px) {

    .header h2 {
        font-size: 19px;
    }

    .logo {
        width: 52px;
        height: 52px;
    }

    .container {
        margin: 22px auto;
        padding: 0 13px;
    }

    .top-bar {
        align-items: flex-start;
        flex-direction: column;
    }

    .back-btn {
        width: 100%;
        text-align: center;
    }

    .user-card {
        padding: 13px;
        gap: 10px;
    }

    .avatar {
        width: 44px;
        height: 44px;
        min-width: 44px;
        font-size: 21px;
    }

    .user-info h4 {
        font-size: 14px;
    }

    .chat-btn {
        padding: 10px 12px;
        font-size: 12px;
    }
}
</style>
</head>

<body>

<div class="header">
    <div class="header-content">

        <img
            src="../assets/logo.jpeg"
            class="logo"
            alt="ตราวิทยาลัย"
        >

        <div>
            <h2>💬 เริ่มแชทใหม่</h2>
            <p>
                วิทยาลัยเทคนิคนางรอง ·
                ยินดีต้อนรับ <?= htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') ?>
            </p>
        </div>

    </div>
</div>

<div class="container">

    <div class="top-bar">

        <h3>💚 เลือกผู้ที่ต้องการสนทนา</h3>

        <a href="index.php" class="back-btn">
            ← กลับรายการแชท
        </a>

    </div>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if (count($users) > 0): ?>

        <div class="user-list">

            <?php foreach ($users as $user): ?>

                <div class="user-card">

                    <div class="avatar">
                        <?= roleIcon($user["role"]) ?>
                    </div>

                    <div class="user-info">

                        <h4>
                            <?= htmlspecialchars($user["full_name"], ENT_QUOTES, 'UTF-8') ?>
                        </h4>

                        <p>
                            <?= roleName($user["role"]) ?>
                        </p>

                    </div>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="target_id"
                            value="<?= (int)$user["id"] ?>"
                        >

                        <button type="submit" class="chat-btn">
                            💬 แชท
                        </button>

                    </form>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty">

            <div class="empty-icon">💬</div>

            <h3>ยังไม่มีผู้ใช้งานคนอื่น</h3>

            <p>ยังไม่มีสมาชิกให้เลือกสนทนา</p>

        </div>

    <?php endif; ?>

</div>

<div class="footer">
    ระบบแจ้งซ่อมออนไลน์ · วิทยาลัยเทคนิคนางรอง
</div>

</body>
</html>
