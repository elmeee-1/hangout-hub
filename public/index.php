<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$page = trim($path, '/');
$knownPages = ['', 'ideas', 'login', 'register', 'rooms'];
$roomId = '';
if (preg_match('#^rooms/([a-f0-9]{32})$#', $page, $matches)) {
    $roomId = $matches[1];
    $page = 'room';
}
if (!in_array($page, $knownPages, true) && $page !== 'room') {
    http_response_code(404);
    $page = 'not-found';
}

$templates = room_templates();
$whatsappAvailable = whatsapp_available();
$defaultOtpChannel = default_otp_channel();
$user = current_user();
$pageTitles = [
    '' => 'Plan hangouts with your faculty, minus the group-chat chaos.',
    'ideas' => 'Hangout ideas and suggestions',
    'login' => 'Log in',
    'register' => 'Create your account',
    'rooms' => 'Rooms',
    'room' => 'Room',
    'not-found' => 'Page not found',
];
$title = $pageTitles[$page] ?? 'Hangout Hub';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
    <meta name="description" content="Organize football, gaming, picnics, coffee and more with your friends and faculty.">
    <title><?= h($title) ?> · Hangout Hub</title>
    <link rel="stylesheet" href="/assets/app.css">
    <script defer src="/assets/app.js"></script>
