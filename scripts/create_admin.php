<?php
/**
 * สร้างบัญชีผู้ดูแลระบบ (หรือช่างซ่อม) ผ่านบรรทัดคำสั่ง
 *
 * วิธีใช้:
 *   php scripts/create_admin.php "ชื่อ นามสกุล" 0812345678 "รหัสผ่าน" [admin|technician] [อีเมล]
 *
 * หมายเหตุ: รันได้เฉพาะจาก Command Line เท่านั้น (ห้ามเรียกผ่านเว็บ)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/env.php';

[$script, $fullName, $phone, $password] = array_pad($argv, 4, null);
$role  = $argv[4] ?? 'admin';
$email = $argv[5] ?? null;

if (!$fullName || !$phone || !$password) {
    fwrite(STDERR, "วิธีใช้: php scripts/create_admin.php \"ชื่อ นามสกุล\" 0812345678 \"รหัสผ่าน\" [admin|technician] [อีเมล]\n");
    exit(1);
}

if (!in_array($role, ['admin', 'technician', 'user'], true)) {
    fwrite(STDERR, "role ต้องเป็น admin, technician หรือ user\n");
    exit(1);
}

if (!preg_match('/^[0-9]{9,15}$/', $phone)) {
    fwrite(STDERR, "เบอร์โทรศัพท์ต้องเป็นตัวเลข 9-15 หลัก\n");
    exit(1);
}

if (strlen($password) < 8) {
    fwrite(STDERR, "รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร\n");
    exit(1);
}

// db.php จะเริ่ม Session และ CSRF เฉพาะเว็บ จึงเรียกใช้ได้ปลอดภัยจาก CLI
require_once __DIR__ . '/../db.php';

try {
    $check = $conn->prepare("SELECT id FROM users WHERE phone = ?");
    $check->execute([$phone]);

    if ($check->fetch()) {
        fwrite(STDERR, "เบอร์โทรศัพท์นี้ถูกใช้งานแล้ว\n");
        exit(1);
    }

    $stmt = $conn->prepare("
        INSERT INTO users (full_name, phone, email, password, role)
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $fullName,
        $phone,
        $email ?: null,
        password_hash($password, PASSWORD_DEFAULT),
        $role,
    ]);

    echo "สร้างบัญชี {$role} สำเร็จ: {$fullName} ({$phone})\n";

} catch (Throwable $e) {
    fwrite(STDERR, "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n");
    exit(1);
}
