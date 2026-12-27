import { nextTick, ref, shallowRef, watch } from 'vue'
import { read } from '@/components/handover/api'
import { applyChatRead, chatError, chatSendError, conversationsUrl } from '@/stores/chat'

export function useChatThread (selectedId) {
  const conversation = shallowRef(null)
  const messages = ref([])
  const history = ref(null)
  const hasOlder = ref(false)
  const pinned = ref(true)
  const loading = ref(false)
  const loadingOlder = ref(false)
  const loadError = ref('')
  const actionError = ref('')
  const text = ref('')
  const file = shallowRef(null)
  const sending = ref(false)
  const archiving = ref(false)
  const reload = ref(0)
  let context

  watch([selectedId, reload], async ([id], _, onCleanup) => {
    conversation.value = null
    messages.value = []
    hasOlder.value = false
    pinned.value = true
    loadError.value = actionError.value = ''
    text.value = ''
    file.value = null
    loadingOlder.value = sending.value = archiving.value = false
    loading.value = Boolean(id)
    if (!id) {
      return
    }
    const request = new AbortController()
    const current = context = {
      id, signal: request.signal, cursor: 0, acknowledged: 0, marking: false, key: null, url: conversationsUrl + '/' + id,
    }
    onCleanup(() => request.abort())
    try {
      const result = await read(current.url + '/messages', { signal: current.signal })
      if (current.signal.aborted) {
        return
      }
      messages.value = result.messages
      current.cursor = result.messages.at(-1)?.id ?? 0
      hasOlder.value = result.older
      conversation.value = result.conversation
    } catch (error) {
      if (!current.signal.aborted) {
        loadError.value = chatError(error)
      }
    } finally {
      if (!current.signal.aborted) {
        loading.value = false
      }
    }
    if (!current.signal.aborted && conversation.value) {
      await bottom()
    }
  }, { immediate: true })

  watch([text, file], () => {
    if (context) {
      context.key = null
    }
  }, { flush: 'sync' })

  async function bottom () {
    await nextTick()
    if (!history.value) {
      return
    }
    history.value.scrollTop = history.value.scrollHeight
    pinned.value = true
    acknowledge()
  }

  function onScroll () {
    const box = history.value
    if (!box) {
      return
    }
    pinned.value = box.scrollHeight - box.clientHeight - box.scrollTop < 50
    if (pinned.value) {
      acknowledge()
    }
  }

  async function acknowledge () {
    const current = context
    if (!conversation.value || !history.value || !pinned.value || document.hidden || !current || current.signal.aborted || current.marking) {
      return
    }
    const through = messages.value.findLast(message => !message.mine && !message.read && message.id <= current.cursor)?.id
    if (!through || through <= current.acknowledged) {
      return
    }
    current.marking = true
    let updated = false
    try {
      const result = await read(current.url + '/read', {
        method: 'PATCH', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ through }), signal: current.signal,
      })
      if (current.signal.aborted) {
        return
      }
      current.acknowledged = through
      for (const message of messages.value) {
        if (!message.mine && message.id <= through) {
          message.read = true
        }
      }
      applyChatRead(result)
      updated = true
    } catch {
      // The next poll retries the acknowledgement.
    } finally {
      current.marking = false
    }
    if (updated) {
      acknowledge()
    }
  }

  function append (rows) {
    const merged = new Map(messages.value.map(message => [message.id, message]))
    for (const row of rows) {
      merged.set(row.id, { ...row, read: row.read || Boolean(merged.get(row.id)?.read) })
    }
    messages.value = [...merged.values()].toSorted((a, b) => a.id - b.id)
  }

  async function receive (result) {
    const current = context
    if (!current || current.signal.aborted || !conversation.value) {
      return
    }
    if (result.messages.length > 0) {
      current.cursor = result.messages.at(-1).id
      append(result.messages)
    }
    for (const message of messages.value) {
      if (message.mine && message.id <= result.read_through) {
        message.read = true
      }
    }
    if (result.messages.length > 0 && pinned.value) {
      await bottom()
    } else {
      acknowledge()
    }
  }

  async function older () {
    if (loadingOlder.value || !hasOlder.value || messages.value.length === 0) {
      return
    }
    const current = context
    loadingOlder.value = true
    actionError.value = ''
    try {
      const result = await read(current.url + '/messages?before=' + messages.value[0].id, { signal: current.signal })
      if (current.signal.aborted || !history.value) {
        return
      }
      const box = history.value
      const previousHeight = box.scrollHeight
      const previousTop = box.scrollTop
      hasOlder.value = result.older
      append(result.messages)
      await nextTick()
      if (!current.signal.aborted) {
        box.scrollTop = previousTop + box.scrollHeight - previousHeight
      }
    } catch (error) {
      if (!current.signal.aborted) {
        actionError.value = chatError(error)
      }
    } finally {
      if (!current.signal.aborted) {
        loadingOlder.value = false
      }
    }
  }

  async function send () {
    if (!conversation.value?.can_send || sending.value || (!text.value.trim() && !file.value)) {
      return
    }
    const current = context
    const body = new FormData()
    current.key ??= crypto.randomUUID()
    body.set('client_key', current.key)
    if (text.value.trim()) {
      body.set('body', text.value.trim())
    }
    if (file.value) {
      body.set('photo', file.value)
    }
    sending.value = true
    actionError.value = ''
    try {
      const result = await read(current.url + '/messages', { method: 'POST', body, signal: current.signal })
      if (current.signal.aborted) {
        return
      }
      append([result.message])
      current.key = null
      text.value = ''
      file.value = null
      await bottom()
      return true
    } catch (error) {
      const message = await chatSendError(error)
      if (!current.signal.aborted) {
        actionError.value = message
      }
    } finally {
      if (!current.signal.aborted) {
        sending.value = false
      }
    }
  }

  async function archive () {
    if (archiving.value || !conversation.value) {
      return
    }
    const current = context
    archiving.value = true
    actionError.value = ''
    try {
      const result = await read(current.url + '/archive', {
        method: 'PATCH', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ archived: !conversation.value.archived }), signal: current.signal,
      })
      if (current.signal.aborted) {
        return
      }
      conversation.value = { ...conversation.value, archived: result.archived }
      return result
    } catch (error) {
      if (!current.signal.aborted) {
        actionError.value = chatError(error)
      }
    } finally {
      if (!current.signal.aborted) {
        archiving.value = false
      }
    }
  }

  return {
    conversation, messages, history, hasOlder, pinned, loading, loadingOlder, loadError, actionError, text, file,
    sending, archiving, onScroll, bottom, receive, older, send, archive,
    retry: () => reload.value++,
    cursor: () => context?.cursor ?? 0,
  }
}
