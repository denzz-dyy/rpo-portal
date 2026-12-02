<?php
/**
 * RPO Portal — floating AI chat widget (included by footer.php for signed-in users).
 * Hidden entirely until an API key is configured (config/ai.php).
 */
require_once __DIR__ . '/../config/ai.php';
if (!is_logged_in() || !ai_is_configured()) return;
?>
<div id="ai-chat" class="ai-chat" data-endpoint="/rpo-portal/ai/chat.php"
     data-csrf="<?= htmlspecialchars(csrf_token('ai_chat')) ?>">
  <button type="button" class="ai-chat-fab" id="ai-chat-toggle" aria-label="Open RPO Assistant" aria-expanded="false" aria-controls="ai-chat-panel">
    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
    </svg>
  </button>

  <section class="ai-chat-panel" id="ai-chat-panel" role="dialog" aria-label="RPO Assistant" hidden>
    <header class="ai-chat-header">
      <div>
        <strong>RPO Assistant</strong>
        <span class="ai-chat-sub">Ask about the portal or find research</span>
      </div>
      <div class="d-flex align-center gap-1">
        <button type="button" class="ai-chat-close" id="ai-chat-clear" aria-label="Clear conversation" title="Clear conversation" style="font-size:.78rem;width:auto;padding:4px 8px">Clear</button>
        <button type="button" class="ai-chat-close" id="ai-chat-close" aria-label="Close assistant">&times;</button>
      </div>
    </header>

    <div class="ai-chat-log" id="ai-chat-log" aria-live="polite">
      <div class="ai-msg ai-msg-bot">
        <p>Hi! I can explain how submissions, forms and lab bookings work, or help you find related research in the directory.</p>
      </div>
      <div class="ai-suggestions" id="ai-suggestions">
        <button type="button" class="ai-chip">How do I submit my research?</button>
        <button type="button" class="ai-chip">How do I book the lab?</button>
        <button type="button" class="ai-chip">Find research about IoT</button>
      </div>
    </div>

    <form class="ai-chat-form" id="ai-chat-form" autocomplete="off">
      <textarea id="ai-chat-input" rows="1" maxlength="1000" placeholder="Type your question…" aria-label="Your question"></textarea>
      <button type="submit" class="btn btn-primary btn-sm" id="ai-chat-send">Send</button>
    </form>
    <p class="ai-chat-note">AI can make mistakes. Confirm important details with the RPO office.</p>
  </section>
</div>
<script src="/rpo-portal/assets/js/chat.js?v=<?= filemtime(__DIR__ . '/../assets/js/chat.js') ?>"></script>