</head>
<body data-page="<?= h($page) ?>" data-room-id="<?= h($roomId) ?>">
    <header class="site-header">
        <nav class="nav container" aria-label="Main navigation">
            <a class="brand" href="/">🤝 <span>Hangout Hub</span></a>
            <div class="nav-links">
                <a href="/rooms">Rooms</a>
                <a href="/ideas">Ideas</a>
                <span id="guest-links">
                    <a href="/login">Log in</a>
                    <a class="button button-small" href="/register">Create account</a>
                </span>
                <span id="member-links" hidden>
                    <span id="nav-user" class="nav-user"></span>
                    <button id="logout-button" class="button button-small button-outline" type="button">Log out</button>
                </span>
            </div>
        </nav>
    </header>

    <main class="container main-content">
        <?php if ($page === ''): ?>
            <section class="hero">
                <p class="eyebrow">Good plans, better company</p>
                <h1>Plan hangouts with your faculty, minus the group-chat chaos.</h1>
                <p class="hero-copy">One place for football matches, gaming nights at the cybercafé, Montazah picnics, coffee breaks and everything in between. Create a room, invite your people, keep it private if you want.</p>
                <div class="button-row">
                    <a class="button" href="/register">Create your account</a>
                    <a class="button button-outline" href="/rooms">Browse rooms</a>
                </div>
            </section>
            <section class="section">
                <h2>Ready-made hangout ideas</h2>
                <div class="grid template-grid">
                    <?php foreach ($templates as $key => $template): ?>
                        <a class="card idea-card" href="<?= h('/rooms?create=1&template=' . rawurlencode($key)) ?>">
                            <div class="template-emoji" aria-hidden="true"><?= h($template['emoji']) ?></div>
                            <h3><?= h($template['title']) ?></h3>
                            <p class="muted"><?= h($template['tagline']) ?></p>
                            <p><?= h($template['description']) ?></p>
                            <p class="idea-best-for"><strong>Best for:</strong> <?= h($template['best_for']) ?></p>
                            <div class="tags">
                                <?php foreach ($template['tags'] as $tag): ?><span class="tag"><?= h($tag) ?></span><?php endforeach; ?>
                                <?php if ($template['private']): ?><span class="tag tag-green">private by default</span><?php endif; ?>
                            </div>
                            <span class="idea-action">Plan this hangout →</span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <p class="ideas-more"><a href="/ideas">See all ideas and planning suggestions →</a></p>
            </section>
            <section class="grid feature-grid">
                <article class="card"><span class="feature-emoji">🔒</span><div><h3>Privacy first</h3><p>Private rooms are invisible to anyone who is not invited or a member.</p></div></article>
                <article class="card"><span class="feature-emoji">✉️</span><div><h3>Verified accounts</h3><p>Confirm your account with a six-digit code sent by email or WhatsApp.</p></div></article>
                <article class="card"><span class="feature-emoji">💬</span><div><h3>Room chat</h3><p>Keep plans, lineups and shopping lists together in each room.</p></div></article>
                <article class="card"><span class="feature-emoji">🎟️</span><div><h3>Invites & requests</h3><p>Share a private invite link or approve classmates who ask to join.</p></div></article>
            </section>
        <?php elseif ($page === 'ideas'): ?>
            <section class="hero ideas-hero">
                <p class="eyebrow">Pick an idea, make a plan</p>
                <h1>Hangout ideas and suggestions</h1>
                <p class="hero-copy">Not sure what to organize? Browse a few ready-to-go plans, get practical suggestions, then start a room with that idea already selected.</p>
            </section>
            <section class="grid ideas-grid">
                <?php foreach ($templates as $key => $template): ?>
                    <article class="card idea-detail-card">
                        <div class="template-emoji" aria-hidden="true"><?= h($template['emoji']) ?></div>
                        <h2><?= h($template['title']) ?></h2>
                        <p class="muted"><?= h($template['tagline']) ?></p>
                        <p><?= h($template['description']) ?></p>
                        <p class="idea-best-for"><strong>Best for:</strong> <?= h($template['best_for']) ?></p>
                        <h3>Quick suggestions</h3>
                        <ul class="suggestion-list">
                            <?php foreach ($template['suggestions'] as $suggestion): ?><li><?= h($suggestion) ?></li><?php endforeach; ?>
                        </ul>
                        <div class="idea-card-footer">
                            <span class="muted">Up to <?= (int)$template['capacity'] ?> people<?= $template['private'] ? ' · private by default' : '' ?></span>
                            <a class="button" href="<?= h('/rooms?create=1&template=' . rawurlencode($key)) ?>">Plan this hangout</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php elseif ($page === 'login'): ?>
            <section class="card auth-card">
                <h1>Log in</h1>
                <form id="login-form" class="stack">
                    <label>Email<input name="email" type="email" autocomplete="email" required></label>
                    <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
                    <p class="form-error" id="login-error" role="alert"></p>
                    <button class="button button-wide" type="submit">Log in</button>
                </form>
            </section>
        <?php elseif ($page === 'register'): ?>
            <section class="card auth-card">
                <div id="register-step">
                    <h1>Create your account</h1>
                    <form id="register-form" class="stack">
                        <label>Name<input name="name" autocomplete="name" minlength="2" maxlength="80" required placeholder="Your name"></label>
                        <label>Email<input name="email" type="email" autocomplete="email" maxlength="180" required placeholder="you@example.com"></label>
                        <label>Password<input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="120" required placeholder="At least 8 characters"></label>
                        <label>Phone <span class="muted">(optional)</span><input name="phone" type="tel" autocomplete="tel" maxlength="20" placeholder="+212..."></label>
                        <fieldset class="channel-select">
                            <legend>Verification code by</legend>
                            <label><input type="radio" name="channel" value="EMAIL" <?= $defaultOtpChannel === 'EMAIL' ? 'checked' : '' ?>> ✉️ Email (recommended)</label>
                            <label>
                                <input type="radio" name="channel" value="WHATSAPP" <?= $defaultOtpChannel === 'WHATSAPP' ? 'checked' : '' ?> <?= $whatsappAvailable ? '' : 'disabled' ?>>
                                💬 WhatsApp
                                <?php if (!$whatsappAvailable): ?><span class="muted">(configure Twilio first)</span><?php endif; ?>
                            </label>
                        </fieldset>
                        <p class="form-error" id="register-error" role="alert"></p>
                        <button class="button button-wide" type="submit">Sign up</button>
                    </form>
                </div>
                <div id="verify-step" hidden>
                    <h1 id="verify-heading">Check your inbox</h1>
                    <p class="muted">We sent a six-digit code to <strong id="verify-email"></strong>. It expires in 10 minutes.</p>
                    <form id="verify-form" class="stack">
                        <label>Verification code<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required class="otp-input" placeholder="000000"></label>
                        <p class="form-error" id="verify-error" role="alert"></p>
                        <button class="button button-wide" type="submit">Verify and log in</button>
                        <button class="text-button" type="button" id="resend-button">Resend code</button>
                    </form>
                </div>
            </section>
        <?php elseif ($page === 'rooms'): ?>
            <section class="stack">
                <div class="tabs" role="tablist">
                    <button class="tab active" type="button" data-tab="public">Public rooms</button>
                    <button class="tab" type="button" data-tab="mine">My rooms</button>
                    <button class="tab" type="button" data-tab="create">+ New room</button>
                </div>
                <p class="form-error" id="rooms-error" role="alert"></p>
                <section id="room-list" class="grid room-grid"></section>
                <section id="empty-rooms" class="empty-state" hidden>Nothing here yet. Create the first room!</section>
                <p id="rooms-loading" class="muted">Loading rooms…</p>
                <form id="create-room-form" class="card create-form" hidden>
                    <h1>Create a room</h1>
                    <label>Activity type<select name="templateKey" id="template-select">
                        <?php foreach ($templates as $key => $template): ?>
                            <option value="<?= h($key) ?>"><?= h($template['emoji'] . ' ' . $template['title']) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label>Room title<input name="title" maxlength="80" id="room-title" placeholder=""></label>
                    <div class="form-columns">
                        <label>When<input name="startsAt" type="datetime-local"></label>
                        <label>Where<input name="location" maxlength="200" placeholder="Pitch, cyber, park…"></label>
                    </div>
                    <label class="inline-label"><input name="isPrivate" type="checkbox" id="room-private"> Private room (hidden from everyone you do not invite)</label>
                    <p class="muted" id="template-description"></p>
                    <p class="form-error" id="create-error" role="alert"></p>
                    <button class="button" type="submit">Create room</button>
                </form>
            </section>
        <?php elseif ($page === 'room'): ?>
            <p class="muted" id="room-loading">Loading room…</p>
            <section id="room-not-found" class="card" hidden>
                <h1>Room not found</h1>
                <p class="muted">If this is a private room, only invited members can see it exists.</p>
            </section>
            <p class="form-error" id="room-error" role="alert"></p>
            <section id="room-content" class="room-layout" hidden>
                <div class="stack">
                    <article class="card">
                        <h1 id="room-heading"></h1>
                        <p id="room-meta" class="muted"></p>
                        <p id="room-location"></p>
                        <p id="room-start"></p>
                        <p id="room-description"></p>
                        <p id="room-notice" class="notice" role="status"></p>
                        <button id="join-room" class="button" type="button" hidden>Join this room</button>
                        <p id="pending-notice" class="pending" hidden>Waiting for the owner to approve you.</p>
                    </article>
                    <article id="chat-card" class="card chat-card" hidden>
                        <h2>💬 Chat</h2>
                        <div id="chat-messages" class="chat-messages" aria-live="polite"></div>
                        <form id="chat-form" class="chat-form">
                            <label class="visually-hidden" for="chat-draft">Message</label>
                            <input id="chat-draft" maxlength="2000" autocomplete="off" placeholder="Type a message…">
                            <button class="button" type="submit">Send</button>
                        </form>
                    </article>
                </div>
                <aside class="stack">
                    <article id="invite-card" class="card" hidden>
                        <h2>🎟️ Invite someone</h2>
                        <form id="invite-form" class="stack compact">
                            <label>Email<input name="email" type="email" maxlength="180" required placeholder="friend@example.com"></label>
                            <button class="button button-wide" type="submit">Send invite</button>
                        </form>
                        <p id="invite-link" class="invite-link"></p>
                        <div id="owner-code" hidden><p class="muted">Room join code</p><code id="room-code"></code></div>
                    </article>
                    <article id="requests-card" class="card" hidden><h2>📨 Join requests <span id="request-count"></span></h2><ul id="request-list" class="request-list"></ul></article>
                    <article class="card"><h2>Privacy note</h2><p id="privacy-note" class="muted"></p></article>
                </aside>
            </section>
        <?php else: ?>
            <section class="card"><h1>Page not found</h1><p class="muted">That page does not exist.</p><a class="button" href="/">Go home</a></section>
        <?php endif; ?>
    </main>
    <footer class="footer container">Hangout Hub · Make plans, bring people together.</footer>
    <script>window.HH = {templates: <?= json_encode($templates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>};</script>
</body>
</html>
