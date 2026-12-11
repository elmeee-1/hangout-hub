const notice = document.getElementById('notice');
const roomNotice = document.getElementById('roomNotice');
const ideaNotice = document.getElementById('ideaNotice');
let activeRoomId = null;
let rooms = [];
let currentRoomFilter = 'All';
let selectedChatImage = null;

function showNotice(target, message, bad = false) {
  if (!target) return;
  target.textContent = message;
  target.className = 'notice ' + (bad ? 'error' : 'success');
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
  if (!response.ok || !result.ok) {
    if (response.status === 401 && result.message === 'Please sign in first.') location.replace(location.href);
    throw new Error(result.message || 'Request failed.');
  }
  return result;
}

function formValues(form) { return Object.fromEntries(new FormData(form).entries()); }

document.querySelectorAll('.tab').forEach(tab => tab.addEventListener('click', () => {
  document.querySelectorAll('.tab').forEach(item => item.classList.toggle('active', item === tab));
  document.getElementById('loginForm')?.classList.toggle('hidden', tab.dataset.tab !== 'login');
  document.getElementById('registerForm')?.classList.toggle('hidden', tab.dataset.tab !== 'register');
  if (notice) notice.textContent = '';
}));

document.getElementById('loginForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  try { await api('login', formValues(event.target)); location.reload(); }
  catch (error) { showNotice(notice, error.message, true); }
});

document.getElementById('registerForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  try { await api('register', formValues(event.target)); location.reload(); }
  catch (error) { showNotice(notice, error.message, true); }
});

