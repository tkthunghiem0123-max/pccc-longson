(() => {
  const root = document.querySelector('[data-chatbot]');
  if (!root) return;

  const toggle = root.querySelector('.chatbot-toggle');
  const panel = root.querySelector('.chatbot-panel');
  const messages = root.querySelector('.chatbot-messages');
  const chatForm = root.querySelector('.chatbot-form');
  const contactForm = root.querySelector('.chatbot-contact');
  const messageInput = chatForm.elements.message;
  const historyKey = 'pccc-chat-history';
  const chatScope = root.dataset.chatScope || '';
  let history = [];

  try {
    const saved = sessionStorage.getItem(historyKey);
    if (saved !== null) {
      const record = JSON.parse(saved);
      if (record && !Array.isArray(record) && record.scope === chatScope && Array.isArray(record.messages)) {
        history = record.messages;
      } else {
        sessionStorage.removeItem(historyKey);
      }
    }
  } catch (_) { history = []; }

  function saveHistory() {
    try { sessionStorage.setItem(historyKey, JSON.stringify({ scope: chatScope, messages: history.slice(-80) })); } catch (_) { /* Chat still works when browser storage is disabled. */ }
  }

  function appendTextWithLinks(bubble, text) {
    const links = /(https?:\/\/[^\s]+|\/(?!\/)[A-Za-z0-9._~/%?=&-]+)/g;
    let last = 0;
    for (const match of text.matchAll(links)) {
      bubble.append(document.createTextNode(text.slice(last, match.index)));
      const clean = match[0].replace(/[.,!?;:)\]]+$/, '');
      const link = document.createElement('a');
      link.href = clean;
      link.textContent = clean;
      if (/^https?:\/\//i.test(clean)) { link.target = '_blank'; link.rel = 'noopener'; }
      bubble.append(link, document.createTextNode(match[0].slice(clean.length)));
      last = match.index + match[0].length;
    }
    bubble.append(document.createTextNode(text.slice(last)));
  }

  function addMessage(sender, text, persist = true) {
    const row = document.createElement('div');
    row.className = `chatbot-message-row ${sender}`;
    if (sender === 'bot') {
      const avatar = document.createElement('img');
      avatar.className = 'chatbot-message-avatar';
      avatar.src = root.dataset.avatar;
      avatar.alt = '';
      row.append(avatar);
    }
    const bubble = document.createElement('div');
    bubble.className = 'chatbot-message';
    appendTextWithLinks(bubble, text);
    row.append(bubble);
    messages.append(row);
    messages.scrollTop = messages.scrollHeight;
    if (persist) { history.push({ sender, text }); saveHistory(); }
  }

  function addTypingIndicator() {
    const row = document.createElement('div');
    row.className = 'chatbot-message-row bot chatbot-typing-row';
    const avatar = document.createElement('img');
    avatar.className = 'chatbot-message-avatar';
    avatar.src = root.dataset.avatar;
    avatar.alt = '';
    const bubble = document.createElement('div');
    bubble.className = 'chatbot-message chatbot-typing';
    bubble.setAttribute('aria-label', 'Chatbot đang trả lời');
    bubble.innerHTML = '<i></i><i></i><i></i>';
    row.append(avatar, bubble);
    messages.append(row);
    messages.scrollTop = messages.scrollHeight;
    return row;
  }

  history.forEach(item => addMessage(item.sender === 'customer' ? 'customer' : 'bot', String(item.text || ''), false));
  if (!history.length) addMessage('bot', 'Xin chào! Mình là Chatbot PCCC Long Sơn. Bạn cần tư vấn thiết bị PCCC nào ạ?');

  function positionPanel() {
    if (panel.hidden) return;
    if (window.matchMedia('(max-width: 575px)').matches) {
      panel.style.top = '';
      panel.style.left = '';
      panel.style.right = '';
      panel.style.bottom = '';
      return;
    }
    const buttonRect = toggle.getBoundingClientRect();
    const panelRect = panel.getBoundingClientRect();
    const width = panelRect.width || 390;
    const height = panelRect.height || Math.min(580, window.innerHeight - 110);
    const left = Math.max(12, Math.min(buttonRect.right - width, window.innerWidth - width - 12));
    const belowButton = buttonRect.bottom + 10;
    const top = buttonRect.bottom < 12
      ? 12
      : Math.max(12, Math.min(belowButton, window.innerHeight - height - 12));
    panel.style.left = `${left}px`;
    panel.style.right = 'auto';
    panel.style.top = `${top}px`;
    panel.style.bottom = 'auto';
  }

  function setOpen(open) {
    if (open) {
      panel.hidden = false;
      toggle.setAttribute('aria-expanded', 'true');
      toggle.setAttribute('aria-label', 'Đóng Chatbot PCCC Long Sơn');
      positionPanel();
      requestAnimationFrame(() => {
        panel.classList.add('is-open');
        positionPanel();
        messageInput.focus();
      });
    } else {
      panel.classList.remove('is-open');
      panel.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
      toggle.setAttribute('aria-label', 'Mở Chatbot PCCC Long Sơn');
    }
  }

  toggle.addEventListener('click', () => setOpen(panel.hidden));
  root.querySelector('.chatbot-close').addEventListener('click', () => setOpen(false));
  window.addEventListener('scroll', positionPanel, { passive: true });
  window.addEventListener('resize', positionPanel);
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !panel.hidden) { setOpen(false); toggle.focus(); }
  });

  async function ask(message) {
    message = message.trim();
    if (!message) return;
    addMessage('customer', message);
    messageInput.value = '';
    const typing = addTypingIndicator();
    const startedAt = Date.now();
    try {
      const response = await fetch(root.dataset.messageUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: JSON.stringify({ message })
      });
      const result = await response.json();
      await new Promise(resolve => setTimeout(resolve, Math.max(0, 600 - (Date.now() - startedAt))));
      typing.remove();
      addMessage('bot', result.reply || 'Hiện chưa gửi được câu trả lời. Vui lòng thử lại.');
      contactForm.hidden = result.found !== false;
    } catch (_) {
      await new Promise(resolve => setTimeout(resolve, Math.max(0, 600 - (Date.now() - startedAt))));
      typing.remove();
      addMessage('bot', 'Kết nối bị gián đoạn. Bạn vui lòng thử lại sau.');
    }
  }

  chatForm.addEventListener('submit', event => { event.preventDefault(); ask(messageInput.value); });
  root.querySelectorAll('[data-suggestion]').forEach(button => button.addEventListener('click', () => ask(button.dataset.suggestion)));
  contactForm.addEventListener('submit', async event => {
    event.preventDefault();
    const fields = Object.fromEntries(new FormData(contactForm));
    try {
      const response = await fetch(root.dataset.contactUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: JSON.stringify(fields)
      });
      const result = await response.json();
      addMessage('bot', result.message || 'Không gửi được thông tin. Vui lòng thử lại.');
      if (result.success) { contactForm.reset(); contactForm.hidden = true; }
    } catch (_) { addMessage('bot', 'Kết nối bị gián đoạn. Vui lòng thử lại sau.'); }
  });
})();
