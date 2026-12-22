<?php
/**
 * ทดสอบการทำงานทั้งระบบ (End-to-end smoke test)
 *
 * วิธีรัน (ต้องมีฐานข้อมูลที่รัน supabase/schema.sql แล้ว):
 *   php -S 127.0.0.1:8080 &
 *   BASE_URL=http://127.0.0.1:8080 php tests/smoke_test.php
 */

require_once __DIR__ . '/../db.php';

$base = rtrim(getenv('BASE_URL') ?: 'http://127.0.0.1:8080', '/');
$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  [ผ่าน] $name\n"; }
    else     { $fail++; echo "  [ไม่ผ่าน] $name" . ($detail ? " -> $detail" : '') . "\n"; }
}

class Client
{
    public string $jar;
    public function __construct(public string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'jar');
    }

    public function request(string $method, string $path, array $fields = [], array $headers = []): array
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_COOKIEFILE     => $this->jar,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $fields); // array => multipart
        }
        $raw  = curl_exec($ch);
        $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $head = substr($raw, 0, $size);
        $body = substr($raw, $size);
        preg_match('/^Location:\s*(.+)$/mi', $head, $m);
        return ['code' => $code, 'body' => $body, 'location' => trim($m[1] ?? '')];
    }

    public function get(string $path): array { return $this->request('GET', $path); }

    /** POST โดยดึงโทเค็น CSRF จากหน้าฟอร์มก่อนอัตโนมัติ */
    public function post(string $path, array $fields, ?string $formPage = null): array
    {
        $page = $this->get($formPage ?? $path);
        if (preg_match('/name="_csrf" value="([a-f0-9]+)"/', $page['body'], $m)) {
            $fields['_csrf'] = $m[1];
        }
        return $this->request('POST', $path, $fields);
    }
}

function bad_output(string $body): ?string
{
    if (preg_match('/(Fatal error|Warning:|Notice:|Deprecated:|SQLSTATE|Stack trace|Uncaught)/i', $body, $m)) {
        return $m[1];
    }
    return null;
}

// รูปทดสอบ PNG ขนาด 1x1
$png = tempnam(sys_get_temp_dir(), 'img') . '.png';
file_put_contents($png, base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
));

$suffix = (string)random_int(10000000, 99999999);
$adminPhone = '08' . $suffix;
$techPhone  = '09' . $suffix;
$userPhone  = '06' . $suffix;
$secret     = 'TestPass#2026';

echo "== เตรียมบัญชีทดสอบ\n";
foreach ([[$adminPhone, 'admin', 'ผู้ดูแล ทดสอบ'], [$techPhone, 'technician', 'ช่าง ทดสอบ']] as [$ph, $role, $nm]) {
    $out = shell_exec('php ' . escapeshellarg(__DIR__ . '/../scripts/create_admin.php') . ' ' .
        escapeshellarg($nm) . " $ph " . escapeshellarg($secret) . " $role 2>&1");
    check("สร้างบัญชี $role ด้วยสคริปต์", str_contains((string)$out, 'สำเร็จ'), (string)$out);
}

$guest = new Client($base);
$user  = new Client($base);
$admin = new Client($base);
$tech  = new Client($base);

echo "== สมัครสมาชิก / เข้าสู่ระบบ\n";
$r = $guest->get('/login.php');
check('เปิดหน้าเข้าสู่ระบบ', $r['code'] === 200 && !bad_output($r['body']));

$r = $guest->request('POST', '/login.php', ['phone' => $userPhone, 'password' => $secret]);
check('POST ไม่มีโทเค็น CSRF ถูกปฏิเสธ (419)', $r['code'] === 419, "code={$r['code']}");

$r = $guest->post('/register.php', [
    'full_name' => 'ผู้ใช้ ทดสอบ', 'phone' => $userPhone, 'email' => "u$suffix@example.com",
    'password' => $secret, 'confirm_password' => $secret,
]);
check('สมัครสมาชิกสำเร็จ', str_contains($r['body'], 'สมัครสมาชิกสำเร็จ'), substr(strip_tags($r['body']), 0, 200));

$r = $guest->post('/register.php', [
    'full_name' => 'ซ้ำ', 'phone' => $userPhone, 'email' => '',
    'password' => $secret, 'confirm_password' => $secret,
]);
check('สมัครเบอร์ซ้ำถูกปฏิเสธ', str_contains($r['body'], 'ถูกใช้งานแล้ว'));

$r = $user->post('/login.php', ['phone' => $userPhone, 'password' => 'wrong-password']);
check('รหัสผ่านผิดเข้าไม่ได้', str_contains($r['body'], 'ไม่ถูกต้อง'));

