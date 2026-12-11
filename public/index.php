<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';
$user = current_user();
unset($_SESSION['pending_user_id'], $_SESSION['pending_email'], $_SESSION['show_otp_once']);
$csrf = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#11151d">
  <title><?= htmlspecialchars(env_value('APP_NAME', 'Hangout Hub')) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="ambient ambient-one"></div><div class="ambient ambient-two"></div>
<div class="site-shell">
  <header class="topbar">
    <a class="brand" href="/"><span class="brand-mark">h<span>.</span></span><span>hangout<span class="brand-light">hub</span></span></a>
    <?php if ($user): ?>
      <div class="user-area"><span class="online-dot"></span><span class="user-name"><?= htmlspecialchars($user['name']) ?></span><span id="sessionTimer" data-expires-at="<?= (int)$_SESSION['expires_at'] ?>">Session <strong>30:00</strong></span><button class="btn btn-quiet" id="logoutBtn">Log out <span aria-hidden="true">↗</span></button></div>
    <?php else: ?><div class="top-note"><span class="online-dot"></span> YOUR PEOPLE ARE ONE PLAN AWAY</div><?php endif; ?>
  </header>

  <?php if (!$user): ?>
    <main class="auth-layout">
      <section class="intro reveal">
        <div class="eyebrow"><span class="eyebrow-line"></span> LESS SCROLLING. MORE LIVING.</div>
        <h1>Your next<br>good memory<br><em>starts here.</em></h1>
        <p class="intro-copy">A little space for your people to turn “we should hang out” into an actual plan.</p>
        <div class="activity-cloud">
          <span class="float-chip chip-one">⚽ Match day</span>
          <span class="float-chip chip-two">☕ Coffee run</span>
          <span class="float-chip chip-three">🎮 Game night</span>
          <span class="float-chip chip-four">🌿 Outside?</span>
          <div class="orbit orbit-a"></div><div class="orbit orbit-b"></div>
          <div class="orbit-core"><span>✳</span><small>MAKE<br>IT HAPPEN</small></div>
        </div>
        <div class="intro-foot"><span>01 <i></i> CREATE A ROOM</span><span>02 <i></i> BRING YOUR CREW</span><span>03 <i></i> GO MAKE IT REAL</span></div>
      </section>

      <section class="auth-side reveal reveal-delay">
        <div class="auth-card">
          <div class="auth-card-top"><span class="tiny-label">YOUR CREW, YOUR SPACE</span><span class="sparkle">✳</span></div>
          <div class="tabs"><button class="tab active" data-tab="login">Sign in</button><button class="tab" data-tab="register">Create account <span class="tab-arrow">↗</span></button></div>
          <form id="loginForm" class="auth-form">
            <h2>Good to see you.</h2><p class="muted">Pick up where the group chat left off.</p>
            <label for="login-email">Email address</label><input id="login-email" type="email" name="email" placeholder="you@example.com" autocomplete="email" required>
            <label for="login-password">Password</label><input id="login-password" type="password" name="password" placeholder="Your password" autocomplete="current-password" required>
            <button class="btn btn-primary full" type="submit"><span>Let's get in</span><b>→</b></button>
          </form>
          <form id="registerForm" class="auth-form hidden">
            <h2>Find your people.</h2><p class="muted">Make an account. Start making plans. No email verification.</p>
            <label for="register-name">Your name</label><input id="register-name" name="name" maxlength="80" placeholder="What should we call you?" autocomplete="name" required>
            <label for="register-email">Email address</label><input id="register-email" type="email" name="email" placeholder="you@example.com" autocomplete="email" required>
            <label for="register-password">Create password</label><input id="register-password" type="password" name="password" minlength="8" placeholder="At least 8 characters" autocomplete="new-password" required>
            <button class="btn btn-primary full" type="submit"><span>Create my space</span><b>→</b></button>
          </form>
          <div id="notice" class="notice" role="status" aria-live="polite"></div>
          <div class="auth-bottom"><span class="lock-icon">⌑</span> Your account. Your community. Your call.</div>
        </div>
        <p class="auth-caption">GOOD PLANS DON'T PLAN THEMSELVES. <span>✳</span></p>
      </section>
    </main>
  <?php else: ?>
    <main class="dashboard">
      <section class="dash-heading reveal">
        <div><div class="eyebrow"><span class="eyebrow-line"></span> THE COMMUNITY BOARD</div><h1>What's the <em>move,</em><br><?= htmlspecialchars($user['name']) ?>?</h1><p class="muted">Your people are here. Make something happen.</p></div>
        <button class="btn btn-primary create-trigger" id="openCreate"><span class="plus">＋</span> Start a plan</button>
      </section>
      <section class="quick-grid reveal" aria-label="Activities">
        <article class="quick-card football"><div class="quick-card-top"><span class="quick-icon">⚽</span><span class="card-index">01 / MOVE</span></div><h3>Football</h3><p>Pick a side. Find your five.</p><span class="card-scribble">↗</span></article>
        <article class="quick-card gaming"><div class="quick-card-top"><span class="quick-icon">🎮</span><span class="card-index">02 / PLAY</span></div><h3>Gaming</h3><p>Squad up and run it.</p><span class="card-scribble">↗</span></article>
        <article class="quick-card coffee"><div class="quick-card-top"><span class="quick-icon">☕</span><span class="card-index">03 / TALK</span></div><h3>Coffee</h3><p>One cup. A hundred topics.</p><span class="card-scribble">↗</span></article>
        <article class="quick-card picnic"><div class="quick-card-top"><span class="quick-icon">🌿</span><span class="card-index">04 / RESET</span></div><h3>Picnic</h3><p>Touch grass. Bring friends.</p><span class="card-scribble">↗</span></article>
      </section>
      <section class="rooms-section reveal">
        <div class="section-heading"><div><div class="eyebrow"><span class="eyebrow-line"></span> WHERE IT ALL HAPPENS</div><h2>Open rooms<span class="heading-period">.</span></h2></div><button class="text-button" id="refreshRooms">Refresh <span>↻</span></button></div>
        <div id="roomGrid" class="room-grid"><p class="muted loading-copy">Finding your rooms...</p></div>
      </section>
      <section class="join-private reveal"><div class="join-copy"><span class="join-icon">⌁</span><div><h3>Got a secret invite?</h3><p class="muted">Drop the code your friend sent you and join their room.</p></div></div><form id="joinForm"><input name="invite_code" placeholder="ENTER 8-CHARACTER CODE" maxlength="8" aria-label="Private invite code" required><button class="btn btn-dark" type="submit">Join room <span>→</span></button></form></section>
      <section id="chatPanel" class="chat-panel hidden">
        <div class="section-heading"><div><div class="eyebrow"><span class="eyebrow-line"></span> ROOM CONVERSATION</div><h2 id="chatTitle">Chat<span class="heading-period">.</span></h2></div><button class="text-button" id="closeChat">Close ×</button></div>
        <div id="messages" class="messages"></div>
        <form id="messageForm" class="message-form"><input name="body" maxlength="1000" placeholder="Say something to the group..." aria-label="Message" required><button class="btn btn-primary" type="submit">Send <span>→</span></button></form>
      </section>
    </main>
  <?php endif; ?>
  <footer><span class="footer-brand">h.</span><span>HANGOUT HUB</span><span class="footer-separator">/</span><span>MAKE ROOM FOR REAL LIFE.</span><span class="footer-right">BUILT FOR THE IN-BETWEEN MOMENTS ✳</span></footer>
