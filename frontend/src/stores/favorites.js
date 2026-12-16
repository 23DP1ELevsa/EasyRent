import { reactive, shallowRef } from 'vue'
import { apiFetch } from '@/services/auth'
import { useLocale } from './locale'
import { useNotifications } from './notifications'

export const favorites = shallowRef(null)
export const guest = shallowRef(true)

export function syncFavorites (user) {
  guest.value = !user
  const owner = user?.loma === 'klients' && user.profile_completed !== false ? user.persona_id : null
  if (owner === favorites.value?.owner) {
    return
  }
  favorites.value = owner
    ? reactive({
        owner, ids: new Set(), pending: new Set(), ready: false, failed: false, revision: 0,
      })
    : null
  if (owner) {
    loadIds(favorites.value)
  }
}

export function retryFavorites () {
  if (favorites.value?.failed) {
    loadIds(favorites.value)
  }
}

async function loadIds (state) {
  state.failed = false
  try {
    const response = await apiFetch('/api/favorites')
    if (!response.ok) {
      throw new Error('Favorites request failed with HTTP ' + response.status)
    }
    state.ids = new Set(await response.json())
    state.ready = true
  } catch {
    state.failed = true
    if (state === favorites.value) {
      useNotifications().notifyError(useLocale().t('favorites.error'))
    }
  }
}

export async function toggleFavorite (id) {
  const state = favorites.value
  if (!state || state.pending.has(id)) {
    return
  }
  if (!state.ready) {
    if (state.failed) {
      await loadIds(state)
    }
    return
  }

  const saved = state.ids.has(id)
  state.pending.add(id)
  if (saved) {
    state.ids.delete(id)
  } else {
    state.ids.add(id)
  }
  const { t } = useLocale()
  const { notifySuccess, notifyError } = useNotifications()
  try {
    const response = await apiFetch('/api/favorites/' + id, { method: saved ? 'DELETE' : 'PUT' })
    if (!response.ok) {
      throw new Error('Favorites request failed with HTTP ' + response.status)
    }
    if (favorites.value !== state) {
      return
    }
    state.revision++
    notifySuccess(t(saved ? 'favorites.removed' : 'favorites.added'), 1600)
  } catch {
    if (favorites.value !== state) {
      return
    }
    if (saved) {
      state.ids.add(id)
    } else {
      state.ids.delete(id)
    }
    notifyError(t('favorites.error'))
  } finally {
    state.pending.delete(id)
  }
}
