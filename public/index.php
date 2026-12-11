<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';
$user = current_user();
$pendingEmail = $_SESSION['pending_email'] ?? '';
$showVerification = false;

// Show the OTP screen only once after registration.
// If the user reloads while waiting, clear the pending step and return home.
if ($pendingEmail !== '') {
    if (!empty($_SESSION['show_otp_once'])) {
        $showVerification = true;
        unset($_SESSION['show_otp_once']);
    } else {
        unset($_SESSION['pending_user_id'], $_SESSION['pending_email']);
        $pendingEmail = '';
    }
}
$csrf = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars(env_value('APP_NAME', 'Hangout Hub')) ?></title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="site-shell">
  <header class="topbar">
    <a class="brand" href="/"><span class="brand-mark">H</span> Hangout Hub</a>
    <?php if ($user): ?>
      <div class="user-area"><span><?= htmlspecialchars($user['name']) ?></span><span id="sessionTimer" data-expires-at="<?= (int)$_SESSION['expires_at'] ?>">Session ends in <strong>30:00</strong></span><button class="btn btn-quiet" id="logoutBtn">Log out</button></div>
    <?php else: ?><span class="top-note">Your people. Your plans.</span><?php endif; ?>
  </header>

  <?php if (!$user): ?>
    <main class="auth-layout">
      <section class="intro">
        <div class="eyebrow">MAKE TIME FOR YOUR PEOPLE</div>
        <h1>Good plans start<br><em>with a room.</em></h1>
        <p>Create a space for football, gaming, coffee, picnics and whatever your group feels like doing.</p>
        <div class="feature-row"><span>01 / Create a room</span><span>02 / Invite your people</span><span>03 / Make it happen</span></div>
      </section>
      <section class="auth-card">
        <?php if ($showVerification): ?>
          <div id="verifyPanel">
            <div class="eyebrow">ONE LAST STEP</div><h2>Check your email</h2>
            <p class="muted">We sent a 6-digit code to <strong><?= htmlspecialchars($pendingEmail) ?></strong>.</p>
            <form id="verifyForm">
              <label>Verification code</label><input name="code" inputmode="numeric" maxlength="6" placeholder="000000" required>
              <button class="btn btn-primary full" type="submit">Verify email</button>
            </form>
            <button class="text-button" id="resendBtn">Resend code</button>
          </div>
        <?php else: ?>
          <div class="tabs"><button class="tab active" data-tab="login">Sign in</button><button class="tab" data-tab="register">Create account</button></div>
          <form id="loginForm" class="auth-form">
            <h2>Welcome back</h2><p class="muted">Sign in to pick up where your group left off.</p>
            <label>Email</label><input type="email" name="email" placeholder="you@example.com" required>
            <label>Password</label><input type="password" name="password" placeholder="Your password" required>
            <button class="btn btn-primary full" type="submit">Sign in</button>
          </form>
          <form id="registerForm" class="auth-form hidden">
            <h2>Make it official</h2><p class="muted">Create your account and bring your people together.</p>
            <label>Your name</label><input name="name" maxlength="80" placeholder="Your name" required>
            <label>Email</label><input type="email" name="email" placeholder="you@example.com" required>
            <label>Password</label><input type="password" name="password" minlength="8" placeholder="At least 8 characters" required>
            <button class="btn btn-primary full" type="submit">Create account</button>
          </form>
        <?php endif; ?>
        <div id="notice" class="notice" role="status"></div>
      </section>
    </main>
  <?php else: ?>
    <main class="dashboard">
      <section class="dash-heading"><div><div class="eyebrow">YOUR COMMUNITY</div><h1>What are we <em>doing?</em></h1><p class="muted">Find a plan or start one of your own.</p></div><button class="btn btn-primary" id="openCreate">+ Create a room</button></section>
      <section class="quick-grid">
        <article class="quick-card"><span class="quick-icon">⚽</span><h3>Football</h3><p>5v5, 7v7 and match plans.</p></article>
        <article class="quick-card"><span class="quick-icon">🎮</span><h3>Gaming</h3><p>Find your squad and play.</p></article>
        <article class="quick-card"><span class="quick-icon">☕</span><h3>Coffee break</h3><p>Small plans, good talks.</p></article>
        <article class="quick-card"><span class="quick-icon">🌿</span><h3>Picnic</h3><p>Get outside together.</p></article>
      </section>
      <section class="rooms-section">
        <div class="section-heading"><div><div class="eyebrow">THE GROUP CHAT STARTS HERE</div><h2>Open rooms</h2></div><button class="text-button" id="refreshRooms">Refresh ↻</button></div>
        <div id="roomGrid" class="room-grid"><p class="muted">Loading rooms...</p></div>
      </section>
      <section class="join-private"><div><h3>Have a private invite code?</h3><p class="muted">Enter the code shared by the room owner.</p></div><form id="joinForm"><input name="invite_code" placeholder="8-character code" maxlength="8" required><button class="btn btn-dark" type="submit">Join private room</button></form></section>
      <section id="chatPanel" class="chat-panel hidden">
        <div class="section-heading"><div><div class="eyebrow">ROOM CONVERSATION</div><h2 id="chatTitle">Chat</h2></div><button class="text-button" id="closeChat">Close ×</button></div>
        <div id="messages" class="messages"></div>
        <form id="messageForm" class="message-form"><input name="body" maxlength="1000" placeholder="Write a message..." required><button class="btn btn-primary">Send</button></form>
      </section>
    </main>
  <?php endif; ?>
  <footer>HANGOUT HUB <span>·</span> Make room for real life.</footer>
</div>

<div class="modal hidden" id="createModal">
  <div class="modal-card">
    <button class="modal-close" id="closeCreate">×</button>
    <div class="eyebrow">START SOMETHING</div><h2>Create a room</h2>
    <form id="createForm">
      <label>Room name</label><input name="name" maxlength="80" placeholder="Sunday 5v5 football" required>
      <label>Activity</label><select name="activity"><option>Football</option><option>Gaming</option><option>Coffee</option><option>Picnic</option><option>Study</option><option>Other</option></select>
      <label>Description</label><textarea name="description" maxlength="300" placeholder="Add a few details..."></textarea>
      <label class="check-row"><input type="checkbox" name="is_private" value="1"> Make this room private</label>
      <button class="btn btn-primary full" type="submit">Create room</button>
    </form>
    <div id="inviteResult" class="invite-result hidden"></div>
  </div>
</div>
<script>window.HH_CSRF = <?= json_encode($csrf) ?>;</script>
<script src="assets/app.js"></script>
</body>
</html>
