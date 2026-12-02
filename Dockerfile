# ==========================================================
# PawNest & CozyPaws - Dockerfile (PHP 8.2 + Apache)
# ==========================================================

FROM php:8.2-apache

# Cài đặt MariaDB dự phòng (chỉ chạy khi deploy Render chưa gắn DB ngoài) và extension pdo_mysql
RUN apt-get update \
    && apt-get install -y --no-install-recommends mariadb-server \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql

# Cấu hình MariaDB tối ưu RAM cho gói miễn phí Render (512MB RAM) & khóa localhost
RUN printf '[mysqld]\nbind-address = 127.0.0.1\nport = 3306\ninnodb_buffer_pool_size = 32M\nmax_connections = 30\nperformance_schema = OFF\nskip-name-resolve = ON\ncharacter-set-server = utf8mb4\ncollation-server = utf8mb4_unicode_ci\n' > /etc/mysql/mariadb.conf.d/99-pawnest.cnf

# Bật Apache mod_rewrite & đặt ServerName tránh cảnh báo AH00558
RUN a2enmod rewrite \
    && echo "ServerName localhost" >> /etc/apache2/apache2.conf

# Cấu hình thư mục làm việc
WORKDIR /var/www/html

# Sao chép mã nguồn vào container
COPY . /var/www/html/

# Cài entrypoint (chuyển CRLF -> LF trên Windows) & phân quyền thư mục
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh \
    && mkdir -p /var/www/html/assets/img/uploads/services /var/www/html/assets/img/uploads/gallery \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Expose port 80
EXPOSE 80

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
