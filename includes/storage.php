<?php
/**
 * จัดเก็บรูปภาพ
 *  - ถ้าตั้งค่า SUPABASE_URL + SUPABASE_SECRET_KEY  => เก็บที่ Supabase Storage (แนะนำ)
 *  - ถ้าไม่ได้ตั้งค่า                              => เก็บในโฟลเดอร์ uploads/ ของเครื่อง
 *
 * ค่าที่บันทึกลงฐานข้อมูล:
 *  - Supabase  : URL เต็มของรูป (https://...)
 *  - Local     : พาธสัมพัทธ์ เช่น uploads/profiles/xxx.jpg
 */

require_once __DIR__ . '/env.php';

if (!function_exists('storage_driver')) {

    function storage_config(): array
    {
        $url = rtrim((string)env('SUPABASE_URL', ''), '/');
        $key = (string)(env('SUPABASE_SECRET_KEY') ?? env('SUPABASE_SERVICE_ROLE_KEY', ''));

        return [
            'url'    => $url,
            'key'    => $key,
            'bucket' => (string)env('SUPABASE_BUCKET', 'repair-images'),
        ];
    }

    function storage_driver(): string
    {
        $cfg = storage_config();

        return ($cfg['url'] !== '' && $cfg['key'] !== '') ? 'supabase' : 'local';
    }

    /** ส่วนหัวสำหรับเรียก Storage API (รองรับทั้งคีย์รูปแบบใหม่ sb_secret_ และ JWT แบบเดิม) */
    function storage_headers(array $cfg, array $extra = []): array
    {
        $headers = ['apikey: ' . $cfg['key']];

        // คีย์แบบเดิม (service_role JWT) ต้องส่ง Authorization ด้วย
        // คีย์แบบใหม่ (sb_secret_...) ไม่ใช่ JWT จึงห้ามส่งใน Authorization
        if (strpos($cfg['key'], 'sb_') !== 0) {
            $headers[] = 'Authorization: Bearer ' . $cfg['key'];
        }

        return array_merge($headers, $extra);
    }

    function storage_encode_path(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * บันทึกไฟล์ภาพ แล้วคืนค่าที่ใช้เก็บในฐานข้อมูล
     *
     * @param string $tmpFile  ไฟล์ชั่วคราวที่อัปโหลดมา
     * @param string $folder   โฟลเดอร์ย่อย เช่น repairs, results, profiles
     * @param string $fileName ชื่อไฟล์ปลายทาง
     * @param string $mime     MIME type เช่น image/jpeg
     * @throws Exception เมื่อบันทึกไม่สำเร็จ
     */
    function storage_save(string $tmpFile, string $folder, string $fileName, string $mime): string
    {
        $objectPath = trim($folder, '/') . '/' . $fileName;

        if (storage_driver() === 'supabase') {
            $cfg = storage_config();
            $endpoint = $cfg['url'] . '/storage/v1/object/' .
                rawurlencode($cfg['bucket']) . '/' . storage_encode_path($objectPath);

            $body = file_get_contents($tmpFile);

            if ($body === false) {
                throw new Exception('ไม่สามารถอ่านไฟล์รูปภาพได้');
            }

            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER     => storage_headers($cfg, [
                    'Content-Type: ' . $mime,
                    'Cache-Control: max-age=31536000',
                    'x-upsert: false',
                ]),
            ]);

            $response = curl_exec($ch);
            $status   = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error    = curl_error($ch);
            curl_close($ch);

            if ($response === false || $status < 200 || $status >= 300) {
                error_log("Supabase Storage upload failed ({$status}): {$error} {$response}");
                throw new Exception('ไม่สามารถอัปโหลดรูปภาพไปยังที่จัดเก็บได้');
            }

            return $cfg['url'] . '/storage/v1/object/public/' .
                rawurlencode($cfg['bucket']) . '/' . storage_encode_path($objectPath);
        }

        // โหมดเก็บในเครื่อง
        $dir = dirname(__DIR__) . '/uploads/' . trim($folder, '/') . '/';

        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new Exception('ไม่สามารถสร้างโฟลเดอร์เก็บรูปภาพได้');
        }

        $target = $dir . $fileName;

        if (!move_uploaded_file($tmpFile, $target)) {
            // รองรับกรณีสคริปต์ทดสอบ (ไม่ใช่การอัปโหลดผ่าน HTTP)
            if (!is_uploaded_file($tmpFile) && PHP_SAPI === 'cli' && copy($tmpFile, $target)) {
                return 'uploads/' . trim($folder, '/') . '/' . $fileName;
            }
            throw new Exception('ไม่สามารถบันทึกรูปภาพได้');
        }

        return 'uploads/' . trim($folder, '/') . '/' . $fileName;
    }

    /** ลบรูปภาพที่เคยบันทึกไว้ (ไม่ทำให้เกิด error หากลบไม่ได้) */
    function storage_delete(?string $stored): void
    {
        if ($stored === null || $stored === '') {
            return;
        }

        try {
            if (preg_match('#^https?://#i', $stored)) {
                $cfg = storage_config();
                $prefix = $cfg['url'] . '/storage/v1/object/public/' . rawurlencode($cfg['bucket']) . '/';

                // ลบเฉพาะไฟล์ที่อยู่ใน bucket ของระบบนี้เท่านั้น
                if ($cfg['url'] === '' || strpos($stored, $prefix) !== 0) {
                    return;
                }

                $objectPath = substr($stored, strlen($prefix));
                $endpoint = $cfg['url'] . '/storage/v1/object/' .
                    rawurlencode($cfg['bucket']) . '/' . $objectPath;

                $ch = curl_init($endpoint);
                curl_setopt_array($ch, [
                    CURLOPT_CUSTOMREQUEST  => 'DELETE',
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 15,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_HTTPHEADER     => storage_headers($cfg),
                ]);
                curl_exec($ch);
                curl_close($ch);
                return;
            }

            // ไฟล์ในเครื่อง: อนุญาตเฉพาะภายใต้ uploads/
            $relative = ltrim($stored, '/');
            if (strpos($relative, 'uploads/') !== 0 || strpos($relative, '..') !== false) {
                return;
            }

            $file = dirname(__DIR__) . '/' . $relative;
            if (is_file($file)) {
                @unlink($file);
            }
        } catch (Throwable $e) {
            error_log('storage_delete: ' . $e->getMessage());
        }
    }

    /**
     * แปลงค่าที่เก็บในฐานข้อมูลเป็น URL สำหรับแสดงรูป
     *
     * @param string $prefix พาธย้อนกลับจากหน้าปัจจุบันไปยังโฟลเดอร์ราก เช่น "../"
     */
    function asset_url(?string $stored, string $prefix = ''): string
    {
        if ($stored === null || $stored === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $stored)) {
            return $stored;
        }

        return $prefix . ltrim($stored, '/');
    }
}
