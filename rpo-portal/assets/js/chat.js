/**
 * RPO Portal — AI chat widget
 * Talks to /rpo-portal/ai/chat.php. All model output is rendered with DOM
 * nodes / textContent (never innerHTML), so a reply can't inject markup.
 */
(function () {
  const root = document.getElementById('ai-chat');
  if (!root) return;

  const endpoint = root.dataset.endpoint;
  const csrf     = root.dataset.csrf;
  const toggle   = document.getElementById('ai-chat-toggle');
  const closeBtn = document.getElementById('ai-chat-close');
  const panel    = document.getElementById('ai-chat-panel');
  const log      = document.getElementById('ai-chat-log');
  const form     = document.getElementById('ai-chat-form');
  const input    = document.getElementById('ai-chat-input');
  const sendBtn  = document.getElementById('ai-chat-send');
  const suggest  = document.getElementById('ai-suggestions');

  const history = [];   // [{role, content}] kept in memory for this page view
  let busy = false;

  /* ── open / close ── */
  function setOpen(open) {
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
    if (open) input.focus(); else toggle.focus();
  }
  toggle.addEventListener('click', () => setOpen(panel.hidden));
  closeBtn.addEventListener('click', () => setOpen(false));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && !panel.hidden) setOpen(false);
  });

  /* ── safe rendering: paragraphs, "- " bullets, **bold** ── */
  function addInline(parent, text) {
    text.split(/(\*\*[^*]+\*\*)/g).forEach(part => {
      if (/^\*\*[^*]+\*\*$/.test(part)) {
        const b = document.createElement('strong');
        b.textContent = part.slice(2, -2);
        parent.appendChild(b);
      } else if (part) {
        parent.appendChild(document.createTextNode(part));
      }
    });
  }

  function renderText(container, text) {
    let list = null;
    text.split('\n').forEach(line => {
      const m = line.match(/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/);
      if (m) {
        if (!list) { list = document.createElement('ul'); container.appendChild(list); }
        const li = document.createElement('li');
        addInline(li, m[1]);
        list.appendChild(li);
      } else if (line.trim() !== '') {
        list = null;
        const p = document.createElement('p');
        addInline(p, line);
        container.appendChild(p);
      }
    });
  }

  function addMessage(who, text, sources) {
    const div = document.createElement('div');
    div.className = 'ai-msg ' + (who === 'user' ? 'ai-msg-user' : 'ai-msg-bot');
    if (who === 'user') {
      const p = document.createElement('p');
      p.textContent = text;
      div.appendChild(p);
    } else {
      renderText(div, text);
    }
    if (sources && sources.length) {
      const box = document.createElement('div');
      box.className = 'ai-sources';
      const label = document.createElement('span');
      label.textContent = 'Related research: ';
      box.appendChild(label);
      sources.forEach((s, i) => {
        const a = document.createElement('a');
        a.href = '/rpo-portal/directory/view.php?id=' + encodeURIComponent(s.id);
        a.textContent = s.title;
        box.appendChild(a);
        if (i < sources.length - 1) box.appendChild(document.createTextNode(' · '));
      });
      div.appendChild(box);
    }
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
    return div;
  }

  function addTyping() {
    const div = document.createElement('div');
    div.className = 'ai-msg ai-msg-bot ai-typing';
    div.setAttribute('aria-label', 'Assistant is typing');
    for (let i = 0; i < 3; i++) div.appendChild(document.createElement('span'));
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
    return div;
  }

  /* ── send ── */
  async function send(text) {
    text = text.trim();
    if (!text || busy) return;
    busy = true;
    sendBtn.disabled = true;
    if (suggest) suggest.remove();

    addMessage('user', text);
    history.push({ role: 'user', content: text });
    input.value = '';
    autosize();
    const typing = addTyping();

    try {
      const res = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        credentials: 'same-origin',
        body: JSON.stringify({ messages: history.slice(-8) })
      });
      let data = null;
      try { data = await res.json(); } catch (_) { /* non-JSON error page */ }
      typing.remove();

      if (res.ok && data && data.reply) {
        history.push({ role: 'assistant', content: data.reply });
        addMessage('bot', data.reply, data.sources);
      } else {
        history.pop();   // let the user retry the same question
        addMessage('bot', (data && data.error) || 'Something went wrong. Please try again.');
      }
    } catch (err) {
      typing.remove();
      history.pop();
      addMessage('bot', 'Could not reach the server. Check your connection and try again.');
    } finally {
      busy = false;
      sendBtn.disabled = false;
      input.focus();
    }
  }

  form.addEventListener('submit', e => { e.preventDefault(); send(input.value); });
  input.addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(input.value); }
  });
  if (suggest) {
    suggest.addEventListener('click', e => {
      if (e.target.classList.contains('ai-chip')) send(e.target.textContent);
    });
  }

  function autosize() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 96) + 'px';
  }
  input.addEventListener('input', autosize);
})();
