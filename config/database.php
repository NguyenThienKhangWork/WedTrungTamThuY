<?php
/**
 * PawNest & CozyPaws - Cấu hình & Kết nối Cơ sở Dữ liệu MySQL (Database Config)
 * Sử dụng PDO Prepared Statements để chống SQL Injection
 */

declare(strict_types=1);

require_once __DIR__ . '/app.php';

/**
 * Phân tích cấu hình kết nối MySQL từ biến môi trường rời hoặc URL (DATABASE_URL / MYSQL_URL).
 */
function resolveDatabaseConfig(): array {
    $cfg = [
        'host'   => '127.0.0.1',
        'port'   => '3306',
        'name'   => 'pawnest_db',
        'user'   => 'root',
        'pass'   => '',
        'socket' => '',
        'ssl'    => false,
    ];

    $url = getenv('DATABASE_URL') ?: (getenv('MYSQL_URL') ?: '');
    if ($url !== '' && preg_match('#^(?:mysql|mariadb)://#i', $url)) {
        $parts = parse_url($url);
        if (is_array($parts)) {
            if (!empty($parts['host'])) $cfg['host'] = $parts['host'];
            if (!empty($parts['port'])) $cfg['port'] = (string)$parts['port'];
            if (!empty($parts['path'])) $cfg['name'] = ltrim($parts['path'], '/');
            if (isset($parts['user'])) $cfg['user'] = rawurldecode($parts['user']);
            if (isset($parts['pass'])) $cfg['pass'] = rawurldecode($parts['pass']);
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $query);
                $sslMode = strtolower((string)($query['ssl-mode'] ?? $query['sslmode'] ?? $query['ssl'] ?? ''));
                if (in_array($sslMode, ['1', 'true', 'require', 'required', 'verify_ca', 'verify_identity'], true)) {
                    $cfg['ssl'] = true;
                }
            }
        }
    }

    $hasExplicitHost = getenv('DB_HOST') !== false && getenv('DB_HOST') !== '';
    if ($hasExplicitHost) $cfg['host'] = getenv('DB_HOST');
    if (getenv('DB_PORT') !== false && getenv('DB_PORT') !== '') $cfg['port'] = getenv('DB_PORT');
    if (getenv('DB_NAME') !== false && getenv('DB_NAME') !== '') $cfg['name'] = getenv('DB_NAME');
    if (getenv('DB_USER') !== false && getenv('DB_USER') !== '') $cfg['user'] = getenv('DB_USER');
    $dbPassEnv = getenv('DB_PASS');
    if ($dbPassEnv !== false && ($dbPassEnv !== '' || $hasExplicitHost || $cfg['pass'] === '')) {
        $cfg['pass'] = $dbPassEnv;
    }
    if (getenv('DB_SOCKET') !== false && getenv('DB_SOCKET') !== '') $cfg['socket'] = getenv('DB_SOCKET');

    $sslEnv = getenv('DB_SSL');
    if ($sslEnv !== false && $sslEnv !== '') {
        $cfg['ssl'] = in_array(strtolower($sslEnv), ['1', 'true', 'on', 'require', 'required'], true);
    }

    return $cfg;
}

$__dbCfg = resolveDatabaseConfig();

// Tham số kết nối MySQL (Đọc từ biến môi trường / URL hoặc mặc định cục bộ)
if (!defined('DB_HOST')) define('DB_HOST', $__dbCfg['host']);
if (!defined('DB_PORT')) define('DB_PORT', $__dbCfg['port']);
if (!defined('DB_NAME')) define('DB_NAME', $__dbCfg['name']);
if (!defined('DB_USER')) define('DB_USER', $__dbCfg['user']);
if (!defined('DB_PASS')) define('DB_PASS', $__dbCfg['pass']);
if (!defined('DB_SOCKET')) define('DB_SOCKET', $__dbCfg['socket']);
if (!defined('DB_SSL')) define('DB_SSL', $__dbCfg['ssl']);

class Database {
    private static ?PDO $instance = null;

    private function __construct() {}
    private function __clone() {}

    /**
     * Lấy kết nối PDO duy nhất (Singleton Pattern)
     */
    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $dsn = DB_SOCKET !== ''
                ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', DB_SOCKET, DB_NAME)
                : sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ];

            if (DB_SSL) {
                $sslCa = getenv('DB_SSL_CA') ?: '';
                if ($sslCa === '' && is_readable('/etc/ssl/certs/ca-certificates.crt')) {
                    $sslCa = '/etc/ssl/certs/ca-certificates.crt';
                }
                if ($sslCa !== '') {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
                }
                $sslVerify = getenv('DB_SSL_VERIFY');
                if ($sslVerify !== false && in_array(strtolower($sslVerify), ['0', 'false', 'off'], true)) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                }
            }

            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // Trả thông báo lỗi an toàn, không lộ credentials
                http_response_code(500);
                if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                    echo json_encode([
                        'success' => false,
                        'message' => 'Lỗi kết nối cơ sở dữ liệu MySQL: ' . $e->getMessage()
                    ], JSON_UNESCAPED_UNICODE);
                } else {
                    echo '<div style="font-family:sans-serif;padding:24px;background:#FEF2F2;border:1px solid #FCA5A5;color:#991B1B;border-radius:12px;margin:20px;">'
                       . '<h3>Lỗi kết nối cơ sở dữ liệu MySQL</h3>'
                       . '<p>' . htmlspecialchars($e->getMessage()) . '</p>'
                       . '</div>';
                }
                exit;
            }
        }

        return self::$instance;
    }
}

// Khởi tạo biến $pdo dùng chung
try {
    $pdo = Database::getConnection();
} catch (Throwable $e) {
    $pdo = null;
}
