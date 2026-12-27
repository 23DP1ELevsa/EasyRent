<template>
  <slot v-if="targetId || providerId" name="activator" :open="open" :title="title">
    <v-btn prepend-icon="mdi-flag-outline" size="small" variant="text" @click="open">{{ title }}</v-btn>
  </slot>
  <v-dialog :model-value="dialog" :persistent="saving" max-width="500" @update:model-value="closeReport">
    <v-card>
      <v-form @submit.prevent="submit">
        <v-card-title>{{ title }}</v-card-title>
        <v-card-text>
          <p class="mb-3">{{ providerId ? label('provider') : status(target) }} #{{ providerId || targetId }}</p>
          <v-alert v-if="error" type="error" variant="tonal" class="mb-3">{{ error }}</v-alert>
          <v-select v-model="reason" :label="label('reason')" :items="reasons" variant="outlined" />
          <v-textarea v-model="description" :label="label('reportDescription')" minlength="10" maxlength="2000" rows="4" required variant="outlined" />
          <TurnstileCaptcha v-if="dialog && captchaEnabled" ref="captcha" v-model="captchaToken" action="report" />
        </v-card-text>
        <v-card-actions class="justify-end">
          <v-btn :disabled="saving" variant="text" @click="closeReport">{{ label('cancel') }}</v-btn>
          <v-btn :disabled="description.trim().length < 10 || !captchaReady" :loading="saving" color="primary" type="submit">{{ label('confirm') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useAdminFormat } from '@/admin/format'
import { messageReportReasons, reportReasons } from '@/admin/sections'
import TurnstileCaptcha from '@/components/TurnstileCaptcha.vue'
import { useUnsavedChanges } from '@/components/useUnsavedChanges'
import { captchaErrorKey, useTurnstile } from '@/services/turnstile'
import { useLocale } from '@/stores/locale'
import { useNotifications } from '@/stores/notifications'

const props = defineProps({
  target: { type: String, required: true },
  targetId: { type: [Number, String], default: null },
  providerId: { type: [Number, String], default: null },
})
const { label, status } = useAdminFormat()
const { t } = useLocale()
const { enabled: captchaEnabled, token: captchaToken, widget: captcha, ready: captchaReady, post: postReport } = useTurnstile()
const { notifySuccess } = useNotifications()
const title = computed(() => label(props.target === 'message' ? 'reportMessageAction' : 'reportAction'))
const reasons = computed(() => (props.target === 'message' ? messageReportReasons : reportReasons)
  .map(value => ({ value, title: status(value) })))
const dialog = ref(false)
const description = ref('')
const reason = ref('other')
const error = ref('')
const saving = ref(false)

const confirmDiscard = useUnsavedChanges(() => dialog.value && Boolean(description.value || reason.value !== 'other'))

async function closeReport () {
  if (!saving.value && await confirmDiscard()) dialog.value = false
}

function open () {
  description.value = ''
  reason.value = 'other'
  error.value = ''
  dialog.value = true
}

async function submit () {
  if (saving.value || !captchaReady.value || description.value.trim().length < 10) return
  saving.value = true
  error.value = ''
  try {
    const response = await postReport('/api/reports', {
      objekta_veids: props.target,
      ...(props.providerId ? { provider_id: props.providerId } : { objekta_id: props.targetId }),
      iemesls: reason.value,
      apraksts: description.value.trim(),
    }, { auth: true })
    const data = await response.json()
    if (!response.ok) {
      const key = captchaErrorKey(data)
      error.value = key ? t(key) : Object.values(data.errors ?? {})[0]?.[0] || data.message || label('saveError')
      return
    }
    dialog.value = false
    notifySuccess(label('reportSent'))
  } catch (error_) {
    const key = captchaErrorKey(error_)
    error.value = key ? t(key) : label('saveError')
  } finally {
    saving.value = false
  }
}
</script>
