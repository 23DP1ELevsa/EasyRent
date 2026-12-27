<template>
  <section class="messages-page" :style="viewportStyle">
    <div class="workspace" :class="{ 'has-selection': selectedId }">
      <aside :aria-label="t('chat.title')" class="inbox-pane">
        <div class="inbox-tools">
          <h1>{{ t('chat.title') }}</h1>
          <v-btn-toggle
            v-model="archived"
            class="inbox-tabs"
            color="primary"
            density="comfortable"
            mandatory
          >
            <v-btn :value="false">{{ t('chat.inbox') }}</v-btn>
            <v-btn :value="true">{{ t('chat.archive') }}</v-btn>
          </v-btn-toggle>
          <v-text-field
            v-model="search"
            clearable
            density="compact"
            hide-details
            :label="t('chat.search')"
            maxlength="100"
            prepend-inner-icon="mdi-magnify"
            variant="outlined"
          />
        </div>
        <div class="inbox-scroll">
          <v-alert
            v-if="listError"
            class="ma-3"
            density="compact"
            type="error"
            variant="tonal"
          >
            {{ t('chat.' + listError) }}
            <v-btn size="small" variant="text" @click="loadList()">{{ t('map.retry') }}</v-btn>
          </v-alert>
          <ContentSkeleton v-if="listBusy && items.length === 0" class="ma-3" kind="card" />
          <EmptyState v-else-if="items.length === 0 && !listError" class="ma-3" icon="mdi-message-outline" :title="t(search ? 'chat.noResults' : archived ? 'chat.emptyArchive' : 'chat.empty')" />
          <RouterLink
            v-for="item in items"
            :key="item.id"
            :aria-current="selectedId === item.id ? 'true' : undefined"
            class="conversation-link"
            :class="{ selected: selectedId === item.id }"
            :to="conversationRoute(item.id)"
          >
            <ProviderAvatar :name="item.counterparty.name || ''" :size="42" :src="item.counterparty.photo_url || item.vehicle.photo_url" />
            <div class="conversation-meta">
              <strong>{{ item.counterparty.name || t('chat.former') }}</strong>
              <span>{{ item.vehicle.name || t('listing.untitled') }}</span>
              <small>{{ item.last_message?.body || t(item.last_message ? 'chat.photo' : 'chat.noPreview') }}</small>
            </div>
            <div class="conversation-end">
              <time v-if="item.last_message" :datetime="item.last_message.created_at">{{ dateLabel(item.last_message.created_at) }}</time>
              <v-chip
                v-if="item.unread"
                :aria-label="t('chat.unread', { count: item.unread })"
                color="primary"
                size="x-small"
                variant="flat"
              >{{ item.unread }}</v-chip>
            </div>
          </RouterLink>
          <v-btn
            v-if="nextCursor"
            block
            :loading="listBusy"
            variant="text"
            @click="loadList(true)"
          >{{ t('chat.more') }}</v-btn>
        </div>
      </aside>

      <div class="thread-pane">
        <header v-if="selectedId" class="thread-header">
          <v-btn
            :aria-label="t('chat.back')"
            class="thread-back"
            icon="mdi-arrow-left"
            :title="t('chat.back')"
            :to="conversationRoute()"
            variant="text"
          />
          <template v-if="conversation">
            <ProviderAvatar :name="conversation.counterparty.name || ''" :size="40" :src="conversation.counterparty.photo_url" />
            <h2>{{ conversation.counterparty.name || t('chat.former') }}</h2>
            <v-btn
              :aria-label="archiveLabel"
              :icon="conversation.archived ? 'mdi-archive-arrow-up-outline' : 'mdi-archive-arrow-down-outline'"
              :loading="archiving"
              :title="archiveLabel"
              variant="text"
              @click="changeArchive"
            />
          </template>
        </header>
        <v-alert
          v-if="loadError"
          class="ma-4"
          density="compact"
          type="error"
          variant="tonal"
        >
          {{ t('chat.' + loadError) }}
          <v-btn variant="text" @click="retry">{{ t('map.retry') }}</v-btn>
        </v-alert>
        <ContentSkeleton v-else-if="loading" class="ma-4" kind="card" />
        <EmptyState v-else-if="!conversation" class="ma-auto pa-4" icon="mdi-message-text-outline" :title="t('chat.select')" />
        <template v-else>
          <div class="context-bar">
            <VehiclePhoto v-if="conversation.vehicle.photo_url" class="context-photo" :src="conversation.vehicle.photo_url" />
            <div v-else aria-hidden="true" class="context-photo context-placeholder"><v-icon icon="mdi-steering" /></div>
            <div>
              <RouterLink v-if="conversation.vehicle.listed" :title="t('chat.listing')" :to="vehicleActionRoute(conversation.vehicle.id, 'details')">
                {{ conversation.vehicle.name || t('listing.untitled') }} <v-icon icon="mdi-open-in-new" size="14" />
              </RouterLink>
              <strong v-else>{{ conversation.vehicle.name || t('listing.untitled') }}</strong>
              <small v-if="conversation.reservation" class="booking-link">
                <RouterLink :to="{ path: PROFILE_ROUTE, query: { section: 'reservations', booking: conversation.reservation.id } }">
                  {{ t('chat.booking', { id: conversation.reservation.id }) }}
                </RouterLink>
                <span>{{ t('chat.bookingStatus.' + conversation.reservation.status) }}</span>
              </small>
            </div>
          </div>
          <div ref="history" class="history" tabindex="0" @scroll.passive="onScroll">
            <v-btn
              v-if="hasOlder"
              class="older"
              :loading="loadingOlder"
              size="small"
              variant="tonal"
              @click="older"
            >{{ t('chat.older') }}</v-btn>
            <EmptyState v-if="messages.length === 0" icon="mdi-message-outline" :title="t('chat.noMessages')" />
            <template v-for="(message, index) in messages" :key="message.id">
              <div v-if="dayLabel(message.created_at) !== dayLabel(messages[index - 1]?.created_at)" class="date-separator">{{ dayLabel(message.created_at) }}</div>
              <article class="bubble" :class="{ outgoing: message.mine }">
                <ChatPhoto v-if="message.photo_url" :url="message.photo_url" @resize="pinned && bottom()" />
                <p v-if="message.body">{{ message.body }}</p>
                <div class="bubble-meta">
                  <time :datetime="message.created_at">{{ time.format(new Date(message.created_at)) }}</time>
                  <v-icon
                    v-if="message.mine"
                    :aria-label="t(message.read ? 'chat.read' : 'chat.sent')"
                    :color="message.read ? 'primary' : undefined"
                    :icon="message.read ? 'mdi-check-all' : 'mdi-check'"
                    role="img"
                    size="16"
                    :title="t(message.read ? 'chat.read' : 'chat.sent')"
                  />
                  <ReportButton v-else target="message" :target-id="message.id">
                    <template #activator="{ open, title }">
                      <v-menu location="bottom end">
                        <template #activator="{ props: menu }">
                          <v-btn
                            v-bind="menu"
                            :aria-label="t('chat.messageActions')"
                            icon="mdi-dots-horizontal"
                            size="small"
                            variant="text"
                          />
                        </template>
                        <v-list density="compact">
                          <v-list-item prepend-icon="mdi-flag-outline" :title="title" @click="open" />
                        </v-list>
                      </v-menu>
                    </template>
                  </ReportButton>
                </div>
              </article>
            </template>
          </div>

          <div v-if="!pinned && messages.some(message => !message.mine && !message.read)" class="jump-to-new">
            <v-btn
              append-icon="mdi-arrow-down"
              color="primary"
              size="small"
              variant="tonal"
              @click="bottom"
            >{{ t('chat.incoming') }}</v-btn>
          </div>
          <div class="composer">
            <v-alert
              v-if="actionError"
              class="mb-2"
              density="compact"
              type="error"
              variant="tonal"
            >{{ t('chat.' + actionError) }}</v-alert>
            <form v-if="conversation.can_send" @submit.prevent="sendMessage">
              <div v-if="preview" class="attachment">
                <img :alt="t('chat.photo')" :src="preview">
                <span>{{ file.name }}</span>
                <v-btn
                  :aria-label="t('chat.removePhoto')"
                  :disabled="sending"
                  icon="mdi-close"
                  size="small"
                  variant="text"
                  @click="file = null"
                />
              </div>
              <div class="composer-controls">
                <input
                  ref="picker"
                  accept="image/jpeg,image/png,image/webp"
                  hidden
                  type="file"
                  @change="pickPhoto"
                >
                <v-btn
                  :aria-label="t('chat.attach')"
                  :disabled="sending"
                  icon="mdi-image-plus-outline"
                  :title="t('chat.attach')"
                  variant="text"
                  @click="picker.click()"
                />
                <textarea
                  v-model="text"
                  :aria-label="t('chat.input')"
                  :disabled="sending"
                  maxlength="4000"
                  :placeholder="t('chat.input')"
                  rows="2"
                />
                <v-btn
                  :aria-label="t('chat.send')"
                  color="primary"
                  :disabled="!text.trim() && !file"
                  icon="mdi-send"
                  :loading="sending"
                  :title="t('chat.send')"
                  type="submit"
                />
              </div>
            </form>
            <p v-else class="unavailable">{{ t(conversation.send_restricted ? 'chat.sendRestricted' : 'chat.unavailable') }}</p>
          </div>
        </template>
      </div>
    </div>
  </section>
