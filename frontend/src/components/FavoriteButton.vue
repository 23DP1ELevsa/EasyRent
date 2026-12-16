<template>
  <button
    v-if="guest || favorites"
    :aria-label="label"
    :aria-pressed="saved"
    class="favorite-button"
    :disabled="favorites && !favorites.ready && !favorites.failed"
    :title="label"
    type="button"
    @click.stop.prevent="guest ? router.push(AUTH_ROUTE) : toggleFavorite(id)"
  >
    <v-icon :icon="saved ? 'mdi-heart' : 'mdi-heart-outline'" size="24" />
  </button>
</template>

<script setup>
  import { computed } from 'vue'
  import { useRouter } from 'vue-router'
  import { AUTH_ROUTE } from '@/router/paths'
  import { favorites, guest, toggleFavorite } from '@/stores/favorites'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({ id: { type: Number, required: true } })
  const router = useRouter()
  const { t } = useLocale()
  const saved = computed(() => favorites.value?.ids.has(props.id) ?? false)
  const label = computed(() => favorites.value?.failed ? t('favorites.retry') : t(saved.value ? 'favorites.remove' : 'favorites.add'))
</script>

<style scoped>
.favorite-button { display: grid; place-items: center; flex: none; width: 44px; height: 44px; background: var(--er-surface); color: var(--er-text); border: 1px solid var(--er-stroke); border-radius: 50%; box-shadow: var(--er-shadow-sm); }
.favorite-button[aria-pressed=true] { color: #ef394d; }
@media (prefers-reduced-motion: no-preference) {
  .favorite-button { transition: transform .14s ease; }
  .favorite-button:active { transform: scale(.86); }
}
</style>
