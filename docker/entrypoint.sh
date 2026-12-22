#!/bin/sh
set -e

# Render กำหนดพอร์ตผ่านตัวแปร PORT (ค่าเริ่มต้น 80)
PORT="${PORT:-80}"
sed -i "s/^Listen [0-9]*$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# เปิดใช้ Secure cookie เมื่อเว็บใช้ HTTPS
if [ "${SESSION_COOKIE_SECURE}" = "true" ]; then
    echo "session.cookie_secure=1" > /usr/local/etc/php/conf.d/zz-session-secure.ini
fi

mkdir -p /var/www/html/uploads/profiles
chown -R www-data:www-data /var/www/html/uploads

exec apache2-foreground
