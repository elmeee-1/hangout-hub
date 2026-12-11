<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('SESSION_DURATION', 1800);

function load_env(string $file): void {
    if (!is_file($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
            $value = substr($value, 1, -1);
        }
        $_ENV[$key] = $value;
        putenv("$key=$value");
    }
}
load_env(BASE_PATH . '/.env');

function env_value(string $key, string $default = ''): string {
    $value = $_ENV[$key] ?? getenv($key);
    return $value === false || $value === null || $value === '' ? $default : (string)$value;
}

date_default_timezone_set('Africa/Casablanca');
ini_set('display_errors', env_value('APP_DEBUG', 'false') === 'true' ? '1' : '0');
error_reporting(E_ALL);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'samesite' => 'Lax'
    ]);
    session_start();
}

if (isset($_SESSION['user'])) {
    if (!isset($_SESSION['expires_at']) || !is_int($_SESSION['expires_at'])) {
        $_SESSION['expires_at'] = time() + SESSION_DURATION;
    } elseif ($_SESSION['expires_at'] <= time()) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $dbPath = env_value('DATABASE_PATH', 'var/hangout.sqlite');
    if (!str_starts_with($dbPath, '/')) $dbPath = BASE_PATH . '/' . $dbPath;
    $dir = dirname($dbPath);
    if (!is_dir($dir)) mkdir($dir, 0775, true);

    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $schema = file_get_contents(BASE_PATH . '/database/schema.sql');
    $pdo->exec($schema);
    // Existing accounts can sign in without completing the old email OTP step.
    $pdo->exec('UPDATE users SET is_verified = 1 WHERE is_verified = 0');
    return $pdo;
}

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function request_data(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    return is_array($data) ? $data : $_POST;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function require_csrf(array $data): void {
    $token = $data['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        json_response(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
    }
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_user(): array {
    $user = current_user();
    if (!$user) json_response(['ok' => false, 'message' => 'Please sign in first.'], 401);
    return $user;
}

function clean_text(string $value, int $max = 500): string {
    $value = trim($value);
    return mb_substr($value, 0, $max);
}