$r = $user->post('/login.php', ['phone' => $userPhone, 'password' => $secret]);
check('ผู้ใช้เข้าสู่ระบบ -> user/dashboard', str_contains($r['location'], 'user/dashboard.php'), $r['location']);
$r = $admin->post('/login.php', ['phone' => $adminPhone, 'password' => $secret]);
check('แอดมินเข้าสู่ระบบ -> admin/dashboard', str_contains($r['location'], 'admin/dashboard.php'), $r['location']);
$r = $tech->post('/login.php', ['phone' => $techPhone, 'password' => $secret]);
check('ช่างเข้าสู่ระบบ -> technician/dashboard', str_contains($r['location'], 'technician/dashboard.php'), $r['location']);

echo "== ผู้ใช้แจ้งซ่อม\n";
$r = $user->get('/user/repair.php');
check('เปิดหน้าแจ้งซ่อม + มีประเภทอุปกรณ์', $r['code'] === 200 && str_contains($r['body'], 'คอมพิวเตอร์') && !bad_output($r['body']));

$typeId = (int)$conn->query("SELECT id FROM equipment_types ORDER BY id LIMIT 1")->fetchColumn();
$r = $user->post('/user/repair.php', [
    'equipment_type_id' => $typeId,
    'equipment_name'    => 'คอมพิวเตอร์ห้อง 301',
    'problem_detail'    => 'เปิดเครื่องไม่ติด',
    'location'          => 'อาคาร 3 ห้อง 301',
    'preferred_date'    => date('Y-m-d', strtotime('+2 day')),
    'image_before'      => new CURLFile($png, 'image/png', 'broken.png'),
]);
preg_match('/REP-\d{8}-\d{6}/', $r['body'], $m);
$repairCode = $m[0] ?? '';
check('ส่งคำขอแจ้งซ่อมสำเร็จ พร้อมรหัสงาน', $repairCode !== '', substr(strip_tags($r['body']), 0, 300));

$row = $conn->prepare("SELECT id, status, image_before FROM repairs WHERE repair_code = ?");
$row->execute([$repairCode]);
$repair = $row->fetch(PDO::FETCH_ASSOC);
check('บันทึกงานซ่อมลงฐานข้อมูล สถานะ pending', ($repair['status'] ?? '') === 'pending');
check('บันทึกรูปก่อนซ่อมแล้ว', !empty($repair['image_before']), (string)($repair['image_before'] ?? ''));
$repairId = (int)$repair['id'];

foreach (['/user/dashboard.php', '/user/history.php'] as $p) {
    $r = $user->get($p);
    check("เปิด $p", $r['code'] === 200 && !bad_output($r['body']) && str_contains($r['body'], $repairCode), (string)bad_output($r['body']));
}
$r = $user->post('/user/track.php', ['repair_code' => $repairCode]);
check('ติดตามสถานะงานซ่อม (track.php)', $r['code'] === 200 && !bad_output($r['body']) && str_contains($r['body'], 'รอดำเนินการ'), (string)bad_output($r['body']));

echo "== แอดมินจัดการงาน\n";
foreach (['/admin/dashboard.php', '/admin/repairs.php', "/admin/repair_detail.php?id=$repairId",
          '/admin/users.php', '/admin/users.php?q=' . urlencode('ทดสอบ'), '/admin/users.php?role=technician',
          '/admin/reports.php', '/admin/reports.php?from=2020-01-01&to=2099-12-31',
          '/admin/reset_password.php', '/admin/reset_password.php?q=' . urlencode('ทดสอบ'),
          '/admin/settings.php', '/admin/assign_technician.php', '/profile.php'] as $p) {
    $r = $admin->get($p);
    check("เปิด $p", $r['code'] === 200 && !bad_output($r['body']), "code={$r['code']} " . (string)bad_output($r['body']));
}

$r = $admin->post("/admin/repair_detail.php?id=$repairId", ['status' => 'confirmed', 'note' => 'รับเรื่องแล้ว'], "/admin/repair_detail.php?id=$repairId");
check('แอดมินเปลี่ยนสถานะเป็น confirmed', str_contains($r['body'], 'เรียบร้อย'), substr(strip_tags($r['body']), 0, 200));

$techId = (int)$conn->query("SELECT id FROM users WHERE phone = '$techPhone'")->fetchColumn();
$r = $admin->post('/admin/assign_technician.php', [
    'repair_id' => $repairId, 'technician_id' => $techId,
    'appointment_date' => date('Y-m-d', strtotime('+3 day')), 'appointment_time' => '09:30',
]);
check('มอบหมายงานให้ช่าง + สร้างห้องแชท', str_contains($r['body'], 'มอบหมายงานสำเร็จ'), substr(strip_tags($r['body']), 0, 300));

