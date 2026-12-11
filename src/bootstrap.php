<?php
declare(strict_types=1);

const ROOT_PATH = __DIR__ . '/..';

function load_environment(): void
{
    $file = ROOT_PATH . '/.env';
    if (!is_file($file)) {
        return;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim(trim($value), "\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

load_environment();
date_default_timezone_set('UTC');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('hangout_hub_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function env_value(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return $value === false || $value === '' ? $default : $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $databasePath = env_value('DATABASE_PATH', ROOT_PATH . '/var/hangout.sqlite');
    $directory = dirname($databasePath);
    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create database directory.');
    }

    $pdo = new PDO('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec(file_get_contents(ROOT_PATH . '/database/schema.sql'));
    return $pdo;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function request_data(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw ?: '', true);
        return is_array($decoded) ? $decoded : [];
    }
    return $_POST;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_csrf(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
    if (!is_string($provided) || !hash_equals(csrf_token(), $provided)) {
        json_response(['error' => 'Invalid request token. Refresh the page and try again.'], 419);
    }
}

function current_user(): ?array
{
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_string($userId) || $userId === '') {
        return null;
    }
    $statement = db()->prepare('SELECT id, name, email, phone, verified, created_at FROM users WHERE id = ?');
    $statement->execute([$userId]);
    $user = $statement->fetch();
    return $user ?: null;
}

function require_user(): array
{
    $user = current_user();
    if (!$user || !(bool)$user['verified']) {
        json_response(['error' => 'Unauthorized'], 401);
    }
    return $user;
}

function rate_limit(string $key, int $limit, int $windowSeconds): bool
{
    $pdo = db();
    $now = time();
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare('SELECT count, reset_at FROM rate_limits WHERE rate_key = ?');
        $query->execute([$key]);
        $bucket = $query->fetch();
        if (!$bucket || (int)$bucket['reset_at'] <= $now) {
            $write = $pdo->prepare(
                'INSERT INTO rate_limits(rate_key, count, reset_at) VALUES(?, 1, ?)
                 ON CONFLICT(rate_key) DO UPDATE SET count = 1, reset_at = excluded.reset_at'
            );
            $write->execute([$key, $now + $windowSeconds]);
            $pdo->commit();
            return true;
        }

        $count = (int)$bucket['count'] + 1;
        $write = $pdo->prepare('UPDATE rate_limits SET count = ? WHERE rate_key = ?');
        $write->execute([$count, $key]);
        $pdo->commit();
        return $count <= $limit;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function clean_text(mixed $value, int $maxLength): string
{
    if (!is_string($value) && !is_numeric($value)) {
        return '';
    }
    $value = trim((string)$value);
    if (preg_match('/^.{0,' . $maxLength . '}/us', $value, $matches)) {
        return $matches[0];
    }
    return substr($value, 0, $maxLength);
}

function utc_timestamp(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
}

function app_url(): string
{
    return rtrim(env_value('APP_URL', 'http://localhost:8000'), '/');
}

function whatsapp_available(): bool
{
    return env_value('WHATSAPP_ENABLED', 'false') === 'true'
        && env_value('TWILIO_ACCOUNT_SID') !== null
        && env_value('TWILIO_AUTH_TOKEN') !== null
        && env_value('TWILIO_WHATSAPP_FROM') !== null;
}

function default_otp_channel(): string
{
    return strtoupper(env_value('DEFAULT_OTP_CHANNEL', 'EMAIL')) === 'WHATSAPP' && whatsapp_available()
        ? 'WHATSAPP'
        : 'EMAIL';
}

function room_templates(): array
{
    return [
        'football_5v5' => [
            'emoji' => '⚽', 'title' => '5v5 Football Match', 'tagline' => 'Small pitch, fast game',
            'description' => 'Five-a-side football for a quick, energetic game. Plan the pitch, time and teams together.',
            'best_for' => '10–12 players who want a short, high-energy match.',
            'suggestions' => ['Choose an indoor or outdoor pitch and confirm the booking.', 'Bring light and dark shirts or bibs for easy team sorting.', 'Ask who can bring a ball and arrive a little early to warm up.'],
            'suggested' => 'Friday 5v5', 'capacity' => 12, 'private' => false, 'tags' => ['football', 'sport', 'team'],
        ],
        'football_7v7' => [
            'emoji' => '🥅', 'title' => '7v7 Football Match', 'tagline' => 'Bigger pitch, bigger squads',
            'description' => 'A bigger game for a larger group. Organize positions, collect availability and pick a keeper.',
            'best_for' => '14–16 players and a team that likes a full-sized match.',
            'suggestions' => ['Book a larger pitch and agree on the match length.', 'Ask players to share preferred positions before the game.', 'Bring bibs, water and a spare goalkeeper plan.'],
            'suggested' => 'Sunday 7v7', 'capacity' => 16, 'private' => false, 'tags' => ['football', 'sport', 'team'],
        ],
        'gaming_cyber' => [
            'emoji' => '🎮', 'title' => 'Gaming Night (Cybercafé)', 'tagline' => 'LAN party at the cyber',
            'description' => 'Get together at a cybercafé for FIFA, COD, CS or whatever the group votes for.',
            'best_for' => '4–8 friends looking for a relaxed indoor evening.',
            'suggestions' => ['Check PC or console availability and reserve seats.', 'Pick the games, start time and session length together.', 'Set a budget per person and decide how to split the bill.'],
            'suggested' => 'Cyber night', 'capacity' => 8, 'private' => false, 'tags' => ['gaming', 'chill'],
        ],
        'picnic_montazah' => [
            'emoji' => '🧺', 'title' => 'Montazah Picnic', 'tagline' => 'Outdoor day at the park',
            'description' => 'Plan a day outside with blankets, snacks, music and a shared meeting spot.',
            'best_for' => 'A group of 6–15 friends who want an easy outdoor day.',
            'suggestions' => ['Choose a meeting gate and share the exact location.', 'Make a shared food and supplies list so people can volunteer.', 'Check the forecast and bring sunscreen, water and a blanket.'],
            'suggested' => 'Montazah picnic', 'capacity' => 15, 'private' => false, 'tags' => ['outdoors', 'picnic', 'chill'],
        ],
        'coffee_break' => [
            'emoji' => '☕', 'title' => 'Coffee Break', 'tagline' => 'Quick coffee between classes',
            'description' => 'Meet near campus to catch up between lectures or after an exam.',
            'best_for' => '2–6 classmates with a free hour in their day.',
            'suggestions' => ['Pick a café that is easy for everyone to reach.', 'Choose a time window that works between classes.', 'Keep the plan flexible for anyone running late.'],
            'suggested' => 'Coffee break', 'capacity' => 6, 'private' => false, 'tags' => ['social', 'chill'],
        ],
        'date_ideas' => [
            'emoji' => '💫', 'title' => 'Date Ideas', 'tagline' => 'Private room, just for two',
            'description' => 'Plan a date with ideas, places and times. This room is private by default.',
            'best_for' => 'Two people who want a private place to plan together.',
            'suggestions' => ['Share a few place or activity ideas and choose one together.', 'Pick a time and agree on a comfortable meeting spot.', 'Keep useful details in the room so you can find them later.'],
            'suggested' => 'Our plan', 'capacity' => 2, 'private' => true, 'tags' => ['private', 'date'],
        ],
    ];
}
