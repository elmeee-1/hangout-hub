<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/bootstrap.php';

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

        $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $check->execute([$email]);
        if ($check->fetch()) {
            json_response(['ok' => false, 'message' => 'This email already has an account. Please sign in.'], 409);
        }

        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, is_verified) VALUES (?, ?, ?, 1)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $userId = (int)$pdo->lastInsertId();

        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $userId, 'name' => $name, 'email' => $email];
        $_SESSION['expires_at'] = time() + SESSION_DURATION;
        unset($_SESSION['pending_user_id'], $_SESSION['pending_email'], $_SESSION['show_otp_once']);
        json_response(['ok' => true, 'message' => 'Account created. Welcome to Hangout Hub!']);
    }

    if ($action === 'login') {
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            json_response(['ok' => false, 'message' => 'Incorrect email or password.'], 401);
        }
        session_regenerate_id(true);
        unset($_SESSION['pending_user_id'], $_SESSION['pending_email'], $_SESSION['show_otp_once']);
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
        json_response(['ok' => true, 'message' => 'Room created.', 'invite_code' => $invite, 'room_id' => $roomId]);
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
        $stmt = $pdo->prepare('SELECT m.id, m.user_id, m.body, m.created_at, u.name FROM messages m JOIN users u ON u.id = m.user_id WHERE m.room_id = ? ORDER BY m.id DESC LIMIT 60');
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

    if ($action === 'ideas') {
        $stmt = $pdo->prepare('SELECT i.id, i.title, i.description, i.activity, i.created_at, u.name AS author_name, COUNT(v.user_id) AS vote_count, EXISTS(SELECT 1 FROM idea_votes mine WHERE mine.idea_id = i.id AND mine.user_id = ?) AS voted FROM ideas i JOIN users u ON u.id = i.user_id LEFT JOIN idea_votes v ON v.idea_id = i.id GROUP BY i.id ORDER BY vote_count DESC, i.id DESC');
        $stmt->execute([$user['id']]);
        json_response(['ok' => true, 'ideas' => $stmt->fetchAll()]);
    }

    if ($action === 'create-idea') {
        $title = clean_text((string)($data['title'] ?? ''), 80);
        $description = clean_text((string)($data['description'] ?? ''), 240);
        $activity = clean_text((string)($data['activity'] ?? 'Other'), 40);
        if ($title === '') json_response(['ok' => false, 'message' => 'Add a title for your idea.'], 422);
        $stmt = $pdo->prepare('INSERT INTO ideas (user_id, title, description, activity) VALUES (?, ?, ?, ?)');
        $stmt->execute([$user['id'], $title, $description, $activity]);
        json_response(['ok' => true, 'message' => 'Your idea is live.', 'idea_id' => (int)$pdo->lastInsertId()]);
    }

    if ($action === 'vote-idea') {
        $ideaId = (int)($data['idea_id'] ?? 0);
        $exists = $pdo->prepare('SELECT 1 FROM ideas WHERE id = ?');
        $exists->execute([$ideaId]);
        if (!$exists->fetchColumn()) json_response(['ok' => false, 'message' => 'This idea is no longer available.'], 404);
        $vote = $pdo->prepare('SELECT 1 FROM idea_votes WHERE idea_id = ? AND user_id = ?');
        $vote->execute([$ideaId, $user['id']]);
        if ($vote->fetchColumn()) {
            $pdo->prepare('DELETE FROM idea_votes WHERE idea_id = ? AND user_id = ?')->execute([$ideaId, $user['id']]);
            $voted = false;
        } else {
            $pdo->prepare('INSERT INTO idea_votes (idea_id, user_id) VALUES (?, ?)')->execute([$ideaId, $user['id']]);
            $voted = true;
        }
        json_response(['ok' => true, 'voted' => $voted]);
    }

    json_response(['ok' => false, 'message' => 'Unknown action.'], 404);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('API error: ' . $e->getMessage());
    json_response(['ok' => false, 'message' => 'Something went wrong. Check the PHP error log.'], 500);
}
