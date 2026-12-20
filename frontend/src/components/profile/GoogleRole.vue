<template>
  <v-alert
    class="profile-setup-notice"
    color="primary"
    icon="mdi-account-alert-outline"
    :title="copy.setup.title"
    variant="tonal"
  >
    <p>{{ copy.setup.intro }}</p>
  </v-alert>
  <v-card class="surface profile-details" elevation="0">
    <v-card-text class="pa-6">
      <v-form @submit.prevent="chooseGoogleRole">
        <v-radio-group v-model="selectedRole" :error-messages="roleError" :label="copy.setup.chooseRole">
          <v-radio :label="copy.roles.client" value="klients" />
          <v-radio :label="copy.roles.provider" value="pakalpojumu_sniedzejs" />
        </v-radio-group>
        <TurnstileCaptcha v-if="signupCaptchaEnabled" ref="signupCaptcha" v-model="signupToken" action="register" />
        <v-btn
          color="primary"
          :disabled="!signupReady"
          :loading="loading"
          rounded="xl"
          size="large"
          type="submit"
        >{{ t('common.continue') }}</v-btn>
      </v-form>
    </v-card-text>
  </v-card>
</template>
<script setup>
  import { computed, ref, watch } from 'vue'
  import { useRouter } from 'vue-router'
  import TurnstileCaptcha from '@/components/TurnstileCaptcha.vue'
  import { AUTH_ROUTE } from '@/router/paths'
  import { googlePending } from '@/services/auth'
  import { captchaErrorKey, useTurnstile } from '@/services/turnstile'
  import { useLocale } from '@/stores/locale'
  const router = useRouter()
  const { t } = useLocale()
  const loading = ref(false)
  const rolePending = computed(() => googlePending.value?.purpose === 'role' ? googlePending.value : null)
  const copy = computed(() => t('profile'))
  const selectedRole = ref(null)
  const roleError = ref('')
  const {
    enabled: signupCaptchaEnabled,
    ready: signupReady,
    token: signupToken,
    widget: signupCaptcha,
    post: postGoogleRegistration,
  } = useTurnstile()
  watch(() => rolePending.value?.loma, role => {
    selectedRole.value = role ?? null
  }, { immediate: true })
  async function chooseGoogleRole () {
    if (loading.value || !signupReady.value) return
    if (!selectedRole.value) {
      roleError.value = copy.value.setup.chooseRoleError
      return
    }
    loading.value = true
    roleError.value = ''
    try {
      const response = await postGoogleRegistration('/oauth/google/role', { loma: selectedRole.value })
      const result = await response.json().catch(() => ({}))
      if (response.ok && result.next) {
        window.location.replace(result.next)
        return
      }
      if (response.status === 410) {
        await router.replace({ path: AUTH_ROUTE, query: { google: 'invalid' } })
        return
      }
      roleError.value = result.errors?.loma?.[0] || result.message || copy.value.setup.roleError
    } catch (error) {
      const key = captchaErrorKey(error)
      roleError.value = t(key || 'common.networkError')
    } finally {
      loading.value = false
    }
  }
</script>
