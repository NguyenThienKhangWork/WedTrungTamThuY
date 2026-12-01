-- ==========================================================
-- PawNest & CozyPaws - Docker Entrypoint Initialization Script
-- Khởi tạo 15 bảng chuẩn 3NF và dữ liệu mẫu UTF-8mb4
-- ==========================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;
SET character_set_client = utf8mb4;
SET character_set_connection = utf8mb4;
SET character_set_results = utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS pawnest_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE pawnest_db;

-- 1. Khách hàng (customers)
CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    phone VARCHAR(15) NOT NULL,
    email VARCHAR(100) NULL,
    password_hash VARCHAR(255) NULL,
    address VARCHAR(255) NULL,
    consent_at DATETIME NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_customers_phone (phone),
    UNIQUE KEY uq_customers_email (email),
    INDEX idx_customers_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Thú cưng (pets)
CREATE TABLE IF NOT EXISTS pets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    name VARCHAR(60) NOT NULL,
    species VARCHAR(30) NOT NULL,
    breed VARCHAR(60) NULL,
    birth_date DATE NULL,
    weight_kg DECIMAL(5,2) NULL,
    note TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pets_customer (customer_id),
    CONSTRAINT fk_pets_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Nhân sự chuyên môn (staff)
CREATE TABLE IF NOT EXISTS staff (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('doctor', 'groomer', 'receptionist') NOT NULL,
    specialty VARCHAR(100) NULL,
    photo VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    INDEX idx_staff_active_role (is_active, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tài khoản quản trị nội bộ (users)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    staff_id INT NULL,
    username VARCHAR(50) NOT NULL,
    full_name VARCHAR(100) NULL,
    email VARCHAR(100) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'receptionist', 'staff') NOT NULL DEFAULT 'receptionist',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username),
    INDEX idx_users_staff (staff_id),
    INDEX idx_users_role_active (role, is_active),
    CONSTRAINT fk_users_staff
        FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Dịch vụ & Gói chăm sóc (services)
CREATE TABLE IF NOT EXISTS services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    image VARCHAR(500) NULL,
    duration_min INT NOT NULL DEFAULT 60,
    price DECIMAL(12,0) NOT NULL,
    is_package TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_services_active (is_active, is_package)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Mã giảm giá / Voucher (discount_codes)
