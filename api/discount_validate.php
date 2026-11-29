<?php
/**
 * API: api/discount_validate.php
 * Kiểm tra mã giảm giá theo ngữ cảnh (service | product | all) và tổng tiền tạm tính
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../repository/DiscountRepository.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
}

$code    = trim((string)($input['code'] ?? ''));
$amount  = max(0.0, (float)($input['amount'] ?? 0));
$context = trim((string)($input['context'] ?? 'all'));
if (!in_array($context, ['all', 'service', 'product'], true)) {
    $context = 'all';
}

$repo = new DiscountRepository();
$result = $repo->validateAndCalculate($code, $amount, $context);

if (!$result['valid']) {
    http_response_code(400);
}

echo json_encode([
    'success'         => $result['valid'],
    'code'            => $result['code'],
    'label'           => $result['label'],
    'discount_amount' => $result['discount_amount'],
    'subtotal'        => $result['subtotal'],
    'final_amount'    => $result['final_amount'],
    'message'         => $result['message'],
], JSON_UNESCAPED_UNICODE);
