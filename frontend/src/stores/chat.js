import { shallowRef, watch } from 'vue'
import { read } from '@/components/handover/api'
import { useLocale } from '@/stores/locale'
import { useNotifications } from '@/stores/notifications'

export const chatBase = '/api/messages'
export const conversationsUrl = chatBase + '/conversations'
export const chatUnread = shallowRef(0)
export const noticeReads = shallowRef(null)
let latestSeen = null
let readRevision = 0

export function resetChatActivity () {
  chatUnread.value = 0
  noticeReads.value = null
  latestSeen = null
  readRevision++
}

export function applyChatRead (result) {
  chatUnread.value = result.unread
  noticeReads.value = { unread: result.notices_unread }
  readRevision++
}

export async function chatUpdates (signal, params = {}) {
  const revision = readRevision
  const result = await read(chatBase + '/updates?' + new URLSearchParams(params), { signal })
  signal.throwIfAborted()
  const visit = result.latest_outside
  if (latestSeen !== null && visit?.id > latestSeen && !document.hidden) {
    const { t } = useLocale()
    useNotifications().notifyInfo(t('chat.incoming'))
  }
  if (!document.hidden || latestSeen === null) {
    latestSeen = Math.max(latestSeen ?? 0, result.latest_message_id)
  }
  if (revision === readRevision) {
    chatUnread.value = result.unread
  }
  return result
}

export function useChatPolling (source, run, interval) {
  watch(source, (enabled, _, onCleanup) => {
    if (!enabled) {
      return
    }
    const controller = new AbortController()
    let timer
    let busy = false
    let failures = 0
    const schedule = (delay = interval()) => {
      if (controller.signal.aborted) {
        return
      }
      clearTimeout(timer)
      timer = setTimeout(tick, delay)
    }
    async function tick () {
      if (busy || controller.signal.aborted) {
        return
      }
      busy = true
      let next
      try {
        next = await run(controller.signal)
        failures = 0
      } catch {
        failures = Math.min(failures + 1, 4)
        next = Math.min(120_000, interval() * 2 ** failures)
      } finally {
        busy = false
        schedule(next)
      }
    }
    const visibility = () => schedule(document.hidden ? interval() : 0)
    document.addEventListener('visibilitychange', visibility)
    window.addEventListener('online', visibility)
    onCleanup(() => {
      controller.abort()
      clearTimeout(timer)
      document.removeEventListener('visibilitychange', visibility)
      window.removeEventListener('online', visibility)
    })
    schedule(document.hidden ? interval() : 0)
  }, { immediate: true })
}

export function chatError (error) {
  if (error?.status === 429) {
    return 'rateLimit'
  }
  if ([403, 404, 409].includes(error?.status)) {
    return 'unavailable'
  }
  if ([413, 422].includes(error?.status)) {
    return 'invalid'
  }
  return 'failed'
}

export async function chatSendError (error) {
  if (error instanceof Response && error.status === 403) {
    const data = await error.json().catch(() => null)
    if (data?.code === 'action_restricted') {
      return 'sendRestricted'
    }
  }
  return chatError(error)
}
