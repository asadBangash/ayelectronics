@if(config('copilot.enabled') && Auth::check() && !in_array((int) Auth::user()->role_id, config('copilot.blocked_role_ids', []), true))
<link rel="stylesheet" href="{{ asset('css/copilot.css') }}">
<div id="copilot-root" aria-live="polite">
  <button type="button" id="copilot-fab" title="AI Copilot" aria-label="Open AI Copilot">
    <i class="fa fa-comments"></i>
  </button>
  <div id="copilot-panel" role="dialog" aria-label="AI Copilot chat">
    <div class="copilot-header">
      <div>
        <h4>AI Copilot <small>Admin assistant</small></h4>
      </div>
      <div class="copilot-toolbar">
        <button type="button" id="copilot-new-chat" title="New conversation"><i class="fa fa-plus"></i></button>
        <button type="button" id="copilot-close" title="Close"><i class="fa fa-times"></i></button>
      </div>
    </div>
    <div id="copilot-messages"></div>
    <div id="copilot-typing" class="copilot-typing">Assistant is thinking…</div>
    <div id="copilot-composer">
      <textarea id="copilot-input" rows="1" placeholder="Ask about stock, sales, navigation…" maxlength="4000"></textarea>
      <button type="button" id="copilot-send">Send</button>
    </div>
  </div>
</div>
<script>
  window.COPILOT_CONFIG = {
    enabled: true,
    configured: {{ config('copilot.api_key') ? 'true' : 'false' }},
    userName: @json(Auth::user()->name),
    chatUrl: @json(route('copilot.chat')),
  };
</script>
<script src="{{ asset('js/copilot.js') }}" defer></script>
@endif