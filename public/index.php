<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';
$user = current_user();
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
    <a class="brand" href="/" aria-label="Hangout Hub home"><span class="brand-mark">H</span> Hangout Hub <span class="brand-balloon" aria-hidden="true">🎈</span></a>
    <?php if ($user): ?>
      <nav class="main-nav" aria-label="Main navigation">
        <button class="nav-link active" type="button" data-view="home">Home</button>
        <button class="nav-link" type="button" data-view="rooms">Rooms</button>
        <button class="nav-link" type="button" data-view="ideas">Ideas</button>
        <button class="nav-link" type="button" data-view="chat">Chat</button>
      </nav>
      <div class="user-area">
        <span class="user-name"><?= htmlspecialchars($user['name']) ?></span>
        <span id="sessionTimer" data-expires-at="<?= (int)$_SESSION['expires_at'] ?>">Session <strong>30:00</strong></span>
        <button class="btn btn-quiet" id="logoutBtn" type="button">Log out</button>
      </div>
    <?php else: ?>
      <span class="top-note">Your people. Your plans.</span>
    <?php endif; ?>
  </header>

  <?php if (!$user): ?>
    <main class="auth-layout">
      <section class="intro">
        <div class="eyebrow">MAKE TIME FOR YOUR PEOPLE</div>
        <h1>Find your people.<br><em>Pick a plan.</em></h1>
        <p>Join a room that’s open right now, or share an idea and see who’s in. Every room has live chat you can make your own.</p>
        <div class="feature-row"><span>01 / Find your room</span><span>02 / Share an idea</span><span>03 / Make it happen</span></div>
      </section>
      <section class="auth-card">
        <div class="tabs"><button class="tab active" data-tab="login" type="button">Sign in</button><button class="tab" data-tab="register" type="button">Create account</button></div>
        <form id="loginForm" class="auth-form">
          <h2>Welcome back</h2><p class="muted">Sign in to pick up where your group left off.</p>
          <label for="loginEmail">Email</label><input id="loginEmail" type="email" name="email" placeholder="you@example.com" required>
          <label for="loginPassword">Password</label><input id="loginPassword" type="password" name="password" placeholder="Your password" required>
          <button class="btn btn-primary full" type="submit">Sign in</button>
        </form>
        <form id="registerForm" class="auth-form hidden">
          <h2>Make it official</h2><p class="muted">Create an account and bring your people together.</p>
          <label for="registerName">Your name</label><input id="registerName" name="name" maxlength="80" placeholder="Your name" required>
          <label for="registerEmail">Email</label><input id="registerEmail" type="email" name="email" placeholder="you@example.com" required>
          <label for="registerPassword">Password</label><input id="registerPassword" type="password" name="password" minlength="8" placeholder="At least 8 characters" required>
          <button class="btn btn-primary full" type="submit">Create account</button>
        </form>
        <div id="notice" class="notice" role="status"></div>
      </section>
    </main>
  <?php else: ?>
    <main class="app-main">
      <section class="page-view active" data-page="home">
        <div class="home-hero">
          <div class="hero-copy">
            <div class="eyebrow">MAKE TIME FOR YOUR PEOPLE</div>
            <h1>Find your people.<br>Pick a plan.</h1>
            <p>Join a room that’s open right now, or drop an idea and see who’s in. Every room has live chat you can decorate your way.</p>
            <div class="hero-actions"><button class="btn btn-primary" type="button" data-open-view="rooms">Browse open rooms</button><button class="btn btn-outline" type="button" data-open-view="ideas">Share an idea</button></div>
          </div>
          <div class="hero-art" aria-hidden="true">
            <article class="float-card float-card-one"><span class="category category-games">Games</span><strong>🎲 Board game night</strong><small>4 of 8 seats taken</small></article>
            <article class="float-card float-card-two"><span class="category category-chill">Chill</span><strong>🎧 Lo-fi lounge</strong><small>11 people here</small></article>
            <article class="float-card float-card-three"><span class="category category-make">Make things</span><strong>🍜 Cook-along</strong><small>Starts in 20 min</small></article>
          </div>
        </div>
        <section class="content-section">
          <div class="section-heading"><div><div class="eyebrow">JUMP INTO THE FUN</div><h2>Happening now</h2></div><button class="text-button" type="button" data-open-view="rooms">See all rooms <span aria-hidden="true">→</span></button></div>
          <div id="homeRooms" class="room-grid"><p class="muted">Loading rooms...</p></div>
        </section>
        <section class="home-bottom">
          <div><span class="home-bottom-icon">💡</span><h2>Got a plan in mind?</h2><p>Share it with the community and let everyone vote.</p></div>
          <button class="btn btn-primary" type="button" data-open-view="ideas">Explore ideas</button>
        </section>
      </section>

      <section class="page-view" data-page="rooms">
        <div class="page-heading"><div class="eyebrow">FIND YOUR PEOPLE</div><h1>Open rooms</h1><p>Pick a room and join the conversation.</p></div>
        <div class="room-toolbar">
          <div class="filter-row" role="group" aria-label="Filter rooms">
            <button type="button" class="filter-chip active" data-room-filter="All">All</button>
            <button type="button" class="filter-chip" data-room-filter="Games">Games</button>
            <button type="button" class="filter-chip" data-room-filter="Chill">Chill</button>
            <button type="button" class="filter-chip" data-room-filter="Make things">Make things</button>
            <button type="button" class="filter-chip" data-room-filter="Outdoors">Outdoors</button>
          </div>
          <form id="roomCreateForm" class="inline-create-form">
            <label class="sr-only" for="roomName">Name your room</label><input id="roomName" name="name" maxlength="80" placeholder="Name your own room" required>
            <label class="sr-only" for="roomActivity">Room category</label><select id="roomActivity" name="activity"><option>Games</option><option>Chill</option><option>Make things</option><option>Outdoors</option><option>Other</option></select>
            <button class="btn btn-primary" type="submit">Create room</button>
            <details class="room-options"><summary>More options</summary><label class="sr-only" for="roomDescription">Room details</label><input id="roomDescription" name="description" maxlength="300" placeholder="Add a few details (optional)"><label class="private-toggle"><input type="checkbox" name="is_private"> Private room</label></details>
          </form>
        </div>
        <div id="roomNotice" class="notice" role="status"></div>
        <div id="roomGrid" class="room-grid"><p class="muted">Loading rooms...</p></div>
        <section class="join-private"><div><h2>Have a private invite code?</h2><p>Enter the code shared by the room owner.</p></div><form id="joinForm"><label class="sr-only" for="inviteCode">Invite code</label><input id="inviteCode" name="invite_code" placeholder="8-character code" maxlength="8" required><button class="btn btn-primary" type="submit">Join private room</button></form></section>
      </section>

      <section class="page-view" data-page="ideas">
        <div class="page-heading"><div class="eyebrow">MAKE A PLAN TOGETHER</div><h1>Activity ideas</h1><p>Vote for what you’d show up to. Top ideas become rooms.</p></div>
        <form id="ideaForm" class="idea-form">
          <label class="sr-only" for="ideaTitle">Your idea</label><input id="ideaTitle" name="title" maxlength="80" placeholder="Your idea, in a few words" required>
          <label class="sr-only" for="ideaDescription">What would you do?</label><input id="ideaDescription" name="description" maxlength="240" placeholder="What would we do?">
          <label class="sr-only" for="ideaActivity">Idea category</label><select id="ideaActivity" name="activity"><option>Games</option><option>Chill</option><option>Make things</option><option>Outdoors</option><option>Other</option></select>
          <button class="btn btn-primary" type="submit">Post idea</button>
        </form>
        <div id="ideaNotice" class="notice" role="status"></div>
        <div id="ideaGrid" class="idea-grid"><p class="muted">Loading ideas...</p></div>
      </section>

      <section class="page-view" data-page="chat">
        <div class="page-heading chat-page-heading"><div><div class="eyebrow">YOUR ROOMS, YOUR PEOPLE</div><h1>Room chat</h1><p>Pick a room to catch up with everyone inside.</p></div></div>
        <div class="chat-layout">
          <aside class="chat-room-list"><h2>Your rooms</h2><div id="joinedRooms"><p class="muted">Loading your rooms...</p></div></aside>
          <section id="chatEmpty" class="chat-empty"><span aria-hidden="true">💬</span><h2>Your next great conversation starts here.</h2><p>Join or create a room, then open its chat to talk with the people in it.</p><button class="btn btn-primary" type="button" data-open-view="rooms">Explore rooms</button></section>
          <section id="chatWorkspace" class="chat-workspace hidden">
            <div class="chat-title"><div><div class="eyebrow">ROOM CONVERSATION</div><h2 id="chatTitle">Room chat</h2></div><span class="live-indicator"><i></i> Live</span></div>
            <div class="chat-main">
              <div class="chat-conversation">
                <div id="messages" class="messages" aria-live="polite"></div>
                <form id="messageForm" class="message-form"><label class="sr-only" for="messageBody">Your message</label><input id="messageBody" name="body" maxlength="1000" placeholder="Say something nice" autocomplete="off" required><button class="btn btn-primary" type="submit">Send</button></form>
              </div>
              <aside class="chat-customizer">
                <h3>Chat background</h3>
                <label>Presets</label>
                <div class="swatch-row">
                  <button type="button" class="color-swatch preset-one" data-preset="#b96fae" aria-label="Pink and purple preset"></button>
                  <button type="button" class="color-swatch preset-two" data-preset="#63b8d5" aria-label="Blue preset"></button>
                  <button type="button" class="color-swatch preset-three" data-preset="#f29a70" aria-label="Sunset preset"></button>
                  <button type="button" class="color-swatch preset-four" data-preset="#302354" aria-label="Dark purple preset"></button>
                  <button type="button" class="color-swatch preset-five" data-preset="#ffe0bf" aria-label="Warm cream preset"></button>
                  <button type="button" class="color-swatch preset-six" data-preset="#137a68" aria-label="Green preset"></button>
                </div>
                <label for="myBubbleColor">Your colors</label>
                <div class="custom-colors"><input id="myBubbleColor" type="color" value="#819cf4" aria-label="Your message color"><input id="theirBubbleColor" type="color" value="#f264a0" aria-label="Other messages color"></div>
                <label>Pattern</label>
                <div class="pattern-row">
                  <button type="button" class="filter-chip active" data-pattern="none">none</button>
                  <button type="button" class="filter-chip" data-pattern="dots">dots</button>
                  <button type="button" class="filter-chip" data-pattern="grid">grid</button>
                  <button type="button" class="filter-chip" data-pattern="stripes">stripes</button>
                </div>
                <label for="chatDim">Dim for readability</label><input id="chatDim" type="range" min="0" max="70" value="10">
                <label for="chatImage">Your own image</label><input id="chatImage" type="file" accept="image/*">
                <button class="filter-chip reset-theme" id="resetTheme" type="button">Reset</button>
              </aside>
            </div>
          </section>
        </div>
      </section>
    </main>
  <?php endif; ?>
  <footer>HANGOUT HUB <span>·</span> Make room for real life.</footer>
</div>
<script>window.HH_CSRF = <?= json_encode($csrf) ?>; window.HH_USER_ID = <?= json_encode($user ? (int)$user['id'] : null) ?>;</script>
<script src="assets/app.js"></script>
</body>
</html>
