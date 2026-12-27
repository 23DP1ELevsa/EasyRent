<template>
  <section class="account-panel surface">
    <h2>{{ t('dashboard.password') }}</h2>
    <p class="my-3">{{ t('dashboard.requirements') }}</p>
    <v-form ref="passwordForm" @submit.prevent="changePassword">
      <PasswordField
        v-if="persona.has_password"
        v-model="form.currentPassword"
        autocomplete="current-password"
        :disabled="loading"
        :error-messages="fieldErrors.current_password"
        :label="copy.deletion.password"
        name="current_password"
        @update:model-value="delete fieldErrors.current_password"
      />
      <PasswordField
        v-model="form.password"
        autocomplete="new-password"
        :disabled="loading"
        :error-messages="fieldErrors.password"
        :label="copy.fields.newPassword"
        name="password"
        :rules="[validatePassword]"
        @update:model-value="delete fieldErrors.password"
      />
      <v-btn
        class="mt-2"
        color="primary"
        :disabled="!form.password || (persona.has_password && !form.currentPassword)"
        :loading="loading"
        rounded="pill"
        type="submit"
      >{{ copy.actions.save }}</v-btn>
    </v-form>
  </section>
  <section aria-labelledby="profile-deletion-title" class="account-panel surface danger">
    <h3 id="profile-deletion-title" class="section-title mb-3">{{ copy.deletion.title }}</h3>
    <p class="mb-4">{{ copy.deletion.intro }}</p>
    <v-alert
      v-if="deletionBlock"
      class="mb-4"
      :title="copy.deletion.blocked"
      type="warning"
      variant="tonal"
    >
      <p v-if="deletionBlock.message">{{ deletionBlock.message }}</p>
      <template v-if="deletionBlock.blocking_reservations_count">
        <p>{{ copy.deletion.blockedReservations }}</p>
        <p class="mt-2">{{ t('profile.deletion.reservationCount', { count: deletionBlock.blocking_reservations_count }) }}</p>
      </template>
      <p v-if="deletionBlock.blocking_payments_count" class="mt-2">{{ t('profile.deletion.paymentCount', { count: deletionBlock.blocking_payments_count }) }}</p>
      <v-btn class="mt-2" :to="{ query: { ...route.query, section: 'reservations' }, hash: '#profile-reservations' }" variant="text">{{ copy.deletion.viewReservations }}</v-btn>
    </v-alert>
    <v-alert v-if="deletionError && !deletionDialog" class="mb-4" type="error" variant="tonal">{{ deletionError }}</v-alert>
    <v-btn
      color="error"
      :disabled="Boolean(deletionBlock)"
      :loading="checkingDeletion"
      rounded="pill"
      variant="outlined"
      @click="openDeletion"
    >
      {{ copy.deletion.delete }}
    </v-btn>
    <v-btn
      v-if="deletionBlock"
      class="ms-2"
      :loading="checkingDeletion"
      variant="text"
      @click="checkDeletion"
    >{{ copy.deletion.checkAgain }}</v-btn>
  </section>

  <v-dialog :model-value="deletionDialog" max-width="540" :persistent="deletingAccount" @update:model-value="closeDeletion">
    <v-card class="profile-confirmation">
      <v-card-title class="font-weight-bold text-wrap">{{ copy.deletion.confirmTitle }}</v-card-title>
      <v-form @submit.prevent="deleteAccount">
        <v-card-text class="pa-4">
          <p class="mb-4">{{ copy.deletion.confirmIntro }}</p>
          <v-alert v-if="deletionError" class="mb-4" type="error" variant="tonal">{{ deletionError }}</v-alert>
          <v-text-field
            v-model="deletionPhrase"
            autocomplete="off"
            :disabled="deletingAccount"
            :label="t('profile.deletion.phraseLabel', { phrase: copy.deletion.phrase })"
            variant="outlined"
          />
          <PasswordField
            v-if="deletionCheck?.confirmation_method === 'password'"
            v-model="deletionPassword"
            autocomplete="current-password"
            :disabled="deletingAccount"
            :label="copy.deletion.password"
            name="password"
          />
          <v-alert v-else-if="deletionCheck?.google_confirmed" type="success" variant="tonal">
            {{ copy.deletion.googleConfirmed }}
          </v-alert>
          <v-btn v-else-if="deletionCheck?.google_available" :loading="startingGoogleDeletion" variant="outlined" @click="startGoogleDeletion">
            {{ copy.deletion.googleConfirm }}
          </v-btn>
          <p v-else>{{ copy.deletion.googleUnavailable }}</p>
        </v-card-text>
        <v-card-actions class="px-4 pb-4 flex-wrap ga-2 justify-end">
          <v-btn :disabled="deletingAccount" variant="text" @click="closeDeletion">{{ t('common.cancel') }}</v-btn>
          <v-btn
            color="error"
            :disabled="!canSubmitDeletion"
            :loading="deletingAccount"
            type="submit"
            variant="flat"
          >
            {{ copy.deletion.deletePermanently }}
          </v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
