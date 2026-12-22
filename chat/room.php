
<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

$user_id = (int)$_SESSION["user_id"];
$room_id = (int)($_GET["id"] ?? 0);

if ($room_id <= 0) {
    exit("ไม่พบห้องสนทนา");
}

// ตรวจสอบสมาชิกห้อง
$check = $conn->prepare("
    SELECT cr.*
    FROM chat_rooms cr
    INNER JOIN chat_room_members crm ON cr.id = crm.room_id
    WHERE cr.id = ? AND crm.user_id = ?
    LIMIT 1
");
$check->execute([$room_id, $user_id]);
$room = $check->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    exit("คุณไม่มีสิทธิ์เข้าถึงห้องสนทนานี้");
}

// CSRF token
if (empty($_SESSION["chat_csrf"])) {
    $_SESSION["chat_csrf"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["chat_csrf"];

// JSON response
function sendJson($data, $status = 200) {
    http_response_code($status);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// อัปเดตเวลาอ่านข้อความ
function markRoomRead($conn, $room_id, $user_id) {
    $stmt = $conn->prepare("
        UPDATE chat_room_members
        SET last_read_at = public.th_now()
        WHERE room_id = ? AND user_id = ?
    ");
    $stmt->execute([$room_id, $user_id]);
}

// ชื่อห้อง
$room_title = "แชทส่วนตัว";

if ($room["room_type"] === "repair" && !empty($room["repair_id"])) {

    $stmt = $conn->prepare("
        SELECT repair_code, equipment_name
        FROM repairs
        WHERE id = ?
    ");
    $stmt->execute([$room["repair_id"]]);
    $repair = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($repair) {
        $room_title = "งานแจ้งซ่อม " . $repair["repair_code"];

        if (!empty($repair["equipment_name"])) {
            $room_title .= " - " . $repair["equipment_name"];
        }
    }

} else {

    $stmt = $conn->prepare("
        SELECT u.full_name
        FROM chat_room_members crm
        INNER JOIN users u ON crm.user_id = u.id
        WHERE crm.room_id = ? AND crm.user_id != ?
    ");
    $stmt->execute([$room_id, $user_id]);

    $other = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($other) {
        $room_title = $other["full_name"];
    }
}

// ====================================
// จัดการ POST
// ====================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $is_ajax = (
        strtolower($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "xmlhttprequest"
    );

    $action = $_POST["action"] ?? "";

    // ตรวจสอบ CSRF
    if (!hash_equals(
        $_SESSION["chat_csrf"],
        $_POST["csrf_token"] ?? ""
    )) {
        if ($is_ajax) {
            sendJson([
                "success" => false,
                "error" => "คำขอไม่ถูกต้อง กรุณาลองใหม่"
            ], 403);
        }

        exit("คำขอไม่ถูกต้อง");
    }

    // อ่านข้อความแล้ว
    if ($action === "mark_read") {

        markRoomRead($conn, $room_id, $user_id);

        sendJson(["success" => true]);
    }

    // ====================================
    // แก้ไขข้อความ
    // ====================================

    if ($action === "edit") {

        $message_id = (int)($_POST["message_id"] ?? 0);
        $new_message = trim($_POST["message"] ?? "");

        if ($message_id <= 0 || $new_message === "") {
            sendJson([
                "success" => false,
                "error" => "กรุณากรอกข้อความ"
            ], 400);
        }

        if (mb_strlen($new_message, "UTF-8") > 5000) {
            sendJson([
                "success" => false,
                "error" => "ข้อความยาวเกิน 5,000 ตัวอักษร"
            ], 400);
        }

        // อนุญาตเฉพาะข้อความของตัวเอง
        $edit = $conn->prepare("
            UPDATE chat_messages
            SET message = ?
            WHERE id = ?
            AND room_id = ?
            AND sender_id = ?
        ");

        $edit->execute([
            $new_message,
            $message_id,
            $room_id,
            $user_id
        ]);

        if ($edit->rowCount() === 0) {

            // ตรวจสอบว่าข้อความมีอยู่และเป็นของตัวเองหรือไม่
            $verify = $conn->prepare("
                SELECT id, message
                FROM chat_messages
                WHERE id = ?
                AND room_id = ?
                AND sender_id = ?
            ");

            $verify->execute([
                $message_id,
                $room_id,
                $user_id
            ]);

            $existing = $verify->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                sendJson([
                    "success" => false,
                    "error" => "ไม่พบข้อความหรือคุณไม่มีสิทธิ์แก้ไข"
                ], 403);
            }

            if ($existing["message"] !== $new_message) {
                sendJson([
                    "success" => false,
                    "error" => "ไม่สามารถแก้ไขข้อความได้"
                ], 500);
            }
        }

        sendJson([
            "success" => true,
            "message" => $new_message
        ]);
    }

    // ====================================
    // ลบข้อความ
    // ====================================

    if ($action === "delete") {

        $message_id = (int)($_POST["message_id"] ?? 0);

        if ($message_id <= 0) {
            sendJson([
                "success" => false,
                "error" => "ไม่พบข้อความที่ต้องการลบ"
            ], 400);
        }

        $delete = $conn->prepare("
            DELETE FROM chat_messages
            WHERE id = ?
            AND room_id = ?
            AND sender_id = ?
        ");

        $delete->execute([
            $message_id,
            $room_id,
            $user_id
        ]);

        if ($delete->rowCount() === 0) {
            sendJson([
                "success" => false,
                "error" => "ไม่พบข้อความหรือคุณไม่มีสิทธิ์ลบ"
            ], 403);
        }

        sendJson([
            "success" => true,
            "message_id" => $message_id
        ]);
    }

    // ====================================
    // ส่งข้อความ
    // ====================================

    if ($action === "send") {

        $message = trim($_POST["message"] ?? "");

        if ($message === "") {
            sendJson([
                "success" => false,
                "error" => "กรุณาพิมพ์ข้อความก่อนส่ง"
            ], 400);
        }

        if (mb_strlen($message, "UTF-8") > 5000) {
            sendJson([
                "success" => false,
                "error" => "ข้อความยาวเกิน 5,000 ตัวอักษร"
            ], 400);
        }

        try {

            $insert = $conn->prepare("
                INSERT INTO chat_messages
                    (room_id, sender_id, message)
                VALUES (?, ?, ?)
            ");

            $insert->execute([
                $room_id,
                $user_id,
                $message
            ]);

            $message_id = (int)$conn->lastInsertId();

            markRoomRead($conn, $room_id, $user_id);

            $stmt = $conn->prepare("
                SELECT
                    cm.id,
                    cm.sender_id,
                    cm.message,
                    cm.created_at,
                    u.full_name
                FROM chat_messages cm
                INNER JOIN users u ON cm.sender_id = u.id
                WHERE cm.id = ?
                AND cm.room_id = ?
            ");

            $stmt->execute([$message_id, $room_id]);

            $new_message = $stmt->fetch(PDO::FETCH_ASSOC);

            sendJson([
                "success" => true,
                "message" => $new_message
            ]);

        } catch (Throwable $e) {

            error_log("Chat send error: " . $e->getMessage());

            sendJson([
                "success" => false,
                "error" => "ไม่สามารถส่งข้อความได้"
            ], 500);
        }
    }
}

// เปิดห้องแล้วอ่านข้อความก่อนหน้า
markRoomRead($conn, $room_id, $user_id);

// ดึงข้อความ
$stmt = $conn->prepare("
    SELECT
        cm.id,
        cm.sender_id,
        cm.message,
        cm.created_at,
        u.full_name
    FROM chat_messages cm
    INNER JOIN users u ON cm.sender_id = u.id
    WHERE cm.room_id = ?
    ORDER BY cm.id ASC
");

$stmt->execute([$room_id]);
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

$last_id = 0;

if (!empty($messages)) {
    $last_id = (int)end($messages)["id"];
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= htmlspecialchars($room_title, ENT_QUOTES, 'UTF-8') ?></title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Tahoma, Arial, sans-serif;
    background: #f0fdf4;
    color: #263b2d;
}

/* กล่องหลัก */
.chat-container {
    max-width: 950px;
    height: 94vh;
    margin: 20px auto;
    background: white;
    border-radius: 22px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: 0 5px 25px rgba(22,163,74,.09);
    border: 1px solid #dcfce7;
}

/* ส่วนหัว */
.chat-header {
    background: linear-gradient(135deg, #16a34a, #22c55e);
    color: white;
    padding: 15px 20px;
}

.header-content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

.header-left {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.logo {
    width: 52px;
    height: 52px;
    object-fit: contain;
    background: white;
    border-radius: 14px;
    padding: 4px;
}

.header-text {
    min-width: 0;
}

.header-text h2 {
    font-size: 18px;
    margin: 0 0 6px;
    overflow-wrap: anywhere;
}

.header-text p {
    font-size: 12px;
    margin: 0;
    opacity: .95;
}

.back-link {
    display: inline-block;
    margin-top: 8px;
    color: white;
    text-decoration: none;
    font-size: 12px;
}

/* ปุ่มแจ้งเตือน */
.notification-btn {
    background: white;
    color: #15803d;
    border: none;
    border-radius: 30px;
    padding: 10px 13px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
    flex-shrink: 0;
}

/* ข้อความ */
.chat-messages {
    flex: 1;
    overflow-y: auto;
    padding: 22px;
    background: #f8fdf9;
}

.message-row {
    display: flex;
    margin-bottom: 17px;
}

.message-row.mine {
    justify-content: flex-end;
}

.message-content {
    max-width: 78%;
    min-width: 0;
}

.sender-name {
    color: #16a34a;
    font-size: 12px;
    margin-bottom: 5px;
    font-weight: bold;
}

.bubble {
    background: white;
    border: 1px solid #e2f3e6;
    padding: 12px 15px;
    border-radius: 17px 17px 17px 5px;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
    line-height: 1.6;
    font-size: 14px;
}

.mine .bubble {
    background: #dcfce7;
    color: #166534;
    border-color: #bbf7d0;
    border-radius: 17px 17px 5px 17px;
}

.message-time {
    font-size: 10px;
    color: #94a39a;
    margin-top: 5px;
}

.mine .message-time {
    text-align: right;
}

/* ปุ่มจัดการข้อความ */
.message-actions {
    display: flex;
    gap: 7px;
    margin-top: 6px;
    justify-content: flex-end;
}

.action-btn {
    border: none;
    border-radius: 7px;
    padding: 5px 9px;
    font-size: 11px;
    cursor: pointer;
    transition: .2s;
}

.edit-btn {
    background: #dcfce7;
    color: #15803d;
}

.delete-btn {
    background: #fee2e2;
    color: #dc2626;
}

.action-btn:hover {
    opacity: .75;
}

/* ช่องพิมพ์ */
.chat-form {
    display: flex;
    gap: 10px;
    padding: 15px;
    border-top: 1px solid #e5f3e8;
    background: white;
}

.chat-form input {
    flex: 1;
    min-width: 0;
    padding: 13px 17px;
    border: 1px solid #d9eade;
    border-radius: 30px;
    outline: none;
    font-size: 14px;
}

.chat-form input:focus {
    border-color: #22c55e;
    box-shadow: 0 0 0 3px #dcfce7;
}

.send-btn {
    background: #16a34a;
    color: white;
    border: none;
    border-radius: 30px;
    padding: 0 24px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.send-btn:hover {
    background: #15803d;
}

.send-btn:disabled {
    opacity: .5;
}

/* ข้อความว่าง */
.empty-message {
    text-align: center;
    color: #9aaa9f;
    padding: 40px 10px;
    font-size: 14px;
}

/* Toast */
.toast {
    position: fixed;
    top: 20px;
    right: 20px;
    width: min(340px, calc(100% - 30px));
    padding: 15px;
    background: white;
    border-left: 5px solid #16a34a;
    border-radius: 14px;
    box-shadow: 0 5px 20px rgba(0,0,0,.15);
    z-index: 9999;
    display: none;
}

.toast strong {
    color: #15803d;
    display: block;
    margin-bottom: 6px;
}

.toast p {
    margin: 0;
    font-size: 13px;
    overflow-wrap: anywhere;
}

/* มือถือ */
@media(max-width:600px) {

    .chat-container {
        height: 100dvh;
        width: 100%;
        margin: 0;
        border-radius: 0;
        border: none;
    }

    .chat-header {
        padding: 12px;
    }

    .logo {
        width: 43px;
        height: 43px;
    }

    .header-text h2 {
        font-size: 15px;
    }

    .header-text p {
        font-size: 10px;
    }

    .notification-btn {
        padding: 9px;
        font-size: 10px;
    }

    .chat-messages {
        padding: 14px 11px;
    }

    .message-content {
        max-width: 88%;
    }

    .chat-form {
        padding: 11px;
        gap: 7px;
    }

    .chat-form input {
        padding: 12px;
        font-size: 13px;
    }

    .send-btn {
        padding: 0 17px;
    }

    .toast {
        top: 10px;
        right: 10px;
    }
}
</style>
</head>

<body>

<div class="chat-container">

    <div class="chat-header">

        <div class="header-content">

            <div class="header-left">

                <img
                    src="../assets/logo.jpeg"
                    class="logo"
                    alt="ตราวิทยาลัย"
                >

                <div class="header-text">

                    <h2>
                        <?= htmlspecialchars($room_title, ENT_QUOTES, 'UTF-8') ?>
                    </h2>

                    <p>💚 ระบบแชทออนไลน์ วิทยาลัยเทคนิคนางรอง</p>

                    <a href="index.php" class="back-link">
                        ← กลับรายการห้องสนทนา
                    </a>

                </div>

            </div>

            <button
                type="button"
                class="notification-btn"
                id="notificationButton"
            >
                🔔 เปิดแจ้งเตือน
            </button>

        </div>

    </div>

    <div class="chat-messages" id="chatMessages">

        <?php if (empty($messages)): ?>

            <div class="empty-message" id="emptyMessage">
                💬 ยังไม่มีข้อความ เริ่มต้นพูดคุยกันได้เลย
            </div>

        <?php endif; ?>

        <?php foreach ($messages as $msg): ?>

            <?php $mine = ((int)$msg["sender_id"] === $user_id); ?>

            <div
                class="message-row <?= $mine ? "mine" : "" ?>"
                data-id="<?= (int)$msg["id"] ?>"
            >

                <div class="message-content">

                    <?php if (!$mine): ?>

                        <div class="sender-name">
                            <?= htmlspecialchars($msg["full_name"], ENT_QUOTES, 'UTF-8') ?>
                        </div>

                    <?php endif; ?>

                    <div class="bubble"><?= htmlspecialchars($msg["message"], ENT_QUOTES, 'UTF-8') ?></div>

                    <div class="message-time">
                        <?= date("d/m/Y H:i", strtotime($msg["created_at"])) ?>
                    </div>

                    <?php if ($mine): ?>

                        <div class="message-actions">

                            <button
                                type="button"
                                class="action-btn edit-btn"
                                onclick="editMessage(<?= (int)$msg['id'] ?>)"
                            >
                                ✏️ แก้ไข
                            </button>

                            <button
                                type="button"
                                class="action-btn delete-btn"
                                onclick="deleteMessage(<?= (int)$msg['id'] ?>)"
                            >
                                🗑️ ลบ
                            </button>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

    <form class="chat-form" id="chatForm">

        <input
            type="text"
            id="messageInput"
            placeholder="พิมพ์ข้อความที่นี่..."
            maxlength="5000"
            autocomplete="off"
            required
        >

        <button type="submit" class="send-btn" id="sendButton">
            ส่ง ➤
        </button>

    </form>

</div>

<div class="toast" id="toast">
    <strong id="toastTitle">💬 ข้อความใหม่</strong>
    <p id="toastMessage"></p>
</div>

<script>
const roomId = <?= $room_id ?>;
const currentUserId = <?= $user_id ?>;
const csrfToken = <?= json_encode($csrf_token) ?>;

let lastId = <?= $last_id ?>;
let isSending = false;
let isPolling = false;
let audioContext = null;
let toastTimer = null;

const chatMessages = document.getElementById("chatMessages");
const chatForm = document.getElementById("chatForm");
const messageInput = document.getElementById("messageInput");
const sendButton = document.getElementById("sendButton");
const notificationButton = document.getElementById("notificationButton");

const toast = document.getElementById("toast");
const toastTitle = document.getElementById("toastTitle");
const toastMessage = document.getElementById("toastMessage");

// เรียกใช้ API
async function postAction(action, values = {}) {

    const formData = new FormData();

    formData.append("action", action);
    formData.append("csrf_token", csrfToken);

    Object.keys(values).forEach(function(key) {
        formData.append(key, values[key]);
    });

    const response = await fetch("room.php?id=" + roomId, {
        method: "POST",
        headers: {
            "X-Requested-With": "XMLHttpRequest"
        },
        body: formData
    });

    const data = await response.json();

    if (!response.ok || !data.success) {
        throw new Error(data.error || "เกิดข้อผิดพลาด");
    }

    return data;
}

// จัดรูปแบบเวลา
function formatDate(dateString) {
    const parts = dateString.split(" ");
    const dateParts = parts[0].split("-");

    return dateParts[2] + "/" +
        dateParts[1] + "/" +
        dateParts[0] + " " +
        (parts[1] || "").slice(0, 5);
}

// เปิดเสียง
async function enableSound() {

    try {

        const AudioClass =
            window.AudioContext || window.webkitAudioContext;

        if (!AudioClass) return;

        if (!audioContext) {
            audioContext = new AudioClass();
        }

        if (audioContext.state === "suspended") {
            await audioContext.resume();
        }

    } catch (error) {
        console.log(error);
    }
}

// เล่นเสียง
function playSound() {

    if (!audioContext || audioContext.state !== "running") {
        return;
    }

    const oscillator = audioContext.createOscillator();
    const gain = audioContext.createGain();

    oscillator.connect(gain);
    gain.connect(audioContext.destination);

    oscillator.frequency.value = 900;
    oscillator.type = "sine";

    gain.gain.setValueAtTime(0.15, audioContext.currentTime);
    gain.gain.exponentialRampToValueAtTime(
        0.001,
        audioContext.currentTime + 0.3
    );

    oscillator.start();
    oscillator.stop(audioContext.currentTime + 0.3);
}

// Toast
function showToast(name, message) {

    toastTitle.textContent = "💬 ข้อความใหม่จาก " + name;
    toastMessage.textContent = message;

    toast.style.display = "block";

    clearTimeout(toastTimer);

    toastTimer = setTimeout(function() {
        toast.style.display = "none";
    }, 5000);
}

// แจ้งเตือนเบราว์เซอร์
function browserNotify(msg) {

    if (!("Notification" in window)) return;

    if (Notification.permission === "granted") {

        const notification = new Notification(
            "ข้อความใหม่จาก " + msg.full_name,
            {
                body: msg.message,
                icon: "../assets/logo.jpeg",
                tag: "chat-" + roomId
            }
        );

        notification.onclick = function() {
            window.focus();
            notification.close();
        };
    }
}

// เปิดแจ้งเตือน
notificationButton.addEventListener("click", async function() {

    await enableSound();

    if (!("Notification" in window)) {
        alert("เบราว์เซอร์นี้ไม่รองรับการแจ้งเตือน");
        return;
    }

    if (Notification.permission === "default") {
        await Notification.requestPermission();
    }

    if (Notification.permission === "granted") {

        notificationButton.textContent = "🔔 เปิดแล้ว";

        alert("เปิดการแจ้งเตือนเรียบร้อยแล้ว");

    } else {

        notificationButton.textContent = "🔕 ไม่ได้รับอนุญาต";

        alert("กรุณาอนุญาตการแจ้งเตือนในเบราว์เซอร์");
    }
});

// สร้างปุ่มจัดการข้อความ
function createActions(row, messageId) {

    const actions = document.createElement("div");
    actions.className = "message-actions";

    const edit = document.createElement("button");
    edit.type = "button";
    edit.className = "action-btn edit-btn";
    edit.textContent = "✏️ แก้ไข";
    edit.onclick = function() {
        editMessage(messageId);
    };

    const del = document.createElement("button");
    del.type = "button";
    del.className = "action-btn delete-btn";
    del.textContent = "🗑️ ลบ";
    del.onclick = function() {
        deleteMessage(messageId);
    };

    actions.appendChild(edit);
    actions.appendChild(del);

    row.querySelector(".message-content").appendChild(actions);
}

// เพิ่มข้อความ
function addMessage(msg) {

    const id = Number(msg.id);

    if (document.querySelector('[data-id="' + id + '"]')) {
        return false;
    }

    const empty = document.getElementById("emptyMessage");

    if (empty) empty.remove();

    const mine = Number(msg.sender_id) === currentUserId;

    const row = document.createElement("div");
    row.className = "message-row" + (mine ? " mine" : "");
    row.dataset.id = id;

    const content = document.createElement("div");
    content.className = "message-content";

    if (!mine) {

        const name = document.createElement("div");
        name.className = "sender-name";
        name.textContent = msg.full_name;

        content.appendChild(name);
    }

    const bubble = document.createElement("div");
    bubble.className = "bubble";
    bubble.textContent = msg.message;

    const time = document.createElement("div");
    time.className = "message-time";
    time.textContent = formatDate(msg.created_at);

    content.appendChild(bubble);
    content.appendChild(time);

    row.appendChild(content);
    chatMessages.appendChild(row);

    if (mine) {
        createActions(row, id);
    }

    lastId = Math.max(lastId, id);

    chatMessages.scrollTop = chatMessages.scrollHeight;

    return true;
}

// ส่งข้อความ
chatForm.addEventListener("submit", async function(event) {

    event.preventDefault();

    if (isSending) return;

    const message = messageInput.value.trim();

    if (!message) return;

    isSending = true;
    sendButton.disabled = true;

    try {

        const data = await postAction("send", {
            message: message
        });

        addMessage(data.message);

        messageInput.value = "";
        messageInput.focus();

    } catch (error) {

        alert(error.message);

    } finally {

        isSending = false;
        sendButton.disabled = false;
    }
});

// แก้ไขข้อความ
async function editMessage(messageId) {

    const row = document.querySelector(
        '[data-id="' + messageId + '"]'
    );

    if (!row) return;

    const bubble = row.querySelector(".bubble");

    const oldMessage = bubble.textContent;

    const newMessage = prompt(
        "แก้ไขข้อความของคุณ",
        oldMessage
    );

    if (newMessage === null) return;

    if (!newMessage.trim()) {
        alert("กรุณาพิมพ์ข้อความ");
        return;
    }

    try {

        const data = await postAction("edit", {
            message_id: messageId,
            message: newMessage.trim()
        });

        bubble.textContent = data.message;

        alert("แก้ไขข้อความเรียบร้อยแล้ว 💚");

    } catch (error) {

        alert(error.message);
    }
}

// ลบข้อความ
async function deleteMessage(messageId) {

    const confirmDelete = confirm(
        "คุณต้องการลบข้อความนี้ใช่หรือไม่?\nเมื่อลบแล้วจะไม่สามารถกู้คืนได้"
    );

    if (!confirmDelete) return;

    try {

        await postAction("delete", {
            message_id: messageId
        });

        const row = document.querySelector(
            '[data-id="' + messageId + '"]'
        );

        if (row) row.remove();

        if (!chatMessages.querySelector(".message-row")) {

            const empty = document.createElement("div");
            empty.id = "emptyMessage";
            empty.className = "empty-message";
            empty.textContent = "💬 ยังไม่มีข้อความ เริ่มต้นพูดคุยกันได้เลย";

            chatMessages.appendChild(empty);
        }

    } catch (error) {

        alert(error.message);
    }
}

// ทำเครื่องหมายอ่านข้อความ
async function markAsRead() {

    try {
        await postAction("mark_read");
    } catch (error) {
        console.log(error);
    }
}

// โหลดข้อความใหม่
async function loadNewMessages() {

    if (isPolling || document.hidden) return;

    isPolling = true;

    try {

        const response = await fetch(
            "get_messages.php?room_id=" +
            roomId +
            "&last_id=" +
            lastId,
            {
                cache: "no-store"
            }
        );

        if (!response.ok) return;

        const data = await response.json();

        let hasNew = false;

        if (data.messages) {

            data.messages.forEach(function(msg) {

                const added = addMessage(msg);

                if (
                    added &&
                    Number(msg.sender_id) !== currentUserId
                ) {

                    hasNew = true;

                    showToast(msg.full_name, msg.message);

                    playSound();

                    browserNotify(msg);
                }
            });
        }

        if (hasNew) {
            await markAsRead();
        }

    } catch (error) {

        console.log("โหลดข้อความไม่สำเร็จ", error);

    } finally {

        isPolling = false;
    }
}

// เมื่อกลับมาเปิดหน้าเว็บ
document.addEventListener("visibilitychange", function() {

    if (!document.hidden) {
        loadNewMessages();
    }
});

// เริ่มต้น
chatMessages.scrollTop = chatMessages.scrollHeight;

// ตรวจสอบข้อความใหม่ทุก 2.5 วินาที
setInterval(loadNewMessages, 2500);

</script>

</body>
</html>
