<?php
/**
 * การเชื่อมต่อฐานข้อมูล Supabase (PostgreSQL) ด้วย PDO
 *
 * ตั้งค่าผ่าน Environment Variables (ดูตัวอย่างใน .env.example):
 *   DATABASE_URL  = postgresql://postgres.xxxx:รหัสผ่าน@aws-0-xx.pooler.supabase.com:5432/postgres
 *   หรือแยกเป็น DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD
 */

require_once __DIR__ . '/includes/env.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/csrf.php';

date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Bangkok'));

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function db_config(): array
{
    $url = env('DATABASE_URL');

    if ($url) {
        $p = parse_url($url);

        if ($p === false || empty($p['host'])) {
            throw new RuntimeException('DATABASE_URL ไม่ถูกต้อง');
        }

        return [
            'host' => $p['host'],
            'port' => (int)($p['port'] ?? 5432),
            'name' => ltrim($p['path'] ?? '/postgres', '/') ?: 'postgres',
            'user' => rawurldecode($p['user'] ?? 'postgres'),
            'pass' => rawurldecode($p['pass'] ?? ''),
        ];
    }

    $host = env('DB_HOST');

    if (!$host) {
        throw new RuntimeException('ยังไม่ได้ตั้งค่า DATABASE_URL หรือ DB_HOST');
    }

    return [
        'host' => $host,
        'port' => (int)env('DB_PORT', 5432),
        'name' => env('DB_NAME', 'postgres'),
        'user' => env('DB_USER', 'postgres'),
        'pass' => env('DB_PASSWORD', ''),
    ];
}

function db_connect(): PDO
{
    $cfg = db_config();

    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['name'],
        env('DB_SSLMODE', 'require')
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 10,
    ];

    // ถ้าใช้ Transaction pooler (พอร์ต 6543) ให้ตั้ง DB_EMULATE_PREPARES=true
    if (env_bool('DB_EMULATE_PREPARES', false)) {
        $options[PDO::ATTR_EMULATE_PREPARES] = true;
        $options[PDO::PGSQL_ATTR_DISABLE_PREPARES] = true;
    }

    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
    $pdo->exec("SET TIME ZONE 'Asia/Bangkok'");

    return $pdo;
}

try {
    $conn = db_connect();
} catch (Throwable $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);

    $detail = env_bool('APP_DEBUG', false)
        ? '<p style="color:#777;font-size:13px">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
        : '';

    exit(
        '<!DOCTYPE html><html lang="th"><meta charset="UTF-8"><body ' .
        'style="font-family:Tahoma,sans-serif;text-align:center;padding:60px">' .
        '<h2>เชื่อมต่อฐานข้อมูลไม่สำเร็จ</h2>' .
        '<p>กรุณาลองใหม่อีกครั้ง หรือติดต่อผู้ดูแลระบบ</p>' . $detail . '</body></html>'
    );
}

csrf_boot();
