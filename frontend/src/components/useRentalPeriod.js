import { computed, ref, watch } from 'vue'
import { apiFetch } from '@/services/auth'
import { useLocale } from '@/stores/locale'
import { instant, localFields, minute, pickupWindows, returnWindows } from '@/utils/calendar'

const blank = () => ({ date: '', time: '', late: false })

export function useRentalPeriod ({ initial, conflict, data, now, date, today, id, refresh }) {
  const { t } = useLocale()
  const fields = ref(initial?.map(field => ({ ...field })) || [blank(), blank()])
  const target = ref(initial ? 1 : 0)
  const editing = ref(Boolean(initial))
  const current = computed(() => fields.value[target.value])
  const start = computed(() => +instant(fields.value[0]))
  const end = computed(() => +instant(fields.value[1]))
  const days = computed(() => Object.values(data.value?.days || {}))
  const earliest = computed(() => Math.ceil(Math.floor(now.value / 1000) / 60) * minute + (data.value?.lead_minutes || 0) * minute)
  const carry = ref(false)
  const checking = ref(false)
  const quote = ref(null)
  const loading = ref(false)
  const error = ref('')
  const bridgeError = ref('')
  const retry = ref(0)
  const ready = computed(() => !!data.value && !checking.value)

  async function preview (a, b, signal) {
    const query = new URLSearchParams({ start: a, end: b })
    return apiFetch('/api/transport/' + id.value + '/preview?' + query, { signal, cache: 'no-store' })
  }

  // Verify the gap to a later visible month with one bounded-result request.
  // Never infer that months outside the current grid are vacant.
  watch([data, start, target, retry], async (_, __, cleanup) => {
    const first = days.value[0]?.start
    carry.value = false
    checking.value = false
    bridgeError.value = ''
    if (!target.value || !first || !start.value || start.value >= first || start.value < earliest.value) {
      return
    }
    const controller = new AbortController()
    const { signal } = controller
    cleanup(() => controller.abort())
    checking.value = true
    try {
      const response = await preview(start.value, first, signal)
      if (signal.aborted) {
        return
      }
      carry.value = response.ok
      if (!response.ok && response.status !== 409) {
        bridgeError.value = t('calendar.error')
      }
    } catch {
      if (!signal.aborted) {
        bridgeError.value = t('calendar.error')
      }
    } finally {
      if (!signal.aborted) {
        checking.value = false
      }
    }
  })

  const windows = computed(() => {
    if (target.value) {
      return start.value < earliest.value ? {} : returnWindows(days.value, start.value, carry.value)
    }
    return Object.fromEntries(days.value.map(day => [day.start, pickupWindows(day, earliest.value)]))
  })
  function choices (day) {
    return windows.value[data.value?.days?.[day]?.start] || []
  }
  const active = computed(() => editing.value && current.value.date === date.value)
  const selected = computed(() => target.value ? end.value : start.value)
  const valid = computed(() => ready.value && active.value && choices(date.value).some(([a, b]) => a <= selected.value && selected.value <= b))
  const hint = computed(() => t('calendar.' + (target.value ? 'return' : 'pickup') + (active.value ? 'Time' : 'Date')))
  const problem = computed(() => {
    if (conflict && !quote.value && start.value === +instant(initial[0]) && end.value === +instant(initial[1]) && target.value) {
      return t('calendar.conflict')
    }
    if (bridgeError.value) {
      return bridgeError.value
    }
    if (!ready.value) {
      return ''
    }
    if (target.value && start.value < earliest.value) {
      return t('booking.startInFuture')
    }
    if (target.value && Object.keys(windows.value).length === 0) {
      return t(active.value && current.value.time ? 'calendar.conflict' : 'calendar.noReturn')
    }
    if (!active.value || !current.value.time) {
      return ''
    }
    if (!selected.value) {
      return t('rental.time')
    }
    if (target.value && end.value <= start.value) {
      return t('booking.endAfterStart')
    }
    if (!valid.value) {
      return t('calendar.conflict')
    }
    return error.value
  })

  watch([start, end, target, valid, data, retry], (_, __, cleanup) => {
    quote.value = null
    error.value = ''
    loading.value = false
    if (!target.value || !valid.value) {
      return
    }
    const controller = new AbortController()
    const { signal } = controller
    loading.value = true
    const timer = setTimeout(async () => {
      try {
        const response = await preview(start.value, end.value, signal)
        const result = await response.json()
        if (signal.aborted) {
          return
        }
        if (response.ok && result.total != null) {
          quote.value = result
        } else {
          error.value = response.status === 409 ? t('calendar.conflict') : result.message || t('calendar.error')
          if (response.status === 409 && conflictKey !== start.value + '/' + end.value) {
            conflictKey = start.value + '/' + end.value
            refresh()
          }
        }
      } catch {
        if (!signal.aborted) {
          error.value = t('calendar.error')
        }
      } finally {
        if (!signal.aborted) {
          loading.value = false
        }
      }
    }, 300)
    cleanup(() => {
      clearTimeout(timer)
      controller.abort()
    })
  }, { immediate: true })
  let conflictKey = ''

  function focusField (index) {
    if (index && !start.value) {
      return
    }
    target.value = index
    date.value = current.value.date || fields.value[0].date || today.value
    editing.value = !!current.value.date
  }
  function select (day) {
    if (choices(day).length === 0) {
      return
    }
    date.value = day
    const previous = current.value
    const candidate = { ...previous, date: day }
    const ms = +instant(candidate)
    const keep = choices(day).some(([a, b]) => a <= ms && ms <= b)
    fields.value[target.value] = keep ? localFields(ms) : { ...blank(), date: day }
    editing.value = true
  }
  function confirmPickup () {
    if (!valid.value || target.value) {
      return
    }
    if (end.value <= start.value) {
      fields.value[1] = blank()
    }
    focusField(1)
  }
  function reset () {
    fields.value = [blank(), blank()]
    target.value = 0
    editing.value = false
    date.value = today.value
    conflictKey = ''
  }
  function suggest (ms) {
    fields.value[target.value] = localFields(ms)
  }
  return { fields, target, current, start, end, active, selected, valid, earliest, ready, quote, loading, checking, hint, problem, retry,
    choices, focusField, select, confirmPickup, reset, suggest }
}
