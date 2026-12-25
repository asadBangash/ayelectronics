<template>
  <div v-if="enabled" class="copilot-root">
    <button type="button" class="copilot-fab" aria-label="AI Copilot" @click="open = !open">
      <MessageOutlined />
    </button>

    <div v-if="open" class="copilot-panel" :class="{ 'copilot-panel--dark': ui.dark }">
      <div class="copilot-header">
        <div>
          <strong>AI Copilot</strong>
          <div class="copilot-sub">Admin assistant</div>
        </div>
        <a-space>
          <a-button type="text" size="small" @click="startNewChat" title="New chat">
            <PlusOutlined />
          </a-button>
          <a-button type="text" size="small" @click="open = false">
            <CloseOutlined />
          </a-button>
        </a-space>
      </div>

      <div ref="scrollEl" class="copilot-messages">
        <div
          v-for="(m, i) in messages"
          :key="i"
          class="copilot-bubble"
          :class="'copilot-bubble--' + m.role"
        >
          {{ m.text }}
        </div>
        <div v-if="loading" class="copilot-typing">Assistant is thinking…</div>
      </div>

      <div class="copilot-footer">
        <a-textarea
          v-model:value="draft"
          :auto-size="{ minRows: 1, maxRows: 4 }"
          placeholder="Ask about stock, sales, navigation…"
          :disabled="loading"
          @pressEnter="onEnter"
        />
        <a-button type="primary" :loading="loading" @click="send">Send</a-button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, watch, nextTick, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import { MessageOutlined, CloseOutlined, PlusOutlined } from '@ant-design/icons-vue';
import { useUiStore } from '../stores/ui';
import { useAuthStore } from '../stores/auth';
import copilotHttp from '../lib/copilotHttp';

const ui = useUiStore();
const auth = useAuthStore();
const route = useRoute();

const enabled = ref(true);
const configured = ref(false);
const open = ref(false);
const loading = ref(false);
const draft = ref('');
const conversationId = ref(null);
const messages = ref([]);
const scrollEl = ref(null);
const userName = ref('');

function greet() {
  messages.value = [{
    role: 'assistant',
    text: `Hi${userName.value ? ', ' + userName.value : ''}! I know Stocky Next (this admin at /next). Ask about products, stock, sales, reports, or where to click.`,
  }];
  if (!configured.value) {
    messages.value.push({
      role: 'system',
      text: 'OPENAI_API_KEY is not set on the server. The widget works, but AI replies need that key in .env.',
    });
  }
}

async function loadBootstrap() {
  try {
    const data = await copilotHttp.bootstrap();
    configured.value = !!data.configured;
    userName.value = data.user_name || auth.username || '';
    enabled.value = data.enabled !== false;
  } catch (e) {
    enabled.value = false;
  }
}

function startNewChat() {
  conversationId.value = null;
  greet();
}

function pageContext() {
  return {
    url: window.location.href,
    title: document.title,
    vue_route: route.fullPath,
    route_name: route.name,
  };
}

async function send() {
  const text = (draft.value || '').trim();
  if (!text || loading.value) return;
  draft.value = '';
  messages.value.push({ role: 'user', text });
  loading.value = true;
  await scrollBottom();
  try {
    const data = await copilotHttp.chat({
      message: text,
      conversation_id: conversationId.value,
      page_context: pageContext(),
    });
    conversationId.value = data.conversation_id;
    messages.value.push({ role: 'assistant', text: data.reply || 'No response.' });
  } catch (e) {
    messages.value.push({ role: 'system', text: 'Could not reach Copilot. Try again.' });
  } finally {
    loading.value = false;
    await scrollBottom();
  }
}

function onEnter(e) {
  if (!e.shiftKey) {
    e.preventDefault();
    send();
  }
}

async function scrollBottom() {
  await nextTick();
  const el = scrollEl.value;
  if (el) el.scrollTop = el.scrollHeight;
}

watch(open, (v) => {
  if (v && messages.value.length === 0) greet();
});

onMounted(() => {
  // After get_user_auth finishes so copilot never steals the boot redirect.
  window.setTimeout(async () => {
    await loadBootstrap();
    greet();
    if (enabled.value) open.value = true;
  }, 2000);
});
</script>

<style scoped>
.copilot-root {
  position: relative;
  z-index: 1100;
}
.copilot-fab {
  position: fixed;
  right: 24px;
  bottom: 88px;
  width: 56px;
  height: 56px;
  border-radius: 50%;
  border: none;
  cursor: pointer;
  color: #fff;
  font-size: 22px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, #7c3aed, #5b21b6);
  box-shadow: 0 8px 28px rgba(124, 58, 237, 0.45);
}
.copilot-panel {
  position: fixed;
  right: 24px;
  bottom: 160px;
  width: min(400px, calc(100vw - 32px));
  height: min(560px, calc(100vh - 120px));
  display: flex;
  flex-direction: column;
  border-radius: 14px;
  box-shadow: 0 16px 48px rgba(0, 0, 0, 0.18);
  background: #fff;
  border: 1px solid #e8e8e8;
  z-index: 1100;
  overflow: hidden;
}
.copilot-panel--dark {
  background: #141414;
  border-color: #303030;
}
.copilot-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px 14px;
  background: linear-gradient(135deg, #f5f3ff, #ede9fe);
  border-bottom: 1px solid #e9e4f5;
}
.copilot-panel--dark .copilot-header {
  background: #1f1f1f;
  border-color: #303030;
}
.copilot-sub {
  font-size: 12px;
  opacity: 0.65;
}
.copilot-messages {
  flex: 1;
  overflow-y: auto;
  padding: 14px;
  background: #fafafa;
}
.copilot-panel--dark .copilot-messages {
  background: #0a0a0a;
}
.copilot-bubble {
  max-width: 92%;
  margin-bottom: 10px;
  padding: 10px 12px;
  border-radius: 12px;
  font-size: 13px;
  line-height: 1.5;
  white-space: pre-wrap;
  word-break: break-word;
}
.copilot-bubble--user {
  margin-left: auto;
  background: #7c3aed;
  color: #fff;
}
.copilot-bubble--assistant {
  background: #fff;
  border: 1px solid #e5e7eb;
}
.copilot-panel--dark .copilot-bubble--assistant {
  background: #1f1f1f;
  border-color: #333;
  color: #f0f0f0;
}
.copilot-bubble--system {
  background: #fff7e6;
  color: #874d00;
  font-size: 12px;
  max-width: 100%;
}
.copilot-typing {
  font-size: 12px;
  opacity: 0.6;
}
.copilot-footer {
  display: flex;
  gap: 8px;
  padding: 12px;
  border-top: 1px solid #eee;
  align-items: flex-end;
}
.copilot-panel--dark .copilot-footer {
  border-color: #303030;
}
</style>