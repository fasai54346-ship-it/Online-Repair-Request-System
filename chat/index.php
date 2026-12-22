
<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];
$full_name = $_SESSION["full_name"] ?? "ผู้ใช้งาน";
$role = $_SESSION["role"] ?? "user";

$dashboard_url = "../user/dashboard.php";

if ($role === "technician") {
    $dashboard_url = "../technician/dashboard.php";
} elseif ($role === "admin") {
    $dashboard_url = "../admin/dashboard.php";
}

// ดึงรายการห้องแชท
$sql = "
    SELECT
        cr.id,
        cr.room_type,
        cr.repair_id,
        cr.created_at,
        r.repair_code,
        r.equipment_name,

        (
            SELECT string_agg(u.full_name, ', ')
            FROM chat_room_members crm2
            JOIN users u ON crm2.user_id = u.id
            WHERE crm2.room_id = cr.id
            AND crm2.user_id != :other_id
        ) AS other_members,

        (
            SELECT cm.message
            FROM chat_messages cm
            WHERE cm.room_id = cr.id
            ORDER BY cm.id DESC
            LIMIT 1
        ) AS last_message,

        (
            SELECT cm.created_at
            FROM chat_messages cm
            WHERE cm.room_id = cr.id
            ORDER BY cm.id DESC
            LIMIT 1
        ) AS last_message_time,

        (
            SELECT COUNT(*)
            FROM chat_messages unread
            WHERE unread.room_id = cr.id
            AND unread.sender_id != :sender_id
            AND unread.created_at > COALESCE(
                crm.last_read_at,
                '1970-01-01 00:00:00'
            )
        ) AS unread_count

    FROM chat_rooms cr

    INNER JOIN chat_room_members crm
        ON cr.id = crm.room_id

    LEFT JOIN repairs r
        ON cr.repair_id = r.id

    WHERE crm.user_id = :current_user

    ORDER BY
        COALESCE(
            (
                SELECT MAX(cm2.created_at)
                FROM chat_messages cm2
                WHERE cm2.room_id = cr.id
            ),
            cr.created_at
        ) DESC
";

$stmt = $conn->prepare($sql);

$stmt->execute([
    ":other_id" => $user_id,
    ":sender_id" => $user_id,
    ":current_user" => $user_id
]);

$rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_unread = 0;

foreach ($rooms as $room) {
    $total_unread += (int)$room["unread_count"];
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>ระบบแชทออนไลน์ | วิทยาลัยเทคนิคนางรอง</title>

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
    color: white;
    padding: 23px 20px;
    box-shadow: 0 4px 15px rgba(22,163,74,.15);
}

.header-content {
    max-width: 1000px;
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
    padding: 5px;
    border-radius: 16px;
}

.header-text h2 {
    margin: 0 0 7px;
    font-size: 23px;
}

.header-text p {
    margin: 0;
    font-size: 14px;
    opacity: .95;
}

/* MAIN */
.container {
    max-width: 1000px;
    margin: 30px auto;
    padding: 0 18px;
}

.top-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.top-bar h3 {
    margin: 0;
    font-size: 21px;
}

