<?php
/**
 * ตัวช่วยอ่านค่าตั้งค่า (Environment Variables)
 * - บน Server จริง (Render/Docker) ให้ตั้งเป็น Environment Variables
 * - ตอนพัฒนาในเครื่อง ให้สร้างไฟล์ .env (คัดลอกจาก .env.example)
 */

if (!function_exists('load_env_file')) {
    function load_env_file(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key   = trim($key);
            $value = trim($value);

            // ตัดเครื่องหมายคำพูดครอบค่า
            if (
                strlen($value) >= 2 &&
                ($value[0] === '"' || $value[0] === "'") &&
                substr($value, -1) === $value[0]
            ) {
                $value = substr($value, 1, -1);
            }

            // ค่าที่ตั้งไว้ใน Environment จริงมีความสำคัญกว่า .env
            if (getenv($key) === false) {
                putenv($key . '=' . $value);
                $_ENV[$key] = $value;
            }
        }
    }
}

if (!function_exists('env')) {
    function env(string $key, $default = null)
    {
        $value = getenv($key);

        if ($value === false || $value === '') {
            return $default;
        }

        return $value;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        $value = env($key);

        if ($value === null) {
            return $default;
        }

        return in_array(strtolower((string)$value), ['1', 'true', 'yes', 'on'], true);
    }
}

load_env_file(dirname(__DIR__) . '/.env');