<script setup>
  import { computed, onMounted, ref, watch } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { useUnsavedChanges } from '@/components/useUnsavedChanges'
  import PasswordField from '@/components/PasswordField.vue'
  import { HOME_ROUTE } from '@/router/paths'
  import { apiFetch, clearAuthSession } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { passwordError } from '@/utils/password'
  import { useProfileUpdate } from './useProfileUpdate'

  const persona = defineModel({ type: Object, required: true })
  const { loading, fieldErrors, save } = useProfileUpdate(persona)
  const { notifySuccess } = useNotifications()
  const { t } = useLocale()
  const router = useRouter()
  const route = useRoute()
  const copy = computed(() => t('profile'))
  const form = ref({ password: '', currentPassword: '' })
  const passwordForm = ref(null)
  function validatePassword (value) {
    if (!value) return true
    const error = passwordError(value)
    return error ? t(error) : true
  }
  async function changePassword () {
    if (!form.value.password || (persona.value.has_password && !form.value.currentPassword)) return
    const data = { password: form.value.password, current_password: form.value.currentPassword || undefined }
    if ((await passwordForm.value.validate()).valid && await save(data)) {
      form.value = { password: '', currentPassword: '' }
      passwordForm.value?.resetValidation()
    }
  }

  const deletionCheck = ref(null)
  const deletionDialog = ref(false)
  const deletionError = ref('')
  const deletionPhrase = ref('')
  const deletionPassword = ref('')
  const checkingDeletion = ref(false)
  const confirmDeletionDiscard = useUnsavedChanges(() => deletionDialog.value && Boolean(deletionPhrase.value || deletionPassword.value))
  useUnsavedChanges(() => Boolean(form.value.password || form.value.currentPassword))

  async function closeDeletion () {
    if (!deletingAccount.value && await confirmDeletionDiscard()) deletionDialog.value = false
  }
  const deletingAccount = ref(false)
  const startingGoogleDeletion = ref(false)
  const deletionBlock = computed(() => deletionCheck.value?.can_delete === false ? deletionCheck.value : null)
  const canSubmitDeletion = computed(() => deletionCheck.value?.can_delete
    && deletionPhrase.value === copy.value.deletion.phrase
    && (deletionCheck.value.confirmation_method === 'password' ? Boolean(deletionPassword.value) : deletionCheck.value.google_confirmed))

  watch(deletionDialog, open => {
    if (!open) {
      deletionPhrase.value = ''
      deletionPassword.value = ''
    }
  })

  onMounted(initializeDeletion)
  async function checkDeletion () {
    checkingDeletion.value = true
    deletionError.value = ''
    try {
      const response = await apiFetch('/api/profile/deletion-check', { cache: 'no-store' })
      if (!response.ok) throw new Error(copy.value.deletion.checkError)
      deletionCheck.value = await response.json()
      return deletionCheck.value
    } catch {
      deletionError.value = copy.value.deletion.checkError
      return null
    } finally {
      checkingDeletion.value = false
    }
  }

  async function openDeletion () {
    if ((await checkDeletion())?.can_delete) deletionDialog.value = true
  }

  async function initializeDeletion () {
    const { delete_google: callback, ...query } = route.query
    if (callback) await router.replace({ query: { ...query, section: 'security' }, hash: route.hash })
    const eligibility = await checkDeletion()
    if (!callback) return
    if (!eligibility?.can_delete) return

    deletionDialog.value = true
    if (!eligibility.google_confirmed) {
      deletionError.value = callback === 'mismatch'
        ? copy.value.deletion.googleMismatch
        : copy.value.deletion.googleIncomplete
    }
  }

  async function startGoogleDeletion () {
    startingGoogleDeletion.value = true
    deletionError.value = ''
    try {
      const response = await apiFetch('/oauth/google/deletion', { auth: false, method: 'POST' })
      const data = await response.json().catch(() => ({}))
      if (!response.ok || !data.authorization_url) {
        deletionError.value = data.message || copy.value.deletion.googleStartError
        return
      }
      window.location.assign(data.authorization_url)
    } catch {
      deletionError.value = copy.value.deletion.googleStartError
    } finally {
      startingGoogleDeletion.value = false
    }
  }

  async function deleteAccount () {
    if (!canSubmitDeletion.value || deletingAccount.value) return
    deletingAccount.value = true
    deletionError.value = ''
    try {
      const response = await apiFetch('/api/profile/me', {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        // The API expects the same confirmation value for every interface language.
        body: JSON.stringify({ confirmation: 'DZĒST', password: deletionPassword.value || undefined }),
      })
      if (response.status === 204) {
        deletionDialog.value = false
        form.value = { password: '', currentPassword: '' }
        localStorage.clear()
        clearAuthSession({ emitLogout: false })
        await router.replace(HOME_ROUTE)
        window.scrollTo({ top: 0 })
        notifySuccess(copy.value.deletion.success)
        return
      }

      const data = await response.json().catch(() => ({}))
      if (response.status === 409 && data.can_delete === false) {
        deletionCheck.value = { ...deletionCheck.value, ...data }
        deletionDialog.value = false
        return
      }
      if (data.errors?.google) deletionCheck.value.google_confirmed = false
      deletionError.value = data.message || copy.value.deletion.error
    } catch {
      deletionError.value = copy.value.deletion.error
    } finally {
      deletionPassword.value = ''
      deletingAccount.value = false
    }
  }
</script>
<style scoped>
.danger { border-color: rgba(var(--v-theme-error), .35); }
.danger h3 { color: rgb(var(--v-theme-error)); }
.profile-confirmation {
  border: 1px solid var(--er-stroke);
  border-radius: 24px !important;
  background: var(--er-surface);
  color: var(--er-text);
}
.profile-confirmation :deep(.v-card-title) {
  padding: 24px;
  white-space: normal;
  line-height: 1.4;
}
.profile-confirmation :deep(.v-card-text) { padding: 24px !important; line-height: 1.7; }
.profile-confirmation :deep(.v-card-actions) { flex-wrap: wrap; gap: 8px; padding: 0 24px 24px !important; }
.profile-confirmation :deep(.v-card-actions .v-btn) { height: auto; min-height: 40px; padding-block: 8px; }
.profile-confirmation :deep(.v-btn__content) { white-space: normal; }
.profile-confirmation :deep(.v-btn) { height: auto; min-height: 44px; max-width: 100%; }
</style>