</div>

<div class="modal hidden" id="createModal" role="dialog" aria-modal="true" aria-labelledby="createTitle">
  <div class="modal-card">
    <button class="modal-close" id="closeCreate" aria-label="Close">×</button>
    <div class="eyebrow"><span class="eyebrow-line"></span> START SOMETHING</div><h2 id="createTitle">Make a plan<span class="heading-period">.</span></h2><p class="muted modal-intro">Give your people a reason to show up.</p>
    <form id="createForm">
      <label for="room-name">Room name</label><input id="room-name" name="name" maxlength="80" placeholder="Sunday 5v5 football" required>
      <label for="room-activity">The vibe</label><select id="room-activity" name="activity"><option>Football</option><option>Gaming</option><option>Coffee</option><option>Picnic</option><option>Study</option><option>Other</option></select>
      <label for="room-description">A few details</label><textarea id="room-description" name="description" maxlength="300" placeholder="Where, when, who's in..."></textarea>
      <label class="check-row"><input type="checkbox" name="is_private" value="1"><span>Keep this room private</span></label>
      <button class="btn btn-primary full" type="submit"><span>Create room</span><b>→</b></button>
    </form>
    <div id="inviteResult" class="invite-result hidden"></div>
  </div>
</div>
<script>window.HH_CSRF = <?= json_encode($csrf) ?>;</script>
<script src="assets/app.js"></script>
</body>
</html>
