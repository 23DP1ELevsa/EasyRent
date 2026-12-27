<template>
  <v-container class="faq-page">
    <header class="faq-header">
      <h1>{{ t('faq.title') }}</h1>
      <v-text-field
        v-model="search"
        clearable
        hide-details
        :label="t('faq.search')"
        prepend-inner-icon="mdi-magnify"
        type="search"
        variant="outlined"
      />
    </header>

    <v-progress-linear v-if="loading" :aria-label="t('admin.loading')" color="primary" indeterminate />
    <v-alert v-else-if="failed" type="error" variant="tonal">
      {{ t('faq.loadError') }}
      <v-btn size="small" variant="text" @click="reload++">{{ t('admin.retry') }}</v-btn>
    </v-alert>
    <p v-else-if="categories.length === 0" class="faq-empty" role="status">{{ t('faq.empty') }}</p>
    <div v-else class="faq-layout">
      <nav :aria-label="t('faq.categories')" class="faq-categories">
        <v-list class="d-none d-md-block" density="comfortable" nav>
          <v-list-item
            v-for="category in choices"
            :key="category.id"
            :active="selected === category.id"
            :aria-current="selected === category.id ? 'true' : undefined"
            color="primary"
            :title="category.title"
            @click="selected = category.id"
          />
        </v-list>
        <v-select
          v-model="selected"
          class="d-md-none"
          hide-details
          item-value="id"
          :items="choices"
          :label="t('faq.categories')"
          variant="outlined"
        />
      </nav>

      <div class="faq-results">
        <p v-if="results.length === 0" class="faq-empty" role="status">{{ t('faq.noResults') }}</p>
        <section v-for="category in results" :key="category.id" :aria-labelledby="`faq-category-${category.id}`">
          <h2 :id="`faq-category-${category.id}`">{{ category.title }}</h2>
          <v-expansion-panels multiple variant="accordion">
            <v-expansion-panel v-for="entry in category.entries" :key="entry.id">
              <v-expansion-panel-title>{{ entry.question }}</v-expansion-panel-title>
              <v-expansion-panel-text>
                <p class="faq-answer">{{ entry.answer }}</p>
                <RouterLink v-if="destinations[entry.link]" class="faq-link" :to="destinations[entry.link]">
                  {{ t(`faq.links.${entry.link}`) }}
                  <v-icon aria-hidden="true" icon="mdi-arrow-right" size="16" />
                </RouterLink>
              </v-expansion-panel-text>
            </v-expansion-panel>
          </v-expansion-panels>
        </section>
      </div>
    </div>

    <section class="faq-support">
      <h2>{{ t('faq.help') }}</h2>
      <v-btn color="primary" prepend-icon="mdi-lifebuoy" :to="SUPPORT_ROUTE" variant="flat">
        {{ t('faq.links.support') }}
      </v-btn>
    </section>
  </v-container>
</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import { AUTH_ROUTE, INVOICE_RECOVERY_ROUTE, MAP_ROUTE, MESSAGES_ROUTE, PROFILE_ROUTE, SUPPORT_ROUTE } from '@/router/paths'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'

  const { t, locale } = useLocale()
  const profile = section => ({ path: PROFILE_ROUTE, query: { section } })
  const destinations = {
    catalog: MAP_ROUTE, auth: AUTH_ROUTE, identity: profile('identity'), bookings: profile('reservations'),
    fleet: profile('vehicles'), messages: MESSAGES_ROUTE, support: SUPPORT_ROUTE, invoice: INVOICE_RECOVERY_ROUTE,
  }
  const categories = ref([])
  const selected = ref(0)
  const search = ref('')
  const loading = ref(true)
  const failed = ref(false)
  const reload = ref(0)

  const choices = computed(() => [{ id: 0, title: t('faq.all') }, ...categories.value])
  const normalize = value => value.toLocaleLowerCase(locale.value).normalize('NFD').replace(/\p{M}/gu, '')
  const results = computed(() => {
    const terms = normalize(search.value ?? '').trim().split(/\s+/).filter(Boolean)
    return categories.value
      .filter(category => !selected.value || category.id === selected.value)
      .map(category => ({
        ...category,
        entries: category.entries.filter(entry => {
          if (terms.length === 0) return true
          const text = normalize(`${entry.question} ${entry.answer}`)
          return terms.every(term => text.includes(term))
        }),
      }))
      .filter(category => category.entries.length)
  })

  watch([locale, reload], async (_values, _previous, onCleanup) => {
    const controller = new AbortController()
    onCleanup(() => controller.abort())
    loading.value = true
    failed.value = false
    try {
      const response = await apiFetch('/api/faq', { auth: false, cache: 'no-store', signal: controller.signal })
      if (!response.ok) throw new Error('FAQ request failed')
      const data = await response.json()
      if (controller.signal.aborted) return
      categories.value = data.categories
      if (!choices.value.some(choice => choice.id === selected.value)) selected.value = 0
    } catch {
      if (!controller.signal.aborted) failed.value = true
    } finally {
      if (!controller.signal.aborted) loading.value = false
    }
  }, { immediate: true })
</script>

<style scoped>
  .faq-page { max-width: 1140px; padding-block: clamp(24px, 5vw, 56px); }
  .faq-header { display: grid; gap: 20px; margin-bottom: 28px; }
  .faq-header h1 { font-family: var(--er-display-font); font-size: clamp(2rem, 5vw, 3.25rem); line-height: 1.1; }
  .faq-header :deep(.v-input) { max-width: 660px; }
  .faq-layout { display: grid; gap: 22px; align-items: start; }
  .faq-categories, .faq-results { min-width: 0; }
  .faq-results { display: grid; gap: 26px; }
  .faq-results h2, .faq-support h2 { font-size: clamp(1.13rem, 3.5vw, 1.45rem); }
  .faq-results h2 { margin-bottom: 10px; }
  .faq-categories :deep(.v-list) {
    background: var(--er-surface);
    border: 1px solid var(--er-stroke);
    border-radius: var(--er-radius-md);
  }
  .faq-categories :deep(.v-list-item-title) { white-space: normal; }
  .faq-results :deep(.v-expansion-panels) {
    border: 1px solid var(--er-stroke);
    border-radius: var(--er-radius-md);
  }
  .faq-results :deep(.v-expansion-panel) { background: var(--er-surface); }
  .faq-results :deep(.v-expansion-panel-title) { font-weight: 700; line-height: 1.4; overflow-wrap: anywhere; }
  .faq-results :deep(.v-expansion-panel__shadow) { display: none; }
  .faq-answer { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.65; }
  .faq-link { display: inline-block; margin-top: 12px; color: var(--er-primary-strong); font-weight: 700; }
  .faq-support {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-top: 36px;
    padding: clamp(16px, 4vw, 26px);
    border: 1px solid var(--er-stroke);
    border-radius: var(--er-radius-md);
    background: var(--er-bg-soft);
  }
  .faq-empty { padding-block: 16px; }
  @media (min-width: 960px) {
    .faq-layout { grid-template-columns: minmax(210px, 255px) minmax(0, 1fr); gap: 28px; }
  }
</style>
