<template>
  <v-dialog v-model="open" :aria-label="copy.title" max-width="460" scrollable>
    <template #activator="{ props: activator }">
      <v-btn
        v-bind="activator"
        :aria-label="copy.title + ' · ' + copy.unread + ' ' + unread"
        class="notice-bell"
        icon
        size="44"
        :title="copy.title"
        variant="text"
      >
        <v-badge color="error" :content="unread" :max="99" :model-value="unread > 0">
          <v-icon icon="mdi-bell-outline" size="23" />
        </v-badge>
      </v-btn>
    </template>
    <v-card class="inbox" rounded="xl">
      <header>
        <h2>{{ copy.title }}</h2>
        <v-btn
          v-if="!admin"
          :aria-label="copy.settings"
          icon="mdi-cog-outline"
          :title="copy.settings"
          variant="text"
          @click="settings"
        />
        <v-btn :aria-label="t('map.close')" icon="mdi-close" variant="text" @click="open = false" />
      </header>
      <div class="summary">
        <span>{{ copy.unread }} · {{ unread }}</span>
        <v-btn
          v-if="unread"
          color="primary"
          :disabled="busy"
          size="small"
          variant="text"
          @click="mark()"
        >{{ copy.readAll }}</v-btn>
      </div>
      <v-progress-linear v-if="busy && items.length" color="primary" indeterminate />
      <v-card-text class="pa-2">
        <v-alert v-if="failed" density="compact" type="error" variant="tonal">
          {{ copy.error }}
          <v-btn variant="text" @click="load()">{{ t('map.retry') }}</v-btn>
        </v-alert>
        <ContentSkeleton v-else-if="busy && items.length === 0" />
        <EmptyState v-else-if="items.length === 0" icon="mdi-bell-outline" :title="copy.empty" :description="admin ? undefined : t('ux.noNoticesHint')">
          <v-btn v-if="!admin" variant="text" @click="settings">{{ copy.settings }}</v-btn>
        </EmptyState>
        <article v-for="item in items" :key="item.id" :class="{ unread: !item.read }">
          <button class="item" :disabled="busy" type="button" @click="visit(item)">
            <v-icon :icon="icons[item.target]" size="21" />
            <span>
              <small>{{ item.conversation ? t('chat.title') : '#' + item.booking }} · {{ actTime(item.created_at) }}</small>
              {{ item.message }}
            </span>
          </button>
          <v-btn
            v-if="!item.read"
            :aria-label="copy.read + ' · ' + (item.conversation ? t('chat.title') : '#' + item.booking)"
            color="primary"
            :disabled="busy"
            icon="mdi-check"
            size="44"
            :title="copy.read"
            variant="text"
            @click="mark(item)"
          />
        </article>
        <v-btn
          v-if="more"
          block
          :disabled="busy"
          variant="text"
          @click="load(true)"
        >{{ copy.more }}</v-btn>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
  import { useRouter } from 'vue-router'
  import { ADMIN_ROUTE, conversationRoute, PROFILE_ROUTE } from '@/router/paths'
  import { noticeReads } from '@/stores/chat'
  import { useLocale } from '@/stores/locale'
  import ContentSkeleton from './ContentSkeleton.vue'
  import EmptyState from './EmptyState.vue'
  import { read } from './handover/api'
  import { actTime } from './handover/return'

  const props = defineProps({ admin: Boolean })
  const { t, locale } = useLocale()
  const copy = computed(() => t('notices'))
  const router = useRouter()
  const open = ref(false)
  const busy = ref(false)
  const failed = ref(false)
  const unread = ref(0)
  const items = ref([])
  const more = ref(false)
  const icons = {
    booking: 'mdi-calendar-check-outline', contract: 'mdi-file-document-outline', claim: 'mdi-scale-balance',
    handover: 'mdi-key-outline', return: 'mdi-clipboard-check-outline',
    messages: 'mdi-message-text-outline',
  }
  const base = '/api/notifications'
  let revision = 0
  let timer

  async function count () {
    if (open.value || busy.value || document.hidden) return
    const current = ++revision
    try {
      const result = await read(base + '?count_only=1')
      if (current === revision) unread.value = result.unread
    } catch {
      // The next poll retries. Show errors only when the inbox is open.
    }
  }

  async function load (append = false) {
    const current = ++revision
    busy.value = true
    failed.value = false
    if (!append) {
      items.value = []
      more.value = false
    }
    try {
      const result = await read(base + (append ? '?before=' + items.value.at(-1).id : ''))
      if (current !== revision) return
      items.value.push(...result.items)
      more.value = result.more
      unread.value = result.unread
    } catch {
      if (current === revision) failed.value = true
    } finally {
      if (current === revision) busy.value = false
    }
  }

  async function mark (item) {
    const current = ++revision
    busy.value = true
    failed.value = false
    try {
      const result = await read(base + '/read' + (item ? '/' + item.id : ''), { method: 'PATCH' })
      if (current !== revision) return
      unread.value = result.unread
      for (const row of items.value) {
        if (!item || row.id === item.id) row.read = true
      }
    } catch {
      if (current === revision) failed.value = true
    } finally {
      if (current === revision) busy.value = false
    }
  }

  function visit (item) {
    if (!item.read) mark(item)
    open.value = false
    if (item.conversation) {
      router.push(conversationRoute(item.conversation))
      return
    }
    const query = props.admin
      ? { q: item.booking, claim: item.booking }
      : { section: 'reservations', booking: item.booking, target: item.target }
    const notice = router.currentRoute.value.query.notice === String(item.id) ? undefined : item.id
    router.push({ path: props.admin ? ADMIN_ROUTE + '/claims' : PROFILE_ROUTE, query: { ...query, notice } })
  }

  function settings () {
    open.value = false
    router.push({ path: PROFILE_ROUTE, query: { section: 'notifications' } })
  }

  watch([open, locale], () => {
    if (open.value) load()
  })
  watch(noticeReads, result => {
    if (!result) return
    unread.value = result.unread
    if (open.value) load()
  })
  onMounted(() => {
    count()
    timer = setInterval(count, 60_000)
    document.addEventListener('visibilitychange', count)
  })
  onUnmounted(() => {
    revision++
    clearInterval(timer)
    document.removeEventListener('visibilitychange', count)
  })
</script>

<style scoped>
.notice-bell { color: inherit; }
.inbox { background: var(--er-surface); color: var(--er-text); max-height: min(660px, 85dvh); }
header, .summary, article, .item { display: flex; align-items: center; }
header { padding: 10px 8px 0 20px; }
h2 { flex: 1; font-size: 1.18rem; font-weight: 800; overflow-wrap: anywhere; }
.summary { padding: 4px 12px 10px 20px; justify-content: space-between; flex-wrap: wrap; border-bottom: 1px solid var(--er-stroke); }
.summary, small { color: var(--er-text-muted); font-size: .79rem; }
article { border-radius: 14px; margin-bottom: 4px; padding-right: 4px; }
.unread { background: var(--er-primary-soft); font-weight: 700; }
.item { flex: 1; min-width: 0; gap: 12px; text-align: start; padding: 12px; font-size: .9rem; line-height: 1.4; overflow-wrap: anywhere; border-radius: inherit; }
.item:hover { background: var(--er-bg-soft); }
.item i { color: var(--er-primary-strong); }
small { display: block; font-weight: 500; margin-bottom: 4px; }
</style>
