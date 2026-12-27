<template>
  <div class="content-admin">
    <v-btn
      :aria-label="t('claims.refresh')"
      icon="mdi-refresh"
      :loading="loading"
      variant="text"
      @click="load"
    />
    <v-alert v-if="loadError" type="error" variant="tonal">
      {{ t('content.loadError') }}
      <v-btn size="small" variant="text" @click="load">{{ t('admin.retry') }}</v-btn>
    </v-alert>
    <v-alert
      v-if="saved && !form"
      closable
      type="success"
      variant="tonal"
      @click:close="saved = ''"
    >{{ saved }}</v-alert>
    <v-progress-linear v-if="loading" :aria-label="t('admin.loading')" color="primary" indeterminate />
    <p v-else-if="!loadError && pages.length === 0" role="status">{{ label('empty') }}</p>
    <v-card v-for="page in pages" :key="page.slug" variant="outlined">
      <div class="content-admin-row">
        <div class="content-admin-record">
          <h2>{{ page.translations[locale].title }}</h2>
          <div class="content-admin-details">
            <v-chip :color="page.version ? 'success' : undefined" size="small" variant="tonal">
              {{ label(page.version ? 'published' : 'draft') }}
            </v-chip>
            <v-chip v-if="page.version && page.has_draft" size="small" variant="tonal">{{ label('pending') }}</v-chip>
            <span v-if="page.legal">{{ t('content.groups.legal') }}</span>
            <span>{{ t('content.updated', { date: date(page.updated_at) }) }}</span>
          </div>
        </div>
        <div class="content-admin-controls">
          <v-btn
            v-if="page.version"
            :aria-label="label('history') + ' · ' + page.translations[locale].title"
            icon="mdi-history"
            variant="text"
            @click="historyPage = page"
          />
          <v-btn :aria-label="label('edit') + ' · ' + page.translations[locale].title" icon="mdi-pencil-outline" variant="text" @click="edit(page)" />
        </div>
      </div>
    </v-card>

    <v-dialog
      max-width="780"
      :model-value="Boolean(form)"
      :persistent="Boolean(saving)"
      scrollable
      @update:model-value="close"
    >
      <v-card v-if="form" :title="t(`content.pages.${form.slug}`)">
        <v-card-text>
          <v-alert
            v-if="saveError"
            class="mb-4"
            role="alert"
            type="error"
            variant="tonal"
          >{{ saveError }}</v-alert>
          <v-alert
            v-else-if="saved"
            class="mb-4"
            role="status"
            type="success"
            variant="tonal"
          >{{ saved }}</v-alert>
          <v-form id="content-editor" :disabled="Boolean(saving)" @submit.prevent="write('save')">
            <v-select
              v-model="language"
              item-title="nativeName"
              item-value="code"
              :items="supportedLanguages"
              :label="t('app.language.select')"
              variant="outlined"
            />
            <v-text-field
              v-model="form.translations[language].title"
              :error-messages="errors[`translations.${language}.title`]"
              :label="label('title')"
              maxlength="160"
              required
              variant="outlined"
            />
            <v-textarea
              v-model="form.translations[language].body"
              :error-messages="errors[`translations.${language}.body`]"
              :hint="label('formatting')"
              :label="label('body')"
              maxlength="18000"
              persistent-hint
              required
              rows="12"
              variant="outlined"
            />
            <v-checkbox
              v-if="form.legal && form.has_draft && !dirty"
              v-model="reviewed"
              color="primary"
              hide-details
              :label="label('legalReview')"
            />
          </v-form>
        </v-card-text>
        <v-card-actions class="content-admin-controls flex-wrap">
          <v-spacer />
          <v-btn :disabled="Boolean(saving)" @click="close(false)">{{ t('admin.cancel') }}</v-btn>
          <v-btn
            :disabled="!dirty || conflict || Boolean(saving)"
            form="content-editor"
            :loading="saving === 'save'"
            type="submit"
            variant="tonal"
          >
            {{ label('save') }}
          </v-btn>
          <v-btn
            color="primary"
            :disabled="!form.has_draft || dirty || conflict || (form.legal && !reviewed) || Boolean(saving)"
            :loading="saving === 'publish'"
            variant="flat"
            @click="write('publish')"
          >{{ label('publish') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog max-width="780" :model-value="Boolean(historyPage)" scrollable @update:model-value="historyPage = null">
      <v-card v-if="historyPage" :title="label('history')">
        <v-card-text>
          <v-select
            v-model="selectedVersion"
            :disabled="versions.length === 0"
            :items="versions.map(item => ({ value: item.number, title: versionLabel(item) }))"
            :label="t(`content.pages.${historyPage.slug}`)"
            variant="outlined"
          />
          <v-progress-linear v-if="historyLoading" :aria-label="t('admin.loading')" color="primary" indeterminate />
          <v-alert v-else-if="historyError" type="error" variant="tonal">{{ t('content.loadError') }}</v-alert>
          <article v-else-if="version" class="content-version">
            <v-select
              v-model="language"
              item-title="nativeName"
              item-value="code"
              :items="supportedLanguages"
              :label="t('app.language.select')"
              variant="outlined"
            />
            <h2>{{ version.translations[language].title }}</h2>
            <SiteContentBody :body="version.translations[language].body" heading="h3" />
          </article>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="historyPage = null">{{ t('admin.close') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
  import { computed, ref, toRaw, watch } from 'vue'
  import { useAdminFormat } from '@/admin/format'
  import { useAdminContentList } from '@/admin/useAdminContentList'
  import SiteContentBody from '@/components/SiteContentBody.vue'
  import { useUnsavedChanges } from '@/components/useUnsavedChanges'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'

  const { t, locale, supportedLanguages } = useLocale()
  const { date } = useAdminFormat()
  const label = (key, params) => t(`content.admin.${key}`, params)
  const pages = ref([])
  const { loading, loadError, load } = useAdminContentList('content', data => {
    pages.value = data.pages
  })
  const form = ref(null)
  const language = ref(locale.value)
  const reviewed = ref(false)
  const saved = ref('')
  const saving = ref('')
  const saveError = ref('')
  const errors = ref({})
  const conflict = ref(false)
  const initial = ref('')
  const dirty = computed(() => Boolean(form.value) && JSON.stringify(form.value.translations) !== initial.value)
  const confirmDiscard = useUnsavedChanges(() => dirty.value)

  function setForm (data) {
    form.value = { ...data, translations: structuredClone(toRaw(data.translations)) }
    initial.value = JSON.stringify(data.translations)
    reviewed.value = false
  }

  function edit (page) {
    language.value = locale.value
    errors.value = {}
    saveError.value = ''
    saved.value = ''
    conflict.value = false
    setForm(page)
  }

  async function close (open) {
    if (!open && !saving.value && await confirmDiscard()) form.value = null
  }

  async function write (action) {
    if (saving.value || conflict.value) return
    saving.value = action
    saved.value = ''
    saveError.value = ''
    errors.value = {}
    const { slug, revision, translations, legal } = form.value
    const publishing = action === 'publish'
    try {
      const response = await apiFetch(`/api/admin/content/${slug}${publishing ? '/publish' : ''}`, {
        method: publishing ? 'POST' : 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(publishing ? { revision, ...(legal && { legal_reviewed: reviewed.value }) } : { revision, translations }),
      })
      if (response.status === 409) {
        conflict.value = true
        saveError.value = label('conflict')
        return
      }
      const data = await response.json()
      if (!response.ok) {
        errors.value = data.errors ?? {}
        const invalid = supportedLanguages.find(({ code }) => Object.keys(errors.value).some(key => key.startsWith(`translations.${code}`)))
        if (invalid) language.value = invalid.code
        saveError.value = data.message || t('admin.saveError')
        return
      }
      pages.value = pages.value.map(page => page.slug === slug ? data : page)
      setForm(data)
      saved.value = publishing ? label('published') : t('admin.saved')
      if (publishing) form.value = null
    } catch {
      saveError.value = t('admin.saveError')
    } finally {
      saving.value = ''
    }
  }

  const historyPage = ref(null)
  const historyError = ref(false)
  const historyLoading = ref(false)
  const versions = ref([])
  const selectedVersion = ref(null)
  const version = ref(null)
  const versionLabel = item => `${t('content.version', { number: item.number })} · ${label('publishedAt', { date: date(item.published_at) })}`

  async function fetchHistory (path, apply, onCleanup) {
    const controller = new AbortController()
    onCleanup(() => controller.abort())
    historyError.value = false
    historyLoading.value = true
    try {
      const response = await apiFetch(path, { cache: 'no-store', signal: controller.signal })
      if (!response.ok) throw new Error('Version request failed')
      const data = await response.json()
      if (!controller.signal.aborted) apply(data)
    } catch {
      if (!controller.signal.aborted) historyError.value = true
    } finally {
      if (!controller.signal.aborted) historyLoading.value = false
    }
  }

  watch(historyPage, (page, _previous, onCleanup) => {
    versions.value = []
    selectedVersion.value = null
    version.value = null
    if (!page) return
    language.value = locale.value
    void fetchHistory(`/api/admin/content/${page.slug}/versions`, data => {
      versions.value = data.versions
      selectedVersion.value = versions.value[0]?.number ?? null
    }, onCleanup)
  })

  watch(selectedVersion, (number, _previous, onCleanup) => {
    version.value = null
    if (!number || !historyPage.value) return
    void fetchHistory(`/api/admin/content/${historyPage.value.slug}/versions/${number}`, data => {
      version.value = data
    }, onCleanup)
  })
</script>

<style scoped>
  .content-admin { display: grid; gap: 12px; }
  .content-admin-row, .content-admin-details, .content-admin-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
  .content-admin-row { justify-content: space-between; padding: 12px 16px; }
  .content-admin-record { min-width: 0; overflow-wrap: anywhere; }
  .content-admin-record h2 { font-size: 1.05rem; }
  .content-admin-details { margin-top: 6px; color: var(--er-text-muted); font-size: .8rem; }
  .content-version h2 { margin-bottom: 16px; overflow-wrap: anywhere; }
</style>