$r = $admin->post('/admin/assign_technician.php', [
    'repair_id' => $repairId, 'technician_id' => $techId,
    'appointment_date' => date('Y-m-d', strtotime('+4 day')), 'appointment_time' => '10:00',
]);
check('มอบหมายซ้ำ/เปลี่ยนนัดได้ (upsert + ห้องแชทเดิม)', str_contains($r['body'], 'มอบหมายงานสำเร็จ'), substr(strip_tags($r['body']), 0, 300));
$cnt = $conn->query("SELECT COUNT(*) FROM chat_rooms WHERE repair_id = $repairId AND room_type='repair'")->fetchColumn();
$mem = $conn->query("SELECT COUNT(*) FROM chat_room_members m JOIN chat_rooms r ON r.id=m.room_id WHERE r.repair_id = $repairId")->fetchColumn();
check('มีห้องแชทงานซ่อม 1 ห้อง สมาชิก 2 คน', (int)$cnt === 1 && (int)$mem === 2, "rooms=$cnt members=$mem");

echo "== ช่างดำเนินการซ่อม\n";
foreach (['/technician/dashboard.php', "/technician/repair_detail.php?id=$repairId"] as $p) {
    $r = $tech->get($p);
    check("เปิด $p", $r['code'] === 200 && !bad_output($r['body']), (string)bad_output($r['body']));
}
$r = $tech->post("/technician/repair_detail.php?id=$repairId", ['start_repair' => '1'], "/technician/repair_detail.php?id=$repairId");
check('ช่างเริ่มซ่อม -> redirect', $r['code'] === 302, "code={$r['code']} " . substr(strip_tags($r['body']), 0, 200));
check('สถานะเป็น in_progress', $conn->query("SELECT status FROM repairs WHERE id=$repairId")->fetchColumn() === 'in_progress');

$r = $tech->post("/technician/repair_detail.php?id=$repairId", [
    'complete_repair' => '1', 'repair_detail' => 'เปลี่ยนแหล่งจ่ายไฟ', 'spare_parts' => 'Power supply 500W',
    'expenses' => '850.50', 'image_after' => new CURLFile($png, 'image/png', 'fixed.png'),
], "/technician/repair_detail.php?id=$repairId");
check('ช่างบันทึกผลซ่อม -> redirect', $r['code'] === 302, "code={$r['code']} " . substr(strip_tags($r['body']), 0, 300));
check('สถานะเป็น completed', $conn->query("SELECT status FROM repairs WHERE id=$repairId")->fetchColumn() === 'completed');
$res = $conn->query("SELECT expenses, image_after FROM repair_results WHERE repair_id=$repairId")->fetch(PDO::FETCH_ASSOC);
check('บันทึกผลซ่อม ค่าใช้จ่าย 850.50 พร้อมรูปหลังซ่อม', $res && (float)$res['expenses'] === 850.50 && !empty($res['image_after']));
$r = $tech->get("/technician/repair_detail.php?id=$repairId");
check('หน้าช่างแสดงผลซ่อมที่บันทึกแล้ว', str_contains($r['body'], 'เปลี่ยนแหล่งจ่ายไฟ') && !bad_output($r['body']));
$hist = (int)$conn->query("SELECT COUNT(*) FROM repair_status_history WHERE repair_id=$repairId")->fetchColumn();
check('มีประวัติสถานะครบ (pending, confirmed, assigned x2, in_progress, completed)', $hist === 6, "history=$hist");

$r = $user->post('/user/track.php', ['repair_code' => $repairCode]);
check('ผู้ใช้เห็นสถานะซ่อมเสร็จ + ชื่อช่าง', str_contains($r['body'], 'ซ่อมเสร็จแล้ว') && str_contains($r['body'], 'ช่าง ทดสอบ'));

echo "== ระบบแชท\n";
$roomId = (int)$conn->query("SELECT id FROM chat_rooms WHERE repair_id=$repairId")->fetchColumn();
foreach (['/chat/index.php', '/chat/new_chat.php', "/chat/room.php?id=$roomId"] as $p) {
    $r = $user->get($p);
    check("ผู้ใช้เปิด $p", $r['code'] === 200 && !bad_output($r['body']), (string)bad_output($r['body']));
}
$page = $user->get("/chat/room.php?id=$roomId");
preg_match('/const csrfToken = "([a-f0-9]+)"/', $page['body'], $m);
$chatToken = $m[1] ?? '';
check('มีโทเค็นแชทในหน้า', $chatToken !== '');
$r = $user->request('POST', "/chat/room.php?id=$roomId", [
    'action' => 'send', 'message' => 'สวัสดีครับช่าง', 'csrf_token' => $chatToken,
], ['X-Requested-With: XMLHttpRequest']);
$j = json_decode($r['body'], true);
check('ส่งข้อความแชท (JSON)', ($j['success'] ?? false) === true, $r['body']);
$msgId = (int)($j['message']['id'] ?? 0);