document.getElementById('logoutBtn')?.addEventListener('click', async () => {
  try { await api('logout'); location.reload(); }
  catch (error) { window.alert(error.message); }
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

function setView(view) {
  document.querySelectorAll('.page-view').forEach(page => page.classList.toggle('active', page.dataset.page === view));
  document.querySelectorAll('.nav-link').forEach(button => button.classList.toggle('active', button.dataset.view === view));
  if (view === 'chat') renderJoinedRooms();
  if (view === 'ideas') loadIdeas();
}

document.querySelectorAll('.nav-link').forEach(button => button.addEventListener('click', () => setView(button.dataset.view)));
document.querySelectorAll('[data-open-view]').forEach(button => button.addEventListener('click', () => setView(button.dataset.openView)));

function roomCategory(activity) {
  const normalized = String(activity || '').toLowerCase();
  if (['games', 'gaming', 'board games'].includes(normalized)) return 'Games';
  if (['chill', 'coffee', 'study', 'music'].includes(normalized)) return 'Chill';
  if (['outdoors', 'picnic', 'football', 'hiking'].includes(normalized)) return 'Outdoors';
  if (['make things', 'crafts', 'cooking'].includes(normalized)) return 'Make things';
  return activity || 'Other';
}

function roomIcon(activity) {
  const category = roomCategory(activity);
  if (category === 'Games') return '🎲';
  if (category === 'Chill') return '🎧';
  if (category === 'Outdoors') return '🌿';
  if (category === 'Make things') return '🎨';
  return '💬';
}

function makeRoomCard(room, compact = false) {
  const card = document.createElement('article');
  card.className = 'room-card';
  const top = document.createElement('div');
  top.className = 'room-card-top';
  const category = document.createElement('span');
  category.className = 'category category-' + roomCategory(room.activity).toLowerCase().replaceAll(' ', '-');
  category.textContent = roomCategory(room.activity);
  const status = document.createElement('span');
  status.className = 'live-status';
  status.innerHTML = '<i></i> Live';
  top.append(category, status);
  const title = document.createElement('h3');
  title.textContent = `${roomIcon(room.activity)} ${room.name}`;
  const description = document.createElement('p');
  description.textContent = room.description || `A ${roomCategory(room.activity).toLowerCase()} room to hang out together.`;
  const members = document.createElement('div');
  members.className = 'room-card-bottom';
  const count = document.createElement('span');
  count.textContent = `${room.member_count} ${Number(room.member_count) === 1 ? 'person' : 'people'} here`;
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'btn ' + (Number(room.joined) ? 'btn-outline' : 'btn-primary');
  button.textContent = Number(room.joined) ? 'Open chat' : 'Join room';
  button.addEventListener('click', async () => {
    try {
      if (!Number(room.joined)) {
        await api('join-room', { room_id: room.id });
        room.joined = 1;
        room.member_count = Number(room.member_count) + 1;
        loadRooms();
      }
      await openChat(room);
    } catch (error) { window.alert(error.message); }
  });
  members.append(count, button);
  card.append(top, title, description, members);
  if (compact) card.classList.add('room-card-compact');
  return card;
}

function renderRooms() {
  const grid = document.getElementById('roomGrid');
  const homeGrid = document.getElementById('homeRooms');
  if (!grid || !homeGrid) return;
  grid.replaceChildren();
  homeGrid.replaceChildren();
  rooms.slice(0, 3).forEach(room => homeGrid.append(makeRoomCard(room, true)));
  if (!rooms.length) {
    const emptyHome = document.createElement('p');
    emptyHome.className = 'muted empty-state';
    emptyHome.textContent = 'Be the first to start a room.';
    homeGrid.append(emptyHome);
  }
  const filtered = currentRoomFilter === 'All' ? rooms : rooms.filter(room => roomCategory(room.activity) === currentRoomFilter);
  if (!filtered.length) {
    const empty = document.createElement('p');
    empty.className = 'muted empty-state';
    empty.textContent = rooms.length ? 'No rooms in this category yet. Start one!' : 'No rooms yet. Create one and invite your people.';
    grid.append(empty);
  } else {
    filtered.forEach(room => grid.append(makeRoomCard(room)));
  }
}

async function loadRooms() {
  const grid = document.getElementById('roomGrid');
  if (!grid) return;
  try {
    const result = await api('rooms', {}, 'GET');
    rooms = result.rooms;
    renderRooms();
    renderJoinedRooms();
  } catch (error) {
    grid.textContent = error.message;
    const homeGrid = document.getElementById('homeRooms');
    if (homeGrid) homeGrid.textContent = error.message;
  }
}

document.querySelectorAll('[data-room-filter]').forEach(button => button.addEventListener('click', () => {
  currentRoomFilter = button.dataset.roomFilter;
  document.querySelectorAll('[data-room-filter]').forEach(item => {
    if (item.hasAttribute('data-room-filter')) item.classList.toggle('active', item === button);
  });
  renderRooms();
}));

document.getElementById('roomCreateForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  const values = formValues(event.target);
  values.is_private = event.target.elements.is_private.checked;
  try {
    const result = await api('create-room', values);
    event.target.reset();
    showNotice(roomNotice, values.is_private ? `Private room created. Share invite code ${result.invite_code}.` : 'Room created. It’s ready for your people.');
    await loadRooms();
  } catch (error) { showNotice(roomNotice, error.message, true); }
});

document.getElementById('joinForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  const invite = formValues(event.target).invite_code.trim().toUpperCase();
  try {
    const result = await api('join-by-code', { invite_code: invite });
    event.target.reset();
    await loadRooms();
    const room = rooms.find(item => Number(item.id) === Number(result.room.id));
    if (room) await openChat(room);
  } catch (error) { showNotice(roomNotice, error.message, true); }
});

async function loadIdeas() {
  const grid = document.getElementById('ideaGrid');
  if (!grid) return;
  try {
    const result = await api('ideas', {}, 'GET');
    grid.replaceChildren();
    if (!result.ideas.length) {
      const empty = document.createElement('p');
      empty.className = 'muted empty-state';
      empty.textContent = 'No ideas yet. Be the first to post one!';
      grid.append(empty);
      return;
    }
    result.ideas.forEach(idea => grid.append(makeIdeaCard(idea)));
  } catch (error) { grid.textContent = error.message; }
}

