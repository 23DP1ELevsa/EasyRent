import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { accountHome, emailVerificationRoute } from '@/router/paths'
import { apiFetch, clearAuthSession, getStoredUser, setAuthSession } from '@/services/auth'
import { useLocale } from '@/stores/locale'
import { useNotifications } from '@/stores/notifications'

export function useProfileUpdate (persona) {
  const { t } = useLocale()
  const { notifySuccess, notifyError } = useNotifications()
  const router = useRouter()
  const loading = ref(false)
  const fieldErrors = ref({})

  async function save (updateData, onSaved) {
    if (loading.value) {
      return
    }
    const user = persona.value
    if (!user?.persona_id || user.persona_id !== getStoredUser()?.persona_id) {
      notifyError(t('profile.editErrors.missingUser'))
      return
    }
    const wasIncomplete = user.profile_completed === false
    loading.value = true
    fieldErrors.value = {}
    try {
      const response = await apiFetch(`/api/profile/${user.persona_id}`, {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
        },
        body: JSON.stringify(updateData),
      })

      const contentType = response.headers.get('content-type')
      const result = contentType?.includes('application/json') ? (await response.json()) : { message: await response.text() }

      if (user.persona_id !== getStoredUser()?.persona_id) {
        return
      }
      if (!response.ok) {
        if (result?.errors) {
          // Map server errors to individual fields
          for (const field of Object.keys(result.errors)) {
            const errorMessages = Array.isArray(result.errors[field]) ? result.errors[field] : [result.errors[field]]
            fieldErrors.value[field] = errorMessages[0] || t('profile.editErrors.field')
          }
          notifyError(t('profile.editErrors.checkFields'))
          return
        }
        throw new Error(result?.message || t('common.networkError'))
      }

      if (result?.code === 'verification_required') {
        onSaved?.()
        clearAuthSession({ emitLogout: false })
        await router.replace(emailVerificationRoute(result.email, result))
        return
      }

      if (!result?.persona) {
        throw new Error(t('profile.editErrors.invalidResponse'))
      }

      persona.value = result.persona
      onSaved?.()
      setAuthSession({ persona: result.persona })

      if (wasIncomplete && result.persona.profile_completed) {
        notifySuccess(t('profile.setup.completed'))
        await router.replace(accountHome(result.persona))
        return
      }

      notifySuccess(t('profile.messages.profileUpdated'))
      return true
    } catch (error) {
      notifyError(error?.message || t('common.networkError'))
    } finally {
      loading.value = false
    }
  }

  return { loading, fieldErrors, save }
}