CREATE TABLE IF NOT EXISTS discount_codes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL,
    description VARCHAR(255) NULL,
    discount_type ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
    discount_value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    max_discount DECIMAL(12,0) NULL,
    min_order_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
    applies_to ENUM('all', 'service', 'product') NOT NULL DEFAULT 'all',
    usage_limit INT NULL,
    used_count INT NOT NULL DEFAULT 0,
    starts_at DATETIME NULL,
    expires_at DATETIME NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_discount_code (code),
    INDEX idx_discount_active_scope (is_active, applies_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Lịch hẹn Khám & Spa (appointments - Chuẩn hóa 3NF)
CREATE TABLE IF NOT EXISTS appointments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    pet_id INT NOT NULL,
    staff_id INT NOT NULL,
    discount_id INT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    status ENUM('pending', 'confirmed', 'done', 'cancelled', 'no_show') NOT NULL DEFAULT 'pending',
    payment_method ENUM('at_store', 'bank_transfer') NOT NULL DEFAULT 'at_store',
    payment_status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
    payment_ref VARCHAR(50) NULL,
    subtotal_price DECIMAL(12,0) NOT NULL DEFAULT 0,
    discount_code VARCHAR(40) NULL,
    discount_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
    total_price DECIMAL(12,0) NOT NULL DEFAULT 0,
    note TEXT NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'web',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_app_customer (customer_id),
    INDEX idx_app_pet (pet_id),
    INDEX idx_app_staff_slot (staff_id, start_at, status),
    INDEX idx_app_discount (discount_id),
    INDEX idx_app_status (status),
    CONSTRAINT fk_app_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_app_pet
        FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
    CONSTRAINT fk_app_staff
        FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE RESTRICT,
    CONSTRAINT fk_app_discount
        FOREIGN KEY (discount_id) REFERENCES discount_codes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Chi tiết nhiều dịch vụ trong 1 lịch hẹn (appointment_services - M:N)
CREATE TABLE IF NOT EXISTS appointment_services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NOT NULL,
    service_id INT NOT NULL,
    service_name VARCHAR(150) NOT NULL,
    price DECIMAL(12,0) NOT NULL DEFAULT 0,
    duration_min INT NOT NULL DEFAULT 60,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_app_service (appointment_id, service_id),
    INDEX idx_aps_service (service_id),
    CONSTRAINT fk_aps_appointment
        FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_aps_service
        FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Đánh giá dịch vụ (reviews - 1:0..1 với appointments)
CREATE TABLE IF NOT EXISTS reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NOT NULL,
    rating TINYINT NOT NULL,
    content TEXT NULL,
    status ENUM('pending', 'approved', 'hidden') NOT NULL DEFAULT 'approved',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reviews_appointment (appointment_id),
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_reviews_appointment
        FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Thư viện ảnh bé cưng (gallery)
CREATE TABLE IF NOT EXISTS gallery (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pet_id INT NOT NULL,
    image_before VARCHAR(255) NULL,
    image_after VARCHAR(255) NULL,
    caption VARCHAR(255) NULL,
    has_consent TINYINT(1) NOT NULL DEFAULT 1,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_gallery_pet (pet_id),
    CONSTRAINT fk_gallery_pet
        FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Lịch sử thông báo đa kênh & In-App (notifications)
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NULL,
    appointment_id INT NULL,
    shop_order_id INT NULL,
    audience ENUM('customer', 'admin', 'all') NOT NULL DEFAULT 'customer',
    channel ENUM('in_app', 'email', 'sms', 'zalo') NOT NULL DEFAULT 'zalo',
    type ENUM('confirm', 'reminder_24h', 'reminder_2h', 'cancelled', 'completed', 'order', 'payment', 'promo', 'stock_alert', 'review', 'system') NOT NULL DEFAULT 'confirm',
    title VARCHAR(180) NULL,
    recipient VARCHAR(100) NULL,
    message TEXT NULL,
    target_url VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at DATETIME NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('pending', 'sent', 'failed') NOT NULL DEFAULT 'sent',
    INDEX idx_notif_customer (customer_id),
    INDEX idx_notif_appointment (appointment_id),
    INDEX idx_notif_order (shop_order_id),
    INDEX idx_notif_audience_read (audience, is_read),
    CONSTRAINT fk_notif_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_notif_appointment
        FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_notif_order
        FOREIGN KEY (shop_order_id) REFERENCES shop_orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Hàng hóa & Dược thú y (products)
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(50) NOT NULL,
    name VARCHAR(255) NOT NULL,
    category ENUM('medicine', 'food', 'supply', 'accessory') NOT NULL DEFAULT 'food',
    price DECIMAL(12,0) NOT NULL DEFAULT 0,
    cost_price DECIMAL(12,0) NOT NULL DEFAULT 0,
    stock_quantity INT NOT NULL DEFAULT 0,
    min_stock INT NOT NULL DEFAULT 5,
    unit VARCHAR(50) NOT NULL DEFAULT 'Hộp',
    image VARCHAR(500) NULL,
    description TEXT NULL,
    is_critical TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_products_sku (sku),
    INDEX idx_products_category (category),
    INDEX idx_products_stock (stock_quantity),
    INDEX idx_products_critical (is_critical)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Nhật ký nhập xuất kho (inventory_logs)
CREATE TABLE IF NOT EXISTS inventory_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    user_id INT NULL,
    change_type ENUM('import', 'export', 'sale', 'adjustment') NOT NULL,
    quantity INT NOT NULL,
    stock_before INT NOT NULL,
    stock_after INT NOT NULL,
    note VARCHAR(255) NULL,
    created_by VARCHAR(100) NOT NULL DEFAULT 'Hệ thống',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inv_product (product_id),
    INDEX idx_inv_user (user_id),
    INDEX idx_inv_created (created_at),
    CONSTRAINT fk_inv_product
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    CONSTRAINT fk_inv_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Đơn hàng Cửa hàng Online (shop_orders - Chuẩn hóa 3NF)
CREATE TABLE IF NOT EXISTS shop_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_code VARCHAR(40) NOT NULL,
    customer_id INT NULL,
    discount_id INT NULL,
    customer_name VARCHAR(100) NOT NULL,
    customer_phone VARCHAR(20) NOT NULL,
    customer_address VARCHAR(255) NULL,
    subtotal_amount DECIMAL(12,0) NOT NULL,
    discount_code VARCHAR(40) NULL,
    discount_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
    total_amount DECIMAL(12,0) NOT NULL,
    payment_method ENUM('at_store', 'bank_transfer') NOT NULL DEFAULT 'at_store',
    payment_status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
    payment_ref VARCHAR(50) NULL,
    order_status ENUM('pending', 'confirmed', 'shipping', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_orders_code (order_code),
    INDEX idx_orders_customer (customer_id),
    INDEX idx_orders_phone (customer_phone),
    INDEX idx_orders_discount (discount_id),
    CONSTRAINT fk_orders_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_discount
        FOREIGN KEY (discount_id) REFERENCES discount_codes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Chi tiết Sản phẩm trong Đơn hàng (shop_order_items - M:N)
CREATE TABLE IF NOT EXISTS shop_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(255) NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(12,0) NOT NULL,
    line_total DECIMAL(12,0) NOT NULL,
    INDEX idx_soi_order (order_id),
    INDEX idx_soi_product (product_id),
    CONSTRAINT fk_soi_order
        FOREIGN KEY (order_id) REFERENCES shop_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_soi_product
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ==================== SEED DATA ====================
INSERT INTO staff (id, full_name, role, specialty, photo, is_active) VALUES
(1, 'Nguyễn Thiện Khang', 'doctor', 'Bác sĩ Thú y Trưởng - Chẩn đoán & Phẫu thuật', 'assets/img/staff_khang.jpg', 1),
(2, 'Trần Thị Mai', 'doctor', 'Bác sĩ Thú y - Tiêm phòng & Dinh dưỡng', 'assets/img/staff_mai.jpg', 1),
(3, 'Lê Hoàng Nam', 'groomer', 'Master Groomer - Chuyên tạo kiểu & Massage', 'assets/img/staff_nam.jpg', 1),
(4, 'Phạm Ngọc Trâm', 'receptionist', 'Lễ tân & Điều phối lịch hẹn', 'assets/img/staff_tram.jpg', 1)
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), specialty = VALUES(specialty);

-- Mật khẩu mặc định: admin123
INSERT INTO users (id, staff_id, username, full_name, email, password_hash, role, is_active) VALUES
(1, 1, 'admin', 'BS. Nguyễn Thiện Khang', 'admin@pawnest.vn', '$2y$10$1/XeZkbPJ3GZmA/Tef/eluRQUYBECeXTuCgWXM5.kfN7HM7yGgu4q', 'admin', 1),
(2, 4, 'letan', 'Phạm Ngọc Trâm', 'letan@pawnest.vn', '$2y$10$1/XeZkbPJ3GZmA/Tef/eluRQUYBECeXTuCgWXM5.kfN7HM7yGgu4q', 'receptionist', 1)
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), email = VALUES(email);

INSERT INTO services (id, name, description, image, duration_min, price, is_package, is_active) VALUES
(1, 'Gói Cơ bản – Tắm thơm', 'Tắm & sấy khô dịu êm, cắt móng, vệ sinh tai, xịt thơm thảo mộc tự nhiên.', 'https://images.unsplash.com/photo-1516734212186-a967f81ad0d7?auto=format&fit=crop&w=800&q=80', 45, 150000, 1, 1),
(2, 'Gói Spa & cắt tỉa', 'Toàn bộ gói cơ bản, cắt tỉa tạo kiểu theo phong cách, massage thư giãn, khám sức khỏe tổng quát nhanh.', 'https://images.pexels.com/photos/19145899/pexels-photo-19145899.jpeg?auto=compress&cs=tinysrgb&w=800', 90, 320000, 1, 1),
(3, 'Gói Toàn diện', 'Khám tổng quát cùng bác sĩ thú y, 1 mũi tiêm phòng định kỳ, tẩy giun và trọn gói spa cắt tỉa.', 'https://images.pexels.com/photos/6816838/pexels-photo-6816838.jpeg?auto=compress&cs=tinysrgb&w=800', 120, 690000, 1, 1),
(4, 'Khám & điều trị thú y', 'Khám lâm sàng, siêu âm, xét nghiệm máu và phác đồ điều trị chuyên khoa.', 'https://images.pexels.com/photos/6235650/pexels-photo-6235650.jpeg?auto=compress&cs=tinysrgb&w=800', 45, 200000, 0, 1),
(5, 'Tiêm phòng vắc-xin & tẩy giun', 'Tiêm vắc-xin 5 bệnh/7 bệnh, tiêm phòng dại và tẩy giun định kỳ.', 'https://images.pexels.com/photos/7469213/pexels-photo-7469213.jpeg?auto=compress&cs=tinysrgb&w=800', 30, 250000, 0, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), image = VALUES(image);

INSERT INTO discount_codes (id, code, description, discount_type, discount_value, max_discount, min_order_amount, applies_to, usage_limit, used_count, is_active) VALUES
(1, 'PAWNEST10', 'Giảm 10% tối đa 100.000đ cho toàn bộ dịch vụ & cửa hàng', 'percent', 10.00, 100000, 0, 'all', NULL, 1, 1),
(2, 'WELCOME50K', 'Giảm ngay 50.000đ cho đơn hàng/lịch hẹn từ 200.000đ', 'fixed', 50000.00, NULL, 200000, 'all', NULL, 1, 1),
(3, 'SPAVIP20', 'Ưu đãi 20% tối đa 150.000đ riêng cho Đặt lịch dịch vụ từ 300.000đ', 'percent', 20.00, 150000, 300000, 'service', 100, 0, 1),
(4, 'SHOP15', 'Giảm 15% tối đa 80.000đ khi mua Thức ăn, Thuốc & Phụ kiện', 'percent', 15.00, 80000, 100000, 'product', 100, 0, 1)
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT INTO customers (id, full_name, phone, email, address, consent_at, is_active) VALUES
(1, 'Chị Thu Hà', '0912345678', 'thuha@gmail.com', '123 Phan Xích Long, Q. Phú Nhuận', NOW(), 1),
(2, 'Anh Minh Quân', '0923456789', 'minhquan@gmail.com', '45 Lê Văn Sỹ, Q. 3', NOW(), 1),
(3, 'Bạn Ngọc Anh', '0934567890', 'ngocanh@gmail.com', '78 Hoàng Văn Thụ, Q. Tân Bình', NOW(), 1)
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

INSERT INTO pets (id, customer_id, name, species, breed, birth_date, weight_kg, note) VALUES
(1, 1, 'Bơ', 'Chó', 'Corgi', '2024-05-10', 9.50, 'Sợ sấy lông mạnh, thích xoa đầu'),
(2, 2, 'Mướp', 'Mèo', 'Mèo ta', '2025-02-15', 3.80, 'Ngoan, sợ người lạ'),
(3, 3, 'Mochi', 'Chó', 'Poodle', '2023-11-20', 4.20, 'Cắt kiểu Teddy Bear tròn xoe')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO appointments (id, customer_id, pet_id, staff_id, discount_id, start_at, end_at, status, payment_method, payment_status, subtotal_price, discount_code, discount_amount, total_price, note, source) VALUES
(1, 1, 1, 3, NULL, '2026-11-16 09:30:00', '2026-11-16 11:00:00', 'done', 'at_store', 'paid', 320000, NULL, 0, 320000, 'Cắt tỉa mông trái tim cho Bơ', 'web'),
(2, 2, 2, 1, 1, '2026-11-16 14:00:00', '2026-11-16 16:00:00', 'done', 'bank_transfer', 'paid', 690000, 'PAWNEST10', 69000, 621000, 'Khám định kỳ và tiêm mũi 4 bệnh', 'web'),
(3, 3, 3, 3, NULL, '2026-12-20 10:00:00', '2026-12-20 10:45:00', 'pending', 'at_store', 'pending', 150000, NULL, 0, 150000, 'Tắm thơm chuẩn bị đi tiệc', 'web')
ON DUPLICATE KEY UPDATE status = VALUES(status);

INSERT INTO appointment_services (id, appointment_id, service_id, service_name, price, duration_min) VALUES
(1, 1, 2, 'Gói Spa & cắt tỉa', 320000, 90),
(2, 2, 3, 'Gói Toàn diện', 690000, 120),
(3, 3, 1, 'Gói Cơ bản – Tắm thơm', 150000, 45)
ON DUPLICATE KEY UPDATE service_name = VALUES(service_name);

INSERT INTO reviews (id, appointment_id, rating, content, status) VALUES
(1, 1, 5, 'Bơ vốn sợ nước nhưng lần này ra về vẫn vẫy đuôi. Bạn groomer rất kiên nhẫn và gửi ảnh cho mình liên tục.', 'approved'),
(2, 2, 5, 'Khám và tiêm phòng cho mèo xong còn tắm luôn trong buổi sáng, đỡ phải đi hai nơi. Bác sĩ giải thích rất rõ ràng.', 'approved')
ON DUPLICATE KEY UPDATE content = VALUES(content);

INSERT INTO gallery (id, pet_id, image_before, image_after, caption, has_consent, is_visible) VALUES
(1, 1, 'https://images.unsplash.com/photo-1548199973-03cce0bbc87b?auto=format&fit=crop&w=600&q=80', 'https://images.unsplash.com/photo-1612536057832-2ff7ead58194?auto=format&fit=crop&w=600&q=80', 'Bé Bơ tỉa mông trái tim & tắm thảo mộc', 1, 1),
(2, 2, 'https://images.unsplash.com/photo-1514888286974-6c03e2ca1dba?auto=format&fit=crop&w=600&q=80', 'https://images.unsplash.com/photo-1533738363-b7f9aef128ce?auto=format&fit=crop&w=600&q=80', 'Bé Mướp spa massage sục khí dịu êm', 1, 1),
(3, 3, 'https://images.unsplash.com/photo-1583511655857-d19b40a7a54e?auto=format&fit=crop&w=600&q=80', 'https://images.unsplash.com/photo-1583337130417-3346a1be7dee?auto=format&fit=crop&w=600&q=80', 'Bé Mochi tạo kiểu Teddy Bear tròn xoe', 1, 1)
ON DUPLICATE KEY UPDATE caption = VALUES(caption);

INSERT INTO notifications (id, customer_id, appointment_id, audience, channel, type, title, recipient, message, target_url, is_read, status) VALUES
(1, 1, 1, 'customer', 'zalo', 'confirm', 'Xác nhận lịch hẹn #1', '0912345678', 'PawNest xác nhận lịch hẹn #1 cho bé Bơ lúc 09:30 ngày 16/11/2026.', '/ho-so.php?tab=appointments', 0, 'sent'),
(2, 2, 2, 'customer', 'email', 'confirm', 'Xác nhận lịch hẹn #2', 'minhquan@gmail.com', 'PawNest xác nhận lịch hẹn #2 (Gói Toàn diện) cho bé Mướp.', '/ho-so.php?tab=appointments', 0, 'sent'),
(3, 1, NULL, 'customer', 'in_app', 'promo', 'Ưu đãi Thành viên Spa -20%', '0912345678', 'Nhập mã SPAVIP20 khi đặt lịch tắm spa & cắt tỉa để được giảm 20% (tối đa 120.000đ).', '/dat-lich.php', 0, 'sent'),
(4, NULL, NULL, 'admin', 'in_app', 'stock_alert', 'Cảnh báo tồn kho thuốc thiết yếu', 'Admin', 'Thuốc NexGard Spectra (còn 3) và Drontal Plus (còn 4) đang dưới ngưỡng tồn an toàn.', '/admin/inventory.php', 0, 'sent')
ON DUPLICATE KEY UPDATE title = VALUES(title), message = VALUES(message);

INSERT INTO products (id, sku, name, category, price, cost_price, stock_quantity, min_stock, unit, image, description, is_critical, status) VALUES
(1, 'MED-VAC-01', 'Vaccine Vanguard Plus 5/L (Phòng 5 bệnh chó)', 'medicine', 250000, 150000, 12, 10, 'Liều', 'https://images.unsplash.com/photo-1584515979956-d9f6e5d09982?auto=format&fit=crop&w=600&q=80', 'Vắc xin phòng 5 bệnh nguy hiểm: Parvovirus, Care, Viêm gan, Ho cũi chó, Phó cúm. Cần trữ lạnh 2-8°C.', 1, 'active'),
(2, 'MED-VAC-02', 'Vaccine Felocell 4 (Phòng 4 bệnh cho Mèo)', 'medicine', 280000, 170000, 15, 10, 'Liều', 'https://images.unsplash.com/photo-1631815589968-fdb09a223b1e?auto=format&fit=crop&w=600&q=80', 'Phòng bệnh Giảm bạch cầu (FPV), Viêm mũi khí quản, Calicivirus và Chlamydia ở mèo.', 1, 'active'),
(3, 'MED-PAR-01', 'Thuốc trị ve rận & ghẻ NexGard Spectra (15-30kg)', 'medicine', 320000, 230000, 3, 8, 'Hộp 3 viên', 'https://images.unsplash.com/photo-1584308666744-24d5c474f2ae?auto=format&fit=crop&w=600&q=80', 'Viên nhai thơm ngon phòng và trị ngoại ký sinh trùng, ve rận, giun tim, ghẻ tai demodex.', 1, 'active'),
(4, 'MED-DRON-01', 'Thuốc tẩy giun Drontal Plus Bayer (Chó lớn)', 'medicine', 45000, 28000, 4, 15, 'Viên', 'https://images.unsplash.com/photo-1471864190281-a93a3070b6de?auto=format&fit=crop&w=600&q=80', 'Tẩy sạch giun đũa, giun móc, giun tóc và sán dây. Liều dùng 1 viên / 10kg thể trọng.', 1, 'active'),
(5, 'MED-AMOX-01', 'Kháng sinh bột tiêm Amoxicillin Thú Y 100ml', 'medicine', 185000, 120000, 8, 5, 'Lọ', 'https://images.unsplash.com/photo-1587854692152-cbe660dbde88?auto=format&fit=crop&w=600&q=80', 'Kháng sinh phổ rộng điều trị nhiễm khuẩn hô hấp, tiêu hóa, vết thương sau phẫu thuật.', 1, 'active'),
(6, 'MED-PRO-01', 'Men vi sinh Pro-Enteric Triplex cho chó mèo', 'medicine', 210000, 140000, 18, 5, 'Tuýp 15ml', 'https://images.unsplash.com/photo-1550572017-ed261e5b1fd9?auto=format&fit=crop&w=600&q=80', 'Hỗ trợ rối loạn tiêu hóa, tiêu chảy cấp, phục hồi hệ vi sinh đường ruột sau kháng sinh.', 0, 'active'),
(7, 'FOOD-RC-01', 'Hạt Royal Canin Mini Indoor Adult 1.5kg', 'food', 295000, 220000, 25, 6, 'Gói', 'https://images.unsplash.com/photo-1589924691995-400dc9ecc119?auto=format&fit=crop&w=600&q=80', 'Thức ăn hạt cao cấp cho chó nhỏ nuôi trong nhà, giảm mùi hôi chất thải, đẹp lông.', 0, 'active'),
(8, 'FOOD-PATE-01', 'Pate tươi PawNest Tự Nhiên - Cá hồi & Rau củ 150g', 'food', 38000, 22000, 45, 12, 'Hộp', 'https://images.unsplash.com/photo-1548767797-d8c844163c4c?auto=format&fit=crop&w=600&q=80', 'Pate nấu chậm không chất bảo quản, bổ sung Omega-3, Taurine tự nhiên cho chó mèo.', 0, 'active'),
(9, 'FOOD-CAT-01', 'Hạt hữu cơ Catsrang All Life Stages 2kg', 'food', 210000, 155000, 14, 5, 'Gói', 'https://images.unsplash.com/photo-1535294435445-d7249524ef2e?auto=format&fit=crop&w=600&q=80', 'Hạt nhập khẩu Hàn Quốc ngăn ngừa búi lông, bảo vệ đường tiết niệu của mèo.', 0, 'active'),
(10, 'SUP-GAC-01', 'Gạc y tế tiệt trùng thú y 10x10cm (Bịch 50 miếng)', 'supply', 55000, 32000, 5, 15, 'Bịch', 'https://images.unsplash.com/photo-1583947215259-38e31be8751f?auto=format&fit=crop&w=600&q=80', 'Gạc thấm hút cao vô trùng dùng trong phẫu thuật, rửa vết thương và băng bó.', 1, 'active'),
(11, 'SUP-TA-01', 'Tã bỉm lót chuồng kháng khuẩn siêu thấm (Size M - 50 miếng)', 'supply', 165000, 110000, 22, 8, 'Bịch', 'https://images.unsplash.com/photo-1583337130417-3346a1be7dee?auto=format&fit=crop&w=600&q=80', 'Khóa mùi 24h, bề mặt khô thoáng cho thú cưng nằm viện hoặc sau phẫu thuật.', 0, 'active'),
(12, 'SUP-ELIZ-01', 'Loa chống liếm Elizabeth đệm vải êm ái (Size 2)', 'supply', 75000, 40000, 9, 6, 'Cái', 'https://images.unsplash.com/photo-1514888286974-6c03e2ca1dba?auto=format&fit=crop&w=600&q=80', 'Chống thú cưng gãi tai, liếm vết mổ hoặc vết nấm da, viền bọc vải mềm không đau cổ.', 0, 'active'),
(13, 'ACC-CAT-01', 'Nhà cây cho mèo Cozy Cat House 2 tầng', 'accessory', 1250000, 850000, 7, 3, 'Bộ', 'https://polo-pecan-73837341.figma.site/_assets/v11/3e5158dad63d392ade022e81890edc9f54d750bc.png', 'Nhà cào móng nhung cam CozyPaws thiết kế công thái học, trụ quấn dây thừng tự nhiên.', 0, 'active')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO inventory_logs (product_id, user_id, change_type, quantity, stock_before, stock_after, note, created_by)
SELECT id, 1, 'import', stock_quantity, 0, stock_quantity, 'Nhập kho ban đầu khai trương cơ sở', 'BS. Nguyễn Thiện Khang'
FROM products
WHERE NOT EXISTS (SELECT 1 FROM inventory_logs WHERE inventory_logs.product_id = products.id);

INSERT INTO shop_orders (id, order_code, customer_id, discount_id, customer_name, customer_phone, customer_address, subtotal_amount, discount_code, discount_amount, total_amount, payment_method, payment_status, order_status, notes) VALUES
(1, 'ORDER-DEMO01', 1, 2, 'Chị Thu Hà', '0912345678', '123 Phan Xích Long, Q. Phú Nhuận', 333000, 'WELCOME50K', 50000, 283000, 'bank_transfer', 'paid', 'completed', 'Giao buổi chiều cho bé Bơ'),
(2, 'ORDER-DEMO02', 2, NULL, 'Anh Minh Quân', '0923456789', 'Nhận tại quầy PawNest', 210000, NULL, 0, 210000, 'at_store', 'pending', 'confirmed', 'Giữ hàng cuối tuần ghé lấy')
ON DUPLICATE KEY UPDATE order_status = VALUES(order_status);

INSERT INTO shop_order_items (id, order_id, product_id, product_name, quantity, unit_price, line_total) VALUES
(1, 1, 7, 'Hạt Royal Canin Mini Indoor Adult 1.5kg', 1, 295000, 295000),
(2, 1, 8, 'Pate tươi PawNest Tự Nhiên - Cá hồi & Rau củ 150g', 1, 38000, 38000),
(3, 2, 9, 'Hạt hữu cơ Catsrang All Life Stages 2kg', 1, 210000, 210000)
ON DUPLICATE KEY UPDATE line_total = VALUES(line_total);