$r = $tech->get('/chat/index.php');
check('ช่างเห็นข้อความที่ยังไม่อ่านในรายการแชท', str_contains($r['body'], 'สวัสดีครับช่าง') && !bad_output($r['body']), (string)bad_output($r['body']));
$r = $tech->get("/chat/get_messages.php?room_id=$roomId&last_id=0");
$j = json_decode($r['body'], true);
check('get_messages.php ส่งข้อความกลับ', ($j['count'] ?? 0) === 1, $r['body']);

$r = $user->request('POST', "/chat/room.php?id=$roomId", ['action' => 'edit', 'message_id' => $msgId, 'message' => 'แก้ไขแล้ว', 'csrf_token' => $chatToken], ['X-Requested-With: XMLHttpRequest']);
check('แก้ไขข้อความ', (json_decode($r['body'], true)['success'] ?? false) === true, $r['body']);
$r = $user->request('POST', "/chat/room.php?id=$roomId", ['action' => 'delete', 'message_id' => $msgId, 'csrf_token' => $chatToken], ['X-Requested-With: XMLHttpRequest']);
check('ลบข้อความ', (json_decode($r['body'], true)['success'] ?? false) === true, $r['body']);

$r = $user->post('/chat/new_chat.php', ['target_id' => $techId]);
check('เริ่มแชทส่วนตัวกับช่าง -> room.php', str_contains($r['location'], 'room.php?id='), $r['location'] . substr(strip_tags($r['body']), 0, 200));
$r2 = $user->post('/chat/new_chat.php', ['target_id' => $techId]);
check('เริ่มแชทซ้ำใช้ห้องเดิม', $r['location'] === $r2['location']);

$r = $tech->get("/chat/room.php?id=$roomId");
check('ช่างเปิดห้องแชทงานซ่อมได้', $r['code'] === 200);
$r = $guest->get("/chat/room.php?id=$roomId");
check('ผู้ไม่ได้เข้าสู่ระบบเข้าห้องแชทไม่ได้', $r['code'] === 302);

echo "== โปรไฟล์ / สิทธิ์ / ออกจากระบบ\n";
$r = $user->post('/profile.php', [
    'full_name' => 'ผู้ใช้ ทดสอบ (แก้ไข)', 'phone' => $userPhone, 'email' => "u$suffix@example.com",
    'old_password' => '', 'new_password' => '', 'confirm_password' => '',
    'profile_image' => new CURLFile($png, 'image/png', 'me.png'),
], '/profile.php');
check('แก้ไขโปรไฟล์ + อัปโหลดรูป -> redirect', $r['code'] === 302, "code={$r['code']} " . substr(strip_tags($r['body']), 0, 300));
$img = $conn->query("SELECT profile_image FROM users WHERE phone='$userPhone'")->fetchColumn();
check('บันทึกรูปโปรไฟล์', !empty($img), (string)$img);
$r = $user->get('/user/dashboard.php');
check('แดชบอร์ดผู้ใช้แสดงรูปโปรไฟล์', $img && str_contains($r['body'], (string)$img));

$r = $user->get('/admin/dashboard.php');
check('ผู้ใช้ทั่วไปเข้าหน้าแอดมินไม่ได้', $r['code'] === 302 && str_contains($r['location'], 'login.php'));
$r = $tech->get('/admin/users.php');
check('ช่างเข้าหน้าจัดการผู้ใช้ไม่ได้', $r['code'] === 302);

$r = $admin->get('/logout.php');
check('ออกจากระบบ', $r['code'] === 302);
$r = $admin->get('/admin/dashboard.php');
check('หลังออกจากระบบเข้าหน้าแอดมินไม่ได้', $r['code'] === 302);

echo "== ล้างข้อมูลทดสอบ\n";
$ids = $conn->query("SELECT id FROM users WHERE phone IN ('$adminPhone','$techPhone','$userPhone')")->fetchAll(PDO::FETCH_COLUMN);
if ($ids) {
    $in = implode(',', array_map('intval', $ids));
    $conn->exec("DELETE FROM repairs WHERE user_id IN ($in)");
    $conn->exec("DELETE FROM users WHERE id IN ($in)");
}
foreach ([$repair['image_before'] ?? null, $res['image_after'] ?? null, $img ?: null] as $f) {
    storage_delete($f);
}
echo "ล้างข้อมูลเสร็จ\n";

echo "\nสรุป: ผ่าน $pass รายการ, ไม่ผ่าน $fail รายการ\n";
exit($fail === 0 ? 0 : 1);