function makeIdeaCard(idea) {
  const card = document.createElement('article');
  card.className = 'idea-card';
  const category = document.createElement('span');
  category.className = 'category category-' + roomCategory(idea.activity).toLowerCase().replaceAll(' ', '-');
  category.textContent = roomCategory(idea.activity);
  const title = document.createElement('h2');
  title.textContent = idea.title;
  const description = document.createElement('p');
  description.textContent = idea.description || 'A new idea for us to try together.';
  const footer = document.createElement('div');
  footer.className = 'idea-card-footer';
  const vote = document.createElement('button');
  vote.type = 'button';
  vote.className = 'vote-button' + (Number(idea.voted) ? ' voted' : '');
  vote.setAttribute('aria-pressed', Number(idea.voted) ? 'true' : 'false');
  vote.textContent = `👍 ${idea.vote_count}`;
  vote.addEventListener('click', async () => {
    try {
      await api('vote-idea', { idea_id: idea.id });
      await loadIdeas();
    } catch (error) { showNotice(ideaNotice, error.message, true); }
  });
  const makeRoom = document.createElement('button');
  makeRoom.type = 'button';
  makeRoom.className = 'btn btn-outline';
  makeRoom.textContent = 'Make it a room';
  makeRoom.addEventListener('click', async () => {
    try {
      const result = await api('create-room', { name: idea.title, description: idea.description, activity: idea.activity, is_private: false });
      await loadRooms();
      const room = rooms.find(item => Number(item.id) === Number(result.room_id));
      setView('chat');
      if (room) await openChat(room);
    } catch (error) { showNotice(ideaNotice, error.message, true); }
  });
  footer.append(vote, makeRoom);
  const author = document.createElement('small');
  author.className = 'idea-author';
  author.textContent = `Shared by ${idea.author_name}`;
  card.append(category, title, description, author, footer);
  return card;
}

document.getElementById('ideaForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  try {
    await api('create-idea', formValues(event.target));
    event.target.reset();
    showNotice(ideaNotice, 'Your idea is live. Let the votes roll in!');
    await loadIdeas();
  } catch (error) { showNotice(ideaNotice, error.message, true); }
});

function renderJoinedRooms() {
  const list = document.getElementById('joinedRooms');
  if (!list) return;
  list.replaceChildren();
  const joined = rooms.filter(room => Number(room.joined));
  if (!joined.length) {
    const empty = document.createElement('p');
    empty.className = 'muted';
    empty.textContent = 'Join a room to start chatting.';
    list.append(empty);
    return;
  }
  joined.forEach(room => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'chat-room-button' + (Number(room.id) === Number(activeRoomId) ? ' active' : '');
    button.innerHTML = `<span>${roomIcon(room.activity)}</span><span>${escapeHtml(room.name)}</span>`;
    button.addEventListener('click', () => openChat(room));
    list.append(button);
  });
}

function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, character => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[character]);
}

async function openChat(room) {
  activeRoomId = Number(room.id);
  document.getElementById('chatEmpty')?.classList.add('hidden');
  document.getElementById('chatWorkspace')?.classList.remove('hidden');
  document.getElementById('chatTitle').textContent = room.name;
  setView('chat');
  renderJoinedRooms();
  applyChatTheme();
  await loadMessages();
}

async function loadMessages() {
  if (!activeRoomId) return;
  const requestedRoom = activeRoomId;
  const box = document.getElementById('messages');
  if (!box) return;
  const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
  try {
    const result = await api('messages', { room_id: requestedRoom }, 'GET');
    if (requestedRoom !== activeRoomId) return;
    box.replaceChildren();
    result.messages.forEach(message => {
      const item = document.createElement('article');
      item.className = 'message-bubble' + (Number(message.user_id) === Number(window.HH_USER_ID) ? ' is-mine' : '');
      const author = document.createElement('strong');
      author.textContent = Number(message.user_id) === Number(window.HH_USER_ID) ? 'You' : message.name;
      const body = document.createElement('p');
      body.textContent = message.body;
      const time = document.createElement('small');
      time.textContent = message.created_at;
      item.append(author, body, time);
      box.append(item);
    });
    if (atBottom) box.scrollTop = box.scrollHeight;
  } catch (error) {
    if (requestedRoom === activeRoomId) box.textContent = error.message;
  }
}

