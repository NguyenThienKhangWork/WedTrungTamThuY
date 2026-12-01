<?php
/**
 * PawNest & CozyPaws - Database Normalization Migration v3 (3NF - 15 Tables)
 * Chuẩn hóa toàn bộ CSDL, sửa lỗi khóa ngoại, loại bỏ cột dư thừa vi phạm 3NF, sửa mojibake UTF-8 và thêm shop_order_items
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$pdo = Database::getConnection();
$pdo->exec('SET NAMES utf8mb4');

function colExists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c
    ');
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function tblExists(PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t
    ');
    $stmt->execute(['t' => $table]);
    return (int)$stmt->fetchColumn() > 0;
}

function idxExists(PDO $pdo, string $table, string $index): bool {
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i
    ');
    $stmt->execute(['t' => $table, 'i' => $index]);
    return (int)$stmt->fetchColumn() > 0;
}

function findFkName(PDO $pdo, string $table, string $column, string $refTable): ?string {
    $stmt = $pdo->prepare('
        SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c AND REFERENCED_TABLE_NAME = :r
        LIMIT 1
    ');
    $stmt->execute(['t' => $table, 'c' => $column, 'r' => $refTable]);
    $name = $stmt->fetchColumn();
    return $name ? (string)$name : null;
}

echo "Starting DB Normalization Migration v3...\n";

// 1. Chuẩn hóa bảng customers (phone & email UNIQUE, thêm index active)
$pdo->exec("UPDATE customers SET email = NULL WHERE email = ''");
if (idxExists($pdo, 'customers', 'idx_phone')) {
    $pdo->exec('ALTER TABLE customers DROP INDEX idx_phone');
}
if (!idxExists($pdo, 'customers', 'uq_customers_phone')) {
    $pdo->exec('ALTER TABLE customers ADD UNIQUE KEY uq_customers_phone (phone)');
}
if (!idxExists($pdo, 'customers', 'uq_customers_email')) {
    $pdo->exec('ALTER TABLE customers ADD UNIQUE KEY uq_customers_email (email)');
}

// 2. Thêm created_at cho pets & services; chuẩn hóa gallery & notifications
if (!colExists($pdo, 'pets', 'created_at')) {
    $pdo->exec('ALTER TABLE pets ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
}
if (!colExists($pdo, 'services', 'created_at')) {
    $pdo->exec('ALTER TABLE services ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
}
if (!colExists($pdo, 'gallery', 'caption')) {
    $pdo->exec('ALTER TABLE gallery ADD COLUMN caption VARCHAR(255) NULL AFTER image_after');
}
if (!colExists($pdo, 'gallery', 'created_at')) {
    $pdo->exec('ALTER TABLE gallery ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
}
$pdo->exec("
    ALTER TABLE notifications
    MODIFY COLUMN appointment_id INT NULL,
    MODIFY COLUMN channel ENUM('in_app', 'email', 'sms', 'zalo') NOT NULL DEFAULT 'zalo',
    MODIFY COLUMN type ENUM('confirm', 'reminder_24h', 'reminder_2h', 'cancelled', 'completed', 'order', 'payment', 'promo', 'stock_alert', 'review', 'system') NOT NULL DEFAULT 'confirm',
    MODIFY COLUMN status ENUM('pending', 'sent', 'failed') NOT NULL DEFAULT 'sent'
");
if (!colExists($pdo, 'notifications', 'customer_id')) {
    $pdo->exec('ALTER TABLE notifications ADD COLUMN customer_id INT NULL AFTER id');
    $pdo->exec('ALTER TABLE notifications ADD INDEX idx_notif_customer (customer_id)');
    $pdo->exec('ALTER TABLE notifications ADD CONSTRAINT fk_notif_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE');
}
if (!colExists($pdo, 'notifications', 'shop_order_id')) {
    $pdo->exec('ALTER TABLE notifications ADD COLUMN shop_order_id INT NULL AFTER appointment_id');
    $pdo->exec('ALTER TABLE notifications ADD INDEX idx_notif_order (shop_order_id)');
    $pdo->exec('ALTER TABLE notifications ADD CONSTRAINT fk_notif_order FOREIGN KEY (shop_order_id) REFERENCES shop_orders(id) ON DELETE SET NULL');
}
if (!colExists($pdo, 'notifications', 'audience')) {
    $pdo->exec("ALTER TABLE notifications ADD COLUMN audience ENUM('customer', 'admin', 'all') NOT NULL DEFAULT 'customer' AFTER shop_order_id");
}
if (!colExists($pdo, 'notifications', 'title')) {
    $pdo->exec('ALTER TABLE notifications ADD COLUMN title VARCHAR(180) NULL AFTER type');
}
if (!colExists($pdo, 'notifications', 'recipient')) {
    $pdo->exec('ALTER TABLE notifications ADD COLUMN recipient VARCHAR(100) NULL AFTER title');
}
if (!colExists($pdo, 'notifications', 'message')) {
    $pdo->exec('ALTER TABLE notifications ADD COLUMN message TEXT NULL AFTER recipient');
}
if (!colExists($pdo, 'notifications', 'target_url')) {
    $pdo->exec('ALTER TABLE notifications ADD COLUMN target_url VARCHAR(255) NULL AFTER message');
}
if (!colExists($pdo, 'notifications', 'is_read')) {
    $pdo->exec('ALTER TABLE notifications ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0 AFTER target_url');
}
if (!colExists($pdo, 'notifications', 'read_at')) {
    $pdo->exec('ALTER TABLE notifications ADD COLUMN read_at DATETIME NULL AFTER is_read');
}
if (!idxExists($pdo, 'notifications', 'idx_notif_audience_read')) {
    $pdo->exec('ALTER TABLE notifications ADD INDEX idx_notif_audience_read (audience, is_read)');
}
// Backfill customer_id, title & target_url cho các bản ghi thông báo cũ
$pdo->exec("UPDATE notifications n JOIN appointments a ON n.appointment_id = a.id SET n.customer_id = a.customer_id WHERE n.customer_id IS NULL");
$pdo->exec("UPDATE notifications SET title = CONCAT('Thông báo lịch hẹn #', appointment_id) WHERE title IS NULL AND appointment_id IS NOT NULL");
$pdo->exec("UPDATE notifications SET target_url = '/ho-so.php?tab=appointments' WHERE target_url IS NULL AND appointment_id IS NOT NULL");

// 3. Sửa mojibake UTF-8 và chuẩn hóa kiểu tiền tệ VND (DECIMAL(12,0)) cho products & inventory_logs
$pdo->exec("
    ALTER TABLE products
    MODIFY COLUMN price DECIMAL(12,0) NOT NULL DEFAULT 0,
    MODIFY COLUMN cost_price DECIMAL(12,0) NOT NULL DEFAULT 0,
    MODIFY COLUMN unit VARCHAR(50) NOT NULL DEFAULT 'Hộp'
");
$pdo->exec("UPDATE products SET unit = 'Hộp' WHERE unit LIKE 'H%p' AND unit != 'Hộp'");

if (!colExists($pdo, 'inventory_logs', 'user_id')) {
    $pdo->exec('ALTER TABLE inventory_logs ADD COLUMN user_id INT NULL AFTER product_id');
    $pdo->exec('ALTER TABLE inventory_logs ADD INDEX idx_inv_user (user_id)');
    $pdo->exec('ALTER TABLE inventory_logs ADD CONSTRAINT fk_inv_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL');
}
$pdo->exec("
    ALTER TABLE inventory_logs
    MODIFY COLUMN created_by VARCHAR(100) NOT NULL DEFAULT 'Hệ thống'
");
$pdo->exec("UPDATE inventory_logs SET created_by = 'Bác sĩ Khang' WHERE created_by LIKE 'B%c s% Khang'");
$pdo->exec("UPDATE inventory_logs l JOIN users u ON l.created_by = u.username OR l.created_by = u.full_name SET l.user_id = u.id WHERE l.user_id IS NULL");

// 4. Chuẩn hóa bảng users (full_name cho seed)
$pdo->exec("UPDATE users SET full_name = 'BS. Nguyễn Thiện Khang', email = COALESCE(email, 'admin@pawnest.vn') WHERE username = 'admin' AND (full_name IS NULL OR full_name = 'admin')");
$pdo->exec("UPDATE users SET full_name = 'Phạm Ngọc Trâm', email = COALESCE(email, 'letan@pawnest.vn') WHERE username = 'letan' AND (full_name IS NULL OR full_name = 'letan')");

// 5. Chuẩn hóa bảng appointments + appointment_services (loại bỏ cột vi phạm 3NF & lỗi slot)
if (colExists($pdo, 'appointments', 'service_id')) {
    // Bảo đảm mọi lịch hẹn cũ đều có dòng trong appointment_services trước khi bỏ cột service_id
    $pdo->exec("
        INSERT INTO appointment_services (appointment_id, service_id, service_name, price, duration_min)
        SELECT a.id, s.id, s.name, s.price, s.duration_min
        FROM appointments a
        JOIN services s ON a.service_id = s.id
        WHERE NOT EXISTS (
            SELECT 1 FROM appointment_services aps
            WHERE aps.appointment_id = a.id AND aps.service_id = s.id
        )
    ");
    $fkSvc = findFkName($pdo, 'appointments', 'service_id', 'services');
    if ($fkSvc) {
        $pdo->exec("ALTER TABLE appointments DROP FOREIGN KEY `{$fkSvc}`");
    }
    if (idxExists($pdo, 'appointments', 'service_id')) {
        $pdo->exec('ALTER TABLE appointments DROP INDEX service_id');
    }
    $pdo->exec('ALTER TABLE appointments DROP COLUMN service_id');
}

if (!idxExists($pdo, 'appointment_services', 'uq_app_service')) {
    // Xóa các bản ghi trùng (appointment_id, service_id) nếu có rồi gắn UNIQUE
    $pdo->exec('
        DELETE aps1 FROM appointment_services aps1
        INNER JOIN appointment_services aps2
            ON aps1.appointment_id = aps2.appointment_id
           AND aps1.service_id = aps2.service_id
           AND aps1.id > aps2.id
    ');
    $pdo->exec('ALTER TABLE appointment_services ADD UNIQUE KEY uq_app_service (appointment_id, service_id)');
}

// Gỡ bỏ UNIQUE uq_staff_slot cũ (vốn gây lỗi không cho đặt lại giờ sau khi hủy) -> chuyển thành index tra cứu nhanh
if (idxExists($pdo, 'appointments', 'uq_staff_slot')) {
    // Kiểm tra FK staff_id trước khi drop index nếu MySQL đang mượn uq_staff_slot cho FK
    if (!idxExists($pdo, 'appointments', 'idx_app_staff_slot')) {
        $pdo->exec('ALTER TABLE appointments ADD INDEX idx_app_staff_slot (staff_id, start_at, status)');
    }
    $pdo->exec('ALTER TABLE appointments DROP INDEX uq_staff_slot');
}

if (!colExists($pdo, 'appointments', 'discount_id')) {
    $pdo->exec('ALTER TABLE appointments ADD COLUMN discount_id INT NULL AFTER staff_id');
    $pdo->exec('ALTER TABLE appointments ADD INDEX idx_app_discount (discount_id)');
    $pdo->exec('ALTER TABLE appointments ADD CONSTRAINT fk_app_discount FOREIGN KEY (discount_id) REFERENCES discount_codes(id) ON DELETE SET NULL');
}
$pdo->exec('UPDATE appointments a JOIN discount_codes d ON UPPER(a.discount_code) = UPPER(d.code) SET a.discount_id = d.id WHERE a.discount_id IS NULL AND a.discount_code IS NOT NULL');

if (!colExists($pdo, 'appointments', 'payment_ref')) {
    $pdo->exec('ALTER TABLE appointments ADD COLUMN payment_ref VARCHAR(50) NULL AFTER payment_status');
}

foreach (['owner_name_direct', 'phone_direct', 'pet_name_direct', 'service_name_direct'] as $legacyCol) {
    if (colExists($pdo, 'appointments', $legacyCol)) {
        $pdo->exec("ALTER TABLE appointments DROP COLUMN `{$legacyCol}`");
    }
}

// 6. Chuẩn hóa shop_orders & tạo shop_order_items (M:N với products, liên kết customer_id & discount_id)
if (!tblExists($pdo, 'shop_order_items')) {
    $pdo->exec("
        CREATE TABLE shop_order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            product_id INT NOT NULL,
            product_name VARCHAR(255) NOT NULL,
            quantity INT NOT NULL,
            unit_price DECIMAL(12,0) NOT NULL,
            line_total DECIMAL(12,0) NOT NULL,
            INDEX idx_soi_order (order_id),
            INDEX idx_soi_product (product_id),
            CONSTRAINT fk_soi_order FOREIGN KEY (order_id) REFERENCES shop_orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_soi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

if (!colExists($pdo, 'shop_orders', 'customer_id')) {
    $pdo->exec('ALTER TABLE shop_orders ADD COLUMN customer_id INT NULL AFTER order_code');
    $pdo->exec('ALTER TABLE shop_orders ADD INDEX idx_orders_customer (customer_id)');
    $pdo->exec('ALTER TABLE shop_orders ADD CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL');
}
if (!colExists($pdo, 'shop_orders', 'discount_id')) {
    $pdo->exec('ALTER TABLE shop_orders ADD COLUMN discount_id INT NULL AFTER customer_id');
    $pdo->exec('ALTER TABLE shop_orders ADD INDEX idx_orders_discount (discount_id)');
    $pdo->exec('ALTER TABLE shop_orders ADD CONSTRAINT fk_orders_discount FOREIGN KEY (discount_id) REFERENCES discount_codes(id) ON DELETE SET NULL');
}
if (!colExists($pdo, 'shop_orders', 'payment_ref')) {
    $pdo->exec('ALTER TABLE shop_orders ADD COLUMN payment_ref VARCHAR(50) NULL AFTER payment_status');
}
if (!colExists($pdo, 'shop_orders', 'order_status')) {
    $pdo->exec("ALTER TABLE shop_orders ADD COLUMN order_status ENUM('pending', 'confirmed', 'shipping', 'completed', 'cancelled') NOT NULL DEFAULT 'pending' AFTER payment_ref");
}

// Chuyển dữ liệu đơn hàng cũ (nếu có cột product_id) sang shop_order_items rồi xóa cột dư thừa
if (colExists($pdo, 'shop_orders', 'product_id')) {
    $pdo->exec('
        INSERT INTO shop_order_items (order_id, product_id, product_name, quantity, unit_price, line_total)
        SELECT o.id, o.product_id, o.product_name, o.quantity, o.unit_price, (o.quantity * o.unit_price)
        FROM shop_orders o
        WHERE NOT EXISTS (SELECT 1 FROM shop_order_items oi WHERE oi.order_id = o.id)
    ');
    $pdo->exec('UPDATE shop_orders o JOIN customers c ON o.customer_phone = c.phone SET o.customer_id = c.id WHERE o.customer_id IS NULL');
    $pdo->exec('UPDATE shop_orders o JOIN discount_codes d ON UPPER(o.discount_code) = UPPER(d.code) SET o.discount_id = d.id WHERE o.discount_id IS NULL AND o.discount_code IS NOT NULL');

    $fkProd = findFkName($pdo, 'shop_orders', 'product_id', 'products');
    if ($fkProd) {
        $pdo->exec("ALTER TABLE shop_orders DROP FOREIGN KEY `{$fkProd}`");
    }
    if (idxExists($pdo, 'shop_orders', 'product_id')) {
        $pdo->exec('ALTER TABLE shop_orders DROP INDEX product_id');
    }
    foreach (['product_id', 'product_name', 'quantity', 'unit_price'] as $col) {
        if (colExists($pdo, 'shop_orders', $col)) {
            $pdo->exec("ALTER TABLE shop_orders DROP COLUMN `{$col}`");
        }
    }
}

// 7. Seed bổ sung dữ liệu mẫu cho gallery, notifications, shop_orders nếu chưa có
if ((int)$pdo->query('SELECT COUNT(*) FROM gallery')->fetchColumn() === 0) {
    $pdo->exec("
        INSERT INTO gallery (pet_id, image_before, image_after, caption, has_consent, is_visible)
        SELECT p.id, v.img_b, v.img_a, v.cap, 1, 1
        FROM (
            SELECT 1 AS pid, 'https://images.unsplash.com/photo-1548199973-03cce0bbc87b?auto=format&fit=crop&w=600&q=80' AS img_b, 'https://images.unsplash.com/photo-1612536057832-2ff7ead58194?auto=format&fit=crop&w=600&q=80' AS img_a, 'Bé Bơ tỉa mông trái tim & tắm thảo mộc' AS cap
            UNION ALL
            SELECT 2, 'https://images.unsplash.com/photo-1514888286974-6c03e2ca1dba?auto=format&fit=crop&w=600&q=80', 'https://images.unsplash.com/photo-1533738363-b7f9aef128ce?auto=format&fit=crop&w=600&q=80', 'Bé Mướp spa massage sục khí dịu êm'
            UNION ALL
            SELECT 3, 'https://images.unsplash.com/photo-1583511655857-d19b40a7a54e?auto=format&fit=crop&w=600&q=80', 'https://images.unsplash.com/photo-1583337130417-3346a1be7dee?auto=format&fit=crop&w=600&q=80', 'Bé Mochi tạo kiểu Teddy Bear tròn xoe'
        ) v
        JOIN pets p ON p.id = v.pid
    ");
}

if ((int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() === 0) {
    $pdo->exec("
        INSERT INTO notifications (customer_id, appointment_id, audience, channel, type, title, recipient, message, target_url, is_read, status)
        SELECT a.customer_id, a.id, 'customer', 'zalo', 'confirm',
               CONCAT('Xác nhận lịch hẹn #', a.id),
               c.phone,
               CONCAT('PawNest xác nhận lịch hẹn #', a.id, ' lúc ', DATE_FORMAT(a.start_at, '%H:%i %d/%m/%Y')),
               '/ho-so.php?tab=appointments',
               0, 'sent'
        FROM appointments a
        JOIN customers c ON a.customer_id = c.id
        ORDER BY a.id ASC LIMIT 3
    ");
}
if ((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE audience = 'admin'")->fetchColumn() === 0) {
    $pdo->exec("
        INSERT INTO notifications (customer_id, appointment_id, audience, channel, type, title, recipient, message, target_url, is_read, status)
        VALUES (NULL, NULL, 'admin', 'in_app', 'stock_alert', 'Cảnh báo tồn kho thuốc thiết yếu', 'Admin', 'Kiểm tra các loại vắc xin và thuốc điều trị đang dưới ngưỡng an toàn trong Kho dược.', '/admin/inventory.php', 0, 'sent')
    ");
}
if ((int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE type = 'promo'")->fetchColumn() === 0) {
    $pdo->exec("
        INSERT INTO notifications (customer_id, appointment_id, audience, channel, type, title, recipient, message, target_url, is_read, status)
        SELECT id, NULL, 'customer', 'in_app', 'promo', 'Ưu đãi Thành viên Spa -20%', phone, 'Nhập mã SPAVIP20 khi đặt lịch tắm spa & cắt tỉa để được giảm 20% (tối đa 120.000đ).', '/dat-lich.php', 0, 'sent'
        FROM customers WHERE id IN (1, 2)
    ");
}

if ((int)$pdo->query('SELECT COUNT(*) FROM shop_orders')->fetchColumn() === 0) {
    $pdo->exec("
        INSERT INTO shop_orders (order_code, customer_id, discount_id, customer_name, customer_phone, customer_address, subtotal_amount, discount_code, discount_amount, total_amount, payment_method, payment_status, order_status, notes)
        SELECT 'ORDER-DEMO01', c.id, d.id, c.full_name, c.phone, c.address, 333000, 'WELCOME50K', 50000, 283000, 'bank_transfer', 'paid', 'completed', 'Đơn hàng mẫu cho bé Bơ'
        FROM customers c LEFT JOIN discount_codes d ON d.code = 'WELCOME50K'
        WHERE c.id = 1 LIMIT 1
    ");
}

$demoOrdId = (int)$pdo->query("SELECT id FROM shop_orders WHERE order_code = 'ORDER-DEMO01' LIMIT 1")->fetchColumn();
if ($demoOrdId > 0 && (int)$pdo->query("SELECT COUNT(*) FROM shop_order_items WHERE order_id = {$demoOrdId}")->fetchColumn() === 0) {
    $pdo->exec("
        INSERT INTO shop_order_items (order_id, product_id, product_name, quantity, unit_price, line_total)
        SELECT {$demoOrdId}, p.id, p.name, 1, p.price, p.price
        FROM products p WHERE p.sku IN ('FOOD-RC-01', 'FOOD-PATE-01')
    ");
}

echo "Migration v3 (15 tables, 3NF normalized) completed successfully!\n";