</template>

<script setup>
  import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
  import { useRoute } from 'vue-router'
  import ChatPhoto from '@/components/ChatPhoto.vue'
  import ContentSkeleton from '@/components/ContentSkeleton.vue'
  import EmptyState from '@/components/EmptyState.vue'
  import { read } from '@/components/handover/api'
  import ProviderAvatar from '@/components/ProviderAvatar.vue'
  import ReportButton from '@/components/ReportButton.vue'
  import { useChatThread } from '@/components/useChatThread'
  import VehiclePhoto from '@/components/VehiclePhoto.vue'
  import { conversationRoute, PROFILE_ROUTE, vehicleActionRoute } from '@/router/paths'
  import { chatError, chatUnread, chatUpdates, conversationsUrl, useChatPolling } from '@/stores/chat'
  import { useLocale } from '@/stores/locale'

  const route = useRoute()
  const { t, getIntlLocale } = useLocale()
  const selectedId = computed(() => {
    const value = Number(route.query.conversation)
    return Number.isSafeInteger(value) && value > 0 ? value : null
  })
  const {
    conversation, messages, history, hasOlder, pinned, loading, loadingOlder, loadError, actionError, text, file,
    sending, archiving, onScroll, bottom, receive, older, send, archive, retry, cursor,
  } = useChatThread(selectedId)
  const archiveLabel = computed(() => t(conversation.value?.archived ? 'chat.restore' : 'chat.archiveAction'))
  const search = ref('')
  const archived = ref(false)
  const items = ref([])
  const nextCursor = ref(null)
  const listBusy = ref(false)
  const listError = ref('')
  const preview = ref(null)
  const picker = ref(null)
  const viewportStyle = ref({})
  const viewport = window.visualViewport
  let listRequest
  let listTimer
  let refreshTimer
  let loadedMore = false
  let needsRefresh = false
  let lastActivity = null

  const day = computed(() => new Intl.DateTimeFormat(getIntlLocale(), { dateStyle: 'medium' }))
  const time = computed(() => new Intl.DateTimeFormat(getIntlLocale(), { timeStyle: 'short' }))
  const dayLabel = value => value ? day.value.format(new Date(value)) : ''
  const dateLabel = value => dayLabel(value) === dayLabel(Date.now()) ? time.value.format(new Date(value)) : dayLabel(value)

  async function loadList (append = false, quiet = false) {
    listRequest?.abort()
    const request = listRequest = new AbortController()
    const params = new URLSearchParams({ archived: archived.value ? '1' : '0' })
    if (search.value?.trim()) params.set('q', search.value.trim())
    if (append && nextCursor.value) params.set('cursor', nextCursor.value)
    if (!quiet) listBusy.value = true
    listError.value = ''
    try {
      const result = await read(conversationsUrl + '?' + params, { signal: request.signal })
      if (request.signal.aborted) return
      needsRefresh = false
      if (append) {
        const seen = new Set(items.value.map(item => item.id))
        items.value = [...items.value, ...result.items.filter(item => !seen.has(item.id))]
        loadedMore = true
      } else if (quiet && loadedMore && result.next_cursor) {
        const refreshed = new Set(result.items.map(item => item.id))
        items.value = [...result.items, ...items.value.filter(item => !refreshed.has(item.id))]
        return
      } else {
        items.value = result.items
        loadedMore = false
      }
      nextCursor.value = result.next_cursor
    } catch (error) {
      if (!request.signal.aborted) {
        if (quiet) needsRefresh = true
        else listError.value = chatError(error)
      }
    } finally {
      if (!request.signal.aborted) listBusy.value = false
    }
  }

  watch([search, archived], ([query, archiveMode], previous, onCleanup) => {
    listRequest?.abort()
    clearTimeout(refreshTimer)
    items.value = []
    nextCursor.value = null
    loadedMore = false
    listBusy.value = true
    listTimer = setTimeout(() => loadList(), previous?.[1] === archiveMode && query ? 250 : 0)
    onCleanup(() => clearTimeout(listTimer))
  }, { immediate: true })

  function refreshList () {
    clearTimeout(refreshTimer)
    refreshTimer = setTimeout(() => {
      if (listBusy.value) needsRefresh = true
      else loadList(false, true)
    }, 200)
  }

  watch(chatUnread, refreshList)

  useChatPolling(() => conversation.value?.id ?? (selectedId.value && !loadError.value ? false : 'inbox'), async signal => {
    const active = conversation.value?.id
    const result = await chatUpdates(signal, active ? { conversation: active, after: cursor() } : {})
    if (needsRefresh || (lastActivity !== null && lastActivity !== result.latest_message_id)) refreshList()
    lastActivity = result.latest_message_id
    if (active) await receive(result)
    return result.more && !document.hidden ? 50 : undefined
  }, () => document.hidden ? 120_000 : (conversation.value ? 5000 : 15_000))

  watch(file, (image, _, onCleanup) => {
    preview.value = image ? URL.createObjectURL(image) : null
    const url = preview.value
    if (url) onCleanup(() => URL.revokeObjectURL(url))
  })

  function pickPhoto (event) {
    const image = event.target.files?.[0]
    event.target.value = ''
    if (!image) return
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(image.type) || image.size > 1536 * 1024) {
      actionError.value = 'invalidPhoto'
      return
    }
    actionError.value = ''
    file.value = image
  }

  async function sendMessage () {
    if (await send()) refreshList()
  }

  async function changeArchive () {
    const result = await archive()
    if (!result) return
    if (archived.value === result.archived) loadList()
    else archived.value = result.archived
  }

  function fitViewport () {
    viewportStyle.value = viewport?.scale === 1
      ? { '--chat-visible-height': viewport.height + 'px', '--chat-offset': Math.max(0, viewport.pageTop) + 'px' }
      : {}
  }

  onMounted(() => {
    fitViewport()
    window.addEventListener('resize', fitViewport)
    window.addEventListener('scroll', fitViewport, { passive: true })
    viewport?.addEventListener('resize', fitViewport)
    viewport?.addEventListener('scroll', fitViewport)
  })
  onBeforeUnmount(() => {
    listRequest?.abort()
    clearTimeout(listTimer)
    clearTimeout(refreshTimer)
    window.removeEventListener('resize', fitViewport)
    window.removeEventListener('scroll', fitViewport)
    viewport?.removeEventListener('resize', fitViewport)
    viewport?.removeEventListener('scroll', fitViewport)
  })
