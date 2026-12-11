const notice = document.getElementById('notice');
let activeRoomId = null;

function showNotice(message, bad = false) {
  if (!notice) return;
  notice.textContent = message;
  notice.className = 'notice ' + (bad ? 'error' : 'success');
}
async function api(action, values = {}, method = 'POST') {
  const options = { method, headers: { 'X-CSRF-Token': window.HH_CSRF || '' } };
  let url = 'api.php';
  if (method === 'GET') {
    url += '?' + new URLSearchParams({ action, ...values }).toString();
  } else {
    options.headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify({ action, csrf: window.HH_CSRF, ...values });
  }
  const response = await fetch(url, options);
  const result = await response.json();
  if (!response.ok || !result.ok) throw new Error(result.message || 'Request failed.');
  return result;
}
function formValues(form) { return Object.fromEntries(new FormData(form).entries()); }

document.querySelectorAll('.tab').forEach(tab => tab.addEventListener('click', () => {
  document.querySelectorAll('.tab').forEach(t => t.classList.toggle('active', t === tab));
  document.getElementById('loginForm')?.classList.toggle('hidden', tab.dataset.tab !== 'login');
  document.getElementById('registerForm')?.classList.toggle('hidden', tab.dataset.tab !== 'register');
  if (notice) notice.textContent = '';
}));

document.getElementById('loginForm')?.addEventListener('submit', async e => {
  e.preventDefault();
  try { await api('login', formValues(e.target)); location.reload(); }
  catch (err) { showNotice(err.message, true); }
});
document.getElementById('registerForm')?.addEventListener('submit', async e => {
  e.preventDefault();
  try { await api('register', formValues(e.target)); location.reload(); }
  catch (err) { showNotice(err.message, true); }
});
document.getElementById('logoutBtn')?.addEventListener('click', async () => {
  try { await api('logout'); location.reload(); } catch (err) { alert(err.message); }
});

const sessionTimer = document.getElementById('sessionTimer');
if (sessionTimer) {
  const expiresAt = Number(sessionTimer.dataset.expiresAt);
  let redirecting = false;
  const updateSessionTimer = () => {
    const remaining = Math.max(0, expiresAt - Math.floor(Date.now() / 1000));
    const minutes = Math.floor(remaining / 60).toString().padStart(2, '0');
    const seconds = (remaining % 60).toString().padStart(2, '0');
    sessionTimer.querySelector('strong').textContent = `${minutes}:${seconds}`;
    if (remaining === 0 && !redirecting) {
      redirecting = true;
      location.replace(location.href);
    }
  };
  updateSessionTimer();
  setInterval(updateSessionTimer, 1000);
}

const modal = document.getElementById('createModal');
document.getElementById('openCreate')?.addEventListener('click', () => modal.classList.remove('hidden'));
document.getElementById('closeCreate')?.addEventListener('click', () => modal.classList.add('hidden'));
modal?.addEventListener('click', e => { if (e.target === modal) modal.classList.add('hidden'); });

document.getElementById('createForm')?.addEventListener('submit', async e => {
  e.preventDefault();
  const values = formValues(e.target);
  values.is_private = e.target.querySelector('[name="is_private"]').checked;
  try {
    const r = await api('create-room', values);
    const box = document.getElementById('inviteResult');
    box.classList.remove('hidden');
    box.textContent = values.is_private ? `Room created. Share this private invite code: ${r.invite_code}` : 'Room created successfully.';
    e.target.reset();
    loadRooms();
  } catch (err) { alert(err.message); }
});