document.getElementById('messageForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  if (!activeRoomId) return;
  const input = event.target.elements.body;
  const body = input.value.trim();
  if (!body) return;
  try {
    await api('send-message', { room_id: activeRoomId, body });
    event.target.reset();
    await loadMessages();
  } catch (error) { window.alert(error.message); }
});

function themeStorageKey() { return `hangout-chat-theme-${activeRoomId}`; }

function readChatTheme() {
  const defaults = { background: '#b96fae', mine: '#819cf4', other: '#f264a0', pattern: 'dots', dim: 10 };
  if (!activeRoomId) return defaults;
  const saved = localStorage.getItem(themeStorageKey());
  return saved ? { ...defaults, ...JSON.parse(saved) } : defaults;
}

function saveChatTheme(theme) {
  if (activeRoomId) localStorage.setItem(themeStorageKey(), JSON.stringify(theme));
  applyChatTheme(theme);
}

function applyChatTheme(theme = readChatTheme()) {
  const panel = document.querySelector('.chat-conversation');
  if (!panel) return;
  panel.style.setProperty('--chat-bg', theme.background);
  panel.style.setProperty('--mine-bg', theme.mine);
  panel.style.setProperty('--other-bg', theme.other);
  panel.style.setProperty('--chat-dim', `${Number(theme.dim)}%`);
  panel.dataset.pattern = theme.pattern;
  document.getElementById('myBubbleColor').value = theme.mine;
  document.getElementById('theirBubbleColor').value = theme.other;
  document.getElementById('chatDim').value = theme.dim;
  document.querySelectorAll('[data-pattern]').forEach(button => button.classList.toggle('active', button.dataset.pattern === theme.pattern));
  if (selectedChatImage) {
    URL.revokeObjectURL(selectedChatImage);
    selectedChatImage = null;
  }
  panel.style.backgroundImage = '';
}

document.querySelectorAll('[data-preset]').forEach(button => button.addEventListener('click', () => {
  const theme = readChatTheme();
  theme.background = button.dataset.preset;
  saveChatTheme(theme);
}));

document.getElementById('myBubbleColor')?.addEventListener('input', event => {
  const theme = readChatTheme();
  theme.mine = event.target.value;
  saveChatTheme(theme);
});

document.getElementById('theirBubbleColor')?.addEventListener('input', event => {
  const theme = readChatTheme();
  theme.other = event.target.value;
  saveChatTheme(theme);
});

document.querySelectorAll('[data-pattern]').forEach(button => button.addEventListener('click', () => {
  const theme = readChatTheme();
  theme.pattern = button.dataset.pattern;
  saveChatTheme(theme);
}));

document.getElementById('chatDim')?.addEventListener('input', event => {
  const theme = readChatTheme();
  theme.dim = event.target.value;
  saveChatTheme(theme);
});

document.getElementById('chatImage')?.addEventListener('change', event => {
  const file = event.target.files[0];
  if (!file) return;
  if (!file.type.startsWith('image/') || file.size > 3 * 1024 * 1024) {
    window.alert('Choose an image smaller than 3 MB.');
    event.target.value = '';
    return;
  }
  const panel = document.querySelector('.chat-conversation');
  if (selectedChatImage) URL.revokeObjectURL(selectedChatImage);
  selectedChatImage = URL.createObjectURL(file);
  panel.style.backgroundImage = `linear-gradient(rgb(20 14 35 / 20%), rgb(20 14 35 / 20%)), url("${selectedChatImage}")`;
  panel.style.backgroundSize = 'cover';
  panel.style.backgroundPosition = 'center';
});

document.getElementById('resetTheme')?.addEventListener('click', () => {
  localStorage.removeItem(themeStorageKey());
  applyChatTheme();
  document.getElementById('chatImage').value = '';
});

if (document.getElementById('roomGrid')) {
  loadRooms();
  loadIdeas();
  setInterval(() => { if (activeRoomId && !document.hidden) loadMessages(); }, 2500);
}