</script>

<style scoped>
.messages-page { height: calc(var(--chat-visible-height, 100dvh) - max(0px, var(--v-layout-top, 0px) - var(--chat-offset, 0px))); padding: clamp(12px, 2.5vw, 32px); background: var(--er-page-bg); color: var(--er-text); }
.workspace { display: grid; grid-template-columns: minmax(290px, 360px) minmax(0, 1fr); height: 100%; max-width: 1260px; margin: auto; overflow: hidden; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-lg); background: var(--er-surface); box-shadow: var(--er-shadow-sm); }
.inbox-pane, .thread-pane { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
.inbox-pane { border-inline-end: 1px solid var(--er-stroke); }
.inbox-tools { display: grid; gap: 12px; padding: 18px; border-bottom: 1px solid var(--er-stroke); }
h1 { font-family: var(--er-display-font); font-size: 1.65rem; line-height: 1.2; }
.inbox-tabs { justify-self: start; border: 1px solid var(--er-stroke); border-radius: 12px; }
.inbox-scroll, .history { min-height: 0; flex: 1 1 0; overflow-y: auto; overscroll-behavior: contain; }
.conversation-link { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 10px; padding: 13px 15px; border-bottom: 1px solid var(--er-stroke); color: inherit; text-decoration: none; }
.conversation-link:hover, .conversation-link.selected { background: var(--er-primary-soft); }
.conversation-meta, .conversation-end { display: grid; gap: 3px; }
.conversation-meta > * { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.conversation-meta span, .conversation-meta small, .conversation-end { color: var(--er-text-muted); font-size: .79rem; }
.conversation-end { justify-items: end; align-self: start; font-size: .71rem; }
.thread-header, .context-bar { display: flex; align-items: center; gap: 12px; padding: 10px 16px; border-bottom: 1px solid var(--er-stroke); }
.thread-header h2 { flex: 1; min-width: 0; line-height: 1.25; font-size: 1.16rem; overflow-wrap: anywhere; }
.thread-back { display: none; }
.context-bar { background: var(--er-bg-soft); font-size: .875rem; overflow-wrap: anywhere; }
.context-bar a { color: var(--er-primary-strong); font-weight: 700; }
.context-photo { flex: 0 0 64px; --vehicle-photo-height: 45px; border-radius: 8px; }
.context-placeholder { display: grid; place-items: center; height: 45px; color: var(--er-text-muted); background: var(--er-surface); }
.booking-link { display: flex; flex-wrap: wrap; gap: 3px 8px; color: var(--er-text-muted); }
.history { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; padding: 12px clamp(12px, 3vw, 30px); background: var(--er-page-bg); overflow-anchor: none; }
.older, .date-separator { align-self: center; }
.date-separator { margin-block: 4px; color: var(--er-text-muted); font-size: .76rem; }
.bubble { flex: 0 0 auto; max-width: min(80%, 620px); padding: 8px 12px; border: 1px solid var(--er-stroke); border-radius: 6px 16px 16px; background: var(--er-surface); }
.bubble.outgoing { align-self: flex-end; border-radius: 16px 6px 16px 16px; background: var(--er-primary-soft); }
.bubble p { white-space: pre-wrap; overflow-wrap: anywhere; font-size: .92rem; }
.bubble-meta { display: flex; align-items: center; justify-content: flex-end; gap: 5px; margin-top: 3px; color: var(--er-text-muted); font-size: .72rem; }
.jump-to-new { display: flex; justify-content: center; padding: 4px; }
.composer { flex: none; padding: 10px 14px max(10px, env(safe-area-inset-bottom)); border-top: 1px solid var(--er-stroke); }
.composer-controls { display: flex; align-items: center; gap: 8px; }
.composer textarea { flex: 1; min-width: 0; padding: 8px 10px; resize: none; border: 1px solid var(--er-stroke); border-radius: 12px; font-size: 16px; line-height: 1.3; color: var(--er-text); background: var(--er-bg-soft); }
.attachment { display: flex; align-items: center; gap: 8px; padding: 0 0 8px; font-size: .82rem; }
.attachment img { width: 42px; height: 42px; border-radius: 8px; object-fit: cover; }
.attachment span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.unavailable { font-size: .85rem; color: var(--er-text-muted); }
@media (max-width: 959px) {
  .messages-page { padding: 0; }
  .workspace { grid-template-columns: minmax(0, 1fr); border: 0; border-radius: 0; }
  .inbox-pane { border: 0; }
  .thread-pane, .has-selection .inbox-pane { display: none; }
  .has-selection .thread-pane { display: flex; }
  .thread-back { display: inline-flex; }
  .thread-header, .context-bar { gap: 8px; padding: 6px 10px; }
}
</style>
