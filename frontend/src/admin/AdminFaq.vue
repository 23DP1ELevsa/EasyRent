<template>
  <div class="faq-admin">
    <div class="faq-admin-actions">
      <v-btn color="primary" prepend-icon="mdi-plus" @click="editCategory()">{{ label('newCategory') }}</v-btn>
      <v-btn
        color="primary"
        :disabled="categories.length === 0"
        prepend-icon="mdi-plus"
        variant="tonal"
        @click="editEntry()"
      >
        {{ label('newEntry') }}
      </v-btn>
      <v-btn
        :aria-label="t('claims.refresh')"
        icon="mdi-refresh"
        :loading="loading"
        variant="text"
        @click="load"
      />
    </div>
    <v-alert v-if="loadError" type="error" variant="tonal">
      {{ t('faq.loadError') }}
      <v-btn size="small" variant="text" @click="load">{{ t('admin.retry') }}</v-btn>
    </v-alert>
    <v-alert
      v-if="saved"
      closable
      type="success"
      variant="tonal"
      @click:close="saved = false"
    >{{ t('admin.saved') }}</v-alert>
    <v-progress-linear v-if="loading" :aria-label="t('admin.loading')" color="primary" indeterminate />

    <v-card v-for="category in categories" :key="category.id" variant="outlined">
      <div class="faq-admin-category">
        <h2>{{ category.titles[locale] }}</h2>
        <span>{{ label('order') }} {{ category.sort_order }}</span>
        <v-btn
          :aria-label="label('editCategory')"
          icon="mdi-pencil-outline"
          size="small"
          variant="text"
          @click="editCategory(category)"
        />
      </div>
      <v-divider />
      <p v-if="category.entries.length === 0" class="pa-4">{{ label('noEntries') }}</p>
      <v-list v-else density="compact">
        <v-list-item v-for="entry in category.entries" :key="entry.id">
          <div class="faq-admin-entry">
            <span class="faq-admin-question">{{ entry.translations[locale].question }}</span>
            <span>{{ label('order') }} {{ entry.sort_order }}</span>
            <v-chip :color="entry.published ? 'success' : undefined" size="small" variant="tonal">
              {{ label(entry.published ? 'published' : 'hidden') }}
            </v-chip>
            <v-btn
              :aria-label="label('editEntry') + ' · ' + entry.translations[locale].question"
              icon="mdi-pencil-outline"
              size="small"
              variant="text"
              @click="editEntry(entry)"
            />
          </div>
        </v-list-item>
      </v-list>
    </v-card>

    <v-dialog
      max-width="700"
      :model-value="Boolean(form)"
      :persistent="saving"
      scrollable
      @update:model-value="close"
    >
      <v-card v-if="form" :title="label(dialogTitle)">
        <v-card-text>
          <v-alert
            v-if="saveError"
            class="mb-4"
            role="alert"
            type="error"
            variant="tonal"
          >{{ saveError }}</v-alert>
          <v-form id="faq-admin-form" :disabled="saving" @submit.prevent="save">
            <v-select
              v-if="resource === 'entries'"
              v-model="form.category_id"
              :error-messages="errors.category_id"
              :items="categoryChoices"
              :label="t('admin.category')"
              variant="outlined"
            />
            <v-text-field
              v-model="form.sort_order"
              :error-messages="errors.sort_order"
              :hint="label('orderHint')"
              :label="label('order')"
              max="65535"
              min="0"
              persistent-hint
              required
              type="number"
              variant="outlined"
            />
            <template v-if="resource === 'entries'">
              <v-select
                v-model="form.link"
                clearable
                :error-messages="errors.link"
                :items="linkChoices"
                :label="label('link')"
                variant="outlined"
              />
              <v-switch v-model="form.published" color="primary" :label="label('published')" />
            </template>
            <fieldset v-for="language in supportedLanguages" :key="language.code" class="faq-admin-language">
              <legend>{{ language.nativeName }}</legend>
              <v-text-field
                v-if="resource === 'categories'"
                v-model="form.titles[language.code]"
                :error-messages="errors[`titles.${language.code}`]"
                :label="label('categoryTitle')"
                maxlength="120"
                required
                variant="outlined"
              />
              <template v-else>
                <v-text-field
                  v-model="form.translations[language.code].question"
                  :error-messages="errors[`translations.${language.code}.question`]"
                  :label="label('question')"
                  maxlength="240"
                  required
                  variant="outlined"
                />
                <v-textarea
                  v-model="form.translations[language.code].answer"
                  auto-grow
                  :error-messages="errors[`translations.${language.code}.answer`]"
                  :label="label('answer')"
                  maxlength="4000"
                  required
                  rows="3"
                  variant="outlined"
                />
              </template>
            </fieldset>
            <p v-if="resource === 'entries'">{{ t('faq.admin.tokenHint', { hold_minutes: '{hold_minutes}' }) }}</p>
          </v-form>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="saving" @click="close(false)">{{ t('admin.cancel') }}</v-btn>
          <v-btn
            color="primary"
            form="faq-admin-form"
            :loading="saving"
            type="submit"
            variant="flat"
          >{{ label('save') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
  import { computed, onMounted, onUnmounted, ref, toRaw } from 'vue'
  import { useUnsavedChanges } from '@/components/useUnsavedChanges'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'

  const { t, locale, supportedLanguages } = useLocale()
  const label = key => t(`faq.admin.${key}`)
  const categories = ref([])
  const links = ref([])
  const loading = ref(true)
  const loadError = ref(false)
  const saved = ref(false)
  const saving = ref(false)
  const saveError = ref('')
  const errors = ref({})
  const resource = ref('')
  const form = ref(null)
  const initial = ref('')
  let request

  const categoryChoices = computed(() => categories.value.map(category => ({ title: category.titles[locale.value], value: category.id })))
  const linkChoices = computed(() => links.value.map(link => ({ title: t(`faq.links.${link}`), value: link })))
  const dialogTitle = computed(() => resource.value === 'categories'
    ? (form.value?.id ? 'editCategory' : 'newCategory')
    : (form.value?.id ? 'editEntry' : 'newEntry'))
  const confirmDiscard = useUnsavedChanges(() => Boolean(form.value) && JSON.stringify(form.value) !== initial.value)
  const translations = fields => Object.fromEntries(supportedLanguages.map(({ code }) => [code, fields()]))

  onMounted(load)
  onUnmounted(() => request?.abort())

  async function load () {
    request?.abort()
    const controller = new AbortController()
    request = controller
    loading.value = true
    loadError.value = false
    try {
      const response = await apiFetch('/api/admin/faq', { cache: 'no-store', signal: controller.signal })
      if (!response.ok) throw new Error('FAQ request failed')
      const data = await response.json()
      if (controller.signal.aborted) return
      categories.value = data.categories
      links.value = data.links
    } catch {
      if (!controller.signal.aborted) loadError.value = true
    } finally {
      if (!controller.signal.aborted) loading.value = false
    }
  }

  function open (type, data) {
    resource.value = type
    form.value = structuredClone(data)
    initial.value = JSON.stringify(form.value)
    saveError.value = ''
    errors.value = {}
  }

  function editCategory (category) {
    open('categories', category
      ? { id: category.id, titles: toRaw(category.titles), sort_order: category.sort_order }
      : { titles: translations(() => ''), sort_order: 0 })
  }

  function editEntry ({
    id, category_id = categories.value[0].id, translations: copy = translations(() => ({ question: '', answer: '' })),
    sort_order = 0, link = null, published = false,
  } = {}) {
    open('entries', { id, category_id, translations: toRaw(copy), sort_order, link, published })
  }

  async function close (open) {
    if (!open && !saving.value && await confirmDiscard()) form.value = null
  }

  async function save () {
    if (saving.value) return
    saving.value = true
    saved.value = false
    saveError.value = ''
    errors.value = {}
    const { id, ...data } = form.value
    try {
      const response = await apiFetch(`/api/admin/faq/${resource.value}${id ? `/${id}` : ''}`, {
        method: id ? 'PUT' : 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...data, sort_order: Number(data.sort_order) }),
      })
      if (!response.ok) {
        const result = await response.json()
        errors.value = result.errors ?? {}
        saveError.value = result.message || t('admin.saveError')
        return
      }
      form.value = null
      saved.value = true
      await load()
    } catch {
      saveError.value = t('admin.saveError')
    } finally {
      saving.value = false
    }
  }
</script>

<style scoped>
  .faq-admin { display: grid; gap: 16px; }
  .faq-admin-actions, .faq-admin-category, .faq-admin-entry { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
  .faq-admin-category { padding: 10px 16px; background: var(--er-bg-soft); }
  .faq-admin-category h2 { font-size: 1.15rem; }
  .faq-admin-entry { padding-block: 4px; }
  .faq-admin-category h2, .faq-admin-question { flex: 1 1 240px; min-width: 0; overflow-wrap: anywhere; }
  .faq-admin-question { font-weight: 650; }
  .faq-admin-language { min-width: 0; border: 0; margin: 0 0 12px; }
  .faq-admin-language legend { font-weight: 750; margin-bottom: 8px; }
</style>
