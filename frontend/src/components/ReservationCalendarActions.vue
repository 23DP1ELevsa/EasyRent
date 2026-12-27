<template>
  <div v-if="booking.calendar_available && (!unavailable || error)" class="calendar-actions">
    <v-btn
      v-if="!unavailable"
      color="primary"
      :disabled="!!loading"
      :loading="loading === 'google'"
      prepend-icon="mdi-calendar-plus"
      variant="tonal"
      @click="exportEvent('google')"
    >{{ t('reservationExport.google') }}</v-btn>
    <v-btn
      v-if="!unavailable"
      color="primary"
      :disabled="!!loading"
      :loading="loading === 'ics'"
      prepend-icon="mdi-download-outline"
      variant="outlined"
      @click="exportEvent('ics')"
    >{{ t('reservationExport.ics') }}</v-btn>
    <p v-if="error" class="calendar-error text-error" role="alert">{{ t('reservationExport.' + error) }}</p>
  </div>
</template>

<script setup>
  import { ref, watch } from 'vue'
  import { useRouter } from 'vue-router'
  import { PROFILE_ROUTE } from '@/router/paths'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { calendarFile, googleCalendarUrl, reservationEvent } from '@/utils/reservationCalendar'

  const props = defineProps({ booking: { type: Object, required: true } })
  const { t } = useLocale()
  const router = useRouter()
  const loading = ref('')
  const error = ref('')
  const unavailable = ref(false)

  watch(() => props.booking, () => {
    unavailable.value = false
    error.value = ''
  })

  async function exportEvent (format) {
    if (loading.value || unavailable.value || !props.booking.calendar_available) return
    loading.value = format
    error.value = ''
    const id = props.booking.rezervacija_id
    // Reserve a tab while the click still has browser user activation.
    const tab = format === 'google' ? window.open('', '_blank') : null
    if (tab) tab.opener = null
    try {
      const response = await apiFetch('/api/rezervacijas/' + id + '/calendar', { cache: 'no-store' })
      if (response.status === 409) {
        unavailable.value = true
        error.value = 'unavailable'
        tab?.close()
        return
      }
      if (!response.ok) throw new Error('Calendar export failed')
      const data = await response.json()
      const { href } = router.resolve({ path: PROFILE_ROUTE, query: { section: 'reservations', booking: id } })
      const event = reservationEvent(data, new URL(href, window.location.origin), t)
      if (format === 'google') {
        const destination = tab || window
        destination.location.assign(googleCalendarUrl(event))
      } else {
        const url = URL.createObjectURL(new Blob([calendarFile(event)], { type: 'text/calendar;charset=utf-8' }))
        const link = document.createElement('a')
        link.href = url
        link.download = 'EasyRent-' + id + '.ics'
        link.click()
        setTimeout(() => URL.revokeObjectURL(url), 1000)
      }
    } catch {
      tab?.close()
      error.value = 'error'
    } finally {
      loading.value = ''
    }
  }
</script>

<style scoped>
.calendar-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.calendar-actions .v-btn { height: auto; min-height: 42px; max-width: 100%; padding-block: 8px; }
.calendar-actions :deep(.v-btn__content) { white-space: normal; }
.calendar-error { flex-basis: 100%; font-size: .85rem; }
@media (max-width: 520px) {
  .calendar-actions .v-btn { width: 100%; }
}
</style>
