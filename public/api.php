<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/mailer.php';

function api_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'local';
}

function api_json_body(): array
{
    return request_data();
}

function api_id(): string
{
    return bin2hex(random_bytes(16));
}

function api_room(string $roomId): ?array
{
    $statement = db()->prepare(
        'SELECT r.*, u.name AS creator_name,
          (SELECT COUNT(*) FROM room_members rm WHERE rm.room_id = r.id AND rm.status = "ACTIVE") AS member_count,
          (SELECT COUNT(*) FROM messages m WHERE m.room_id = r.id) AS message_count
         FROM rooms r JOIN users u ON u.id = r.created_by_id WHERE r.id = ?'
    );
    $statement->execute([$roomId]);
    $room = $statement->fetch();
    return $room ?: null;
}

function api_membership(string $roomId, string $userId): ?array
{
    $statement = db()->prepare('SELECT * FROM room_members WHERE room_id = ? AND user_id = ?');
    $statement->execute([$roomId, $userId]);
    $membership = $statement->fetch();
    return $membership ?: null;
}

function api_can_manage(array $room, string $userId): bool
{
    if ($room['created_by_id'] === $userId) {
        return true;
    }
    $membership = api_membership($room['id'], $userId);
    return $membership !== null && $membership['role'] !== 'MEMBER' && $membership['status'] === 'ACTIVE';
}

function api_room_json(array $room, array $user, ?array $membership): array
{
    $isOwner = $room['created_by_id'] === $user['id'];
    return [
        'id' => $room['id'],
        'templateKey' => $room['template_key'],
        'title' => $room['title'],
        'description' => $room['description'],
        'isPrivate' => (bool)$room['is_private'],
        'maxMembers' => (int)$room['max_members'],
        'startsAt' => $room['starts_at'],
        'location' => $room['location'],
        'inviteCode' => $isOwner ? $room['invite_code'] : null,
        'myStatus' => $isOwner ? 'OWNER' : ($membership['status'] ?? null),
        'createdBy' => ['name' => $room['creator_name']],
        '_count' => ['members' => (int)$room['member_count'], 'messages' => (int)$room['message_count']],
    ];
}

