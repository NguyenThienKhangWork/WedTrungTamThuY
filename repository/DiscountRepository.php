<?php
/**
 * PawNest & CozyPaws - DiscountRepository
 * Quản lý mã giảm giá (voucher/promo code), kiểm tra điều kiện và tính toán mức giảm
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class DiscountRepository {
    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    public function findAll(?string $search = null, ?string $appliesTo = null): array {
        $sql = 'SELECT * FROM discount_codes WHERE 1=1';
        $params = [];

        if ($search !== null && trim($search) !== '') {
            $sql .= ' AND (code LIKE :q1 OR description LIKE :q2)';
            $q = '%' . trim($search) . '%';
            $params['q1'] = $q;
            $params['q2'] = $q;
        }

        if ($appliesTo && in_array($appliesTo, ['all', 'service', 'product'], true)) {
            $sql .= ' AND applies_to = :applies';
            $params['applies'] = $appliesTo;
        }

        $sql .= ' ORDER BY is_active DESC, id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array {
        $stmt = $this->pdo->prepare('SELECT * FROM discount_codes WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByCode(string $code, bool $forUpdate = false): ?array {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }
        $sql = 'SELECT * FROM discount_codes WHERE UPPER(code) = :code LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['code' => $clean]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Kiểm tra điều kiện hợp lệ và tính số tiền giảm cho đơn dịch vụ hoặc cửa hàng
     */
    public function validateAndCalculate(string $code, float $amount, string $context = 'all', bool $forUpdate = false): array {
        $clean = strtoupper(trim($code));
        $baseResponse = [
            'valid'           => false,
            'id'              => null,
            'code'            => $clean,
            'discount_amount' => 0.0,
            'subtotal'        => $amount,
            'final_amount'    => $amount,
            'label'           => '',
            'message'         => '',
        ];

        if ($clean === '') {
            $baseResponse['message'] = 'Vui lòng nhập mã giảm giá.';
            return $baseResponse;
        }

        $promo = $this->findByCode($clean, $forUpdate);
        if (!$promo) {
            $baseResponse['message'] = "Mã giảm giá '{$clean}' không tồn tại trên hệ thống.";
            return $baseResponse;
        }

        if (empty($promo['is_active'])) {
            $baseResponse['message'] = "Mã giảm giá '{$clean}' hiện đã tạm ngưng hoạt động.";
            return $baseResponse;
        }

        $now = time();
        if (!empty($promo['starts_at']) && strtotime($promo['starts_at']) > $now) {
            $baseResponse['message'] = "Mã '{$clean}' chưa đến thời gian áp dụng.";
            return $baseResponse;
        }
        if (!empty($promo['expires_at']) && strtotime($promo['expires_at']) < $now) {
            $baseResponse['message'] = "Mã giảm giá '{$clean}' đã hết hạn sử dụng.";
            return $baseResponse;
        }

        if ($promo['usage_limit'] !== null && (int)$promo['used_count'] >= (int)$promo['usage_limit']) {
            $baseResponse['message'] = "Mã giảm giá '{$clean}' đã hết lượt sử dụng.";
            return $baseResponse;
        }

        $scope = $promo['applies_to'] ?? 'all';
        if ($context !== 'all' && $scope !== 'all' && $scope !== $context) {
            $scopeLabel = $scope === 'service' ? 'Đặt lịch dịch vụ' : 'Cửa hàng sản phẩm';
            $baseResponse['message'] = "Mã '{$clean}' chỉ áp dụng cho mục {$scopeLabel}.";
            return $baseResponse;
        }

        $minOrder = (float)($promo['min_order_amount'] ?? 0);
        if ($amount < $minOrder) {
            $minText = number_format($minOrder, 0, ',', '.') . ' ₫';
            $baseResponse['message'] = "Mã '{$clean}' áp dụng cho đơn từ {$minText} trở lên.";
            return $baseResponse;
        }

        $val = (float)$promo['discount_value'];
        $discountAmount = 0.0;
        if (($promo['discount_type'] ?? 'fixed') === 'percent') {
            $discountAmount = round($amount * ($val / 100));
            $maxCap = $promo['max_discount'] !== null ? (float)$promo['max_discount'] : 0.0;
            if ($maxCap > 0 && $discountAmount > $maxCap) {
                $discountAmount = $maxCap;
            }
            $label = rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.') . '%';
        } else {
            $discountAmount = $val;
            $label = number_format($val, 0, ',', '.') . ' ₫';
        }

        $discountAmount = min($amount, max(0.0, $discountAmount));
        $finalAmount = max(0.0, $amount - $discountAmount);
        $formattedDiscount = number_format($discountAmount, 0, ',', '.') . ' ₫';

        return [
            'valid'           => true,
            'id'              => (int)$promo['id'],
            'code'            => $promo['code'],
            'description'     => $promo['description'] ?? '',
            'discount_type'   => $promo['discount_type'],
            'discount_value'  => $val,
            'discount_amount' => $discountAmount,
            'subtotal'        => $amount,
            'final_amount'    => $finalAmount,
            'label'           => "Giảm {$label} (-{$formattedDiscount})",
            'message'         => "Đã áp dụng mã {$promo['code']} ({$label}, giảm {$formattedDiscount})!",
        ];
    }

    public function incrementUsage(int $id): bool {
        $stmt = $this->pdo->prepare('UPDATE discount_codes SET used_count = used_count + 1 WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function create(array $data): int {
        $code = strtoupper(preg_replace('/\s+/', '', trim((string)($data['code'] ?? ''))));
        if ($code === '') {
            throw new InvalidArgumentException('Mã giảm giá không được để trống.');
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO discount_codes
            (code, description, discount_type, discount_value, max_discount, min_order_amount, applies_to, usage_limit, starts_at, expires_at, is_active)
            VALUES (:code, :desc, :type, :val, :max_d, :min_o, :applies, :limit, :starts, :expires, :active)
        ');
        $stmt->execute([
            'code'    => $code,
            'desc'    => trim((string)($data['description'] ?? '')),
            'type'    => in_array($data['discount_type'] ?? '', ['percent', 'fixed'], true) ? $data['discount_type'] : 'percent',
            'val'     => (float)($data['discount_value'] ?? 0),
            'max_d'   => !empty($data['max_discount']) ? (float)$data['max_discount'] : null,
            'min_o'   => max(0, (float)($data['min_order_amount'] ?? 0)),
            'applies' => in_array($data['applies_to'] ?? '', ['all', 'service', 'product'], true) ? $data['applies_to'] : 'all',
            'limit'   => !empty($data['usage_limit']) ? (int)$data['usage_limit'] : null,
            'starts'  => !empty($data['starts_at']) ? $data['starts_at'] : null,
            'expires' => !empty($data['expires_at']) ? $data['expires_at'] : null,
            'active'  => isset($data['is_active']) ? (int)$data['is_active'] : 1,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool {
        $code = strtoupper(preg_replace('/\s+/', '', trim((string)($data['code'] ?? ''))));
        if ($code === '') {
            throw new InvalidArgumentException('Mã giảm giá không được để trống.');
        }

        $stmt = $this->pdo->prepare('
            UPDATE discount_codes SET
                code = :code,
                description = :desc,
                discount_type = :type,
                discount_value = :val,
                max_discount = :max_d,
                min_order_amount = :min_o,
                applies_to = :applies,
                usage_limit = :limit,
                starts_at = :starts,
                expires_at = :expires,
                is_active = :active
            WHERE id = :id
        ');
        return $stmt->execute([
            'id'      => $id,
            'code'    => $code,
            'desc'    => trim((string)($data['description'] ?? '')),
            'type'    => in_array($data['discount_type'] ?? '', ['percent', 'fixed'], true) ? $data['discount_type'] : 'percent',
            'val'     => (float)($data['discount_value'] ?? 0),
            'max_d'   => !empty($data['max_discount']) ? (float)$data['max_discount'] : null,
            'min_o'   => max(0, (float)($data['min_order_amount'] ?? 0)),
            'applies' => in_array($data['applies_to'] ?? '', ['all', 'service', 'product'], true) ? $data['applies_to'] : 'all',
            'limit'   => !empty($data['usage_limit']) ? (int)$data['usage_limit'] : null,
            'starts'  => !empty($data['starts_at']) ? $data['starts_at'] : null,
            'expires' => !empty($data['expires_at']) ? $data['expires_at'] : null,
            'active'  => isset($data['is_active']) ? (int)$data['is_active'] : 1,
        ]);
    }

    public function toggleActive(int $id): bool {
        $stmt = $this->pdo->prepare('UPDATE discount_codes SET is_active = NOT is_active WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function delete(int $id): bool {
        $stmt = $this->pdo->prepare('DELETE FROM discount_codes WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }
}
