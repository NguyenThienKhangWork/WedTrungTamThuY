<?php
/**
 * PawNest & CozyPaws - Idempotent Schema & Seed Migration v2
 * Cập nhật DB: nhiều dịch vụ/lịch hẹn, ảnh thật dịch vụ, quản lý user, mã giảm giá & đơn hàng shop
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$pdo = Database::getConnection();

function columnExists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c
    ');
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

// 1. Bảng services: thêm cột image nếu chưa có & cập nhật ảnh thật chuẩn cho 5 dịch vụ gốc
if (!columnExists($pdo, 'services', 'image')) {
    $pdo->exec('ALTER TABLE services ADD COLUMN image VARCHAR(500) NULL AFTER description');
}

$realServiceImages = [
    1 => 'https://images.unsplash.com/photo-1516734212186-a967f81ad0d7?auto=format&fit=crop&w=800&q=80',
    2 => 'https://images.pexels.com/photos/19145899/pexels-photo-19145899.jpeg?auto=compress&cs=tinysrgb&w=800',
    3 => 'https://images.pexels.com/photos/6816838/pexels-photo-6816838.jpeg?auto=compress&cs=tinysrgb&w=800',
    4 => 'https://images.pexels.com/photos/6235650/pexels-photo-6235650.jpeg?auto=compress&cs=tinysrgb&w=800',
    5 => 'https://images.pexels.com/photos/7469213/pexels-photo-7469213.jpeg?auto=compress&cs=tinysrgb&w=800',
];
$updImg = $pdo->prepare('UPDATE services SET image = :img WHERE id = :id');
foreach ($realServiceImages as $sid => $imgUrl) {
    $updImg->execute(['img' => $imgUrl, 'id' => $sid]);
}

// 2. Bảng appointments: hỗ trợ nhiều dịch vụ, tổng tiền và mã giảm giá
if (!columnExists($pdo, 'appointments', 'subtotal_price')) {
    $pdo->exec('ALTER TABLE appointments ADD COLUMN subtotal_price DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER created_at');
}
if (!columnExists($pdo, 'appointments', 'discount_code')) {
    $pdo->exec('ALTER TABLE appointments ADD COLUMN discount_code VARCHAR(40) NULL AFTER subtotal_price');
}
if (!columnExists($pdo, 'appointments', 'discount_amount')) {
    $pdo->exec('ALTER TABLE appointments ADD COLUMN discount_amount DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER discount_code');
}
if (!columnExists($pdo, 'appointments', 'total_price')) {
    $pdo->exec('ALTER TABLE appointments ADD COLUMN total_price DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER discount_amount');
}

// 3. Bảng trung gian appointment_services (Nhiều dịch vụ cho 1 lịch hẹn)
$pdo->exec("
    CREATE TABLE IF NOT EXISTS appointment_services (
        id INT AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT NOT NULL,
        service_id INT NOT NULL,
        service_name VARCHAR(150) NOT NULL,
        price DECIMAL(12,0) NOT NULL DEFAULT 0,
        duration_min INT NOT NULL DEFAULT 60,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_appointment (appointment_id),
        INDEX idx_service (service_id),
        FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
        FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// Sửa service_id bị gán nhầm ở lịch hẹn cũ nếu service_name_direct khớp tên dịch vụ
$pdo->exec("
    UPDATE appointments a
    JOIN services s ON a.service_name_direct = s.name
    SET a.service_id = s.id
    WHERE a.service_name_direct IS NOT NULL AND a.service_name_direct != '' AND a.service_id != s.id
");

// Backfill subtotal_price / total_price và appointment_services cho lịch hẹn cũ
$pdo->exec("
    UPDATE appointments a
    JOIN services s ON a.service_id = s.id
    SET a.subtotal_price = CASE WHEN a.subtotal_price = 0 THEN s.price ELSE a.subtotal_price END,
        a.total_price = CASE WHEN a.total_price = 0 THEN s.price ELSE a.total_price END
");

$pdo->exec("
    INSERT INTO appointment_services (appointment_id, service_id, service_name, price, duration_min)
    SELECT a.id, s.id, COALESCE(NULLIF(a.service_name_direct, ''), s.name), s.price, s.duration_min
    FROM appointments a
    JOIN services s ON a.service_id = s.id
    WHERE NOT EXISTS (
        SELECT 1 FROM appointment_services aps WHERE aps.appointment_id = a.id
    )
");

// 4. Bảng customers & users: hỗ trợ khóa/mở tài khoản và quản lý user
if (!columnExists($pdo, 'customers', 'is_active')) {
    $pdo->exec('ALTER TABLE customers ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER consent_at');
}
if (!columnExists($pdo, 'users', 'full_name')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN full_name VARCHAR(100) NULL AFTER username');
}
if (!columnExists($pdo, 'users', 'email')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN email VARCHAR(100) NULL AFTER full_name');
}
if (!columnExists($pdo, 'users', 'is_active')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role');
}
if (!columnExists($pdo, 'users', 'created_at')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP');
}

$pdo->exec("
    UPDATE users u
    LEFT JOIN staff s ON u.staff_id = s.id
    SET u.full_name = COALESCE(u.full_name, s.full_name, u.username)
");

// 5. Bảng discount_codes (Mã giảm giá)
$pdo->exec("
    CREATE TABLE IF NOT EXISTS discount_codes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(40) NOT NULL UNIQUE,
        description VARCHAR(255) NULL,
        discount_type ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
        discount_value DECIMAL(12,2) NOT NULL DEFAULT 0,
        max_discount DECIMAL(12,0) NULL,
        min_order_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
        applies_to ENUM('all', 'service', 'product') NOT NULL DEFAULT 'all',
        usage_limit INT NULL,
        used_count INT NOT NULL DEFAULT 0,
        starts_at DATETIME NULL,
        expires_at DATETIME NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_code (code),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$seedCodes = [
    ['PAWNEST10', 'Giảm 10% tối đa 100.000đ cho toàn bộ dịch vụ & cửa hàng', 'percent', 10, 100000, 0, 'all', null],
    ['WELCOME50K', 'Giảm ngay 50.000đ cho đơn hàng/lịch hẹn từ 200.000đ', 'fixed', 50000, null, 200000, 'all', null],
    ['SPAVIP20', 'Ưu đãi 20% tối đa 150.000đ riêng cho Đặt lịch dịch vụ từ 300.000đ', 'percent', 20, 150000, 300000, 'service', 100],
    ['SHOP15', 'Giảm 15% tối đa 80.000đ khi mua Thức ăn, Thuốc & Phụ kiện', 'percent', 15, 80000, 100000, 'product', 100],
];
$insCode = $pdo->prepare('
    INSERT INTO discount_codes (code, description, discount_type, discount_value, max_discount, min_order_amount, applies_to, usage_limit, is_active)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
    ON DUPLICATE KEY UPDATE description = VALUES(description)
');
foreach ($seedCodes as $sc) {
    $insCode->execute($sc);
}

// 6. Bảng shop_orders (Lưu đơn hàng cửa hàng kèm mã giảm giá)
$pdo->exec("
    CREATE TABLE IF NOT EXISTS shop_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_code VARCHAR(40) NOT NULL UNIQUE,
        product_id INT NOT NULL,
        product_name VARCHAR(255) NOT NULL,
        quantity INT NOT NULL,
        unit_price DECIMAL(12,0) NOT NULL,
        subtotal_amount DECIMAL(12,0) NOT NULL,
        discount_code VARCHAR(40) NULL,
        discount_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
        total_amount DECIMAL(12,0) NOT NULL,
        customer_name VARCHAR(100) NOT NULL,
        customer_phone VARCHAR(20) NOT NULL,
        customer_address VARCHAR(255) NULL,
        payment_method ENUM('at_store', 'bank_transfer') NOT NULL DEFAULT 'at_store',
        payment_status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
        notes TEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

echo "Migration v2 completed successfully!\n";
