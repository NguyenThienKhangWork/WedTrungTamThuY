#!/usr/bin/env bash
set -euo pipefail

# 1. Cập nhật cổng Apache nếu nền tảng (Render) truyền biến PORT động
APACHE_PORT="${PORT:-80}"
if [ "${APACHE_PORT}" != "80" ]; then
    sed -ri "s/^Listen [0-9]+/Listen ${APACHE_PORT}/" /etc/apache2/ports.conf
    sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${APACHE_PORT}>/" /etc/apache2/sites-available/000-default.conf
fi

# 2. Đảm bảo thư mục upload ảnh luôn tồn tại và ghi được bởi Apache (www-data)
mkdir -p /var/www/html/assets/img/uploads/services /var/www/html/assets/img/uploads/gallery
chown -R www-data:www-data /var/www/html/assets/img/uploads || true

# 3. Nếu KHÔNG cấu hình DB ngoài (DB_HOST / DATABASE_URL / MYSQL_URL), bật MariaDB nội bộ dự phòng
if [ -z "${DB_HOST:-}" ] && [ -z "${DATABASE_URL:-}" ] && [ -z "${MYSQL_URL:-}" ]; then
    echo "[PawNest] Không thấy DB ngoài -> Khởi động MariaDB nội bộ (Render Demo Mode)..."

    mkdir -p /run/mysqld /var/lib/mysql
    chown -R mysql:mysql /run/mysqld /var/lib/mysql

    if [ ! -d "/var/lib/mysql/mysql" ]; then
        mariadb-install-db --user=mysql --datadir=/var/lib/mysql >/dev/null
    fi

    mariadbd --user=mysql --datadir=/var/lib/mysql --pid-file=/run/mysqld/mysqld.pid >/var/log/mariadb-pawnest.log 2>&1 &

    db_ready=0
    for _ in $(seq 1 60); do
        if mariadb-admin --socket=/run/mysqld/mysqld.sock ping --silent >/dev/null 2>&1; then
            db_ready=1
            break
        fi
        sleep 0.5
    done

    if [ "${db_ready}" -ne 1 ]; then
        echo "[PawNest] LỖI: MariaDB nội bộ không thể khởi động!" >&2
        tail -n 40 /var/log/mariadb-pawnest.log >&2 || true
        exit 1
    fi

    mariadb --socket=/run/mysqld/mysqld.sock -u root <<'EOSQL'
ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING PASSWORD('');
CREATE USER IF NOT EXISTS 'root'@'127.0.0.1' IDENTIFIED VIA mysql_native_password USING PASSWORD('');
ALTER USER 'root'@'127.0.0.1' IDENTIFIED VIA mysql_native_password USING PASSWORD('');
GRANT ALL PRIVILEGES ON *.* TO 'root'@'127.0.0.1' WITH GRANT OPTION;
CREATE DATABASE IF NOT EXISTS pawnest_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
FLUSH PRIVILEGES;
EOSQL

    TABLE_COUNT="$(mariadb --socket=/run/mysqld/mysqld.sock -u root -N -s -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='pawnest_db';")"
    if [ "${TABLE_COUNT:-0}" -lt 15 ]; then
        echo "[PawNest] Đang nạp database/schema.sql & database/seed.sql..."
        mariadb --socket=/run/mysqld/mysqld.sock -u root --default-character-set=utf8mb4 pawnest_db < /var/www/html/database/schema.sql
        mariadb --socket=/run/mysqld/mysqld.sock -u root --default-character-set=utf8mb4 pawnest_db < /var/www/html/database/seed.sql
        echo "[PawNest] Đã khởi tạo xong CSDL pawnest_db (15 bảng + dữ liệu mẫu)."
    fi
else
    echo "[PawNest] Kết nối cơ sở dữ liệu bên ngoài (${DB_HOST:-DATABASE_URL})."
fi

exec "$@"