function api_send_code(array $user, string $channel): void
{
    $target = $channel === 'WHATSAPP' ? (string)($user['phone'] ?? '') : $user['email'];
    if ($target === '') {
        json_response(['error' => 'A phone number is required for WhatsApp OTP'], 400);
    }
    $code = (string)random_int(0, 999999);
    $code = str_pad($code, 6, '0', STR_PAD_LEFT);
    $statement = db()->prepare(
        'INSERT INTO otp_codes(id, user_id, channel, target, code_hash, expires_at) VALUES(?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([api_id(), $user['id'], $channel, $target, password_hash($code, PASSWORD_DEFAULT), time() + 600]);
    try {
        send_otp($channel, $target, $code, $user['name']);
    } catch (Throwable $error) {
        error_log('OTP delivery failed: ' . $error->getMessage());
        json_response(['error' => 'Could not send the verification code, check your delivery settings and try again.'], 502);
    }
}

function api_auth(string $method, array $parts): never
{
    $action = $parts[2] ?? '';
    $body = api_json_body();

    if ($method === 'GET' && $action === 'me') {
        json_response(['user' => current_user()]);
    }
    if ($method !== 'POST') {
        json_response(['error' => 'Method not allowed'], 405);
    }
    require_csrf();

    if ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        json_response(['ok' => true]);
    }
    if ($action === 'login') {
        $email = strtolower(trim(clean_text($body['email'] ?? '', 180)));
        $password = (string)($body['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            json_response(['error' => 'Email and password required'], 400);
        }
        if (!rate_limit('login:' . $email . ':' . api_ip(), 8, 600)) {
            json_response(['error' => 'Too many attempts, try later'], 429);
        }
        $query = db()->prepare('SELECT * FROM users WHERE email = ? COLLATE NOCASE');
        $query->execute([$email]);
        $user = $query->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            json_response(['error' => 'Invalid credentials'], 401);
        }
        if (!(bool)$user['verified']) {
            json_response(['error' => 'Account not verified, check your OTP'], 403);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        csrf_token();
        json_response(['ok' => true]);
    }
    if ($action === 'register') {
        $name = clean_text($body['name'] ?? '', 80);
        $email = strtolower(trim(clean_text($body['email'] ?? '', 180)));
        $password = (string)($body['password'] ?? '');
        $phone = clean_text($body['phone'] ?? '', 20);
        $channel = strtoupper(clean_text($body['channel'] ?? default_otp_channel(), 20));
        if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($password) > 120 || ($phone !== '' && strlen($phone) < 8) || !in_array($channel, ['EMAIL', 'WHATSAPP'], true)) {
            json_response(['error' => 'Invalid input'], 400);
        }
        if ($channel === 'WHATSAPP' && !whatsapp_available()) {
            json_response(['error' => 'WhatsApp verification is not configured. Configure Twilio or choose email.'], 400);
        }
        if (!rate_limit('register:' . $email . ':' . api_ip(), 5, 900)) {
            json_response(['error' => 'Too many attempts, try later'], 429);
        }
        $query = db()->prepare('SELECT id, verified FROM users WHERE email = ? COLLATE NOCASE');
        $query->execute([$email]);
        $existing = $query->fetch();
        if ($existing && (bool)$existing['verified']) {
            json_response(['error' => 'Email already registered'], 409);
        }

        $userId = $existing['id'] ?? api_id();
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($existing) {
            $write = db()->prepare('UPDATE users SET name = ?, password_hash = ?, phone = ?, verified = 0 WHERE id = ?');
            $write->execute([$name, $passwordHash, $phone !== '' ? $phone : null, $userId]);
        } else {
            $write = db()->prepare('INSERT INTO users(id, email, phone, name, password_hash) VALUES(?, ?, ?, ?, ?)');
            $write->execute([$userId, $email, $phone !== '' ? $phone : null, $name, $passwordHash]);
        }
        $user = ['id' => $userId, 'email' => $email, 'phone' => $phone, 'name' => $name];
        api_send_code($user, $channel);
        json_response(['ok' => true, 'needsVerification' => true, 'channel' => $channel]);
    }
    if ($action === 'resend-otp') {
        $email = strtolower(trim(clean_text($body['email'] ?? '', 180)));
        $channel = strtoupper(clean_text($body['channel'] ?? 'EMAIL', 20));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['error' => 'Email required'], 400);
        }
        if (!rate_limit('resend:' . $email . ':' . api_ip(), 3, 600)) {
            json_response(['error' => 'Please wait before asking for a new code'], 429);
        }
        $query = db()->prepare('SELECT id, email, phone, name, verified FROM users WHERE email = ? COLLATE NOCASE');
        $query->execute([$email]);
        $user = $query->fetch();
        if (!$user || (bool)$user['verified']) {
            json_response(['ok' => true]);
        }
        if (!in_array($channel, ['EMAIL', 'WHATSAPP'], true)) {
            $channel = 'EMAIL';
        }
        if ($channel === 'WHATSAPP' && !whatsapp_available()) {
            json_response(['error' => 'WhatsApp verification is not configured. Configure Twilio or choose email.'], 400);
        }
        api_send_code($user, $channel);
        json_response(['ok' => true, 'channel' => $channel]);
    }
    if ($action === 'verify') {
        $email = strtolower(trim(clean_text($body['email'] ?? '', 180)));
        $code = preg_replace('/\D/', '', (string)($body['code'] ?? '')) ?? '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($code) !== 6) {
            json_response(['error' => 'Email and 6-digit code required'], 400);
        }
        if (!rate_limit('verify:' . $email . ':' . api_ip(), 10, 900)) {
            json_response(['error' => 'Too many attempts, try later'], 429);
        }
        $query = db()->prepare('SELECT * FROM users WHERE email = ? COLLATE NOCASE');
        $query->execute([$email]);
        $user = $query->fetch();
        if (!$user) {
            json_response(['error' => 'No pending registration'], 404);
        }
        if ((bool)$user['verified']) {
            $_SESSION['user_id'] = $user['id'];
            json_response(['ok' => true, 'alreadyVerified' => true]);
        }
        $query = db()->prepare('SELECT * FROM otp_codes WHERE user_id = ? AND consumed = 0 ORDER BY created_at DESC LIMIT 1');
        $query->execute([$user['id']]);
        $otp = $query->fetch();
        if (!$otp) {
            json_response(['error' => 'No code found, request a new one'], 400);
        }
        if ((int)$otp['expires_at'] < time()) {
            json_response(['error' => 'Code expired, request a new one'], 400);
        }
        if ((int)$otp['attempts'] >= 5) {
            db()->prepare('UPDATE otp_codes SET consumed = 1 WHERE id = ?')->execute([$otp['id']]);
            json_response(['error' => 'Too many wrong attempts, request a new code'], 429);
        }
        if (!password_verify($code, $otp['code_hash'])) {
            db()->prepare('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$otp['id']]);
            json_response(['error' => 'Wrong code'], 400);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE otp_codes SET consumed = 1 WHERE id = ?')->execute([$otp['id']]);
            $pdo->prepare('UPDATE users SET verified = 1 WHERE id = ?')->execute([$user['id']]);
            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        csrf_token();
        json_response(['ok' => true]);
    }
    json_response(['error' => 'Not found'], 404);
}

