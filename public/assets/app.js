(() => {
  "use strict";

  const body = document.body;
  const page = body.dataset.page;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || "";
  const templates = window.HH?.templates || {};
  const roomId = body.dataset.roomId || "";

  function nextDestination() {
    const candidate = new URLSearchParams(location.search).get("next");
    if (!candidate || !candidate.startsWith("/") || candidate.startsWith("//") || candidate.includes("\\")) {
      return "/rooms";
    }
    try {
      const target = new URL(candidate, location.origin);
      return target.origin === location.origin ? target.pathname + target.search + target.hash : "/rooms";
    } catch {
      return "/rooms";
    }
  }

  async function api(path, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set("Accept", "application/json");
    if (options.body && !(options.body instanceof FormData)) {
      headers.set("Content-Type", "application/json");
    }
    if (options.method && options.method !== "GET") {
      headers.set("X-CSRF-Token", csrf);
    }
    const response = await fetch(path, { ...options, headers, credentials: "same-origin" });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
      const error = new Error(data.error || `Request failed (${response.status})`);
      error.status = response.status;
      throw error;
    }
    return data;
  }

  function showError(id, message) {
    const element = document.getElementById(id);
    if (element) element.textContent = message || "";
  }

  function setBusy(button, busy, busyText) {
    if (!button.dataset.originalText) button.dataset.originalText = button.textContent;
    button.disabled = busy;
    button.textContent = busy ? busyText : button.dataset.originalText;
  }

  async function refreshNav() {
    try {
      const { user } = await api("/api/auth/me");
      document.getElementById("guest-links").hidden = Boolean(user);
      document.getElementById("member-links").hidden = !user;
      if (user) {
        document.getElementById("nav-user").textContent = user.name;
      }
    } catch {
      document.getElementById("guest-links").hidden = false;
      document.getElementById("member-links").hidden = true;
    }
  }

  document.getElementById("logout-button")?.addEventListener("click", async () => {
    try {
      await api("/api/auth/logout", { method: "POST", body: "{}" });
      location.assign("/");
    } catch (error) {
      window.alert(error.message);
    }
  });

  if (page === "login" && new URLSearchParams(location.search).has("next")) {
    const registerLink = document.querySelector('#guest-links a[href="/register"]');
    if (registerLink) {
      registerLink.href = "/register?next=" + encodeURIComponent(nextDestination());
    }
  }

  function redirectForAuth(error) {
    if (error.status === 401) {
      const next = location.pathname + location.search;
      location.assign("/login?next=" + encodeURIComponent(next));
      return true;
    }
    return false;
  }

  const loginForm = document.getElementById("login-form");
  loginForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = loginForm.querySelector('button[type="submit"]');
    setBusy(button, true, "Logging in…");
    showError("login-error", "");
    try {
      const values = Object.fromEntries(new FormData(loginForm));
      await api("/api/auth/login", { method: "POST", body: JSON.stringify(values) });
      location.assign(nextDestination());
    } catch (error) {
      showError("login-error", error.message);
    } finally {
      setBusy(button, false);
    }
  });

  const registerForm = document.getElementById("register-form");
  let pendingEmail = "";
  let pendingChannel = "EMAIL";
  registerForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = registerForm.querySelector('button[type="submit"]');
    setBusy(button, true, "Sending code…");
    showError("register-error", "");
    try {
      const values = Object.fromEntries(new FormData(registerForm));
      pendingEmail = values.email;
      pendingChannel = values.channel || "EMAIL";
      await api("/api/auth/register", { method: "POST", body: JSON.stringify(values) });
      document.getElementById("register-step").hidden = true;
      document.getElementById("verify-step").hidden = false;
      document.getElementById("verify-email").textContent = pendingEmail;
      document.getElementById("verify-heading").textContent =
        pendingChannel === "WHATSAPP" ? "Check your WhatsApp" : "Check your inbox";
      document.querySelector('#verify-form input[name="code"]').focus();
    } catch (error) {
      showError("register-error", error.message);
    } finally {
      setBusy(button, false);
    }
  });

  const verifyForm = document.getElementById("verify-form");
  verifyForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = verifyForm.querySelector('button[type="submit"]');
    setBusy(button, true, "Verifying…");
    showError("verify-error", "");
    try {
      const values = Object.fromEntries(new FormData(verifyForm));
      await api("/api/auth/verify", {
        method: "POST",
        body: JSON.stringify({ email: pendingEmail, code: values.code }),
      });
      location.assign(nextDestination());
    } catch (error) {
      showError("verify-error", error.message);
    } finally {
      setBusy(button, false);
    }
  });

  document.getElementById("resend-button")?.addEventListener("click", async (event) => {
    const button = event.currentTarget;
    setBusy(button, true, "Sending…");
    showError("verify-error", "");
    try {
      await api("/api/auth/resend-otp", {
        method: "POST",
        body: JSON.stringify({ email: pendingEmail, channel: pendingChannel }),
      });
      showError("verify-error", "If the account needs a code, a new one has been sent.");
    } catch (error) {
      showError("verify-error", error.message);
    } finally {
      setBusy(button, false);
    }
  });

  const roomList = document.getElementById("room-list");
  const createForm = document.getElementById("create-room-form");
  const tabs = [...document.querySelectorAll(".tab")];
  const roomQuery = new URLSearchParams(location.search);
  let activeTab = page === "rooms" && roomQuery.get("create") === "1" ? "create" : "public";

  function roomCard(room) {
    const template = templates[room.templateKey] || {};
    const link = document.createElement("a");
    link.className = "card room-card";
    link.href = `/rooms/${encodeURIComponent(room.id)}`;
    const header = document.createElement("div");
    header.className = "room-card-header";
    const titleWrap = document.createElement("div");
    const title = document.createElement("h3");
    title.textContent = `${template.emoji || ""} ${room.title}`;
    const owner = document.createElement("p");
    owner.className = "muted";
    owner.textContent = `${template.title || room.templateKey} · by ${room.createdBy?.name || "unknown"}`;
    titleWrap.append(title, owner);
    header.append(titleWrap);
    if (room.isPrivate) {
      const badge = document.createElement("span");
      badge.className = "tag";
      badge.textContent = "🔒 private";
      header.append(badge);
    }
    const details = document.createElement("p");
    details.className = "room-card-details";
    details.textContent = `👥 ${room._count?.members || 0}/${room.maxMembers} · 💬 ${room._count?.messages || 0}`;
    if (room.location) details.textContent += ` · 📍 ${room.location}`;
    if (room.startsAt) details.textContent += ` · 🕐 ${new Date(room.startsAt).toLocaleString()}`;
    if (room.myStatus === "PENDING") details.textContent += " · waiting for approval";
    link.append(header, details);
    return link;
  }

  async function loadRooms(tab) {
    if (!roomList) return;
    document.getElementById("rooms-error").textContent = "";
    document.getElementById("rooms-loading").hidden = false;
    document.getElementById("empty-rooms").hidden = true;
    roomList.replaceChildren();
    try {
      const result = await api(`/api/rooms?list=${encodeURIComponent(tab)}`);
      if (activeTab !== tab) return;
      const rooms = result.rooms || [];
      roomList.append(...rooms.map(roomCard));
      document.getElementById("empty-rooms").hidden = rooms.length > 0;
    } catch (error) {
      if (!redirectForAuth(error)) showError("rooms-error", error.message);
    } finally {
      document.getElementById("rooms-loading").hidden = true;
    }
  }

  tabs.forEach((tab) => tab.addEventListener("click", () => {
    activeTab = tab.dataset.tab;
    tabs.forEach((item) => item.classList.toggle("active", item === tab));
    roomList.hidden = activeTab === "create";
    document.getElementById("rooms-loading").hidden = activeTab === "create";
    document.getElementById("empty-rooms").hidden = true;
    createForm.hidden = activeTab !== "create";
    if (activeTab !== "create") loadRooms(activeTab);
  }));

  const templateSelect = document.getElementById("template-select");
  function updateTemplate() {
    if (!templateSelect) return;
    const template = templates[templateSelect.value];
    document.getElementById("room-title").placeholder = template.suggested;
    document.getElementById("template-description").textContent = template.description;
    document.getElementById("room-private").checked = template.private;
  }
  templateSelect?.addEventListener("change", updateTemplate);
  if (activeTab === "create") {
    const requestedTemplate = roomQuery.get("template");
    if (requestedTemplate && templates[requestedTemplate]) {
      templateSelect.value = requestedTemplate;
    }
    tabs.forEach((tab) => tab.classList.toggle("active", tab.dataset.tab === "create"));
    roomList.hidden = true;
    document.getElementById("rooms-loading").hidden = true;
    createForm.hidden = false;
  }
  updateTemplate();
  if (activeTab === "create" && roomQuery.has("template") && templates[roomQuery.get("template")]) {
    document.getElementById("room-title").value = templates[roomQuery.get("template")].suggested;
  }

  createForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = createForm.querySelector('button[type="submit"]');
    setBusy(button, true, "Creating…");
    showError("create-error", "");
    const values = Object.fromEntries(new FormData(createForm));
    values.isPrivate = document.getElementById("room-private").checked;
    try {
      const result = await api("/api/rooms", { method: "POST", body: JSON.stringify(values) });
      location.assign(`/rooms/${encodeURIComponent(result.room.id)}`);
    } catch (error) {
      if (!redirectForAuth(error)) showError("create-error", error.message);
      setBusy(button, false);
    }
  });

  const roomContent = document.getElementById("room-content");
  let roomData = null;
  let chatTimer = null;
  let requestTimer = null;
  const knownMessages = new Set();
  let messageCursorTime = "";
  let messageCursorId = "";

  function appendMessage(message) {
    if (knownMessages.has(message.id)) return;
    knownMessages.add(message.id);
    const row = document.createElement("div");
    row.className = "chat-message";
    const name = document.createElement("strong");
    name.textContent = `${message.user.name}: `;
    const text = document.createElement("span");
    text.textContent = message.body;
    const time = document.createElement("time");
    time.className = "muted";
    time.dateTime = message.createdAt;
    time.textContent = new Date(message.createdAt.replace(" ", "T") + (message.createdAt.endsWith("Z") ? "" : "Z")).toLocaleTimeString();
    row.append(name, text, time);
    document.getElementById("chat-messages").append(row);
    const container = document.getElementById("chat-messages");
    container.scrollTop = container.scrollHeight;
  }

  async function loadMessages(initial = false) {
    const query = initial || !messageCursorTime
      ? ""
      : `?after=${encodeURIComponent(messageCursorTime)}&afterId=${encodeURIComponent(messageCursorId)}`;
    const result = await api(`/api/rooms/${encodeURIComponent(roomId)}/messages${query}`);
    for (const message of result.messages || []) {
      appendMessage(message);
      messageCursorTime = message.createdAt;
      messageCursorId = message.id;
    }
  }

  async function loadRequests() {
    try {
      const result = await api(`/api/rooms/${encodeURIComponent(roomId)}/requests`);
      const list = document.getElementById("request-list");
      list.replaceChildren();
      document.getElementById("request-count").textContent = `(${result.requests.length})`;
      for (const request of result.requests) {
        const row = document.createElement("li");
        const person = document.createElement("span");
        person.textContent = `${request.user.name} (${request.user.email})`;
        const actions = document.createElement("span");
        actions.className = "request-actions";
        for (const action of ["approve", "deny"]) {
          const button = document.createElement("button");
          button.className = action === "approve" ? "button button-small" : "button button-small button-outline";
          button.type = "button";
          button.textContent = action === "approve" ? "Approve" : "Deny";
          button.addEventListener("click", async () => {
            button.disabled = true;
            try {
              await api(`/api/rooms/${encodeURIComponent(roomId)}/requests`, {
                method: "POST",
                body: JSON.stringify({ userId: request.user.id, action }),
              });
              await loadRequests();
            } catch (error) {
              showError("room-error", error.message);
              button.disabled = false;
            }
          });
          actions.append(button);
        }
        row.append(person, actions);
        list.append(row);
      }
    } catch (error) {
      if (error.status !== 403) showError("room-error", error.message);
    }
  }

  function displayRoom(room) {
    roomData = room;
    document.getElementById("room-loading").hidden = true;
    roomContent.hidden = false;
    document.getElementById("room-heading").textContent = room.title;
    document.getElementById("room-meta").textContent =
      `${room.isPrivate ? "🔒 Private" : "🌍 Public"} · ${room._count.members}/${room.maxMembers} in · by ${room.createdBy.name}`;
    document.getElementById("room-location").textContent = room.location ? `📍 ${room.location}` : "";
    document.getElementById("room-start").textContent = room.startsAt ? `🕐 ${new Date(room.startsAt).toLocaleString()}` : "";
    document.getElementById("room-description").textContent = room.description || "";
    document.getElementById("privacy-note").textContent = room.isPrivate
      ? "This room is private. Nobody can find it in listings, and only invited people or approved members can get in."
      : "This room is public. Any verified member can join and chat.";
    const joinButton = document.getElementById("join-room");
    joinButton.hidden = Boolean(room.myStatus);
    joinButton.textContent = room.isPrivate ? "Ask to join" : "Join this room";
    document.getElementById("pending-notice").hidden = room.myStatus !== "PENDING";
    const canChat = room.myStatus === "ACTIVE" || room.myStatus === "OWNER";
    document.getElementById("chat-card").hidden = !canChat;
    const canManage = room.myStatus === "OWNER";
    document.getElementById("invite-card").hidden = !canManage;
    document.getElementById("requests-card").hidden = !canManage;
    document.getElementById("owner-code").hidden = !canManage || !room.inviteCode;
    document.getElementById("room-code").textContent = room.inviteCode || "";
    if (canManage) {
      loadRequests();
      clearInterval(requestTimer);
      requestTimer = setInterval(loadRequests, 30000);
    }
    if (canChat) {
      document.getElementById("chat-messages").replaceChildren();
      knownMessages.clear();
      messageCursorTime = "";
      messageCursorId = "";
      loadMessages(true).catch((error) => showError("room-error", error.message));
      clearInterval(chatTimer);
      chatTimer = setInterval(() => loadMessages().catch((error) => showError("room-error", error.message)), 2500);
    }
  }

  async function loadRoom() {
    try {
      const result = await api(`/api/rooms/${encodeURIComponent(roomId)}`);
      displayRoom(result);
    } catch (error) {
      if (redirectForAuth(error)) return;
      document.getElementById("room-loading").hidden = true;
      if (error.status === 404) {
        document.getElementById("room-not-found").hidden = false;
      } else {
        showError("room-error", error.message);
      }
    }
  }

  if (page === "room" && roomId) {
    const inviteCode = new URLSearchParams(location.search).get("code");
    (async () => {
      if (inviteCode) {
        try {
          await api(`/api/rooms/${encodeURIComponent(roomId)}/join`, {
            method: "POST",
            body: JSON.stringify({ code: inviteCode }),
          });
        } catch (error) {
          if (redirectForAuth(error)) return;
          showError("room-error", error.message);
        }
        history.replaceState(null, "", location.pathname);
      }
      await loadRoom();
    })();

    document.getElementById("join-room").addEventListener("click", async () => {
      const button = document.getElementById("join-room");
      setBusy(button, true, "Joining…");
      try {
        const result = await api(`/api/rooms/${encodeURIComponent(roomId)}/join`, { method: "POST", body: "{}" });
        document.getElementById("room-notice").textContent =
          result.status === "PENDING" ? "Request sent. The room owner will approve it." : "You joined the room.";
        await loadRoom();
      } catch (error) {
        if (!redirectForAuth(error)) showError("room-error", error.message);
      } finally {
        setBusy(button, false);
      }
    });

    document.getElementById("chat-form").addEventListener("submit", async (event) => {
      event.preventDefault();
      const input = document.getElementById("chat-draft");
      const text = input.value.trim();
      if (!text) return;
      input.value = "";
      try {
        const result = await api(`/api/rooms/${encodeURIComponent(roomId)}/messages`, {
          method: "POST",
          body: JSON.stringify({ body: text }),
        });
        appendMessage(result.message);
        messageCursorTime = result.message.createdAt;
        messageCursorId = result.message.id;
      } catch (error) {
        input.value = text;
        showError("room-error", error.message);
      }
    });

    document.getElementById("invite-form").addEventListener("submit", async (event) => {
      event.preventDefault();
      const form = event.currentTarget;
      const button = form.querySelector('button[type="submit"]');
      setBusy(button, true, "Sending…");
      try {
        const values = Object.fromEntries(new FormData(form));
        const result = await api(`/api/rooms/${encodeURIComponent(roomId)}/invite`, {
          method: "POST",
          body: JSON.stringify(values),
        });
        document.getElementById("invite-link").textContent =
          `${result.emailSent ? "Invite sent by email." : "Email is not configured; share this link:"} ${result.link}`;
        form.reset();
      } catch (error) {
        showError("room-error", error.message);
      } finally {
        setBusy(button, false);
      }
    });
  }

  refreshNav();
  if (page === "rooms" && activeTab !== "create") loadRooms(activeTab);
})();