.top-actions {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.btn {
    padding: 11px 17px;
    border-radius: 12px;
    text-decoration: none;
    font-size: 14px;
    font-weight: bold;
    transition: .2s;
}

.new-chat-btn {
    background: #16a34a;
    color: white;
    box-shadow: 0 4px 10px rgba(22,163,74,.2);
}

.new-chat-btn:hover {
    background: #15803d;
    transform: translateY(-2px);
}

.back-btn {
    background: white;
    color: #16a34a;
    border: 1px solid #bbebc9;
}

.back-btn:hover {
    background: #dcfce7;
}

/* UNREAD SUMMARY */
.unread-summary {
    background: #dcfce7;
    color: #166534;
    padding: 13px 17px;
    border-radius: 13px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    font-weight: bold;
}

.unread-dot {
    width: 10px;
    height: 10px;
    background: #16a34a;
    border-radius: 50%;
}

/* CHAT LIST */
.chat-list {
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.chat-item {
    display: flex;
    align-items: center;
    gap: 15px;
    background: white;
    padding: 18px;
    border-radius: 17px;
    text-decoration: none;
    color: #263b2d;
    border: 1px solid #e4f3e7;
    box-shadow: 0 3px 12px rgba(0,0,0,.035);
    transition: .2s;
}

.chat-item:hover {
    background: #f0fdf4;
    border-color: #86efac;
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(22,163,74,.09);
}

.chat-icon {
    width: 55px;
    height: 55px;
    min-width: 55px;
    border-radius: 17px;
    background: #dcfce7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
}

.chat-info {
    flex: 1;
    min-width: 0;
}

.chat-info h4 {
    margin: 0 0 7px;
    color: #15803d;
    font-size: 16px;
}

.chat-info p {
    margin: 0;
    color: #78877b;
    font-size: 13px;
    overflow-wrap: anywhere;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.chat-time {
    font-size: 12px;
    color: #9ca99f;
    white-space: nowrap;
}

.unread-badge {
    background: #16a34a;
    color: white;
    min-width: 25px;
    height: 25px;
    padding: 0 7px;
    border-radius: 50px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: bold;
}

/* EMPTY */
.empty {
    background: white;
    padding: 55px 20px;
    border-radius: 20px;
    text-align: center;
    border: 1px solid #e4f3e7;
    box-shadow: 0 3px 12px rgba(0,0,0,.035);
}

.empty-icon {
    font-size: 55px;
    margin-bottom: 12px;
}

.empty h3 {
    color: #15803d;
}

.empty p {
    color: #829087;
    font-size: 14px;
}

/* FOOTER */
.footer {
    text-align: center;
    padding: 25px 15px;
    color: #9aaa9f;
    font-size: 12px;
}

/* MOBILE */
@media (max-width: 600px) {

    .header {
        padding: 18px 15px;
    }

    .logo {
        width: 55px;
        height: 55px;
    }

    .header-text h2 {
        font-size: 19px;
    }

    .container {
        margin: 22px auto;
        padding: 0 13px;
    }

    .top-bar {
        align-items: flex-start;
        flex-direction: column;
    }

    .top-actions {
        width: 100%;
    }

    .top-actions a {
        flex: 1;
        text-align: center;
    }

    .chat-item {
        padding: 14px 12px;
        gap: 10px;
        border-radius: 14px;
    }

    .chat-icon {
        width: 46px;
        height: 46px;
        min-width: 46px;
        font-size: 21px;
    }

    .chat-info h4 {
        font-size: 14px;
    }

    .chat-info p {
        font-size: 12px;
    }

    .chat-time {
        display: none;
    }

    .footer {
        padding-bottom: 30px;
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

        <div class="header-text">
            <h2>💬 ระบบแชทออนไลน์</h2>

            <p>
                วิทยาลัยเทคนิคนางรอง
                · ยินดีต้อนรับ
                <?= htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') ?>
            </p>
        </div>

    </div>

</div>

<div class="container">

    <div class="top-bar">

        <h3>💚 รายการห้องสนทนา</h3>

        <div class="top-actions">

            <a href="new_chat.php" class="btn new-chat-btn">
                + เริ่มแชทใหม่
            </a>

            <a
                href="<?= htmlspecialchars($dashboard_url, ENT_QUOTES, 'UTF-8') ?>"
                class="btn back-btn"
            >
                ← กลับหน้าหลัก
            </a>

        </div>

    </div>

    <?php if ($total_unread > 0): ?>

        <div class="unread-summary">
            <span class="unread-dot"></span>

            คุณมีข้อความที่ยังไม่ได้อ่าน
            <?= $total_unread ?> ข้อความ
        </div>

    <?php endif; ?>

    <?php if (count($rooms) > 0): ?>

        <div class="chat-list">

            <?php foreach ($rooms as $room): ?>

                <?php
                    if ($room["room_type"] === "repair") {

                        $title = "งานแจ้งซ่อม " .
                            ($room["repair_code"] ?? "หมายเลข " . $room["repair_id"]);

                        if (!empty($room["equipment_name"])) {
                            $title .= " - " . $room["equipment_name"];
                        }

                        $icon = "🔧";
                        $type_text = "แชทตามงานแจ้งซ่อม";

                    } else {

                        $title = $room["other_members"] ?: "แชทส่วนตัว";
                        $icon = "💬";
                        $type_text = "แชทส่วนตัว";

                    }

                    $last_message = $room["last_message"] ?? "ยังไม่มีข้อความ";

                    $last_time = !empty($room["last_message_time"])
                        ? date("d/m/Y H:i", strtotime($room["last_message_time"]))
                        : "";

                    $unread = (int)$room["unread_count"];
                ?>

                <a
                    href="room.php?id=<?= (int)$room["id"] ?>"
                    class="chat-item"
                >

                    <div class="chat-icon">
                        <?= $icon ?>
                    </div>

                    <div class="chat-info">

                        <h4>
                            <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>
                        </h4>

                        <p>
                            <?= htmlspecialchars($type_text, ENT_QUOTES, 'UTF-8') ?>
                            ·
                            <?= htmlspecialchars($last_message, ENT_QUOTES, 'UTF-8') ?>
                        </p>

                    </div>

                    <div class="chat-time">
                        <?= htmlspecialchars($last_time, ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <?php if ($unread > 0): ?>

                        <div class="unread-badge">
                            <?= $unread > 99 ? "99+" : $unread ?>
                        </div>

                    <?php endif; ?>

                </a>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty">

            <div class="empty-icon">💬</div>

            <h3>ยังไม่มีห้องแชท</h3>

            <p>
                กดปุ่มเริ่มแชทใหม่เพื่อเลือกผู้ที่ต้องการสนทนา
            </p>

        </div>

    <?php endif; ?>

</div>

<div class="footer">
    ระบบแจ้งซ่อมออนไลน์ · วิทยาลัยเทคนิคนางรอง
</div>

</body>
</html>
