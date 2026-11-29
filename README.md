# PawNest & CozyPaws – Trung tâm Thú Y & Spa Thú Cưng Cao Cấp

> **Đồ án Môn học:** Lập trình Web  
> **Tài liệu tham chiếu:** `PawNest_Dac_ta_website.pdf` (Phiên bản 1.2)  
> **Sinh viên thực hiện:** Nguyễn Thiện Khang  
> **Chuyên môn y khoa:** Bác sĩ Thú y Nguyễn Thiện Khang (ĐH Nông Lâm TP.HCM)  
> **Repository GitHub:** [https://github.com/NguyenThienKhangWork/WedTrungTamThuY](https://github.com/NguyenThienKhangWork/WedTrungTamThuY)

---

## 📖 Giới thiệu Dự án

**PawNest & CozyPaws** là hệ thống web quản lý phòng khám thú y, spa chăm sóc thú cưng và cửa hàng bán lẻ trực tuyến, xây dựng theo kiến trúc **MVC + Repository Pattern** với **PHP 8.2, MySQL 8.0, HTML5, CSS3 (Tailwind CDN + Claymorphism thuần) và Vanilla JavaScript (ES6+)** — hoàn toàn không sử dụng front-end framework (React/Vue/Angular).

Hệ thống đáp ứng đầy đủ **13 tiêu chí đánh giá** của đồ án, hỗ trợ đầy đủ luồng nghiệp vụ thực tế từ **đặt lịch đa dịch vụ**, **hồ sơ khách hàng & bé cưng**, **mã giảm giá (voucher)**, **cửa hàng & kiểm soát tồn kho**, **thanh toán VietQR**, **trợ lý bác sĩ thú y AI (PawBot / OpenRouter)** đến **bộ 16 sơ đồ UML & ERD chuẩn 3NF**.

---

## ✨ Tính năng Chính

### 1. Khách hàng & Đặt lịch Đa dịch vụ
- **Đặt lịch nhiều dịch vụ trong 1 cuộc hẹn** (`dat-lich.php`, `dich-vu.php`, `index.php`): Khách hàng chọn 1 hoặc nhiều dịch vụ cùng lúc; hệ thống tự động cộng dồn tổng thời lượng (`duration_min`), tính tạm tính, kiểm tra khung giờ nhân sự còn trống (`api/slots.php`) và lưu từng mục vào `appointment_services` qua Database Transaction.
- **Hiển thị ảnh thực tế dịch vụ:** Từng gói và dịch vụ sử dụng ảnh thực tế sắc nét kèm fallback local an toàn (`/assets/img/services/default-pet.jpg`).
- **Hồ sơ Khách hàng đầy đủ chức năng (`ho-so.php`):** Cổng thành viên 5 tab trực quan:
  1. **Tổng quan & Kho Voucher:** Theo dõi lịch hẹn gần đây, chi tiêu tích lũy và các mã khuyến mãi đang hiệu lực.
  2. **Quản lý Bé cưng (Pets CRUD):** Thêm, chỉnh sửa, theo dõi cân nặng, giống loài, ghi chú y khoa (chặn xóa bé đã có lịch sử bệnh án để bảo toàn dữ liệu).
  3. **Lịch hẹn Khám & Spa:** Xem chi tiết nhiều dịch vụ đã đặt, **Đặt lại nhanh**, **Hủy lịch** (khi đang `pending`), **Quét mã VietQR**, và **Gửi đánh giá 1–5 sao** trực tiếp cho lịch đã hoàn thành (`done`).
  4. **Đơn hàng Cửa hàng:** Xem chi tiết sản phẩm trong từng đơn (`shop_order_items`), trạng thái đơn và mã giảm giá đã áp dụng.
  5. **Thông tin & Mật khẩu:** Cập nhật họ tên, email, địa chỉ nhận hàng mặc định và đổi mật khẩu bảo mật.

### 2. Cửa hàng Online, Mã giảm giá & Thanh toán VietQR
- **Cửa hàng Thức ăn, Thuốc & Vật tư (`cua-hang.php`):** Lọc danh mục (`medicine`, `food`, `supply`, `accessory`), tìm kiếm theo tên/SKU, đặt hàng trực tuyến qua `api/shop_order.php` tự động trừ kho và ghi nhận lịch sử xuất kho (`inventory_logs`).
- **Hệ thống Mã giảm giá / Voucher (`api/discount_validate.php`):** Kiểm tra real-time theo phạm vi áp dụng (`all`, `service`, `product`), đơn tối thiểu, thời hạn hiệu lực và giới hạn lượt dùng (khóa dòng `FOR UPDATE` chống vượt lượt).
  - Mã mẫu có sẵn: `PAWNEST10` (10%, tối đa 100.000₫), `WELCOME50K` (giảm 50.000₫ đơn từ 200.000₫), `SPAVIP20` (20% riêng dịch vụ từ 300.000₫), `SHOP15` (15% riêng sản phẩm từ 100.000₫).
- **Thanh toán VietQR Napas 24/7:** Tự động sinh mã QR Vietcombank (`970436` – STK `1051374267` – `NGUYEN THIEN KHANG`) điền sẵn đúng số tiền sau khi trừ khuyến mãi và nội dung tham chiếu đơn hàng / lịch hẹn.

### 3. Cổng Quản trị (`/admin`)
Phân quyền theo vai trò RBAC (`admin`, `receptionist`, `staff`):
- **Dashboard (`admin/dashboard.php`):** Tổng hợp chỉ số lịch hẹn, khách hàng, mã ưu đãi, top dịch vụ được đặt nhiều nhất và **cảnh báo đỏ thuốc/vắc xin tồn kho thấp**.
- **Lịch hẹn (`admin/appointments.php`):** Xem danh sách dịch vụ dạng badge, mã giảm giá đã dùng, lọc trạng thái (`pending`, `confirmed`, `done`, `cancelled`), duyệt/hoàn thành và xác nhận thanh toán QR (`✓ TT`).
- **Dịch vụ & Tải ảnh (`admin/services.php`):** Thêm/sửa/ẩn/xóa dịch vụ, hỗ trợ **tải file ảnh thực tế trực tiếp** lên `/assets/img/uploads/services/` hoặc dán URL ảnh.
- **Kho Dược & Sản phẩm (`admin/inventory.php`):** Nhập kho, xuất kho điều trị, kiểm kê điều chỉnh tồn, quản lý ngưỡng `min_stock`, cờ `is_critical` và xem toàn bộ nhật ký kho (`inventory_logs` gắn `user_id`).
- **Mã giảm giá (`admin/discounts.php`):** Tạo, sửa, bật/tắt, theo dõi số lượt đã sử dụng của từng mã khuyến mãi.
- **Quản lý Người dùng (`admin/users.php`):** 2 tab quản lý toàn diện **Khách hàng (`customers`)** (xem nhanh danh sách bé cưng & lịch hẹn, khóa/mở, CRUD) và **Tài khoản nội bộ (`users`)** (tạo/sửa/phân quyền `admin`, `receptionist`, `staff`, liên kết hồ sơ `staff`).
- **Thư viện ảnh & Đánh giá (`admin/gallery.php`, `admin/reviews.php`):** Kiểm duyệt ảnh bé cưng (tuân thủ đồng ý chủ nuôi) và duyệt/ẩn đánh giá khách hàng (giữ nguyên nội dung gốc).

### 4. Trợ lý AI Bác sĩ Thú y PawBot (`api/ai_chat.php`)
- Widget chat nổi 24/7 trên các trang công khai, kết nối **OpenRouter API** với mô hình chính `deepseek/deepseek-chat` và mô hình dự phòng `meta-llama/llama-3.3-70b-instruct`.
- Tư vấn sơ bộ triệu chứng chó mèo, lịch tiêm phòng, bảng giá dịch vụ, cửa hàng và nhắc hotline cấp cứu `0900 123 456`.

---

## 🌟 Đối chiếu 13 Tiêu chí Đánh giá Học phần

| **5** | **Sở thích** | 6 thẻ sở thích minh họa chuyên môn (Corgi & Poodle, Mèo lông ngắn, Grooming nghệ thuật, Dinh dưỡng hữu cơ, Y khoa, Cứu hộ). | `index.php` |
| **6** | **Ngôn ngữ & Kỹ năng** | Thanh tiến trình kỹ năng chuyên môn (90%–98%) và ngôn ngữ giao tiếp (Tiếng Việt 100%, Tiếng Anh 85%). | `index.php` |
| **7** | **Chứng chỉ – Giải thưởng** | Giấy phép hành nghề thú y `458/GPHN-TYTPHCM`, bằng BSTY ĐH Nông Lâm, chứng nhận Master Grooming ISCC, giải thưởng phòng khám 2025. | `index.php` |
| **8** | **Dự án** | 4 dự án cộng đồng & hệ thống kèm mốc thời gian và trạng thái (*Đã hoàn thành* / *Đang thực hiện*). | `index.php` |
| **9** | **Liên hệ & Mạng xã hội** | Link mạng xã hội mở tab mới (`target="_blank"`), form liên hệ, hotline, email và nhúng bản đồ Google Maps. | `index.php`, `lien-he.php` |
| **10** | **Thông tin thật, không giữ chỗ** | Dữ liệu thật xuyên suốt, không dùng văn bản giả `Lorem Ipsum`. | Toàn bộ dự án |
| **11** | **Clean Code & Comment** | Kiến trúc tách lớp `config` / `controllers` / `repository` / `models` / `api`, docblock tiếng Việt rõ ràng. | Toàn bộ tệp PHP & JS |
| **12** | **CSS3 nâng cao & Hiệu ứng** | `perspective: 1200px`, `preserve-3d`, hiệu ứng Parallax Tilt & Specular Glare, Claymorphism, keyframes (`wordPop`, `float3D`, `pawDrift`, `fadeUp`). | `assets/css/style.css`, `assets/css/clay.css`, `assets/js/main.js` |
| **13** | **Hình ảnh thực tế** | Ảnh bác sĩ, dịch vụ spa/khám, sản phẩm cửa hàng, phòng khám và thư viện trước/sau của thú cưng. | `index.php`, `dich-vu.php`, `thu-vien.php` |

### 2. 📱 Thanh Toán Trực Tuyến Mã QR VietQR Chuẩn Ngân Hàng
- Khách đặt lịch hoặc mua hàng có thể chọn:
  - 🏪 **Thanh toán tại quán / khi nhận hàng**.
  - 📱 **Quét mã VietQR**: Hệ thống tự động tạo mã QR Vietcombank chuẩn Napas 24/7 với:
    - **Ngân hàng:** Vietcombank (VCB)
    - **Số tài khoản:** `1051374267`
## 🗄️ Kiến trúc Cơ sở Dữ liệu (MySQL 8.0 – 15 Bảng Chuẩn 3NF)

Cơ sở dữ liệu `pawnest_db` (Engine `InnoDB`, Charset `utf8mb4_unicode_ci`) được chuẩn hóa 3NF gồm **15 bảng**:

---

## 🐳 Hướng Dẫn Cài Đặt & Chạy Bằng Docker
## 📐 Bộ Sơ đồ UML Thiết kế Hệ thống

Dự án được cấu hình bằng Docker Compose chạy độc lập, không cần cài đặt PHP hay MySQL trên máy host:
Toàn bộ **16 sơ đồ PlantUML** (`.puml` + ảnh `.png` + file tổng hợp [`pawnest_all.puml`](PawNest_UML_PlantUML/pawnest_all.puml)) nằm trong thư mục [`PawNest_UML_PlantUML/`](PawNest_UML_PlantUML/):

### 1. Khởi chạy toàn bộ hệ thống:
| STT | File UML | Mô tả |
| :---: | --- | --- |
| 01 | [01_usecase.png](PawNest_UML_PlantUML/01_usecase.png) | Sơ đồ Use Case tổng quát (Khách hàng, Cửa hàng, Hồ sơ, PawBot AI, Quản trị) |
| 03 | [03_class_php.png](PawNest_UML_PlantUML/03_class_php.png) | Sơ đồ lớp kiến trúc MVC & Repository PHP 8.2 |
| 04 | [04_er_mysql.png](PawNest_UML_PlantUML/04_er_mysql.png) | Sơ đồ ER Cơ sở dữ liệu MySQL 8 (15 bảng chuẩn 3NF) |
| 06 | [06_seq_xac_nhan_lich.png](PawNest_UML_PlantUML/06_seq_xac_nhan_lich.png) | Tuần tự Lễ tân / Admin xử lý lịch hẹn & xác nhận thanh toán |
| 07 | [07_seq_dang_nhap_admin.png](PawNest_UML_PlantUML/07_seq_dang_nhap_admin.png) | Tuần tự đăng nhập Quản trị & Quản lý Người dùng (`admin/users.php`) |
| 09 | [09_activity_dat_lich.png](PawNest_UML_PlantUML/09_activity_dat_lich.png) | Sơ đồ hoạt động quy trình Đặt lịch – Giảm giá – Chăm sóc |
| 10 | [10_state_lich_hen.png](PawNest_UML_PlantUML/10_state_lich_hen.png) | Sơ đồ trạng thái Lịch hẹn & Thanh toán |
| 11 | [11_state_danh_gia.png](PawNest_UML_PlantUML/11_state_danh_gia.png) | Sơ đồ trạng thái Kiểm duyệt Đánh giá & Khóa/Mở tài khoản |
| 12 | [12_component.png](PawNest_UML_PlantUML/12_component.png) | Sơ đồ thành phần hệ thống Web & dịch vụ tích hợp |
| 13 | [13_deployment.png](PawNest_UML_PlantUML/13_deployment.png) | Sơ đồ triển khai Docker Compose (`web`, `db`, `phpmyadmin`) |
| 14 | [14_package.png](PawNest_UML_PlantUML/14_package.png) | Sơ đồ gói cấu trúc thư mục mã nguồn |
| 15 | [15_sitemap_mindmap.png](PawNest_UML_PlantUML/15_sitemap_mindmap.png) | Sơ đồ cấu trúc trang web (Sitemap) |
| 16 | [16_seq_cua_hang_va_ai.png](PawNest_UML_PlantUML/16_seq_cua_hang_va_ai.png) | Tuần tự mua hàng Cửa hàng Online (VietQR) & Trợ lý AI PawBot |

---

## 🐳 Hướng dẫn Cài đặt & Chạy bằng Docker (Khuyên dùng)

Dự án chạy độc lập qua Docker Compose (`php:8.2-apache`, `mysql:8.0`, `phpmyadmin`):

### 1. (Tùy chọn) Cấu hình API Key cho Trợ lý AI PawBot
Tạo `config/config.local.php` (đã nằm trong `.gitignore`, không bị commit lên Git):
```php
<?php
define('OPENROUTER_API_KEY', 'sk-or-v1-...');
```

### 2. Khởi chạy hệ thống
```bash
docker compose up -d
docker compose up -d --build
```

### 2. Các cổng dịch vụ:
| Dịch vụ | Địa chỉ truy cập | Mô tả |
|---|---|---|
| **Website chính** | [http://localhost:8080/](http://localhost:8080/) | Landing page, Đặt lịch, Cửa hàng, Dịch vụ |
| **Cửa hàng Online** | [http://localhost:8080/cua-hang.php](http://localhost:8080/cua-hang.php) | Mua thức ăn, thuốc, vật tư y tế |
| **Trang Quản trị Admin** | [http://localhost:8080/admin/login.php](http://localhost:8080/admin/login.php) | Quản lý lịch hẹn, kho thuốc, doanh thu |
| **phpMyAdmin** | [http://localhost:8081/](http://localhost:8081/) | Giao diện quản trị CSDL MySQL trực quan |
Nếu bạn đang nâng cấp từ volume MySQL cũ trước phiên bản chuẩn hóa 3NF, chạy migration idempotent:
```bash
  - Tài khoản: `letan`
  - Mật khẩu: `admin123`
- **Khách hàng mẫu:** `0912345678` (Mật khẩu: bất kỳ)
- **Cơ sở dữ liệu MySQL:**
  - Host: `localhost:3306` (hoặc `db` trong container)
### 4. Tài khoản mẫu & Thông số Database
- **Admin:** Username `admin` / Mật khẩu `admin123`
- **Lễ tân:** Username `letan` / Mật khẩu `admin123`
- **Khách hàng mẫu:** SĐT `0912345678`, `0923456789`, `0934567890`
- **Thông tin MySQL trong Docker (`docker-compose.yml`):**
  - Database: `pawnest_db`
  - App User: `pawnest_user` / `pawnest_pass`
  - Root Password: `rootpassword`

### 4. Dừng container:
### 5. Dừng container
```bash
docker compose down
```

---

## 💻 Hướng Dẫn Chạy Không Cần Docker (XAMPP / Laragon)
## 💻 Hướng dẫn Chạy Không cần Docker (XAMPP / Laragon)
1. Sao chép toàn bộ thư mục `LapTrinhWed` vào thư mục web:
   - XAMPP: `C:\xampp\htdocs\LapTrinhWed\`
   - Laragon: `C:\laragon\www\LapTrinhWed\`
2. Mở phpMyAdmin tạo cơ sở dữ liệu `pawnest_db` (bảng mã `utf8mb4_unicode_ci`).
3. Import file [database/init.sql](file:///c:/Users/Khang/Desktop/LapTrinhWed/database/init.sql).
4. Cấu hình thông số DB trong [includes/config.php](file:///c:/Users/Khang/Desktop/LapTrinhWed/includes/config.php) nếu cần.
5. Truy cập trình duyệt: `http://localhost/LapTrinhWed/`.
2. Tạo database `pawnest_db` (Collation `utf8mb4_unicode_ci`) rồi import [database/init.sql](database/init.sql) (hoặc chạy lần lượt [database/schema.sql](database/schema.sql) và [database/seed.sql](database/seed.sql)).
3. Điều chỉnh thông số kết nối qua biến môi trường (tham khảo `.env.example`) hoặc tạo `config/config.local.php` nếu khác mặc định `127.0.0.1:3306`, user `root`, mật khẩu rỗng.
```
LapTrinhWed/
├── config/                        # Cấu hình hệ thống và cơ sở dữ liệu
│   ├── config.php                 # Bộ nạp cấu hình trung tâm (Config Master)
│   ├── app.php                    # Thông số hệ thống, giờ làm việc, Trợ lý AI OpenRouter
│   ├── database.php               # Kết nối MySQL PDO Singleton chống SQL Injection
│   └── config.local.php           # API key bảo mật cục bộ (được .gitignore bảo vệ)
│   ├── AppointmentController.php  # Điều phối đặt lịch, kiểm tra trùng slot, VietQR
│   ├── AuthController.php         # Xác thực thành viên & phân quyền quản trị
│   ├── ShopController.php         # Quản lý bán hàng online, đơn hàng & cảnh báo tồn kho
│   ├── AIController.php           # Tương tác Trợ lý AI PawBot với OpenRouter API
│   └── reviews.php                    # Kiểm duyệt đánh giá khách hàng
├── api/                               # REST API JSON Endpoints
│   ├── ai_chat.php                    # Trợ lý bác sĩ AI PawBot
│   ├── appointments.php               # Đặt lịch hẹn & trả dữ liệu VietQR
│   ├── customer_auth.php              # Đăng ký, đăng nhập & kiểm tra phiên khách
│   ├── discount_validate.php          # Kiểm tra & tính toán mức giảm voucher
│   ├── reviews.php                    # Lấy đánh giá đã duyệt
│   ├── services.php                   # Lấy danh sách dịch vụ đang hoạt động
│   ├── shop_order.php                 # Đặt hàng cửa hàng, trừ kho & sinh VietQR
│   └── slots.php                      # Tra cứu khung giờ trống trong ngày
├── controllers/                       # Điều phối nghiệp vụ (Business Logic)
│   ├── AIController.php
│   ├── AppointmentController.php
│   ├── AuthController.php
│   ├── ReviewController.php
│   ├── ServiceController.php
│   └── ShopController.php
├── repository/                        # Tầng truy vấn dữ liệu PDO (DAL)
│   ├── AppointmentRepository.php
│   ├── CustomerRepository.php
│   ├── DiscountRepository.php
│   ├── ProductRepository.php
│   ├── ReviewRepository.php
│   ├── ServiceRepository.php
│   └── SlotRepository.php
├── models/                            # Tầng thực thể (Domain Models)
│   ├── Appointment.php
│   ├── Product.php
│   ├── Review.php
│   ├── Service.php
│   └── User.php
├── config/                            # Cấu hình ứng dụng & kết nối PDO Singleton
│   ├── app.php
│   ├── config.php
│   └── database.php
├── includes/                          # Giao diện dùng chung, bảo mật CSRF/Auth & Bridge
│   ├── auth.php
│   ├── footer.php
│   ├── functions.php
│   ├── header.php
│   ├── validator.php
│   ├── config.php / db.php
│   └── *Repository.php                # Bridge chuyển tiếp tới repository/
├── database/                          # Cơ sở dữ liệu MySQL chuẩn 3NF
│   ├── schema.sql                     # Định nghĩa DDL 15 bảng chuẩn 3NF
│   ├── seed.sql                       # Dữ liệu mẫu UTF-8 đầy đủ 15 bảng
│   ├── init.sql                       # Script khởi tạo tự động cho Docker
│   ├── migrate_v2.php                 # Migration v2 (đa dịch vụ, ảnh, user, voucher)
│   └── migrate_v3.php                 # Migration v3 (chuẩn hóa 3NF, shop_order_items)
├── assets/                            # Tài nguyên tĩnh (CSS, JS, ảnh dịch vụ & upload)
│   ├── css/                           # style.css, clay.css
│   ├── js/                            # main.js, booking.js
│   └── img/                           # Ảnh dịch vụ mặc định & thư mục uploads/services/
├── PawNest_UML_PlantUML/              # 16 sơ đồ UML & ERD (.puml, .png, pawnest_all.puml)
├── templates/                         # Bản mẫu HTML tĩnh (landing-page.html)
├── index.php                          # Trang chủ Landing Page
├── dich-vu.php                        # Danh sách dịch vụ ảnh thật (chọn nhiều dịch vụ)
├── bang-gia.php                       # Bảng giá gói chăm sóc
├── dat-lich.php                       # Trang đặt lịch đa dịch vụ & áp mã giảm giá
├── cua-hang.php                       # Cửa hàng thuốc, thức ăn & phụ kiện
├── thu-vien.php                       # Thư viện ảnh bé cưng trước & sau
├── danh-gia.php                       # Đánh giá từ chủ nuôi
├── lien-he.php                        # Liên hệ & bản đồ phòng khám
├── ho-so.php                          # Hồ sơ khách hàng, bé cưng, lịch hẹn & đơn hàng
├── Dockerfile
├── docker-compose.yml
├── .dockerignore
├── .env.example
├── .gitignore
├── PawNest_Dac_ta_website.pdf
└── README.md
```

---

## 🔒 Cam Kết Tuân Thủ Yêu Cầu Học Phần
- **Không sử dụng framework front-end (No React / Vue / Angular)**: 100% mã nguồn giao diện là HTML5, CSS3 và Vanilla JavaScript thuần theo đúng yêu cầu đồ án.
- **Tuân thủ Nghị định 13/2023/NĐ-CP**: Có chính sách bảo vệ dữ liệu cá nhân khách hàng, hộp checkbox đồng ý khi gửi thông tin đặt lịch.
- **An toàn bảo mật**: Mật khẩu băm bằng hàm chuẩn `password_hash()`, truy vấn dữ liệu 100% bằng PDO Prepared Statements chống SQL Injection, dữ liệu hiển thị escape qua `htmlspecialchars()` chống tấn công XSS.
## 🔒 Bảo mật & Tuân thủ

- **Không front-end framework:** 100% HTML5, CSS3, Tailwind CSS (CDN) và Vanilla JavaScript thuần.
- **Chống SQL Injection & XSS:** Toàn bộ truy vấn dùng PDO Prepared Statements (`ATTR_EMULATE_PREPARES => false`); dữ liệu xuất HTML đều được escape (`htmlspecialchars` / `e()`).
- **Xác thực & CSRF:** Mật khẩu băm bằng `password_hash(..., PASSWORD_BCRYPT)`, xác thực token CSRF trên form khách hàng (`verify_csrf()`), bảo vệ session cookie (`httponly`, `samesite=Lax`), khóa tài khoản qua `is_active` và tách bí mật API key vào `config/config.local.php` (đã `.gitignore`).
- **Nghị định 13/2023/NĐ-CP:** Lưu mốc đồng ý xử lý dữ liệu cá nhân (`customers.consent_at`) và kiểm duyệt hiển thị ảnh bé cưng có sự đồng ý chủ nuôi (`gallery.has_consent`).
