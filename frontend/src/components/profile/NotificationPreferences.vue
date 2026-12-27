<template>
  <section class="account-panel surface">
    <h2>{{ copy.settings }}</h2>
    <ContentSkeleton v-if="!preferences && !failed" :count="1" kind="form" />
    <v-alert v-if="failed" class="my-3" type="error" variant="tonal">
      {{ copy.error }}
      <v-btn variant="text" @click="update(Boolean(preferences))">{{ t('map.retry') }}</v-btn>
    </v-alert>
    <form v-if="preferences" @submit.prevent="update(true)">
      <v-switch
        v-for="key in ['email_reminders', 'email_updates']"
        :key="key"
        v-model="preferences[key]"
        color="primary"
        :disabled="busy"
        hide-details
        :label="copy[key]"
      />
      <p class="my-3 text-body-2">{{ copy.hint }}</p>
      <v-btn color="primary" :disabled="!dirty" :loading="busy" rounded="pill" type="submit">{{ t('profile.actions.save') }}</v-btn>
    </form>
  </section>
</template>

<script setup>
  import { computed, onMounted, ref } from 'vue'
  import ContentSkeleton from '@/components/ContentSkeleton.vue'
  import { useUnsavedChanges } from '@/components/useUnsavedChanges'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { read } from '../handover/api'

  const { t } = useLocale()
  const { notifySuccess } = useNotifications()
  const copy = computed(() => t('notices'))
  const busy = ref(false)
  const failed = ref(false)
  const preferences = ref(null)
  const saved = ref('')
  const dirty = computed(() => Boolean(preferences.value) && JSON.stringify(preferences.value) !== saved.value)
  useUnsavedChanges(() => dirty.value)
  async function update (save) {
    if (busy.value) return
    busy.value = true
    failed.value = false
    try {
      preferences.value = await read('/api/notifications/preferences', save
        ? {
          method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(preferences.value),
        }
        : {})
      saved.value = JSON.stringify(preferences.value)
      if (save) notifySuccess(copy.value.saved)
    } catch {
      failed.value = true
    } finally {
      busy.value = false
    }
  }
  onMounted(() => update(false))
</script>
