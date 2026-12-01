<?php
/**
 * API: api/notifications.php
 * Cung cấp feed thông báo thời gian thực, đánh dấu đã đọc, xóa và kích hoạt nhắc lịch
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../repository/NotificationRepository.php';

header('Content-Type: application/json; charset=utf-8');

$repo   = new NotificationRepository();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$scope  = $_GET['scope'] ?? 'customer';

if ($method === 'GET') {
    if ($scope === 'admin') {
        if (!Auth::check() || !in_array($_SESSION['role'] ?? '', ['admin', 'receptionist'], true)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Chưa đăng nhập quản trị.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $limit = max(1, min(30, (int)($_GET['limit'] ?? 15)));
        echo json_encode([
            'success'       => true,
            'unread_count'  => $repo->countUnreadForAdmin(),
            'notifications' => $repo->getAdminFeed($limit),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $customerId = (int)($_SESSION['customer_id'] ?? 0);
    if ($customerId <= 0) {
        echo json_encode([
            'success'       => true,
            'logged_in'     => false,
            'unread_count'  => 0,
            'notifications' => [],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $limit      = max(1, min(50, (int)($_GET['limit'] ?? 15)));
    $unreadOnly = !empty($_GET['unread']);
    $category   = isset($_GET['category']) ? trim((string)$_GET['category']) : null;

    echo json_encode([
        'success'       => true,
        'logged_in'     => true,
        'unread_count'  => $repo->countUnreadForCustomer($customerId),
        'notifications' => $repo->findForCustomer($customerId, $limit, $unreadOnly, $category ?: null),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST') {
    $raw   = file_get_contents('php://input') ?: '';
    $input = json_decode($raw, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = trim((string)($input['action'] ?? ''));

    // Các hành động phía Quản trị (Admin / Lễ tân)
    if (str_starts_with($action, 'admin_')) {
        if (!Auth::check() || !in_array($_SESSION['role'] ?? '', ['admin', 'receptionist'], true)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Không có quyền thực hiện thao tác quản trị.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'admin_mark_read') {
            $id = (int)($input['id'] ?? 0);
            $ok = $id > 0 ? $repo->markAdminRead($id) : false;
            echo json_encode([
                'success'      => $ok,
                'unread_count' => $repo->countUnreadForAdmin(),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'admin_mark_all_read') {
            $updated = $repo->markAllAdminRead();
            echo json_encode([
                'success'      => true,
                'updated'      => $updated,
                'unread_count' => 0,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'admin_generate_reminders') {
            $res = $repo->generateUpcomingReminders();
            echo json_encode([
                'success' => true,
                'result'  => $res,
                'message' => "Đã tạo {$res['total']} thông báo nhắc lịch ({$res['created_24h']} nhắc 24h, {$res['created_2h']} nhắc 2h).",
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Hành động quản trị không hợp lệ.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Các hành động phía Khách hàng
    $customerId = (int)($_SESSION['customer_id'] ?? 0);
    if ($customerId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Vui lòng đăng nhập để thao tác thông báo.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'mark_read') {
        $id = (int)($input['id'] ?? 0);
        $ok = $id > 0 ? $repo->markAsReadForCustomer($id, $customerId) : false;
        echo json_encode([
            'success'      => $ok,
            'unread_count' => $repo->countUnreadForCustomer($customerId),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'mark_all_read') {
        $updated = $repo->markAllReadForCustomer($customerId);
        echo json_encode([
            'success'      => true,
            'updated'      => $updated,
            'unread_count' => 0,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($input['id'] ?? 0);
        $ok = $id > 0 ? $repo->deleteForCustomer($id, $customerId) : false;
        echo json_encode([
            'success'      => $ok,
            'unread_count' => $repo->countUnreadForCustomer($customerId),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Hành động không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
