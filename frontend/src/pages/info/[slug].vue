<template>
  <v-container :aria-busy="loading" class="information-page">
    <article>
      <header class="information-header">
        <h1>{{ page?.title ?? (known ? t(`content.pages.${slug}`) : t('content.notFound')) }}</h1>
        <div v-if="page?.updated_at" class="information-date">
          <span v-if="page.legal">{{ t('content.version', { number: page.version }) }}</span>
          <time :datetime="page.updated_at">{{ t('content.updated', { date: formatDate(page.updated_at) }) }}</time>
        </div>
      </header>
      <v-progress-linear v-if="loading" :aria-label="t('admin.loading')" color="primary" indeterminate />
      <v-alert v-else-if="failed" type="error" variant="tonal">
        {{ t('content.loadError') }}
        <v-btn size="small" variant="text" @click="reload++">{{ t('admin.retry') }}</v-btn>
      </v-alert>
      <v-alert v-else-if="page?.status === 'draft'" type="info" variant="tonal">
        {{ t(page.legal ? 'content.legalUnavailable' : 'content.unavailable') }}
      </v-alert>
      <SiteContentBody v-else-if="page?.body" :body="page.body" />
    </article>
    <nav v-if="!loading && actions.length > 0" :aria-label="t('content.menu')" class="information-actions">
      <v-btn
        v-for="(action, index) in actions"
        :key="action"
        :color="index === 0 ? 'primary' : undefined"
        :to="contentDestinations[action]"
        :variant="index === 0 ? 'flat' : 'outlined'"
      >{{ actionLabel(action) }}</v-btn>
    </nav>
  </v-container>
</template>

<script setup>
  import { computed, inject, ref, watch } from 'vue'
  import { useRoute } from 'vue-router'
  import SiteContentBody from '@/components/SiteContentBody.vue'
  import { contentDestinations, contentPages } from '@/router/content'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { formatDate } from '@/utils/calendar'

  const route = useRoute()
  const user = inject('easyRentUser')
  const { t, locale } = useLocale()
  const slug = computed(() => route.params.slug)
  const known = computed(() => Object.hasOwn(contentPages, slug.value))
  const page = ref(null)
  const loading = ref(false)
  const failed = ref(false)
  const reload = ref(0)
  const actions = computed(() => {
    if (page.value?.status !== 'published') return ['support']
    const role = user.value?.loma
    const ready = user.value?.profile_completed !== false
    const accountLinks = { bookings: ['klients', 'pakalpojumu_sniedzejs'], messages: ['klients', 'pakalpojumu_sniedzejs'], fleet: ['pakalpojumu_sniedzejs'], calendar: ['pakalpojumu_sniedzejs'] }
    return [...new Set(contentPages[slug.value].flatMap(action => {
      if (!accountLinks[action]) return [action]
      if (!role) return ['auth']
      return ready && accountLinks[action].includes(role) ? [action] : []
    }))]
  })

  function actionLabel (action) {
    const pageLabels = { rentalTerms: 'rental-terms', listingGuide: 'how-to-list', providerGuide: 'for-providers', privacy: 'privacy-policy', cookies: 'cookie-policy' }
    if (pageLabels[action]) return t(`content.pages.${pageLabels[action]}`)
    if (action === 'calendar') return t('content.actions.calendar')
    if (action === 'faq') return t('faq.title')
    return t(`faq.links.${action}`)
  }

  watch([slug, locale, reload], async ([current], _previous, onCleanup) => {
    page.value = null
    failed.value = false
    loading.value = known.value
    if (!known.value) return

    const controller = new AbortController()
    onCleanup(() => controller.abort())
    try {
      const response = await apiFetch(`/api/content/${current}`, { auth: false, cache: 'no-store', signal: controller.signal })
      if (!response.ok) throw new Error('Content request failed')
      const data = await response.json()
      if (!controller.signal.aborted) page.value = data
    } catch {
      if (!controller.signal.aborted) failed.value = true
    } finally {
      if (!controller.signal.aborted) loading.value = false
    }
  }, { immediate: true })
</script>

<style scoped>
  .information-page { max-width: 860px; min-height: 45vh; padding: clamp(24px, 5vw, 56px) clamp(16px, 4vw, 32px); }
  .information-header { display: grid; gap: 12px; margin-bottom: clamp(22px, 4vw, 32px); }
  h1 { font-family: var(--er-display-font); font-size: clamp(2rem, 5vw, 3.25rem); line-height: 1.1; overflow-wrap: anywhere; }
  .information-date { display: flex; flex-wrap: wrap; gap: 6px 16px; color: var(--er-text-muted); font-size: .875rem; }
  .information-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 30px; padding-top: 20px; border-top: 1px solid var(--er-stroke); }
  .information-actions .v-btn { max-width: 100%; height: auto; min-height: 44px; padding-block: 9px; }
  .information-actions :deep(.v-btn__content) { white-space: normal; }
</style>