function api_rooms(string $method, array $parts): never
{
    $user = require_user();
    $roomId = $parts[2] ?? '';
    $subresource = $parts[3] ?? '';
    if ($roomId === '') {
        if ($method === 'GET') {
            $list = $_GET['list'] ?? 'public';
            if ($list === 'mine') {
                $query = db()->prepare(
                    'SELECT r.*, u.name AS creator_name,
                       (SELECT COUNT(*) FROM room_members c WHERE c.room_id = r.id AND c.status = "ACTIVE") AS member_count,
                       (SELECT COUNT(*) FROM messages m WHERE m.room_id = r.id) AS message_count,
                       mine.status AS my_status
                     FROM room_members mine JOIN rooms r ON r.id = mine.room_id
                     JOIN users u ON u.id = r.created_by_id WHERE mine.user_id = ? ORDER BY mine.joined_at DESC'
                );
                $query->execute([$user['id']]);
            } else {
                $query = db()->prepare(
                    'SELECT r.*, u.name AS creator_name,
                       (SELECT COUNT(*) FROM room_members c WHERE c.room_id = r.id AND c.status = "ACTIVE") AS member_count,
                       (SELECT COUNT(*) FROM messages m WHERE m.room_id = r.id) AS message_count
                     FROM rooms r JOIN users u ON u.id = r.created_by_id
                     WHERE r.is_private = 0 AND (? = "" OR r.template_key = ?) ORDER BY r.created_at DESC LIMIT 100'
                );
                $template = clean_text($_GET['template'] ?? '', 64);
                $query->execute([$template, $template]);
            }
            $rooms = $query->fetchAll();
            $result = array_map(static function (array $room): array {
                $room['isPrivate'] = (bool)$room['is_private'];
                $room['templateKey'] = $room['template_key'];
                $room['maxMembers'] = (int)$room['max_members'];
                $room['startsAt'] = $room['starts_at'];
                $room['createdBy'] = ['name' => $room['creator_name']];
                $room['_count'] = ['members' => (int)$room['member_count'], 'messages' => (int)$room['message_count']];
                $room['myStatus'] = $room['my_status'] ?? null;
                return $room;
            }, $rooms);
            json_response(['rooms' => $result]);
        }
        if ($method !== 'POST') {
            json_response(['error' => 'Method not allowed'], 405);
        }
        require_csrf();
        if (!rate_limit('roomcreate:' . $user['id'], 5, 3600)) {
            json_response(['error' => 'Slow down, try again later'], 429);
        }
        $body = api_json_body();
        $templates = room_templates();
        $key = clean_text($body['templateKey'] ?? '', 64);
        if (!isset($templates[$key])) {
            json_response(['error' => 'Unknown template'], 400);
        }
        $template = $templates[$key];
        $id = api_id();
        $title = clean_text($body['title'] ?? '', 80);
        if ($title === '') {
            $title = $template['suggested'];
        }
        $startsAt = clean_text($body['startsAt'] ?? '', 40);
        if ($startsAt !== '' && strtotime($startsAt) === false) {
            json_response(['error' => 'Invalid start date'], 400);
        }
        $isPrivate = isset($body['isPrivate']) ? (bool)$body['isPrivate'] : $template['private'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO rooms(id, template_key, title, description, is_private, invite_code, max_members, starts_at, location, created_by_id) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$id, $key, $title, clean_text($body['description'] ?? $template['description'], 500), (int)$isPrivate, bin2hex(random_bytes(20)), $template['capacity'], $startsAt !== '' ? date('c', strtotime($startsAt)) : null, clean_text($body['location'] ?? '', 200) ?: null, $user['id']]);
            $pdo->prepare("INSERT INTO room_members(id, room_id, user_id, role, status) VALUES(?, ?, ?, 'OWNER', 'ACTIVE')")
                ->execute([api_id(), $id, $user['id']]);
            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
        json_response(['room' => ['id' => $id]], 201);
    }

    $room = api_room($roomId);
    if (!$room) {
        json_response(['error' => 'Room not found'], 404);
    }
    $membership = api_membership($roomId, $user['id']);
    if ($subresource === '' && $method === 'GET') {
        if ((bool)$room['is_private'] && !$membership && $room['created_by_id'] !== $user['id']) {
            json_response(['error' => 'Room not found'], 404);
        }
        json_response(api_room_json($room, $user, $membership));
    }

    if ($subresource === 'join' && $method === 'POST') {
        require_csrf();
        if (!rate_limit('join:' . $user['id'], 20, 3600)) {
            json_response(['error' => 'Too many attempts'], 429);
        }
        $body = api_json_body();
        $code = clean_text($body['code'] ?? '', 100);
        if ($membership && $membership['status'] === 'ACTIVE') {
            json_response(['ok' => true, 'status' => 'ACTIVE']);
        }
        if ($membership && $membership['status'] === 'PENDING') {
            json_response(['ok' => true, 'status' => 'PENDING']);
        }

        $validInvite = $code !== '' && hash_equals($room['invite_code'], $code);
        if ($code !== '' && !$validInvite) {
            $inviteQuery = db()->prepare('SELECT id FROM room_invites WHERE room_id = ? AND code = ? AND (email = ? COLLATE NOCASE OR email = "")');
            $inviteQuery->execute([$roomId, $code, $user['email']]);
            $invite = $inviteQuery->fetch();
            $validInvite = (bool)$invite;
            if ($invite) {
                db()->prepare('UPDATE room_invites SET accepted_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$invite['id']]);
            }
        }
        $active = db()->prepare("SELECT COUNT(*) FROM room_members WHERE room_id = ? AND status = 'ACTIVE'");
        $active->execute([$roomId]);
        $full = (int)$active->fetchColumn() >= (int)$room['max_members'];
        if ((bool)$room['is_private'] && !$validInvite && $room['created_by_id'] !== $user['id']) {
            if (!$full) {
                db()->prepare("INSERT INTO room_members(id, room_id, user_id, role, status) VALUES(?, ?, ?, 'MEMBER', 'PENDING')")
                    ->execute([api_id(), $roomId, $user['id']]);
            }
            json_response(['ok' => true, 'status' => 'PENDING']);
        }
        if ($full) {
            json_response(['error' => 'Room is full'], 409);
        }
        if ($membership) {
            db()->prepare("UPDATE room_members SET status = 'ACTIVE' WHERE id = ?")->execute([$membership['id']]);
        } else {
            db()->prepare("INSERT INTO room_members(id, room_id, user_id, role, status) VALUES(?, ?, ?, 'MEMBER', 'ACTIVE')")
                ->execute([api_id(), $roomId, $user['id']]);
        }
        json_response(['ok' => true, 'status' => 'ACTIVE']);
    }

    if ($subresource === 'messages' && $method === 'GET') {
        if (!$membership || $membership['status'] !== 'ACTIVE') {
            json_response(['error' => 'Room not found'], (bool)$room['is_private'] ? 404 : 403);
        }
        $after = clean_text($_GET['after'] ?? '', 80);
        $afterId = clean_text($_GET['afterId'] ?? '', 64);
        if ($after !== '' && $afterId !== '') {
            $query = db()->prepare(
                'SELECT m.id, m.body, m.created_at AS createdAt, u.id AS user_id, u.name AS user_name
                 FROM messages m JOIN users u ON u.id = m.user_id
                 WHERE m.room_id = ? AND (m.created_at > ? OR (m.created_at = ? AND m.id > ?))
                 ORDER BY m.created_at ASC, m.id ASC LIMIT 200'
            );
            $query->execute([$roomId, $after, $after, $afterId]);
        } else {
            $query = db()->prepare(
                'SELECT m.id, m.body, m.created_at AS createdAt, u.id AS user_id, u.name AS user_name
                 FROM messages m JOIN users u ON u.id = m.user_id WHERE m.room_id = ?
                 ORDER BY m.created_at DESC, m.id DESC LIMIT 200'
            );
            $query->execute([$roomId]);
        }
        $messages = $query->fetchAll();
        if ($after === '' || $afterId === '') {
            $messages = array_reverse($messages);
        }
        $messages = array_map(static fn(array $m): array => [
            'id' => $m['id'], 'body' => $m['body'], 'createdAt' => $m['createdAt'],
            'user' => ['id' => $m['user_id'], 'name' => $m['user_name']],
        ], $messages);
        json_response(['messages' => $messages]);
    }
    if ($subresource === 'messages' && $method === 'POST') {
        require_csrf();
        if (!$membership || $membership['status'] !== 'ACTIVE') {
            json_response(['error' => 'Not a member'], 403);
        }
        $body = api_json_body();
        $text = clean_text($body['body'] ?? '', 2000);
        if ($text === '') {
            json_response(['error' => 'Message cannot be empty'], 400);
        }
        $id = api_id();
        $createdAt = utc_timestamp();
        db()->prepare('INSERT INTO messages(id, room_id, user_id, body, created_at) VALUES(?, ?, ?, ?, ?)')->execute([$id, $roomId, $user['id'], $text, $createdAt]);
        $query = db()->prepare('SELECT created_at FROM messages WHERE id = ?');
        $query->execute([$id]);
        json_response(['message' => ['id' => $id, 'body' => $text, 'createdAt' => $query->fetchColumn(), 'user' => ['id' => $user['id'], 'name' => $user['name']]]], 201);
    }

    if ($subresource === 'requests' && $method === 'GET') {
        if (!api_can_manage($room, $user['id'])) {
            json_response(['error' => 'Forbidden'], 403);
        }
        $query = db()->prepare(
            "SELECT rm.id, u.id AS user_id, u.name, u.email FROM room_members rm
             JOIN users u ON u.id = rm.user_id WHERE rm.room_id = ? AND rm.status = 'PENDING' ORDER BY rm.joined_at"
        );
        $query->execute([$roomId]);
        $requests = array_map(static fn(array $request): array => [
            'id' => $request['id'],
            'user' => ['id' => $request['user_id'], 'name' => $request['name'], 'email' => $request['email']],
        ], $query->fetchAll());
        json_response(['requests' => $requests]);
    }
    if ($subresource === 'requests' && $method === 'POST') {
        require_csrf();
        if (!api_can_manage($room, $user['id'])) {
            json_response(['error' => 'Forbidden'], 403);
        }
        $body = api_json_body();
        $targetId = clean_text($body['userId'] ?? '', 64);
        $action = clean_text($body['action'] ?? '', 10);
        if ($targetId === '' || !in_array($action, ['approve', 'deny'], true)) {
            json_response(['error' => 'userId and action required'], 400);
        }
        $target = api_membership($roomId, $targetId);
        if (!$target || $target['status'] !== 'PENDING') {
            json_response(['error' => 'No pending request from this user'], 404);
        }
        if ($action === 'approve') {
            $query = db()->prepare("SELECT COUNT(*) FROM room_members WHERE room_id = ? AND status = 'ACTIVE'");
            $query->execute([$roomId]);
            if ((int)$query->fetchColumn() >= (int)$room['max_members']) {
                json_response(['error' => 'Room is full'], 409);
            }
            db()->prepare("UPDATE room_members SET status = 'ACTIVE' WHERE id = ?")->execute([$target['id']]);
        } else {
            db()->prepare('DELETE FROM room_members WHERE id = ?')->execute([$target['id']]);
        }
        json_response(['ok' => true]);
    }

    if ($subresource === 'invite' && $method === 'POST') {
        require_csrf();
        if (!api_can_manage($room, $user['id'])) {
            json_response(['error' => 'Forbidden'], 403);
        }
        $email = strtolower(trim(clean_text(api_json_body()['email'] ?? '', 180)));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['error' => 'A valid email is required'], 400);
        }
        $existing = db()->prepare('SELECT id, code FROM room_invites WHERE room_id = ? AND email = ? COLLATE NOCASE');
        $existing->execute([$roomId, $email]);
        $invite = $existing->fetch();
        if ($invite) {
            db()->prepare('UPDATE room_invites SET invited_by_id = ? WHERE id = ?')->execute([$user['id'], $invite['id']]);
        } else {
            $invite = ['id' => api_id(), 'code' => bin2hex(random_bytes(20))];
            db()->prepare('INSERT INTO room_invites(id, room_id, email, code, invited_by_id) VALUES(?, ?, ?, ?, ?)')
                ->execute([$invite['id'], $roomId, $email, $invite['code'], $user['id']]);
        }
        $link = app_url() . '/rooms/' . rawurlencode($roomId) . '?code=' . rawurlencode($invite['code']);
        $emailed = false;
        try {
            send_transactional_email($email, 'You are invited: ' . $room['title'], "You have been invited to join the room '" . $room['title'] . "'.\nOpen this link to join: " . $link . ((bool)$room['is_private'] ? "\n\nThis is a private room. Keep this link to yourself." : ''));
            $emailed = true;
        } catch (Throwable $error) {
            error_log('Invite email failed: ' . $error->getMessage());
        }
        json_response(['ok' => true, 'emailSent' => $emailed, 'link' => $link]);
    }

    json_response(['error' => 'Not found'], 404);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$parts = array_values(array_filter(explode('/', trim($path, '/')), static fn(string $part): bool => $part !== ''));

try {
    if (($parts[0] ?? '') !== 'api') {
        json_response(['error' => 'Not found'], 404);
    }
    if (($parts[1] ?? '') === 'auth') {
        api_auth($method, $parts);
    }
    if (($parts[1] ?? '') === 'rooms') {
        api_rooms($method, $parts);
    }
    json_response(['error' => 'Not found'], 404);
} catch (Throwable $error) {
    error_log('API request failed: ' . $error);
    json_response(['error' => 'The request could not be completed. Please try again.'], 500);
}
