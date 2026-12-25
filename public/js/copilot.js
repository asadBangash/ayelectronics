(function () {
  'use strict';

  var cfg = window.COPILOT_CONFIG || {};
  if (!cfg.enabled) return;

  var state = {
    open: false,
    conversationId: null,
    sending: false,
  };

  var fab = document.getElementById('copilot-fab');
  var panel = document.getElementById('copilot-panel');
  var messagesEl = document.getElementById('copilot-messages');
  var input = document.getElementById('copilot-input');
  var sendBtn = document.getElementById('copilot-send');
  var typing = document.getElementById('copilot-typing');
  var btnClose = document.getElementById('copilot-close');
  var btnNew = document.getElementById('copilot-new-chat');

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  function pageContext() {
    return {
      url: window.location.href,
      title: document.title,
      path: window.location.pathname,
    };
  }

  function appendMessage(role, text) {
    var div = document.createElement('div');
    div.className = 'copilot-msg ' + role;
    div.textContent = text;
    messagesEl.appendChild(div);
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  function setTyping(on) {
    typing.classList.toggle('visible', on);
  }

  function toggle(open) {
    state.open = open !== undefined ? open : !state.open;
    panel.classList.toggle('open', state.open);
    if (state.open) input.focus();
  }

  function newChat() {
    state.conversationId = null;
    messagesEl.innerHTML = '';
    appendMessage(
      'assistant',
      'Hi' + (cfg.userName ? ', ' + cfg.userName : '') + '! Ask me about products, stock, sales, dashboard figures, or where to click in the admin. I can check live data when you have permission.'
    );
    if (!cfg.configured) {
      appendMessage('system', 'Note: OPENAI_API_KEY is not set on the server yet. Guidance tools may be limited until it is configured.');
    }
  }

  async function post(url, body) {
    var res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrf(),
        Accept: 'application/json',
      },
      credentials: 'same-origin',
      body: JSON.stringify(body || {}),
    });
    return res.json();
  }

  async function send() {
    var text = (input.value || '').trim();
    if (!text || state.sending) return;

    state.sending = true;
    sendBtn.disabled = true;
    appendMessage('user', text);
    input.value = '';
    setTyping(true);

    try {
      var data = await post(cfg.chatUrl, {
        message: text,
        conversation_id: state.conversationId,
        page_context: pageContext(),
      });
      state.conversationId = data.conversation_id || state.conversationId;
      appendMessage('assistant', data.reply || 'No response.');
    } catch (e) {
      appendMessage('system', 'Could not reach the assistant. Check your connection and try again.');
    } finally {
      setTyping(false);
      state.sending = false;
      sendBtn.disabled = false;
    }
  }

  fab.addEventListener('click', function () {
    toggle();
  });
  btnClose.addEventListener('click', function () {
    toggle(false);
  });
  btnNew.addEventListener('click', newChat);
  sendBtn.addEventListener('click', send);
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      send();
    }
  });

  newChat();
})();