
<?php
session_start();
require_once "../db.php";

header("Content-Type: application/json; charset=UTF-8");

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    echo json_encode(["error" => "กรุณาเข้าสู่ระบบ"]);
    exit;
}

$user_id = (int) $_SESSION["user_id"];
$room_id = (int) ($_GET["room_id"] ?? 0);
$last_id = (int) ($_GET["last_id"] ?? 0);

if ($room_id <= 0) {
    http_response_code(400);
    echo json_encode(["error" => "ไม่พบห้องสนทนา"]);
    exit;
}

// ตรวจสอบสมาชิกห้อง
$check = $conn->prepare("
    SELECT id
    FROM chat_room_members
    WHERE room_id = ? AND user_id = ?
    LIMIT 1
");
$check->execute([$room_id, $user_id]);

if (!$check->fetch()) {
    http_response_code(403);
    echo json_encode(["error" => "ไม่มีสิทธิ์เข้าถึง"]);
    exit;
}

// ดึงข้อความใหม่
$stmt = $conn->prepare("
    SELECT
        cm.id,
        cm.sender_id,
        cm.message,
        cm.created_at,
        u.full_name,
        CASE
            WHEN cm.sender_id = ? THEN 1
            ELSE 0
        END AS is_mine
    FROM chat_messages cm
    INNER JOIN users u ON cm.sender_id = u.id
    WHERE cm.room_id = ?
    AND cm.id > ?
    ORDER BY cm.id ASC
");

$stmt->execute([$user_id, $room_id, $last_id]);

$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    "success" => true,
    "messages" => $messages,
    "count" => count($messages)
], JSON_UNESCAPED_UNICODE);