async function loadRooms() {
  const grid = document.getElementById('roomGrid');
  if (!grid) return;
  try {
    const result = await api('rooms', {}, 'GET');
    if (!result.rooms.length) {
      grid.innerHTML = '<p class="muted">No rooms yet. Create the first one.</p>';
      return;
    }
    grid.replaceChildren();
    result.rooms.forEach(room => {
      const card = document.createElement('article');
      card.className = 'room-card';
      const title = document.createElement('h3'); title.textContent = room.name;
      const desc = document.createElement('p'); desc.textContent = room.description || 'No description yet.';
      const meta = document.createElement('div'); meta.className = 'room-meta';
      meta.textContent = `${room.activity} · ${room.member_count} member(s) · by ${room.owner_name}`;
      const button = document.createElement('button'); button.className = 'btn btn-dark';
      button.textContent = Number(room.joined) ? 'Open chat' : 'Join room';
      button.addEventListener('click', async () => {
        try {
          if (!Number(room.joined)) await api('join-room', { room_id: room.id });
          openChat(room.id, room.name);
          loadRooms();
        } catch (err) { alert(err.message); }
      });
      card.append(title, desc, meta, button);
      grid.append(card);
    });
  } catch (err) { grid.textContent = err.message; }
}
async function openChat(roomId, name) {
  activeRoomId = roomId;
  document.getElementById('chatTitle').textContent = name;
  document.getElementById('chatPanel').classList.remove('hidden');
  await loadMessages();
  document.getElementById('chatPanel').scrollIntoView({ behavior: 'smooth' });
}
async function loadMessages() {
  if (!activeRoomId) return;
  const box = document.getElementById('messages');
  try {
    const result = await api('messages', { room_id: activeRoomId }, 'GET');
    box.replaceChildren();
    result.messages.forEach(msg => {
      const item = document.createElement('div'); item.className = 'message';
      const author = document.createElement('strong'); author.textContent = msg.name;
      const body = document.createElement('p'); body.textContent = msg.body;
      const time = document.createElement('small'); time.textContent = msg.created_at;
      item.append(author, body, time); box.append(item);
    });
    box.scrollTop = box.scrollHeight;
  } catch (err) { box.textContent = err.message; }
}
document.getElementById('messageForm')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    await api('send-message', { room_id: activeRoomId, body: formValues(e.target).body });
    e.target.reset(); await loadMessages();
  } catch (err) { alert(err.message); }
});
document.getElementById('closeChat')?.addEventListener('click', () => {
  document.getElementById('chatPanel').classList.add('hidden'); activeRoomId = null;
});
document.getElementById('refreshRooms')?.addEventListener('click', loadRooms);
document.getElementById('joinForm')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    const code = formValues(e.target).invite_code.trim().toUpperCase();
    const result = await api('rooms', {}, 'GET');
    const room = result.rooms.find(r => r.invite_code === code);
    if (room) {
      await api('join-room', { room_id: room.id, invite_code: code });
      e.target.reset(); loadRooms(); openChat(room.id, room.name);
    } else {
      // A private room is not listed to non-members; join it by invite code.
      const joined = await api('join-by-code', { invite_code: code });
      e.target.reset(); loadRooms(); openChat(joined.room.id, joined.room.name);
    }
  } catch (err) { alert(err.message); }
});
if (document.getElementById('roomGrid')) {
  loadRooms();
  setInterval(() => { if (activeRoomId) loadMessages(); }, 5000);
}


// Small interface interactions: entrance reveals, modal keyboard support and button feedback.
document.querySelectorAll('.auth-form, .create-trigger, .text-button, .room-card .btn').forEach(el => {
  el.addEventListener('pointerdown', () => el.classList.add('is-pressed'));
  ['pointerup', 'pointerleave', 'blur'].forEach(eventName => el.addEventListener(eventName, () => el.classList.remove('is-pressed')));
});
document.addEventListener('keydown', event => {
  if (event.key === 'Escape' && modal && !modal.classList.contains('hidden')) modal.classList.add('hidden');
});
const observeCards = () => {
  document.querySelectorAll('.room-card').forEach((card, index) => {
    card.style.animationDelay = Math.min(index * 70, 350) + 'ms';
  });
};
const roomGridForMotion = document.getElementById('roomGrid');
if (roomGridForMotion) {
  const roomObserver = new MutationObserver(observeCards);
  roomObserver.observe(roomGridForMotion, { childList: true });
}
