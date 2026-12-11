<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/mailer.php';

$data = request_data();
$action = $data['action'] ?? $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') require_csrf($data);
$pdo = db();

try {
    if ($action === 'register') {
        $name = clean_text((string)($data['name'] ?? ''), 80);
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            json_response(['ok' => false, 'message' => 'Enter your name, a valid email, and a password of at least 8 characters.'], 422);
        }

        $check = $pdo->prepare('SELECT id, is_verified FROM users WHERE email = ?');
        $check->execute([$email]);
        $existing = $check->fetch();
        if ($existing && (int)$existing['is_verified'] === 1) {
            json_response(['ok' => false, 'message' => 'This email already has an account. Please sign in.'], 409);
        }

        $pdo->beginTransaction();
        if ($existing) {
            $userId = (int)$existing['id'];
            $stmt = $pdo->prepare('UPDATE users SET name = ?, password_hash = ? WHERE id = ?');
            $stmt->execute([$name, password_hash($password, PASSWORD_DEFAULT), $userId]);
            $pdo->prepare('DELETE FROM otp_codes WHERE user_id = ?')->execute([$userId]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int)$pdo->lastInsertId();
        }

        $code = (string)random_int(100000, 999999);
        $otp = $pdo->prepare('INSERT INTO otp_codes (user_id, code_hash, expires_at, created_at) VALUES (?, ?, ?, ?)');
        $otp->execute([$userId, password_hash($code, PASSWORD_DEFAULT), time() + 600, time()]);
        $pdo->commit();

        $_SESSION['pending_user_id'] = $userId;
        $_SESSION['pending_email'] = $email;
        $_SESSION['show_otp_once'] = true;
        if (!send_otp_email($email, $name, $code)) {
            json_response(['ok' => false, 'message' => 'Your account was created, but the email could not be sent. Check SMTP settings in .env, then use Resend code.'], 500);
        }
        json_response(['ok' => true, 'message' => 'Verification code sent to your email.']);
    }

    if ($action === 'verify') {
        $userId = (int)($_SESSION['pending_user_id'] ?? 0);
        $code = trim((string)($data['code'] ?? ''));
        if (!$userId || !preg_match('/^\d{6}$/', $code)) {
            json_response(['ok' => false, 'message' => 'Enter the 6-digit code sent to your email.'], 422);
        }
        $stmt = $pdo->prepare('SELECT * FROM otp_codes WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1');
        $stmt->execute([$userId]);
        $otp = $stmt->fetch();
        if (!$otp || (int)$otp['expires_at'] < time() || !password_verify($code, $otp['code_hash'])) {
            json_response(['ok' => false, 'message' => 'The code is invalid or expired.'], 422);
        }
        $pdo->prepare('UPDATE users SET is_verified = 1 WHERE id = ?')->execute([$userId]);
        $pdo->prepare('DELETE FROM otp_codes WHERE user_id = ?')->execute([$userId]);
        $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        session_regenerate_id(true);
        $_SESSION['user'] = $stmt->fetch();
        $_SESSION['expires_at'] = time() + SESSION_DURATION;
        unset($_SESSION['pending_user_id'], $_SESSION['pending_email']);
        json_response(['ok' => true, 'message' => 'Email verified. Welcome to Hangout Hub!']);
    }

    if ($action === 'resend-otp') {
        $userId = (int)($_SESSION['pending_user_id'] ?? 0);
        if (!$userId) json_response(['ok' => false, 'message' => 'Start registration again.'], 400);
        $stmt = $pdo->prepare('SELECT name, email FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) json_response(['ok' => false, 'message' => 'Account not found.'], 404);
        $code = (string)random_int(100000, 999999);
        $pdo->prepare('DELETE FROM otp_codes WHERE user_id = ?')->execute([$userId]);
        $pdo->prepare('INSERT INTO otp_codes (user_id, code_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$userId, password_hash($code, PASSWORD_DEFAULT), time() + 600, time()]);
        if (!send_otp_email($user['email'], $user['name'], $code)) {
            json_response(['ok' => false, 'message' => 'Email could not be sent. Check your SMTP settings.'], 500);
        }
        json_response(['ok' => true, 'message' => 'A new code has been sent.']);
    }

    if ($action === 'login') {
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash, is_verified FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            json_response(['ok' => false, 'message' => 'Incorrect email or password.'], 401);
        }
        if (!(int)$user['is_verified']) {
            $_SESSION['pending_user_id'] = (int)$user['id'];
            $_SESSION['pending_email'] = $user['email'];
            json_response(['ok' => false, 'message' => 'Verify your email first. You can resend the code.', 'needs_verification' => true], 403);
        }
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email']];
        $_SESSION['expires_at'] = time() + SESSION_DURATION;
        json_response(['ok' => true, 'message' => 'Signed in successfully.']);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        json_response(['ok' => true, 'message' => 'Signed out.']);
    }

    $user = require_user();

    if ($action === 'create-room') {
        $name = clean_text((string)($data['name'] ?? ''), 80);
        $activity = clean_text((string)($data['activity'] ?? 'Other'), 40);
        $description = clean_text((string)($data['description'] ?? ''), 300);
        $private = !empty($data['is_private']) ? 1 : 0;
        if ($name === '') json_response(['ok' => false, 'message' => 'Room name is required.'], 422);
        $invite = strtoupper(bin2hex(random_bytes(4)));
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO rooms (owner_id, name, activity, description, is_private, invite_code) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$user['id'], $name, $activity, $description, $private, $invite]);
        $roomId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO room_members (room_id, user_id) VALUES (?, ?)')->execute([$roomId, $user['id']]);
        $pdo->commit();
        json_response(['ok' => true, 'message' => 'Room created.', 'invite_code' => $invite]);
    }

    if ($action === 'join-room') {
        $roomId = (int)($data['room_id'] ?? 0);
        $invite = strtoupper(trim((string)($data['invite_code'] ?? '')));
        $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ?');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();
        if (!$room) json_response(['ok' => false, 'message' => 'Room not found.'], 404);
        if ((int)$room['is_private'] === 1 && !hash_equals($room['invite_code'], $invite)) {
            json_response(['ok' => false, 'message' => 'This is a private room. Enter its invite code.'], 403);
        }
        $pdo->prepare('INSERT OR IGNORE INTO room_members (room_id, user_id) VALUES (?, ?)')->execute([$roomId, $user['id']]);
        json_response(['ok' => true, 'message' => 'You joined the room.']);
    }


    if ($action === 'join-by-code') {
        $invite = strtoupper(trim((string)($data['invite_code'] ?? '')));
        if ($invite === '') json_response(['ok' => false, 'message' => 'Enter an invite code.'], 422);
        $stmt = $pdo->prepare('SELECT * FROM rooms WHERE invite_code = ? AND is_private = 1');
        $stmt->execute([$invite]);
        $room = $stmt->fetch();
        if (!$room) json_response(['ok' => false, 'message' => 'Invalid private room invite code.'], 404);
        $pdo->prepare('INSERT OR IGNORE INTO room_members (room_id, user_id) VALUES (?, ?)')->execute([$room['id'], $user['id']]);
        json_response(['ok' => true, 'message' => 'You joined the private room.', 'room' => ['id' => (int)$room['id'], 'name' => $room['name']]]);
    }

    if ($action === 'messages') {
        $roomId = (int)($_GET['room_id'] ?? 0);
        $member = $pdo->prepare('SELECT 1 FROM room_members WHERE room_id = ? AND user_id = ?');
        $member->execute([$roomId, $user['id']]);
        if (!$member->fetchColumn()) json_response(['ok' => false, 'message' => 'Join this room to view its chat.'], 403);
        $stmt = $pdo->prepare('SELECT m.id, m.body, m.created_at, u.name FROM messages m JOIN users u ON u.id = m.user_id WHERE m.room_id = ? ORDER BY m.id DESC LIMIT 60');
        $stmt->execute([$roomId]);
        json_response(['ok' => true, 'messages' => array_reverse($stmt->fetchAll())]);
    }

    if ($action === 'send-message') {
        $roomId = (int)($data['room_id'] ?? 0);
        $body = clean_text((string)($data['body'] ?? ''), 1000);
        if ($body === '') json_response(['ok' => false, 'message' => 'Message cannot be empty.'], 422);
        $member = $pdo->prepare('SELECT 1 FROM room_members WHERE room_id = ? AND user_id = ?');
        $member->execute([$roomId, $user['id']]);
        if (!$member->fetchColumn()) json_response(['ok' => false, 'message' => 'Join this room first.'], 403);
        $pdo->prepare('INSERT INTO messages (room_id, user_id, body) VALUES (?, ?, ?)')->execute([$roomId, $user['id'], $body]);
        json_response(['ok' => true, 'message' => 'Message sent.']);
    }

    if ($action === 'rooms') {
        $stmt = $pdo->prepare('SELECT r.*, u.name AS owner_name, (SELECT COUNT(*) FROM room_members rm WHERE rm.room_id = r.id) AS member_count, EXISTS(SELECT 1 FROM room_members mine WHERE mine.room_id = r.id AND mine.user_id = ?) AS joined FROM rooms r JOIN users u ON u.id = r.owner_id WHERE r.is_private = 0 OR r.owner_id = ? OR EXISTS(SELECT 1 FROM room_members mine2 WHERE mine2.room_id = r.id AND mine2.user_id = ?) ORDER BY r.id DESC');
        $stmt->execute([$user['id'], $user['id'], $user['id']]);
        json_response(['ok' => true, 'rooms' => $stmt->fetchAll()]);
    }

    json_response(['ok' => false, 'message' => 'Unknown action.'], 404);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('API error: ' . $e->getMessage());
    json_response(['ok' => false, 'message' => 'Something went wrong. Check the PHP error log.'], 500);
}
