<?php
/**
 * ป้องกัน CSRF ทั้งระบบแบบรวมศูนย์
 *
 *  1) ทุกคำขอแบบ POST ต้องมีโทเค็น _csrf ที่ตรงกับ Session (หรือส่งผ่าน Header X-CSRF-Token)
 *  2) ฟอร์ม <form method="POST"> ทุกฟอร์มจะถูกแทรก hidden field _csrf ให้อัตโนมัติ
 *
 * หน้าที่มีระบบ CSRF ของตัวเองอยู่แล้วจะถูกยกเว้น
 */

if (!function_exists('csrf_token')) {

    function csrf_exempt_scripts(): array
    {
        return [
            '/chat/room.php',            // มีโทเค็นของห้องแชทเอง
            '/admin/settings.php',       // มีโทเค็นของตัวเอง
            '/admin/reset_password.php', // มีโทเค็นของตัวเอง
        ];
    }

    function csrf_is_exempt(): bool
    {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

        foreach (csrf_exempt_scripts() as $exempt) {
            if (substr($script, -strlen($exempt)) === $exempt) {
                return true;
            }
        }

        return false;
    }

    function csrf_token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf'];
    }

    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' .
            htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    function csrf_boot(): void
    {
        if (PHP_SAPI === 'cli' || csrf_is_exempt()) {
            return;
        }

        $token = csrf_token();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

            if (!is_string($sent) || !hash_equals($token, $sent)) {
                http_response_code(419);
                header('Content-Type: text/html; charset=UTF-8');
                echo '<!DOCTYPE html><html lang="th"><meta charset="UTF-8">' .
                     '<body style="font-family:Tahoma,sans-serif;text-align:center;padding:60px">' .
                     '<h2>เซสชันหมดอายุหรือคำขอไม่ถูกต้อง</h2>' .
                     '<p>กรุณากลับไปหน้าก่อนหน้า รีเฟรชหน้าเว็บ แล้วลองใหม่อีกครั้ง</p>' .
                     '</body></html>';
                exit;
            }
        }

        // แทรกโทเค็นลงในทุกฟอร์ม POST ของหน้า HTML
        ob_start(function (string $html) use ($token): string {
            foreach (headers_list() as $header) {
                if (stripos($header, 'content-type:') === 0 && stripos($header, 'text/html') === false) {
                    return $html; // ไม่แตะต้อง JSON / ไฟล์อื่น
                }
            }

            $field = '<input type="hidden" name="_csrf" value="' .
                htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';

            return preg_replace_callback(
                '/<form\b[^>]*>/i',
                function (array $m) use ($field): string {
                    if (preg_match('/\bmethod\s*=\s*["\']?post\b/i', $m[0])) {
                        return $m[0] . $field;
                    }
                    return $m[0];
                },
                $html
            ) ?? $html;
        });
    }
}
