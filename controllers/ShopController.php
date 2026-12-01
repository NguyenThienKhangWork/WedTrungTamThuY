<?php
/**
 * PawNest & CozyPaws - Controller: ShopController
 * Điều phối nghiệp vụ bán hàng, mã giảm giá, tạo đơn hàng, quản lý xuất nhập tồn kho và cảnh báo thuốc thiết yếu
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../repository/ProductRepository.php';
require_once __DIR__ . '/../repository/DiscountRepository.php';
require_once __DIR__ . '/../repository/NotificationRepository.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../includes/validator.php';

class ShopController {
    private ProductRepository $productRepo;

    public function __construct() {
        $this->productRepo = new ProductRepository();
    }

    /**
     * Xử lý đặt mua sản phẩm online qua API (/api/shop_order.php)
     */
    public function handleOrderApiRequest(): void {
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $raw = file_get_contents('php://input');
        $input = json_decode($raw ?: '', true) ?: $_POST;

        $productId       = (int)($input['product_id'] ?? 0);
        $quantity        = (int)($input['quantity'] ?? 1);
        $customerName    = trim((string)($input['customer_name'] ?? ''));
        $customerPhone   = trim((string)($input['customer_phone'] ?? ''));
        $customerAddress = trim((string)($input['customer_address'] ?? 'Nhận tại quầy PawNest'));
        $paymentMethod   = $input['payment_method'] ?? 'at_store';
        $notes           = trim((string)($input['notes'] ?? ''));
        $discountCodeInput = strtoupper(trim((string)($input['discount_code'] ?? '')));

        if ($productId <= 0 || $quantity <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Sản phẩm hoặc số lượng không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!Validator::required($customerName) || !Validator::required($customerPhone)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Vui lòng cung cấp họ tên và số điện thoại.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!Validator::phone($customerPhone)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Số điện thoại cần đủ 10 chữ số và bắt đầu bằng số 0.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $product = $this->productRepo->findById($productId);
        if (!$product) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Sản phẩm không tồn tại.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stock = (int)$product['stock_quantity'];
        if ($stock < $quantity) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => "Rất tiếc! Mặt hàng '{$product['name']}' hiện chỉ còn {$stock} {$product['unit']} trong kho, không đủ số lượng {$quantity} bạn yêu cầu."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $pdo = Database::getConnection();
        try {
            $pdo->beginTransaction();

            $unitPrice = (float)$product['price'];
            $subtotalAmount = $unitPrice * $quantity;
            $discountCode = null;
            $discountAmount = 0.0;
            $discountId = null;
            $totalAmount = $subtotalAmount;

            if ($discountCodeInput !== '') {
                $discountRepo = new DiscountRepository($pdo);
                $promoRes = $discountRepo->validateAndCalculate($discountCodeInput, $subtotalAmount, 'product', true);
                if (!$promoRes['valid']) {
                    throw new InvalidArgumentException($promoRes['message']);
                }
                $discountCode = $promoRes['code'];
                $discountAmount = (float)$promoRes['discount_amount'];
                $discountId = (int)$promoRes['id'];
                $totalAmount = (float)$promoRes['final_amount'];
            }

            // Tìm customer_id nếu đã đăng nhập hoặc có sẵn theo số điện thoại
            $customerId = !empty($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : null;
            if ($customerId === null) {
                $custStmt = $pdo->prepare('SELECT id FROM customers WHERE phone = :phone LIMIT 1');
                $custStmt->execute(['phone' => $customerPhone]);
                $foundCid = $custStmt->fetchColumn();
                if ($foundCid) {
                    $customerId = (int)$foundCid;
                }
            }

            // Trừ kho tự động và ghi nhật ký
            $orderCode = 'ORDER-' . strtoupper(substr(uniqid(), -6));
            $logNote = "Khách đặt online {$orderCode}: {$customerName} ({$customerPhone})";
            if ($discountCode) {
                $logNote .= " [Mã: {$discountCode}]";
            }
            $this->productRepo->adjustStock(
                $productId,
                'sale',
                $quantity,
                $logNote,
                'Khách mua online'
            );

            $paymentRef = $paymentMethod === 'bank_transfer'
                ? ($orderCode . ' ' . preg_replace('/[^0-9]/', '', $customerPhone))
                : null;

            // Lưu thông tin đơn hàng chuẩn 3NF vào shop_orders (liên kết customer_id & discount_id)
            $insOrder = $pdo->prepare('
                INSERT INTO shop_orders (
                    order_code, customer_id, discount_id,
                    customer_name, customer_phone, customer_address,
                    subtotal_amount, discount_code, discount_amount, total_amount,
                    payment_method, payment_status, payment_ref, order_status, notes
                )
                VALUES (
                    :code, :cid, :did,
                    :cname, :cphone, :caddr,
                    :sub, :dcode, :damt, :total,
                    :pmethod, "pending", :pref, "pending", :notes
                )
            ');
            $insOrder->execute([
                'code'    => $orderCode,
                'cid'     => $customerId,
                'did'     => $discountId,
                'cname'   => $customerName,
                'cphone'  => $customerPhone,
                'caddr'   => $customerAddress,
                'sub'     => $subtotalAmount,
                'dcode'   => $discountCode,
                'damt'    => $discountAmount,
                'total'   => $totalAmount,
                'pmethod' => $paymentMethod,
                'pref'    => $paymentRef,
                'notes'   => $notes,
            ]);
            $orderId = (int)$pdo->lastInsertId();

            // Lưu chi tiết mặt hàng vào shop_order_items
            $insItem = $pdo->prepare('
                INSERT INTO shop_order_items (order_id, product_id, product_name, quantity, unit_price, line_total)
                VALUES (:oid, :pid, :pname, :qty, :uprice, :ltotal)
            ');
            $insItem->execute([
                'oid'    => $orderId,
                'pid'    => $productId,
                'pname'  => $product['name'],
                'qty'    => $quantity,
                'uprice' => $unitPrice,
                'ltotal' => $subtotalAmount,
            ]);

            if ($discountId !== null && $discountId > 0) {
                (new DiscountRepository($pdo))->incrementUsage($discountId);
            }

            // Ghi thông báo đơn hàng cho Khách hàng & Admin + cảnh báo nếu thuốc thiết yếu xuống dưới ngưỡng
            $notifRepo = new NotificationRepository($pdo);
            if ($customerId !== null && $customerId > 0) {
                $notifRepo->create([
                    'customer_id'   => $customerId,
                    'shop_order_id' => $orderId,
                    'audience'      => 'customer',
                    'channel'       => 'zalo',
                    'type'          => 'order',
                    'title'         => "Đặt đơn hàng {$orderCode} thành công",
                    'recipient'     => $customerPhone,
                    'message'       => "Đơn mua {$quantity}x {$product['name']} (" . number_format($totalAmount, 0, ',', '.') . "đ) đã được PawNest tiếp nhận.",
                    'target_url'    => '/ho-so.php?tab=orders',
                    'status'        => 'sent',
                ]);
            }
            $notifRepo->create([
                'customer_id'   => $customerId,
                'shop_order_id' => $orderId,
                'audience'      => 'admin',
                'channel'       => 'in_app',
                'type'          => 'order',
                'title'         => "Đơn hàng online mới {$orderCode}",
                'recipient'     => 'Admin / Lễ tân',
                'message'       => "{$customerName} ({$customerPhone}) đặt {$quantity}x {$product['name']} • " . number_format($totalAmount, 0, ',', '.') . 'đ.',
                'target_url'    => '/admin/inventory.php',
                'status'        => 'sent',
            ]);

            $chkStock = $pdo->prepare('SELECT name, stock_quantity, min_stock, unit, is_critical FROM products WHERE id = :pid LIMIT 1');
            $chkStock->execute(['pid' => $productId]);
            if ($pRow = $chkStock->fetch()) {
                if ((int)$pRow['is_critical'] === 1 && (int)$pRow['stock_quantity'] <= (int)$pRow['min_stock']) {
                    $notifRepo->create([
                        'audience'   => 'admin',
                        'channel'    => 'in_app',
                        'type'       => 'stock_alert',
                        'title'      => "Cảnh báo tồn thấp: {$pRow['name']}",
                        'recipient'  => 'Admin',
                        'message'    => "Thuốc/vật tư thiết yếu {$pRow['name']} chỉ còn {$pRow['stock_quantity']} {$pRow['unit']} (ngưỡng {$pRow['min_stock']}). Cần nhập bổ sung ngay!",
                        'target_url' => '/admin/inventory.php',
                        'status'     => 'sent',
                    ]);
                }
            }

            $pdo->commit();

            // Sinh dữ liệu thanh toán VietQR nếu chọn chuyển khoản
            $vietqrData = null;
            if ($paymentMethod === 'bank_transfer') {
                $memo = $orderCode . ' ' . preg_replace('/[^0-9]/', '', $customerPhone);
                $qrUrl = sprintf(
                    'https://img.vietqr.io/image/970436-1051374267-compact2.png?amount=%d&addInfo=%s&accountName=%s',
                    (int)round($totalAmount),
                    urlencode($memo),
                    urlencode('NGUYEN THIEN KHANG')
                );

                $vietqrData = [
                    'bank_id'        => '970436',
                    'bank_name'      => 'Vietcombank',
                    'account_number' => '1051374267',
                    'account_holder' => 'NGUYEN THIEN KHANG',
                    'amount'         => (int)round($totalAmount),
                    'memo'           => $memo,
                    'qr_url'         => $qrUrl
                ];
            }

            echo json_encode([
                'success'         => true,
                'message'         => "Đặt hàng thành công! Mã đơn: {$orderCode}. PawNest sẽ liên hệ giao hàng sớm nhất.",
                'order_code'      => $orderCode,
                'product_name'    => $product['name'],
                'quantity'        => $quantity,
                'subtotal_amount' => $subtotalAmount,
                'discount_code'   => $discountCode,
                'discount_amount' => $discountAmount,
                'total_amount'    => $totalAmount,
                'vietqr'          => $vietqrData
            ], JSON_UNESCAPED_UNICODE);

        } catch (InvalidArgumentException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Lỗi khi xử lý đơn hàng: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function getProducts(?string $category = null, bool $lowStockOnly = false, ?string $search = null): array {
        return $this->productRepo->findAll($category, $lowStockOnly, $search);
    }

    public function getCriticalAlerts(): array {
        return $this->productRepo->findCriticalLowStock();
    }

    public function getStats(): array {
        return $this->productRepo->getStats();
    }
}
